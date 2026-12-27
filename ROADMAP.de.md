# Note4ALL-Roadmap

[English](ROADMAP.md) · **Deutsch**

Was Note4ALL heute kann, woran wir arbeiten und wohin es gehen kann. Nur der Abschnitt *Verfügbar* beschreibt fertige
Funktionen. Alles ab *In Arbeit* ist ein Plan: Es kann sich ändern, verschieben oder wegfallen, und es gibt keine
Termine. Jedes Release erscheint erst, wenn seine Tests bestanden sind – auch ein Update-Test, der sicherstellt, dass
vorhandene Notizen unverändert bleiben.

**Deine Wünsche zählen.** Fehlt dir etwas, oder ist dir einer der Pläne wichtig? Lege ein Issue auf GitHub an:
<https://github.com/notDIRK/note4all/issues>. Schreib am besten, was du tun möchtest, nicht nur, welchen Knopf du dir
wünschst – so finden wir leichter die passende Lösung.

## Verfügbar

Die Einzelheiten jeder Version stehen im [Changelog](CHANGELOG.md) (Englisch).

- **0.6.0** – **Netzansicht und Mindmap:** die Verweise zwischen deinen Notizen als Netz sehen (rund um eine Notiz,
  in einem Notizbuch, über alle Notizen) und ein Notizbuch als Mindmap – gemacht für die Zettelkasten-Methode. **Ein
  Menüband wie in Office** mit klaren Symbolen; Notizen öffnen direkt im Editor. **Ordnen wie im Dateimanager:**
  mehrere auswählen, ziehen und ablegen, eigene Reihenfolge oder A–Z, Favoriten und Anheften, Symbole und Farben für
  Notizbücher (passend zu Joplin und dem Notebook Multitool). **Schnellnotiz** (Alt+N), hell oder dunkel im Seitenkopf,
  Diagnose, keine hängenden Listen mehr bei einem großen Sync, ausgeblendete Notizbücher bleiben auf jedem Gerät
  ausgeblendet. Ein Eintrag im Nextcloud-Menü; die Joplin-Web-App ist optional.
- **0.5.0** – **Formatierter Editor:** eine Notiz wie in einer Textverarbeitung bearbeiten (Werkzeugleiste,
  Tastenkürzel, Kästchen, Tabellen, Bilder); was du nicht anfasst, bleibt Byte für Byte erhalten, was der Editor nicht
  sicher darstellen kann, bleibt geschützt; Markdown ist einen Klick entfernt. **Automatisch speichern**, mit
  Schalter, und angehalten (nie überschreibend), wenn eine Notiz woanders geändert wurde. **Seitenverlauf:** frühere
  Fassungen aus Nextcloud vergleichen und wiederherstellen. **Verweise zwischen Notizen** (*Verlinkt von*, Suche mit
  `link:`). **Ordnen im Browser:** Notizen und Notizbücher anlegen, verschieben, Notizbücher umbenennen, Tags,
  Anhänge (hochladen, einfügen, hineinziehen, Handykamera; Bilddaten per Schalter behalten oder entfernen), Joplins
  Papierkorb mit Wiederherstellen – nichts wird je endgültig gelöscht. **Zuletzt bearbeitet**, Kartenlinks unter
  Fotos, Ansichtseinstellungen, Tastenkürzel, Hilfe (i) neben jeder Funktion, unter Android *Teilen → Note4ALL*.
  **Geteilte Seiten ohne Standortdaten**, außer du schaltest sie je Link ein. Spanische Texte (maschinelle
  Übersetzung). **Testfunktionen** hinter einem Schalter.
- **0.4.0** – **Bearbeiten in der Online-Ansicht:** Titel und Markdown-Text einer Notiz im Browser ändern. Es wird
  nie etwas überschrieben: Wurde die Notiz inzwischen woanders geändert, wird dein Text als Kopie gespeichert. Admins
  können das Bearbeiten abschalten. **Startbildschirm:** die Online-Ansicht auf den Startbildschirm des Handys legen
  und wie eine App öffnen (auf dem Handy wird nichts gespeichert, es braucht eine Verbindung).
- **0.3.0** – **Teilen per Link:** eine Notiz, ein Notizbuch oder einen Tag als öffentliche Seite zum Lesen teilen,
  mit Ablaufdatum, Passwort (standardmäßig vorgeschrieben; der Admin kann es freistellen), Abrufzähler und Widerruf. Aus, bis der Admin es
  einschaltet.
- **0.2.0** – **Online-Ansicht** *Note4ALL Online*: die Notizen im Browser direkt vom Server lesen, ohne Kopie im
  Browser. Notizbücher, Unter-Notizbücher, Aufgaben, Tags, Anhänge, Suche und ein Tag-Filter über alle Notizbücher;
  Markierungen des Plugins Notebook Multitool; Ansicht für das Handy.
- **0.1.4** – Korrektur: Die Web-App bleibt nach einem App-Update nicht mehr bei „Loading“ hängen.
- **0.1.3** – Keine Willkommensnotizen mehr in den eigenen Notizen; klarere Anzeige des Sync-Fortschritts; Admins
  können einer Gruppe die Note4ALL-Einstellungen überlassen.
- **0.1.2** – Deutsche Übersetzung, Screenshots und Store-Texte auf Englisch und Deutsch.
- **0.1.1** – Erstes Release im Nextcloud App Store.
- **0.1.0** – Erste Version (getaggt, nie veröffentlicht: Der Release-Build brach ab). Die Joplin-Web-App aus der
  eigenen Nextcloud, Sync fertig eingerichtet, eigene Anmeldung auf einer getrennten Notizadresse.

## In Arbeit

Angepeilt für ein kommendes Release (ohne Zusage). Was nicht sicher fertig wird, kommt in ein späteres Release.

- **Dinge hereinholen:** Import aus anderen Notiz-Apps, damit du ohne Abtippen zu Joplin und Note4ALL wechseln kannst.
- **Dokumentenscanner mit Texterkennung (OCR):** Papier mit der Handykamera einscannen; der Text wird durchsuchbar.
- **E-Rechnungen lesbar:** E-Rechnungen (XRechnung, ZUGFeRD) lesbar anzeigen statt als Rohdaten.
- **Sprachnotizen:** eine Sprachnotiz aufnehmen, mit Abschrift.
- **Kleine Nacharbeiten:** die Tastenkürzel des Editors auf Windows-Tastaturen mit AltGr prüfen (damit Zeichen wie
  @ { € nie als Tastenkürzel gelten) und kleinere Korrekturen aus euren Rückmeldungen.

## Test

Testfunktionen sind unfertig und kommen ohne Zusage: Sie können sich ändern oder wegfallen. Dein Admin muss sie
erlauben, und du schaltest sie in deinen persönlichen Einstellungen ein (siehe
[Anleitung](docs/guide.de.md#test-features)).

- **Exportieren:** lädt eine Notiz als ZIP-Datei in Markdown herunter (mit Kopfdaten und ihren Anhängen), über das
  Menü *Mehr*. An deinen Notizen ändert sich nichts; verschlüsselte Notizen bleiben außen vor. **Noch nicht in der
  Seite:** ein ganzes Notizbuch, eine Auswahl oder alle Notizen exportieren und ein Format für Nextcloud Notes.

## Geplant

In dieser Reihenfolge, ohne Termine und ohne Zusage:

- **0.7 – Aufgaben und Erinnerungen:** Fälligkeiten, an die du erinnert wirst, und eine Übersicht der offenen
  Aufgaben.
- **0.8 – Offline:** in der Online-Ansicht ohne Verbindung weiterarbeiten, mit derselben Sorgfalt für deine Daten
  wie heute.

## Ideen

Was wir spannend finden, aber noch nicht geplant haben:

- **Zusammenarbeit:** mit anderen gemeinsam an Notizen arbeiten.
- **Signaturen prüfen:** anzeigen, ob ein signiertes PDF unverändert ist.
- **Vertrauenswürdige Zeitstempel:** belegen, dass eine Notiz zu einem bestimmten Zeitpunkt existiert hat.
