<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Controller;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

/**
 * Frontend output for the Cavok integration: renders the configured storages and, if enabled,
 * performs a live login. A development aid to see at a glance whether the connection works.
 */
class AssetController extends ActionController
{
    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly CavokRepository $cavokRepository,
    ) {
    }

    public function statusAction(): ResponseInterface
    {
        $rows = [];
        foreach ($this->resolveStorages() as $storage) {
            $rows[] = $this->buildStatusRow($storage);
        }

        $this->view->assignMultiple([
            'storages' => $rows,
            'settings' => $this->settings,
        ]);

        return $this->htmlResponse();
    }

    /**
     * @return ResourceStorage[]
     */
    private function resolveStorages(): array
    {
        $storageUid = CavokUtility::toInt($this->settings['storageUid'] ?? 0);
        if ($storageUid > 0) {
            $storage = $this->storageRepository->findByUid($storageUid);
            return $storage !== null ? [$storage] : [];
        }

        return $this->storageRepository->findByStorageType(CavokDriver::DRIVER_NAME);
    }

    /**
     * Misconfigurations that only surface later, as a crash.
     *
     * @return string[]
     */
    private function collectWarnings(ResourceStorage $storage): array
    {
        $warnings = [];

        // Without an explicit processing folder, FAL tries to create _processed_ inside the DAM and the first thumbnail dies.
        $processingFolder = trim(CavokUtility::toString($storage->getStorageRecord()['processingfolder'] ?? ''));
        if ($processingFolder === '') {
            $warnings[] = 'No processing folder configured. Set it to a local storage '
                . '(e.g. "1:/_processed_/") — otherwise TYPO3 tries to create "_processed_" '
                . 'inside Cavok and image processing fails.';
        } elseif (str_starts_with($processingFolder, $storage->getUid() . ':')) {
            $warnings[] = sprintf(
                'The processing folder "%s" points into the Cavok storage itself. '
                . 'Point it at a local storage instead.',
                $processingFolder
            );
        }

        if ($storage->isPublic()) {
            $warnings[] = 'This storage is marked public, but Cavok asset URLs are '
                . 'session-bound and expire. Uncheck "public" so TYPO3 serves the files.';
        }

        return $warnings;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStatusRow(ResourceStorage $storage): array
    {
        $configuration = $storage->getConfiguration();

        $row = [
            'uid' => $storage->getUid(),
            'name' => $storage->getName(),
            'driver' => $storage->getDriverType(),
            'online' => $storage->isOnline(),
            'browsable' => $storage->isBrowsable(),
            'writable' => $storage->isWritable(),
            'apiUrl' => CavokUtility::toString($configuration['apiUrl'] ?? ''),
            'apiUsername' => CavokUtility::toString($configuration['apiUsername'] ?? ''),
            'hasPassword' => trim(CavokUtility::toString($configuration['apiPassword'] ?? '')) !== '',
            'languageId' => CavokUtility::toInt($configuration['languageId'] ?? 1, 1),
            'tested' => false,
            'connected' => false,
            'message' => '',
            'rootFolders' => [],
            'warnings' => $this->collectWarnings($storage),
        ];

        if (!(bool)($this->settings['showConnectionTest'] ?? false)) {
            return $row;
        }

        $row['tested'] = true;
        try {
            // getClientForStorage() throws NotAuthorizedException when the login is rejected.
            $this->cavokRepository->getClientForStorage($storage->getUid());
            $row['connected'] = true;
            $folders = $this->cavokRepository->getSubFolders($storage->getUid(), CavokDriver::ROOT_FOLDER_ID);
            $row['rootFolders'] = array_map(
                static fn (array $f): string => sprintf('%s (%s)', $f['name'], $f['id']),
                $folders
            );
            $row['message'] = sprintf('Login successful — %d root folder(s) visible.', count($folders));
        } catch (Throwable $e) {
            $row['message'] = $e->getMessage();
        }

        return $row;
    }
}
