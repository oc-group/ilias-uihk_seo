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

use ilSeo\ObjectHandlers\HandlerFactory;

/**
 * Object-level editor only; administration screens go through ilSeoConfigGUI.
 * @ilCtrl_isCalledBy ilSeoGUI: ilSeoUIHookGUI, ilUIPluginRouterGUI
 */
class ilSeoGUI implements ilCtrlBaseClassInterface, ilCtrlSecurityInterface
{
    /** @var string save quick form command */
    public const CMD_QUICK_SAVE = "quickSave";

    /** @var string show advanced seo metadata form */
    public const CMD_CONFIGURE = "configure";

    /** @var string save advanced seo metadata */
    public const CMD_SAVE = "save";

    /** @var string render the delete confirmation */
    public const CMD_DELETE_REQUEST = "delete";

    /** @var string delete metadata command; must equal doDelete()'s name, executeCommand() calls $this->$cmd() */
    public const CMD_DELETE = "doDelete";

    /** @var string show the homepage confirmation screen quickSave()/save()/ilSeoOverviewGUI::updatePage() all route to */
    public const CMD_CONFIRM_HOMEPAGE = "confirmHomepage";

    /** @var string commit the pending homepage save the confirmation screen offered */
    public const CMD_APPLY_HOMEPAGE = "applyHomepage";

    /** @var string GET param: its presence forces the object-level row instead of the page context's secondary_id */
    public const PARAM_SWITCH_TO_OBJECT = "seo_switch_object";

    /** @var ilCtrlInterface */
    protected ilCtrlInterface $ctrl;

    /** @var ilGlobalTemplateInterface */
    protected ilGlobalTemplateInterface $tpl;

    /** @var ilLanguage */
    protected ilLanguage $lng;

    /** @var ilDBInterface */
    protected ilDBInterface $db;

    /** @var ilTabsGUI */
    protected ilTabsGUI $tabs;

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    /** @var ilSeo */
    protected ilSeo $seo;

    /** @var ilSeoMetadataFields */
    protected ilSeoMetadataFields $fields;

    /** @var ilSeoMetadataEditor */
    protected ilSeoMetadataEditor $editor;

    /** @var ilSeoInitialValues */
    protected ilSeoInitialValues $initial_values;

    /** @var ilSeoSettings */
    protected ilSeoSettings $settings;

    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->lng = $DIC->language();
        $this->db = $DIC->database();
        $this->tabs = $DIC->tabs();

        $this->plugin = ilSeoPlugin::getInstance();
        $this->seo = new ilSeo();
        $this->fields = new ilSeoMetadataFields($this->plugin, $this->lng);
        $this->editor = new ilSeoMetadataEditor($this->plugin, $this->lng, $this->seo);
        $this->initial_values = new ilSeoInitialValues($this->seo);
        $this->settings = new ilSeoSettings();

        $this->lng->loadLanguageModule(ilSeoPlugin::PREFIX);
        $this->lng->loadLanguageModule("content");
    }

    /**
     * Every command checks "write" on the object. The metabar slate does not pass through here.
     *
     * @throws ilException if the command is not known
     * @return void
     */
    public function executeCommand(): void
    {
        if (!$this->plugin->isActive()) {
            throw new ilException("Plugin not active.");
        }

        $cmd = $this->ctrl->getCmd();

        // ilCtrl does not token-check a request that omits cmdClass.
        if (ilSeoRequestGuard::refuses($cmd, $this->getUnsafeGetCommands())) {
            $this->redirectWithoutCommand("err_invalid_token");
            return;
        }

        switch ($cmd) {
            case self::CMD_QUICK_SAVE:
            case self::CMD_CONFIGURE:
            case self::CMD_SAVE:
            case self::CMD_DELETE_REQUEST:
            case self::CMD_DELETE:
            case self::CMD_CONFIRM_HOMEPAGE:
            case self::CMD_APPLY_HOMEPAGE:
                $this->$cmd();
                break;

            case "":
                $this->redirectWithoutCommand("request_not_processed");
                break;

            default:
                throw new ilException("Unknown command: '$cmd'");
        }
    }

    /**
     * ilCtrl treats a POST without "cmd=post" as GET, so every writing command is listed.
     * @return string[]
     */
    public function getUnsafeGetCommands(): array
    {
        return [
            self::CMD_DELETE,
            self::CMD_QUICK_SAVE,
            self::CMD_SAVE,
            self::CMD_APPLY_HOMEPAGE,
        ];
    }

    /**
     * No "cmd=post" form action exists here.
     * @return string[]
     */
    public function getSafePostCommands(): array
    {
        return [];
    }

    /**
     * ilCtrl empties the command on a rejected rtoken; redirect to the object with a notice.
     *
     * @param string $message_key language key of the notice to show
     * @throws ilException if the request carries no ref_id either
     * @return void
     */
    private function redirectWithoutCommand(string $message_key): void
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("ref_id")) {
            throw new ilException("No command given and no ref_id to return to.");
        }

        $ref_id = $query->retrieve("ref_id", $DIC->refinery()->kindlyTo()->int());
        $this->tpl->setOnScreenMessage("failure", $this->plugin->txt($message_key), true);
        $this->ctrl->redirectToUrl(ilLink::_getLink($ref_id));
    }

    /**
     * @param ilObject $object
     * @return string
     */
    protected function getCurrentLanguageOfObject($object): string
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        $refinery = $DIC->refinery();

        if ($query->has("transl")) {
            return $query->retrieve("transl", $refinery->kindlyTo()->string());
        }

        $available = $this->getAvailableLanguageCodes($object);
        $default = ilSeoLanguage::getDefaultLang();
        $user_lang = $this->lng->getLangKey();

        if (in_array($user_lang, $available, true)) {
            return $user_lang;
        }

        return in_array($default, $available, true) ? $default : ($available[0] ?? $default);
    }

    /**
     * @param ilObject $object
     * @return array<string,string> keyword => label
     */
    protected function getLanguagesOfObject($object): array
    {
        $result = [];
        foreach ($this->getAvailableLanguageCodes($object) as $key) {
            $result[$key] = $this->lng->txt("meta_l_" . $key);
        }
        return $result;
    }

    /**
     * An empty translation list means translation was never activated, so no restriction.
     *
     * @param ilObject $object
     * @return string[] language codes
     */
    private function getAvailableLanguageCodes($object): array
    {
        $default = $this->settings->getDefaultLang();
        $secondary = $this->settings->getSecondaryLangs();
        $configured = array_values(array_unique(array_merge($default !== "" ? [$default] : [], $secondary)));

        $object_langs = array_keys(ilObjectTranslation::getInstance($object->getId())->getLanguages());
        if (empty($object_langs)) {
            return $configured;
        }

        $available = array_values(array_intersect($configured, $object_langs));
        if (!empty($available)) {
            return $available;
        }

        // Never leave the language selector empty.
        return $default !== "" ? [$default] : [];
    }

    /**
     * @throws ilException if: missing ref_id; not found; permission denied.
     * @return ilObject
     */
    protected function checkObjectFromRequest(): ilObject
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        $refinery = $DIC->refinery();

        if (!$query->has("ref_id")) {
            throw new ilException("Ref_id not set!");
        }
        $ref_id = $query->retrieve("ref_id", $refinery->kindlyTo()->int());

        $object = ilObjectFactory::getInstanceByRefId($ref_id);
        if ($object == null) {
            throw new ilObjectException("Object must exist!");
        }

        if (!ilSeoAccess::canEditObject($ref_id)) {
            throw new ilPermissionException("Permission denied");
        }

        return $object;
    }

    /**
     * Preview, form and save must resolve the same row.
     *
     * @param string $obj_type
     * @return array{0: ilSeoSecondaryComponent|null, 1: bool} [natural
     *     secondary component, switch active]
     */
    private function resolveEditTarget(string $obj_type): array
    {
        global $DIC;
        $query = $DIC->http()->wrapper()->query();

        $natural = $this->seo->getSecondaryComponentFromRequest($obj_type);
        $switched_to_object = $natural !== null && $query->has(self::PARAM_SWITCH_TO_OBJECT);

        return [$natural, $switched_to_object];
    }

    /**
     * @throws LogicException if ref_id not set
     * @return ILIAS\UI\Component\Input\Container\Form\Standard
     */
    public function initQuickForm(): ILIAS\UI\Component\Input\Container\Form\Standard
    {
        global $DIC;

        $factory = $DIC->ui()->factory();

        $object = $this->checkObjectFromRequest();
        $ref_id = $object->getRefId();
        $obj_type = $object->getType();
        $lang = $this->getCurrentLanguageOfObject($object);

        $secondary_key = $this->seo->getSecondaryComponentFromRequest($obj_type);
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;
        $db_lang = ilSeoLanguage::toDbLang($lang);
        $seo_data = $this->seo->fetchById($ref_id, $secondary_value, $db_lang);
        // The draft only changes shown values; submitLabel() reads the stored row.
        $form_seo_data = ilSeoPendingHomepage::mergeIntoSeoData($seo_data, $ref_id, $secondary_value, $db_lang);
        $values = $this->initial_values->initialValues($form_seo_data, $object, $secondary_value, $db_lang);

        $this->ctrl->setParameterByClass(self::class, "ref_id", $ref_id);
        if ($secondary_key != null) {
            $this->ctrl->setParameterByClass(self::class, $secondary_key->key, $secondary_value);
        }
        // In the action, so quickSave() gets the resolved language.
        $this->ctrl->setParameterByClass(self::class, "transl", $lang);

        return $factory->input()->container()->form()->standard(
            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_QUICK_SAVE),
            [
                $this->fields->permalinkInput($values),
                $this->fields->titleInput($values),
                $this->fields->descriptionInput($values),
            ]
        )->withSubmitLabel($this->fields->submitLabel($seo_data));
    }

    /**
     * Must be built before the page writes its script block, or KS assets are lost.
     *
     * @throws LogicException if ref_id not set
     * @return string html
     */
    public function renderQuickForm(): string
    {
        global $DIC;

        $renderer = $DIC->ui()->renderer();

        $object = $this->checkObjectFromRequest();
        $secondary_key = $this->seo->getSecondaryComponentFromRequest($object->getType());
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;
        $db_lang = ilSeoLanguage::toDbLang($this->getCurrentLanguageOfObject($object));

        $this->injectSlateAssets();

        // Before advancedTrigger(): its async URL inherits the parameters set here.
        $form = $this->initQuickForm();
        [$modal, $trigger] = $this->advancedTrigger();

        $components = [
            $this->editor->head($object->getRefId(), $secondary_value, $db_lang, $object)->withMainAction($trigger),
        ];
        if (ilSeoPendingHomepage::isPendingFor($object->getRefId(), $secondary_value, $db_lang)) {
            $components[] = $this->editor->pendingHomepageNotice();
        }
        $components[] = $form;
        $components[] = $modal;

        $html = $renderer->render($components);

        return '<div class="seo-slate">' . $html . '</div>';
    }

    /**
     * Standard button: Item::withMainAction() takes no shy button.
     *
     * @return array{0: ILIAS\UI\Component\Modal\RoundTrip,
     *     1: ILIAS\UI\Component\Button\Standard}
     */
    private function advancedTrigger(): array
    {
        global $DIC;

        $factory = $DIC->ui()->factory();

        $modal = $factory->modal()->roundtrip($this->plugin->txt("seo_edit"), [])
            ->withCancelButtonLabel($this->lng->txt("close"))
            ->withOnLoadCode(function ($id) {
                // Force the modal out of the meta bar.
                return "document.getElementById('mainspacekeeper').appendChild(document.getElementById('{$id}'));";
            });

        $this->ctrl->setParameterByClass(self::class, "replaceSignal", $modal->getReplaceSignal()->getId());
        $modal = $modal->withAsyncRenderUrl(
            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_CONFIGURE)
        );

        $button = $factory->button()->standard($this->plugin->txt("advanced_settings"), "#")
            ->withOnClick($modal->getShowSignal());

        return [$modal, $button];
    }

    /**
     * @throws ilPermissionException if ref_id writable by user
     * @return void
     */
    public function quickSave(): void
    {
        global $DIC;

        $object = $this->checkObjectFromRequest();
        $ref_id = $object->getRefId();

        if (!ilSeoAccess::canEditObject($ref_id)) {
            throw new ilPermissionException("Permission denied.");
        }

        $obj_type = $object->getType();
        $secondary_component = $this->seo->getSecondaryComponentFromRequest($obj_type);
        $secondary_value = $secondary_component !== null ? $secondary_component->value : 0;

        $page_url = $this->editedPageUrl($object, $secondary_value);

        $form = $this->initQuickForm()->withRequest($DIC->http()->request());
        $data = $form->getData();

        if ($data === null) {
            $this->rejectSave($page_url, ilSeoFormValidation::failureMessage($form->getInputs(), $this->plugin));
            return;
        }

        ilSession::clear("seo_alerts");

        // Positional: [0] permalink, [1] title, [2] description.
        $lang = ilSeoLanguage::toDbLang($this->getCurrentLanguageOfObject($object));
        $permalink = trim((string) ($data[0] ?? ""));
        $title = trim((string) ($data[1] ?? ""));
        $description = trim((string) ($data[2] ?? ""));

        if (ilSeoPermalink::isReserved($permalink)) {
            $this->rejectSave($page_url, $this->plugin->txt("permalink_reserved"));
            return;
        }

        // Preserves robots, priority and frequency.
        $existing = $this->seo->fetchById($ref_id, $secondary_value, $lang);
        $robots = $existing["robots"] ?? ilSeoRobots::DEFAULT_VALUE;
        $priority = ilSeoPriority::normalize((int) ($existing["priority"] ?? ilSeoPriority::DEFAULT_VALUE));
        $frequency = ilSeoFrequency::normalize((string) ($existing["frequency"] ?? ""));

        if ($permalink === "") {
            $this->routeToHomepageConfirmation(
                $ref_id,
                $secondary_value,
                $lang,
                $title,
                $description,
                $robots,
                $priority,
                $frequency,
                $page_url
            );
            return;
        }

        $result = $this->seo->save(
            $ref_id,
            $secondary_value,
            $lang,
            $permalink,
            $title,
            $description,
            $robots,
            $priority,
            $frequency,
            false
        );

        if (!$result) {
            $this->rejectSave($page_url, $this->plugin->txt("permalink_already_exists"));
            return;
        }

        ilSeoPendingHomepage::clearIfMatches($ref_id, $secondary_value, $lang);
        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("metadata_saved"), true);
        $this->ctrl->redirectToUrl($page_url);
    }

    /**
     * Back to the edited page, not its object: a retry there would write the object's row.
     *
     * @param ilObject $object
     * @param int $secondary_value secondary_id of the edited row, 0 for the
     *     object itself
     * @return string
     */
    private function editedPageUrl(ilObject $object, int $secondary_value): string
    {
        return HandlerFactory::forType($object->getType())
            ->pageUrl($object->getRefId(), $secondary_value);
    }

    /**
     * Neither form can re-render inside the core page, so the message carries the reason.
     *
     * @param string $page_url as resolved by editedPageUrl()
     * @param string $message
     * @return void
     */
    private function rejectSave(string $page_url, string $message): void
    {
        $this->tpl->setOnScreenMessage("failure", $message, true);
        $this->ctrl->redirectToUrl($page_url);
    }

    /**
     * Uniqueness is tested first; the pending row travels in session.
     *
     * @param int $ref_id
     * @param int $secondary_value
     * @param string $lang
     * @param string $title
     * @param string $description
     * @param string $robots
     * @param int $priority
     * @param string $frequency
     * @param string $return_url where the confirm/cancel actions lead back to
     * @return void
     */
    private function routeToHomepageConfirmation(
        int $ref_id,
        int $secondary_value,
        string $lang,
        string $title,
        string $description,
        string $robots,
        int $priority,
        string $frequency,
        string $return_url
    ): void {
        if ($this->seo->isPermalinkTaken("", $ref_id, $secondary_value)) {
            $this->rejectSave($return_url, $this->plugin->txt("homepage_already_exists"));
            return;
        }

        ilSeoPendingHomepage::stash(
            $ref_id,
            $secondary_value,
            $lang,
            $title,
            $description,
            $robots,
            $priority,
            $frequency,
            $return_url
        );

        $this->ctrl->setParameterByClass(self::class, "ref_id", $ref_id);
        $this->ctrl->redirectToUrl(
            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_CONFIRM_HOMEPAGE)
        );
    }

    /**
     * Never throws: stale requests land like an expired draft.
     *
     * @return int|null
     */
    private function resolveHomepageConfirmationRefId(): ?int
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("ref_id")) {
            return null;
        }
        $ref_id = $query->retrieve("ref_id", $DIC->refinery()->kindlyTo()->int());

        if (ilObjectFactory::getInstanceByRefId($ref_id, false) === null) {
            return null;
        }

        return ilSeoAccess::canConfirmHomepage($ref_id) ? $ref_id : null;
    }

    /**
     * One message for all cases, so an unauthorized visitor learns nothing about drafts.
     *
     * @param int|null $ref_id resolved target, null when the request named none
     *     at all
     * @return void
     */
    private function landNoHomepageConfirmation(?int $ref_id): void
    {
        $this->tpl->setOnScreenMessage("info", $this->plugin->txt("homepage_confirm_expired"), true);
        $this->ctrl->redirectToUrl(
            $ref_id !== null ? ilLink::_getLink($ref_id) : ilLink::_getLink(ROOT_FOLDER_ID)
        );
    }

    /**
     * @return void
     */
    public function confirmHomepage(): void
    {
        global $DIC;

        $factory = $DIC->ui()->factory();
        $renderer = $DIC->ui()->renderer();

        $ref_id = $this->resolveHomepageConfirmationRefId();
        $pending = $ref_id !== null ? ilSeoPendingHomepage::peek() : null;

        if ($ref_id === null || $pending === null || (int) ($pending["ref_id"] ?? null) !== $ref_id) {
            $this->landNoHomepageConfirmation($ref_id);
            return;
        }

        $object = ilObjectFactory::getInstanceByRefId($ref_id, false);
        $title = $object !== null ? $object->getTitle() : "#" . $ref_id;

        $this->ctrl->setParameterByClass(self::class, "ref_id", $ref_id);
        $confirm_url = $this->ctrl->getLinkTargetByClass(
            [ilUIPluginRouterGUI::class, self::class],
            self::CMD_APPLY_HOMEPAGE
        );

        $message = $factory->messageBox()->confirmation(
            sprintf($this->plugin->txt("homepage_confirm_message"), ilSeoEscape::html($title))
        );

        $html = $renderer->render([
            $message,
            $factory->button()->primary($this->plugin->txt("homepage_confirm_action"), $confirm_url),
            $factory->button()->standard($this->lng->txt("cancel"), (string) $pending["return_url"]),
        ]);

        $this->tpl->setTitle($this->plugin->txt("homepage_confirm_title"));
        $this->tpl->setContent($html);
        $this->tpl->printToStdout();
    }

    /**
     * Re-test uniqueness: another admin may have claimed the homepage meanwhile.
     *
     * @return void
     */
    public function applyHomepage(): void
    {
        $ref_id = $this->resolveHomepageConfirmationRefId();
        $pending = $ref_id !== null ? ilSeoPendingHomepage::peek() : null;

        if ($ref_id === null || $pending === null || (int) ($pending["ref_id"] ?? null) !== $ref_id) {
            $this->landNoHomepageConfirmation($ref_id);
            return;
        }

        $secondary_value = (int) $pending["secondary_id"];
        $lang = (string) $pending["lang"];
        $return_url = (string) $pending["return_url"];

        if ($this->seo->isPermalinkTaken("", $ref_id, $secondary_value)) {
            ilSeoPendingHomepage::clear();
            $this->rejectSave($return_url, $this->plugin->txt("homepage_already_exists"));
            return;
        }

        $result = $this->seo->save(
            $ref_id,
            $secondary_value,
            $lang,
            "",
            (string) $pending["title"],
            (string) $pending["description"],
            (string) $pending["robots"],
            (int) $pending["priority"],
            (string) $pending["frequency"],
            true
        );

        ilSeoPendingHomepage::clear();

        if (!$result) {
            // Lost the race: the homepage was claimed meanwhile.
            $this->rejectSave($return_url, $this->plugin->txt("homepage_already_exists"));
            return;
        }

        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("metadata_saved"), true);
        $this->ctrl->redirectToUrl($return_url);
    }

    /**
     * @throws LogicException if ref_id not set
     * @return ILIAS\UI\Component\Input\Container\Form\Standard
     */
    public function initAdvancedForm(): ILIAS\UI\Component\Input\Container\Form\Standard
    {
        global $DIC;

        $factory = $DIC->ui()->factory();

        $object = $this->checkObjectFromRequest();
        $ref_id = $object->getRefId();
        $obj_type = $object->getType();

        [$natural_secondary, $switched_to_object] = $this->resolveEditTarget($obj_type);
        $secondary_key = $switched_to_object ? null : $natural_secondary;
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;

        $db_lang = ilSeoLanguage::toDbLang($this->getCurrentLanguageOfObject($object));
        $seo_data = $this->seo->fetchById($ref_id, $secondary_value, $db_lang);
        // The draft only changes shown values; submitLabel() reads the stored row.
        $form_seo_data = ilSeoPendingHomepage::mergeIntoSeoData($seo_data, $ref_id, $secondary_value, $db_lang);
        $values = $this->initial_values->initialValues($form_seo_data, $object, $secondary_value, $db_lang);

        $this->ctrl->saveParameterByClass(self::class, "ref_id");

        // Propagated even under the switch, matching presentationItem().
        if ($natural_secondary !== null) {
            $this->ctrl->setParameterByClass(self::class, $natural_secondary->key, $natural_secondary->value);
        }

        // Carries the switch to the POST action, so save() matches what was shown.
        if ($switched_to_object) {
            $this->ctrl->setParameterByClass(self::class, self::PARAM_SWITCH_TO_OBJECT, "1");
        }

        // saveParameterByClass() is unreliable when transl comes from the async URL.
        $this->ctrl->setParameterByClass(self::class, "transl", $this->getCurrentLanguageOfObject($object));

        return $factory->input()->container()->form()->standard(
            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_SAVE),
            $this->editor->inputs($values, $form_seo_data)
        )->withSubmitLabel($this->fields->submitLabel($seo_data));
    }

    /**
     * @return never
     */
    public function configure(): never
    {
        global $DIC;

        $factory = $DIC->ui()->factory();
        $renderer = $DIC->ui()->renderer();
        $query = $DIC->http()->wrapper()->query();

        if (!$query->has("replaceSignal")) {
            exit;
        }

        $this->ctrl->saveParameterByClass(self::class, "replaceSignal");
        $this->ctrl->saveParameterByClass(self::class, "ref_id");
        // The form POST URL must carry transl.
        $this->ctrl->saveParameterByClass(self::class, "transl");

        $item = $this->presentationItem();
        $form = $this->initAdvancedForm();

        // Only to detect a pending draft.
        $object = $this->checkObjectFromRequest();
        [$natural_secondary, $switched_to_object] = $this->resolveEditTarget($object->getType());
        $secondary_key = $switched_to_object ? null : $natural_secondary;
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;
        $db_lang = ilSeoLanguage::toDbLang($this->getCurrentLanguageOfObject($object));

        $content = ilSeoPendingHomepage::isPendingFor($object->getRefId(), $secondary_value, $db_lang)
            ? [$this->editor->pendingHomepageNotice(), $item]
            : $item;

        // The modal renders its own submit button, so it needs the label.
        $modal = $factory->modal()->roundtrip(
            $this->plugin->txt("seo_edit"),
            $content,
            $form->getInputs(),
            $form->getPostURL()
        )->withSubmitLabel($form->getSubmitLabel() ?? $this->lng->txt("save"));

        echo $renderer->renderAsync($modal);
        exit;
    }

    /**
     * One dropdown: Item::withActions() accepts only one.
     *
     * @param ilObject $object
     * @param string $obj_type
     * @param ilSeoSecondaryComponent|null $natural_secondary the page context's
     *     own secondary_id, ignoring the switch override; null means none
     *     exists for this view (e.g. an object-level list), so nothing
     *     unambiguous to switch to
     * @param bool $switched_to_object whether the switch override is currently
     *     active
     * @param ILIAS\UI\Implementation\Component\ReplaceSignal $replace_signal
     * @return ILIAS\UI\Component\Dropdown\Standard|null
     */
    private function buildActionsDropdown(
        ilObject $object,
        string $obj_type,
        ?ilSeoSecondaryComponent $natural_secondary,
        bool $switched_to_object,
        ILIAS\UI\Implementation\Component\ReplaceSignal $replace_signal
    ): ?ILIAS\UI\Component\Dropdown\Standard {
        global $DIC;
        $factory = $DIC->ui()->factory();
        $query = $DIC->http()->wrapper()->query();
        $refinery = $DIC->refinery();

        // setParameterByClass() in the loop leaves "transl" on the last language, so restore it.
        $current_transl = $query->has("transl")
            ? $query->retrieve("transl", $refinery->kindlyTo()->string())
            : null;

        $languages = $this->getLanguagesOfObject($object);
        $has_language_options = count($languages) > 1;
        $options = [];

        foreach ($has_language_options ? $languages : [] as $lang_key => $label) {
            $this->ctrl->setParameterByClass(self::class, "transl", $lang_key);
            $options[] = $factory->button()->shy($label, "#")->withOnClick(
                $replace_signal->withAsyncRenderUrl(
                    $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_CONFIGURE)
                )
            );
        }
        if ($has_language_options) {
            $this->ctrl->setParameterByClass(self::class, "transl", $current_transl);
        }

        if ($natural_secondary !== null) {
            $switch_label = $switched_to_object
                ? sprintf($this->plugin->txt("advanced_switch_to_page"), $this->plugin->txt("advanced_content_type_{$obj_type}"))
                : sprintf($this->plugin->txt("advanced_switch_to_object"), $this->lng->txt("obj_{$obj_type}"));

            // Flipped for this one link, then restored.
            $this->ctrl->setParameterByClass(self::class, self::PARAM_SWITCH_TO_OBJECT, $switched_to_object ? null : "1");
            $options[] = $factory->button()->shy($switch_label, "#")->withOnClick(
                $replace_signal->withAsyncRenderUrl(
                    $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_CONFIGURE)
                )
            );
            $this->ctrl->setParameterByClass(self::class, self::PARAM_SWITCH_TO_OBJECT, $switched_to_object ? "1" : null);
        }

        if ($options === []) {
            return null;
        }

        $label = ($has_language_options && $natural_secondary === null)
            ? $this->lng->txt("switch_language")
            : $this->plugin->txt("advanced_actions_label");

        return $factory->dropdown()->standard($options)->withLabel($label);
    }

    /**
     * @return ILIAS\UI\Component\Item\Standard
     */
    public function presentationItem(): ILIAS\UI\Component\Item\Standard
    {
        global $DIC;

        $factory = $DIC->ui()->factory();
        $query = $DIC->http()->wrapper()->query();
        $refinery = $DIC->refinery();

        $object = $this->checkObjectFromRequest();
        $obj_type = $object->getType();

        [$natural_secondary, $switched_to_object] = $this->resolveEditTarget($obj_type);
        $secondary_key = $switched_to_object ? null : $natural_secondary;
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;
        // Propagated even under the switch; the flag is set separately.
        if ($natural_secondary !== null) {
            $this->ctrl->setParameterByClass(self::class, $natural_secondary->key, $natural_secondary->value);
        }
        if ($switched_to_object) {
            $this->ctrl->setParameterByClass(self::class, self::PARAM_SWITCH_TO_OBJECT, "1");
        }

        $lang = $query->has("transl")
            ? $query->retrieve("transl", $refinery->kindlyTo()->string())
            : "-";

        $signal_id = $query->retrieve("replaceSignal", $refinery->kindlyTo()->string());
        $replace_signal = new ILIAS\UI\Implementation\Component\ReplaceSignal($signal_id);

        $db_lang = ilSeoLanguage::toDbLang($lang);
        $item = $this->editor->head($object->getRefId(), $secondary_value, $db_lang, $object);

        $actions = $this->buildActionsDropdown($object, $obj_type, $natural_secondary, $switched_to_object, $replace_signal);
        if ($actions !== null) {
            $item = $item->withActions($actions);
        }

        if ($this->seo->fetchById($object->getRefId(), $secondary_value, $db_lang) !== null) {
            $delete_button = $factory->button()->standard($this->lng->txt("delete"), "#")
                ->withOnClick(
                    $replace_signal->withAsyncRenderUrl(
                        $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_DELETE_REQUEST)
                    )
                );
            $item = $item->withMainAction($delete_button);
        }

        return $item;
    }

    /**
     * @return void
     */
    public function save(): void
    {
        global $DIC;
        $factory = $DIC->ui()->factory();
        $request = $DIC->http()->request();

        if ("POST" !== $request->getMethod()) {
            throw new ilFormException("Not a POST request. Cannot save.");
        }

        $object = $this->checkObjectFromRequest();
        $ref_id = $object->getRefId();
        $obj_type = $object->getType();

        // save() must match what the form showed.
        [, $switched_to_object] = $this->resolveEditTarget($obj_type);
        $secondary_key = $switched_to_object ? null : $this->seo->getSecondaryComponentFromRequest($obj_type);
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;
        $page_url = $this->editedPageUrl($object, $secondary_value);

        // Same language the form was built with.
        $lang = ilSeoLanguage::toDbLang($this->getCurrentLanguageOfObject($object));

        $modal = $factory->modal()->roundtrip("", null, $this->initAdvancedForm()->getInputs())
            ->withRequest($request);
        $data = $modal->getData();

        if ($data === null) {
            $this->rejectSave($page_url, ilSeoFormValidation::failureMessage($modal->getInputs(), $this->plugin));
            return;
        }

        // Keeps priority/frequency while the index group is off.
        $existing = $this->seo->fetchById($ref_id, $secondary_value, $lang);
        $values = $this->editor->decode($data, $existing);

        if (ilSeoPermalink::isReserved($values["permalink"])) {
            $this->rejectSave($page_url, $this->plugin->txt("permalink_reserved"));
            return;
        }

        if ($values["permalink"] === "") {
            $this->routeToHomepageConfirmation(
                $ref_id,
                $secondary_value,
                $lang,
                $values["title"],
                $values["description"],
                $values["robots"],
                $values["priority"],
                $values["frequency"],
                $page_url
            );
            return;
        }

        $result = $this->seo->save(
            $ref_id,
            $secondary_value,
            $lang,
            $values["permalink"],
            $values["title"],
            $values["description"],
            $values["robots"],
            $values["priority"],
            $values["frequency"],
            false
        );

        if (!$result) {
            $this->rejectSave($page_url, $this->plugin->txt("permalink_already_exists"));
            return;
        }

        ilSeoPendingHomepage::clearIfMatches($ref_id, $secondary_value, $lang);
        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("metadata_saved"), true);
        $this->ctrl->redirectToUrl($page_url);
    }

    /**
     * Carry the switch, or an object-level delete would hit the page row.
     *
     * @return never
     */
    public function delete(): never
    {
        global $DIC;

        $factory = $DIC->ui()->factory();
        $renderer = $DIC->ui()->renderer();
        $query = $DIC->http()->wrapper()->query();
        $refinery = $DIC->refinery();

        if (!$query->has("replaceSignal")) {
            exit;
        }

        $object = $this->checkObjectFromRequest();

        $this->ctrl->saveParameterByClass(self::class, "replaceSignal");
        $this->ctrl->saveParameterByClass(self::class, "ref_id");
        $this->ctrl->saveParameterByClass(self::class, self::PARAM_SWITCH_TO_OBJECT);

        if ($query->has("transl")) {
            $this->ctrl->saveParameterByClass(self::class, "transl");
        }

        $obj_type = $object->getType();

        $secondary_key = $this->seo->getSecondaryComponentFromRequest($obj_type);
        $secondary_value = $secondary_key !== null ? $secondary_key->value : 0;

        if ($secondary_key != null) {
            $this->ctrl->setParameterByClass(self::class, $secondary_key->key, $secondary_value);
        }

        $signal_id = $query->retrieve("replaceSignal", $refinery->kindlyTo()->string());
        $replace_signal = new ILIAS\UI\Implementation\Component\ReplaceSignal($signal_id);

        $modal = $factory->modal()->roundtrip(
            $this->plugin->txt("reset_metadata"),
            [
                $factory->button()->shy($this->lng->txt("back"), "#")
                    ->withOnClick(
                        $replace_signal->withAsyncRenderUrl(
                            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_CONFIGURE)
                        )
                    ),
                $factory->messageBox()->confirmation(sprintf(
                    $this->plugin->txt("reset_metadata_message"),
                    ilSeoEscape::html($this->displayLanguage())
                )),
            ]
        )
            ->withActionButtons([
                $factory->button()->primary(
                    $this->lng->txt("delete"),
                    $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, self::class], self::CMD_DELETE)
                ),
            ]);

        echo $renderer->renderAsync($modal);
        exit;
    }

    /**
     * Resolved like save(), and only for the shown language.
     *
     * @throws ilPermissionException if ref_id not writable by user
     * @return void
     */
    public function doDelete(): void
    {
        $object = $this->checkObjectFromRequest();
        $ref_id = $object->getRefId();
        $obj_type = $object->getType();

        [, $switched_to_object] = $this->resolveEditTarget($obj_type);
        $secondary_component = $switched_to_object ? null : $this->seo->getSecondaryComponentFromRequest($obj_type);
        $secondary_value = $secondary_component !== null ? $secondary_component->value : 0;

        $display_lang = $this->displayLanguage();
        $page_url = $this->editedPageUrl($object, $secondary_value);
        $this->seo->delete($ref_id, $secondary_value, ilSeoLanguage::toDbLang($display_lang));

        $this->tpl->setOnScreenMessage(
            "success",
            sprintf($this->plugin->txt("metadata_deleted"), ilSeoEscape::html($display_lang)),
            true
        );
        $this->ctrl->redirectToUrl($page_url);
    }

    /**
     * @return string
     */
    private function displayLanguage(): string
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("transl")) {
            return ilSeoLanguage::getDefaultLang();
        }

        $transl = $query->retrieve("transl", $DIC->refinery()->kindlyTo()->string());

        return $transl === "-" ? ilSeoLanguage::getDefaultLang() : $transl;
    }

    /**
     * Full-page render only: addCss() is discarded on async requests.
     *
     * @return void
     */
    private function injectSlateAssets(): void
    {
        $this->tpl->addCss(ilSeoPlugin::PLUGIN_DIR . "/templates/css/seo-slate.css");

        ilSeoMetadataFields::injectPermalinkAssets($this->tpl);
    }
}
