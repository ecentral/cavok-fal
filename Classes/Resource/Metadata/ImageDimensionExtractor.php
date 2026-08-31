<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Resource\Metadata;

use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Throwable;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\ExtractorInterface;
use TYPO3\CMS\Core\Type\File\ImageInfo;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Measures width and height of Cavok images for sys_file_metadata.
 *
 * The core indexer measures dimensions only for the Local driver and expects remote storages to
 * supply them through an extractor. Without them FormEngine hides the crop editor ("No image
 * dimensions could be determined"). This is technical data FAL needs to work, not DAM metadata —
 * title, description and the like stay in fairway/cavok-premium.
 */
class ImageDimensionExtractor implements ExtractorInterface
{
    /**
     * @return array<int, int>
     */
    public function getFileTypeRestrictions(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function getDriverRestrictions(): array
    {
        return [CavokDriver::DRIVER_NAME];
    }

    /** Below the premium extractor, so its values win should it ever provide dimensions too. */
    public function getPriority(): int
    {
        return 5;
    }

    public function getExecutionPriority(): int
    {
        return 20;
    }

    public function canProcess(File $file): bool
    {
        return $file->isImage() && CavokUtility::isAsset($file->getIdentifier());
    }

    /**
     * @param array<string, mixed> $previousExtractedData
     *
     * @return array<string, int>
     */
    public function extractMetaData(File $file, array $previousExtractedData = []): array
    {
        try {
            // Same measurement the core applies to local files; the download is the request's cached local copy.
            $imageInfo = GeneralUtility::makeInstance(ImageInfo::class, $file->getForLocalProcessing(false));
            $width = $imageInfo->getWidth();
            $height = $imageInfo->getHeight();
        } catch (Throwable) {
            return [];
        }

        if ($width <= 0 || $height <= 0) {
            return [];
        }

        return ['width' => $width, 'height' => $height];
    }
}
