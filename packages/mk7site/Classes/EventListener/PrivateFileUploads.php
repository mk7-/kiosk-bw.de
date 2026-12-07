<?php

declare(strict_types=1);

namespace Mk7\Mk7site\EventListener;

use Mk7\Mk7site\Service\PrivateUploads;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;

/**
 * Datei-Felder mit saveToFileMount: 'private:/…' speichern in den nicht öffentlichen Speicher
 * (Service PrivateUploads) statt nach fileadmin — Uploads sind über keine URL erreichbar.
 */
#[AsEventListener('mk7site/private-file-uploads')]
final class PrivateFileUploads
{
    public function __construct(private readonly PrivateUploads $privateUploads) {}

    public function __invoke(AfterFormIsBuiltEvent $event): void
    {
        foreach ($event->form->getElements() as $element) {
            $target = (string)($element->getProperties()['saveToFileMount'] ?? '');
            if ($element instanceof FileUpload && str_starts_with($target, 'private:')) {
                $element->setProperty('saveToFileMount', $this->privateUploads->resolve($target));
            }
        }
    }
}
