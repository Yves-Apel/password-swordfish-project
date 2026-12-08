<p align="center">
  <img src="public/assets/img/logo/logo-main-pos.svg" alt="Password Swordfish Project" width="320">
</p>

# Password Swordfish Project

A self-hosted password generator for small groups, with an encrypted
history, functional bookmarks and passwords by e-mail.

**Website and documentation:** [password-swordfish-project.com](https://password-swordfish-project.com)

![The generator with a coloured password, more passwords and a strength gauge](docs/images/screenshots/desktop-generator.png)

> **Status:** version 1.2.0. The code works and
> is tested. Use it at your own risk.

## What it does

- **Generator:** random passwords, memorable passphrases (word lists in
  German and English) and UUIDs (version 4, 7 or 1, optionally in capital
  letters), with profiles for length, character sets and separators. Shared profiles for everyone, and a public generator that
  runs entirely in the browser (optional).
- **Encrypted history:** every generated password is stored, sealed with
  the user's own key. Neither administrators nor the operator can read it,
  not even with database access and the configuration file.
- **Functional bookmarks:** a browser bookmark with a random key that opens
  a page with fresh passwords, without signing in. Can be limited to
  approved devices.
- **Passwords by e-mail:** send `pw` (or a profile name) to the system
  mailbox from a confirmed address and get passwords back. Senders are
  checked with DKIM.
- **Accounts:** invitation only, sign-in code by e-mail (2FA), emergency
  codes, recovery key, account lock, password change on request, rules
  for sign-in passwords (length, common passwords refused), export of the
  own data and deletion of the own account.
- **Administration:** users, additional pages (imprint, privacy policy
  with a template), limits, own name and logos for the installation, admin
  log, sign-in events and an audit report (print or CSV with checksum).
- **Installable as an app:** phones and browsers can add the installation
  to the home screen. Administrators choose the page it opens (sign-in,
  public generator or another page of the installation), the shortcut
  shown when the icon is held and an own name for the app.
- **Enterprise mode (optional):** for companies that must be able to open
  a user's history, e.g. after someone left. Only possible on an empty
  installation, with a reason, a 60-minute window, an optional four-eyes
  principle, a permanent log and a mail to the user. Users always see that
  the mode is on. Accounts can be invited from a CSV file. The templates
  and defaults of this mode are not checked law; every company checks its
  own legal situation.

What it is **not**: a password manager. The history is a convenience, not
a safe store.

## Screenshots

| Encrypted history | Bookmarks |
|---|---|
| ![History with single passwords and a group](docs/images/screenshots/desktop-history.png) | ![Bookmarks and approved devices](docs/images/screenshots/desktop-bookmarks.png) |

| On a phone | A bookmark on a phone |
|---|---|
| ![The generator on a phone](docs/images/screenshots/mobile-generator.png) | ![A bookmark page on a phone](docs/images/screenshots/mobile-bookmark-page.png) |

All screenshots show invented demo data.

## Privacy by design

- No tracking, no analytics, no external resources (fonts, scripts and
  libraries are bundled).
- No cookies before signing in; the public pages set none.
- No IP addresses are stored; rate limits use keyed hashes for at most a
  day.
- Data about what users do (history, names they choose, sender addresses)
  is sealed with the user's public key (libsodium) or kept as a keyed hash
  where the server only has to recognise a value.
- Keys and tokens in links stay behind `#`, so they never reach server
  logs.

Details: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Requirements

- PHP 8.2 or newer (8.4 recommended) with `sodium`, `pdo_mysql`,
  `mbstring` and `openssl`
- MariaDB 10.6+ or MySQL 8+
- A (sub)domain with HTTPS whose document root can point to `public/`
- A cron service that can call a URL
- An e-mail account for outgoing mail (SMTP); for mail commands also an
  IMAP mailbox

No shell, no Composer, no build step: upload the files by FTP and open the
address in a browser.

## Installation

1. Download `password-swordfish-project-x.y.z.zip` from the
   [latest release](../../releases/latest) and unpack it.
2. Create a database and an e-mail account for outgoing mail.
3. Upload the folder to your web hosting and point the document root of
   your (sub)domain to `public/`.
4. Open the address in a browser: the installer asks for a code from a file
   on your server (so that only you can install), the database, the first
   administrator and the mail servers (stored in `config/config.php`).
5. Store the recovery key and the emergency codes it shows, and set up the
   cron job it names.

Step by step, with all details: [`docs/INSTALL.md`](docs/INSTALL.md).

## Updates

Upload the folders of the new release except `config/` and `storage/`, then
open the installation in a browser; database changes run by themselves.
Each release says what changed and what to upload.

To hear about new versions, open the repository on GitHub and choose
**Watch → Custom → Releases**.

## Languages

English and German. Texts live in `lang/<code>/`; English is the fallback.

## Development

- Rules for every change, by humans or AI: [`CLAUDE.md`](CLAUDE.md)
- Changes: [`CHANGELOG.md`](CHANGELOG.md)
- Tests: `php tests/run.php` (add `PSP_TEST_DB=…` for the database tests),
  `node tests/parity.js`, `tests/smoke.sh`
- Security reports: [`SECURITY.md`](SECURITY.md)
- Contributing, bugs and ideas: [`CONTRIBUTING.md`](CONTRIBUTING.md)
- Code of conduct: [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md)

## How this project is built

Password Swordfish Project is designed, specified and tested by Yves Apel.
The code is written with the help of an AI assistant (Claude by
Anthropic). Every change runs through automated and manual tests and is
reviewed and merged by the maintainer; the rules the AI has to follow are
public in [`CLAUDE.md`](CLAUDE.md). The complete history of all versions is
in [`CHANGELOG.md`](CHANGELOG.md).

## Licence

Copyright (C) 2026 Yves Apel. Licensed under the GNU Affero General Public
License, version 3 or later ([`LICENSE`](LICENSE)). If you run a modified
version for others, you must offer them its source code (AGPL section 13);
the settings have a field for the link.

The logos and icons (`public/assets/img/logo/`, `public/assets/favicon/`,
`public/favicon.ico`) are Copyright (C) 2026 Yves Apel, **all rights
reserved**, and not licensed under the AGPL. For the name "Password
Swordfish Project", no trademark rights are granted (AGPL section 7(e)).
In short:

- **Unmodified official releases** may use the name and the logos, in
  installations and in packages (container image, installer and the
  like). Settings made in the interface (including own name and logos)
  and updates to later official releases do not count as modifications.
- **Modified versions** (any change to the files of a release, i.e. a
  modified version under the AGPL) that are distributed or offered to
  others must use their own name and replace the logos. Saying that a
  version is based on Password Swordfish Project is fine.
- **Commercial services** (hosting, support, development) under the name
  or with the logos, and the name in a top-level or second-level domain,
  need written permission. Commercial use of the software itself is not
  restricted.
- **Nobody has to show** the name or the logos.

Details: [`NOTICE`](NOTICE).

### Replacing the project logos (forks and own branding)

Installations of unmodified official releases may keep the project's
logos. Forks and modified versions have to replace them, and any
installation may do so. This is how:

1. **Own logos in the interface:** Settings → Appearance. Upload a large
   logo (shown up to 290 pixels wide, best at least 580) and a small,
   square logo (best 512 × 512 pixels). They replace the project's logos
   everywhere: header, sign-in page and other public pages, About page,
   icon in the browser tab, icon on phone home screens and the web app
   manifest (`/manifest.webmanifest`).
2. **Delete the project's files** from the server (or replace them with
   your own files of the same name). Missing files are fine: where no logo
   is left, the software shows the name instead.
3. **After every update** upload, delete them again, or leave these paths
   out when you upload.

| File | Used for |
|---|---|
| `public/assets/img/logo/logo-main-pos.svg` | large logo above the sign-in and on the public pages and the installer, when no own large logo is uploaded |
| `public/assets/img/logo/logo-xs-pos.svg` | small logo in the header, when no own small logo is uploaded |
| `public/assets/img/logo/logo-main-neg.svg`, `logo-main-on-blue.svg`, `logo-xs-neg.svg` | not used by the software (versions for dark and blue backgrounds); just delete them |
| `public/assets/favicon/favicon-16x16.png`, `favicon-32x32.png` | icon in the browser tab |
| `public/assets/favicon/apple-touch-icon.png` | icon on the home screen of Apple devices |
| `public/assets/favicon/android-chrome-192x192.png`, `android-chrome-512x512.png` | icons in the web app manifest (Android home screen) |
| `public/assets/favicon/favicon.ico` | not linked by the pages; just delete it |
| `public/favicon.ico` | requested by some browsers directly at `/favicon.ico`; delete it or put your own icon there |

The installer runs before any setting exists, so it shows the project's
large logo if the file is still there, otherwise the name. Mails contain
no logo.

Third-party components: [`docs/THIRD_PARTY.md`](docs/THIRD_PARTY.md).

Password Swordfish Project is a private project. It is not affiliated with
the archived GitHub Swordfish project or Swordfish Security.
