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

/**
 * KS DataRetrieval of the redirect list table: the filtered query and the
 * display record of each entry. Text columns render raw, so every stored value
 * is escaped here.
 */
class ilSeoRedirectDataRetrieval implements DataRetrieval
{
    /** @var ilSeoRedirectRepository */
    private ilSeoRedirectRepository $repository;

    /** @var ilSeoRedirectValidator */
    private ilSeoRedirectValidator $validator;

    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /** @var array<string,mixed> q, code, status, match; "" meaning all */
    private array $filter;

    /**
     * @param ilDBInterface $db
     * @param ilSeoPlugin $plugin
     * @param array<string,mixed> $filter
     * @return void
     */
    public function __construct(ilDBInterface $db, ilSeoPlugin $plugin, array $filter)
    {
        $this->repository = new ilSeoRedirectRepository($db);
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
        foreach ($this->repository->fetchList($this->filter, $range->getStart(), $range->getLength()) as $row) {
            yield $row_builder->buildDataRow((string) $row["redirect_id"], $this->toRecord($row));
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
        return $this->repository->count($this->filter);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function toRecord(array $row): array
    {
        $prefix = $row["match_type"] === ilSeoRedirectPath::MATCH_PREFIX;
        $notice = "";
        if ((int) $row["http_code"] !== 410) {
            $target = ilSeoRedirectPath::destinationKey((string) $row["destination"], ILIAS_HTTP_PATH);
            if ($target !== null && $this->validator->isChain($target, (int) $row["redirect_id"])) {
                $notice = ilSeoEscape::html(sprintf($this->plugin->txt("redirect_warn_chain"), $target));
            }
        }
        $last_hit = (int) ($row["last_hit"] ?? 0);

        return [
            "source" => ilSeoEscape::html((string) $row["source_path"] . ($prefix ? "*" : "")),
            "code" => (string) (int) $row["http_code"],
            "destination" => ilSeoEscape::html((string) $row["destination"]),
            "note" => ilSeoEscape::html((string) $row["note"]),
            "status" => $this->plugin->txt((int) $row["is_active"] === 1 ? "redirect_active" : "redirect_inactive"),
            "hits" => (int) $row["hits"],
            "last_hit" => $last_hit > 0 ? ilDatePresentation::formatDate(new ilDateTime($last_hit, IL_CAL_UNIX)) : "",
            "notice" => $notice,
        ];
    }
}
