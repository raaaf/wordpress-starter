<?php

declare(strict_types=1);

namespace WordpressStarter\Acf;

final class PageSettings
{
    public static function register(): void
    {
        if (!function_exists('acf_add_local_field_group')) {
            return;
        }

        $landingPageCondition = [
            'conditional_logic' => [
                [
                    ['field' => 'field_page_is_landing_page', 'operator' => '==', 'value' => '1'],
                ],
            ],
        ];

        acf_add_local_field_group([
            'key' => 'group_page_settings',
            'title' => __('Seiteneinstellungen', 'wp-starter'),
            'fields' => [
                FieldDefinitions::trueFalseField(
                    'field_page_is_landing_page',
                    __('Als Landingpage anzeigen', 'wp-starter'),
                    'page_is_landing_page',
                    false,
                    __('Blendet Navigation, Brotkrumen, Fußnavigation und Social-Links aus. Logo, Kontakt und rechtliche Links bleiben standardmäßig sichtbar.', 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_page_hide_global_notice',
                        __('Seitenweiten Hinweis ausblenden', 'wp-starter'),
                        'page_hide_global_notice',
                    ),
                    $landingPageCondition,
                ),
                FieldDefinitions::trueFalseField(
                    'field_page_noindex',
                    __('Nicht indexieren (noindex)', 'wp-starter'),
                    'page_noindex',
                    false,
                    __('Setzt robots noindex und nimmt die Seite aus der Sitemap. Für Kampagnenseiten.', 'wp-starter'),
                ),
                array_merge(
                    FieldDefinitions::trueFalseField(
                        'field_page_reduced_footer',
                        __('Reduzierten Footer anzeigen', 'wp-starter'),
                        'page_reduced_footer',
                    ),
                    $landingPageCondition,
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'page',
                    ],
                ],
            ],
            'position' => 'side',
            'menu_order' => 5,
        ]);

        acf_add_local_field_group([
            'key' => 'group_page_legal',
            'title' => __('Pflichthinweis', 'wp-starter'),
            'fields' => [
                FieldDefinitions::wysiwygField(
                    'field_page_legal_notice',
                    __('Pflichthinweis dieser Seite', 'wp-starter'),
                    'page_legal_notice',
                    false,
                    null,
                    __('Ersetzt den globalen Hinweis (Theme-Einstellungen, Footer). Fußnoten als nummerierte Liste mit hochgestellter Ziffer. Leer lassen, um den globalen Hinweis zu zeigen.', 'wp-starter'),
                ),
            ],
            'location' => [
                [
                    [
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'page',
                    ],
                ],
            ],
            'position' => 'normal',
            'menu_order' => 6,
        ]);
    }

    /**
     * The legal notice shown above the footer: the page's own field wins, the
     * global option is the fallback. Empty string when neither is set.
     */
    public static function legalNotice(): string
    {
        $own = function_exists('is_page') && is_page() && function_exists('get_field')
            ? get_field('page_legal_notice')
            : '';
        if (is_string($own) && trim(wp_strip_all_tags($own)) !== '') {
            return $own;
        }

        $global = Fields::option('legal_notice', '');

        return is_string($global) ? $global : '';
    }

    public static function shouldHideGlobalNotice(): bool
    {
        return self::isLandingPage() && (bool) get_field('page_hide_global_notice');
    }

    public static function shouldReduceFooter(): bool
    {
        return self::isLandingPage() && (bool) get_field('page_reduced_footer');
    }

    public static function isLandingPage(): bool
    {
        return function_exists('is_page') && is_page() && function_exists('get_field') && (bool) get_field('page_is_landing_page');
    }
}
