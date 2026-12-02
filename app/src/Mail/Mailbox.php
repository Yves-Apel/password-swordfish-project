<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Mail;

/**
 * The part of an IMAP mailbox the mail commands need. ImapClient is the
 * real implementation; tests use a mailbox in memory.
 */
interface Mailbox
{
    /** @throws ImapException */
    public function connect(string $host, int $port, string $security = 'ssl'): void;

    /** @throws ImapException */
    public function login(string $user, string $pass): void;

    /**
     * Opens a folder for reading and writing.
     *
     * @return array{exists:int, uidvalidity:int, uidnext:int}
     * @throws ImapException
     */
    public function select(string $folder): array;

    /** @return list<int> */
    public function allUids(): array;

    public function size(int $uid): ?int;

    public function fetchRaw(int $uid): ?string;

    public function deleteMessage(int $uid): void;

    public function logout(): void;
}
