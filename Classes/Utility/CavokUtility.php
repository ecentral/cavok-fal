<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Utility;

use InvalidArgumentException;
use Stringable;

/**
 * Combined identifiers for the Cavok storage: since Cavok has ids, not paths, kind and id are
 * encoded into one opaque string — `folder<>17782`, `asset<>39507`, `folder<>root`. The `<>`
 * separator is safe because FAL uses ":" and "/" and Cavok ids are numeric.
 */
final class CavokUtility
{
    public const SCHEME_FOLDER = 'folder';
    public const SCHEME_ASSET = 'asset';
    public const SPLIT_CHARACTER = '<>';

    /** Id of the synthetic root folder, which maps to whatever the storage mounts. */
    public const ROOT_FOLDER_ID = 'root';

    /** Cavok's SYSTEM metadata id for the file size (FILESIZE) — a system default, not instance-specific. */
    public const META_ID_FILESIZE = 8;

    public static function isValidCombinedIdentifier(string $combinedIdentifier): bool
    {
        return count(explode(self::SPLIT_CHARACTER, $combinedIdentifier)) === 2;
    }

    public static function isFolder(string $scheme): bool
    {
        return $scheme === self::SCHEME_FOLDER;
    }

    /** True when the identifier is a well-formed asset identifier (asset<>id). */
    public static function isAsset(string $combinedIdentifier): bool
    {
        return self::isValidCombinedIdentifier($combinedIdentifier)
            && self::getSchemeFromCombinedIdentifier($combinedIdentifier) === self::SCHEME_ASSET;
    }

    /**
     * @return array{scheme: string, identifier: string}
     * @throws InvalidArgumentException
     */
    public static function splitCombinedIdentifier(string $combinedIdentifier): array
    {
        if (!self::isValidCombinedIdentifier($combinedIdentifier)) {
            throw new InvalidArgumentException(
                'Invalid combined identifier given: ' . $combinedIdentifier,
                1752672000
            );
        }
        /** @var array{scheme: string, identifier: string} $parts */
        $parts = array_combine(
            ['scheme', 'identifier'],
            explode(self::SPLIT_CHARACTER, $combinedIdentifier)
        );
        return $parts;
    }

    public static function buildCombinedIdentifier(string $scheme, string $id): string
    {
        return $scheme . self::SPLIT_CHARACTER . $id;
    }

    public static function getSchemeFromCombinedIdentifier(string $combinedIdentifier): string
    {
        return self::splitCombinedIdentifier($combinedIdentifier)['scheme'];
    }

    public static function getIdFromCombinedIdentifier(string $combinedIdentifier): string
    {
        return self::splitCombinedIdentifier($combinedIdentifier)['identifier'];
    }

    public static function getRootFolderIdentifier(): string
    {
        return self::buildCombinedIdentifier(self::SCHEME_FOLDER, self::ROOT_FOLDER_ID);
    }

    public static function buildFolderIdentifier(string $dirId): string
    {
        return self::buildCombinedIdentifier(self::SCHEME_FOLDER, $dirId);
    }

    public static function buildAssetIdentifier(string $assetId): string
    {
        return self::buildCombinedIdentifier(self::SCHEME_ASSET, $assetId);
    }

    /** Scalar-safe string cast for values coming from configuration arrays and API payloads. */
    public static function toString(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value) || is_bool($value) || $value instanceof Stringable) {
            return (string)$value;
        }

        return $default;
    }

    /** Scalar-safe int cast; non-numeric input yields the default. */
    public static function toInt(mixed $value, int $default = 0): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return (int)$value;
        }

        return is_numeric($value) ? (int)$value : $default;
    }

    /** Scalar-safe float cast; non-numeric input yields the default. */
    public static function toFloat(mixed $value, float $default = 0.0): float
    {
        return is_numeric($value) ? (float)$value : $default;
    }
}
