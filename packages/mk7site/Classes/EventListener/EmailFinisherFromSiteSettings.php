<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;

/**
 * Absender und Empfänger der Formular-Mails kommen aus den Site-Settings
 * (kiosk.mail.*) — Redaktion pflegt sie im Settings-Modul, nicht im YAML.
 * Platzhalter in Form-YAML: "{site:receiver}", "{site:from}", "{site:fromName}".
 * Leerer Absender (so im Form-Editor, der dort nur echte Adressen zulässt) = Absender aus den Site-Settings.
 */
#[AsEventListener('mk7site/email-finisher-site-settings')]
final class EmailFinisherFromSiteSettings
{
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $request = $event->getFinisherContext()->getRequest();
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return;
        }
        $s = $site->getSettings();
        $map = [
            '{site:receiver}' => (string)$s->get('kiosk.mail.receiver', ''),
            '{site:from}' => (string)$s->get('kiosk.mail.fromEmail', ''),
            '{site:fromName}' => (string)$s->get('kiosk.mail.fromName', ''),
            '{site:brand}' => (string)$s->get('kiosk.brand.name', ''),
        ];
        $options = $event->getOptions();
        foreach (['senderAddress' => '{site:from}', 'senderName' => '{site:fromName}'] as $key => $fallback) {
            if (trim((string)($options[$key] ?? '')) === '') {
                $options[$key] = $fallback;
            }
        }
        array_walk_recursive($options, static function (mixed &$value) use ($map): void {
            if (is_string($value)) {
                $value = strtr($value, $map);
            }
        });
        // Empfänger: Schlüssel ist die Adresse
        foreach (['recipients', 'replyToRecipients', 'carbonCopyRecipients', 'blindCarbonCopyRecipients'] as $key) {
            if (isset($options[$key]) && is_array($options[$key])) {
                $fixed = [];
                foreach ($options[$key] as $address => $name) {
                    foreach (preg_split('/[,;\s]+/', strtr((string)$address, $map)) ?: [] as $single) {
                        if ($single !== '') {
                            $fixed[$single] = $name;
                        }
                    }
                }
                $options[$key] = $fixed;
            }
        }
        // Für das Mail-Template (Templates/Email/Default): Marke, Claim, Website
        $options['variables'] = array_replace([
            'brand' => (string)$s->get('kiosk.brand.name', ''),
            'claim' => (string)$s->get('kiosk.brand.claim', ''),
            'siteUrl' => rtrim((string)$request->getAttribute('normalizedParams')?->getSiteUrl(), '/'),
            'siteHost' => (string)$request->getAttribute('normalizedParams')?->getRequestHostOnly(),
        ], is_array($options['variables'] ?? null) ? $options['variables'] : []);
        $event->setOptions($options);
    }
}
