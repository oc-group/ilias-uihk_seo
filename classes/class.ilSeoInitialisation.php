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

class ilSeoInitialisation extends ilInitialisation
{
    /** @var bool whether the component bootstrap has already been entered in this request */
    private static bool $booted = false;

    /**
     * Needs cwd public/ and cmdNode primed: entry_point() runs initILIAS() itself.
     *
     * @param string $ilias_root absolute path of the ILIAS root, the directory
     *     holding artifacts/
     * @return void
     */
    public static function bootIlias(string $ilias_root): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        require_once $ilias_root . "/artifacts/bootstrap_default.php";
        // entry_point() comes from the bootstrap artifact required above.
        /** @psalm-suppress UndefinedFunction */
        entry_point("ILIAS Legacy Initialisation Adapter");
    }

    /**
     * Runs before the bootstrap, which later replaces this service container.
     *
     * @return void
     */
    public static function initDatabase(): void
    {
        global $DIC;

        if (!$DIC instanceof \ILIAS\DI\Container) {
            $DIC = new \ILIAS\DI\Container();
        }

        // classes/ sits 9 levels below the ILIAS root, see go.php.
        $ilias_root = realpath(dirname(__DIR__, 9));
        if ($ilias_root === false) {
            throw new RuntimeException("Cannot resolve the ILIAS root directory");
        }

        $ilias_ini = new ilIniFile($ilias_root . "/ilias.ini.php");
        if (!$ilias_ini->read() || $ilias_ini->getError() !== "") {
            throw new RuntimeException("Cannot read ilias.ini.php at " . $ilias_root . "/ilias.ini.php");
        }
        // Like core: strip "public/" from the web dir, read below public/.
        $web_dir = str_replace("public/", "", $ilias_ini->readVariable("clients", "path"));
        $default_client_id = $ilias_ini->readVariable("clients", "default");

        $client_ini_path = $ilias_root . "/public/" . $web_dir . "/" . $default_client_id . "/client.ini.php";
        $client_ini = new ilIniFile($client_ini_path);
        if (!$client_ini->read() || $client_ini->getError() !== "") {
            throw new RuntimeException("Cannot read client.ini.php at " . $client_ini_path);
        }

        $db_type = $client_ini->readVariable("db", "type");
        if ($db_type === "") {
            $db_type = ilDBConstants::TYPE_INNODB;
        }

        $ilDB = ilDBWrapperFactory::getWrapper($db_type);
        $ilDB->initFromIniFile($client_ini);
        $ilDB->connect();

        parent::initGlobal("ilDB", $ilDB);
    }

    /**
     * Replaces the removed ilCtrl::setCmdClass()/setCmd(); the first class must be a base class.
     *
     * @param class-string[] $class_chain root-to-leaf, e.g.
     *     [ilRepositoryGUI::class, ilObjBlogGUI::class]
     * @throws ilCtrlException if a class has no entry in the control structure
     * @return string
     */
    public static function buildCidPath(array $class_chain): string
    {
        $structure = new ilCtrlStructure(
            require ilCtrlStructureArtifactObjective::PATH(),
            require ilCtrlBaseClassArtifactObjective::PATH(),
            require ilCtrlSecurityArtifactObjective::PATH()
        );

        $cids = [];
        foreach ($class_chain as $class_name) {
            $cid = $structure->getClassCidByName($class_name);
            if ($cid === null) {
                throw new ilCtrlException("Class '{$class_name}' has no entry in the control structure.");
            }

            $cids[] = $cid;
        }

        return implode(ilCtrlPathInterface::CID_PATH_SEPARATOR, $cids);
    }

    /**
     * Reads il_object_def: objDefinition is only available after initILIAS(), too late for cmdNode.
     *
     * @param string $type
     * @return class-string|null null if $type has no row (a plugin-provided
     *     object type not registered the usual way, or a typo'd/stale permalink
     *     row)
     */
    public static function objectGuiClassFor(string $type): ?string
    {
        global $DIC;

        $res = $DIC->database()->queryF(
            "SELECT class_name FROM il_object_def WHERE id = %s;",
            ["text"],
            [$type]
        );
        $row = $DIC->database()->fetchAssoc($res);
        if ($row === null || (string) $row["class_name"] === "") {
            return null;
        }

        return "ilObj" . $row["class_name"] . "GUI";
    }

    /**
     * PHP keeps the last duplicate, which would let a visitor override the rewrite's value.
     *
     * @return string|null null when the parameter does not occur
     */
    public static function firstQueryParam(string $query_string, string $name): ?string
    {
        foreach (explode("&", $query_string) as $pair) {
            $parts = explode("=", $pair, 2);
            if (urldecode($parts[0]) === $name) {
                return urldecode($parts[1] ?? "");
            }
        }

        return null;
    }

    /** Only the query comes from the request, never a host or path. */
    public static function queryWithoutFirstParam(string $query_string, string $name): string
    {
        $kept = [];
        $skipped = false;
        foreach (explode("&", $query_string) as $pair) {
            if ($pair === "") {
                continue;
            }
            if (!$skipped && urldecode(explode("=", $pair, 2)[0]) === $name) {
                $skipped = true;
                continue;
            }
            $kept[] = $pair;
        }

        return $kept === [] ? "" : "?" . implode("&", $kept);
    }

    /**
     * ILIAS rejects some query values while initialising, which would replace an error page.
     *
     * @return void
     */
    public static function dropVisitorQuery(): void
    {
        $lang = $_GET["lang"] ?? null;
        $_GET = is_string($lang) && preg_match("/^[a-z]{2}$/D", $lang) === 1 ? ["lang" => $lang] : [];
        $_REQUEST = $_POST + $_GET;
        $_SERVER["QUERY_STRING"] = http_build_query($_GET);
    }

    /**
     * No bootstrap, and a missing file gets a bare 404.
     *
     * @param string $path absolute filesystem path
     * @return never
     */
    public static function respondStaticFile(string $path): never
    {
        if (!is_file($path)) {
            header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 404", true, 404);
            exit;
        }

        header(
            "Content-Type: " . (str_ends_with($path, ".txt") ? "text/plain" : "application/xml") . "; charset=UTF-8"
        );
        header("Content-Length: " . (string) filesize($path));
        readfile($path);
        exit;
    }

    /**
     * @return never
     */
    public static function respondNotFound(): never
    {
        global $DIC;

        $DIC->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoBaseTag());
        $DIC->http()->saveResponse(
            $DIC->http()->response()->withStatus(404)
        );
        $DIC->ui()->mainTemplate()->setContent(ilSeoPlugin::getInstance()->txt("err_not_found"));
        $DIC->ui()->mainTemplate()->setTitle("404");
        $DIC->ui()->mainTemplate()->printToStdout();
        exit;
    }

    /**
     * 410, not 404: the slug is still stored and only its object left the tree.
     *
     * @return never
     */
    public static function respondGone(): never
    {
        global $DIC;

        $DIC->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoBaseTag());
        $DIC->http()->saveResponse(
            $DIC->http()->response()->withStatus(410)
        );
        $DIC->ui()->mainTemplate()->setContent(ilSeoPlugin::getInstance()->txt("err_gone"));
        $DIC->ui()->mainTemplate()->setTitle("410");
        $DIC->ui()->mainTemplate()->printToStdout();
        exit;
    }

    /**
     * Shared with gotoHook(), or the visitor would bounce between them.
     *
     * @param \ilSeo\ObjectHandlers\AbstractHandler $handler
     * @param int $ref_id
     * @param int $secondary_id
     * @return bool
     */
    public static function isHandedToCore(
        \ilSeo\ObjectHandlers\AbstractHandler $handler,
        int $ref_id,
        int $secondary_id
    ): bool {
        global $DIC;

        return !$handler->isAccessGranted($ref_id, $secondary_id)
            && (bool) $DIC->access()->checkAccess("visible", "", $ref_id);
    }

    /**
     * Visible-only goes to core's goto; anonymous without it goes to login with the target kept.
     *
     * @param \ilSeo\ObjectHandlers\AbstractHandler $handler
     * @param string $type object type of the permalink
     * @param int $ref_id
     * @param int $secondary_id
     * @return void
     */
    public static function enforceAccess(
        \ilSeo\ObjectHandlers\AbstractHandler $handler,
        string $type,
        int $ref_id,
        int $secondary_id
    ): void {
        global $DIC;

        $logger = $DIC->logger()->root();
        $user_id = (int) $DIC->user()->getId();

        if ($handler->isAccessGranted($ref_id, $secondary_id)) {
            $logger->debug("Seo: permalink access granted, user {$user_id}, ref_id {$ref_id}");
            return;
        }

        if ($DIC->access()->checkAccess("visible", "", $ref_id)) {
            $core_url = $handler->coreGotoUrl($ref_id, $secondary_id);
            $logger->info(
                "Seo: permalink without read but visible, handed to core goto, user {$user_id}, "
                . "ref_id {$ref_id}, secondary_id {$secondary_id}, target {$core_url}"
            );
            $DIC->ctrl()->redirectToURL($core_url);
            exit;
        }

        if (!$DIC->user()->isAnonymous() && $user_id !== ANONYMOUS_USER_ID) {
            $logger->info("Seo: permalink refused with 403, user {$user_id}, ref_id {$ref_id}");
            self::respondForbidden();
        }

        $logger->info("Seo: permalink needs a login, anonymous visitor redirected, ref_id {$ref_id}");
        $DIC->ctrl()->redirectToURL(
            "login.php?target=" . rawurlencode($type . "_" . $ref_id)
            . "&cmd=force_login&lang=" . rawurlencode($DIC->user()->getCurrentLanguage())
        );
        exit;
    }

    /**
     * @return never
     */
    public static function respondForbidden(): never
    {
        global $DIC;

        $DIC->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoBaseTag());
        $DIC->http()->saveResponse(
            $DIC->http()->response()->withStatus(403)
        );
        $DIC->ui()->mainTemplate()->setContent(ilSeoPlugin::getInstance()->txt("err_no_permission"));
        $DIC->ui()->mainTemplate()->setTitle("403");
        $DIC->ui()->mainTemplate()->printToStdout();
        exit;
    }

    /**
     * Details are logged, never sent to the browser.
     *
     * @param ?Throwable $e Exception whose details are sent to the log.
     * @return never
     */
    public static function respondInternalError(?Throwable $e = null): never
    {
        global $DIC;

        if ($e !== null) {
            try {
                $DIC->logger()->root()->error(
                    get_class($e) . ": " . $e->getMessage() .
                    " in " . $e->getFile() . ":" . $e->getLine() .
                    "\n" . $e->getTraceAsString()
                );
            } catch (Throwable) {
                // ILIAS logger not available; the pre-init handler already wrote to error_log.
            }
        }

        $DIC->http()->saveResponse(
            $DIC->http()->response()->withStatus(500)
        );
        $DIC->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoBaseTag());
        $DIC->ui()->mainTemplate()->setContent(ilSeoPlugin::getInstance()->txt("err_internal"));
        $DIC->ui()->mainTemplate()->setTitle("500");
        $DIC->ui()->mainTemplate()->printToStdout();
        exit;
    }

    /**
     * @param string $permalink
     * @return never
     */
    public static function redirectPermanent(string $permalink): never
    {
        global $DIC;

        $http = $DIC->http();

        $http->saveResponse(
            $http->response()
                ->withAddedHeader("Location", ILIAS_HTTP_PATH . "/{$permalink}")
                ->withStatus(301)
        );
        $http->sendResponse();
        $http->close();
        exit;
    }
}
