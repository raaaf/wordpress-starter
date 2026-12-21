# WordPress Starter Theme

My own WordPress theme framework as the basis for every client project. No page builder, no Gutenberg: Classic Editor, ACF Flexible Content and a clean service-provider stack instead.

## Stack

| Technology                    | Version        | Purpose                         |
| ----------------------------- | -------------- | ------------------------------- |
| PHP                           | 8.3+           | Strict types, modern features   |
| Laravel Blade                 | Illuminate v13 | Templating                      |
| TailwindCSS                   | v4.1           | Utility CSS, design tokens      |
| Alpine.js                     | v3.15          | Interactive components, bundled |
| Vite                          | 8              | Build tool with HMR             |
| ACF Pro + ACF Extended (FREE) | -              | Flexible Content page builder   |
| TypeScript                    | -              | Type-safe JS                    |

Gutenberg is disabled. Content model: Classic Editor + ACF Flexible Content.

## Requirements

- PHP 8.3+ (runtime), PHP 8.4+ for the test toolchain (PHPUnit)
- Composer
- Node.js 20.19+ / 22.12+
- WordPress 6.8+
- ACF Pro (install manually, premium plugin)
- Local by Flywheel (PHP 8.3)

## Create a new client project

```bash
git clone https://github.com/raaaf/wordpress-starter.git theme-name
cd theme-name
php bin/setup.php
```

The setup wizard:

1. Sets theme name, author, text domain (source strings are German; `languages/` ships an en_US translation as `.po`, `.mo` and `.l10n.php`)
2. Replaces the `WordpressStarter\` namespace across all files
3. Lets you select plugins (managed via Composer)
4. Configures initial pages and permalinks
5. Runs `composer install`, `npm install`, `npm run build`
6. Creates `.env` from `.env.example`

Then activate the theme in WordPress and run:

```bash
npm run dev
```

## Directory structure

```
├── acf-json/              # ACF JSON save/load point, created at runtime (fields are defined in PHP)
├── bin/
│   └── setup.php          # Setup wizard for new projects
├── compiled/              # Blade cache (gitignored)
├── config/
│   ├── app.php            # Theme configuration
│   └── functions.php      # Bootstrap
├── dist/                  # Compiled assets (gitignored)
├── docs/                  # Extended documentation
├── resources/
│   ├── css/
│   │   ├── app.css        # Main stylesheet
│   │   ├── tokens.css     # Design tokens (generated from config/design-tokens)
│   │   └── editor-style.css
│   ├── js/
│   │   └── app.ts         # TypeScript entry point
│   └── fonts/
├── src/
│   ├── Acf/
│   │   ├── AcfExtended.php      # ACF Extended configuration
│   │   ├── FieldDefinitions.php # Central field definitions
│   │   ├── Fields.php           # Field helpers
│   │   ├── FlexibleContent.php  # 39 Flexible Content layouts
│   │   ├── Options.php          # Theme options pages
│   │   └── PageSettings.php     # Per-page settings (landing page mode)
│   ├── MemberArea/              # Member area (optional)
│   ├── PostTypes/               # Custom post types
│   ├── Providers/               # Service providers
│   ├── Taxonomies/              # Custom taxonomies
│   ├── Application.php
│   ├── Config.php
│   ├── EditorConfig.php
│   ├── RateLimiter.php
│   ├── Security.php
│   ├── ThemeContext.php         # Multisite isolation
│   └── Vite.php
└── templates/
    ├── components/        # Blade components (<x-button>, <x-section> etc.)
    ├── flexible/          # Flexible Content templates (39 layouts)
    ├── layouts/           # Base layouts
    └── partials/          # Reusable partials
```

## Development

```bash
composer install     # PHP dependencies
npm install           # JS dependencies
npm run dev          # Vite dev server with HMR (localhost:5180)
npm run build        # Production build
npm run tokens       # Generate resources/css/tokens.css from config/design-tokens
npm run tokens:watch # Watch config/design-tokens and regenerate tokens.css
npm run lint         # ESLint
composer lint        # PHPCS + PHPStan
composer test        # PHPUnit
npm test              # Vitest (JS unit tests)
npm run test:watch    # Vitest in watch mode
npm run test:coverage # Vitest with coverage report
npm run test:e2e     # Playwright E2E tests
npm run test:a11y    # Accessibility tests
npm run test:styleguide # Styleguide page E2E test
npm run icons         # Sync resources/icons/ from config/icons.json
npm run package       # Package the theme as a .zip (requires `composer install --no-dev --no-scripts` first)
```

The Vite dev server binds to `localhost` by default. Set `VITE_HOST=true` to opt in to listening on all interfaces (e.g. testing from another device on the LAN).

## Service providers

The providers are listed in `Application::registerProviders()`; `PluginServiceProvider` and `DesignTokenServiceProvider` are only added in wp-admin.

| Provider                            | Responsibility                                                                 |
| ----------------------------------- | ------------------------------------------------------------------------------ |
| `ThemeServiceProvider`              | Theme support, theme version, template routing, fallback page without ACF      |
| `BladeServiceProvider`              | Blade engine, cache directory                                                  |
| `AcfServiceProvider`                | ACF fields, Blade directives, REST API                                         |
| `MenuServiceProvider`               | Register nav menus                                                             |
| `SecurityServiceProvider`           | CSP headers, nonces, HSTS                                                      |
| `ImageServiceProvider`              | Custom image sizes                                                             |
| `PostTypeServiceProvider`           | CPTs and taxonomies                                                            |
| `MemberAreaServiceProvider`         | Member area (login, downloads, SFTP sync)                                      |
| `PluginServiceProvider`             | Plugin recommendations, setup wizard, content scaffolding                      |
| `PluginConfiguratorServiceProvider` | Auto-configuration of plugins on activation                                    |
| `WelcomeServiceProvider`            | Welcome notice, styleguide page, ACF options prefill                           |
| `SeoServiceProvider`                | JSON-LD, OG tags, canonical URLs, robots meta                                  |
| `DesignTokenServiceProvider`        | Token file upload/download/validation, CSS regeneration                        |
| `DesignTokenRestProvider`           | Public read-only REST route with the three token files for the MCP contract    |
| `ChildThemeServiceProvider`         | Applies a generated child theme: tokens, fonts, editor tokens, logo import     |
| `Mcp\ContractProvider`              | Answers `wp_starter_mcp_contract`: page structure for the Claude MCP plugin    |
| `CronServiceProvider`               | Transient and revision cleanup                                                 |
| `LogServiceProvider`                | Structured logging to debug.log                                                |
| `ThemeUpdateProvider`               | GitHub-based theme updates, checksum and offline signature required            |
| `AssetOptimizationServiceProvider`  | Defers non-critical scripts, preloads fonts/styles, inlines above-the-fold CSS |
| `BrandingServiceProvider`           | Favicon, login logo, syncs ACF branding with WP core custom_logo/site_icon     |
| `EditorIntegrationServiceProvider`  | Disables Gutenberg and unused editor features, removes Global Styles output    |
| `EditorStylesServiceProvider`       | Editor stylesheet, style-select toolbar, custom formats, icon picker           |
| `IconShortcodeServiceProvider`      | Renders inline SVG icons via `[icon name="..."]` shortcode                     |
| `LlmsTxtProvider`                   | Serves `/llms.txt` and `/llms-full.txt` for AI crawlers                        |
| `MediaServiceProvider`              | SVG upload permissions, sanitization, dimension resolution                     |

## Blade directives

```blade
@field('name')          {{-- escaped --}}
@fieldRaw('name')       {{-- wp_kses_post --}}
@option('name')         {{-- theme option, escaped --}}
@optionRaw('name')      {{-- theme option, HTML --}}

@hasfield('name') ... @endhasfield
@repeater('name') ... @endrepeater
@flexible('content') ... @endflexible
@layout('hero') ... @endlayout
```

## Landing pages

In a page's **Seiteneinstellungen**, enable **Als Landingpage anzeigen** to hide navigation, breadcrumbs and social links. Two optional switches are available while landing mode is enabled:

- **Seitenweiten Hinweis ausblenden** hides the global footer notice on this page.
- **Reduzierten Footer anzeigen** keeps only copyright and the configured legal links in the footer.

Both switches default to off and work independently. Disabling landing mode restores the normal page behavior even if these settings were previously enabled. Legal links still follow the global footer configuration.

## Flexible Content layouts

39 layouts in `src/Acf/FlexibleContent.php`, templates in `templates/flexible/`.

Grouped by function; the editor modal uses the ACF categories from `FlexibleContent::getCategories()`.

**Structure:** one-column, one-column-image, two-columns, two-columns-images, three-columns, three-columns-images, four-columns, four-columns-images, one-third-two-thirds, two-thirds-one-third

**Content:** hero, accordion, jump-menu, cta, button, image, video, divider, alert, quote, embed

**Interactive:** testimonials, cards, gallery, logo-slider, tabs, stats, timeline, team, before-after, pricing-table, events

**Forms:** contact-form, map, newsletter

**Posts:** posts, table

**Internal area:** member-downloads, download-list

### Add a new layout

1. Method in `src/Acf/FlexibleContent.php`:

```php
private static function myLayout(): array
{
    return [
        'key'                    => 'layout_my',
        'name'                   => 'my',
        'label'                  => 'Mein Layout',
        'display'                => 'block',
        'sub_fields'             => FieldDefinitions::myFields('flex_my'),
        'acfe_flexible_category' => self::getCategories()['content'],
    ];
}
```

2. Field definitions in `src/Acf/FieldDefinitions.php`
3. Template `templates/flexible/{name}.blade.php`
4. Add it to `getLayouts()`

## Design tokens

Token values come from the design system (`raaaf/rafael-design-system`), not from Figma (frozen); `config/design-tokens/*.tokens.json` is generated into `resources/css/tokens.css` via `npm run tokens`. Semantic variables:

```css
background: var(--bg-primary);
color: var(--text-primary);
border-color: var(--border-default);
```

Dark mode via `<html data-theme="dark">` or automatically through `prefers-color-scheme`.

With the colour scheme option on "follow system", the header shows an icon switcher for light, dark and system (option "Show colour scheme switcher"). The page template **Design System** (`page-design-system.blade.php`) renders the token and component reference publicly; the **Styleguide** template adds the module gallery and stays visible to editors only.

## Custom post types

```php
namespace WordpressStarter\PostTypes;

class Service extends AbstractPostType
{
    protected static string $postType = 'service';
    protected static string $singular = 'Leistung';
    protected static string $plural   = 'Leistungen';
    protected static string $genus    = 'f'; // 'm', 'f' or 'n': Neuer/Neue/Neues in labels
    protected static string $menuName = '';  // optional sidebar label, defaults to $plural
    protected static string $menuIcon = 'dashicons-admin-generic';

    public static function registerFields(): void {}
}
```

Add the class to `PostTypeServiceProvider::$postTypes`; its `boot()` calls `register()`.

## Member area

Optional. Features: ACF-driven download management, SFTP sync, password encryption, session-based login without a WordPress user account.

Configuration in `src/Acf/Options.php` (ACF options: `member_area_active`, SFTP credentials).

## Multisite

The theme is multisite-safe. `ThemeContext` isolates all option keys and setup hooks per site. Multiple subsites can run the theme at the same time without interfering with each other.

## Plugins

Plugins are managed via Composer:

```bash
composer require wpackagist-plugin/contact-form-7
```

ACF Pro must be installed manually (premium).

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): Service provider pattern, bootstrap flow
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): Production deployment
- [docs/SECURITY.md](docs/SECURITY.md): CSP, security practices
- [docs/SEO.md](docs/SEO.md): Schema.org, structured data
- [docs/DESIGN-TOKENS.md](docs/DESIGN-TOKENS.md): Token system
- [docs/DESIGN-TOKEN-GAPS.md](docs/DESIGN-TOKEN-GAPS.md): Known token coverage gaps
- [docs/COMPONENT-DEVELOPMENT.md](docs/COMPONENT-DEVELOPMENT.md): Adding new Blade components

## Author

Rafael Alex, Designer & Developer from Fürth, Germany.
Websites, apps and AI tools, built by one person.
[rafaelalex.de](https://rafaelalex.de) · [@raaaf](https://github.com/raaaf)
