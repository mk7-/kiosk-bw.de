<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Finisher;

use Mk7\Mk7site\Service\Catalog;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * Speichert eine Formular-Einsendung als Datensatz (Anmeldung, Case-Einreichung).
 *
 * options:
 *   table: tx_mk7site_registration
 *   storage: current | <site-setting-key>   (pid = aktuelle Seite oder Ordner aus Site-Settings)
 *   mapping: { column: elementIdentifier, … }
 *   values: { column: 'fester Wert', … }      (z. B. Eingangskanal)
 *   files: { column: elementIdentifier }     (Uploads → sys_file_reference)
 *   event: true                               (Termin-Titel/-Beginn der aktuellen Seite mitschreiben)
 */
final class StoreRecordFinisher extends AbstractFinisher
{
    protected $defaultOptions = [
        'table' => '',
        'storage' => 'current',
        'mapping' => [],
        'values' => [],
        'files' => [],
        'event' => false,
    ];

    protected function executeInternal()
    {
        $table = (string)$this->parseOption('table');
        if (!preg_match('/^tx_mk7site_[a-z]+$/', $table)) {
            return null;
        }
        $request = $this->finisherContext->getRequest();
        $site = $request->getAttribute('site');
        $pageId = (int)($request->getAttribute('frontend.page.information')?->getId() ?? 0);
        $values = $this->finisherContext->getFormValues();

        $storage = (string)$this->parseOption('storage');
        $pid = $storage === 'current' || !$site instanceof Site ? $pageId : ((int)$site->getSettings()->get($storage, 0) ?: $pageId);

        $row = ['pid' => $pid, 'crdate' => time(), 'tstamp' => time()];
        foreach ((array)$this->parseOption('mapping') as $column => $identifier) {
            $value = $values[$identifier] ?? '';
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_scalar'));
            }
            $row[$column] = is_bool($value) ? (int)$value : mb_substr(trim((string)$value), 0, 10000);
        }
        foreach ((array)$this->parseOption('values') as $column => $value) {
            $row[$column] = (string)$value;
        }
        if ($this->parseOption('event') && $site instanceof Site) {
            $event = GeneralUtility::makeInstance(Catalog::class)->byUid($site, $pageId);
            $row['event_title'] = (string)($event['title'] ?? '');
            $row['event_start'] = (int)($event['startTs'] ?? 0);
        }
        $payload = [];
        foreach ($values as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $payload[$k] = $v;
            } elseif (is_array($v)) {
                $payload[$k] = array_filter($v, 'is_scalar');
            }
        }
        $row['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
        $connection->insert($table, $row);
        $uid = (int)$connection->lastInsertId();

        foreach ((array)$this->parseOption('files') as $column => $identifier) {
            $files = $values[$identifier] ?? [];
            $files = is_iterable($files) && !$files instanceof ExtbaseFileReference ? $files : [$files];
            $count = 0;
            foreach ($files as $file) {
                $original = $file instanceof ExtbaseFileReference ? $file->getOriginalResource()?->getOriginalFile() : null;
                if (!$original instanceof File) {
                    continue;
                }
                GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
                    'pid' => $pid,
                    'crdate' => time(),
                    'tstamp' => time(),
                    'uid_local' => $original->getUid(),
                    'uid_foreign' => $uid,
                    'tablenames' => $table,
                    'fieldname' => $column,
                    'sorting_foreign' => ++$count,
                ]);
            }
            if ($count > 0) {
                $connection->update($table, [$column => $count], ['uid' => $uid]);
            }
        }
        $this->finisherContext->getFinisherVariableProvider()->add($this->shortFinisherIdentifier, 'uid', $uid);
        return null;
    }
}
