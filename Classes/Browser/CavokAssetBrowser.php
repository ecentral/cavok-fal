<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Browser;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\ElementBrowser\AbstractElementBrowser;
use TYPO3\CMS\Backend\ElementBrowser\ElementBrowserInterface;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Browses Cavok folders and assets straight from the DAM. Selecting an asset indexes it and hands the sys_file uid to FormEngine.
 *
 * @phpstan-import-type CavokFile from CavokRepository
 */
class CavokAssetBrowser extends AbstractElementBrowser implements ElementBrowserInterface
{
    public const IDENTIFIER = 'cavok';

    public const LANG_FILE = 'LLL:EXT:cavok_fal/Resources/Private/Language/locallang_be.xlf';

    protected string $identifier = self::IDENTIFIER;

    protected ?ResourceStorage $storage = null;

    /** @var list<ResourceStorage> */
    protected array $storages = [];

    protected function initialize(ServerRequestInterface $request): void
    {
        parent::initialize($request);

        $this->storages = $this->cavokStorages();
        $this->storage = $this->selectStorage($request);
        $this->pageRenderer->loadJavaScriptModule('@fairway/cavok/browse-cavok-assets.js');
        $this->pageRenderer->addCssFile('EXT:cavok_fal/Resources/Public/Css/CavokAssetBrowser.css');
        $this->pageRenderer->addInlineLanguageLabelFile(substr(self::LANG_FILE, 4));
    }

    protected function getBodyTagAttributes(): array
    {
        return [
            'data-mode' => 'cavok',
            'data-storage-uid' => (string)($this->storage?->getUid() ?? 0),
            'data-allowed-file-extensions' => explode('|', $this->bparams)[3] ?? '',
        ];
    }

    public function render(): string
    {
        if ($this->storage === null) {
            $this->view->assign('error', $this->getLanguageService()->sL(self::LANG_FILE . ':browser.noStorage'));

            return $this->renderPage($this->view->render('CavokAssetBrowser/Search'));
        }

        $repository = GeneralUtility::makeInstance(CavokRepository::class);
        $storageUid = $this->storage->getUid();

        $rootIdentifier = $this->storage->getRootLevelFolder()->getIdentifier();
        $queryParams = $this->getRequest()->getQueryParams();
        $currentFolder = CavokUtility::toString($queryParams['cavokFolder'] ?? $rootIdentifier, $rootIdentifier);
        $search = trim(CavokUtility::toString($queryParams['cavokSearch'] ?? ''));
        $page = max(1, CavokUtility::toInt($queryParams['cavokPage'] ?? 1, 1));

        $pageSize = $repository->getPageSize($storageUid);
        $result = $this->buildAssetList($repository, $storageUid, $rootIdentifier, $currentFolder, $search, $page, $pageSize);

        $this->view->assignMultiple([
            'storage' => $this->storage,
            'storages' => $this->storages,
            'showStorageSelector' => count($this->storages) > 1,
            'folderTree' => $this->buildFolderTree($repository, $storageUid, $rootIdentifier),
            'currentFolder' => $currentFolder,
            'search' => $search,
            'assets' => $result['items'],
            'page' => $page,
            'hasNextPage' => $result['hasNextPage'],
            'hasPreviousPage' => $page > 1,
            'previousPage' => $page - 1,
            'nextPage' => $page + 1,
            'firstOnPage' => ($page - 1) * $pageSize + 1,
            'lastOnPage' => ($page - 1) * $pageSize + count($result['items']),
            'bparams' => $this->bparams,
            'queryParams' => array_diff_key(
                $this->getRequest()->getQueryParams(),
                ['cavokSearch' => true, 'cavokPage' => true],
            ),
        ]);

        return $this->renderPage($this->view->render('CavokAssetBrowser/Search'));
    }

    /**
     * @param mixed $data
     *
     * @return array{0: mixed, 1: bool}
     */
    public function processSessionData($data): array
    {
        return [$data, false];
    }

    protected function renderPage(string $content): string
    {
        if ((bool)($this->getRequest()->getQueryParams()['contentOnly'] ?? false)) {
            return $content;
        }

        $this->pageRenderer->setTitle('Cavok');
        $this->pageRenderer->setBodyContent('<body ' . $this->getBodyTagParameters() . '>' . $content);

        return $this->pageRenderer->render();
    }

    /**
     * Nested tree so the template renders real lists; the storage root is included, else its own assets are unreachable.
     *
     * @return list<array<string, mixed>>
     */
    protected function buildFolderTree(CavokRepository $repository, int $storageUid, string $rootIdentifier): array
    {
        return [[
            'identifier' => $rootIdentifier,
            'name' => $this->storage?->getName() ?? 'Cavok',
            'children' => $this->collectSubFolders($repository, $storageUid, CavokUtility::ROOT_FOLDER_ID, 1),
        ]];
    }

    /**
     * Folders only — an asset count per node would cost one query per folder, so the tree stays structure-only.
     *
     * @return list<array<string, mixed>>
     */
    protected function collectSubFolders(CavokRepository $repository, int $storageUid, string $folderId, int $depth): array
    {
        if ($depth > $repository->getBrowserFolderDepth($storageUid)) {
            return [];
        }

        $folders = [];
        foreach ($repository->getSubFolders($storageUid, $folderId) as $folder) {
            $id = (string)$folder['id'];
            $identifier = CavokUtility::buildFolderIdentifier($id);
            $folders[] = [
                'identifier' => $identifier,
                'name' => ((string)$folder['name']) !== '' ? (string)$folder['name'] : $id,
                'children' => $this->collectSubFolders($repository, $storageUid, $id, $depth + 1),
            ];
        }

        return $folders;
    }

    /**
     * A search term queries the DAM through the API, not the open folder, so hits span the whole instance.
     * One extra asset is fetched to decide "has a next page" on the unfiltered result (the extension filter runs after).
     *
     * @return array{items: list<array{identifier: string, name: string, title: string, thumbnail: ?string, width: int, height: int}>, hasNextPage: bool}
     */
    protected function buildAssetList(
        CavokRepository $repository,
        int $storageUid,
        string $rootIdentifier,
        string $folderIdentifier,
        string $search,
        int $page,
        int $pageSize,
    ): array {
        if ($search !== '') {
            $assets = $repository->searchAssets($storageUid, $search, $page, $pageSize + 1);
        } elseif ($folderIdentifier === $rootIdentifier) {
            // The root only lists directories; pick a folder to see its assets.
            $assets = [];
        } else {
            $all = $repository->getFilesInFolder($storageUid, CavokUtility::getIdFromCombinedIdentifier($folderIdentifier));
            $assets = array_slice($all, ($page - 1) * $pageSize, $pageSize + 1);
        }

        $hasNextPage = count($assets) > $pageSize;
        $assets = array_slice($assets, 0, $pageSize);
        $allowed = array_filter(explode(',', explode('|', $this->bparams)[3] ?? ''));
        $items = [];

        foreach ($assets as $asset) {
            $name = (string)$asset['name'];
            $extension = strtolower((string)$asset['extension']);

            if ($allowed !== [] && !in_array($extension, $allowed, true)) {
                continue;
            }

            $identifier = CavokUtility::buildAssetIdentifier((string)$asset['id']);
            $items[] = [
                'identifier' => $identifier,
                'name' => $name,
                'title' => $name,
                // Cavok's own thumbnail URL is session-bound and relative to its SOAP endpoint, so the
                // browser loads thumbnails through the backend (see CavokAssetBrowserController::thumbnail).
                'thumbnail' => $asset['thumbnailUrl'] !== ''
                    ? (string)$this->uriBuilder->buildUriFromRoute('ajax_cavok_thumbnail', [
                        'storageUid' => $storageUid,
                        'identifier' => $identifier,
                    ])
                    : null,
                'width' => 0,
                'height' => 0,
            ];
        }

        return ['items' => $items, 'hasNextPage' => $hasNextPage];
    }

    /**
     * @return list<ResourceStorage>
     */
    protected function cavokStorages(): array
    {
        $storages = [];

        foreach (GeneralUtility::makeInstance(StorageRepository::class)->findAll() as $storage) {
            if ($storage->getDriverType() === CavokDriver::DRIVER_NAME) {
                $storages[] = $storage;
            }
        }

        return $storages;
    }

    /**
     * Pick the storage in order: the one chosen in the browser, the FormEngine button's (last bparams segment), then the first configured one.
     */
    protected function selectStorage(ServerRequestInterface $request): ?ResourceStorage
    {
        $candidates = [
            CavokUtility::toInt($request->getQueryParams()['cavokStorage'] ?? 0),
            CavokUtility::toInt(explode('|', $this->bparams)[5] ?? 0),
        ];

        foreach ($candidates as $uid) {
            if ($uid <= 0) {
                continue;
            }

            foreach ($this->storages as $storage) {
                if ($storage->getUid() === $uid) {
                    return $storage;
                }
            }
        }

        return $this->storages[0] ?? null;
    }
}
