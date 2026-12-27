# Note4ALL-Anleitung

[English](guide.en.md) · **Deutsch** · [Español](guide.es.md)

Diese Anleitung erklärt jede Funktion von Note4ALL 0.6.0 Schritt für Schritt. Jeder Abschnitt hat einen festen Link
(zum Beispiel `guide.de.md#editor`), damit die Hilfe-Knöpfe (i) in der App direkt dorthin führen. Admins finden die
technischen Einzelheiten in der [README](../README.de.md); was als Nächstes kommt, steht in der
[Roadmap](../ROADMAP.de.md).

Die Bilder zeigen erfundene Beispielnotizen.

## Inhalt

- [Was Note4ALL ist](#about)
- [Note4ALL öffnen](#start)
- [Die Joplin-Web-App](#web-app)
- [Dieselben Notizen in den Joplin-Apps](#joplin-apps)
- [Die Online-Ansicht](#online-view)
- [Die Hilfe-Knöpfe (i)](#help-icons)
- [Suchen](#search)
- [Nach Tags filtern](#tag-filter)
- [Zuletzt bearbeitet](#recent)
- [Verweise zwischen Notizen](#backlinks)
- [Notizen verknüpfen (Zettelkasten)](#link-notes)
- [Netzansicht und Mindmap](#network-view)
- [Ausblenden und Spalten anordnen](#hide)
- [Bereiche, Mehrfachauswahl, Ziehen, Sortieren](#navigation)
- [Favoriten, Pins, Symbole und Farben](#marks)
- [Hell und dunkel](#appearance)
- [Ansicht: Abstand, Schrift, Breite](#view-settings)
- [In Joplin öffnen, Link kopieren, drucken](#open-in-joplin)
- [Bilder, Anhänge und große Notizen](#attachments)
- [Kartenlinks unter Fotos](#map-links)
- [Das Menü „Mehr“](#more-menu)
- [Notizen und Notizbücher anlegen](#create)
- [Schnellnotiz](#quick-note)
- [Eine Notiz bearbeiten](#edit)
- [Der formatierte Editor](#editor)
- [Das Menüband](#ribbon)
- [Automatisch speichern](#autosave)
- [Was die Meldungen beim Speichern bedeuten](#edit-messages)
- [Seitenverlauf: frühere Fassungen](#history)
- [Notizen und Notizbücher verschieben](#move)
- [Ein Notizbuch umbenennen](#rename)
- [Tags hinzufügen und entfernen](#tags-edit)
- [Bilder und Dateien hinzufügen](#attachments-upload)
- [Der Papierkorb](#trash)
- [Tastenkürzel](#shortcuts)
- [Teilen per Link](#share)
- [Standortdaten auf geteilten Seiten](#share-location)
- [Deine Links verwalten](#share-manage)
- [Was der Empfänger sieht](#share-recipient)
- [Auf dem Handy](#phone)
- [Auf dem Startbildschirm](#home-screen)
- [Aus anderen Apps an Note4ALL teilen](#share-target)
- [Testfunktionen](#test-features)
- [Was wo bleibt (Datenschutz)](#privacy)
- [Diagnose für die Fehlersuche](#diagnostics)
- [Für Admins](#admin)
- [Probleme und Hilfe](#help)

<a id="about"></a>
## Was Note4ALL ist

Note4ALL holt deine [Joplin](https://joplinapp.org)-Notizen in deine Nextcloud. Joplin ist eine Notiz-App für
Computer und Handy; sie legt deine Notizen als Dateien in einem Ordner deiner Nextcloud ab (meist `Joplin/`).
Note4ALL zeigt dieselben Notizen im Browser, auf zwei Arten:

- **Note4ALL** – die Online-Ansicht: Notizen direkt vom Server lesen, suchen, bearbeiten, ordnen und teilen,
  ohne Kopie im Browser.
- **Joplin-Web-App** – der volle Joplin-Editor im Browser, wenn dein Admin sie anbietet (aus, bis sie eingeschaltet ist).

Deine Notizen bleiben auf deinem eigenen Server. Nichts wird an andere geschickt – außer du teilst selbst einen Link
oder öffnest einen Kartenlink (siehe [Kartenlinks](#map-links)).

<a id="start"></a>
## Note4ALL öffnen

1. Melde dich an deiner Nextcloud an.
2. Öffne oben das App-Menü und klicke auf **Note4ALL**: Die Online-Ansicht öffnet sich.
3. Hat dein Admin die Joplin-Web-App eingeschaltet, steht im Menü ein zweiter Eintrag, **Joplin-Web-App**.

Als Benutzer musst du nichts einrichten: Deine Notizen werden im Ordner `Joplin/` deiner Dateien gefunden. Liegt
dein Joplin-Ordner woanders, stellst du ihn unter *Persönliche Einstellungen → Note4ALL* ein (für die
Online-Ansicht). Die Web-App (**Joplin-Web-App**) startet, sobald dein Admin sie eingeschaltet und eingerichtet hat (siehe
[Für Admins](#admin)).

<a id="web-app"></a>
## Die Joplin-Web-App

**Note4ALL** öffnet die Joplin-Web-App. Sie funktioniert wie Joplin auf dem Computer: links die Notizbücher, in der
Mitte die Notizen, rechts der Editor.

- **Erster Start:** Die Web-App lädt deine Notizen vom Server. Bei vielen Notizen dauert das; du siehst
  *Fetched items: x/y*. Die Notizbücher erscheinen eventuell erst am Ende – das ist normal.
- **Anhänge** werden geladen, wenn du die Notiz öffnest, zu der sie gehören.
- **Nur ein Tab:** Die Web-App kann immer nur in einem Browser-Tab offen sein.
- **Anmeldung:** Die Web-App hat eine eigene Anmeldung, die beim Öffnen aus Nextcloud für dich angelegt wird. Sie
  endet, wenn du dich von Nextcloud abmeldest oder den Browser schließt, nach 7 Tagen ohne Nutzung, spätestens nach
  30 Tagen und wenn du dein Passwort änderst; öffne sie dann wieder aus dem Nextcloud-Menü.
- **Überall abmelden:** *Persönliche Einstellungen → Sicherheit → Note4ALL* meldet die Web-App in allen Browsern ab
  (zu sehen, wenn dein Admin eine Notizadresse eingerichtet hat).

Wichtig: Die Web-App legt eine **Kopie deiner Notizen in diesem Browser** ab, unverschlüsselt. Auf einem Computer,
den auch andere benutzen, nimm lieber die Online-Ansicht oder ein privates Fenster. Siehe
[Was wo bleibt](#privacy).

<a id="joplin-apps"></a>
## Dieselben Notizen in den Joplin-Apps

Damit du dieselben Notizen auf Computer und Handy hast, installiere dort Joplin und wähle als Synchronisationsziel
**Nextcloud**. Als Adresse (WebDAV-URL) nimmst du die WebDAV-Adresse deiner Dateien und hängst `/Joplin` an:

1. Öffne in Nextcloud **Dateien**, dann unten links die **Dateien-Einstellungen**.
2. Kopiere die Adresse unter **WebDAV**. Sie sieht so aus: `https://<deine-nextcloud>/remote.php/dav/files/<id>/`.
3. Hänge `Joplin` an und füge die Adresse in Joplin ein.

Nimm deinen Nextcloud-Benutzernamen und dein Passwort (oder ein App-Passwort). Änderungen laufen dann in beide
Richtungen: Was du in Joplin schreibst, erscheint in Note4ALL, und umgekehrt. Alles, was du in der Online-Ansicht
änderst, erreicht deine Joplin-Apps beim nächsten Sync.

Grenzen, die du kennen solltest:

- **Joplin vor 2.15** hat keinen Papierkorb und übergeht sein Feld (`deleted_time`): Eine Notiz oder ein Notizbuch, das
  du in der Online-Ansicht in den Papierkorb verschiebst, bleibt dort ganz normal sichtbar, und eine Änderung dort kann
  es wieder aus dem Papierkorb holen. Nutze auf allen Geräten Joplin 2.15 oder neuer.
- **Speichern schreibt die Notizdatei an Ort und Stelle**, wie Nextcloud es für Apps tut (nicht in eine temporäre
  Datei, die sie dann ersetzt). Hält der Server genau in diesem Moment an (Stromausfall, Prozess beendet), kann die
  Datei unvollständig bleiben; die Seite bestätigt das Speichern dann nicht, und Nextclouds *Versionen* behalten den
  Stand davor. Notizen sind klein, der Moment dauert wenige Millisekunden.

<a id="online-view"></a>
## Die Online-Ansicht

<img src="../screenshots/30-online-view-de.png" alt="Die Online-Ansicht: links die Notizbücher, in der Mitte die Notizen eines Notizbuchs, rechts die Notiz" width="720">

**Note4ALL Online** zeigt deine Notizen in drei Spalten, wie ein Datei-Explorer:

1. **Notizbücher** (links): *Alle Notizen*, *Zuletzt bearbeitet*, *Favoriten*, *Geteilt*, dann die Bereiche
   **Notizbücher**, **Verweise** (Verweise zwischen Notizen), **Tags** und **Ausgeblendet** und ganz unten der
   *Papierkorb*. Mit dem kleinen Pfeil klappst du ein Notizbuch auf oder zu. Siehe
   [Bereiche, Mehrfachauswahl, Ziehen, Sortieren](#navigation).
2. **Inhalt** (Mitte): die Unter-Notizbücher und Notizen des gewählten Notizbuchs. Der Pfad oben (zum Beispiel
   *Arbeit › Projekte › Projekt Nordlicht*) führt dich wieder nach oben; der Knopf **⋯** daneben öffnet das Menü
   dieses Notizbuchs (*Notizbuch-Aktionen*). **+ Neu** legt Notizen und Notizbücher an (siehe [Anlegen](#create)).
3. **Notiz** (rechts): die gewählte Notiz. Ist Bearbeiten erlaubt, öffnet sie gleich im [Editor](#edit); sonst in
   der Leseansicht mit den Knöpfen **In Joplin öffnen**, **Link kopieren**, **Seitenverlauf**, **Ansicht**, **Anhang**
   und **Mehr**. Unter dem Titel steht eine graue Zeile: wann die Notiz zuletzt geändert wurde (zum Beispiel *vor 2
   Tagen*; zeigst du mit der Maus darauf, siehst du das genaue Datum), ihr Notizbuch-Pfad (ein Klick öffnet das
   Notizbuch) und ihre Tags.

Was die Zeichen bedeuten:

- ein Kästchen: eine Aufgabe; abgehakt und durchgestrichen, wenn erledigt; ein rotes Datum, wenn sie fällig ist,
- farbige Etiketten wie `#garten`: Tags,
- 📎: die Notiz hat Anhänge,
- Symbol, Farbpunkt, ★ (Favorit) und Pin neben Notizbüchern und Notizen: hier per Rechtsklick gesetzt oder in Joplin
  mit dem Plugin Notebook Multitool. Das Symbol ist Joplins eigenes Notizbuch-Symbol; Farbe, Reihenfolge und Favorit
  stehen im Format des Multitools, der Pin als eigener Eintrag (`pin`), den ältere Multitool-Versionen einfach übergehen,
- ein Personen-Symbol: per Link geteilt (siehe [Teilen per Link](#share)).

Durch Ansehen ändert sich nie eine Notiz; geschrieben wird nur, was du bewusst tust (bearbeiten, anlegen,
verschieben, Tags, Anhänge, Papierkorb). Beim ersten Mal liest der Server alle Notizen einmal; bei einer großen
Sammlung siehst du ein paar Minuten lang einen Fortschritt.

**Hell und dunkel:** Der Knopf ◐ (*Darstellung*) im Seitenkopf wählt Automatisch, Hell oder Dunkel (siehe
[Hell und dunkel](#appearance)).

<img src="../screenshots/66-online-dark-de.png" alt="Die Online-Ansicht im dunklen Modus" width="720">

Manche Knöpfe gibt es nur, wenn dein Admin das Bearbeiten in der Online-Ansicht erlaubt (siehe [Für Admins](#admin)).

<a id="help-icons"></a>
## Die Hilfe-Knöpfe (i)

<img src="../screenshots/64-help-de.png" alt="Ein geöffnetes Hilfe-Fenster neben seinem Knopf (i), mit einem kurzen Text und dem Link Mehr in der Anleitung" width="720">

Neben den wichtigsten Funktionen steht ein kleines rundes **(i)**: neben *Automatisch speichern*,
*Seitenverlauf*, *Ansicht*, *Mehr*, am Eintrag *Verweise auf diese Notiz* (bei geöffneter Notiz) und in den Dialogen zum Verschieben, Umbenennen, für Tags,
Anhänge, den Kartendienst, den Papierkorb und das Teilen.

- Klicke darauf: Ein kleines Fenster erklärt in zwei, drei Sätzen, was die Funktion tut.
- **Mehr in der Anleitung** öffnet den passenden Abschnitt dieser Anleitung in einem neuen Tab (in der Sprache deiner
  Nextcloud: Deutsch, Englisch oder Spanisch).
- **Schließen** mit ✕, der Escape-Taste oder einem Klick daneben. Mit der Tastatur: Tab bis zum (i) und Enter; der
  Fokus springt in das Fenster, Tab geht weiter zu ✕ und zum Link.

<a id="search"></a>
## Suchen

<img src="../screenshots/32-online-search-de.png" alt="Eine Suche über alle Notizbücher mit zwei gefundenen Notizen" width="720">

1. Klicke oben in das Suchfeld (*Titel, Text, Tags (#tag) und Verweise (link:) suchen*).
2. Tippe ein Wort. Die Liste zeigt alle Notizen aus allen Notizbüchern, deren Titel, Text oder Tags es enthalten.
3. Klicke auf eine Notiz, um sie zu öffnen.

Tipps:

- Tippe `#` und einen Tag-Namen (zum Beispiel `#reise`), um nur Notizen mit diesem Tag zu sehen.
- Tippe `link:` und einen Notiztitel in Anführungszeichen (zum Beispiel `link:"Einkaufsliste"`), um die Notizen zu
  finden, die auf diese Notiz verweisen (siehe [Verweise zwischen Notizen](#backlinks)).

<a id="tag-filter"></a>
## Nach Tags filtern

<img src="../screenshots/31-online-tags-de.png" alt="Ein Filter nach einem Tag; vorne das Menü einer Notiz (Rechtsklick)" width="720">

1. Klicke links auf einen Tag. Die mittlere Spalte zeigt alle Notizen mit diesem Tag, aus allen Notizbüchern.
2. Klicke weitere Tags an, um sie zu kombinieren. Wähle, ob eine Notiz **alle davon** oder **eines davon** haben
   muss.
3. Klicke auf ein Tag-Etikett über der Liste, um es auf *nicht #tag* umzuschalten: Dann fehlen die Notizen mit diesem
   Tag.
4. **Filter leeren** zeigt wieder alles.

Mit einem Rechtsklick auf einen Tag (auf dem Handy: lange drücken, siehe [Auf dem Handy](#phone)) gibt es mehr:
*Nach diesem Tag filtern*, *Notizen mit diesem Tag ausschließen*, *Nur diesen Tag*, *Tag ausblenden*.

<a id="recent"></a>
## Zuletzt bearbeitet

<img src="../screenshots/63-recent-de.png" alt="Die Liste Zuletzt bearbeitet: die zuletzt geänderten Notizen, die neueste zuerst" width="720">

**Zuletzt bearbeitet** oben in der linken Spalte zeigt die Notizen, die in den letzten 14 Tagen geändert wurden, die
neueste zuerst (höchstens 50). Es zählen Änderungen von überall: aus der Online-Ansicht, der Web-App und deinen
Joplin-Apps (nach deren Sync).

<a id="backlinks"></a>
## Verweise zwischen Notizen

<img src="../screenshots/55-backlinks-de.png" alt="Unter einer Notiz die Liste Verlinkt von mit den Notizen, die auf sie verweisen; links der Bereich Verweise" width="720">

In Joplin kannst du eine Notiz mit einer anderen verlinken. Die Online-Ansicht zeigt diese Verweise in beide
Richtungen:

- **Verlinkt von (n)** unter einer Notiz in der Leseansicht (**Mehr → Leseansicht**) zeigt die Notizen, die auf sie verweisen, mit ihrem Notizbuch. Ein Klick
  öffnet sie.
- Der Bereich **Verweise** in der linken Spalte hat:
  - **Verweise auf diese Notiz (n)**: die Notizen, die auf die gerade offene Notiz verweisen,
  - **Ohne Verweise**: Notizen, die auf keine andere Notiz verweisen und auf die keine andere verweist.
- In der Suche findet `link:"Titel"` die Notizen, die auf eine Notiz mit diesem Titel verweisen.

**Eine Notiz beim Bearbeiten verlinken** (formatierter Editor): Tippe `[[`, oder drücke Strg+K (oder den Link-Knopf) und
nutze **Oder eine Notiz verlinken**. Tippe einen Teil des Titels, wähle die Notiz mit den Pfeiltasten und Enter. Der
Editor schreibt einen Joplin-Link `[Titel](:/id)`; er funktioniert in jeder Joplin-App und zählt bei *Verlinkt von*.
Fügst du die Adresse einer Notiz der Online-Ansicht ein (*Link kopieren*), wird daraus ebenfalls so ein Link. Oder
zieh eine Notiz aus der Liste in den Text (siehe [Eine Notiz bearbeiten](#edit)).

Es zählen nur Notizen, die du sehen darfst: keine Konfliktkopien, nichts aus dem Papierkorb und nichts, was du
ausgeblendet hast.

<a id="link-notes"></a>
## Notizen verknüpfen (Beispiel: die Zettelkasten-Methode)

Verweise machen aus einzelnen Notizen ein Netz von Gedanken. Eine bekannte Arbeitsweise dafür ist die
**Zettelkasten**-Methode: Jede Notiz hält **einen Gedanken** in eigenen Worten fest, und du verweist von ihr auf die
Notizen, auf denen sie aufbaut oder denen sie widerspricht. Mit der Zeit findest du dich über Verweise zurecht, nicht
nur über Notizbücher oder Tags.

**Ein kleines Beispiel mit drei Notizen:**

1. *Schlaf und Gedächtnis* – „Im Schlaf sortiert das Gehirn, was tagsüber gelernt wurde.“ Verweist auf *Verteiltes
   Wiederholen*.
2. *Verteiltes Wiederholen* – „Wiederholen in wachsenden Abständen hält länger.“ Verweist auf *Lernplan für die
   Prüfung*.
3. *Lernplan für die Prüfung* – „Jedes Kapitel nach 1, 3 und 7 Tagen wiederholen, nie in der Nacht davor.“ Verweist
   zurück auf *Schlaf und Gedächtnis*.

**So entsteht ein Verweis:** Tippe beim Bearbeiten `[[` und einen Teil des Titels, wähle die Notiz und drücke Enter
(oder Strg+K und *Oder eine Notiz verlinken*). Der Editor schreibt einen Joplin-Link `[Titel](:/id)`, der in jeder
Joplin-App funktioniert.

**Verweisen zurück folgen:** Unter einer Notiz zeigt **Verlinkt von (n)** die Notizen, die auf sie verweisen – im
Beispiel wird *Verteiltes Wiederholen* von *Schlaf und Gedächtnis* verlinkt. In der linken Spalte zeigt
**Verweise auf diese Notiz (n)** sie für die gerade offene Notiz, und `link:"Titel"` in der Suche findet sie (siehe
[Verweise zwischen Notizen](#backlinks)).

**Lose Notizen finden:** **Ohne Verweise** im Bereich *Verweise* zeigt die Notizen, die auf keine andere verweisen und
auf die keine verweist – im Zettelkasten sind das die Zettel, die noch auf ihren Platz warten. Öffne einen, überlege,
zu welchem Gedanken er gehört, und setze einen Verweis.

Tipps: ein Gedanke pro Notiz, ein Titel, der den Gedanken nennt, und neben jedem Verweis ein Satz, *warum* er dort steht.

<a id="network-view"></a>
## Netzansicht und Mindmap

<img src="../screenshots/70-network-view-de.png" alt="Die Netzansicht: Notizen als Punkte, Verweise als Pfeile, eingefärbt nach Notizbuch; die Nachbarn der Notiz unter der Maus sind hervorgehoben" width="720">

Die **Netzansicht** zeigt, wie deine Notizen verknüpft sind. Öffne eine Notiz und wähle **⋯ → In der Netzansicht
zeigen** (in der Leseansicht auch der Knopf **Netzansicht** über der Notiz). Sie öffnet sich in der rechten Spalte:

- **Umfang:** **Diese Notiz** (die Notiz und die mit ihr verknüpften Notizen), **Notizbuch „…“** (alle Notizen ihres
  Notizbuchs) oder **Alle** (alle deine Notizen). Bei *Diese Notiz* legt **Tiefe** 1 oder 2 fest, wie viele
  Verweis-Schritte entfernt Notizen gezeigt werden.
- Jeder Punkt ist eine Notiz, seine Farbe das Notizbuch (die Legende steht unten), seine Größe die Zahl seiner
  Verweise. Ein Pfeil zeigt von der Notiz, die den Verweis enthält, zu der Notiz, auf die er verweist.
- **Zeig mit der Maus auf eine Notiz**, um ihre Nachbarn hervorzuheben; ein **Klick** öffnet die Notiz. Zoomen mit
  **+** / **−** oder dem Mausrad, Ziehen am Hintergrund verschiebt, **⤢** zeigt alles, **✕** schließt die
  Netzansicht.
- Mit der Tastatur: Die Pfeiltasten wechseln von Notiz zu Notiz, Enter öffnet eine. **Als Liste** zeigt dieselben
  Notizen als Liste, zum Beispiel für Screenreader.

<a id="mind-map"></a>
<img src="../screenshots/71-mind-map-de.png" alt="Die Mindmap: ein Notizbuch in der Mitte, seine Unter-Notizbücher als Kästen und seine Notizen als Punkte" width="720">

Die **Mindmap** zeigt ein Notizbuch als Baum: das Notizbuch in der Mitte, seine Unter-Notizbücher als Kästen, seine
Notizen als Punkte. Ein Klick auf ein Notizbuch klappt es auf oder zu, ein Klick auf eine Notiz öffnet sie (Tastatur:
Pfeiltasten, rechts und links klappen auf und zu, Enter öffnet eine Notiz). Du öffnest sie mit **Mindmap** oben in
der Netzansicht oder mit **Als Mindmap zeigen** im Menü eines Notizbuchs (Rechtsklick).

Gut zu wissen: Die Netzansicht zeigt nur, sie ändert nie eine Notiz. Sie lässt weg, was die Listen ausblenden
(ausgeblendete Notizen und Notizbücher, Konfliktkopien, den Papierkorb), und verschlüsselte Notizen. Höchstens 2000
Notizen werden auf einmal gezeigt (rund um eine Notiz die nächsten, sonst die zuletzt geänderten); sind es mehr, sagt es die Statuszeile. Zusammen mit der
[Zettelkasten-Methode](#link-notes) zeigt sie, wo sich deine Gedanken ballen und welche Notizen noch allein stehen.

<a id="hide"></a>
## Ausblenden und Spalten anordnen

Du kannst die Online-Ansicht aufräumen. Das ändert **nur diese Ansicht** – deine Notizen in Joplin bleiben, wie sie
sind.

- **Notizbuch, Notiz oder Tag ausblenden:** Rechtsklick und *Ausblenden* (*Notiz ausblenden*, *Tag ausblenden*).
  Eine Zeile wie *2 Notizbücher ausgeblendet · anzeigen / verwalten* holt sie zurück.
- **Spaltenbreite:** Ziehe die Linie zwischen zwei Spalten (oder nimm dort die Pfeiltasten).
- **Spalte einklappen:** der Knopf « oben in der Spalte.

Diese Einstellungen werden in deinem Nextcloud-Konto gespeichert, du findest sie also auf jedem Gerät wieder.

<a id="navigation"></a>
## Bereiche, Mehrfachauswahl, Ziehen, Sortieren

<img src="../screenshots/72-navigation-de.png" alt="Die linke Spalte mit Bereichen, Symbolen, Farbpunkten, Favoriten und einem Pin; drei Notizen in der Liste ausgewählt" width="720">

**Bereiche:** Die linke Spalte hat die Bereiche **Notizbücher**, **Verweise**, **Tags** und **Ausgeblendet**. Ein
Klick auf die Überschrift eines Bereichs klappt ihn zu; ziehe die Linie zwischen zwei Bereichen (oder nimm dort die
Pfeiltasten), um ihre Höhe zu ändern. Größen und zugeklappte Bereiche werden in deinem Konto gespeichert. Auf dem
Handy stehen die Bereiche untereinander.

**Viele auf einmal auf- und zuklappen:** **Gesamte Liste aufklappen** / **Gesamte Liste zuklappen** (die Knöpfe oben
oder das Menü eines Notizbuchs), **Alles darunter aufklappen** / **Alles darunter zuklappen** für ein Notizbuch
(Ziffernblock * und −).

**Mehrere auswählen:** Strg+Klick nimmt eine Notiz oder ein Notizbuch zur Auswahl dazu, Umschalt+Klick wählt einen
zusammenhängenden Abschnitt, Strg+A wählt alles in einer Spalte, Umschalt+Pfeiltasten erweitern die Auswahl. Eine Leiste zeigt *n
ausgewählt* mit **Verschieben …** und **In den Papierkorb**; beides kannst du direkt danach rückgängig machen. Escape
hebt die Auswahl auf.

**Ziehen** (am Computer mit Maus): Zieh Notizen oder Notizbücher – eines oder mehrere – auf ein Notizbuch (*hinein*)
oder zwischen zwei Notizbücher (eine Linie: *daneben einordnen*, in deiner eigenen Reihenfolge). Auch die
Notizliste des offenen Notizbuchs ist ein Ziel. Ziele, die nicht erlaubt sind, sind ausgegraut; ein Notizbuch, über
dem du die Maus hältst, klappt nach einem Moment auf, die Liste rollt, wenn du an ihren Rand kommst, und Escape
bricht ab. Zieh eine Notiz in den Text der Notiz, die du gerade bearbeitest, um einen Verweis auf sie einzufügen.

**Notizbücher sortieren:** **Eigene Reihenfolge** (deine Reihenfolge: ziehen oder *Nach oben* / *Nach unten* mit
Alt+↑ / Alt+↓), **Name A–Z** oder **Name Z–A** – in der Überschrift des Bereichs *Notizbücher* oder mit
*Unterordner sortieren* im Menü eines Notizbuchs. Deine eigene Reihenfolge ist dieselbe wie im Plugin Notebook
Multitool für Joplin.

**Menüs:** Ein Rechtsklick öffnet das eigene Menü von Note4ALL auf Notizbüchern, Notizen und Tags (Umschalt+Rechtsklick
öffnet das Menü des Browsers; in Textfeldern und im Editor bekommst du immer das Menü des Browsers).

<a id="marks"></a>
## Favoriten, Pins, Symbole und Farben

<img src="../screenshots/75-symbol-picker-de.png" alt="Der Dialog Symbol wählen mit Suchfeld, Gruppen und dem Hinweis Wird als Joplin-Symbol gespeichert" width="720">

Klicke mit der rechten Maustaste auf ein Notizbuch oder eine Notiz:

- **Als Favorit:** Es wird mit ★ markiert und oben in der linken Spalte unter **Favoriten** aufgeführt.
- **Anheften:** Es bleibt oben in seiner Liste (mit einem Pin markiert), auch wenn die Liste sortiert ist.
- **Symbol wählen …** (Notizbücher): Such dir ein Emoji aus oder such danach (zum Beispiel *Haus*). Es wird als
  Joplins eigenes Notizbuch-Symbol gespeichert, Joplin auf dem Computer zeigt es also auch. **Symbol entfernen**
  nimmt es wieder weg.
- **Farbe** (Notizbücher): eine von neun Farben, als Punkt neben der Zahl der Notizen.

Farben, deine eigene Reihenfolge und Favoriten werden im Format des Plugins
[Notebook Multitool](https://github.com/notDIRK/joplin-plugin-notebook-multitool) gespeichert, Joplin mit dem Plugin
zeigt also dasselbe; der Pin ist ein zusätzlicher Eintrag, den ältere Versionen des Plugins einfach übergehen. Daten
anderer Plugins bleiben genau so, wie sie waren. Deine Joplin-Apps bekommen die Änderung beim nächsten Sync. Zum
Setzen der Markierungen muss das Bearbeiten eingeschaltet sein.

<a id="appearance"></a>
## Hell und dunkel

<img src="../screenshots/66-online-dark-de.png" alt="Die Online-Ansicht im dunklen Modus" width="720">

Der Knopf ◐ (**Darstellung**) im Seitenkopf wählt **Automatisch (wie das System)**, **Hell** oder **Dunkel**.
*Automatisch* folgt dem Design, das du in Nextcloud gewählt hast, sonst der Einstellung deines Geräts. Die Wahl wird
für dein Konto gespeichert und gilt für die Notizen, den Editor, den Seitenverlauf und die Dialoge. Im selben Menü
steht **Diagnose kopieren** (siehe [Diagnose](#diagnostics)).

<a id="view-settings"></a>
## Ansicht: Abstand, Schrift, Breite

<img src="../screenshots/52-view-settings-de.png" alt="Das geöffnete Feld Ansicht mit Zeilenabstand, Schriftgröße, Schriftart und Textbreite" width="720">

**Ansicht** (der Knopf *Aa Ansicht* über der Notiz und im Editor) ändert, wie Notizen aussehen, zum Lesen und zum
Bearbeiten:

- **Zeilenabstand:** Eng, Normal, Locker, Sehr locker,
- **Schriftgröße:** Klein, Normal, Groß, Sehr groß,
- **Schriftart:** Ohne Serifen, Mit Serifen, Feste Breite,
- **Textbreite:** Schmal, Mittel, Breit, Volle Breite.

Die Änderung wirkt sofort. Sie ändert **nur die Anzeige, nie die Notiz**. Sie ist eine Einstellung deines Kontos und
gilt deshalb auf jedem Gerät. Sie gilt auch für frühere Fassungen im Seitenverlauf und für Notizen im Papierkorb.
**Schließen**, Escape oder ein Klick daneben schließt das Feld.


<a id="open-in-joplin"></a>
## In Joplin öffnen, Link kopieren, drucken

Über jeder Notiz (im Editor unter **Mehr**):

- **In Joplin öffnen** öffnet die Notiz in der Joplin-App auf diesem Gerät (wenn Joplin installiert ist und die
  Notiz dort schon synchronisiert wurde). Der Browser fragt eventuell einmal, ob er Joplin öffnen darf.
- **Link kopieren** kopiert einen Link auf diese Notiz in der Online-Ansicht. Er funktioniert nur für dich (nach der
  Anmeldung), nicht für andere – um anderen eine Notiz zu zeigen, siehe [Teilen per Link](#share).
- **Drucken / als PDF** (unter **Mehr** oder per Rechtsklick auf die Notiz in der Liste) druckt die Notiz oder
  speichert sie als PDF. Aus dem Editor wechselt die Notiz dafür zuerst in die Leseansicht.

<a id="attachments"></a>
## Bilder, Anhänge und große Notizen

<img src="../screenshots/34-online-note-image-de.png" alt="Eine Notiz mit einem Bild" width="720">

- **Bilder** erscheinen direkt in der Notiz. Andere Dateien (PDF, Dokumente) erscheinen als Links zum Herunterladen.
- **Bilder von anderen Webseiten** werden nicht geladen (zum Schutz deiner Privatsphäre); sie werden zu Links.
- **Bilddaten:** Unter einem Foto siehst du eventuell, wann es aufgenommen wurde, und einen Link zu seinem Ort auf
  einer Karte (siehe [Kartenlinks](#map-links)).
- **Nicht gezeichnet:** Matheformeln, Diagramme (Mermaid) und Plugin-Inhalte erscheinen als einfacher Text.
- **Große Notizen** erscheinen zuerst als einfacher Text. Bis 4 MB gibt es den Knopf *Formatiert anzeigen*.
- **Verschlüsselte Notizen** (Joplins Ende-zu-Ende-Verschlüsselung) können hier nicht angezeigt werden; du siehst
  einen Hinweis. Den Schlüssel haben nur deine Joplin-Apps.
- **Signierte PDFs** und andere Dateien verändert Note4ALL nie.

Wie du selbst Bilder und Dateien hinzufügst, steht unter [Bilder und Dateien hinzufügen](#attachments-upload).

<a id="map-links"></a>
## Kartenlinks unter Fotos

<img src="../screenshots/62-map-links-de.png" alt="Der Dialog Kartendienst wählen mit OpenStreetMap, Google Maps und Apple Karten" width="720">

Enthält ein Foto in einer Notiz den Ort, an dem es aufgenommen wurde, steht darunter *Ort: … – auf OpenStreetMap
öffnen ↗* und *(Koordinaten gehen an OpenStreetMap)*.

- Die Koordinaten gehen **erst beim Klick auf den Link** an den Kartendienst. Das Anzeigen der Notiz schickt nichts
  irgendwohin.
- **Kartendienst wählen** (unter dem Foto) legt fest, wohin der Link führt: **OpenStreetMap** (Standard), **Google
  Maps** oder **Apple Karten**; dazu **Nextcloud Maps**, wenn diese App auf deiner Nextcloud installiert ist. Klicke
  auf **Speichern**. Das ist eine Einstellung deines Kontos.

Willst du den Ort gar nicht in deinen Fotos haben, schalte beim Hochladen *Bilddaten behalten* aus (siehe
[Bilder und Dateien hinzufügen](#attachments-upload)).

<a id="more-menu"></a>
## Das Menü „Mehr“

Der Knopf **Mehr** (⋯) über einer Notiz sammelt, was du mit ihr tun kannst:

- **Verschieben …** – in ein anderes Notizbuch (siehe [Verschieben](#move)),
- **Tags bearbeiten** – siehe [Tags](#tags-edit),
- **Anhang einfügen …** – siehe [Bilder und Dateien hinzufügen](#attachments-upload),
- **Leseansicht** – zeigt die Notiz zum Lesen statt im Editor; **Im Editor öffnen** bringt sie zurück,
- **Drucken / als PDF** – siehe [Drucken](#open-in-joplin),
- **Seitenverlauf** – siehe [Seitenverlauf](#history),
- **Exportieren …** – nur bei eingeschalteten Testfunktionen, mit *Test* gekennzeichnet (siehe
  [Testfunktionen](#test-features)),
- **In den Papierkorb …** – siehe [Der Papierkorb](#trash).

Das Menü eines Notizbuchs (Rechtsklick darauf oder der Knopf **⋯** neben dem Pfad oben in der mittleren Spalte) hat:
*Neues Unter-Notizbuch …*, *Verschieben …*, *Umbenennen …*, *In den Papierkorb …*, dazu Ausblenden und Teilen. Das
Rechtsklick-Menü einer Notiz in der Liste hat ebenfalls *Verschieben …* und *In den Papierkorb …*.

Diese Einträge gibt es nur, wenn dein Admin das Bearbeiten in der Online-Ansicht erlaubt; verschlüsselte Notizen
haben weniger davon.

<a id="create"></a>
## Notizen und Notizbücher anlegen

<img src="../screenshots/56-new-note-de.png" alt="Das Menü des Knopfs Neu: Neue Notiz, Neues Notizbuch, Neues Unter-Notizbuch" width="720">

Klicke oben in der mittleren Spalte auf **+ Neu**:

- **Neue Notiz** – eine neue Notiz im Notizbuch, in dem du gerade bist. Sie öffnet sich im Editor, der Cursor steht
  im Titel. Angelegt wird die Notiz beim ersten Speichern (siehe [Automatisch speichern](#autosave)); bis dahin zeigt
  die Liste *jetzt · noch nicht gespeichert*.
- **Neues Notizbuch …** – tippe unter **Name** den Namen, wähle unter **Wo?** den Ort (oberste Ebene oder in einem anderen Notizbuch) und
  klicke auf **Anlegen**.
- **Neues Unter-Notizbuch** – ein neues Notizbuch in dem, in dem du gerade bist.

Eine neue Notiz braucht ein Notizbuch: Hast du noch keines, lege zuerst eines an. Neue Notizen und Notizbücher
erscheinen in deinen Joplin-Apps nach deren nächstem Sync.

<a id="quick-note"></a>
## Schnellnotiz

<img src="../screenshots/74-quick-note-de.png" alt="Eine gerade geschriebene Schnellnotiz im Notizbuch Schnellnotizen, in der Liste als neu markiert" width="720">

**Schnellnotiz** im Seitenkopf (auf dem Handy das Symbol ⚡) oder **Alt+N** irgendwo auf der Seite (auf dem Mac nicht beim Tippen) legt sofort eine
neue Notiz an und setzt den Cursor in ihren Text. Die erste Zeile wird beim Tippen zum Titel. Die Notiz kommt in dein
**Standard-Notizbuch**: Du wählst es unter **Aa Ansicht → Standard-Notizbuch für neue Notizen**; in der linken Spalte
ist es mit *Standard* markiert. Ohne Standard-Notizbuch legt Note4ALL beim ersten Mal ein Notizbuch **Schnellnotizen**
an und nimmt es von da an.

<a id="edit"></a>
## Eine Notiz bearbeiten

<img src="../screenshots/39-edit-de.png" alt="Eine Notiz im Editor: die Leiste mit Automatisch speichern, der Titel, der Schalter Formatiert / Markdown und der Text" width="720">

1. Öffne die Notiz. Ist Bearbeiten erlaubt, öffnet sie gleich im Editor. Auf dem Handy erscheint die Tastatur erst,
   wenn du in den Text tippst.
2. Ändere den **Titel** oder den **Text**. Der Text öffnet sich im [formatierten Editor](#editor), wie in einer
   Textverarbeitung; oder schalte auf **Markdown** um, dann siehst du den reinen Text mit seinen Formatierungszeichen.
3. Ist **Automatisch speichern** an (Standard), werden deine Änderungen von selbst gespeichert, auch wenn du die
   Notiz verlässt; einen Knopf zum Schließen gibt es nicht. Ist es aus, klicke auf **Speichern**; verlässt du die
   Notiz vorher, fragt Note4ALL nach. Siehe [Automatisch speichern](#autosave).

**Leseansicht:** Unter **Mehr** (⋯) zeigt **Leseansicht** die Notiz zum Lesen, **Im Editor öffnen** bringt sie zurück
in den Editor.

**Eine Notiz verlinken durch Ziehen** (am Computer mit Maus): Zieh eine Notiz aus der Liste in den Text der Notiz, die
du gerade bearbeitest. An der Stelle, wo du loslässt, steht dann ein Link `[Titel](:/id)`, auch im Markdown-Feld.

Gut zu wissen:

- Speichern ändert **nur diese eine Notiz**. Deine Joplin-Apps bekommen die Änderung beim nächsten Sync.
- Eine Notiz, die woanders geändert wurde, wird nie überschrieben (siehe [die Meldungen](#edit-messages)).
- Noch nicht gespeicherter Text steht nur in der Seite. Bei eingeschaltetem automatischem Speichern versucht die
  Seite ihn trotzdem zu speichern, wenn du sie verlässt oder der Tab in den Hintergrund geht; ohne Verbindung ist er
  beim Schließen des Fensters weg.
- Das Feld **Was beim Bearbeiten passiert** erklärt, was geschützt ist und was nicht. Nextcloud hebt ältere Fassungen
  deiner Notizen auf, wenn seine App *Versionen* eingeschaltet ist; du findest sie im [Seitenverlauf](#history).

**Eine Notiz öffnet in der Leseansicht?** Dann lässt sie sich hier nicht bearbeiten, und eine kurze Zeile unter den
Knöpfen sagt, warum: eine verschlüsselte Notiz, eine Konfliktkopie, eine HTML-Notiz, in Joplin gesperrt oder im
Papierkorb, größer als 1 MB, ein Ordner, der nur zum Lesen mit dir geteilt ist, ein Sync-Ordner mit Joplins
Ende-zu-Ende-Verschlüsselung, oder dein Admin hat das Bearbeiten abgeschaltet. Solche Notizen bearbeitest du in
Joplin.

<a id="editor"></a>
## Der formatierte Editor

<img src="../screenshots/50-editor-de.png" alt="Der formatierte Editor mit dem Menüband über dem Text" width="720">

Der Editor zeigt die Notiz formatiert: Überschriften, fetter Text, Listen, Kästchen, Tabellen und Bilder sehen
aus wie beim Lesen. Die Notiz bleibt eine normale Joplin-Notiz in Markdown.

**Der Schalter Formatiert / Markdown** über dem Text wechselt den Editor jederzeit. *Markdown* zeigt den reinen Text
mit seinen Formatierungszeichen (`# Überschrift`, `**fett**`), für Fortgeschrittene. Deine Wahl wird für dein Konto
gespeichert.

**Das Menüband** über dem Text enthält die Knöpfe zum Formatieren (siehe [Das Menüband](#ribbon)): Überschriften
1–3, fett, kursiv, unterstrichen, durchgestrichen, hervorheben, Listen und Checklisten, Einzug, Zitat, Code, Tabelle,
Link, Trennlinie, Datei anhängen, rückgängig und wiederholen. In einer Tabelle erscheint der Reiter **Tabelle**
(**Zeile einfügen**, **Spalte einfügen**, **Zeile löschen**, **Spalte löschen**, **Tabelle löschen**). Ein Bild machst du mit seinem Griff (*Ziehen ändert die Größe*) oder mit
**Bildgröße** kleiner oder größer. Ein Klick auf ein Kästchen hakt es ab oder wieder aus. Links können zu
Webadressen (`https://…`), E-Mail (`mailto:…`) und anderen Notizen führen. Fährst du mit der Maus über einen Knopf,
siehst du sein Tastenkürzel (siehe [Tastenkürzel](#shortcuts)).

**Sicherer Modus – nur was du änderst, ändert sich.** Beim Speichern wird jeder Teil der Notiz, den du nicht
angefasst hast, genau so zurückgeschrieben, wie er war, Byte für Byte. Nur die Absätze, Listen oder Tabellen, die du
geändert hast, werden neu geschrieben.

<img src="../screenshots/51-editor-protected-de.png" alt="Ein geschützter Teil mit gestricheltem Rahmen und dem Knopf Quelle bearbeiten" width="720">

**Geschützte Teile.** Manches kann der Editor nicht anzeigen, ohne es zu verändern: Matheformeln, Diagramme
(Mermaid), HTML, Kopfdaten (Front Matter) am Anfang einer Notiz, Fußnoten und Referenz-Links sowie seltenes Markdown.
Diese Stellen erscheinen als **Geschützter Teil** mit **gestricheltem Rahmen** und einer Vorschau und bleiben genau
so, wie sie geschrieben sind. Um einen zu ändern, klicke auf **Quelle bearbeiten**: Du bearbeitest das Markdown
dieses Teils, und es wird genau so gespeichert, wie du es schreibst.

**Notizen, die als Markdown öffnen.** Kann der Editor eine Notiz nicht ohne Änderungen anzeigen, öffnet sie als
Markdown mit dem Hinweis *Diese Notiz wird als Markdown bearbeitet: Der formatierte Editor kann sie nicht ohne
Änderungen anzeigen. Es wurde nichts verändert.* Das Gleiche gilt für sehr große Notizen und wenn der Editor nicht
geladen werden konnte.

Grenzen: Ein Absatz oder eine Liste, die du änderst, wird im eigenen Markdown-Stil des Editors geschrieben (zum
Beispiel `-` für Aufzählungen). Bilder von anderen Webseiten lädt auch der Editor nicht; eingefügter Text behält nur
seinen Text und sichere Links.

<a id="ribbon"></a>
## Das Menüband

<img src="../screenshots/73-ribbon-classic-de.png" alt="Das klassische Menüband mit benannten Gruppen und dem Reiter Tabelle, während der Cursor in einer Tabelle steht" width="720">

Die Knöpfe des Editors stehen in einem **Menüband** wie in Office-Programmen, mit einem Satz klarer Symbole (hell und
dunkel):

- **Reiter:** **Start** (Schriftart, Absatz, Listen), **Einfügen** (Link, Notiz verlinken, Anhang, Tabelle, Linie,
  Codeblock), **Ansicht** (Ansicht einstellen) und **Notiz** (die Aktionen der Notiz, auch unter **⋯**). Steht der
  Cursor in einer Tabelle, erscheint der Reiter **Tabelle**; ist ein Bild ausgewählt, der Reiter **Bild**.
- **Vereinfacht** (die Voreinstellung) zeigt eine Zeile Knöpfe; **Klassisch** zeigt größere Knöpfe in benannten
  Gruppen (Schriftart, Absatz, Listen). Umschalten kannst du rechts neben den Reitern; deine Wahl wird für dein Konto
  gespeichert.
- **Einklappen** kannst du das Menüband mit dem Pfeil rechts oder mit **Strg+F1**; noch einmal holt es zurück.
- **Rückgängig**, **Wiederholen** und der Speicherstand (*Speichert …*, *Gespeichert*) stehen in der Zeile der Notiz
  darüber.
- **Tastentipps:** Drück die linke **Alt**-Taste allein und lass sie los: Auf den Reitern und Knöpfen erscheinen Buchstaben; tippe
  einen, um ihn zu nutzen. AltGr und Strg+Alt zeigen sie nie, Zeichen wie @ € { tippst du also wie immer.
- Zeigst du mit der Maus auf einen Knopf, siehst du seinen Namen und sein Tastenkürzel. Auf dem Handy ist das
  Menüband eine Zeile, die du seitlich schiebst, mit größeren Knöpfen.

<a id="autosave"></a>
## Automatisch speichern

<img src="../screenshots/53-autosave-de.png" alt="Die Leiste des Editors mit dem Schalter Automatisch speichern und dem Status Gespeichert" width="720">

Der Schalter **Automatisch speichern** steht in der Leiste über dem Text. Er ist standardmäßig **an** und eine
Einstellung deines Kontos (auf jedem Gerät gleich).

**An:** Die Notiz wird etwa 2 Sekunden nach deiner letzten Eingabe gespeichert, außerdem wenn du eine andere Notiz
öffnest, *Zurück* gehst oder die Seite verlässt. Die Leiste zeigt *Speichert …*, *Gespeichert · vor 5 s* oder
*Ungespeichert*. Strg+S speichert sofort. Denk daran: Jeder gespeicherte
Stand erreicht beim nächsten Sync alle deine Geräte, auch halbe Sätze.

**Angehalten, wenn die Notiz woanders geändert wurde.** Wurde die Notiz inzwischen geändert (auf einem anderen Gerät
oder in Joplin), hört das Speichern auf: *Angehalten – nicht gespeichert*. Nichts wird überschrieben und keine Kopie
angelegt, bis du wählst:

- **Meine Fassung als Kopie speichern** – dein Text wird eine neue Notiz daneben; oder
- **Neuere Fassung laden** – deine Änderungen gehen dann verloren.

**Schutz vor Versehen.** Wurde die Notiz geleert oder hat sie mehr als die Hälfte eines längeren Texts verloren, wird
sie nicht von selbst gespeichert: *Viel Text gelöscht – automatisch speichern wartet.*, und die Leiste zeigt *Nicht gespeichert – bitte bestätigen*.
Klicke auf **Trotzdem speichern**, wenn du das so wolltest.

**Aus:** Geschrieben wird erst, wenn du auf **Speichern** klickst. Verlässt
du die Notiz mit ungespeicherten Änderungen, fragt Note4ALL nach: **Speichern** (schreibt die Notiz, dann geht es
weiter), **Verwerfen** (deine Änderungen gehen verloren) oder **Abbrechen** (zurück zum Text).

<a id="edit-messages"></a>
## Was die Meldungen beim Speichern bedeuten

<img src="../screenshots/41-edit-conflict-de.png" alt="Die Meldung, dass die Notiz woanders geändert und deine Fassung als Kopie gespeichert wurde" width="720">

- **Gespeichert – erscheint in Joplin nach dem nächsten Sync.** (bei ausgeschaltetem automatischem Speichern; sonst
  zeigt die Leiste nur *Gespeichert*) Alles erledigt. Der Server hat die Notiz geschrieben
  und geprüft.
- **Angehalten – nicht gespeichert** (bei automatischem Speichern): Die Notiz wurde inzwischen woanders geändert.
  Siehe [Automatisch speichern](#autosave).
- **Die Notiz wurde inzwischen woanders geändert.** (bei ausgeschaltetem automatischem Speichern, wenn du auf
  *Speichern* klickst): Jemand (oder eine deiner Joplin-Apps) hat die Notiz geändert, während du bearbeitet hast.
  Nichts wurde überschrieben: Dein Text wurde als **neue Notiz** mit *(Kopie aus der Online-Ansicht)* im Titel
  gespeichert, im selben Notizbuch (ohne Tags), in der Liste mit *neu* markiert. Du siehst jetzt die andere Fassung.
  Vergleiche beide, übernimm, was du brauchst, in eine davon und lösche danach die Kopie.
- **Joplin synchronisiert gerade – bitte gleich noch einmal.** Nichts wurde gespeichert; dein Text steht noch im
  Feld. Warte kurz und klicke auf **Noch einmal speichern** (bei automatischem Speichern versucht es die Seite von
  selbst erneut).
- **Speichern nicht bestätigt** oder **Nicht gespeichert.** Dein Text steht noch im Feld. Sieh dir die Notiz in Joplin
  an. Kopiere deinen Text an einen sicheren Ort, wenn du unsicher bist.

<a id="history"></a>
## Seitenverlauf: frühere Fassungen

<img src="../screenshots/54-history-de.png" alt="Der Seitenverlauf: eine Liste früherer Fassungen und die Änderungen einer Fassung gegenüber jetzt" width="720">

Nextcloud hebt frühere Fassungen deiner Notizdateien auf (seine App *Versionen*): eine bei jeder Änderung, ob durch
eine Joplin-App oder in der Online-Ansicht. **Seitenverlauf** (über der Notiz oder unter **Mehr**) zeigt sie. Aus dem
Editor wechselt die Notiz dafür in die Leseansicht (ungespeicherte Änderungen werden vorher gespeichert oder Note4ALL
fragt); schließt du den Seitenverlauf, bist du wieder im Editor.

1. Klicke auf **Seitenverlauf**. Die Liste rechts zeigt die Fassungen mit Datum und Uhrzeit; *aktuell* steht bei der
   Notiz, wie sie jetzt ist.
2. Klicke auf eine Fassung. **Änderungen** zeigt, was sich von jetzt unterscheidet, formatiert wie in der Notiz:
   Hinzugekommenes markiert (*+ hinzugekommen seit damals*), Entferntes durchgestrichen (*− seitdem entfernt*),
   Unverändertes zusammengefaltet. **Ganze Fassung** zeigt die Fassung als Notiz, **Markdown** die geänderten Zeilen
   des Texts. Mehrere Fassungen in einer Minute unterscheiden sich durch die Sekunden.
3. Um sie zurückzuholen, klicke auf **Als neue Fassung wiederherstellen**. Der Dialog fragt, wohin:
   - **In diese Notiz übernehmen** (Standard): Titel und Text von damals werden als neueste Fassung gespeichert;
     Notizbuch, Tags und Anhänge bleiben, wie sie jetzt sind. Der jetzige Stand bleibt im Seitenverlauf. Der Knopf
     heißt **Übernehmen**.
   - **Als neue Notiz**: Die alte Fassung wird eine neue Notiz im selben Notizbuch, mit Datum und Uhrzeit der Fassung
     im Titel. Der Knopf heißt **Als Notiz anlegen**.

Wurde die Notiz inzwischen woanders geändert, wird nichts überschrieben: Note4ALL legt dann eine Kopie an.

Gut zu wissen: Verglichen wird nur der Text, Anhänge sind nicht Teil des Verlaufs. Nextcloud dünnt alte Fassungen mit
der Zeit aus (zum Beispiel eine pro Tag nach einem Tag, eine pro Woche nach 30 Tagen) und löscht sie, wenn der Platz
knapp wird. Wiederherstellen geht nur, solange das Bearbeiten erlaubt ist; HTML-Fassungen lassen sich nicht wiederherstellen.
Verschlüsselte Notizen haben keinen Seitenverlauf. Ist die App *Versionen* auf deiner Nextcloud aus, sagt der Seitenverlauf das;
bitte deinen Admin, sie einzuschalten.

<a id="move"></a>
## Notizen und Notizbücher verschieben

<img src="../screenshots/57-move-de.png" alt="Der Dialog Verschieben mit einem Suchfeld und der Liste der Notizbücher" width="720">

**Über das Menü:** **Mehr → Verschieben …** über einer Notiz oder *Verschieben …* im Menü einer Notiz oder eines
Notizbuchs (Rechtsklick oder der Knopf **⋯** neben dem Pfad).

1. Such das Ziel in der Liste oder tippe einen Teil des Namens in **Notizbuch suchen**.
2. Wähle es aus und klicke auf **Nach „…“ verschieben**. Ein Notizbuch kann auch auf die **Oberste Ebene (in keinem
   anderen Notizbuch)**.

**Durch Ziehen** (am Computer mit Maus): Zieh eine Notiz oder ein Notizbuch – oder mehrere ausgewählte – auf ein
Notizbuch in der linken Spalte oder in die Notizliste des offenen Notizbuchs. Lege ein Notizbuch auf der Überschrift
*Notizbücher* ab, um es auf die oberste Ebene zu bringen, oder zwischen zwei Notizbüchern, um es dort einzuordnen. Auf
dem Handy geht Ziehen nicht; nimm dort das Menü. Mehr unter
[Bereiche, Mehrfachauswahl, Ziehen, Sortieren](#navigation).

Nur das Notizbuch ändert sich; Text, Tags, Anhänge und Verweise bleiben. Ein Notizbuch zieht mit allem um, was darin
ist. Ein Notizbuch kann nicht in sich selbst oder eines seiner Unter-Notizbücher.

**Rückgängig:** Direkt danach hat die Meldung *„…“ nach „…“ verschoben* einen Knopf **Rückgängig** (auch Strg+Z,
solange die Meldung zu sehen ist). Deine Joplin-Apps zeigen die Änderung nach ihrem nächsten Sync.

<a id="rename"></a>
## Ein Notizbuch umbenennen

<img src="../screenshots/58-rename-de.png" alt="Der Dialog Notizbuch umbenennen mit dem Namensfeld" width="720">

1. Öffne das Menü des Notizbuchs: Rechtsklick darauf oder der Knopf **⋯** neben dem Pfad oben in der mittleren
   Spalte.
2. Wähle **Umbenennen …**, tippe den neuen **Namen** und klicke auf **Umbenennen**.

Seine Notizen und Unter-Notizbücher bleiben, wie sie sind. Direkt danach bietet die Meldung **Rückgängig** an. Wurde
der Name inzwischen woanders geändert, wird nichts geschrieben; versuch es noch einmal. Deine Joplin-Apps zeigen den
neuen Namen nach ihrem nächsten Sync.

Eine Notiz benennst du um, indem du im [Editor](#edit) ihren Titel änderst.

<a id="tags-edit"></a>
## Tags hinzufügen und entfernen

<img src="../screenshots/59-tags-edit-de.png" alt="Das Tag-Feld unter dem Titel: vorgeschlagene Tags und ein neuer Tag zum Anlegen" width="720">

1. Klicke unter dem Notiztitel auf **＋ Tag** (oder **Mehr → Tags bearbeiten**).
2. Tippe einen Namen. Die Liste zeigt **Vorgeschlagene Tags**; Enter fügt den ersten hinzu. Bei einem Namen, den es
   noch nicht gibt, steht **Neuen Tag „…“ anlegen**.
3. Um einen Tag von dieser Notiz zu entfernen, klicke auf das **×** an seinem Etikett. Der Tag bleibt für deine
   anderen Notizen.

Gibt es schon einen Tag mit demselben Namen (egal in welcher Groß- und Kleinschreibung), wird dieser genommen statt
eines zweiten.

**Vorsicht:** Hast du einen Tag per Link geteilt, wird jede Notiz, der du diesen Tag **später** gibst, über diesen
Link ebenfalls sichtbar.

<a id="attachments-upload"></a>
## Bilder und Dateien hinzufügen

<img src="../screenshots/61-attach-de.png" alt="Der Dialog Anhang einfügen mit dem Ablagefeld und dem Schalter Bilddaten behalten" width="720">

Es gibt mehrere Wege, einer Notiz Bilder und Dateien hinzuzufügen:

- **Mehr → Anhang einfügen …** (in der Leseansicht auch **Anhang** über der Notiz): Zieh Dateien in das Feld (*Dateien hierher ziehen*)
  oder klicke auf **Dateien wählen** – auch mehrere auf einmal. Die Dateien kommen ans Ende der Notiz.
- **Im Editor:** **Datei anhängen** auf dem Reiter **Einfügen** des Menübands, einen Screenshot mit Strg+V **einfügen** oder eine Datei
  per **Ziehen und Ablegen** in den Text bringen. Die Datei kommt an die Stelle des Cursors.
- **Auf dem Handy:** **Foto aufnehmen** (die Kamera), **Aus Fotos** (deine Fotomediathek) oder **Datei wählen (auch
  mehrere)**.

**Bilddaten behalten (Aufnahmezeit, Ort)** – dieser Schalter entscheidet, was mit den Daten in Fotos passiert:

- **An** (Standard): Aufnahmezeit, Ort und Kamera bleiben in der Bilddatei und werden unter dem Bild gezeigt. Sie
  erreichen mit dem Sync alle deine Joplin-Geräte, und jeder, dem du die Datei schickst, kann den Ort sehen.
- **Aus:** Note4ALL entfernt diese Daten vor dem Speichern. Das Foto auf deinem Gerät bleibt, wie es ist. Formate,
  die sich nicht bereinigen lassen (zum Beispiel HEIC oder Video), werden dann abgelehnt; schalte den Schalter ein
  oder wandle die Datei um.

Deine Wahl wird für das nächste Mal gemerkt. Geteilte Links zeigen den Ort nur, wenn du dort *Standortdaten
mitteilen* einschaltest (siehe [Standortdaten auf geteilten Seiten](#share-location)).

Grenzen: höchstens **20 MB je Datei**. **HTML- und SVG-Dateien werden nicht angenommen**, weil sie Programmcode
enthalten können – Tipp: als PDF speichern. Jede Datei wird für sich geschrieben und geprüft; *Übrige Dateien
abbrechen* stoppt nur die, die noch warten. Eine neue Notiz muss zuerst gespeichert sein (tippe einen Titel oder
Text), dann kannst du Anhänge hinzufügen.

**Einen Anhang entfernen:** Unter einem Bild nimmt *Aus der Notiz entfernen* nur den Verweis aus dem Text (bei
anderen Dateien: den Link im Editor löschen). Die Datei selbst
räumt Joplin später auf; bis dahin kannst du den Schritt im [Seitenverlauf](#history) rückgängig machen.

<a id="trash"></a>
## Der Papierkorb

<img src="../screenshots/60-trash-de.png" alt="Der Papierkorb mit einer Notiz und einer Zeile für Notizen, die zusammen in den Papierkorb gegangen sind" width="720">

**In den Papierkorb …** (unter **Mehr** oder im Menü einer Notiz oder eines Notizbuchs) legt eine Notiz – oder ein
Notizbuch mit allem darin – in **Joplins Papierkorb**. Nichts wird endgültig gelöscht. Nach dem nächsten Sync liegt
es auch im Papierkorb deiner Joplin-Apps. Direkt danach bietet die Meldung **Rückgängig** an.

**Papierkorb** unten in der linken Spalte zeigt, was darin liegt. Eine Notiz im Papierkorb kann nur gelesen werden.

- **Wiederherstellen** legt es dorthin zurück, wo es war. Gibt es das Notizbuch einer Notiz nicht mehr oder liegt es
  selbst im Papierkorb, wählst du, wohin die Notiz kommt; ein Notizbuch, dessen übergeordnetes Notizbuch fehlt, kommt
  auf die oberste Ebene.
- Das Wiederherstellen eines **Notizbuchs** holt zurück, was mit ihm in den Papierkorb kam: die Notizen und
  Notizbücher darunter, deren Papierkorb-Zeit höchstens 2 Sekunden von der des Notizbuchs abweicht (Joplin legt sie
  wenige Millisekunden nacheinander hinein). Was du vorher einzeln gelöscht hast (mehr als 2 Sekunden früher), bleibt
  im Papierkorb, ebenso der Inhalt eines Unter-Notizbuchs, das dort bleibt. Joplins eigenes *Wiederherstellen* holt
  alles unter dem Notizbuch zurück.
- **Zusammen in den Papierkorb gegangen: …** ist eine Zeile für Einträge, die im selben Moment ohne ihr Notizbuch in
  den Papierkorb gegangen sind. Geöffnet steht dort, warum: *Das Verschieben eines Notizbuchs in den Papierkorb brach
  mittendrin ab* nur, wenn Note4ALL selbst festgehalten hat, dass sein eigenes Verschieben abbrach; sonst *im selben
  Moment*, z. B. Notizen, die du in Joplin zusammen gelöscht hast. **Wiederherstellen** legt alle zurück, wo sie
  waren; du kannst auch jeden Eintrag einzeln wiederherstellen.
- Verschiebst du ein Notizbuch nach so einem Abbruch noch einmal in den Papierkorb, bekommen die Einträge des
  abgebrochenen Laufs die neue Zeit mit, damit das Wiederherstellen des Notizbuchs alles zurückholt. Notizen, die du
  vorher einzeln gelöscht hattest (auch mehrere auf einmal in Joplin), behalten ihre eigene Zeit: Beim Wiederherstellen
  des Notizbuchs bleiben sie im Papierkorb.

**Endgültig löscht nur Joplin:** wenn du dort den Papierkorb leerst, oder automatisch nach der in Joplin eingestellten
Frist (Standard 90 Tage). Note4ALL löscht nie endgültig.

<a id="shortcuts"></a>
## Tastenkürzel

Auf dem Mac nimmst du ⌘ statt Strg (und ⌥ statt Alt).

**Im Editor:**

| Tasten | Wirkung |
|---|---|
| Strg+S | sofort speichern |
| Strg+1 | Checkliste; auf einer Checklisten-Zeile: abhaken oder wieder aushaken |
| Strg+Alt+1, 2, 3 | Überschrift 1, 2, 3 (noch einmal: zurück zu normalem Text) |
| Strg+B, Strg+I, Strg+U | fett, kursiv, unterstrichen |
| Strg+Alt+X | durchgestrichen |
| Strg+Alt+H | hervorheben |
| Strg+E | Code |
| Strg+K | Link |
| Strg+. | Aufzählung |
| Strg+/ (deutsche Tastatur: Strg+Umschalt+7) | nummerierte Liste |
| Tab, Umschalt+Tab | Listenpunkt einrücken, ausrücken; Tab in der letzten Zelle einer Tabelle fügt eine Zeile an |
| Strg+Z, Strg+Y (Mac: ⌘Z, ⌘⇧Z) | rückgängig, wiederholen |
| Alt (allein gedrückt und losgelassen) | Tastentipps im Menüband |
| Strg+F1 | Menüband einklappen oder zeigen |

In der Werkzeugleiste wechseln die Pfeiltasten zwischen den Knöpfen, Escape führt zurück in den Text. In *Quelle
bearbeiten* beendet Escape oder Strg+Enter die Eingabe. Zeichen, die du mit AltGr tippst (etwa ² ³ { @ €), werden
immer getippt, nie als Tastenkürzel verstanden.

**Sonst:**

| Tasten | Wirkung |
|---|---|
| Strg+Z | Verschieben, Umbenennen oder Papierkorb rückgängig machen, solange die Meldung zu sehen ist (nicht im Editor oder in einem Textfeld) |
| Umschalt+F10 oder die Menütaste | Menü einer Notiz, eines Notizbuchs oder Tags in der Liste öffnen |
| Pfeil nach unten auf *Mehr* oder *⋯* | dieses Menü öffnen |
| Pfeiltasten auf einer Spaltenlinie | Spaltenbreite ändern |
| Escape | Dialog, Menü, Hilfe-Fenster oder Seitenverlauf schließen |
| Enter in einem Namensfeld | bestätigen (anlegen, umbenennen) |
| ? | alle Tastenkürzel zeigen (auch der Knopf ⌨ neben der Suche und der Link in jedem Hilfe-Fenster) |
| / oder Strg+E | zur Suche |
| Alt+N | [Schnellnotiz](#quick-note) ins Standard-Notizbuch |
| Strg+Alt+N | neue Notiz (im gezeigten Notizbuch) |
| Strg+Klick, Umschalt+Klick, Strg+A, Umschalt+Pfeiltasten | mehrere Notizen oder Notizbücher auswählen; Escape hebt die Auswahl auf |
| Alt+↑, Alt+↓ | Notizbuch nach oben oder unten schieben (eigene Reihenfolge) |
| Ziffernblock * und − | alles unter einem Notizbuch auf- oder zuklappen |
| Pfeil hoch, runter (Pos1, Ende) | voriges oder nächstes Notizbuch bzw. Notiz in der Spalte; rechts, links: Notizbuch auf- oder zuklappen |
| F2 oder Doppelklick auf ein Notizbuch | umbenennen |
| Entf auf einer Notiz in der Liste | in den Papierkorb (fragt vorher; Enter bestätigt, die Meldung bietet Rückgängig an) |
| Enter oder Pfeil runter im Titel des Editors | weiter zum Text |

Die Kürzel der Seite (?, /, Strg+E, die Pfeiltasten) wirken, wenn kein Textfeld den Fokus hat.

<a id="share"></a>
## Teilen per Link

<img src="../screenshots/35-share-dialog-de.png" alt="Der Teilen-Dialog für ein Notizbuch" width="720">

Du kannst eine Notiz, ein ganzes Notizbuch oder alle Notizen mit einem Tag jemandem ohne Nextcloud-Konto zeigen. Die
Person bekommt einen Link auf eine Seite, die sie **nur lesen** kann.

1. Klicke in der Online-Ansicht mit der rechten Maustaste auf die Notiz, das Notizbuch oder den Tag (auf dem Handy:
   lange drücken, siehe [Auf dem Handy](#phone)).
2. Wähle **Teilen …**. Der Dialog sagt, wie viele Notizen sichtbar werden.
3. Wähle:
   - **mit Unter-Notizbüchern** (bei einem Notizbuch),
   - **Läuft ab nach** … Tagen – jeder Link endet,
   - ein **Passwort** (**Erzeugen** macht ein gutes; dein Admin kann eines vorschreiben),
   - ob dein Anzeigename gezeigt wird,
   - **Standortdaten mitteilen** – standardmäßig aus (siehe [Standortdaten](#share-location)).
4. Klicke auf **Link erstellen**, dann auf **Kopieren**, und schicke den Link.
5. Schicke das Passwort **auf einem anderen Weg** als den Link (zum Beispiel den Link per E-Mail, das Passwort per
   Telefon).

**Nicht mitgeteilt werden:** Tags und Multitool-Markierungen, Notizen und Notizbücher, die du ausgeblendet hast,
verschlüsselte Notizen, Konflikte und der Papierkorb. **Vorsicht bei Tags:** Ein Link auf einen Tag zeigt auch jede
Notiz, der du diesen Tag **später** gibst.

**Anhänge:** Der Empfänger kann die Anhänge der geteilten Notizen öffnen und herunterladen. Fotos werden ohne ihre
Standortdaten weitergegeben, außer du schaltest sie ein (siehe nächster Abschnitt).

Steht im Menü *Teilen – vom Admin nicht freigegeben* (oder dass das Element verschlüsselt oder ausgeblendet ist),
lässt es sich nicht teilen. Ein Element, das schon geteilt ist, zeigt stattdessen **Freigabe verwalten …**.

<a id="share-location"></a>
## Standortdaten auf geteilten Seiten

Handys speichern in jedem Foto, wo und wann es aufgenommen wurde – oft ist das deine Wohnadresse. Deshalb lassen
geteilte Seiten diese Daten standardmäßig weg:

- **Standortdaten mitteilen aus** (Standard): Fotos (JPEG, PNG, WebP, GIF) erscheinen ohne Ort, Aufnahmezeit und
  Kameradaten; Note4ALL entfernt die Daten beim Senden aus einer Kopie, deine Originale bleiben unverändert. Bilder,
  die sich nicht bereinigen lassen (HEIC, TIFF, AVIF, über 20 MB), und **Videos** werden gar nicht gezeigt, weil
  Handys den Ort auch in sie schreiben.
- **An:** Bilder und Videos werden so ausgeliefert, wie sie gespeichert sind, mit ihren Standortdaten.
- **Bereinigt werden nur Bilder.** PDFs, Office-Dokumente, ZIP-Archive und alle anderen Dateien werden immer genau so
  ausgeliefert, wie sie gespeichert sind, mit allem, was in ihnen steckt (Autor, Kommentare, frühere Bearbeitungen,
  eingebettete Fotos samt Ort). Signierte PDFs bleiben intakt. Prüfe solche Dateien, bevor du sie teilst.

Der Schalter gilt je Link, im Teilen-Dialog und unter **Ändern** in *Geteilt*; er wirkt mit **Speichern** oder **Link
erstellen**. Links, die vor Note4ALL 0.5.0 erstellt wurden, haben ihn nach dem Update **aus**.

<a id="share-manage"></a>
## Deine Links verwalten

<img src="../screenshots/36-share-link-de.png" alt="Direkt nach dem Erstellen eines Links: Kopieren, Abrufzähler, Link aktiv, Neuer Link, Endgültig widerrufen" width="720">

Direkt nach dem Erstellen zeigt der Dialog den Link mit **Kopieren**, dem Abrufzähler, **Link aktiv**, **Neuer Link**
und **Endgültig widerrufen**. Später findest du alle Links an einer Stelle:

Klicke links oben auf **Geteilt**. Du siehst alle deine Links mit Status, Ablaufdatum und Zahl der Abrufe. Für jeden
Link:

- **Ändern** – Ablaufdatum, Passwort, die Anzeige deines Namens und *Standortdaten mitteilen* ändern,
- **Kopieren** – den Link noch einmal kopieren,
- **Deaktivieren** / **Aktivieren** – den Link pausieren (er zeigt dann „ungültig“) und wieder einschalten,
- **Neuer Link** – der alte Link funktioniert sofort nicht mehr; schicke den neuen,
- **Widerrufen** – die Freigabe endgültig löschen (die Seite fragt noch einmal nach).

Der Abrufzähler speichert keine IP-Adressen. Abgelaufene Links werden 30 Tage nach ihrem Ende gelöscht.

<a id="share-recipient"></a>
## Was der Empfänger sieht

<img src="../screenshots/38-shared-page-de.png" alt="Die geteilte Seite: die Liste der geteilten Notizen und eine Notiz" width="720">

1. Der Empfänger öffnet den Link in einem beliebigen Browser – ohne Konto, ohne App.
2. Gibt es ein Passwort, tippt er es einmal ein; dieser Browser merkt es sich bis zu 12 Stunden.
3. Er sieht die Liste der geteilten Notizen und kann sie durchklicken. Bilder der geteilten Notizen werden angezeigt
   (ohne Standortdaten, außer du hast sie eingeschaltet).

Der Empfänger kann die Seite nicht ändern, Suchmaschinen finden sie nicht, und sie führt keine Skripte aus. Links auf
Notizen, die nicht geteilt sind, erscheinen als „(nicht geteilte Notiz)“; *Verlinkt von* zeigt nur Notizen aus
demselben Link. Nach 10 falschen Passwörtern ist der Link 15 Minuten gesperrt.

<a id="phone"></a>
## Auf dem Handy

<img src="../screenshots/33-online-mobile-de.png" alt="Auf dem Handy: erst die Notizbücher, dann die Liste, dann die Notiz" width="720">

Auf einem kleinen Bildschirm zeigt die Online-Ansicht immer eine Spalte: Notizbücher → Notizen → die Notiz. **Zurück**
oben führt einen Schritt zurück.

Das Menü eines Elements (teilen, ausblenden, filtern, verschieben) öffnet sich am Computer mit einem Rechtsklick. Auf
dem Handy drückst du das Element lange: Das klappt in Chrome auf Android; Safari auf dem iPhone öffnet das Menü
möglicherweise nicht (noch nicht getestet). Der Knopf **⋯** neben dem Pfad und der Knopf **Mehr** über einer Notiz
funktionieren überall.

<img src="../screenshots/65-editor-phone-de.png" alt="Der formatierte Editor auf dem Handy, mit dem Menüband in einer Zeile" width="720">

Bearbeiten geht auch auf dem Handy: Das Menüband ist eine Zeile, die du seitlich schiebst, und die Knöpfe
bleiben oben, über der Tastatur. **Foto aufnehmen** und **Aus Fotos** fügen Bilder direkt vom Handy ein (siehe
[Bilder und Dateien hinzufügen](#attachments-upload)). Verschieben durch Ziehen geht auf dem Handy nicht; nimm
**Verschieben …**.

<a id="home-screen"></a>
## Auf dem Startbildschirm

<img src="../screenshots/43-home-screen-de.png" alt="Tipp: Zum Startbildschirm hinzufügen, mit den Schritten für Android und iPhone" width="720">

Du kannst die Online-Ansicht auf den Startbildschirm deines Handys legen und wie eine App öffnen. Auf dem Handy
erscheint einmal unten ein Tipp (er geht nach 20 Sekunden von selbst oder mit ✕). Tippe auf **So geht's**, um die Schritte zu sehen:

- **Android (Chrome):** Menü ⋮ → *Zum Startbildschirm hinzufügen* oder *App installieren*.
- **iPhone (Safari):** Teilen □↑ → *Zum Home-Bildschirm*.

Von deinen Notizen wird nichts auf dem Handy gespeichert, deshalb braucht das Symbol eine Internetverbindung.
Eventuell musst du dich im neuen Fenster einmal an Nextcloud anmelden. (Getestet in Chrome; noch nicht auf einem
echten iPhone.)

<a id="share-target"></a>
## Aus anderen Apps an Note4ALL teilen

Liegt die Online-Ansicht auf dem Startbildschirm eines Android-Handys (aus Chrome installiert):

- **Teilen → Note4ALL:** Wähle in einer anderen App (Browser, Messenger) *Teilen* und dann **Note4ALL**. Die
  Online-Ansicht öffnet eine **neue Notiz**, gefüllt mit dem geteilten Titel, Text oder der Adresse.
- **Neue Notiz** als Verknüpfung: Drück lange auf das Note4ALL-Symbol auf dem Startbildschirm und wähle **New note**
  (*Neue Notiz*).

Die neue Notiz kommt in das Notizbuch der zuletzt geänderten Notiz. Eine Zeile über dem Titel sagt, dass der Text aus
einem geteilten Link oder einer anderen App kommt und noch nicht gespeichert ist: Prüfe ihn, bevor du speicherst. **Aus einer anderen App geteilter Text wird nie
automatisch gespeichert**, auch nicht bei eingeschaltetem *Automatisch speichern*: Klicke auf **Speichern**. Verlässt
du die Notiz, fragt Note4ALL nach *Speichern* / *Verwerfen* / *Abbrechen*. Eine über die Verknüpfung *New note*
geöffnete Notiz folgt wie gewohnt dem Schalter. Eine neue Notiz braucht ein Notizbuch: Hast du noch keines, lege
zuerst eines an. (Nur Android: Safari auf dem iPhone bietet
das Teilen an Web-Apps nicht an.)

<a id="test-features"></a>
## Testfunktionen

<img src="../screenshots/69-test-features-de.png" alt="Die persönlichen Einstellungen mit dem Schalter für Testfunktionen und das Menü Mehr mit Exportieren, gekennzeichnet als Test" width="720">

Testfunktionen sind unfertige Funktionen, die du früh ausprobieren kannst. Sie kommen **ohne Zusage**: Sie können sich
in der nächsten Version ändern oder wegfallen.

- Zuerst muss dein **Admin** sie erlauben (*Testfunktionen erlauben*).
- Dann schaltest **du** sie unter *Persönliche Einstellungen → Note4ALL → Testfunktionen* ein.
- In der Online-Ansicht sind sie mit **Test** gekennzeichnet.

**Exportieren** (die erste Testfunktion): **Mehr → Exportieren …** lädt die offene Notiz als ZIP-Datei in Markdown
herunter (mit Kopfdaten und ihren Anhängen). An deinen Notizen ändert sich nichts. Verschlüsselte Notizen lassen sich
nicht exportieren. Es läuft immer nur ein Export je Benutzer; startest du währenddessen einen zweiten, bittet dich die
Seite zu warten, bis der erste Download fertig ist. Der Server führt höchstens zwei Exporte gleichzeitig aus (aller
Benutzer) und hält auf seinem temporären Speicher Platz frei; ist er ausgelastet oder der Platz knapp, sagt die Seite
das und es wird nichts exportiert – versuch es später noch einmal.

<a id="privacy"></a>
## Was wo bleibt (Datenschutz)

- **Online-Ansicht:** Von deinen Notizen bleibt nichts im Browser (keine Datenbank, kein Cache). Gut für gemeinsam
  genutzte Computer. Deine Einstellungen (Spaltenbreiten, Ausgeblendetes, automatisches Speichern, Editor-Modus,
  Ansicht, Kartendienst) liegen in deinem Nextcloud-Konto.
- **Joplin-Web-App:** legt in jedem Browser, in dem du sie öffnest, eine **unverschlüsselte Kopie** deiner Notizen
  ab, auch wenn du Joplins Verschlüsselung nutzt. Das Abmelden von Nextcloud löscht diese Kopie **nicht**. Auf einem
  Computer, den auch andere benutzen, nimm ein privates Fenster oder lösche danach die Website-Daten in den
  Browser-Einstellungen. Auf deinen eigenen Geräten schützen Gerätesperre und Festplattenverschlüsselung die Kopie.
- **Fotos, die du hochlädst:** behalten Ort und Aufnahmezeit, außer du schaltest *Bilddaten behalten* aus.
- **Geteilte Links:** Wer den Link (und gegebenenfalls das Passwort) hat, kann lesen, was du geteilt hast, und die
  Anhänge herunterladen – bis der Link abläuft oder du ihn widerrufst. Standortdaten von Fotos nur, wenn du sie
  eingeschaltet hast. Die bereinigten Kopien seiner Bilder liegen in den App-Daten auf dem Server (nicht in deinen Dateien), bis der Link widerrufen, deaktiviert oder abgelaufen ist, höchstens 7 Tage.
- **Kartenlinks:** Die Koordinaten eines Fotos gehen erst beim Klick auf den Link an den Kartendienst.
- **Deine Notizen bleiben auf deinem Server.** Die Online-Ansicht stellt sie auf deinem Nextcloud-Server dar; nichts
  wird anderswohin geschickt.

<a id="diagnostics"></a>
## Diagnose für die Fehlersuche

Verhält sich die Online-Ansicht seltsam (eine Spalte bleibt leer, das Speichern hängt), sieht die Person, die dir hilft,
mit einem **Diagnose-Protokoll** mehr. Öffne das Menü **Darstellung** (der runde Knopf oben rechts) und wähle
**Diagnose kopieren**. Der Text landet in der Zwischenablage und wird in einem Dialog gezeigt – du kannst ihn lesen,
bevor du ihn weitergibst.

**Was drin ist:** die App-Version; der Browser (Name, Hauptversion, System, Fenstergröße); die Sprache und ob
Bearbeiten an ist; die letzten **500** Ereignisse dieser Seite: Anfragen (Methode, Adresse mit jeder ID ersetzt durch
`:id`, nur die *Namen* von Parametern wie `q` oder `folder`, nie ihre Werte, Status, Dauer und ob der Server deine
Notizen noch einliest), Skriptfehler (die Meldung ohne Teile in Anführungszeichen, Adressen und IDs, mit Datei und
Zeile) und die *Art* eines Ansichts- oder Notizwechsels (zum Beispiel „view folder“, „note open“, „edit start“).

**Was nicht drin ist:** keine Titel von Notizen, Notizbüchern oder Tags, keine Notiztexte, keine Suchbegriffe, keine
Dateinamen, keine IDs und nicht dein Benutzername. Als letzte Sicherung entfernt die Seite vor dem Kopieren jeden
Titel, den sie angezeigt hat, aus dem Text.

**Wo es liegt:** nur im Speicher dieses Browser-Tabs. Nichts wird gespeichert oder gesendet; es ist weg, wenn du die
Seite schließt oder neu lädst. Du entscheidest, ob du den kopierten Text weitergibst – zum Beispiel in einem Issue auf
GitHub.

<a id="admin"></a>
## Für Admins

Unter *Administrationseinstellungen → Note4ALL*:

- **Notizadresse** – ein zweiter Name deiner Nextcloud für die Joplin-Web-App (nötig, bevor die Web-App startet,
  außer du lässt sie bewusst auf der Nextcloud-Adresse laufen). Siehe [README](../README.de.md#notizadresse-admin).
- **Bearbeiten von Notizen in der Online-Ansicht erlauben** – standardmäßig an. Es gilt für Bearbeiten, Anlegen,
  Verschieben, Umbenennen, Tags, Anhänge, Wiederherstellen aus dem Seitenverlauf und den Papierkorb. Schaltest du es
  ab, liest die Online-Ansicht nur noch.
- **Versionen:** Die Seite zeigt, ob Nextcloud Dateiversionen aufhebt (App *Versionen*). Ohne sie gibt es keinen
  Seitenverlauf und kein Sicherheitsnetz für ältere Stände einer Notiz.
- **Testfunktionen** – standardmäßig aus. *Testfunktionen erlauben (jeder Benutzer schaltet sie selbst ein)*.
- **Teilen per Link** – standardmäßig aus. Wähle die Gruppen, die teilen dürfen, ob ein Passwort vorgeschrieben ist
  (standardmäßig ja), die voreingestellte und die längste Laufzeit (in Tagen), ob Notizbücher und Tags geteilt werden
  dürfen und die Höchstzahl aktiver Links je Benutzer. *Alle Links löschen* (mit angehakter Bestätigung) entfernt
  jeden Link. Die Teilen-Regeln von Nextcloud gelten zusätzlich; die strengere gewinnt. Nach dem Update auf 0.5.0
  teilen bestehende Links keine Standortdaten.

Bevor du die App endgültig entfernst, klicke auf *Alle Links löschen*. Einzelheiten: [README](../README.de.md) und
[SECURITY.md](../SECURITY.md) (Englisch).

<a id="help"></a>
## Probleme und Hilfe

- **„Es gibt keinen Ordner Joplin in deinen Dateien“** – dein Joplin-Ordner heißt anders oder liegt woanders. Stelle
  ihn unter *Persönliche Einstellungen → Note4ALL* ein.
- **Eine neue Notiz aus Joplin fehlt** – warte, bis Joplin synchronisiert hat, und lade die Seite neu.
- **Das Speichern hat aufgehört (*Angehalten*)** – die Notiz wurde woanders geändert; wähle *Meine Fassung als Kopie
  speichern* oder *Neuere Fassung laden* (siehe [Automatisch speichern](#autosave)).
- **Ein Teil einer Notiz hat einen gestrichelten Rahmen** – er ist geschützt; nimm *Quelle bearbeiten* (siehe
  [Der formatierte Editor](#editor)).
- **„Dein Nextcloud-Speicher ist voll“** – nichts wurde geschrieben; lösche Dateien in Nextcloud oder bitte deinen
  Admin um mehr Speicher.
- **Die Web-App hängt bei „Loading“** – schließe den Tab und öffne Note4ALL erneut aus dem Nextcloud-Menü.
- **Die Web-App sagt, du sollst deinen Admin fragen** – die Notizadresse ist noch nicht eingerichtet; das muss dein
  Admin einmal erledigen.
- **In der Online-Ansicht läuft etwas schief** – kopiere die [Diagnose](#diagnostics) und füge sie deiner Frage bei.
- **Etwas anderes** – frag deinen Nextcloud-Admin oder lege ein Issue an:
  <https://github.com/notDIRK/note4all/issues>. Bitte dort nie Passwörter oder Inhalte privater Notizen
  veröffentlichen.
