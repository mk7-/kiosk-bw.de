<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

/**
 * Vorschau-Schutz: Solange „kiosk.preview.enabled“ an ist, sehen Besucher statt der Website eine
 * Seite mit Eingabefeld „Vorschau-Code“. Richtiger Code → Cookie (30 Tage), danach normale Website.
 * Teilen per Link: https://…/?preview=CODE. Angemeldete Backend-Benutzer kommen immer durch.
 * Wird der Code geändert, sind alle bisherigen Freigaben ungültig.
 */
final class PreviewGate implements MiddlewareInterface
{
    private const COOKIE = 'kiosk_preview';
    private const FIELD = 'preview_code';

    public function __construct(
        private readonly Context $context,
        private readonly ViewFactoryInterface $viewFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return $handler->handle($request);
        }
        $settings = $site->getSettings();
        $code = trim((string)$settings->get('kiosk.preview.code', ''));
        if (!$settings->get('kiosk.preview.enabled', false) || $code === '') {
            return $handler->handle($request);
        }
        if ($this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)) {
            return $handler->handle($request);
        }

        $token = hash_hmac('sha256', $code, (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '') . '|kiosk-preview');
        if (hash_equals($token, (string)($request->getCookieParams()[self::COOKIE] ?? ''))) {
            return $handler->handle($request);
        }

        $query = $request->getQueryParams();
        $body = $request->getParsedBody();
        $given = $request->getMethod() === 'POST' && is_array($body) ? ($body[self::FIELD] ?? null) : ($query['preview'] ?? null);
        $error = false;
        if (is_string($given) && $given !== '') {
            if (hash_equals($code, trim($given))) {
                // zurück auf dieselbe Adresse, ohne ?preview=…
                unset($query['preview']);
                $uri = $request->getUri()->withQuery(http_build_query($query));
                $secure = $request->getUri()->getScheme() === 'https';
                $cookie = sprintf(
                    '%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s',
                    self::COOKIE,
                    $token,
                    30 * 86400,
                    $secure ? '; Secure' : ''
                );
                return (new RedirectResponse((string)$uri, 303))->withHeader('Set-Cookie', $cookie);
            }
            $error = true;
            sleep(1); // Raten bremsen
        }

        return $this->gate($request, $site, $error);
    }

    private function gate(ServerRequestInterface $request, Site $site, bool $error): ResponseInterface
    {
        $language = $request->getAttribute('language');
        $settings = $site->getSettings();
        $view = $this->viewFactory->create(new ViewFactoryData(
            templatePathAndFilename: 'EXT:mk7site/Resources/Private/Templates/Preview.fluid.html',
            request: $request,
        ));
        $view->assignMultiple([
            'lang' => $language instanceof SiteLanguage ? $language->getLocale()->getLanguageCode() : 'de',
            'name' => (string)$settings->get('kiosk.brand.name', 'KI-OSK BW'),
            'claim' => (string)$settings->get('kiosk.brand.claim', ''),
            'message' => (string)$settings->get('kiosk.preview.message', ''),
            'contact' => (string)$settings->get('kiosk.contact.email', ''),
            'error' => $error,
            'field' => self::FIELD,
            'action' => (string)$request->getUri()->withQuery(''),
            'css' => PathUtility::getPublicResourceWebPath('EXT:mk7site/Resources/Public/Css/preview.css'),
            'icon' => PathUtility::getPublicResourceWebPath('EXT:mk7site/Resources/Public/Icons/favicon.svg'),
        ]);
        return new HtmlResponse($view->render(), 401, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
