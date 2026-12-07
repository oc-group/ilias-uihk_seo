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

use ilSeo\ObjectHandlers\AbstractSpecialPageHandler;
use ilSeo\ObjectHandlers\HandlerFactory;

/**
 * @ilCtrl_Calls ilSeoUIHookGUI: ilRepositoryGUI
 */
class ilSeoUIHookGUI extends ilUIHookPluginGUI
{
    /** @var string template id of the main menu */
    private const MAINBAR_TEMPLATE = "components/ILIAS/UI/src/templates/default/MainControls/tpl.mainbar.html";

    /** @var string template id of the breadcrumbs */
    private const BREADCRUMBS_TEMPLATE = "components/ILIAS/UI/src/templates/default/Breadcrumbs/tpl.breadcrumbs.html";

    /** @var string template id of the footer */
    private const FOOTER_TEMPLATE = "components/ILIAS/UI/src/templates/default/MainControls/tpl.footer.html";

    /** @var string prefix of the rewritten hrefs of the region being processed */
    private string $href_prefix = "";

    /** @var ilCtrlInterface */
    protected ilCtrlInterface $ctrl;

    /** @var ilLanguage */
    protected ilLanguage $lng;

    /** @var ilDBInterface */
    protected ilDBInterface $db;

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->lng = $DIC->language();
        $this->db = $DIC->database();

        $this->plugin = ilSeoPlugin::getInstance();
    }

    /**
     * @return void
     */
    public function gotoHook(): void
    {
        global $DIC;

        $http = $DIC->http();
        $request_builder = $DIC["static_url.request_builder"];
        // The only handler parsing goto.php?target=; no public replacement exists.
        /** @psalm-suppress InternalClass */
        $request = $request_builder->buildRequest(
            $http,
            $DIC->refinery(),
            [new ILIAS\StaticURL\Handler\LegacyGotoHandler()]
        );
        $requested_target = $request->getAdditionalParameters()["target"] ?? "";
        $target_arr = explode("_", $requested_target);
        $target_type = $target_arr[0];
        $target_id = $target_arr[1] ?? "";
        $additional = $target_arr[2] ?? "";

        if (!empty($additional) && !isset(ilSeo::SECONDARY_ID_KEYS[$target_type])) {
            return;
        }

        $handler = HandlerFactory::forType($target_type);
        if ($handler instanceof AbstractSpecialPageHandler) {
            // Special pages have no ref_id.
            ilSeoInitialisation::redirectPermanent($handler->getGotoRedirectTarget());
        }

        if (empty($target_id)) {
            // Cannot be handled by the SEO plugin.
            return;
        }

        $seo = new ilSeo();
        $lang = $this->lng->getLangKey();
        $secondary_id = !empty($additional) ? (int) $additional : 0;
        // "-" keys the default-language row.
        $data = $seo->fetchById((int) $target_id, $secondary_id, ilSeoLanguage::toDbLang($lang));
        if ($data == null) {
            // This object is not handled by the SEO plugin.
            return;
        }

        if (ilSeoInitialisation::isHandedToCore($handler, (int) $target_id, $secondary_id)) {
            // go.php sent this visitor to core's goto: redirecting back would loop.
            return;
        }

        $permalink = ilSeoPermalink::outgoing($data);
        if ($permalink === null) {
            // Never redirect into a dead link.
            return;
        }

        ilSeoInitialisation::redirectPermanent($permalink);
    }

    /**
     * @param string $a_comp component name (e.g. Services/Utilities,
     *     Services/Dashboard, Services/MainMenu, Services/Container)
     * @param string $a_part template operation (template_load, template_get or
     *     template_show)
     * @param array<string, mixed> $a_par contains template data, including
     *     tpl_id and html
     *
     * @return array{mode: string, html: string} HTML operation (APPEND,
     *     PREPEND, REPLACE, KEEP) and HTML code
     * @see ilUIHookPluginGUI
     */
    public function getHTML(
        string $a_comp,
        string $a_part,
        array $a_par = []
    ): array {
        if ($this->isMainPageTemplate($a_comp, $a_part, $a_par)) {
            return $this->fixedMainPage($a_comp, $a_part, $a_par);
        }

        if ($this->isLinkRegionTemplate($a_part, $a_par)) {
            return $this->fixedLinkRegion($a_par);
        }

        return parent::getHTML($a_comp, $a_part, $a_par);
    }

    /**
     * @param string[] $classes names
     * @return bool true iff the current ctrl path is the given one
     */
    protected function checkCmdNode(array $classes): bool
    {
        $class_path = $this->ctrl->getCurrentClassPath();
        $class_count = count($class_path);
        if ($class_count != count($classes)) {
            return false;
        }
        for ($i = 0; $i < $class_count; $i++) {
            if (strtolower($class_path[$i]) != strtolower($classes[$i])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param string $a_comp
     * @param string $a_part
     * @param array<string, mixed> $a_par
     * @return bool
     */
    protected function isMainPageTemplate(
        string $a_comp,
        string $a_part,
        array $a_par = []
    ): bool {
        $tpl = "components/ILIAS/UI/src/templates/default/Layout/tpl.standardpage.html";
        return isset($a_par["tpl_id"]) && $a_par["tpl_id"] == $tpl && $a_part == "template_get";
    }

    /**
     * Their links are rewritten on every page, not only on permalink requests.
     *
     * @param string $a_part
     * @param array<string, mixed> $a_par
     * @return bool
     */
    protected function isLinkRegionTemplate(string $a_part, array $a_par = []): bool
    {
        $tpl_id = $a_par["tpl_id"] ?? null;

        return $a_part === "template_get"
            && in_array($tpl_id, [self::MAINBAR_TEMPLATE, self::BREADCRUMBS_TEMPLATE, self::FOOTER_TEMPLATE], true);
    }

    /**
     * On permalink requests the whole-page pass covers all but the footer.
     * @param array<string, mixed> $a_par
     * @return array{mode: string, html: string}
     */
    protected function fixedLinkRegion(array $a_par): array
    {
        $is_footer = ($a_par["tpl_id"] ?? null) === self::FOOTER_TEMPLATE;
        if (defined("IL_SEO_PERMALINK_REQUEST") && !$is_footer) {
            return parent::getHTML("", "template_get", $a_par);
        }

        try {
            // Region links are absolute permalink URLs.
            $this->href_prefix = defined("ILIAS_HTTP_PATH")
                ? rtrim((string) ILIAS_HTTP_PATH, "/")
                : "";
            return [
                "mode" => ilUIHookPluginGUI::REPLACE,
                "html" => $this->rewriteAnchors((string) $a_par["html"], null),
            ];
        } catch (Throwable $e) {
            // A rewriting failure must never take down the page.
            $this->plugin->logger->error(
                "Seo: link rewriting of a page region failed, serving the original HTML: " . $e->getMessage()
            );
            return parent::getHTML("", "template_get", $a_par);
        } finally {
            $this->href_prefix = "";
        }
    }

    /**
     * @param string $a_comp
     * @param string $a_part
     * @param array<string, mixed> $a_par
     * @return array{mode: string, html: string}
     */
    protected function fixedMainPage(
        string $a_comp,
        string $a_part,
        array $a_par = []
    ): array {
        $html = $a_par["html"];

        // Only permalink pages: rewriting others risks corrupting inline scripts.
        if (!defined("IL_SEO_PERMALINK_REQUEST")) {
            return [
                "mode" => ilUIHookPluginGUI::REPLACE,
                "html" => $html,
            ];
        }

        try {
            $html = $this->rewritePermalinks($html);
        } catch (Throwable $e) {
            // A rewriting failure must never take down the page.
            $this->plugin->logger->error(
                "SEO permalink link rewriting failed, serving original HTML: " . $e->getMessage()
            );
            $html = $a_par["html"];
        }

        return [
            "mode" => ilUIHookPluginGUI::REPLACE,
            "html" => $html,
        ];
    }

    /** @var string one <script ...>...</script> element, quote-aware and non-greedy so it stops at the first close */
    private const SCRIPT_ELEMENT_PATTERN = '/(<script\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?<\/script\s*>)/is';

    /** @var string one <a ...> start tag, quote-aware so a ">" inside a quoted attribute value is never its own close */
    private const ANCHOR_OPEN_TAG_PATTERN = '/<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';

    /** @var string one <script ...> start tag, same quote-aware shape as ANCHOR_OPEN_TAG_PATTERN */
    private const SCRIPT_OPEN_TAG_PATTERN = '/<script\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';

    /**
     * String-based: a DOM round-trip can corrupt inline <script> content.
     *
     * @param string $html
     * @return string
     */
    private function rewritePermalinks(string $html): string
    {
        $html = $this->ensureBaseHref($html);

        return $this->rewriteAnchors($html, fn (string $script): string => $this->neutralizeHashNavigation($script));
    }

    /**
     * @param string $html
     * @param callable|null $script_filter takes one script region, returns it
     * @return string
     */
    private function rewriteAnchors(string $html, ?callable $script_filter): string
    {
        if ($script_filter === null && stripos($html, "<a") === false) {
            return $html;
        }

        $segments = ($script_filter === null && stripos($html, "<script") === false)
            ? [$html]
            : preg_split(self::SCRIPT_ELEMENT_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($segments === false) {
            return $html;
        }

        // Odd indices are the captured <script> blocks.
        $hrefs = [];
        foreach ($segments as $index => $segment) {
            if ($index % 2 === 0) {
                array_push($hrefs, ...$this->collectAnchorHrefs($segment));
            }
        }
        if ($hrefs === [] && $script_filter === null) {
            return $html;
        }

        $seo = new ilSeo();
        $lang = ilSeoLanguage::toDbLang($this->lng->getLangKey());
        ilSeoLinkTargetResolver::prefetchTargets($hrefs, $seo, $lang);

        foreach ($segments as $index => $segment) {
            if ($index % 2 === 1) {
                $segments[$index] = $script_filter !== null ? $script_filter($segment) : $segment;
            } elseif ($hrefs !== []) {
                $segments[$index] = $this->rewriteAnchorHrefs($segment, $seo, $lang);
            }
        }

        return implode("", $segments);
    }

    /**
     * Only feeds the prefetch, so a misread href costs a lookup, never a wrong rewrite.
     *
     * @param string $html
     * @return string[]
     */
    private function collectAnchorHrefs(string $html): array
    {
        $tag_count = preg_match_all(self::ANCHOR_OPEN_TAG_PATTERN, $html, $tags);
        if ($tag_count === false || $tag_count === 0) {
            return [];
        }

        $hrefs = [];
        foreach ($tags[0] as $tag) {
            if (preg_match('/\shref\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', $tag, $match)) {
                $value = trim($match[1], "\"'");
                if ($value !== "") {
                    $hrefs[] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
                }
            }
        }

        return $hrefs;
    }

    /**
     * @param string $html
     * @param ilSeo $seo
     * @param string $lang
     * @return string
     */
    private function rewriteAnchorHrefs(string $html, ilSeo $seo, string $lang): string
    {
        $rewritten = preg_replace_callback(
            self::ANCHOR_OPEN_TAG_PATTERN,
            fn (array $tag_match): string => $this->rewriteHrefInAnchorTag($tag_match[0], $seo, $lang),
            $html
        );

        return $rewritten !== null ? $rewritten : $html;
    }

    /**
     * Attributes are consumed left to right, so "href=" inside another value never matches.
     *
     * @param string $tag
     * @param ilSeo $seo
     * @param string $lang
     * @return string
     */
    private function rewriteHrefInAnchorTag(string $tag, ilSeo $seo, string $lang): string
    {
        $found = preg_match_all(
            '/([A-Za-z_:][-A-Za-z0-9_:.]*)(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s>]+)/',
            $tag,
            $attributes,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        );
        if (!$found) {
            return $tag;
        }

        foreach ($attributes as $attribute) {
            [$name] = $attribute[1];
            if (strcasecmp($name, "href") !== 0) {
                continue;
            }

            [$raw_value, $value_offset] = $attribute[3];
            $quote = ($raw_value[0] === "\"" || $raw_value[0] === "'")
                ? $raw_value[0]
                : "";
            $inner = $quote !== "" ? substr($raw_value, 1, -1) : $raw_value;

            $href = html_entity_decode($inner, ENT_QUOTES | ENT_HTML5);
            if ($href === "") {
                return $tag;
            }

            $new_href = $this->resolveHrefTarget($href, $seo, $lang);
            if ($new_href === null) {
                return $tag;
            }

            // Unquoted values are re-quoted.
            $replacement_quote = $quote !== "" ? $quote : "\"";
            $new_raw_value = $replacement_quote
                . htmlspecialchars($new_href, ENT_QUOTES | ENT_HTML5)
                . $replacement_quote;

            return substr($tag, 0, $value_offset)
                . $new_raw_value
                . substr($tag, $value_offset + strlen($raw_value));
        }

        return $tag;
    }

    /**
     * @param string $href
     * @param ilSeo $seo
     * @param string $lang
     * @return string|null
     */
    private function resolveHrefTarget(string $href, ilSeo $seo, string $lang): ?string
    {
        $path = ilSeoLinkTargetResolver::resolvePermalinkPath($href, $seo, $lang);

        return $path === null ? null : $this->href_prefix . $path;
    }

    /**
     * Under a <base href>, location = '#' would navigate to the site root.
     *
     * @param string $script_segment
     * @return string
     */
    private function neutralizeHashNavigation(string $script_segment): string
    {
        $result = preg_replace(
            '/window\s*\.\s*location\s*=\s*([\'"])#\1\s*;/',
            ";",
            $script_segment
        );

        return $result !== null ? $result : $script_segment;
    }

    /**
     * Permalink requests only; a <base> breaks "#" links, hence the fragment guard.
     *
     * @param string $html
     * @return string
     */
    private function ensureBaseHref(string $html): string
    {
        if (!defined("IL_SEO_PERMALINK_REQUEST")) {
            return $html;
        }

        if (!preg_match('/<head\b[^>]*>/i', $html, $head_open, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $head_start = $head_open[0][1] + strlen($head_open[0][0]);
        $head_end = preg_match('/<\/head\s*>/i', $html, $head_close, PREG_OFFSET_CAPTURE, $head_start)
            ? $head_close[0][1]
            : strlen($html);

        $head_region = substr($html, $head_start, $head_end - $head_start);

        $insert_at = null;
        if (preg_match('/<base\b[^>]*>/i', $head_region, $base, PREG_OFFSET_CAPTURE)) {
            $insert_at = $base[0][1] + strlen($base[0][0]);
        } elseif (defined("ILIAS_HTTP_PATH")) {
            $base_tag = '<base href="'
                . htmlspecialchars(rtrim(ILIAS_HTTP_PATH, "/") . "/", ENT_QUOTES | ENT_HTML5)
                . '">';
            $head_region = $base_tag . $head_region;
            $insert_at = strlen($base_tag);
        }

        if ($insert_at === null) {
            // Without a <base> there is nothing to guard.
            return $html;
        }

        $head_region = $this->injectFragmentGuard($head_region, $insert_at);

        return substr($html, 0, $head_start) . $head_region . substr($html, $head_end);
    }

    /**
     * A file, not an inline script or data: URL, which a strict CSP can block.
     *
     * @param string $head_region
     * @param int $insert_at
     * @return string
     */
    private function injectFragmentGuard(string $head_region, int $insert_at): string
    {
        if ($this->headRegionHasFragmentGuard($head_region)) {
            return $head_region;
        }

        $script = '<script src="' . ilSeoPlugin::PLUGIN_DIR . '/templates/js/seo-fragment-guard.js"></script>';

        return substr($head_region, 0, $insert_at) . $script . substr($head_region, $insert_at);
    }

    /**
     * @param string $head_region
     * @return bool
     */
    private function headRegionHasFragmentGuard(string $head_region): bool
    {
        $script_tag_count = preg_match_all(self::SCRIPT_OPEN_TAG_PATTERN, $head_region, $script_tags);
        if ($script_tag_count === false || $script_tag_count === 0) {
            return false;
        }

        foreach ($script_tags[0] as $script_tag) {
            if (!preg_match('/\bsrc\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', $script_tag, $src_match)) {
                continue;
            }

            $raw_value = $src_match[1];
            $quote = ($raw_value[0] === "\"" || $raw_value[0] === "'")
                ? $raw_value[0]
                : "";
            $src = $quote !== "" ? substr($raw_value, 1, -1) : $raw_value;

            if (str_ends_with($src, "seo-fragment-guard.js")) {
                return true;
            }
        }

        return false;
    }
}
