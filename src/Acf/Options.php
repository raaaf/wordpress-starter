<?php

declare(strict_types=1);

namespace WordpressStarter\Acf;

use WordpressStarter\Services\StyleguidePage;
use WordpressStarter\ThemeContext;

/**
 * Registers ACF options pages and their field groups
 *
 * Provides theme-wide settings for:
 * - Site Identity (Logo, Favicon)
 * - Contact Information
 * - Social Media Links
 * - Analytics & Tracking
 */
class Options
{
    /**
     * Register ACF options pages
     */
    public static function register(): void
    {
        if (!function_exists('acf_add_options_page')) {
            return;
        }

        // Main theme options
        // Theme-Optionen aendern Logo, Header-CTA-Ziel, Footer-Texte, rechtliche
        // Links und Social-URLs global. edit_theme_options ist WordPress' eigene
        // Capability dafuer: Administratoren haben sie, Redakteure standardmaessig
        // nicht. Alternative waere edit_pages, falls Redakteure diese Seiten
        // bearbeiten sollen, ist das eine Produktentscheidung.
        acf_add_options_page([
            'page_title' => __('Theme-Einstellungen', 'wp-starter'),
            'menu_title' => __('Theme-Einstellungen', 'wp-starter'),
            'menu_slug' => 'theme-options',
            'capability' => 'edit_theme_options',
            'redirect' => true,
            'icon_url' => 'dashicons-admin-generic',
            'position' => 2,
        ]);

        // Sub pages with translated labels and icons
        self::addSubPage(__('Allgemein', 'wp-starter'), 'general', 'dashicons-admin-home', 'edit_theme_options');
        self::addSubPage(__('Blog', 'wp-starter'), 'blog', 'dashicons-edit-page', 'edit_theme_options');
        self::addSubPage(__('Header', 'wp-starter'), 'header', 'dashicons-arrow-up-alt', 'edit_theme_options');
        self::addSubPage(__('Footer', 'wp-starter'), 'footer', 'dashicons-arrow-down-alt', 'edit_theme_options');
        self::addSubPage(__('Social Media', 'wp-starter'), 'social', 'dashicons-share', 'edit_theme_options');
        // Interner Bereich steuert Auth-Modus und das geteilte Mitglieder-Passwort
        // (MemberArea/Acf.php) fuer geschuetzte Downloads: manage_options wie
        // Analytics/Werkzeuge/Design Tokens, sonst kaeme jeder Mitarbeiter ran.
        if (config('member_area.enabled', false)) {
            self::addSubPage(__('Interner Bereich', 'wp-starter'), 'member-area', 'dashicons-lock', 'manage_options');
        }
        self::addSubPage(__('Analytics', 'wp-starter'), 'analytics', 'dashicons-chart-bar', 'manage_options');

        // Werkzeuge und Design Tokens wirken global: die eine Seite loescht und
        // erzeugt Inhalte, die andere aendert Markenfarben fuer die ganze Site.
        // Ohne eigene capability erbten beide edit_posts, jeder Redakteur kam ran.
        self::addSubPage(__('Werkzeuge', 'wp-starter'), 'tools', 'dashicons-admin-tools', 'manage_options');
        self::addSubPage(__('Design Tokens', 'wp-starter'), 'tokens', 'dashicons-art', 'manage_options');
        self::addMcpPluginLink();

        // Register field groups directly (we're already in acf/init)
        self::registerFieldGroups();

        // Register dynamic field filters
        self::registerFieldFilters();
    }

    /**
     * Register ACF field filters for dynamic choices
     */
    private static function registerFieldFilters(): void
    {
        // Populate footer menu select with registered nav menus
        add_filter('acf/load_field/key=field_options_footer_nav_menu', function (array $field): array {
            $locations = get_registered_nav_menus();
            $field['choices'] = [];

            foreach ($locations as $location => $description) {
                $field['choices'][$location] = $description;
            }

            return $field;
        });
    }

    /**
     * Add options sub page with optional icon
     *
     * Default capability matches the parent menu (edit_theme_options); a
     * sub page added without an explicit capability must not end up weaker
     * than its parent and stay reachable by URL.
     */
    private static function addSubPage(
        string $title,
        string $slug,
        string $icon = '',
        string $capability = 'edit_theme_options',
    ): void {
        $config = [
            'page_title' => $title,
            'menu_title' => $icon ? '<span class="dashicons ' . esc_attr($icon) . '" style="font-size: 16px; width: 16px; height: 16px; margin-right: 6px; vertical-align: middle;"></span>' . $title : $title,
            'parent_slug' => 'theme-options',
            'menu_slug' => 'theme-options-' . $slug,
            'capability' => $capability,
        ];

        acf_add_options_sub_page($config);
    }

    /**
     * Link to the MCP plugin's page (Werkzeuge > Claude) in the theme options
     * menu, only while the plugin is active. The plugin reads the theme
     * through Mcp\ContractProvider; the page itself belongs to the plugin.
     */
    private static function addMcpPluginLink(?bool $pluginActive = null): void
    {
        if (!( $pluginActive ?? defined('WPSMCP_VERSION') )) {
            return;
        }

        // admin_menu runs after acf/init, when the theme-options parent exists.
        add_action('admin_menu', static function (): void {
            add_submenu_page(
                'theme-options',
                __('Claude', 'wp-starter'),
                '<span class="dashicons dashicons-admin-generic" style="font-size: 16px; width: 16px; height: 16px; margin-right: 6px; vertical-align: middle;"></span>' . esc_html__('Claude', 'wp-starter'),
                // Same capability as the theme options menu: editors reach the
                // page through Werkzeuge > Claude, registered by the plugin,
                // and would otherwise see a theme options menu with one entry.
                'edit_theme_options',
                'tools.php?page=wpsmcp',
            );
        }, 100);
    }

    /**
     * Register all field groups for options pages
     */
    public static function registerFieldGroups(): void
    {
        self::registerGeneralFields();
        self::registerHeaderFields();
        self::registerFooterFields();
        self::registerSocialFields();
        self::registerAnalyticsFields();
        self::registerEmbedFields();
        self::registerToolsFields();
        self::registerBlogFields();
        self::registerDesignTokensFields();
    }

    /**
     * General Settings Fields
     */
    private static function registerGeneralFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_general',
            'title' => __('Allgemeine Einstellungen', 'wp-starter'),
            'fields' => [
                // Site Identity Tab
                [
                    'key' => 'field_options_tab_identity',
                    'label' => __('Website-Identität', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::infoBoxField(
                    'field_options_identity_info',
                    __('<strong>Website-Identität</strong><br>Logo und Favicon erscheinen im Header, Footer und Browser-Tab. Für beste Ergebnisse verwende SVG-Dateien oder PNGs mit transparentem Hintergrund.', 'wp-starter'),
                    'info',
                ),
                array_merge(
                    FieldDefinitions::imageField(
                        'field_options_logo',
                        __('Logo', 'wp-starter'),
                        'site_logo',
                        false,
                        'array',
                        null,
                        __('Das Hauptlogo der Website.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::imageField(
                        'field_options_logo_dark',
                        __('Logo (Dunkel)', 'wp-starter'),
                        'site_logo_dark',
                        false,
                        'array',
                        null,
                        __('Für dunkle Hintergründe.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                FieldDefinitions::numberField(
                    'field_options_logo_height',
                    __('Logo-Höhe im Header (px)', 'wp-starter'),
                    'site_logo_height',
                    48,
                    24,
                    56,
                    1,
                    'px',
                    __('Höhe des Logos im Header. Kleiner macht den Header niedriger; 32 passt zur Schriftgröße der Navigation.', 'wp-starter'),
                ),
                FieldDefinitions::imageField(
                    'field_options_favicon',
                    __('Favicon', 'wp-starter'),
                    'site_favicon',
                    false,
                    'id',
                    null,
                    __('Das Favicon für Browser-Tabs. Empfohlen: 512x512px PNG.', 'wp-starter'),
                ),
                FieldDefinitions::imageField(
                    'field_options_favicon_svg',
                    __('Favicon (SVG)', 'wp-starter'),
                    'site_favicon_svg',
                    false,
                    'id',
                    null,
                    __('Optional: Favicon als SVG für scharfe Darstellung in aktuellen Browsern.', 'wp-starter'),
                ),
                FieldDefinitions::fileField(
                    'field_options_favicon_ico',
                    __('Favicon (ICO)', 'wp-starter'),
                    'site_favicon_ico',
                    false,
                    'ico',
                    'id',
                    null,
                    __('Optional: favicon.ico mit 16, 32 und 48 Pixeln für ältere Browser.', 'wp-starter'),
                ),
                FieldDefinitions::imageField(
                    'field_options_social_image',
                    __('Social Sharing Bild', 'wp-starter'),
                    'social_sharing_image',
                    false,
                    'id',
                    null,
                    __('Standardbild für Social Media Vorschauen (Facebook, Twitter, LinkedIn). Empfohlene Größe: 1200×630 Pixel (1.91:1). Mindestens 600×315 Pixel. Max. 5 MB. Formate: JPG oder PNG.', 'wp-starter'),
                ),

                // Contact Tab (default selected)
                [
                    'key' => 'field_options_tab_contact',
                    'label' => __('Kontaktdaten', 'wp-starter'),
                    'type' => 'tab',
                    'selected' => 1,
                ],
                FieldDefinitions::infoBoxField(
                    'field_options_contact_info',
                    __('<strong>Kontaktdaten</strong><br>Diese Daten werden im Footer und auf der Kontaktseite verwendet. Halte sie aktuell!', 'wp-starter'),
                    'info',
                ),
                FieldDefinitions::textField(
                    'field_options_company_name',
                    __('Firmenname', 'wp-starter'),
                    'company_name',
                    false,
                    __('Der vollständige Firmenname für Impressum und Footer.', 'wp-starter'),
                    __('Musterfirma GmbH', 'wp-starter'),
                ),
                FieldDefinitions::textareaField(
                    'field_options_address',
                    __('Adresse', 'wp-starter'),
                    'address',
                    3,
                    __('Die vollständige Geschäftsadresse.', 'wp-starter'),
                    __("Musterstraße 123\n12345 Musterstadt", 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::textField(
                        'field_options_phone',
                        __('Telefon', 'wp-starter'),
                        'phone',
                        false,
                        __('Haupttelefonnummer.', 'wp-starter'),
                        '+49 123 456789',
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::textField(
                        'field_options_fax',
                        __('Telefax', 'wp-starter'),
                        'fax',
                        false,
                        __('Optional. Erscheint im Footer und in den strukturierten Daten.', 'wp-starter'),
                        '+49 123 456780',
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::emailField(
                        'field_options_email',
                        __('E-Mail', 'wp-starter'),
                        'email',
                        __('Haupt-E-Mail-Adresse.', 'wp-starter'),
                        'info@example.com',
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                FieldDefinitions::urlField(
                    'field_options_maps_link',
                    __('Google Maps Link', 'wp-starter'),
                    'maps_link',
                    __('Link zur Google Maps Position (für „Anfahrt" Button).', 'wp-starter'),
                    null,
                    'https://goo.gl/maps/...',
                ),

                // Tab: Darstellung
                [
                    'key' => 'field_options_tab_appearance',
                    'label' => __('Darstellung', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::selectField(
                    'field_options_color_scheme',
                    __('Farbschema', 'wp-starter'),
                    'color_scheme',
                    [
                        'system' => __('Systemeinstellung folgen', 'wp-starter'),
                        'light' => __('Hell (Light Mode)', 'wp-starter'),
                        'dark' => __('Dunkel (Dark Mode)', 'wp-starter'),
                    ],
                    'system',
                    false,
                    __('Bestimmt das Standard-Farbschema der Website. „Systemeinstellung" passt sich automatisch an die Browser-/OS-Einstellung des Besuchers an.', 'wp-starter'),
                ),
                FieldDefinitions::trueFalseField(
                    'field_options_animations_enabled',
                    __('Scroll-Animationen', 'wp-starter'),
                    'animations_enabled',
                    true,
                    __('Sanfte Einblend-Animationen beim Scrollen. Automatisch deaktiviert bei „reduzierte Bewegung".', 'wp-starter'),
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-general',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Header Settings Fields
     */
    private static function registerHeaderFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_header',
            'title' => __('Header-Einstellungen', 'wp-starter'),
            'fields' => [
                FieldDefinitions::infoBoxField(
                    'field_options_header_tip',
                    __('<strong>Tipp:</strong> Ein CTA-Button im Header erhöht die Conversion-Rate. Verwende eine klare Handlungsaufforderung wie „Jetzt anfragen" oder „Termin buchen".', 'wp-starter'),
                    'tip',
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_options_header_sticky',
                        __('Sticky Header', 'wp-starter'),
                        'header_sticky',
                        true,
                        __('Header bleibt beim Scrollen oben fixiert.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_options_header_theme_switcher',
                        __('Farbschema-Umschalter anzeigen', 'wp-starter'),
                        'header_theme_switcher',
                        true,
                        __('Zeigt im Header einen Umschalter für Hell, Dunkel und System. Nur sichtbar, wenn das Farbschema auf „Systemeinstellung folgen“ steht.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_options_header_cta_show',
                        __('CTA-Button anzeigen', 'wp-starter'),
                        'header_cta_show',
                        true,
                        __('Zeigt einen Call-to-Action Button im Header.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::linkField(
                        'field_options_header_cta',
                        __('CTA-Button', 'wp-starter'),
                        'header_cta',
                        false,
                        __('Link und Text für den Header-CTA-Button.', 'wp-starter'),
                    ),
                    [
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_options_header_cta_show',
                                    'operator' => '==',
                                    'value' => '1',
                                ],
                            ],
                        ],
                    ],
                ),
                array_merge(
                    FieldDefinitions::linkField(
                        'field_options_header_cta_secondary',
                        __('Zweiter Button (optional)', 'wp-starter'),
                        'header_cta_secondary',
                        false,
                        __('Umrandeter Button links neben dem CTA, z. B. für einen Login. Leer lassen, wenn nicht gebraucht.', 'wp-starter'),
                    ),
                    [
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_options_header_cta_show',
                                    'operator' => '==',
                                    'value' => '1',
                                ],
                            ],
                        ],
                    ],
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-header',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Footer Settings Fields
     */
    private static function registerFooterFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_footer',
            'title' => __('Footer-Einstellungen', 'wp-starter'),
            'fields' => [
                // === Stil ===
                [
                    'key' => 'field_options_footer_tab_style',
                    'label' => __('Stil', 'wp-starter'),
                    'type' => 'tab',
                    'selected' => 1,
                ],
                FieldDefinitions::buttonGroupField(
                    'field_options_footer_style',
                    __('Footer-Stil', 'wp-starter'),
                    'footer_style',
                    [
                        'default' => __('Standard (Spalten)', 'wp-starter'),
                        'simple' => __('Einfach (zwei Zeilen)', 'wp-starter'),
                    ],
                    'default',
                    __('Einfach zeigt Logo oder Firmenname, Kontaktdaten, Copyright und rechtliche Links in zwei kompakten Zeilen. Navigation, Footer-Text und Social Links entfallen.', 'wp-starter'),
                ),

                // === Spalte 1: Logo & Info ===
                [
                    'key' => 'field_options_footer_tab_info',
                    'label' => __('Info-Spalte', 'wp-starter'),
                    'type' => 'tab',
                ],
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_options_footer_logo_show',
                        __('Logo anzeigen', 'wp-starter'),
                        'footer_show_logo',
                        true,
                        __('Zeigt das Site-Logo im Footer.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_options_footer_company_show',
                        __('Firmenname anzeigen', 'wp-starter'),
                        'footer_show_company',
                        true,
                        __('Zeigt den Firmennamen.', 'wp-starter'),
                    ),
                    ['wrapper' => ['width' => '50']],
                ),
                FieldDefinitions::wysiwygField(
                    'field_options_footer_text',
                    __('Footer-Text', 'wp-starter'),
                    'footer_text',
                    false,
                    null,
                    __('Optionaler Text im Footer (z.B. Firmenbeschreibung).', 'wp-starter'),
                ),
                FieldDefinitions::wysiwygField(
                    'field_options_footer_legal_notice',
                    __('Pflichthinweis (global)', 'wp-starter'),
                    'legal_notice',
                    false,
                    null,
                    __('Hinweis über dem Footer auf jeder Seite, sofern die Seite keinen eigenen hat. Fußnoten als nummerierte Liste mit hochgestellter Ziffer.', 'wp-starter'),
                ),

                // === Spalte 2: Navigation ===
                [
                    'key' => 'field_options_footer_tab_nav',
                    'label' => __('Navigation', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::trueFalseField(
                    'field_options_footer_nav_show',
                    __('Navigation anzeigen', 'wp-starter'),
                    'footer_show_nav',
                    true,
                    __('Zeigt das Footer-Navigationsmenü.', 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::textField(
                        'field_options_footer_nav_title',
                        __('Überschrift', 'wp-starter'),
                        'footer_nav_title',
                        false,
                        __('Überschrift über dem Menü.', 'wp-starter'),
                        __('Navigation', 'wp-starter'),
                    ),
                    [
                        'wrapper' => ['width' => '50'],
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_nav_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),
                array_merge(
                    [
                        'key' => 'field_options_footer_nav_menu',
                        'label' => __('Menü', 'wp-starter'),
                        'name' => 'footer_nav_menu',
                        'type' => 'select',
                        'instructions' => __('Welches Menü anzeigen.', 'wp-starter'),
                        'required' => 0,
                        'choices' => [],
                        'default_value' => 'footer-menu',
                        'allow_null' => 0,
                        'ui' => 1,
                    ],
                    [
                        'wrapper' => ['width' => '50'],
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_nav_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),

                // === Spalte 3: Kontakt ===
                [
                    'key' => 'field_options_footer_tab_contact',
                    'label' => __('Kontakt', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::trueFalseField(
                    'field_options_footer_contact_show',
                    __('Kontaktdaten anzeigen', 'wp-starter'),
                    'footer_show_contact',
                    true,
                    __('Zeigt Adresse, Telefon und E-Mail.', 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::infoBoxField(
                        'field_options_footer_contact_info',
                        sprintf(
                            /* translators: %s: URL to general settings page */
                            __('Verwendet Daten aus den <a href="%s">allgemeinen Einstellungen</a> (Kontaktdaten Tab).', 'wp-starter'),
                            esc_url(\admin_url('admin.php?page=theme-options-general')),
                        ),
                        'info',
                    ),
                    [
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_contact_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),
                array_merge(
                    FieldDefinitions::textField(
                        'field_options_footer_contact_title',
                        __('Kontakt-Überschrift', 'wp-starter'),
                        'footer_contact_title',
                        false,
                        __('Überschrift über den Kontaktdaten.', 'wp-starter'),
                        __('Kontakt', 'wp-starter'),
                    ),
                    [
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_contact_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),

                // === Spalte 4: Social ===
                [
                    'key' => 'field_options_footer_tab_social',
                    'label' => __('Social Media', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::trueFalseField(
                    'field_options_footer_social_show',
                    __('Social Links anzeigen', 'wp-starter'),
                    'footer_show_social',
                    true,
                    __('Zeigt die Social Media Icons im Footer.', 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::infoBoxField(
                        'field_options_footer_social_info',
                        sprintf(
                            /* translators: %s: URL to social media settings page */
                            __('Verwendet Icons aus den <a href="%s">Social Media Einstellungen</a>.', 'wp-starter'),
                            esc_url(\admin_url('admin.php?page=theme-options-social')),
                        ),
                        'info',
                    ),
                    [
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_social_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),
                array_merge(
                    FieldDefinitions::textField(
                        'field_options_footer_social_title',
                        __('Social-Überschrift', 'wp-starter'),
                        'footer_social_title',
                        false,
                        __('Überschrift über den Icons.', 'wp-starter'),
                        __('Folge uns', 'wp-starter'),
                    ),
                    [
                        'conditional_logic' => [
                            [['field' => 'field_options_footer_social_show', 'operator' => '==', 'value' => '1']],
                        ],
                    ],
                ),

                // === Untere Leiste ===
                [
                    'key' => 'field_options_footer_tab_bottom',
                    'label' => __('Untere Leiste', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::textField(
                    'field_options_copyright',
                    __('Copyright-Text', 'wp-starter'),
                    'copyright_text',
                    false,
                    __('Der Copyright-Hinweis. {year} wird automatisch durch das aktuelle Jahr ersetzt.', 'wp-starter'),
                    __('© {year} Firmenname. Alle Rechte vorbehalten.', 'wp-starter'),
                ),
                FieldDefinitions::trueFalseField(
                    'field_options_footer_legal_show',
                    __('Rechtliches Menü anzeigen', 'wp-starter'),
                    'footer_show_legal',
                    true,
                    __('Zeigt das Legal-Menü (Impressum, Datenschutz) in der unteren Leiste.', 'wp-starter'),
                ),

                // === Hinweisleiste ===
                [
                    'key' => 'field_options_footer_tab_alerts',
                    'label' => __('Hinweisleiste', 'wp-starter'),
                    'type' => 'tab',
                ],
                FieldDefinitions::infoBoxField(
                    'field_options_footer_alerts_info',
                    __('Hinweise werden zwischen Seiteninhalt und Footer angezeigt. Ideal für rechtliche Hinweise, Risikobelehrungen oder temporäre Mitteilungen. Bei Textänderung erscheint ein zuvor geschlossener Hinweis erneut.', 'wp-starter'),
                    'info',
                ),
                array_merge(
                    FieldDefinitions::repeaterField(
                        'field_options_footer_alerts',
                        __('Hinweise', 'wp-starter'),
                        'footer_alerts',
                        [
                            FieldDefinitions::trueFalseField(
                                'field_options_footer_alert_active',
                                __('Aktiv', 'wp-starter'),
                                'active',
                                true,
                            ),
                            FieldDefinitions::trueFalseField(
                                'field_options_footer_alert_dismissible',
                                __('Schliessbar', 'wp-starter'),
                                'dismissible',
                                false,
                                __('Besucher kann den Hinweis ausblenden (localStorage, 7 Tage).', 'wp-starter'),
                            ),
                            [
                                'key' => 'field_options_footer_alert_text',
                                'label' => __('Hinweistext', 'wp-starter'),
                                'name' => 'text',
                                'type' => 'wysiwyg',
                                'required' => 0,
                                'instructions' => __('Wird als Kleingedrucktes über dem Footer angezeigt.', 'wp-starter'),
                                'tabs' => 'visual',
                                'toolbar' => 'basic',
                                'media_upload' => 0,
                            ],
                            FieldDefinitions::selectField(
                                'field_options_footer_alert_visibility',
                                __('Sichtbarkeit', 'wp-starter'),
                                'visibility',
                                [
                                    'all' => __('Alle Seiten', 'wp-starter'),
                                    'only' => __('Nur ausgewählte Seiten', 'wp-starter'),
                                    'except' => __('Alle ausser ausgewählte Seiten', 'wp-starter'),
                                ],
                                'all',
                            ),
                            [
                                'key' => 'field_options_footer_alert_pages',
                                'label' => __('Seiten', 'wp-starter'),
                                'name' => 'pages',
                                'type' => 'relationship',
                                'post_type' => ['page'],
                                'filters' => ['search'],
                                'return_format' => 'id',
                                'min' => 0,
                                'max' => '',
                                'conditional_logic' => [
                                    [['field' => 'field_options_footer_alert_visibility', 'operator' => '!=', 'value' => 'all']],
                                ],
                            ],
                        ],
                        __('Hinweis hinzufügen', 'wp-starter'),
                        0,
                        'block',
                    ),
                    ['max' => 5],
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-footer',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Social Media Settings Fields
     */
    private static function registerSocialFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_social',
            'title' => __('Social Media Links', 'wp-starter'),
            'fields' => [
                FieldDefinitions::infoBoxField(
                    'field_options_social_info',
                    __('<strong>Social Media</strong><br>Diese Icons werden im Footer angezeigt (wenn aktiviert). Die Reihenfolge hier bestimmt die Anzeige-Reihenfolge.', 'wp-starter'),
                    'info',
                ),
                FieldDefinitions::repeaterField(
                    'field_options_social_links',
                    __('Social Media Kanäle', 'wp-starter'),
                    'social_links',
                    [
                        array_merge(
                            FieldDefinitions::selectField(
                                'field_options_social_platform',
                                __('Plattform', 'wp-starter'),
                                'platform',
                                [
                                    'facebook' => __('Facebook', 'wp-starter'),
                                    'instagram' => __('Instagram', 'wp-starter'),
                                    'linkedin' => __('LinkedIn', 'wp-starter'),
                                    'xing' => __('XING', 'wp-starter'),
                                    'twitter' => __('X (Twitter)', 'wp-starter'),
                                    'youtube' => __('YouTube', 'wp-starter'),
                                    'tiktok' => __('TikTok', 'wp-starter'),
                                    'pinterest' => __('Pinterest', 'wp-starter'),
                                    'threads' => __('Threads', 'wp-starter'),
                                ],
                                'linkedin',
                                true,
                                '',
                            ),
                            ['wrapper' => ['width' => '40']],
                        ),
                        array_merge(
                            FieldDefinitions::urlField(
                                'field_options_social_url',
                                __('Profil-URL', 'wp-starter'),
                                'url',
                                '',
                                null,
                                'https://linkedin.com/company/...',
                            ),
                            ['wrapper' => ['width' => '60']],
                        ),
                    ],
                    __('Kanal hinzufügen', 'wp-starter'),
                    0,
                    'table',
                    '',
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-social',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Analytics Settings Fields
     *
     * Dieses Theme ist Cookie-frei und unterstützt nur DSGVO-konforme Analytics.
     */
    private static function registerAnalyticsFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_analytics',
            'title' => __('Analytics (Cookie-frei)', 'wp-starter'),
            'fields' => [
                FieldDefinitions::infoBoxField(
                    'field_options_analytics_success',
                    __('<strong>Cookie-freie Website</strong><br>Dieses Theme verwendet ausschließlich DSGVO-konforme Analytics ohne Cookies. Kein Cookie-Banner erforderlich!', 'wp-starter'),
                    'success',
                ),
                FieldDefinitions::infoBoxField(
                    'field_options_analytics_rybbit',
                    sprintf(
                        /* translators: %s: URL to Rybbit Analytics settings */
                        __('<strong>Rybbit Analytics</strong><br>Analytics wird über das Rybbit-Plugin konfiguriert. Gehe zu <a href="%s">Einstellungen → Rybbit Analytics</a>, um deine Site ID einzutragen.', 'wp-starter'),
                        esc_url(admin_url('options-general.php?page=integrate-rybbit')),
                    ),
                    'info',
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-analytics',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Einbettungen: Hosts, die in einem iframe geladen werden duerfen.
     *
     * Steht auf der Analytics-Seite, weil dort schon die Frage nach externen
     * Diensten haengt und beide Seiten manage_options verlangen. Eine eigene
     * Unterseite fuer ein Feld waere ein Menuepunkt zu viel.
     */
    private static function registerEmbedFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_embeds',
            'title' => __('Externe Einbettungen', 'wp-starter'),
            'fields' => [
                FieldDefinitions::infoBoxField(
                    'field_options_embeds_info',
                    __('<strong>Warum diese Liste?</strong><br>Das Modul „Einbettung" rendert nur iframes von Hosts aus dieser Liste, die Prüfung läuft serverseitig. YouTube, Vimeo und Google Maps sind bereits freigegeben.', 'wp-starter'),
                    'info',
                ),
                FieldDefinitions::textareaField(
                    'field_options_embed_allowed_hosts',
                    __('Erlaubte Hosts', 'wp-starter'),
                    'embed_allowed_hosts',
                    4,
                    __('Ein Host pro Zeile, ohne https:// und ohne Pfad. Internationalisierte Hosts müssen in Punycode-Form (xn--...) eingetragen werden. Der eigene Host der Seite ist nie erlaubt.', 'wp-starter'),
                    "calendly.com\nwww.eventbrite.de",
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-analytics',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Tools Settings Fields
     */
    private static function registerToolsFields(): void
    {
        // This field group is admin-UI only (buttons/status messages on the
        // Tools settings page, never read via @option() on the frontend).
        // acf/init fires on every page view, and StyleguidePage::find() below
        // writes (adopt()) and runs get_posts() — skip all of it on frontend
        // requests, same reasoning as the guards elsewhere in this file.
        if (!self::isOnOptionsPage('tools')) {
            return;
        }

        // Single source of truth for "which page is the styleguide" — see
        // StyleguidePage for why this must not be duplicated here.
        $resolvedPageId = StyleguidePage::find();

        // find() only ever resolves a non-trashed page. A page the option still
        // points at but that has since been trashed needs its own check here,
        // purely for the restore/delete recovery UI below — it plays no part
        // in deciding whether a styleguide page "exists".
        $trackedPageId = (int) get_option(StyleguidePage::optionKey());
        $trackedPost = $trackedPageId > 0 ? get_post($trackedPageId) : null;
        $styleguideInTrash = $resolvedPageId <= 0 && $trackedPost && $trackedPost->post_status === 'trash';

        // Build status message based on state
        if ($resolvedPageId === StyleguidePage::AMBIGUOUS) {
            // Several pages could be the styleguide — do not offer "create",
            // that would only add a second one. Point at the ambiguity instead.
            $statusMessage = self::renderNoticeBox(
                'warning',
                'Mehrere Seiten kommen als Styleguide in Frage',
                '<p style="margin: 10px 0 0 0;">Bitte die richtige Seite öffnen und dort das Template "Styleguide" auswählen.</p>',
            );
        } elseif ($styleguideInTrash) {
            // Page is in trash - offer to restore or delete permanently
            $restoreUrl = wp_nonce_url(
                admin_url('?' . ThemeContext::kebabPrefix() . '-restore-styleguide=1'),
                ThemeContext::kebabPrefix() . '-restore-styleguide',
            );
            $deleteUrl = wp_nonce_url(
                admin_url('?' . ThemeContext::kebabPrefix() . '-delete-styleguide=1'),
                ThemeContext::kebabPrefix() . '-delete-styleguide',
            );
            $statusMessage = self::renderNoticeBox(
                'error',
                '⚠ ' . esc_html__('Styleguide-Seite liegt im Papierkorb', 'wp-starter'),
                sprintf(
                    '<p style="margin: 10px 0 0 0;">
                        <a href="%s" class="button button-primary">%s</a>
                        <a href="%s" class="button" onclick="return confirm(\'%s\');">%s</a>
                    </p>',
                    esc_url($restoreUrl),
                    esc_html__('Wiederherstellen', 'wp-starter'),
                    esc_url($deleteUrl),
                    esc_js(__('Die Styleguide-Seite endgültig löschen? Das lässt sich nicht rückgängig machen.', 'wp-starter')),
                    esc_html__('Endgültig löschen', 'wp-starter'),
                ),
            );
        } elseif ($resolvedPageId > 0) {
            $editUrl = get_edit_post_link($resolvedPageId, 'raw');
            $viewUrl = get_permalink($resolvedPageId);
            $statusMessage = self::renderNoticeBox(
                'success',
                '✓ ' . esc_html__('Styleguide-Seite existiert', 'wp-starter'),
                sprintf(
                    '<p style="margin: 10px 0 0 0; display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="%s" class="button">%s</a>
                        <a href="%s" class="button" target="_blank">%s</a>
                    </p>',
                    esc_url($editUrl ?? ''),
                    esc_html__('Bearbeiten', 'wp-starter'),
                    esc_url($viewUrl ?? ''),
                    esc_html__('Ansehen', 'wp-starter'),
                ),
            );
        } else {
            // Stale pointer to a page that no longer exists at all — clear it
            // through the service, so option and marker are cleared together.
            if ($trackedPageId > 0 && !$trackedPost) {
                StyleguidePage::forget();
            }
            $createUrl = wp_nonce_url(
                admin_url('?' . ThemeContext::kebabPrefix() . '-create-styleguide=1'),
                ThemeContext::kebabPrefix() . '-create-styleguide',
            );
            $statusMessage = self::renderNoticeBox(
                'warning',
                esc_html__('Keine Styleguide-Seite vorhanden', 'wp-starter'),
                sprintf(
                    '<p style="margin: 10px 0 0 0;">
                        <a href="%s" class="button button-primary">%s</a>
                    </p>',
                    esc_url($createUrl),
                    esc_html__('Styleguide-Seite erstellen', 'wp-starter'),
                ),
            );
        }

        // Regenerate option (always show)
        $regenerateUrl = wp_nonce_url(
            admin_url('?' . ThemeContext::kebabPrefix() . '-regenerate-styleguide=1'),
            ThemeContext::kebabPrefix() . '-regenerate-styleguide',
        );
        $regenerateMessage = sprintf(
            '<div style="padding: 15px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px;">
                <p style="margin: 0;"><strong>%s</strong></p>
                <p style="margin: 10px 0; color: #6c757d;">%s</p>
                <p style="margin: 0;">
                    <a href="%s" class="button" onclick="return confirm(\'%s\');">%s</a>
                </p>
            </div>',
            esc_html__('Styleguide neu generieren', 'wp-starter'),
            esc_html__('Erstellt die Styleguide-Seite neu mit allen aktuellen Design-Tokens und Block-Beispielen. Die bestehende Seite wird ersetzt.', 'wp-starter'),
            esc_url($regenerateUrl),
            esc_js(__('Die Styleguide-Seite löschen und neu erstellen?', 'wp-starter')),
            esc_html__('Neu generieren', 'wp-starter'),
        );

        // Content Setup section
        $contentSetupComplete = get_option(ThemeContext::optionKey('content_setup_complete'));
        $contentSetupUrl = wp_nonce_url(
            admin_url('?' . ThemeContext::kebabPrefix() . '-rerun-content-setup=1'),
            ThemeContext::kebabPrefix() . '-rerun-content-setup',
        );

        if ($contentSetupComplete) {
            $contentSetupMessage = self::renderNoticeBox(
                'success',
                '✓ ' . esc_html__('Content-Setup wurde bereits ausgeführt', 'wp-starter'),
                sprintf(
                    '<p style="margin: 10px 0 0 0;">
                        <a href="%s" class="button" onclick="return confirm(\'%s\');">%s</a>
                    </p>',
                    esc_url($contentSetupUrl),
                    esc_js(__('Das Content-Setup erneut ausführen? Fehlende Seiten werden erstellt, bestehende bleiben erhalten.', 'wp-starter')),
                    esc_html__('Erneut ausführen', 'wp-starter'),
                ),
            );
        } else {
            $contentSetupMessage = self::renderNoticeBox(
                'warning',
                esc_html__('Content-Setup wurde noch nicht ausgeführt', 'wp-starter'),
                sprintf(
                    '<p style="margin: 10px 0; color: #856404;">%s</p>
                    <p style="margin: 10px 0 0 0;">
                        <a href="%s" class="button button-primary">%s</a>
                    </p>',
                    esc_html__('Erstellt Standardseiten (Startseite, Über uns, Kontakt, etc.) und richtet Menüs ein.', 'wp-starter'),
                    esc_url($contentSetupUrl),
                    esc_html__('Content-Setup jetzt ausführen', 'wp-starter'),
                ),
            );
        }

        acf_add_local_field_group([
            'key' => 'group_options_tools',
            'title' => __('Werkzeuge', 'wp-starter'),
            'fields' => [
                // Content Setup Section
                [
                    'key' => 'field_options_tools_content_heading',
                    'label' => __('Content-Setup', 'wp-starter'),
                    'type' => 'message',
                    'message' => '<p>' . __('Erstellt Standardseiten und richtet die Navigation ein.', 'wp-starter') . '</p>',
                ],
                [
                    'key' => 'field_options_tools_content_status',
                    'label' => '',
                    'type' => 'message',
                    'message' => $contentSetupMessage,
                ],
                // Demo Content Section
                [
                    'key' => 'field_options_tools_demo_heading',
                    'label' => __('Demo-Inhalte', 'wp-starter'),
                    'type' => 'message',
                    'message' => '<p>' . __('Erstellt Beispiel-Blogbeiträge zum Testen des Blog-Layouts.', 'wp-starter') . '</p>',
                ],
                [
                    'key' => 'field_options_tools_demo_status',
                    'label' => '',
                    'type' => 'message',
                    'message' => self::getDemoContentMessage(),
                ],
                // Styleguide Section
                [
                    'key' => 'field_options_tools_styleguide_heading',
                    'label' => __('Styleguide', 'wp-starter'),
                    'type' => 'message',
                    'message' => '<p>' . __('Der Styleguide zeigt alle verfügbaren Design-Elemente des Themes: Farben, Typografie, Abstände, Komponenten und ACF-Block-Beispiele.', 'wp-starter') . '</p>',
                ],
                [
                    'key' => 'field_options_tools_styleguide_status',
                    'label' => '',
                    'type' => 'message',
                    'message' => $statusMessage . $regenerateMessage,
                ],
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-tools',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Render a colored admin notice box (success/warning/error) used across
     * the Tools settings page. Shares the outer card markup; only the color
     * theme and inner HTML vary per caller.
     */
    private static function renderNoticeBox(string $type, string $heading, string $body): string
    {
        $colors = [
            'success' => ['bg' => '#d4edda', 'border' => '#c3e6cb', 'text' => '#155724'],
            'warning' => ['bg' => '#fff3cd', 'border' => '#ffeeba', 'text' => '#856404'],
            'error' => ['bg' => '#f8d7da', 'border' => '#f5c6cb', 'text' => '#721c24'],
        ];
        $color = $colors[$type];

        return sprintf(
            '<div style="padding: 15px; background: %s; border: 1px solid %s; border-radius: 4px; margin-bottom: 20px;">
                <p style="margin: 0; color: %s;"><strong>%s</strong></p>
                %s
            </div>',
            $color['bg'],
            $color['border'],
            $color['text'],
            $heading,
            $body,
        );
    }

    /**
     * Get demo content status message for Tools page
     */
    private static function getDemoContentMessage(): string
    {
        // This message field is admin-UI only; skip the query entirely on
        // frontend requests, since acf/init (and therefore Options::register())
        // fires on every page view, not just in wp-admin.
        if (!self::isOnOptionsPage('tools')) {
            return '';
        }

        // Count only demo posts, identified by the meta key set in
        // PluginServiceProvider::DEMO_POST_META_KEY ('_wp_starter_demo_post').
        // That constant is private to PluginServiceProvider, so the literal
        // is mirrored here; PluginServiceProvider.php is the source of truth.
        // Use 'fields' => 'ids' to count without loading full post objects.
        $demoPostIds = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => -1,
            'meta_key' => '_wp_starter_demo_post',
            'meta_compare' => 'EXISTS',
            'fields' => 'ids',
        ]);
        $postCount = count($demoPostIds);

        $generateUrl = wp_nonce_url(
            admin_url('?' . ThemeContext::kebabPrefix() . '-generate-demo-posts=1'),
            ThemeContext::kebabPrefix() . '-generate-demo-posts',
        );

        $deleteUrl = wp_nonce_url(
            admin_url('?' . ThemeContext::kebabPrefix() . '-delete-demo-posts=1'),
            ThemeContext::kebabPrefix() . '-delete-demo-posts',
        );

        if ($postCount > 0) {
            return self::renderNoticeBox(
                'success',
                '✓ ' . esc_html(sprintf(
                    /* translators: %d: number of demo blog posts */
                    _n('%d Demo-Blogbeitrag vorhanden', '%d Demo-Blogbeiträge vorhanden', $postCount, 'wp-starter'),
                    $postCount,
                )),
                sprintf(
                    '<div style="display: flex; flex-wrap: wrap; gap: 5px; margin-top: 10px;">
                        <a href="%s" class="button button-primary">%s</a>
                        <a href="%s" class="button" onclick="return confirm(\'%s\');">%s</a>
                        <a href="%s" class="button">%s</a>
                    </div>',
                    esc_url($generateUrl),
                    esc_html__('5 weitere generieren', 'wp-starter'),
                    esc_url($deleteUrl),
                    esc_js(sprintf(
                        /* translators: %d: number of demo blog posts */
                        _n('%d Demo-Beitrag löschen?', '%d Demo-Beiträge löschen?', $postCount, 'wp-starter'),
                        $postCount,
                    )),
                    esc_html__('Alle Demo-Beiträge löschen', 'wp-starter'),
                    esc_url(admin_url('edit.php')),
                    esc_html__('Beiträge ansehen', 'wp-starter'),
                ),
            );
        }

        return self::renderNoticeBox(
            'warning',
            esc_html__('Keine Demo-Blogbeiträge vorhanden', 'wp-starter'),
            sprintf(
                '<p style="margin: 10px 0; color: #856404;">%s</p>
                <p style="margin: 10px 0 0 0;">
                    <a href="%s" class="button button-primary">%s</a>
                </p>',
                esc_html__('Erstellt 5 Beispiel-Blogbeiträge mit realistischem Inhalt zum Testen.', 'wp-starter'),
                esc_url($generateUrl),
                esc_html__('Demo-Beiträge erstellen', 'wp-starter'),
            ),
        );
    }

    /**
     * Blog Settings Fields
     */
    private static function registerBlogFields(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_blog',
            'title' => __('Blog-Einstellungen', 'wp-starter'),
            'fields' => [
                FieldDefinitions::textField(
                    'field_options_blog_title',
                    __('Blog-Titel', 'wp-starter'),
                    'blog_title',
                    false,
                    __('Überschrift der Blog-Seite. Leer lassen für Standard „Blog".', 'wp-starter'),
                    __('Blog', 'wp-starter'),
                ),
                FieldDefinitions::textareaField(
                    'field_options_blog_description',
                    __('Blog-Beschreibung', 'wp-starter'),
                    'blog_description',
                    3,
                    __('Einleitungstext unter dem Titel.', 'wp-starter'),
                    __('Einblicke, Neuigkeiten und Wissenswertes...', 'wp-starter'),
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-blog',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Clear options cache
     */
    public static function clearCache(): void
    {
        if (function_exists('wp_cache_delete_group')) {
            \wp_cache_delete_group('theme');
        } elseif (function_exists('wp_cache_flush')) {
            \wp_cache_flush();
        }
    }

    /**
     * Hook to clear cache when options are updated
     */
    public static function initCacheClearing(): void
    {
        add_action('acf/save_post', function ($postId) {
            if ($postId === 'options') {
                self::clearCache();
            }
        });
    }

    /**
     * Design Tokens Settings Fields
     */
    private static function registerDesignTokensFields(): void
    {
        if (\WordpressStarter\Providers\DesignTokenServiceProvider::tokensFromChildTheme()) {
            self::registerChildThemeTokensNotice();

            return;
        }

        acf_add_local_field_group([
            'key' => 'group_options_design_tokens',
            'title' => __('Design Tokens', 'wp-starter'),
            'fields' => [
                // Tab: Standard (JSON from Figma)
                FieldDefinitions::tabField(
                    'field_tokens_tab_standard',
                    __('Standard (Figma)', 'wp-starter'),
                ),

                // Info box for standard workflow
                FieldDefinitions::infoBoxField(
                    'field_tokens_standard_info',
                    '<strong>' . esc_html__('Figma-Workflow', 'wp-starter') . '</strong><br>' .
                    esc_html__('Exportiere Design-Tokens aus Figma, lade sie hier hoch und generiere das CSS. Dies ist der empfohlene Weg für konsistente Design-Systeme.', 'wp-starter'),
                    'info',
                ),

                // Download section
                [
                    'key' => 'field_tokens_download_section',
                    'label' => __('Token-Dateien herunterladen', 'wp-starter'),
                    'name' => '',
                    'type' => 'message',
                    'message' => self::getTokenDownloadButtons(),
                    'new_lines' => 'wpautop',
                    'esc_html' => 0,
                ],

                // Upload section
                [
                    'key' => 'field_tokens_upload_section',
                    'label' => __('Token-Dateien hochladen', 'wp-starter'),
                    'name' => '',
                    'type' => 'message',
                    'message' => self::getTokenUploadForm(),
                    'new_lines' => '',
                    'esc_html' => 0,
                ],

                // Backup restore section
                [
                    'key' => 'field_tokens_restore_section',
                    'label' => __('Backup wiederherstellen', 'wp-starter'),
                    'name' => '',
                    'type' => 'message',
                    'message' => self::getBackupRestoreForm(),
                    'new_lines' => '',
                    'esc_html' => 0,
                ],

                // Status section
                [
                    'key' => 'field_tokens_status_section',
                    'label' => __('Status', 'wp-starter'),
                    'name' => '',
                    'type' => 'message',
                    'message' => self::getTokenStatusMessage(),
                    'new_lines' => 'wpautop',
                    'esc_html' => 0,
                ],

                // Tab: Extended (Color Pickers for users without Figma)
                FieldDefinitions::tabField(
                    'field_tokens_tab_extended',
                    __('Erweitert (ohne Figma)', 'wp-starter'),
                ),

                // Info box for extended
                FieldDefinitions::infoBoxField(
                    'field_tokens_extended_info',
                    '<strong>' . esc_html__('Direkte Farbanpassung', 'wp-starter') . '</strong><br>' .
                    esc_html__('Hier kannst du Farben direkt anpassen, ohne Figma zu verwenden. Nach dem Speichern werden die Token-Dateien automatisch aktualisiert und das CSS neu generiert.', 'wp-starter'),
                    'info',
                ),

                // === Brand Colors (Palettes) ===
                [
                    'key' => 'field_tokens_brand_heading',
                    'label' => '',
                    'name' => '',
                    'type' => 'message',
                    'message' => '<h3 style="margin: 0 0 5px 0; padding: 0; font-size: 14px;">' . esc_html__('Markenfarben', 'wp-starter') . '</h3><p style="margin: 0; color: #666; font-size: 13px;">' . esc_html__('Diese Farben werden automatisch in eine vollständige Farbpalette (50-900) umgewandelt.', 'wp-starter') . '</p>',
                    'new_lines' => '',
                    'esc_html' => 0,
                ],

                // Accent Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_accent_color',
                    __('Akzentfarbe', 'wp-starter'),
                    'token_accent_color',
                    '#FF6B35',
                    false,
                    __('Die Hauptakzentfarbe. Wird für CTAs, Links und interaktive Elemente verwendet.', 'wp-starter'),
                ),

                // Primary Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_primary_color',
                    __('Primärfarbe', 'wp-starter'),
                    'token_primary_color',
                    '#1E3A5F',
                    false,
                    __('Die Hauptmarkenfarbe. Oft für Headlines, Navigation und wichtige UI-Elemente.', 'wp-starter'),
                ),

                // Secondary Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_secondary_color',
                    __('Sekundärfarbe', 'wp-starter'),
                    'token_secondary_color',
                    '#3B82F6',
                    false,
                    __('Eine ergänzende Farbe für sekundäre Elemente und Variationen.', 'wp-starter'),
                ),

                // Gray Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_gray_color',
                    __('Grauton', 'wp-starter'),
                    'token_gray_color',
                    '#6B7280',
                    false,
                    __('Basis-Grauton für Text, Rahmen und neutrale Elemente.', 'wp-starter'),
                ),

                // === Status Colors ===
                [
                    'key' => 'field_tokens_status_heading',
                    'label' => '',
                    'name' => '',
                    'type' => 'message',
                    'message' => '<h3 style="margin: 20px 0 5px 0; padding: 0; font-size: 14px;">' . esc_html__('Statusfarben', 'wp-starter') . '</h3><p style="margin: 0; color: #666; font-size: 13px;">' . esc_html__('Farben für Feedback und Statusmeldungen. Light/Dark-Varianten werden automatisch generiert.', 'wp-starter') . '</p>',
                    'new_lines' => '',
                    'esc_html' => 0,
                ],

                // Success Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_success_color',
                    __('Erfolg (Success)', 'wp-starter'),
                    'token_success_color',
                    '#22C55E',
                    false,
                    __('Farbe für Erfolgsmeldungen und positive Aktionen.', 'wp-starter'),
                ),

                // Warning Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_warning_color',
                    __('Warnung (Warning)', 'wp-starter'),
                    'token_warning_color',
                    '#F59E0B',
                    false,
                    __('Farbe für Warnungen und Hinweise.', 'wp-starter'),
                ),

                // Error Color
                FieldDefinitions::colorPickerField(
                    'field_tokens_error_color',
                    __('Fehler (Error)', 'wp-starter'),
                    'token_error_color',
                    '#EF4444',
                    false,
                    __('Farbe für Fehlermeldungen und kritische Aktionen.', 'wp-starter'),
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-tokens',
                    ],
                ],
            ],
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
        ]);
    }

    /**
     * Design Tokens page in child mode: the child theme supplies the tokens,
     * so the page only says where they come from and how to change them.
     * Upload, restore and the colour pickers are left out (read-only).
     */
    private static function registerChildThemeTokensNotice(): void
    {
        acf_add_local_field_group([
            'key' => 'group_options_design_tokens',
            'title' => __('Design Tokens', 'wp-starter'),
            'fields' => [
                FieldDefinitions::infoBoxField(
                    'field_tokens_child_theme_info',
                    '<strong>' . esc_html__('Tokens aus dem Child-Theme', 'wp-starter') . '</strong><br>' .
                    esc_html__('Farben und Schriften kommen aus dem aktiven Child-Theme, deshalb lassen sie sich hier nicht bearbeiten. Einen neuen Look stellst du auf der Design-System-Seite zusammen und spielst ihn als neues Child-Theme ein.', 'wp-starter') .
                    '<br><a href="' . esc_url( (string) apply_filters(ThemeContext::prefix() . '_token_generator_url', home_url('/design-system/'))) . '">' .
                    esc_html__('Zur Design-System-Seite', 'wp-starter') . '</a>',
                    'warning',
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => 'theme-options-tokens',
                    ],
                ],
            ],
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
        ]);
    }

    /**
     * Returns an error notice HTML string when DesignTokenServiceProvider is unavailable,
     * or null when it is loaded and safe to use.
     */
    private static function designTokenGuard(): ?string
    {
        if (!class_exists(\WordpressStarter\Providers\DesignTokenServiceProvider::class)) {
            return '<p class="notice notice-error">' . esc_html__('DesignTokenServiceProvider nicht geladen.', 'wp-starter') . '</p>';
        }

        return null;
    }

    /**
     * Generate download buttons HTML for token files
     */
    private static function getTokenDownloadButtons(): string
    {
        // Check if service provider class exists
        $guard = self::designTokenGuard();
        if ($guard !== null) {
            return $guard;
        }

        $downloadUrls = [
            'primitives' => \WordpressStarter\Providers\DesignTokenServiceProvider::getDownloadUrl('primitives'),
            'light' => \WordpressStarter\Providers\DesignTokenServiceProvider::getDownloadUrl('light'),
            'dark' => \WordpressStarter\Providers\DesignTokenServiceProvider::getDownloadUrl('dark'),
        ];

        return sprintf(
            '<div class="token-download-buttons" style="display: flex; gap: 10px; flex-wrap: wrap;">' .
            '<a href="%s" class="button">%s</a>' .
            '<a href="%s" class="button">%s</a>' .
            '<a href="%s" class="button">%s</a>' .
            '</div>' .
            '<p class="description" style="margin-top: 10px;">%s</p>',
            esc_url($downloadUrls['primitives']),
            esc_html__('primitives.tokens.json', 'wp-starter'),
            esc_url($downloadUrls['light']),
            esc_html__('light.tokens.json', 'wp-starter'),
            esc_url($downloadUrls['dark']),
            esc_html__('dark.tokens.json', 'wp-starter'),
            esc_html__('Lade die Dateien herunter, bearbeite sie in einem Texteditor und lade sie unten wieder hoch.', 'wp-starter'),
        );
    }

    /**
     * Generate upload form HTML for token files
     */
    private static function getTokenUploadForm(): string
    {
        $guard = self::designTokenGuard();
        if ($guard !== null) {
            return $guard;
        }

        $nonce = \WordpressStarter\Providers\DesignTokenServiceProvider::getUploadNonce();

        return sprintf(
            '<form method="post" enctype="multipart/form-data" style="background: #f9f9f9; padding: 15px; border-radius: 4px;">' .
            '%s' .
            '<input type="hidden" name="' . esc_attr(ThemeContext::kebabPrefix() . '-upload-tokens') . '" value="1">' .
            '<div style="display: grid; gap: 15px; max-width: 500px;">' .
            '<div>' .
            '<label style="display: block; margin-bottom: 5px; font-weight: 500;">%s</label>' .
            '<input type="file" name="token_primitives" accept=".json,application/json">' .
            '</div>' .
            '<div>' .
            '<label style="display: block; margin-bottom: 5px; font-weight: 500;">%s</label>' .
            '<input type="file" name="token_light" accept=".json,application/json">' .
            '</div>' .
            '<div>' .
            '<label style="display: block; margin-bottom: 5px; font-weight: 500;">%s</label>' .
            '<input type="file" name="token_dark" accept=".json,application/json">' .
            '</div>' .
            '</div>' .
            '<p style="margin-top: 15px;">' .
            '<button type="submit" class="button button-primary">%s</button>' .
            '</p>' .
            '<p class="description">%s</p>' .
            '</form>',
            $nonce,
            esc_html__('Primitives (Basis-Farben, Spacing, etc.)', 'wp-starter'),
            esc_html__('Light Mode (Semantische Tokens)', 'wp-starter'),
            esc_html__('Dark Mode (Semantische Tokens)', 'wp-starter'),
            esc_html__('Tokens hochladen und anwenden', 'wp-starter'),
            esc_html__('Du kannst einzelne Dateien oder alle drei gleichzeitig hochladen. Ein Backup wird automatisch erstellt.', 'wp-starter'),
        );
    }

    /**
     * Generate backup restore form HTML
     */
    private static function getBackupRestoreForm(): string
    {
        $guard = self::designTokenGuard();
        if ($guard !== null) {
            return $guard;
        }

        // This message field is admin-UI only; skip the backup directory
        // scan on frontend requests (acf/init fires on every page view).
        if (!self::isOnOptionsPage('tokens')) {
            return '';
        }

        $backupSets = \WordpressStarter\Providers\DesignTokenServiceProvider::getAvailableBackupSets();

        if (empty($backupSets)) {
            return sprintf(
                '<div style="background: #f0f0f1; padding: 15px; border-radius: 4px;">
                    <p style="margin: 0; color: #666;">%s</p>
                </div>',
                esc_html__('Keine Backups vorhanden. Backups werden automatisch erstellt, wenn Tokens geändert werden.', 'wp-starter'),
            );
        }

        $nonce = \WordpressStarter\Providers\DesignTokenServiceProvider::getRestoreNonce();

        // Build select options
        $options = '';
        foreach ($backupSets as $backup) {
            $typesLabel = implode(', ', $backup['types']);
            $label = sprintf(
                '%s (%s)',
                $backup['date'],
                $typesLabel,
            );
            $options .= sprintf(
                '<option value="%s">%s</option>',
                esc_attr($backup['timestamp']),
                esc_html($label),
            );
        }

        return sprintf(
            '<form method="post" style="background: #f9f9f9; padding: 15px; border-radius: 4px;">
                %s
                <input type="hidden" name="%s" value="1">
                <div style="display: flex; gap: 10px; align-items: end; flex-wrap: wrap;">
                    <div style="flex: 1; min-width: 250px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 500;">%s</label>
                        <select name="backup_timestamp" style="width: 100%%;">
                            %s
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="button" onclick="return confirm(\'%s\');">%s</button>
                    </div>
                </div>
                <p class="description" style="margin-top: 10px;">%s</p>
            </form>',
            $nonce,
            esc_attr(ThemeContext::kebabPrefix() . '-restore-backup'),
            esc_html__('Backup-Zeitpunkt auswählen', 'wp-starter'),
            $options,
            esc_js(__('Backup wirklich wiederherstellen? Die aktuellen Token-Dateien werden überschrieben.', 'wp-starter')),
            esc_html__('Wiederherstellen', 'wp-starter'),
            esc_html__('Stellt alle Token-Dateien vom gewählten Zeitpunkt wieder her. Die aktuellen Dateien werden überschrieben.', 'wp-starter'),
        );
    }

    /**
     * Generate status message HTML
     */
    private static function getTokenStatusMessage(): string
    {
        $guard = self::designTokenGuard();
        if ($guard !== null) {
            return $guard;
        }

        if (!self::isOnOptionsPage('tokens')) {
            return '';
        }

        $lastBackup = \WordpressStarter\Providers\DesignTokenServiceProvider::getLastBackupTime();
        $regenerateUrl = \WordpressStarter\Providers\DesignTokenServiceProvider::getRegenerateUrl();

        $backupStatus = $lastBackup
            ? sprintf(
                /* translators: %s: date and time */
                __('Letztes Backup: %s', 'wp-starter'),
                $lastBackup,
            )
            : __('Noch kein Backup vorhanden', 'wp-starter');

        return sprintf(
            '<div style="background: #f0f0f1; padding: 15px; border-radius: 4px;">' .
            '<p style="margin: 0 0 10px;"><strong>%s</strong></p>' .
            '<p style="margin: 0 0 15px;">%s</p>' .
            '<a href="%s" class="button">%s</a>' .
            '</div>',
            esc_html($backupStatus),
            esc_html__('Klicke auf den Button unten, um die CSS-Tokens manuell neu zu generieren.', 'wp-starter'),
            esc_url($regenerateUrl),
            esc_html__('CSS neu generieren', 'wp-starter'),
        );
    }

    /**
     * Laeuft der aktuelle Request auf einer bestimmten Options-Unterseite?
     *
     * Die Feldgruppen dieser Datei werden auf acf/init gebaut, und acf/init
     * laeuft bei JEDEM Adminaufruf. Die bisherigen Guards pruefen nur is_admin()
     * und lassen die teuren Teile damit auf jeder wp-admin-Seite laufen: eine
     * get_posts()-Abfrage fuer die Demo-Beitraege, ein Verzeichnis-Scan fuer die
     * Token-Backups und ein Styleguide-Lookup, der zusaetzlich schreiben kann.
     *
     * acf/init feuert vor current_screen, deshalb der Seitenparameter statt
     * get_current_screen(). is_admin() ist in admin-ajax.php immer wahr, auch
     * fuer unauthentifizierte Requests, deshalb zusaetzlich die Capability der
     * Ziel-Unterseiten pruefen. Nonce-Pruefung entfaellt weiterhin bewusst:
     * hier wird nichts verarbeitet, nur der Seitenparameter gelesen, um zu
     * entscheiden, ob teure Anzeigelogik ueberhaupt noetig ist.
     *
     * @param string $slug Slug ohne Praefix, z.B. 'tools'
     */
    private static function isOnOptionsPage(string $slug): bool
    {
        if (!is_admin()) {
            return false;
        }

        if (!current_user_can('manage_options')) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        // Beim Speichern einer Options-Seite postet ACF zurueck auf dieselbe URL,
        // der Parameter steht dann ebenfalls im Request.
        if ($page === '') {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $page = isset($_POST['_acf_screen']) ? sanitize_key(wp_unslash($_POST['_acf_screen'])) : '';
        }

        return $page === 'theme-options-' . $slug;
    }
}
