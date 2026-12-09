# Security

This document describes the security measures implemented in the WordPress Starter Theme.

## Content Security Policy (CSP)

The theme sends a deliberately small CSP. The full header value is exactly:

```
frame-ancestors 'self'; base-uri 'self'; object-src 'none'
```

Built in `Security::getCSPHeader()` in `src/Security.php`, pinned by `SecurityTest::testGetCSPHeaderIsExactlyTheThreeNonBreakingDirectives`.

- `frame-ancestors 'self'`: no foreign site can frame the pages (clickjacking).
- `base-uri 'self'`: an injected `<base>` tag cannot rebase relative URLs.
- `object-src 'none'`: no plugins or `<object>`/`<embed>` content.

Nothing in the CSP restricts scripts, styles, images, fonts, connections, frames or form targets. A stricter policy (`script-src`, `frame-src`, `form-action` with a provider list) broke plugins, embeds and newsletter forms too often, so it was dropped. The protection against injected content comes from other layers: kses on save (`AcfServiceProvider::sanitizeWysiwyg` for WYSIWYG fields, with `allowFormControlTags` withholding the form-control tags in save contexts), so a user without `unfiltered_html` cannot store form controls; users with `unfiltered_html` are exempt from this save-time strip, SVG sanitizing (below) and the hardening headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`).

The CSP is only sent for frontend requests and only when `config('security.enable_csp')` is true.

### Embeds and Newsletter

`Security::isAllowedEmbedHost()` still decides which iframes the embed and map layouts render (`HARDCODED_FRAME_SRC_HOSTS` plus the admin option `embed_allowed_hosts`). The newsletter layout and its ACF validator (`validateNewsletterActionUrl`) accept any `https://` form action.

### Nonce

`Security::getNonce()` creates a per-request nonce, exposed as `$GLOBALS['csp_nonce']`. The global is set only when `config('security.enable_csp')` is true. Under the same condition `Security::init()` adds the nonce to registered, inline and printed scripts (with `ENABLE_CSP=false` no script gets a nonce attribute). It can be used in templates:

```blade
<script nonce="{{ $GLOBALS['csp_nonce'] }}">
    // Your code here
</script>
```

The CSP no longer references it, so it has no security effect today.

### Customizing CSP

Edit `Security::getCSPHeader()` in `src/Security.php`. Keep every addition non-breaking: a new restricting directive needs a check against all active plugins and embeds first.

## SVG Sanitization

SVG uploads are sanitized using the `enshrined/svg-sanitize` library.

### What's Removed

- `<script>` tags
- Event handlers (`onclick`, `onload`, etc.)
- `javascript:` URLs
- External entity references
- Foreign objects
- External references (optional)

### Upload Restrictions

- Only administrators (`manage_options`) can upload SVGs
- The `svg` mime type is only registered for administrators; server-initiated imports without a logged-in user (WP-CLI, cron) skip the capability check but are still sanitized
- An upload counts as SVG by its file extension (`.svg`, case-insensitive), never by the client-supplied type, which an uploader controls
- `.svgz` is not allowed: it is not in `upload_mimes`, and gzipped SVGs cannot be sanitized
- Sanitization runs on regular uploads and sideloads (`wp_handle_upload_prefilter`, `wp_handle_sideload_prefilter`) before the file is saved; a file that cannot be read, sanitized or written back is rejected (fails closed)
- SVGs that declare custom DTD entities (older Illustrator exports, `xmlns="&ns_svg;"`) are rejected, because the sanitizer strips the DOCTYPE before parsing; the error asks for a re-export without DOCTYPE

### Implementation

```php
// In MediaServiceProvider.php
private function sanitizeSvg(string $content): string|false
{
    $sanitizer = new \enshrined\svgSanitize\Sanitizer();
    $sanitizer->removeRemoteReferences(true);
    $sanitizer->removeXMLTag(false); // Keep the XML declaration
    // false propagates to the upload prefilter, which rejects the file
    return $sanitizer->sanitize($content);
}
```

## AJAX Rate Limiting

AJAX handlers are protected against abuse with transient-based rate limiting.

### Usage

```php
// In your AJAX handler
\WordpressStarter\RateLimiter::enforce('my_action', 10, 60);
// Allows 10 requests per 60 seconds
```

### How It Works

1. Tracks requests per user (by ID) or IP (hashed for privacy)
2. Uses WordPress transients for storage
3. Automatically expires old rate limit windows
4. Returns 429 Too Many Requests when exceeded

### Default Limits

| Endpoint            | Limit  | Window |
| ------------------- | ------ | ------ |
| Plugin install      | 20/min | 60s    |
| Bulk plugin install | 5/min  | 60s    |

## Input Validation

### ACF Field Sanitization

ACF fields are sanitized on save (`acf/update_value`) and validated before save (`acf/validate_value`):

```php
// In AcfServiceProvider.php
add_filter('acf/update_value/type=text', function ($value) {
    return sanitize_text_field($value);
}, 10, 1);

add_filter('acf/update_value/type=textarea', [self::class, 'sanitizeTextarea'], 10, 3);
add_filter('acf/update_value/type=wysiwyg', [self::class, 'sanitizeWysiwyg'], 10, 3);

add_filter('acf/validate_value/type=url', [self::class, 'validateUrl'], 10, 2);
add_filter('acf/validate_value/type=email', [self::class, 'validateEmail'], 10, 2);
```

### Sanitization Functions Used

| Field Type     | Function                                                                                                                                                               |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Text           | `sanitize_text_field()`                                                                                                                                                |
| Textarea       | `sanitize_textarea_field()`; table cells (`*_cell_content`) use `wp_kses_post()` minus form controls (form, input, select, option, optgroup, textarea, button) instead |
| HTML (WYSIWYG) | `wp_kses_post()` via `sanitizeWysiwyg`, only for users without `unfiltered_html` (their value is stored unchanged)                                                     |

### Validators

These fields are validated, not sanitized: an invalid value blocks the save with an error message and nothing is rewritten or blanked.

| Field Type            | Hook                                                                                                                                     |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| URL                   | `acf/validate_value/type=url` (`validateUrl`)                                                                                            |
| Email                 | `acf/validate_value/type=email` (`validateEmail`)                                                                                        |
| Newsletter URL        | `acf/validate_value/key=field_flex_newsletter_action_url` (`validateNewsletterActionUrl`, empty or an `https://` URL)                    |
| Newsletter field name | `acf/validate_value/key=field_flex_newsletter_email_field` (`validateNewsletterEmailField`, empty or only characters the template keeps) |
| Contact form ID       | `acf/validate_value/key=field_flex_contact_form_form_id` (`validateContactFormId`, digits or hash)                                       |
| Date picker           | `acf/validate_value/type=date_picker` (`validateDatePicker`, empty or a real date stored as Ymd)                                         |
| Time picker           | `acf/validate_value/type=time_picker` (`validateTimePicker`, empty or a real time as H:i:s or H:i)                                       |

Table row counts are checked on the whole posted tree via `acf/validate_save_post` (`validateTableRows`): the cells of each row are compared against the number of column headings, and a mismatch blocks the save.

### Member Area Shared Password

`Acf::registerPasswordHashing()` (`src/MemberArea/Acf.php`) validates the shared-password field on save via `acf/validate_value/key=field_member_shared_password`, rejecting `<`, `>`, `&` and leading/trailing whitespace before the value is hashed with `wp_hash_password()`. This keeps the hashed value consistent with what `Auth::getSharedPassword()` receives at login: without the check, users without `unfiltered_html` have their input run through `wp_kses_post_deep` on the ACF save path (encoding `&` to `&amp;` and stripping `<`/`>`) before hashing, while the login form submits the raw value, so the hash would never match.

### SFTP Passwords and Key Rotation

`MemberArea\Crypto` stores SFTP passwords as `enc:v2:<key id>:...`, encrypted with a key derived from `AUTH_KEY`/`SECURE_AUTH_KEY`. Older `enc:v1` values stay readable and are re-encrypted on the next admin request. To rotate the salts without losing the stored passwords, put the old values into `WP_STARTER_PREVIOUS_AUTH_KEYS` in `wp-config.php` (or add them via the `wp_starter_crypto_secrets` filter) before changing `AUTH_KEY`; the theme re-encrypts every password to the new key and records the key id in the option `sftp_passwords_key_id`. Remove the constant once that has happened. A password that no key can decrypt stays unreadable, the folder sync reports it instead of failing silently.

### Folder Sync Lock and Errors

`FolderSync::run()` takes an option lock (`add_option`, stale after 15 minutes) so the cron run and a manual sync never overlap; only the owner of the lock releases it. A manual sync while another one runs answers with HTTP 409, a cron run retries five minutes later. Connection and listing errors are collected per run (option `sftp_sync_errors`) and shown as an admin notice on the downloads screen; a failed listing no longer looks like an empty folder and therefore never deletes downloads.

### Seitenpasswort und Mitgliederbereich

Ein WordPress-Seitenpasswort auf einer Mitgliederbereich-Seite ist nur eine
Anzeigesperre für diese eine Seite. Die Download-Endpunkte prüfen dagegen
gegen den Mitgliederbereich-Login (`Auth`/`Access`), nicht gegen das
Seitenpasswort. Empfohlenes Setup ist ausschließlich der Mitgliederbereich-Login,
ohne zusätzliches Seitenpasswort (Entscheidung 2026-09-05).

## Nonce Verification

All state-changing actions verify WordPress nonces:

```php
public function ajaxHandler(): void
{
    check_ajax_referer('my_action_nonce', 'nonce');
    // ... handle request
}
```

### Blade Form Example

```blade
<form method="post">
    @php wp_nonce_field('my_action', 'my_nonce'); @endphp
    <!-- form fields -->
</form>
```

## Capability Checks

Actions are restricted to appropriate user roles:

```php
if (!current_user_can('manage_options')) {
    wp_die(__('No permission.', 'wp-starter'));
}
```

### Capability Usage

| Action         | Required Capability |
| -------------- | ------------------- |
| Theme options  | `manage_options`    |
| Plugin install | `install_plugins`   |
| SVG upload     | `manage_options`    |
| Content edit   | `edit_posts`        |

Exception: the `member_download` post type stores SFTP credentials, so it sets
`AbstractPostType::$requiredCapability = 'manage_options'`. Every capability of that
post type (edit, delete, publish, read) then maps to `manage_options` instead of
`edit_posts`. Set the same property on any new post type that stores sensitive data.

## REST API Security

### Endpoint Protection

```php
register_rest_route('theme/v1', '/options', [
    'permission_callback' => function () {
        return current_user_can('manage_options');
    },
]);
```

The one public route is `DesignTokenRestProvider` (`GET /wp-json/{prefix}/v1/design-tokens/{primitives|light|dark}`,
`permission_callback` `__return_true`, marked `INTENTIONAL`). It serves exactly those three token files, the
theme's published design values, advertised by the MCP contract (`src/Mcp/ContractProvider.php`); the file name is an
allowlist, never a path. Hosts may keep `config/` blocked for the web, the route does not need it.

### Child theme files

A generated child theme is data, not code: its `functions.php` stays empty and the parent reads its
`settings.json` (`Support\ChildThemeSettings`, see [CHILD-THEMES.md](CHILD-THEMES.md)). Every path in that
file is resolved relative to the child folder, must still lie inside it after `realpath()` (so `../` and
symlinks out of the folder are refused) and may only end in `css`, `svg`, `png` or `woff2`. Logos are copied
into the media library once per build; SVGs go through the same sanitizer as uploads (`Support\SvgSanitizer`)
and are dropped when they cannot be sanitized.

### MCP contract

The theme registers no MCP route itself. The separate Claude MCP plugin (own repo, own OAuth server and
security notes) asks for the page structure through the filter `wp_starter_mcp_contract`
(`Mcp\ContractProvider`, see [MCP-CONTRACT.md](MCP-CONTRACT.md)). The theme side limits what that plugin can
touch:

- `is_readable` only allows published, draft and pending pages. Private, password-protected, member-area,
  protected and reference pages are never handed out.
- `writable` is an explicit allowlist. `newsletter`, `contact_form`, `member_downloads` and `download_list`
  stay read-only, and a new layout stays read-only until it is added to `WRITABLE_LAYOUTS`
  (`tests/Unit/Mcp/ContractProviderTest.php` fails until that decision is made).
- `validate_sections` rejects layouts outside the allowlist and malformed table rows before anything is
  written; embeds go through the same host allowlist as the backend (`is_allowed_embed_host`).
- The plugin writes drafts only. Publishing stays a human action in wp-admin.

### Sensitive Data Filtering

```php
// Filter out sensitive fields from REST responses
$filtered = array_filter($options, function ($key) {
    return !str_starts_with($key, 'analytics_') &&
           !str_starts_with($key, 'api_') &&
           !str_starts_with($key, 'member_');
}, ARRAY_FILTER_USE_KEY);
```

## Security Headers

Additional security headers sent with responses, defined in `Security::getHardeningHeaders()` and sent on `send_headers`:

```php
'X-Content-Type-Options' => 'nosniff',
'X-Frame-Options' => 'SAMEORIGIN',
'Referrer-Policy' => 'strict-origin-when-cross-origin',
'Permissions-Policy' => 'geolocation=(), camera=(), microphone=(), payment=()',
```

They are skipped for admin and AJAX requests.

`Strict-Transport-Security` is set separately, in `SecurityServiceProvider::boot()`:

```php
// In SecurityServiceProvider.php
header('Strict-Transport-Security: max-age=63072000; includeSubDomains; preload');
```

Only sent on HTTPS frontend requests (skipped for admin and AJAX requests, and
whenever the request is not HTTPS), so it never interferes with a non-HTTPS
staging login.

## Database Security

### Prepared Statements

Always use prepared statements for custom queries:

```php
global $wpdb;
$results = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->posts} WHERE post_type = %s",
        $post_type
    )
);
```

### Escaping Output

```php
// In PHP
echo esc_html($user_input);
echo esc_attr($attribute);
echo esc_url($url);

// In Blade
{{ $variable }}      // Auto-escaped
{!! $trusted_html !!}  // Raw output (use carefully)
```

`phpcs.xml` excludes `*.blade.php` because Blade syntax cannot be parsed by phpcs, so the
WordPress.Security escaping sniffs never run against `templates/`. Escaping in Blade
templates is instead verified by `tests/Unit/TemplateRenderTest.php` (a hostile-payload
render pass across all templates) and by the `@kses` Blade directive, not by phpcs.

## File Security

### Sensitive Files

These files should not be web-accessible:

- `.env`
- `composer.json` / `composer.lock`
- `package.json` / `package-lock.json`
- `phpunit.xml`
- `phpstan.neon`

### .htaccess Protection

```apache
<FilesMatch "^(\.env|composer\.(json|lock)|package(-lock)?\.json|phpunit\.xml|phpstan\.neon)$">
    Order allow,deny
    Deny from all
</FilesMatch>
```

## Update Integrity

Theme updates come through `ThemeUpdateProvider` (`src/Providers/ThemeUpdateProvider.php`)
via plugin-update-checker from GitHub releases. Only the release zip is ever installed, never the source zipball;
a release without the zip shows no installable package. Before installation,
`ThemeUpdateProvider::verifyPackageChecksum()` hooks into the WordPress core filter
`upgrader_pre_download`, downloads the zip itself and checks two release assets plus the
packaged version. All three are mandatory; a missing or wrong one aborts the installation with a `WP_Error` and
deletes the download.

1. **Checksum** (`<zip>.sha256`, `shasum -a 256` output, written by
   `.github/workflows/release.yml`): catches a broken or swapped download. It proves
   nothing about who built the zip, because whoever can replace the zip can replace
   the checksum too.
2. **Signature** (`<zip>.sig`, base64 Ed25519 over the zip bytes): must verify against
   one of `ThemeUpdateProvider::RELEASE_PUBLIC_KEYS`. The private key is generated and
   kept offline (`php scripts/release-signing.php keygen`) and never reaches GitHub, so
   neither a compromised GitHub account nor a compromised CI run can ship an update
   that installs. While the key list is empty, no update installs.
3. **Version** (`Version:` header of `style.css` in the zip, at the root or one folder
   deep): must be newer than the installed theme and, when WordPress announced an
   update (`update_themes` site transient), equal to the announced version. The
   signature covers only the zip bytes, so without this check an old, validly signed
   zip attached to a new tag would downgrade sites to code with known holes. A zip
   without a readable version, or a host without `ZipArchive`, is rejected.

The release job runs in the GitHub environment `release`; with required reviewers set
there, it waits for an approval before it tags and publishes. A fresh release is not
installable until the maintainer signs it locally and attaches the `.sig` (the job
summary prints the commands):

```sh
gh release download v1.2.3 -p 'wp-starter-1.2.3.zip' -p 'wp-starter-1.2.3.zip.sha256'
shasum -a 256 -c wp-starter-1.2.3.zip.sha256
php scripts/release-signing.php sign wp-starter-1.2.3.zip ~/.config/wp-starter/release.key
gh release upload v1.2.3 wp-starter-1.2.3.zip.sig
```

Key rotation: add the new public key to `RELEASE_PUBLIC_KEYS`, ship that release signed
with the old key, then sign with the new key and drop the old entry.

## Contact Form Spam Protection

Contact Form 7 submissions pass through server-side heuristics registered in
`src/PluginConfigurators/ContactForm7Configurator.php`. No third-party service,
no admin configuration, GDPR-clean.

### Layers

1. **Honeypot** -- a hidden field (`your-website`) is injected into every form.
   Real users never see it; bots that fill every field are flagged.
2. **JS token** -- a hidden field (`_wpcf7_js_token`) starts empty and is only
   filled client-side on the first interaction with the form. A submission
   without JavaScript or without any interaction never fills it and is
   flagged. Replaces an earlier signed-timestamp time-trap, which was inert
   in production: the timestamp got baked into the cached HTML under
   full-page caching, so every visitor's form looked "old".
3. **Link limit** -- submissions with more than `MAX_URLS` (2) URLs across all
   fields are flagged.
4. **Keyword filter** -- a conservative, high-confidence list (pharma, gambling,
   adult, replica). Extend per site:

```php
add_filter("theme_cf7_spam_keywords", function (array $keywords): array {
    $keywords[] = "another-spam-term";
    return $keywords;
});
```

Flagged submissions are recorded via `WPCF7_Submission::add_spam_log()` and are
visible in Contact Form 7 / Flamingo. CF7 treats them as spam (no mail sent).

### Not enabled (optional second layer)

Cloudflare Turnstile and Akismet require external keys and are configured in the
Contact Form 7 admin (Integration tab), not in theme code.

## Security Audit Checklist

### Regular Checks

- [ ] Update WordPress core
- [ ] Update plugins
- [ ] Update theme dependencies (`composer update`, `npm update`)
- [ ] Review user accounts and permissions
- [ ] Check debug log for errors
- [ ] Verify backup schedule

### Code Review

- [ ] No hardcoded credentials
- [ ] All user input sanitized
- [ ] All output escaped
- [ ] Nonces verified on forms
- [ ] Capabilities checked on actions
- [ ] SQL queries use prepared statements

## Reporting Vulnerabilities

If you discover a security vulnerability:

1. **Do not** open a public GitHub issue
2. Email security concerns to: security@example.com
3. Include detailed reproduction steps
4. Allow reasonable time for fix before disclosure

## Resources

- [WordPress Security Best Practices](https://developer.wordpress.org/plugins/security/)
- [OWASP WordPress Security](https://owasp.org/www-project-web-security-testing-guide/)
- [Content Security Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP)

## Externe Einbettungen

Das Modul "Einbettung" rendert ab Werk nur YouTube, Vimeo und Google Maps. Jeder
weitere Anbieter muss unter **Theme-Einstellungen → Analytics → Externe
Einbettungen** eingetragen werden, ein Host je Zeile. `Security::isAllowedEmbedHost()`
prueft die Adresse: nur https, nur Hostnamen, nie der eigene Host. Die CSP
beschraenkt Frames nicht.

Das Modul „Einbettung" nimmt deshalb nur die Adresse aus dem `src`-Attribut und
baut den iframe selbst. Den Einbettungscode des Anbieters entgegenzunehmen waere
zwecklos: ACF entfernt `<iframe>` beim Speichern fuer jede Rolle ohne
`unfiltered_html`, im Multisite also auch fuer Administratoren.
