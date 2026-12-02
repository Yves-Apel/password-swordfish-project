<?php
/**
 * Password Swordfish Project – German e-mail texts.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

return [
    'mail.hello' => 'Hallo :name,',

    'mail.code.subject'  => 'Dein Anmelde-Code',
    'mail.code.intro'    => 'Hier ist dein Code für die Anmeldung bei :app:',
    'mail.code.validity' => 'Der Code gilt 10 Minuten und funktioniert einmal.',
    'mail.code.ignore'   => 'Falls du dich nicht anmelden wolltest, kennt jemand dein Passwort. Ändere es so bald wie möglich.',

    'mail.invite.subject'  => 'Deine Einladung zu :app',
    'mail.invite.intro'    => ':inviter hat dich zu :app eingeladen, einem Passwort-Generator mit verschlüsselter Historie. Klick auf den Button, um dein Passwort zu wählen und dein Konto zu aktivieren.',
    'mail.invite.login_name' => 'Dein Anmeldename ist diese E-Mail-Adresse: :email',
    'mail.invite.password_rules' => 'Für dein Passwort gilt: :rules',
    'mail.invite.generator' => 'Ein passendes Passwort kannst du dir hier erzeugen: :url',
    'mail.invite.validity' => 'Der Link gilt 7 Tage.',
    'mail.invite.button'   => 'Konto aktivieren',

    'mail.reset.subject'     => 'Neues Passwort wählen',
    'mail.reset.intro'       => 'Du möchtest dein Passwort zurücksetzen. Klick auf den Button, um ein neues zu wählen.',
    'mail.reset.admin_intro' => 'Ein Administrator hat für dein Konto das Zurücksetzen des Passworts gestartet. Klick auf den Button, um ein neues Passwort zu wählen.',
    'mail.reset.validity'    => 'Der Link gilt 24 Stunden. Halte deinen Wiederherstellungs-Schlüssel bereit, wenn du deine Passwort-Historie behalten möchtest.',
    'mail.reset.ignore'      => 'Falls du das nicht warst, kannst du diese E-Mail ignorieren. Dein Passwort bleibt dann unverändert.',
    'mail.reset.button'      => 'Neues Passwort wählen',

    'mail.test.subject' => 'Test-E-Mail von :app',
    'mail.test.body'    => 'Der E-Mail-Versand funktioniert. Du kannst diese E-Mail löschen.',

    // Mail commands (phase 4)
    'mail.sender.subject' => 'Adresse für Mail-Befehle bestätigen',
    'mail.sender.intro' => ':name möchte von dieser Adresse aus Passwörter per Mail bei :app anfordern. Klick auf den Button, um die Adresse zu bestätigen.',
    'mail.sender.someone' => 'Jemand',
    'mail.sender.validity' => 'Der Link gilt 24 Stunden.',
    'mail.sender.ignore' => 'Falls du das nicht warst, kannst du diese E-Mail ignorieren. Ohne Bestätigung passiert nichts.',
    'mail.sender.button' => 'Adresse bestätigen',
    'mail.cmd.subject_one' => 'Dein Passwort',
    'mail.cmd.subject_many' => 'Deine :count Passwörter',
    'mail.cmd.intro' => 'Für deinen Befehl „:command“:',
    'mail.cmd.delete_hint' => 'Lösch diese Mail, sobald du das Passwort übernommen hast. Es steht auch in deiner verschlüsselten Historie.',
    'mail.cmd.delete_hint_many' => 'Lösch diese Mail, sobald du die Passwörter übernommen hast. Sie stehen auch in deiner verschlüsselten Historie.',
    'mail.cmd.limit_subject' => 'Limit erreicht',
    'mail.cmd.limit_text' => 'Du hast in kurzer Zeit viele Passwörter per Mail oder Bookmark angefordert. Ab :time geht es wieder. Angemeldet im Browser gibt es keine Limits.',
    'mail.cmd.limit_once' => 'Bis dahin bekommst du höchstens einen solchen Hinweis pro Stunde; weitere Befehle werden nicht beantwortet.',
    'mail.cmd.error_subject' => 'Befehl nicht verstanden',
    'mail.cmd.error_unknown' => 'Diese Angaben habe ich nicht verstanden: :tokens',
    'mail.cmd.error_no_class' => 'Mit diesen Angaben bleibt keine Zeichenart übrig. Nenn mindestens eine, z. B. gb (Großbuchstaben) oder zn (Zahlen).',
    'mail.cmd.error_info' => 'Schick „:info“, um eine Liste aller Kürzel zu bekommen.',
    'mail.cmd.info.subject' => 'Mail-Befehle: alle Kürzel',
    'mail.cmd.info.section_start' => 'So geht’s',
    'mail.cmd.info.section_random' => 'Zufällige Passwörter',
    'mail.cmd.info.section_memorable' => 'Merkbare Passwörter',
    'mail.cmd.info.section_more' => 'Für beide',
    'mail.cmd.info.section_examples' => 'Beispiele',
    'mail.cmd.info.section_shared' => 'Profile für alle',
    'mail.cmd.info.own_profiles' => 'Deine eigenen Profile stehen bewusst nicht in dieser Mail: Ihre Namen und Kurznamen werden verschlüsselt gespeichert. Du findest sie im Portal unter Profile.',
    'mail.cmd.info.default' => 'dein Standardprofil',
    'mail.cmd.info.profile' => 'ein bestimmtes Profil (Name oder Kurzname)',
    'mail.cmd.info.info' => 'diese Übersicht',
    'mail.cmd.info.length' => 'Länge in Zeichen (:min bis :max, ohne Angabe 16)',
    'mail.cmd.info.lower' => 'Kleinbuchstaben – sind immer an, ausschalten mit :off',
    'mail.cmd.info.upper' => 'Großbuchstaben',
    'mail.cmd.info.digits' => 'Zahlen',
    'mail.cmd.info.symbols' => 'Symbole',
    'mail.cmd.info.unambiguous' => 'nur eindeutige Zeichen (ohne I l 1 O 0 o)',
    'mail.cmd.info.words' => 'merkbar aus 5 Wörtern (:min bis :max), getrennt mit „-“',
    'mail.cmd.info.upper_mem' => 'jedes Wort mit großem Anfangsbuchstaben',
    'mail.cmd.info.digits_mem' => 'eine Ziffer am Ende eines Wortes',
    'mail.cmd.info.sep_dot' => 'Punkt als Trennzeichen',
    'mail.cmd.info.sep_underscore' => 'Unterstrich als Trennzeichen',
    'mail.cmd.info.sep_space' => 'Leerzeichen als Trennzeichen',
    'mail.cmd.info.sep_digit' => 'zufällige Ziffer als Trennzeichen',
    'mail.cmd.info.count' => '3 Passwörter auf einmal (höchstens :max)',
    'mail.cmd.info.off' => 'etwas ausschalten, auch „:example“',
    'mail.cmd.info.english' => 'Die englischen Kürzel (z. B. 20c uc num) funktionieren auch.',
    'mail.cmd.info.intro' => 'Schreib „pw“ an den Anfang des Betreffs oder in die erste Zeile der Mail. Leerzeilen und der Signatur-Trenner „-- “ werden übersprungen, du kannst die Befehle also in eine Signatur legen.',
    'mail.cmd.info.rule' => 'Mit Kürzeln gilt nur, was dasteht: Nicht genannte Zeichenarten sind aus. Ausnahme: Kleinbuchstaben sind an, solange du sie nicht ausschaltest.',
    'mail.cmd.info.profile_word' => 'Profilname',

    // Enterprise mode (phase 6)
    'mail.invite.enterprise' => 'Wichtig: Diese Installation läuft im Enterprise-Modus. Super-Admins können deine Historie mit Begründung öffnen; jeder Zugriff wird protokolliert und dir in deinem Konto angezeigt. Mit dem Aktivieren deines Kontos bestätigst du diesen Hinweis.',
    'mail.enterprise.disabled_subject' => 'Enterprise-Modus ausgeschaltet',
    'mail.enterprise.disabled_intro' => 'Auf dieser Installation von Password Swordfish Project wurde der Enterprise-Modus ausgeschaltet.',
    'mail.enterprise.disabled_details' => 'Alle Firmen-Schlüssel wurden gelöscht. Ab jetzt kann niemand außer dir deine Historie lesen.',
    'mail.enterprise.disabled_more' => 'Das Protokoll früherer Zugriffe bleibt in deinem Konto sichtbar.',
    'mail.enterprise.disabled_button' => 'Konto öffnen',
    'mail.enterprise.access_subject' => 'Deine Historie wurde geöffnet',
    'mail.enterprise.access_intro' => ':name hat gerade deine Historie geöffnet (Enterprise-Modus). Der Zugriff gilt :minutes Minuten.',
    'mail.enterprise.access_reason' => 'Begründung: :reason',
    'mail.enterprise.access_approved' => 'Freigegeben von: :name',
    'mail.enterprise.access_more' => 'Alle Zugriffe siehst du im Protokoll in deinem Konto. Wenn dir dieser Zugriff unerwartet ist, sprich mit der Person, die diese Installation betreut.',
    'mail.enterprise.access_button' => 'Protokoll ansehen',
    'mail.enterprise.request_subject' => 'Freigabe angefragt: Historie öffnen',
    'mail.enterprise.request_intro' => ':name möchte die Historie von :target öffnen (Vier-Augen-Prinzip).',
    'mail.enterprise.request_reason' => 'Begründung: :reason',
    'mail.enterprise.request_button' => 'Anfrage prüfen',
    'mail.enterprise.rescued_subject' => 'Dein Verlauf wurde gerettet',
    'mail.enterprise.rescued_intro'   => ':name hat :count Einträge deines alten Verlaufs mit dem Firmenschlüssel gerettet. Sie sind wieder für dein neues Passwort versiegelt und in deiner Historie. Dabei hat niemand die Einträge gesehen.',
    'mail.enterprise.rescued_more'    => 'Wenn du nicht darum gebeten hast, sprich bitte mit deinen Administratoren.',
    'mail.enterprise.rescued_button'  => 'Historie öffnen',
];
