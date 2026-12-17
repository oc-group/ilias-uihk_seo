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
use ILIAS\UI\Component\Table\DataRetrieval;
use ILIAS\UI\Component\Table\DataRowBuilder;

/** Text columns render raw, so stored values are escaped here. */
class ilSeoRedirectDataRetrieval implements DataRetrieval
{
    /** @var ilSeoRedirectCombinedList */
    private ilSeoRedirectCombinedList $list;

    /** @var ilSeoRedirectValidator */
    private ilSeoRedirectValidator $validator;

    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /** @var array<string,mixed> q, code, status, match, origin; "" meaning all */
    private array $filter;

    /**
     * @param ilDBInterface $db
     * @param ilSeoPlugin $plugin
     * @param array<string,mixed> $filter
     * @return void
     */
    public function __construct(ilDBInterface $db, ilSeoPlugin $plugin, array $filter)
    {
        $this->list = new ilSeoRedirectCombinedList($db);
        $this->validator = new ilSeoRedirectValidator($db, ILIAS_HTTP_PATH);
        $this->plugin = $plugin;
        $this->filter = $filter;
    }

    /**
     * @param DataRowBuilder $row_builder
     * @param string[] $visible_column_ids
     * @param Range $range
     * @param Order $order
     * @param mixed $additional_viewcontrol_data unused
     * @param mixed $filter_data unused, the filter comes in the constructor
     * @param mixed $additional_parameters unused
     * @return \Generator
     */
    public function getRows(
        DataRowBuilder $row_builder,
        array $visible_column_ids,
        Range $range,
        Order $order,
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): \Generator {
        foreach ($this->list->fetch($this->filter, $range->getStart(), $range->getLength()) as $row) {
            $data_row = $row_builder->buildDataRow((string) $row["row_id"], $this->toRecord($row));
            if ($row["origin"] === ilSeoRedirectHistory::ORIGIN_HISTORY) {
                // Derived from the slug history: read only.
                foreach (ilSeoRedirectTableGUI::actionIds() as $action_id) {
                    $data_row = $data_row->withDisabledAction($action_id);
                }
            }
            yield $data_row;
        }
    }

    /**
     * @param mixed $additional_viewcontrol_data unused
     * @param mixed $filter_data unused
     * @param mixed $additional_parameters unused
     * @return int
     */
    public function getTotalRowCount(
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): int {
        return $this->list->count($this->filter);
    }

    /**
     * The user's own date format and time zone; nothing for no time.
     *
     * @param int|null $time
     * @return string
     */
    private function date(?int $time): string
    {
        return $time !== null && $time > 0
            ? ilDatePresentation::formatDate(new ilDateTime($time, IL_CAL_UNIX))
            : "";
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function toRecord(array $row): array
    {
        $automatic = $row["origin"] === ilSeoRedirectHistory::ORIGIN_HISTORY;
        $notice = "";
        if (!$automatic && (int) $row["http_code"] !== 410) {
            $target = ilSeoRedirectPath::destinationKey((string) $row["destination"], ILIAS_HTTP_PATH);
            if ($target !== null && $this->validator->isChain($target, (int) $row["redirect_id"])) {
                $notice = ilSeoEscape::html(sprintf($this->plugin->txt("redirect_warn_chain"), $target));
            }
        }

        return [
            "source" => ilSeoEscape::html((string) $row["source"]),
            "code" => (string) (int) $row["http_code"],
            "destination" => ilSeoEscape::html((string) $row["destination"]),
            "note" => ilSeoEscape::html((string) $row["note"]),
            "origin" => $this->plugin->txt($automatic ? "redirect_origin_history" : "redirect_origin_manual"),
            "status" => $this->plugin->txt((int) $row["is_active"] === 1 ? "redirect_active" : "redirect_inactive"),
            "hits" => $automatic ? "" : (string) (int) $row["hits"],
            "created" => $this->date(ilSeoRedirectHistory::plausibleTime($row["created_at"] ?? null)),
            "last_hit" => $this->date((int) ($row["last_hit"] ?? 0)),
            "notice" => $notice,
        ];
    }
}
