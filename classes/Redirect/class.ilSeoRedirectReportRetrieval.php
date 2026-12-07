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

class ilSeoRedirectReportRetrieval implements DataRetrieval
{
    /** @var array<int,array<string,mixed>> */
    private array $lines;

    private ilSeoPlugin $plugin;

    /** @param array<int,array<string,mixed>> $lines */
    public function __construct(array $lines, ilSeoPlugin $plugin)
    {
        $this->lines = $lines;
        $this->plugin = $plugin;
    }

    /**
     * @param string[] $visible_column_ids
     * @param ?array<string,mixed> $filter_data
     * @param ?array<string,mixed> $additional_parameters
     */
    public function getRows(
        DataRowBuilder $row_builder,
        array $visible_column_ids,
        Range $range,
        Order $order,
        ?array $filter_data,
        ?array $additional_parameters
    ): \Generator {
        foreach (array_slice($this->lines, $range->getStart(), $range->getLength()) as $line) {
            $details = [];
            if ($line["reason"] !== null) {
                $details[] = self::message($this->plugin, $line["reason"]);
            }
            foreach ($line["warnings"] as $warning) {
                $details[] = self::message($this->plugin, $warning);
            }

            yield $row_builder->buildDataRow((string) $line["line"], [
                "line" => (int) $line["line"],
                "source" => ilSeoEscape::html((string) $line["source"]),
                "result" => $this->plugin->txt("redirect_result_" . $line["status"]),
                "details" => ilSeoEscape::html(implode(" ", $details)),
            ]);
        }
    }

    /**
     * @param ?array<string,mixed> $filter_data
     * @param ?array<string,mixed> $additional_parameters
     */
    public function getTotalRowCount(?array $filter_data, ?array $additional_parameters): int
    {
        return count($this->lines);
    }

    /** @param array<int,string> $message */
    public static function message(ilSeoPlugin $plugin, array $message): string
    {
        $text = $plugin->txt($message[0]);

        return isset($message[1]) ? sprintf($text, $message[1]) : $text;
    }
}
