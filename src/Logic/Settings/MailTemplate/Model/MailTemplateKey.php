<?php

namespace App\Logic\Settings\MailTemplate\Model;

use App\Logic\Settings\Email\Model\AssociationName;

/**
 * Registriert jede E-Mail, deren Text redaktionell pflegbar ist, statt fest im Code zu stehen
 * (siehe „Einstellungen" → „E-Mail-Einstellungen" → „Mailvorlagen"). Neue Vorlagen werden hier
 * ergänzt — Oberfläche und Speicherung (`GetMailTemplatesQuery`, Migration) bauen automatisch
 * darauf auf, es ist nur der eigentliche Versand-Aufruf an der auslösenden Stelle nötig (siehe
 * `NotificationMailer`, verwendet z. B. in `SubmitMembershipApplicationUseCase` und
 * `ReleaseMembershipApplicationUseCase`).
 *
 * Platzhalter im Text werden als `{{name}}` geschrieben und beim Versand ersetzt (siehe
 * `MailTemplateRenderer`) — welche für eine Vorlage verfügbar sind, listet `placeholders()`.
 */
enum MailTemplateKey: string
{
    case MembershipApplicationSubmittedNotification = 'membership_application_submitted_notification';
    case MembershipApplicationApproved = 'membership_application_approved';
    case MembershipApplicationMerged = 'membership_application_merged';
    case AdminLoginCode = 'admin_login_code';
    case MemberAccessCode = 'member_access_code';
    case MemberMessageSubmittedNotification = 'member_message_submitted_notification';
    case MemberCancellationSubmittedNotification = 'member_cancellation_submitted_notification';
    case MemberCancellationConfirmed = 'member_cancellation_confirmed';
    case EventHelpRequestConfirmation = 'event_help_request_confirmation';
    case MemberEmailConsentRequest = 'member_email_consent_request';
    case MemberEmailConsentOptOutRegret = 'member_email_consent_opt_out_regret';
    case SaunaBookingSubmittedNotification = 'sauna_booking_submitted_notification';
    case SaunaBookingAccepted = 'sauna_booking_accepted';
    case SaunaBookingCancelled = 'sauna_booking_cancelled';
    case EventHelpRequestSubmittedNotification = 'event_help_request_submitted_notification';
    case ContactRequestSubmittedNotification = 'contact_request_submitted_notification';
    case GuestbookEntrySubmittedNotification = 'guestbook_entry_submitted_notification';

    public function label(): string
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => 'Benachrichtigung: neuer Mitgliedsantrag',
            self::MembershipApplicationApproved => 'Bestätigung: Mitgliedsantrag angenommen',
            self::MembershipApplicationMerged => 'Bestätigung: Antrag in bestehende Mitgliedschaft übernommen',
            self::AdminLoginCode => 'Anmeldecode: Redaktion',
            self::MemberAccessCode => 'Zugangscode: Meine Mitgliedschaft',
            self::MemberMessageSubmittedNotification => 'Benachrichtigung: Nachricht von einem Mitglied',
            self::MemberCancellationSubmittedNotification => 'Benachrichtigung: Kündigung eines Mitglieds',
            self::MemberCancellationConfirmed => 'Bestätigung: Kündigung',
            self::EventHelpRequestConfirmation => 'Bestätigung: Helferanmeldung',
            self::MemberEmailConsentRequest => 'Bestätigungslink: E-Mail-Einwilligung',
            self::MemberEmailConsentOptOutRegret => 'Rückmeldung: E-Mail-Einwilligung widerrufen',
            self::SaunaBookingSubmittedNotification => 'Benachrichtigung: neue Sauna-Anmeldung',
            self::SaunaBookingAccepted => 'Bestätigung: Sauna-Anfrage angenommen',
            self::SaunaBookingCancelled => 'Bestätigung: Sauna-Termin storniert',
            self::EventHelpRequestSubmittedNotification => 'Benachrichtigung: neue Helferanmeldung',
            self::ContactRequestSubmittedNotification => 'Benachrichtigung: neue Kontaktanfrage',
            self::GuestbookEntrySubmittedNotification => 'Benachrichtigung: neuer Gästebucheintrag',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald jemand einen Mitgliedsantrag stellt.',
            self::MembershipApplicationApproved => 'Geht an die E-Mail-Adresse der ersten antragstellenden Person, sobald ihr Mitgliedsantrag als Mitglied angelegt (freigegeben) wird.',
            self::MembershipApplicationMerged => 'Geht an die E-Mail-Adresse der ersten antragstellenden Person, sobald ihr Antrag in eine bestehende Mitgliedschaft übernommen wird; listet den Haushalt nach der Übernahme.',
            self::AdminLoginCode => 'Geht an die E-Mail-Adresse eines Redaktions-Benutzers, sobald über die Anmeldeseite ein Code angefordert wird. Der Code wird auf derselben Seite eingegeben; steht er im Betreff, ist er schon in der Benachrichtigung sichtbar.',
            self::MemberAccessCode => 'Geht an die eingegebene E-Mail-Adresse, sobald über „Meine Mitgliedschaft" ein Zugang angefordert wird. Der Code wird auf derselben Seite eingegeben; steht er im Betreff, ist er schon in der Benachrichtigung sichtbar.',
            self::MemberMessageSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald über „Meine Mitgliedschaft" eine Nachricht gesendet wird.',
            self::MemberCancellationSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald über „Meine Mitgliedschaft“ eine Kündigung eingeht. Bestätigt wird sie unter „Mitgliederverwaltung“ → „Kündigungen“.',
            self::MemberCancellationConfirmed => 'Geht an die E-Mail-Adresse, über die gekündigt wurde, und an die der gekündigten Mitglieder, sobald die Kündigung unter „Mitgliederverwaltung“ → „Kündigungen“ bestätigt wird — eine Mail mit allen Personen der Kündigung.',
            self::EventHelpRequestConfirmation => 'Geht raus, sobald eine Helferanmeldung ("Ich möchte helfen!") beim Absenden automatisch einem Mitglied zugeordnet werden konnte (nicht beim nachträglichen manuellen Verknüpfen) — an die E-Mail-Adresse des Mitglieds, sonst an dessen Haushalt, sowie zusätzlich an eine im Formular angegebene, abweichende E-Mail-Adresse.',
            self::MemberEmailConsentRequest => 'Geht an die E-Mail-Adresse eines Mitglieds, sobald die Redaktion unter „Mitgliederverwaltung“ → Mitglied → Kontaktdaten die E-Mail-Einwilligung anfordert — der Erhalt von Vereinsinformationen per E-Mail gilt erst als zugestimmt, wenn der enthaltene Link angeklickt wird.',
            self::MemberEmailConsentOptOutRegret => 'Geht an die E-Mail-Adresse eines Mitglieds, sobald es unter „Meine Mitgliedschaft“ die E-Mail-Einwilligung selbst abbestellt — enthält einen Link, um das rückgängig zu machen, falls es ein Versehen war.',
            self::SaunaBookingSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald über den Sauna-Kalender eine Anmeldung eingeht. {{link}} und {{ablehnen_link}} führen zu einer Seite, auf der alle offenen Termine der Anfrage ohne Anmeldung angenommen bzw. abgelehnt werden können (14 Tage gültig, einmal verwendbar) — die Mail daher nicht weiterleiten. {{uebersicht_link}} öffnet die Anmeldungen in der Redaktion.',
            self::SaunaBookingAccepted => 'Geht an die anfragende Person, sobald die Redaktion unter „Vermietung“ → „Sauna“ → „Anmeldungen“ eine Sauna-Anfrage annimmt — an die in der Anfrage angegebene E-Mail-Adresse, sonst an die des zugeordneten Mitglieds. Bei „Alle annehmen“ stehen alle angenommenen Termine der Person in einer Mail, sonst je angenommenem Termin eine eigene Mail.',
            self::SaunaBookingCancelled => 'Geht an die anfragende Person, sobald die Redaktion unter „Vermietung“ → „Sauna“ → „Anmeldungen“ einen angenommenen Termin storniert und dabei „Stornobestätigung senden“ angehakt lässt — an die in der Anfrage angegebene E-Mail-Adresse, sonst an die des zugeordneten Mitglieds.',
            self::EventHelpRequestSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald über „Ich möchte helfen!“ eine Helferanmeldung zu einer Veranstaltung oder einem Arbeitseinsatz eingeht — eine Mail je Anmeldung, mitgebrachte Personen eingeschlossen.',
            self::ContactRequestSubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald über das Kontaktformular eine Anfrage eingeht.',
            self::GuestbookEntrySubmittedNotification => 'Geht an die unter „Benachrichtigungen" hinterlegten Empfänger, sobald ein neuer Gästebucheintrag eingeht, der noch freigegeben werden muss.',
        };
    }

    /**
     * @return list<string>
     */
    public function placeholders(): array
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => ['vorname', 'nachname', 'mitgliedschaftsart', 'link'],
            self::MembershipApplicationApproved => ['vorname', 'nachname', 'mitgliedsnummer', 'beitrittsdatum', 'personen', 'link', 'vereinsname'],
            self::MembershipApplicationMerged => ['vorname', 'nachname', 'mitgliedsnummer', 'personen', 'link', 'vereinsname'],
            self::AdminLoginCode => ['code', 'gueltig_minuten', 'vereinsname'],
            self::MemberAccessCode => ['code', 'gueltig_minuten', 'vereinsname'],
            self::MemberMessageSubmittedNotification => ['vorname', 'nachname', 'mitgliedsnummer', 'nachricht', 'link'],
            self::MemberCancellationSubmittedNotification => ['name', 'personen', 'austrittsdatum', 'uebergabe', 'link'],
            self::MemberCancellationConfirmed => ['name', 'personen', 'link', 'vereinsname'],
            self::EventHelpRequestConfirmation => ['vorname', 'nachname', 'veranstaltung', 'datum', 'vereinsname'],
            self::MemberEmailConsentRequest => ['vorname', 'link', 'gueltig_tage', 'vereinsname'],
            self::MemberEmailConsentOptOutRegret => ['vorname', 'link', 'gueltig_tage', 'vereinsname'],
            self::SaunaBookingSubmittedNotification => ['vorname', 'nachname', 'datum', 'uhrzeit', 'anfrageart', 'termine', 'personenzahl', 'preis', 'email', 'mitglied', 'nachricht', 'link', 'ablehnen_link', 'uebersicht_link'],
            self::SaunaBookingAccepted => ['vorname', 'nachname', 'datum', 'termine', 'preis', 'nachricht', 'vereinsname'],
            self::SaunaBookingCancelled => ['vorname', 'nachname', 'datum', 'termin', 'vereinsname'],
            self::EventHelpRequestSubmittedNotification => ['vorname', 'nachname', 'veranstaltung', 'datum', 'uhrzeit', 'personen', 'personenzahl', 'aktivitaeten', 'email', 'mitglied', 'nachricht', 'link'],
            self::ContactRequestSubmittedNotification => ['name', 'email', 'betreff', 'nachricht', 'link'],
            self::GuestbookEntrySubmittedNotification => ['name', 'email', 'nachricht', 'link'],
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => 'Neuer Mitgliedsantrag eingegangen',
            self::MembershipApplicationApproved => 'Willkommen im {{vereinsname}} – deine Mitgliedschaft ist bestätigt',
            self::MembershipApplicationMerged => 'Deine Mitgliedschaft im {{vereinsname}} wurde aktualisiert',
            self::AdminLoginCode => '{{code}} ist dein Code für die Redaktion',
            self::MemberAccessCode => '{{code}} ist dein Code für „Meine Mitgliedschaft"',
            self::MemberMessageSubmittedNotification => 'Neue Nachricht über „Meine Mitgliedschaft"',
            self::MemberCancellationSubmittedNotification => 'Kündigung eingegangen zum {{austrittsdatum}}: {{name}}',
            self::MemberCancellationConfirmed => 'Bestätigung deiner Kündigung beim {{vereinsname}}',
            self::EventHelpRequestConfirmation => 'Danke für deine Helferanmeldung – {{veranstaltung}}',
            self::MemberEmailConsentRequest => 'Möchtest du per E-Mail auf dem Laufenden bleiben?',
            self::MemberEmailConsentOptOutRegret => 'Schade, dass du keine Neuigkeiten mehr erhalten möchtest',
            self::SaunaBookingSubmittedNotification => 'Neue Sauna-Anmeldung am {{datum}}',
            self::SaunaBookingAccepted => 'Deine Sauna-Anfrage wurde angenommen',
            self::SaunaBookingCancelled => 'Dein Sauna-Termin am {{datum}} wurde storniert',
            self::EventHelpRequestSubmittedNotification => 'Neue Helferanmeldung: {{veranstaltung}} am {{datum}}',
            self::ContactRequestSubmittedNotification => 'Neue Kontaktanfrage: {{betreff}}',
            self::GuestbookEntrySubmittedNotification => 'Neuer Gästebucheintrag von {{name}}',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => <<<'TEXT'
                {{vorname}} {{nachname}} hat einen Mitgliedsantrag gestellt ({{mitgliedschaftsart}}).

                Bitte im Admin-Bereich unter „Mitgliederverwaltung“ → „Mitgliedsanträge“ prüfen.

                [[Mitgliedsanträge öffnen|{{link}}]]
                TEXT,
            self::MembershipApplicationApproved => <<<'TEXT'
                Hallo {{vorname}} {{nachname}},

                herzlich willkommen im {{vereinsname}}! Dein Mitgliedsantrag wurde angenommen — du bist ab dem {{beitrittsdatum}} Mitglied (Mitgliedsnummer {{mitgliedsnummer}}).

                Deine Mitgliedskarte(n) können vor Ort im Waldbad abgeholt werden.

                Übersicht der angemeldeten Personen:
                {{personen}}

                Deine Beiträge und weitere Angaben zu deiner Mitgliedschaft kannst du jederzeit unter „Meine Mitgliedschaft“ einsehen. Dort forderst du mit deiner E-Mail-Adresse und deinem Geburtsdatum einen Zugang an:
                [[Meine Mitgliedschaft öffnen|{{link}}]]

                Bei Fragen melde dich gerne bei uns.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::MembershipApplicationMerged => <<<'TEXT'
                Hallo {{vorname}} {{nachname}},

                vielen Dank für deinen Mitgliedsantrag! Da du bereits Mitglied im {{vereinsname}} bist, haben wir die Angaben aus dem Antrag in deine bestehende Mitgliedschaft (Mitgliedsnummer {{mitgliedsnummer}}) übernommen.

                So sieht deine Mitgliedschaft jetzt aus:
                {{personen}}

                Deine Beiträge und weitere Angaben zu deiner Mitgliedschaft kannst du jederzeit unter „Meine Mitgliedschaft“ einsehen. Dort forderst du mit deiner E-Mail-Adresse und deinem Geburtsdatum einen Zugang an:
                [[Meine Mitgliedschaft öffnen|{{link}}]]

                Bei Fragen melde dich gerne bei uns.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::AdminLoginCode => <<<'TEXT'
                Hallo,

                dein Code für die Anmeldung in der Redaktion im {{vereinsname}}:

                **{{code}}**

                Gib ihn auf der Anmeldeseite ein, auf der du ihn angefordert hast. Er ist {{gueltig_minuten}} Minuten gültig, funktioniert nur einmal und nur in dem Browser, in dem du ihn angefordert hast. Gib ihn nirgendwo sonst ein und an niemanden weiter.

                Hast du diese E-Mail nicht angefordert, kannst du sie einfach ignorieren.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::MemberAccessCode => <<<'TEXT'
                Hallo,

                dein Code für „Meine Mitgliedschaft" im {{vereinsname}}:

                **{{code}}**

                Gib ihn auf der Seite ein, auf der du ihn angefordert hast. Er ist {{gueltig_minuten}} Minuten gültig und funktioniert nur in dem Browser, in dem du ihn angefordert hast. Gib ihn nirgendwo sonst ein und an niemanden weiter.

                Hast du diese E-Mail nicht angefordert, kannst du sie einfach ignorieren.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::MemberMessageSubmittedNotification => <<<'TEXT'
                {{vorname}} {{nachname}} (Mitgliedsnummer {{mitgliedsnummer}}) hat über „Meine Mitgliedschaft" eine Nachricht gesendet:

                {{nachricht}}

                Bitte im Admin-Bereich unter „Mitgliederverwaltung“ → „Mitgliedernachrichten“ prüfen.

                [[Mitgliedernachrichten öffnen|{{link}}]]
                TEXT,
            self::MemberCancellationSubmittedNotification => <<<'TEXT'
                {{name}} hat über „Meine Mitgliedschaft“ zum {{austrittsdatum}} gekündigt für:

                {{personen}}

                {{uebergabe}}

                Bitte im Admin-Bereich unter „Mitgliederverwaltung“ → „Kündigungen“ bestätigen.

                [[Kündigungen öffnen|{{link}}]]
                TEXT,
            self::MemberCancellationConfirmed => <<<'TEXT'
                Hallo {{name}},

                wir bestätigen deine Kündigung. Die Mitgliedschaft endet für:

                {{personen}}

                Bis dahin bleibt die Mitgliedschaft wie gewohnt bestehen.

                Schade, dass du gehst – vielen Dank für deine Treue!

                [[Meine Mitgliedschaft öffnen|{{link}}]]

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::EventHelpRequestConfirmation => <<<'TEXT'
                Hallo {{vorname}},

                schön, dass du uns unterstützen möchtest! Wir freuen uns, dich am {{datum}} bei „{{veranstaltung}}" zu sehen.

                Vielen Dank für deinen Einsatz!

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::MemberEmailConsentRequest => <<<'TEXT'
                Hallo {{vorname}},

                du möchtest über Neuigkeiten und Informationen rund um den {{vereinsname}} per E-Mail auf dem Laufenden bleiben? Dann bestätige das bitte über den folgenden Button:

                [[E-Mail-Einwilligung bestätigen|{{link}}]]

                Der Link ist {{gueltig_tage}} Tage gültig. Erst nach der Bestätigung schicken wir dir Vereinsinformationen per E-Mail.

                Hast du das nicht angefordert, kannst du diese E-Mail einfach ignorieren — es ändert sich dann nichts.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::MemberEmailConsentOptOutRegret => <<<'TEXT'
                Hallo {{vorname}},

                schade, dass du keine Neuigkeiten und Informationen des {{vereinsname}} per E-Mail mehr erhalten möchtest — wir haben das soeben umgesetzt.

                War das ein Versehen? Dann mach es einfach rückgängig:

                [[Wieder anmelden|{{link}}]]

                Der Link ist {{gueltig_tage}} Tage gültig.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::SaunaBookingSubmittedNotification => <<<'TEXT'
                {{vorname}} {{nachname}} hat die Sauna angefragt:

                {{anfrageart}}:

                {{termine}}

                Nachricht: {{nachricht}}

                [[Sauna-Anfrage annehmen|{{link}}]]
                [[Ablehnen|{{ablehnen_link}}]]
                [[Alle Anfragen ansehen|{{uebersicht_link}}]]

                Annehmen und Ablehnen gehen ohne Anmeldung (beim Annehmen wird noch gefragt, ob ein Sauna-Dienst nötig ist). Die Links sind 14 Tage gültig, gelten für alle offenen Termine der Anfrage und können einmal benutzt werden — bitte die Mail daher nicht weiterleiten. Einzelne Termine lassen sich in der Übersicht bearbeiten.
                TEXT,
            self::SaunaBookingAccepted => <<<'TEXT'
                Hallo {{vorname}} {{nachname}},

                deine Sauna-Anfrage wurde angenommen:

                {{termine}}

                Nachricht: {{nachricht}}

                Wir freuen uns auf euren Besuch!

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::SaunaBookingCancelled => <<<'TEXT'
                Hallo {{vorname}} {{nachname}},

                dein Sauna-Termin wurde storniert:

                {{termin}}

                Bei Fragen melde dich gerne bei uns.

                Viele Grüße
                Dein {{vereinsname}}
                TEXT,
            self::EventHelpRequestSubmittedNotification => <<<'TEXT'
                {{vorname}} {{nachname}} möchte bei „{{veranstaltung}}“ am {{datum}} um {{uhrzeit}} Uhr helfen.

                Personen ({{personenzahl}}):
                {{personen}}

                Aktivitäten: {{aktivitaeten}}
                E-Mail: {{email}}
                Mitglied: {{mitglied}}
                Nachricht: {{nachricht}}

                [[Helfer im Admin-Bereich ansehen|{{link}}]]
                TEXT,
            self::ContactRequestSubmittedNotification => <<<'TEXT'
                {{name}} ({{email}}) hat über das Kontaktformular geschrieben.

                Betreff: {{betreff}}

                {{nachricht}}

                [[Anfrage im Admin-Bereich bearbeiten|{{link}}]]
                TEXT,
            self::GuestbookEntrySubmittedNotification => <<<'TEXT'
                {{name}} hat einen Eintrag ins Gästebuch geschrieben. Er erscheint erst nach der Freigabe.

                {{nachricht}}

                E-Mail: {{email}}

                [[Eintrag freigeben oder ablehnen|{{link}}]]
                TEXT,
        };
    }

    /**
     * Beispielhafte Werte für jeden in `placeholders()` gelisteten Platzhalter, mit denen die
     * „Vorschau“-Funktion im Mailvorlagen-Editor arbeitet (siehe `PreviewMailTemplateUseCase`) —
     * ausgedachte, aber realistische Beispieldaten, keine echten Mitgliedsdaten.
     *
     * @return array<string, string>
     */
    public function samplePlaceholders(): array
    {
        return match ($this) {
            self::MembershipApplicationSubmittedNotification => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'mitgliedschaftsart' => 'Familie',
                'link' => 'https://waldbad-borkheide.de/admin/mitglieder/antraege',
            ],
            self::MembershipApplicationApproved => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'mitgliedsnummer' => 'Bad-01234',
                'beitrittsdatum' => '01.06.2026',
                'personen' => <<<'TEXT'
                    - Erika Musterfrau (Hauptmitglied), geb. 01.01.1985 (Beitragsalter 2026: 41)
                    - Max Mustermann (Familienangehöriger), geb. 01.01.1983 (Beitragsalter 2026: 43)
                    TEXT,
                'link' => 'https://waldbad-borkheide.de/meine-mitgliedschaft',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::MembershipApplicationMerged => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'mitgliedsnummer' => 'Bad-01234',
                'personen' => <<<'TEXT'
                    - Erika Musterfrau (Hauptmitglied), geb. 01.01.1985 (Beitragsalter 2026: 41)
                    - Paul Musterfrau (Kind), geb. 01.04.2016 (Beitragsalter 2026: 10)
                    TEXT,
                'link' => 'https://waldbad-borkheide.de/meine-mitgliedschaft',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::AdminLoginCode => [
                'code' => '482913',
                'gueltig_minuten' => '10',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::MemberAccessCode => [
                'code' => '482913',
                'gueltig_minuten' => '10',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::MemberMessageSubmittedNotification => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'mitgliedsnummer' => 'Bad-01234',
                'nachricht' => 'Meine neue Telefonnummer lautet 01234 567890.',
                'link' => 'https://waldbad-borkheide.de/admin/mitglieder/nachrichten',
            ],
            self::MemberCancellationSubmittedNotification => [
                'name' => 'Erika Musterfrau (Bad-01234)',
                'personen' => "- Erika Musterfrau (Bad-01234)\n- Lena Musterfrau (Bad-01236)",
                'austrittsdatum' => '31.12.2026',
                'uebergabe' => "Beiträge bzw. Hauptmitgliedschaft übernimmt: Paul Musterfrau\nKontaktdaten übernimmt: Paul Musterfrau",
                'link' => 'https://waldbad-borkheide.de/admin/mitglieder/kuendigungen',
            ],
            self::MemberCancellationConfirmed => [
                'name' => 'Erika Musterfrau',
                'personen' => "- Erika Musterfrau (Bad-01234) zum 31.12.2026\n- Paul Musterfrau (Bad-01235) zum 31.12.2026",
                'link' => 'https://waldbad-borkheide.de/meine-mitgliedschaft',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::EventHelpRequestConfirmation => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'veranstaltung' => 'Frühjahrsputz',
                'datum' => '13.06.2026',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::MemberEmailConsentRequest => [
                'vorname' => 'Erika',
                'link' => 'https://waldbad-borkheide.de/e-mail-einwilligung?token=beispiel-token',
                'gueltig_tage' => '7',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::MemberEmailConsentOptOutRegret => [
                'vorname' => 'Erika',
                'link' => 'https://waldbad-borkheide.de/e-mail-einwilligung?token=beispiel-token',
                'gueltig_tage' => '7',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::SaunaBookingSubmittedNotification => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'datum' => '05.10.2026',
                'uhrzeit' => '18:00–20:00',
                'anfrageart' => 'Zeitfenster aus dem Kalender',
                'termine' => "05.10.2026, 18:00–20:00 Uhr,\n- 4 Personen\n- Preis: 20,00 €",
                'personenzahl' => '4',
                'preis' => '20,00 €',
                'email' => 'erika@example.com',
                'mitglied' => 'Bad-01234',
                'nachricht' => 'Wir bringen eigene Handtücher mit.',
                'link' => 'https://waldbad-borkheide.de/sauna-anfrage?token=beispiel-token',
                'ablehnen_link' => 'https://waldbad-borkheide.de/sauna-anfrage?token=beispiel-token&aktion=ablehnen',
                'uebersicht_link' => 'https://waldbad-borkheide.de/admin/vermietung/sauna/anmeldungen',
            ],
            self::SaunaBookingAccepted => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'datum' => '05.10.2026',
                'termine' => "05.10.2026, 18:00–20:00 Uhr,\n- 4 Personen (Erika Musterfrau, Max Mustermann, Mia Mustermann, Tom Mustermann)\n- Preis: 20,00 €\n\n08.10.2026, 17:00–19:00 Uhr,\n- 2 Personen (Erika Musterfrau, Max Mustermann)\n- Preis: 20,00 €",
                'preis' => '40,00 €',
                'nachricht' => 'Wir bringen eigene Handtücher mit.',
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::SaunaBookingCancelled => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'datum' => '05.10.2026',
                'termin' => "05.10.2026, 18:00–20:00 Uhr,\n- 4 Personen (Erika Musterfrau, Max Mustermann, Mia Mustermann, Tom Mustermann)\n- Preis: 20,00 €",
                'vereinsname' => AssociationName::CURRENT,
            ],
            self::EventHelpRequestSubmittedNotification => [
                'vorname' => 'Erika',
                'nachname' => 'Musterfrau',
                'veranstaltung' => 'Frühjahrsputz',
                'datum' => '13.06.2026',
                'uhrzeit' => '09:00',
                'personen' => "- Erika Musterfrau\n- Max Mustermann",
                'personenzahl' => '2',
                'aktivitaeten' => 'Außenanlagen, Wasserbecken entmoosen',
                'email' => 'erika@example.com',
                'mitglied' => 'Bad-01234',
                'nachricht' => 'Wir können ab 10 Uhr.',
                'link' => 'https://waldbad-borkheide.de/admin/veranstaltungen/helfer/beispiel-veranstaltung',
            ],
            self::ContactRequestSubmittedNotification => [
                'name' => 'Erika Musterfrau',
                'email' => 'erika@example.com',
                'betreff' => 'Frage zu den Öffnungszeiten',
                'nachricht' => 'Hat das Bad am Pfingstmontag geöffnet?',
                'link' => 'https://waldbad-borkheide.de/admin/kontakt-feedback/kontaktanfragen/beispiel-anfrage',
            ],
            self::GuestbookEntrySubmittedNotification => [
                'name' => 'Erika Musterfrau',
                'email' => 'erika@example.com',
                'nachricht' => 'Ein wunderschönes Bad, wir kommen wieder!',
                'link' => 'https://waldbad-borkheide.de/admin/kontakt-feedback/gaestebuch/beispiel-eintrag',
            ],
        };
    }
}
