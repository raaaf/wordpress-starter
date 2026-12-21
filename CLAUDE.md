# CLAUDE.md

Guidance for Claude Code when working with this WordPress starter theme.

## Produkt

My own WordPress theme framework as the basis for every client project. No page builder, no Gutenberg: Classic Editor, ACF Flexible Content and a service-provider stack. Client themes are forked from this starter (see README.MD, "Create a new client project").

## Quick Reference

- **Namespace:** `WordpressStarter\`
- **Text Domain:** `wp-starter`
- **PHP:** 8.3+ with strict types; `composer test` needs PHP 8.4.1+ (dev requirement via phpunit ^13)
- **Dev Server:** `npm run dev` (localhost:5180)
- **Editor:** Classic Editor + ACF Flexible Content (Gutenberg disabled)
- **Symfony pin:** symfony/translation, clock and finder are pinned to ^7.4 because symfony 8 needs PHP >= 8.4.1 and production runs 8.3; lift the pin when the server moves to 8.4.
- Alpine.js is bundled, not loaded from a CDN. ACF Extended is used in its FREE version.

## Essential Commands

```bash
composer install    # PHP dependencies
npm install          # JS dependencies
npm run dev        # Development with HMR
npm run build      # Production build
npm run lint       # JS/TS linting
npm run icons      # Sync resources/icons/ from config/icons.json
npm test            # Vitest (JS unit tests)
npx vitest run <file>  # Vitest, nur eine Datei
npx vitest run -t <name>  # Vitest, nur Tests, deren Name matcht
npm run test:watch  # Vitest in watch mode
npm run test:coverage # Vitest with coverage report
npm run test:e2e   # Playwright E2E tests
npm run test:a11y  # Accessibility tests
npm run test:styleguide  # Styleguide-Seite (braucht WP_USER + WP_PASSWORD, siehe tests/CLAUDE.md)
composer lint      # PHP linting (phpcs + phpstan)
composer test      # PHPUnit tests
composer test -- --filter <name>  # PHPUnit, only tests matching the name
```

Während der Arbeit nur betroffene Tests laufen lassen; die volle Suite läuft nur über `/ship`.

Der Vite-Dev-Server bindet standardmäßig nur an `localhost`. `VITE_HOST=true` bindet
zusätzlich an alle Interfaces (z. B. zum Testen von einem anderen Gerät im LAN).

## Wegweiser

Path-bound rules live in nested `CLAUDE.md` files next to the code (loaded when a file in that directory is read):

- `src/Acf/CLAUDE.md`: Flexible Content layouts, field tabs, nested modules in tabs, field definitions, theme options, adding a layout
- `templates/flexible/CLAUDE.md`: jump menu
- `src/Providers/CLAUDE.md`: Blade directives and escaping, logging, ACF textarea sanitizing, accepted kses `<form action>` risk (Audit Context)
- `src/PostTypes/CLAUDE.md`: custom post types
- `resources/js/CLAUDE.md`: Design System page token playground
- `resources/css/CLAUDE.md`: design tokens (`npm run tokens`)
- `docs/MCP-CONTRACT.md`: filter `wp_starter_mcp_contract` (version 1) for the Claude MCP plugin, writable layout allowlist
- Filter `wp_starter_theme_generator_url` (string, default empty): URL of a child theme generator; the "Dein Look" playground panel on the design system page links to it only when a plugin answers (`TemplateRenderTest`)
- `docs/CHILD-THEMES.md`: child contract v1 (settings.json the parent reads), what the parent does in child mode
- `DESIGN.md`: origin of the token values, the command chain, the mapping table
- `README.MD`, `docs/`: architecture, deployment, security, SEO, token system
- `docs/`: ARCHITECTURE, CHILD-THEMES, COMPONENT-DEVELOPMENT, DEPLOYMENT, DESIGN-TOKEN-GAPS, DESIGN-TOKENS, MCP-CONTRACT, SECURITY, SEO
- `src/CLAUDE.md`: AJAX rate limiting (`RateLimiter`)
- `tests/CLAUDE.md`: E2E gegen die Styleguide-Seite

## Plugin Management

Plugins are managed via **Composer** using [wpackagist.org](https://wpackagist.org).

**Install configured plugins:**

```bash
composer install
```

**Add a new plugin:**

```bash
composer require wpackagist-plugin/plugin-slug
```

**Note:** ACF PRO is a premium plugin and must be installed manually.

## Git Commit Conventions

Conventional Commits. A push to `master` releases through Semantic Release (rules in `.releaserc.json`): CI runs the tests, writes the version into `package.json` and `style.css`, updates `CHANGELOG.md` and creates the GitHub release. `feat` bumps the minor; `fix`, `perf`, `refactor` and `style` bump the patch; `docs`, `chore`, `ci` and `test` release nothing; `!` or a `BREAKING CHANGE:` footer bumps the major.

After the release, manual and mandatory: sign the zip with the offline key and upload the `.sig` asset; sites refuse the update without it.

```sh
gh release download v<version> -p '<zip>' -p '<zip>.sha256'
shasum -a 256 -c <zip>.sha256
php scripts/release-signing.php sign <zip> ~/.config/wp-starter/release.key
gh release upload v<version> <zip>.sig
```

### Theme Updates

Users receive updates via WordPress Dashboard → Updates (powered by `ThemeUpdateProvider`).

## Important Notes

- Service providers are listed in `Application::registerProviders()` (`PluginServiceProvider` and `DesignTokenServiceProvider` only in wp-admin)
- ACF fields defined in PHP, not JSON (version control)
- Field labels/instructions in German
- Never edit `dist/` directly - always through Vite
- Clear `compiled/` if Blade cache issues
- SVG uploads sanitized via `enshrined/svg-sanitize`
- AJAX handlers protected by rate limiting
- Links to video files (.mp4, .webm, .m4v, .mov) open in the `<dialog>` from `templates/partials/video-dialog.blade.php` (`resources/js/video-lightbox.ts`, tests next to it); without JS they open the file. Components that render the sr-only new-tab hint mark it `data-new-tab-hint` (and `data-new-tab-hint-label` on the anchor when the hint sits in the aria-label) so the script can strip it.
- Page settings (`src/Acf/PageSettings.php`): `page_noindex` (robots noindex plus Yoast sitemap exclusion, `SeoServiceProvider`) and `page_legal_notice` (replaces the global `legal_notice` option via `PageSettings::legalNotice()`, rendered above the footer in `footer-menu.blade.php`)
- `one_column`: the text field is optional (heading-only sections); the template renders no empty prose wrapper (`OneColumnContentOptionalTest`)
