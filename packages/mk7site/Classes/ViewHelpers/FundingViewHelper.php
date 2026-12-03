<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Förderhinweis – überall einsetzbar: Fuß, Logos-Block, Über-Seite.
 * Logo: Site-Setting kiosk.contact.fundingLogoSvg, sonst das mitgelieferte Landeslogo
 * (Resources/Public/Images/funding-bw.svg, „Gefördert durch“). currentColor → dunkel auf hell, weiß auf dunkel.
 * Fehlt beides: Textfassung im Aufbau des Landeslogos.
 */
final class FundingViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('class', 'string', 'zusätzliche Klasse', false, '');
    }

    public function render(): string
    {
        $request = $this->renderingContext->hasAttribute(ServerRequestInterface::class)
            ? $this->renderingContext->getAttribute(ServerRequestInterface::class)
            : ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $site = $request?->getAttribute('site');
        if (!$site instanceof Site) {
            return '';
        }
        $settings = $site->getSettings();
        $text = (string)$settings->get('kiosk.contact.funding', '');
        $logo = (string)$settings->get('kiosk.contact.fundingLogoSvg', '');
        if (!str_contains($logo, '<svg')) {
            $file = GeneralUtility::getFileAbsFileName('EXT:mk7site/Resources/Public/Images/funding-bw.svg');
            $logo = is_file($file) ? (string)file_get_contents($file) : '';
        }
        $class = trim('funding ' . (string)$this->arguments['class']);

        if (str_contains($logo, '<svg')) {
            $svg = $this->renderingContext->getViewHelperInvoker()->invoke(
                SvgViewHelper::class,
                ['code' => $logo, 'class' => 'funding-logo', 'label' => $text],
                $this->renderingContext
            );
            return '<p class="' . htmlspecialchars($class) . '">' . $svg . '</p>';
        }
        // Ministeriumsname aus dem Satz „Gefördert durch das Ministerium für … Baden-Württemberg.“
        $ministry = preg_match('/(Ministerium[^.]*?)(?: Baden-Württemberg)?\.?$/u', $text, $m) ? $m[1] : $text;
        return '<p class="' . htmlspecialchars($class) . '"><small>Gefördert<br>durch</small><span><b>Baden-Württemberg</b>'
            . htmlspecialchars($ministry) . '</span></p>';
    }
}
