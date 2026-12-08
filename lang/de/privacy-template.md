> **Vorlage – vor dem Veröffentlichen prüfen und ergänzen.** Sie beschreibt, was die Software Password Swordfish Project tut. Alles in [eckigen Klammern] ergänzt du selbst oder löschst es. Keine Rechtsberatung. Lösch diesen Absatz vor dem Veröffentlichen.

## 1. Auf einen Blick

Dieser Dienst erzeugt Passwörter für angemeldete Benutzer. Konten legt ein Administrator an; eine öffentliche Registrierung gibt es nicht. Die Seite lädt nichts von fremden Servern (keine Schriften, Skripte oder Bilder von Dritten) und verwendet kein Tracking, keine Statistik und keine Werbung. Cookies gibt es erst nach der Anmeldung. Grundlage der Verarbeitung sind die DSGVO und das TDDDG.

## 2. Verantwortlich

[Name, Anschrift]
E-Mail: [E-Mail-Adresse]

## 3. Hosting und Server-Protokolle

Diese Seite läuft bei [Hoster, Ort der Server]. Der Webserver speichert bei jedem Aufruf automatisch: IP-Adresse, Datum und Uhrzeit, aufgerufene Adresse, die Seite, von der du kommst (Referrer), sowie Browser und Betriebssystem. Das ist technisch nötig, um die Seite auszuliefern und sicher zu betreiben. Die Protokolle werden nach [Frist] gelöscht und nicht mit anderen Daten zusammengeführt.

- **Rechtsgrundlage:** Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an einem sicheren und fehlerfreien Betrieb).
- **Auftragsverarbeitung:** [Mit dem Hoster besteht ein Vertrag über Auftragsverarbeitung nach Art. 28 DSGVO.]

## 4. Cookies

Die Anmeldeseite und der öffentliche Generator setzen kein Cookie. Nach einer erfolgreichen Anmeldung:

- **psp_session** – hält die Anmeldung aufrecht. Wird beim Schließen des Browsers gelöscht und ist spätestens nach 12 Stunden bzw. nach 2 Stunden ohne Aktivität ungültig.
- **psp_key** – enthält einen Schlüssel, mit dem nur dein Browser die verschlüsselte Historie während der Sitzung öffnen kann. Gleiche Laufzeit wie psp_session.
- **psp_known** – merkt sich, dass sich dieser Browser schon einmal erfolgreich angemeldet hat, damit Fremde dich mit falschen Passwörtern nicht aussperren können. Enthält nur ein Ablaufdatum und einen Prüfwert (keinen Namen, keine Adresse); auf dem Server wird dazu nichts gespeichert. Gültig 180 Tage; nach einer Passwortänderung wertlos.
- **psp_device** – nur, wenn du für einen Bookmark die Geräte-Freigabe nutzt. Zufällige Kennung dieses Browsers (auf dem Server nur als Prüfwert), gültig etwa 400 Tage oder bis du die Freigabe entfernst.

Alle Cookies sind technisch notwendig; eine Einwilligung ist dafür nicht nötig (§ 25 Abs. 2 TDDDG).

## 5. Was zu deinem Konto gespeichert wird

- **Konto:** Name, E-Mail-Adresse, Sprache, Rolle, Status (eingeladen, aktiv, gesperrt), wann und von wem es angelegt wurde, letzte Anmeldung, letzter Passwortwechsel, ggf. Sperre. Das Passwort nur als Prüfwert (Hash).
- **Verschlüsselung:** Jedes Konto hat ein eigenes Schlüsselpaar; der private Schlüssel ist mit deinem Passwort verschlüsselt. Wiederherstellungs-Schlüssel und Notfall-Codes nur als Prüfwerte.
- **Historie:** Passwörter, Notizen und die Bezeichnung der Quelle werden mit deinem Schlüssel verschlüsselt. Weder Administratoren noch der Betreiber können sie lesen. Lesbar sind nur Datum, Art der Quelle (Web, Bookmark, Mail), der Haken „benutzt“ und die Gruppe.
- **Profile, Bookmarks, Geräte:** deine Einstellungen und Zeitpunkte der letzten Nutzung. Ihre Namen sind mit deinem Schlüssel verschlüsselt; Bookmark-Schlüssel und Geräte-Kennungen nur als Prüfwerte bzw. verschlüsselt. Profile, die ein Administrator für alle freigibt, gehören der Installation; ihre Namen sind lesbar.
- **Anmelde-Ereignisse:** erfolgreiche und fehlgeschlagene Anmeldungen, falsche Codes, Passwortwechsel und -rücksetzungen, mit Zeitpunkt und Konto, ohne IP-Adresse und ohne Geräteangaben.
- **Admin-Protokoll:** Aktionen von Administratoren (z. B. Konto eingeladen, gesperrt, gelöscht, Einstellungen geändert) mit Zeitpunkt sowie Name und Adresse des Administrators und des betroffenen Kontos. Es dient als Nachweis und enthält nie Passwörter, Historien oder verschlüsselte Namen.
- **Schutz vor Missbrauch:** Fehlversuche bei der Anmeldung und Abrufe ohne Anmeldung (Bookmarks, Mail-Befehle, Anzeige von E-Mail-Adressen auf diesen Seiten) werden mit einem Prüfwert aus IP-Adresse bzw. E-Mail-Adresse gezählt, nicht mit der Adresse selbst.

**Rechtsgrundlagen:** Konto und Funktionen: [Art. 6 Abs. 1 lit. b DSGVO; bei Beschäftigten die einschlägige Vorschrift zum Beschäftigtendatenschutz]. Anmelde-Ereignisse, Admin-Protokoll und Schutz vor Missbrauch: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an der Sicherheit des Dienstes und an Nachweisen).

## 6. Ohne Anmeldung

- **Öffentlicher Generator** [nur, wenn eingeschaltet]: Die Passwörter entstehen in deinem Browser und verlassen deinen Rechner nicht. Nichts wird gespeichert, kein Cookie.
- **E-Mail-Adressen auf diesen Seiten** stehen nicht im Seitentext. Ein Klick auf „E-Mail-Adresse anzeigen“ lädt sie vom Server; der Abruf wird wie oben unter „Schutz vor Missbrauch“ gezählt.

## 7. Passwörter per E-Mail

[Diesen Abschnitt löschen, wenn Mail-Befehle ausgeschaltet sind.]

- Deine Anmelde-Adresse ist schon als Absender eingetragen; du kannst sie entfernen. Weitere Absender-Adressen werden mit deinem Schlüssel verschlüsselt und zusätzlich als Prüfwert gespeichert.
- Befehls-Mails werden aus dem System-Postfach abgerufen und danach sofort gelöscht. Zur Prüfung des Absenders wird der öffentliche DKIM-Schlüssel der Absender-Domain im DNS abgefragt.
- Die Antwort geht über [Mail-Dienst] an deine Adresse. Unterwegs und in deinem Postfach gelten die Bedingungen deines Mail-Anbieters.
- Mail-Befehle sind weniger anonym als der Browser: Wer das System-Postfach betreibt, sieht Absender und Befehle und – falls der Mail-Dienst Kopien gesendeter Mails aufbewahrt – auch die Antworten. [Angabe, ob der Mail-Dienst Kopien gesendeter Mails speichert]

## 8. [Nur im Enterprise-Modus] Zugriff durch Super-Admins

[Diesen Abschnitt löschen, wenn der Enterprise-Modus nicht eingeschaltet ist.]

Dein privater Schlüssel ist zusätzlich mit einem Schlüssel der Firma verschlossen. Super-Admins ([Funktion bzw. Abteilung]) können damit deine Historie und deine verschlüsselten Namen und Adressen öffnen – nur mit Begründung[ und Freigabe durch einen zweiten Super-Admin] und jeweils für 60 Minuten. Jeder Zugriff wird dauerhaft protokolliert; du siehst das Protokoll in deinem Konto und bekommst standardmäßig eine Mail. Zweck: [z. B. Nachweispflichten, Zugriff bei Abwesenheit oder Ausscheiden]. Rechtsgrundlage: [z. B. Art. 6 Abs. 1 lit. c bzw. f DSGVO; ggf. Betriebsvereinbarung].

Setzt du dein Passwort ohne Wiederherstellungs-Schlüssel zurück, wird deine alte Historie beiseitegelegt. Ein Super-Admin kann sie für dein neues Passwort neu versiegeln, ohne Einträge zu sehen; das wird protokolliert und du bekommst eine Mail. Du kannst die Einträge auch selbst verwerfen.

Dein Konto löschen nur Super-Admins, protokolliert. Grund: [z. B. Unterlagen der Firma, die sie aufbewahren darf oder muss]. Den Datenexport kannst du weiterhin nutzen.

## 9. Kontakt per E-Mail

Wenn du mir bzw. uns schreibst, wird deine Nachricht gespeichert, um die Anfrage und mögliche Anschlussfragen zu bearbeiten. Ohne deine Einwilligung wird sie nicht weitergegeben. Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an der Beantwortung von Anfragen).

## 10. Empfänger und Speicherdauer

Daten gehen nur an Dienstleister, die für den Betrieb nötig sind und im Auftrag handeln: [Hoster] und [Mail-Dienst]. [Eine Übermittlung in Länder außerhalb der EU bzw. des EWR findet nicht statt. / Angabe des Drittlands und der Grundlage.]

- **Konto:** bis du es löschst oder ein Administrator es löscht. [ggf. Regel, z. B. nach dem Ausscheiden]
- **Historie:** [Frist laut Einstellung] bzw. bis du sie löschst.
- **Anmelde-Ereignisse:** ein Jahr.
- **Admin-Protokoll:** [Frist; die Software löscht es nicht von selbst]. Bleibt nach dem Löschen eines Kontos erhalten.
- **Schutz vor Missbrauch:** höchstens ein Tag.
- **Server-Protokolle:** [Frist, siehe Abschnitt 3].

Ohne E-Mail-Adresse kann kein Konto eingerichtet werden; alle weiteren Angaben sind freiwillig. Es gibt keine automatisierten Entscheidungen und kein Profiling (Art. 22 DSGVO).

## 11. Deine Rechte

- Auskunft (Art. 15 DSGVO)
- Berichtigung (Art. 16 DSGVO)
- Löschung (Art. 17 DSGVO)
- Einschränkung der Verarbeitung (Art. 18 DSGVO)
- Datenübertragbarkeit (Art. 20 DSGVO)
- Beschwerde bei einer Datenschutz-Aufsichtsbehörde (Art. 77 DSGVO)[, z. B. zuständige Behörde]

**Widerspruch (Art. 21 DSGVO):** Soweit Daten auf Grundlage berechtigter Interessen (Art. 6 Abs. 1 lit. f DSGVO) verarbeitet werden, kannst du dieser Verarbeitung aus Gründen, die sich aus deiner besonderen Situation ergeben, jederzeit widersprechen.

Verschlüsselte Inhalte (Historie, Namen, Adressen) kannst nur du selbst nach der Anmeldung einsehen; eine Auskunft durch den Betreiber umfasst sie deshalb nicht im Klartext. Zwei Rechte übst du selbst aus, unter **Konto → Deine Daten**:

- **Daten exportieren:** eine Datei (JSON) mit allem, was über dein Konto gespeichert ist; verschlüsselte Inhalte nur mit ihrer Anzahl.
- **Konto löschen:** löscht Konto, Historie, Profile, Bookmarks, Geräte und Absender-Adressen sofort und endgültig. Anmelde-Ereignisse bleiben bis zu ihrer Löschfrist ohne Bezug zu dir; das Admin-Protokoll vermerkt nur, dass sich ein Konto gelöscht hat. [Im Enterprise-Modus nicht möglich, siehe Abschnitt 8.]

Stand: [Datum]
