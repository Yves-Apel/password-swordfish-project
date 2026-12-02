<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Repository;

use Psp\Database;
use Psp\Lang;
use Psp\Settings;

/**
 * Additional pages: imprint, privacy policy and further pages, with a
 * title and Markdown text per language.
 *
 * All pages share one main language (setting "pages_lang", default
 * English). Text in the main language is required: only then a page counts
 * as filled in and appears in the footer. Further languages are optional
 * translations; visitors see their own language if it exists, otherwise
 * the main language. The main language may be one without a translated
 * interface (e.g. French for an imprint in Luxembourg).
 */
final class Pages
{
    public const IMPRINT = 'imprint';
    public const PRIVACY = 'privacy';
    public const CUSTOM = 'custom';

    /**
     * Languages that can be chosen as main language, by their own name.
     * Interface languages from lang/ are added automatically.
     */
    public const MAIN_LANGUAGES = [
        'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'lb' => 'Lëtzebuergesch',
        'nl' => 'Nederlands', 'it' => 'Italiano', 'es' => 'Español', 'pt' => 'Português',
        'pl' => 'Polski', 'cs' => 'Čeština', 'da' => 'Dansk', 'sv' => 'Svenska',
    ];

    /** The main language of the pages. */
    public static function mainLang(): string
    {
        $lang = Settings::get('pages_lang');
        return array_key_exists($lang, self::languages()) ? $lang : Lang::FALLBACK;
    }

    /** @return array<string, string> code => name, for the main language choice */
    public static function languages(): array
    {
        return Lang::names() + self::MAIN_LANGUAGES;
    }

    /**
     * Languages edited for the pages: the main language first, then the
     * interface languages as optional translations.
     *
     * @return array<string, string>
     */
    public static function editLanguages(): array
    {
        $main = self::mainLang();
        return [$main => self::languages()[$main]] + array_diff_key(Lang::names(), [$main => true]);
    }

    /** @return list<array<string, mixed>> all pages with their texts ('texts' => [lang => row]) */
    public static function all(): array
    {
        $db = Database::get();
        $pages = $db->all('SELECT * FROM {pages} ORDER BY position, id');
        $texts = [];
        foreach ($db->all('SELECT * FROM {page_texts}') as $row) {
            $texts[(int) $row['page_id']][(string) $row['lang']] = $row;
        }
        foreach ($pages as &$page) {
            $page['texts'] = $texts[(int) $page['id']] ?? [];
        }
        return $pages;
    }

    public static function find(int $id): ?array
    {
        foreach (self::all() as $page) {
            if ((int) $page['id'] === $id) {
                return $page;
            }
        }
        return null;
    }

    public static function findBySlug(string $slug): ?array
    {
        foreach (self::all() as $page) {
            if ($page['slug'] === $slug) {
                return $page;
            }
        }
        return null;
    }

    public static function findKind(string $kind): ?array
    {
        foreach (self::all() as $page) {
            if ($page['kind'] === $kind) {
                return $page;
            }
        }
        return null;
    }

    /**
     * Title and body in the wanted language, else in the main language.
     * Null when the main language has no text (the page counts as empty).
     *
     * @return array{title: string, body: string, lang: string}|null
     */
    public static function text(array $page, string $lang): ?array
    {
        $texts = $page['texts'] ?? [];
        $main = self::mainLang();
        if (trim((string) ($texts[$main]['body'] ?? '')) === '') {
            return null;
        }
        $order = array_unique([$lang, $main]);
        foreach ($order as $code) {
            $row = $texts[$code] ?? null;
            if ($row !== null && trim((string) $row['body']) !== '') {
                $title = trim((string) $row['title']);
                return [
                    'title' => $title !== '' ? $title : self::defaultTitle($page, (string) $code),
                    'body'  => (string) $row['body'],
                    'lang'  => (string) $code,
                ];
            }
        }
        return null;
    }

    public static function hasContent(string $kind): bool
    {
        $page = self::findKind($kind);
        return $page !== null && self::text($page, self::mainLang()) !== null;
    }

    /**
     * Links for the footer: pages with content and "show in footer", in
     * their order.
     *
     * @return list<array{slug: string, title: string}>
     */
    public static function footerLinks(string $lang): array
    {
        $links = [];
        foreach (self::all() as $page) {
            if ((int) $page['in_footer'] !== 1) {
                continue;
            }
            $text = self::text($page, $lang);
            if ($text !== null) {
                $links[] = ['slug' => (string) $page['slug'], 'title' => $text['title']];
            }
        }
        return $links;
    }

    /** Title for fixed pages without an own title. */
    public static function defaultTitle(array $page, string $lang): string
    {
        return match ($page['kind']) {
            self::IMPRINT => Lang::t('pages.imprint', [], $lang),
            self::PRIVACY => Lang::t('pages.privacy', [], $lang),
            default       => (string) $page['slug'],
        };
    }

    /**
     * Creates a page. Returns its id, or an error key ('slug', 'taken').
     */
    public static function create(string $slug): int|string
    {
        $slug = self::slugify($slug);
        if ($slug === '') {
            return 'slug';
        }
        $db = Database::get();
        if ($db->value('SELECT COUNT(*) FROM {pages} WHERE slug = ?', [$slug]) > 0 || in_array($slug, ['imprint', 'privacy', 'about'], true)) {
            return 'taken';
        }
        $now = gmdate('Y-m-d H:i:s');
        $position = (int) $db->value('SELECT COALESCE(MAX(position), 0) + 1 FROM {pages}');
        return $db->insert('pages', [
            'slug'       => $slug,
            'kind'       => self::CUSTOM,
            'position'   => $position,
            'in_footer'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, array{title: string, body: string}> $texts lang => text */
    public static function save(int $id, array $texts, bool $inFooter, ?int $position = null): void
    {
        $db = Database::get();
        $now = gmdate('Y-m-d H:i:s');
        foreach ($texts as $lang => $text) {
            $db->run(
                'INSERT INTO {page_texts} (page_id, lang, title, body, updated_at) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), updated_at = VALUES(updated_at)',
                [$id, $lang, mb_substr(trim($text['title']), 0, 120), $text['body'], $now],
            );
        }
        $fields = ['in_footer' => $inFooter ? 1 : 0, 'updated_at' => $now];
        if ($position !== null) {
            $fields['position'] = $position;
        }
        $db->update('pages', $fields, ['id' => $id]);
    }

    /** Deletes a custom page; fixed pages cannot be deleted. */
    public static function delete(int $id): bool
    {
        return Database::get()->run('DELETE FROM {pages} WHERE id = ? AND kind = ?', [$id, self::CUSTOM])->rowCount() > 0;
    }

    /** "Über uns & Kontakt" → "ueber-uns-kontakt" */
    public static function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'ç' => 'c']);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        return substr(trim($text, '-'), 0, 60);
    }
}
