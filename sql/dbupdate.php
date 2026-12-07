<#1>
<?php

$table_data = "ui_uihk_seo_data";

if (!$ilDB->tableExists($table_data)) {
    $ilDB->createTable(
        $table_data,
        [
            "ref_id" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "secondary_id" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "lang" => [
                "type" => "text",
                "length" => 5,
                "fixed" => false,
                "notnull" => true,
            ],
            "permalink" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "title" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "description" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "robots" => [
                "type" => "text",
                "length" => 20,
                "fixed" => false,
                "notnull" => false,
                "default" => "index, follow",
            ],
            "priority" => [
                "type" => "integer",
                "length" => 4,
                "notnull" => false,
                "default" => 5,
            ],
            "frequency" => [
                "type" => "text",
                "length" => 10,
                "fixed" => false,
                "notnull" => false,
                "default" => "monthly",
            ],
            "type" => [
                "type" => "text",
                "length" => 5,
                "fixed" => false,
                "notnull" => false,
            ],
        ]
    );
    $ilDB->addPrimaryKey($table_data, ["ref_id", "secondary_id", "lang"]);
}

if (!$ilDB->uniqueConstraintExists($table_data, ["permalink"])) {
    $ilDB->addUniqueConstraint($table_data, ["permalink"], "i1");
}

/** Append-only; no key or index. */
$table_history = "ui_uihk_seo_history";

if (!$ilDB->tableExists($table_history)) {
    $ilDB->createTable(
        $table_history,
        [
            "permalink" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "ref_id" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "secondary_id" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "lang" => [
                "type" => "text",
                "length" => 5,
                "fixed" => false,
                "notnull" => true,
            ],
            "timestamp" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "title" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => false,
            ],
            "description" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => false,
            ],
        ]
    );
}

?>
<#2>
<?php

/** source_path is normalised and unique; match_type: exact|prefix; http_code: 301|302|410. */
$table_redirect = "ui_uihk_seo_redirect";

if (!$ilDB->tableExists($table_redirect)) {
    $ilDB->createTable(
        $table_redirect,
        [
            "redirect_id" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
            "source_path" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "match_type" => [
                "type" => "text",
                "length" => 6,
                "fixed" => false,
                "notnull" => true,
            ],
            "http_code" => [
                "type" => "integer",
                "length" => 2,
                "notnull" => true,
            ],
            // Empty for a 410.
            "destination" => [
                "type" => "text",
                "length" => 1000,
                "fixed" => false,
                "notnull" => true,
            ],
            "note" => [
                "type" => "text",
                "length" => 255,
                "fixed" => false,
                "notnull" => true,
            ],
            "is_active" => [
                "type" => "integer",
                "length" => 1,
                "notnull" => true,
                "default" => 1,
            ],
            "hits" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
                "default" => 0,
            ],
            "last_hit" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => false,
            ],
            "created_at" => [
                "type" => "integer",
                "length" => 8,
                "notnull" => true,
            ],
        ]
    );
    $ilDB->addPrimaryKey($table_redirect, ["redirect_id"]);
}

if (!$ilDB->sequenceExists($table_redirect)) {
    $ilDB->createSequence($table_redirect);
}

if (!$ilDB->uniqueConstraintExists($table_redirect, ["source_path"])) {
    $ilDB->addUniqueConstraint($table_redirect, ["source_path"], "i1");
}

?>
<#3>
<?php

/** Never-firing sources are deactivated, not deleted. Literals on purpose: a step is a snapshot. */
$table_redirect = "ui_uihk_seo_redirect";

if ($ilDB->tableExists($table_redirect)) {
    $ilDB->manipulate(
        "UPDATE " . $table_redirect . " SET is_active = 0 WHERE is_active = 1 AND ("
        . $ilDB->in("source_path", ["/go", "/404", "/410"], false, "text")
        . " OR " . $ilDB->like("source_path", "text", "/go/%")
        . " OR " . $ilDB->like("source_path", "text", "/go?%")
        . ")"
    );
}

?>
<#4>
<?php

/** Core answers these sources. Literals on purpose: a step must not follow later changes. */
$table_redirect = "ui_uihk_seo_redirect";

if ($ilDB->tableExists($table_redirect)) {
    $ilDB->manipulate(
        "UPDATE " . $table_redirect . " SET is_active = 0 WHERE is_active = 1 AND ("
        . $ilDB->in("source_path", ["/data"], false, "text")
        . " OR " . $ilDB->like("source_path", "text", "/data/%")
        . " OR " . $ilDB->like("source_path", "text", "/data?%")
        . ")"
    );
}

?>
<#5>
<?php

/** Core answers these sources. Literals on purpose: a step must not follow later changes. */
$table_redirect = "ui_uihk_seo_redirect";

if ($ilDB->tableExists($table_redirect)) {
    $res = $ilDB->query("SELECT redirect_id, source_path FROM " . $table_redirect . " WHERE is_active = 1");
    while ($row = $ilDB->fetchAssoc($res)) {
        $path = explode("?", (string) $row["source_path"], 2)[0];
        if (
            preg_match("~^/?goto_.*_(wiki_wpage.*|usr_[a-z]+|[a-z]+_[0-9]+.*)\.html$~", $path) === 1
            || preg_match("~^/?[^/]*_user_~", $path) === 1
        ) {
            $ilDB->manipulateF(
                "UPDATE " . $table_redirect . " SET is_active = 0 WHERE redirect_id = %s",
                ["integer"],
                [(int) $row["redirect_id"]]
            );
        }
    }
}

?>
