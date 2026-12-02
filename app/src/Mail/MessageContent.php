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
 * Evaluates a parsed message: main content (HTML/text),
 * embedded images, attachments and special cases (encrypted/signed).
 */
final class MessageContent
{
    public string $html = '';
    public string $text = '';
    /** @var list<array{cid:string, name:string, type:string, data:string}> */
    public array $inline = [];
    /** @var list<array{name:string, type:string, data:string}> */
    public array $attachments = [];
    public bool $encrypted = false;
    public bool $signed = false;

    private MimePart $root;

    public function __construct(MimePart $root)
    {
        $this->root = $root;
        $this->walk($root, false);
        if ($this->html === '' && $this->text !== '') {
            $this->html = self::textToHtml($this->text);
        }
        if ($this->text === '' && $this->html !== '') {
            $this->text = self::htmlToText($this->html);
        }
    }

    public static function fromRaw(string $raw): self
    {
        return new self(MimeParser::parse($raw));
    }

    public function root(): MimePart
    {
        return $this->root;
    }

    private function walk(MimePart $p, bool $inRelated): void
    {
        $type = $p->type;

        if ($type === 'multipart/encrypted' || ($type === 'application/pkcs7-mime' && !str_contains(strtolower($p->typeParams['smime-type'] ?? 'enveloped-data'), 'signed'))) {
            $this->encrypted = true;
            return;
        }

        if ($p->isMultipart()) {
            switch ($type) {
                case 'multipart/alternative':
                    $this->handleAlternative($p, $inRelated);
                    return;
                case 'multipart/related':
                    $this->handleRelated($p);
                    return;
                case 'multipart/signed':
                    $this->signed = true;
                    foreach ($p->children as $i => $c) {
                        if ($i > 0 && preg_match('#^application/(pkcs7-signature|x-pkcs7-signature|pgp-signature)$#', $c->type)) {
                            continue; // do not show the signature as an attachment
                        }
                        $this->walk($c, $inRelated);
                    }
                    return;
                default: // mixed, report, digest, …
                    foreach ($p->children as $c) {
                        $this->walk($c, $inRelated);
                    }
                    return;
            }
        }

        $this->handleLeaf($p, $inRelated);
    }

    private function handleAlternative(MimePart $p, bool $inRelated): void
    {
        // Prefer the last (richest) alternative with HTML
        $htmlChild = null;
        $textChild = null;
        foreach ($p->children as $c) {
            if ($c->type === 'text/plain' && $textChild === null) {
                $textChild = $c;
            } elseif ($c->type === 'text/html' || $c->type === 'multipart/related' || $c->type === 'multipart/mixed') {
                $htmlChild = $c;
            }
        }
        if ($htmlChild !== null) {
            if ($textChild !== null && $this->text === '') {
                $this->text = $textChild->text();
            }
            $this->walk($htmlChild, $inRelated);
        } elseif ($textChild !== null) {
            $this->handleLeaf($textChild, $inRelated);
        } elseif ($p->children) {
            $this->walk(end($p->children), $inRelated);
        }
    }

    private function handleRelated(MimePart $p): void
    {
        if (!$p->children) {
            return;
        }
        // Root part: via the start parameter or the first part
        $rootIndex = 0;
        $start = trim($p->typeParams['start'] ?? '', '<> ');
        if ($start !== '') {
            foreach ($p->children as $i => $c) {
                if ($c->contentId() === $start) {
                    $rootIndex = $i;
                    break;
                }
            }
        }
        foreach ($p->children as $i => $c) {
            $this->walk($c, $i !== $rootIndex);
        }
    }

    private function handleLeaf(MimePart $p, bool $inRelated): void
    {
        $type = $p->type;
        $filename = $p->filename();
        $isAttachment = $p->disposition === 'attachment' || ($filename !== '' && !in_array($type, ['text/plain', 'text/html'], true));

        // Forwarded message as an .eml attachment
        if ($type === 'message/rfc822' || $type === 'message/global') {
            $inner = MimeParser::parse($p->body);
            $subj = trim($inner->decodedHeader('subject'));
            $name = $filename !== '' ? $filename : (($subj !== '' ? $subj : self::msg('message')) . '.eml');
            $this->attachments[] = ['name' => self::safeName($name, 'nachricht.eml'), 'type' => 'message/rfc822', 'data' => $p->body];
            return;
        }

        // Embedded resource (image with Content-ID)
        $cid = $p->contentId();
        if ($cid !== '' && ($inRelated || ($p->disposition === 'inline' && str_starts_with($type, 'image/')))) {
            $this->inline[] = [
                'cid' => $cid,
                'name' => self::safeName($filename, 'bild'),
                'type' => $type,
                'data' => $p->body,
            ];
            return;
        }

        if (!$isAttachment && $type === 'text/html') {
            $html = $p->text();
            $this->html = $this->html === '' ? $html : $this->html . '<hr>' . $html;
            return;
        }
        if (!$isAttachment && $type === 'text/plain') {
            $txt = $p->text();
            if ($this->html !== '') {
                $this->html .= self::textToHtml($txt);
            }
            $this->text = $this->text === '' ? $txt : $this->text . "\n\n" . $txt;
            return;
        }
        if (!$isAttachment && in_array($type, ['text/calendar', 'text/enriched'], true)) {
            $isAttachment = true;
        }

        $default = 'anhang';
        if (preg_match('#^image/(\w+)#', $type, $m)) {
            $default = 'bild.' . $m[1];
        } elseif ($type === 'text/calendar') {
            $default = 'termin.ics';
        }
        $this->attachments[] = [
            'name' => self::safeName($filename, $default),
            'type' => $type,
            'data' => $p->body,
        ];
    }

    public static function safeName(string $name, string $fallback): string
    {
        $name = trim(str_replace(["\r", "\n", "\0", '/', '\\'], ' ', $name));
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;
        if ($name === '') {
            $name = $fallback;
        }
        return mb_substr($name, 0, 150);
    }

    public static function textToHtml(string $text): string
    {
        $esc = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Make links clickable
        $esc = preg_replace('~(https?://[^\s<>"\']+)~i', '<a href="$1">$1</a>', $esc) ?? $esc;
        return '<div style="white-space:pre-wrap;word-wrap:break-word;font-family:inherit">' . $esc . '</div>';
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('~<(script|style|head)\b[^>]*>.*?</\1>~is', '', $html) ?? $html;
        $html = preg_replace('~<br\s*/?>|</p>|</div>|</tr>|</h[1-6]>|</li>~i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n\s*\n\s*\n+/", "\n\n", $text) ?? $text;
        return trim($text);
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
