<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Dto\Settings\EditableSetting;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Settings\Category;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Settings\SettingsTypeRegistry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Set\CategoryRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use TYPO3\CMS\Core\SysLog\Action\Setting as SettingAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend-Modul „MK7 Toolbox > Website-Einstellungen“ für Redakteur:innen.
 *
 * Zeigt den Einstellungs-Editor des Cores (wie „Website > Einrichtung > Einstellungen“, das nur Admins
 * öffnen dürfen), aber nur mit den redaktionellen Bereichen aus EDITABLE. Gespeichert wird wie im Core
 * in config/sites/<site>/settings.yaml; Schlüssel außerhalb von EDITABLE werden serverseitig verworfen.
 */
#[AsController]
final readonly class SiteSettingsModuleController
{
    /** Setting-Schlüssel mit diesen Präfixen dürfen Redakteur:innen sehen und ändern. */
    private const EDITABLE = [
        'kiosk.brand.',
        'kiosk.contact.',
        'kiosk.mail.',
        'kiosk.ai.',
        'kiosk.preview.',
        'kiosk.pages.footerNav',
    ];

    public function __construct(
        private ComponentFactory $componentFactory,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private SiteFinder $siteFinder,
        private SiteSettingsService $siteSettingsService,
        private SettingsTypeRegistry $settingsTypeRegistry,
        private CategoryRegistry $categoryRegistry,
        private UriBuilder $uriBuilder,
        private FlashMessageService $flashMessageService,
        private ResponseFactory $responseFactory,
        private FormProtectionFactory $formProtectionFactory,
    ) {}

    public function editAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->getSite($request);
        $view = $this->moduleTemplateFactory->create($request);

        $settings = $this->siteSettingsService->getUncachedSettings($site);
        $setSettings = $this->siteSettingsService->getSetSettings($site);
        $lang = $GLOBALS['LANG'];

        $enhance = function (Category $category) use (&$enhance, $settings, $setSettings, $lang): ?Category {
            $children = array_values(array_filter(array_map($enhance, $category->categories)));
            $editable = array_values(array_filter(
                $category->settings,
                fn(SettingDefinition $d): bool => $this->isEditable($d->key) && !$d->readonly
            ));
            if ($children === [] && $editable === []) {
                return null;
            }
            return new Category(...[
                ...get_object_vars($category),
                'label' => $lang->sL($category->label),
                'description' => $category->description !== null ? $lang->sL($category->description) : null,
                'categories' => $children,
                'settings' => array_map(
                    fn(SettingDefinition $d): EditableSetting => new EditableSetting(
                        definition: $this->translate($d),
                        value: $settings->get($d->key),
                        systemDefault: $setSettings->get($d->key),
                        typeImplementation: $this->settingsTypeRegistry->get($d->type)->getJavaScriptModule(),
                    ),
                    $editable
                ),
            ]);
        };
        $categories = array_values(array_filter(array_map(
            $enhance,
            $this->categoryRegistry->getCategories(...$site->getSets())
        )));

        $saveButton = $this->componentFactory->createSaveButton('sitesettings_form')
            ->setName('CMD')
            ->setValue('save')
            ->setDisabled($categories === []);
        $view->addButtonToButtonBar($saveButton, ButtonBar::BUTTON_POSITION_LEFT, 2);

        $view->setTitle('Website-Einstellungen');
        $view->assignMultiple([
            'site' => $site,
            'siteTitle' => $site->getConfiguration()['websiteTitle'] ?? $site->getIdentifier(),
            'actionUrl' => (string)$this->uriBuilder->buildUriFromRoute('mk7site_settings.save', ['site' => $site->getIdentifier()]),
            'returnUrl' => null,
            'categories' => $categories,
            'formToken' => $this->formProtectionFactory->createFromRequest($request)->generateToken('mk7site_settings', 'save'),
        ]);
        return $view->renderResponse('SiteSettingsModule/Edit');
    }

    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        $site = $this->getSite($request);
        $editUrl = (string)$this->uriBuilder->buildUriFromRoute('mk7site_settings', ['site' => $site->getIdentifier()]);
        $body = (array)$request->getParsedBody();

        if (!$this->formProtectionFactory->createFromRequest($request)
            ->validateToken((string)($body['formToken'] ?? ''), 'mk7site_settings', 'save')
        ) {
            return $this->responseFactory->createResponse(400, 'Invalid request token given')->withHeader('Location', $editUrl);
        }
        if (!in_array($body['CMD'] ?? '', ['save', 'saveclose'], true)) {
            return new RedirectResponse($editUrl);
        }

        // Nur freigegebene Schlüssel übernehmen – alles andere bleibt in settings.yaml unverändert
        $submitted = array_filter(
            (array)($body['settings'] ?? []),
            fn(string $key): bool => $this->isEditable($key),
            ARRAY_FILTER_USE_KEY
        );
        // Textfelder schicken Windows-Zeilenumbrüche – in der YAML-Datei nur \n speichern
        $submitted = array_map(
            static fn(mixed $v): mixed => is_string($v) ? str_replace("\r\n", "\n", $v) : $v,
            $submitted
        );
        $newSettings = $this->siteSettingsService->createSettingsFromFormData($site, $submitted);
        $diff = $this->siteSettingsService->computeSettingsDiff($site, $newSettings);

        if ($diff->changes !== [] || $diff->deletions !== []) {
            $this->siteSettingsService->writeSettings($site, $diff->asArray());
            $this->getBackendUser()->writelog(
                Type::SITE,
                SettingAction::CHANGE,
                SystemLogErrorClassification::MESSAGE,
                null,
                'Website-Einstellungen geändert für \'%s\': %s',
                [$site->getIdentifier(), json_encode(['changes' => $diff->changes, 'deletions' => $diff->deletions])],
                'site'
            );
            $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(GeneralUtility::makeInstance(
                FlashMessage::class,
                'Die Einstellungen sind gespeichert und gelten ab sofort auf der Website.',
                '',
                ContextualFeedbackSeverity::OK,
                true
            ));
        }
        return new RedirectResponse($editUrl);
    }

    private function isEditable(string $key): bool
    {
        foreach (self::EDITABLE as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }
        return false;
    }

    private function translate(SettingDefinition $d): SettingDefinition
    {
        $lang = $GLOBALS['LANG'];
        return new SettingDefinition(...[
            ...get_object_vars($d),
            'label' => $lang->sL($d->label),
            'description' => $d->description !== null ? $lang->sL($d->description) : null,
            'enum' => array_map(static fn($l): string => $lang->sL((string)$l), $d->enum),
        ]);
    }

    private function getSite(ServerRequestInterface $request): Site
    {
        $identifier = (string)($request->getQueryParams()['site'] ?? '');
        if ($identifier !== '') {
            return $this->siteFinder->getSiteByIdentifier($identifier);
        }
        $sites = $this->siteFinder->getAllSites();
        return reset($sites) ?: throw new \RuntimeException('Keine Site konfiguriert', 1765470001);
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
