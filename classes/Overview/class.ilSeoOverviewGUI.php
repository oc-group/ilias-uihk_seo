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
 * @ilCtrl_isCalledBy ilSeoOverviewGUI: ilSeoConfigGUI
 */
class ilSeoOverviewGUI implements ilCtrlSecurityInterface
{
    /** @var string show the Overview screen command */
    public const CMD_SHOW = "show";

    /** @var string session key for the Overview screen's KS Filter (ilUIFilterService) */
    public const FILTER_ID = "uihk_seo_pages_filter";

    /** @var string edit page command */
    public const CMD_PAGE_EDIT = "editPage";

    /** @var string update page command */
    public const CMD_PAGE_UPDATE = "updatePage";

    /** @var string show mass edit command */
    public const CMD_SHOW_MASS_EDIT = "showMassEdit";

    /** @var string apply mass edit command */
    public const CMD_APPLY_MASS_EDIT = "applyMassEdit";

    /** @var string show mass delete command */
    public const CMD_SHOW_MASS_DELETE = "showMassDelete";

    /** @var string apply mass delete command */
    public const CMD_APPLY_MASS_DELETE = "applyMassDelete";

    /** @var string delete page request command */
    public const CMD_PAGE_DELETE_REQUEST = "deletePageRequest";

    /** @var string delete page command */
    public const CMD_PAGE_DELETE = "deletePage";

    /** @var string[] offered by the mass-edit form and enforced again by applyMassEdit() */
    private const MASS_EDIT_INDEX_OPTIONS = ["index", "noindex"];

    /** @var string[] */
    private const MASS_EDIT_FOLLOW_OPTIONS = ["follow", "nofollow"];

    /** @var ilCtrlInterface */
    protected ilCtrlInterface $ctrl;

    /** @var ilLanguage */
    protected ilLanguage $lng;

    /** @var ilGlobalTemplateInterface */
    protected ilGlobalTemplateInterface $tpl;

    /** @var \ILIAS\UI\Factory */
    protected \ILIAS\UI\Factory $factory;

    /** @var \ILIAS\UI\Renderer */
    protected \ILIAS\UI\Renderer $renderer;

    /** @var \ILIAS\HTTP\Services */
    protected \ILIAS\HTTP\Services $http;

    /** @var \ILIAS\Refinery\Factory */
    protected \ILIAS\Refinery\Factory $refinery;

    /** @var ilUIService */
    protected ilUIService $ui_service;

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    /** @var ilSeo */
    protected ilSeo $seo;

    /** @var ilSeoMetadataEditor */
    protected ilSeoMetadataEditor $editor;

    /** @var ilSeoOverviewTableGUI */
    protected ilSeoOverviewTableGUI $pages_table;

    /** @var ilSeoGUIRequest */
    protected ilSeoGUIRequest $request;

    /** @var ilSeoSettings */
    protected ilSeoSettings $settings;

    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->lng = $DIC->language();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->factory = $DIC->ui()->factory();
        $this->renderer = $DIC->ui()->renderer();
        $this->http = $DIC->http();
        $this->refinery = $DIC->refinery();
        $this->ui_service = $DIC->uiService();

        $this->plugin = ilSeoPlugin::getInstance();
        $this->seo = new ilSeo();
        $this->editor = new ilSeoMetadataEditor($this->plugin, $this->lng, $this->seo);
        $this->pages_table = new ilSeoOverviewTableGUI();
        $this->request = new ilSeoGUIRequest($this->http, $this->refinery);
        $this->settings = new ilSeoSettings();
    }

    /**
     * Every command lists or changes all pages; the switch is the allowlist for $this->$cmd().
     *
     * @throws ilException if command is not known
     * @return void
     */
    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd(self::CMD_SHOW);

        // cmd=configure is carried through the forward; ILIAS 10 removed setCmd(), so normalise here.
        if ($cmd === ilSeoConfigGUI::CMD_CONFIGURE) {
            $cmd = self::CMD_SHOW;
        }

        switch ($cmd) {
            case self::CMD_PAGE_EDIT:
            case self::CMD_PAGE_DELETE_REQUEST:
                ilSeoAccess::requireAdminWriteAsync();
                break;

            case self::CMD_SHOW:
            case self::CMD_PAGE_UPDATE:
            case self::CMD_SHOW_MASS_EDIT:
            case self::CMD_APPLY_MASS_EDIT:
            case self::CMD_SHOW_MASS_DELETE:
            case self::CMD_APPLY_MASS_DELETE:
            case self::CMD_PAGE_DELETE:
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
     * ilCtrl treats a POST without "cmd=post" as GET, so every writing command is listed.
     * @return string[]
     */
    public function getUnsafeGetCommands(): array
    {
        return [
            self::CMD_PAGE_DELETE,
            self::CMD_PAGE_UPDATE,
            self::CMD_APPLY_MASS_EDIT,
            self::CMD_APPLY_MASS_DELETE,
        ];
    }

    /**
     * Every POST command writes or deletes.
     * @return string[]
     */
    public function getSafePostCommands(): array
    {
        return [];
    }

    /**
     * The permalink script is registered here: the async row modal cannot do it.
     *
     * @return void
     */
    public function show(): void
    {
        ilSeoMetadataFields::injectPermalinkAssets($this->tpl);

        $filter_action = $this->ctrl->getLinkTarget($this, self::CMD_SHOW);
        /**
         * The Select inputs implement the FilterInput that standard() takes.
         * @psalm-suppress InvalidArgument
         */
        $ks_filter = $this->ui_service->filter()->standard(
            self::FILTER_ID,
            $filter_action,
            $this->buildPagesFilterInputs(),
            [
                "lang" => true,
                "robots" => true,
                "frequency" => true,
                ilSeoOverviewTableGUI::COL_SITEMAP_STATUS => true,
            ],
            true,
            true
        );
        $filter = $this->ui_service->filter()->getData($ks_filter) ?? [
            "lang" => "",
            "robots" => "",
            "frequency" => "",
            ilSeoOverviewTableGUI::COL_SITEMAP_STATUS => "",
        ];

        $list_url = ILIAS_HTTP_PATH . "/" . ltrim($this->ctrl->getLinkTarget($this, self::CMD_SHOW), "./");
        [$bulk_builder, $action_token, $bulk_row_token] = $this->pages_table->acquireBulkActions($list_url);

        $query = $this->http->wrapper()->query();
        if ($query->has($action_token->getName())) {
            $action = $query->retrieve($action_token->getName(), $this->refinery->kindlyTo()->string());
            $ids = $this->retrieveRowIds($bulk_row_token->getName());

            if (count($ids) === 0) {
                $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
                $this->ctrl->redirect($this, self::CMD_SHOW);
            }

            // ilCtrl cannot carry an array here; encoded row ids never contain a comma.
            $this->ctrl->setParameter($this, "ids", implode(",", $ids));
            if ($action === ilSeoOverviewTableGUI::ACTION_MASS_EDIT) {
                $this->ctrl->redirect($this, self::CMD_SHOW_MASS_EDIT);
            }
            if ($action === ilSeoOverviewTableGUI::ACTION_MASS_DELETE) {
                $this->ctrl->redirect($this, self::CMD_SHOW_MASS_DELETE);
            }
            $this->ctrl->setParameter($this, "ids", null);
        }

        $edit_url = ILIAS_HTTP_PATH . "/" . ltrim($this->ctrl->getLinkTarget($this, self::CMD_PAGE_EDIT), "./");
        [$edit_builder, $edit_row_token] = $this->pages_table->acquireEditAction($edit_url);

        $table = $this->pages_table->build(
            $bulk_builder,
            $action_token,
            $bulk_row_token,
            $edit_builder,
            $edit_row_token,
            $filter,
            $this->seo->countDistinctPages(),
            $this->http->request(),
            "uihk_seo_pages"
        );

        $this->tpl->setContent($this->renderer->render([
            $ks_filter,
            $table,
        ]));
    }

    /**
     * No "All" option (the renderer adds an empty one); only SQL-decidable statuses.
     * @return array<string,\ILIAS\UI\Component\Input\Container\Filter\FilterInput>
     */
    private function buildPagesFilterInputs(): array
    {
        $default = $this->settings->getDefaultLang();
        $active_langs = array_merge($default !== "" ? [$default] : [], $this->settings->getSecondaryLangs());

        $lang_options = [];
        foreach ($active_langs as $key) {
            $lang_options[$key] = $this->lng->txt("meta_l_" . $key);
        }

        $exclusion_options = [];
        foreach (ilSeoSitemapStatus::SQL_FILTERABLE as $status) {
            $exclusion_options[$status] = $this->plugin->txt(ilSeoSitemapStatus::langKey($status));
        }

        $field_factory = $this->factory->input()->field();

        return [
            "lang" => $field_factory->select($this->plugin->txt("language"), $lang_options),
            "robots" => $field_factory->select($this->plugin->txt("robots"), [
                "index,follow" => $this->plugin->txt("robots_index_follow"),
                "index,nofollow" => $this->plugin->txt("robots_index_nofollow"),
                "noindex,follow" => $this->plugin->txt("robots_noindex_follow"),
                "noindex,nofollow" => $this->plugin->txt("robots_noindex_nofollow"),
            ]),
            "frequency" => $field_factory->select(
                $this->plugin->txt("frequency"),
                ilSeoFrequency::options($this->plugin)
            ),
            ilSeoOverviewTableGUI::COL_SITEMAP_STATUS => $field_factory->select(
                $this->plugin->txt("sitemap_exclusion"),
                $exclusion_options
            ),
        ];
    }

    /**
     * @param string $param_name
     * @return string[]
     */
    private function retrieveRowIds(string $param_name): array
    {
        $query = $this->http->wrapper()->query();
        if (!$query->has($param_name)) {
            return [];
        }

        return $query->retrieve(
            $param_name,
            $this->refinery->custom()->transformation(
                fn ($v) => is_array($v) ? array_map("strval", $v) : [(string) $v]
            )
        );
    }

    /** @return string[] */
    private function retrieveCommaJoinedIds(): array
    {
        $query = $this->http->wrapper()->query();
        if (!$query->has("ids")) {
            return [];
        }
        $joined = $query->retrieve("ids", $this->refinery->kindlyTo()->string());
        return $joined !== "" ? explode(",", $joined) : [];
    }

    /**
     * Ids arrive comma-joined from show().
     *
     * @return void
     */
    protected function showMassEdit(): void
    {
        $ids = $this->retrieveCommaJoinedIds();

        if (count($ids) === 0) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $form = $this->initMassEditForm($ids);
        $this->tpl->setContent($form->getHTML());
    }

    /**
     * @return void
     */
    protected function showMassDelete(): void
    {
        $ids = $this->retrieveCommaJoinedIds();

        if (count($ids) === 0) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->tpl->setOnScreenMessage("question", sprintf($this->plugin->txt("delete_permalink_mass_message"), count($ids)));

        $form = new ilPropertyFormGUI();
        $form->setFormAction($this->ctrl->getFormAction($this, self::CMD_APPLY_MASS_DELETE));

        foreach ($ids as $id) {
            $hidden = new ilHiddenInputGUI("ids[]");
            $hidden->setValue((string) $id);
            $form->addItem($hidden);
        }

        $form->addCommandButton(self::CMD_APPLY_MASS_DELETE, $this->lng->txt("delete"));
        $form->addCommandButton(self::CMD_SHOW, $this->lng->txt("cancel"));

        $this->tpl->setContent($form->getHTML());
    }

    /**
     * @return void
     */
    protected function applyMassDelete(): void
    {
        $post = $this->http->wrapper()->post();
        $ids = $post->has("ids")
            ? $post->retrieve("ids", $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->string()))
            : [];

        if (count($ids) === 0) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        foreach ($ids as $id) {
            $row_id = ilSeoOverviewDataRetrieval::decodeRowId($id);

            $this->seo->delete($row_id["ref_id"], $row_id["secondary_id"], $row_id["lang"]);
        }

        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("permalink_deleted"), true);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    /**
     * @return never
     */
    public function deletePageRequest(): void
    {
        $query = $this->http->wrapper()->query();

        if (!$query->has("replaceSignal") || !$query->has("seo_ref_id")) {
            exit;
        }

        $this->ctrl->saveParameterByClass(self::class, "replaceSignal");
        $this->ctrl->saveParameterByClass(self::class, "seo_ref_id");
        $this->ctrl->saveParameterByClass(self::class, "secondary_id");
        $this->ctrl->saveParameterByClass(self::class, "seo_lang");

        $modal = $this->factory->modal()->roundtrip(
            $this->plugin->txt("delete_permalink"),
            [
                $this->factory->messageBox()->confirmation($this->plugin->txt("delete_permalink_message")),
            ]
        )->withActionButtons([
            $this->factory->button()->standard(
                $this->lng->txt("delete"),
                $this->ctrl->getLinkTarget($this, self::CMD_PAGE_DELETE)
            ),
        ]);

        echo $this->renderer->renderAsync($modal);
        exit;
    }

    /**
     * @return void
     */
    public function deletePage(): void
    {
        $query = $this->http->wrapper()->query();
        $refinery = $this->refinery;

        if (!$query->has("seo_ref_id")) {
            throw new LogicException("SEO: seo_ref_id not set");
        }
        $seo_ref_id = $query->retrieve("seo_ref_id", $refinery->kindlyTo()->int());

        if (!$query->has("seo_lang")) {
            throw new LogicException("SEO: seo_lang not set");
        }
        $lang = $query->retrieve("seo_lang", $refinery->kindlyTo()->string());
        $secondary_id = $query->has("secondary_id")
            ? $query->retrieve("secondary_id", $refinery->kindlyTo()->int())
            : 0;

        $this->seo->delete($seo_ref_id, $secondary_id, $lang);

        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("permalink_deleted"), true);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    /**
     * Row identity arrives through the action's row-id token.
     *
     * @return void
     */
    public function editPage(): void
    {
        $query = $this->http->wrapper()->query();
        $param_name = ilSeoOverviewTableGUI::paramName(ilSeoOverviewTableGUI::PARAM_EDIT_ROW_ID);

        if (!$query->has($param_name)) {
            exit;
        }

        $raw = $query->retrieve(
            $param_name,
            $this->refinery->custom()->transformation(fn ($v) => is_array($v) ? $v : [$v])
        );
        $row_id = ilSeoOverviewDataRetrieval::decodeRowId((string) ($raw[0] ?? ""));
        $ref_id = $row_id["ref_id"];
        $secondary_id = $row_id["secondary_id"];
        $lang = $row_id["lang"];

        // Before getFormAction(): the action has to carry the row parameters.
        $this->primeRowParameters($ref_id, $secondary_id, $lang);

        // Only the field set gets the draft overlay; head and label describe the stored row.
        $seo_data = $this->seo->fetchById($ref_id, $secondary_id, $lang);
        $form_seo_data = ilSeoPendingHomepage::mergeIntoSeoData($seo_data, $ref_id, $secondary_id, $lang);

        $content = [$this->editor->headFromRow($ref_id, $secondary_id, $lang, $this->resolveRowObject($ref_id), $seo_data)];
        if (ilSeoPendingHomepage::isPendingFor($ref_id, $secondary_id, $lang)) {
            $content[] = $this->editor->pendingHomepageNotice();
        }

        $modal = $this->factory->modal()->roundtrip(
            $this->plugin->txt("seo_edit"),
            $content,
            $this->editor->inputsForRow($form_seo_data),
            $this->ctrl->getFormAction(
                $this,
                self::CMD_PAGE_UPDATE
            )
        );

        // The delete button replaces this modal's own content.
        $this->ctrl->setParameter($this, "replaceSignal", $modal->getReplaceSignal()->getId());
        $this->ctrl->saveParameterByClass(self::class, "replaceSignal");

        $modal = $modal->withActionButtons([
            $this->factory->button()->standard(
                $this->lng->txt("delete"),
                "#"
            )->withOnClick(
                $modal->getReplaceSignal()->withAsyncRenderUrl(
                    $this->ctrl->getLinkTarget(
                        $this,
                        self::CMD_PAGE_DELETE_REQUEST
                    )
                )
            ),
        ]);

        // withSubmitLabel() returns a form, so nothing can be chained after it.
        echo $this->renderer->renderAsync($modal->withSubmitLabel($this->editor->submitLabel($seo_data)));
        exit;
    }

    /**
     * ilSelectInputGUI preselects the first option, so the empty "unchanged" entry must lead.
     *
     * @param array<string,string> $options value => label
     * @return array<string,string>
     */
    private function withUnchangedOption(array $options): array
    {
        return ["" => $this->plugin->txt("mass_edit_unchanged")] + $options;
    }

    /**
     * @param string[] $options
     * @return array<string,string>
     */
    protected function massEditOptionLabels(array $options): array
    {
        $labels = [];
        foreach ($options as $option) {
            $labels[$option] = $this->plugin->txt("mass_edit_" . $option);
        }

        return $labels;
    }

    /**
     * @param string[] $ids
     * @return ilPropertyFormGUI
     */
    protected function initMassEditForm(array $ids): ilPropertyFormGUI
    {
        $form = new ilPropertyFormGUI();
        $form->setFormAction(
            $this->ctrl->getFormAction($this, self::CMD_APPLY_MASS_EDIT)
        );

        $index = new ilSelectInputGUI($this->plugin->txt("index"), "index");
        $index->setOptions($this->withUnchangedOption(
            $this->massEditOptionLabels(self::MASS_EDIT_INDEX_OPTIONS)
        ));
        $form->addItem($index);

        $follow = new ilSelectInputGUI($this->plugin->txt("follow"), "follow");
        $follow->setOptions($this->withUnchangedOption(
            $this->massEditOptionLabels(self::MASS_EDIT_FOLLOW_OPTIONS)
        ));
        $form->addItem($follow);

        $priority = new ilNumberInputGUI($this->plugin->txt("priority"), "priority");
        $priority->setInfo($this->plugin->txt("mass_edit_unchanged_info"));
        $priority->setMinValue(ilSeoPriority::MIN);
        $priority->setMaxValue(ilSeoPriority::MAX);
        $form->addItem($priority);

        $frequency = new ilSelectInputGUI($this->plugin->txt("frequency"), "frequency");
        $frequency->setOptions($this->withUnchangedOption(ilSeoFrequency::options($this->plugin)));
        $form->addItem($frequency);

        foreach ($ids as $id) {
            $hidden = new ilHiddenInputGUI("ids[]");
            $hidden->setValue((string) $id);
            $form->addItem($hidden);
        }

        $form->addCommandButton(self::CMD_APPLY_MASS_EDIT, $this->lng->txt("save"));
        $form->addCommandButton(self::CMD_SHOW, $this->lng->txt("cancel"));

        return $form;
    }

    /**
     * SEO rows outlive their object and must stay editable and deletable.
     *
     * @param int $ref_id
     * @return ilObject|null
     */
    private function resolveRowObject(int $ref_id): ?ilObject
    {
        return ilObjectFactory::getInstanceByRefId($ref_id, false);
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return void
     */
    private function primeRowParameters(int $ref_id, int $secondary_id, string $lang): void
    {
        // Prefixed: "ref_id" is ilCtrl routing and "lang" switches the UI language.
        $this->ctrl->setParameter($this, "seo_ref_id", $ref_id);
        $this->ctrl->setParameter($this, "secondary_id", $secondary_id);
        $this->ctrl->setParameter($this, "seo_lang", $lang);
    }

    /**
     * @return void
     */
    public function updatePage(): void
    {
        $request = $this->http->request();
        $query = $this->http->wrapper()->query();
        $refinery = $this->refinery;

        if (!$query->has("seo_ref_id")) {
            throw new LogicException("SEO: seo_ref_id not set");
        }
        $seo_ref_id = $query->retrieve("seo_ref_id", $refinery->kindlyTo()->int());
        $secondary_id = $query->has("secondary_id")
            ? $query->retrieve("secondary_id", $refinery->kindlyTo()->int())
            : 0;

        if (!$query->has("seo_lang")) {
            throw new LogicException("SEO: seo_lang not set");
        }
        $lang = $query->retrieve("seo_lang", $refinery->kindlyTo()->string());

        // Rebuild the field set the modal rendered, so validation matches what was shown.
        $this->primeRowParameters($seo_ref_id, $secondary_id, $lang);

        $existing = $this->seo->fetchById($seo_ref_id, $secondary_id, $lang);

        $form = $this->factory->input()->container()->form()->standard(
            $this->ctrl->getFormAction($this, self::CMD_PAGE_UPDATE),
            $this->editor->inputsForRow($existing)
        )->withRequest($request);

        $data = $form->getData();

        if ($data === null) {
            // Name the field that failed, like the object-level forms.
            $this->tpl->setOnScreenMessage(
                "failure",
                ilSeoFormValidation::failureMessage($form->getInputs(), $this->plugin),
                true
            );
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        // $existing keeps priority/frequency when the index group is off.
        $values = $this->editor->decode($data, $existing);

        if (ilSeoPermalink::isReserved($values["permalink"])) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("permalink_reserved"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        if ($values["permalink"] === "") {
            $this->routeToHomepageConfirmation($seo_ref_id, $secondary_id, $lang, $values);
            return;
        }

        // Through save(): only it checks duplicates and records the history redirect.
        $saved = $this->seo->save(
            $seo_ref_id,
            $secondary_id,
            $lang,
            $values["permalink"],
            $values["title"],
            $values["description"],
            $values["robots"],
            $values["priority"],
            $values["frequency"],
            false
        );

        if (!$saved) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("permalink_already_exists"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        ilSeoPendingHomepage::clearIfMatches($seo_ref_id, $secondary_id, $lang);
        $this->tpl->setOnScreenMessage("success", $this->lng->txt("saved_successfully"), true);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    /**
     * The async modal cannot be reopened by redirect, so both answers return to the list.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @param array{permalink: string, title: string, description: string, robots: string, priority: int, frequency: string} $values
     * @return void
     */
    private function routeToHomepageConfirmation(int $ref_id, int $secondary_id, string $lang, array $values): void
    {
        if ($this->seo->isPermalinkTaken("", $ref_id, $secondary_id)) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("homepage_already_exists"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        ilSeoPendingHomepage::stash(
            $ref_id,
            $secondary_id,
            $lang,
            $values["title"],
            $values["description"],
            $values["robots"],
            $values["priority"],
            $values["frequency"],
            $this->ctrl->getLinkTarget($this, self::CMD_SHOW)
        );

        $this->ctrl->setParameterByClass(ilSeoGUI::class, "ref_id", $ref_id);
        $this->ctrl->redirectToUrl(
            $this->ctrl->getLinkTargetByClass([ilUIPluginRouterGUI::class, ilSeoGUI::class], ilSeoGUI::CMD_CONFIRM_HOMEPAGE)
        );
    }

    /**
     * @param string $value submitted value
     * @param string[] $options the values the form declares
     * @return bool
     */
    private function isValidMassEditOption(string $value, array $options): bool
    {
        return $value === "" || in_array($value, $options, true);
    }

    /**
     * The column is an integer, so fractional values are rejected, not truncated.
     *
     * @param string $priority submitted value
     * @return bool
     */
    private function isValidMassEditPriority(string $priority): bool
    {
        if ($priority === "") {
            return true;
        }

        if (!ctype_digit($priority)) {
            return false;
        }

        $value = (int) $priority;

        return $value >= ilSeoPriority::MIN && $value <= ilSeoPriority::MAX;
    }

    /**
     * @param string $index submitted value
     * @param string $follow submitted value
     * @param string $priority submitted value
     * @param string $frequency submitted value
     * @return bool
     */
    private function isValidMassEditRequest(
        string $index,
        string $follow,
        string $priority,
        string $frequency
    ): bool {
        return $this->isValidMassEditOption($index, self::MASS_EDIT_INDEX_OPTIONS)
            && $this->isValidMassEditOption($follow, self::MASS_EDIT_FOLLOW_OPTIONS)
            && $this->isValidMassEditOption($frequency, ilSeoFrequency::VALUES)
            && $this->isValidMassEditPriority($priority);
    }

    /**
     * null means "leave unchanged".
     *
     * @param array<string,mixed> $row current row (needs "robots")
     * @param string $index "index"/"noindex", or "" to leave unchanged
     * @param string $follow "follow"/"nofollow", or "" to leave unchanged
     * @param string $priority new priority, or "" to leave unchanged
     * @param string $frequency new frequency, or "" to leave unchanged
     * @return array{robots: string|null, priority: int|null, frequency: string|null}
     */
    private function resolveMassEditUpdates(
        array $row,
        string $index,
        string $follow,
        string $priority,
        string $frequency
    ): array {
        $robots = null;

        if ($index !== "" || $follow !== "") {
            // Read the kept directive by name, not position.
            [$current_index, $current_follow] = ilSeoRobots::directives(
                (string) ($row["robots"] ?? ilSeoRobots::DEFAULT_VALUE)
            );

            $robots = implode(",", [
                $index !== "" ? $index : $current_index,
                $follow !== "" ? $follow : $current_follow,
            ]);
        }

        return [
            "robots" => $robots,
            "priority" => $priority !== "" ? (int) $priority : null,
            "frequency" => $frequency !== "" ? $frequency : null,
        ];
    }

    /**
     * @param string $id row key as submitted, in encodeRowId() form
     * @param string $index "index"/"noindex", or "" to leave unchanged
     * @param string $follow "follow"/"nofollow", or "" to leave unchanged
     * @param string $priority new priority, or "" to leave unchanged
     * @param string $frequency new frequency, or "" to leave unchanged
     * @return bool false when the row no longer exists and was skipped
     */
    private function applyMassEditToRow(
        string $id,
        string $index,
        string $follow,
        string $priority,
        string $frequency
    ): bool {
        $row_id = ilSeoOverviewDataRetrieval::decodeRowId($id);

        $row = $this->seo->fetchById($row_id["ref_id"], $row_id["secondary_id"], $row_id["lang"]);

        if ($row === null) {
            // Row deleted meanwhile: skip it, do not fail the batch.
            return false;
        }

        $updates = $this->resolveMassEditUpdates($row, $index, $follow, $priority, $frequency);

        // Not save(): a whole-row write would append history for an untouched permalink.
        $this->seo->updateCrawlDirectives(
            $row_id["ref_id"],
            $row_id["secondary_id"],
            $row_id["lang"],
            $updates["robots"],
            $updates["priority"],
            $updates["frequency"]
        );

        return true;
    }

    /**
     * @return void
     */
    protected function applyMassEdit(): void
    {
        $ids = $this->request->getIds();

        if (count($ids) === 0) {
            $this->tpl->setOnScreenMessage(
                "failure",
                $this->lng->txt("select_at_least_one_object"),
                true
            );
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $index = $this->request->getMassEditIndex();
        $follow = $this->request->getMassEditFollow();
        $priority = $this->request->getMassEditPriority();
        $frequency = $this->request->getMassEditFrequency();

        // These values reach the sitemap: refuse, never coerce.
        if (!$this->isValidMassEditRequest($index, $follow, $priority, $frequency)) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("form_input_not_valid"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $skipped = 0;

        foreach ($ids as $id) {
            if (!$this->applyMassEditToRow($id, $index, $follow, $priority, $frequency)) {
                $skipped++;
            }
        }

        [$message_type, $message] = $skipped > 0
            ? ["info", sprintf($this->plugin->txt("mass_edit_rows_skipped"), $skipped)]
            : ["success", $this->lng->txt("saved_successfully")];

        $this->tpl->setOnScreenMessage($message_type, $message, true);

        $this->ctrl->redirect($this, self::CMD_SHOW);
    }
}
