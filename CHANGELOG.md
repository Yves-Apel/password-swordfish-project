# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project uses [Semantic Versioning](https://semver.org/).

## [1.3.1] – 2026-12-30

### Security

- **PHPMailer 7.5.0 → 7.5.3.** 7.5.2 fixes a denial of service
  (GHSA-p23h-7qxh-jj2j, moderate): an endless loop when encoding headers
  in the Japanese and Korean ISO-2022 character sets. This software sends
  every mail in UTF-8 and is therefore not affected; the update is made
  anyway. The two versions also fix smaller bugs, among them: SMTP
  servers that announce `STARTTLS` or `AUTH` in lower case are now
  recognised.

### Changed

- **Bookmark page: passwords are coloured** like the main password of the
  generator (upper case green, digits gold, symbols violet), so they are
  easier to read and type. UUIDs stay plain, as everywhere.
- README screenshots renewed with 1.3.1 (the bookmark page now shows the
  colours).

### Fixed

- **Installer: the suggested address now starts with `https://`.** The
  field "Address of this installation" took the scheme of the current
  request, so it showed `http://…` when the installer was opened over
  http:// or the host did not report HTTPS to PHP – although the hint and
  the check ask for `https://`. Only local test hosts (`localhost`,
  `127.0.0.1`) keep `http://`.
- **Installer: hint for the address of the system mailbox.** It said the
  user name is "below"; the field is above it.

### Updating

Upload `app/`, `lang/`, `public/assets/`, `vendor/`, `CHANGELOG.md` and
`docs/`, replacing the old ones. Never overwrite `config/config.php` or
`storage/`. The database needs no update, and nothing has to be done
afterwards.

## [1.3.0] – 2026-12-08

Enterprise mode: the company key is renewed when a super admin leaves.
Nothing changes for installations without enterprise mode.

### Security

- **Change of the company key (finding F06 of the security review of
  1.1.0).** Until now the company key pair stayed the same for ever. A
  super admin who was removed and had kept a copy of their key row (e.g.
  from a database backup) could, with their password and a later copy of
  the database, decrypt every history offline and unnoticed – also of
  accounts created after their removal. Now the company key is renewed
  automatically when a super admin leaves (removed, role given up, account
  deleted): every copy is sealed for a new key pair in one step, the old
  pair is gone, and an old copy opens nothing sealed afterwards. The
  enterprise page also has a button "Renew the company key now" (e.g. on
  suspicion or after locking a super admin; locked super admins get no new
  copy). If the acting super admin holds no copy, the page shows that a
  renewal is pending until a super admin with a copy carries it out (one
  click). The other super admins are told by mail.
- **Known limit, explained in the audit report:** the key pairs of the
  users stay the same. Someone who took a complete database backup before
  leaving and later gets the current database can still read new entries
  of the accounts that existed back then. Changing all user keys as well
  would invalidate every user's personal recovery key; this effort is not
  justified for a password generator.
- **Company recovery key.** It now holds its own copy of the company key
  and stays valid when the company key is renewed, without being entered.
  Installations that switched the mode on before 1.3.0 convert it once:
  the enterprise page asks for it (the key stays the same), or a new one
  can be created. A super admin can create a new company recovery key
  with their password at any time (e.g. when someone who left knew it);
  the old one stops working and the other super admins get a mail. This
  needs no second super admin, also with the four-eyes principle on, so
  that a small company with one IT person left can still act; the audit
  report explains this.
- Deleting the account of a super admin is refused if it holds the last
  copy of the company key (same rule as for removing a super admin).
- Becoming super admin with the company recovery key now sends a mail to
  the other super admins.

### Changed

- Enterprise page: new section "Company key" (last renewal, renew now,
  state of the company recovery key, convert it, create a new one). The
  confirmation for removing a super admin mentions the renewal and
  suggests a new company recovery key if the person knew it. The hint for
  the company recovery key in confirmations says plainly that it confirms
  at once, without a second super admin.
- Audit report (enterprise mode): last renewal of the company key, state
  of the company recovery key and a short section "Deliberate limits of
  the enterprise mode".
- `docs/ARCHITECTURE.md` describes the change of the company key.
- README screenshots taken with 1.3.0.
- Changelog 1.2.0: "Pages" is a menu item of its own.
- Tests: run.php 156 / 394 with database (new: the attack from the
  security review must fail, and the known limit is recorded), parity 26,
  smoke 57.

### Database

- No migration. New entries in the settings table only
  (`enterprise_recovery_secret_enc`, `enterprise_recovery_public_key`,
  `enterprise_recovery_key_copy`, `enterprise_key_rotated_at`,
  `enterprise_key_rotation_pending`, `enterprise_key_rotation_pending_for`).
  After the conversion or a renewal, an older version no longer accepts
  the company recovery key; everything else keeps working.

### Updating from 1.2.x

Upload all folders except `config/` and `storage/`. In enterprise mode,
open the enterprise page afterwards and convert the company recovery key
once (section "Company key").

## [1.2.0] – 2026-12-07

A security release: the findings of a thorough security review of 1.1.0
(with an independent second review) are fixed, and PHPMailer is updated.
Two things work differently and need attention when updating: the **mail
servers are set in `config/config.php`** (no longer in the web interface),
and the **installer asks for a code** from a file on the server.

### Security

- **Mail servers only in `config/config.php`.** Until now every
  administrator could point outgoing mail (SMTP) and the mailbox for mail
  commands (IMAP) to a server of their own and so read login codes, reset
  links and the passwords answered by mail – and take over any account,
  in enterprise mode also super admins. Server, port, encryption, user,
  password and sender address of both now live in the section `mail` of
  `config/config.php`; only the operator of the server can change them.
  The installer asks for them like for the database (the IMAP mailbox is
  optional) and writes the file; left empty, the file contains the
  section with instructions. Settings shows the values read-only (never
  the passwords) and keeps the test buttons, the sender name and the
  switch for mail commands (`Psp\MailConfig`, `Config::write()` writes
  the file safely: checked copy, then replaced in one step).
- **Attempt limits.** The limit of 8 wrong passwords per address could be
  passed by writing the address differently (accents, full-width letters,
  invisible characters, a trailing protected space), because the database
  finds the account under all these spellings. Known accounts are now
  counted by their id, unknown addresses by a loose key. IPv6 addresses
  count per /64 network. Parallel requests for the same account wait for
  each other, so they no longer pass the limit together.
- **Known devices.** A browser that completed a sign-in gets the cookie
  `psp_known` (expiry and HMAC only, nothing stored on the server; worthless
  after a password change). For it the account limit does not apply, so
  strangers can no longer lock a user out by typing wrong passwords.
- **Login codes.** After 20 wrong codes within a day (since the last
  password change) the code login is blocked for a day and the user gets
  a warning mail: whoever typed the codes knew the password. A new
  password ends the block.
- **Sensitive account changes need the current password:** switching the
  login code off, new emergency codes, a new recovery key. Wrong current
  passwords (also when changing the password, deleting the account and
  on the enterprise page) are limited: after five within 15 minutes the
  session ends.
- **Signing out always signs out**, also from an old tab whose form token
  is outdated (before, the session silently stayed). The code step after
  the password now checks that the account was not locked meanwhile.
- **Enterprise mode, four-eyes principle.** A single super admin could
  switch it off, remove the other super admins or switch the mode off.
  With the four-eyes principle on, these actions now need the confirmation
  of a second super admin (requests expire after 72 hours), or the company
  recovery key when no one else can confirm. The other super admins are
  told by mail; without four-eyes they are told afterwards. A super admin
  may give up the role themselves. At least one super admin with a usable
  copy of the company key always stays, and only super admins who hold a
  key remove others or switch the mode off. A password reset without
  recovery key removes the super admin's (now useless) copy of the company
  key. With four-eyes, a super admin's account is not deleted directly
  (remove the role first).
- **Admins and super admins.** A super admin locked by another super admin
  can only be unlocked by a super admin; only super admins ask super
  admins for a new password.
- **Retention.** In enterprise mode only super admins change how long
  histories are kept. A shorter period applies only after 7 days and all
  administrators are told by mail, so a change by mistake can be taken
  back; a longer one applies at once.
- **Approvals** to open a history expire when they were not used within
  72 hours.
- **"Forgot password"** sends the reset mail after the answer, so the
  response time no longer tells whether an account exists for an address
  (before: about 600 ms with a slow mail server against 5 ms). The mail is
  not delayed. PHP-FPM and the LiteSpeed web server end the request early;
  elsewhere the page carries its length (and Apache's compression is
  switched off for it), so the browser does not wait for the mail.
- **Mail commands.** A mail is trusted only with exactly one sender (one
  `From` field with one address); a second `From` above a signed one could
  make the parser and the DKIM check look at different senders. Encoded
  words are decoded in display names only, never as the address. Answers
  without passwords (info, "not understood") are limited to 5 per hour and
  user, and unknown words are echoed shortened. A mail is parsed into at
  most 100 parts. DKIM refuses RSA keys shorter than 1024 bits (RFC 8301).
  With STARTTLS, data sent before the encryption started aborts the IMAP
  connection (as PHPMailer does for SMTP since 7.4.0).
- **Confirmation mails** for sender addresses: at most 10 per user and day,
  and the mail starts with a fixed sentence; the name chosen by the account
  holder comes later, labelled.
- **Installer.** On its first visit it writes a random code to
  `storage/install-code.txt`; the form needs it (copied by FTP or the
  hosting file manager), so only the owner of the server can install –
  also when `config/config.php` is missing later. Without the code the
  installer connects to no database (no probing of other servers). The
  file is deleted after the installation; it is never in the download.
- **Data export:** the admin log entries "about you" match exactly (by
  account id; older entries by the exact address), so `anna@` no longer
  gets the entries about `hanna@`.
- **Session files:** messages naming a bookmark, profile or address and the
  new bookmark link with its key are encrypted with a key from the
  `psp_key` cookie, so the session file on the server shows nothing
  (rule 12).
- Failed attempts (the HMAC of IP addresses) are kept for 1 hour, the
  longest limit window, instead of a day.
- Renaming a bookmark from before 0.8.1 whose page was never opened since
  no longer writes the new name readable (the old readable one is removed
  too; the page shows its general heading until a new link is created).
- A huge page number in the history shows the last page instead of an
  error. At most 5,000 passwords per user and day are stored from the
  generator page. Uploaded logos are drawn anew with GD (if available), so
  metadata such as a GPS position and appended data are dropped. The
  header `X-Powered-By` is removed. The version number is shown only to
  signed-in users: no longer on the login page, the public generator, the
  About page (also without the library versions) and the other open
  pages; asset links carry a token instead of the version.
- PHPMailer 7.4.1 → 7.5.0 (no security fix in it; DSN parameters, DKIM
  signing fixes, better error messages).

### Changed

- Settings → E-mail (outgoing) and Mail commands show the servers
  read-only with instructions; a sender name form remains.
- Privacy policy template: new cookie `psp_known`. **Existing
  installations:** add it to your privacy policy page (menu Pages).
- `config/config.example.php`, `docs/INSTALL.md`, README, `docs/ARCHITECTURE.md`
  describe the mail section, the installation code and the update.
- README screenshots renewed with 1.2.0 (they still showed 1.0.0, e.g.
  without UUIDs); invented demo data as before.
- Tests: run.php 156 / 353 with database, parity 26, smoke 57.

### Database

- Migration 014 moves the mail servers of an older installation from the
  settings table into `config/config.php` (if PHP may write the file; it
  is rewritten with comments, other values unchanged). Otherwise the old
  values keep working read-only and Settings shows the section to paste
  (enter the two passwords there). The settings table keeps the old
  values, so nothing is lost.
- Migration 015 adds the table `enterprise_actions` and the column
  `admin_log.target_user_id`. Additive.

### Updating from 1.1.x

Upload all folders except `config/` and `storage/` and open the
installation in the browser. Afterwards check Settings → E-mail (outgoing)
and send a test e-mail; if a yellow box asks for it, paste the shown
section into `config/config.php`.

## [1.1.0] – 2026-12-07

A new password type: UUIDs. It also contains the security update of the
bundled mail library that was prepared as 1.0.1 (never released on its
own). The database does not change; an update from 1.0.0 only replaces
the files.

### Added

- **UUIDs** as a third type next to "Random" and "Memorable", in the
  generator, the public generator, profiles, bookmarks with their own
  settings and mail commands. Versions 4 (default: 122 random bits), 7
  (time of creation in milliseconds plus 74 random bits, sorts by time)
  and 1 (older standard: time plus 61 random bits), following RFC 9562.
  Version 1 never contains a hardware address: its node ID is random,
  with the multicast bit set as the standard asks for random node IDs.
  The strength display counts only the random bits; versions 1 and 7
  show the time of creation to anyone who sees the UUID, and the hint
  below the version says so. Option "Capital letters" writes A–F instead
  of a–f (same value). UUIDs are shown without colours and wrap like
  other passwords; no line-break characters are added, so copying gives
  exactly the 36 characters. Generated in the browser with
  `crypto.getRandomValues()` and on the server with `random_bytes()`
  (`Generator\UuidGenerator`, mirrored in `generator.js`).
- Mail commands `pw uuid` (version 4), `pw uuid1`, `pw uuid4`, `pw uuid7`,
  the same in every language, combined with the shortcut for capital
  letters (`gb` / `uc`) and the count (`mp3x` / `x3`), e.g.
  `pw uuid7 uc x3`. The answer says "Your 3 UUIDs" and shows each UUID on
  one line in a smaller font. The profile list shows the command of a
  UUID profile (e.g. `pw uuid7 uc`); the info mail has a UUID section.
  These words can no longer be used as short names of profiles; an
  existing profile with such a short name keeps working, because profile
  names win over shortcuts.

### Changed

- "Passwords per request" in profile and bookmark forms is now
  "Passwords or UUIDs per request"; "More passwords" reads "More UUIDs"
  in UUID mode, and the download is named `uuids-….txt`.
- Info mail: the section for count and switching off is called "For all
  types".
- README and `docs/ARCHITECTURE.md`: status line 1.1.0.
- Tests: run.php 131 / 294 with database, parity 26.

### Security

- PHPMailer 7.3.0 → 7.4.1. Version 7.4.0 fixes eight security issues in
  PHPMailer (published as GitHub security advisories); 7.4.1 only
  corrects its version number. Most of them concern features this
  software does not use (attachments, the `Priority` property, DKIM
  signing by PHPMailer, the HTML-to-text conversion, transports other
  than SMTP). One applies when Settings → E-mail uses **STARTTLS**: data
  that a machine between the web server and the mail server slips in
  before encryption starts was treated as if it came through the
  encrypted connection (GHSA-48ww-9fvv-776g); the connection is now
  aborted instead. SSL/TLS connections (usually port 465) were not
  affected. Updated in `vendor/phpmailer/`, `composer.json`,
  `composer.lock`, `docs/THIRD_PARTY.md` and the About page.

## [1.0.0] – 2026-12-03

The first public release. It contains everything from 0.11.5, the files
for the public repository and four small corrections. The database does
not change; an update from 0.11.x only replaces the files.

### Added

- `CONTRIBUTING.md` (bugs and ideas as issues, questions in Discussions,
  code contributions from collaborators only, forks welcome with the name
  rules) and `CODE_OF_CONDUCT.md` (six short rules, including no hostility
  because the project is built with AI; factual criticism is welcome).
- Issue forms for bug reports and feature requests
  (`.github/ISSUE_TEMPLATE/`); blank issues are switched off, with links
  to private security reports, Discussions and the installation guide.
- `.github/workflows/release-package.yml`: when a release is published in
  the public repository, GitHub checks that the tag matches `PSP_VERSION`,
  packs the server package `password-swordfish-project-<version>.zip`
  (app, config, lang, public, storage, vendor, docs and the licence files;
  no tests or development files) with a `.sha256` checksum file and
  attaches both to the release.
- `composer.json` and `composer.lock` as a parts list of the bundled
  PHPMailer, so GitHub can warn about known vulnerabilities. The software
  is still installed without Composer.
- Screenshots for the README in `docs/images/screenshots/` (demo data).
- Tests: a locked account gets no passwords from its bookmarks and no
  answer to mail commands, and nothing is added to its history; after
  unlocking, the same bookmark works again.

### Changed

- PHPMailer 7.2.0 → 7.3.0 (maintenance release; among other things, a
  failed SMTP connection now reports the reason, for example a TLS
  certificate error, which helps with Settings → E-mail → "Send test
  e-mail"). Updated in `vendor/phpmailer/`, `composer.json`,
  `composer.lock`, `docs/THIRD_PARTY.md` and the About page.
- README: status line for the first public release, link to the website
  and documentation, logo and screenshot at the top, a screenshot section, short
  installation and update steps, "How this project is built" and links to
  the new files.
- `SECURITY.md`: only the latest release receives fixes; reports are
  published as security advisories; installations of modified versions
  are out of scope.
- Public texts (`docs/ARCHITECTURE.md`, `docs/INSTALL.md`, this changelog)
  use the full project name instead of the short form.

### Fixed

- The link box of a saved bookmark (Bookmarks → "Show link") took the id
  of its text field from `Math.random()`. It now uses
  `crypto.getRandomValues()`, as the project's rules require for all
  randomness. The id never left the page; there was no security risk.
- `docs/ARCHITECTURE.md` still named version 0.11.0 in its status line.

## [0.11.5] – 2026-12-02

### Changed

- **Privacy policy template (Pages → Privacy policy → "Insert template",
  German and English):** shorter and numbered, in the style of a minimal
  privacy policy, with the same facts. New or clearer:
  - server logs with legal basis, retention period and data processing
    agreement as fields to fill in;
  - the public generator (passwords stay in the browser, no cookie) and the
    mail shield on the pages ("Show e-mail address" is counted like other
    requests without signing in);
  - legal bases next to the data they cover, a section on contact by
    e-mail, recipients and retention in one section;
  - the rights listed with their articles, data portability included, and
    the right to object (Art. 21 GDPR) shown separately as required for
    processing based on legitimate interests.
  The template is only used when an administrator inserts it; pages
  already saved don't change.

### Added

- `tests/screenshots.js`: takes screenshots of the interface (desktop
  1280 px and phone 390 px) for the README and the product page, from a
  local installation with invented demo data (`PSP_SEED=1` creates
  profiles, history, bookmarks and invited users). Not part of the
  installation.

## [0.11.4] – 2026-12-02

### Changed

- **Name and logos (`NOTICE`, README, `docs/THIRD_PARTY.md`, About page in
  all languages):** the rule of 0.11.2 that every installation had to
  remove or replace the logos was too strict. Now, following the model of
  other self-hosted projects:
  - Installations and distributions (container image, installer and the
    like) of **unmodified official releases** may use the name and the
    logos. Settings made in the interface, own name and logos under
    Appearance, the installer's configuration file and updates to later
    official releases are not modifications.
  - **Modified versions** (any other change to the files of a release,
    i.e. a modified version under the AGPL) that are distributed or
    offered to others must use their own name and replace the logos.
  - **Commercial services** (hosting, support, development) under the
    name or with the logos and the name in a top-level or second-level
    domain need written permission. Commercial use of the software
    itself is not restricted.
  - Nobody has to show the name or the logos; using them must not suggest
    an official or endorsed installation.
- **Installed app:** the hint in Settings → Appearance → Installed app now
  says how Android picks up changes (at most once a day, while charging
  and on Wi-Fi; a new name may need confirming; at once only by
  reinstalling).

## [0.11.3] – 2026-12-01

### Added

- **Installed app** (Settings → Appearance → Installed app): the page the
  app opens when installed on a phone or computer (web app manifest).
  Sign-in (default), the public generator (only while it is on; otherwise
  the sign-in) or an own path of the installation, e.g. an extra page.
  Other sites are not possible (browsers only accept the own site), and
  the bookmark page, `/logout`, `..` and `#` are refused, because the
  manifest can be read by anyone.
- **Shortcut when the app icon is held:** the other target. With the
  sign-in as start the public generator (if on), with the generator the
  sign-in, with an own path both.
- **Own name of the app:** below the home screen icon and in the app list
  only. Browser tab, header and e-mails keep the name of the
  installation. Empty: name of the installation.
- The manifest now has a fixed `id` and `scope` (`/`), so a changed start
  page keeps the same installed app, and its `lang` is the default
  language of the installation.
- Changes are recorded in the admin log as changed settings.

## [0.11.2] – 2026-12-01

### Changed

- **Logos: all rights reserved.** Section 7(e) of the AGPL only covers
  trademark law, not copyright. `NOTICE` now states that the logos and
  icons are Copyright (C) 2026 Yves Apel, all rights reserved, not
  licensed under the AGPL, and that copies and installations must remove
  or replace them without written permission. The name stays an
  additional term under section 7(e). Same wording in the README,
  `docs/THIRD_PARTY.md` and on the About page; the SVG logos carry the
  notice as a comment.
- **Own logos replace the project's logos everywhere** (Settings →
  Appearance): now also on the About page (no fixed project logo any
  more), as the browser tab icon, the home screen icon and in the web app
  manifest. The manifest is generated at `/manifest.webmanifest` with the
  name of the installation (no cookie); `public/assets/favicon/site.webmanifest`
  is gone.
- **Project logo files may be deleted** (forks, installations without
  permission): every place leaves a missing logo out and shows the name
  instead, no broken images. The README lists all logo and icon files,
  what they are used for and how to replace them; `public/favicon.ico` is
  now named in `NOTICE` too.
- Appearance hints: the large logo is shown up to 290 pixels wide; the
  small logo also serves as the browser and home screen icon (best
  512 × 512 pixels).
- **Licence headers** (AGPL section 7, second-to-last paragraph): every
  source file (PHP, JavaScript, CSS, shell, SQL migrations) now points to
  `LICENSE` and to `NOTICE` for the additional terms. SQL migrations that
  had no licence line got one (comments only; the database is unchanged).

## [0.11.1] – 2026-12-01

### Fixed

- About page: the note on the logo now also names the project name, as
  `NOTICE` does ("must use their own name and logo"), and it is translated
  instead of always showing in English.
- `docs/THIRD_PARTY.md` uses the same wording.

## [0.11.0] – 2026-12-01

Design review (rounds 001 and 002) and the last features before the long
test of the pre-release.

### Added

- **Rules for sign-in passwords** (Settings → Sign-in passwords): minimum
  length 12 to 64, refusing about 46,000 common passwords (bundled list
  from SecLists, MIT, no internet query) and passwords of one repeated
  character, optional required character classes (not recommended, with
  the reason). E-mail address and name in the password are always
  refused. Hints under password fields, the invitation mail and the audit
  report show the rules in force.
- **Own data (GDPR):** "Export data" downloads a JSON file with everything
  readable about the account; encrypted content is only counted, with the
  reason. "Delete account" deletes the own account with all data after
  password and a typed word; not in enterprise mode, not for the last
  administrator. The admin log notes the deletion without name or
  address.
- **Bookmarks:** the link of a saved bookmark can be shown again (fetched
  on request from the sealed key, never part of the page) to copy it or
  drag it to the bookmark bar, e.g. on another computer.
- **Enterprise mode:** invite accounts from a CSV file (sample file,
  result list, the file is deleted at once, admin log entry), and require
  a new password from all accounts except super admins.
- **Invitation mail:** names the sign-in name (the e-mail address), the
  password rules and, if the public generator is on, its address.
- Notes that the templates and defaults of the enterprise mode are not
  checked law (enterprise page, privacy policy template).

### Changed

- Header: logo and name in their own centred line above the menu; the
  menu shows labels down to 1010 px (1120 px in enterprise mode).
- Limits: single passwords and groups as two separate blocks, each
  explained; the introduction says what the limits are for.
- Bookmark list: one card per bookmark with icon, settings, last use and
  link area.
- Audit report: reached from the enterprise page (without enterprise mode
  via Settings → Enterprise mode); more space above the sources.
- The language switch of public pages (About, imprint …) works when
  signed in, for that page only; the account language stays.

- Large logo on the sign-in pages, the public generator and the About page
  is 290 px wide (was 240 px); the bookmark page keeps 240 px. More space
  between logo and language switch.
- About page: the second logo inside the box is shown only when the
  installation has its own name or logo.
- Generator: the settings column has the same width in every language
  (314 px, the widest), so the middle column no longer changes.
- Account: boxes in the order personal details, sign-in code, change
  password, recovery key; on wide screens two per row.
- History: the "Delete" button of "Older entries" sits on the right like
  the others.
- The system profile gets the short name "sys" ("pw sys"), if it has none
  and no other shared profile uses it (migration 013).

### Fixed

- Settings changes in the admin log no longer show values of encrypted
  settings (names ending in `_enc`).
- Users: the lock icon was never a button, so no account could be locked
  from the list (since 0.10.0). A `??` treated "allowed" (null) like a
  missing entry; the icon showed the help cursor without a tooltip.
- History: "Used" no longer reloads the page, so open groups and "Show
  all" stay as they are.
- History: "Delete used" counts and deletes only the passwords marked as
  used; the other passwords of a group stay, an empty group is deleted.

## [0.10.1] – 2026-11-30

### Added

- **E-mail addresses on public pages are hidden from machines.** Every
  address on an additional page (imprint, privacy policy, …) is replaced
  by a button "Show e-mail address", whether the page was typed in the
  editor or uploaded as a .md file, and whether the address is a mailto
  link, `<name@example.com>`, plain text or code. The page source
  contains no address at all, not even encoded. A click asks the server
  for that one address (`POST /p/{slug}/mail`, at most 30 per hour per
  network address, no cookie) and turns the button into a normal mailto
  link; an own link text such as "Write to me" stays on the button.
  Without JavaScript the address is not shown.

## [0.10.0] – 2026-11-30

The last version before the final design review (0.11.0) and 1.0.

### Added

- **Logos and favicons** by the owner: large logo above the sign-in, small
  logo in the header, favicons and web app manifest. The About page shows
  the logo, credits the typefaces of the logo (Firjar by Yazeed Omar,
  Kalam by Indian Type Foundry, both under the SIL Open Font License) and
  says that the logo is not covered by the AGPL.
- **`NOTICE`:** under section 7(e) of the AGPL no trademark rights are
  granted for the name and the logos; modified versions use their own.
  This is not a requirement to show them.
- **Account lock:** administrators lock and unlock accounts. Open sessions
  end at once; a locked account cannot sign in (the message appears only
  with the correct password) or reset its password. Nobody locks
  themselves, the last administrator or, outside the rules of the
  enterprise mode, a super admin.
- **Password change on request:** administrators can require a new
  password at the next sign-in, e.g. after a suspected leak. Until then
  only the change page works; the same password is refused. The date of
  the last change is recorded. There is deliberately no periodic forced
  change (BSI IT-Grundschutz ORP.4, NIST SP 800-63B).
- **Admin log:** invitations, role changes, reset links, locks, deletions,
  password change requests, pages and every changed setting (secrets by
  name only), with copies of names and addresses so entries outlive
  deleted accounts.
- **Sign-in events:** successful and failed sign-ins, wrong codes, refused
  attempts, password changes and resets, without IP address, device or
  the address entered; deleted after one year by the cron job.
- **Audit report** (Users → Audit report): system, roles and rights,
  every account (role, status, 2FA, created by, last sign-in, last
  password change), password rules, security settings, admin log,
  sign-in events and the enterprise logs for a chosen period. Print view
  and CSV; the CSV ends with its SHA-256 checksum, which the page shows
  too. Never contains passwords, histories or encrypted names.
- **Appearance** (Settings): own name and logos for an installation (PNG,
  JPEG or WebP, checked by content; SVG is refused). They appear in the
  header, on the sign-in page, in titles and in mails; mails then add
  "Runs on Password Swordfish Project". Footer and About page always name
  the software.
- **Enterprise mode – history rescue:** a password reset without recovery
  key no longer deletes the history if the company holds a copy of the
  old key. The entries are set aside; a super admin re-seals them for the
  new key with a reason, without seeing them, logged and with a mail to
  the user. The user can discard them; switching the mode off deletes
  them.
- **README** in English.

### Changed

- **CSS:** duplicate classes merged (e.g. one `.item-row` for sender and
  page lists), unused rules removed. Spacing unified with three values
  (`--gap-box`, `--gap-heading`, `--gap-below-button`, all 16 px): some
  gaps went from 20 or 14 px to 16 px.
- **Header:** up to 1280 px wide (was 1200 px) to make room for the logo;
  the administrator menu shows only icons below 1260 px (1360 px with the
  enterprise entry).
- **Privacy template:** recipients, third countries, retention, legal
  bases per purpose, obligation to provide data, no automated decisions,
  account lock, sign-in events, admin log, the rescue of a history and
  the permanent enterprise log (names of deleted accounts).
- Mail texts that mean the installation use its name (placeholder `:app`).

### Database

- Migration 012 (additive): `users.locked_at`, `password_changed_at`,
  `must_change_password`, `created_by`, `rescue_escrow`, `rescue_since`;
  `history_batches.pending_rescue`; new tables `admin_log` and
  `login_events`.

## [0.9.5] – 2026-11-30

### Changed

- **Deleting accounts in enterprise mode** (decision of the owner): only
  super admins can delete accounts, because the history of a deleted
  account is lost for the company too. Every deletion is recorded in the
  enterprise events ("Account deleted"). Admins see a lock with the
  reason in the user list; the server refuses as well. The confirmation
  says that the history is lost for the company. One rule for list,
  confirmation page and server (`AdminUserController::deleteBlocker()`);
  the last admin now also shows the lock instead of a button the server
  refused.
- **About page:** says that Password Swordfish Project is a purely
  private project, and that it is not affiliated with the archived GitHub
  Swordfish project or Swordfish Security.

## [0.9.4] – 2026-11-30

### Fixed

- **Login code after the enterprise mode** (reported by the owner): a
  super admin always signs in with a login code, so becoming super admin
  switched the own setting on. When the role ended (mode switched off, or
  removed as super admin) it stayed on, and every login still asked for a
  code. The previous setting is now kept and restored; the messages say
  so. Accounts that left the role before this version keep the code on
  and can switch it off under Account → "Login code by e-mail".

### Changed

- Settings: the hint under "Require the login code for all users" says
  that it applies to every account and that otherwise everyone decides
  in their own account.

### Database

- Migration 011 (additive): `users.twofa_before_super`.

## [0.9.3] – 2026-11-30

### Fixed

- **Language switch on pages opened from a mail link** (password reset,
  invitation, confirmation of a sender address): switching the language
  lost the token, and the page said the link no longer works. The token
  stands after "#" and is removed from the address bar once read; the
  switch now passes it on after "#" again, so it still never reaches the
  server. This also works after a failed submit.
- Address confirmation: a language chosen with the switch now wins over
  the owner's language; the switch reloads the link page instead of the
  form address. On the done page (link used up) the switch is hidden.
- Login page: "Forgot your password?" sat right under the button; links
  under a form now have space above them (also "Back to login" on the
  forgot-password and address-confirmation pages).

## [0.9.2] – 2026-11-30

### Changed

- Password reset guides the user: after the new password, two clear
  choices – "I have my recovery key" (field with format hint; everything
  is kept, the key stays valid) or "I no longer have it" (the
  consequences listed, explicit consent). Without JavaScript both parts
  show. Choosing the key without entering it gives a clear message.
- "Forgot password?" reminds to have the recovery key ready.
- Clearer texts: what the recovery key is for, when it is needed, and that
  it is not the same as the emergency codes (account, secrets page).

### Fixed

- User list: the delete button is no longer shown for super admins unless
  the viewer is another super admin and it is not the last one (the
  server refused it already). Deleting a super admin is recorded in the
  enterprise events.

### Added

- Account: "Check the key" – the user enters the recovery key they kept
  and sees at once whether it works. Nothing changes.
- **Login address as sender for mail commands** (decision of the owner):
  on activation (invitation link or installer) the login address is added
  to the user's sender list as confirmed, without a confirmation mail –
  the invitation link already proved it. It is sealed like every other
  sender address, has the DKIM check on and can be removed. This also
  happens when mail commands are switched off, and again after a reset
  without recovery key. If another account confirmed the address already,
  it is skipped; an unconfirmed claim of another account gives way.
  In the list the address is marked "Login address". Accounts from before
  0.9.2 (or users who removed it) get a button "Add login address".
  The reset texts say that the login address is added again after a
  reset without recovery key.

## [0.9.1] – 2026-11-30

### Changed

- **Enterprise mode only on an empty installation** (decision of the
  owner): it can be switched on in the installer (new section "Mode of
  operation", clearly labelled) or later only while the acting admin is
  the only account – no other active or invited accounts. Once others
  joined it can no longer be switched on, and switching off stays final
  (switching on again only while empty again). Reason: an installation in
  use – e.g. a public service – must never be switched over to give the
  operator access to existing passwords.
- Every account is covered from its activation, so a company can also read
  the history of someone who never signs in again (e.g. after leaving).
- The notice page after sign-in is gone (no longer needed: the notice is in
  the invitation and on the activation page). The mail "enterprise mode
  switched on" is gone too (nobody else exists at that point).

### Added

- Installer: choice "Standard (recommended)" or "Enterprise (for
  companies)" with explanation and warning; the done page shows the
  company recovery key.
- Tests: switching on is refused while other accounts exist and after
  switching off.

## [0.9.0] – 2026-11-29

Phase 6: enterprise mode – the only, transparent exception to the
anonymity rule (rule 12 in `CLAUDE.md`).

### Added

- Enterprise mode (admin page "Enterprise mode", off by default). Any admin
  can switch it on with their password and a confirmation word and becomes
  the first super admin; a company recovery key is shown once.
- Super admins: all admin rights, sign-in with a code is always required.
  Super admins appoint further super admins (each gets an own copy of the
  company key); the last super admin cannot be removed or deleted. With
  the company recovery key an admin can become super admin again.
- Opening a user's history: only with a reason, read only, for 60 minutes
  after the first opening. Optional four-eyes principle (needs two super
  admins): a second super admin approves or rejects the request.
- Every user's private key is sealed for the company: new accounts on
  activation, existing accounts after their next sign-in once they
  confirmed the notice (until then they can only sign out). This covers
  older and newer entries.
- Transparency: notice on the sign-in page, on the activation page, in
  the invitation mail, in the account and in the history; mails to all
  users when the mode is switched on or off; a mail to the user on every
  access (on by default; switching it off needs an explicit confirmation).
  The access log is visible to the user in the account and to super admins,
  cannot be deleted and stays after switching off. Events (switching,
  super admins, four-eyes) are logged too.
- Switching off deletes the company key and all escrow copies; super
  admins become admins again; all users get a mail.
- Privacy policy template: optional section for the enterprise mode.
  About page and history texts mention it while it is on.
- `View::tHtml()`: translations with markup values (e.g. dates).
- Migration 010 (additive): `enterprise_keys`, `key_escrow`,
  `enterprise_access`, `enterprise_events`, `users.enterprise_notify`,
  `users.enterprise_ack_at`.
- Tests: the whole key chain (switch on, notice, opening older entries,
  time window, four-eyes, appointing, recovery key, activation, switching
  off).

### Changed

- Confirmation dialogs: forms with more fields (password, checkbox) unfold
  in place (`data-inline`).
- Admin navigation: icons only a little earlier when the enterprise item
  is shown.

## [0.8.1] – 2026-11-29

Anonymity also towards the operator (new rule 12 in `CLAUDE.md`): names
and addresses users choose are no longer stored readable.

### Security

- Addresses for mail commands are no longer stored readable. They are
  sealed with the owner's public key, like the password history, so
  nobody who looks into the database – not even with the server key from
  `config/config.php` – can read them. Incoming mails are matched by a
  keyed hash of the address. The confirmation page reads the address with
  the token from the link only. Migration 007 converts existing addresses
  automatically (agreed exception to "additive only", see `CLAUDE.md`).
- After a password reset without recovery key the addresses for mail
  commands are deleted together with the history (they can no longer be
  decrypted); profiles, bookmarks and devices keep working and get
  numbered names ("Profile 1", …). The reset page says so.
- Names of own profiles, bookmark names, history labels (bookmark name or
  mail command) and device labels are sealed with the owner's public key
  (new helper `Psp\Vault`); only the logged-in owner reads them. Mail
  commands find own profiles by a keyed hash of the name. The bookmark
  page reads its title with the bookmark key; bookmarks from before 0.8.1
  are converted the first time their page is opened. Migration 008.
- The confirmation link for sender addresses carries the token after "#"
  (`/mail-sender/confirm#t=…`), so it appears in no server log. Links from
  before 0.8.1 (`?t=`) keep working until they expire.
- E-mail addresses are removed from the software's own lines in the server error
  log.
- Bookmarks no longer count their uses ("last used" stays).

### Fixed

- Public generator: "Random" was not marked as selected when the page
  opened.
- Activating a new account and resetting the password without recovery
  key failed since 0.8.0 (nested database transaction when the first
  profile was created). Transactions now join a running one.

### Added

- System profile: a shared profile that belongs to the installation and
  can never be deleted or made private; admins can change it (name, short
  name, options). It is the default for new accounts and the fallback
  when a user has no default, and it sets the starting options of the
  public generator. New accounts no longer get an own profile "Default";
  existing own profiles stay as they are. Migration 009 (additive).
- Short names for profiles (optional, e.g. "my20"), usable in mail
  commands as `pw my20`. Shortcuts that already mean something (e.g.
  "20z", "gb") are refused, at least one letter is required.
- The "pw-help" mail lists shortcuts and shared profiles, but deliberately
  not the user's own profiles; the profile page and the mail explain why.
- Notes: mail commands are less anonymous than the browser (account page,
  privacy policy template); Password Swordfish Project is not a password
  manager (history page, admin setting for notes).
- Migrations can be PHP files for steps that need PHP.
- `CLAUDE.md` rule 12: anonymity towards the operator as a principle.
- Tests: addresses, profile names, short names, bookmark names, history
  labels and device labels not readable in the database, readable for the
  owner, conversion of existing data, short name rules, log scrubbing.

## [0.8.0] – 2026-11-29

Phase 5: additional pages, About page, public generator, shared profiles.

### Added

- Additional pages (admin → "Pages"): imprint and privacy policy always
  exist, any number of further pages can be added. Title and text per
  language, written in Markdown or uploaded as a .md file (UTF-8, up to
  200 KB). Public addresses `/p/<slug>`, no login, no cookie.
- One main language for all pages (default English, selectable, also
  languages without a translated interface such as French). Text in the
  main language is required; only then a page appears in the footer (order
  and "show in footer" per page) and the imprint counts as filled in.
  Further languages are optional translations; visitors see their own
  language if it exists, otherwise the main language, with a note.
- Own Markdown converter `Psp\Markdown`, safe by construction: everything
  is escaped first, embedded HTML is shown as text, links only with
  https:, http:, mailto:, tel:, relative paths and anchors. Supports
  headings, paragraphs (line breaks kept, handy for addresses), lists,
  quotes, code, rules, bold, italic, links and bare https:// links.
- Privacy policy template (German and English) that describes what the
  software actually does (cookies `psp_session`, `psp_key`, `psp_device`,
  stored data, encryption, misuse protection, mail commands), with
  placeholders for operator, hosting, legal bases; inserted with one
  click (asks before replacing text). Marked as "not legal advice".
- About page (`/about`, linked in the footer): version, licence (AGPL),
  link to the source code (settable by the admin, AGPL section 13),
  components and their licences incl. the EFF attribution, how the
  project was made (with Claude by Anthropic), privacy in short.
- Public generator (`/generate`, optional): runs completely in the
  browser, no profiles, nothing stored, no cookie. Can only be switched on
  while the imprint has text and switches itself off if the imprint is
  emptied. The sign-in page links to it.
- Settings → "Public generator and About page": switch with status,
  source code link.
- Shared profiles: an admin shares one of their profiles with everybody
  ("Share with everyone"). It then belongs to the installation, not to the
  admin, and stays when that admin is deleted. All users see it in the
  group "For everyone" (profile list, generator, bookmarks; mail commands
  with `pw <name>`, an own profile with the same name wins), can choose it
  as their default and copy it as an own profile; only admins can change,
  make private again or delete it. When it is deleted or made private,
  bookmarks using it fall back to their user's default profile and users
  who had it as default get their own default back – nothing is left over.
- Router: path parameter `{slug}` (a-z, 0-9, hyphen).
- Migration 005 (`pages`, `page_texts`). Migration 006 (shared profiles:
  `profiles.user_id` may be NULL, `profiles.shared`,
  `users.default_profile_id`; agreed exception to "additive only", noted
  in `CLAUDE.md`).
- Tests: Markdown output and unsafe input, pages and shared profiles
  against the database, smoke checks that the new public pages set no
  cookie.

### Changed

- Footer: links to the pages with text and to "About" on every page.
- Admin navigation: new entry "Pages"; slightly tighter, and icons only
  below 1180 px, so it stays on one line.

## [0.7.2] – 2026-11-28

### Changed

- Settings → Mail commands: a status box at the top shows clearly whether
  mail commands are on (green) or off (yellow, with what to do). The switch
  sits in a highlighted box right above "Save". After saving, and after a
  successful connection test while mail commands are still off, a note
  next to the button says so.
- Info mail (`pw-info` / `pw-help`): new layout. The shortcuts are grouped
  (how it works, random, memorable, for both) in two columns that wrap
  cleanly on phones; examples and the user's profiles show what each
  command produces (e.g. "20 Zeichen · abc · ABC · 123 · !#$ · 126 Bit").
  The plain text part lists them as "code : explanation".
- Account: space between the card "Passwords by mail" and the cards above.

## [0.7.1] – 2026-11-28

### Changed

- Settings: the result of "Send test e-mail" and "Test connection" appears
  right next to the button (green with a check mark, red with the error),
  and the page scrolls there. Anchors land below the sticky header.
- Settings → Cron job: the description now says that the cron job answers
  mail commands.

## [0.7.0] – 2026-11-28

Phase 4: mail commands.

### Added

- Mail commands: send `pw` to the system mailbox (in the subject or as the
  first line of the text; empty lines and the signature separator `-- `
  are skipped, so the commands can live in a mail signature). The cron job
  reads the mailbox about once a minute and answers with fresh passwords,
  which are also stored in the encrypted history (source "Mail").
- Commands: `pw` (default profile), `pw <profile name>` (any case, spaces
  allowed), shortcuts such as `pw 20z gb zn sym` / `pw 20c uc num sym`,
  memorable `pw wort5 gb zn tz.` / `pw word5 uc num sep.`, count `mp3x` /
  `x3`, switching off with `-sym` / `ohne sym` / `no sym`, long forms such
  as "20 Zeichen, Großbuchstaben, Zahlen", and `pw-info` / `pw-help` for a
  list of all shortcuts. Only what is written applies; lower case stays on
  unless switched off. The user's language and English are always
  understood. Shortcuts live in `lang/<code>/commands.php`.
- Answers: each password large on its own line in a monospace font, plain
  text part included, marked as automatic (`Auto-Submitted`), threaded to
  the command mail, not stored in a sent folder. Unknown shortcuts get an
  explanation; when a limit is reached there is at most one notice per hour.
- Account → "Passwords by mail": the address to write to, the user's sender
  addresses (confirmed with a link sent to the address, valid 24 hours;
  an address belongs to one account only), DKIM check per address (on by
  default, switching it off asks for confirmation and explains the
  consequence), and the last mail rejected because of DKIM.
- Profiles: two ready-made commands per profile (`pw <name>` and the
  profile's settings as shortcuts), each with a copy button.
- Settings → "Mail commands": switch, address shown to users, IMAP server,
  port, encryption (SSL/TLS or STARTTLS; no unencrypted connections),
  folder, user, password (stored encrypted), connection test and a summary
  of the last run.
- Safety: every mail in the system mailbox is deleted after reading
  (before it is answered, so a failure never causes a second answer);
  unknown senders, unconfirmed addresses, failed DKIM checks, automatic
  mails (out-of-office, bounces, mailing lists) and own answers are ignored
  silently; at most 20 mails and 1 MB per mail per run; a database lock
  prevents overlapping runs. Limits count together with bookmarks.
- IMAP client, MIME parser and DKIM verification (RSA, Ed25519) adapted
  from the author's earlier project, without the PHP IMAP extension.
- Migration 004 (`mail_senders`).
- Tests: command parser, shortcuts of profiles, DKIM with a test key, the
  whole flow against the database with a mailbox in memory.
- `docs/INSTALL.md`: section on mail commands.

## [0.6.1] – 2026-11-28

Additions to phase 3: deleting and cleaning up the history, confirmations
in a dialog, bookmark fixes.

### Added

- History: select entries with a checkbox and delete them together
  ("All on this page" selects the current page; a group is always
  deleted as a whole).
- History: with an active filter, "Delete all filtered" deletes every
  matching entry on all pages.
- History: "Clean up history" with three actions: delete used entries
  (a group counts as used as soon as one password is marked), delete
  entries older than 7 days to 1 year (periods at or beyond the automatic
  deletion are hidden), and delete the whole history after typing a
  confirmation word ("löschen" / "delete").
- Database tests for the history cleanup (run with `PSP_TEST_DB`; they
  use the table prefix `psptest_` and remove it afterwards).
- Smoke test: follows the redirect after creating a bookmark and checks
  that reloading does not show the link again.

### Changed

- Bookmarks: after "Create" or "Create new link" the browser is
  redirected to the list (Post/Redirect/Get). Reloading the page no
  longer creates a second bookmark or another link; the link is shown
  exactly once.
- Bookmarks: the new link card has a button with the bookmark's name to
  drag to the bookmarks bar (so the browser bookmark gets that name; a
  plain click shows a hint instead of using up a generation), "Try it"
  next to it, and "Done", which asks whether the bookmark was saved.
  The drag area is hidden on touch devices.
- Bookmark page: the page title is only the bookmark's name, so a
  browser bookmark saved from it is named cleanly (exception to rule 10
  in `CLAUDE.md`).
- Confirmations (delete, block, new link, new recovery key, new cron
  password) open in a dialog instead of unfolding inside the row, so
  lists keep their layout. Without JavaScript they open as a small panel
  below the icon (on phones at the bottom of the screen).
- History on phones: date, source and the delete icon share the first
  line, the password with its buttons the second.
- Bookmark page: more space between "Regenerate" and the note "Saved in
  your history".

### Fixed

- History counter: "1 entry" instead of "1 entries".

## [0.6.0] – 2026-11-28

Phase 3: functional bookmarks, limits, device approval.

### Added

- Bookmarks (menu "Bookmarks"): a browser bookmark opens a page with
  fresh passwords, without login. Settings per bookmark: default profile,
  a linked profile (changes apply immediately) or own fixed settings
  (random or memorable, 1 to 5 passwords). Every generated password is
  stored in the owner's encrypted history (source "Bookmark" with the
  bookmark's name), including those replaced with "Regenerate".
- The key stands after "#" in the link, so browsers never send it to the
  server in the address; the page sends it in a header. Only an HMAC of
  the key is stored. The link is shown once; "Create new link" replaces
  it, "Block" disables it, "Delete" removes the bookmark (history stays).
- Device approval (optional per bookmark): the bookmark only works in
  browsers where the user logged in once and approved the device (cookie
  `psp_device`, only an HMAC stored). Devices are listed with browser and
  system and can be blocked or removed one by one. A bookmark page on an
  unapproved device offers the approval and returns to the bookmark.
- Limits for requests without login, per user over all ways together
  (bookmarks now, mail commands later): single passwords 5 in 10 minutes,
  10 per hour, 30 per day; groups (2–5 passwords) 2 per hour, 4 per day.
  Adjustable under Settings → Limits. The bookmark page shows from when it
  works again. Invalid keys are limited per IP address.
- Deleting a profile names the linked bookmarks; they switch to the
  default profile and show a notice.
- After login, users return to the page they wanted to open (e.g. the
  device approval) instead of the generator.
- Database migration 003 (tables `bookmarks`, `devices`, `usage_log`).

### Changed

- The bookmark page and the API set no cookie unless the device has been
  approved. The language switch is hidden there (its link would drop the
  key).

## [0.5.0] – 2026-11-28

Phase 2: memorable passwords.

### Added

- Generator mode "Memorable": random words from a word list, 3 to 12
  words (default 5). Separator hyphen, dot, underscore, space or a random
  digit; capital first letters and one added digit can be switched on and
  off. Word list in the language of the account or chosen explicitly
  (German or English). Long passphrases wrap between words.
- Word lists: English EFF Large Wordlist (7,776 words, CC BY 3.0 US) and
  German list de-7776 by dys2p (CC0). An exclude list removes a few
  unpleasant German words without changing the original file. Sources and
  licences in `lang/<code>/words/SOURCE.md` and `docs/THIRD_PARTY.md`.
- Profiles can store either type ("Random" or "Memorable"); the form
  shows only the fields of the chosen type. The profile list shows a
  summary for memorable profiles too.
- Server-side generator for memorable passwords (for bookmarks and mail
  commands later), tested against the browser version.
- Route `/words?lang=…` delivers a word list to the browser (public data,
  no login, no cookie, long caching).

## [0.4.0] – 2026-11-28

### Added

- Lower case letters can be switched off like the other character types
  (generator tile "abc", profile switch). Any combination works, for
  example only capital letters and digits, or digits only. Without any
  character type the generator shows a notice instead of a password and
  profiles cannot be saved. Profiles saved before keep lower case on.
- Large minus and plus buttons next to the number fields (length and
  number of passwords in the generator and in profiles). Holding a
  button repeats the step and speeds up. The browser's own tiny arrows
  are hidden.

### Fixed

- The generator opens with the default profile again. Since profiles are
  listed alphabetically, it used the first profile in the list instead.
- The length slider no longer shows a rectangular frame when focused.
- "More passwords": the number field moves below the heading on narrow
  screens instead of sticking out of the card.

## [0.3.0] – 2026-11-28

New design, generator in three columns, visible cron credentials.

### Added

- Settings: the cron password can be shown (eye button) and copied.
  "Change credentials" sets your own user name and password for the cron
  job; "Create new cron password" still creates a random one.

### Changed

- New design: project colour #1B7CC0 (from the logo) instead of teal,
  light design only (the dark design is gone), light header with the
  project name as a word mark until the small logo is ready, large
  rounded cards, round buttons. Text and filled buttons use the darker
  #176FAE so white text stays readable (WCAG AA).
- Generator page rebuilt in three columns on wide screens: settings on
  the left (type, length with slider, character tiles ABC / 123 / !&*,
  look-alike characters), password with "Copy" and "Regenerate" in the
  middle, strength as a half-circle gauge with cracking time on the
  right. Two columns on tablets, one column on phones.
- Character colours in the main password: capital letters green, digits
  gold/orange, symbols violet.
- "More passwords": always visible below the password, as a scrollable
  list with one password per line and a separating line, a copy button
  per line, "Copy all" and text download. 5 passwords by default, up to
  500. No character colours in this list. The number is no longer part
  of the comparison with the selected profile.
- Copying a single password (main password or one line) stores just that
  password; "Copy all" and the download store the whole list as one
  group.
- HTML e-mails use the new project colour.
- The cron password is now stored encrypted with the server key (like the
  SMTP password) instead of only as a hash, so administrators can see it.
  Existing installations switch over automatically on the next successful
  cron run; until then the settings say the password is not known.

### Fixed

- Header: the navigation buttons no longer touch the lower edge of the
  header when the menu wraps onto a second line.

### Removed

- Dark design.

## [0.2.0] – 2026-11-28

Improvements after testing version 0.1.0.

### Added

- Show/hide button next to every password field.
- Copy buttons for cron address, user name and password (installer and
  settings).
- Confirmation dialog with a required checkbox before leaving a page that
  shows a recovery key or emergency codes.
- Generator: "Reset" button that restores the settings of the selected
  profile after changes; star button to make the selected profile the
  default (with confirmation).
- History: copy all passwords of a request and download them as a text
  file; "Show all" button that decrypts every entry on the page.
- Account option "Always show passwords in the history" (off by default,
  migration 002 adds the column `show_passwords`).
- User list: every column can be sorted by clicking its header.

### Changed

- The full name "Password Swordfish Project" is now used everywhere users
  see it: default e-mail sender name, e-mail texts, page titles, header.
  A unit test guards against the short form.
- Installer: hints for database server and port; an empty port falls back
  to 3306 (database) or 587/465 (mail).
- Generator: "Regenerate" is now a large primary button next to "Copy" and
  stays available when several passwords are shown. The number of
  passwords is set next to the profile above the output, and long lists
  scroll, so the field no longer moves while counting up.
- Profiles are listed alphabetically; changing the default only moves the
  "Default" label. Chips (labels) are smaller and have one fixed height.
- User list: sorted by name by default, so the order no longer changes
  after a role change. Deleting a user now asks in a dialog where the
  e-mail address has to be typed (a confirmation page is used without
  JavaScript). On small screens each user is shown as a compact card.
- Administrators can no longer delete their own account; the button is
  hidden and the server refuses it. Another administrator has to do it.
- Administrators can no longer change their own role either; the role
  field in their own row is locked and the server refuses the change.
  Together with the rule above, the acting administrator always stays an
  administrator, so a single remaining account is always one.

### Fixed

- Copy button no longer touches the frame of the recovery key box.
- Status labels and action icons in the user list are aligned.
- The cron table in the settings no longer makes the page wider than a
  phone screen.

## [0.1.0] – 2026-11-27

First runnable version (phase 1).

### Added

- Browser-based installer: configuration file, database tables, first
  administrator, SMTP settings, cron credentials.
- Login with optional six-digit code by e-mail; ten single-use emergency
  codes; emergency switch `disable_2fa` in the configuration file.
- No cookies before login: the login page sets none; the login form is
  protected by an origin check instead of a session token.
- Per-user encryption of the password history (X25519 sealed boxes);
  private key protected by the login password (Argon2id) and by a
  recovery key shown once.
- Invitations, password reset with or without recovery key, password
  change, sign-out of other devices.
- Roles administrator and user; at least one administrator always
  remains. Administrators cannot read anyone's history.
- Password generator (random characters) in the browser with strength
  rating and cracking-time estimate; 1 to 500 passwords per request,
  text file download from 21 passwords on.
- Generator profiles with a default profile.
- History with sources, "used" marker, optional encrypted notes,
  grouping of multi-password requests, filters, 20 entries per page.
- Global settings: default language, automatic deletion of history
  entries (never, 30, 180 or 365 days), required login code, notes.
- Cron endpoint with HTTP Basic authentication for clean-up tasks.
- German and English interface and e-mails; further languages can be
  added as folders in `lang/`.
- Material-style interface in teal with light and dark theme; all fonts,
  icons and libraries bundled.
- Tests: unit tests (`tests/run.php`), browser/PHP parity
  (`tests/parity.js`), end-to-end smoke test (`tests/smoke.sh`).

### Earlier

- Project skeleton: directory layout, licence (AGPL-3.0-or-later),
  security policy, editor and Git settings, architecture notes.
