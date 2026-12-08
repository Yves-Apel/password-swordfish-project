# Installation

This guide describes a typical installation on shared web hosting.
No shell access is needed; everything is done with an FTP client and the
hosting control panel.

## 1. Requirements

- PHP 8.2 or newer (8.4 recommended) with the extensions `sodium`,
  `pdo_mysql`, `mbstring` and `openssl`
- MariaDB 10.6+ or MySQL 8+
- A (sub)domain with HTTPS whose document root can be set to a folder
- A cron service that can call a URL, ideally every minute
- An e-mail account for outgoing mail (SMTP)

## 2. Prepare the hosting

1. Create a (sub)domain, e.g. `pw.example.com`, and enable HTTPS.
2. Select PHP 8.2 or newer for it.
3. Create an empty database and note host, name, user and password.
4. Create an e-mail account for outgoing mail, e.g. `noreply@example.com`,
   and note SMTP server, port, encryption, user name and password.

## 3. Upload the files

1. Upload the whole project folder to the server, e.g. to
   `/password-swordfish/`.
2. Point the document root of the (sub)domain to the `public/` folder,
   e.g. `/password-swordfish/public/`.
3. Make sure the web server can write to `storage/` and, ideally, to
   `config/`.

> Only `public/` must be reachable from the web. All other folders
> contain an `.htaccess` file that denies access as a second line of
> defence.

## 4. Run the installer

Open the address of the installation in a browser. You are redirected to
the installer automatically.

**Installation code.** So that only the owner of the server can finish the
installation, the installer writes a random code to the file
`storage/install-code.txt` when it is opened for the first time. Open this
file with your FTP program or the file manager of your hosting provider
and copy the code into the first field. The file is deleted after the
installation; it is never part of the download.

The installer asks for:

- the installation code
- the address of the installation (with `https://`)
- the database credentials and an optional table prefix
- name, e-mail address and password of the first administrator
- the SMTP account for outgoing mail
- optionally, the mailbox for passwords by e-mail (IMAP, see section 7)

The mail servers are stored in `config/config.php`, not in the database.
Administrators cannot change them in the web interface (whoever controls
the mail server could read login codes and reset links). If you leave the
fields empty, the file contains the `mail` section with instructions;
fill it in later and upload the file again.

When it has finished, it shows:

- the **recovery key** of the administrator account
- ten **emergency codes** for the second login step
- the **cron job** address, user name and password

All of them are shown only once. Store them in a safe place.

If the installer cannot write `config/config.php`, it shows the file
content. Save it as `config/config.php` and upload it by FTP.

## 5. Set up the cron job

Create a cron job in the hosting control panel that calls the address
shown by the installer, e.g. `https://pw.example.com/cron`, every minute,
with HTTP Basic authentication:

- user name: `cron`
- password: as shown by the installer

If the cron service cannot send a user name and password, append
`?key=PASSWORD` to the address instead. The password may then appear in
server logs.

## 6. First login

Log in with the administrator account. Unless the emergency switch is
set, a six-digit code is sent to your e-mail address after the password.
Under **Settings** you can send a test e-mail and adjust all options.

## Changing the mail servers

Open `config/config.php` (download it by FTP), change the values in the
section `mail` → `smtp` (outgoing mail) or `mail` → `imap` (mailbox for
passwords by e-mail), save the file and upload it again. The comments in
the file explain every value. Then send a test e-mail under **Settings**.

## 7. Mail commands (optional)

Users can get passwords by e-mail: they send `pw` (or `pw` with
shortcuts) to a mailbox, the cron job reads it about once a minute and
answers.

1. Create a mailbox **only for this purpose**, e.g. `pw@example.com`:
   no forwarding, no catch-all. Every mail in it is deleted after it was
   read, including mails from unknown senders.
2. Enter the IMAP server, port, encryption (SSL/TLS on port 993 or
   STARTTLS on port 143), user name and password of that mailbox, and the
   address users should write to: in the installer, or later in the
   section `mail` → `imap` of `config/config.php`. Unencrypted IMAP
   connections are not supported.
3. Under **Settings → Mail commands**, click **Test connection**, then
   switch mail commands on.
4. Answers are sent with the SMTP settings above. They are not stored in
   a "Sent" folder.
5. Each user adds the addresses they write from under **Account →
   Passwords by mail** and confirms them with the link sent to each
   address. By default a mail is answered only if it carries a valid DKIM
   signature of the sender's domain; users can switch this off per
   address.

The PHP IMAP extension is not needed; the software talks IMAP over an encrypted
socket. DKIM keys are looked up with PHP's DNS functions.

## Updating

1. Upload all folders **except `config/` and `storage/`** and overwrite
   the existing files.
2. Open the installation in the browser. Database changes are applied
   automatically on the first request.

From 1.1.x to 1.2.0: the mail servers move from the database into
`config/config.php`. This happens automatically on the first request if
the file is writable for PHP (usually the case). Otherwise **Settings**
shows the section to paste into the file; enter the two passwords there
and upload the file.

Never overwrite or delete `config/config.php`: it contains the master
secret. Without it, encrypted settings can no longer be read.

## If e-mail delivery fails

- Log in with one of your emergency codes instead of the e-mail code.
- If you have no emergency code left, set `'disable_2fa' => true` in the
  `security` section of `config/config.php`, log in, fix the mail
  settings in the `mail` section and set the value back to `false`.

## Without URL rewriting

On servers without `mod_rewrite`, set `'pretty_urls' => false` in the
`app` section of `config/config.php`. Links then look like
`https://pw.example.com/index.php/history`.

## Local development

```sh
php -S 127.0.0.1:8080 -t public tests/dev-router.php
```

The installer accepts `http://` for `localhost` and `127.0.0.1`. With
`'transport' => 'log'` in the `mail` section of `config/config.php`,
e-mails are written to `storage/logs/mail.log` instead of being sent.

Tests:

```sh
php tests/run.php                 # unit tests
node tests/parity.js              # browser and PHP generator agree
bash tests/smoke.sh               # end-to-end, see comments in the file
```
