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

use ILIAS\Data\Meta\Html\NullTag;
use ILIAS\Data\Meta\Html\OpenGraph\Image;
use ILIAS\Data\Meta\Html\OpenGraph\TagCollection;
use ILIAS\Data\URI;
use ILIAS\GlobalScreen\Scope\Layout\Factory\BreadCrumbsModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\ContentModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\FooterModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\LogoModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\MainBarModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\MetaBarModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\PageBuilderModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\ShortTitleModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\TitleModification;
use ILIAS\GlobalScreen\Scope\Layout\Factory\ViewTitleModification;
use ILIAS\GlobalScreen\Scope\Layout\Provider\AbstractModificationPluginProvider;
use ILIAS\GlobalScreen\ScreenContext\ScreenContext;
use ILIAS\GlobalScreen\ScreenContext\Stack\CalledContexts;
use ILIAS\GlobalScreen\ScreenContext\Stack\ContextCollection;
use ILIAS\UI\Component\Button\Bulky as UIBulkyButton;
use ILIAS\UI\Component\Button\Shy as UIShy;
use ILIAS\UI\Component\Divider\Horizontal as UIHorizontalDivider;
use ILIAS\UI\Component\Link\Bulky as UIBulkyLink;
use ILIAS\UI\Component\Link\Standard as UIStandardLink;
use ILIAS\UI\Component\MainControls\Footer as UIFooter;
use ILIAS\UI\Component\MainControls\MetaBar as UIMetaBar;
use ILIAS\UI\Component\MainControls\Slate\Combined as CombinedSlate;
use ILIAS\UI\Component\MainControls\Slate\Slate as UISlate;
use ILIAS\UI\Implementation\Component\MainControls\Footer as ImplFooter;
use ILIAS\UICore\PageContentProvider;
use ilSeo\ObjectHandlers\HandlerFactory;

/**
 * SEO Layout modifications provider class
 */
class ilSeoLayoutProvider extends AbstractModificationPluginProvider
{
    /** @var string internal id of the language-switcher MetaBar item, set by core's StartUpMetaBarProvider */
    private const LANGUAGE_SELECTION_ITEM_ID = "language_selection";

    /**
     * This modification provider is interested in any context.
     * @return ILIAS\GlobalScreen\ScreenContext\Stack\ContextCollection
     */
    public function isInterestedInContexts(): ContextCollection
    {
        return $this->context_collection
            ->main()
            ->internal()
            ->external()
            ->repository();
    }

    /**
     * True while core renders a restricted layout: test kiosk and test print,
     * HTML exports, learning sequence kiosk, forced start-up step, LTI. Core
     * hides or replaces the logo, the meta bar and the footer there with
     * lower-priority modifications; a modification of this class would win over
     * them, and the head tags, the canonical link and the URL rewrite make no
     * sense on such a screen. Every modification of this class returns null
     * then.
     *
     * @param CalledContexts $screen_context_stack
     * @return bool
     */
    private function isLayoutRestricted(CalledContexts $screen_context_stack): bool
    {
        return ilSeoLayoutRestriction::find($screen_context_stack) !== null;
    }

    /**
     * The secondary item id of the request (a blog posting, a wiki page, ...)
     * for the object types that have one, 0 otherwise.
     * @param ilObject $object
     * @return int
     */
    private function getRequestedSecondaryId(ilObject $object): int
    {
        $secondary_id_key = ilSeo::SECONDARY_ID_KEYS[$object->getType()] ?? null;
        $query = $this->dic->http()->wrapper()->query();
        if ($secondary_id_key === null || !$query->has($secondary_id_key)) {
            return 0;
        }

        return $query->retrieve($secondary_id_key, $this->dic->refinery()->kindlyTo()->int());
    }

    /**
     * Modify the page content.
     * @see ILIAS\Data\Meta\Html\OpenGraph\Factory::website
     *
     * @param CalledContexts $screen_context_stack
     * @return ContentModification|null
     */
    public function getContentModification(CalledContexts $screen_context_stack): ?ContentModification
    {
        if (!$this->plugin->isActive() || $this->isLayoutRestricted($screen_context_stack)) {
            return null;
        }

        $query = $this->dic->http()->wrapper()->query();
        $refinery = $this->dic->refinery();

        // Check for a special page (e.g. imprint).
        if ($query->has("baseClass")) {
            $string = $refinery->kindlyTo()->string();
            $special_handler = HandlerFactory::forBaseClass(
                $query->retrieve("baseClass", $string),
                $query->retrieve("cmdClass", $refinery->byTrying([$string, $refinery->always("")]))
            );
            if ($special_handler !== null) {
                // Special page has no ref id.
                $canonical_url = $special_handler->getCanonicalUrlOverride();
                $script = "history.replaceState({},'','{$canonical_url}');";
                $this->dic->ui()->mainTemplate()->addJavaScript("data:application/javascript;base64," . base64_encode($script));
                $this->dic->globalScreen()->layout()->meta()->addMetaDatum(new ilSeoLinkTag("canonical", $canonical_url));
            }
        }

        if (!ilSeo::isPageIntendedForWeb()) {
            $meta_tags = $this->generateNoFollowMetadata();
            $this->globalScreen()->layout()->meta()->addOpenGraphMetaDatum($meta_tags);
            return null;
        }

        $current_context = $this->ensureRepoContext($screen_context_stack)->current();
        $ref_id = $current_context->getReferenceId()->toInt();

        if (!$ref_id || !$this->dic->access()->checkAccess("read", "", $ref_id)) {
            $meta_tags = $this->generateNoFollowMetadata();
            $this->globalScreen()->layout()->meta()->addOpenGraphMetaDatum($meta_tags);
            return null;
        }

        $object = $this->getObjectOfContext($current_context);
        if ($object == null) {
            $meta_tags = $this->generateNoFollowMetadata();
            $this->globalScreen()->layout()->meta()->addOpenGraphMetaDatum($meta_tags);
            return null;
        }
        $secondary_id = $this->getRequestedSecondaryId($object);

        $this->updateSeoMetadata($ref_id, $object, $secondary_id);

        return null;
    }

    /**
     * Ensure that the context matches the repository.
     * @see ILIAS\Repository\Provider\RepositoryOpenGraphExposer::ensureRepoContext
     *
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\ScreenContext\Stack\CalledContexts
     */
    protected function ensureRepoContext(CalledContexts $screen_context_stack): CalledContexts
    {
        // ContextCollection is @internal with no non-mutating "match" API, so a
        // throwaway collection tests the match without touching the real stack.
        /** @psalm-suppress InternalClass */
        $collection = new ContextCollection(
            $this->dic->globalScreen()->tool()->context()->availableContexts()
        );
        $collection = $collection->repository();

        if (!$screen_context_stack->hasMatch($collection)) {
            $screen_context_stack = $screen_context_stack->repository();
        }
        return $screen_context_stack;
    }

    /**
     * Retrieve the object from the context.
     * @see ILIAS\Repository\Provider\RepositoryOpenGraphExposer::getObjectOfContext
     *
     * @param ILIAS\GlobalScreen\ScreenContext\ScreenContext $context
     * @return ilObject|null
     */
    protected function getObjectOfContext(ScreenContext $context): ?ilObject
    {
        if (!$context->hasReferenceId()) {
            return null;
        }

        try {
            return \ilObjectFactory::getInstanceByRefId($context->getReferenceId()->toInt());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Update the webpage metadata.
     * @param int $ref_id
     * @param ilObject $object
     * @return void
     */
    protected function updateSeoMetadata(int $ref_id, ilObject $object, int $secondary_id = 0): void
    {
        // The default-language row is stored under the "-" sentinel, not its
        // language code.
        $seo = new ilSeo();
        $lang = $this->dic->language()->getLangKey();
        $resolved_lang = $lang;
        $data = $seo->fetchById($ref_id, $secondary_id, ilSeoLanguage::toDbLang($lang));

        if ($data === null && $lang !== ilSeoLanguage::getDefaultLang()) {
            $logger = ilLoggerFactory::getLogger(ilSeoPlugin::PLUGIN_ID);
            $logger->debug("No SEO row for ref_id {$ref_id}, secondary_id {$secondary_id}, lang '{$lang}'; falling back to default language.");
            $data = $seo->fetchById($ref_id, $secondary_id, "-");
            $resolved_lang = ilSeoLanguage::getDefaultLang();
        }

        // A permalink an active shortlink shadows is no address of this object:
        // the page is treated as one without a row, so no canonical, og:url or
        // history rewrite points at the shortlink target.
        if ($data == null || ilSeoPermalink::outgoing($data) === null) {
            $meta_tags = $this->generateNoFollowMetadata();
            $this->globalScreen()->layout()->meta()->addOpenGraphMetaDatum($meta_tags);
            return;
        }

        // Fires only when $data is a real row (see the null check above);
        // raise() is a no-op with no listener, so no consumer is active.
        $this->dic->event()->raise(
            "Plugins/Seo",
            "pageResolved",
            [
                "ref_id" => $ref_id,
                "secondary_id" => $secondary_id,
                "lang" => $resolved_lang,
            ]
        );

        // og:locale/hreflang must describe the language $data was actually
        // fetched in, not the object's unrelated ilObjectTranslation default.
        $languages = $this->getLanguages($seo, $ref_id, $secondary_id, $resolved_lang);
        $image = $this->getPresentationImage($object);
        $path = $data["permalink"];
        $permalink = ILIAS_HTTP_PATH . "/{$path}";

        $hreflang_alternates = $this->buildHreflangAlternates(
            $seo,
            $ref_id,
            $object->getType(),
            $secondary_id,
            $languages["current"],
            $permalink,
            $languages["available"]
        );

        // Remove footer permalink.
        PageContentProvider::setPermaLink("");

        // Emitted as a JS string literal: a permalink is normalized to a path,
        // but nothing here may rely on that to keep the script well-formed.
        $js_permalink = json_encode(
            $permalink,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $script = "history.replaceState({},'',{$js_permalink});";
        $this->dic->ui()->mainTemplate()->addJavaScript("data:application/javascript;base64," . base64_encode($script));

        $meta_tags = $this->generateSeoMetadata(
            $permalink,
            $image,
            [
                "title" => $data["title"],
                "description" => $data["description"],
                "robots" => $data["robots"],
                "is_publishable" => ilSeoSitemapStatus::isPublishableRow($data),
            ],
            [
                "default_locale" => $languages["current"],
                "alternative_locales" => $languages["available"],
                "hreflang_alternates" => $hreflang_alternates,
            ]
        );

        $this->globalScreen()->layout()->meta()->addOpenGraphMetaDatum($meta_tags);
    }

    /**
     * Resolve each installed language's permalink, falling back to "?lang="
     * when none is configured.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @return array<string, string> language code => absolute URL
     */
    protected function resolveLangPermalinks(int $ref_id, int $secondary_id): array
    {
        $seo = new ilSeo();
        $permalinks = [];

        foreach ($this->dic->language()->getInstalledLanguages() as $lang) {
            // Map stays keyed by the literal ISO code (matched by
            // extractLangFromAction()); only the DB lookup is normalized.
            $data = $seo->fetchById($ref_id, $secondary_id, ilSeoLanguage::toDbLang($lang));
            $permalink = ilSeoPermalink::outgoing($data);
            // !empty() misreads a stored homepage row (permalink "") as "none
            // configured", falling back to "?lang="; outgoing() knows better,
            // and also withholds a permalink an active shortlink shadows.
            $permalinks[$lang] = $permalink !== null
                ? ILIAS_HTTP_PATH . "/" . $permalink
                : ILIAS_HTTP_PATH . "/?lang=" . $lang;
        }

        return $permalinks;
    }

    /**
     * Extract the "lang" query parameter from a language-switcher action URL.
     * @param string $action
     * @return string|null
     */
    private static function extractLangFromAction(string $action): ?string
    {
        $query = parse_url($action, PHP_URL_QUERY);
        if (!is_string($query) || $query === "") {
            return null;
        }

        parse_str($query, $params);

        return (isset($params["lang"]) && is_string($params["lang"])) ? $params["lang"] : null;
    }

    /**
     * Generate no follow metadata tags.
     * @return ilSeoTagCollection
     */
    protected function generateNoFollowMetadata(): ilSeoTagCollection
    {
        $website_title = (new ilSeoSettings())->getWebTitle();
        return new ilSeoTagCollection(
            new ilSeoPropertyTag("og:type", "website"),
            new ilSeoPropertyTag("og:site_name", $website_title),
            new ilSeoMetaTag("robots", "noindex, nofollow")
        );
    }

    /**
     * Generate SEO metadata
     * @see ILIAS\Data\Meta\Html\OpenGraph\Factory::website
     * @param string $canonical_url
     * @param Image $image
     * @param array{title: string, description: string, robots: string,
     *     is_publishable: bool} $row_values values read from this page's SEO
     *     row; "is_publishable" is whether that row clears the sitemap gate
     * @param array{default_locale: string, alternative_locales: string[], hreflang_alternates: array<int, array{hreflang: string, href: string}>} $language_context
     * @param \ILIAS\Data\Meta\Html\Tag[] $additional_resources
     * @return ilSeoTagCollection
     */
    protected function generateSeoMetadata(
        string $canonical_url,
        Image $image,
        array $row_values,
        array $language_context,
        array $additional_resources = []
    ): ilSeoTagCollection {
        $website_title = (new ilSeoSettings())->getWebTitle();
        $default_locale = $language_context["default_locale"];
        $description = $row_values["description"];

        return new ilSeoTagCollection(
            new ilSeoPropertyTag("og:type", "website"),
            new ilSeoPropertyTag("og:site_name", $website_title),
            new ilSeoBaseTag(),
            new ilSeoPropertyTag("og:title", $row_values["title"]),
            new ilSeoPropertyTag("og:url", $canonical_url),
            new ilSeoLinkTag("canonical", $canonical_url),
            // Unlike the canonical, this is an hreflang target of itself, so it
            // holds only for a row the sitemap publishes.
            $row_values["is_publishable"] ? new ilSeoLinkTag("alternate", $canonical_url, $default_locale) : new NullTag(),
            $this->getHreflangAlternatesTag($language_context["hreflang_alternates"]),
            $image,
            new ilSeoPropertyTag("og:description", $description),
            new ilSeoMetaTag("description", $description),
            new ilSeoMetaTag("robots", $row_values["robots"]),
            ($default_locale !== "") ? new ilSeoPropertyTag("og:locale", $default_locale) : new NullTag(),
            $this->getAlternativeLocalesTag($language_context["alternative_locales"]),
            new TagCollection(...$additional_resources)
        );
    }

    /**
     * @see ILIAS\Data\Meta\Html\OpenGraph\Factory::getAlternativeLocalesTag
     * @param string[] $locales
     * @return NullTag|TagCollection
     */
    protected function getAlternativeLocalesTag(array $locales): NullTag|TagCollection
    {
        if (empty($locales)) {
            return new NullTag();
        }

        $alternative_languages = [];
        foreach ($locales as $locale) {
            $alternative_languages[] = new ilSeoPropertyTag("og:locale:alternative", $locale);
        }

        return new TagCollection(...$alternative_languages);
    }

    /**
     * Build the hreflang <link> tags for this page's other configured
     * languages.
     * @param array<int, array{hreflang: string, href: string}> $alternates
     * @return NullTag|TagCollection
     */
    protected function getHreflangAlternatesTag(array $alternates): NullTag|TagCollection
    {
        if (empty($alternates)) {
            return new NullTag();
        }

        $tags = [];
        foreach ($alternates as $alternate) {
            $tags[] = new ilSeoLinkTag("alternate", $alternate["href"], $alternate["hreflang"]);
        }

        return new TagCollection(...$tags);
    }

    /**
     * Get the installation default image.
     * @see
     *     ILIAS\Repository\Provider\RepositoryOpenGraphExposer::getDefaultImage
     *
     * @return ILIAS\Data\Meta\Html\OpenGraph\Image
     */
    protected function getDefaultImage(): Image
    {
        $image_path_resolver = new ilImagePathResolver();

        return $this->data->openGraphMetadata()->image(
            $this->data->uri(
                ILIAS_HTTP_PATH . ltrim(
                    $image_path_resolver->resolveImagePath(
                        "logo/Sharing.jpg"
                    ),
                    "."
                )
            ),
            "image/jpg"
        );
    }

    /**
     * Get the object presentation image.
     * @see ILIAS\Repository\Provider\RepositoryOpenGraphExposer::getPresentationImage
     *
     * @param ilObject $object
     * @return ILIAS\Data\Meta\Html\OpenGraph\Image
     */
    protected function getPresentationImage(ilObject $object): Image
    {
        $image_factory = $this->dic->ui()->factory()->image();
        $image = $this->getDefaultImage();

        try {
            $tile_image = $object->getObjectProperties()->getPropertyTileImage()->getTileImage();
            if ($tile_image !== null && $tile_image->getRid() !== null) {
                $tile_image_factory = $tile_image->getImage($image_factory);
                $uri_string = $tile_image_factory->getAdditionalHighResSources()["960"] ?? $tile_image_factory->getSource();

                $image = $this->data->openGraphMetadata()->image(
                    $this->data->uri($uri_string),
                    "image/jpg"
                );
            }
        } catch (\Throwable $e) {
            // Nothing to do.
        }

        return $image;
    }

    /**
     * The language this render used and the other languages this page has SEO
     * data for, limited to those still active in "seo_langs":
     * ilSeo::fetchLangsFor() reports every stored language and leaves that
     * policy to its callers.
     *
     * @param ilSeo $seo
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $current_lang
     * @return array{current: string, available: string[]}
     */
    protected function getLanguages(ilSeo $seo, int $ref_id, int $secondary_id, string $current_lang): array
    {
        $active_langs = ilSeoSitemapStatus::activeDbLangs();

        $available = array_values(array_filter(
            array_diff($seo->fetchLangsFor($ref_id, $secondary_id), [$current_lang]),
            // fetchLangsFor() returns resolved codes, activeDbLangs() DB langs:
            // map back, or the default language never matches the "-" sentinel.
            static fn (string $lang): bool => in_array(ilSeoLanguage::toDbLang($lang), $active_langs, true)
        ));

        return [
            "current" => $current_lang,
            "available" => $available,
        ];
    }

    /**
     * Build the hreflang alternates for this page's other configured languages,
     * gated on the same ilSeoSitemapStatus predicate the sitemap builder
     * publishes through. Empty when the reference is not readable by a visitor
     * or the addressed sub-page cannot be opened: neither varies by language,
     * so either one withholds the whole cluster.
     *
     * @param ilSeo $seo
     * @param int $ref_id
     * @param string $type
     * @param int $secondary_id
     * @param string $current_lang
     * @param string $canonical_url
     * @param string[] $available
     * @return array<int, array{hreflang: string, href: string}>
     */
    protected function buildHreflangAlternates(
        ilSeo $seo,
        int $ref_id,
        string $type,
        int $secondary_id,
        string $current_lang,
        string $canonical_url,
        array $available
    ): array {
        $is_public = $seo->hasPublicAccess($ref_id);
        $is_reachable = HandlerFactory::forType($type)->isPageReachable($secondary_id, ANONYMOUS_USER_ID);
        if (!$is_public || !$is_reachable) {
            return [];
        }

        $alternates = [];
        $default_lang = ilSeoLanguage::getDefaultLang();

        if ($current_lang === $default_lang) {
            // x-default reuses this URL, but only while the sitemap publishes
            // this row.
            $current_row = $seo->fetchById($ref_id, $secondary_id, ilSeoLanguage::toDbLang($current_lang));
            if (
                $current_row !== null
                && ilSeoSitemapStatus::isPublishableRow($current_row)
                && ilSeoPermalink::outgoing($current_row) !== null
            ) {
                $alternates[] = ["hreflang" => "x-default", "href" => $canonical_url];
            }
        }

        foreach ($available as $lang) {
            $data = $seo->fetchById($ref_id, $secondary_id, ilSeoLanguage::toDbLang($lang));
            if ($data === null || !ilSeoSitemapStatus::isPublishableRow($data)) {
                continue;
            }

            $permalink = ilSeoPermalink::outgoing($data);
            if ($permalink === null) {
                continue;
            }

            $href = ILIAS_HTTP_PATH . "/" . $permalink;
            $alternates[] = ["hreflang" => $lang, "href" => $href];

            if ($lang === $default_lang) {
                $alternates[] = ["hreflang" => "x-default", "href" => $href];
            }
        }

        return $alternates;
    }

    /**
     * Replace standard logo link with website link.
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\LogoModification
     */
    public function getLogoModification(CalledContexts $screen_context_stack): ?LogoModification
    {
        if ($this->isLayoutRestricted($screen_context_stack)) {
            return null;
        }

        return $this->globalScreen()->layout()->factory()->logo()->withModification(
            static function (?ILIAS\UI\Component\Image\Image $current): ?ILIAS\UI\Component\Image\Image {
                if ($current == null) {
                    return null;
                }

                return $current->withAction(ILIAS_HTTP_PATH);
            }
        )->withPriority(20);
    }

    /**
     * Replace mobile logo link with website link.
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\LogoModification
     */
    public function getResponsiveLogoModification(CalledContexts $screen_context_stack): ?LogoModification
    {
        return $this->getLogoModification($screen_context_stack);
    }

    /**
     * @inheritDoc
     */
    public function getMainBarModification(CalledContexts $screen_context_stack): ?MainBarModification
    {
        return null;
    }

    /**
     * Replace core language-switcher MetaBar links with the resolved SEO
     * permalink, so non-JS crawlers follow the clean URL instead of the
     * internal "?lang=" one.
     * @see ILIAS\Init\Provider\StartUpMetaBarProvider::getMetaBarItems
     *
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\MetaBarModification|null
     */
    public function getMetaBarModification(CalledContexts $screen_context_stack): ?MetaBarModification
    {
        if (!$this->plugin->isActive() || $this->isLayoutRestricted($screen_context_stack)) {
            return null;
        }

        if (!ilSeo::isPageIntendedForWeb()) {
            return null;
        }

        $current_context = $this->ensureRepoContext($screen_context_stack)->current();
        $ref_id = $current_context->getReferenceId()->toInt();

        if (!$ref_id || !$this->dic->access()->checkAccess("read", "", $ref_id)) {
            return null;
        }

        $object = $this->getObjectOfContext($current_context);
        if ($object == null) {
            return null;
        }
        $secondary_id = $this->getRequestedSecondaryId($object);

        $permalinks = $this->resolveLangPermalinks($ref_id, $secondary_id);
        $ui_factory = $this->dic->ui()->factory();

        return $this->globalScreen()->layout()->factory()->metabar()->withModification(
            static function (?UIMetaBar $metabar) use ($permalinks, $ui_factory): ?UIMetaBar {
                if ($metabar === null) {
                    return $metabar;
                }

                $language_slate = $metabar->getEntries()[self::LANGUAGE_SELECTION_ITEM_ID] ?? null;
                if (!$language_slate instanceof CombinedSlate) {
                    // Item not present (e.g. logged-in user, or only one
                    // installed language) or not shaped as expected.
                    return $metabar;
                }

                try {
                    $rebuilt_slate = $ui_factory->mainControls()->slate()->combined(
                        $language_slate->getName(),
                        $language_slate->getSymbol()
                    );

                    foreach ($language_slate->getContents() as $entry) {
                        if ($entry instanceof UIBulkyLink) {
                            $lang = self::extractLangFromAction($entry->getAction());
                            if ($lang !== null && isset($permalinks[$lang])) {
                                $entry = $ui_factory->link()->bulky(
                                    $entry->getSymbol(),
                                    $entry->getLabel(),
                                    new URI($permalinks[$lang])
                                );
                            }
                        }
                        if (
                            $entry instanceof UIBulkyButton
                            || $entry instanceof UIHorizontalDivider
                            || $entry instanceof UIBulkyLink
                            || $entry instanceof UISlate
                        ) {
                            $rebuilt_slate = $rebuilt_slate->withAdditionalEntry($entry);
                        }
                    }

                    return $metabar->withAdditionalEntry(self::LANGUAGE_SELECTION_ITEM_ID, $rebuilt_slate);
                } catch (\Throwable $e) {
                    // Defensive: never break the page because of an
                    // unexpected MetaBar shape.
                    return $metabar;
                }
            }
        )->withPriority(20);
    }

    /**
     * Edit the breadcrumbs using SEO permalinks.
     * @see ILIAS\GlobalScreen\Scope\Layout\Provider\PagePart\StandardPagePartProvider::getBreadCrumbs
     *
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\BreadCrumbsModification
     */
    public function getBreadCrumbsModification(CalledContexts $screen_context_stack): ?BreadCrumbsModification
    {
        // No need, since the permalinks are edited in the UIHook class.
        return null;
    }

    /**
     * Show the permalink instead of the native ILIAS link for every footer
     * link whose target object has SEO metadata. Render-time only: the URL the
     * admin stored in gs_footer_items is never written to. Applies on every
     * page (the footer is site-wide), not only on web-intended content screens.
     * Returns no modification on a restricted layout (see isLayoutRestricted):
     * core removes the footer there with a lower-priority modification, and a
     * modification of this class would win over it and bring the footer back.
     * @see StandardPagePartProvider::getFooter (core builds the footer there)
     *
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\FooterModification|null
     */
    public function getFooterModification(CalledContexts $screen_context_stack): ?FooterModification
    {
        if (!$this->plugin->isActive() || $this->isLayoutRestricted($screen_context_stack)) {
            return null;
        }

        $ui_factory = $this->dic->ui()->factory();
        $logger = $this->dic->logger()->root();
        $lang = ilSeoLanguage::toDbLang($this->dic->language()->getLangKey());

        return $this->globalScreen()->layout()->factory()->footer()->withModification(
            static function (?UIFooter $footer) use ($ui_factory, $lang, $logger): UIFooter {
                if ($footer === null) {
                    // A footer modification must return a footer;
                    // core never passes null here.
                    return $ui_factory->mainControls()->footer();
                }

                try {
                    return self::rewriteFooterLinks($footer, $ui_factory, new ilSeo(), $lang, $logger);
                } catch (\Throwable $e) {
                    // Defensive: a footer the plugin cannot rewrite
                    // is served as core built it.
                    $logger->error("Seo: footer permalink rewrite failed, serving the core footer: " . $e->getMessage());
                    return $footer;
                }
            }
        )->withPriority(20);
    }

    /**
     * Rebuild a footer with the permalink in place of each rewritable link.
     * The footer component has no remove or replace operation, so every part
     * is carried over into a fresh footer. Returns the given footer itself
     * when no link changes. Reads the parts through the implementation class:
     * the UI interface declares no getters, only core's own renderer uses them.
     * @param UIFooter $footer
     * @param ILIAS\UI\Factory $ui_factory
     * @param ilSeo $seo
     * @param string $lang DB language key
     * @param ilLogger $logger
     * @return UIFooter
     */
    public static function rewriteFooterLinks(
        UIFooter $footer,
        ILIAS\UI\Factory $ui_factory,
        ilSeo $seo,
        string $lang,
        ilLogger $logger
    ): UIFooter {
        if (!$footer instanceof ImplFooter) {
            return $footer;
        }

        $entries = array_merge(
            $footer->getAdditionalLinks(),
            ...array_column($footer->getAdditionalLinkGroups(), 1)
        );
        $actions = array_map(
            static fn (UIStandardLink $entry): string => $entry->getAction(),
            array_filter($entries, static fn ($entry): bool => $entry instanceof UIStandardLink)
        );
        ilSeoLinkTargetResolver::prefetchTargets($actions, $seo, $lang);

        $changed = 0;
        $rewrite = static function (UIShy|UIStandardLink $entry) use ($ui_factory, $seo, $lang, &$changed): UIShy|UIStandardLink {
            $rewritten = $entry instanceof UIStandardLink
                ? self::rewriteFooterLink($entry, $ui_factory, $seo, $lang)
                : null;
            if ($rewritten === null) {
                return $entry;
            }

            $changed++;
            return $rewritten;
        };

        $groups = [];
        foreach ($footer->getAdditionalLinkGroups() as [$title, $actions]) {
            $groups[] = [$title, array_map($rewrite, $actions)];
        }
        $links = array_map($rewrite, $footer->getAdditionalLinks());

        if ($changed === 0) {
            return $footer;
        }

        $logger->debug("Seo: footer links shown as permalinks: " . $changed);

        return self::carryOverFooterParts($footer, $ui_factory->mainControls()->footer(), $groups, $links);
    }

    /**
     * One footer link with its permalink, or null when it keeps its action.
     * Core builds footer links with a label, an action and the new-window
     * flag only, so those are the three things carried over.
     * @param UIStandardLink $link
     * @param ILIAS\UI\Factory $ui_factory
     * @param ilSeo $seo
     * @param string $lang DB language key
     * @return UIStandardLink|null
     */
    private static function rewriteFooterLink(
        UIStandardLink $link,
        ILIAS\UI\Factory $ui_factory,
        ilSeo $seo,
        string $lang
    ): ?UIStandardLink {
        $permalink_url = self::footerPermalinkUrl($link->getAction(), $seo, $lang);
        if ($permalink_url === null) {
            return null;
        }

        $rewritten = $ui_factory->link()->standard($link->getLabel(), $permalink_url);
        $new_window = $link->getOpenInNewViewport();

        return $new_window !== null ? $rewritten->withOpenInNewViewport($new_window) : $rewritten;
    }

    /**
     * Fill an empty footer with the rewritten link groups and links plus
     * everything else of the original footer.
     * @param ImplFooter $original
     * @param UIFooter $target
     * @param array<int, array{0: string, 1: array<mixed>}> $groups
     * @param array<UIShy|UIStandardLink> $links
     * @return UIFooter
     */
    private static function carryOverFooterParts(
        ImplFooter $original,
        UIFooter $target,
        array $groups,
        array $links
    ): UIFooter {
        foreach ($groups as [$title, $actions]) {
            $target = $target->withAdditionalLinkGroup($title, $actions);
        }
        if ($links !== []) {
            $target = $target->withAdditionalLink(...$links);
        }
        foreach ($original->getAdditionalIcons() as [$icon, $action]) {
            $target = $target->withAdditionalIcon($icon, $action);
        }
        $texts = $original->getAdditionalTexts();
        if ($texts !== []) {
            $target = $target->withAdditionalText(...$texts);
        }
        $permanent_url = $original->getPermanentURL();
        if ($permanent_url !== null) {
            $target = $target->withPermanentURL($permanent_url);
        }
        foreach ($original->getModals() as $modal) {
            $target = $target->withAdditionalModal($modal);
        }

        return $target;
    }

    /**
     * The absolute permalink URL for a footer link's action, or null to keep
     * the action: an external host, a target without SEO metadata, a shadowed
     * or broken permalink.
     * @param string $action
     * @param ilSeo $seo
     * @param string $lang DB language key
     * @return string|null
     */
    public static function footerPermalinkUrl(string $action, ilSeo $seo, string $lang): ?string
    {
        if (!ilSeoLinkTargetResolver::isSameSiteHref($action)) {
            return null;
        }

        $path = ilSeoLinkTargetResolver::resolvePermalinkPath($action, $seo, $lang);

        return $path === null ? null : ILIAS_HTTP_PATH . $path;
    }

    /**
     * @inheritDoc
     */
    public function getPageBuilderDecorator(CalledContexts $screen_context_stack): ?PageBuilderModification
    {
        return null;
    }

    /**
     * Edit the ILIAS main title.
     * @param CalledContexts $screen_context_stack
     * @return ILIAS\GlobalScreen\Scope\Layout\Factory\TitleModification|null
     */
    public function getTitleModification(CalledContexts $screen_context_stack): ?TitleModification
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function getShortTitleModification(CalledContexts $screen_context_stack): ?ShortTitleModification
    {
        return null;
    }

    /**
     * Edit the first part of the ILIAS page title.
     * @param CalledContexts $screen_context_stack
     * @return ViewTitleModification|null
     */
    public function getViewTitleModification(CalledContexts $screen_context_stack): ?ViewTitleModification
    {
        if (!$this->plugin->isActive()) {
            return null;
        }

        if (!ilSeo::isPageIntendedForWeb()) {
            return null;
        }

        $current_context = $this->ensureRepoContext($screen_context_stack)->current();
        $ref_id = $current_context->getReferenceId()->toInt();

        if (!$ref_id || !$this->dic->access()->checkAccess("read", "", $ref_id)) {
            return null;
        }

        $object = $this->getObjectOfContext($current_context);
        if ($object == null) {
            return null;
        }
        $secondary_id = $this->getRequestedSecondaryId($object);

        // The default-language row is stored under the "-" sentinel, not its
        // language code.
        $seo = new ilSeo();
        $lang = $this->dic->language()->getLangKey();
        $data = $seo->fetchById($ref_id, $secondary_id, ilSeoLanguage::toDbLang($lang));

        if ($data === null && $lang !== ilSeoLanguage::getDefaultLang()) {
            $data = $seo->fetchById($ref_id, $secondary_id, "-");
        }

        if ($data == null) {
            return null;
        }

        // <title> is RCDATA and core writes VIEW_TITLE raw, so escaping has to
        // happen here.
        $title = ilSeoEscape::html((string) $data["title"]);
        return $this->globalScreen()->layout()->factory()->view_title()
            ->withModification(
                function (?string $content) use ($title): string {
                    return $title;
                }
            )->withHighPriority();
    }
}
