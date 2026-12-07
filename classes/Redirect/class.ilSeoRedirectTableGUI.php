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
    public const ACTION_EDIT = "edit";

    public const ACTION_ACTIVATE = "activate";

    public const ACTION_DEACTIVATE = "deactivate";

    public const ACTION_DELETE = "delete";

    /** @var string[] */
    public const NS = ["xseo", "redirect"];

    public const PARAM_ROW_ID = "row_id";

    private \ILIAS\UI\Factory $factory;

    private ilLanguage $lng;

    private ilDBInterface $db;

    private ilSeoPlugin $plugin;

    public function __construct()
    {
        global $DIC;

        $this->factory = $DIC->ui()->factory();
        $this->lng = $DIC->language();
        $this->db = $DIC->database();
        $this->plugin = ilSeoPlugin::getInstance();
    }

    public static function rowParam(): string
    {
        return implode(URLBuilder::SEPARATOR, self::NS) . URLBuilder::SEPARATOR . self::PARAM_ROW_ID;
    }

    /**
     * @param array<string,string> $confirm_urls
     * @param array<string,mixed> $filter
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
            "status" => $col->text($this->plugin->txt("redirect_status"))->withIsSortable(false),
            "hits" => $col->number($this->plugin->txt("redirect_hits"))->withIsSortable(false),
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

    /** @param array<int,array<string,mixed>> $lines */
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

    private function single(\ILIAS\UI\Component\Table\Action\Factory $action, string $label, string $url): \ILIAS\UI\Component\Table\Action\Action
    {
        [$builder, $token] = (new URLBuilder((new \ILIAS\Data\Factory())->uri($url)))
            ->acquireParameter(self::NS, self::PARAM_ROW_ID);

        return $action->single($label, $builder, $token);
    }

    private function multi(\ILIAS\UI\Component\Table\Action\Factory $action, string $label, string $url): \ILIAS\UI\Component\Table\Action\Action
    {
        [$builder, $token] = (new URLBuilder((new \ILIAS\Data\Factory())->uri($url)))
            ->acquireParameter(self::NS, self::PARAM_ROW_ID);

        return $action->multi($label, $builder, $token);
    }
}
