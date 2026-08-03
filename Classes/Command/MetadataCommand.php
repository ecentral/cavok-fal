<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Command;

use Fairway\Cavok\Resource\Driver\CavokDriver;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Index\Indexer;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Re-runs metadata extraction for the already indexed files of Cavok storages, so a
 * later-added metadata field lands in sys_file_metadata without re-indexing.
 */
class MetadataCommand extends Command
{
    protected function configure(): void
    {
        $this->setDescription('Re-run metadata extraction for all indexed files of Cavok storages.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        $updated = 0;

        foreach ($this->cavokStorages() as $storage) {
            $indexer = GeneralUtility::makeInstance(Indexer::class, $storage);

            foreach ($this->fileUidsOfStorage($storage->getUid()) as $fileUid) {
                try {
                    $indexer->extractMetaData($resourceFactory->getFileObject($fileUid));
                    ++$updated;
                } catch (\Throwable $exception) {
                    $io->warning(sprintf('File %d: %s', $fileUid, $exception->getMessage()));
                }
            }
        }

        $io->success(sprintf('Metadata extracted for %d file(s).', $updated));

        return Command::SUCCESS;
    }

    /**
     * @return list<ResourceStorage>
     */
    protected function cavokStorages(): array
    {
        $storages = [];

        foreach (GeneralUtility::makeInstance(StorageRepository::class)->findAll() as $storage) {
            if ($storage->getDriverType() === CavokDriver::DRIVER_NAME) {
                $storages[] = $storage;
            }
        }

        return $storages;
    }

    /**
     * @return list<int>
     */
    protected function fileUidsOfStorage(int $storageUid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('sys_file');

        $rows = $queryBuilder
            ->select('uid')
            ->from('sys_file')
            ->where($queryBuilder->expr()->eq('storage', $queryBuilder->createNamedParameter($storageUid)))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(intval(...), $rows);
    }
}
