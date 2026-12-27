<p align="center"><img src="images/logo.svg" width="128" height="128" alt="Note4ALL-Logo"></p>

# Note4ALL — Markdown-Notizen in deiner Nextcloud

[English](README.md) · **Deutsch**

**Deine Joplin-Notizen im Browser, bereitgestellt von deiner eigenen Nextcloud – dieselben Notizen wie auf Handy und
Desktop. Online lesen, suchen, bearbeiten, verknüpfen und teilen, ohne Kopie im Browser.**

<p align="center"><img src="screenshots/00-store-hero-de.png" alt="Note4ALL: Deine Joplin-Notizen – von deiner eigenen Nextcloud" width="860"></p>

**Warum Note4ALL**

- **Funktioniert mit Joplin:** dieselben Notizen in Joplin für Desktop, Android und iOS und im Browser – kein Export,
  kein zweites Notizsystem.
- **Sehen, wie deine Notizen zusammenhängen:** eine [Netzansicht](docs/guide.de.md#network-view) der Verweise zwischen
  deinen Notizen und eine [Mindmap](docs/guide.de.md#mind-map) jedes Notizbuchs – gemacht fürs
  [Verknüpfen nach der Zettelkasten-Methode](docs/guide.de.md#link-notes): mit `[[` verlinken, mit *Verlinkt von*
  zurückverfolgen, lose Notizen mit *Ohne Verweise* finden.
- **Schreiben wie in Office:** Notizen öffnen direkt im formatierten Editor mit Menüband (vereinfacht oder klassisch);
  geschrieben werden nur die Teile, die du änderst.
- **Nichts einzurichten:** Benutzer öffnen Note4ALL aus dem Nextcloud-Menü; die Synchronisation ist vorkonfiguriert.
- **Online-Ansicht ohne Kopie im Browser:** Notizen direkt vom Server lesen, suchen und bearbeiten – gut für gemeinsam
  genutzte Geräte und sehr große Sammlungen.
- **Überschreibt nie:** Wurde eine Notiz woanders geändert, während du sie bearbeitet hast, hält das Speichern an
  oder dein Text wird als Kopie gespeichert; eine formatierte Bearbeitung ändert nur die Teile, die du angefasst hast.
- **Teilen per Link, mit Bedacht:** Seiten nur zum Lesen, mit Ablaufdatum und Passwort; nie verschlüsselte,
  ausgeblendete oder gelöschte Notizen (Anhänge werden unverändert weitergegeben, siehe
  [Teilen per Link](#teilen-per-link)).
- **Dein Server, deine Regeln:** Die Notizen bleiben in deiner Nextcloud; die optionale Joplin-Web-App läuft auf einer
  eigenen Notizadresse, getrennt von deiner Nextcloud-Anmeldung.

> **Version 0.6.0 im Nextcloud App Store:** <https://apps.nextcloud.com/apps/note4all> ·
> **[Anleitung](docs/guide.de.md)** · **[Roadmap](ROADMAP.de.md)** · [Changelog](CHANGELOG.md) (Englisch)

## Funktionen

- **Joplin-Web-App in Nextcloud** (optional, seit 0.6 aus, bis der Admin sie einschaltet) – der volle Joplin-Editor
  im Browser, ausgeliefert von deinem eigenen Server, die Synchronisation mit dem Ordner `Joplin/` in deinen Dateien
  vorkonfiguriert. Sie läuft auf einer getrennten *Notizadresse* mit eigener Anmeldung, die nur den Sync-Ordner öffnet,
  und hat einen eigenen Eintrag *Joplin-Web-App* im Nextcloud-Menü. Siehe [Nutzung](#nutzung) und
  [Notizadresse](#notizadresse-admin).
- **Online-Ansicht** (seit 0.2; seit 0.6 der Eintrag **Note4ALL** im Nextcloud-Menü) – deine Notizen wie im Datei-Explorer: Notizbücher,
  Unter-Notizbücher, Notizen, Aufgaben, Tags, Anhänge (Bilder direkt in der Notiz), Farben und Reihenfolge des Plugins
  Notebook Multitool. Suche in Titel, Text und Tags, ein Tag-Filter über alle Notizbücher, *In Joplin öffnen*, Drucken.
  Auf dem Server dargestellt, nichts bleibt im Browser; Ansicht fürs Handy. Siehe [Online-Ansicht](#online-ansicht).
- **Netzansicht und Mindmap** (seit 0.6) – die Verweise rund um eine Notiz (ein oder zwei Schritte), in einem
  Notizbuch oder über alle Notizen als Netz, gefärbt nach Notizbuch, oder ein Notizbuch als aufklappbare Mindmap; nur
  lesend, mit Tastatur und Listenansicht. Siehe [Netzansicht](#netzansicht-und-mindmap-06).
- **Ordnen wie im Dateimanager** (seit 0.6) – mehrere Notizen und Notizbücher auswählen, ziehen und ablegen (auch
  zwischen Notizbüchern für die eigene Reihenfolge), sortieren A–Z / Z–A, Favoriten und Anheften, Symbole für Notizbücher
  (Joplins eigenes Symbol) und Farben (im Format des Notebook Multitool), eine [Schnellnotiz](docs/guide.de.md#quick-note)
  mit Alt+N, hell oder dunkel im Seitenkopf wählbar. Siehe [Navigation](docs/guide.de.md#navigation).
- **Bearbeiten in der Online-Ansicht** (seit 0.4) – Titel und Text einer Notiz, seit 0.5 in einem
  [formatierten Editor](docs/guide.de.md#editor) (oder als Markdown), seit 0.6 mit [Menüband](docs/guide.de.md#ribbon) und
  direkt im Editor geöffnet, der jeden unberührten Teil Byte für Byte
  zurückschreibt, und [automatisch gespeichert](docs/guide.de.md#autosave) (mit Schalter). Der Server prüft direkt vor dem
  Schreiben, ob die Notiz unverändert ist, schreibt nur diese eine Datei und liest sie zurück; eine inzwischen
  geänderte Notiz wird nie überschrieben. Admins können das Bearbeiten abschalten. Siehe
  [Bearbeiten](#bearbeiten-in-der-online-ansicht), auch dazu, wovor es nicht schützt.
- **Ordnen im Browser** (seit 0.5) – Notizen und Notizbücher [anlegen](docs/guide.de.md#create),
  [verschieben](docs/guide.de.md#move) (Menü oder Ziehen), [Notizbücher umbenennen](docs/guide.de.md#rename),
  [Tags](docs/guide.de.md#tags-edit), [Anhänge](docs/guide.de.md#attachments-upload) (hochladen, einfügen, hineinziehen,
  Handykamera; ein Schalter behält oder entfernt Bilddaten) und [Joplins Papierkorb](docs/guide.de.md#trash) mit
  Wiederherstellen – nichts wird endgültig gelöscht. [Seitenverlauf](docs/guide.de.md#history) mit Wiederherstellen,
  [Verweise zwischen Notizen](docs/guide.de.md#backlinks), [Zuletzt bearbeitet](docs/guide.de.md#recent),
  [Ansicht](docs/guide.de.md#view-settings), [Kartenlinks](docs/guide.de.md#map-links), [Tastenkürzel](docs/guide.de.md#shortcuts) und
  ein (i) mit Hilfe neben jeder Funktion ([Hilfe](docs/guide.de.md#help-icons)). Admins können das Schreiben abschalten.
- **Teilen per Link** (seit 0.3) – eine Notiz, ein Notizbuch oder einen Tag als öffentliche Seite zum Lesen, ohne
  Anmeldung und ohne JavaScript; Ablaufdatum, Passwort (standardmäßig vorgeschrieben), Abrufzähler ohne IP-Adressen,
  deaktivieren, neuer Link, widerrufen. Aus, bis der Admin es erlaubt. Siehe [Teilen per Link](#teilen-per-link).
- **Auf dem Startbildschirm** (seit 0.4) – die Online-Ansicht auf den Startbildschirm des Handys legen und wie eine
  App öffnen; auf dem Handy wird nichts gespeichert. Siehe [Startbildschirm](#startbildschirm-web-app).
- **Testfunktionen** (seit 0.5) – Unfertiges früh ausprobieren, hinter einem Admin-Schalter und einer Zustimmung je
  Benutzer; die erste ist der Export einer Notiz als ZIP. Siehe [Testfunktionen](docs/guide.de.md#test-features). Was als
  Nächstes kommt: die [Roadmap](ROADMAP.de.md).

## Bilder

**Online-Ansicht** (erfundene Beispielnotizen)

| | |
|---|---|
| <img src="screenshots/70-network-view-de.png" alt="Die Netzansicht: Notizen als Punkte, Verweise als Pfeile, gefärbt nach Notizbuch" width="420"><br>Netzansicht | <img src="screenshots/71-mind-map-de.png" alt="Ein Notizbuch als Mindmap" width="420"><br>Mindmap |
| <img src="screenshots/30-online-view-de.png" alt="Die Online-Ansicht: Notizbücher, Notizen und eine Notiz im Editor" width="420"><br>Notizbücher, Notizen, die Notiz im Editor | <img src="screenshots/72-navigation-de.png" alt="Bereiche, Symbole, Farben, Favoriten, eine angeheftete Notiz und drei ausgewählte Notizen" width="420"><br>Symbole, Farben, Favoriten, Mehrfachauswahl |
| <img src="screenshots/73-ribbon-classic-de.png" alt="Das klassische Menüband mit dem Register Tabelle" width="420"><br>Das Menüband (klassisch, mit Register Tabelle) | <img src="screenshots/66-online-dark-de.png" alt="Die Online-Ansicht im dunklen Modus" width="420"><br>Hell oder dunkel |
| <img src="screenshots/32-online-search-de.png" alt="Suche über alle Notizbücher" width="420"><br>Suche | <img src="screenshots/74-quick-note-de.png" alt="Eine eben geschriebene Schnellnotiz" width="420"><br>Schnellnotiz (Alt+N) |
| <img src="screenshots/39-edit-de.png" alt="Eine Notiz im formatierten Editor bearbeiten" width="420"><br>Bearbeiten, mit dem, wovor es schützt | <img src="screenshots/41-edit-conflict-de.png" alt="Woanders geändert: deine Fassung als Kopie gespeichert, nichts überschrieben" width="420"><br>Woanders geändert: dein Text wird eine Kopie |
| <img src="screenshots/35-share-dialog-de.png" alt="Teilen-Dialog: Ablauf, Passwort, Anzeigename" width="420"><br>Teilen per Link | <img src="screenshots/38-shared-page-de.png" alt="Die geteilte Seite, wie der Empfänger sie sieht, nur lesen" width="420"><br>Was der Empfänger sieht |
| <img src="screenshots/33-online-mobile-de.png" alt="Auf dem Handy: Notizbücher, Liste, Notiz" width="420"><br>Auf dem Handy | <img src="screenshots/43-home-screen-de.png" alt="Tipp: Zum Startbildschirm hinzufügen, mit den Schritten für Android und iPhone" width="420"><br>Auf dem Startbildschirm |

**Joplin-Web-App in Nextcloud**

| | |
|---|---|
| <img src="screenshots/20-usp-joplin-de.png" alt="Dieselben Notizen in Joplin Desktop und in Note4ALL" width="420"><br>Funktioniert mit Joplin | <img src="screenshots/21-usp-no-setup-de.png" alt="Synchronisation vorkonfiguriert" width="420"><br>Synchronisation vorkonfiguriert |
| <img src="screenshots/22-usp-isolated-de.png" alt="Die Notizadresse in den Administrationseinstellungen" width="420"><br>Getrennt: die Notizadresse | <img src="screenshots/23-usp-your-server-de.png" alt="Der Sync-Ordner Joplin/ in Nextcloud Dateien" width="420"><br>Die Notizen bleiben in deiner Nextcloud |

<details>
<summary><strong>Weitere Bilder</strong></summary>

**Online-Ansicht**

| | |
|---|---|
| <img src="screenshots/31-online-tags-de.png" alt="Tag-Filter über alle Notizbücher, Kontextmenü einer Notiz" width="420"><br>Tag-Filter, Kontextmenü | <img src="screenshots/34-online-note-image-de.png" alt="Eine Notiz mit Bild" width="420"><br>Eine Notiz mit Bild |
| <img src="screenshots/36-share-link-de.png" alt="Der Link ist erstellt: kopieren, Abrufzähler, Link aktiv, neuer Link, widerrufen" width="420"><br>Einen Link verwalten | <img src="screenshots/37-shared-password-de.png" alt="Die Passwortseite eines geteilten Links" width="420"><br>Passwortseite für den Empfänger |
| <img src="screenshots/40-edit-saved-de.png" alt="Gespeichert – erscheint in Joplin nach dem nächsten Sync" width="420"><br>Gespeichert | <img src="screenshots/42-edit-phone-de.png" alt="Bearbeiten auf dem Handy, danach gespeichert" width="420"><br>Bearbeiten auf dem Handy |

**Joplin-Web-App**

| | |
|---|---|
| <img src="screenshots/01-notes-in-nextcloud-de.png" alt="Eine Notiz in Note4ALL, geöffnet aus dem Nextcloud-Menü" width="420"><br>Geöffnet aus dem Nextcloud-Menü | <img src="screenshots/02-nextcloud-menu-de.png" alt="Der Note4ALL-Eintrag im Nextcloud-Menü" width="420"><br>Der Eintrag im Nextcloud-Menü |
| <img src="screenshots/03-notebooks-synced-de.png" alt="Notizbücher und synchronisierte Notizen" width="420"><br>Notizbücher, synchronisiert | <img src="screenshots/04-notebook-todos-de.png" alt="Ein Notizbuch mit Aufgaben" width="420"><br>Ein Notizbuch mit Aufgaben |
| <img src="screenshots/06-edit-markdown-de.png" alt="Markdown-Editor mit Checkliste und Tabelle" width="420"><br>Markdown-Editor | <img src="screenshots/07-note-with-image-de.png" alt="Eine Notiz mit Bild" width="420"><br>Eine Notiz mit Bild |
| <img src="screenshots/05-tags-de.png" alt="Schlagwörter" width="420"><br>Schlagwörter | <img src="screenshots/08-search-de.png" alt="Suche" width="420"><br>Suche |
| <img src="screenshots/09-sync-preconfigured-de.png" alt="Synchronisation vorkonfiguriert über https" width="420"><br>Synchronisation vorkonfiguriert | <img src="screenshots/10-same-notes-in-joplin-desktop-de.png" alt="Dieselben Notizen in Joplin Desktop" width="420"><br>Joplin Desktop und Note4ALL |
| <img src="screenshots/11-nextcloud-files-joplin-folder-de.png" alt="Der Sync-Ordner Joplin/ in Nextcloud Dateien" width="420"><br>Der Sync-Ordner in Nextcloud Dateien | <img src="screenshots/12-admin-settings-de.png" alt="Administrationseinstellungen: die Notizadresse" width="420"><br>Administrationseinstellungen |
| <img src="screenshots/13-personal-settings-de.png" alt="Persönliche Einstellungen: Note4ALL in allen Browsern abmelden" width="420"><br>Persönliche Einstellungen | <img src="screenshots/14-mobile-de.png" alt="Note4ALL auf dem Handy" width="420"><br>Auf dem Handy |

</details>

## Installation

### Aus dem Nextcloud App Store

Voraussetzungen: Nextcloud 33, 34 oder 35 und eine Notizadresse (nächster Abschnitt) oder das Opt-in des Admins für
die Nextcloud-Adresse (siehe [Sicherheit](#sicherheit)).

1. Als Admin: **Apps → Büro & Text** (bzw. **Organisation**) **→ Note4ALL → Herunterladen und aktivieren**.
2. Die Notizadresse unter **Administrationseinstellungen → Note4ALL** einrichten (nächster Abschnitt).

Bis eine Notizadresse gesetzt ist, startet die Notiz-App nicht, außer der Admin erlaubt per Opt-in die Nextcloud-Adresse
(siehe [Sicherheit](#sicherheit)); Benutzer sehen einen Hinweis, Admins den Weg zu den Einstellungen.

### Von Hand bauen

```bash
./fetch-webapp.sh                       # lädt den Web-App-Build (SHA-256 geprüft) nach app/note4all/webapp und patcht ihn
cp -r app/note4all <nextcloud>/custom_apps/
sudo -u www-data php <nextcloud>/occ app:enable note4all
```

Nextcloud 32 und älter lehnen die App ab („not compatible with this version of the server“).

Danach eine Notizadresse einrichten (nächster Abschnitt).

## Notizadresse (Admin)

Die Web-App läuft unter einem zweiten Namen derselben Nextcloud, der für nichts anderes genutzt wird. Benutzer öffnen
sie über den Eintrag *Joplin-Web-App* im Nextcloud-Menü und werden an die Notizadresse übergeben (Einmalcode, per
POST; kein Passwort, kein Token in einer URL).

**Zuerst einschalten (seit 0.6):** Die Joplin-Web-App ist aus, bis ein Admin *Administrationseinstellungen →
Note4ALL → Joplin-Web-App anbieten* ankreuzt; erst dann bekommt das Menü ihren Eintrag. Ausgeschaltet antworten ihre
Seiten, die Übergabe und der Sync-Durchgang nicht; Online-Ansicht und geteilte Links brauchen sie nicht (geteilte
Links nutzen weiter die Notizadresse, wenn eine gesetzt ist). Das gilt auch nach einem Update: Eine von 0.5 oder
früher aktualisierte Installation hat die Web-App aus, und ihre Admins sehen in der Online-Ansicht einmal einen
Hinweis, wie man sie einschaltet. Ausschalten löscht nichts: Der Sync-Ordner bleibt, wie er ist, und Änderungen, die
die Web-App eines Browsers noch nicht synchronisiert hat, bleiben in diesem Browser, bis sie wieder an ist.

1. **DNS:** ein zweiter Name für deinen Nextcloud-Server, z. B. `notes.example.com` (CNAME auf den Namen deiner
   Nextcloud oder A/AAAA-Einträge).
2. **Webserver + Zertifikat:** Der Name muss dieselbe Nextcloud (gleicher Webroot) per HTTPS erreichen
   (Let's Encrypt oder dein Zertifikat für diesen Namen).
3. **trusted_domains:** `sudo -u www-data php occ config:system:set trusted_domains 5 --value=notes.example.com`
   (freien Index nehmen; `occ config:system:get trusted_domains` zeigt die belegten).
4. **Einstellungen:** unter deiner üblichen Nextcloud-Adresse *Verwaltungseinstellungen → Note4ALL*:
   `https://notes.example.com` eintragen, speichern. Die Seite prüft den Namen gegen trusted_domains und warnt
   (gleiche Site, `overwritehost`, `cookie_domain`). Unter der Nextcloud-Adresse speichern, die deine Benutzer
   verwenden: nur diese Adresse übergibt an die Notizadresse. Die Notizadresse muss https sein. Per Kommandozeile:
   `occ config:app:set note4all notes_origin --value=https://notes.example.com` und
   `occ config:app:set note4all main_origin --value=https://cloud.example.com` (wirkt nach bis zu 3 s).

**Hetzner Storage Share:** Deine Instanz hat ab Werk einen eigenen Namen `nxNNNN.your-storageshare.de` mit
Zertifikat. Arbeiten deine Benutzer mit deiner eigenen Domain (z. B. `cloud.example.com` als CNAME auf den nx-Namen),
trag `https://nxNNNN.your-storageshare.de` als Notizadresse ein: eine andere Site als deine Domain, der beste Fall,
ohne DNS-Änderung. Prüfen, dass er in trusted_domains steht (richtet Hetzner ein) und kein Sync-Client diesen Namen
nutzt. Sonst eine Subdomain in der konsoleH anlegen (Storage Share → Instanz → Domains; CNAME auf den nx-Namen;
Zertifikat stellt Hetzner aus; ab NX11 je nach Tarif 3/7/10 Zusatz-Domains).

**Regeln für die Notizadresse:** nur für die Notiz-App: keine Desktop-/Mobil-Sync-Clients. Nextcloud-Anmeldungen
dort bricht die App ab (Anmeldeseite, WebDAV, API, Single Sign-on); erreicht eine Nextcloud-Sitzung sie trotzdem,
startet die Notiz-App dort nicht und sagt warum.

**Empfohlen: den Webserver der Notizadresse nur die Notiz-App durchlassen** (`/index.php/apps/note4all/`). Sonst
liefert er unter diesem Namen auch das ganze Nextcloud aus (Anmeldeseite, Freigabeseiten, andere Apps), im selben
Origin wie die Notiz-App (SECURITY.md, „Limits“). Apache, im Nextcloud-vhost oder in einem vhost des Notiznamens mit
demselben Web-Root (der Name mit beliebigem Port; die beiden `ErrorDocument`-Zeilen sind nötig: sonst macht Nextclouds
`.htaccess` aus der Ablehnung einen Aufruf von `index.php`, der die Seite trotzdem ausliefert; `tests/check-vhost.sh`
prüft diesen Block):

    <If "%{HTTP_HOST} =~ m#^notes\.example\.com(:[0-9]+)?$#i && %{REQUEST_URI} !~ m#^/index\.php/apps/note4all/#">
        Require all denied
        ErrorDocument 403 "Forbidden"
        ErrorDocument 404 "Not found"
    </If>

Apache muss den Notiznamen im `Host`-Kopf sehen: hinter einem Reverse-Proxy den ursprünglichen Host durchreichen
(`ProxyPreserveHost On`, nginx `proxy_set_header Host $host`); bei getrennten vhosts für http und https gehört der
Block in den, der Nextcloud ausliefert. Sonst bleibt der Block still. **Selbstprüfung:**
`curl -s -o /dev/null -w '%{http_code}\n' https://notes.example.com/index.php/login` muss `403` liefern; die App
(`https://notes.example.com/index.php/apps/note4all/web/`) muss weiter die App erreichen (nicht 403).

Andere Webserver oder Proxys (nginx, …): dieselbe Regel, nur dieser Pfad für diesen Namen; ein geprüftes Beispiel
gibt es noch nicht.

`overwritehost` muss leer sein; ein `cookie_domain`, das die Notizadresse umfasst, darf nicht gesetzt
sein. Ein Name unter einer anderen Domain trennt besser als eine Subdomain derselben Domain (SECURITY.md, „Same site
or different site“). Vor dem Umstellen einer bestehenden Installation: Benutzer einmal synchronisieren lassen
(noch nicht synchronisierte lokale Änderungen bleiben in den Browserdaten der alten Adresse).

**Ohne Notizadresse (Opt-in, schwächer):** *Verwaltungseinstellungen → Note4ALL → Notiz-App unter der
Nextcloud-Adresse selbst betreiben*, oder `occ config:app:set note4all shared_origin --value=yes`. Die Web-App
teilt dann den Origin mit ganz Nextcloud und läuft mit der Nextcloud-Sitzung des Benutzers; ein Skript darin ist
**nicht eingedämmt**. Benutzer sehen einen Warnhinweis in der App (CSS der App, z. B. eines Plugins, kann ihn nicht
ausblenden; er lässt sich nicht schließen). Siehe SECURITY.md.

## Nutzung

1. **Joplin-Web-App** im Nextcloud-App-Menü öffnen (der Browser wechselt zur Notizadresse); den Eintrag gibt es,
   sobald der Admin die Web-App eingeschaltet hat (siehe [Notizadresse](#notizadresse-admin)).
2. Die Web-App startet und synchronisiert mit dem Ordner `Joplin/` in deinen Nextcloud-Dateien.
3. Die Anmeldung der Notiz-App endet mit deiner Nextcloud-Anmeldung (abmelden bei Nextcloud beendet sie mit) und
   beim Schließen des Browsers: dann Note4ALL wieder aus Nextcloud öffnen. Offline öffnet die App weiter aus dem
   Browser-Cache mit deinen Notizen; synchronisiert wird wieder nach dem Öffnen aus Nextcloud. *Persönliche
   Einstellungen → Sicherheit → Note4ALL*: von der Notiz-App in allen Browsern abmelden (die Anmeldung endet auch
   nach 7 Tagen ohne Nutzung, spätestens nach 30 Tagen und bei einer Passwortänderung).
4. Für dieselben Notizen in Joplin Desktop oder Mobil dort *Nextcloud* als Synchronisationsziel wählen, mit
   der WebDAV-URL `https://<deine-nextcloud>/remote.php/dav/files/<nutzer>/Joplin`.

Die erste Synchronisation einer großen Sammlung dauert eine Weile; der Fortschritt zeigt *Geladene Elemente: x/y* mit
der Gesamtzahl der zu holenden Einträge. Notizen können unter *Alle Notizen* erscheinen, bevor ihre Notizbücher da
sind: Die Web-App holt die Dateien des Sync-Ordners die ältesten zuerst, und Joplin lädt die Notizbücher meist nach
ihren Notizen hoch; die Notizbücher erscheinen also, sobald alle Notizen geladen sind. Die Web-App legt kein
Willkommens-Notizbuch und keine Willkommensnotizen in deinen Notizen an. Anhänge werden erst geladen, wenn du die
Notiz mit dem Anhang öffnest (Joplin-Einstellung *Verhalten beim Herunterladen von Anhängen*: Auto, gesetzt beim ersten Start der
Web-App in einem Browser; änderbar unter Konfiguration > Synchronisation, erweiterte Einstellungen).

Die Web-App kann nur in einem Browser-Tab zugleich offen sein (Grenze der Upstream-App).

Um deine Notizen ohne Kopie im Browser zu lesen (oder schnell zu ändern), öffne stattdessen **Note4ALL** aus
dem Nextcloud-Menü (siehe [Online-Ansicht](#online-ansicht)).

## Lokale Daten

Die Web-App behält eine Kopie deiner Notizen im Browser jedes Geräts, auf dem du sie öffnest (ihre Datenbank und
ihr Cache unter der Notizadresse), unverschlüsselt. Joplins Ende-zu-Ende-Verschlüsselung ändert daran nichts: Sie
schützt die Notizen auf dem Server und bei der Übertragung, die Web-App speichert sie entschlüsselt. Abmelden bei
Nextcloud beendet die Anmeldung der Notiz-App, die Kopie im Browser bleibt aber.

- Auf geteilten oder fremden Geräten ein privates Fenster nutzen oder danach die Website-Daten der Notizadresse in
  den Browser-Einstellungen löschen (Cookies und Website-Daten).
- Auf eigenen Geräten schützen Festplattenverschlüsselung und Gerätesperre die Kopie, wie andere Dateien dort.

## Online-Ansicht

**Note4ALL** im Nextcloud-Menü (seit 0.6 der Haupteintrag der App; vorher *Note4ALL Online*) öffnet die Online-Ansicht.
Sie zeigt deine Joplin-Notizen wie ein Datei-Explorer, auf dem
Server direkt aus deinem Sync-Ordner aufbereitet: Notizbücher | Unter-Notizbücher und Notizen des gewählten
Notizbuchs | die Notiz. Ansehen ändert nichts; geschrieben wird, was du bewusst tust: eine Notiz bearbeiten
(formatiert oder als Markdown, siehe [Bearbeiten](#bearbeiten-in-der-online-ansicht)), anlegen, verschieben,
umbenennen, Tags, Anhänge, Papierkorb (siehe [Ordnen](#ordnen-in-der-online-ansicht-05) unten). Im Browser bleibt nichts liegen (keine Datenbank, kein Cache, kein Service
Worker); das passt für fremde Geräte und sehr große Sammlungen. Es funktioniert mit jedem Joplin, das mit deiner
Nextcloud synchronisiert (Desktop, Mobil, die Web-App).

| <img src="screenshots/30-online-view-de.png" alt="Notizbücher, Unter-Notizbücher und Notizen, die Notiz" width="420"><br>Drei Ebenen | <img src="screenshots/31-online-tags-de.png" alt="Tag-Filter über alle Notizbücher, Kontextmenü" width="420"><br>Tag-Filter, Kontextmenü |
|---|---|
| <img src="screenshots/32-online-search-de.png" alt="Suche in Titel, Text und Tags" width="420"><br>Suche: Titel, Text, Tags | <img src="screenshots/33-online-mobile-de.png" alt="Auf dem Handy: eine Ebene nach der anderen" width="420"><br>Auf dem Handy |
| <img src="screenshots/34-online-note-image-de.png" alt="Eine Notiz mit Bild" width="420"><br>Eine Notiz mit Bild | |

- **Hilfe:** Ein kleines (i) neben jeder Hauptfunktion (Bearbeiten, Automatisch speichern, Seitenverlauf, Verweise,
  Verschieben, Umbenennen, Papierkorb, Tags, Anhänge und Fotodaten, Kartendienst, Teilen, das Menü *Mehr*, Ansicht) öffnet eine kurze
  Erklärung mit Link auf den passenden Abschnitt der [Anleitung](docs/guide.de.md) (Deutsch, Englisch oder Spanisch,
  nach deiner Nextcloud-Sprache). Geht mit der Tastatur (Escape schließt) und auf dem Handy. Siehe
  [Hilfe-Knöpfe](docs/guide.de.md#help-icons).
- **Sprachen:** Englisch, Deutsch (`de` sagt *du*, `de_DE` sagt *Sie*, wie in Nextcloud) und Spanisch. Die spanischen
  Texte sind eine **maschinelle Übersetzung**; Korrekturen sind willkommen.
- **Aussehen:** der notDIRK-Stil in hell und dunkel (dunkler Kopf mit Logo, cyanfarbene Knöpfe, Kontrast nach WCAG AA
  geprüft); die Schriften Montserrat und Roboto Mono liefert die App mit (SIL OFL 1.1), nichts wird von außen geladen.
- **Wie in Joplin:** Notizbuch-Symbole (Emoji; Bilder), Aufgaben (Kästchen, erledigte durchgestrichen, offene mit
  Fälligkeit in Rot), Tags als farbige Chips (Joplin kennt keine Tag-Farben: die Farbe ergibt sich aus dem Namen),
  📎 für Notizen mit Anhängen, Konfliktkopien markiert. Farben, Emoji, Reihenfolge und ★ Favoriten des Plugins
  [Notebook Multitool](https://github.com/notDIRK/joplin-plugin-notebook-multitool) werden gezeigt, ebenso seine
  Unterseiten (Notizen unter Notizen).
- **Finden:** Suche in Titel, Text und Tag-Namen; `#tag` im Suchfeld grenzt auf einen Tag ein. Ein Klick auf Tags
  baut einen Filter über alle Notizbücher: einschließen oder ausschließen (`nicht #x`), alle davon oder eines davon.
- **Deine Ansicht:** Trenner ziehen (oder mit den Pfeiltasten darauf), Spalten einklappen, Notizbücher, Notizen oder
  Tags ausblenden (Rechtsklick oder Kontextmenü-Taste); auf dem Handy eine Ebene nach der anderen mit *Zurück*. Diese
  Einstellungen liegen als deine Nextcloud-Benutzereinstellungen auf dem Server, nie im Browser und nie in deinen
  Joplin-Daten.
- **Sync-Ordner:** `Joplin/` in deinen Dateien, derselbe Ordner wie bei der Sync-Voreinstellung der Web-App. Einen
  anderen Ordner (zum Beispiel `Dokumente/Joplin` oder einen mit dir geteilten Ordner) stellst du unter
  *Persönliche Einstellungen → Note4ALL* ein. Mit dir geteilte Ordner, Gruppenordner und externe Speicher
  funktionieren, soweit du sie lesen darfst.
- **Erster Aufruf:** Der Server liest den Sync-Ordner einmal und legt einen Index an (Titel, Notizbücher, Zeiten,
  Tags und die Notiztexte für die Suche), in den App-Daten auf dem Server. Bei einer großen Sammlung geschieht das in Schritten und
  als Hintergrundjob; die Seite zeigt den Fortschritt. Danach werden nur geänderte Dateien neu gelesen.
- **In Joplin öffnen:** Jede Notiz hat einen Knopf *In Joplin öffnen* (`joplin://x-callback-url/openNote?id=…`). Er
  öffnet die Notiz in der auf diesem Gerät installierten Joplin-App, sobald die Notiz dort synchronisiert ist. Der
  Browser fragt beim ersten Mal, ob er Joplin öffnen darf. Geprüft mit Joplin Desktop 3.7 unter Linux
  (`tests/online/check-joplin-open.js`); Android und iOS nicht geprüft.
- **Als Text gezeigt, nicht dargestellt:** Mathematik (KaTeX), Mermaid-Diagramme, Plugin-Syntax. Notizen mit
  Joplins Ende-zu-Ende-Verschlüsselung zeigen einen Hinweis (der Schlüssel bleibt in deinen Joplin-Apps). Anhänge:
  Bilder in der Notiz; SVG, PDF und andere Dateien als Download. Von anderen Seiten verlinkte Bilder werden nicht
  geladen; sie werden zu Links.
- **Große Notizen:** Markdown über 256 KB (HTML über 2 MB) wird als reiner Text gezeigt. Bis 4 MB hat der Hinweis
  einen Knopf *Formatiert anzeigen*: Er formatiert die Notiz einmal, auf Wunsch, mit denselben Grenzen; bräuchte das
  zu lange oder zu viel Speicher, bleibt es beim reinen Text („zu komplex“). Je Benutzer eine solche Anfrage zur Zeit.
- **Lesen ändert nichts:** Anzeigen, Suchen und Filtern ändern nie eine Datei in deinem Sync-Ordner (geprüft:
  Dateien und Nextclouds Datei-Cache sind vorher und nachher gleich).
- **[Verweise zwischen Notizen](docs/guide.de.md#backlinks) (0.5):** Unter einer Notiz zeigt *Verlinkt von (n)* die Notizen, die auf sie verweisen
  (Titel und Notizbuch; nur Notizen, die du sehen darfst: keine Konfliktkopien, nichts aus dem Papierkorb oder von dir
  Ausgeblendetes). Die erste Spalte hat einen Abschnitt *Verweise*: *Verweise auf diese Notiz (n)* (die Notizen, die auf die
  offene Notiz verweisen) und *Ohne Verweise* (Notizen ohne Verweis zu oder von einer anderen Notiz). Im Suchfeld
  findet `link:"Kickoff Nordlicht"` (oder `link:wort`, oder `link:<Notiz-ID>`) die Notizen, die auf eine solche Notiz
  verweisen; das lässt sich mit Wörtern und `#tag` kombinieren. Bei großen Notizen (über 256 KB) werden die Verweise
  aus der ganzen Datei gelesen; ein Index aus 0.4 holt sie bei der nächsten Änderung im Sync-Ordner nach.
- **[Seitenverlauf](docs/guide.de.md#history) (0.5):** *Seitenverlauf* neben *Link kopieren* zeigt die früheren Fassungen, die Nextcloud von der
  Notizdatei aufhebt (Nextcloud-App *Versionen*: Jeder Upload einer Joplin-App und jedes Speichern in der
  Online-Ansicht hinterlässt eine; Nextcloud dünnt sie mit der Zeit aus). Eine Fassung wählen zeigt ihre Änderungen
  gegenüber jetzt (+ seit damals hinzugekommen, − seitdem entfernt, auch am Zeichen erkennbar) oder die ganze
  Fassung. *Als neue Fassung wiederherstellen* speichert Titel und Text von damals als neue, aktuelle Fassung über
  denselben geprüften Schreibweg wie das Bearbeiten: Der jetzige Text geht nicht verloren, er wird eine Fassung im
  Verlauf; wurde die Notiz inzwischen geändert, wird nichts überschrieben und der alte Text wird eine eigene Notiz.
  Oder *Als neue Notiz* wählen statt *In diese Notiz übernehmen* (ihr Titel trägt Datum und Uhrzeit der Fassung). Wiederherstellen braucht eingeschaltetes Bearbeiten; es holt
  nur Titel und Text zurück (Notizbuch, Tags, Anhänge bleiben wie jetzt); HTML-Fassungen und verschlüsselte Notizen
  lassen sich nicht wiederherstellen. Ohne die App *Versionen* sagt der Seitenverlauf das (ebenso die
  Bearbeiten-Ansicht und die Admin-Seite).
- **Notiz bearbeiten (0.4, formatiert seit 0.5):** Wo Bearbeiten erlaubt ist, öffnet eine Notiz gleich im Editor und
  ändert Titel und Text dieser Notiz. Siehe [Bearbeiten](#bearbeiten-in-der-online-ansicht) unten und die [Anleitung](docs/guide.de.md#edit).
- **Auf dem Startbildschirm (0.4):** Auf dem Handy öffnet *Zum Startbildschirm hinzufügen* (Android: Chrome-Menü;
  iPhone: Teilen-Menü von Safari) die Online-Ansicht in einem eigenen Fenster wie eine App. Siehe
  [Startbildschirm](#startbildschirm-web-app).
- Sie läuft unter der Nextcloud-Adresse mit deiner Nextcloud-Anmeldung (auch mit Zwei-Faktor-Anmeldung), nie unter
  der Notizadresse. Sicherheit: siehe [Sicherheit](#sicherheit) und [SECURITY.md](SECURITY.md).

Für Admins: Der Index liegt im App-Datenordner der Nextcloud (`appdata_<instanz>/note4all/online/`, zwei Dateien
je Benutzer, benannt nach einem Hash der Benutzer-ID: Titel und Aufbau sowie die Notiztexte für die Volltextsuche,
unverschlüsselt) und wird beim Löschen des Benutzers oder beim Wechsel des Sync-Ordners entfernt. Gelesen wird über
Nextclouds Datei-API (Dateisperren, Speicher-Wrapper, das Lese-Ereignis des Audit-Logs). Mit Dateisperren in der
Datenbank (ohne Redis) dauert der erste Index einer großen Sammlung einige Minuten (siehe Prüfen, Messwerte);
`memcache.locking` mit Redis, wie von Nextcloud empfohlen, macht ihn deutlich schneller.
`occ config:app:set note4all online_index_step --value=<n>` begrenzt, wie viele Dateien eine Anfrage liest
(Standard 1000; das Zeitbudget je Anfrage ist 1,5 s). Auf einem Server mit Xdebug im Entwicklungsmodus
(`xdebug.max_nesting_level`) wird eine tief verschachtelte Notiz mit dem Hinweis als reiner Text gezeigt statt
formatiert; ohne Xdebug kommt das nicht vor.

### Netzansicht und Mindmap (0.6)

<img src="screenshots/70-network-view-de.png" alt="Die Netzansicht: Notizen als Punkte, Verweise als Pfeile, gefärbt nach Notizbuch; die Nachbarn der Notiz unter dem Mauszeiger hervorgehoben" width="720">

*⋯ → In der Netzansicht zeigen* (oder der Knopf *Netzansicht* in der Leseansicht) zeigt die Verweise einer Notiz als
Netz: die mit ihr verlinkten Notizen ein oder zwei Verweisschritte weit, alle Notizen ihres Notizbuchs oder alle
Notizen. Die Farben sind die Notizbücher, die Größe eines Punkts die Zahl seiner Verweise, ein Pfeil zeigt von der
verlinkenden zur verlinkten Notiz. Auf eine Notiz zeigen hebt ihre Nachbarn hervor, ein Klick öffnet sie; zoomen,
verschieben, einpassen, Pfeiltasten und Enter, dazu *Als Liste* für Screenreader. *Mindmap* (auch *Als Mindmap zeigen*
im Menü eines Notizbuchs) zeigt ein Notizbuch als Baum aus Unter-Notizbüchern und Notizen, der sich auf- und zuklappen
lässt. Ein guter Begleiter für die Zettelkasten-Methode ([Notizen verknüpfen](docs/guide.de.md#link-notes)): Du siehst,
wo sich deine Notizen ballen und welche noch allein stehen.

Nur lesend: Der Server (`online/api/graph`) schickt Titel, Notizbücher und Verweise aus seinem Index, nie den Text
einer Notiz, und lässt weg, was die Listen ausblenden (Ausgeblendetes, Konfliktkopien, Papierkorb), sowie
verschlüsselte Notizen. Höchstens 2000 Notizen und 10 000 Verweise auf einmal (rund um eine Notiz die nächsten, sonst die zuletzt geänderten; die Statuszeile
sagt es dann); ihr Skript lädt erst, wenn du sie öffnest. Einzelheiten: [Anleitung](docs/guide.de.md#network-view).

### Ordnen in der Online-Ansicht (0.5)

All das braucht das vom Admin eingeschaltete Bearbeiten, wirkt nur im eigenen Sync-Ordner, wird für ein Sync-Ziel mit
Ende-zu-Ende-Verschlüsselung abgelehnt und nutzt dasselbe geprüfte Schreiben wie das Bearbeiten (Versionsprüfung unter
der Dateisperre, Zurücklesen, eine neue Datei ersetzt nie eine vorhandene). Deine Joplin-Apps übernehmen jede Änderung
beim nächsten Sync. Schritt für Schritt: die [Anleitung](docs/guide.de.md).

- **[Anlegen](docs/guide.de.md#create):** *+ Neu* → *Neue Notiz*, *Neues Notizbuch …*, *Neues Unter-Notizbuch*; eine neue
  Notiz entsteht beim ersten Speichern.
- **[Verschieben](docs/guide.de.md#move):** *Mehr → Verschieben …*, das Notizbuch-Menü (*⋯ Notizbuch-Aktionen*) oder Ziehen
  auf ein Notizbuch (nur mit Maus). Die Meldung bietet *Rückgängig* an (auch Strg+Z).
- **[Notizbuch umbenennen](docs/guide.de.md#rename):** *⋯ Notizbuch-Aktionen → Umbenennen …*, mit *Rückgängig*; ein
  inzwischen woanders geänderter Name wird nie überschrieben.
- **[Tags](docs/guide.de.md#tags-edit):** *＋ Tag* unter dem Titel: hinzufügen, neu anlegen, entfernen (der Tag bleibt für
  andere Notizen).
- **[Anhänge](docs/guide.de.md#attachments-upload):** *Anhang* über der Notiz, *Datei anhängen* im Editor, einen Screenshot
  einfügen (Strg+V) oder Dateien in den Text ziehen; *Foto aufnehmen* / *Aus Fotos* auf dem Handy. Höchstens 20 MiB je
  Datei, der Typ wird aus den Bytes gelesen, HTML und SVG werden abgelehnt (Tipp: als PDF speichern). *Bilddaten
  behalten* (Standard an, gemerkt): aus entfernt Exif/GPS/XMP aus JPEG, PNG, WebP und GIF vor dem Schreiben.
- **[Papierkorb](docs/guide.de.md#trash):** *In den Papierkorb …* legt eine Notiz oder ein Notizbuch mit allem darin in
  Joplins Papierkorb; die Ansicht *Papierkorb* stellt es wieder her (was zusammen hineinging, ist ein Eintrag).
  Nichts wird endgültig gelöscht: Nur Joplin leert seinen Papierkorb.
- **[Kartenlinks](docs/guide.de.md#map-links):** unter Fotos mit Ort; standardmäßig OpenStreetMap, sonst Google Maps, Apple
  Karten oder Nextcloud Maps; die Koordinaten gehen erst beim Klick dorthin.
- **[Mehrfachauswahl, Ziehen, Sortieren](docs/guide.de.md#navigation) (0.6):** Strg/Umschalt+Klick, Strg+A,
  Umschalt+Pfeiltasten; die Auswahl auf einmal verschieben oder in den Papierkorb legen (mit *Rückgängig*); *in* ein
  Notizbuch ziehen oder *zwischen* zwei (eigene Reihenfolge, das `o` des Multitool), A–Z / Z–A; Bereiche Notizbücher ·
  Verweise · Tags · Ausgeblendet mit Trennlinien.
- **[Favoriten, Anheften, Symbole, Farben](docs/guide.de.md#marks) (0.6):** Das Symbol ist Joplins eigenes
  Notizbuch-`icon` (Joplin Desktop zeigt es); Farbe, Reihenfolge und Favorit kommen in den `user_data`-Eintrag des
  Notebook Multitool, das Anheften in einen eigenen Eintrag `pin` derselben Plugin-ID; Daten anderer Plugins bleiben
  Byte für Byte gleich.
- **[Schnellnotiz](docs/guide.de.md#quick-note) (0.6):** Alt+N oder *Schnellnotiz* im Seitenkopf, ins
  Standard-Notizbuch (*Aa Ansicht*), sonst in ein Notizbuch *Schnellnotizen*.
- **[Zuletzt bearbeitet](docs/guide.de.md#recent)**, **[Ansicht](docs/guide.de.md#view-settings)** (Zeilenabstand, Schriftgröße,
  Schriftart, Breite; nur die Anzeige) und **[Tastenkürzel](docs/guide.de.md#shortcuts)**.
- **[An Note4ALL teilen](docs/guide.de.md#share-target):** Liegt die Online-Ansicht auf einem Android-Startbildschirm, öffnet
  *Teilen → Note4ALL* eine ausgefüllte neue Notiz (gespeichert erst, wenn du speicherst); das Symbol hat die
  Verknüpfung *New note*.
- **[Testfunktionen](docs/guide.de.md#test-features):** ein Admin-Schalter *Testfunktionen erlauben* und eine Zustimmung je
  Benutzer; mit *Test* gekennzeichnet, ohne Zusage. Als Erstes: *Mehr → Exportieren …* (eine Notiz als ZIP in
  Markdown).

### Bearbeiten in der Online-Ansicht

**Ziel:** Titel und Markdown-Text einer einzelnen Notiz auf dem Server ändern, ohne Joplin-App und ohne Kopie deiner
Notizen im Browser. Der Server schreibt nur die Datei dieser Notiz (`<id>.md`) in deinem eigenen Sync-Ordner; deine
Joplin-Apps übernehmen die Änderung beim nächsten Sync wie eine Änderung von einem anderen Gerät (die Notiz bekommt
eine neuere `updated_time`; alle anderen Eigenschaften bleiben Byte für Byte gleich).

**In der Seite:** Öffnet eine Notiz im Editor, lädt er Titel und Text genau dieser Notiz vom Server (vorher wird nichts geladen). Ein
Titelfeld, der Text im [formatierten Editor](docs/guide.de.md#editor) oder als Markdown und ein Kasten *Was beim Bearbeiten passiert* mit Ziel, Schutz und Grenzen. Über
dem Text sitzt ein Schalter *Automatisch speichern* (0.5, Standard an, gemerkt für dein Konto auf allen Geräten):
- **An:** etwa 2 s nach der letzten Eingabe (höchstens alle 5 s, nie je Taste), beim Wechsel zu einer anderen Notiz,
  bei *Zurück* und beim Verlassen der Seite schreibt der Server die Notiz (dieselben Prüfungen wie bei *Speichern*:
  nur, wenn sie seit dem Öffnen bzw. dem letzten automatischen Speichern unverändert ist, mit Zurücklesen). Die Leiste
  zeigt *Speichert …*, *Gespeichert · vor 3 s* oder *Ungespeichert*. „Joplin
  synchronisiert gerade“ wird still wiederholt. **Inzwischen woanders geändert:** Automatisch speichern hält an
  (*Angehalten – nicht gespeichert*), nichts wird geschrieben und keine Kopie angelegt, bis du *Meine Fassung als
  Kopie speichern* oder *Neuere Fassung laden* wählst (deine Änderungen gehen dann verloren). Eine geleerte Notiz
  oder eine, die mehr als die Hälfte eines längeren Textes verloren hat, wird nicht automatisch gespeichert:
  *Trotzdem speichern* bestätigt es (sonst käme ein Versehen wie Strg+A, Entf auf alle Geräte). Strg+S speichert
  sofort. Jeder Zwischenstand kommt beim nächsten Sync auf deine Joplin-Geräte, auch halbe Sätze.
- **Aus:** wie in 0.4, *Speichern* und *Abbrechen* oben (auch auf dem Handy, über der Tastatur), ein Hinweis
  „Ungespeicherte Änderungen“; wer mit ungespeicherten Änderungen weggeht (*Abbrechen*, *Zurück*, andere Notiz),
  wird gefragt: *Speichern* / *Verwerfen* / *Abbrechen*; beim Schließen des Tabs kommt die Standardfrage des
  Browsers. Nach *Speichern*:
- *Gespeichert – erscheint in Joplin nach dem nächsten Sync.* Erst nachdem der Server die Datei geschrieben,
  zurückgelesen und geprüft hat; die Notiz wird danach neu vom Server gezeigt.
- *Woanders geändert:* Dein Text wurde als Kopie gespeichert (Link dorthin), die neuere Fassung wird gezeigt, nichts
  überschrieben.
- *Joplin synchronisiert gerade:* nichts geschrieben, der Text bleibt im Feld, *Noch einmal speichern*.
- *Speichern nicht bestätigt* oder ein Fehler: Der Text bleibt im Feld, nichts wird als gespeichert gemeldet.
- Nicht bearbeitbar (verschlüsselte Notiz oder Ende-zu-Ende-verschlüsseltes Sync-Ziel, HTML-Notiz, gesperrte Notiz,
  im Papierkorb, über 1 MB, nur lesbar freigegebener Ordner, vom Admin abgeschaltet): Der Knopf ist aus, der Grund
  steht in einer Zeile daneben.
Der Text steht beim Bearbeiten nur im Arbeitsspeicher der Seite (kein Entwurfsspeicher: ungespeicherter Text ist weg,
wenn der Tab zugeht; mit Automatisch speichern versucht die Seite ihn noch zu senden, wenn der Tab verdeckt oder
geschlossen wird). Auf geteilten Links gibt es keinen Editor.

**Formatierter Editor (0.5):** Der Editor zeigt die Notiz formatiert wie in einer Textverarbeitung (Umschalter
*Formatiert* / *Markdown* jederzeit; bleibt für dein Konto gespeichert). Werkzeugleiste und Kürzel wie in OneNote
(Strg+1 Aufgabe / abhaken, Strg+Alt+1–3 Überschriften, Strg+B/I/U, Strg+K Link), Kästchen abhaken, Bildgröße am
Griff (gespeichert als Joplins HTML-Bildtag mit `width="N"`), Tabellen. *Ansicht* stellt Zeilenabstand, Schriftgröße,
Schriftart und Textbreite für Lesen und Bearbeiten ein (nur die Anzeige; die Notiz ändert sich nicht). **Ziel:** Die
Notiz bleibt Joplin-Markdown, und nur was du änderst, ändert sich. Jeder Block, den du nicht anfasst, wird Byte für
Byte zurückgeschrieben; ein Block, den der Editor nicht ohne Änderung zeigen kann (Formeln, Mermaid-Diagramme, HTML,
Kopfdaten, Fußnoten und Referenzlinks, seltenes Markdown), ist ein *geschützter Teil*: Vorschau mit gestricheltem
Rahmen und *Quelle bearbeiten*; eine Notiz, die beim Öffnen nicht Byte für Byte zurückkommt, öffnet im
Markdown-Modus mit Hinweis. **Grenzen:** Ein geänderter Block wird im Markdown-Stil des Editors geschrieben (z. B.
Aufzählung mit `-`, aufgefüllte Tabellenzellen); fremde Bilder in einer Notiz werden nicht geladen (nur ihre eigenen
Anhänge). Der Editor (etwa 640 KB, 210 KB komprimiert) lädt erst, wenn eine Notiz im Editor öffnet; fremder Code und Lizenzen:
`online/editor.js.LICENSES.txt`, Bau: `editor-build/` (reproduzierbar, feste Versionen, keine Installationsskripte).

| <img src="screenshots/39-edit-de.png" alt="Bearbeiten: die Leiste mit Automatisch speichern, der Titel und der Text" width="420"><br>Bearbeiten | <img src="screenshots/40-edit-saved-de.png" alt="Gespeichert – erscheint in Joplin nach dem nächsten Sync" width="420"><br>Gespeichert |
|---|---|
| <img src="screenshots/41-edit-conflict-de.png" alt="Die Notiz wurde woanders geändert: deine Fassung als Kopie gespeichert, die neuere Fassung angezeigt" width="420"><br>Woanders geändert: eine Kopie, nichts überschrieben | <img src="screenshots/42-edit-phone-de.png" alt="Bearbeiten auf dem Handy, von selbst gespeichert" width="420"><br>Auf dem Handy |

**Schützt vor:**
- *Überschreiben fremder Änderungen:* Direkt vor dem Schreiben vergleicht der Server die Datei mit der geöffneten
  Fassung (Nextclouds ETag **und** ein SHA-256 der Bytes, damit zählt auch eine Änderung auf der Platte, die Nextcloud
  noch nicht kennt). Inzwischen geändert (auch gelöscht oder in den Papierkorb verschoben): Nichts wird überschrieben,
  dein Text wird als **neue Notiz** „… (Kopie aus der Online-Ansicht)“ im selben Notizbuch gespeichert (ist
  die Notizdatei weg, in dem Notizbuch, das der Index zuletzt kannte; liegt dieses Notizbuch im Papierkorb, auf
  oberster Ebene; eine Kopie liegt nie im Papierkorb und ist nie gesperrt). Zusammenführen von Hand. Speichern für eine
  Notiz, die es nie gab (keine Datei, nicht im Index), wird abgelehnt (404).
- *Schreiben, während Joplin synchronisiert:* eine aktive Sperrdatei eines älteren Joplin-Clients in `locks/` (Sync-
  oder Exklusiv-Sperre) oder Nextclouds eigene Dateisperre: „beschäftigt“, nichts geschrieben, dein Text bleibt
  in der Seite.
- *Klartext in einem verschlüsselten Sync-Ziel:* Ist Joplins Ende-zu-Ende-Verschlüsselung an, ein Hauptschlüssel
  eingerichtet oder fehlt der E2EE-Eintrag in `info.json` ganz, ist Bearbeiten ganz aus (im Zweifel aus); verschlüsselte Notizen, HTML-Notizen, gesperrte Notizen, Notizen im Papierkorb und
  Notizen über 1 MiB sind nicht bearbeitbar; nur lesbar freigegebene Ordner zählen (Nextclouds Rechte).
- *Zwei Benutzer speichern gleichzeitig:* Zwei Speichervorgänge derselben Notizdatei laufen nie gleichzeitig, auch
  nicht von zwei Benutzern mit schreibbarer Freigabe auf denselben Sync-Ordner (die Sperre des Servers gilt je Datei);
  der zweite bekommt „beschäftigt“ oder eine Kopie. Nicht abgedeckt: dieselben Dateien über zwei getrennte
  Einbindungen (z. B. bindet jeder Benutzer dieselbe SMB-Freigabe mit eigenen Zugangsdaten ein).
- *Sonst:* nur der angemeldete Besitzer, nur der eigene Sync-Ordner (kein Parameter für Benutzer oder Pfad),
  Nextclouds CSRF-Token, eigener Header und gleiche Herkunft nötig; nie auf der Notizadresse und nie auf geteilten
  Links (`/s/…` bleibt nur lesbar). Jedes Schreiben wird zurückgelesen und geprüft, bevor „gespeichert“ gemeldet wird.
  Admins können Bearbeiten abschalten (*Verwaltungseinstellungen → Note4ALL → Bearbeiten in der Online-Ansicht*,
  Standard an; oder `occ config:app:set note4all edit_enabled --value=no`).

**Schützt nicht vor:**
- *Änderungen an Nextcloud vorbei:* Vom Prüfen bis zum Schreiben hält Note4ALL die Dateisperre von Nextcloud; ein
  Joplin-Upload derselben Notiz in diesem Moment bekommt „gesperrt“ und kommt mit Joplins nächstem Sync wieder
  (geprüft mit einem echten WebDAV-Upload, `tests/online/check-filelock.sh`). Nicht abgedeckt sind Dateien, die an
  Nextcloud vorbei geändert werden, etwa direkt auf einem externen Speicher, oder dieselben Dateien über zwei getrennte
  Einbindungen: Eine solche Änderung im Moment des Speicherns wird überschrieben; ihre Fassung bleibt dann in den
  Dateiversionen von Nextcloud (App *Versionen*, standardmäßig an; hat ein Admin sie abgeschaltet, fehlt dieses Netz)
  und in dieser Joplin-App.
- *Zwei Fassungen zum Zusammenführen:* Eine Konfliktkopie ist eine zweite Notiz; nichts wird automatisch
  zusammengeführt. Schlagwörter werden nicht kopiert.
- *Einer Joplin-App mit eigener, nicht synchronisierter Änderung derselben Notiz:* Joplin legt dann beim nächsten Sync
  selbst eine Konfliktnotiz an (Joplins normales Verhalten).
- Geprüft mit Joplins Dateiformat der Version 3.7, dem eigenen Parser der App und einem echten Joplin-Client
  (`tests/online/check-joplin-sync.sh`: die Terminal-App 3.7 übernimmt die Änderung, legt ihre eigene Konfliktnotiz an,
  bekommt eine Konfliktkopie als normale Notiz, ein zweiter Client bekommt dasselbe, E2EE wird abgelehnt; auf Wunsch,
  Pflicht vor jedem Release). **Nicht geprüft:** ein Schreiben des Servers und ein Joplin-Sync in derselben Sekunde
  (Joplins WebDAV-Delta sieht ganze Sekunden; der Test wartet über eine Sekunde) und eine Serveruhr, die von der der
  Clients abweicht (die Regel alt + 1 ms deckt nur eine Serveruhr ab, die hinter der Datei liegt).

### Startbildschirm (Web-App)

<p><img src="screenshots/43-home-screen-de.png" alt="Der einmalige Hinweis Zum Startbildschirm hinzufügen, mit den Schritten für Android und iPhone" width="560"></p>

Die Online-Ansicht hat ein Web-App-Manifest (`online/manifest.webmanifest`: Name *Note4ALL Online*, öffnet die
Online-Ansicht in einem eigenen Fenster, Symbole aus dem App-Logo in 192 und 512 px, auch maskierbar, dazu ein
apple-touch-icon). Auf dem Handy zeigt die Seite einmal einen kleinen Hinweis *Zum Startbildschirm hinzufügen*
(zu mit ✕ oder nach 20 s von selbst); dass er gezeigt wurde, wird als deine Nextcloud-Benutzereinstellung gespeichert,
nicht im Browser.

- **Kein Service Worker, nichts offline:** Ohne Netz zeigt das Handy seine normale Fehlerseite. Von deinen Notizen
  wird nichts auf dem Handy gespeichert, auch nicht durch das Symbol auf dem Startbildschirm.
- **Chrome / Android:** installiert aus dem Menü ohne Service Worker seit Chrome 108 (Android) und 112 (Desktop)
  ([Kriterien von Chrome](https://developer.chrome.com/blog/update-install-criteria)); geprüft in Headless-Chromium:
  keine Installierbarkeits-Fehler. Chromes eigenes automatisches Installations-Banner verlangt weiter einen Service
  Worker und erscheint deshalb nicht; der Hinweis der Seite erklärt stattdessen den Weg über das Menü. HTTPS ist
  nötig (wie für Nextcloud ohnehin).
- **iPhone / iPad (Safari):** *Teilen → Zum Home-Bildschirm* geht mit jeder Seite; das Manifest liefert Name und
  Fenstermodus, das apple-touch-icon das Symbol. **Nicht auf einem echten Gerät getestet.** Eine App auf dem
  Startbildschirm hat unter Umständen eigene Cookies; dann musst du dich dort einmal bei Nextcloud anmelden (ungeprüft).
- Eine abgelaufene Sitzung zeigt in diesem Fenster die Nextcloud-Anmeldung.

## Teilen per Link

Aus der Online-Ansicht teilst du eine **Notiz**, ein **Notizbuch** (wahlweise mit seinen Unter-Notizbüchern) oder
einen **Tag** (alle Notizen mit diesem Tag, auch solche, die du später damit versiehst) als öffentlichen Link **nur
zum Lesen**. Rechtsklick auf den Eintrag (oder Kontextmenü-Taste) und *Teilen …*; der Dialog zeigt, wie viele
Notizen sichtbar werden.

- **Empfänger** brauchen weder Konto noch App: Der Link öffnet eine schlichte Seite mit der Liste der geteilten
  Notizen und der Notiz, auf dem Handy eins nach dem anderen. Die Seite enthält überhaupt kein JavaScript und wird auf
  dem Server mit dem Sanitizer der Online-Ansicht aufbereitet; Anhänge (Bilder eingebettet) zeigt sie nur von
  geteilten Notizen. Ein Link in einer Notiz auf eine nicht geteilte Notiz erscheint als „(nicht geteilte Notiz)“,
  ohne deren Titel. Ist eine Notizadresse eingerichtet, laufen die Links über sie.
- **Passwort:** freiwillig oder vom Admin vorgeschrieben (Voreinstellung). Der Empfänger gibt es einmal je Browser
  ein; es gilt bis zu 12 Stunden. Nach 10 falschen Passwörtern ist der Link 15 Minuten gesperrt.
- **Ablauf:** Jeder Link endet, nach einer Zahl von Tagen, die du wählst (Vorgabe und Höchstwert setzt der Admin).
  Du kannst ihn verlängern, das Passwort ändern, deinen Anzeigenamen zeigen oder verbergen, den Link deaktivieren und
  wieder aktivieren, einen neuen Link erzeugen (der alte gilt dann nicht mehr) oder ihn endgültig widerrufen. Ein
  Zähler zeigt, wie oft er geöffnet wurde (keine IP-Adressen). Deine Links: Filter *Geteilt* oben in der ersten
  Spalte; geteilte Einträge tragen ein Personen-Symbol.
- **[Standortdaten](docs/guide.de.md#share-location):** Je Link ist *Standortdaten mitteilen* zunächst aus (auch für Links von vor 0.5). Dann werden
  Fotos (JPEG, PNG, WebP, GIF) ohne EXIF-/GPS-/XMP-Daten ausgeliefert (eine bereinigte Kopie; das Original bleibt
  unverändert); Bilder, die sich nicht sicher bereinigen lassen (TIFF, HEIC, AVIF, …), und **Videos** (MP4, MOV, 3GP,
  M4A, WebM, AVI) werden gar nicht ausgeliefert, weil Handys den Ort hineinschreiben. An: alles wie gespeichert.
  Bereinigt werden nur Bilder: PDFs, Office-Dokumente, ZIP-Archive und alle anderen Dateien werden immer wie
  gespeichert ausgeliefert, mit allem, was in ihnen steckt. Eine bereinigte Kopie entsteht einmal je Dateiversion und
  Link (App-Daten, höchstens 64 MiB je Link, 512 MiB insgesamt, gelöscht mit dem Link, spätestens nach 7 Tagen).
- **Verweise zwischen Notizen:** *Verlinkt von* unter einer geteilten Notiz nennt nur Notizen aus demselben Link;
  kein Titel einer Notiz außerhalb wird gezeigt.
- **Nie geteilt:** Tags und Notebook-Multitool-Marken der Notizen, Notizen und Notizbücher, die du in der
  Online-Ansicht ausgeblendet hast (auch wenn du sie erst später ausblendest), Notizen mit Joplins
  Ende-zu-Ende-Verschlüsselung, Konfliktkopien, der Papierkorb. Ein ungültiger Link (unbekannt, abgelaufen,
  deaktiviert, widerrufen, Eintrag weg) zeigt immer dieselbe Seite „nicht gültig“.


| <img src="screenshots/35-share-dialog-de.png" alt="Teilen-Dialog eines Notizbuchs: Unter-Notizbücher, was nie geteilt wird, Ablauf, Passwort, Anzeigename" width="420"><br>Der Teilen-Dialog | <img src="screenshots/36-share-link-de.png" alt="Der Link ist erstellt: kopieren, Abrufe, Link aktiv, neuer Link, endgültig widerrufen" width="420"><br>Der Link |
|---|---|
| <img src="screenshots/37-shared-password-de.png" alt="Der Empfänger gibt das Passwort ein" width="420"><br>Der Empfänger: Passwort | <img src="screenshots/38-shared-page-de.png" alt="Die geteilte Seite: Liste der geteilten Notizen und die Notiz, nur lesen" width="420"><br>Der Empfänger: die geteilte Seite |

**Für Admins:** *Verwaltungseinstellungen → Note4ALL*, Abschnitt *Teilen per Link* (auch für eine Gruppe, der du die
Note4ALL-Einstellung delegiert hast): an/aus (Voreinstellung **aus**), die Gruppen, die teilen dürfen (anfangs
keine), Passwort Pflicht (an), Standard- und Höchst-Ablauf (14 und 90 Tage; höchstens 90), ob Notizbücher und Tags
geteilt werden dürfen (ja), die Höchstzahl aktiver Links je Benutzer (100), die Zahl der Links und *Alle Links
löschen* (mit Bestätigung). Strengere Werte gelten sofort für bestehende Links: Solange ein Passwort Pflicht ist, ist
ein Link ohne Passwort nicht verfügbar, bis sein Besitzer eines setzt; ein kleinerer Höchst-Ablauf beendet Links zum
Zeitpunkt ihrer letzten Änderung plus neuem Höchstwert (der Besitzer kann sie wieder verlängern); die Übersicht des
Besitzers nennt den Grund. Beendete Links löscht ein täglicher Hintergrundjob 30 Tage nach ihrem Ende; die Links eines
Benutzers werden mit dem Benutzer gelöscht. Dieselben Werte gibt es als Schlüssel für
`occ config:app:set note4all share_*` (`share_enabled`, `share_groups`, `share_default_days`, `share_max_days`,
`share_password_required`, `share_folders`, `share_tags`, `share_max_per_user`).

**Zusätzlich gelten die Freigabe-Regeln von Nextcloud selbst** (*Verwaltungseinstellungen → Teilen*); die strengere
Regel gewinnt, sofort auch für bestehende Links, und der Note4ALL-Abschnitt für Admins zeigt die geltenden an. Ist
*Benutzern erlauben, Inhalte über Links und E-Mails zu teilen*
aus (oder Teilen ganz aus, oder der Benutzer in einer vom Teilen
ausgenommenen Gruppe), lässt sich kein Link anlegen und jeder Link zeigt „ungültig“. Verlangt Nextcloud für Links ein
Passwort, verlangt Note4ALL es auch (außer für die Gruppen, die Nextcloud davon ausnimmt); erzwingt es einen Ablauf,
gilt der kleinere Höchstwert. Liegt dein Sync-Ordner in einem Ordner, den jemand **ohne Recht zum Weiterteilen** mit
dir geteilt hat, kannst du keine Links anlegen, und deine bestehenden Links zeigen „ungültig“; deine Übersicht nennt
den Grund.

Grenzen:

- Nur öffentliche Links; kein Teilen an andere Nextcloud-Benutzer oder -Gruppen, und Empfänger können nur lesen.
- Notizen mit Ende-zu-Ende-Verschlüsselung lassen sich nicht teilen (der Server kann sie nicht lesen).
- **App entfernen:** Deaktivieren behält die Links (solange die App deaktiviert ist, antworten sie nicht; nach dem
  Aktivieren gelten sie wieder). Nextcloud führt beim Deaktivieren und beim Entfernen dieselben Aufräumschritte aus
  und unterscheidet beides nicht, deshalb bleiben die Links auch beim Entfernen: **Vor dem endgültigen Entfernen
  *Alle Links löschen* drücken**; danach bleibt höchstens die leere Tabelle.

## Aufbau

- `app/note4all/appinfo/` — `info.xml` (Navigationseintrag, Einstellungen), `routes.php` (`/` Einstieg,
  `/web/{path}`, `/dav/{path}`, `/handover`, `/revoke`, `/settings`)
- `lib/Service/Origins.php` — unter welcher Adresse die Anfrage kam und der Modus (Notizadresse, gemeinsamer Origin
  per Opt-in, nicht eingerichtet); `lib/Service/Tokens.php` — Einmalcodes der Übergabe und Tokens der Notizadresse
  (nur SHA-256, Tabelle `note4all_tokens`, `lib/Migration/`)
- `lib/Controller/HandoverController.php` — Übergabe an die Notizadresse (Code → HttpOnly-Cookie dort) und
  „überall abmelden“; `lib/Controller/SettingsController.php`, `lib/Settings/`, `templates/` — Admin- und
  persönliche Einstellungen; `lib/Listener/RevokeListener.php` — Passwortänderung, Benutzer gelöscht/deaktiviert
  beenden die Tokens
- `lib/Http/PageResponse.php` — Hinweisseiten und Übergabeseite (eigene strenge Policy, kein Referrer, nicht gespeichert)
- `lib/Controller/PageController.php` — Einstieg (Übergabeseite, Web-App oder Einrichtungshinweis, je Modus),
  liefert die Dateien der Web-App per PHP aus (nur Dateien der Liste des Builds, mit Typ und Cache-Headern) und
  füllt auf der Einstiegsseite `<meta name="nd-config">` (Benutzer, WebDAV-URL des Sync-Ordners, Durchgangs-URL,
  Kennzeichen gemeinsamer Origin) aus; unter der Nextcloud-Adresse entfernt sich bei gesetzter Notizadresse ein
  alter Service Worker der App selbst
- `lib/Http/WebAppFileResponse.php` — jede Antwort der App mit eigener Content Security Policy (wasm, Worker,
  Plugin-iframes) statt der von Nextcloud, beschränkt auf die Web-App und den Sync-Durchgang (siehe Sicherheit)
- `lib/Controller/DavController.php` — Sync-Durchgang `/apps/note4all/dav/`: ein minimales WebDAV nur für den
  Ordner `Joplin/` des Benutzers (GET, HEAD, PUT, DELETE, MKCOL, PROPFIND Tiefe 0/1); Uploads über eine temporäre Datei
- `bridge/bridge.js` — schickt die WebDAV-Anfragen der Web-App an den Sync-Ordner an den Durchgang (das Sync-Ziel
  bleibt die übliche WebDAV-URL von Nextcloud), entfernt Basic-Auth (Anmeldung ist das Cookie der Notizadresse bzw.
  beim gemeinsamen Origin die Nextcloud-Sitzung) und lehnt jede andere WebDAV-Anfrage ab; lädt die Seite neu, wenn
  der Durchgang ablehnt (Anmeldung beendet, Nextcloud-Anmeldung auf der Notizadresse); entfernt auf der Notizadresse
  Service Worker, die nicht die der App sind; zeigt beim gemeinsamen Origin den Warnhinweis
- `webapp-build/` — wie die Web-App aus dem Joplin-Quelltext gebaut wird (`build.sh`, Quell-Patches, die das
  Sync-Ziel vorbelegen, die Willkommensnotizen abschalten und dem Sync-Fortschritt eine feste Gesamtzahl geben,
  `notdirk.patch`), der festgelegte Build (`webapp.conf`: SHA-256, Upstream-Commit) und die
  Liste der Drittlizenzen; siehe `webapp-build/README.md`
- `fetch-webapp.sh` — lädt den festgelegten Web-App-Build und lehnt ihn ab, wenn SHA-256 oder Größe nicht stimmen
  (Ort: `WEBAPP_URL`), übernimmt die Dateien aus `webapp-files.txt`, setzt `__DEV__=false` und ruft
  `patches/replace-logos.sh`, `patches/rename-app.sh`, `patches/patch-sandbox-frame.sh`,
  `patches/patch-serviceworker.sh`, `patches/add-source-notice.sh` und `patches/pack-webapp.sh` auf
- `patches/add-source-notice.sh` — legt `source.html` (wo der Quelltext dieser Version liegt, Änderungen,
  Lizenzen) und `third-party-licenses.txt` in die Web-App und verlinkt sie unter Konfiguration > „More info“
- `release/` — App-Store-Release: `package.sh`, `sign-app.sh` (`occ integrity:sign-app`), `build-release.sh`,
  `verify-package.py`, `check-package-hardening.py` (das Archiv enthält die gehärtete App und die
  gepatchte Web-App: Rahmendokument, Service Worker, Logos, Richtlinie), `upload-appstore.sh`, `check-tag.sh`, `get-nextcloud.sh` + `occ-preflight.sh`,
  `publish-github.sh` (ein erneuter Lauf geht nur mit identischen Dateien weiter), `release.conf` (Lizenzangabe,
  Upstream-Quellarchiv am Release), das App-Zertifikat `note4all.crt`, `dry-run.sh` (Wegwerf-Schlüssel),
  `runner-test.sh` (Ubuntu-24.04-Runner + echtes `occ integrity:check-app`, Wegwerf-CA) und `install-test.sh`;
  ausgeführt von `.github/workflows/release.yml`
- `patches/patch-sandbox-frame.sh` — die Sandbox-Frames der Web-App (Notizansicht, Editoren, Anhang-Ansicht) laden
  ein eigenes Dokument `sandbox-frame.html` mit eigener Policy statt `srcdoc` (das die Policy der Seite erbt);
  das Hauptdokument braucht so weder Inline-Skript noch eval
- `patches/patch-serviceworker.sh` — der Service Worker der Web-App setzt die Policy der App auf jede Antwort, die
  er gibt; sein Cache enthält nur die Build-Dateien der Web-App und wird nur offline gelesen, und nur Einträge mit
  dem SHA-256 der Build-Datei
- `patches/pack-webapp.sh` — legt die Web-App komprimiert unter Namen ohne Dateityp ab (`index~html.n4a`), damit
  kein Webserver ihre Seiten direkt ausliefert (an der App und ihrer Policy vorbei); schreibt die Dateiliste mit SHA-256
- `patches/replace-logos.sh` — ersetzt die Joplin-Logodateien der Web-App (Favicon, Manifest-Icons,
  apple-touch-icon) durch das Note4ALL-Logo aus `images/` und entfernt das Joplin-Cloud-Logo, das das Bundle im
  Sync-Assistenten zeichnet
- `patches/rename-app.sh` — Note4ALL als App-Name im Browser und als installierte App (Manifest, Seitentitel,
  Name auf dem Startbildschirm); Namensnennung, Lizenzen und übersetzte Texte bleiben
- Online-Ansicht: `lib/Controller/OnlineController.php` (Routen `/online/`, `/online/api/tree`, `/online/api/notes`,
  `/online/note/{id}`, `/online/res/{id}`, `/online/api/prefs`), `online/online.js` (das eigene Skript der Seite),
  `lib/Http/OnlineResponse.php` (ihre Richtlinie, nie gespeichert), `lib/Online/` (`SyncItem` liest Joplins
  Sync-Dateien, `Index` + `IndexStore` den Index in den App-Daten, `Search`, `Marks`, `Renderer` mit `SafeParsedown`
  (mitgeliefertes Parsedown 1.7.4 mit Zeit- und Speicherbudget), `HtmlNormalizer` + `Sanitizer`),
  `lib/BackgroundJob/BuildOnlineIndex.php`, `lib/Service/OnlineSettings.php` + `lib/Settings/OnlinePersonal.php`
  (die Ordner-Einstellung), `lib/Listener/OnlineCleanupListener.php` und `lib/Migration/RemoveOnlineData.php` (Index
  wird mit dem Benutzer und mit der App entfernt)
- `deploy-test.sh` — `CONTAINER=<name>` (Pflicht): kopiert die App in einen Wegwerf-Testcontainer, aktiviert
  sie (mit ihren Datenbank-Migrationen) und leert den PHP-Opcache

## Sicherheit

Zusammenfassung und Bedrohungsmodell: [SECURITY.md](SECURITY.md) (englisch). Ein in die Web-App eingeschleustes
Skript (Fehler in der App oder ihrem Markdown-Renderer, eine Notiz, ein Plugin) darf nicht an den Rest deiner
Nextcloud kommen.

**Notizadresse (eigener Origin):** Die Web-App läuft unter einem zweiten Namen deiner Nextcloud. Die
Sitzungs-Cookies von Nextcloud gelten nur für ihren Host und erreichen sie nie; die Web-App meldet sich dort mit
eigenem Token an (Sitzungscookie `__Host-n4a_session`: HttpOnly, Secure, `SameSite=Strict`, ohne Domain), das nur
den Sync-Durchgang (deinen Ordner `Joplin/`) öffnet — kein WebDAV, OCS, Dateien oder andere App von Nextcloud nimmt
es an. Das Token entsteht aus einem Einmalcode (256 Bit, 60 s, per POST, beim ersten Versuch verbraucht, nur unter
der eingerichteten Nextcloud-Adresse an eine Browser-Anmeldung ausgestellt, gebunden an die Notizadresse und per
`Origin` des Browsers an diese Nextcloud-Adresse); es endet mit der Nextcloud-Anmeldung, aus der es stammt, mit der
Browser-Sitzung, nach 7 Tagen ohne Nutzung, nach 30 Tagen, mit „überall abmelden“, einer Passwortänderung oder
wenn der Benutzer deaktiviert/gelöscht oder die Notizadresse geändert wird. Anfragen mit doppeltem Anmelde-Cookie
(von einer anderen Seite untergeschoben) oder mit der Anmeldung eines anderen Kontos als dem der App lehnt der
Server ab, und jeder Start mit Netz geht wieder über die Übergabe. Nextcloud-Anmeldungen auf der Notizadresse bricht
die App ab (auch Single Sign-on); mit einer Nextcloud-Sitzung dort startet die Web-App trotzdem nicht und der Durchgang lehnt ab. Service Worker, die nicht die der Web-App sind, entfernt sie beim Start von der Notizadresse.

**Gemeinsamer Origin (Admin-Opt-in):** Ohne Notizadresse läuft die Web-App unter der Adresse deiner
Nextcloud, mit deiner Nextcloud-Sitzung, und Benutzer sehen einen Warnhinweis (über der App, in eigenem Frame: CSS
der App, z. B. eines Plugins, kann ihn nicht ausblenden). Ein Skript darin ist dort nicht eingedämmt (siehe
Bekannte Grenzen).

**Online-Ansicht (Nextcloud-Adresse):** Sie führt keinen Joplin-Code aus und zeigt Notizinhalte in einem
Dokument mit `script-src 'none'`, in einem Rahmen mit Sandbox ohne `allow-scripts`, nach einem Allowlist-Sanitizer auf
dem Server; sie liest den Sync-Ordner, und Bearbeiten schreibt nur die Datei der geöffneten Notiz, nie über eine
neuere Fassung (Einzelheiten: SECURITY.md, „Online view“ und „Editing in the online view“).

**Teilen per Link (öffentliche Seite):** kein JavaScript, `script-src 'none'` und Sandbox ohne Skripte, `noindex`,
kein Referrer, kein Caching; das Link-Token hat 256 Bit und wird nur als Hash gespeichert (dazu eine verschlüsselte
Kopie für „Link kopieren“ durch den Besitzer); falsche Tokens und Passwörter zählen für Nextclouds
Brute-Force-Schutz; die Freigabe-Regeln von Nextcloud selbst (öffentliche Links erlaubt, erzwungenes Passwort und
erzwungener Ablauf, Recht zum Weiterteilen eines mit dir geteilten Ordners) gelten zusätzlich (Einzelheiten:
SECURITY.md, „Share by link“).

Für die Web-App verhindert Note4ALL in beiden Fällen, dass ein eingeschleustes Skript läuft, und begrenzt, was es erreichen
könnte, falls doch:

- **Skripte:** Wie die Seiten von Nextcloud selbst erlaubt das Dokument der Web-App Skripte nur aus den Dateien der
  Web-App: kein Inline-Skript, keine Event-Handler-Attribute, kein `eval`/`new Function`, keine `blob:`/`data:`-Skripte
  (`'wasm-unsafe-eval'` nur für WebAssembly). Die Upstream-App stellt Notizen dar und betreibt ihre Editoren in
  Sandbox-Frames, die Inline-Skript und eval brauchen; Note4ALL lädt sie als eigenes Dokument (`sandbox-frame.html`)
  mit eigener Policy: dort Inline-Skript und eval erlaubt, aber immer in der Sandbox ohne `allow-same-origin`
  (opaker Origin, keine Nextcloud-Sitzung, auch direkt geöffnet) und nur von der App einbettbar. Es nimmt seinen
  Inhalt nur vom Fenster, das den Frame erzeugt hat, und nur mit dessen Einmal-Kennung. Es wird unter einer
  versionierten URL geladen (`sandbox-frame.html?v=<Hash>`, dauerhaft zwischengespeichert), weil der Service Worker
  Sandbox-Frames nicht beantwortet: so öffnen Notizen und Editor auch offline. Styles erlauben
  weiter `'unsafe-inline'` (die Upstream-App setzt Styles durchgehend zur Laufzeit).

- **Netz:** Die Content Security Policy erlaubt Anfragen nur an die eigenen Dateien der Web-App und an den
  Sync-Durchgang der App. Kein WebDAV von Nextcloud, keine OCS-API, keine anderen Dateien, keine Kalender,
  Kontakte oder Admin-Endpunkte.
- **Sync-Durchgang** (`/apps/note4all/dav/`): liefert nur deinen Ordner `Joplin/` und nur das, was der
  Joplin-Sync braucht (GET, HEAD, PUT, DELETE, MKCOL, PROPFIND mit Tiefe 0 oder 1); kein COPY/MOVE, kein
  PROPPATCH/REPORT/LOCK, Namen unterhalb des Ordners nur aus Buchstaben, Ziffern, `.`, `_`, `-` (keine
  versteckten Namen außer Joplins Ordnern) und geprüft mit den Dateinamen-Regeln von Nextcloud. Uploads landen
  erst in einer temporären Datei und ersetzen das Ziel nur vollständig und innerhalb der Quote; ein abgebrochener
  Sync kürzt also keine Notiz. Statt des
  CSRF-Tokens von Nextcloud (das die Seite tragen müsste) verlangt er den Header `X-Note4ALL: 1`, der sich nicht
  seitenübergreifend senden lässt. Die Seite enthält kein CSRF-Token.
- **Keine schwächeren Dokumente:** Jede Antwort der App trägt diese Policy (auch Fehlerseiten, andere Methoden und
  das Service-Worker-Skript); Antworten, die keine HTML-Seiten sind, laufen zusätzlich in einer Sandbox. Die
  Dateien der Web-App sind so abgelegt, dass der Webserver sie nicht selbst ausliefern kann (Apache wie nginx);
  Skripte, Styles, Schriften, Bilder und Medien nur aus dem Pfad der Web-App (Bilder auch `data:`, `blob:` und
  externe `https:`), ein Skript kann also andere Dateien oder Bilder deiner Nextcloud nicht per Canvas lesen. Frames nur
  für `blob:`, `data:`, `about:` und das Frame-Dokument (keine andere URL gleicher Herkunft), Worker nur aus den Worker-Skripten der
  Web-App. Der Service Worker der Web-App ist so gepatcht, dass er jede Antwort mit der Policy ausliefert; was
  eine Seite in seinen Cache schreibt, liefert er nie aus (Cache nur offline, nur Build-Dateien mit SHA-256 des Builds).
- **Keine Umwege:** keine Formular-Übermittlung, kein `<object>`/`<embed>`, die App lässt sich nicht einbetten;
  aus der App geöffnete Seiten bekommen eine eigene Browsing-Context-Gruppe (`Cross-Origin-Opener-Policy: same-origin`).
- Notizinhalte stellt die Upstream-App in einem Sandbox-Frame ohne `allow-same-origin` dar (eigener, opaker
  Origin); ein Skript in einer Notiz läuft also gar nicht erst im Nextcloud-Origin.

Bekannte Grenzen:

- Ein Skript in der Web-App kann weiterhin deine Notizen und den Sync-Ordner lesen und ändern (das ist die
  Aufgabe der App) und Notizinhalte über Bilder an fremde Seiten schicken (`img-src https:`, nötig für Bilder
  in Notizen).
- **Gemeinsamer Origin (Opt-in): nicht eingedämmt.** Dort kann ein Skript in der Web-App über andere Teile
  desselben Origins aus der Policy der App heraus und mit deiner vollen Nextcloud-Sitzung handeln;
  Browser-Speicher, nicht-HttpOnly-Cookies und `BroadcastChannel` teilt es mit Nextcloud. Die Maßnahmen oben
  erschweren dort einen Angriff, sie dämmen ihn nicht ein; Notizadresse verwenden.
- **Notizadresse als Subdomain** derselben Domain (gleiche Site): Ein Skript, das an der Policy vorbeikäme, könnte
  weiter Cookies für die ganze Domain setzen oder Same-Site-Anfragen an Nextcloud schicken (Nextclouds CSRF-Schutz
  greift). Ein Name unter einer anderen Domain vermeidet das.
- Ein Skript kann sich in den eigenen Daten der Web-App (ihrer Datenbank im Browser) festsetzen, wie in jeder
  Web-App; „überall abmelden“ beendet die Anmeldung, nicht diese Daten.
- Sync aus der Web-App geht nur mit dem Sync-Ordner `Joplin/` der eigenen Nextcloud; andere Sync-Ziele blockiert
  die Policy.
- Nur in Chromium geprüft.

## Prüfen (Entwickler)

Unterstützt: Nextcloud 33–35 (`info.xml`). Je Version ein Wegwerf-Container (offizielles Image, sqlite, nur
127.0.0.1) und ein Testnutzer mit dem Joplin-Sync-Ordner `Joplin/` in seinen Dateien (`docker cp` +
`occ files:scan`):

    docker run -d --name nc-v33 -p 127.0.0.1:8183:80 -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
      -e NEXTCLOUD_ADMIN_PASSWORD=.. -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" nextcloud:33-apache
    # ebenso nc-v34 → 8184 (nextcloud:34-apache), nc-v35 → 8185 (nextcloud:35-apache)

Für die Notizadresse antwortet jeder Container zusätzlich auf die Testnamen `notes.n4a.test` und `cloud.n4a.test`
(`occ config:system:set trusted_domains 3 --value=notes.n4a.test`, ebenso 4 → `cloud.n4a.test`). curl löst sie selbst
auf (`--resolve`), die Browser-Prüfungen übergeben `--host-resolver-rules` und behandeln diese http-Adressen als sicher
(`tests/browser-env.js`); `/etc/hosts` bleibt unberührt. http-Notizadressen und eine Nextcloud-Adresse auf 127.0.0.1
brauchen den Testschalter der App (`occ config:app:set note4all test_insecure --value=yes`; die Prüfungen setzen ihn
selbst). Die Browser-Prüfungen laufen mit
`NOTES=http://notes.n4a.test:81$((v+50))` auf der Notizadresse (andere Site als `127.0.0.1`; gleiche Site:
`NC=http://cloud.n4a.test:…`), ohne `NOTES` auf dem gemeinsamen Origin (Opt-in) — vorher den passenden Modus setzen
(`occ config:app:set note4all notes_origin --value=…` und `main_origin`, bzw. `shared_origin --value=yes`).

Je Version (`v` = 33/34/35):

    CONTAINER=nc-v$v ./deploy-test.sh
    NC=http://127.0.0.1:81$((v+50)) ENVFILE=<Datei mit NC_USER/NC_PASS> WEBAPP=app/note4all/webapp \
      CONTAINER=nc-v$v tests/check-http.sh                                             # 178 HTTP-Prüfungen (gemeinsamer Origin)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) NOTES=http://notes.n4a.test:81$((v+50)) ENVFILE=.. \
      ADMINENV=<Datei mit ADMIN_PASS> tests/check-origin.sh   # 118: Modi, Übergabe, Token-Reichweite, Widerruf, Abmelden, Cookie-Tossing, Missbrauch, Einstellungen
    CONTAINER=nc-v$v NC=.. ENVFILE=.. tests/check-delegation.sh   # delegierte Admins (Administrationsrechte)
    tests/check-source-patches.sh <Joplin-Klon bei v3.7.24>           # Quell-Patches der Web-App, ohne Installation
    CONTAINER=.. NC=.. [NOTES=..] PW=.. CHROME=.. OLD_APP=<App der Vorversion mit webapp/> NEW_VERSION=X.Y.Z \
      tests/check-update.sh   # Update behält jede Notiz: gleiche Einträge auf dem Server, nichts gelöscht, keine Konflikte, nichts neu
    CONTAINER=.. NC=.. NOTES=.. PW=.. CHROME=.. PROFILE=<leer> NC_USER=.. NC_PASS=.. ADMINENV=.. EXPECT_NOTE=.. \
      node tests/check-notes-origin.js # 31: Notizadresse im Browser (Cookies, Tossing, Anmeldung abgebrochen, Abmelden, Warnung, Hinweis)
    CONTAINER=nc-v$v ENVFILE=.. ADMINENV=.. PW=.. CHROME=.. PROFILE=<leer> EXPECT_NOTE=.. \
      tests/run-https.sh               # beide oben über https (tests/tls-proxy.js, selbstsigniert; __Host--Cookie, ohne Testschalter)
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<leer> \
      [SHOTS=<dir>] NC_USER=.. NC_PASS=.. EXPECT_NOTE="Project Alpha" node tests/check-browser.js  # 13, Ende-zu-Ende
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<Arbeitsordner> NC_USER=.. NC_PASS=.. \
      node tests/check-isolation.js    # 286: was ein eingeschleustes Skript mit der Sitzung kann (mit und ohne Service Worker)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<leer> \
      node tests/check-sync-write.js   # 5: eigenes neues Konto: erste Synchronisation legt den Ordner an, eine neue Notiz landet als Datei
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<leer> NC_USER=.. NC_PASS=.. \
      node tests/check-swcache.js      # 5: was eine Seite in den Service-Worker-Cache schreibt, kommt nie zurück
    NC=.. PW=.. CHROME=.. PROFILE=<leer> NC_USER=.. NC_PASS=.. node tests/check-csp.js  # 29: kein Inline/eval, Grenzen des Frame-Dokuments, App läuft
    NC=.. PW=.. CHROME=.. PROFILE=<leer> NC_USER=.. NC_PASS=.. node tests/check-offline.js  # 6: Notiz und Editor öffnen offline
    tests/check-static.sh              # 2: nginx liefert keine Datei der App als Seite aus (braucht docker)
    CONTAINER=.. NC=.. PW=.. CHROME=.. PROFILE=<leer> node tests/check-attachment.js  # 4: Notiz-Bild sichtbar (eigenes Konto)
    node tests/check-bridge.js         # 74: Regeln der Brücke (nur Sync-Ordner, Methoden, Durchgang), ohne Netz
    tests/test-release.sh              # Release-Werkzeuge, ohne Netz: Hash-Prüfung, Paket, Signaturen, Quellangebot, Workflows
    tests/check-webapp-build.sh        # nach ./fetch-webapp.sh: festgelegter Quell-Build mit Quellangebot
    PHP=<php 8.2+> release/dry-run.sh  # Release-Build wie im Workflow, mit Wegwerf-Schlüssel (siehe Skript);
                                       # ruft tests/test-hardening-sabotage.py (12 Regressionen müssen auffallen)
    release/runner-test.sh             # dasselbe auf Ubuntu 24.04 in Docker + echtes occ integrity:check-app (Wegwerf-CA)
    WEBAPP_URL=<asset> tests/release-conf-matrix.sh  # alle Einstellungen von release/release.conf lassen die Prüfungen grün

Online-Ansicht (Lesen, seit 0.4 auch Bearbeiten), je Version und einmal auf einem Wegwerf-Container mit PostgreSQL:

    php tests/online/unit.php                    # 847: Parser (echte Joplin-CLI-Dateien), Sanitizer + XSS-Korpus, HTML-Normalisierer
                                                 # (mit Differential-Fuzz gegen \Dom\HTMLDocument ab PHP 8.4), Renderer, Ordner-Einstellung,
                                                 # Renderer-Grenzen (jeder feindliche Fall im eigenen Prozess, memory_limit=512M)
    php tests/online/unit-locks.php              # jeder Sperrschlüssel passt in oc_file_locks.key (varchar(64))
    php tests/online/unit-edit.php               # 260: Bearbeiten: Joplin-Format (Golden Files der Joplin-CLI), Zeitregel, Eingabe,
                                                 # Sperrdateien, E2EE/Format der info.json, Konfliktkopie
    php tests/online/unit-writer.php             # 119: NoteWriter mit Attrappen: eigene Sperre, Dateisperre, Zurücklesen, Kopie überschreibt nie,
                                                 # keine verwaisten Anhangsbytes, Papierkorb-Gruppen (0.5)
    php tests/online/unit-struct.php             # 118: Neues, Verschieben, Tags, Anhänge, Papierkorb, Notizbuch umbenennen (0.5)
    php tests/online/unit-export.php             # 18: Export (Testfunktion): Joplins Aufbau Markdown + Front Matter
    php tests/online/unit-diff.php               # 15: die formatierten Änderungen des Seitenverlaufs (Blöcke, LCS, eingeklappte Teile)
    python3 tests/online/check-readonly-code.py  # statisch: liest nur über die Datei-API, kein Schreibaufruf
    python3 tests/online/check-testgate.py       # statisch: jede Test-Route unter online/api/test/ geht zuerst durch TestGate, POST behält CSRF
    python3 tests/online/check-vendor.py         # mitgelieferter Fremdcode in NOTICE.md mit Version und Lizenz
    python3 tests/check-style.py                 # 40: eine Palette, WCAG AA für 34 Farbpaare hell und dunkel und für jede direkt
                                                 # ins CSS geschriebene Farbe, Cyan nie als Schrift oder Kästchen, eigene
                                                 # Schriften (woff2, OFL.txt, NOTICE.md), keine externe URL
    python3 tests/check-l10n.py                  # 29: jeder Text in de, de_DE und es; de sagt du, de_DE Sie, es nie usted
    tests/check-ids.sh                           # keine internen Entscheidungs-IDs in veröffentlichten Dateien
    [DOCS=<docs>] python3 tests/check-help-anchors.py  # 6: jeder Abschnitt, auf den die Hilfe verweist, steht in guide.{en,de,es}.md
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [SHOTS=<Ordner>] tests/online/check-style-browser.sh
                                     # 94: Stil und Hilfe im Browser, hell und dunkel: Farben, Schriften aus der App, WCAG AA
                                     # jedes sichtbaren Texts (Seite, Notiz, Editor, geteilte Seite), die (i)-Popover per Maus,
                                     # Tastatur (Tab und Escape in Dialogen) und auf dem Handy (Paare, Drehen), Link zur Anleitung; keine Anfrage nach außen
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-online.sh
                                     # 248 HTTP (+ 59 Browser mit PW/CHROME): eigene Testnutzer, Nur-lesen-Nachweis (Dateien und
                                     # Datei-Cache vorher/nachher), Schritte + Hintergrundjob, geteilter Ordner, Ordner-Einstellung,
                                     # Pfad-Traversal, fremde Benutzer, Notizadresse, Benutzerlöschung, Notizbuch-Schleifen,
                                     # riesige und tief verschachtelte Notizen, App deaktiviert; nimmt die Konfigurationssperre
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-edit.sh
                                     # 205 HTTP (+ 109 + 47 Browser mit PW/CHROME: Zustände der Bearbeiten-Seite, Formatierter Editor, Handy,
                                     # Startbildschirm-Manifest/-Symbole, Installierbarkeit in Chrome); Bearbeiten (0.4):
                                     # Schutz, Rundlauf (SyncItem + Joplins Leser), Konfliktkopie
                                     # (WebDAV, Platte, Papierkorb, gelöscht), Sperrdateien, Nextcloud-Dateisperre, 4 Sitzungen
                                     # gleichzeitig, E2EE-Ziel, nur lesbare Freigabe, geteilte Links, Admin-Schalter
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) tests/online/check-filelock.sh
                                     # 6: ein echter WebDAV-Upload zwischen Prüfung und Schreiben bekommt 423
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-history.sh
                                     # 79 HTTP (+ 49 Browser): Seitenverlauf (Liste, Lesen, formatierte Änderungen, ganze Fassung, Wiederherstellen,
                                     # als eigene Notiz, Zeitzone, Ablehnungen, Bearbeiten aus, Versionen aus), Verweise (Verlinkt von, link:, Ohne Verweise, große
                                     # Notizen, Index aus 0.4, geteilte Links zeigen keinen fremden Titel), A6
    PW=.. CHROME=.. node tests/online/check-editor-corpus.js
                                     # 27: der sichere Modus des formatierten Editors über 432 Markdown-Beispiele (Joplin +
                                     # CommonMark-Spezifikation): unbearbeitet Byte für Byte, eine Änderung bleibt in ihrem Block,
                                     # ein Kästchen = ein Zeichen, Nachbarn behalten ihre Bedeutung, ein Bild in einer Checkliste fügt
                                     # keine Leerzeile ein, keine leere Zeile als <br />, "[ ] ", Notizlinks ("[[", Strg+K,
                                     # eingefügte Notizadresse), strenge CSP (ohne Nextcloud; auch in run.sh)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) tests/online/check-write.sh
                                     # 245 (+3 mit JOPLIN): die Schreibrouten von 0.5 über HTTP (Schutz, Neu, Verschieben,
                                     # Notizbuch umbenennen, Tags, Anhänge, Papierkorb, unterbrochener Notizbuch-Papierkorb vs. Mehrfachlöschen in Joplin,
                                     # Export und seine Grenzen)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [MOCK=1] tests/online/check-write-browser.sh
                                     # 146 (MOCK: 124): Stufe C im Browser (Neu, Verschieben, Umbenennen, Tags, Anhänge,
                                     # Papierkorb, Teilen-Ziel)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [SHOTS=<Ordner>] tests/online/check-ux-browser.sh
                                     # 54: die Bedienungs-Verbesserungen von 0.5 (auch in run.sh mit PW/CHROME): Links zu Notizen,
                                     # Titel → Text, direkt im Editor öffnen, Tastenkürzel und „?“, Pfeiltasten, Umbenennen mit F2,
                                     # Papierkorb-Datum, Entf fragt, Bildnamen und -menü, frische Listen und Zahlen, Handy
                                     # (Hinweis, „⋯“, Werkzeugleiste), eine neue Notiz öffnet sofort, auch wenn der Index beschäftigt ist
    JOPLIN=<Joplin-Terminal-App>/main.js [SABOTAGE=..] tests/online/check-joplin-sync.sh
                                     # 116, langsam, nur auf Wunsch (run.sh: JOPLIN_SYNC=1): ein echter Joplin-Client
                                     # (Ziel Nextcloud) gegen die Schreibrouten in einem eigenen Wegwerf-Container
    CONTAINER=nc-v$v tests/online/check-lock.sh  # 27: Index-Sperre nach Fatal Error und nach SIGKILL (Übernahme veralteter Sperre),
                                                 # Wettläufe von 8 Anfragen (normal und nach SIGKILL): ein Gewinner; Herzschlag erneuert;
                                                 # Herzschlag auf der Platte weg = belegt, kein Serverfehler
    CONTAINER=nc-v$v tests/online/check-folder-gone.sh  # 4: externer Speicher offline behält den Index, fehlender Ordner entfernt ihn
    CONTAINER=nc-v$v tests/online/unit-in-container.sh  # unit.php mit dem PHP 8.5 des Containers (\Dom\HTMLDocument)
    CONTAINER=nc-v$v tests/online/check-bad-files.sh    # 12: unlesbare Sync-Dateien gezählt; eine große Datei wird übersprungen, nachdem zwei
                                                        # Schritte an ihr gestorben sind; Anfang großer Notizen durchsuchbar; Grenze der Textteile
    CONTAINER=<eigener Container> NC=.. tests/online/check-bigtext.sh  # 5: 20 000 Notizen à 20 KB (etwa 400 MB Text), nicht in run.sh:
                                     # jeder Schritt unter 150 MB (gemessen: 3,2 s, 82 MB), die Suche findet jede Notiz (5,7 s)
    THROWAWAY=yes CONTAINER=<eigener Container> NC=.. python3 tests/online/check-online-extra.py
                                     # 21, ändert die Instanz: Audit-Log, Zwei-Faktor (twofactor_totp), externer Speicher, Gruppenordner
    xvfb-run -a env PW=.. JOPLIN=<squashfs-root/joplin> WORK=<leerer Ordner> node tests/online/check-joplin-open.js
                                     # 5: „In Joplin öffnen“ öffnet die Notiz in Joplin Desktop (PROBE_ID=<andere ID> muss scheitern)

`ONLINE_NOTES=17000 ONLINE_BIG_MB=1100` ergibt die große Sammlung der Messwerte (etwa 21 300 Dateien, > 1 GB).

Messwerte (17.12.2026, Nextcloud 34 + PostgreSQL 16 im Container auf einem Arbeitsplatzrechner, 21 232 Dateien,
17 028 Notizen, ein Anhang mit 220 MB):

| | Dateisperren in der Datenbank (Standard) | Redis `memcache.locking` |
|---|---|---|
| erster Aufruf (Schritt mit 50 Dateien, Fortschritt sichtbar) | 463 ms | 389 ms |
| erster Index durch den Hintergrundjob | 422 s (2 Läufe) | 78 s |
| Baum / Notizliste / Suche, Index fertig | 53–72 ms | 53–63 ms |
| Notiz öffnen / Notiz mit 2,9 MB | 70–82 ms / 186 ms | 59–65 ms / 169 ms |
| eine geänderte Datei übernehmen | 294 ms | 306 ms |
| Anhang mit 220 MB: erste Bytes / vollständig (lokal) | 74 ms / 263 ms | 67 ms / 229 ms |

Mit dem Volltext-Index (0.2.0, gleiche Sammlung, Dateisperren in der Datenbank): erster Aufruf 486 ms, Hintergrundjob
460 s (2 Läufe), Baum 57–64 ms, Notizliste 63–80 ms, Suche in Titel, Text und Tags über 17 000 Notizen 82–99 ms
(davon 15–17 ms Lesen des Text-Index), Notiz öffnen 76–89 ms, eine geänderte Datei übernehmen 374 ms.

Alle Prüfungen außer den Browser-Tests in einem Befehl (statische Prüfungen, Brücken-Prüfung,
`info.xml`-Schema, Scan auf private Daten, Deploy, HTTP-Prüfungen, nginx-Prüfung); der lokale pre-push-Hook führt ihn gegen `nc-v33` aus:

    CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<Datei mit NC_USER/NC_PASS> ADMINENV=<Datei mit ADMIN_PASS> tests/run.sh

Ab Nextcloud 34 steht der Navigationseintrag im App-Menü (Raster-Knopf); der Browser-Test öffnet es und
schließt vorher den Willkommens-Dialog. Gegenproben (je Version geprüft): ohne CSP-Ersatz → 2 CSP-Prüfungen
rot; ohne Brücke → Konfig/Sync rot; mit den Upstream-Logodateien → Logo-Prüfungen rot; mit den früheren
Policies (unbeschränkt, oder je Benutzer ohne Durchgang) → Isolationsprüfung rot (26 Prüfungen bei letzterer) und
36 HTTP-Prüfungen rot; mit kaputtem Durchgang → Browser- und Schreibprüfung rot (Sync-Fehler).

**CI** (`.github/workflows/ci.yml`) führt bei jedem Push und Pull Request die HTTP-Prüfungen und die Prüfungen der
Online-Ansicht (`unit.php`, `unit-locks.php`, `unit-edit.php`, `unit-writer.php`, `unit-in-container.sh`, `check-readonly-code.py`,
`check-online.sh`, `check-edit.sh`)
gegen Nextcloud 33, 34 und 35 aus, dazu einen Secret-Scan, eine Schema-Prüfung von `info.xml` und die
Quell-Patches der Web-App. Das PHP des Runners hat Xdebug und PCRE2 10.42 (Ubuntu 24.04) und ist langsamer als ein
Arbeitsplatzrechner (die beiden 250-KB-Zeitfälle akzeptieren dort den reinen Text der Bremse): `unit.php` stellt die
Robustheitsfälle mit abgeschaltetem Xdebug dar und noch einmal mit Xdebug im Entwicklungsmodus. Der Browser-Test läuft nicht
in CI: Er braucht ein festgelegtes Chromium mit playwright-core und einen vorbereiteten Joplin-Sync-Ordner mit
Notizen und dauert Minuten je Version; er läuft vor jedem Release lokal.

Wie ein Release entsteht (Release-Commit, Prüfungen auf genau diesem Commit, Tag): `RELEASING.md` (englisch).

## Anleitung

Schritt-für-Schritt-Hilfe zu jeder Funktion, in einfachen Worten: **[Anleitung (Deutsch)](docs/guide.de.md)** ·
[User guide (English)](docs/guide.en.md) · [Guía (español, maschinell übersetzt)](docs/guide.es.md).

## Roadmap

Was verfügbar ist, woran gearbeitet wird und was geplant ist (ohne Termine und ohne Zusage):
**[ROADMAP.de.md](ROADMAP.de.md)**. Wünsche gern als [GitHub-Issue](https://github.com/notDIRK/note4all/issues).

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

[AGPL-3.0-or-later](LICENSE). Die mitgelieferte Web-App ist aus dem Quelltext von
[laurent22/joplin](https://github.com/laurent22/joplin) (AGPL-3.0-or-later) gebaut, Commit
`20301fdae662c52eae22ba6b2f008e83a00fd5bf`, mit den Änderungen aus [NOTICE.md](NOTICE.md); Nachbau:
[webapp-build/README.md](webapp-build/README.md). Lizenzen der enthaltenen Pakete:
[webapp-build/THIRD-PARTY-LICENSES.md](webapp-build/THIRD-PARTY-LICENSES.md). In der App führt Konfiguration > „More info“ >
„Note4ALL: source code and licences“ zum Quelltext der laufenden Version.
