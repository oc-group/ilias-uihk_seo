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

use ilSeo\ObjectHandlers\HandlerFactory;

// Eight levels up: the docroot is public/, while ilias.ini.php sits one level above it.
$ilias_root = realpath(dirname(__DIR__, 8));
if ($ilias_root === false || !is_file($ilias_root . "/ilias.ini.php")) {
    // Fail loudly rather than chdir() blindly.
    header($_SERVER["SERVER_PROTOCOL"] . " 500", true, 500);
    echo "Configuration missing. Contact the administrator.";
    exit;
}
chdir($ilias_root);
require_once "./vendor/composer/vendor/autoload.php";

// Limits <base href> injection to permalink requests.
define("IL_SEO_PERMALINK_REQUEST", true);

// Deprecations from code loaded before ILIAS must not fail a request.
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (($errno & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
        return false;
    }

    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

// Only until initILIAS() installs ILIAS's own handler.
set_exception_handler(static function (Throwable $e) use ($ilias_root): never {
    error_log(
        get_class($e) . ": " . $e->getMessage() .
        " in " . $e->getFile() . ":" . $e->getLine() .
        "\n" . $e->getTraceAsString()
    );
    try {
        // The exception may have fired before the main chdir().
        chdir($ilias_root . "/public");
        ilSeoInitialisation::bootIlias($ilias_root);
        ilSeoInitialisation::respondInternalError($e);
    } catch (Throwable) {
        http_response_code(500);
        header("Content-Type: text/html; charset=utf-8");
        echo "<!DOCTYPE html><html><head><title>Error</title></head><body>";
        echo "<p>An unexpected error occurred.</p>";
        echo "</body></html>";
    }
    exit;
});

$ini_file = new ilIniFile("./ilias.ini.php");
$ini_file->read();
$http_path = $ini_file->readVariable("server", "http_path");
if (empty($http_path)) {
    header($_SERVER["SERVER_PROTOCOL"] . " 500", true, 500);
    echo "Configuration missing. Contact the administrator.";
    exit;
}

$url = parse_url($http_path);
$path = $url["path"] ?? "";
$_SERVER["REQUEST_URI"] = "$path/ilias.php";
// Without it the session cookie is scoped to this script's directory and never sent back.
$GLOBALS["COOKIE_PATH"] = $path;

// Only the database: ILIAS is not initialised yet.
ilSeoInitialisation::initDatabase();

// Core resolves some asset paths relative to cwd.
chdir($ilias_root . "/public");

// The rewrite's "page" comes first; PHP would keep a visitor's later duplicate.
$page = ilSeoInitialisation::firstQueryParam((string) ($_SERVER["QUERY_STRING"] ?? ""), "page")
    ?? ($_GET["page"] ?? "");
unset($_GET["page"]);
$visitor_query = ilSeoInitialisation::queryWithoutFirstParam(
    (string) ($_SERVER["QUERY_STRING"] ?? ""),
    "page"
);
// Server-level mod_rewrite captures the leading slash too.
$page = ltrim($page, "/");

// Must run before the trailing-slash redirect, which would break these file names.
$static_file = ilSeoSitemapBuilderCronJob::resolveStaticFile($page);
if ($static_file !== null) {
    ilSeoInitialisation::respondStaticFile($static_file);
}

// An active core shortlink wins over any permalink.
$shortlink_segment = ilSeoShortlinks::singleSegment($page);
if ($shortlink_segment !== null) {
    $shortlink_alias = (new ilSeoShortlinks($DIC->database()))->findActiveAlias($shortlink_segment);
    if ($shortlink_alias !== null) {
        header("Location: {$http_path}/goto.php/shortlink/{$shortlink_alias}{$visitor_query}", true, 302);
        exit;
    }
}

// Ends the request when an entry matches.
ilSeoRedirectResponder::answer($DIC->database(), $page, $visitor_query, $http_path, $ilias_root);

// No address here has a dot: it is a missing file, so 404 without a trailing-slash redirect.
if (str_contains($page, ".")) {
    ilSeoInitialisation::dropVisitorQuery();
    ilSeoInitialisation::bootIlias($ilias_root);
    ilSeoInitialisation::respondNotFound();
    exit;
}

if (!empty($page) && !preg_match("/\/$/", $page)) {
    header("Location: {$http_path}/{$page}/{$visitor_query}", true, 301);
    exit;
}

if (!empty($page) && !preg_match("/^([a-z0-9][a-z0-9-]*\/)*$/s", $page)) {
    ilSeoInitialisation::dropVisitorQuery();
    ilSeoInitialisation::bootIlias($ilias_root);
    ilSeoInitialisation::respondNotFound();
    exit;
}

$special_handler = HandlerFactory::forPermalink($page);
if ($special_handler !== null) {
    $special_handler->prepareEarlyDispatch();
    ilSeoInitialisation::bootIlias($ilias_root);
    $DIC->logger()->root()->debug("Seo: special page /{$page} dispatched to {$_GET["baseClass"]}");
    $DIC->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoBaseTag());
    $DIC->ctrl()->callBaseClass($_GET["baseClass"]);
    $DIC["ilBench"]->save();
    $DIC["http"]?->close();
    exit;
}

$permalink_resolver = new ilSeoPermalinkResolver($DIC->database());

$data = $permalink_resolver->fetchByPermalink($page);
if ($data == null) {
    $new_permalink = $permalink_resolver->getPermalinkFromHistory($page);
    // Never redirect to a reserved permalink; the Redirects list applies the same rule.
    if (ilSeoPermalinkResolver::isRedirectTarget($new_permalink)) {
        header("Location: {$http_path}/{$new_permalink}{$visitor_query}", true, 301);
        exit;
    }

    // The starting page keeps the query, only the 404 loses it.
    if (!empty($page)) {
        ilSeoInitialisation::dropVisitorQuery();
    }
    ilSeoInitialisation::bootIlias($ilias_root);

    if (empty($page)) {
        ilInitialisation::redirectToStartingPage();
        exit;
    }

    ilSeoInitialisation::respondNotFound();
    exit;
}

// Drop visitor-supplied dispatch parameters: the permalink alone decides.
unset($_GET["cmd"], $_GET["cmdNode"], $_GET["cmdClass"]);
unset($_GET["table_id"], $_GET["tableview_id"]);
foreach (ilSeo::SECONDARY_ID_KEYS as $secondary_key) {
    unset($_GET[$secondary_key]);
}

$_GET["ref_id"] = $data["ref_id"];
// The permalink forces its language over the visitor's.
$_GET["lang"] = $data["lang"] !== "-" ? $data["lang"] : ilSeoLanguage::getDefaultLang();
$handler = HandlerFactory::forType($data["type"]);
$handler->prepareGotoDispatch((int) $data["secondary_id"]);
// ilCtrl reads cmdNode once, during bootIlias().
$handler->finalizeGotoDispatch((int) $data["secondary_id"]);

ilSeoInitialisation::bootIlias($ilias_root);

// The tree exists only after initialisation; nothing is dispatched yet.
if (!ilSeoReachability::isReachable($DIC->database(), $DIC->repositoryTree(), (int) $data["ref_id"])) {
    ilSeoInitialisation::respondGone();
}

// Last gate before the core dispatch.
ilSeoInitialisation::enforceAccess(
    $handler,
    (string) $data["type"],
    (int) $data["ref_id"],
    (int) $data["secondary_id"]
);

$DIC->ctrl()->callBaseClass($_GET["baseClass"]);

$DIC["ilBench"]->save();
$DIC["http"]?->close();
