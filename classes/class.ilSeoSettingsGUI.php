<?php

/**
 * This file is part of Seo UI Plugin for ILIAS,
 * developed by OC Open Consulting to enable
 * SEO functionalities in ILIAS.
 *
 * @author Vincenzo Padula <vincenzo@oc-group.eu>
 * @copyright 2026 OC Open Consulting SB Srl
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

/**
 * @ilCtrl_isCalledBy ilSeoSettingsGUI: ilSeoConfigGUI
 */
class ilSeoSettingsGUI implements ilCtrlSecurityInterface
{
    /** @var string show the Settings screen command */
    public const CMD_SHOW = "show";

    /** @var string save the settings command */
    public const CMD_SAVE = "save";

    /** @var string form key of the general-settings section */
    private const KEY_SETTINGS = "settings";

    /** @var string form key of the per-language section */
    private const KEY_LANGUAGES = "languages";

    /** @var string form key and input name of the website title */
    private const KEY_WEB_TITLE = "web_title";

    /** @var string form key of the default language, and the key ilSeoSettings stores it under */
    private const KEY_DEFAULT_LANG = "default";

    /** @var string key the normalised secondary languages are handed over under */
    private const KEY_SECONDARY_LANGS = "secondary";

    /** @var string input name of the default-language select */
    private const NAME_DEFAULT_LANG = "seo_default_lang";

    /** @var string input name prefix of the per-language activation checkboxes */
    private const NAME_ACTIVE_PREFIX = "seo_lang_";

    /** @var int bytes the website title accepts */
    private const WEB_TITLE_MAX_LENGTH = 100;

    /** @var ilCtrlInterface */
    protected ilCtrlInterface $ctrl;

    /** @var ilGlobalTemplateInterface */
    protected ilGlobalTemplateInterface $tpl;

    /** @var ilLanguage */
    protected ilLanguage $lng;

    /** @var \ILIAS\UI\Factory */
    protected \ILIAS\UI\Factory $factory;

    /** @var \ILIAS\UI\Renderer */
    protected \ILIAS\UI\Renderer $renderer;

    /** @var \ILIAS\HTTP\Services */
    protected \ILIAS\HTTP\Services $http;

    /** @var \ILIAS\Refinery\Factory */
    protected \ILIAS\Refinery\Factory $refinery;

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    /** @var ilSeoSettings */
    protected ilSeoSettings $settings;

    /** @var ilSeoRewriteRules */
    protected ilSeoRewriteRules $rules;

    /**
     * @return void
     */
    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->lng = $DIC->language();
        $this->factory = $DIC->ui()->factory();
        $this->renderer = $DIC->ui()->renderer();
        $this->http = $DIC->http();
        $this->refinery = $DIC->refinery();

        $this->plugin = ilSeoPlugin::getInstance();
        $this->settings = new ilSeoSettings();
        $this->rules = new ilSeoRewriteRules($this->plugin);
    }

    /**
     * Both commands expose or change the whole configuration; the switch is the allowlist.
     *
     * @throws ilException if command is not known
     * @return void
     */
    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd(self::CMD_SHOW);

        switch ($cmd) {
            case self::CMD_SHOW:
            case self::CMD_SAVE:
                ilSeoAccess::requireAdminWrite();
                break;

            default:
                throw new ilException("Unknown command: '$cmd'");
        }

        if (ilSeoRequestGuard::refuses($cmd, $this->getUnsafeGetCommands())) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("err_invalid_token"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->$cmd();
    }

    /**
     * ilCtrl only issues an rtoken for classes that declare their unsafe commands.
     * @return string[]
     */
    public function getUnsafeGetCommands(): array
    {
        return [self::CMD_SAVE];
    }

    /**
     * The only POST command writes.
     * @return string[]
     */
    public function getSafePostCommands(): array
    {
        return [];
    }

    /**
     * @return void
     */
    public function show(): void
    {
        $this->tpl->addCss("components/ILIAS/COPage/css/syntaxhighlight.css");
        $this->tpl->setContent($this->renderer->render($this->initSettingsForm()));
        $this->tpl->setRightContent($this->renderer->render($this->rewriteStatusPanel()));
    }

    /**
     * Re-render, not redirect, or the inline errors are lost.
     *
     * @return void
     */
    public function save(): void
    {
        $form = $this->initSettingsForm()->withRequest($this->http->request());
        $data = $form->getData();

        if ($data === null) {
            $this->tpl->setContent($this->renderer->render($form));
            return;
        }

        $settings = (array) $data[self::KEY_SETTINGS];
        $languages = (array) $data[self::KEY_LANGUAGES];

        $this->settings->setWebTitle((string) $settings[self::KEY_WEB_TITLE]);
        $this->settings->setLanguages(
            (string) $languages[self::KEY_DEFAULT_LANG],
            (array) $languages[self::KEY_SECONDARY_LANGS]
        );

        if (!$this->rules->apply()) {
            // The settings stay saved: an unwritable rules file must not block them.
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("err_redirection"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->tpl->setOnScreenMessage("success", $this->lng->txt("saved_successfully"), true);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    /**
     * @return \ILIAS\UI\Component\Input\Container\Form\Standard
     */
    private function initSettingsForm(): \ILIAS\UI\Component\Input\Container\Form\Standard
    {
        return $this->factory->input()->container()->form()->standard(
            $this->ctrl->getFormAction($this, self::CMD_SAVE),
            [
                self::KEY_SETTINGS => $this->settingsSection(),
                self::KEY_LANGUAGES => $this->languagesSection(),
            ]
        );
    }

    /**
     * Both configs are shown: server detection can be wrong behind a proxy.
     *
     * @return \ILIAS\UI\Component\Panel\Secondary\Legacy
     */
    private function rewriteStatusPanel(): \ILIAS\UI\Component\Panel\Secondary\Legacy
    {
        $parts = [
            "<p>" . ilSeoEscape::html($this->plugin->txt(
                ilSeoRewriteRules::isNginx() ? "rewrite_status_nginx_detected" : "rewrite_status_nginx_not_detected"
            )) . "</p>",
            "<p>" . ilSeoEscape::html($this->plugin->txt("rewrite_status_caveat")) . "</p>",
            $this->rewriteServerHtml(
                "rewrite_status_apache_heading",
                "rewrite_status_apache_instructions",
                "rewrite_status_apache_missing",
                $this->rules->apacheConfigContents(),
                $this->rules->apacheDisplayPath(),
                ["rewrite_status_apache_onetime_instructions", $this->rules->apacheIncludeSnippet()]
            ),
            $this->rewriteServerHtml(
                "rewrite_status_nginx_heading",
                "rewrite_status_nginx_instructions",
                "rewrite_status_nginx_missing",
                $this->rules->nginxConfigContents(),
                $this->rules->nginxDisplayPath(),
                null,
                [
                    "rewrite_status_nginx_port_summary",
                    "rewrite_status_nginx_port_instructions",
                    $this->rules->nginxPortFixSnippet(),
                ]
            ),
        ];

        return $this->factory->panel()->secondary()->legacy(
            ilSeoEscape::html($this->plugin->txt("rewrite_status_title")),
            $this->factory->legacy()->content(implode("", $parts))
        );
    }

    /**
     * @param string $heading_key
     * @param string $instructions_key
     * @param string $missing_key
     * @param string|null $content
     * @param string $display_path
     * @param array{0: string, 1: string}|null $onetime_setup [instructions lang
     *     key, code snippet]
     * @param array{0: string, 1: string, 2: string}|null $extra_details
     *     [summary lang key, instructions lang key, code snippet]
     * @return string
     */
    private function rewriteServerHtml(
        string $heading_key,
        string $instructions_key,
        string $missing_key,
        ?string $content,
        string $display_path,
        ?array $onetime_setup = null,
        ?array $extra_details = null
    ): string {
        if ($content === null) {
            return "<p><strong>" . ilSeoEscape::html($this->plugin->txt($heading_key)) . "</strong></p>"
                . "<p>" . ilSeoEscape::html(
                    sprintf($this->plugin->txt($missing_key), $display_path)
                ) . "</p>";
        }

        $heading = $this->plugin->txt($heading_key);
        $modal_tpl = match (true) {
            $onetime_setup !== null => $this->plugin->getTemplate("default/tpl.rewrite_status_apache_modal.html"),
            $extra_details !== null => $this->plugin->getTemplate("default/tpl.rewrite_status_nginx_modal.html"),
            default => $this->plugin->getTemplate("default/tpl.rewrite_status_modal.html"),
        };
        if ($onetime_setup !== null) {
            [$onetime_instructions_key, $onetime_code] = $onetime_setup;
            $modal_tpl->setVariable("ONETIME_INSTRUCTIONS", ilSeoEscape::html($this->plugin->txt($onetime_instructions_key)));
            $modal_tpl->setVariable("ONETIME_CODE", ilSeoEscape::html($onetime_code));
            $modal_tpl->setVariable(
                "CONTENT_SUMMARY",
                ilSeoEscape::html($this->plugin->txt("rewrite_status_apache_content_summary"))
            );
        }
        if ($extra_details !== null) {
            [$extra_summary_key, $extra_instructions_key, $extra_code] = $extra_details;
            $modal_tpl->setVariable("PORT_SUMMARY", ilSeoEscape::html($this->plugin->txt($extra_summary_key)));
            $modal_tpl->setVariable("PORT_INSTRUCTIONS", ilSeoEscape::html($this->plugin->txt($extra_instructions_key)));
            $modal_tpl->setVariable("PORT_CODE", ilSeoEscape::html($extra_code));
        }
        $modal_tpl->setVariable("INSTRUCTIONS", ilSeoEscape::html($this->plugin->txt($instructions_key)));
        $modal_tpl->setVariable("CODE_CONTENT", ilSeoEscape::html($content));
        $modal_body = $modal_tpl->get();

        $modal = $this->factory->modal()->lightbox(
            $this->factory->modal()->lightboxTextPage($modal_body, $heading)
        );
        $button = $this->factory->button()->standard($heading, "")
            ->withOnClick($modal->getShowSignal());

        return "<p>" . $this->renderer->render([$button, $modal]) . "</p>";
    }

    /**
     * withRequired()'s default accepts a blank-only title, which is then stored empty.
     *
     * @return \ILIAS\UI\Component\Input\Field\Section
     */
    private function settingsSection(): \ILIAS\UI\Component\Input\Field\Section
    {
        $field = $this->factory->input()->field();

        $web_title = $field->text(
            $this->plugin->txt("web_title"),
            sprintf($this->plugin->txt("web_title_info"), ILIAS_HTTP_PATH)
        )
            ->withMaxLength(self::WEB_TITLE_MAX_LENGTH)
            ->withRequired(true, ilSeoFormValidation::mandatory($this->plugin))
            ->withDedicatedName(self::KEY_WEB_TITLE)
            // withValue() throws above the limit, which counts bytes: hence mb_strcut().
            ->withValue(mb_strcut($this->settings->getWebTitle(), 0, self::WEB_TITLE_MAX_LENGTH));

        return $field->section(
            [
                self::KEY_WEB_TITLE => $web_title,
            ],
            $this->plugin->txt("section_settings")
        );
    }

    /**
     * @return \ILIAS\UI\Component\Input\Field\Section
     */
    private function languagesSection(): \ILIAS\UI\Component\Input\Field\Section
    {
        $field = $this->factory->input()->field();
        $seo = new ilSeo();

        $counts = $seo->countByLanguage();
        $total = $seo->countDistinctPages();
        $secondary = $this->settings->getSecondaryLangs();

        $options = [];
        foreach (ilLanguage::_getInstalledLanguages() as $lang_key) {
            $options[$lang_key] = $this->lng->txt("meta_l_" . $lang_key);
        }

        // A select refuses a preset value outside its options.
        $default = ilSeoLanguage::getDefaultLang();
        if (!isset($options[$default])) {
            $default = (string) array_key_first($options);
        }

        $inputs = [
            self::KEY_DEFAULT_LANG => $field->select(
                $this->plugin->txt("seo_default_language"),
                $options,
                $this->plugin->txt("seo_default_language_info")
            )
                ->withRequired(true, ilSeoFormValidation::mandatory($this->plugin))
                ->withDedicatedName(self::NAME_DEFAULT_LANG)
                ->withValue($default),
        ];

        foreach ($options as $lang_key => $label) {
            $inputs[$lang_key] = $field->checkbox($label, $this->pagesByline($counts, $total, $lang_key))
                ->withDedicatedName(self::NAME_ACTIVE_PREFIX . $lang_key)
                ->withValue($lang_key === $default || in_array($lang_key, $secondary, true));
        }

        /** @var \ILIAS\UI\Component\Input\Field\Section $section */
        $section = $field->section(
            $inputs,
            $this->plugin->txt("section_languages"),
            $this->plugin->txt("section_languages_info")
        )
            ->withAdditionalTransformation($this->languageNormalisation());

        return $section;
    }

    /**
     * @param array<string,int> $counts pages per stored language code
     * @param int $total distinct configured pages across all languages
     * @param string $lang_key
     * @return string
     */
    private function pagesByline(array $counts, int $total, string $lang_key): string
    {
        $pages = (int) ($counts[ilSeoLanguage::toDbLang($lang_key)] ?? 0);
        $percent = $total > 0 ? (int) round(((float) $pages / (float) $total) * 100.0) : 0;

        return sprintf($this->plugin->txt("seo_lang_pages_info"), $pages, $total, $percent);
    }

    /**
     * Enforces "the default language is always active" inside the form itself.
     *
     * @return ILIAS\Refinery\Transformation
     */
    private function languageNormalisation(): ILIAS\Refinery\Transformation
    {
        return $this->refinery->custom()->transformation(
            static function (array $values): array {
                $default = (string) ($values[self::KEY_DEFAULT_LANG] ?? "");
                unset($values[self::KEY_DEFAULT_LANG]);

                $active = array_keys(array_filter($values));

                return [
                    self::KEY_DEFAULT_LANG => $default,
                    self::KEY_SECONDARY_LANGS => array_values(array_diff($active, [$default])),
                ];
            }
        );
    }
}
