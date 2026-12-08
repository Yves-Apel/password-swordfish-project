# Architecture

This document describes how Password Swordfish Project is laid out and
which rules every part of the code follows. In the code, the short form
`Psp` / `PSP` names the namespace, constants and prefixes. It is meant for anyone who
wants to read, review or extend the code.

> Status: version 1.2.0. The changes of every
> version are listed in `CHANGELOG.md`.

## Goals

Password Swordfish Project is a self-hosted password generator for small groups of users.
Besides the web interface it offers two shortcuts that work without logging in:

- **Functional bookmarks** – a browser bookmark that carries a random key and
  opens a page showing freshly generated passwords.
- **Mail commands** – an e-mail with `pw …` in the subject line or the first
  line of the text, answered with freshly generated passwords.

Every generated password is stored in a per-user, encrypted history.

## Requirements

- PHP 8.2 or newer (8.4 recommended) with the `sodium`, `pdo_mysql`,
  `mbstring` and `openssl` extensions
- MariaDB 10.6+ or MySQL 8+
- A web server that can point a (sub)domain's document root to `/public`
- A cron job that can call a URL (used for mail commands and clean-up)

No shell access, no Composer and no build step are needed on the server:
everything, including third-party libraries, ships in the release package
and can be uploaded by FTP.

## Directory layout

| Path            | Purpose | Web-accessible |
|-----------------|---------|----------------|
| `public/`       | Document root: front controller, CSS, JavaScript, fonts, icons | yes |
| `app/`          | Application code (PHP classes, templates, migrations) | no |
| `config/`       | Local configuration. Only `config.example.php` is tracked | no |
| `lang/<code>/`  | UI texts, mail texts, command keywords and word lists per language | no |
| `storage/`      | Runtime data: cache, logs, uploads. Never tracked, never overwritten by updates | no |
| `vendor/`       | Bundled third-party libraries (committed on purpose) | no |
| `tests/`        | Automated tests. Not part of release packages | no |
| `docs/`         | Documentation | no |

Folders outside `public/` contain an `.htaccess` that denies all web access,
as a second line of defence for hosts where the document root cannot be
changed.

## Ground rules

### Neutral code base

The code, comments, examples and documentation contain no references to
specific hosting providers, mail providers or password managers.
Examples use the reserved domains `example.com` and `example.org`.

### Self-contained

No CDNs, no web fonts from third parties, no external scripts, no tracking.
Every asset is served from the installation itself.

### Security

- Randomness comes only from cryptographically secure sources:
  `random_int()` / `Random\Randomizer` with `Random\Engine\Secure` in PHP and
  `crypto.getRandomValues()` in the browser. `rand()`, `mt_rand()`,
  `str_shuffle()`, `shuffle()` and `array_rand()` are never used for
  anything security-related.
- Content Security Policy without inline scripts and inline styles.
  (HTML e-mails are the exception: mail clients require inline styles.)
- Per-user encryption of the password history with libsodium sealed boxes
  (see below).
- The start page (login and public generator) sets **no cookies**.
  A session cookie is created only after a successful login. Then the
  cookie `psp_known` also marks the browser as a known device (expiry and
  HMAC only, nothing stored on the server): for it, the attempt limit of
  the account does not apply, so strangers cannot lock the user out.
- Open pages do not reveal more than needed: the version number appears
  only for signed-in users (never on the login page or the public
  generator), asset links carry a keyed token instead of the version, and
  "forgot password" answers in the same time whether or not the account
  exists: the reset mail is sent after the answer
  (`Response::afterResponse()`).

### Updates never touch local data

Updating an installation means uploading all folders except `config/` and
`storage/`. Database changes are applied by additive migrations
(`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN`) that run automatically.
Migrations are SQL files; a step that needs PHP (e.g. encrypting existing
data) is a PHP file in `app/migrations/` that returns a function taking
the `Database`. It must be safe to run again.

### Internationalisation

All user-facing text lives in `lang/<code>/`. A new language is added by
copying the `en` folder and translating it. Missing strings fall back to
English.

### Code style

- English for all identifiers, comments and documentation
- `declare(strict_types=1);` in every PHP file
- Every PHP file starts with the licence header shown below

```php
<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);
```

- JavaScript, CSS, shell scripts and SQL migrations carry the same notice as
  a comment: `Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
  additional terms (AGPL section 7) and the terms for the logos: NOTICE`.
  AGPL section 7 asks for this pointer in the relevant source files.
- The logos (`public/assets/img/logo/`, `public/assets/favicon/`,
  `public/favicon.ico`) are not under the AGPL (all rights reserved, see
  `NOTICE`); the SVG files say so in a comment. Only `Psp\Branding` refers
  to them.

## Encryption of the history and other user data

The software stays as anonymous as possible, also towards the operator (see rule 12
in `CLAUDE.md`). The scheme below protects the history and, since 0.8.1,
the addresses for mail commands:

- `mail_senders.email_enc` is sealed with the owner's public key; only
  the logged-in owner reads it. Incoming mails are matched by
  `email_hash` (HMAC with the server key), and the answer goes to the
  address the mail came from. An unconfirmed address also has a copy
  encrypted with the confirmation token (`confirm_email_enc`, removed on
  confirmation) for the public confirmation page.
- The login address is added as a confirmed sender on activation
  (`MailSenders::addLogin()`); the invitation link already proved it.
- After a password reset without recovery key the addresses are deleted
  together with the history, because they can no longer be decrypted.
- The system profile (`profiles.system = 1`, migration 009) is shared,
  readable and cannot be deleted or made private. It is the default for
  new accounts and sets the starting options of the public generator.
- `Psp\Vault` seals small values for a user (anyone may seal) and opens
  them only for the logged-in owner. Used for names of own profiles and
  their short names (`name_enc`, `short_enc`; mail commands match
  `name_hash` / `short_hash`, an HMAC with the user id), bookmark names
  (`name_enc`), history labels (`label_enc`) and device labels
  (`label_enc`). `profiles.name` holds a random placeholder for own
  profiles; shared profiles stay readable.
- The bookmark page only knows the bookmark key: `bookmarks.title_enc` is
  encrypted with a key derived from it. `key_enc` (the key sealed for the
  owner) lets a rename update the title.
- Tokens in links (bookmark key, confirmation of sender addresses) stand
  after "#" and are sent by script, so they appear in no server log.
- The software removes e-mail addresses from its own lines in the server error log
  (`Mailer::scrub()`).

- Each user has an X25519 key pair.
- The private key is encrypted with a key derived from the user's login
  password (`sodium_crypto_pwhash`, Argon2id).
- New history entries are encrypted with the user's **public** key
  (`sodium_crypto_box_seal`). Bookmarks and mail commands can therefore add
  entries without being able to read any of them.
- Reading requires the private key, which is only available after login.
  During a session it is stored encrypted in the session; the key for
  that encryption lives only in a cookie of the user's browser, so a
  session file on the server is useless on its own.
- A recovery key is shown once during setup. Without it, an administrator's
  password reset makes the old history unreadable – by design.

## Enterprise mode

The only exception to rule 12, with permanent transparency
(`Repository\Enterprise`, `Controller\EnterpriseController`):

- It can only be switched on while the installation is empty: in the
  installer, or while the acting admin is the only account
  (`Enterprise::canEnable()`). An installation in use can never be
  switched over; switching off is final unless the installation is empty
  again.
- Switching on creates a company key pair. Its public key is the setting
  `enterprise_public_key`; its private key is sealed for every super admin
  (`enterprise_keys`) and for the company recovery key, which is shown
  once. Since 1.3.0 the recovery key unwraps a key pair of its own
  (`enterprise_recovery_secret_enc`, `enterprise_recovery_public_key`), and
  the company key is sealed for that pair (`enterprise_recovery_key_copy`),
  so a change of the company key needs no input and the key in the safe
  stays valid. Installations switched on earlier have the old form
  (`enterprise_recovery_enc` wraps the company key directly); it is
  converted the first time the key is entered (`Enterprise::recoveryState()`).
- Change of the company key (`Enterprise::rotate()`, since 1.3.0):
  automatically when a super admin leaves (removed, stepped down, account
  deleted) and on request on the enterprise page. The signed-in super
  admin's copy opens the current key in memory; a new pair is created and
  every `key_escrow` copy, every `users.rescue_escrow`, the copies of the
  active super admins (locked ones get none) and the recovery copy are
  sealed for it in one transaction. A copy kept by someone who left
  (e.g. in a backup) opens nothing sealed afterwards. If the acting super
  admin has no copy, the change is marked as pending
  (`enterprise_key_rotation_pending`) until a key holder carries it out.
  Known limit: the users' key pairs stay, so escrow copies in an old
  backup still give those users' keys (stated in the audit report).
- Each user's private key is sealed with the company public key
  (`key_escrow`) when the account is activated (`Users::activate()`). One
  escrow copy opens all entries sealed for the user, so entries are not
  sealed twice.
- Opening: request with a reason (`enterprise_access`), approval by a
  second super admin with the four-eyes principle, then read only for
  `Enterprise::ACCESS_MINUTES` after the first opening. The chain is
  super admin key → company key → user key → entries; nothing is stored
  decrypted.
- Switching off deletes `enterprise_keys`, `key_escrow` and the company
  key settings. `enterprise_access` and `enterprise_events` stay.
- History rescue: a password reset without recovery key normally deletes
  the old history. In enterprise mode, if the user has an escrow copy,
  the entries are kept with `history_batches.pending_rescue = 1` and the
  old escrow copy moves to `users.rescue_escrow` (the new key gets a new
  escrow copy). Entries set aside are hidden from every history query.
  `Enterprise::rescue()` opens the old private key with the company key
  in memory and re-seals every entry, note and label for the user's new
  public key; the super admin sees nothing, gives a reason, the rescue is
  logged and the user is told by mail. The user can discard the entries
  (`Enterprise::discardRescue()`); switching the mode off deletes them.
- Role `superadmin` includes all admin rights (`Auth::isAdmin()`), always
  needs the second factor and is only managed on the enterprise page.

## Accounts, logs and audit

- Account status: `invited`, `active`, `locked`. Locking
  (`Users::lock()`) raises `session_version`, so open sessions end;
  locked accounts cannot sign in or reset their password. The rules for
  who may lock whom are in `AdminUserController::lockBlocker()`.
- Password change on request: `users.must_change_password` makes
  `App::guard()` allow only the change page, the change itself and
  logout. `password_changed_at` records the last change. There is no
  periodic forced change (BSI IT-Grundschutz ORP.4, NIST SP 800-63B).
- `admin_log` (`Repository\AdminLog`): privileged actions with copies of
  the actor's and target's name and address, so entries survive deleted
  accounts. Every admin POST is watched (`AdminLog::watchSettings()`):
  changed settings are logged after the request, secrets by name only.
- `login_events` (`Repository\LoginEvents`): sign-in results without IP
  address, device or the address entered; purged after a year by cron.
- Audit report (`Repository\AuditReport`, `/admin/audit`): built on
  demand from the tables above, never with passwords or history. The CSV
  file ends with the SHA-256 of its content; the page shows the same
  checksum for the same moment (`at`).

## Sign-in password rules

`Security\PasswordPolicy` holds the rules admins set (settings
`pw_min_length`, `pw_require_lower|upper|digit|symbol`,
`pw_block_common`). `AuthController::passwordError()` delegates to it for
activation, change, reset and the installer (which has no database yet
and uses the defaults). The list of common passwords is
`app/data/common-passwords.txt` (see `docs/THIRD_PARTY.md`); it is read
only when a password is set. `describe()` gives the rules as a sentence
for hints, the invitation mail and the audit report.

## Own data: export and deletion

`Repository\DataExport` builds the JSON of "Export data" from readable
columns only and counts the encrypted ones (`encrypted_not_listed`).
Hashes, keys, check values and tokens are never part of it.
`AccountController::selfDeleteBlocker()` decides whether a user may delete
their own account: never in enterprise mode, never the last
administrator. Deletion relies on the foreign keys (`ON DELETE CASCADE`
for the user's data, `SET NULL` for logs) and writes an admin log entry
without name or address.

## Enterprise batch actions

`EnterpriseBatchController`: CSV import of invitations (`parse()` accepts
semicolon, comma or tab, English or German headers; the uploaded file is
deleted before the rows are processed) and "require a new password from
everybody" (all active accounts except super admins). Both write the
admin log and an enterprise event.

## E-mail addresses on public pages

`Psp\MailShield` runs over the HTML of every additional page
(`PageController::show`). It replaces each e-mail address (mailto links,
addresses in text and code) by a button that carries only a number; the
page HTML contains no address. `app.js` enables the buttons; a click
posts the number to `/p/{slug}/mail`, which renders the same text again,
takes the address with that number and returns it (rate limited per
network address with `RateLimiter`, no session, no cookie). Addresses
inside other links' URLs are not touched.

## Appearance

`Psp\Branding` gives an installation its own name and logos (settings
`brand_name`, `brand_logo`, `brand_logo_small`). Uploads are PNG, JPEG or
WebP, checked by content, stored in `storage/uploads/` with a content
hash in the file name and served by `BrandingController::logo()`
(`/brand/main`, `/brand/small`) with a sandbox CSP. SVG is refused.
Texts that mean the installation use the placeholder `:app`
(`Lang::t()` fills in the name); the footer and the About page always
name the software.

An own logo replaces the project's logo everywhere (0.11.2): header,
public pages, About page, browser icons (`Branding::icons()`, used by
`layout/head-icons.php`) and the web app manifest, which is generated at
`/manifest.webmanifest` (`Branding::manifest()`, no cookie). The project's
logo files are all rights reserved (see `NOTICE`) and may be deleted:
`Branding::logoUrl()` returns null for a missing file and the views then
show the name. No view may link a project logo file directly.

The installed web app (0.11.3, Settings → Appearance → Installed app)
takes its start page from `app_start` (`home`, `generator`, `custom`)
and `app_start_path`, and its name from `app_name` (empty: the name of
the installation; only used in the manifest). `Branding::appStart()`
falls back to `/` when the public generator is off or a stored path is
not allowed; `Branding::appPath()` accepts only paths of the installation
and refuses `/g` (a bookmark key must never be in the public manifest),
`/logout`, `..` and fragments. `Branding::appShortcuts()` adds the other
target as a manifest shortcut (held icon). `id` and `scope` are fixed to
`/`, so changing the start page keeps the same installed app.

## Request flow

1. `public/index.php` loads `app/bootstrap.php` and calls `Psp\App::run()`.
2. Without `config/config.php`, every request goes to the installer.
3. Otherwise pending migrations are applied, an existing session is
   resumed (only if the browser sent its cookie) and the language is
   chosen (user setting, `?lang=`, browser preference, default).
4. The route table in `app/src/App.php` maps method and path to a
   controller in `app/src/Controller/`. Access levels: `public`, `auth`,
   `admin`, `cron`. Every POST must pass the origin check; logged-in
   POSTs also need the CSRF token.
5. Controllers render templates from `app/views/` inside
   `layout/app.php` (logged in) or `layout/public.php`.

## Main classes

| Class | Purpose |
|---|---|
| `App` | Kernel and route table |
| `Config`, `Settings` | File configuration (incl. the mail servers) and settings stored in the database |
| `MailConfig` | Mail servers (SMTP, IMAP) from `config/config.php`; moves the values of older installations there |
| `Database`, `Migrator` | PDO wrapper with table prefix, additive migrations |
| `Crypto` | All cryptography (server key, user key pairs, recovery keys) |
| `Session`, `Auth`, `Csrf` | Sessions created only after login, current user, CSRF tokens |
| `Lang`, `View` | Translations and templates |
| `Mailer` | System e-mails through SMTP (PHPMailer) |
| `Generator\*` | Password generation (`RandomGenerator`, `MemorableGenerator`, `UuidGenerator`, entry point `Passwords`), word lists (`Wordlist`), options, strength |
| `Repository\*` | Users, tokens, emergency codes, profiles, history, bookmarks, devices, mail senders, enterprise mode, admin log, sign-in events, audit report |
| `Branding` | Name and logos of the installation |
| `Mail\ImapClient`, `Mail\SystemMailbox` | IMAP over an encrypted socket (no PHP IMAP extension), the system mailbox from `config/config.php` |
| `Mail\MimeParser`, `Mail\MessageContent`, `Mail\Dkim` | Reading incoming mails and checking their DKIM signature (RSA and Ed25519) |
| `Mail\Commands`, `Mail\CommandProcessor` | Finding and parsing the command line (shortcuts from `lang/<code>/commands.php`), answering commands from the cron job |
| `Security\Limits` | Limits for requests without login (bookmarks, mail commands) |
| `Markdown` | Safe Markdown converter for the additional pages (escapes everything first) |
| `Repository\Pages` | Imprint, privacy policy and further pages with texts per language |
| `Security\RateLimiter` | Limits for logins, codes and reset requests |

## Licence

Copyright (C) 2026 Yves Apel.
Licensed under the GNU Affero General Public License, version 3 or (at your
option) any later version. See [`LICENSE`](../LICENSE).

The name and the logos are not licensed under the AGPL (section 7(e), see
[`NOTICE`](../NOTICE)): modified versions use their own.
