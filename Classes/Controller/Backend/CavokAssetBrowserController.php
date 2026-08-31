<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Controller\Backend;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Utility\CavokUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Turns an asset picked in the browser into an indexed sys_file record and returns
 * its uid, which the JavaScript hands to FormEngine. Also serves the browser's thumbnails,
 * which Cavok only hands out against its API session.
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
        } catch (Throwable $exception) {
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

    /**
     * Streams an asset's DAM thumbnail. Cavok's thumbnail URL is relative to its SOAP endpoint and
     * carries the API session id, so it cannot go into an <img> tag; the repository fetches it with
     * the current session and the bytes are passed through here.
     */
    public function thumbnail(ServerRequestInterface $request): ResponseInterface
    {
        $parameters = $request->getQueryParams();
        $identifier = CavokUtility::toString($parameters['identifier'] ?? '');
        $storageUid = CavokUtility::toInt($parameters['storageUid'] ?? 0);

        if ($storageUid <= 0 || $identifier === '' || !CavokUtility::isAsset($identifier)) {
            return new Response('php://temp', 400);
        }

        try {
            $thumbnail = GeneralUtility::makeInstance(CavokRepository::class)->getThumbnail(
                $storageUid,
                CavokUtility::getIdFromCombinedIdentifier($identifier)
            );
        } catch (Throwable) {
            $thumbnail = null;
        }

        if ($thumbnail === null) {
            return new Response('php://temp', 404);
        }

        $response = new Response('php://temp', 200, [
            'Content-Type' => $thumbnail['contentType'],
            // Per backend user only: the route is token-bound, and the DAM's thumbnail rarely changes.
            'Cache-Control' => 'private, max-age=3600',
        ]);
        $response->getBody()->write($thumbnail['body']);

        return $response;
    }
}
