<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use Mk7\Mk7site\Domain\Taxonomy;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;

/**
 * Eine Quelle für die Teilmärkte: Feld „market“ bekommt die Werte aus Taxonomy::MARKET;
 * in der Formular-YAML stehen nur formularspezifische Zusatzoptionen (z. B. „weiß nicht“), die ans Ende kommen.
 * Platzhalter {privacy} in Labels → Link auf die Datenschutzseite (Site-Setting kiosk.pages.privacy).
 * Case-Einreichung: ist kiosk.pages.submitThanks gesetzt, leitet das Formular nach dem Absenden dorthin weiter.
 * Versteckte Felder „source“/„event“ ohne Label bekommen eins – die Redaktions-Mail zeigt nur Felder mit Label (KIOS-15).
 */
#[AsEventListener('mk7site/form-taxonomy-options')]
final class FormTaxonomyOptions
{
    private const HIDDEN_LABELS = ['source' => 'Herkunft', 'event' => 'Termin'];

    public function __invoke(AfterFormIsBuiltEvent $event): void
    {
        $form = $event->form;
        $market = $form->getElementByIdentifier('market');
        if ($market instanceof GenericFormElement) {
            $extra = (array)($market->getProperties()['options'] ?? []);
            $market->setProperty('options', null); // setProperty() würde Arrays zusammenführen – Reihenfolge: Teilmärkte, dann Zusatzoptionen
            $market->setProperty('options', Taxonomy::MARKET + $extra);
        }

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;
        $privacy = $site instanceof Site ? (int)$site->getSettings()->get('kiosk.pages.privacy', 0) : 0;
        $thanks = $site instanceof Site ? (int)$site->getSettings()->get('kiosk.pages.submitThanks', 0) : 0;
        if ($thanks > 0 && $form->getIdentifier() === 'case-einreichung') {
            $form->createFinisher('Redirect', ['pageUid' => $thanks]);
        }
        foreach ($form->getElements() as $element) {
            $label = $element->getLabel();
            if ($label === '' && $element->getType() === 'Hidden' && isset(self::HIDDEN_LABELS[$element->getIdentifier()])) {
                $element->setLabel(self::HIDDEN_LABELS[$element->getIdentifier()]);
            }
            if (str_contains($label, '{privacy}')) {
                $element->setLabel(str_replace('{privacy}', $privacy > 0 ? 't3://page?uid=' . $privacy : '/datenschutz', $label));
            }
        }
    }
}
