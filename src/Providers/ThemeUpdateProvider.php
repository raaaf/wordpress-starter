<?php

declare(strict_types=1);

namespace WordpressStarter\Providers;

use WP_Error;
use YahnisElsts\PluginUpdateChecker\v6\PucFactory;

/**
 * Handles automatic theme updates from GitHub releases.
 *
 * This provider enables WordPress dashboard updates for this theme
 * by checking GitHub releases for new versions.
 */
final class ThemeUpdateProvider extends ServiceProvider
{
    /**
     * GitHub repository URL for update checks.
     */
    private const GITHUB_REPO = 'https://github.com/raaaf/wordpress-starter/';

    /**
     * Theme slug used for identification.
     */
    private const THEME_SLUG = 'wp-starter';

    /**
     * Ed25519 public keys (base64) whose signatures an update must carry.
     * Generated offline with `php scripts/release-signing.php keygen`; the
     * private key stays on the maintainer's machine. While this list is
     * empty, no update installs.
     *
     * @var array<int, string>
     */
    private const RELEASE_PUBLIC_KEYS = [
        // Rafael Alex, generated 2026-10-30.
        '487alxgU1p6+PM9vVumTr6jJGSv/E497NFDb1qcBZzU=',
    ];

    /**
     * Test seam for RELEASE_PUBLIC_KEYS, set through reflection only
     * (ThemeUpdateProviderTest), which PHPStan cannot see.
     *
     * @var array<int, string>|null
     */
    // @phpstan-ignore property.unusedType
    private static ?array $publicKeysOverride = null;

    /**
     * Register services.
     */
    public function register(): void
    {
        // Nothing to register
    }

    /**
     * Bootstrap the update checker.
     */
    public function boot(): void
    {
        // Only run in admin context to avoid unnecessary overhead
        if (! is_admin()) {
            return;
        }

        // Ensure the update checker library is available
        if (! class_exists(PucFactory::class)) {
            return;
        }

        $this->initializeUpdateChecker();
        $this->registerChecksumVerification();
    }

    /**
     * Initialize the GitHub update checker.
     */
    private function initializeUpdateChecker(): void
    {
        $updateChecker = PucFactory::buildUpdateChecker(
            self::GITHUB_REPO,
            get_template_directory() . '/style.css',
            self::THEME_SLUG
        );

        $updateChecker->setBranch('master');

        $api = $updateChecker->getVcsApi();

        if (defined('GITHUB_ACCESS_TOKEN') && GITHUB_ACCESS_TOKEN) {
            $api->setAuthentication(GITHUB_ACCESS_TOKEN);
        }

        // enableReleaseAssets() liegt seit plugin-update-checker 5.7 in einem
        // Trait, das nur konkrete VCS-Klassen einbinden. getVcsApi() gibt aber
        // die abstrakte Basis zurueck, also kennt weder PHPStan noch die
        // Laufzeit die Methode bei einem anderen Backend als GitHub.
        if (method_exists($api, 'enableReleaseAssets')) {
            // Only ZIP assets, never the .zip.sha256 file. REQUIRE_RELEASE_ASSETS
            // alone is not enough, see onlyLatestRelease().
            $api->enableReleaseAssets('/\.zip$/i', $api::REQUIRE_RELEASE_ASSETS);
        }

        $updateChecker->addFilter('vcs_update_detection_strategies', [self::class, 'onlyLatestRelease']);
    }

    /**
     * Keep only the latest-release strategy.
     *
     * Without a release zip asset, the checker would fall through to the
     * latest_tag and branch strategies, which install the GitHub source
     * zipball (no built dist/), so the site would lose its CSS and JS.
     *
     * @param array<string, callable> $strategies
     * @return array<string, callable>
     */
    public static function onlyLatestRelease(array $strategies): array
    {
        return array_intersect_key($strategies, ['latest_release' => true]);
    }

    /**
     * Verify the downloaded theme package before WordPress installs it: the
     * `.sha256` checksum and the `.sig` signature of the same GitHub release
     * are both mandatory, and the packaged version must be the announced one
     * and newer than the installed theme (no replay of an old signed zip).
     *
     * Hooked on core's `upgrader_pre_download` (WP_Upgrader::download_package())
     * rather than a plugin-update-checker filter: at this point we still have
     * the package URL (needed to derive the release-asset URLs) and full
     * control over the downloaded file before installation. A later hook such
     * as `upgrader_source_selection` only exposes an already unpacked
     * directory, too late to hash against a single zip checksum.
     */
    private function registerChecksumVerification(): void
    {
        add_filter('upgrader_pre_download', [$this, 'verifyPackageChecksum'], 10, 4);
    }

    /**
     * @param mixed $reply
     * @param \WP_Upgrader $upgrader
     * @param array<string, mixed> $hookExtra
     * @return mixed
     */
    public function verifyPackageChecksum(mixed $reply, string $package, \WP_Upgrader $upgrader, array $hookExtra): mixed
    {
        // Not our theme's package: leave core's default download flow alone.
        if (( $hookExtra['theme'] ?? null ) !== get_template()) {
            return $reply;
        }

        // Another filter already short-circuited the download; do not fetch
        // it ourselves on top of that.
        if (false !== $reply) {
            return $reply;
        }

        $file = download_url($package);

        if (is_wp_error($file)) {
            return $file;
        }

        $error = $this->checkChecksum($file, $package)
            ?? $this->checkSignature($file, $package)
            ?? $this->checkVersion($file);
        if ($error !== null) {
            @unlink($file);

            return $error;
        }

        return $file;
    }

    /**
     * The release's `.sha256` asset must exist and match. Catches a broken or
     * swapped download; it proves nothing about who built the zip, because
     * whoever can replace the zip can replace its checksum too (see
     * checkSignature()).
     */
    private function checkChecksum(string $file, string $package): ?WP_Error
    {
        $body = $this->fetchAsset($package, '.sha256');
        if ($body === null) {
            LogServiceProvider::warning('Theme-Update-Pruefsumme nicht verfuegbar', ['package' => $package]);

            return new WP_Error(
                'theme_update_checksum_missing',
                __('Zu diesem Theme-Update ist keine Prüfsumme veröffentlicht. Das Update wurde abgebrochen.', 'wp-starter')
            );
        }

        $expectedHash = $this->extractHash($body);
        $actualHash = hash_file('sha256', $file);

        if ($expectedHash === null || $actualHash === false || ! hash_equals(strtolower($expectedHash), $actualHash)) {
            return new WP_Error(
                'theme_update_checksum_mismatch',
                __('Die Pruefsumme des Theme-Updates stimmt nicht mit dem veroeffentlichten Release ueberein. Das Update wurde abgebrochen.', 'wp-starter')
            );
        }

        return null;
    }

    /**
     * The release's `.sig` asset must be an Ed25519 signature of the zip by
     * one of RELEASE_PUBLIC_KEYS. The private key never leaves the maintainer's
     * machine (scripts/release-signing.php), so neither a compromised GitHub
     * account nor a compromised CI run can ship an update that installs.
     */
    private function checkSignature(string $file, string $package): ?WP_Error
    {
        $keys = self::releasePublicKeys();
        if ($keys === []) {
            return new WP_Error(
                'theme_update_no_signing_key',
                __('In diesem Theme ist kein Schlüssel zum Prüfen der Update-Signatur hinterlegt. Das Update wurde abgebrochen.', 'wp-starter')
            );
        }

        $body = $this->fetchAsset($package, '.sig');
        $signature = $body !== null ? base64_decode(trim($body), true) : false;
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            LogServiceProvider::warning('Theme-Update-Signatur nicht verfuegbar', ['package' => $package]);

            return new WP_Error(
                'theme_update_signature_missing',
                __('Dieses Theme-Update ist noch nicht signiert. Das Update wurde abgebrochen; bitte später erneut versuchen.', 'wp-starter')
            );
        }

        $contents = file_get_contents($file);
        if ($contents !== false) {
            foreach ($keys as $key) {
                $publicKey = base64_decode($key, true);
                if (
                    $publicKey !== false
                    && strlen($publicKey) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                    && sodium_crypto_sign_verify_detached($signature, $contents, $publicKey)
                ) {
                    return null;
                }
            }
        }

        return new WP_Error(
            'theme_update_signature_invalid',
            __('Die Signatur des Theme-Updates ist ungültig. Das Update wurde abgebrochen.', 'wp-starter')
        );
    }

    /**
     * The signature covers the zip bytes, not the release it is attached to:
     * a hijacked GitHub account could attach an old, validly signed zip to a
     * new tag and downgrade every site to code with known holes. So the
     * version in the package's own style.css must be newer than the installed
     * theme and, when WordPress announced one, equal to the announced version.
     */
    private function checkVersion(string $file): ?WP_Error
    {
        $packaged = self::packagedVersion($file);
        $installed = (string) wp_get_theme(get_template())->get('Version');
        $transient = get_site_transient('update_themes');
        $announced = is_object($transient) && isset($transient->response[get_template()]['new_version'])
            ? (string) $transient->response[get_template()]['new_version']
            : null;

        if (
            $packaged !== null
            && version_compare($packaged, $installed, '>')
            && ( $announced === null || version_compare($packaged, $announced, '==') )
        ) {
            return null;
        }

        LogServiceProvider::warning('Theme-Update-Version passt nicht', [
            'packaged' => $packaged,
            'installed' => $installed,
            'announced' => $announced,
        ]);

        return new WP_Error(
            'theme_update_version_mismatch',
            __('Die Version im Theme-Update ist nicht neuer als die installierte oder weicht von der angekündigten ab. Das Update wurde abgebrochen.', 'wp-starter')
        );
    }

    /** Version header of the theme's style.css inside the zip (root or one folder deep). */
    private static function packagedVersion(string $file): ?string
    {
        if (!class_exists(\ZipArchive::class)) {
            return null;
        }

        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            return null;
        }

        $style = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^([^/]+/)?style\.css$#', $name) === 1 && ( $style === null || strlen($name) < strlen($style) )) {
                $style = $name;
            }
        }
        $css = $style !== null ? $zip->getFromName($style, 8192) : false;
        $zip->close();

        if ($css === false || preg_match('/^[ \t\/*#@]*Version:(.*)$/mi', $css, $match) !== 1) {
            return null;
        }
        $version = trim($match[1]);

        return preg_match('/^\d+(\.\d+)*$/', $version) === 1 ? $version : null;
    }

    /**
     * Base64 Ed25519 public keys that may sign releases. Several entries allow
     * a key rotation: add the new key, release, then drop the old one.
     *
     * @return array<int, string>
     */
    private static function releasePublicKeys(): array
    {
        return self::$publicKeysOverride ?? self::RELEASE_PUBLIC_KEYS;
    }

    /**
     * Body of the release asset next to the package (`<zip name><suffix>`),
     * or null when it is missing or unreachable.
     */
    private function fetchAsset(string $package, string $suffix): ?string
    {
        $url = $this->resolveSiblingAssetUrl($package, $suffix);
        if ($url === null) {
            return null;
        }

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/octet-stream'],
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        return wp_remote_retrieve_body($response);
    }

    /**
     * Resolve the download URL of the release asset next to the package
     * (`<zip name><suffix>`).
     *
     * A GitHub API asset URL (`.../releases/assets/<id>`) cannot simply get
     * the suffix appended: GitHub answers that with the zip itself. Look up
     * the sibling asset in the releases list instead. Authentication for
     * these requests comes from plugin-update-checker's `http_request_args`
     * filter, which covers the whole `/repos/<owner>/<repo>/` prefix.
     *
     * @return string|null null when the sibling asset cannot be found
     */
    private function resolveSiblingAssetUrl(string $package, string $suffix): ?string
    {
        if (preg_match('#^https://api\.github\.com/repos/([^/]+/[^/]+)/releases/assets/(\d+)$#', $package, $match) !== 1) {
            return $package . $suffix;
        }

        $response = wp_remote_get(
            'https://api.github.com/repos/' . $match[1] . '/releases?per_page=100',
            ['timeout' => 10, 'headers' => ['Accept' => 'application/vnd.github+json']]
        );

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $releases = json_decode(wp_remote_retrieve_body($response), true);

        if (! is_array($releases)) {
            return null;
        }

        foreach ($releases as $release) {
            $assets = is_array($release) && is_array($release['assets'] ?? null) ? $release['assets'] : [];

            foreach ($assets as $asset) {
                if (! is_array($asset) || (string) ( $asset['id'] ?? '' ) !== $match[2]) {
                    continue;
                }

                $siblingName = ( $asset['name'] ?? '' ) . $suffix;

                foreach ($assets as $sibling) {
                    if (is_array($sibling) && ( $sibling['name'] ?? null ) === $siblingName && is_string($sibling['url'] ?? null)) {
                        return $sibling['url'];
                    }
                }

                return null;
            }
        }

        return null;
    }

    /**
     * Extract the hex digest from a `sha256sum`-style checksum file body
     * (`<hex>  <filename>`).
     */
    private function extractHash(string $checksumFileContents): ?string
    {
        $hash = trim(strtok(trim($checksumFileContents), " \t"));

        return preg_match('/^[a-f0-9]{64}$/i', $hash) === 1 ? $hash : null;
    }
}
