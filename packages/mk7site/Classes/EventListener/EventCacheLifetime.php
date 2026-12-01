<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use Mk7\Mk7site\Domain\Taxonomy;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Frontend\Event\ModifyCacheLifetimeForPageEvent;

/**
 * Termin-Seiten: Seiten-Cache endet beim nächsten Zeitpunkt, der die Ausgabe ändert
 * (Anmeldeschluss, Beginn, Ende) — damit schließt das Anmeldeformular pünktlich.
 */
#[AsEventListener('mk7site/event-cache-lifetime')]
final class EventCacheLifetime
{
    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function __invoke(ModifyCacheLifetimeForPageEvent $event): void
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $qb->setRestrictions(new FrontendRestrictionContainer());
        $row = $qb->select('mk7_start', 'mk7_end', 'mk7_reg_deadline')->from('tt_content')
            ->where($qb->expr()->eq('pid', $event->getPageId()), $qb->expr()->eq('CType', $qb->createNamedParameter(Taxonomy::CTYPE_EVENT)))
            ->setMaxResults(1)->executeQuery()->fetchAssociative();
        if ($row === false) {
            return;
        }
        $now = time();
        $next = array_filter([(int)$row['mk7_reg_deadline'], (int)$row['mk7_start'], (int)$row['mk7_end']], static fn(int $ts): bool => $ts > $now);
        if ($next !== []) {
            $event->setCacheLifetime(max(60, min($event->getCacheLifetime(), min($next) - $now + 1)));
        }
    }
}
