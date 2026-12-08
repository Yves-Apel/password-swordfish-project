<?php
/**
 * Password Swordfish Project
 *
 * Adapted from the author's earlier project "Mailhub" (same author).
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Mail;

/**
 * Small IMAP client for the system mailbox.
 *
 * - Connects only with encryption (SSL/TLS on port 993 or STARTTLS on port 143).
 * - Reading uses EXAMINE and BODY.PEEK, so the seen flag stays unchanged;
 *   select() opens a folder for writing, to delete processed messages.
 * - Needs no PHP IMAP extension (plain sockets).
 */
final class ImapClient implements Mailbox
{
    /** @var resource|null */
    private $sock = null;
    private int $tagNo = 0;
    private array $capabilities = [];
    private int $timeout;
    private int $maxLiteral;

    public function __construct(int $timeout = 60, int $maxLiteralBytes = 160 * 1024 * 1024)
    {
        $this->timeout = $timeout;
        $this->maxLiteral = $maxLiteralBytes;
    }

    public function __destruct()
    {
        if ($this->sock) {
            @fclose($this->sock);
        }
    }

    /**
     * @param string $security 'ssl' (port 993) or 'tls' (STARTTLS, port 143)
     */
    public function connect(string $host, int $port, string $security = 'ssl'): void
    {
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);
        $scheme = $security === 'ssl' ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("$scheme://$host:$port", $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new ImapException(self::msg('Connection to {host}:{port} failed: {err}', [
                'host' => $host, 'port' => $port, 'err' => $errstr ?: self::msg('timeout or certificate error'),
            ]));
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;

        $greeting = $this->readLine();
        if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
            throw new ImapException(self::msg('Unexpected greeting from the IMAP server.'));
        }

        if ($security === 'tls') {
            $this->command('STARTTLS');
            // Anything after the answer to STARTTLS was sent before the
            // encryption started; it must not be read as if it came through
            // it (someone in between could insert answers). Abort instead,
            // like PHPMailer since 7.4.0 for SMTP.
            $meta = stream_get_meta_data($this->sock);
            if ((int) ($meta['unread_bytes'] ?? 0) > 0) {
                throw new ImapException(self::msg('Unexpected data before the encryption started; connection aborted.'));
            }
            $ok = @stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
            if ($ok !== true) {
                throw new ImapException(self::msg('STARTTLS encryption could not be established.'));
            }
        } elseif ($security !== 'ssl') {
            throw new ImapException(self::msg('Unencrypted connections are not allowed.'));
        }
        $this->loadCapabilities();
    }

    private function loadCapabilities(): void
    {
        $res = $this->command('CAPABILITY');
        foreach ($res['untagged'] as $u) {
            if (preg_match('/^\* CAPABILITY (.+)$/i', $u['text'], $m)) {
                $this->capabilities = array_map('strtoupper', preg_split('/\s+/', trim($m[1])) ?: []);
            }
        }
    }

    public function login(string $user, string $pass): void
    {
        if (in_array('LOGINDISABLED', $this->capabilities, true)) {
            throw new ImapException(self::msg('The server does not allow LOGIN.'));
        }
        try {
            $this->commandWithStrings('LOGIN', [$user, $pass]);
        } catch (ImapException $e) {
            throw new ImapException(self::msg('Login failed. Check user name and password (some providers need a separate password for mail programs).'));
        }
        $this->loadCapabilities();
    }

    /**
     * Opens a folder read-only.
     * @return array{exists:int, uidvalidity:int, uidnext:int}
     */
    public function examine(string $folder): array
    {
        $res = $this->commandWithStrings('EXAMINE', [self::encodeFolder($folder)]);
        $info = ['exists' => 0, 'uidvalidity' => 0, 'uidnext' => 0];
        foreach ($res['untagged'] as $u) {
            $line = $u['text'];
            if (preg_match('/^\* (\d+) EXISTS/i', $line, $m)) {
                $info['exists'] = (int)$m[1];
            } elseif (preg_match('/UIDVALIDITY (\d+)/i', $line, $m)) {
                $info['uidvalidity'] = (int)$m[1];
            } elseif (preg_match('/UIDNEXT (\d+)/i', $line, $m)) {
                $info['uidnext'] = (int)$m[1];
            }
        }
        return $info;
    }

    /** UIDs greater than $lastUid, ascending */
    public function uidsAbove(int $lastUid): array
    {
        $res = $this->command('UID SEARCH UID ' . ($lastUid + 1) . ':*');
        $uids = array_filter($this->parseSearch($res), fn(int $u) => $u > $lastUid);
        sort($uids, SORT_NUMERIC);
        return array_values(array_unique($uids));
    }

    /** UIDs since a date (for a rebuild after a UIDVALIDITY change) */
    public function uidsSince(\DateTimeInterface $date): array
    {
        $res = $this->command('UID SEARCH SINCE ' . $date->format('j-M-Y'));
        $uids = $this->parseSearch($res);
        sort($uids, SORT_NUMERIC);
        return array_values(array_unique($uids));
    }

    /** Highest existing UID (0 for an empty folder) */
    public function maxUid(): int
    {
        $res = $this->command('UID SEARCH ALL');
        $uids = $this->parseSearch($res);
        return $uids ? max($uids) : 0;
    }

    private function parseSearch(array $res): array
    {
        $uids = [];
        foreach ($res['untagged'] as $u) {
            if (preg_match('/^\* SEARCH\s*(.*)$/i', $u['text'], $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $n) {
                    if (ctype_digit($n)) {
                        $uids[] = (int)$n;
                    }
                }
            }
        }
        return $uids;
    }

    /** Size of a message in bytes, null if it does not exist (any more) */
    public function size(int $uid): ?int
    {
        $res = $this->command("UID FETCH $uid (UID RFC822.SIZE)");
        foreach ($res['untagged'] as $u) {
            if ($this->fetchMatchesUid($u['text'], $uid) && preg_match('/RFC822\.SIZE (\d+)/i', $u['text'], $m)) {
                return (int)$m[1];
            }
        }
        return null;
    }

    /** Complete raw message (without changing the seen flag) */
    public function fetchRaw(int $uid): ?string
    {
        return $this->fetchSection($uid, 'BODY.PEEK[]');
    }

    /** Only the header of the message */
    public function fetchHeader(int $uid): ?string
    {
        return $this->fetchSection($uid, 'BODY.PEEK[HEADER]');
    }

    private function fetchSection(int $uid, string $item): ?string
    {
        $res = $this->command("UID FETCH $uid (UID $item)");
        foreach ($res['untagged'] as $u) {
            if ($this->fetchMatchesUid($u['text'], $uid) && isset($u['literals'][0])) {
                return $u['literals'][0];
            }
        }
        return null;
    }

    private function fetchMatchesUid(string $text, int $uid): bool
    {
        return (bool)preg_match('/^\* \d+ FETCH .*\bUID ' . $uid . '\b/is', $text);
    }

    // ------------------------------------------------------------------
    // Writing commands
    // ------------------------------------------------------------------

    public function hasCapability(string $cap): bool
    {
        return in_array(strtoupper($cap), $this->capabilities, true);
    }

    /**
     * Opens a folder for reading AND writing (to delete processed messages).
     * @return array{exists:int, uidvalidity:int, uidnext:int}
     */
    public function select(string $folder): array
    {
        $res = $this->commandWithStrings('SELECT', [self::encodeFolder($folder)]);
        $info = ['exists' => 0, 'uidvalidity' => 0, 'uidnext' => 0];
        foreach ($res['untagged'] as $u) {
            $line = $u['text'];
            if (preg_match('/^\* (\d+) EXISTS/i', $line, $m)) {
                $info['exists'] = (int)$m[1];
            } elseif (preg_match('/UIDVALIDITY (\d+)/i', $line, $m)) {
                $info['uidvalidity'] = (int)$m[1];
            } elseif (preg_match('/UIDNEXT (\d+)/i', $line, $m)) {
                $info['uidnext'] = (int)$m[1];
            }
        }
        return $info;
    }

    /** All UIDs of the open folder */
    public function allUids(): array
    {
        $uids = $this->parseSearch($this->command('UID SEARCH ALL'));
        sort($uids, SORT_NUMERIC);
        return array_values(array_unique($uids));
    }

    /** Flags a message as deleted and removes it for good */
    public function deleteMessage(int $uid): void
    {
        $this->command("UID STORE $uid +FLAGS.SILENT (\\Deleted)");
        if ($this->hasCapability('UIDPLUS')) {
            $this->command("UID EXPUNGE $uid");
        } else {
            $this->command('EXPUNGE');
        }
    }

    /**
     * Stores a complete message in a folder (e.g. "Sent").
     */
    public function append(string $folder, string $message, array $flags = ['\\Seen']): void
    {
        $message = preg_replace("/\r?\n/", "\r\n", $message) ?? $message;
        $tag = $this->nextTag();
        $flagStr = $flags ? ' (' . implode(' ', $flags) . ')' : '';
        $folderArg = '"' . addcslashes(self::encodeFolder($folder), '"\\') . '"';
        $this->write($tag . ' APPEND ' . $folderArg . $flagStr . ' {' . strlen($message) . "}\r\n");
        $this->waitContinuation($tag);
        $this->write($message . "\r\n");
        $this->readResponse($tag);
    }

    /**
     * Lists all folders with their attributes (\\Sent, \\Junk, …).
     * @return list<array{name:string, flags:list<string>}>
     */
    public function listFolders(): array
    {
        $res = $this->command('LIST "" "*"');
        $out = [];
        foreach ($res['untagged'] as $u) {
            if (!preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', $u['text'], $m)) {
                continue;
            }
            $name = trim($m[2]);
            if ($name === '{LITERAL}' && isset($u['literals'][0])) {
                $name = $u['literals'][0];
            } elseif (strlen($name) >= 2 && $name[0] === '"' && str_ends_with($name, '"')) {
                $name = stripcslashes(substr($name, 1, -1));
            }
            $decoded = str_contains($name, '&') ? mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP') : $name;
            $out[] = ['name' => $decoded, 'flags' => preg_split('/\s+/', trim($m[1])) ?: []];
        }
        return $out;
    }

    /** Finds the sent folder (via \\Sent or common names) */
    public function findSentFolder(): ?string
    {
        $folders = $this->listFolders();
        foreach ($folders as $f) {
            if (in_array('\\Sent', $f['flags'], true)) {
                return $f['name'];
            }
        }
        $names = ['Sent', 'Gesendet', 'Gesendete Objekte', 'Gesendete Elemente', 'Sent Items', 'Sent Messages', 'INBOX.Sent', 'INBOX/Sent', 'INBOX.Gesendet', 'Envoyés'];
        $lower = [];
        foreach ($folders as $f) {
            $lower[mb_strtolower($f['name'])] = $f['name'];
        }
        foreach ($names as $n) {
            if (isset($lower[mb_strtolower($n)])) {
                return $lower[mb_strtolower($n)];
            }
        }
        return null;
    }

    /** Finds the spam folder (via \\Junk or common names) */
    public function findJunkFolder(): ?string
    {
        $folders = $this->listFolders();
        foreach ($folders as $f) {
            if (in_array('\\Junk', $f['flags'], true)) {
                return $f['name'];
            }
        }
        foreach ($folders as $f) {
            if (preg_match('/^(INBOX[.\/])?(spam|junk|junk-e-mail|spamverdacht)$/i', $f['name'])) {
                return $f['name'];
            }
        }
        return null;
    }

    public function logout(): void
    {
        if ($this->sock) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
                // ignore
            }
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    // ------------------------------------------------------------------
    // Protocol internals
    // ------------------------------------------------------------------

    /** Sends a command with string arguments (quoted or as a literal). */
    private function commandWithStrings(string $cmd, array $args): array
    {
        $tag = $this->nextTag();
        $line = $tag . ' ' . $cmd;
        foreach ($args as $arg) {
            if (preg_match('/^[\x20-\x7e]*$/', $arg)) {
                $line .= ' "' . addcslashes($arg, '"\\') . '"';
            } else {
                // Literal: send {length}, wait for "+", then the data
                $line .= ' {' . strlen($arg) . '}';
                $this->write($line . "\r\n");
                $this->waitContinuation($tag);
                $line = $arg;
            }
        }
        $this->write($line . "\r\n");
        return $this->readResponse($tag);
    }

    private function command(string $cmd): array
    {
        $tag = $this->nextTag();
        $this->write($tag . ' ' . $cmd . "\r\n");
        return $this->readResponse($tag);
    }

    private function nextTag(): string
    {
        return sprintf('MK%04d', ++$this->tagNo);
    }

    private function waitContinuation(string $tag): void
    {
        while (true) {
            $line = $this->readLine();
            if (str_starts_with($line, '+')) {
                return;
            }
            if (str_starts_with($line, $tag . ' ')) {
                throw new ImapException(self::msg('The server rejected the command.'));
            }
        }
    }

    private function write(string $data): void
    {
        if (!$this->sock) {
            throw new ImapException(self::msg('No connection to the IMAP server.'));
        }
        $len = strlen($data);
        $done = 0;
        while ($done < $len) {
            $n = @fwrite($this->sock, substr($data, $done));
            if ($n === false || $n === 0) {
                throw new ImapException(self::msg('Sending to the IMAP server failed.'));
            }
            $done += $n;
        }
    }

    private function readLine(): string
    {
        if (!$this->sock) {
            throw new ImapException(self::msg('No connection to the IMAP server.'));
        }
        $line = fgets($this->sock);
        if ($line === false) {
            $meta = stream_get_meta_data($this->sock);
            throw new ImapException(!empty($meta['timed_out'])
                ? self::msg('Timeout while waiting for the IMAP server.')
                : self::msg('Connection to the IMAP server was interrupted.'));
        }
        // Join long lines (without line end)
        while (!str_ends_with($line, "\n")) {
            $more = fgets($this->sock);
            if ($more === false) {
                break;
            }
            $line .= $more;
        }
        return $line;
    }

    private function readBytes(int $n): string
    {
        if ($n > $this->maxLiteral) {
            throw new ImapException(self::msg('Message is too large to process.'));
        }
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->sock, min(1048576, $n - strlen($buf)));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->sock);
                if (!empty($meta['timed_out']) || feof($this->sock)) {
                    throw new ImapException(self::msg('Connection interrupted while downloading the message.'));
                }
                continue;
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    /**
     * Reads responses up to the tagged completion line.
     * @return array{untagged: list<array{text:string, literals:list<string>}>, status:string}
     */
    private function readResponse(string $tag): array
    {
        $untagged = [];
        while (true) {
            $line = $this->readLine();
            $text = '';
            $literals = [];
            // Read literals {n} at the line end and continue the line
            while (preg_match('/\{(\d+)\+?\}\r?\n$/', $line, $m)) {
                $text .= substr($line, 0, -strlen($m[0])) . '{LITERAL}';
                $literals[] = $this->readBytes((int)$m[1]);
                $line = $this->readLine();
            }
            $text .= rtrim($line, "\r\n");

            if (str_starts_with($text, $tag . ' ')) {
                $rest = substr($text, strlen($tag) + 1);
                if (stripos($rest, 'OK') === 0) {
                    return ['untagged' => $untagged, 'status' => $rest];
                }
                throw new ImapException(self::msg('IMAP error: {msg}', ['msg' => mb_substr($rest, 0, 200)]));
            }
            if (str_starts_with($text, '* BYE') && !str_contains($tag, 'LOGOUT')) {
                // Server closes the connection; a tagged response may still follow
                $untagged[] = ['text' => $text, 'literals' => $literals];
                continue;
            }
            $untagged[] = ['text' => $text, 'literals' => $literals];
        }
    }

    /** Converts a folder name to modified UTF-7 (RFC 3501) */
    public static function encodeFolder(string $folder): string
    {
        if (preg_match('/^[\x20-\x7e]*$/', $folder) && !str_contains($folder, '&')) {
            return $folder;
        }
        return mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8');
    }

    /** Fills {placeholders} in an English technical message. */
    private static function msg(string $text, array $params = []): string
    {
        foreach ($params as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }
        return $text;
    }
}
