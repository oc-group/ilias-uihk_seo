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

use ILIAS\Refinery\Factory;
use ILIAS\Refinery\Transformation;

/** The row ids a request names, reduced to the stored entries among them. */
final class ilSeoRedirectSelection
{
    /**
     * Only a plain positive number names a stored entry. Automatic rows
     * have no id, so no selected or forged id can reach one.
     *
     * @param string[] $requested
     * @return int[]
     */
    public static function manualIds(array $requested): array
    {
        $ids = [];
        foreach ($requested as $id) {
            if (preg_match("/^[1-9][0-9]{0,17}$/", $id) === 1) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param string[] $requested
     * @return bool whether an automatic row is among the ids
     */
    public static function hasAutomatic(array $requested): bool
    {
        foreach ($requested as $id) {
            if (ilSeoRedirectHistory::isAutomaticRowId($id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Factory $refinery
     * @return Transformation a value or a list of values as a list of strings
     */
    public static function stringList(Factory $refinery): Transformation
    {
        return $refinery->custom()->transformation(
            static fn (mixed $value): array => array_values(array_map(
                "strval",
                array_filter(is_array($value) ? $value : [$value], "is_scalar")
            ))
        );
    }
}
