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
 * @ilCtrl_isCalledBy ilSeoRedirectGUI: ilSeoConfigGUI
 */
class ilSeoRedirectGUI implements ilCtrlSecurityInterface
{
    public const CMD_SHOW = "show";

    public const CMD_ADD = "add";

    public const CMD_EDIT = "edit";

    public const CMD_SAVE = "save";

    public const CMD_CONFIRM = "confirmAction";

    public const CMD_APPLY = "applyAction";

    public const CMD_IMPORT = "import";

    public const CMD_IMPORT_UPLOAD = "importUpload";

    public const CMD_IMPORT_PREVIEW = "importPreview";

    public const CMD_IMPORT_APPLY = "importApply";

    public const CMD_IMPORT_REPORT = "importReport";

    public const CMD_IMPORT_CANCEL = "importCancel";

    public const CMD_EXPORT = "export";

    public const FILTER_ID = "uihk_seo_redirect_filter";

    private const PARAM_ID = "redirect_id";

    private const PARAM_ACTION = "redirect_action";

    private const SESSION_UPLOAD = "uihk_seo_redirect_upload";

    private const SESSION_REPORT = "uihk_seo_redirect_report";

    protected ilCtrlInterface $ctrl;

    protected ilLanguage $lng;

    protected ilGlobalTemplateInterface $tpl;

    protected \ILIAS\UI\Factory $factory;

    protected \ILIAS\UI\Renderer $renderer;

    protected \ILIAS\HTTP\Services $http;

    protected \ILIAS\Refinery\Factory $refinery;

    protected ilUIService $ui_service;

    protected ilSeoPlugin $plugin;

    protected ilSeoRedirectRepository $repository;

    protected ilSeoRedirectValidator $validator;

    protected ilSeoRedirectCsv $csv;

    protected ilSeoRedirectTableGUI $table;

    protected ilSeoRedirectForms $forms;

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
        $this->repository = new ilSeoRedirectRepository($DIC->database());
        $this->validator = new ilSeoRedirectValidator($DIC->database(), ILIAS_HTTP_PATH);
        $this->csv = new ilSeoRedirectCsv($DIC->database(), ILIAS_HTTP_PATH);
        $this->table = new ilSeoRedirectTableGUI();
        $this->forms = new ilSeoRedirectForms($this->plugin, $this->factory);
    }

    /** @throws ilException */
    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd(self::CMD_SHOW);

        if ($cmd === ilSeoConfigGUI::CMD_CONFIGURE) {
            $cmd = self::CMD_SHOW;
        }

        switch ($cmd) {
            case self::CMD_SHOW:
            case self::CMD_ADD:
            case self::CMD_EDIT:
            case self::CMD_SAVE:
            case self::CMD_CONFIRM:
            case self::CMD_APPLY:
            case self::CMD_IMPORT:
            case self::CMD_IMPORT_UPLOAD:
            case self::CMD_IMPORT_PREVIEW:
            case self::CMD_IMPORT_APPLY:
            case self::CMD_IMPORT_REPORT:
            case self::CMD_IMPORT_CANCEL:
            case self::CMD_EXPORT:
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

    /** @return string[] */
    public function getUnsafeGetCommands(): array
    {
        return [
            self::CMD_SAVE,
            self::CMD_APPLY,
            self::CMD_IMPORT_UPLOAD,
            self::CMD_IMPORT_APPLY,
            self::CMD_IMPORT_CANCEL,
        ];
    }

    /**
     * Nothing opts out of POST protection.
     * @return string[]
     */
    public function getSafePostCommands(): array
    {
        return [];
    }

    public function show(): void
    {
        $ks_filter = $this->ui_service->filter()->standard(
            self::FILTER_ID,
            $this->ctrl->getLinkTarget($this, self::CMD_SHOW),
            $this->forms->filterInputs(),
            ["q" => true, "code" => true, "status" => true, "match" => true],
            true,
            true
        );
        $filter = $this->ui_service->filter()->getData($ks_filter) ?? [];

        $confirm_urls = [];
        foreach ($this->actions() as $action) {
            $this->ctrl->setParameter($this, self::PARAM_ACTION, $action);
            $confirm_urls[$action] = $this->absoluteUrl(self::CMD_CONFIRM);
        }
        $this->ctrl->setParameter($this, self::PARAM_ACTION, null);

        $table = $this->table->buildList(
            $this->absoluteUrl(self::CMD_EDIT),
            $confirm_urls,
            $filter,
            $this->http->request()
        );

        $this->tpl->setContent($this->renderer->render([
            $this->factory->messageBox()->info($this->plugin->txt("redirect_intro")),
            $this->factory->button()->primary(
                $this->plugin->txt("redirect_add"),
                $this->ctrl->getLinkTarget($this, self::CMD_ADD)
            ),
            $this->factory->button()->standard(
                $this->plugin->txt("redirect_import"),
                $this->ctrl->getLinkTarget($this, self::CMD_IMPORT)
            ),
            $this->factory->button()->standard(
                $this->plugin->txt("redirect_export"),
                $this->ctrl->getLinkTarget($this, self::CMD_EXPORT)
            ),
            $ks_filter,
            $table,
        ]));
    }

    public function add(): void
    {
        $this->renderForm(
            $this->forms->entryForm(ilSeoRedirectForms::emptyValues(), $this->formAction(null)),
            $this->plugin->txt("redirect_add")
        );
    }

    public function edit(): void
    {
        $ids = $this->rowIds();
        $row = count($ids) === 1 ? $this->repository->fetch($ids[0]) : null;
        if ($row === null) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("redirect_not_found"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->renderForm($this->forms->entryForm([
            "source" => (string) $row["source_path"] . ($row["match_type"] === ilSeoRedirectPath::MATCH_PREFIX ? "*" : ""),
            "match" => (string) $row["match_type"],
            "code" => (string) (int) $row["http_code"],
            "destination" => (string) $row["destination"],
            "note" => (string) $row["note"],
            "active" => (int) $row["is_active"] === 1,
        ], $this->formAction((int) $row["redirect_id"])), $this->plugin->txt("redirect_edit"));
    }

    /** A refusal re-renders the posted values. */
    public function save(): void
    {
        $query = $this->http->wrapper()->query();
        $id = $query->has(self::PARAM_ID)
            ? $query->retrieve(self::PARAM_ID, $this->refinery->kindlyTo()->int())
            : null;
        if ($id !== null && $this->repository->fetch($id) === null) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("redirect_not_found"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $form = $this->forms->entryForm(ilSeoRedirectForms::emptyValues(), $this->formAction($id))
            ->withRequest($this->http->request());
        $data = $form->getData();
        $title = $this->plugin->txt($id === null ? "redirect_add" : "redirect_edit");
        if ($data === null) {
            $this->renderForm($form, $title);
            return;
        }

        $result = $this->validator->check([
            "source" => (string) $data["source"],
            "match" => (string) $data["match"],
            "code" => (string) $data["code"],
            "destination" => (string) $data["destination"],
            "note" => (string) $data["note"],
            "active" => (bool) $data["active"],
        ], $id);

        if ($result["entry"] === null) {
            $this->tpl->setOnScreenMessage("failure", $this->messages($result["errors"]));
            $this->renderForm($form, $title);
            return;
        }

        $id === null
            ? $this->repository->insert($result["entry"])
            : $this->repository->update($id, $result["entry"]);

        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("redirect_saved"), true);
        if ($result["warnings"] !== []) {
            $this->tpl->setOnScreenMessage("info", $this->messages($result["warnings"]), true);
        }
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    public function confirmAction(): void
    {
        $action = $this->requestedAction();
        $ids = $this->rowIds();
        if ($action === null || $ids === []) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->tpl->setOnScreenMessage(
            "question",
            sprintf($this->plugin->txt("redirect_confirm_" . $action), count($ids))
        );

        $form = new ilPropertyFormGUI();
        $form->setFormAction($this->ctrl->getFormAction($this, self::CMD_APPLY));
        $hidden = new ilHiddenInputGUI(self::PARAM_ACTION);
        $hidden->setValue($action);
        $form->addItem($hidden);
        foreach ($ids as $id) {
            $hidden = new ilHiddenInputGUI("ids[]");
            $hidden->setValue((string) $id);
            $form->addItem($hidden);
        }
        $form->addCommandButton(
            self::CMD_APPLY,
            $action === ilSeoRedirectTableGUI::ACTION_DELETE
                ? $this->lng->txt("delete")
                : $this->plugin->txt("redirect_" . $action)
        );
        $form->addCommandButton(self::CMD_SHOW, $this->lng->txt("cancel"));

        $this->tpl->setContent($form->getHTML());
    }

    public function applyAction(): void
    {
        $post = $this->http->wrapper()->post();
        $action = $post->has(self::PARAM_ACTION)
            ? $post->retrieve(self::PARAM_ACTION, $this->refinery->kindlyTo()->string())
            : "";
        $ids = $post->has("ids")
            ? $post->retrieve("ids", $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->int()))
            : [];

        if ($ids === [] || !in_array($action, $this->actions(), true)) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("select_at_least_one_object"), true);
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        match ($action) {
            ilSeoRedirectTableGUI::ACTION_ACTIVATE => $this->repository->setActive($ids, true),
            ilSeoRedirectTableGUI::ACTION_DEACTIVATE => $this->repository->setActive($ids, false),
            default => $this->repository->delete($ids),
        };

        $this->tpl->setOnScreenMessage("success", $this->plugin->txt("redirect_done_" . $action), true);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    public function import(): void
    {
        $this->tpl->setContent($this->forms->uploadForm(
            $this->ctrl->getFormAction($this, self::CMD_IMPORT_UPLOAD),
            self::CMD_IMPORT_UPLOAD,
            self::CMD_SHOW
        )->getHTML());
    }

    public function importUpload(): void
    {
        $form = $this->forms->uploadForm(
            $this->ctrl->getFormAction($this, self::CMD_IMPORT_UPLOAD),
            self::CMD_IMPORT_UPLOAD,
            self::CMD_SHOW
        );
        if (!$form->checkInput()) {
            $form->setValuesByPost();
            $this->tpl->setContent($form->getHTML());
            return;
        }

        $file = (array) $form->getInput("redirect_csv");
        $path = (string) ($file["tmp_name"] ?? "");
        $csv = $path !== "" && is_file($path) && filesize($path) <= ilSeoRedirectCsv::MAX_BYTES
            ? file_get_contents($path)
            : false;
        if ($csv === false) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("redirect_csv_unreadable"), true);
            $this->ctrl->redirect($this, self::CMD_IMPORT);
        }

        $mode = $form->getInput("redirect_mode") === ilSeoRedirectCsv::MODE_ADD_ONLY
            ? ilSeoRedirectCsv::MODE_ADD_ONLY
            : ilSeoRedirectCsv::MODE_ADD_UPDATE;
        ilSession::set(self::SESSION_UPLOAD, ["csv" => $csv, "mode" => $mode]);
        $this->ctrl->redirect($this, self::CMD_IMPORT_PREVIEW);
    }

    public function importPreview(): void
    {
        $upload = $this->sessionUpload();
        $plan = $this->csv->plan($upload["csv"], $upload["mode"]);
        if ($plan["error"] !== null) {
            ilSession::clear(self::SESSION_UPLOAD);
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt($plan["error"]), true);
            $this->ctrl->redirect($this, self::CMD_IMPORT);
        }

        $form = new ilPropertyFormGUI();
        $form->setFormAction($this->ctrl->getFormAction($this, self::CMD_IMPORT_APPLY));
        if ($plan["counts"][ilSeoRedirectCsv::ADDED] + $plan["counts"][ilSeoRedirectCsv::UPDATED] > 0) {
            $form->addCommandButton(self::CMD_IMPORT_APPLY, $this->plugin->txt("redirect_csv_apply"));
        }
        $form->addCommandButton(self::CMD_IMPORT_CANCEL, $this->lng->txt("cancel"));

        $this->tpl->setContent($this->renderer->render([
            $this->factory->messageBox()->info(
                $this->plugin->txt("redirect_csv_preview_info") . " " . $this->countsText($plan["counts"])
            ),
            $this->table->buildReport($plan["lines"], $this->http->request()),
        ]) . $form->getHTML());
    }

    public function importApply(): void
    {
        $upload = $this->sessionUpload();
        $plan = $this->csv->apply($upload["csv"], $upload["mode"]);
        ilSession::clear(self::SESSION_UPLOAD);
        ilSession::set(self::SESSION_REPORT, $plan);
        $this->ctrl->redirect($this, self::CMD_IMPORT_REPORT);
    }

    public function importReport(): void
    {
        $plan = ilSession::get(self::SESSION_REPORT);
        if (!is_array($plan) || !isset($plan["lines"], $plan["counts"])) {
            $this->ctrl->redirect($this, self::CMD_SHOW);
        }

        $this->tpl->setContent($this->renderer->render([
            $this->factory->messageBox()->success($this->countsText($plan["counts"])),
            $this->table->buildReport($plan["lines"], $this->http->request()),
            $this->factory->button()->standard(
                $this->plugin->txt("redirect_back"),
                $this->ctrl->getLinkTarget($this, self::CMD_SHOW)
            ),
        ]));
    }

    public function importCancel(): void
    {
        ilSession::clear(self::SESSION_UPLOAD);
        $this->ctrl->redirect($this, self::CMD_SHOW);
    }

    public function export(): void
    {
        ilUtil::deliverData($this->csv->export(), "seo-redirects.csv", "text/csv; charset=utf-8");
        exit;
    }

    /**
     * @return string[]
     */
    private function actions(): array
    {
        return [
            ilSeoRedirectTableGUI::ACTION_ACTIVATE,
            ilSeoRedirectTableGUI::ACTION_DEACTIVATE,
            ilSeoRedirectTableGUI::ACTION_DELETE,
        ];
    }

    private function requestedAction(): ?string
    {
        $query = $this->http->wrapper()->query();
        $action = $query->has(self::PARAM_ACTION)
            ? $query->retrieve(self::PARAM_ACTION, $this->refinery->kindlyTo()->string())
            : "";

        return in_array($action, $this->actions(), true) ? $action : null;
    }

    /** @return int[] */
    private function rowIds(): array
    {
        $query = $this->http->wrapper()->query();
        $name = ilSeoRedirectTableGUI::rowParam();
        if (!$query->has($name)) {
            return [];
        }

        $raw = $query->retrieve($name, $this->refinery->custom()->transformation(
            static fn (mixed $value): array => is_array($value) ? array_map("strval", $value) : [(string) $value]
        ));

        return array_values(array_filter(array_map("intval", $raw), static fn (int $id): bool => $id > 0));
    }

    /**
     * @return array{csv: string, mode: string}
     */
    private function sessionUpload(): array
    {
        $upload = ilSession::get(self::SESSION_UPLOAD);
        if (!is_array($upload) || !isset($upload["csv"], $upload["mode"])) {
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("redirect_csv_expired"), true);
            $this->ctrl->redirect($this, self::CMD_IMPORT);
        }

        return ["csv" => (string) $upload["csv"], "mode" => (string) $upload["mode"]];
    }

    /** @param array<string,int> $counts */
    private function countsText(array $counts): string
    {
        return sprintf(
            $this->plugin->txt("redirect_csv_counts"),
            $counts[ilSeoRedirectCsv::ADDED],
            $counts[ilSeoRedirectCsv::UPDATED],
            $counts[ilSeoRedirectCsv::SKIPPED]
        );
    }

    /** @param array<int,array<int,string>> $messages */
    private function messages(array $messages): string
    {
        return implode("<br>", array_map(
            fn (array $message): string => ilSeoEscape::html(
                ilSeoRedirectReportRetrieval::message($this->plugin, $message)
            ),
            $messages
        ));
    }

    private function formAction(?int $id): string
    {
        $this->ctrl->setParameter($this, self::PARAM_ID, $id);
        $action = $this->ctrl->getFormAction($this, self::CMD_SAVE);
        $this->ctrl->setParameter($this, self::PARAM_ID, null);

        return $action;
    }

    private function absoluteUrl(string $cmd): string
    {
        return ILIAS_HTTP_PATH . "/" . ltrim($this->ctrl->getLinkTarget($this, $cmd), "./");
    }

    private function renderForm(\ILIAS\UI\Component\Input\Container\Form\Standard $form, string $title): void
    {
        $this->tpl->setContent($this->renderer->render(
            $this->factory->panel()->standard($title, $form)
        ));
    }
}
