# Third-party components

Password Swordfish Project bundles the following components so that no
external resources are loaded at runtime. Their licence texts are
included next to the files.

| Component | Version | Licence | Location |
|---|---|---|---|
| [PHPMailer](https://github.com/PHPMailer/PHPMailer) | 7.5.0 | LGPL 2.1 | `vendor/phpmailer/` (only `src/Exception.php`, `src/OAuthTokenProvider.php`, `src/PHPMailer.php`, `src/SMTP.php`; unmodified) |
| [Roboto](https://github.com/googlefonts/roboto-classic) (via Fontsource 5.3.0) | – | SIL Open Font License 1.1 | `public/assets/fonts/roboto/` |
| [Roboto Mono](https://github.com/googlefonts/RobotoMono) (via Fontsource 5.3.0) | – | SIL Open Font License 1.1 | `public/assets/fonts/roboto-mono/` |
| [EFF Large Wordlist](https://www.eff.org/deeplinks/2016/07/new-wordlists-random-passphrases) by the Electronic Frontier Foundation | 2016 | CC BY 3.0 US (attribution) | `lang/en/words/general.txt` (dice numbers removed, words unchanged) |
| [German word list de-7776](https://github.com/dys2p/wordlists-de) by dys2p | v1 | CC0 1.0 (offered as Unlicense, CC0 or BSD-3) | `lang/de/words/general.txt` (unchanged; `general.exclude.txt` lists words this project skips) |
| Common passwords from [SecLists](https://github.com/danielmiessler/SecLists) (`Passwords/Common-Credentials/xato-net-10-million-passwords-1000000.txt`) by Daniel Miessler and contributors | master, 2026-12-01 | MIT | `app/data/common-passwords.txt` (only entries of 12 to 64 characters, lower case, duplicates removed; 46,146 lines), licence in `app/data/common-passwords.LICENSE` |
| [Material Symbols](https://github.com/google/material-design-icons) (outlined, weight 400, via `@material-symbols/svg-400` 0.49.0) | 0.49.0 | Apache License 2.0 | `app/views/icons/` |

Only the font subsets `latin` and `latin-ext` in the weights 400, 500
and 700 (Roboto) and 400 and 500 (Roboto Mono) are included.

Only the icons used by the interface are included. The `width` and
`height` attributes were removed from the SVG files; the drawing paths
are unchanged.

Details on the word lists are in `lang/<code>/words/SOURCE.md`.

## Project logo

The logos in `public/assets/img/logo/` and the icons in
`public/assets/favicon/` (and `public/favicon.ico`) were designed by Yves
Apel: Copyright (C) 2026 Yves Apel, **all rights reserved**. They are not
covered by the AGPL. Installations and distributions of unmodified
official releases may use them; modified versions must remove or replace
them (see `NOTICE`; the README lists the files and how to replace them). The lettering is
embedded as shapes; these typefaces were used, both under the SIL Open Font License 1.1, and are not shipped:

- [Firjar](https://fonts.google.com/specimen/Firjar) by Yazeed Omar
- [Kalam](https://fonts.google.com/specimen/Kalam) by Indian Type Foundry
