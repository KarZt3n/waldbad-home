# Projektumsetzung: Website und CMS für das Waldbad Borkheide

## 1. Zweck und Verbindlichkeit

Dieses Dokument beschreibt den fachlichen und technischen Zielumfang für die neue Website des Waldbads Borkheide und das zugehörige Redaktionssystem. Es ist die verbindliche Umsetzungsgrundlage unterhalb von [architektur.md](./architektur.md) und [architektur-patterns.md](./architektur-patterns.md). Bei einem Widerspruch haben die Architekturdokumente Vorrang.

Die Bestandswebsite [waldbad-borkheide.de](https://www.waldbad-borkheide.de/) wurde am 5. August 2026 hinsichtlich Navigation, Inhalten, Formularen, Medien, Downloads und visueller Gestaltung analysiert.

## 2. Produktvision

Es entsteht eine moderne, schnelle, responsive und barrierearme Website für das Waldbad Borkheide. Die gewachsene Identität der bestehenden Website bleibt erkennbar: Natur, Wald, Wasser, das vorhandene Logo sowie eine grüne Grundfarbe mit warmen gelben Akzenten bilden weiterhin die visuelle Basis.

Redaktionelle Inhalte werden nicht fest im Frontend programmiert. Berechtigte Benutzer verwalten sie in einem geschützten CMS-Backend. Veröffentlichte Inhalte stellt das Backend über eine API bereit.

## 3. Verbindliche Systemgrenze

- Das öffentliche Frontend kommuniziert ausschließlich mit API-Controllern.
- Das CMS-Frontend kommuniziert ausschließlich mit API-Controllern.
- API-Controller sind die einzige Schnittstelle zwischen Frontend und Backend.
- Frontends greifen niemals direkt auf Datenbank, Repositories, Entities oder Data-Layer-Komponenten zu.
- API-Controller enthalten keine Geschäftslogik. Sie validieren und transformieren Requests, prüfen den groben Zugriff und delegieren an UseCases oder BusinessQueries der Logic Layer.
- Die API liefert explizite, versionierte JSON-Verträge. Entities werden niemals serialisiert oder nach außen gegeben.
- Öffentliche Lese-Endpunkte und geschützte Redaktions-Endpunkte werden klar getrennt.
- Datei-Uploads erfolgen über geschützte API-Endpunkte. Ausgelieferte Medien verwenden stabile öffentliche URLs oder einen dafür vorgesehenen Media-Endpunkt.

Vorgesehene API-Bereiche:

    /api/public/v1/*   veröffentlichte Website-Inhalte und öffentliche Formulare
    /api/admin/v1/*    CMS, Medien, Moderation, Benutzer und Rechte
    /api/auth/v1/*     Anmeldung, Abmeldung und aktuelle Sitzung

## 4. Analyse der Bestandswebsite

### 4.1 Vorhandene Inhaltsbereiche

Die Bestandswebsite enthält folgende fachliche Bereiche:

- Startseite mit saisonaler Statusmeldung, Veranstaltungsplakat, Einführungstext, Ausstattungsmerkmalen und Bildern
- aktuelle Vereinsmitteilungen, beispielsweise Einladungen zur Mitgliederversammlung
- Werbung für Rettungsschwimmer mit Texten und Plakaten
- Öffnungszeiten, letzter Einlass, Eintrittspreise und Erläuterungen zum Kassensystem
- Jahresveranstaltungsplan mit Datum, Uhrzeit, Titel, Ort und Hinweisen
- Vorstand mit Namen, Funktionen, Zuständigkeiten, E-Mail-Adressen und Porträtbildern
- Satzung, Haus- und Nutzungsordnung sowie Beitrags-/Kassenordnung als PDF-Downloads
- Mitgliedschaft mit Erläuterung und Mitgliedsantrag als PDF
- Foto-, Video- und Ergebnisarchiv, nach Jahren und Veranstaltungen gegliedert, vielfach als externe Links
- Kontakt, Impressum und Datenschutz
- Kontaktformular
- öffentliches Gästebuch mit Eintragsformular, Freigabe vor Veröffentlichung und Seitennavigation
- Unterstützer mit Logo, Beschreibung und externer Verlinkung
- Cookie-Einstellungen für notwendige, analytische und externe Inhalte

### 4.2 Festgestellte redaktionelle Aufgaben

Aus den vorhandenen Inhalten ergeben sich mindestens folgende CMS-Arbeitsabläufe:

- Seiten anlegen, bearbeiten, sortieren, veröffentlichen, zeitgesteuert publizieren und archivieren
- Navigation und sichtbare Seitentitel pflegen
- Status- und Eilmeldungen auf der Startseite aktualisieren
- Texte formatieren und mit Bildern, Downloads, Links, Listen und Hinweisen kombinieren
- Bilder und Dokumente hochladen, ersetzen, beschreiben und wiederverwenden
- Veranstaltungen einzeln pflegen und automatisch chronologisch darstellen
- vergangene Veranstaltungen in ein Archiv überführen
- Öffnungszeiten, Saisonzeiträume und Preispositionen strukturiert bearbeiten
- Vorstandsmitglieder und Zuständigkeiten pflegen und anordnen
- Formulare und Vereinsdokumente aktuell halten
- Medienarchive und externe Foto-, Video- oder Ergebnislinks nach Jahr und Veranstaltung verwalten
- Unterstützer mit Logo, Text, Link und Reihenfolge pflegen
- Gästebucheinträge prüfen, freigeben, ablehnen, ausblenden oder als Spam markieren
- eingehende Kontaktanfragen einsehen, als erledigt markieren (offene oben, erledigte nach Eingangsjahr gruppiert) und löschen
- Benutzer, Rollen und Berechtigungen administrieren

### 4.3 Gestalterische Ausgangslage

Die Bestandswebsite verwendet ein kräftiges Grün als Flächenfarbe, gelbe Akzente, Natur- und Wasserbilder sowie das Waldbad-Logo. Diese Wiedererkennbarkeit wird erhalten, aber zeitgemäß umgesetzt:

- natürliche Grüntöne als Primärpalette
- warmes Gelb als sparsamer Akzent mit geprüftem Farbkontrast
- helle Inhaltsflächen für bessere Lesbarkeit
- großzügige Abstände, klare Typografie und responsive Karten-/Rasterlayouts
- hochwertige, optimierte Bilddarstellung mit konsistenten Seitenverhältnissen
- gut erkennbare Handlungsaufforderungen und kompakte mobile Navigation
- keine pixelgenaue Kopie des alten Layouts

Konkrete Design-Tokens werden im Design-System festgelegt und müssen die WCAG-Kontrastanforderungen erfüllen.

## 5. Zielgruppen

### 5.1 Öffentliche Besucher

- Badegäste, Familien und Touristen
- Vereinsmitglieder und Interessenten
- Teilnehmer und Besucher von Veranstaltungen
- potenzielle Rettungsschwimmer, Helfer und Ehrenamtliche
- Presse, Partner und Unterstützer

Sie benötigen insbesondere schnell auffindbare Informationen zu aktuellem Status, Öffnungszeiten, Preisen, Ausstattung, Anfahrt, Veranstaltungen und Kontakt.

### 5.2 Interne Benutzer

- Redakteure für allgemeine Inhalte
- Veranstaltungsverantwortliche
- Medienredakteure
- Moderatoren für Gästebuch und Kontaktanfragen
- Veröffentlichende mit Freigaberecht
- Administratoren für Benutzer, Rollen und Systemeinstellungen

## 6. Funktionaler Umfang des öffentlichen Frontends

### 6.1 Globale Funktionen

- responsive Hauptnavigation
- hierarchische Haupt- und Unterseiten mit aufklappbaren Untermenüs
- Startseite mit aktueller Statusinformation
- Brotkrümelnavigation auf tieferen Ebenen, wenn die Seitenstruktur dies erfordert
- Kontakt- und Pflichtlinks im Footer
- konsistente Fehler-, Lade- und Leerzustände
- sprechende, dauerhafte URLs
- Social-Media- und Suchmaschinen-Metadaten pro Seite
- Social-Media-Leiste am rechten Bildschirmrand aller öffentlichen Seiten; unter „Seiten“ → „Social Media“ pflegbar (Anzeige ein/aus, Plattformen wie Instagram und Facebook mit Link und Reihenfolge, jede Plattform höchstens einmal). Änderungen sind ohne Freigabe sofort online und daher Redakteuren mit Veröffentlichungsrecht für alle Seiten vorbehalten
- „Als Entwurf speichern“ prüft nur Format und Längen; Pflichtangaben der Blöcke (z. B. Link beim Handlungsaufruf, Zielseite, Datum/Uhrzeit einer Veranstaltung, Ziel eines Aktionsbuttons) werden erst bei „Zur Prüfung“ und „Veröffentlichen“ verlangt, mit Angabe der Blocknummer.
- „Datei auswählen“ (Handlungsaufruf) nutzt dasselbe Mediathek-Overlay wie „Bild auswählen“ (Ordnerbaum, Suche, Unterordner, Upload in den gewählten Ordner), zeigt aber alle Dateitypen.
- Seitenauswahl im Admin (Seite einbetten, Seitenteaser, Aktionsbuttons mit CMS-Seite, übergeordnete Seite, Footer) per Button mit Overlay im Seitenbaum-Look statt Pulldown; nicht wählbare Seiten (aktuelle Seite, eigene Unterseiten, bereits im Footer) bleiben ausgegraut sichtbar.
- Footer aller öffentlichen Seiten unter „Seiten“ → „Footer“ pflegbar: welche Seiten in welcher Reihenfolge erscheinen (Beschriftung = Navigationsbezeichnung). Eine Seite darf zugleich in der Hauptnavigation stehen; nur veröffentlichte, sichtbare Seiten erscheinen. „Redaktion“ steht immer fest am Ende. Wie die Social-Media-Leiste ohne Freigabe sofort online, ändern nur Redakteure mit Veröffentlichungsrecht für alle Seiten. Solange nie gespeichert wurde, gilt die frühere Belegung Impressum, Kontakt, Gästebuch, Unterstützer.
- Logo in der Kopfzeile unter „Seiten“ → „Logo“ pflegbar (Bild aus dem Mediathek-Overlay wählen oder hochladen, leer = mitgeliefertes Standardlogo); nur Dateien der eigenen Website, gleiche Berechtigung wie die Social-Media-Leiste
- Cookie- und Einwilligungsverwaltung für optionale Dienste
- zugängliche Darstellung auf Smartphone, Tablet und Desktop

### 6.2 Startseite

- Hero-Bereich mit Waldbad-Identität und zentralem Bild
- prominent sichtbarer Betriebsstatus, beispielsweise geöffnet, geschlossen, Saisonpause oder Sonderhinweis
- heutige Öffnungszeit und letzter Einlass
- zentrale Handlungsaufforderungen zu Preisen, Veranstaltungen, Mitgliedschaft und Kontakt
- aktuelle Meldungen
- nächste Veranstaltungen
- Kurzvorstellung und Ausstattung des Waldbads
- ausgewählte Bilder oder Galerien
- optional hervorgehobene Kampagne, beispielsweise Rettungsschwimmer-Suche

### 6.3 Inhaltsseiten und Inhaltsblöcke

Eine Inhaltsseite besteht aus geordneten Inhaltsblöcken. Für das MVP werden benötigt:

- Überschrift
- Rich Text mit sicher begrenzter Formatierung
- Bild
- Bildergalerie
- Text mit Bild
- bereinigtes benutzerdefiniertes HTML für Sonderlayouts
- Einbettung der Inhaltsblöcke einer anderen Seite mit stabiler Seitenreferenz und Schutz vor rekursiven Einbettungen
- Hinweis-/Statusbox
- Link- oder Button-Gruppe
- Download-Liste
- Kontakt-/Personenkarte
- Unterstützerkarte
- Bild-Text-Collection mit gemeinsamer Überschrift, frei wählbaren ein bis vier Spalten und beliebig vielen Karten aus Überschrift, optionalem Rich Text und optionalem Bild
- Veranstaltungsliste
- Veranstaltungsblock mit einfacher Überschrift, Datum, Uhrzeit, optionalen Rich-Text-Zusatzinformationen und optionalem Bild per URL, Medienauswahl oder Upload
- optionale zusätzliche Aktionsbuttons je Veranstaltung mit frei wählbarer Beschriftung und Ziel als URL oder interne CMS-Seite
- Preis-/Öffnungszeiten-Tabelle
- externer Inhalt mit Einwilligungssperre

Benutzerdefiniertes HTML wird ausschließlich nach serverseitiger Bereinigung über eine feste Allowlist veröffentlicht. JavaScript, Event-Handler, Stylesheets, iFrames und unsichere URL-Schemata sind nicht zulässig.

Alle sichtbaren Blocktexte besitzen einen visuellen Editor für Absatz- und Überschriftenformate, Textgröße, Fett, Kursiv, Unterstreichung, Listen, Links und Textfarbe. Das gilt auch für Bild-Text-Blöcke, Hinweise und Handlungsaufrufe. Über einen HTML-Schalter kann derselbe Inhalt alternativ als bereinigter HTML-Quelltext bearbeitet werden. Technische Inhalte wie URLs, Alternativtexte und Linkbeschriftungen bleiben reine Textfelder. Reine Bild-Blöcke besitzen keinen Texteditor.

Beim Einfügen aus der Zwischenablage übernimmt der visuelle Editor ausschließlich reinen Text. Fremde Schriftarten, Größen, Farben, Hintergründe, Links und sonstige HTML-Formatierungen werden nicht übernommen. HTML kann weiterhin bewusst über den HTML-Modus eingegeben werden.

Bild-Text-Blöcke erlauben zusätzlich eine Bildbreite zwischen 20 und 80 Prozent, Bildposition links oder rechts, vertikale Textausrichtung oben/zentriert/unten, horizontale Textausrichtung sowie die Bilddarstellung zugeschnitten oder vollständig. Auf kleinen Viewports werden Bild und Text unabhängig von diesen Einstellungen zugänglich untereinander angeordnet.

Reine Bild-Blöcke erlauben eine Bildbreite zwischen 20 und 100 Prozent sowie eine linksbündige, zentrierte oder rechtsbündige Ausrichtung.

Text-, Bild- sowie Bild-und-Text-Blöcke können optional einen oder mehrere Aktionsbuttons erhalten. Jeder Button besitzt eine frei wählbare Beschriftung und verweist entweder auf eine interne CMS-Seite oder auf eine sichere externe Adresse.

Bild-Text-Collections stellen zusammengehörige Angebote oder Merkmale als responsives Kartenraster dar. Die Redakteurin oder der Redakteur wählt für Desktop ein bis vier Spalten. Jede Karte besitzt eine Überschrift sowie optional Rich Text, Bild, Alternativtext und Bildquelle; Karten können ergänzt, entfernt und umsortiert werden. Auf kleinen Viewports wird das Raster automatisch einspaltig. Der Block „Collection: Bild + Text“ wird ohne Überschrift und Einträge angelegt, damit er für unterschiedliche Inhalte neutral verwendet werden kann.

Für jede veröffentlichte Seite wird ein eigener Veröffentlichungsstand gespeichert. Wird die Seite anschließend bearbeitet und als Entwurf gespeichert, bleiben die zuletzt veröffentlichten Inhalte, der veröffentlichte Slug und die veröffentlichte Navigation im Frontend aktiv. Erst ein erneutes Veröffentlichen ersetzt diesen Stand; „Zurückziehen“ entfernt ihn ausdrücklich aus dem Frontend.

Der Footer enthält eine feste Servicenavigation zu Impressum, Kontakt und Redaktion. Die veröffentlichte CMS-Seite „Impressum“ ist über den Footer erreichbar, wird jedoch nicht zusätzlich in der Hauptnavigation angezeigt.

Die Seite „Unterstützer“ ist Bestandteil der Hauptnavigation. Sie stellt Kooperationspartner in verlinkten Bild-Text-Blöcken mit lokal gespeicherten Logos vor. Bild-Text-Blöcke können dafür optional ein Linkziel am Bild hinterlegen; externe Bildlinks öffnen sicher in einem neuen Tab.

### 6.4 Veranstaltungen

- zukünftige Veranstaltungen chronologisch anzeigen
- Seitenerweiterungen für Veranstaltungs- und Arbeitseinsatzlisten können pro Einbindung festlegen, ob die hinterlegten Veranstaltungsbilder angezeigt werden; weitere einbindungsspezifische Optionen können ergänzt werden
- Detailseite pro Veranstaltung
- Titel, Kurzbeschreibung und Langtext
- Start- und Endzeit, ganztägige Termine und Zeitzone
- Veranstaltungsort und optionaler externer Kartenlink
- Titelbild oder Plakat und Bildergalerie
- optionale Anmeldung oder externer Anmeldelink
- optionale Ergebnis- und Medienlinks nach der Veranstaltung
- Status: Entwurf, geplant, veröffentlicht, abgesagt, beendet, archiviert
- abgesagte oder geänderte Termine deutlich kennzeichnen

### 6.5 Öffnungszeiten und Preise

- Saisonzeiträume und reguläre Öffnungstage
- abweichende Tage und Sonderöffnungszeiten
- letzter Einlass
- temporäre Schließungen und Hinweise
- strukturierte Preisliste mit Bezeichnung, Preis, Gültigkeit und Erläuterung
- redaktioneller Zusatztext zum Eintritts- und Kassensystem
- keine fest im Frontend eingebauten Preise oder Zeiten

### 6.6 Personen und Verein

- geordnete Darstellung von Vorstandsmitgliedern
- Name, Rolle, Aufgabenbereich, Kontaktmöglichkeit und optionales Porträt
- konfigurierbare Sichtbarkeit einzelner Kontaktdaten
- Satzung, Ordnungen und weitere Vereinsdokumente als versionierte Downloads
- Mitgliedschaftsseite mit jeweils aktuellem Antrag

### 6.7 Medienarchiv

- Galerien nach Jahr und Veranstaltung filtern
- eigene Bilder und externe Galerien unterstützen
- Video- und Ergebnislinks verwalten
- Vorschaubild, Titel, Datum, Beschreibung und Quelle darstellen
- externe Inhalte erst nach erforderlicher Einwilligung laden

### 6.8 Unterstützer

- Logo, Name, Kurzbeschreibung und Ziel-URL
- manuell steuerbare Reihenfolge
- optionale Zeitsteuerung und Sichtbarkeit
- externe Links sicher und klar gekennzeichnet öffnen

### 6.9 Kontaktformular

- Name
- E-Mail-Adresse
- optionaler Betreff oder Themenbereich
- Nachricht
- Datenschutzbestätigung
- Spam-Schutz und serverseitiges Rate-Limiting
- neutrale Erfolgsantwort ohne interne Details
- Speicherung oder Weiterleitung nach konfigurierbarem fachlichem Prozess
- keine vertraulichen Inhalte in Anwendungslogs

### 6.10 Gästebuch

- öffentliche, paginierte Liste freigegebener Einträge
- Eintragsformular mit Anzeigename, optionaler E-Mail-Adresse und Nachricht
- E-Mail-Adressen werden niemals öffentlich angezeigt
- jeder neue Eintrag erhält zunächst den Status pending
- Veröffentlichung erst nach manueller Freigabe
- Spam-Schutz, Rate-Limiting und sichere Inhaltsbereinigung
- nachvollziehbare Moderationsentscheidungen

## 7. CMS-Backend

### 7.1 Dashboard

- Schnellzugriff auf häufige Redaktionsaufgaben
- Entwürfe und geplante Veröffentlichungen
- ausstehende Gästebuchmoderation
- neue oder offene Kontaktanfragen
- kommende Veranstaltungen
- Hinweise auf fehlende Pflichtangaben, beispielsweise Alt-Texte

### 7.2 Seitenverwaltung

- Seiten erstellen, als ausgeblendeten Entwurf duplizieren, bearbeiten, archivieren und nach Bestätigung dauerhaft löschen
- Haupt- und Unterseiten in einem aufklappbaren Strukturbaum anzeigen
- Hauptseiten sowie Unterseiten direkt über Plus-Symbole am gewünschten Knoten anlegen und über Bearbeiten-Symbole öffnen
- Hauptseiten und Unterseiten innerhalb ihrer jeweiligen Navigationsebene nach oben und unten verschieben, ohne den Veröffentlichungsstatus zu verändern
- Startseite sowie Seiten mit Unterseiten oder bestehenden Einbettungsreferenzen gegen Löschen schützen
- Elternseite einer Seite ändern; Selbstbezüge und zyklische Seitenstrukturen serverseitig verhindern
- Seiten unabhängig vom Veröffentlichungsstatus für das gesamte Frontend sichtbar oder unsichtbar schalten; unsichtbare Seiten bleiben im Backend erhalten
- Titel, Navigationsbezeichnung, Slug und Seitenstatus pflegen
- Slug, Navigationsbezeichnung und SEO-Titel beim Setzen des Seitentitels automatisch vorbelegen, ohne spätere manuelle Anpassungen zu überschreiben
- Inhaltsblöcke hinzufügen, bearbeiten, verschieben und entfernen
- Einfügepunkte zwischen allen Inhaltsblöcken sowie Sortierung per Drag-and-drop und Hoch-/Runter-Schaltflächen
- Entwurfsvorschau ohne öffentliche Veröffentlichung
- sofortige oder geplante Veröffentlichung
- Veröffentlichung zurückziehen
- Änderungshistorie und Wiederherstellung einer vorherigen Version
- SEO-Titel, Beschreibung, Social-Media-Bild und Indexierungsstatus
- Konflikterkennung bei paralleler Bearbeitung über Optimistic Locking

### 7.3 Navigationsverwaltung

- Menüeinträge anlegen, benennen, sortieren und verschachteln
- interne Seiten, Downloads und externe URLs verlinken
- Sichtbarkeit und Veröffentlichungszeitraum steuern
- ungültige oder unveröffentlichte Ziele erkennen

### 7.4 Medienbibliothek

- Bilder und Dokumente hochladen
- Dateityp, Größe und Inhalt serverseitig validieren
- Titel, Alt-Text, Beschreibung, Copyright/Urheber, Quelle und Fokuspunkt pflegen
- automatische Bildvarianten und moderne Ausgabeformate erzeugen
- Medien suchen, filtern und wiederverwenden
- Verwendungsnachweis vor dem Löschen anzeigen
- nicht mehr verwendete Medien sicher archivieren
- PDF-Dokumente versionieren und mit einem sichtbaren Stand versehen

### 7.5 Strukturierte Fachmodule

Das CMS stellt eigene Verwaltungsbereiche bereit für:

- Meldungen und Betriebsstatus
- Veranstaltungen
- Öffnungszeiten, Ausnahmen und Preise
- Personen und Vorstand
- Dokumente und Downloads
- Galerien und externe Medienlinks
- Unterstützer
- Gästebucheinträge
- Kontaktanfragen
- globale Website-Einstellungen

Fachlich strukturierte Daten werden nicht als unstrukturierter Rich Text gespeichert.

In der Gästebuchverwaltung werden neue Einträge mit dem Status `pending` als primäre Arbeitsliste dargestellt. Bereits veröffentlichte Einträge erscheinen gesammelt in einem standardmäßig geschlossenen Archivbereich und können dort nachträglich abgelehnt oder als Spam markiert werden. Abgelehnte Einträge und Spam bleiben in einem separaten aufklappbaren Bereich erreichbar und können erneut veröffentlicht werden.

### 7.6 Vorschau und Veröffentlichungsworkflow

Inhalte verwenden mindestens folgende Zustände:

    draft -> in_review -> published -> archived

Zusätzlich sind zeitgesteuerte Veröffentlichungen und das Zurückziehen veröffentlichter Inhalte möglich. Kleine Teams dürfen den Review-Schritt per Berechtigung überspringen; die Statusänderung bleibt dennoch im Audit-Log nachvollziehbar.

## 8. Benutzer-, Rollen- und Rechtemanagement

### 8.1 Grundprinzipien

- Zugriff wird serverseitig für jeden geschützten API-Aufruf geprüft.
- Das Ausblenden einer Funktion im CMS-Frontend ist keine Autorisierungsprüfung.
- Berechtigungen werden als klar benannte Fähigkeiten modelliert, nicht als im Code verteilte Rollenabfragen.
- Rollen bündeln Berechtigungen. Sonderrechte pro Benutzer sind nur bei tatsächlichem Bedarf vorzusehen.
- Das Prinzip der geringsten Berechtigung gilt standardmäßig.
- Der letzte aktive Super-Administrator darf nicht gelöscht oder gesperrt werden.

### 8.2 Globale und modulbezogene Rollen

Ein Benutzer besitzt optional genau eine globale Rolle:

| Rolle | Zweck |
|---|---|
| SuperAdmin | Vollzugriff innerhalb der explizit freigeschalteten Module sowie Verwaltung von SuperAdmins und geschützten Systemeinstellungen |
| Admin | Vollzugriff innerhalb der explizit freigeschalteten Module; keine Bearbeitung oder Sperrung von SuperAdmins |

Die fachlichen Rechte werden pro Modul zugewiesen. Das Modul `pages` kennt `Viewer`, `Editor`, `Publisher` und `Moderator`. Alle anderen Module kennen `Viewer` und `Editor`. Admin und SuperAdmin heben eine zugewiesene Modulrolle innerhalb des Moduls auf Vollzugriff an, schalten aber keine weiteren Module frei.

### 8.3 Berechtigungsmatrix

| Modul | Rollen |
|---|---|
| Seiten | Viewer: lesen; Editor: bearbeiten; Publisher: bearbeiten und veröffentlichen; Moderator: bearbeiten und redaktionell prüfen |
| Aktivitäten | Viewer: lesen; Editor: bearbeiten |
| Gästebuch | Viewer: lesen; Editor: moderieren |
| Kontaktanfragen | Viewer: lesen; Editor: erledigen, wieder öffnen, löschen |
| Veranstaltungshelfer | Viewer: lesen; Editor: Teilnahme und Zeiten bearbeiten |
| Mitgliedsanträge | Viewer: lesen; Editor: fachliche Aktionen ausführen |
| Benutzerverwaltung | Viewer: lesen; Editor: Benutzer und Zugriffe gemäß globaler Schutzstufe verwalten |
| Vermietung: Sauna | Viewer: Saisons und Anmeldungen lesen; Editor: Saisons pflegen, Anmeldungen annehmen oder ablehnen |

### 8.4 Benutzerverwaltung

- Benutzer anlegen und einladen
- Namen und E-Mail-Adresse verwalten
- Rollen zuweisen und entziehen
- Benutzer aktivieren und sperren
- Passwort-zurücksetzen-Prozess auslösen
- aktive Sitzungen widerrufen
- letzten erfolgreichen Login anzeigen
- Sitzungsverlauf anzeigen: je Anmeldung Person, Anmeldezeitpunkt, letzte Verlängerung, Ende und Grund (abgemeldet, wegen Inaktivität abgemeldet, abgelaufen, gesperrt) sowie Browser; IP-Adressen werden nicht gespeichert
- sicherheitsrelevante Aktionen auditieren
- Benutzer nicht hart löschen, wenn ihnen Audit-Einträge zugeordnet sind

## 9. Authentifizierung und Sicherheit

- sichere, serverseitig verwaltete Anmeldung für das CMS
- sichere Passwort-Hashes nach aktuellem Symfony-Standard
- Login-Rate-Limiting und Schutz gegen Credential Stuffing
- CSRF-Schutz bei cookie-basierter Authentifizierung
- sichere Cookie-Attribute: HttpOnly, Secure und eine geeignete SameSite-Einstellung
- Session-Rotation nach erfolgreichem Login und Rechteänderungen
- keine Benutzerexistenz durch unterschiedliche Login- oder Reset-Antworten offenlegen
- optional vorbereitete Mehrfaktor-Authentifizierung; für privilegierte Rollen empfohlen
- serverseitige Autorisierung auf UseCase-Ebene für fachliche Rechte
- Upload-Validierung, zufällige interne Dateinamen und keine Ausführung hochgeladener Dateien
- HTML-Bereinigung für Rich Text und öffentliche Eingaben
- Rate-Limiting für Kontakt- und Gästebuch-Endpunkte
- Sicherheitsereignisse protokollieren, ohne Geheimnisse oder private Nachrichten zu loggen

## 10. Fachliche Module und Layer-Zuordnung

Die Umsetzung folgt der vorgegebenen UI-/Logic-/Data-Architektur:

| Modul | Verantwortung |
|---|---|
| Content | Seiten, Blöcke, Versionen, Veröffentlichungsworkflow |
| Navigation | Menüs, Reihenfolge und Linkziele |
| Media | Bilder, Dokumente, Metadaten und Varianten |
| OpeningHours | Saisonzeiten, Ausnahmen, Betriebsstatus und letzter Einlass |
| Pricing | Preisgruppen, Gültigkeit und Erläuterungen |
| Event | Veranstaltungen, Status, Archiv und zugehörige Medien |
| Organisation | Vorstand, Funktionen und Kontaktdaten |
| Partner | Unterstützer, Logos und Links |
| Guestbook | Einreichung, Moderation und Veröffentlichung |
| Contact | Kontaktanfragen und Bearbeitungsstatus |
| IdentityAccess | Benutzer, Rollen, Berechtigungen und Sitzungen |
| SiteSettings | globale Einstellungen und Social-/SEO-Standardwerte |
| Audit | unveränderbare Nachvollziehbarkeit administrativer Aktionen |

Jedes Modul wird innerhalb von src/UI, src/Logic und src/Data symmetrisch abgebildet. Modulübergreifende Kommunikation folgt dem Adapter-Prinzip aus den Architekturdokumenten.

## 11. API-Anforderungen

### 11.1 Öffentliche Lese- und Formular-API

Mindestens erforderlich:

    GET  /api/public/v1/site
    GET  /api/public/v1/navigation
    GET  /api/public/v1/pages/{slug}
    GET  /api/public/v1/status
    GET  /api/public/v1/opening-hours
    GET  /api/public/v1/prices
    GET  /api/public/v1/events
    GET  /api/public/v1/events/{slug}
    GET  /api/public/v1/board-members
    GET  /api/public/v1/documents
    GET  /api/public/v1/galleries
    GET  /api/public/v1/partners
    GET  /api/public/v1/guestbook-entries
    POST /api/public/v1/guestbook-entries
    POST /api/public/v1/contact-requests

### 11.2 Authentifizierungs-API

Mindestens erforderlich:

    POST /api/auth/v1/login
    POST /api/auth/v1/logout
    GET  /api/auth/v1/me
    POST /api/auth/v1/password-reset-requests
    POST /api/auth/v1/password-resets

### 11.3 Redaktions-API

Für jedes verwaltete Modul werden nur die fachlich benötigten Lese- und Schreiboperationen angeboten. Generische, unbeschränkte CRUD-Endpunkte sind zu vermeiden. Zusätzlich werden explizite Aktionen benötigt:

    POST /api/admin/v1/pages/{id}/request-review
    POST /api/admin/v1/pages/{id}/publish
    POST /api/admin/v1/pages/{id}/unpublish
    POST /api/admin/v1/pages/{id}/restore
    POST /api/admin/v1/guestbook-entries/{id}/approve
    POST /api/admin/v1/guestbook-entries/{id}/reject
    POST /api/admin/v1/guestbook-entries/{id}/mark-spam
    POST /api/admin/v1/users/{id}/suspend
    POST /api/admin/v1/users/{id}/revoke-sessions

### 11.4 API-Konventionen

- JSON als Standardformat
- ISO-8601 für Datum und Zeit; fachliche Zeitzone Europe/Berlin
- stabile technische IDs und separate sprechende Slugs
- einheitliches Fehlerformat mit Fehlercode, verständlicher Meldung und optionalen Feldfehlern
- Pagination, Filter und Sortierung für Listen
- ETag oder Versionsfeld für konfliktbehaftete Bearbeitungen
- keine internen Exception-Texte, Stacktraces oder Datenbankdetails in Responses
- OpenAPI-Beschreibung als ausführbarer API-Vertrag

## 12. Zentrale Business-Modelle

Voraussichtlich werden mindestens benötigt:

- Page, PageVersion, ContentBlock und Publication
- Navigation und NavigationItem
- MediaAsset, Document, Gallery und GalleryItem
- OpeningSchedule, OpeningException und OperationalStatus
- PriceItem
- Event
- BoardMember
- Partner
- GuestbookEntry und GuestbookModeration
- ContactRequest
- User, Role und Permission
- AuditEntry

Persistenz-Entities verbleiben gemäß Architektur ausschließlich in der Data Layer und werden dort auf diese Models abgebildet.

## 13. Nichtfunktionale Anforderungen

### 13.1 Barrierefreiheit

- Zielniveau WCAG 2.2 AA
- vollständige Tastaturbedienbarkeit
- sichtbare Fokuszustände
- semantische Überschriften und Landmarken
- aussagekräftige Alternativtexte oder bewusst leere Alt-Texte für dekorative Bilder
- Formularfehler programmatisch zuordenbar und verständlich formuliert
- ausreichende Farbkontraste trotz grün-gelber Markenwelt
- keine Information ausschließlich über Farbe vermitteln

### 13.2 Performance

- responsive Bildvarianten und moderne Bildformate
- Lazy Loading für nicht sofort sichtbare Medien
- kleine initiale Frontend-Bundles
- cachebare öffentliche API-Antworten
- keine blockierenden Drittanbieter-Inhalte ohne Einwilligung
- Der Importmap-Polyfill `es-module-shims` (nur für alte Browser wie iOS 15, lädt in modernen Browsern nie) liegt selbst gehostet unter `/assets/vendor/`, nicht mehr beim CDN `ga.jspm.io`
- Core Web Vitals als messbare Qualitätsziele

### 13.3 SEO und Auffindbarkeit

- serverseitig auslieferbare oder vorgerenderte öffentliche Seiten, sofern das Frontend dies benötigt
- eindeutige Seitentitel und Meta-Beschreibungen
- kanonische URLs
- Open-Graph-Metadaten
- XML-Sitemap und robots.txt — umgesetzt: `/sitemap.xml` (veröffentlichte, sichtbare Seiten mit Veröffentlichungsdatum) und `/robots.txt` (sperrt `/admin`, `/api/admin/`, `/api/auth/`; `/api/public` bleibt offen, da Suchmaschinen die Inhalte beim Rendern von dort laden), beide mit der aufgerufenen Domain
- Titel, Meta-Beschreibung, Canonical-URL und Open-Graph-Angaben je Seite stehen bereits im ausgelieferten HTML; unbekannte, nicht veröffentlichte oder ausgeblendete Seiten antworten mit 404, Redaktion und persönliche Sonderseiten (Meine Mitgliedschaft, E-Mail-Einwilligung, Sauna-Anfrage) mit `noindex`
- Stylesheets: `assets/styles/app.css` (öffentliche Seiten und gemeinsame Bausteine) und `assets/styles/admin.css` (nur Redaktion, wird von `admin.js` nach `app.css` geladen); öffentliche Seiten laden nur `app.css`
- Öffentliche Skripte: statisch geladen werden nur Kern, Inhaltsblöcke und Kopf/Footer; Sauna, Fotoarchiv, Mitgliedsantrag, Helferanmeldung, Kontakt, Gästebuch und Sonderseiten kommen per `import()` erst, wenn eine Seite sie braucht
- Öffentliche Seiten kommen mit einer einzigen Anfrage aus: Seite, Navigation, Footer und Social-Media-Links stehen als JSON im ausgelieferten HTML (`#site-chrome-data`); die öffentlichen APIs bleiben für Seitenwechsel bzw. als Rückfall. Veröffentlichte Seiten, Footer, Social Media und Logo cachen ihre Manager serverseitig (Pool `cache.models`, Invalidierung bei jedem Speichern), sodass diese Anfragen ohne Datenbankabfrage auskommen
- Gegen Springen beim Laden (CLS): Die öffentlichen Seitendaten (`GET /api/public/v1/pages/{slug}` und `#site-chrome-data`) enthalten zusätzlich `referencedPages` – alle zum Anzeigen gebrauchten veröffentlichten Seiten (eingebettete Seiten samt ihrer Verweise, Teaser-, Button- und Veranstaltungsziele) – und `imageSizes` mit den Pixelmaßen der Bilder aus der Mediathek. Eingebettete Inhalte stehen so sofort im Seitenaufbau, Bilder bekommen `width`/`height` und damit vorab ihren Platz. Die Maße werden bei jeder Anfrage aus den Dateiköpfen gelesen und brauchen deshalb keinen Cache und keine Invalidierung.
- Prod-`.htaccess`: ein Jahr Browser-Cache für die gehashten Dateien unter `/assets`. Das Telekom-Hosting hat kein mod_deflate; CSS/JS werden deshalb beim Prod-Build minifiziert (`sensiolabs/minify-bundle`) und vorkomprimiert (AssetMapper `precompress`, Brotli + gzip) und von der `.htaccess` passend zum `Accept-Encoding` ausgeliefert
- strukturierte Daten für Organisation und Veranstaltungen, soweit inhaltlich korrekt
- Weiterleitungen für relevante URLs der Bestandswebsite

### 13.4 Datenschutz

- Datensparsamkeit bei Gästebuch, Kontakt und Benutzerkonten
- definierte Aufbewahrungs- und Löschfristen für Kontaktanfragen, abgelehnte Gästebucheinträge und Audit-Daten
- externe Medien und Analytik nur nach erforderlicher Einwilligung
- rechtliche Texte vor Produktivgang fachlich/rechtlich prüfen; dieses Dokument ersetzt keine Rechtsberatung
- nachvollziehbare Datenflüsse und Auftragsverarbeiter

### 13.5 Betrieb und Beobachtbarkeit

- strukturierte Logs mit Korrelations-ID
- Health-Checks für Anwendung, Datenbank und notwendige Infrastruktur
- Fehlerüberwachung ohne Speicherung sensibler Formularinhalte
- automatisierte, regelmäßig getestete Backups
- Audit-Log für Login, Rechteänderungen, Publikation, Moderation und Lösch-/Archivierungsaktionen

## 14. Migration der Bestandsinhalte

Vor dem Produktivgang werden die relevanten Inhalte der Bestandswebsite inventarisiert und fachlich bereinigt. Die Migration umfasst:

- Seiten und Navigation
- aktuelle und zukünftige Veranstaltungen
- Öffnungszeiten und Preise
- Vorstandsmitglieder und Zuständigkeiten
- aktuelle PDF-Dokumente
- Bilder mit geklärten Nutzungsrechten, Alt-Texten und Urheberangaben
- historische Medienlinks und Ergebnislisten
- Unterstützer
- ausgewählte Gästebucheinträge nur nach geklärter datenschutzrechtlicher Grundlage

Veraltete, doppelte oder rechtlich ungeklärte Inhalte werden nicht automatisch übernommen. Für bisherige öffentliche URLs wird eine Redirect-Liste erstellt.

## 15. MVP-Abgrenzung

### 15.1 Bestandteil des MVP

- öffentliches responsives Frontend
- API-only-Kommunikation
- CMS-Login
- Benutzer, Rollen und Berechtigungen
- Seiten und blockbasierte Inhalte
- Medienbibliothek und PDF-Downloads
- Navigation
- Betriebsstatus, Öffnungszeiten und Preise
- Veranstaltungen
- Vorstand
- Mitgliedschaft und Vereinsdokumente
- Galerien und externe Medienlinks
- Unterstützer
- Kontaktformular
- moderiertes Gästebuch
- Entwurf, Review, Publikation, Archiv und Audit-Log
- Cookie-/Consent-Verwaltung
- Migration der aktuellen Kerninhalte

### 15.2 Zunächst nicht Bestandteil

- Online-Ticketverkauf oder Zahlungsabwicklung
- qualifizierte elektronische Signatur für die digitale Vereinsaufnahme
- vollständige Mitgliederverwaltung
- Mitgliedertabelle: `GET /api/admin/v1/members` liefert nur die Listenangaben (Nummern, Name, Geburtsdatum, Straße, Ort, Austritt/aktiv) – sie reichen für Tabelle, Suche, Statusfilter und Zahler-Auswahl. Bank-, Kontakt- und Beitragsdaten samt Bemerkungen kommen erst beim Öffnen eines Datensatzes (`GET /members/{id}` parallel zur Familie `/household`).
- Beitragslastschriften: Pro Beitragsjahr wird je Zahler nur einmal eingezogen (Eintrag in der Lastschrift-Historie). Das Beitragsjahr ergibt sich aus der „Nächsten Buchung“, die der Export um ein Jahr vorrückt. Zusätzlich muss der Beitrag aller abgerechneten Mitglieder für genau dieses Jahr berechnet sein (`member.contribution_year`, gesetzt bei jeder Beitragsberechnung). Sonst ist der Zahler mit „Beitrag nicht für das Jahr berechnet“ blockiert. Nach dem Export für 2026 ist der nächste Export also erst nach „Beiträge neu berechnen“ für 2027 möglich. Arbeitseinsatz-Pauschale und Einmalgebühren sind davon nicht betroffen.
- Beiträge werden im März des Beitragsjahres eingezogen (Zahltag 01. bzw. 15., Wochenende → Montag): Beitragsjahr 2027 wird 2027 berechnet und im März 2027 eingezogen, die nächste Buchung rückt dann auf 2028. Ist der März schon vorbei (verspäteter Export), gilt der nächste Zahltag. Liegt die nächste Buchung zurück (z. B. 2015 aus der Sage-Übernahme), wird nicht nachträglich das alte Jahr eingezogen, sondern das erste noch nicht eingezogene ab dem laufenden Jahr; nach dem Export (auch der Erstlastschrift im Eintrittsjahr) steht die nächste Buchung immer auf Beitragsjahr + 1. Mitzahler (`other_member`) haben keine eigene nächste Buchung. Wer zu Beginn eines Beitragsjahres bereits ausgetreten ist (z. B. zum 31.12. des Vorjahres), wird bei „Beiträge neu berechnen“ für dieses Jahr übersprungen (behält seinen letzten Beitrag) und im Beitragsexport für dieses Jahr nicht abgerechnet – auch wenn der Export noch im Vorjahr läuft. Die Mitglieder-Ansicht zeigt Beiträge mit ihrem Beitragsjahr („Beitrag 2027: …“); wer vor dem jüngsten berechneten Jahr des Haushalts austritt, erscheint dafür mit „Austritt zum …“ und 0 €, sein Beitrag bis zum Austritt als Hinweis darunter. Familien- und Zahlersummen beziehen sich auf dieses Jahr. Nachzügler (Neumitglieder) werden im Eintrittsjahr einzeln zum nächsten Zahltag für das laufende Jahr eingezogen; ihre nächste Buchung steht bereits auf dem Folgejahr.
- Exporte (Lastschriften, Gutschriften) speichern Historie, eingezogene Einmalgebühren und vorgerückte Zahler in einem gemeinsamen `flush()`. Ein Speichern je Zahler war bei rund 1000 geladenen Mitgliedern quadratisch langsam und lief auf Prod ins 30-s-Limit.
- `app:membership:recalculate-contributions` berechnet die Beiträge für das laufende Jahr (oder `--year`) neu und soll am 01.01. per Cronjob im Telekom-Kundencenter laufen. Es endet mit Fehlercode, wenn ein Mitglied nicht berechnet werden kann.
- Lastschrift-Übersicht: Zahler ohne Betrag, deren Mitglieder alle zum Beginn des Beitragsjahres ausgetreten sind, stehen im eigenen Bereich „Inaktive Mitglieder“ (mit Austrittsdatum); „Ohne abzubuchenden Betrag“ enthält nur noch aktive, beitragsfreie Zahler.
- Prod komprimiert PHP-Antworten (HTML, JSON) per `zlib.output_compression` aus `deploy/prod/public.user.ini` (als `public_html/.user.ini` installiert), da das Hosting kein mod_deflate hat; Antworten mit Content-Length (Downloads) bleiben unkomprimiert.
- Reiterleiste der Mitgliederverwaltung: Die Zahlen offener Anträge, Nachrichten und Kündigungen kommen gemeinsam über `GET /api/admin/v1/membership-open-counts` (reine `COUNT`-Abfragen; Bereiche ohne Leserecht liefern `null`). Gezählt wird beim Öffnen und nach jeder Aktion, nicht beim Reiterwechsel; der Reiterinhalt wartet nicht auf die Zahlen.
- Dienstplanung für Rettungsschwimmer
- Newsletter-Marketing-Automation
- frei installierbare CMS-Plugins
- ungeprüftes HTML, JavaScript oder frei ausführbarer Code durch Redakteure

Diese Funktionen dürfen später als eigene fachliche Erweiterungen geplant werden.

## 16. Empfohlene Umsetzungsreihenfolge

### Phase 1: Fundament

- API-Konventionen und OpenAPI-Grundvertrag
- Authentifizierung, Benutzer, Rollen und Berechtigungen
- Audit-Log
- Content-, Navigation- und Media-Grundmodelle
- Design-System und Frontend-Grundlayout

### Phase 2: Kernwebsite

- Seiten und Inhaltsblöcke
- Vorschau und Veröffentlichungsworkflow
- Startseite
- Öffnungszeiten, Preise und Betriebsstatus
- Veranstaltungen
- SEO, Barrierefreiheit und Redirect-Grundlage

### Phase 3: Vereinsinhalte

- Vorstand
- Dokumente und Mitgliedschaft
- Galerien und externe Medien
- Unterstützer

### Phase 4: Interaktion und Moderation

- Kontaktformular
- Gästebuch
- Moderationsoberfläche
- Benachrichtigungen und Rate-Limiting

### Phase 5: Migration und Produktivsetzung

- Inhaltsmigration und redaktionelle Qualitätsprüfung
- Sicherheits-, Performance- und Barrierefreiheitstests
- Schulung der Redakteure
- Backup-/Restore-Test
- kontrollierter Go-live mit Redirects und Monitoring

## 17. Abnahmekriterien

- Alle öffentlichen Inhalte stammen aus der API; im Frontend existieren keine redaktionellen Schattenkopien.
- Kein Frontend greift direkt auf Backend-Interna oder die Datenbank zu.
- Ein Editor kann ohne Codeänderung Texte, Bilder, Downloads und strukturierte Fachinhalte pflegen.
- Ein Editor kann nicht veröffentlichen, solange ihm das entsprechende Recht fehlt.
- Ein Publisher kann Änderungen prüfen, veröffentlichen, zurückziehen und eine frühere Version wiederherstellen.
- Ein Moderator kann Gästebucheinträge freigeben oder ablehnen, ohne sonstige Inhalte bearbeiten zu dürfen.
- Ein Administrator kann Benutzer sperren und Rollen zuweisen; nur ein SuperAdmin kann das Berechtigungsmodell verändern.
- Unveröffentlichte Inhalte sind über die Public API nicht abrufbar.
- Öffnungszeiten, Preise und Veranstaltungstermine sind strukturiert und werden nicht als fest formatierter Seitentext gepflegt.
- Bilder können einen Alternativtext erhalten; ein leeres Feld kennzeichnet das Bild bewusst als dekorativ.
- Konflikte bei paralleler Bearbeitung überschreiben keine fremden Änderungen unbemerkt.
- Gästebucheinträge erscheinen erst nach Freigabe; private E-Mail-Adressen werden nie veröffentlicht.
- Kritische administrative Aktionen sind im Audit-Log nachvollziehbar.
- Die wesentlichen Besucheraufgaben sind mobil, ohne horizontales Scrollen und per Tastatur nutzbar.
- Relevante Bestands-URLs werden auf die neuen Ziele weitergeleitet.

## 18. Vor Implementierungsbeginn zu konkretisieren

Folgende Entscheidungen werden in kurzen Architecture Decision Records festgehalten, bevor die jeweils betroffene Umsetzung beginnt:

- konkrete Frontend-Technologie und Rendering-Strategie
- Authentifizierungsverfahren und optionale Mehrfaktor-Authentifizierung
- Medien-Speicher und Bildverarbeitung
- E-Mail-Versand und Zustellung von Kontaktbenachrichtigungen
- Umfang und technische Umsetzung der Inhaltsvorschau
- zulässige Analyse-/Tracking-Dienste
- Aufbewahrungsfristen und Datenschutzprozess
- Hosting-, Deployment- und Backup-Strategie

Diese offenen technischen Entscheidungen ändern nicht die verbindliche Vorgabe, dass beide Frontends ausschließlich über API-Controller mit dem Backend kommunizieren.

## 19. Fachliche Erweiterung: digitaler Mitgliedsantrag

Der digitale Mitgliedsantrag ist als erste gekapselte CMS-Erweiterung umgesetzt. Eine Seite bindet ihn über den Blocktyp `extension` mit dem Schlüssel `membership_application` ein. Das öffentliche Frontend rendert daraus ein Formular für Einzelpersonen oder Familien mit bis zu acht Personen, Kontaktdaten, SEPA-Daten und den erforderlichen Bestätigungen.

Die API speichert Anträge normalisiert. IBAN-Daten werden auf ausdrücklichen fachlichen Wunsch im Klartext gespeichert und in der zugriffsgeschützten Redaktionsoberfläche vollständig ausgegeben. Der Zugriff bleibt auf Benutzer mit dem freigeschalteten Modul `membership_applications` beschränkt. Administratoren sehen eingegangene Anträge und können sie entweder als Mitglied(er) anlegen (`POST /api/admin/v1/membership-applications/{id}/release`) oder ablehnen (`POST /api/admin/v1/membership-applications/{id}/reject`); beides ist je Antrag nur einmal und nur exklusiv möglich. Ein früher vorgesehener Übertragungsstatus an ein externes Fremdsystem (Pull-Schnittstelle mit Token-Authentifizierung) wurde mangels eines solchen Systems wieder entfernt.

Die digitale Bestätigung besteht aus dem ausgeschriebenen Namen der unterzeichnenden Person und verpflichtenden Zustimmungen zu Satzung/Beitragsordnung, Datenschutz und SEPA-Ermächtigung. Eine qualifizierte elektronische Signatur ist nicht Bestandteil dieser Ausbaustufe.

Die Texte des Formulars (Überschriften, Einleitung, Hinweise, Bestätigungen, Button, Text nach dem Absenden) pflegt die Redaktion unter „Seiten“ → „Erweiterungen“. Die Standardtexte und die Liste der Felder stehen im Code (`PageExtension::textFields()`). In der Tabelle `page_extension_texts` stehen nur Abweichungen, sodass ein im Code geänderter Standardtext überall gilt, wo nichts angepasst wurde. Der Unterreiter listet alle Seitenerweiterungen mit den Seiten, auf denen sie eingebunden sind. Ansehen dürfen ihn alle nicht seitenbezogen eingeschränkten Zugänge zum Modul Seiten. Ändern dürfen nur Administratoren und Publisher ohne Seiteneinschränkung (`PageAuthorizationService::canEditExtensionTexts`), weil die Texte ohne Freigabe sofort auf allen Seiten online sind. Feldbeschriftungen wie Vorname oder IBAN bleiben fest im Code.

Die vier Bestätigungstexte sind als Zustimmungstexte markiert. Aus ihrem Wortlaut ergibt sich die Fassung (`declarationVersion`, Kurz-Hash). Das Formular lädt die Texte samt Fassung über `GET /api/public/v1/page-extensions/membership_application/texts` und sendet die Fassung mit dem Antrag zurück. Weicht sie von der aktuellen ab, weil die Texte geändert wurden, während das Formular offen war, wird der Antrag mit der Bitte um Neuladen abgewiesen. Jeder Antrag speichert den Wortlaut der bestätigten Erklärungen (`accepted_declarations`; die freiwillige E-Mail-Einwilligung nur, wenn erteilt). Die Redaktion sieht ihn beim Antrag unter „Bestätigte Erklärungen anzeigen“. Ältere Anträge haben noch die feste Fassung `2026-01` ohne gespeicherten Wortlaut. Das Modul Mitgliederverwaltung liest die Texte über das Adapter-Interface `MembershipDeclarationProviderInterface`.

Offene Anträge werden mit den aktiven Mitgliedern abgeglichen (`ApplicationMemberMatcher`). Ein Treffer setzt immer das gleiche Geburtsdatum voraus und dazu den gleichen Vornamen, Nachnamen oder die gleiche E-Mail-Adresse. Bleiben mehrere Kandidaten, entscheidet der vollständige Name, sonst gilt die Person als nicht gefunden. Bei Treffern zeigt die Antragsliste den Hinweis „Bereits Mitglied“, sofern die Person Leserecht auf die Mitglieder hat. Ein Klick öffnet den Abgleich je Person und Feld (Identisch, Neu, Bleibt) sowie für die Bankverbindung des zahlenden Mitglieds. Neue Personen erscheinen dort als „wird der Familie hinzugefügt“. Das öffentliche Formular verrät nichts über bestehende Mitgliedschaften.

„Antrag in bestehende Mitgliedschaft migrieren“ (`POST /api/admin/v1/membership-applications/{id}/merge`, `MergeMembershipApplicationUseCase`) läuft so ab:
- Gefundene Mitglieder werden mit Anrede, Name, Anschrift, Telefon und E-Mail aus dem Antrag aktualisiert. Leere Angaben überschreiben nichts, die E-Mail-Einwilligung wird nur gesetzt, nie entzogen.
- Bei abweichenden Werten wählt die Redaktion im Abgleich je Feld „Antrag“ oder „Bisher“. Die Spalte „Ergebnis“ zeigt, was gespeichert wird; ohne Auswahl gilt der Antrag. Übertragen wird das als `keep` mit den beizubehaltenden Feldern je Person und für die Bank.
- Eine geänderte Bankverbindung geht an das zahlende Mitglied. Ändert sich die IBAN, wird dessen bisheriges SEPA-Mandat entfernt, ein neues entsteht über „Mandat erzeugen“.
- Nicht gefundene Personen kommen als Partner oder Kind in den Haushalt und zahlen über das zahlende Mitglied. Aus einer Einzelmitgliedschaft wird dabei eine Familie.
- Aktive Haushaltsmitglieder, die im Antrag fehlen, listet der Abgleich unter „Bisher in der Familie, im Antrag nicht enthalten“. Je Person wählt die Redaktion „Behalten“ (Standard) oder „Austritt eintragen“, übertragen als `leave` mit den Mitglieds-IDs. Der Austritt setzt das Austrittsdatum auf heute, der Datensatz bleibt erhalten. Gesperrt ist das für das Hauptmitglied, das zahlende Mitglied des Antrags und Mitglieder, die für andere zahlen.
- Familienrollen und Beiträge werden für den ganzen Haushalt neu berechnet.
- Der Antrag gilt als freigegeben mit `merged_into_member_number`. Die erste Person des Antrags erhält die Bestätigung „Antrag in bestehende Mitgliedschaft übernommen“ (`membership_application_merged`) mit dem aktiven Haushalt nach der Übernahme und dem Button zu „Meine Mitgliedschaft“. Der Versand läuft best effort, ein Fehler macht die Übernahme nicht rückgängig.
- Gehören gefundene Personen zu verschiedenen Haushalten, ist die Übernahme gesperrt.

„Als Mitglied anlegen“ bleibt möglich, warnt bei einem Treffer aber vor dem doppelten Anlegen.

„Meine Mitgliedschaft“ besteht aus zwei frei gestaltbaren CMS-Seiten mit je einer Erweiterung (Blocktyp `extension`); fehlt eine solche Seite, übernimmt eine feste Route:
- **Anmeldung** (`member_self_service`, sonst `/meine-mitgliedschaft`): Nach E-Mail-Adresse und Geburtsdatum (`POST /api/public/v1/member-access/tokens`) erhält der anfragende Browser einen Token, das Postfach einen sechsstelligen Code (Vorlage `member_access_code`, Code im Betreff). Der Code wird im selben Tab eingegeben; das Feld ist mit `autocomplete="one-time-code"` ausgezeichnet, sodass Apple-Geräte den Code aus der Mail vorschlagen, und schickt bei sechs Ziffern selbst ab. Token und Code gelten nur zusammen, 10 Minuten lang und nur einmal (`POST …/sessions`); nach fünf falschen Codes ist die Anfrage gesperrt (`member_access_token.failed_attempts`). Eine neue Anfrage entfernt alle noch nicht eingelösten derselben E-Mail-Adresse, und je Adresse lassen sich höchstens 10 Codes pro Stunde anfordern (`member_access_code_account`, zusätzlich zum Limit je IP). Die Antwort auf die Anfrage enthält auch dann einen Token, wenn die Angaben zu keiner Mitgliedschaft passen, und jeder Fehler lautet gleich, damit nichts über bestehende Mitgliedschaften verraten wird. Den Token einer laufenden Anfrage hält der Tab im `sessionStorage`, sodass nach dem Neuladen wieder die Codeeingabe erscheint.
- **Mitgliedsdaten** (`member_account`, sonst `/meine-mitgliedschaft/daten`): Nach der Anmeldung geht es hierher. Die Sitzung trägt ein httpOnly-Cookie (`member_access_session`, `SameSite=Strict`, nur für `/api/public/v1/member-access`, 60 Minuten, gespeichert nur als Hash in `member_access_token.session_hash`). Die Seite lädt die Daten über `GET …/session` und bietet Bearbeiten, Nachricht, Kündigung und „Abmelden“ (`DELETE …/session`). Ohne gültige Anmeldung leitet sie zur Anmeldeseite weiter; wer im selben Tab schon angemeldet ist, kommt von der Anmeldeseite direkt zu den Mitgliedsdaten.

Mails anderer Vorgänge (z. B. Antrag angenommen) verlinken auf die Anmeldeseite.

## 20. Fachliche Erweiterung: Veranstaltungshelfer

Ein Veranstaltungsblock kann optional die Helferanmeldung aktivieren. Die zugehörige Button-Beschriftung und Aktivitätszuordnung werden im Editor nur bei aktivierter Helferanmeldung angezeigt. Aktivierte Veranstaltungen erhalten eine stabile Kennung und zeigen im öffentlichen Frontend den konfigurierbaren Button „Ich möchte helfen!“. Dieser öffnet ein Dialogformular mit Vorname, Nachname, Geburtsdatum, optionaler Freitextnachricht und Datenschutzbestätigung. Eine E-Mail-Adresse wird im Formular nicht abgefragt; die API nimmt sie weiterhin optional an. Über „Ich bringe jemanden mit“ lassen sich bis zu acht weitere Personen mit Vorname, Nachname und Geburtsdatum angeben. Jede wird als eigene Helferanmeldung mit denselben gewählten Aktivitäten gespeichert, belegt je einen eigenen Platz, wird einzeln einem Mitglied zugeordnet und trägt den Hinweis „Mitgebracht von …“ als Nachricht. Unabhängig davon kann eine Veranstaltung mehrere weitere Aktionsbuttons erhalten, die wahlweise auf eine sichere URL oder eine interne CMS-Seite verweisen.

Die öffentliche API akzeptiert ausschließlich reinen Text. Jede Anmeldung wird mit der stabilen Veranstaltungskennung sowie einer Momentaufnahme aus Titel, Datum und Uhrzeit gespeichert. Dadurch bleibt die fachliche Zuordnung erhalten, wenn eine Veranstaltung später umbenannt, verschoben oder archiviert wird. In der Verwaltungsansicht werden Titel, Datum und Uhrzeit anhand der stabilen Kennung aus dem aktuellen CMS-Stand ergänzt, damit Terminänderungen unmittelbar sichtbar sind. Ist die Veranstaltung nicht mehr vorhanden, dient die gespeicherte Momentaufnahme als Rückfallanzeige.

Moderatoren und Administratoren sehen die Anmeldungen im Redaktionsbereich „Veranstaltungshelfer“, gruppiert nach Veranstaltung. Vor Ort wird eine angemeldete Person mit einem Klick als „Anwesend“ markiert; als Beginn gilt die aktuelle Uhrzeit, abgerundet auf volle 15 Minuten (10:14 → 10:00). Ein weiterer Klick trägt sie aus; als Ende gilt die aktuelle Uhrzeit, aufgerundet auf jede angebrochene Viertelstunde (13:05 → 13:15), mindestens jedoch 15 Minuten nach Beginn. Die Rundungsregel liegt gekapselt in `ParticipationTimeRounding`. Wer erneut als anwesend markiert wird, erhält einen weiteren Zeitraum, die bisherigen bleiben unverändert; fällt der neue Beginn noch in den letzten Zeitraum, wird dieser fortgesetzt. Je Veranstaltung stehen anwesende Personen oben, danach ausgetragene, danach nur angemeldete; die Status sind farblich unterschieden. Die Aktionen einer Veranstaltung („Neuen Teilnehmer hinzufügen“, „Mail an alle Teilnehmer“) liegen in einem Menü (☰) oben rechts. Ein Suchfeld je Veranstaltung filtert die Personen live nach Name oder Mitgliedsnummer; der Suchbegriff bleibt beim Ein- und Austragen erhalten. Ist eine Anmeldung einem Mitglied zugeordnet – automatisch beim Absenden oder nachträglich über „Verknüpfen“ –, wird der Name aus dem Mitgliedsdatensatz übernommen, unabhängig von Schreibweise oder Tippfehlern im Formular; das gilt auch für dabei zusammengeführte Anmeldungen. Ohne Zuordnung bleibt der eingegebene Name. Über „Neuen Helfer anmelden“ lässt sich jede Veranstaltung auswählen, auch ohne aktivierte öffentliche Helferanmeldung. Wird ein Mitglied in der Verwaltung über „Neuen Helfer anmelden“ bzw. „Neuen Teilnehmer hinzufügen“ hinzugefügt, ist es sofort als anwesend markiert (gleiche Rundungsregel). Im Dialog „Neuen Helfer anmelden“ ist die nächste heutige oder kommende Veranstaltung vorausgewählt. Alternativ wird „Nicht teilgenommen“ ohne Teilnahmezeit erfasst. Über einen Klick auf die Zeiten lassen sich alle Zeiträume händisch ergänzen, bearbeiten oder entfernen (ohne Rundung); ein Zeitraum ohne Bis-Uhrzeit bedeutet „noch anwesend“. Zeiträume dürfen sich nicht überschneiden. Aus allen Zeiträumen wird die Gesamtzeit minutengenau berechnet. Für die öffentliche Übermittlung gilt im Produktivbetrieb ein Rate-Limit; in der DDEV- und Testumgebung ist es deaktiviert. Ab 24 Stunden nach Beginn der Veranstaltung nimmt die öffentliche Anmeldung nichts mehr an (Button deaktiviert, API antwortet mit 422); Nachträge in der Verwaltung bleiben möglich. Jede eingegangene Anmeldung wird – samt mitgebrachter Personen in einer Mail – an die Empfänger gemeldet, die unter „Einstellungen“ → „E-Mail-Einstellungen“ → „Benachrichtigungen“ für „Neue Helferanmeldung eingegangen“ hinterlegt sind (Mailvorlage „Benachrichtigung: neue Helferanmeldung“).

Die Arbeitsliste priorisiert Veranstaltungen nach ihrem Datum: heutige Termine stehen an erster Stelle, anschließend folgen zukünftige Termine chronologisch. Bereits vergangene Veranstaltungen des laufenden Jahres befinden sich in einem geschlossenen Bereich „Abgeschlossene Veranstaltungen“. Ältere Veranstaltungen bleiben nach Jahren absteigend gruppiert in separaten Archiv-Accordions erreichbar.

### Wiederverwendbare Aktivitäten

Im Redaktionsbereich „Aktivitäten“ werden Tätigkeiten wie „Aufbau“, „Abbau“, „Bierwagen“ oder „Wasserbecken entmoosen“ zentral angelegt, beschrieben und bei Bedarf deaktiviert. Dieselbe Aktivität kann mehreren Veranstaltungen zugeordnet werden. Die benötigte Helferzahl gehört zur jeweiligen Zuordnung und kann deshalb je Veranstaltung unterschiedlich sein.

Das gilt sowohl für reguläre Veranstaltungen als auch für Arbeitseinsätze auf „Gemeinsam anpacken“: Beide werden als Veranstaltungsblock gepflegt und erhalten die passenden Aktivitäten. Je Zuordnung wird festgelegt, ob die Tätigkeit im öffentlichen Helferformular als Checkbox auswählbar ist. Standardmäßig ist sie es nicht: Sie wird dann nur mit Beschreibung, Zeiten, Treffort und Bemerkung aufgelistet – ohne Checkbox und ohne Helferzahl (z. B. „Außenanlagen: Rasenflächen harken, Bänke streichen“). Auswählbare Tätigkeiten erscheinen als Checkbox mit Soll- und Anmeldezahl; nur für sie wird eine benötigte Helferzahl gepflegt. Welche Aktivität beim Zuordnen bereits als auswählbar vorbelegt ist, steuert die Option „Standardmäßig als Checkbox auswählbar“ im Aktivitätenkatalog (z. B. „Flexible Unterstützung“). Gibt es auswählbare Aktivitäten, muss mindestens eine davon ausgewählt werden. Die Auswahl wird an der Helferanmeldung als historischer Snapshot gespeichert und in „Veranstaltungshelfer“ bei der jeweiligen Person angezeigt.

## 21. Modulbezogenes Rechtemanagement

Jeder CMS-Benutzer erhält mindestens ein fachliches Modul mit einer darin geltenden Rolle. Dadurch lassen sich beispielsweise `pages: editor` und `activities: viewer` unabhängig kombinieren.

Verfügbare Module sind Seiten, Aktivitäten, Gästebuch, Kontaktanfragen, Veranstaltungshelfer, Mitgliedsanträge und Benutzerverwaltung. Nicht freigeschaltete Module werden in der Redaktionsnavigation nicht angezeigt und ihre Admin-API-Endpunkte antworten mit HTTP 403. Das Seitenmodul darf Aktivitäten lesend laden, damit bestehende Aktivitätszuordnungen in Veranstaltungsblöcken dargestellt werden können; das Anlegen und Bearbeiten von Aktivitäten benötigt weiterhin das Modul Aktivitäten.

Admin und SuperAdmin erhalten innerhalb ihrer freigeschalteten Module alle fachlichen Rechte. Auch diese globalen Rollen erhalten keinen Zugriff auf nicht zugewiesene Module. Admins dürfen keine SuperAdmins bearbeiten oder sperren; nur SuperAdmins dürfen die globale Rolle SuperAdmin vergeben. Die vollständige Matrix und die serverseitigen Schutzregeln stehen in [benutzer-konzept.md](./benutzer-konzept.md).

Benutzer ohne globale Administratorrolle können im Modul Seiten zusätzlich auf ausdrücklich ausgewählte Seiten eingeschränkt werden. Pro Seite wird ein Bearbeitungs- oder Veröffentlichungsrecht vergeben. Eingeschränkte Benutzer sehen in der Seitenverwaltung ausschließlich diese Seiten; direkte API-Aufrufe für andere Seiten werden ebenfalls abgewiesen. Admin und SuperAdmin sehen innerhalb ihres freigeschalteten Seitenmoduls unabhängig von solchen Einträgen immer alle Seiten.

## 22. Fachliche Erweiterung: Vermietung – Sauna

Das Modul „Vermietung“ (`Rental`) bündelt vermietbare Angebote des Waldbads; erstes Untermodul ist die Sauna (`Rental/Sauna`, CMS-Modul `rental_sauna`). In der Redaktion liegt unter „Vermietung“ je Untermodul eine eigene Reiterebene, für die Sauna mit „Anmeldungen“, „Dienstplan“, „Saison“ und „Kosten“.

Eine Sauna-Saison besitzt einen Beginn, ein optionales Ende, die Dauer einer Buchungseinheit (15–720 Minuten) und einen Wochenplan mit beliebig vielen, sich nicht überschneidenden Zeitfenstern je Wochentag (Mo–So). Jedes Zeitfenster wird im Kalender in Buchungseinheiten der Saison zerlegt; angebrochene Restzeiten ergeben keine Einheit.

Es ist immer nur eine Saison aktiv. Wird eine neue Saison angelegt, werden alle noch offenen Saisons automatisch zum Beginn der neuen Saison abgeschlossen, frühestens zum heutigen Tag; ihr geplantes Enddatum bleibt dabei unverändert. Im Bearbeitungsdialog kann eine Saison zusätzlich über „Saison abschließen“ ab heute abgeschlossen werden. Ab dem Abschlusstag ist sie nicht mehr buchbar; bestehende Anmeldungen bleiben erhalten.

Unter „Kosten“ legt die Redaktion den Preis und die Dauer je Buchung fest (Ausgangswert: 20 € für 2 Stunden), die zulässige Gruppengröße (Ausgangswert: 2 bis 6 Personen) sowie den Vorlauf in Tagen (Ausgangswert: 2 Tage, wählbar 0–60). Jede Buchung dauert genau die festgelegte Dauer; kürzere oder längere Anfragen werden abgelehnt, auch bei individuellen Anfragen. Der Vorlauf schließt kurzfristige Anfragen aus: Angefragt werden kann frühestens für den Tag „heute + Vorlauf“ (bei 2 Tagen am 19. also ab dem 21.). Freie Einheiten innerhalb des Vorlaufs erscheinen im Kalender als „zu kurzfristig“ (`too_soon`), belegte bleiben als belegt erkennbar. Der Preis gilt für die ganze Gruppe. Eine Einzelnutzung ist ausgeschlossen, die Mindestgröße beträgt daher immer mindestens zwei Personen. Jede Anfrage enthält die Personenzahl der Gruppe und speichert den berechneten Preis als Momentaufnahme; spätere Änderungen der Kosten gelten nur für neue Anfragen.

Öffentliche Seiten binden die Sauna über den Blocktyp `extension` mit dem Schlüssel `sauna` ein. Die Erweiterung zeigt einen Monatskalender (`GET /api/public/v1/sauna/calendar`) mit den Zuständen frei, belegt und vorbei; Angaben zu Personen werden dort nicht ausgeliefert. Ein Klick auf eine freie Einheit öffnet ein Anfrageformular, das nur Namen und die Datenschutzbestätigung abfragt — kein Geburtsdatum, keine E-Mail-Adresse und keine Nachricht (die API nimmt diese Angaben weiterhin optional an). Die anfragende Person und die übrigen Personen der Gruppe werden mit Vor- und Nachnamen angegeben: Bis zur Mindestgröße der Konditionen stehen ihre Felder fest im Formular, weitere kommen über „Ich bringe jemanden mit“ bis zur Höchstgröße hinzu und lassen sich wieder entfernen; die Personenzahl ergibt sich daraus; das Ende ergibt sich aus der festen Buchungsdauer und muss durch lückenlos anschließende freie Einheiten desselben Zeitfensters erreichbar sein (`POST /api/public/v1/sauna/bookings`, im Produktivbetrieb rate-limitiert). Die Seiteninitialisierung legt dafür die Hauptseite „Vermietung“ mit der Unterseite „Sauna“ an.

Über „Wöchentlich wiederholen“ wird derselbe Termin jede Woche am selben Wochentag zur selben Zeit bis einschließlich eines gewählten Tages angefragt (`repeatWeeklyUntil`, frühestens eine Woche nach dem ersten Termin, höchstens 52 Wochen und nicht über das Saisonende hinaus). Jeder Termin wird eine eigene Anfrage mit derselben Anfrage-Kennung (`requestId`), die der Verein einzeln oder über „Alle annehmen“ bestätigt; die Benachrichtigung nennt alle Termine in einer Mail. Der erste Termin muss frei sein, sonst wird die ganze Serie abgelehnt. Spätere Termine, die belegt, geschlossen oder außerhalb der Saison sind, werden übersprungen und in der Antwort (`skippedDates`) sowie in der Erfolgsmeldung genannt. Schon nach Wahl des Enddatums listet das Formular jeden Termin der Serie mit seinem Stand laut Kalender (frei bzw. belegt, geschlossen, keine Saunazeit – wird übersprungen) und zählt nur die freien.

Individuelle Anfragen mit frei wählbarem Tag und freier Von-bis-Zeit werden im öffentlichen Kalender nicht mehr angeboten; die API (`individual: true`) und die Verwaltung bestehender Anfragen bleiben erhalten. Solche Anfragen sind an keine Saison und kein Zeitraster gebunden; sie dürfen nur nicht in der Vergangenheit liegen und keine offene oder angenommene Anfrage überschneiden. Preis, Gruppengröße, Mitgliederzuordnung und Statusablauf gelten unverändert; in der Verwaltung sind sie als „Individuelle Anfrage“ gekennzeichnet.

Neue Anfragen erhalten den Status „Offen“ und belegen den Zeitraum bereits, damit er nicht doppelt angefragt wird. In der Verwaltung werden sie angenommen oder abgelehnt; abgelehnte Anfragen geben den Zeitraum im Kalender wieder frei. Eine Anfrage kann nur angenommen werden, wenn keine andere angenommene Anfrage denselben Zeitraum belegt.

Beim Absenden wird die Person wie bei der Helferanmeldung automatisch einem Mitglied zugeordnet; ohne Geburtsdatum nur, wenn der Name allein eindeutig ist. Bestätigungen zu Annahme und Storno gehen an die angegebene E-Mail-Adresse, sonst an die des zugeordneten Mitglieds; ohne beides wird keine Bestätigung versendet. Das Matching liegt in der Mitgliederverwaltung (`MemberIdentityMatcher`) und steht anderen Modulen über die BusinessQuery `FindMatchingMemberQuery` zur Verfügung. Die Vermietung nutzt sie ausschließlich über ihr eigenes Adapter-Interface `SaunaGuestMatcherInterface` und speichert Mitglieds-ID und Mitgliedsnummer zum Zeitpunkt der Anfrage.

Der „Dienstplan“ legt fest, wer wann Dienst hat. Ein Dienst gilt einem Zeitpunkt, nicht einem Zeitraum: Einlass zu Beginn einer Buchung (Gäste hereinlassen, abkassieren), Übergang, wenn eine Buchung endet und direkt die nächste beginnt, und Abschließen, wenn eine Buchung ohne direkte Folgebuchung endet. Als Zeitpunkte erscheinen alle Grenzen der Buchungseinheiten laut Saison (bei 2-Stunden-Einheiten von 15 bis 23 Uhr also 15:00, 17:00, …, 23:00) sowie davon abweichende Beginne und Enden von Buchungen. Beginnt oder endet zu einem Zeitpunkt eine angenommene Buchung, muss zwingend jemand Dienst haben: Der Zeitpunkt ist rot hervorgehoben, solange niemand eingetragen ist, danach grün. Betrifft er nur offene Anfragen, erscheint er gelb als „angefragt“. Liegt ein Zeitpunkt mitten in einer Buchung (z. B. 17:00 bei 15–19 Uhr), findet kein Wechsel statt („läuft“). Nicht gebuchte Zeiten bleiben neutral. Ein Filter zeigt nur gebuchte Zeiten.

Für Sauna-Gäste, die allein hereinkommen und wieder gehen, lässt sich „kein Dienst nötig“ vermerken — je Dienstzeitpunkt oder für den ganzen Tag (Tabelle `sauna_duty_waiver`, Uhrzeit leer = ganzer Tag). Solche Zeitpunkte erscheinen blaugrau statt rot, zählen nicht als unbesetzt (weder in der Monatszusammenfassung noch in der Übersicht) und lassen sich jederzeit zurücknehmen. Der Vermerk für den ganzen Tag ersetzt die Einzelvermerke dieses Tages. Bereits eingetragene Dienste bleiben bestehen; wer trotzdem kommt, steht weiter im Plan.

Beim Annehmen einer Anmeldung (auch „Alle annehmen“) fragt die Verwaltung, ob ein Sauna-Dienst benötigt wird; vorausgewählt ist „Ja“. Bei „Nein“ wird die Buchung als „ohne Sauna-Dienst“ gespeichert (`sauna_booking.duty_required`), was sich an angenommenen, noch anstehenden Terminen jederzeit umschalten lässt. Im Dienstplan gilt ein Zeitpunkt als „kein Dienst nötig“, wenn keine der dort beginnenden oder endenden Buchungen Dienst braucht — ein Übergang zu einer Gruppe mit Dienst bleibt also nötig.

Die Benachrichtigung über eine neue Anmeldung enthält drei Buttons: „Sauna-Anfrage annehmen“, „Ablehnen“ und „Alle Anfragen ansehen“. Annehmen und Ablehnen führen ohne Anmeldung auf `/sauna-anfrage?token=…` (Ablehnen mit `&aktion=ablehnen`) — eine Seite mit den Terminen der Anfrage, beim Annehmen zusätzlich mit der Frage nach dem Sauna-Dienst. Erst der Klick auf den Button nimmt alle noch offenen Termine an (wie „Alle annehmen“, inklusive Bestätigung an die anfragende Person) bzw. lehnt sie ab (ohne Mail an die Person); das bloße Öffnen, etwa durch eine Link-Vorschau des E-Mail-Programms, ändert nichts. Beide Links teilen einen Token: 14 Tage gültig, insgesamt nur einmal verwendbar; gespeichert wird nur dessen Hash (`sauna_booking_approval_token`). Die Seite zeigt nur Name, Termine, Personenzahl, Preis und Nachricht, keine Kontaktdaten. „Alle Anfragen ansehen“ öffnet die Anmeldungen in der Redaktion (mit Anmeldung); einzelne Termine werden dort bearbeitet.

In allen Mailvorlagen wird eine eigene Zeile `[[Beschriftung|{{link}}]]` in der HTML-Mail als Button dargestellt (der erste einer Reihe gefüllt, weitere umrandet), im Text-Teil als „Beschriftung: URL“. `**Text**` erscheint fett (im Text-Teil ohne Sternchen). Buttons und Fettdruck entstehen nur aus dem Vorlagentext, nicht aus eingesetzten Werten wie der Nachricht eines Gastes; Buttons nur mit http(s)-Adresse. Die Codes für die Anmeldung in der Redaktion und für „Meine Mitgliedschaft“ stehen im Betreff und fett in einer eigenen Zeile.

Eingetragen wird ausschließlich über die Mitgliedersuche; Vorstandsmitglieder (Funktion Vorstand oder Kassenwart) stehen dabei vorn. Mehrere Personen je Einlass sind möglich, dieselbe Person nur einmal. Name und Mitgliedsnummer werden als Momentaufnahme gespeichert. Die Suche nutzt die BusinessQuery `SearchActiveMembersQuery` der Mitgliederverwaltung über das Adapter-Interface `SaunaDutyMemberDirectoryInterface`; ausgetretene Mitglieder werden nicht angeboten. Eintragen und Austragen erfordert Bearbeitungsrechte für `rental_sauna`.

## 23. Fachliche Erweiterung: Fotos

Das Modul „Fotos“ (`Media/PhotoAlbum`, CMS-Modul `photos`) verwaltet das Fotoarchiv der Website. Ein Eintrag besteht aus einem Titel, der im Frontend unverändert angezeigt wird (z. B. „Flohmarkt am 26.04.2026“), einem Datum für Jahreszuordnung und Sortierung, der Sichtbarkeit sowie bis zu zehn Aktionsbuttons wie bei Veranstaltungen – etwa „Öffnen“ für das Fotoalbum und „Ergebnisse“ für eine Ergebnisliste, jeweils mit URL oder CMS-Seite als Ziel. Einträge ohne Aktionsbutton erscheinen als reiner Hinweis.

Öffentliche Seiten binden das Archiv über den Blocktyp `extension` mit dem Schlüssel `photo_albums` ein (`GET /api/public/v1/photo-albums`). Die Einträge werden nach Jahren gruppiert und absteigend sortiert; die zwei neuesten Jahre sind aufgeklappt.

Die Einträge der Bestandsseite „Fotos u.a.“ (2003–2026) liegen in `docs/content-migration/photo-albums.json` und werden mit `bin/console app:photo-albums:import` übernommen. Der Import ist wiederholbar; Einträge mit gleichem Titel und Datum werden übersprungen. Google-Kurzlinks (`goo.gl`) wurden dabei auf ihre dauerhaften Ziel-URLs aufgelöst. Ergebnislisten und Audio-/Videodateien, die noch auf der Bestandsdomain liegen, müssen vor dem Domainwechsel in die Medienbibliothek übernommen werden.

## 24. Fachliche Erweiterung: Mediathek

Die „Mediathek“ (`Media/Library`, CMS-Modul `media_library`) verwaltet alle Dateien unter `/uploads` in einer frei anlegbaren Ordnerstruktur, z. B. `/uploads/media` für Bilder und `/uploads/dokumente` für PDFs. Links steht der Ordnerbaum, rechts die Dateien des gewählten Ordners; „Unterordner einbeziehen“ zeigt zusätzlich alle Dateien darunter. Per Rechtsklick auf einen Ordner werden Unterordner angelegt oder leere Ordner gelöscht. Ordnernamen sind Teil der Adresse und bestehen aus Kleinbuchstaben, Ziffern und Bindestrichen (höchstens fünf Ebenen). Der Ordner `media` nimmt die Uploads aus dem Seiteneditor auf und bleibt immer bestehen. Hochladen, Ersetzen, Umbenennen, Verschieben und Löschen erfordern Bearbeitungsrechte für `media_library`; die Aktionen einer Datei liegen im Menü oben rechts auf der Vorschau.

Erlaubt sind Bilder (JPEG, PNG, WebP, GIF, BMP, AVIF), PDF, MP3, MP4 sowie Word-, Excel-, PowerPoint- und OpenDocument-Dateien bis 10 MB; der Typ wird serverseitig am Inhalt erkannt. Beim Hochladen und Ersetzen bieten Mediathek und Bildauswahl die Checkbox „Bilder in WebP umwandeln“ an; sie ist bei jedem Öffnen eingeschaltet, und ohne Angabe (`convertToWebp`) wandelt auch die API um. Eingeschaltet werden Bilder als WebP gespeichert (Endung `.webp`), auf höchstens 2400 Pixel an der längeren Kante verkleinert, gemäß EXIF-Ausrichtung gedreht und behalten ihr eingebettetes Farbprofil (z. B. Display P3 von Handyfotos). Fotos werden verlustbehaftet (Qualität 82) gespeichert, Grafiken aus PNG, GIF und BMP verlustfrei, solange das höchstens anderthalbmal so groß ist. Bereits als WebP hochgeladene Bilder werden nur neu kodiert, wenn sie mindestens 100 KB groß oder zu groß sind und dadurch kleiner werden. Animierte GIFs bleiben unverändert, ebenso Bilder, wenn GD fehlt oder der Arbeitsspeicher nicht reicht. Ausgeschaltet bleibt die Datei unverändert. HEIC und TIFF werden nicht angenommen, weil der Webspace sie nicht umwandeln kann. Für Bilder werden Originalname und Bildquelle wie bisher in `media_image` gespeichert, alle übrigen Dateien beschreibt das Dateisystem. Die Bildauswahl im Seiteneditor (Seitenblöcke, Collections, Veranstaltungen, Vorlagen, Logo) öffnet wie die Mediathek ein Overlay mit Ordnerbaum links und den Bildern des gewählten Ordners rechts; das Overlay hat stets die maximale Höhe, Baum und Bildraster scrollen innen. Dort werden Bilder ausgewählt und hochgeladen: Mit Mediathek-Bearbeitungsrechten landet der Upload im gewählten Ordner (Unterordner lassen sich im Overlay anlegen), ohne diese Rechte immer im Ordner `media`. Die Dateiauswahl für Linkziele (Handlungsaufruf) bleibt eine schlichte Dateiliste über allen Ordnern und steht allen offen, die Seiten bearbeiten dürfen.

Als Verwendung gelten Bildblöcke, Bild-und-Text-Blöcke, Seitenteaser und Collection-Einträge in Seiten (Entwurf und veröffentlichte Fassung getrennt ausgewiesen) sowie das Bild von Veranstaltungen, Arbeitseinsätzen und Veranstaltungsvorlagen. Die Mediathek fragt diese Module ausschließlich über ihr Adapter-Interface `MediaUsageSourceInterface` ab (`ChainMediaUsageSource` bündelt die Adapter für Seiten, Veranstaltungen und Vorlagen). Links in Rich-Text-Inhalten und Buttons werden nicht erkannt.

Beim Löschen werden zuerst alle Verweise entfernt und danach die Datei gelöscht. Reine Bildblöcke entfallen, Bild-und-Text-Blöcke werden zu Textblöcken, bei allen übrigen Verwendungen werden Bild, Alternativtext und Bildquelle geleert. Der Veröffentlichungsstatus einer Seite bleibt dabei unverändert.

Beim Verschieben (Menü oder Drag & Drop auf einen Ordner) behält die Datei ihren Namen, sofern er im Zielordner frei ist; alle Verweise in Seiten, Veranstaltungen und Vorlagen werden auf die neue Adresse umgestellt. Scheitert das Umstellen, werden bereits geänderte Verweise zurückgesetzt und die Datei zurückverschoben.

Ein Handlungsaufruf kann statt auf eine eingegebene Adresse auf eine Datei der Mediathek zeigen (z. B. eine PDF); die Dateiauswahl im Seiteneditor steht allen offen, die Seiten bearbeiten dürfen, auch ohne Mediathek-Modul. Solche Links und Bild-Linkziele mit einer `/uploads/`-Adresse zählen als Verwendung und werden beim Ersetzen, Umbenennen und Verschieben mit umgestellt; wird die Datei gelöscht, wird aus dem Handlungsaufruf ein Fließtextblock mit seinem Text, ein Bild verliert nur sein Linkziel.

Beim Umbenennen bleibt die Datei im Ordner und behält ihre Endung; der neue Name wird wie beim Hochladen in Kleinbuchstaben, Ziffern und Bindestriche umgewandelt (Umlaute als ae/oe/ue, ß als ss) und ist danach auch der angezeigte Dateiname. Ist der Name im Ordner bereits vergeben, wird das Umbenennen abgelehnt. Alle Verweise werden wie beim Verschieben auf die neue Adresse umgestellt; scheitert das, werden sie zurückgesetzt und der alte Name wiederhergestellt.

Beim Ersetzen behält ein Bild seinen Dateinamen. Bleibt die Endung gleich (z. B. WebP durch WebP), wird es unter derselben Adresse überschrieben; ändert sie sich (z. B. `.jpeg` → `.webp`), werden alle Verweise auf die neue Adresse umgestellt und danach wird das alte Bild gelöscht. Bilder unter `/uploads` dürfen Browser 15 Minuten zwischenspeichern, danach fragen sie per ETag nach (`max-age=900, must-revalidate`); ein ersetztes Bild ist also spätestens nach 15 Minuten bei allen Besuchern aktuell. Die Vorschauen in der Verwaltung hängen die Änderungszeit an und zeigen es sofort. Ein Bild kann nur durch ein Bild ersetzt werden. Andere Dateien werden unter derselben Adresse überschrieben, damit Links aus Texten gültig bleiben; dafür muss der Dateityp gleich bleiben.

Prod verlinkt `public/uploads` des Releases auf `public_html/uploads`, Stage bindet `shared/uploads` ein, damit alle Ordner Deployments überdauern (siehe `deployment.md`).

## 25. Fachliche Erweiterung: Übersicht (Startseite der Redaktion)

Nach der Anmeldung öffnet sich unter `/admin/uebersicht` die „Übersicht“ (`Overview`). Sie zeigt je offener Aufgabe eine Kennzahl und verlinkt direkt in den zuständigen Bereich. Die Kennzahlen sind nach den Bereichen der Redaktionsnavigation gruppiert, grundsätzlich in der Reihenfolge Seiten, Veranstaltung, Mitgliederverwaltung, Kontakt und Feedback, Vermietung. Gruppen mit offenen Aufgaben rücken nach oben; hat die Mitgliederverwaltung offene Aufgaben, steht sie immer ganz oben. Innerhalb einer Gruppe stehen Aufgaben mit offenen Einträgen vorn. Zu jeder Kennzahl steht das Alter des ältesten Eintrags, bei Terminen wie Saunadiensten der nächste fällige Zeitpunkt. Berücksichtigt werden nur Module, die für die angemeldete Person freigeschaltet sind; für alle anderen wird nichts abgefragt.

| Aufgabe | Modul | Gilt als offen |
| --- | --- | --- |
| Mitgliedsanträge | `membership_applications` | weder als Mitglied angelegt noch abgelehnt |
| Nachrichten von Mitgliedern | `member_messages` | nicht erledigt |
| Kontaktanfragen | `contact_requests` | nicht erledigt |
| Gästebucheinträge | `guestbook` | noch nicht moderiert |
| Sauna-Anmeldungen | `rental_sauna` | weder angenommen, abgelehnt noch storniert |
| Offene Saunadienste | `rental_sauna` | Dienstzeitpunkt der nächsten vier Wochen, an dem eine angenommene Buchung beginnt oder endet und noch niemand Dienst hat (im Dienstplan rot); ohne Zeitpunkte mit „kein Dienst nötig“ |
| Helferanmeldungen | `event_helpers` | neu eingegangen |
| Seiten zur Prüfung | `pages` | zur Prüfung eingereicht |
| Unveröffentlichte Änderungen | `pages` | veröffentlichte Seite mit seitdem geändertem Entwurf |

Jedes Fachmodul liefert seine offenen Einträge über einen Adapter (`OverviewTaskSourceInterface`, Implementierungen unter `src/Data/Overview/Adapter`); neue Aufgaben entstehen durch einen weiteren Fall in `OverviewTaskType` und einen Adapter. Die Kennzahlen enthalten keine personenbezogenen Daten; die Mitgliederverwaltung bleibt beim Öffnen weiterhin PIN-geschützt.
