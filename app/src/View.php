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
 * Renders the PHP templates in app/views.
 *
 * Templates receive their variables as local variables and use the static
 * helpers below (View::e(), View::t(), …). All output must go through
 * View::e() unless it is trusted HTML produced by the application itself.
 */
final class View
{
    /**
     * Renders a template inside a layout and sends it.
     *
     * @param array<string, mixed> $vars
     */
    public static function page(string $template, array $vars = [], string $layout = 'layout/app', int $status = 200): never
    {
        $vars['content'] = self::render($template, $vars);
        Response::html(self::render($layout, $vars), $status);
    }

    /** @param array<string, mixed> $vars */
    public static function render(string $template, array $vars = []): string
    {
        $file = PSP_VIEWS . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: $template");
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** Escapes text for HTML output. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Translated and escaped text. */
    public static function t(string $key, array $params = []): string
    {
        return self::e(Lang::t($key, $params));
    }

    /**
     * Like t(), but the values in $html are inserted as markup (e.g. a
     * <time> element from date()); everything else is escaped.
     *
     * @param array<string, string|int> $params plain values
     * @param array<string, string> $html already escaped markup
     */
    public static function tHtml(string $key, array $params, array $html): string
    {
        $marks = [];
        foreach (array_keys($html) as $i => $name) {
            $marks[$name] = "\u{E000}" . $i . "\u{E001}";
        }
        $text = self::e(Lang::t($key, $params + $marks));
        foreach ($html as $name => $markup) {
            $text = str_replace($marks[$name], $markup, $text);
        }
        return $text;
    }

    public static function url(string $path = '/', array $query = []): string
    {
        return self::e(Url::to($path, $query));
    }

    /**
     * Link for pages without login. Keeps an explicitly chosen language
     * (?lang=) because there is no cookie to remember it.
     */
    public static function publicUrl(string $path): string
    {
        $lang = Request::query('lang');
        return self::url($path, $lang !== '' && in_array($lang, Lang::available(), true) ? ['lang' => $lang] : []);
    }

    public static function asset(string $path): string
    {
        return self::e(Url::asset($path));
    }

    /**
     * Inline SVG icon from app/views/icons/<name>.svg (Material Symbols).
     * Icons are decorative; buttons carry their own text or aria-label.
     */
    public static function icon(string $name, string $class = 'icon'): string
    {
        static $cache = [];
        if (!isset($cache[$name])) {
            $file = PSP_VIEWS . '/icons/' . basename($name) . '.svg';
            $svg = is_file($file) ? (string) file_get_contents($file) : '';
            $cache[$name] = (string) preg_replace(
                '/^<svg /',
                '<svg aria-hidden="true" focusable="false" fill="currentColor" ',
                trim($svg),
            );
        }
        return str_replace('<svg ', '<svg class="' . self::e($class) . '" ', $cache[$name]);
    }

    /**
     * Formats a UTC database timestamp as a <time> element. The browser
     * script converts it to the visitor's local time; without JavaScript
     * the UTC value stays visible.
     */
    /** Session key for a message shown next to a button (see Controller::backInline). */
    public const INLINE_RESULT = 'inline_result';

    /**
     * The result message for the element $target, shown once, right next to
     * it (green with a check mark, yellow with a warning or red with an error icon).
     */
    public static function inlineResult(string $target): string
    {
        $result = Session::getSealed(self::INLINE_RESULT);
        if (!is_array($result) || ($result['target'] ?? '') !== $target) {
            return '';
        }
        Session::forget(self::INLINE_RESULT);
        [$class, $icon] = match ($result['type'] ?? '') {
            'success' => ['is-ok', 'check_circle'],
            'warning' => ['is-warning', 'warning'],
            default   => ['is-error', 'error'],
        };
        return '<p class="inline-result ' . $class . '" role="' . ($class === 'is-error' ? 'alert' : 'status') . '">'
            . self::icon($icon) . '<span>' . self::e((string) ($result['message'] ?? '')) . '</span></p>';
    }

    public static function date(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '–';
        }
        $time = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        $format = Lang::current() === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i';
        return '<time datetime="' . self::e($time->format('Y-m-d\TH:i:s\Z')) . '" data-local-time>'
            . self::e($time->format($format) . ' UTC') . '</time>';
    }
}
