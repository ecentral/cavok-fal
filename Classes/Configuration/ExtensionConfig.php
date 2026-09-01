<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Configuration;

use Fairway\Cavok\Utility\CavokUtility;
use Throwable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Global defaults from the extension configuration (ext_conf_template.txt); a storage's FlexForm wins per field.
 * Browser-only knobs (page size, folder depth) live here alone, being non-per-storage concerns.
 */
final class ExtensionConfig
{
    public const EXTENSION_KEY = 'cavok';

    /** Fields a storage's FlexForm may inherit from the global configuration. */
    private const INHERITABLE = ['apiUrl', 'apiUsername', 'apiPassword', 'languageId', 'rootFolder', 'timeout'];

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        try {
            $configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::EXTENSION_KEY);
        } catch (Throwable) {
            // No extension configuration yet (fresh install) is not an error.
            return [];
        }

        if (!is_array($configuration)) {
            return [];
        }

        /** @var array<string, mixed> $configuration */
        return $configuration;
    }

    /**
     * Merge global defaults under a storage's FlexForm: a set field wins, an empty one falls back to the default.
     *
     * @param array<string, mixed> $flexForm
     * @return array<string, mixed>
     */
    public static function mergeStorageConfiguration(array $flexForm): array
    {
        $defaults = self::all();
        $merged = $flexForm;

        foreach (self::INHERITABLE as $field) {
            $flexValue = trim(CavokUtility::toString($flexForm[$field] ?? ''));
            $default = trim(CavokUtility::toString($defaults[$field] ?? ''));
            if ($flexValue === '' && $default !== '') {
                $merged[$field] = $defaults[$field];
            }
        }

        return $merged;
    }

    public static function pageSize(): int
    {
        $value = CavokUtility::toInt(self::all()['pageSize'] ?? 0);
        return $value > 0 ? $value : 50;
    }

    public static function browserFolderDepth(): int
    {
        $value = CavokUtility::toInt(self::all()['browserFolderDepth'] ?? 0);
        return $value > 0 ? $value : 4;
    }
}
