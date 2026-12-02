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
 * One part of a MIME message (or the message itself).
 */
final class MimePart
{
    /** @var array<string, list<string>> header fields (lower-case name → raw values) */
    public array $headers = [];
    public string $type = 'text/plain';
    /** @var array<string,string> */
    public array $typeParams = [];
    public string $disposition = '';
    /** @var array<string,string> */
    public array $dispositionParams = [];
    public string $encoding = '7bit';
    /** Decoded content (bytes, not yet converted to UTF-8) */
    public string $body = '';
    /** @var list<MimePart> */
    public array $children = [];

    public function header(string $name): ?string
    {
        $v = $this->headers[strtolower($name)][0] ?? null;
        return $v === null ? null : $v;
    }

    public function decodedHeader(string $name): string
    {
        $v = $this->header($name);
        return $v === null ? '' : MimeParser::decodeHeader($v);
    }

    public function isMultipart(): bool
    {
        return str_starts_with($this->type, 'multipart/');
    }

    public function charset(): string
    {
        return $this->typeParams['charset'] ?? '';
    }

    public function filename(): string
    {
        $name = $this->dispositionParams['filename'] ?? $this->typeParams['name'] ?? '';
        return MimeParser::decodeHeader($name);
    }

    public function contentId(): string
    {
        $cid = trim((string)$this->header('content-id'));
        return trim($cid, '<> ');
    }

    /** Content as UTF-8 text */
    public function text(): string
    {
        return MimeParser::toUtf8($this->body, $this->charset());
    }
}
