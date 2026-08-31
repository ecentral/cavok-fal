<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Fairway\Cavok\Controller\Backend\CavokAssetBrowserController;

return [
    'cavok_import_file' => [
        'path' => '/cavok/import-file',
        'target' => CavokAssetBrowserController::class . '::importFile',
    ],
    'cavok_thumbnail' => [
        'path' => '/cavok/thumbnail',
        'target' => CavokAssetBrowserController::class . '::thumbnail',
    ],
];
