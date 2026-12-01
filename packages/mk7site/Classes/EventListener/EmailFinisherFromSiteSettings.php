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
 */
#[AsEventListener('mk7site/email-finisher-site-settings')]
final class EmailFinisherFromSiteSettings
{
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $site = $event->getFinisherContext()->getRequest()->getAttribute('site');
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
        $event->setOptions($options);
    }
}
