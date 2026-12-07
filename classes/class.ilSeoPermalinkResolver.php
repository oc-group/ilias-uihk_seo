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

class ilSeoPermalinkResolver
{
    /** @var ilDBInterface */
    private ilDBInterface $db;

    /**
     * @param ilDBInterface $db
     */
    public function __construct(ilDBInterface $db)
    {
        $this->db = $db;
    }

    /**
     * @param string $permalink
     * @return array<string, mixed>|null
     */
    public function fetchByPermalink(string $permalink): ?array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . ilSeoPlugin::TABLE_DATA . " WHERE permalink = %s;",
            ["text"],
            [$permalink]
        );
        return $this->db->fetchAssoc($res) ?? null;
    }

    /**
     * @param string $permalink
     * @return string|null
     */
    public function getPermalinkFromHistory(string $permalink): ?string
    {
        $res = $this->db->queryF(
            "SELECT d.permalink
            FROM " . ilSeoPlugin::TABLE_HISTORY . " h
            INNER JOIN " . ilSeoPlugin::TABLE_DATA . " d
            ON h.ref_id = d.ref_id
            AND h.secondary_id = d.secondary_id
            AND h.lang = d.lang
            WHERE h.permalink = %s
            ORDER BY h.timestamp DESC
            LIMIT 1;",
            ["text"],
            [$permalink]
        );

        $row = $this->db->fetchAssoc($res);
        return $row ? $row["permalink"] : null;
    }
}
