<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Command;

use Fairway\Cavok\Domain\Repository\CavokRepository;
use Fairway\Cavok\Resource\Driver\CavokDriver;
use Fairway\Cavok\Utility\CavokUtility;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;

/**
 * Check that the configured Cavok storages can talk to the API, and show what they see.
 *
 * Usage: ddev typo3 cavok:test [<storageUid>]
 */
class TestConnectionCommand extends Command
{
    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly CavokRepository $cavokRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Test the connection to the Cavok DAM REST API.');
        $this->addArgument(
            'storage',
            InputArgument::OPTIONAL,
            'UID of the Cavok file storage to test. Omit to test all Cavok storages.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $storages = $this->resolveStorages($input);

        if ($storages === []) {
            $io->warning('No Cavok storage found. Create one in the backend: List > page ID 0 > New > File Storage.');
            return Command::FAILURE;
        }

        $failures = 0;
        foreach ($storages as $storage) {
            if (!$this->reportStorage($io, $storage)) {
                $failures++;
            }
        }

        return $failures === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return ResourceStorage[]
     */
    private function resolveStorages(InputInterface $input): array
    {
        $storageUid = $input->getArgument('storage');
        if ($storageUid !== null) {
            $storage = $this->storageRepository->findByUid(CavokUtility::toInt($storageUid));
            return $storage !== null ? [$storage] : [];
        }
        return $this->storageRepository->findByStorageType(CavokDriver::DRIVER_NAME);
    }

    private function reportStorage(SymfonyStyle $io, ResourceStorage $storage): bool
    {
        $io->section(sprintf('Storage %d: %s', $storage->getUid(), $storage->getName()));
        $configuration = $storage->getConfiguration();

        $io->definitionList(
            ['API URL' => CavokUtility::toString($configuration['apiUrl'] ?? '-', '-')],
            ['Username' => CavokUtility::toString($configuration['apiUsername'] ?? '-', '-')],
            ['Password' => trim(CavokUtility::toString($configuration['apiPassword'] ?? '')) !== '' ? '*** (set)' : '(empty)'],
            ['Language ID' => CavokUtility::toString($configuration['languageId'] ?? '-', '-')],
            ['Root folder' => trim(CavokUtility::toString($configuration['rootFolder'] ?? '')) ?: '(all)'],
        );

        try {
            // getClientForStorage() throws NotAuthorizedException when the login is rejected.
            $client = $this->cavokRepository->getClientForStorage($storage->getUid());
            $io->success(sprintf('Login successful. Session ID: %s', (string)$client->getSessionId()));

            $folders = $this->cavokRepository->getSubFolders($storage->getUid(), CavokUtility::ROOT_FOLDER_ID);
            $io->writeln(sprintf('<info>%d root folder(s):</info>', count($folders)));
            $rows = [];
            foreach ($folders as $folder) {
                $files = $this->cavokRepository->getFilesInFolder($storage->getUid(), $folder['id']);
                $rows[] = [$folder['id'], $folder['name'], count($files), $folder['path']];
            }
            if ($rows !== []) {
                $io->table(['dirID', 'Name', 'Assets', 'Path'], $rows);
            }
            return true;
        } catch (Throwable $e) {
            $io->error(sprintf('%s: %s', $e::class, $e->getMessage()));
            return false;
        }
    }
}
