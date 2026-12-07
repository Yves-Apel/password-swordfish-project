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

use Psp\Auth;
use Psp\Generator\Options;
use Psp\Generator\Passwords;
use Psp\Generator\UuidGenerator;
use Psp\Repository\Bookmarks;
use Psp\Repository\Profiles;
use Psp\Request;
use Psp\View;
use Psp\Response;

/**
 * Saved generator settings.
 */
final class ProfileController extends Controller
{
    public function index(): void
    {
        $this->page('profiles/index', [
            'profiles' => Profiles::forUser((int) $this->user()['id']),
            'defaults' => Options::defaults(),
            'error'    => null,
            'name'     => '',
            'short'    => '',
        ]);
    }

    /** Admins: share an own profile with everybody. */
    public function share(int $id): void
    {
        $this->requireAdmin();
        $profile = Profiles::find((int) $this->user()['id'], $id) ?? ErrorController::show(404);
        $error = Profiles::share((int) $this->user()['id'], $id);
        $error !== null
            ? $this->back('/profiles', 'error', $error, ['name' => $profile['name']])
            : $this->back('/profiles', 'success', 'profiles.shared_done', ['name' => $profile['name']]);
    }

    /** Admins: turn a shared profile back into their own. */
    public function unshare(int $id): void
    {
        $this->requireAdmin();
        $profile = Profiles::find((int) $this->user()['id'], $id) ?? ErrorController::show(404);
        $error = Profiles::unshare((int) $this->user()['id'], $id);
        $error !== null
            ? $this->back('/profiles', 'error', $error, ['name' => $profile['name']])
            : $this->back('/profiles', 'success', 'profiles.unshared_done', ['name' => $profile['name']]);
    }

    /** Copies a shared profile into the user's own profiles. */
    public function copy(int $id): void
    {
        $result = Profiles::copy((int) $this->user()['id'], $id) ?? ErrorController::show(404);
        $this->back('/profiles', 'success', 'profiles.copied', ['name' => $result[1]]);
    }

    public function create(): void
    {
        $userId = (int) $this->user()['id'];
        $name = $this->name();
        $short = $this->short();
        $options = $this->options();
        $error = $this->error($userId, $name, $short, $options);
        if ($error !== null) {
            $this->page('profiles/index', [
                'profiles' => Profiles::forUser($userId),
                'defaults' => $options,
                'error'    => $error,
                'name'     => $name,
                'short'    => $short,
            ], 422);
        }
        Profiles::create($this->user(), $name, $options, Request::postBool('is_default'), $short);
        $back = Request::post('return') === 'generator' ? '/' : '/profiles';
        $this->back($back, 'success', 'profiles.created', ['name' => $name]);
    }

    public function edit(int $id): void
    {
        $profile = Profiles::find((int) $this->user()['id'], $id) ?? ErrorController::show(404);
        if ($profile['shared'] === 1) {
            $this->requireAdmin();
        }
        $this->page('profiles/edit', ['profile' => $profile, 'error' => null]);
    }

    public function update(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $profile = Profiles::find($userId, $id) ?? ErrorController::show(404);
        $shared = $profile['shared'] === 1;
        if ($shared) {
            $this->requireAdmin();
        }
        $name = $this->name();
        $short = $this->short();
        $options = $this->options();
        $error = $this->error($shared ? null : $userId, $name, $short, $options, $id);
        if ($error !== null) {
            $profile['name'] = $name;
            $profile['short'] = $short;
            $profile['options'] = $options;
            $this->page('profiles/edit', ['profile' => $profile, 'error' => $error], 422);
        }
        $shared
            ? Profiles::updateShared($id, $name, $options, $short)
            : Profiles::update($userId, $id, $name, $options, $short);
        $this->back('/profiles', 'success', 'profiles.updated', ['name' => $name]);
    }

    public function makeDefault(int $id): void
    {
        Profiles::makeDefault((int) $this->user()['id'], $id);
        $back = Request::post('return') === 'generator' ? '/' : '/profiles';
        $this->back($back, 'success', 'profiles.default_set');
    }

    public function delete(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $profile = Profiles::find($userId, $id);
        if ($profile !== null && $profile['shared'] === 1) {
            // Shared: admins only; bookmarks of all users fall back to their default.
            $this->requireAdmin();
            Profiles::deleteShared($id)
                ? $this->back('/profiles', 'success', 'profiles.deleted')
                : $this->back('/profiles', 'error', 'profiles.error_system');
        }
        $deletable = $profile !== null && ((int) $profile['is_default'] === 0 || Profiles::countFor($userId) === 1);
        if ($deletable) {
            // Linked bookmarks fall back to the default profile.
            Bookmarks::profileDeleted($userId, $id);
        }
        $ok = $deletable && Profiles::delete($userId, $id);
        $ok
            ? $this->back('/profiles', 'success', 'profiles.deleted')
            : $this->back('/profiles', 'error', 'profiles.error_delete_default');
    }

    private function name(): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', Request::post('name'))), 0, 60);
    }

    /** Optional short name for mail commands, e.g. "my20". */
    private function short(): string
    {
        return mb_substr(mb_strtolower(trim(Request::post('short'))), 0, 40);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return Options::normalize([
            'length'      => Request::post('length'),
            'lower'       => Request::postBool('lower'),
            'upper'       => Request::postBool('upper'),
            'digits'      => Request::postBool('digits'),
            'symbols'     => Request::postBool('symbols'),
            'unambiguous' => Request::postBool('unambiguous'),
            'count'       => Request::post('count', '1'),
            'mode'        => Request::post('mode'),
            'words'       => Request::post('words'),
            'separator'   => Request::postRaw('separator'),
            'capitalize'  => Request::postBool('capitalize'),
            'number'      => Request::postBool('number'),
            'wordlist'    => Request::post('wordlist'),
            'uuid_version' => Request::post('uuid_version'),
            'uuid_upper'  => Request::postBool('uuid_upper'),
        ]);
    }

    private function requireAdmin(): void
    {
        if (!Auth::isAdmin()) {
            ErrorController::show(403);
        }
    }

    /**
     * @param int|null $userId owner, or null for a shared profile
     * @param array<string, mixed> $options
     */
    private function error(?int $userId, string $name, string $short, array $options, int $exceptId = 0): ?string
    {
        if (!Options::hasClass($options)) {
            return 'profiles.error_no_class';
        }
        if ($name === '') {
            return 'profiles.error_name';
        }
        if (Profiles::nameTaken($userId, $name, $exceptId)) {
            return 'profiles.error_taken';
        }
        if ($short !== '') {
            $shortError = Profiles::shortError($short);
            if ($shortError !== null) {
                return $shortError;
            }
            if (Profiles::nameTaken($userId, $short, $exceptId)) {
                return 'profiles.error_short_taken';
            }
        }
        return null;
    }

    /**
     * Short description of options, e.g. "16 Zeichen · abc · ABC · 123 ·
     * 101 Bit" (used in the profile and bookmark lists).
     *
     * @param array<string, mixed> $o
     */
    public static function summary(array $o): string
    {
        if ($o['mode'] === 'uuid') {
            $parts = [View::t('profiles.summary_uuid', ['v' => UuidGenerator::version($o)])];
            if (!empty($o['uuid_upper'])) {
                $parts[] = 'A–F';
            }
        } elseif ($o['mode'] === 'memorable') {
            $parts = [View::t('profiles.summary_words', ['n' => $o['words']])];
            $parts[] = $o['separator'] === 'digit' ? '1' : ($o['separator'] === ' ' ? '␣' : $o['separator']);
            if (!empty($o['capitalize'])) {
                $parts[] = 'Aa';
            }
            if (!empty($o['number'])) {
                $parts[] = '+1';
            }
            if ($o['wordlist'] !== '') {
                $parts[] = strtoupper($o['wordlist']);
            }
        } else {
            $parts = [View::t('profiles.summary_length', ['n' => $o['length']])];
            foreach (['lower' => 'abc', 'upper' => 'ABC', 'digits' => '123', 'symbols' => '!#$'] as $key => $label) {
                if ($key === 'lower' ? ($o['lower'] ?? true) : !empty($o[$key])) {
                    $parts[] = $label;
                }
            }
            if (!empty($o['unambiguous'])) {
                $parts[] = View::t('profiles.summary_unambiguous');
            }
        }
        if ((int) $o['count'] > 1) {
            $parts[] = View::t('profiles.summary_count', ['n' => $o['count']]);
        }
        $parts[] = View::t('profiles.summary_bits', ['n' => self::bits($o)]);
        return implode(' · ', $parts);
    }

    /** Strength in bits, used by the templates. */
    public static function bits(array $options): int
    {
        return (int) round(Passwords::entropy($options));
    }
}
