<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Controller\Backend;

use Fairway\Cavok\Utility\CavokUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Turns an asset picked in the browser into an indexed sys_file record and returns
 * its uid, which the JavaScript hands to FormEngine.
 */
class CavokAssetBrowserController
{
    public function importFile(ServerRequestInterface $request): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $parameters = is_array($parsedBody) && $parsedBody !== [] ? $parsedBody : $request->getQueryParams();
        $identifier = CavokUtility::toString($parameters['identifier'] ?? '');
        $storageUid = CavokUtility::toInt($parameters['storageUid'] ?? 0);

        if ($identifier === '' || !CavokUtility::isAsset($identifier)) {
            return new JsonResponse(['error' => 'No valid Cavok asset identifier given.'], 400);
        }

        $storage = GeneralUtility::makeInstance(StorageRepository::class)->findByUid($storageUid);

        if ($storage === null) {
            return new JsonResponse(['error' => 'Unknown storage.'], 400);
        }

        try {
            $file = $storage->getFile($identifier);
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 400);
        }

        if (!$file instanceof File) {
            return new JsonResponse(['error' => 'Asset could not be indexed.'], 400);
        }

        return new JsonResponse([
            'fileUid' => $file->getUid(),
            'fileName' => $file->getName(),
        ]);
    }
}
