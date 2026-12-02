<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp;

/**
 * Name and logos of this installation. Administrators can give the
 * installation its own name and logos (Settings → Appearance); an own
 * logo then replaces the project's logo everywhere: header, sign-in page,
 * About page, browser icons and the web app manifest. Without them the
 * project's name and logos are used. The software itself is always named
 * "Password Swordfish Project" (footer, About page).
 *
 * The project's logos are all rights reserved and not licensed under the
 * AGPL (see NOTICE). They may be deleted: every place that shows them
 * leaves the logo out when the file is missing.
 */
final class Branding
{
    public const PROJECT_NAME = 'Password Swordfish Project';

    /** Project logos shipped in public/assets/img/logo/. */
    private const DEFAULT_LOGOS = [
        'main'  => 'img/logo/logo-main-pos.svg',
        'small' => 'img/logo/logo-xs-pos.svg',
    ];

    /** Uploaded logos: setting key per kind. */
    public const SETTING = ['main' => 'brand_logo', 'small' => 'brand_logo_small'];

    /** Name of the installation (own name or the project name). */
    public static function name(): string
    {
        $name = trim((string) self::setting('brand_name'));
        return $name !== '' ? $name : self::PROJECT_NAME;
    }

    /** Whether the installation uses its own name. */
    public static function hasOwnName(): bool
    {
        return self::name() !== self::PROJECT_NAME;
    }

    /** Whether an own logo of this kind ('main' or 'small') is uploaded. */
    public static function hasOwnLogo(string $kind): bool
    {
        $file = (string) self::setting(self::SETTING[$kind] ?? '');
        return $file !== '' && is_file(self::uploadDir() . '/' . $file);
    }

    /**
     * URL of the logo of this kind: the own upload, else the project logo,
     * else null (project logo file deleted, e.g. in a fork).
     */
    public static function logoUrl(string $kind): ?string
    {
        if (self::hasOwnLogo($kind)) {
            $file = (string) self::setting(self::SETTING[$kind]);
            // The file name contains a hash of the content, so a new upload
            // gets a new address and no cache shows the old logo.
            return Url::to('/brand/' . $kind, ['v' => substr(pathinfo($file, PATHINFO_FILENAME), -12)]);
        }
        $asset = self::DEFAULT_LOGOS[$kind] ?? self::DEFAULT_LOGOS['main'];
        return self::assetExists($asset) ? Url::asset($asset) : null;
    }

    /**
     * Browser icons for the page head: the own small logo when uploaded,
     * else the project's icons that still exist. Each entry: rel, href,
     * and optionally sizes and type.
     *
     * @return list<array{rel: string, href: string, sizes?: string, type?: string}>
     */
    public static function icons(): array
    {
        if (self::hasOwnLogo('small')) {
            $href = (string) self::logoUrl('small');
            $type = self::ownMime('small');
            return [
                ['rel' => 'icon', 'href' => $href, 'type' => $type],
                ['rel' => 'apple-touch-icon', 'href' => $href],
            ];
        }
        $icons = [];
        foreach ([
            ['rel' => 'icon', 'file' => 'favicon/favicon-32x32.png', 'sizes' => '32x32', 'type' => 'image/png'],
            ['rel' => 'icon', 'file' => 'favicon/favicon-16x16.png', 'sizes' => '16x16', 'type' => 'image/png'],
            ['rel' => 'apple-touch-icon', 'file' => 'favicon/apple-touch-icon.png'],
        ] as $icon) {
            if (self::assetExists($icon['file'])) {
                $entry = ['rel' => $icon['rel'], 'href' => Url::asset($icon['file'])];
                if (isset($icon['sizes'])) {
                    $entry['sizes'] = $icon['sizes'];
                    $entry['type'] = $icon['type'];
                }
                $icons[] = $entry;
            }
        }
        return $icons;
    }

    /**
     * Web app manifest (GET /manifest.webmanifest): name of the
     * installed app, its icons (own small logo, else the project's), the
     * start page and the shortcuts shown when the icon is held.
     *
     * @return array<string, mixed>
     */
    public static function manifest(): array
    {
        $icons = [];
        if (self::hasOwnLogo('small')) {
            $path = self::uploadDir() . '/' . (string) self::setting(self::SETTING['small']);
            $size = @getimagesize($path);
            $icons[] = [
                'src'   => (string) self::logoUrl('small'),
                'sizes' => $size !== false ? $size[0] . 'x' . $size[1] : 'any',
                'type'  => self::ownMime('small'),
            ];
        } else {
            foreach (['192x192', '512x512'] as $sizes) {
                $file = 'favicon/android-chrome-' . $sizes . '.png';
                if (self::assetExists($file)) {
                    $icons[] = ['src' => Url::asset($file), 'sizes' => $sizes, 'type' => 'image/png'];
                }
            }
        }
        $lang = self::setting('default_lang') ?? 'en';
        $start = self::appStart();
        $shortcuts = [];
        foreach (self::appShortcuts($start) as $target => $path) {
            $shortcut = ['name' => Lang::t('app.shortcut_' . $target, [], $lang), 'url' => Url::to($path)];
            if ($icons !== []) {
                $shortcut['icons'] = $icons;
            }
            $shortcuts[] = $shortcut;
        }
        $manifest = [
            // A fixed id and scope: changing the start page keeps the same
            // app (the id equals the start page of earlier versions), and
            // every page of the installation stays inside it.
            'id'               => Url::to('/'),
            'name'             => self::appName(),
            'short_name'       => self::appName(),
            'lang'             => $lang,
            'icons'            => $icons,
            'start_url'        => Url::to($start),
            'scope'            => Url::to('/'),
            'theme_color'      => '#ffffff',
            'background_color' => '#ffffff',
            'display'          => 'standalone',
        ];
        if ($shortcuts !== []) {
            $manifest['shortcuts'] = $shortcuts;
        }
        return $manifest;
    }

    // ------------------------------------------------------------------
    // Installed web app (Settings → Appearance → Installed app)
    // ------------------------------------------------------------------

    /** Start pages the installed app can open (setting app_start). */
    public const APP_STARTS = ['home', 'generator', 'custom'];

    /** Longest own app name. */
    public const MAX_APP_NAME = 30;

    /** Longest own start path. */
    public const MAX_APP_PATH = 200;

    /**
     * Name of the installed app (below the home screen icon, in the app
     * list): its own name, else the name of the installation. Only used
     * in the manifest; browser tab, header and mails keep name().
     */
    public static function appName(): string
    {
        $name = trim((string) self::setting('app_name'));
        return $name !== '' ? $name : self::name();
    }

    /**
     * Path the installed app opens: '/' (sign-in, or the generator when
     * signed in), '/generate' while the public generator is on, or the own
     * path. Anything that does not work (any more) falls back to '/'.
     */
    public static function appStart(): string
    {
        $start = (string) self::setting('app_start');
        if ($start === 'generator' && self::publicGenerator()) {
            return '/generate';
        }
        if ($start === 'custom') {
            $path = self::appPath((string) self::setting('app_start_path'));
            if ($path !== null) {
                return $path;
            }
        }
        return '/';
    }

    /**
     * Shortcuts shown when the app icon is held: the other target. With
     * the sign-in as start, the public generator (if on); with the
     * generator, the sign-in; with an own path, both.
     *
     * @return array<string, string> target ('home', 'generator') => path
     */
    public static function appShortcuts(string $start): array
    {
        $targets = match ($start) {
            '/'         => ['generator' => '/generate'],
            '/generate' => ['home' => '/'],
            default     => ['home' => '/', 'generator' => '/generate'],
        };
        if (isset($targets['generator']) && !self::publicGenerator()) {
            unset($targets['generator']);
        }
        return $targets;
    }

    /**
     * An own start path in normalised form, or null if it is not allowed.
     * Browsers only accept a start page on the same site, so it must be a
     * path of this installation (starting with "/", optionally with a
     * query). Refused: other hosts ("//…"), "..", fragments, the
     * bookmark page /g (its key must never be in the public manifest) and
     * /logout.
     */
    public static function appPath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '' || strlen($path) > self::MAX_APP_PATH
            || !preg_match('#^/[A-Za-z0-9/_.~%-]*(\?[A-Za-z0-9/_.~%=&+-]*)?$#', $path)
            || str_starts_with($path, '//')) {
            return null;
        }
        $bare = rtrim(explode('?', $path, 2)[0], '/');
        if (preg_match('#(^|/)\.\.?(/|$)#', $bare) || in_array($bare, ['/g', '/logout'], true)) {
            return null;
        }
        return $path;
    }

    private static function publicGenerator(): bool
    {
        try {
            return Controller\GeneratorController::publicEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    private static function ownMime(string $kind): string
    {
        $ext = pathinfo((string) self::setting(self::SETTING[$kind]), PATHINFO_EXTENSION);
        return ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$ext] ?? 'image/png';
    }

    private static function assetExists(string $asset): bool
    {
        return is_file(dirname(__DIR__, 2) . '/public/assets/' . $asset);
    }

    public static function uploadDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/uploads';
    }

    /** Settings are not available before the installation is complete. */
    private static function setting(string $key): ?string
    {
        if ($key === '') {
            return null;
        }
        try {
            return Settings::get($key);
        } catch (\Throwable) {
            return null;
        }
    }
}
