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

use ILIAS\UI\URLBuilder;
use Psr\Http\Message\ServerRequestInterface;

class ilSeoRedirectTableGUI
{
    /** @var string row action id: edit */
    public const ACTION_EDIT = "edit";

    /** @var string row action id and confirm action: activate */
    public const ACTION_ACTIVATE = "activate";

    /** @var string row action id and confirm action: deactivate */
    public const ACTION_DEACTIVATE = "deactivate";

    /** @var string row action id and confirm action: delete */
    public const ACTION_DELETE = "delete";

    /** @var string[] URLBuilder parameter namespace */
    public const NS = ["xseo", "redirect"];

    /** @var string local name of the row-id token */
    public const PARAM_ROW_ID = "row_id";

    /** @var \ILIAS\UI\Factory */
    private \ILIAS\UI\Factory $factory;

    /** @var ilLanguage */
    private ilLanguage $lng;

    /** @var ilDBInterface */
    private ilDBInterface $db;

    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /**
     * @return void
     */
    public function __construct()
    {
        global $DIC;

        $this->factory = $DIC->ui()->factory();
        $this->lng = $DIC->language();
        $this->db = $DIC->database();
        $this->plugin = ilSeoPlugin::getInstance();
    }

    /**
     * @return string[] every action id a row of this table can carry
     */
    public static function actionIds(): array
    {
        $ids = [self::ACTION_EDIT];
        foreach ([self::ACTION_ACTIVATE, self::ACTION_DEACTIVATE, self::ACTION_DELETE] as $id) {
            $ids[] = $id;
            $ids[] = $id . "_multi";
        }

        return $ids;
    }

    /**
     * @return string
     */
    public static function rowParam(): string
    {
        return implode(URLBuilder::SEPARATOR, self::NS) . URLBuilder::SEPARATOR . self::PARAM_ROW_ID;
    }

    /**
     * @param string $edit_url absolute URL of the edit command
     * @param array<string,string> $confirm_urls action id => absolute URL
     * @param array<string,mixed> $filter
     * @param ServerRequestInterface $request
     * @return \ILIAS\UI\Component\Table\Data
     */
    public function buildList(
        string $edit_url,
        array $confirm_urls,
        array $filter,
        ServerRequestInterface $request
    ): \ILIAS\UI\Component\Table\Data {
        $col = $this->factory->table()->column();
        $columns = [
            "source" => $col->text($this->plugin->txt("redirect_source"))->withIsSortable(false),
            "code" => $col->text($this->plugin->txt("redirect_code"))->withIsSortable(false),
            "destination" => $col->text($this->plugin->txt("redirect_destination"))->withIsSortable(false),
            "note" => $col->text($this->plugin->txt("redirect_note"))->withIsSortable(false),
            "origin" => $col->text($this->plugin->txt("redirect_origin"))->withIsSortable(false),
            "created" => $col->text($this->plugin->txt("redirect_created"))->withIsSortable(false),
            "status" => $col->text($this->plugin->txt("redirect_status"))->withIsSortable(false),
            "hits" => $col->text($this->plugin->txt("redirect_hits"))->withIsSortable(false),
            "last_hit" => $col->text($this->plugin->txt("redirect_last_hit"))->withIsSortable(false),
            "notice" => $col->text($this->plugin->txt("redirect_notice"))->withIsSortable(false),
        ];

        $action = $this->factory->table()->action();
        $actions = [];
        $actions[self::ACTION_EDIT] = $this->single($action, $this->lng->txt("edit"), $edit_url);
        $labels = [
            self::ACTION_ACTIVATE => $this->plugin->txt("redirect_activate"),
            self::ACTION_DEACTIVATE => $this->plugin->txt("redirect_deactivate"),
            self::ACTION_DELETE => $this->lng->txt("delete"),
        ];
        foreach ($labels as $id => $label) {
            $actions[$id] = $this->single($action, $label, $confirm_urls[$id]);
            $actions[$id . "_multi"] = $this->multi($action, $label, $confirm_urls[$id]);
        }

        $retrieval = new ilSeoRedirectDataRetrieval($this->db, $this->plugin, $filter);

        return $this->factory->table()->data($retrieval, $this->plugin->txt("redirect_list_title"), $columns)
            ->withId("uihk_seo_redirects")
            ->withActions($actions)
            ->withRequest($request);
    }

    /**
     * @param array<int,array<string,mixed>> $lines
     * @param ServerRequestInterface $request
     * @return \ILIAS\UI\Component\Table\Data
     */
    public function buildReport(array $lines, ServerRequestInterface $request): \ILIAS\UI\Component\Table\Data
    {
        $col = $this->factory->table()->column();
        $columns = [
            "line" => $col->number($this->plugin->txt("redirect_csv_line"))->withIsSortable(false),
            "source" => $col->text($this->plugin->txt("redirect_source"))->withIsSortable(false),
            "result" => $col->text($this->plugin->txt("redirect_csv_result"))->withIsSortable(false),
            "details" => $col->text($this->plugin->txt("redirect_csv_details"))->withIsSortable(false),
        ];

        return $this->factory->table()->data(
            new ilSeoRedirectReportRetrieval($lines, $this->plugin),
            $this->plugin->txt("redirect_csv_report"),
            $columns
        )
            ->withId("uihk_seo_redirect_report")
            ->withRequest($request);
    }

    /**
     * @param \ILIAS\UI\Component\Table\Action\Factory $action
     * @param string $label
     * @param string $url
     * @return \ILIAS\UI\Component\Table\Action\Action
     */
    private function single(\ILIAS\UI\Component\Table\Action\Factory $action, string $label, string $url): \ILIAS\UI\Component\Table\Action\Action
    {
        [$builder, $token] = (new URLBuilder((new \ILIAS\Data\Factory())->uri($url)))
            ->acquireParameter(self::NS, self::PARAM_ROW_ID);

        return $action->single($label, $builder, $token);
    }

    /**
     * @param \ILIAS\UI\Component\Table\Action\Factory $action
     * @param string $label
     * @param string $url
     * @return \ILIAS\UI\Component\Table\Action\Action
     */
    private function multi(\ILIAS\UI\Component\Table\Action\Factory $action, string $label, string $url): \ILIAS\UI\Component\Table\Action\Action
    {
        [$builder, $token] = (new URLBuilder((new \ILIAS\Data\Factory())->uri($url)))
            ->acquireParameter(self::NS, self::PARAM_ROW_ID);

        return $action->multi($label, $builder, $token);
    }
}
