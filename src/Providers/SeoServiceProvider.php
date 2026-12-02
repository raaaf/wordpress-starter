<?php

declare(strict_types=1);

namespace WordpressStarter\Providers;

use WordpressStarter\Acf\Fields;
use WordpressStarter\MemberArea\Access;
use WordpressStarter\PluginConfigurators\YoastSeoConfigurator;
use WordpressStarter\Services\StyleguidePage;
use WP_Post;
use WP_Post_Type;

/**
 * SEO Service Provider
 *
 * Handles all SEO-related functionality:
 * - JSON-LD structured data (WebSite, Organization, Article, BreadcrumbList)
 * - Open Graph and Twitter Card meta tags
 * - Canonical URLs
 * - Robots meta tag overrides (noindex for 404 pages)
 */
class SeoServiceProvider extends ServiceProvider
{
    /** Upper bound for meta descriptions; search engines truncate well before this. */
    private const DESCRIPTION_MAX_LENGTH = 155;

    public function register(): void
    {
        // No registration needed
    }

    public function boot(): void
    {
        $this->addRobotsOverrides();
        $this->addAiCrawlerPolicy();
        $this->addStructuredData();
        $this->addBreadcrumbSchema();
        $this->setBreadcrumbSeparator();
        $this->addCanonicalUrl();
        $this->addOpenGraphTags();
        $this->addMetaDescription();
    }

    /**
     * Explicitly allow known AI crawlers in the WordPress virtual robots.txt.
     *
     * WordPress serves a virtual robots.txt unless a static file exists in the
     * web root. Yoast SEO appends its own rules via the same filter. We append
     * a clearly labelled block so crawlers that respect robots.txt see an
     * explicit allow, even if a parent directive (`User-agent: *`) would have
     * covered them. Clients can disable the whole block by returning an empty
     * string from the `wp_starter_ai_crawler_policy` filter, or rewrite it
     * entirely via `wp_starter_ai_crawlers`.
     */
    private function addAiCrawlerPolicy(): void
    {
        add_filter('robots_txt', function (string $output, bool $public): string {
            if (!$public) {
                return $output;
            }

            $crawlers = apply_filters('wp_starter_ai_crawlers', [
                'GPTBot',           // ChatGPT (training + browsing)
                'OAI-SearchBot',    // ChatGPT Search surfaces
                'ChatGPT-User',     // ChatGPT browsing on behalf of a user
                'ClaudeBot',        // Anthropic crawler
                'Claude-Web',       // Legacy Anthropic crawler
                'anthropic-ai',     // Legacy Anthropic user agent
                'PerplexityBot',    // Perplexity AI
                'Perplexity-User',  // Perplexity browsing on behalf of a user
                'Google-Extended',  // Gemini + AI Overviews opt-in signal
                'CCBot',            // Common Crawl (feeds many LLMs)
                'Applebot-Extended',
                'Bytespider',
                'DuckAssistBot',
                'Meta-ExternalAgent',
                'cohere-ai',
                'Diffbot',
            ]);

            if (!is_array($crawlers) || $crawlers === []) {
                return $output;
            }

            // A crawler only obeys the most specific group matching its own
            // name and ignores `User-agent: *` entirely (RFC 9309), so each
            // named group below must repeat whatever restrictions core (and
            // Yoast, if active) already put in the default group — otherwise
            // it silently becomes a wider grant than `*`, not a narrower one.
            $defaultGroupRestrictions = $this->extractDefaultGroupRestrictions($output);

            $lines = ['', '# AI crawlers (managed by theme)'];
            foreach ($crawlers as $agent) {
                $agent = (string) $agent;
                if ($agent === '') {
                    continue;
                }
                $lines[] = 'User-agent: ' . $agent;
                foreach ($defaultGroupRestrictions as $restriction) {
                    $lines[] = $restriction;
                }
                $lines[] = 'Allow: /';
                $lines[] = '';
            }

            $block = implode("\n", $lines);

            /**
             * Filter the final AI crawler block. Return an empty string to omit it entirely.
             */
            $block = (string) apply_filters('wp_starter_ai_crawler_policy', $block, $crawlers);

            return rtrim($output) . "\n" . $block;
        }, 20, 2);
    }

    /**
     * Extract the Disallow/Allow directives WordPress core (and, if active,
     * Yoast) placed in the default (`User-agent: *`) group of $output, so the
     * named crawler groups can repeat them instead of hardcoding a guess.
     *
     * @return array<int, string>
     */
    private function extractDefaultGroupRestrictions(string $output): array
    {
        $restrictions = [];
        $inDefaultGroup = false;

        foreach (preg_split('/\r\n|\r|\n/', $output) as $line) {
            $trimmed = trim( (string) $line);

            if (preg_match('/^User-agent:\s*\*$/i', $trimmed)) {
                $inDefaultGroup = true;
                continue;
            }

            if ($inDefaultGroup && preg_match('/^User-agent:/i', $trimmed)) {
                break;
            }

            if ($inDefaultGroup && preg_match('/^(Disallow|Allow):/i', $trimmed)) {
                $restrictions[] = $trimmed;
            }
        }

        return $restrictions;
    }

    /**
     * Add robots meta tag overrides for pages that must not be indexed.
     *
     * 404 pages: noindex, follow (broken URLs should not be indexed)
     * Password-protected pages: noindex, nofollow (only the gate is public)
     * Styleguide page: noindex, nofollow (internal reference, not content)
     * Pages with the "page_noindex" setting: noindex (campaign pages)
     */
    private function addRobotsOverrides(): void
    {
        add_filter('wp_robots', function (array $robots): array {
            return $this->applyRobotsOverrides($robots);
        });

        // Yoast filters its own robots string separately from wp_robots on
        // some versions, so without this the styleguide/password overrides
        // above are silently overridden back to indexable when Yoast is active.
        if (YoastSeoConfigurator::isPluginActive()) {
            // Pages with "page_noindex" also stay out of Yoast's page sitemap.
            add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($excluded): array {
                $ids = get_posts([
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'meta_key' => 'page_noindex',
                    'meta_value' => '1',
                    'fields' => 'ids',
                    'posts_per_page' => -1,
                    'no_found_rows' => true,
                ]);

                return array_values(array_unique(array_merge( (array) $excluded, array_map('intval', $ids))));
            });

            add_filter('wpseo_robots', function (string $robots): string {
                $overridden = $this->applyRobotsOverrides(['index' => true]);

                if (!empty($overridden['noindex'])) {
                    return 'noindex, ' . ( empty($overridden['nofollow']) ? 'follow' : 'nofollow' );
                }

                return $robots;
            });

            $this->addYoastDescriptionGate();
            $this->addYoastFallbacks();
        }
    }

    /**
     * Yoast stays in charge of og:image and the meta description, the theme
     * only fills the gap when Yoast would output nothing.
     */
    private function addYoastFallbacks(): void
    {
        add_filter('wpseo_add_opengraph_images', function ($imageContainer) {
            if (!is_object($imageContainer) || !method_exists($imageContainer, 'has_images')
                || !method_exists($imageContainer, 'add_image_by_url') || $imageContainer->has_images()) {
                return $imageContainer;
            }

            $options = $this->getThemeOptions();
            $url = self::pickFallbackImageUrl(
                $this->imageUrl($options['social_sharing_image'] ?? null),
                is_singular() && !$this->isCurrentPageProtected() ? $this->firstSectionImageUrl( (int) get_queried_object_id()) : null,
                Fields::siteLogoUrl()
            );

            if ($url !== null) {
                $imageContainer->add_image_by_url($url);
            }

            return $imageContainer;
        });

        add_filter('wpseo_metadesc', function ($description): string {
            // The gate at priority 10 already swapped in the tagline; do not
            // derive a description from a protected page's content again.
            if ($this->isCurrentPageProtected()) {
                return (string) $description;
            }

            return self::pickDescription( (string) $description, $this->getMetaDescription());
        }, 11);
    }

    /**
     * Same decision as the description gate: a protected page must not leak
     * its content (text or images) into meta tags for anonymous visitors.
     */
    private function isCurrentPageProtected(): bool
    {
        return Access::isProtectedForCurrentVisitor( (int) get_queried_object_id());
    }

    /**
     * Order: theme option default social image, first section image of the
     * page, site logo (raster only: SVG is not accepted as og:image).
     */
    public static function pickFallbackImageUrl(?string $optionImage, ?string $sectionImage, ?string $logoUrl): ?string
    {
        foreach ([$optionImage, $sectionImage] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        if (is_string($logoUrl) && $logoUrl !== ''
            && !preg_match('/\.svgz?(\?|$)/i', $logoUrl)) {
            return $logoUrl;
        }

        return null;
    }

    public static function pickDescription(string $yoastDescription, string $themeDescription): string
    {
        return trim($yoastDescription) !== '' ? $yoastDescription : $themeDescription;
    }

    private function imageUrl(mixed $image): ?string
    {
        if (is_array($image)) {
            $image = $image['ID'] ?? $image['id'] ?? $image['url'] ?? null;
        }

        if (is_string($image) && !ctype_digit($image)) {
            return $image !== '' ? $image : null;
        }

        if (is_numeric($image) && (int) $image > 0) {
            $src = wp_get_attachment_image_src( (int) $image, 'full');

            return $src ? (string) $src[0] : null;
        }

        return null;
    }

    private function firstSectionImageUrl(int $postId): ?string
    {
        // Unformatted: image fields come back as attachment IDs instead of
        // fully formatted arrays, which skips building every nested field.
        $sections = function_exists('get_field') ? get_field('page_sections', $postId, false) : null;

        foreach (is_array($sections) ? $sections : [] as $section) {
            foreach (['background_image', 'image'] as $key) {
                $url = is_array($section) ? $this->imageUrl($section[$key] ?? null) : null;

                if ($url !== null) {
                    return $url;
                }
            }
        }

        return null;
    }


    /**
     * Yoast builds its own description/og:description/twitter:description from
     * the post content, bypassing getMetaDescription()'s protected-page gate.
     * Without this, an anonymous visitor sees the protected page's content in
     * the og:description meta tag even though the page itself is gated.
     */
    private function addYoastDescriptionGate(): void
    {
        $gate = function (string $value): string {
            if (Access::isProtectedForCurrentVisitor( (int) get_queried_object_id())) {
                return (string) get_bloginfo('description');
            }

            return $value;
        };

        add_filter('wpseo_metadesc', $gate);
        add_filter('wpseo_opengraph_desc', $gate);
        add_filter('wpseo_twitter_description', $gate);

        // Yoast's JSON-LD WebPage/Article nodes read the description from the
        // indexable, not from the filtered presenter output above.
        $schemaGate = function (array $data): array {
            if (Access::isProtectedForCurrentVisitor( (int) get_queried_object_id())) {
                unset($data['description']);
            }

            return $data;
        };

        add_filter('wpseo_schema_webpage', $schemaGate);
        add_filter('wpseo_schema_article', $schemaGate);
    }

    /**
     * Shared decision logic for both the wp_robots and wpseo_robots filters.
     *
     * @param array<string, bool> $robots
     *
     * @return array<string, bool>
     */
    private function applyRobotsOverrides(array $robots): array
    {
        if (is_404()) {
            $robots['noindex'] = true;
            unset($robots['nofollow']);

            return $robots;
        }

        // Without this the password form itself gets indexed, which puts an
        // unlisted page into the search results under its own title.
        if (is_singular() && post_password_required()) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;

            return $robots;
        }

        // The styleguide is an internal reference for the team, not content
        // meant for search results, and carries no canonical-worthy value.
        // The '_wp_page_template' postmeta match alone decides this: a second
        // page assigned the styleguide template (e.g. a duplicate created
        // while migrating) must stay noindexed too, not only the one page
        // StyleguidePage::find() currently resolves to. find() answers "which
        // page is THE styleguide" for admin/migration purposes; this check
        // answers "does this page render the styleguide template", which is
        // the actual reason it must not be indexed.
        $queriedId = get_queried_object_id();
        if (
            is_singular()
            && $queriedId > 0
            && (string) get_post_meta($queriedId, '_wp_page_template', true) === StyleguidePage::TEMPLATE
        ) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
        }

        // Campaign pages: the page setting "page_noindex" (PageSettings) keeps the
        // page out of search results; links on it stay followable.
        if (is_singular() && $queriedId > 0 && (string) get_post_meta($queriedId, 'page_noindex', true) === '1') {
            $robots['noindex'] = true;
        }

        return $robots;
    }

    /**
     * Get all theme options in a single batch for performance.
     * Uses static caching to avoid multiple database queries per request.
     *
     * @return array<string, mixed>
     */
    private function getThemeOptions(): array
    {
        static $options = null;

        if ($options !== null) {
            return $options;
        }

        $options = [];
        if (function_exists('get_fields')) {
            // Batch load all option fields in one call instead of one
            // get_field() query per field. get_fields() returns false when
            // no options are saved — treat that as an empty set.
            $allOptions = get_fields('option');
            if (!is_array($allOptions)) {
                $allOptions = [];
            }

            $fieldNames = ['company_name', 'address', 'phone', 'fax', 'email', 'site_logo', 'site_favicon', 'social_sharing_image'];
            foreach ($fieldNames as $fieldName) {
                $options[$fieldName] = $allOptions[$fieldName] ?? null;
            }
        }

        return $options;
    }

    /**
     * Feed the theme's contact details into Yoast's Organization node.
     *
     * When Yoast is active the theme yields the node to avoid two competing
     * Organization entities, so without this the telephone, email and address
     * would disappear from the structured data entirely.
     */
    private function enrichSeoPluginOrganization(): void
    {
        add_filter('wpseo_schema_organization', function (array $data): array {
            $themeOptions = $this->getThemeOptions();

            $phone = $themeOptions['phone'] ?? null;
            $email = $themeOptions['email'] ?? null;
            $address = $themeOptions['address'] ?? null;

            if ($phone && empty($data['telephone'])) {
                $data['telephone'] = $phone;
            }
            $fax = $themeOptions['fax'] ?? null;
            if ($fax && empty($data['faxNumber'])) {
                $data['faxNumber'] = $fax;
            }
            if ($email && empty($data['email'])) {
                $data['email'] = $email;
            }
            if ($address && empty($data['address'])) {
                $data['address'] = $this->buildPostalAddress($address);
            }

            return $data;
        });
    }

    /**
     * Add structured data (JSON-LD) for WebSite, Organization, and Article schemas
     */
    private function addStructuredData(): void
    {
        $this->enrichSeoPluginOrganization();

        add_action('wp_head', function (): void {
            // Yoast emits WebSite and Organization itself; two competing nodes
            // for the same entity are worse than one.
            $seoPluginOwnsSchema = YoastSeoConfigurator::isPluginActive();

            // WebSite Schema (front page only)
            if (is_front_page() && !$seoPluginOwnsSchema) {
                $websiteSchema = [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebSite',
                    'name' => get_bloginfo('name'),
                    'url' => home_url(),
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => home_url() . '/?s={search_term_string}',
                        'query-input' => 'required name=search_term_string',
                    ],
                ];
                self::renderJsonLd($websiteSchema);
            }

            // Organization Schema (from batched theme options)
            $themeOptions = $this->getThemeOptions();
            $companyName = $themeOptions['company_name'] ?? null;

            if ($companyName && !$seoPluginOwnsSchema) {
                $orgSchema = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Organization',
                    'name' => $companyName,
                    'url' => home_url(),
                ];

                // Add logo if available (ACF first, then Customizer)
                $logoUrl = \WordpressStarter\Acf\Fields::siteLogoUrl();
                if ($logoUrl) {
                    $orgSchema['logo'] = $logoUrl;
                }

                // Add contact info from batched options
                $phone = $themeOptions['phone'] ?? null;
                $email = $themeOptions['email'] ?? null;
                $address = $themeOptions['address'] ?? null;

                if ($phone) {
                    $orgSchema['telephone'] = $phone;
                }
                if (!empty($themeOptions['fax'])) {
                    $orgSchema['faxNumber'] = $themeOptions['fax'];
                }
                if ($email) {
                    $orgSchema['email'] = $email;
                }
                if ($address) {
                    $orgSchema['address'] = $this->buildPostalAddress($address);
                }

                self::renderJsonLd($orgSchema);
            }

            // Article Schema for single posts. Yoast puts its own Article
            // (with @id) into its graph; a second node is a duplicate.
            if (is_singular('post') && !$seoPluginOwnsSchema) {
                global $post;
                $articleSchema = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    'headline' => get_the_title(),
                    'url' => get_permalink(),
                    'datePublished' => get_the_date('c'),
                    'dateModified' => get_the_modified_date('c'),
                    'author' => [
                        '@type' => 'Person',
                        'name' => get_the_author(),
                    ],
                    'publisher' => $this->buildPublisherSchema(),
                ];

                // Add featured image
                if (has_post_thumbnail()) {
                    $articleSchema['image'] = get_the_post_thumbnail_url($post, 'large');
                }

                // Add excerpt as description
                $excerpt = get_the_excerpt();
                if ($excerpt) {
                    $articleSchema['description'] = wp_strip_all_tags($excerpt);
                }

                self::renderJsonLd($articleSchema);
            }
        });
    }

    /**
     * Split a free-text address into PostalAddress parts.
     *
     * Expects "street\npostcode city". Anything that does not match that shape
     * is kept as a single streetAddress so no information is lost.
     *
     * @return array<string, string>
     */
    private function buildPostalAddress(string $address): array
    {
        $schema = ['@type' => 'PostalAddress'];

        $lines = array_values(array_filter(array_map('trim', (array) preg_split('/\r\n|\r|\n/', $address))));
        $lastLine = $lines ? end($lines) : '';

        if (count($lines) < 2 || !preg_match('/^(\d{4,5})\s+(.+)$/', $lastLine, $matches)) {
            $schema['streetAddress'] = $address;

            return $schema;
        }

        array_pop($lines);
        $schema['streetAddress'] = implode(', ', $lines);
        $schema['postalCode'] = $matches[1];
        $schema['addressLocality'] = $matches[2];

        return $schema;
    }

    public static function shouldOutputBreadcrumbSchema(bool $yoastActive): bool
    {
        return !$yoastActive;
    }

    /**
     * Echo a JSON-LD <script> block with the CSP nonce applied.
     *
     * JSON_HEX_TAG | JSON_HEX_AMP escape "<", ">" and "&" so user-controlled
     * content (titles, names, addresses) inside the schema cannot close the
     * <script> tag early and inject markup.
     *
     * @param array<string, mixed> $schema
     */
    private static function renderJsonLd(array $schema): void
    {
        $nonce = \WordpressStarter\Security::getNonce();
        echo '<script type="application/ld+json" nonce="' . esc_attr($nonce) . '">'
            . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            . '</script>' . "\n";
    }

    /**
     * Add BreadcrumbList JSON-LD schema for better SEO
     *
     * Generates structured data for breadcrumbs only when Yoast SEO is not
     * active: Yoast already emits a BreadcrumbList in its graph, a second one
     * is a duplicate.
     */
    private function addBreadcrumbSchema(): void
    {
        add_action('wp_head', function (): void {
            // Skip on front page (no breadcrumbs needed) and when Yoast emits its own
            if (is_front_page() || !self::shouldOutputBreadcrumbSchema(YoastSeoConfigurator::isPluginActive())) {
                return;
            }

            $breadcrumbItems = $this->getBreadcrumbItems();

            if (empty($breadcrumbItems)) {
                return;
            }

            $listItems = [];
            foreach ($breadcrumbItems as $position => $item) {
                $listItem = [
                    '@type' => 'ListItem',
                    'position' => $position + 1,
                    'name' => $item['name'],
                ];

                if (!empty($item['url'])) {
                    $listItem['item'] = [
                        '@type' => 'Thing',
                        '@id' => $item['url'],
                        'name' => $item['name'],
                    ];
                }

                $listItems[] = $listItem;
            }

            $json = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => $listItems,
            ];

            self::renderJsonLd($json);
        }, 15);
    }

    /**
     * Ancestor pages of a page, root first. Shared by the BreadcrumbList JSON-LD
     * and the visible breadcrumbs partial so both trails stay identical.
     *
     * @return array<int, array{name: string, url: string}>
     */
    public static function getPageAncestorItems(WP_Post $post): array
    {
        $items = [];

        foreach (array_reverse(get_post_ancestors($post->ID)) as $ancestorId) {
            $ancestor = get_post($ancestorId);
            if ($ancestor) {
                $items[] = [
                    'name' => get_the_title($ancestor),
                    'url' => get_permalink($ancestor),
                ];
            }
        }

        return $items;
    }

    /**
     * Whether JSON-LD may be emitted for the current request: only content the
     * public can reach (singular, published, not password-gated).
     */
    public static function canEmitSchema(): bool
    {
        return is_singular() && get_post_status() === 'publish' && !post_password_required();
    }

    /**
     * Build breadcrumb items array for schema generation
     *
     * @return array<int, array{name: string, url: string}>
     */
    private function getBreadcrumbItems(): array
    {
        $items = [];

        // Home is always first
        $items[] = [
            'name' => __('Startseite', 'wp-starter'),
            'url' => home_url('/'),
        ];

        if (is_singular()) {
            $post = get_queried_object();
            if (!$post instanceof WP_Post) {
                return $items;
            }

            // For pages, add ancestors
            if (is_page() && $post->post_parent) {
                array_push($items, ...self::getPageAncestorItems($post));
            }

            // For posts, add blog page if set
            if (is_single() && get_option('page_for_posts')) {
                $blogPageId = (int) get_option('page_for_posts');
                $items[] = [
                    'name' => get_the_title($blogPageId),
                    'url' => get_permalink($blogPageId),
                ];
            }

            // Current page (no URL - it's the current page)
            $items[] = [
                'name' => get_the_title($post),
                'url' => '', // Empty URL for current page
            ];
        } elseif (is_archive()) {
            if (is_post_type_archive()) {
                $postType = get_queried_object();
                if ($postType instanceof WP_Post_Type) {
                    $items[] = [
                        'name' => $postType->labels->name ?? $postType->name,
                        'url' => '',
                    ];
                }
            } elseif (is_date()) {
                if (is_year()) {
                    $items[] = [
                        'name' => get_the_date('Y'),
                        'url' => '',
                    ];
                } elseif (is_month()) {
                    $items[] = [
                        'name' => get_the_date('F Y'),
                        'url' => '',
                    ];
                } elseif (is_day()) {
                    $items[] = [
                        'name' => get_the_date(),
                        'url' => '',
                    ];
                }
            }
        } elseif (is_search()) {
            $items[] = [
                // translators: %s is the search query term.
                'name' => sprintf(__('Suchergebnisse für: %s', 'wp-starter'), get_search_query()),
                'url' => '',
            ];
        } elseif (is_404()) {
            $items[] = [
                'name' => __('Seite nicht gefunden', 'wp-starter'),
                'url' => '',
            ];
        }

        return $items;
    }

    /**
     * Add canonical URL fallback for sites without Yoast SEO
     *
     * Outputs canonical link tag if Yoast SEO is not active.
     */
    private function addCanonicalUrl(): void
    {
        add_action('wp_head', function (): void {
            // Skip if Yoast SEO is active - it handles canonical URLs
            if (YoastSeoConfigurator::isPluginActive()) {
                return;
            }

            // Core registers rel_canonical by default; a missing callback means
            // another SEO plugin took over canonical output.
            if (!has_action('wp_head', 'rel_canonical')) {
                return;
            }

            // Core only covers singular posts; our tag covers every context.
            remove_action('wp_head', 'rel_canonical');

            $canonicalUrl = $this->getCanonicalUrl();

            if ($canonicalUrl) {
                echo '<link rel="canonical" href="' . esc_url($canonicalUrl) . '" />' . "\n";
            }
        }, 1);
    }

    /**
     * Get the canonical URL for the current page
     *
     * Self-references the actual paginated page (via get_pagenum_link()) from
     * page 2 onward, since Google dropped rel=prev/next and a page-1-only
     * canonical on a paginated archive/index just contradicts the real URL.
     */
    private function getCanonicalUrl(): ?string
    {
        $paged = (int) get_query_var('paged');

        if (is_singular()) {
            return get_permalink();
        }

        if (is_front_page()) {
            return home_url('/');
        }

        if (is_home() && get_option('page_for_posts')) {
            return $paged > 1 ? get_pagenum_link($paged) : get_permalink(get_option('page_for_posts'));
        }

        if (is_post_type_archive()) {
            return $paged > 1 ? get_pagenum_link($paged) : get_post_type_archive_link(get_queried_object()->name ?? '');
        }

        if (is_archive()) {
            // For date/author archives, use the current URL without query params
            global $wp;

            return $paged > 1 ? get_pagenum_link($paged) : home_url($wp->request);
        }

        if (is_search()) {
            return $paged > 1 ? get_pagenum_link($paged) : get_search_link();
        }

        return null;
    }

    /**
     * Emit <meta name="description"> when no SEO plugin is doing it.
     *
     * Yoast is listed as recommended, not required, so a site without it had no
     * meta description on any page at all — only og:description and
     * twitter:description, which search engines do not use for the snippet.
     */
    private function addMetaDescription(): void
    {
        add_action('wp_head', function (): void {
            // Yoast owns the description tag when active; two would conflict.
            if (YoastSeoConfigurator::isPluginActive()) {
                return;
            }

            $description = $this->getMetaDescription();

            if ($description === '') {
                return;
            }

            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }, 1);
    }

    /**
     * Build a description for the current request.
     *
     * The excerpt alone is not enough in this theme: page content lives in ACF
     * Flexible Content, so post_content is usually empty and WordPress derives
     * no excerpt from it. Measured on a real install, half the pages had no
     * excerpt whatsoever. The flexible sections are therefore consulted before
     * falling back to the site tagline.
     */
    private function getMetaDescription(): string
    {
        if (!is_singular()) {
            if (is_search() || is_404()) {
                return '';
            }

            $archive = wp_strip_all_tags( (string) get_the_archive_description());

            return $this->normalizeDescription($archive !== '' ? $archive : (string) get_bloginfo('description'));
        }

        // Protected posts describe nothing: password-protected posts (core
        // mechanism) and member-area/protected pages (this theme's own gate)
        // both bypass the_content(), so get_the_excerpt() and the ACF sections
        // stay readable while the gate is up. Deriving a description from
        // either would publish protected content in a meta tag that every
        // crawler reads.
        if (Access::isProtectedForCurrentVisitor( (int) get_the_ID())) {
            return $this->normalizeDescription( (string) get_bloginfo('description'));
        }

        $excerpt = wp_strip_all_tags( (string) get_the_excerpt());

        if (trim($excerpt) !== '') {
            return $this->normalizeDescription($excerpt);
        }

        $fromSections = $this->descriptionFromSections( (int) get_the_ID());

        if ($fromSections !== '') {
            return $this->normalizeDescription($fromSections);
        }

        return $this->normalizeDescription( (string) get_bloginfo('description'));
    }

    /**
     * Pull prose out of the ACF Flexible Content sections, in page order.
     *
     * Only fields that actually carry sentences are considered — headlines and
     * labels make a poor snippet, and a description assembled from button
     * captions is worse than none.
     *
     * @param int $postId Post to read the sections from
     */
    private function descriptionFromSections(int $postId): string
    {
        if (!function_exists('get_field')) {
            return '';
        }

        $sections = get_field('page_sections', $postId);

        if (!is_array($sections)) {
            return '';
        }

        $proseFields = ['section_description', 'copy', 'content', 'column_1'];
        $collected = '';

        foreach ($sections as $section) {
            if (!is_array($section)) {
                continue;
            }

            foreach ($proseFields as $field) {
                $value = $section[$field] ?? null;

                if (!is_string($value)) {
                    continue;
                }

                $text = trim(wp_strip_all_tags($value));

                if ($text === '') {
                    continue;
                }

                $collected = trim($collected . ' ' . $text);

                if (mb_strlen($collected) >= self::DESCRIPTION_MAX_LENGTH) {
                    return $collected;
                }
            }
        }

        return $collected;
    }

    /**
     * Collapse whitespace and cut to length on a word boundary.
     */
    private function normalizeDescription(string $text): string
    {
        $text = trim( (string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($text)));

        if ($text === '' || mb_strlen($text) <= self::DESCRIPTION_MAX_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION_MAX_LENGTH);
        $lastSpace = mb_strrpos($cut, ' ');

        if ($lastSpace !== false && $lastSpace > 0) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,;:-') . '…';
    }

    /**
     * Add Open Graph and Twitter Card meta tags
     */
    private function addOpenGraphTags(): void
    {
        add_action('wp_head', function (): void {
            // Skip if Yoast SEO is active - it handles Open Graph tags
            if (YoastSeoConfigurator::isPluginActive()) {
                return;
            }

            $title = is_singular() ? get_the_title() : get_bloginfo('name');
            // Same source as <meta name="description">: on ACF-built pages the
            // excerpt alone is usually empty, so the sections are consulted too.
            $description = $this->getMetaDescription() ?: ( get_bloginfo('description') ?: get_bloginfo('name') );
            if (is_singular()) {
                $url = get_permalink() ?: home_url('/');
            } elseif (is_search()) {
                $url = home_url('/?s=' . urlencode(get_search_query()));
            } else {
                global $wp;
                $url = home_url($wp->request);
            }
            $siteName = get_bloginfo('name');

            // Get image with metadata (URL, width, height, mime type)
            $imageData = $this->getSocialShareImage();

            // Open Graph Tags
            echo '<meta property="og:type" content="' . ( is_singular('post') ? 'article' : 'website' ) . '">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
            if ($description) {
                echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
            }
            echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
            echo '<meta property="og:site_name" content="' . esc_attr($siteName) . '">' . "\n";
            echo '<meta property="og:locale" content="' . esc_attr(get_locale()) . '">' . "\n";

            if ($imageData) {
                echo '<meta property="og:image" content="' . esc_url($imageData['url']) . '">' . "\n";
                echo '<meta property="og:image:secure_url" content="' . esc_url($imageData['url']) . '">' . "\n";
                echo '<meta property="og:image:alt" content="' . esc_attr($title) . '">' . "\n";
                if (!empty($imageData['width'])) {
                    echo '<meta property="og:image:width" content="' . esc_attr( (string) $imageData['width']) . '">' . "\n";
                }
                if (!empty($imageData['height'])) {
                    echo '<meta property="og:image:height" content="' . esc_attr( (string) $imageData['height']) . '">' . "\n";
                }
                if (!empty($imageData['mime'])) {
                    echo '<meta property="og:image:type" content="' . esc_attr($imageData['mime']) . '">' . "\n";
                }
            }

            // Twitter Card Tags
            echo '<meta name="twitter:card" content="' . ( $imageData ? 'summary_large_image' : 'summary' ) . '">' . "\n";
            echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
            if ($description) {
                echo '<meta name="twitter:description" content="' . esc_attr($description) . '">' . "\n";
            }
            if ($imageData) {
                echo '<meta name="twitter:image" content="' . esc_url($imageData['url']) . '">' . "\n";
                echo '<meta name="twitter:image:alt" content="' . esc_attr($title) . '">' . "\n";
            }

            // Article-specific Open Graph
            if (is_singular('post')) {
                echo '<meta property="article:published_time" content="' . esc_attr(get_the_date('c')) . '">' . "\n";
                echo '<meta property="article:modified_time" content="' . esc_attr(get_the_modified_date('c')) . '">' . "\n";
                echo '<meta property="article:author" content="' . esc_attr(get_the_author()) . '">' . "\n";
            }
        }, 5); // Priority 5 to run before wp_head outputs other meta
    }

    /**
     * Get social share image with full metadata
     *
     * Fallback order:
     * 1. Post featured image (for singular pages)
     * 2. Dedicated social sharing image from theme options
     * 3. Site logo from theme options
     * 4. Customizer logo
     *
     * @return array{url: string, width: int, height: int, mime: string}|null
     */
    private function getSocialShareImage(): ?array
    {
        // 1. Try post featured image first
        if (is_singular() && has_post_thumbnail()) {
            $thumbnailId = get_post_thumbnail_id();
            if ($thumbnailId) {
                return $this->getImageMetadata( (int) $thumbnailId, 'full');
            }
        }

        $themeOptions = $this->getThemeOptions();

        // 2. Try dedicated social sharing image
        $socialImageId = $themeOptions['social_sharing_image'] ?? null;
        if ($socialImageId) {
            return $this->getImageMetadata( (int) $socialImageId, 'full');
        }

        // 3. Site logo (ACF, then Customizer)
        $logoId = Fields::siteLogoId();
        if ($logoId) {
            return $this->getImageMetadata($logoId, 'full');
        }

        return null;
    }

    /**
     * Build the publisher schema for Article structured data.
     *
     * Includes the logo ImageObject only when a logo URL is available.
     *
     * @return array<string, mixed>
     */
    private function buildPublisherSchema(): array
    {
        $publisher = [
            '@type' => 'Organization',
            'name' => get_bloginfo('name'),
            'url' => home_url(),
        ];

        $logoUrl = $this->getOrganizationLogoUrl();
        if ($logoUrl) {
            $publisher['logo'] = [
                '@type' => 'ImageObject',
                'url' => $logoUrl,
            ];
        }

        return $publisher;
    }

    /**
     * Get the organization logo URL for use in structured data.
     *
     * Fallback order: ACF site_logo → Customizer custom_logo → empty string.
     */
    private function getOrganizationLogoUrl(): string
    {
        return \WordpressStarter\Acf\Fields::siteLogoUrl() ?? '';
    }

    /**
     * Get image URL and metadata from attachment ID
     *
     * @param int $attachmentId
     * @param string $size
     *
     * @return array{url: string, width: int, height: int, mime: string}|null
     */
    private function getImageMetadata(int $attachmentId, string $size = 'full'): ?array
    {
        $imageSrc = wp_get_attachment_image_src($attachmentId, $size);
        if (!$imageSrc) {
            return null;
        }

        $mime = get_post_mime_type($attachmentId) ?: '';

        return [
            'url' => $imageSrc[0],
            'width' => (int) $imageSrc[1],
            'height' => (int) $imageSrc[2],
            'mime' => $mime,
        ];
    }

    /**
     * Render a FAQPage JSON-LD block for a list of question/answer pairs.
     *
     * Intended for opt-in use inside flexible layouts (e.g. accordion.blade.php).
     * Skips rendering when the list is empty or all entries are invalid.
     *
     * @param array<int, array{question: string, answer: string}> $items
     */
    public static function emitFaqSchema(array $items): void
    {
        $mainEntity = [];

        foreach ($items as $item) {
            $question = isset($item['question']) ? trim(wp_strip_all_tags( (string) $item['question'])) : '';
            $answer = isset($item['answer']) ? trim(wp_kses_post( (string) $item['answer'])) : '';

            if ($question === '' || $answer === '') {
                continue;
            }

            $mainEntity[] = [
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $answer,
                ],
            ];
        }

        if ($mainEntity === []) {
            return;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $mainEntity,
        ];

        self::renderJsonLd($schema);
    }

    /**
     * @var array<string, true> Event @ids already emitted on this request
     */
    private static array $emittedEventIds = [];

    /**
     * Render one JSON-LD block for a list of events (as returned by
     * Event::getUpcomingEvents()). Always a single @graph of Event nodes,
     * also for one event, so consumers see one shape. Entries without a valid
     * date or location are dropped; an event already emitted on this request
     * (same @id, e.g. two events layouts on one page) is skipped; nothing is
     * rendered when no entry remains.
     *
     * @param array<int, array<string, mixed>> $events
     */
    public static function emitEventSchema(array $events): void
    {
        // Warm the attachment posts once instead of one query per event image.
        $imageIds = array_filter(array_column($events, 'image'), 'is_int');
        if ($imageIds !== [] && function_exists('_prime_post_caches')) {
            _prime_post_caches($imageIds, false, true);
        }

        $graph = [];
        foreach ($events as $event) {
            $node = \WordpressStarter\PostTypes\Event::toSchema($event);
            if ($node === []) {
                continue;
            }

            $id = $node['@id'] ?? null;
            if ($id !== null) {
                if (isset(self::$emittedEventIds[$id])) {
                    continue;
                }
                self::$emittedEventIds[$id] = true;
            }

            $graph[] = $node;
        }

        if ($graph === []) {
            return;
        }

        self::renderJsonLd(['@context' => 'https://schema.org', '@graph' => $graph]);
    }

    /**
     * Render a Person JSON-LD block. Useful for team pages, author bios and
     * E-E-A-T signals on regulated pages (finance, health, legal).
     *
     * @param array{
     *     name: string,
     *     jobTitle?: string,
     *     description?: string,
     *     image?: string,
     *     url?: string,
     *     email?: string,
     *     telephone?: string,
     *     sameAs?: array<int, string>,
     *     worksFor?: string
     * } $person
     */
    public static function emitPersonSchema(array $person): void
    {
        $name = isset($person['name']) ? trim( (string) $person['name']) : '';
        if ($name === '') {
            return;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => $name,
        ];

        foreach (['jobTitle', 'description', 'image', 'url', 'email', 'telephone'] as $key) {
            if (!empty($person[$key])) {
                $schema[$key] = $person[$key];
            }
        }

        if (!empty($person['sameAs']) && is_array($person['sameAs'])) {
            $schema['sameAs'] = array_values(array_filter(array_map('strval', $person['sameAs'])));
            if ($schema['sameAs'] === []) {
                unset($schema['sameAs']);
            }
        }

        if (!empty($person['worksFor'])) {
            $schema['worksFor'] = [
                '@type' => 'Organization',
                'name' => (string) $person['worksFor'],
            ];
        }

        self::renderJsonLd($schema);
    }

    /**
     * Separate crumbs with » instead of >.
     *
     * Yoast takes the separator from its settings. The filter sets it
     * regardless of what is stored there, so all pages show the same character.
     */
    private function setBreadcrumbSeparator(): void
    {
        add_filter('wpseo_breadcrumb_separator', static fn (): string => '»');
    }
}
