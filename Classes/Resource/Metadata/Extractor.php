<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Resource\Metadata;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\ExtractorInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Enriches sys_file_metadata for Cavok assets with the DAM's title, description and creator.
 * Image dimensions are left to the core indexer, which measures them from the file.
 */
class Extractor implements ExtractorInterface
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

    public function getPriority(): int
    {
        return 10;
    }

    public function getExecutionPriority(): int
    {
        return 10;
    }

    public function canProcess(File $file): bool
    {
        return CavokUtility::isAsset($file->getIdentifier());
    }

    /**
     * @param array<string, mixed> $previousExtractedData
     *
     * @return array<string, mixed>
     */
    public function extractMetaData(File $file, array $previousExtractedData = []): array
    {
        $repository = GeneralUtility::makeInstance(CavokRepository::class);

        $metadata = $repository->getAssetMetadata(
            $file->getStorage()->getUid(),
            CavokUtility::getIdFromCombinedIdentifier($file->getIdentifier())
        );

        foreach (['title', 'description', 'creator', 'alternative'] as $key) {
            $value = trim((string)($metadata[$key] ?? ''));
            if ($value !== '') {
                $previousExtractedData[$key] = $value;
            }
        }

        $this->addImageDimensions($file, $previousExtractedData);

        return $previousExtractedData;
    }

    /**
     * Cavok exposes no reliable width/height field, so dimensions are read from the file (reusing the
     * request's local copy, no extra download). Skipped when a previous extractor already supplied the size.
     *
     * @param array<string, mixed> $data
     */
    private function addImageDimensions(File $file, array &$data): void
    {
        if (!empty($data['width']) && !empty($data['height'])) {
            return;
        }
        if (!str_starts_with((string)$file->getMimeType(), 'image/')) {
            return;
        }

        try {
            $size = @getimagesize($file->getForLocalProcessing(false));
        } catch (\Throwable) {
            return;
        }

        if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
            $data['width'] = $size[0];
            $data['height'] = $size[1];
        }
    }
}
