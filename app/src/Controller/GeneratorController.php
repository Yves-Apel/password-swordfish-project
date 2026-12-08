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

use Psp\Generator\Options;
use Psp\Generator\Wordlist;
use Psp\Generator\RandomGenerator;
use Psp\Repository\Pages;
use Psp\Repository\Profiles;
use Psp\Settings;

/**
 * Main page: the password generator.
 *
 * Passwords are generated in the browser (crypto.getRandomValues) so the
 * page reacts instantly. A password is written to the history when it is
 * copied or downloaded, not on every change of a slider.
 */
final class GeneratorController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $profiles = Profiles::forUser((int) $user['id']);
        // Open with the default profile. The list itself is alphabetical,
        // so the first entry is not necessarily the default.
        $active = null;
        foreach ($profiles as $profile) {
            if ((int) $profile['is_default'] === 1) {
                $active = $profile;
                break;
            }
        }
        $active ??= $profiles[0] ?? null;
        $this->page('generator/index', [
            'profiles' => $profiles,
            'options'  => $active['options'] ?? Options::defaults(),
            'activeId' => (int) ($active['id'] ?? 0),
        ] + self::shared());
    }

    /**
     * Public generator (optional, switched on by the admin; only while the
     * imprint has content). Runs completely in the browser: no profiles,
     * nothing is stored, no cookie.
     */
    public function publicIndex(): void
    {
        if (!self::publicEnabled()) {
            ErrorController::show(404);
        }
        $this->publicPage('generator/index', [
            'public'    => true,
            'title'     => 'public.title',
            'profiles'  => [],
            // Starting options: the system profile (admins change it under Profiles).
            'options'   => Profiles::systemOptions(),
            'activeId'  => 0,
            'mainClass' => 'wide',
            'hideVersion' => true,
        ] + self::shared());
    }

    public static function publicEnabled(): bool
    {
        return Settings::bool('public_generator') && Pages::hasContent(Pages::IMPRINT);
    }

    /** @return array<string, mixed> view data used by both generator pages */
    private static function shared(): array
    {
        return [
            'scripts'  => ['js/generator.js', 'js/generator-page.js'],
            'limits'   => [
                'minLength' => Options::MIN_LENGTH,
                'maxLength' => Options::MAX_LENGTH,
                'maxCount'  => Options::MAX_WEB_COUNT,
                'minWords'  => Options::MIN_WORDS,
                'maxWords'  => Options::MAX_WORDS,
            ],
            'wordlists' => Wordlist::languages(),
            'wordlist'  => Wordlist::resolve(''),
            'charsets' => [
                'lower'     => RandomGenerator::LOWER,
                'upper'     => RandomGenerator::UPPER,
                'digits'    => RandomGenerator::DIGITS,
                'symbols'   => RandomGenerator::SYMBOLS,
                'ambiguous' => RandomGenerator::AMBIGUOUS,
            ],
        ];
    }
}
