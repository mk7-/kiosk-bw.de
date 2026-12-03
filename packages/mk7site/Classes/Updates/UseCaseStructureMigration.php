<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Updates;

use Mk7\Mk7site\Domain\Taxonomy;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * KIOS-4/KIOS-6 (Dez. 2026):
 * – alte Teilmarkt-Werte (elf Teilmärkte der KKW) → neue Teilmärkte (Use Cases, Einreichungen, Anmeldungen)
 * – Dokumentationsraster als Collection (mk7_raster) → acht feste Felder am Use Case
 * Bestehende Feldinhalte werden nie überschrieben; unbekannte Raster-Abschnitte landen unter „Lösungsarchitektur“.
 */
#[UpgradeWizard('mk7site_useCaseStructure')]
final readonly class UseCaseStructureMigration implements UpgradeWizardInterface
{
    /** alte Raster-Überschrift → neues Feld */
    private const RASTER_MAP = [
        'Ausgangslage & Problem' => 'mk7_problem',
        'Lösung & Umsetzung' => 'mk7_architecture',
        'Ergebnis & Wirkung' => 'mk7_economics',
        'Aufwand, Kosten & Ressourcen' => 'mk7_effort',
        'Learnings & Stolpersteine' => 'mk7_pitfalls',
        'Recht, Daten & Ethik' => 'mk7_sovereignty',
    ];

    private const MARKET_TABLES = [
        'tt_content' => 'mk7_market',
        'tx_mk7site_submission' => 'market',
        'tx_mk7site_registration' => 'market',
    ];

    public function __construct(private ConnectionPool $connectionPool) {}

    public function getTitle(): string
    {
        return 'KI-OSK: Use Cases auf neue Teilmärkte und acht feste Abschnitte umstellen';
    }

    public function getDescription(): string
    {
        return sprintf(
            '%d Datensätze mit alten Teilmarkt-Werten, %d Use Cases mit altem Raster (Collection).',
            $this->legacyMarketCount(),
            count($this->pendingRaster())
        );
    }

    public function updateNecessary(): bool
    {
        return $this->legacyMarketCount() > 0 || $this->pendingRaster() !== [];
    }

    public function getPrerequisites(): array
    {
        return [DatabaseUpdatedPrerequisite::class];
    }

    public function executeUpdate(): bool
    {
        foreach (self::MARKET_TABLES as $table => $column) {
            $connection = $this->connectionPool->getConnectionForTable($table);
            foreach (Taxonomy::MARKET_LEGACY as $old => $new) {
                $connection->update($table, [$column => $new], [$column => $old]);
            }
        }

        $content = $this->connectionPool->getConnectionForTable('tt_content');
        foreach ($this->pendingRaster() as $uid => $blocks) {
            $row = $content->select(array_keys(Taxonomy::RASTER), 'tt_content', ['uid' => $uid])->fetchAssociative() ?: [];
            $update = [];
            foreach ($blocks as $block) {
                $field = self::RASTER_MAP[trim((string)$block['title'])] ?? 'mk7_architecture';
                $text = trim((string)$block['text']);
                if ($text === '' || trim(strip_tags((string)($row[$field] ?? ''))) !== '' && !isset($update[$field])) {
                    continue;
                }
                $prefix = isset(self::RASTER_MAP[trim((string)$block['title'])]) ? '' : '<h3>' . htmlspecialchars((string)$block['title']) . '</h3>';
                $update[$field] = trim(($update[$field] ?? '') . "\n" . $prefix . $text);
            }
            $update['mk7_depth'] = 'usecase';
            $content->update('tt_content', $update, ['uid' => $uid]);
            $this->connectionPool->getConnectionForTable('mk7_raster')->update('mk7_raster', ['deleted' => 1], ['foreign_table_parent_uid' => $uid]);
        }
        return true;
    }

    private function legacyMarketCount(): int
    {
        $count = 0;
        foreach (self::MARKET_TABLES as $table => $column) {
            $qb = $this->connectionPool->getQueryBuilderForTable($table);
            $qb->getRestrictions()->removeAll();
            $count += (int)$qb->count('uid')->from($table)
                ->where($qb->expr()->in($column, $qb->createNamedParameter(array_keys(Taxonomy::MARKET_LEGACY), \TYPO3\CMS\Core\Database\Connection::PARAM_STR_ARRAY)))
                ->executeQuery()->fetchOne();
        }
        return $count;
    }

    /** @return array<int, list<array{title: string, text: string}>> Use-Case-UID → alte Abschnitte */
    private function pendingRaster(): array
    {
        $schema = $this->connectionPool->getConnectionForTable('mk7_raster')->createSchemaManager();
        if (!$schema->tablesExist(['mk7_raster'])) {
            return [];
        }
        $qb = $this->connectionPool->getQueryBuilderForTable('mk7_raster');
        $qb->getRestrictions()->removeAll();
        $rows = $qb->select('foreign_table_parent_uid', 'title', 'text')->from('mk7_raster')
            ->where($qb->expr()->eq('deleted', 0))
            ->orderBy('foreign_table_parent_uid')->addOrderBy('sorting')
            ->executeQuery()->fetchAllAssociative();
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['foreign_table_parent_uid']][] = ['title' => (string)$row['title'], 'text' => (string)$row['text']];
        }
        return $out;
    }
}
