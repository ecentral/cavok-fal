<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

defined('TYPO3') or die();

ExtensionUtility::registerPlugin(
    'Cavok',
    'Status',
    'Cavok: Status / API connection',
    'content-widget-list',
    'plugins',
    'Shows the configured Cavok storages and tests the connection to the Cavok REST API.'
);
