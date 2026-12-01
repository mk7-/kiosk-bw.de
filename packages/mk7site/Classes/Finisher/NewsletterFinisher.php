<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Finisher;

use Mk7\Mk7site\Service\NewsletterService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * options: { email: elementIdentifier, name: elementIdentifier, condition: elementIdentifier (optional Checkbox) }
 */
final class NewsletterFinisher extends AbstractFinisher
{
    protected $defaultOptions = ['email' => 'email', 'name' => 'name', 'condition' => '', 'source' => 'source'];

    protected function executeInternal()
    {
        $values = $this->finisherContext->getFormValues();
        $condition = (string)$this->parseOption('condition');
        if ($condition !== '' && empty($values[$condition])) {
            return null;
        }
        $site = $this->finisherContext->getRequest()->getAttribute('site');
        if (!$site instanceof Site) {
            return null;
        }
        $name = $values[(string)$this->parseOption('name')] ?? '';
        if ($name === '' && isset($values['first_name'])) {
            $name = trim(($values['first_name'] ?? '') . ' ' . ($values['last_name'] ?? ''));
        }
        GeneralUtility::makeInstance(NewsletterService::class)->subscribe(
            $site,
            (string)($values[(string)$this->parseOption('email')] ?? ''),
            (string)$name,
            (string)($values[(string)$this->parseOption('source')] ?? 'formular'),
        );
        return null;
    }
}
