# Deployment von Waldbad Home

## Zielbild

Die Stage-Anwendung läuft auf der Proxmox-VM `web-apps-stage` als eigener Docker-Compose-Stack `waldbad-home`.

- interne Adresse im lokalen Netz: `http://web-apps-stage.fritz.box:8083`
- private HTTPS-Adresse über Tailscale: `https://waldbad-home-stage.tail183645.ts.net`
- Anwendung: Apache mit PHP 8.4 und Symfony
- Datenbank: MariaDB 11.4
- asynchrone Verarbeitung: separater Symfony-Messenger-Worker
- Releases: `/srv/webapps/waldbad-home/releases/<zeitstempel>-<commit>-<kennung>`
- aktives Release: Symlink `/srv/webapps/waldbad-home/current`
- persistentes Datenbank-Volume und releaseunabhängige Medien unter `/srv/webapps/waldbad-home/shared/media`
- Secrets: ausschließlich auf der VM unter `/srv/webapps/waldbad-home/secrets`
- Mailversand: alle Mails (auch Anmelde-/Zugangslinks) über T-Online-SMTP; der DSN liegt im Secret
  `mailer_dsn`, z. B. `smtp://<benutzer-url-kodiert>:<passwort-url-kodiert>@securesmtp.t-online.de:587`.
  Brevo wird auf Stage nicht verwendet.

Die Entwicklungsdateien `compose.yaml` und `compose.override.yaml` bleiben davon unabhängig. Lokal (DDEV)
setzt `.ddev/config.yaml` `MAILER_DSN` fest auf Mailpit; es werden keine echten Mails versendet
(Postfach: `ddev mailpit`).

## Privater externer Zugriff

Tailscale läuft direkt auf der Stage-VM. `Tailscale Serve` stellt ausschließlich
innerhalb des Tailnets die HTTPS-Adresse
`https://waldbad-home-stage.tail183645.ts.net` bereit und leitet Anfragen intern
an `http://127.0.0.1:8083` weiter. An der FritzBox ist dafür keine Portfreigabe
eingerichtet. Docker veröffentlicht Port 8083 nur auf `127.0.0.1` und der
LAN-Adresse `192.168.178.119`; über die Tailscale-IP ist der unverschlüsselte
Port nicht direkt erreichbar.

Status prüfen:

```bash
tailscale status
tailscale serve status
```

Die Freigabe lässt sich bei Bedarf deaktivieren:

```bash
tailscale serve --https=443 off
```

### Browserzugang ohne Tailscale-Installation

Für ausgewählte Stage-Benutzer läuft ein vorgeschaltetes Nginx-Gateway mit
individueller HTTP-Basic-Authentifizierung. Das Gateway ist ausschließlich auf
`127.0.0.1:8084` gebunden und wird über Tailscale Funnel veröffentlicht. Das
Backend auf Port 8083 wird nicht direkt öffentlich freigegeben.

Benutzer verwalten:

```bash
./deploy/stage-access-user.sh add <benutzername>
./deploy/stage-access-user.sh list
./deploy/stage-access-user.sh remove <benutzername>
```

Passwörter werden ausschließlich als bcrypt-Hash auf dem Server unter
`/srv/webapps/waldbad-home/secrets/stage_htpasswd` gespeichert. Jeder Benutzer
erhält einen eigenen Zugang und kann unabhängig widerrufen werden.

## Neues Release auf Stage deployen

Jedes Deployment wird aus einem sauberen Git-Checkout gestartet. Nicht eingecheckte
Änderungen werden nicht deployt. Für ein manuelles Deployment auf der Stage-VM:

```bash
cd /pfad/zum/waldbad-home-checkout
git switch main
git pull --ff-only
./deploy/stage-deploy.sh
```

Das Skript führt den Release-Wechsel vollständig aus:

1. Es exportiert den aktuellen Git-Commit in ein neues Verzeichnis unter
   `/srv/webapps/waldbad-home/releases`.
2. Es erzeugt beim ersten Lauf die benötigten Laufzeit-Secrets, baut das Image,
   startet beziehungsweise aktualisiert den Stack und führt Datenbankmigrationen aus.
3. Es prüft die öffentliche API und synchronisiert die Medienmetadaten.
4. Erst nach erfolgreichem Abschluss setzt es den Symlink
   `/srv/webapps/waldbad-home/current` atomar auf das neue Release.
5. Es entfernt ältere Release-Verzeichnisse, sodass einschließlich des aktiven
   Releases nur die drei neuesten Releases erhalten bleiben. Datenbank, Medien und
   Secrets liegen außerhalb der Releases und werden dabei nicht gelöscht.

Schlägt ein Schritt fehl, wird `current` nicht auf das neue Release umgeschaltet und
das Skript endet mit einem Fehlercode.

Die redaktionellen Startseiten werden bei normalen Deployments bewusst nicht erneut
angelegt. Nur bei der erstmaligen Einrichtung einer vollständig leeren Instanz wird
die Initialisierung ausdrücklich aktiviert:

```bash
WALDBAD_INITIALIZE_SITE=1 ./deploy/stage-deploy.sh
```

Spätere Deployments laufen ohne diese Variable. Dadurch werden im CMS verschobene
oder bewusst gelöschte Standardseiten nicht erneut als Hauptseiten angelegt.

Hochgeladene Dateien liegen nicht in einem Release. Stage bindet den gemeinsamen
Ordner `/srv/webapps/waldbad-home/shared/uploads` in den öffentlichen Anwendungspfad
`public/uploads` ein, damit alle in der Mediathek angelegten Ordner erhalten bleiben;
der Seiteneditor lädt weiterhin nach `uploads/media`. Ein vorhandenes
`shared/media` aus der Zeit vor den Mediathek-Ordnern verschiebt das Skript einmalig
nach `shared/uploads/media`. DDEV verwendet direkt `public/uploads` im lokalen
Projekt. Für eine weitere Produktionsinstanz kann der Hostpfad beim Deployment
explizit gesetzt werden:

```bash
WALDBAD_SHARED_UPLOADS_DIRECTORY=/srv/webapps/waldbad-home-prod/shared/uploads ./deploy/stage-deploy.sh
```

Status und Logs:

```bash
docker compose -f /srv/webapps/waldbad-home/current/deploy/compose.stage.yaml ps
docker compose -f /srv/webapps/waldbad-home/current/deploy/compose.stage.yaml logs -f --tail=100 app worker database
```

Symfony-Konsolenbefehle werden als kurzlebiger Container gestartet, damit die Docker Secrets korrekt geladen werden:

```bash
docker compose -f /srv/webapps/waldbad-home/current/deploy/compose.stage.yaml run --rm --no-deps -e RUN_MIGRATIONS=0 app php bin/console <befehl>
```

## GitHub Actions

Die VM liegt in einem privaten Netz und kann von einem GitHub-hosted Runner nicht direkt erreicht werden. Deshalb verwendet `.github/workflows/deploy-stage.yaml` einen Self-hosted Runner auf der Stage-VM mit den Labels:

```text
self-hosted, linux, x64, waldbad-stage
```

Der Workflow läuft ausschließlich bei Pushes auf `main` oder nach manueller Auslösung. Pull-Request-Code wird aus Sicherheitsgründen nie auf diesem Runner ausgeführt.

Runner in GitHub anlegen:

1. Repository `KarZt3n/waldbad-home` öffnen.
2. `Settings` → `Actions` → `Runners` → `New self-hosted runner` auswählen.
3. Linux und x64 wählen.
4. Die von GitHub angezeigten Download- und Konfigurationsbefehle als Benutzer `deploy` auf `web-apps-stage` ausführen.
5. Beim Konfigurieren zusätzlich das Label `waldbad-stage` vergeben.
6. Den Runner anschließend mit dem von GitHub ausgegebenen Service-Befehl als Systemdienst installieren und starten.

Der kurzlebige Registrierungstoken darf nicht in das Repository, in ein Skript oder in diese Dokumentation übernommen werden.

## Prod auf dem Telekom-Webspace

Prod läuft auf einem Telekom-Webspace (Shared Hosting, PHP 8.4, MariaDB, kein Docker, kein Cron),
erreichbar per SSH auf `hosting.telekom.de`. Host und Benutzer stehen nicht im Repository, sondern als
Variablen `PROD_SSH_HOST` und `PROD_SSH_USER` in der GitHub-Umgebung `production`; der Benutzer ist der
SSH-Benutzer des Webspace aus dem Telekom-Kundencenter.

Jeder neu gepushte Git-Tag startet `.github/workflows/deploy-prod.yaml`. Der Workflow läuft auf einem
GitHub-hosted Runner, weil der Webspace öffentlich erreichbar ist:

1. Er installiert die Abhängigkeiten ohne Dev-Pakete, kompiliert die Assets und packt das Release.
2. Er lädt das Paket nach `~/waldbad-home/incoming` hoch und führt dort `deploy/prod-deploy-remote.sh` aus.
3. Das Skript entpackt nach `~/waldbad-home/releases/<zeitstempel>-<tag>-<commit>`, wärmt den Cache auf,
   sichert die Datenbank nach `~/waldbad-home/backups/database` (die zehn neuesten bleiben), führt die
   Migrationen aus und schaltet erst danach um. Es bleiben die drei neuesten Releases erhalten.

Der Document-Root ist fest `~/public_html` und lässt sich nicht auf `public/` eines Releases legen. Das
Skript kopiert deshalb die öffentlichen Dateien dorthin und schreibt `public_html/index.php` als Stub, der
das aktive Release lädt; das Ersetzen dieses Stubs ist der eigentliche Umschaltpunkt. Hochgeladene Dateien
liegen dauerhaft in `public_html/uploads` (alle Mediathek-Ordner); das Release verlinkt `public/uploads` dorthin. Andere Dateien in `public_html` außer `uploads/` und
`.well-known/` werden beim Deployment entfernt.

Der Telekom-Webserver liest `.htaccess` erst, wenn `~/etc/httpd.conf` `AllowOverride All` für
`/home/www/public_html` freigibt ([Telekom-Hilfe](https://homepagecenter.telekom.de/hilfe/htaccess-aktivieren)).
Das Skript legt die Datei an, falls sie fehlt, und lädt die Konfiguration mit `apachectl reload` neu. Ohne
diesen Reload wirkt eine geänderte `httpd.conf` erst nach unbestimmter Zeit; solange liefern alle Unterseiten
außer der Startseite 404.

Fehler (ab Level `error`, mit den vorangehenden Meldungen des Requests) schreibt Prod zusätzlich zu
stderr nach `~/waldbad-home/shared/log/prod-JJJJ-MM-TT.log`; das Release verlinkt `var/log` dorthin. Es
bleiben 30 Tagesdateien erhalten. Ansehen z. B. mit `tail -n 100 ~/waldbad-home/shared/log/prod-*.log`.

Mails werden in Prod synchron im Request versendet (`MESSENGER_TRANSPORT_DSN=sync://`), weil auf dem
Webspace kein dauerhafter Worker und kein Cron läuft.

### Einmalige Einrichtung

1. Im Telekom-Homepagecenter PHP 8.4 für den Webspace einstellen.
2. Auf dem Webspace `~/waldbad-home/shared/.env.local` anlegen (Rechte `0600`). Zugangsdaten werden nur
   dort oder verschlüsselt im Secrets-Vault (Schritt 3) gepflegt, nie im Klartext im Repository:

   ```dotenv
   APP_ENV=prod
   APP_DEBUG=0
   APP_SECRET=<openssl rand -hex 32>
   DATABASE_URL='mysql://<benutzer>:<passwort-url-kodiert>@<host>:3306/<datenbank>?serverVersion=<version>-MariaDB&charset=utf8mb4'
   DEFAULT_URI=https://<prod-domain>
   MAILER_DSN='smtp://<benutzer-url-kodiert>:<passwort-url-kodiert>@securesmtp.t-online.de:587'
   MAILER_FROM_ADDRESS=it@waldbad-borkheide.de
   MAILER_FROM_NAME="Naturbad Borkheide e.V."
   MESSENGER_TRANSPORT_DSN=sync://
   ```

   `MAILER_DSN` ist in Prod der reguläre Versandweg und der Ausweichweg für Brevo (siehe Schritt 3). Er muss
   auf einen echten Mailserver zeigen; mit `null://null` würden Mails stillschweigend verworfen.

3. **Derzeit ungenutzt:** Bis die Domain bei Brevo authentifiziert ist (siehe Ende dieses Schritts), gehen
   auch Anmelde- und Zugangscodes über `MAILER_DSN`. Danach lassen sie sich in `IssueLoginCodeUseCase` und
   `RequestMemberAccessUseCase` wieder auf `MailDelivery::Express` stellen.

   Zeitkritische Mails (Anmeldecode für `/admin`, Zugangscode für „Meine Mitgliedschaft“, siehe
   `MailDelivery::Express`) gehen in Prod über Brevo (`smtp-relay.brevo.com:587`, Login
   `c032a9001@smtp-brevo.com`, siehe `config/packages/mailer.yaml`), alle anderen direkt über `MAILER_DSN`.
   So bleibt das Brevo-Tageskontingent für die Codes frei. Lehnt Brevo ab (z. B. Kontingent erschöpft),
   gehen auch die Codes über `MAILER_DSN`. Nimmt Brevo eine Mail an und verwirft sie danach (z. B. bei nicht
   verifizierter Domain), greift der Ausweichweg nicht; das zeigt nur das Versandlog im Brevo-Dashboard. Der
   SMTP-Schlüssel liegt im Symfony-Secrets-Vault:

   ```bash
   php bin/console secrets:set BREVO_SMTP_KEY --env=prod
   ```

   Die verschlüsselten Dateien unter `config/secrets/prod/` werden committet. Der Entschlüsselungsschlüssel
   `config/secrets/prod/prod.decrypt.private.php` bleibt außerhalb des Repositorys und wird einmalig nach
   `~/waldbad-home/shared/prod.decrypt.private.php` kopiert (Rechte `0600`); das Deployment verlinkt ihn in
   jedes Release und bricht ab, wenn er fehlt. Alternativ kann er als `SYMFONY_DECRYPTION_SECRET` in
   `.env.local` stehen. Damit Brevo `it@waldbad-borkheide.de` als Absender annimmt und DMARC besteht, muss
   die Domain bei Brevo authentifiziert sein (Brevo-Code, DKIM und DMARC im Telekom-DNS).

4. Einen eigenen Deploy-Schlüssel erzeugen, den öffentlichen Teil in `~/.ssh/authorized_keys` des
   Webspace eintragen und in GitHub unter `Settings` → `Environments` die Umgebung `production` anlegen mit:
   - Secret `PROD_SSH_PRIVATE_KEY`: privater Deploy-Schlüssel
   - Secret `PROD_SSH_KNOWN_HOSTS`: Ausgabe von `ssh-keyscan -t ed25519 hosting.telekom.de`
   - Variable `PROD_SSH_HOST`: `hosting.telekom.de`
   - Variable `PROD_SSH_USER`: SSH-Benutzer des Webspace
   - optional Variable `PROD_BASE_URL` (z. B. `https://waldbad-borkheide.de`) für den Healthcheck

   Über `Required reviewers` an der Umgebung kann jedes Prod-Deployment zusätzlich freigegeben werden.

### Deployen

```bash
git tag v1.0.0
git push origin v1.0.0
```

Die Startseiten werden auf Prod nicht automatisch angelegt. Bei einer leeren Instanz einmalig:

```bash
ssh "$PROD_SSH_USER@hosting.telekom.de" 'cd ~/waldbad-home/current && php8.4 bin/console app:site:initialize --no-interaction'
```

Ein Rollback erfolgt, indem der Workflow für einen älteren Tag erneut ausgeführt wird (`Actions` →
`Prod deploy` → `Run workflow` mit dem Tag). Die Datenbank wird dabei nicht zurückgesetzt; dafür liegen
die Sicherungen unter `~/waldbad-home/backups/database`.

## Rollback

Ein Rollback erfolgt über den gewünschten Git-Stand und dasselbe Deployment-Skript.
Dadurch wird auch für den zurückgerollten Stand ein neues, nachvollziehbares Release
erzeugt und `current` erst nach erfolgreicher Prüfung umgeschaltet:

```bash
git checkout <commit-oder-tag>
./deploy/stage-deploy.sh
```

Datenbankmigrationen müssen vor einem Rollback auf Abwärtskompatibilität geprüft werden. Ein Code-Rollback setzt die Datenbank nicht automatisch zurück.

## Backups

### Prod: nächtliche Komplettsicherung

Der Workflow `.github/workflows/backup-prod.yaml` startet jede Nacht um 01:30 UTC (02:30 MEZ /
03:30 MESZ) per SSH `deploy/prod-backup-remote.sh` auf dem Telekom-Webspace — der Webspace hat kein
crontab. Geplante Workflows laufen bei GitHub immer auf `main`; das Skript wird deshalb aus dem aktiven
Release (`~/waldbad-home/current/deploy/`) ausgeführt, also in der Version des zuletzt deployten Tags. Er läuft nie gleichzeitig mit einem
Deployment. Schlägt er fehl, verschickt GitHub die übliche Fehler-Mail. Von Hand: `Actions` →
`Prod backup` → `Run workflow` (Branch `main`).

Das Environment `production` ist dem Deploy von Tags vorbehalten. Die Sicherung nutzt deshalb ein
eigenes Environment `production-backup` (`Settings` → `Environments`; „Deployment branches and tags“:
nur `main`) mit den Variablen `PROD_SSH_HOST`, `PROD_SSH_USER` und den Secrets `PROD_SSH_PRIVATE_KEY`,
`PROD_SSH_KNOWN_HOSTS` — mit einem eigenen Schlüsselpaar nur für die Sicherung:

```bash
ssh-keygen -t ed25519 -N '' -C waldbad-backup -f ~/.ssh/waldbad_backup
cat ~/.ssh/waldbad_backup.pub | ssh "$PROD_SSH_USER@hosting.telekom.de" 'cat >> ~/.ssh/authorized_keys'
gh secret set PROD_SSH_PRIVATE_KEY --env production-backup < ~/.ssh/waldbad_backup
ssh-keyscan -t ed25519 hosting.telekom.de | gh secret set PROD_SSH_KNOWN_HOSTS --env production-backup
```

Der Fingerprint aus `ssh-keyscan` muss zu `ssh-keygen -lF hosting.telekom.de` passen. Das vorgeschaltete
SSH-Gateway der Telekom verwirft Zeilen mit Optionen wie `command="…"` in `authorized_keys` komplett;
der Schlüssel lässt sich deshalb nicht auf die Sicherung beschränken und muss als einfache Zeile
eingetragen werden.

Je Tag entsteht `~/waldbad-home/backups/nightly/JJJJ-MM-TT/` mit

| Inhalt | |
|---|---|
| `database.sql.gz` | komplette Datenbank (alle Tabellen inkl. Historien) |
| `mitglieder/` | Mitglieder-Export `mitglieder-json.zip` und `mitglieder-csv.zip` (inkl. gelöschter Mitglieder); jede Datei lässt sich im Admin über „Mitglieder importieren“ 1:1 wiederherstellen — ohne Datenbankzugriff |
| `uploads/` | alle Uploads; unveränderte Dateien sind Hardlinks auf den Vortag und belegen keinen zusätzlichen Platz |
| `config/` | `.env.local` und ggf. `prod.decrypt.private.php` |
| `SHA256SUMS` | Prüfsummen von Datenbank, Mitglieder-Export und Konfiguration |

Sicherungen älter als 90 Tage werden beim nächsten Lauf gelöscht. Ein Ordner erscheint erst unter
seinem Datum, wenn die Sicherung vollständig ist. Voraussetzung: Das aktive Release enthält
`deploy/prod/mysql-options.php` (ab dem ersten Deploy nach Einführung der Sicherung).

Platzbedarf ungefähr: 90 × gezippte Datenbank + einmal die Uploads + alle in 90 Tagen neu
hochgeladenen oder geänderten Dateien. Belegung prüfen:

```bash
ssh "$PROD_SSH_USER@hosting.telekom.de" 'du -sh ~/waldbad-home/backups/nightly ~/public_html/uploads; ls ~/waldbad-home/backups/nightly | tail -3'
```

Wiederherstellen (vorher wird der aktuelle Datenbankstand unter `backups/database/vor-restore-*.sql.gz`
gesichert; `database` und/oder `uploads`; die Konfiguration wird bei Bedarf von Hand aus `config/` kopiert):

```bash
ssh "$PROD_SSH_USER@hosting.telekom.de" 'RESTORE_CONFIRM=ja bash ~/waldbad-home/current/deploy/prod-restore-remote.sh 2026-11-16 database uploads'
```

Die Sicherungen liegen vorerst nur auf dem Webspace selbst. Gegen einen Ausfall oder Verlust des
Hostings hilft das nicht — dafür ist später eine Kopie an einen zweiten Ort vorgesehen.

### Stage

Vor einem Produktivbetrieb müssen automatisierte, extern gespeicherte und regelmäßig wiederhergestellte Backups für beide Docker-Volumes eingerichtet werden. Ein Proxmox-VM-Backup allein ersetzt keine anwendungskonsistente Datenbanksicherung.
## Datenbank sichern und in Stage importieren

Die lokale DDEV-Datenbank wird als komprimiertes SQL-Backup exportiert:

```bash
./deploy/export-ddev-db.sh
```

Optional kann ein expliziter Zielpfad übergeben werden. Backups unter `var/backups/`
sind lokale Betriebsartefakte und dürfen nicht in Git eingecheckt werden.

Für einen Stage-Import wird das Backup zunächst auf den Webserver übertragen und
dort aus dem Deployment-Checkout ausgeführt:

```bash
./deploy/import-stage-db.sh /pfad/zum/backup.sql.gz --confirm-stage
```

Das Importskript erstellt vor jeder Änderung automatisch ein Backup der bisherigen
Stage-Datenbank unter `/srv/webapps/waldbad-home/backups/database`, stoppt App und
Worker während des Imports und prüft anschließend den Health-Endpunkt. Scheitert der
Import oder der anschließende Start, wird die vorherige Stage-Datenbank automatisch
wiederhergestellt. Der Import ersetzt ausschließlich die Datenbank. Dateien aus
`public/uploads` müssen bei Bedarf separat synchronisiert werden.
