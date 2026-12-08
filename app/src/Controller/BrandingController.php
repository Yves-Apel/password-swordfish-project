<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Controller;

use Psp\Branding;
use Psp\Request;
use Psp\Response;
use Psp\Settings;

/**
 * Appearance: own name and logos of the installation and settings of the
 * installed web app (admins), the address that serves an uploaded logo
 * and the web app manifest (everyone, also before login: the login page
 * uses them; no cookie is set).
 */
final class BrandingController extends Controller
{
    /** Largest logo file, in bytes. */
    public const MAX_BYTES = 1_000_000;

    /** Largest width or height, in pixels. */
    public const MAX_SIDE = 2000;

    /** Accepted formats: no SVG, it can carry scripts. */
    public const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    private const MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    /** Longest own name. */
    public const MAX_NAME = 60;

    /** Changes are recorded in the admin log as changed settings (App::dispatch). */
    public function save(): void
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', Request::post('brand_name')));
        if (mb_strlen($name) > self::MAX_NAME) {
            $this->backInline('/admin/settings', 'branding', 'error', 'branding.error_name', ['max' => self::MAX_NAME]);
        }
        // The project name itself is no own name.
        Settings::set('brand_name', $name === Branding::PROJECT_NAME ? '' : $name);

        foreach (Branding::SETTING as $kind => $key) {
            if (Request::postBool('remove_' . $kind)) {
                self::removeFile((string) Settings::get($key));
                Settings::set($key, '');
                continue;
            }
            $result = self::store('logo_' . $kind, $kind);
            if ($result === false) {
                $this->backInline('/admin/settings', 'branding', 'error', 'branding.error_file', [
                    'max' => intdiv(self::MAX_BYTES, 1000), 'side' => self::MAX_SIDE,
                ]);
            }
            if ($result !== null) {
                $old = (string) Settings::get($key);
                Settings::set($key, $result);
                if ($old !== $result) {
                    self::removeFile($old);
                }
            }
        }
        $this->backInline('/admin/settings', 'branding', 'success', 'branding.saved');
    }

    /** Back to the project's name and logos. */
    public function reset(): void
    {
        Settings::set('brand_name', '');
        foreach (Branding::SETTING as $key) {
            self::removeFile((string) Settings::get($key));
            Settings::set($key, '');
        }
        $this->backInline('/admin/settings', 'branding', 'success', 'branding.reset_done');
    }

    /**
     * Installed app: start page, own start path and own app name. The
     * shortcuts follow from the start page (Branding::appShortcuts()).
     * Changes are recorded in the admin log as changed settings.
     */
    public function saveApp(): void
    {
        $start = Request::post('app_start', 'home');
        if (!in_array($start, Branding::APP_STARTS, true)) {
            $start = 'home';
        }
        $path = Request::post('app_start_path');
        if ($path !== '') {
            $valid = Branding::appPath($path);
            if ($valid === null) {
                // Only an error when the path is actually used.
                if ($start === 'custom') {
                    $this->backInline('/admin/settings', 'app', 'error', 'app.error_path', ['max' => Branding::MAX_APP_PATH]);
                }
                $path = '';
            } else {
                $path = $valid;
            }
        } elseif ($start === 'custom') {
            $this->backInline('/admin/settings', 'app', 'error', 'app.error_path', ['max' => Branding::MAX_APP_PATH]);
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', Request::post('app_name')));
        if (mb_strlen($name) > Branding::MAX_APP_NAME) {
            $this->backInline('/admin/settings', 'app', 'error', 'app.error_name', ['max' => Branding::MAX_APP_NAME]);
        }
        Settings::set('app_start', $start);
        Settings::set('app_start_path', $path);
        Settings::set('app_name', $name);
        if ($start === 'generator' && !GeneratorController::publicEnabled()) {
            $this->backInline('/admin/settings', 'app', 'warning', 'app.saved_generator_off');
        }
        $this->backInline('/admin/settings', 'app', 'success', 'app.saved');
    }

    /** GET /manifest.webmanifest: name, icons and start page of the installed app, no cookie. */
    public function manifest(): void
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode(Branding::manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    /** GET /brand/{slug}: the uploaded logo of this kind. */
    public function logo(string $kind): void
    {
        $key = Branding::SETTING[$kind] ?? null;
        $file = $key !== null ? (string) Settings::get($key) : '';
        $path = Branding::uploadDir() . '/' . $file;
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        if ($file === '' || preg_match('/^[a-z]+-[0-9a-f]{24}\.(png|jpg|webp)$/', $file) !== 1 || !is_file($path)) {
            ErrorController::show(404);
        }
        header('Content-Type: ' . self::MIME[$ext]);
        header('Content-Length: ' . filesize($path));
        header('Content-Security-Policy: default-src \'none\'; sandbox');
        // The address changes with every upload (?v=…), so it may be cached long.
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($path);
        exit;
    }

    /**
     * Checks and stores an uploaded logo. Returns the file name, null when
     * no file was sent, false when it is not an accepted image.
     */
    private static function store(string $field, string $kind): string|false|null
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > self::MAX_BYTES || !is_uploaded_file($file['tmp_name'])) {
            return false;
        }
        $data = (string) file_get_contents($file['tmp_name']);
        $ext = self::check($data);
        if ($ext === null) {
            return false;
        }
        $data = self::reencode($data, $ext);
        $dir = Branding::uploadDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        // The name holds a hash of the content: a new logo gets a new address.
        $name = $kind . '-' . substr(hash('sha256', $data), 0, 24) . '.' . $ext;
        return file_put_contents($dir . '/' . $name, $data) === false ? false : $name;
    }

    /**
     * File extension when the bytes are a PNG, JPEG or WebP image within
     * the size limits, otherwise null. The type comes from the content, not
     * from the name or what the browser said.
     */
    public static function check(string $data): ?string
    {
        if ($data === '' || strlen($data) > self::MAX_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($data);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return null;
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return null;
        }
        return self::TYPES[$info[2]];
    }

    /**
     * Draws the image anew with GD (when available), so that metadata such
     * as camera data or a GPS position and anything appended to the file
     * are not kept and not served. Without GD, or if the result is not a
     * valid image of the same type, the checked original is kept.
     */
    public static function reencode(string $data, string $ext): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return $data;
        }
        $img = @imagecreatefromstring($data);
        if ($img === false) {
            return $data;
        }
        if ($ext !== 'jpg') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        ob_start();
        $ok = match ($ext) {
            'png'   => imagepng($img, null, 9),
            'jpg'   => imagejpeg($img, null, 90),
            'webp'  => function_exists('imagewebp') && imagewebp($img, null, 90),
            default => false,
        };
        $out = (string) ob_get_clean();
        return $ok && $out !== '' && self::check($out) === $ext ? $out : $data;
    }

    private static function removeFile(string $file): void
    {
        if (preg_match('/^[a-z]+-[0-9a-f]{24}\.(png|jpg|webp)$/', $file) === 1) {
            @unlink(Branding::uploadDir() . '/' . $file);
        }
    }
}
