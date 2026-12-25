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

Angepeilt für das nächste Release, **0.5.0** (ohne Zusage). Was nicht sicher fertig wird, kommt in ein späteres Release.

- **Bearbeiten, wie es aussieht:** ein Editor wie in einer Textverarbeitung statt Markdown-Code — Überschriften,
  Fett, Listen, Häkchen, Tabellen und Bilder sehen schon beim Schreiben so aus wie später. Markdown bleibt verfügbar,
  und Notizen, die der Editor nicht sicher darstellen kann, öffnen sich in Markdown, damit nichts versehentlich verändert wird.
- **Automatisch speichern**, mit Schalter: Ist er an, werden Änderungen beim Tippen gespeichert; ist er aus,
  speicherst du wie bisher selbst.
- **Geteilte Seiten ohne Standortdaten:** Bilder und Notizen, die über einen Link zu sehen sind, verraten nicht mehr,
  wo sie entstanden sind – außer du gibst das ausdrücklich frei.
- **Versionsverlauf:** frühere Fassungen einer Notiz ansehen (aus den Dateiversionen von Nextcloud), vergleichen und
  eine davon als neue Fassung wiederherstellen.
- **Rückverweise:** sehen, welche Notizen auf die geöffnete Notiz verlinken.
- **Ordnen im Browser:** Notizen und Notizbücher anlegen, verschieben, Tags setzen und entfernen, Anhänge hochladen
  (auch direkt mit der Handykamera) und löschen – immer in Joplins Papierkorb, nie endgültig.
- **Hilfe in der App** auf Deutsch, Englisch und Spanisch, mit Link zur [Anleitung](docs/guide.de.md).
- **Testfunktionen** hinter einem Schalter: Neues früh ausprobieren. Der Admin entscheidet, ob sie angeboten werden,
  und jeder Benutzer, ob er sie einschaltet. Für Testfunktionen gibt es keine Zusage.

## Test

Noch keine Testfunktionen. Sobald es welche gibt, stehen sie hier – mit dem, was sie können und was noch nicht.

## Geplant

In dieser Reihenfolge, ohne Termine und ohne Zusage:

- **0.6 – Dinge hereinholen:** Import aus anderen Notiz-Apps; ein Dokumentenscanner mit Texterkennung (OCR), damit
  eingescanntes Papier durchsuchbar wird; E-Rechnungen (XRechnung, ZUGFeRD) lesbar anzeigen; Sprachnotizen mit
  Abschrift.
- **Danach – Aufgaben und Erinnerungen:** Fälligkeiten, an die du erinnert wirst, und eine Übersicht der offenen
  Aufgaben.
- **Danach – Offline:** in der Online-Ansicht ohne Verbindung weiterarbeiten, mit derselben Sorgfalt für deine Daten
  wie heute.

## Ideen

Was wir spannend finden, aber noch nicht geplant haben:

- **Zusammenarbeit:** mit anderen gemeinsam an Notizen arbeiten.
- **Signaturen prüfen:** anzeigen, ob ein signiertes PDF unverändert ist.
- **Vertrauenswürdige Zeitstempel:** belegen, dass eine Notiz zu einem bestimmten Zeitpunkt existiert hat.
