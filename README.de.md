<p align="center"><img src="images/logo.svg" width="128" height="128" alt="Note4ALL-Logo"></p>

# Note4ALL — Markdown-Notizen in deiner Nextcloud

[English](README.md) · **Deutsch**

**Deine Notizen im Browser, direkt in deiner Nextcloud — dieselben Notizen wie auf Handy und Desktop.**

- **Funktioniert mit Joplin:** Note4ALL liefert die quelloffene Joplin-Web-App (AGPL-3.0) aus deiner eigenen
  Nextcloud aus. Was du hier schreibst, erscheint in Joplin für Desktop, Android und iOS, und umgekehrt.
- **Ohne Einrichtung:** Die Synchronisation ist vorkonfiguriert. Die App synchronisiert per WebDAV mit dem
  Ordner `Joplin/` in deinen Nextcloud-Dateien und nutzt deine Nextcloud-Anmeldung. Keine Serveradresse,
  kein zweites Passwort, kein Sync-Assistent.
- **Dieselbe Adresse wie Nextcloud:** Alles läuft unter der Adresse deiner Nextcloud — kein zusätzlicher
  Server, keine Cross-Origin-Einstellungen; Notizen und Sync-Daten bleiben auf deinem Server (Bilder, die
  in Notizen von fremden Seiten verlinkt sind, werden weiterhin von dort geladen).
- **Deine Nextcloud, deine Regeln:** Nur angemeldete Nextcloud-Nutzer können sie öffnen; jeder sieht nur
  seine eigenen Notizen.

> **Stand: Prototyp (0.0.x), noch nicht im Nextcloud App Store.** Die Web-App ist derzeit der offizielle
> gehostete Upstream-Build, den `fetch-webapp.sh` herunterlädt und patcht; der Bau aus dem Quelltext ist vor
> dem ersten App-Store-Release geplant.

## Installation

Noch nicht im Nextcloud App Store. Vorerst von Hand bauen und installieren, auf Nextcloud 33, 34 oder 35:

```bash
./fetch-webapp.sh                       # lädt die Web-App nach app/note4all/webapp und patcht sie
cp -r app/note4all <nextcloud>/custom_apps/
sudo -u www-data php <nextcloud>/occ app:enable note4all
```

Nextcloud 32 und älter lehnen die App ab („not compatible with this version of the server“).

## Nutzung

1. **Note4ALL** im Nextcloud-App-Menü öffnen.
2. Die Web-App startet und synchronisiert mit dem Ordner `Joplin/` in deinen Nextcloud-Dateien.
3. Für dieselben Notizen in Joplin Desktop oder Mobil dort *Nextcloud* als Synchronisationsziel wählen, mit
   der WebDAV-URL `https://<deine-nextcloud>/remote.php/dav/files/<nutzer>/Joplin`.

Die Web-App kann nur in einem Browser-Tab zugleich offen sein (Grenze der Upstream-App).

## Aufbau

- `app/note4all/appinfo/` — `info.xml` (Navigationseintrag), `routes.php` (`/` → `/web/`, `/web/{path}`)
- `lib/Controller/PageController.php` — liefert alle Dateien der Web-App per PHP aus (MIME-Typen, Pfad-Sperre,
  Cache-Header) und setzt auf der Einstiegsseite `<meta name="nd-config">` (Nutzer, WebDAV-URL, CSRF-Token)
  und `nd/bridge.js` vor das App-Bundle
- `lib/Http/WebAppFileResponse.php` — eigene Content Security Policy (wasm, Worker, Plugin-iframes) statt der
  von Nextcloud
- `bridge/bridge.js` — hängt an WebDAV-Anfragen gleicher Herkunft das Nextcloud-CSRF-Token und entfernt
  Basic-Auth (sonst „CSRF check not passed“, sobald man in Nextcloud angemeldet ist)
- `fetch-webapp.sh` — lädt die Web-App (Liste `webapp-files.txt`), setzt `__DEV__=false`, belegt das
  Sync-Ziel vor und ruft `patches/replace-logos.sh` auf
- `patches/replace-logos.sh` — ersetzt die Joplin-Logodateien der Web-App (Favicon, Manifest-Icons,
  apple-touch-icon) durch das Note4ALL-Logo aus `images/`
- `deploy-test.sh` — `CONTAINER=<name>` (Pflicht): kopiert die App in einen Wegwerf-Testcontainer, aktiviert
  sie und leert den PHP-Opcache

## Sicherheit

Die Web-App läuft unter der Adresse (Origin) deiner Nextcloud mit einer Content Security Policy, die
`'unsafe-eval'`- und `'unsafe-inline'`-Skripte erlaubt (die Upstream-App braucht sie), und sie erhält das
CSRF-Token der Nextcloud. Eine eingeschleuste Skriptzeile in der Web-App (etwa über eine Notiz oder ein Plugin)
könnte deshalb in deinem Nextcloud-Konto handeln. Eine Härtung ist vor dem ersten App-Store-Release geplant;
bis dahin nur mit Notizen und Plugins nutzen, denen du vertraust.

## Prüfen (Entwickler)

Unterstützt: Nextcloud 33–35 (`info.xml`). Je Version ein Wegwerf-Container (offizielles Image, sqlite, nur
127.0.0.1) und ein Testnutzer mit dem Joplin-Sync-Ordner `Joplin/` in seinen Dateien (`docker cp` +
`occ files:scan`):

    docker run -d --name nc-v33 -p 127.0.0.1:8183:80 -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
      -e NEXTCLOUD_ADMIN_PASSWORD=.. -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" nextcloud:33-apache
    # ebenso nc-v34 → 8184 (nextcloud:34-apache), nc-v35 → 8185 (nextcloud:35-apache)

Je Version (`v` = 33/34/35):

    CONTAINER=nc-v$v ./deploy-test.sh
    NC=http://127.0.0.1:81$((v+50)) ENVFILE=<Datei mit NC_USER/NC_PASS> WEBAPP=app/note4all/webapp \
      tests/check-http.sh                                                              # 37 HTTP-Prüfungen
    NC=http://127.0.0.1:81$((v+50)) PRECONFIGURED=1 PW=<playwright-core> CHROME=<chrome> PROFILE=<leer> \
      SHOTS=<dir> NC_USER=.. NC_PASS=.. EXPECT_NOTE="Project Alpha" node tests/check-browser.js  # 13, Ende-zu-Ende

Alle Prüfungen außer dem Browser-Test in einem Befehl (statische Prüfungen, `info.xml`-Schema, Scan auf
private Daten, Deploy, HTTP-Prüfungen); der lokale pre-push-Hook führt ihn gegen `nc-v33` aus:

    CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<Datei mit NC_USER/NC_PASS> tests/run.sh

Ab Nextcloud 34 steht der Navigationseintrag im App-Menü (Raster-Knopf); der Browser-Test öffnet es und
schließt vorher den Willkommens-Dialog. Gegenproben (je Version geprüft): ohne CSP-Ersatz → 2 CSP-Prüfungen
rot; ohne Brücke → Konfig/Sync rot; mit den Upstream-Logodateien → Logo-Prüfungen rot.

**CI** (`.github/workflows/ci.yml`) führt bei jedem Push und Pull Request die HTTP-Prüfungen gegen Nextcloud
33, 34 und 35 aus, dazu einen Secret-Scan und eine Schema-Prüfung von `info.xml`. Der Browser-Test läuft nicht
in CI: Er braucht ein festgelegtes Chromium mit playwright-core und einen vorbereiteten Joplin-Sync-Ordner mit
Notizen und dauert Minuten je Version; er läuft vor jedem Release lokal.

## Support

Bitte ein [Issue](https://github.com/notDIRK/note4all/issues) anlegen.

## Autor

**notDIRK** – [notdirk.de](https://notdirk.de) · GitHub [@notDIRK](https://github.com/notDIRK)

## Wie ich arbeite

Diese App ist mit Hilfe eines KI-Programmierassistenten (Claude) entstanden. Jede Änderung prüfe und teste
ich selbst, bevor sie veröffentlicht wird. Tests entstehen vor dem Code.

## Haftungsausschluss

Note4ALL ist ein unabhängiges Community-Projekt, ohne Verbindung zu Joplin oder Nextcloud und von ihnen nicht
unterstützt. Joplin ist eine Marke der JOPLIN SAS. Nextcloud ist eine Marke der Nextcloud GmbH. Nutzung auf
eigene Gefahr.

## Lizenz

[AGPL-3.0](LICENSE). Die mitgelieferte Web-App ist derzeit der offizielle gehostete Build von
[laurent22/joplin](https://github.com/laurent22/joplin) (AGPL-3.0), heruntergeladen und gepatcht von
`fetch-webapp.sh`; ihr Quelltext ist dort verfügbar. Der Bau aus dem Quelltext ist vor dem ersten
App-Store-Release geplant.
