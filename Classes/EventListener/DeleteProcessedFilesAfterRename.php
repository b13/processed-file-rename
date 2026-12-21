<?php

declare(strict_types=1);

namespace B13\ProcessedFileRename\EventListener;

/*
 * This file is part of TYPO3 CMS-extension "processed file rename" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ProcessedFileRepository;

/**
 * Deletes all processed files of a renamed file, so TYPO3 creates them
 * again with the new file name.
 *
 * @see \TYPO3\CMS\Core\Resource\Processing\FileDeletionAspect
 */
#[AsEventListener('b13/processed-file-rename/delete-processed-files-after-rename')]
final class DeleteProcessedFilesAfterRename
{
    public function __construct(
        private readonly ProcessedFileRepository $processedFileRepository,
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function __invoke(AfterFileRenamedEvent $event): void
    {
        $file = $event->getFile();
        if (!$file instanceof File) {
            return;
        }
        foreach ($this->processedFileRepository->findAllByOriginalFile($file) as $processedFile) {
            if ($processedFile->exists()) {
                $processedFile->delete(true);
            }
            $this->removeFromRepository($processedFile);
        }
    }

    private function removeFromRepository(ProcessedFile $processedFile): void
    {
        // TYPO3 v14 caches processed file records at runtime, remove() also clears that cache
        if (method_exists($this->processedFileRepository, 'remove')) {
            $this->processedFileRepository->remove($processedFile);
            return;
        }
        $this->connectionPool->getConnectionForTable('sys_file_processedfile')->delete(
            'sys_file_processedfile',
            ['uid' => (int)$processedFile->getUid()]
        );
    }
}
