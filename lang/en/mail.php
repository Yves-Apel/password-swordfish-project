<?php
/**
 * Password Swordfish Project – English e-mail texts.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

return [
    'mail.hello' => 'Hello :name,',

    'mail.code.subject'  => 'Your login code',
    'mail.code.intro'    => 'Here is your code for logging in to :app:',
    'mail.code.validity' => 'The code is valid for 10 minutes and works once.',
    'mail.code.ignore'   => 'If you did not try to log in, someone knows your password. Change it as soon as possible.',

    'mail.invite.subject'  => 'Your invitation to :app',
    'mail.invite.intro'    => ':inviter has invited you to :app, a password generator with an encrypted history. Click the button to choose your password and activate your account.',
    'mail.invite.login_name' => 'Your sign-in name is this e-mail address: :email',
    'mail.invite.password_rules' => 'Your password needs: :rules',
    'mail.invite.generator' => 'You can create a suitable password here: :url',
    'mail.invite.validity' => 'The link is valid for 7 days.',
    'mail.invite.button'   => 'Activate account',

    'mail.reset.subject'     => 'Choose a new password',
    'mail.reset.intro'       => 'You asked to reset your password. Click the button to choose a new one.',
    'mail.reset.admin_intro' => 'An administrator has started a password reset for your account. Click the button to choose a new password.',
    'mail.reset.validity'    => 'The link is valid for 24 hours. Have your recovery key at hand if you want to keep your password history.',
    'mail.reset.ignore'      => 'If you did not ask for this, you can ignore this e-mail. Your password stays the same.',
    'mail.reset.button'      => 'Choose new password',

    'mail.test.subject' => 'Test e-mail from :app',
    'mail.test.body'    => 'Outgoing mail works. You can delete this e-mail.',

    // Mail commands (phase 4)
    'mail.sender.subject' => 'Confirm the address for mail commands',
    'mail.sender.intro' => ':name wants to request passwords by mail at :app from this address. Click the button to confirm the address.',
    'mail.sender.someone' => 'Someone',
    'mail.sender.validity' => 'The link is valid for 24 hours.',
    'mail.sender.ignore' => 'If this was not you, you can ignore this e-mail. Nothing happens without confirmation.',
    'mail.sender.button' => 'Confirm address',
    'mail.cmd.subject_one' => 'Your password',
    'mail.cmd.subject_many' => 'Your :count passwords',
    'mail.cmd.intro' => 'For your command ":command":',
    'mail.cmd.delete_hint' => 'Delete this mail as soon as you have taken over the password. It is also stored in your encrypted history.',
    'mail.cmd.delete_hint_many' => 'Delete this mail as soon as you have taken over the passwords. They are also stored in your encrypted history.',
    'mail.cmd.limit_subject' => 'Limit reached',
    'mail.cmd.limit_text' => 'You requested many passwords by mail or bookmark in a short time. It works again from :time. Logged in to the browser there are no limits.',
    'mail.cmd.limit_once' => 'Until then you get at most one such notice per hour; further commands are not answered.',
    'mail.cmd.error_subject' => 'Command not understood',
    'mail.cmd.error_unknown' => 'I did not understand: :tokens',
    'mail.cmd.error_no_class' => 'With these settings no character type is left. Name at least one, e.g. uc (upper case) or num (numbers).',
    'mail.cmd.error_info' => 'Send ":info" to get a list of all shortcuts.',
    'mail.cmd.info.subject' => 'Mail commands: all shortcuts',
    'mail.cmd.info.section_start' => 'How it works',
    'mail.cmd.info.section_random' => 'Random passwords',
    'mail.cmd.info.section_memorable' => 'Memorable passwords',
    'mail.cmd.info.section_more' => 'For both',
    'mail.cmd.info.section_examples' => 'Examples',
    'mail.cmd.info.section_shared' => 'Profiles for everyone',
    'mail.cmd.info.own_profiles' => 'Your own profiles are deliberately not listed in this mail: their names and short names are stored encrypted. You find them in the portal under Profiles.',
    'mail.cmd.info.default' => 'your default profile',
    'mail.cmd.info.profile' => 'a specific profile (name or short name)',
    'mail.cmd.info.info' => 'this overview',
    'mail.cmd.info.length' => 'length in characters (:min to :max, otherwise 16)',
    'mail.cmd.info.lower' => 'lower case – always on, switch off with :off',
    'mail.cmd.info.upper' => 'upper case',
    'mail.cmd.info.digits' => 'numbers',
    'mail.cmd.info.symbols' => 'symbols',
    'mail.cmd.info.unambiguous' => 'only unambiguous characters (without I l 1 O 0 o)',
    'mail.cmd.info.words' => 'memorable from 5 words (:min to :max), separated by "-"',
    'mail.cmd.info.upper_mem' => 'each word with a capital first letter',
    'mail.cmd.info.digits_mem' => 'a digit at the end of one word',
    'mail.cmd.info.sep_dot' => 'dot as separator',
    'mail.cmd.info.sep_underscore' => 'underscore as separator',
    'mail.cmd.info.sep_space' => 'space as separator',
    'mail.cmd.info.sep_digit' => 'random digit as separator',
    'mail.cmd.info.count' => '3 passwords at once (at most :max)',
    'mail.cmd.info.off' => 'switch something off, also ":example"',
    'mail.cmd.info.english' => '',
    'mail.cmd.info.intro' => 'Write "pw" at the start of the subject or in the first line of the mail. Empty lines and the signature separator "-- " are skipped, so you can put the commands in a signature.',
    'mail.cmd.info.rule' => 'With shortcuts only what is written applies: character types you do not name are off. Exception: lower case is on unless you switch it off.',
    'mail.cmd.info.profile_word' => 'profile name',

    // Enterprise mode (phase 6)
    'mail.invite.enterprise' => 'Important: this installation runs in enterprise mode. Super admins can open your history with a reason; every access is logged and shown to you in your account. By activating your account you confirm this notice.',
    'mail.enterprise.disabled_subject' => 'Enterprise mode switched off',
    'mail.enterprise.disabled_intro' => 'The enterprise mode was switched off for this installation of Password Swordfish Project.',
    'mail.enterprise.disabled_details' => 'All company keys were deleted. From now on nobody but you can read your history.',
    'mail.enterprise.disabled_more' => 'The log of earlier accesses stays visible in your account.',
    'mail.enterprise.disabled_button' => 'Open account',
    'mail.enterprise.access_subject' => 'Your history was opened',
    'mail.enterprise.access_intro' => ':name has just opened your history (enterprise mode). The access lasts :minutes minutes.',
    'mail.enterprise.access_reason' => 'Reason: :reason',
    'mail.enterprise.access_approved' => 'Approved by: :name',
    'mail.enterprise.access_more' => 'You see all accesses in the log in your account. If this access is unexpected to you, talk to the person who runs this installation.',
    'mail.enterprise.access_button' => 'View log',
    'mail.enterprise.request_subject' => 'Approval requested: open a history',
    'mail.enterprise.request_intro' => ':name wants to open the history of :target (four-eyes principle).',
    'mail.enterprise.request_reason' => 'Reason: :reason',
    'mail.enterprise.request_button' => 'Review request',
    'mail.enterprise.rescued_subject' => 'Your history has been rescued',
    'mail.enterprise.rescued_intro'   => ':name has rescued :count entries of your old history with the company key. They are sealed for your new password again and back in your history. Nobody saw the entries in the process.',
    'mail.enterprise.rescued_more'    => 'If you did not ask for this, please talk to your administrators.',
    'mail.enterprise.rescued_button'  => 'Open history',
];
