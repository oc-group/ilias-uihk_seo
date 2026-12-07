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

/** Trashing negates the tree id, so "in this tree" also means "not trashed". */
final class ilSeoReachability
{
    /**
     * Delegates to the set form so the two predicates cannot drift.
     *
     * @param ilDBInterface $db
     * @param ilTree $tree
     * @param int $ref_id
     * @return bool
     */
    public static function isReachable(ilDBInterface $db, ilTree $tree, int $ref_id): bool
    {
        return self::unreachableRefIds($db, $tree, [$ref_id]) === [];
    }

    /**
     * One query instead of ilTree::isInTree() per ref_id.
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param ilDBInterface $db
     * @param ilTree $tree
     * @param int[] $ref_ids
     * @return array<int,bool> ref_id => true
     */
    public static function unreachableRefIds(ilDBInterface $db, ilTree $tree, array $ref_ids): array
    {
        $unreachable = [];
        foreach ($ref_ids as $ref_id) {
            $unreachable[(int) $ref_id] = true;
        }

        if ($unreachable === []) {
            return [];
        }

        $res = $db->query(
            "SELECT child FROM " . $tree->getTreeTable() . "
            WHERE " . $db->in("child", array_keys($unreachable), false, "integer") . "
            AND " . $tree->getTreePk() . " = " . $db->quote($tree->getTreeId(), "integer")
        );
        while ($row = $db->fetchAssoc($res)) {
            unset($unreachable[(int) $row["child"]]);
        }

        return $unreachable;
    }
}
