<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Extbase\Validation\Validator\NotEmptyValidator;
use TYPO3\CMS\Extbase\Validation\Validator\StringLengthValidator;
use TYPO3\CMS\Form\Domain\Model\FormElements\AbstractFormElement;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;

/**
 * Validatoren aus der Formulardefinition als HTML-Attribute: NotEmpty → required, StringLength → minlength/maxlength.
 * EXT:form setzt das nicht überall (z. B. Checkboxen) – ohne die Attribute kann modules/forms.js nicht schon im
 * Browser prüfen, und ein vergessener Haken fiele erst nach dem Absenden auf.
 */
#[AsEventListener('mk7site/form-validation-attributes')]
final class FormValidationAttributes
{
    private const TEXT_TYPES = ['Text', 'Textarea', 'Email', 'Url', 'Telephone', 'Password'];

    public function __invoke(BeforeRenderableIsRenderedEvent $event): void
    {
        $element = $event->renderable;
        if (!$element instanceof AbstractFormElement) {
            return;
        }
        $attributes = [];
        foreach ($element->getValidators() as $validator) {
            if ($validator instanceof NotEmptyValidator) {
                $attributes['required'] = 'required';
            }
            if ($validator instanceof StringLengthValidator && in_array($element->getType(), self::TEXT_TYPES, true)) {
                $options = $validator->getOptions();
                if ((int)($options['minimum'] ?? 0) > 0) {
                    $attributes['minlength'] = (string)(int)$options['minimum'];
                }
                if ((int)($options['maximum'] ?? 0) > 0) {
                    $attributes['maxlength'] = (string)(int)$options['maximum'];
                }
            }
        }
        if ($attributes !== []) {
            $element->setProperty('fluidAdditionalAttributes', $attributes);
        }
    }
}
