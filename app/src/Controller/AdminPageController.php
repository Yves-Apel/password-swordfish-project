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

use Psp\Lang;
use Psp\Repository\AdminLog;
use Psp\Repository\Pages;
use Psp\Request;
use Psp\Response;
use Psp\Settings;

/**
 * Admin: additional pages. Imprint and privacy policy always exist; any
 * number of further pages can be added. Text per language as Markdown,
 * typed in or uploaded as a .md file.
 */
final class AdminPageController extends Controller
{
    /** Largest accepted upload (Markdown file). */
    private const MAX_UPLOAD = 200 * 1024;

    public function index(): void
    {
        $this->page('admin/pages/index', ['title' => 'pages.title', 'pages' => Pages::all()]);
    }

    /** Main language of all pages. */
    public function language(): void
    {
        $lang = Request::post('pages_lang');
        if (!array_key_exists($lang, Pages::languages())) {
            $this->back('/admin/pages', 'error', 'pages.error_lang');
        }
        Settings::set('pages_lang', $lang);
        $this->back('/admin/pages', 'success', 'pages.lang_saved', ['lang' => Pages::languages()[$lang]]);
    }

    public function create(): void
    {
        $title = Request::post('title');
        $result = Pages::create($title);
        if (is_string($result)) {
            $this->back('/admin/pages', 'error', 'pages.error_' . $result);
        }
        // The title goes into the main language.
        Pages::save($result, [Pages::mainLang() => ['title' => $title, 'body' => '']], true);
        AdminLog::add($this->user(), 'page_created', null, (string) (Pages::find($result)['slug'] ?? ''));
        Response::redirect('/admin/pages/' . $result);
    }

    public function edit(int $id): void
    {
        $page = Pages::find($id) ?? ErrorController::show(404);
        $this->page('admin/pages/edit', ['title' => 'pages.edit_title', 'page' => $page]);
    }

    public function update(int $id): void
    {
        Pages::find($id) ?? ErrorController::show(404);
        $texts = [];
        foreach (array_keys(Pages::editLanguages()) as $lang) {
            $body = str_replace("\r\n", "\n", Request::postRaw('body_' . $lang));
            $upload = $this->upload('file_' . $lang);
            if ($upload === false) {
                $this->back('/admin/pages/' . $id, 'error', 'pages.error_upload', ['max' => (int) (self::MAX_UPLOAD / 1024)]);
            }
            if ($upload !== null) {
                $body = $upload;
            }
            $texts[$lang] = ['title' => Request::post('title_' . $lang), 'body' => $body];
        }
        $position = Request::post('position');
        Pages::save($id, $texts, Request::postBool('in_footer'), ctype_digit($position) ? (int) $position : null);
        AdminLog::add($this->user(), 'page_saved', null, (string) (Pages::find($id)['slug'] ?? ''));
        $this->back('/admin/pages/' . $id, 'success', 'pages.saved');
    }

    /** Puts the privacy policy template of one language into the page (replaces the text). */
    public function template(int $id): void
    {
        $page = Pages::find($id) ?? ErrorController::show(404);
        $lang = Request::post('lang');
        $file = PSP_ROOT . '/lang/' . basename($lang) . '/privacy-template.md';
        if ($page['kind'] !== Pages::PRIVACY || !array_key_exists($lang, Pages::editLanguages()) || !is_file($file)) {
            $this->back('/admin/pages/' . $id, 'error', 'pages.error_template');
        }
        $current = $page['texts'][$lang] ?? ['title' => ''];
        Pages::save($id, [$lang => [
            'title' => (string) $current['title'],
            'body'  => str_replace("\r\n", "\n", (string) file_get_contents($file)),
        ]], (int) $page['in_footer'] === 1);
        $this->back('/admin/pages/' . $id . '#lang-' . $lang, 'success', 'pages.template_done');
    }

    public function delete(int $id): void
    {
        $page = Pages::find($id) ?? ErrorController::show(404);
        if (!Pages::delete($id)) {
            $this->back('/admin/pages', 'error', 'pages.error_fixed');
        }
        AdminLog::add($this->user(), 'page_deleted', null, (string) $page['slug']);
        $this->back('/admin/pages', 'success', 'pages.deleted', ['slug' => $page['slug']]);
    }

    /**
     * Text of an uploaded Markdown file: null when none was sent, false when
     * it is too large or not UTF-8 text.
     */
    private function upload(string $field): string|false|null
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > self::MAX_UPLOAD || !is_uploaded_file($file['tmp_name'])) {
            return false;
        }
        $text = (string) file_get_contents($file['tmp_name']);
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text); // byte order mark
        if (!mb_check_encoding($text, 'UTF-8')) {
            return false;
        }
        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
