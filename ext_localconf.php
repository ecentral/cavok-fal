<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Fairway\Cavok\Controller\AssetController;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Resource\Metadata\ImageDimensionExtractor;
use TYPO3\CMS\Backend\Form\Container\FilesControlContainer;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Resource\Index\ExtractorRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die();

(static function (): void {
    // Register the Cavok FAL driver.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['registeredDrivers'][CavokDriver::DRIVER_NAME] = [
        'class' => CavokDriver::class,
        'shortName' => CavokDriver::DRIVER_NAME,
        'flexFormDS' => 'FILE:EXT:cavok_fal/Configuration/FlexForm/CavokDriver.xml',
        'label' => 'Cavok DAM',
    ];

    // Width/height for sys_file_metadata: the core measures them only for local storages, and
    // without them the crop editor stays hidden. Descriptive metadata remains a premium feature.
    GeneralUtility::makeInstance(ExtractorRegistry::class)->registerExtractionService(ImageDimensionExtractor::class);

    // Hook the "Cavok" open button into the FormEngine file selectors.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][FilesControlContainer::class] = [
        'className' => \Fairway\Cavok\Form\Container\FilesControlContainer::class,
    ];

    // Status plugin (frontend output).
    ExtensionUtility::configurePlugin(
        'Cavok',
        'Status',
        [AssetController::class => 'status'],
        [AssetController::class => 'status'],
        ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
    );

    // Folder and file information caches. Every Cavok round trip is a remote
    // call, so the driver leans on these heavily.
    foreach (['cavok_folder', 'cavok_file'] as $cacheIdentifier) {
        if (is_array($GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations'][$cacheIdentifier] ?? null)) {
            continue;
        }
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations'][$cacheIdentifier] = [
            'backend' => Typo3DatabaseBackend::class,
            'frontend' => VariableFrontend::class,
            'groups' => ['system', 'cavok'],
            'options' => ['defaultLifetime' => 3600],
        ];
    }
})();
