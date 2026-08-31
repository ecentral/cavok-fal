<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Form\Container;

use Fairway\Cavok\Browser\CavokAssetBrowser;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Form\Container\FilesControlContainer as CoreFilesControlContainer;
use TYPO3\CMS\Backend\Form\InlineStackProcessor;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Resource\DefaultUploadFolderResolver;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Adds a "Cavok" button next to the file selectors, wired to the element browser via t3js-element-browser.
 * getFileSelectors() is variadic on purpose: v13 gets (configuration, filter), v14 (inlineStructure, configuration, filter).
 */
class FilesControlContainer extends CoreFilesControlContainer
{
    /** The core declares this private, so it is repeated here. */
    protected const FILE_REFERENCE_TABLE = 'sys_file_reference';

    public function __construct(
        IconFactory $iconFactory,
        /** The core keeps its own processor private, so it is captured again here. */
        protected InlineStackProcessor $stackProcessor,
        EventDispatcherInterface $eventDispatcher,
        OnlineMediaHelperRegistry $onlineMediaHelperRegistry,
        DefaultUploadFolderResolver $defaultUploadFolderResolver,
        HashService $hashService,
    ) {
        parent::__construct(
            $iconFactory,
            $this->stackProcessor,
            $eventDispatcher,
            $onlineMediaHelperRegistry,
            $defaultUploadFolderResolver,
            $hashService,
        );
    }

    /**
     * v13 passes (array $inlineConfiguration, FileExtensionFilter), v14 (array $inlineStructure,
     * array $inlineConfiguration, FileExtensionFilter) — untyped variadic so one class fits both.
     *
     * @param mixed ...$arguments
     *
     * @return array<int, string>
     */
    protected function getFileSelectors(...$arguments): array
    {
        $selectors = parent::getFileSelectors(...$arguments);
        /** @var array<int, string> $selectors */

        $inlineStructure = count($arguments) >= 3 && is_array($arguments[0]) ? $arguments[0] : null;
        $inlineConfiguration = count($arguments) >= 3 ? ($arguments[1] ?? null) : ($arguments[0] ?? null);

        if (!is_array($inlineConfiguration)) {
            return $selectors;
        }

        $parameterArray = is_array($this->data['parameterArray'] ?? null) ? $this->data['parameterArray'] : [];
        $fieldConf = is_array($parameterArray['fieldConf'] ?? null) ? $parameterArray['fieldConf'] : [];
        $children = is_countable($fieldConf['children'] ?? null) ? $fieldConf['children'] : [];

        if (CavokUtility::toInt($inlineConfiguration['maxitems'] ?? 0) <= count($children)) {
            return $selectors;
        }

        foreach (GeneralUtility::makeInstance(StorageRepository::class)->findAll() as $storage) {
            if ($storage->getDriverType() !== CavokDriver::DRIVER_NAME || $storage->getUid() <= 0) {
                continue;
            }

            $selectors[] = $this->renderCavokButton(
                $inlineConfiguration,
                $inlineStructure,
                $storage->getUid(),
                $storage->getName(),
            );
        }

        return $selectors;
    }

    /**
     * @param array<string, mixed> $inlineConfiguration
     * @param array<mixed>|null $inlineStructure
     */
    protected function renderCavokButton(
        array $inlineConfiguration,
        ?array $inlineStructure,
        int $storageUid,
        string $storageName,
    ): string {
        $allowed = CavokUtility::toString($inlineConfiguration['allowed'] ?? '');
        $objectPrefix = $this->domObjectIdPrefix($inlineStructure) . '-' . self::FILE_REFERENCE_TABLE;
        $browserParams = '|||' . $allowed . '|' . $objectPrefix . '|' . $storageUid;
        $title = sprintf(
            $this->getLanguageService()->sL(CavokAssetBrowser::LANG_FILE . ':formEngine.selectFrom'),
            $storageName,
        );

        return sprintf(
            '<button type="button" class="btn btn-default t3js-element-browser" data-mode="%s" data-params="%s" title="%s">%s</button>',
            CavokAssetBrowser::IDENTIFIER,
            htmlspecialchars($browserParams),
            htmlspecialchars($title),
            htmlspecialchars($title),
        );
    }

    /**
     * @param array<mixed>|null $inlineStructure
     */
    protected function domObjectIdPrefix(?array $inlineStructure): string
    {
        $pid = CavokUtility::toInt($this->data['inlineFirstPid'] ?? 0);

        if ($inlineStructure !== null && method_exists($this->stackProcessor, 'getDomObjectIdPrefixFromStructure')) {
            return CavokUtility::toString($this->stackProcessor->getDomObjectIdPrefixFromStructure($inlineStructure, $pid));
        }

        return CavokUtility::toString($this->stackProcessor->getCurrentStructureDomObjectIdPrefix($pid));
    }
}
