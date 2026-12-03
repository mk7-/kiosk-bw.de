<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;

/**
 * Herkunft: ?von=stuttgart-wizemann (auch quelle / src / utm_source) landet im
 * versteckten Feld "source". Auf Termin-Seiten wird "event" mit dem Seitentitel belegt.
 */
#[AsEventListener('mk7site/prefill-form-fields')]
final class PrefillFormFields
{
    public function __invoke(BeforeRenderableIsRenderedEvent $event): void
    {
        $renderable = $event->renderable;
        if (!$renderable instanceof RootRenderableInterface) {
            return;
        }
        $runtime = $event->formRuntime;
        $id = $renderable->getIdentifier();
        if ($id === 'source' && (string)($runtime[$id] ?? '') === '') {
            $query = $runtime->getRequest()->getQueryParams();
            $source = (string)($query['von'] ?? $query['quelle'] ?? $query['src'] ?? $query['utm_source'] ?? '');
            $source = preg_replace('/[^\w\-.: äöüÄÖÜß]/u', '', mb_substr($source, 0, 120)) ?? '';
            $referer = parse_url((string)$runtime->getRequest()->getHeaderLine('Referer'), PHP_URL_HOST) ?: '';
            $runtime[$id] = $source !== '' ? $source : ($referer !== '' ? 'web:' . $referer : 'direkt');
        }
        if ($id === 'event' && (string)($runtime[$id] ?? '') === '') {
            $page = $runtime->getRequest()->getAttribute('frontend.page.information')?->getPageRecord() ?? [];
            $start = (int)($page['mk7_start'] ?? 0);
            $runtime[$id] = trim((string)($page['title'] ?? '') . ($start ? ' · ' . date('d.m.Y, H:i', $start) . ' Uhr' : ''));
        }
    }
}
