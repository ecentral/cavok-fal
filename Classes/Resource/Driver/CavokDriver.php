<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Resource\Driver;

use Fairway\Cavok\Configuration\ExtensionConfig;
use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Exception\NotImplementedException;
use Fairway\Cavok\Utility\CavokUtility;
use Normalizer;
use RuntimeException;
use TYPO3\CMS\Core\Resource\Capabilities;
use TYPO3\CMS\Core\Resource\Driver\AbstractHierarchicalFilesystemDriver;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\InvalidFileNameException;
use TYPO3\CMS\Core\Resource\MimeTypeDetector;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Mounts a Cavok DAM as a read-only FAL storage; premium XClasses this and adds WRITABLE.
 * Identifiers are opaque `scheme<>id` strings ({@see CavokUtility}); remote work lives in {@see CavokRepository}.
 *
 * @phpstan-import-type CavokFile from CavokRepository
 */
class CavokDriver extends AbstractHierarchicalFilesystemDriver
{
    public const DRIVER_NAME = 'Cavok';
    public const ROOT_FOLDER_ID = CavokUtility::ROOT_FOLDER_ID;

    protected ?CavokRepository $cavokRepository = null;
    protected bool $validConfiguration = false;

    /**
     * @param array<string, mixed> $configuration the storage's FlexForm values
     */
    public function __construct(array $configuration = [])
    {
        parent::__construct($configuration);
        // Browsable only: not PUBLIC (session-bound asset URLs can't outlive a session), not
        // HIERARCHICAL_IDENTIFIERS (opaque ids, not paths — mergeConfigurationCapabilities() strips the bit ResourceStorage adds).
        $this->capabilities = new Capabilities(Capabilities::CAPABILITY_BROWSABLE);
    }

    public function processConfiguration(): void
    {
        // Fold global extension-config defaults in so a storage with empty API URL/credentials inherits them.
        $configuration = $this->configuration;
        /** @var array<string, mixed> $configuration */
        $this->configuration = ExtensionConfig::mergeStorageConfiguration($configuration);

        $this->validConfiguration = $this->storageUid > 0
            && trim(CavokUtility::toString($this->configuration['apiUrl'] ?? '')) !== ''
            && trim(CavokUtility::toString($this->configuration['apiUsername'] ?? '')) !== '';
    }

    public function initialize(): void
    {
        if (!$this->validConfiguration) {
            return;
        }
        // FAL builds drivers itself with no DI, so instantiate the repository manually.
        $this->cavokRepository = GeneralUtility::makeInstance(CavokRepository::class);
        $configuration = $this->configuration;
        /** @var array<string, mixed> $configuration */
        $this->cavokRepository->setConfiguration($this->storageUid(), $configuration);
    }

    public function mergeConfigurationCapabilities(Capabilities $capabilities): Capabilities
    {
        $this->capabilities->and($capabilities);
        return $this->capabilities;
    }

    // Cavok has no path semantics, so the canonicalisers are deliberate no-ops; the parent would mangle "folder<>17782" into a path.
    protected function canonicalizeAndCheckFilePath($filePath): string
    {
        return $filePath;
    }

    protected function canonicalizeAndCheckFileIdentifier($fileIdentifier): string
    {
        return $fileIdentifier;
    }

    protected function canonicalizeAndCheckFolderIdentifier($folderIdentifier): string
    {
        return $folderIdentifier;
    }

    public function hashIdentifier(string $identifier): string
    {
        return $this->hash($identifier, 'sha1');
    }

    /** For a remote DAM the identifier is the identity — no content hash without downloading. */
    public function hash(string $fileIdentifier, string $hashAlgorithm): string
    {
        return hash($hashAlgorithm, $fileIdentifier);
    }

    public function sanitizeFileName(string $fileName, string $charset = ''): string
    {
        $normalizedFileName = Normalizer::normalize($fileName);
        $fileName = is_string($normalizedFileName) ? $normalizedFileName : $fileName;
        $cleanFileName = preg_replace('#[\\x00-\\x1f/\\\\]#u', '_', trim($fileName));
        $cleanFileName = rtrim($cleanFileName ?? '', '.');
        if ($cleanFileName === '') {
            throw new InvalidFileNameException(
                'File name "' . $fileName . '" is invalid.',
                1752580200
            );
        }
        return $cleanFileName;
    }

    public function getRootLevelFolder(): string
    {
        return CavokUtility::getRootFolderIdentifier();
    }

    public function getDefaultFolder(): string
    {
        return $this->getRootLevelFolder();
    }

    public function getParentFolderIdentifierOfIdentifier(string $fileIdentifier): string
    {
        if ($fileIdentifier === '' || $fileIdentifier === $this->getRootLevelFolder()) {
            return $this->getRootLevelFolder();
        }
        if (!CavokUtility::isValidCombinedIdentifier($fileIdentifier)) {
            return $this->getRootLevelFolder();
        }

        ['scheme' => $scheme, 'identifier' => $id] = CavokUtility::splitCombinedIdentifier($fileIdentifier);

        if (CavokUtility::isFolder($scheme)) {
            $folder = $this->repository()->getFolder($this->storageUid(), $id);
            $parentId = $folder['parentId'] ?? '0';
            // Cavok reports the top level as parent 0; that is our root.
            return ($parentId === '0' || $parentId === '')
                ? $this->getRootLevelFolder()
                : CavokUtility::buildFolderIdentifier($parentId);
        }

        // A Cavok asset lives in exactly one directory, so its parent is unambiguous.
        $file = $this->repository()->getFile($this->storageUid(), $id);
        if ($file === null || $file['folderId'] === '') {
            return $this->getRootLevelFolder();
        }
        return $this->mapDirectoryToIdentifier((string)$file['folderId']);
    }

    /**
     * A Cavok directory id becomes the root identifier when it is what the storage mounts.
     *
     * @return non-empty-string
     */
    private function mapDirectoryToIdentifier(string $dirId): string
    {
        if ($dirId === $this->repository()->getRootDirectoryId($this->storageUid())) {
            return $this->getRootLevelFolder();
        }
        return CavokUtility::buildFolderIdentifier($dirId);
    }

    /**
     * Always null — every Cavok asset URL carries a session id and dies with it, so the storage is not
     * public and TYPO3 serves these assets itself (processed images locally, originals via eID dumpFile).
     */
    public function getPublicUrl(string $identifier): ?string
    {
        return null;
    }

    public function fileExists(string $fileIdentifier): bool
    {
        if (!$this->isAsset($fileIdentifier)) {
            return false;
        }
        return $this->repository()->getFile($this->storageUid(), $this->idOf($fileIdentifier)) !== null;
    }

    public function folderExists(string $folderIdentifier): bool
    {
        if ($folderIdentifier === $this->getRootLevelFolder() || $folderIdentifier === '/' || $folderIdentifier === '') {
            return true;
        }
        if (!CavokUtility::isValidCombinedIdentifier($folderIdentifier)) {
            return false;
        }
        if (!CavokUtility::isFolder(CavokUtility::getSchemeFromCombinedIdentifier($folderIdentifier))) {
            return false;
        }
        return $this->repository()->getFolder($this->storageUid(), $this->idOf($folderIdentifier)) !== null;
    }

    public function isFolderEmpty(string $folderIdentifier): bool
    {
        return $this->countFilesInFolder($folderIdentifier) === 0
            && $this->countFoldersInFolder($folderIdentifier) === 0;
    }

    public function fileExistsInFolder(string $fileName, string $folderIdentifier): bool
    {
        return $this->getFileInFolder($fileName, $folderIdentifier) !== '';
    }

    public function folderExistsInFolder(string $folderName, string $folderIdentifier): bool
    {
        return $this->getFolderInFolder($folderName, $folderIdentifier) !== '';
    }

    /** Walk the parent chain — identifiers carry no hierarchy of their own. */
    public function isWithin(string $folderIdentifier, string $identifier): bool
    {
        if ($folderIdentifier === $identifier) {
            return true;
        }
        if (!CavokUtility::isValidCombinedIdentifier($folderIdentifier)
            || !CavokUtility::isValidCombinedIdentifier($identifier)
        ) {
            return false;
        }
        // Everything in the storage lives under the root.
        if ($folderIdentifier === $this->getRootLevelFolder()) {
            return true;
        }

        $current = $identifier;
        $root = $this->getRootLevelFolder();
        // Bounded so a cyclic parent chain cannot hang the request.
        for ($depth = 0; $depth < 100; $depth++) {
            $parent = $this->getParentFolderIdentifierOfIdentifier($current);
            if ($parent === $folderIdentifier) {
                return true;
            }
            if ($parent === $root || $parent === $current) {
                return false;
            }
            $current = $parent;
        }
        return false;
    }

    public function getFileContents(string $fileIdentifier): string
    {
        $localPath = $this->getFileForLocalProcessing($fileIdentifier, false);
        if ($localPath === '') {
            return '';
        }

        $contents = file_get_contents($localPath);
        return $contents !== false ? $contents : '';
    }

    public function getFileForLocalProcessing(string $fileIdentifier, bool $writable = true): string
    {
        // $writable ignored: a remote asset copy is never written back.
        return $this->repository()->getFileForLocalProcessing($this->storageUid(), $this->idOf($fileIdentifier));
    }

    public function dumpFileContents(string $identifier): void
    {
        echo $this->getFileContents($identifier);
    }

    public function getPermissions(string $identifier): array
    {
        return ['r' => true, 'w' => false];
    }

    /**
     * @return array<string, mixed>
     */
    public function getFileInfoByIdentifier(string $fileIdentifier, array $propertiesToExtract = []): array
    {
        if (CavokUtility::isValidCombinedIdentifier($fileIdentifier)
            && CavokUtility::isFolder(CavokUtility::getSchemeFromCombinedIdentifier($fileIdentifier))
        ) {
            return $this->getFolderInfoByIdentifier($fileIdentifier);
        }

        $file = $this->repository()->getFile($this->storageUid(), $this->idOf($fileIdentifier));
        if ($file === null) {
            throw new FileDoesNotExistException(
                sprintf('Cavok asset "%s" does not exist.', $fileIdentifier),
                1752673000
            );
        }

        $name = (string)$file['name'];
        $folderIdentifier = $file['folderId'] !== ''
            ? $this->mapDirectoryToIdentifier((string)$file['folderId'])
            : $this->getRootLevelFolder();

        $data = [
            'size' => (int)$file['size'],
            'atime' => time(),
            'mtime' => (int)$file['mtime'],
            'ctime' => (int)$file['ctime'],
            'mimetype' => $this->guessMimeType($name),
            'name' => $name,
            'extension' => (string)$file['extension'],
            'identifier' => $fileIdentifier,
            'identifier_hash' => $this->hashIdentifier($fileIdentifier),
            'storage' => $this->storageUid(),
            'folder_hash' => $this->hashIdentifier($folderIdentifier),
        ];

        if ($propertiesToExtract === []) {
            return $data;
        }
        $properties = [];
        foreach ($propertiesToExtract as $item) {
            $properties[$item] = $data[$item] ?? null;
        }
        return $properties;
    }

    /**
     * @return array<string, mixed>
     */
    public function getFolderInfoByIdentifier(string $folderIdentifier): array
    {
        if ($folderIdentifier === '' || $folderIdentifier === '/') {
            $folderIdentifier = $this->getRootLevelFolder();
        }

        if ($folderIdentifier === $this->getRootLevelFolder()) {
            return [
                'identifier' => $folderIdentifier,
                'name' => 'Cavok',
                'mtime' => 0,
                'ctime' => 0,
                'storage' => $this->storageUid(),
            ];
        }

        $folder = $this->repository()->getFolder($this->storageUid(), $this->idOf($folderIdentifier));
        if ($folder === null) {
            throw new FolderDoesNotExistException(
                sprintf('Cavok directory "%s" does not exist.', $folderIdentifier),
                1752673001
            );
        }

        return [
            'identifier' => $folderIdentifier,
            'name' => (string)$folder['name'],
            'mtime' => 0,
            'ctime' => 0,
            'storage' => $this->storageUid(),
        ];
    }

    public function getFileInFolder(string $fileName, string $folderIdentifier): string
    {
        foreach ($this->repository()->getFilesInFolder($this->storageUid(), $this->folderIdOf($folderIdentifier)) as $file) {
            if ((string)$file['name'] === $fileName) {
                return CavokUtility::buildAssetIdentifier((string)$file['id']);
            }
        }
        return '';
    }

    /**
     * @return array<string, string>
     */
    public function getFilesInFolder(
        string $folderIdentifier,
        int $start = 0,
        int $numberOfItems = 0,
        bool $recursive = false,
        array $filenameFilterCallbacks = [],
        string $sort = '',
        bool $sortRev = false
    ): array {
        $files = $this->repository()->getFilesInFolder(
            $this->storageUid(),
            $this->folderIdOf($folderIdentifier),
            $recursive
        );

        $files = $this->sortFiles($files, $sort, $sortRev);

        $identifiers = [];
        foreach ($files as $file) {
            $identifier = CavokUtility::buildAssetIdentifier((string)$file['id']);
            if (!$this->passesFilters($identifier, (string)$file['name'], $folderIdentifier, $filenameFilterCallbacks)) {
                continue;
            }
            $identifiers[$identifier] = $identifier;
        }

        return $this->applyRange($identifiers, $start, $numberOfItems);
    }

    public function getFolderInFolder(string $folderName, string $folderIdentifier): string
    {
        foreach ($this->repository()->getSubFolders($this->storageUid(), $this->folderIdOf($folderIdentifier)) as $folder) {
            if ((string)$folder['name'] === $folderName) {
                return CavokUtility::buildFolderIdentifier((string)$folder['id']);
            }
        }
        return '';
    }

    /**
     * @return array<string, string>
     */
    public function getFoldersInFolder(
        string $folderIdentifier,
        int $start = 0,
        int $numberOfItems = 0,
        bool $recursive = false,
        array $folderNameFilterCallbacks = [],
        string $sort = '',
        bool $sortRev = false
    ): array {
        $identifiers = $this->collectFolders($folderIdentifier, $recursive, $folderNameFilterCallbacks);

        if ($sortRev) {
            $identifiers = array_reverse($identifiers, true);
        }

        return $this->applyRange($identifiers, $start, $numberOfItems);
    }

    /**
     * @param array<int, callable> $filterCallbacks
     * @return array<string, string>
     */
    private function collectFolders(string $folderIdentifier, bool $recursive, array $filterCallbacks): array
    {
        $identifiers = [];
        foreach ($this->repository()->getSubFolders($this->storageUid(), $this->folderIdOf($folderIdentifier)) as $folder) {
            $identifier = CavokUtility::buildFolderIdentifier((string)$folder['id']);
            if (!$this->passesFilters($identifier, (string)$folder['name'], $folderIdentifier, $filterCallbacks)) {
                continue;
            }
            $identifiers[$identifier] = $identifier;
            if ($recursive) {
                $identifiers += $this->collectFolders($identifier, true, $filterCallbacks);
            }
        }
        return $identifiers;
    }

    public function countFilesInFolder(string $folderIdentifier, bool $recursive = false, array $filenameFilterCallbacks = []): int
    {
        return count($this->getFilesInFolder($folderIdentifier, 0, 0, $recursive, $filenameFilterCallbacks));
    }

    public function countFoldersInFolder(string $folderIdentifier, bool $recursive = false, array $folderNameFilterCallbacks = []): int
    {
        return count($this->getFoldersInFolder($folderIdentifier, 0, 0, $recursive, $folderNameFilterCallbacks));
    }

    // This driver is read-only: every write operation FAL requires is answered with an exception.
    public function createFolder(string $newFolderName, string $parentFolderIdentifier = '', bool $recursive = false): string
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function renameFolder(string $folderIdentifier, string $newName): array
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function deleteFolder(string $folderIdentifier, bool $deleteRecursively = false): bool
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function addFile(string $localFilePath, string $targetFolderIdentifier, string $newFileName = '', bool $removeOriginal = true): string
    {
        throw $this->notSupportedByApi(__FUNCTION__, 'uploading assets');
    }

    public function createFile(string $fileName, string $parentFolderIdentifier): string
    {
        throw $this->notSupportedByApi(__FUNCTION__, 'creating assets');
    }

    public function copyFileWithinStorage(string $fileIdentifier, string $targetFolderIdentifier, string $fileName): string
    {
        throw $this->notSupportedByApi(__FUNCTION__, 'copying assets');
    }

    public function renameFile(string $fileIdentifier, string $newName): string
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function replaceFile(string $fileIdentifier, string $localFilePath): bool
    {
        throw $this->notSupportedByApi(__FUNCTION__, 'replacing asset contents');
    }

    public function deleteFile(string $fileIdentifier): bool
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function moveFileWithinStorage(string $fileIdentifier, string $targetFolderIdentifier, string $newFileName): string
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function moveFolderWithinStorage(string $sourceFolderIdentifier, string $targetFolderIdentifier, string $newFolderName): array
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function copyFolderWithinStorage(string $sourceFolderIdentifier, string $targetFolderIdentifier, string $newFolderName): bool
    {
        throw $this->readOnly(__FUNCTION__);
    }

    public function setFileContents(string $fileIdentifier, string $contents): int
    {
        throw $this->notSupportedByApi(__FUNCTION__, 'writing asset contents');
    }

    protected function repository(): CavokRepository
    {
        if ($this->cavokRepository === null) {
            throw new RuntimeException(
                'The Cavok storage is not configured. Add API URL and credentials to the storage record.',
                1752673002
            );
        }
        // A singleton serves every storage, so re-assert its configuration before use.
        $configuration = $this->configuration;
        /** @var array<string, mixed> $configuration */
        $this->cavokRepository->setConfiguration($this->storageUid(), $configuration);
        return $this->cavokRepository;
    }

    /** AbstractDriver types the uid nullable, but it is always set by the time a method runs. */
    protected function storageUid(): int
    {
        return (int)$this->storageUid;
    }

    private function isAsset(string $identifier): bool
    {
        return CavokUtility::isValidCombinedIdentifier($identifier)
            && CavokUtility::getSchemeFromCombinedIdentifier($identifier) === CavokUtility::SCHEME_ASSET;
    }

    private function idOf(string $identifier): string
    {
        return CavokUtility::getIdFromCombinedIdentifier($identifier);
    }

    /** Folder identifier → Cavok directory id, mapping the root onto itself. */
    private function folderIdOf(string $folderIdentifier): string
    {
        if ($folderIdentifier === '' || $folderIdentifier === '/' || $folderIdentifier === $this->getRootLevelFolder()) {
            return CavokUtility::ROOT_FOLDER_ID;
        }
        return $this->idOf($folderIdentifier);
    }

    /**
     * @param array<int, callable> $callbacks
     */
    private function passesFilters(string $identifier, string $name, string $parentIdentifier, array $callbacks): bool
    {
        foreach ($callbacks as $callback) {
            $result = $callback($name, $identifier, $parentIdentifier, [], $this);
            // -1 means "filtered out"; true/1 means keep.
            if ($result === -1) {
                return false;
            }
            if ($result === false) {
                throw new RuntimeException(
                    'Could not apply file/folder name filter to ' . $identifier,
                    1752673003
                );
            }
        }
        return true;
    }

    /**
     * @param array<int, CavokFile> $files
     * @return array<int, CavokFile>
     */
    private function sortFiles(array $files, string $sort, bool $sortRev): array
    {
        $comparator = match ($sort) {
            'size' => static fn (array $a, array $b): int => $a['size'] <=> $b['size'],
            'fileext' => static fn (array $a, array $b): int => strcasecmp(CavokUtility::toString($a['extension']), CavokUtility::toString($b['extension'])),
            'tstamp' => static fn (array $a, array $b): int => $a['mtime'] <=> $b['mtime'],
            default => static fn (array $a, array $b): int => strcasecmp(CavokUtility::toString($a['name']), CavokUtility::toString($b['name'])),
        };
        usort($files, $comparator);
        return $sortRev ? array_reverse($files) : $files;
    }

    /**
     * @param array<string, string> $identifiers
     * @return array<string, string>
     */
    private function applyRange(array $identifiers, int $start, int $numberOfItems): array
    {
        if ($start === 0 && $numberOfItems === 0) {
            return $identifiers;
        }
        return array_slice($identifiers, $start, $numberOfItems > 0 ? $numberOfItems : null, true);
    }

    private function guessMimeType(string $fileName): string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($extension === '') {
            return 'application/octet-stream';
        }
        // Map from the extension rather than downloading the asset to sniff its type.
        $mimeTypes = (new MimeTypeDetector())->getMimeTypesForFileExtension($extension);
        return $mimeTypes[0] ?? 'application/octet-stream';
    }

    protected function readOnly(string $operation): NotImplementedException
    {
        return new NotImplementedException(
            sprintf(
                'Operation "%s" is not available in the basic Cavok driver. Install fairway/cavok-premium to enable it.',
                $operation
            ),
            1752580100
        );
    }

    protected function notSupportedByApi(string $operation, string $what): NotImplementedException
    {
        return new NotImplementedException(
            sprintf(
                'Operation "%s" is unavailable: the Cavok REST API offers no endpoint for %s.',
                $operation,
                $what
            ),
            1752580101
        );
    }
}
