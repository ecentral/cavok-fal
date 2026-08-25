<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Fairway\Cavok\Configuration\ExtensionConfig;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Type\Map;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Allow the backend CSP to load asset-browser thumbnails from the Cavok hosts (read from the configured
 * storages and global config, not hardcoded). A parent-domain wildcard is added too, since Cavok serves
 * binaries from sibling hosts (demo.cavok.pro -> demo2.cavok.pro).
 */
$sources = (static function (): array {
    $baseUrls = [];

    $globalUrl = trim(CavokUtility::toString(ExtensionConfig::all()['apiUrl'] ?? ''));
    if ($globalUrl !== '') {
        $baseUrls[] = $globalUrl;
    }

    try {
        foreach (GeneralUtility::makeInstance(StorageRepository::class)->findByStorageType(CavokDriver::DRIVER_NAME) as $storage) {
            $url = trim((string)($storage->getConfiguration()['apiUrl'] ?? ''));
            if ($url !== '') {
                $baseUrls[] = $url;
            }
        }
    } catch (\Throwable) {
        // No database yet (install tool) — the global default alone will do.
    }

    $sources = [];
    foreach ($baseUrls as $url) {
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            continue;
        }

        $sources[$scheme . '://' . $host] = true;

        // Wildcard the parent domain for sibling hosts, but only with a real domain left, so we never emit "*.pro".
        $labels = explode('.', $host);
        if (count($labels) >= 3) {
            $parent = implode('.', array_slice($labels, 1));
            $sources[$scheme . '://*.' . $parent] = true;
        }
    }

    return array_keys($sources);
})();

if ($sources === []) {
    return Map::fromEntries();
}

$mutations = [];
foreach ($sources as $source) {
    try {
        $uri = new UriValue($source);
    } catch (\Throwable) {
        continue;
    }
    $mutations[] = new Mutation(MutationMode::Extend, Directive::ImgSrc, $uri);
    $mutations[] = new Mutation(MutationMode::Extend, Directive::ConnectSrc, $uri);
}

if ($mutations === []) {
    return Map::fromEntries();
}

return Map::fromEntries([
    Scope::backend(),
    new MutationCollection(...$mutations),
]);
