# Instructions for AI coding assistants

This project is developed with the help of Claude (Anthropic). This file
holds the rules every AI-assisted change must follow. Human contributors
are welcome to follow them too. See `docs/ARCHITECTURE.md` for the full
picture.

## Hard rules

1. **Neutrality:** never mention specific hosting providers, mail providers
   or password managers in code, comments, examples or docs. Use
   `example.com` / `example.org`.
2. **Randomness:** only `random_int()`, `random_bytes()`,
   `Random\Randomizer` with `Random\Engine\Secure`, or
   `crypto.getRandomValues()`. Never `rand()`, `mt_rand()`, `str_shuffle()`,
   `shuffle()`, `array_rand()` or `Math.random()`.
3. **No external resources:** no CDNs, remote fonts, analytics or tracking.
   Third-party libraries are bundled in `/vendor` and listed with their
   licences.
4. **No cookies before login:** the login page and the public generator must
   not set any cookie.
5. **CSP:** no inline `<script>` or `style=""` in web pages. Inline styles are
   allowed only in HTML e-mails.
6. **Never commit** `config/config.php` or anything in `storage/`.
7. **Database changes** only as additive migrations in `app/migrations/`.
   Exceptions agreed with the owner: migration 006 (`profiles.user_id`
   may be NULL for shared profiles), migration 007 (readable sender
   addresses are replaced by encrypted ones; older versions then cannot
   answer mail commands from them) and migration 008 (readable names of
   own profiles, bookmarks, history labels and devices are replaced by
   encrypted ones; older versions show placeholders). Such exceptions must never lose data
   and must keep older versions running.
8. **Texts** only in `lang/<code>/`; English is the fallback.
9. **Comments and docs in English.** Every PHP file starts with the licence
   header from `docs/ARCHITECTURE.md` and `declare(strict_types=1);`.
   JavaScript, CSS, shell and SQL files carry the short licence comment
   described there (pointer to `LICENSE` and `NOTICE`, AGPL section 7).
10. **Project name:** always write the full name "Password Swordfish
    Project" in anything users see (interface, e-mails, sender name,
    titles, docs). The short form "PSP" is only for code and internals.
    Exception: the bookmark page (`/g`) uses only the bookmark's name as
    page title, so a browser bookmark saved from it is named cleanly.
    An installation may set its own name and logos (Settings → Appearance,
    `Psp\Branding`). Texts that mean the installation use the placeholder
    `:app`, which becomes that name; texts that mean the software (footer,
    About page, licence notes) keep the full project name.
11. **Every change** updates `CHANGELOG.md` and, once versioning exists,
    the version constant. The pull request description lists exactly which
    folders and files must be uploaded.

12. **Anonymity:** the project stays as anonymous as possible, also towards
    the owner and operator of an installation. Data about what users do
    (history, addresses, names they choose) is stored so that nobody who
    looks into the database or has `config/config.php` can read it:
    sealed with the user's public key, or as a keyed hash where the server
    only has to recognise a value. Readable only what the server needs
    without the user being logged in, and only as long as needed. Every
    new feature is checked against this rule (`Psp\Vault` seals and
    opens such values). Exception: the enterprise
    mode, with permanent transparency for the users.

## Workflow

- Work on the `develop` branch; one pull request per phase into `main`.
- The repository owner reviews, tests and merges.
- Commit messages end with `Co-Authored-By: Claude <noreply@anthropic.com>`.
