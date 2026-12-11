<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Finisher;

use Mk7\Mk7site\Service\NewsletterService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * options: { email, name, firstName, lastName, source: elementIdentifier; condition: elementIdentifier (optional Checkbox) }
 * Ziel (lokal, Weiterleitung oder rapidmail) steuert das Site-Setting kiosk.newsletter.mode.
 */
final class NewsletterFinisher extends AbstractFinisher
{
    protected $defaultOptions = ['email' => 'email', 'name' => 'name', 'firstName' => 'first_name', 'lastName' => 'last_name', 'condition' => '', 'source' => 'source'];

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
        $request = $this->finisherContext->getRequest();
        GeneralUtility::makeInstance(NewsletterService::class)->subscribe(
            $site,
            (string)($values[(string)$this->parseOption('email')] ?? ''),
            (string)($values[(string)$this->parseOption('name')] ?? ''),
            (string)($values[(string)$this->parseOption('source')] ?? 'formular'),
            (string)($values[(string)$this->parseOption('firstName')] ?? ''),
            (string)($values[(string)$this->parseOption('lastName')] ?? ''),
            (string)($request->getAttribute('normalizedParams')?->getRemoteAddress() ?? ''),
        );
        return null;
    }
}
