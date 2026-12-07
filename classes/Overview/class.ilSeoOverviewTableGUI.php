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

use ILIAS\Data\Order;
use ILIAS\Data\Range;
use ILIAS\UI\URLBuilder;
use ILIAS\UI\URLBuilderToken;
use Psr\Http\Message\ServerRequestInterface;

/** Row identity is encodeRowId()'s (ref_id, secondary_id, lang) triple. */
class ilSeoOverviewTableGUI
{
    public const ACTION_MASS_EDIT = "mass_edit";

    public const ACTION_MASS_DELETE = "mass_delete";

    /** @var string[] */
    public const NS = ["xseo", "pages"];

    public const PARAM_TABLE_ACTION = "table_action";

    public const PARAM_ROW_ID = "row_id";

    public const PARAM_EDIT_ROW_ID = "edit_row_id";

    /** Also the filter key. */
    public const COL_SITEMAP_STATUS = "sitemap_status";

    public const COL_DUPLICATE = "duplicate";

    public const COL_SHORTLINK = "shortlink";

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

    /** URLBuilderToken names are deterministic, so no re-acquire is needed. */
    public static function paramName(string $local_name): string
    {
        return implode(URLBuilder::SEPARATOR, self::NS) . URLBuilder::SEPARATOR . $local_name;
    }

    /** @return array{0: URLBuilder, 1: URLBuilderToken, 2: URLBuilderToken} */
    public function acquireBulkActions(string $list_url): array
    {
        $df = new \ILIAS\Data\Factory();
        $url_builder = new URLBuilder($df->uri($list_url));

        return $url_builder->acquireParameters(self::NS, self::PARAM_TABLE_ACTION, self::PARAM_ROW_ID);
    }

    /** @return array{0: URLBuilder, 1: URLBuilderToken} */
    public function acquireEditAction(string $edit_url): array
    {
        $df = new \ILIAS\Data\Factory();
        $url_builder = new URLBuilder($df->uri($edit_url));

        return $url_builder->acquireParameter(self::NS, self::PARAM_EDIT_ROW_ID);
    }

    /** @param array<string,mixed> $filter */
    public function build(
        URLBuilder $bulk_url_builder,
        URLBuilderToken $action_token,
        URLBuilderToken $bulk_row_token,
        URLBuilder $edit_url_builder,
        URLBuilderToken $edit_row_token,
        array $filter,
        int $pages_total,
        ServerRequestInterface $request,
        string $table_id
    ): \ILIAS\UI\Component\Table\Data {
        $columns = $this->buildColumns();
        $actions = $this->buildActions($bulk_url_builder, $action_token, $bulk_row_token, $edit_url_builder, $edit_row_token);
        $retrieval = new ilSeoOverviewDataRetrieval($this->db, $this->plugin, $this->lng, $filter);
        $title = sprintf($this->plugin->txt("title_admin_overview_count"), $pages_total);

        return $this->factory->table()->data($retrieval, $title, $columns)
            ->withId($table_id)
            ->withActions($actions)
            ->withRequest($request);
    }

    /**
     * @return array<string,\ILIAS\UI\Component\Table\Column\Column>
     */
    private function buildColumns(): array
    {
        $col_factory = $this->factory->table()->column();

        return [
            "title" => $col_factory->text($this->plugin->txt("title"))->withIsSortable(false),
            "permalink" => $col_factory->text($this->plugin->txt("permalink"))->withIsSortable(false),
            "robots" => $col_factory->text($this->plugin->txt("robots"))->withIsSortable(false),
            "priority" => $col_factory->number($this->plugin->txt("priority"))->withIsSortable(false),
            "frequency" => $col_factory->text($this->plugin->txt("frequency"))->withIsSortable(false),
            "lang" => $col_factory->text($this->plugin->txt("language"))->withIsSortable(false),
            // Hiding this column also skips its per-row cost.
            self::COL_SITEMAP_STATUS => $col_factory->status($this->plugin->txt("sitemap_status"))
                ->withIsSortable(false)
                ->withIsOptional(true, true),
            // Hiding this column also skips its queries.
            self::COL_DUPLICATE => $col_factory->status($this->plugin->txt("duplicate_metadata"))
                ->withIsSortable(false)
                ->withIsOptional(true, true),
            // Shortlink active: shadowed; inactive: reserved.
            self::COL_SHORTLINK => $col_factory->status($this->plugin->txt("shortlink_column"))
                ->withIsSortable(false)
                ->withIsOptional(true, true),
        ];
    }

    /** @return array<string,\ILIAS\UI\Component\Table\Action\Action> */
    private function buildActions(
        URLBuilder $bulk_url_builder,
        URLBuilderToken $action_token,
        URLBuilderToken $bulk_row_token,
        URLBuilder $edit_url_builder,
        URLBuilderToken $edit_row_token
    ): array {
        $action_factory = $this->factory->table()->action();

        return [
            "edit" => $action_factory->single(
                $this->lng->txt("edit"),
                $edit_url_builder,
                $edit_row_token
            )->withAsync(true),
            self::ACTION_MASS_EDIT => $action_factory->multi(
                $this->plugin->txt("mass_edit"),
                $bulk_url_builder->withParameter($action_token, self::ACTION_MASS_EDIT),
                $bulk_row_token
            ),
            self::ACTION_MASS_DELETE => $action_factory->multi(
                $this->lng->txt("delete"),
                $bulk_url_builder->withParameter($action_token, self::ACTION_MASS_DELETE),
                $bulk_row_token
            ),
        ];
    }
}
