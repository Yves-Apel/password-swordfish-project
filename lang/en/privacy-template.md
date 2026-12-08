> **Template – check and complete before publishing.** It describes what the software Password Swordfish Project does. Fill in or delete everything in [square brackets]. Not legal advice. Delete this paragraph before publishing.

## 1. At a glance

This service generates passwords for signed-in users. Accounts are created by an administrator; there is no public sign-up. The site loads nothing from other servers (no third-party fonts, scripts or images) and uses no tracking, no analytics and no advertising. Cookies are set only after signing in. Processing is based on the GDPR and the German TDDDG.

## 2. Controller

[Name, address]
E-mail: [e-mail address]

## 3. Hosting and server logs

This site is hosted by [hosting provider, location of the servers]. With every request the web server automatically records: IP address, date and time, the address requested, the page you came from (referrer), and browser and operating system. This is technically necessary to deliver the site and run it securely. The logs are deleted after [period] and not combined with other data.

- **Legal basis:** Art. 6 (1) (f) GDPR (legitimate interest in secure and error-free operation).
- **Data processing agreement:** [A data processing agreement pursuant to Art. 28 GDPR has been concluded with the hosting provider.]

## 4. Cookies

The sign-in page and the public generator set no cookie. After a successful sign-in:

- **psp_session** – keeps you signed in. Deleted when the browser is closed; invalid after 12 hours at the latest, or after 2 hours without activity.
- **psp_key** – holds a key with which only your browser can open the encrypted history during the session. Same lifetime as psp_session.
- **psp_known** – marks this browser as one that signed in successfully before, so that wrong passwords typed by strangers cannot lock you out. Contains only an expiry date and a check value (no name, no address); nothing about it is stored on the server. Valid for 180 days; worthless after a password change.
- **psp_device** – only if you use device approval for a bookmark. Random identifier of this browser (on the server only as a check value), valid for about 400 days or until you remove the approval.

All cookies are technically necessary; no consent is required for them (§ 25 (2) TDDDG).

## 5. What is stored for your account

- **Account:** name, e-mail address, language, role, status (invited, active, locked), when and by whom it was created, last sign-in, last password change, a lock if any. The password only as a check value (hash).
- **Encryption:** every account has its own key pair; the private key is encrypted with your password. Recovery key and emergency codes only as check values.
- **History:** passwords, notes and the label of the source are encrypted with your key. Neither administrators nor the operator can read them. Only the date, the kind of source (web, bookmark, mail), the "used" mark and the group are readable.
- **Profiles, bookmarks, devices:** your settings and the times of last use. Their names are encrypted with your key; bookmark keys and device identifiers only as check values or encrypted. Profiles an administrator shares with everyone belong to the installation; their names are readable.
- **Sign-in events:** successful and failed sign-ins, wrong codes, password changes and resets, with time and account, without IP address and without device details.
- **Admin log:** actions of administrators (e.g. account invited, locked, deleted, settings changed) with time and the name and address of the administrator and of the account concerned. It serves as evidence and never contains passwords, histories or encrypted names.
- **Protection against misuse:** failed sign-in attempts and requests without sign-in (bookmarks, mail commands, showing e-mail addresses on these pages) are counted with a check value of the IP address or e-mail address, not with the address itself.

**Legal bases:** account and features: [Art. 6 (1) (b) GDPR; for employees the applicable provision on employee data protection]. Sign-in events, admin log and protection against misuse: Art. 6 (1) (f) GDPR (legitimate interest in the security of the service and in evidence).

## 6. Without signing in

- **Public generator** [only if switched on]: the passwords are created in your browser and never leave your device. Nothing is stored, no cookie.
- **E-mail addresses on these pages** are not in the page text. A click on "Show e-mail address" loads them from the server; the request is counted as described under "Protection against misuse".

## 7. Passwords by e-mail

[Delete this section if mail commands are switched off.]

- Your sign-in address is already set up as a sender; you can remove it. Further sender addresses are encrypted with your key and also stored as a check value.
- Command e-mails are fetched from the system mailbox and deleted right away. To check the sender, the public DKIM key of the sender's domain is looked up in the DNS.
- The answer is sent to your address via [mail service]. On the way and in your mailbox the terms of your mail provider apply.
- Mail commands are less anonymous than the browser: whoever runs the system mailbox can see senders and commands and – if the mail service keeps copies of sent e-mails – the answers too. [State whether the mail service keeps copies of sent e-mails]

## 8. [Enterprise mode only] Access by super admins

[Delete this section if enterprise mode is not switched on.]

Your private key is additionally locked with a key of the company. Super admins ([function or department]) can use it to open your history and your encrypted names and addresses – only with a reason[ and approval by a second super admin] and for 60 minutes each time. Every access is logged permanently; you see the log in your account and get an e-mail by default. Purpose: [e.g. legal obligations, access during absence or after leaving]. Legal basis: [e.g. Art. 6 (1) (c) or (f) GDPR; a works agreement if applicable].

If you reset your password without the recovery key, your old history is set aside. A super admin can seal it again for your new password without seeing any entries; this is logged and you get an e-mail. You can also discard the entries yourself.

Only super admins delete accounts, and every deletion is logged. Reason: [e.g. records of the company it may or must keep]. You can still use the data export.

## 9. Contact by e-mail

If you write to me or us, your message is stored to handle the request and possible follow-up questions. It is not passed on without your consent. Legal basis: Art. 6 (1) (f) GDPR (legitimate interest in answering requests).

## 10. Recipients and retention

Data only goes to service providers needed for operation and acting on our behalf: [hosting provider] and [mail service]. [No data is transferred to countries outside the EU or EEA. / Name the third country and the legal basis.]

- **Account:** until you or an administrator delete it. [rule if any, e.g. after leaving]
- **History:** [period set in the settings] or until you delete it.
- **Sign-in events:** one year.
- **Admin log:** [period; the software does not delete it by itself]. Kept after an account is deleted.
- **Protection against misuse:** one day at most.
- **Server logs:** [period, see section 3].

An account cannot be set up without an e-mail address; all other details are voluntary. There is no automated decision-making and no profiling (Art. 22 GDPR).

## 11. Your rights

- Access (Art. 15 GDPR)
- Rectification (Art. 16 GDPR)
- Erasure (Art. 17 GDPR)
- Restriction of processing (Art. 18 GDPR)
- Data portability (Art. 20 GDPR)
- Complaint to a data protection supervisory authority (Art. 77 GDPR)[, e.g. the competent authority]

**Right to object (Art. 21 GDPR):** where data is processed on the basis of legitimate interests (Art. 6 (1) (f) GDPR), you can object to this processing at any time on grounds relating to your particular situation.

Encrypted content (history, names, addresses) can only be seen by you after signing in; information provided by the operator therefore does not include it in plain text. You exercise two rights yourself, under **Account → Your data**:

- **Export data:** a file (JSON) with everything stored about your account; encrypted content only as a count.
- **Delete account:** deletes account, history, profiles, bookmarks, devices and sender addresses immediately and for good. Sign-in events remain until their deletion period without reference to you; the admin log only notes that an account deleted itself. [Not possible in enterprise mode, see section 8.]

Updated: [date]
