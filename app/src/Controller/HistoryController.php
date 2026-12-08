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
use Psp\Repository\Enterprise;
use Psp\Repository\History;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Settings;

/**
 * Password history: list, reveal, mark as used, notes, delete.
 */
final class HistoryController extends Controller
{
    /** Periods offered under "Clean up history", in days. */
    private const CLEANUP_DAYS = [7, 30, 90, 180, 365];

    public function index(): void
    {
        Response::noStore();
        $user = $this->user();
        $page = max(1, (int) Request::query('page', '1'));
        $source = Request::query('source');
        $used = Request::query('used');
        $result = History::page((int) $user['id'], $page, $source, $used);
        $lastPage = max(1, (int) ceil($result['total'] / History::PER_PAGE));
        if ($page > $lastPage) {
            // e.g. after deleting everything on the last page
            $page = $lastPage;
            $result = History::page((int) $user['id'], $page, $source, $used);
        }
        $this->page('history/index', [
            'batches'      => $result['batches'],
            'total'        => $result['total'],
            'page'         => $page,
            'pages'        => max(1, (int) ceil($result['total'] / History::PER_PAGE)),
            'source'       => in_array($source, History::SOURCES, true) ? $source : '',
            'used'         => in_array($used, ['used', 'unused'], true) ? $used : '',
            'notesEnabled' => Settings::bool('notes_enabled'),
            'retention'    => Settings::int('retention_days'),
            'autoReveal'   => (int) ($user['show_passwords'] ?? 0) === 1,
            'cleanup'      => $this->cleanupInfo((int) $user['id']),
            'rescue'       => Users::pendingRescue((int) $user['id']),
        ]);
    }

    /** Deletes the entries ticked in the list (whole groups). */
    public function deleteSelected(): void
    {
        $ids = Request::postIds('ids', History::PER_PAGE * 5);
        if ($ids === []) {
            $this->back($this->returnTo(), 'info', 'history.bulk.none');
        }
        $deleted = History::deleteSelected((int) $this->user()['id'], $ids);
        $this->back($this->returnTo(), 'success', $this->deletedKey($deleted), ['count' => $deleted]);
    }

    /** Deletes every entry that matches the active filter (all pages). */
    public function deleteFiltered(): void
    {
        $source = Request::post('source');
        $used = Request::post('used_filter');
        $source = in_array($source, History::SOURCES, true) ? $source : '';
        $used = in_array($used, ['used', 'unused'], true) ? $used : '';
        if ($source === '' && $used === '') {
            // Without a filter this would delete everything; that has its
            // own action with a typed confirmation.
            $this->back($this->returnTo(), 'error', 'history.bulk.no_filter');
        }
        $deleted = History::deleteFiltered((int) $this->user()['id'], $source, $used);
        $this->back('/history', 'success', $this->deletedKey($deleted), ['count' => $deleted]);
    }

    /** Cleanup: the passwords marked as used (not the rest of their group). */
    public function cleanupUsed(): void
    {
        $deleted = History::deleteUsedItems((int) $this->user()['id']);
        $this->back('/history', 'success', match ($deleted) {
            0       => 'history.bulk.deleted_none',
            1       => 'history.cleanup.used_deleted_one',
            default => 'history.cleanup.used_deleted',
        }, ['count' => $deleted]);
    }

    /** Cleanup: entries older than the chosen period. */
    public function cleanupOlder(): void
    {
        $days = (int) Request::post('days');
        if (!in_array($days, self::CLEANUP_DAYS, true)) {
            $this->back('/history', 'error', 'history.cleanup.invalid');
        }
        $deleted = History::deleteOlderThan((int) $this->user()['id'], $days);
        $this->back('/history', 'success', $this->deletedKey($deleted), ['count' => $deleted]);
    }

    /** Cleanup: the whole history, after typing the confirmation word. */
    /** Deletes the old entries that wait for a rescue by a super admin. */
    public function discardRescue(): void
    {
        $deleted = Enterprise::discardRescue((int) $this->user()['id']);
        $this->back('/history', 'success', 'history.rescue_discarded', ['count' => $deleted]);
    }

    public function cleanupAll(): void
    {
        $word = mb_strtolower(Lang::t('history.cleanup.all_word'));
        if (mb_strtolower(Request::post('confirm_word')) !== $word) {
            $this->back('/history', 'error', 'history.cleanup.all_mismatch', ['word' => Lang::t('history.cleanup.all_word')]);
        }
        $deleted = History::deleteAll((int) $this->user()['id']);
        $this->back('/history', 'success', $this->deletedKey($deleted), ['count' => $deleted]);
    }

    /**
     * Counts for the cleanup card. Periods at or beyond the automatic
     * deletion set by the admin are left out (nothing would be older).
     *
     * @return array{total: int, used: int, older: array<int, int>}
     */
    private function cleanupInfo(int $userId): array
    {
        $retention = Settings::int('retention_days');
        $older = [];
        foreach (self::CLEANUP_DAYS as $days) {
            if ($retention > 0 && $days >= $retention) {
                continue;
            }
            $older[$days] = History::countOlderThan($userId, $days);
        }
        return [
            'total' => History::count($userId),
            'used'  => History::countUsedItems($userId),
            'older' => $older,
        ];
    }

    private function deletedKey(int $count): string
    {
        return match ($count) {
            0       => 'history.bulk.deleted_none',
            1       => 'history.bulk.deleted_one',
            default => 'history.bulk.deleted',
        };
    }

    /** JSON: stores passwords copied or downloaded on the generator page. */
    public function store(): void
    {
        $user = $this->user();
        $data = Request::json();
        $passwords = $data['passwords'] ?? null;
        if (!is_array($passwords) || $passwords === [] || count($passwords) > Options::MAX_WEB_COUNT) {
            Response::json(['error' => 'invalid'], 422);
        }
        $clean = [];
        foreach ($passwords as $password) {
            if (!is_string($password) || $password === '' || strlen($password) > History::MAX_PASSWORD_LENGTH) {
                Response::json(['error' => 'invalid'], 422);
            }
            $clean[] = $password;
        }
        if (History::webCountSince((int) $user['id'], 86400) + count($clean) > History::WEB_DAY_LIMIT) {
            Response::json(['error' => 'limit'], 429);
        }
        $id = History::add($user, 'web', $clean);
        Response::json(['ok' => true, 'batch' => $id]);
    }

    /** JSON: decrypts one password (and its note) for the owner. */
    public function reveal(int $id): void
    {
        $user = $this->user();
        $result = History::reveal($user, $this->secret(), $id);
        if ($result === null) {
            Response::json(['error' => 'not_found'], 404);
        }
        if ($result['password'] === null) {
            Response::json(['error' => 'unreadable'], 409);
        }
        Response::json(['password' => $result['password'], 'note' => $result['note']]);
    }

    /** JSON: decrypts all passwords of one request (copy all, download, show all). */
    public function revealBatch(int $id): void
    {
        $items = History::revealBatch($this->user(), $this->secret(), $id);
        if ($items === null) {
            Response::json(['error' => 'not_found'], 404);
        }
        foreach ($items as $item) {
            if ($item['password'] === null) {
                Response::json(['error' => 'unreadable'], 409);
            }
        }
        Response::json(['items' => $items]);
    }

    public function used(int $id): void
    {
        $user = $this->user();
        $used = Request::postBool('used');
        $ok = History::setUsed((int) $user['id'], $id, $used);
        if (Request::header('Accept') === 'application/json') {
            Response::json(['ok' => $ok, 'used' => $used], $ok ? 200 : 404);
        }
        Response::redirect($this->returnTo());
    }

    public function note(int $id): void
    {
        if (!Settings::bool('notes_enabled')) {
            ErrorController::show(404);
        }
        $note = mb_substr(Request::post('note'), 0, 500);
        History::setNote($this->user(), $id, $note);
        $this->back($this->returnTo(), 'success', 'history.note_saved');
    }

    public function delete(int $id): void
    {
        History::deleteBatch((int) $this->user()['id'], $id);
        $this->back($this->returnTo(), 'success', 'history.deleted');
    }

    /** Keeps page and filters after a form action. */
    private function returnTo(): string
    {
        $query = array_filter([
            'page'   => (int) Request::post('page', '1') > 1 ? Request::post('page') : '',
            'source' => Request::post('source'),
            'used'   => Request::post('used_filter'),
        ]);
        return '/history' . ($query !== [] ? '?' . http_build_query($query) : '');
    }
}
