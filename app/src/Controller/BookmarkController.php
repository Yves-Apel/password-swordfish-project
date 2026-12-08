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
use Psp\Lang;
use Psp\Repository\Bookmarks;
use Psp\Repository\Devices;
use Psp\Repository\Profiles;
use Psp\Request;
use Psp\Response;
use Psp\Session;
use Psp\Url;

/**
 * Managing bookmarks and approved devices (logged in).
 *
 * A new key is shown only once, right after creating a bookmark or
 * replacing its key; only its HMAC is stored.
 */
final class BookmarkController extends Controller
{
    /** Session slot for a link that is shown once after create / new link. */
    private const NEW_KEY = 'bookmark_new_key';

    public function index(): void
    {
        // Shown once: taken from the session right away, so reloading the
        // page neither shows the link again nor repeats the action.
        $newKey = Session::getSealed(self::NEW_KEY);
        Session::forget(self::NEW_KEY);
        $this->listPage(['newKey' => is_array($newKey) ? $newKey : null]);
    }

    public function create(): void
    {
        $userId = (int) $this->user()['id'];
        [$name, $profileId, $options, $deviceLock, $error] = $this->input($userId);
        if ($error !== null) {
            $this->listPage(['error' => $error, 'values' => [
                'name'        => $name,
                'source'      => Request::post('source'),
                'profile_id'  => Request::post('profile_id'),
                'device_lock' => Request::postBool('device_lock'),
                'options'     => $options,
            ]], 422);
        }
        [$id, $key] = Bookmarks::create($userId, $name, $profileId, $options, $deviceLock);
        $this->showKey($id, $key, $name, 'bookmarks.created');
    }

    public function edit(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        $this->page('bookmarks/edit', [
            'bookmark' => $bookmark,
            'profiles' => Profiles::forUser($userId),
            'error'    => null,
        ]);
    }

    public function update(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        [$name, $profileId, $options, $deviceLock, $error] = $this->input($userId);
        if ($error !== null) {
            $this->page('bookmarks/edit', [
                'bookmark' => $bookmark,
                'profiles' => Profiles::forUser($userId),
                'error'    => $error,
            ], 422);
        }
        Bookmarks::update($userId, $id, $name, $profileId, $options, $deviceLock);
        $this->back('/bookmarks', 'success', 'bookmarks.updated', ['name' => $name]);
    }

    public function newKey(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        $key = Bookmarks::newKey($userId, $id);
        $this->showKey($id, $key, (string) $bookmark['name'], 'bookmarks.key_replaced');
    }

    /**
     * POST /bookmarks/{id}/link: the link of a bookmark again, for copying or
     * dragging it to the bookmark bar on another computer. Only for the
     * owner, opened from the sealed key; the page itself never contains it.
     */
    public function link(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        $key = Bookmarks::key($userId, $id);
        Response::noStore();
        if ($key === null) {
            Response::json(['error' => Lang::t('bookmarks.link_unavailable')], 404);
        }
        Response::json(['url' => Url::to('/g', [], true) . '#k=' . $key, 'name' => (string) $bookmark['name']]);
    }

    public function revoke(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        Bookmarks::revoke($userId, $id);
        $this->back('/bookmarks', 'success', 'bookmarks.revoked', ['name' => $bookmark['name']]);
    }

    public function delete(int $id): void
    {
        $userId = (int) $this->user()['id'];
        $bookmark = Bookmarks::find($userId, $id) ?? ErrorController::show(404);
        Bookmarks::delete($userId, $id);
        $this->back('/bookmarks', 'success', 'bookmarks.deleted', ['name' => $bookmark['name']]);
    }

    // Devices --------------------------------------------------------------

    /** Page that approves this browser; reached from a bookmark page. */
    public function approveForm(): void
    {
        $userId = (int) $this->user()['id'];
        $this->page('bookmarks/approve', [
            'label'    => Devices::label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
            'approved' => Devices::current($userId) !== null,
            'scripts'  => ['js/bookmark-approve.js'],
        ]);
    }

    public function approve(): void
    {
        Devices::approve((int) $this->user()['id']);
        $this->flash('success', 'devices.approved');
        Response::redirect(Request::post('return') === 'bookmarks' ? '/bookmarks' : '/bookmarks/approve');
    }

    public function revokeDevice(int $id): void
    {
        Devices::revoke((int) $this->user()['id'], $id);
        $this->back('/bookmarks#devices', 'success', 'devices.revoked');
    }

    public function deleteDevice(int $id): void
    {
        Devices::delete((int) $this->user()['id'], $id);
        $this->back('/bookmarks#devices', 'success', 'devices.deleted');
    }

    // Helpers --------------------------------------------------------------

    /** @param array<string, mixed> $vars */
    private function listPage(array $vars = [], int $status = 200): never
    {
        Response::noStore();
        $userId = (int) $this->user()['id'];
        $this->page('bookmarks/index', $vars + [
            'bookmarks' => Bookmarks::forUser($userId),
            'profiles'  => Profiles::forUser($userId),
            'devices'   => Devices::forUser($userId),
            'current'   => Devices::current($userId),
            'error'     => null,
            'values'    => [],
            'newKey'    => null,
        ], $status);
    }

    /**
     * Post/Redirect/Get: the link goes into the session for exactly one
     * page view, then the browser is sent to the list. Reloading that page
     * does not create another bookmark or another link.
     */
    private function showKey(int $id, string $key, string $name, string $message): never
    {
        // Sealed: the link holds the bookmark key (Session::setSealed).
        Session::setSealed(self::NEW_KEY, [
            'id'   => $id,
            'name' => $name,
            'url'  => Url::to('/g', [], true) . '#k=' . $key,
        ]);
        $this->flash('success', $message);
        Response::redirect('/bookmarks');
    }

    /**
     * Reads the form. Settings: "default" (default profile), "profile" (a
     * profile of the user) or "fixed" (own options).
     *
     * @return array{0: string, 1: ?int, 2: ?array, 3: bool, 4: ?string}
     */
    private function input(int $userId): array
    {
        $name = mb_substr(trim((string) preg_replace('/\s+/', ' ', Request::post('name'))), 0, 60);
        $source = Request::post('source');
        $profileId = null;
        $options = null;
        $error = $name === '' ? 'bookmarks.error_name' : null;
        if ($source === Bookmarks::SOURCE_PROFILE) {
            $profileId = (int) Request::post('profile_id');
            if (Profiles::find($userId, $profileId) === null) {
                $error ??= 'bookmarks.error_profile';
            }
        } elseif ($source === Bookmarks::SOURCE_FIXED) {
            $options = Options::normalize([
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
            if (!Options::hasClass($options)) {
                $error ??= 'profiles.error_no_class';
            }
        }
        return [$name, $profileId, $options, Request::postBool('device_lock'), $error];
    }
}
