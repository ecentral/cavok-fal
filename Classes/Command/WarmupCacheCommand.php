<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Command;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;

/**
 * Walk the Cavok tree and fill the caches so an editor opening the file list pays no round trips.
 *
 * Meant for cron. Usage: ddev typo3 cavok:warmup [<storageUid>]
 */
class WarmupCacheCommand extends Command
{
    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly CavokRepository $cavokRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Pre-fill the Cavok folder and file caches.');
        $this->addArgument(
            'storage',
            InputArgument::OPTIONAL,
            'UID of the Cavok file storage to warm up. Omit for all Cavok storages.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $storageUid = $input->getArgument('storage');
        $storages = $storageUid !== null
            ? array_filter([$this->storageRepository->findByUid(CavokUtility::toInt($storageUid))])
            : $this->storageRepository->findByStorageType(CavokDriver::DRIVER_NAME);

        if ($storages === []) {
            $io->warning('No Cavok storage found.');
            return Command::FAILURE;
        }

        foreach ($storages as $storage) {
            $io->section(sprintf('Storage %d: %s', $storage->getUid(), $storage->getName()));
            try {
                // Start from a clean slate, else we re-read the cache and never notice remote changes.
                $this->cavokRepository->flushCache($storage->getUid());
                $counts = $this->warmup($storage, CavokUtility::ROOT_FOLDER_ID);
                $io->success(sprintf('Cached %d folder(s) and %d file(s).', $counts['folders'], $counts['files']));
            } catch (Throwable $e) {
                $io->error(sprintf('%s: %s', $e::class, $e->getMessage()));
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    /**
     * @return array{folders: int, files: int}
     */
    private function warmup(ResourceStorage $storage, string $folderId, int $depth = 0): array
    {
        $folders = 0;
        $files = 0;

        // Guard against a pathological tree; Cavok has no depth limit of its own.
        if ($depth > 20) {
            return ['folders' => 0, 'files' => 0];
        }

        $files += count($this->cavokRepository->getFilesInFolder($storage->getUid(), $folderId));

        foreach ($this->cavokRepository->getSubFolders($storage->getUid(), $folderId) as $folder) {
            $folders++;
            $child = $this->warmup($storage, $folder['id'], $depth + 1);
            $folders += $child['folders'];
            $files += $child['files'];
        }

        return ['folders' => $folders, 'files' => $files];
    }
}
