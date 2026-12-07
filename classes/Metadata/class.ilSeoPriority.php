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

/** A KS Select throws on a value outside its options, so stored values pass normalize(). */
class ilSeoPriority
{
    /** @var int value a row falls back to when it holds nothing usable */
    public const DEFAULT_VALUE = 5;

    /** @var int */
    public const MIN = 1;

    /** @var int */
    public const MAX = 10;

    /**
     * Clamped, so an out-of-range row keeps its end of the scale.
     *
     * @param int $priority stored priority value
     * @return int
     */
    public static function normalize(int $priority): int
    {
        return max(self::MIN, min(self::MAX, $priority));
    }

    /**
     * PHP casts the numeric keys of array_combine() to int; Psalm does not model it.
     * @psalm-suppress InvalidReturnType
     * @psalm-suppress InvalidReturnStatement
     * @return array<int,string>
     */
    public static function options(): array
    {
        $options = array_map("strval", range(self::MIN, self::MAX));

        return array_combine($options, $options);
    }
}
