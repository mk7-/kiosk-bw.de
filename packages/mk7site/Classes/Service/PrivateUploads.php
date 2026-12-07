<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Nicht öffentlicher Dateispeicher für Formular-Uploads (KIOS-14): <Projekt>/private/,
 * außerhalb von public/ — es gibt keine URL auf diese Dateien. Speicher und Ordner werden beim
 * ersten Bedarf angelegt (lokal wie auf dem Server), der Pfad ist relativ, damit DB-Dumps
 * zwischen den Umgebungen passen. Backend-Benutzer erhalten die Dateien über TYPO3 (dumpFile).
 */
final class PrivateUploads
{
    public const NAME = 'Einreichungen (privat)';
    /** relativ zu public/ */
    private const BASE = '../private/';

    public function __construct(
        private readonly StorageRepository $storages,
        private readonly ConnectionPool $connectionPool,
    ) {}

    /** "private:/einreichungen/" → "<uid>:/einreichungen/" (Ordner wird angelegt) */
    public function resolve(string $identifier): string
    {
        $folder = '/' . trim(substr($identifier, strlen('private:')), '/') . '/';
        GeneralUtility::mkdir_deep(Environment::getProjectPath() . '/private' . $folder);
        return $this->storageUid() . ':' . $folder;
    }

    private function storageUid(): int
    {
        $uid = (int)$this->connectionPool->getConnectionForTable('sys_file_storage')
            ->select(['uid'], 'sys_file_storage', ['name' => self::NAME, 'deleted' => 0])
            ->fetchOne();
        if ($uid > 0) {
            return $uid;
        }
        GeneralUtility::mkdir_deep(Environment::getProjectPath() . '/private');
        $uid = $this->storages->createLocalStorage(self::NAME, self::BASE, 'relative', 'Formular-Uploads ohne öffentliche URL (KIOS-14)');
        $this->connectionPool->getConnectionForTable('sys_file_storage')
            ->update('sys_file_storage', ['is_public' => 0], ['uid' => $uid]);
        $this->storages->flush();
        return $uid;
    }
}
