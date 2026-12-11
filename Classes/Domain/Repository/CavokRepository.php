<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Domain\Repository;

use Fairway\Cavok\Client\CavokClientFactory;
use Fairway\Cavok\Exception\CavokConfigurationException;
use Fairway\Cavok\Utility\CavokUtility;
use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\Endpoint\Search\Search;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use RuntimeException;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sits between the FAL driver and the Cavok API: owns client lifecycle, caching and payload
 * normalization. A singleton keyed by storage uid, since several Cavok storages may be configured.
 *
 * @phpstan-type CavokFolder array{id: string, name: string, parentId: string, path: string, isEmpty: bool}
 * @phpstan-type CavokFile array{id: string, name: string, extension: string, folderId: string, path: string, mtime: int, ctime: int, size: int, thumbnailUrl: string, categoryIds: list<string>}
 */
class CavokRepository implements SingletonInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const CACHE_TAG_BLUEPRINT = 'cavok_storage_%d';
    private const REGISTRY_NAMESPACE = 'cavok';

    /** Re-use a stored session until rejected; kept well below Cavok's server-side lifetime. */
    private const SESSION_LIFETIME = 1800;

    /** Thumbnails and other binaries are served from Cavok's SOAP endpoint, not under the REST base path. */
    private const SOAP_PATH = '/soap/';

    /** @var array<int, CavokClient> */
    private array $clients = [];

    /** @var array<int, array<string, mixed>> */
    private array $configurations = [];

    /** @var string[] absolute paths of temp files to remove on shutdown */
    private array $transientFiles = [];

    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly CavokClientFactory $clientFactory,
        private readonly Registry $registry,
        private readonly FrontendInterface $folderCache,
        private readonly FrontendInterface $fileCache,
    ) {
    }

    public function __destruct()
    {
        foreach ($this->transientFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Register a storage's driver configuration (called from the driver, since FAL uses no DI).
     *
     * @param array<string, mixed> $configuration
     */
    public function setConfiguration(int $storageUid, array $configuration): void
    {
        // A changed configuration must invalidate the client built from the old one.
        if (($this->configurations[$storageUid] ?? null) !== $configuration) {
            unset($this->clients[$storageUid]);
        }
        $this->configurations[$storageUid] = $configuration;
    }

    /**
     * An authorized client for the storage.
     *
     * @throws CavokConfigurationException when the storage is not configured
     */
    public function getClientForStorage(int $storageUid): CavokClient
    {
        if (isset($this->clients[$storageUid])) {
            return $this->clients[$storageUid];
        }

        $configuration = $this->getConfiguration($storageUid);
        $client = $this->clientFactory->createFromConfiguration($configuration);

        // Re-use a stored session so a page render costs no login round trip.
        $sessionId = $this->readStoredSession($storageUid);
        if ($sessionId !== null) {
            $client->setSessionId($sessionId);
        } else {
            $this->login($client, $storageUid);
        }

        return $this->clients[$storageUid] = $client;
    }

    /**
     * Run an API call, re-authorizing once on rejection — Cavok gives no expiry hint. Every read goes
     * through here; public so the premium extension's repositories share the same session handling.
     *
     * @template T
     * @param callable(CavokClient): T $operation
     * @return T
     */
    public function withClient(int $storageUid, callable $operation): mixed
    {
        $client = $this->getClientForStorage($storageUid);
        try {
            return $operation($client);
        } catch (NotAuthorizedException) {
            $this->forgetSession($storageUid);
            $this->login($client, $storageUid);
            return $operation($client);
        }
    }

    private function login(CavokClient $client, int $storageUid): void
    {
        try {
            $client->authorize();
        } catch (NotAuthorizedException $e) {
            throw new NotAuthorizedException(
                sprintf('Cavok login failed for storage %d — check user name and password.', $storageUid),
                1752671000,
                $e
            );
        }
        $this->storeSession($storageUid, (string)$client->getSessionId());
    }

    private function readStoredSession(int $storageUid): ?string
    {
        $validUntil = CavokUtility::toInt($this->registry->get(self::REGISTRY_NAMESPACE, $this->sessionValidKey($storageUid), 0));
        if ($validUntil < time()) {
            return null;
        }
        $sessionId = $this->registry->get(self::REGISTRY_NAMESPACE, $this->sessionKey($storageUid));
        return is_string($sessionId) && $sessionId !== '' ? $sessionId : null;
    }

    private function storeSession(int $storageUid, string $sessionId): void
    {
        // Registry, not cache: a cache:flush must not force re-authentication.
        $this->registry->set(self::REGISTRY_NAMESPACE, $this->sessionKey($storageUid), $sessionId);
        $this->registry->set(
            self::REGISTRY_NAMESPACE,
            $this->sessionValidKey($storageUid),
            time() + self::SESSION_LIFETIME
        );
    }

    private function forgetSession(int $storageUid): void
    {
        $this->registry->remove(self::REGISTRY_NAMESPACE, $this->sessionKey($storageUid));
        $this->registry->remove(self::REGISTRY_NAMESPACE, $this->sessionValidKey($storageUid));
    }

    private function sessionKey(int $storageUid): string
    {
        return sprintf('sessionForStorage%d', $storageUid);
    }

    private function sessionValidKey(int $storageUid): string
    {
        return sprintf('sessionForStorage%dValidUntil', $storageUid);
    }

    /**
     * @return array<string, mixed>
     * @throws CavokConfigurationException
     */
    private function getConfiguration(int $storageUid): array
    {
        if (isset($this->configurations[$storageUid])) {
            return $this->configurations[$storageUid];
        }

        // Consumers outside the driver (commands, browser) have no driver to register the config.
        $storage = $this->storageRepository->findByUid($storageUid);
        if ($storage === null) {
            throw new CavokConfigurationException(
                sprintf('File storage %d does not exist.', $storageUid),
                1752671001
            );
        }

        $configuration = $storage->getConfiguration();
        /** @var array<string, mixed> $configuration */
        return $this->configurations[$storageUid] = $configuration;
    }

    /**
     * Sub folders of a folder, normalized.
     *
     * @return array<int, CavokFolder>
     */
    public function getSubFolders(int $storageUid, string $folderId): array
    {
        $cacheKey = $this->cacheKey('dirs', $storageUid, $folderId);
        $cached = $this->folderCache->get($cacheKey);
        if (is_array($cached)) {
            /** @var array<int, CavokFolder> $cached */
            return $cached;
        }

        $apiId = $folderId === CavokUtility::ROOT_FOLDER_ID
            ? (string)$this->getRootDirectoryId($storageUid)
            : $folderId;

        $raw = $this->withClient($storageUid, static fn (CavokClient $c): array => $c->directory()->getSubDirectories($apiId));

        $folders = [];
        foreach ($raw as $dir) {
            $folder = $this->normalizeFolder($dir);
            if ($folder === null) {
                continue;
            }
            $folders[] = $folder;
            // Warm the detail cache for the folderExists()/info storm that follows a listing.
            $this->setFolderDetails($storageUid, $folder['id'], $folder);
        }

        $this->folderCache->set($cacheKey, $folders, [$this->getCacheTag($storageUid)]);
        return $folders;
    }

    /**
     * Details of one folder.
     *
     * @return CavokFolder|null
     */
    public function getFolder(int $storageUid, string $folderId): ?array
    {
        if ($folderId === CavokUtility::ROOT_FOLDER_ID) {
            return [
                'id' => CavokUtility::ROOT_FOLDER_ID,
                'name' => 'Cavok',
                'parentId' => '',
                'path' => '/',
                'isEmpty' => false,
            ];
        }

        $cacheKey = $this->cacheKey('dir', $storageUid, $folderId);
        $cached = $this->folderCache->get($cacheKey);
        if (is_array($cached)) {
            /** @var CavokFolder $cached */
            return $cached;
        }
        if ($cached === false && $this->folderCache->has($cacheKey)) {
            return null;
        }

        $raw = $this->withClient($storageUid, static fn (CavokClient $c): ?array => $c->directory()->get($folderId));
        $folder = $raw !== null ? $this->normalizeFolder($raw) : null;

        // Cache the negative result too — FAL probes for non-existent folders a lot.
        $this->folderCache->set($cacheKey, $folder ?? false, [$this->getCacheTag($storageUid)]);
        return $folder;
    }

    /**
     * @param array<string, mixed> $folder
     */
    private function setFolderDetails(int $storageUid, string $folderId, array $folder): void
    {
        $this->folderCache->set(
            $this->cacheKey('dir', $storageUid, $folderId),
            $folder,
            [$this->getCacheTag($storageUid)]
        );
    }

    /**
     * @param array<mixed> $dir raw TreeDir
     * @return CavokFolder|null
     */
    private function normalizeFolder(array $dir): ?array
    {
        if (!isset($dir['dirID'])) {
            return null;
        }
        return [
            'id' => CavokUtility::toString($dir['dirID']),
            'name' => CavokUtility::toString($dir['dirName'] ?? ''),
            'parentId' => CavokUtility::toString($dir['parentID'] ?? '0', '0'),
            'path' => CavokUtility::toString($dir['unixPath'] ?? ''),
            'isEmpty' => (bool)($dir['isEmpty'] ?? false),
        ];
    }

    /** The Cavok directory id the storage root maps to; 0 is Cavok's "list top level" pseudo id, used when no root is configured. */
    public function getRootDirectoryId(int $storageUid): string
    {
        $configured = trim(CavokUtility::toString($this->getConfiguration($storageUid)['rootFolder'] ?? ''));
        return $configured !== '' ? $configured : '0';
    }

    /**
     * All assets of a folder, normalized. One API round trip per page.
     *
     * @return array<int, CavokFile>
     */
    public function getFilesInFolder(int $storageUid, string $folderId, bool $recursive = false): array
    {
        $cacheKey = $this->cacheKey('files', $storageUid, $folderId . ($recursive ? ':r' : ''));
        $cached = $this->fileCache->get($cacheKey);
        if (is_array($cached)) {
            /** @var array<int, CavokFile> $cached */
            return $cached;
        }

        $apiId = $folderId === CavokUtility::ROOT_FOLDER_ID
            ? $this->getRootDirectoryId($storageUid)
            : $folderId;

        // The root pseudo id 0 lists directories, not assets.
        if ($apiId === '0') {
            $this->fileCache->set($cacheKey, [], [$this->getCacheTag($storageUid)]);
            return [];
        }

        $raw = $this->withClient(
            $storageUid,
            static fn (CavokClient $c): array => $c->search()->allInDirectory($apiId, $recursive, 100, Search::DATA_ALL)
        );

        $files = [];
        foreach ($raw as $asset) {
            $file = $this->normalizeFile($asset);
            if ($file === null) {
                continue;
            }
            $files[] = $file;
            // Cache warming: the indexer asks for every file's info right after this call.
            $this->setFileDetails($storageUid, $file['id'], $file);
        }

        $this->fileCache->set($cacheKey, $files, [$this->getCacheTag($storageUid)]);
        return $files;
    }

    /**
     * Full-text search across the instance, normalized and paged. Fetches one extra asset so the
     * browser can tell whether a next page exists, keeping paging identical to a folder listing.
     *
     * @return array<int, CavokFile>
     */
    public function searchAssets(int $storageUid, string $text, int $page, int $pageSize): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $page = max(1, $page);
        $cacheKey = $this->cacheKey('search', $storageUid, sprintf('%s:%d:%d', $text, $page, $pageSize));
        $cached = $this->fileCache->get($cacheKey);
        if (is_array($cached)) {
            /** @var array<int, CavokFile> $cached */
            return $cached;
        }

        $result = $this->withClient(
            $storageUid,
            static fn (CavokClient $c): array => $c->search()->byText($text, $page, $pageSize, Search::ITEM_ALL, Search::SORT_NAME, true, Search::DATA_ALL)
        );

        $files = [];
        foreach ($result['assets'] as $asset) {
            $file = $this->normalizeFile($asset);
            if ($file === null) {
                continue;
            }
            $files[] = $file;
            $this->setFileDetails($storageUid, $file['id'], $file);
        }

        $this->fileCache->set($cacheKey, $files, [$this->getCacheTag($storageUid)]);
        return $files;
    }

    /** Assets shown per page in the element browser. */
    public function getPageSize(int $storageUid): int
    {
        $value = CavokUtility::toInt($this->getConfiguration($storageUid)['pageSize'] ?? 0);
        return $value > 0 ? $value : 50;
    }

    /** How many folder levels the element browser walks — one API call per folder. */
    public function getBrowserFolderDepth(int $storageUid): int
    {
        $value = CavokUtility::toInt($this->getConfiguration($storageUid)['browserFolderDepth'] ?? 0);
        return $value > 0 ? $value : 4;
    }

    /**
     * Details of a single asset.
     *
     * @return CavokFile|null
     */
    public function getFile(int $storageUid, string $assetId): ?array
    {
        $cacheKey = $this->cacheKey('file', $storageUid, $assetId);
        $cached = $this->fileCache->get($cacheKey);
        if (is_array($cached)) {
            /** @var CavokFile $cached */
            return $cached;
        }
        if ($cached === false && $this->fileCache->has($cacheKey)) {
            return null;
        }

        $raw = $this->withClient(
            $storageUid,
            static fn (CavokClient $c): ?array => $c->asset()->get($assetId, 'TDALL')
        );
        $file = $raw !== null ? $this->normalizeFile($raw) : null;

        $this->fileCache->set($cacheKey, $file ?? false, [$this->getCacheTag($storageUid)]);
        return $file;
    }

    /**
     * @param CavokFile $file
     */
    public function setFileDetails(int $storageUid, string $assetId, array $file): void
    {
        $this->fileCache->set(
            $this->cacheKey('file', $storageUid, $assetId),
            $file,
            [$this->getCacheTag($storageUid)]
        );
    }

    /**
     * Turn a raw TreeData into the shape the driver consumes.
     *
     * @param array<mixed> $asset
     * @return CavokFile|null
     */
    private function normalizeFile(array $asset): ?array
    {
        $base = $asset['base'] ?? null;
        if (!is_array($base) || !isset($base['id'])) {
            return null;
        }

        $name = CavokUtility::toString($base['name'] ?? '');
        $metadata = $this->collectSystemMetadata($asset);
        $icon = is_array($asset['icon'] ?? null) ? $asset['icon'] : [];
        $categoryIds = [];
        foreach ((array)($asset['categoryIDs'] ?? []) as $categoryId) {
            $categoryIds[] = CavokUtility::toString($categoryId);
        }

        return [
            'id' => CavokUtility::toString($base['id']),
            'name' => $name,
            'extension' => CavokUtility::toString($base['ext'] ?? pathinfo($name, PATHINFO_EXTENSION)),
            'folderId' => CavokUtility::toString($base['dirID'] ?? ''),
            'path' => CavokUtility::toString($base['unixPath'] ?? ''),
            // base.lmt is the filesystem mtime, always present — no metadata lookup needed.
            'mtime' => CavokUtility::toInt($base['lmt'] ?? $base['lastChange'] ?? 0),
            'ctime' => CavokUtility::toInt($base['lastChange'] ?? $base['lmt'] ?? 0),
            'size' => $metadata['size'] ?? 0,
            'thumbnailUrl' => CavokUtility::toString($icon['thumbnailURL'] ?? ''),
            'categoryIds' => $categoryIds,
        ];
    }

    /**
     * Pull the file size out of whichever metadata variant carries it — which view variant holds
     * SYSTEM/8 (FILESIZE) depends on the instance, so scan them all rather than betting on one.
     *
     * @param array<mixed> $asset
     * @return array{size?: int}
     */
    private function collectSystemMetadata(array $asset): array
    {
        $result = [];
        foreach ((array)($asset['assetMetadata'] ?? []) as $entries) {
            foreach ((array)$entries as $entry) {
                if (!is_array($entry) || ($entry['metaClass'] ?? '') !== 'SYSTEM') {
                    continue;
                }
                $value = $this->decodeFirstValue($entry);
                if ($value === null) {
                    continue;
                }
                if (CavokUtility::toString($entry['metaID'] ?? '') === (string)CavokUtility::META_ID_FILESIZE) {
                    $result['size'] = (int)$value;
                    return $result;
                }
            }
        }
        return $result;
    }

    /**
     * @param array<mixed> $entry
     */
    private function decodeFirstValue(array $entry): ?string
    {
        foreach ((array)($entry['metaValue'] ?? []) as $value) {
            $decoded = base64_decode(CavokUtility::toString($value), true);
            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }
        return null;
    }

    /**
     * Fetch the DAM's thumbnail of an asset. Cavok returns `icon.thumbnailURL` relative to its SOAP
     * endpoint with the session id baked in, so the URL is rebuilt against the current session here
     * and never handed to a browser — there it would 404 and expose the API session.
     *
     * @return array{contentType: string, body: string}|null null when the asset has no thumbnail
     */
    public function getThumbnail(int $storageUid, string $assetId): ?array
    {
        $file = $this->getFile($storageUid, $assetId);
        if ($file === null || $file['thumbnailUrl'] === '') {
            return null;
        }

        $parts = parse_url($file['thumbnailUrl']);
        $path = ltrim((string)($parts['path'] ?? ''), '/');
        if ($path === '') {
            return null;
        }
        $query = (string)($parts['query'] ?? '');
        $host = (string)($parts['host'] ?? '');
        $origin = $host !== '' ? (string)($parts['scheme'] ?? 'https') . '://' . $host . '/' : null;

        return $this->withClient($storageUid, function (CavokClient $client) use ($assetId, $path, $query, $origin): ?array {
            // The cached URL carries the session that listed the folder; only the current one is valid. Edited
            // as a string on purpose: parse_str() would collapse Cavok's repeated "param=" arguments.
            $sid = 'sid=' . rawurlencode((string)$client->getSessionId());
            $query = preg_match('/(^|&)sid=/', $query) === 1
                ? (string)preg_replace('/(^|&)sid=[^&]*/', '$1' . $sid, $query, 1)
                : $sid . ($query !== '' ? '&' . $query : '');
            $url = ($origin ?? $this->soapBaseUrl($client)) . $path . '?' . $query;

            $response = $client->getHttpClient()->request('GET', $url, ['http_errors' => false]);
            $status = $response->getStatusCode();
            $contentType = $response->getHeaderLine('Content-Type');

            if ($status === 200 && str_starts_with($contentType, 'image/')) {
                return ['contentType' => $contentType, 'body' => (string)$response->getBody()];
            }
            if ($status === 500) {
                // A stale session answers with a SOAP fault; withClient() re-logs in and retries once.
                throw new NotAuthorizedException(
                    sprintf('Cavok rejected the thumbnail request for asset %s (HTTP 500).', $assetId),
                    1752671005
                );
            }
            return null;
        });
    }

    /** `https://host/rest/` → `https://host/soap/` */
    private function soapBaseUrl(CavokClient $client): string
    {
        $baseUri = $client->getOptions()->getBaseUri();
        $scheme = (string)(parse_url($baseUri, PHP_URL_SCHEME) ?: 'https');
        $host = (string)parse_url($baseUri, PHP_URL_HOST);
        $port = parse_url($baseUri, PHP_URL_PORT);

        return $scheme . '://' . $host . (is_int($port) ? ':' . $port : '') . self::SOAP_PATH;
    }

    /** Download an asset to a temporary file (removed when this repository is destroyed) and return its path. */
    public function getFileForLocalProcessing(int $storageUid, string $assetId): string
    {
        $file = $this->getFile($storageUid, $assetId);
        if ($file === null) {
            throw new FileDoesNotExistException(
                sprintf('Cavok asset %s does not exist.', $assetId),
                1752671004
            );
        }

        $extension = $file['extension'] !== '' ? $file['extension'] : 'bin';
        $temporaryPath = GeneralUtility::tempnam('cavok_', '.' . $extension);

        $response = $this->withClient(
            $storageUid,
            static fn (CavokClient $c) => $c->asset()->download($assetId)
        );

        // Stream rather than buffer — DAM originals get large.
        $source = $response->getBody()->detach();
        $target = fopen($temporaryPath, 'wb');
        if ($source === null || $target === false) {
            throw new RuntimeException(
                sprintf('Could not open a stream to download Cavok asset %s.', $assetId),
                1752671002
            );
        }
        stream_copy_to_stream($source, $target);
        fclose($target);

        if (!is_file($temporaryPath) || filesize($temporaryPath) === 0) {
            throw new RuntimeException(
                sprintf('Downloading Cavok asset %s produced no data.', $assetId),
                1752671003
            );
        }

        // Let FAL's change detection see the DAM's modification time.
        if ($file['mtime'] > 0) {
            touch($temporaryPath, $file['mtime']);
        }

        $this->transientFiles[] = $temporaryPath;
        return $temporaryPath;
    }

    public function getCacheTag(int $storageUid): string
    {
        return sprintf(self::CACHE_TAG_BLUEPRINT, $storageUid);
    }

    /** Drop everything cached for a storage — call after every write, since Cavok applies mutations asynchronously. */
    public function flushCache(int $storageUid): void
    {
        $tag = $this->getCacheTag($storageUid);
        $this->folderCache->flushByTags([$tag]);
        $this->fileCache->flushByTags([$tag]);
    }

    private function cacheKey(string $type, int $storageUid, string $identifier): string
    {
        return sha1(sprintf('%s|%d|%s', $type, $storageUid, $identifier));
    }
}
