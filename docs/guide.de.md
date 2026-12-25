# Note4ALL-Anleitung

[English](guide.en.md) · **Deutsch** · [Español](guide.es.md)

Diese Anleitung erklärt jede Funktion von Note4ALL 0.4.0 Schritt für Schritt. Jeder Abschnitt hat einen festen Link
(zum Beispiel `guide.de.md#edit`), damit Hilfe-Knöpfe direkt dorthin führen können. Admins finden die technischen
Einzelheiten in der [README](../README.de.md); was als Nächstes kommt, steht in der [Roadmap](../ROADMAP.de.md).

Die Bilder zeigen erfundene Beispielnotizen.

## Inhalt

- [Was Note4ALL ist](#about)
- [Note4ALL öffnen](#start)
- [Die Joplin-Web-App](#web-app)
- [Dieselben Notizen in den Joplin-Apps](#joplin-apps)
- [Die Online-Ansicht](#online-view)
- [Suchen](#search)
- [Nach Tags filtern](#tag-filter)
- [Ausblenden und Spalten anordnen](#hide)
- [In Joplin öffnen, Link kopieren, drucken](#open-in-joplin)
- [Bilder, Anhänge und große Notizen](#attachments)
- [Eine Notiz bearbeiten](#edit)
- [Was die Meldungen beim Speichern bedeuten](#edit-messages)
- [Teilen per Link](#share)
- [Deine Links verwalten](#share-manage)
- [Was der Empfänger sieht](#share-recipient)
- [Auf dem Handy](#phone)
- [Auf dem Startbildschirm](#home-screen)
- [Was wo bleibt (Datenschutz)](#privacy)
- [Für Admins](#admin)
- [Probleme und Hilfe](#help)

<a id="about"></a>
## Was Note4ALL ist

Note4ALL holt deine [Joplin](https://joplinapp.org)-Notizen in deine Nextcloud. Joplin ist eine Notiz-App für
Computer und Handy; sie legt deine Notizen als Dateien in einem Ordner deiner Nextcloud ab (meist `Joplin/`).
Note4ALL zeigt dieselben Notizen im Browser, auf zwei Arten:

- **Note4ALL** – die Joplin-Web-App: der volle Joplin-Editor im Browser.
- **Note4ALL Online** – die Online-Ansicht: Notizen direkt vom Server lesen, suchen, bearbeiten und teilen, ohne
  Kopie im Browser.

Deine Notizen bleiben auf deinem eigenen Server. Nichts wird an andere geschickt – außer du teilst selbst einen Link.

<a id="start"></a>
## Note4ALL öffnen

1. Melde dich an deiner Nextcloud an.
2. Öffne oben das App-Menü. Dort stehen zwei Einträge:
   - **Note4ALL** für die Joplin-Web-App,
   - **Note4ALL Online** für die Online-Ansicht.
3. Klicke auf den gewünschten Eintrag.

Als Benutzer musst du nichts einrichten: Deine Notizen werden im Ordner `Joplin/` deiner Dateien gefunden. Liegt
dein Joplin-Ordner woanders, stellst du ihn unter *Persönliche Einstellungen → Note4ALL* ein (für die
Online-Ansicht). Die Web-App (**Note4ALL**) startet, sobald dein Admin sie eingerichtet hat (siehe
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
Richtungen: Was du in Joplin schreibst, erscheint in Note4ALL, und umgekehrt.

<a id="online-view"></a>
## Die Online-Ansicht

<img src="../screenshots/30-online-view-de.png" alt="Die Online-Ansicht: links die Notizbücher, in der Mitte die Notizen eines Notizbuchs, rechts die Notiz" width="720">

**Note4ALL Online** zeigt deine Notizen in drei Spalten, wie ein Datei-Explorer:

1. **Notizbücher** (links): *Alle Notizen*, deine Notizbücher mit ihren Unter-Notizbüchern und deine Tags. Mit dem
   kleinen Pfeil klappst du ein Notizbuch auf oder zu.
2. **Inhalt** (Mitte): die Unter-Notizbücher und Notizen des gewählten Notizbuchs. Der Pfad oben (zum Beispiel
   *Arbeit › Projekte › Projekt Nordlicht*) führt dich wieder nach oben.
3. **Notiz** (rechts): die gewählte Notiz.

Was die Zeichen bedeuten:

- ein Kästchen: eine Aufgabe; abgehakt und durchgestrichen, wenn erledigt; ein rotes Datum, wenn sie fällig ist,
- farbige Etiketten wie `#garten`: Tags,
- 📎: die Notiz hat Anhänge,
- Farben, Emoji und ★ neben Notizbüchern: in Joplin mit dem Plugin Notebook Multitool gesetzt,
- ein Personen-Symbol: per Link geteilt (siehe [Teilen per Link](#share)).

Die Online-Ansicht liest deine Notizen auf dem Server und zeigt sie nur an. Durch Ansehen ändert sich nie eine Notiz.
Beim ersten Mal liest der Server alle Notizen einmal; bei einer großen Sammlung siehst du ein paar Minuten lang einen
Fortschritt.

<a id="search"></a>
## Suchen

<img src="../screenshots/32-online-search-de.png" alt="Suche nach Lissabon: zwei Notizen über alle Notizbücher gefunden" width="720">

1. Klicke oben in das Suchfeld (*Titel, Text und Tags suchen*).
2. Tippe ein Wort. Die Liste zeigt alle Notizen aus allen Notizbüchern, deren Titel, Text oder Tags es enthalten.
3. Klicke auf eine Notiz, um sie zu öffnen.

Tipp: Tippe `#` und einen Tag-Namen (zum Beispiel `#reise`), um nur Notizen mit diesem Tag zu sehen.

<a id="tag-filter"></a>
## Nach Tags filtern

<img src="../screenshots/31-online-tags-de.png" alt="Filter nach dem Tag vegetarisch; vorne das Menü einer Notiz (Rechtsklick)" width="720">

1. Klicke links auf einen Tag. Die mittlere Spalte zeigt alle Notizen mit diesem Tag, aus allen Notizbüchern.
2. Klicke weitere Tags an, um sie zu kombinieren. Wähle, ob eine Notiz **alle davon** oder **eines davon** haben
   muss.
3. Klicke auf ein Tag-Etikett über der Liste, um es auf *nicht #tag* umzuschalten: Dann fehlen die Notizen mit diesem
   Tag.
4. **Filter leeren** zeigt wieder alles.

Mit einem Rechtsklick auf einen Tag (auf dem Handy: lange drücken, siehe [Auf dem Handy](#phone)) gibt es mehr:
*Nach diesem Tag filtern*, *Notizen mit diesem Tag ausschließen*, *Nur diesen Tag*, *Tag ausblenden*.

<a id="hide"></a>
## Ausblenden und Spalten anordnen

Du kannst die Online-Ansicht aufräumen. Das ändert **nur diese Ansicht** – deine Notizen in Joplin bleiben, wie sie
sind.

- **Notizbuch, Notiz oder Tag ausblenden:** Rechtsklick und *Ausblenden* (*Notiz ausblenden*, *Tag ausblenden*).
  Eine Zeile wie *2 Notizbücher ausgeblendet · anzeigen / verwalten* holt sie zurück.
- **Spaltenbreite:** Ziehe die Linie zwischen zwei Spalten (oder nimm dort die Pfeiltasten).
- **Spalte einklappen:** der Knopf « oben in der Spalte.

Diese Einstellungen werden in deinem Nextcloud-Konto gespeichert, du findest sie also auf jedem Gerät wieder.

<a id="open-in-joplin"></a>
## In Joplin öffnen, Link kopieren, drucken

Über jeder Notiz:

- **In Joplin öffnen** öffnet die Notiz in der Joplin-App auf diesem Gerät (wenn Joplin installiert ist und die
  Notiz dort schon synchronisiert wurde). Der Browser fragt eventuell einmal, ob er Joplin öffnen darf.
- **Link kopieren** kopiert einen Link auf diese Notiz in der Online-Ansicht. Er funktioniert nur für dich (nach der
  Anmeldung), nicht für andere – um anderen eine Notiz zu zeigen, siehe [Teilen per Link](#share).
- **Drucken / als PDF** (Rechtsklick auf die Notiz in der Liste) druckt die Notiz oder speichert sie als PDF.

<a id="attachments"></a>
## Bilder, Anhänge und große Notizen

<img src="../screenshots/34-online-note-image-de.png" alt="Eine Notiz mit dem Bild eines Beetplans" width="720">

- **Bilder** erscheinen direkt in der Notiz. Andere Dateien (PDF, Dokumente) erscheinen als Links zum Herunterladen.
- **Bilder von anderen Webseiten** werden nicht geladen (zum Schutz deiner Privatsphäre); sie werden zu Links.
- **Nicht gezeichnet:** Matheformeln, Diagramme (Mermaid) und Plugin-Inhalte erscheinen als einfacher Text.
- **Große Notizen** erscheinen zuerst als einfacher Text. Bis 4 MB gibt es den Knopf *Formatiert anzeigen*.
- **Verschlüsselte Notizen** (Joplins Ende-zu-Ende-Verschlüsselung) können hier nicht angezeigt werden; du siehst
  einen Hinweis. Den Schlüssel haben nur deine Joplin-Apps.

<a id="edit"></a>
## Eine Notiz bearbeiten

<img src="../screenshots/39-edit-de.png" alt="Die Notiz Einkaufsliste bearbeiten: Speichern, Abbrechen, Ungespeicherte Änderungen, das Textfeld, das Feld Was beim Bearbeiten passiert" width="720">

1. Öffne die Notiz.
2. Klicke auf **Bearbeiten**.
3. Ändere den **Titel** oder den **Text**. Der Text ist Markdown, wie in Joplin: `- ` beginnt einen Listenpunkt,
   `**fett**` macht fetten Text. Bilder stehen als `![…](:/…)` im Text – lass diese Zeilen, wie sie sind.
4. Klicke auf **Speichern**. Oder auf **Abbrechen**, um deine Änderungen zu verwerfen.

Während du bearbeitest, erinnert *Ungespeicherte Änderungen* daran, dass noch nichts gespeichert ist. Willst du die
Seite verlassen (andere Notiz, *Zurück*, Tab schließen), fragt sie vorher nach.

Gut zu wissen:

- Speichern ändert **nur diese eine Notiz**. Deine Joplin-Apps bekommen die Änderung beim nächsten Sync.
- Dein Text steht nur in der Seite, solange du tippst. Schließt du das Fenster oder bricht die Verbindung vor dem
  Speichern ab, ist der Text weg.
- Das Feld **Was beim Bearbeiten passiert** erklärt, was geschützt ist und was nicht. Kurz gesagt: Eine Notiz, die
  woanders geändert wurde, wird nie überschrieben (siehe nächster Abschnitt). Eine winzige Lücke von Millisekunden
  bleibt; für diesen Fall hebt Nextcloud die ältere Fassung in seinen Dateiversionen auf (wenn die App *Versions*
  eingeschaltet ist).

**Eine Notiz lässt sich hier nicht bearbeiten?** Bei verschlüsselten Notizen ist **Bearbeiten** sofort ausgegraut.
Bei anderen Notizen, die hier nicht bearbeitet werden können, wird der Knopf beim Klicken grau, und eine kurze Zeile
daneben sagt, warum: eine HTML-Notiz, in Joplin gesperrt oder im Papierkorb, größer als 1 MB, ein Ordner, der nur zum
Lesen mit dir geteilt ist, oder ein Sync-Ordner mit Joplins Ende-zu-Ende-Verschlüsselung. Solche Notizen bearbeitest
du in Joplin. Hat dein Admin das Bearbeiten abgeschaltet, gibt es den Knopf **Bearbeiten** gar nicht.

<a id="edit-messages"></a>
## Was die Meldungen beim Speichern bedeuten

<img src="../screenshots/41-edit-conflict-de.png" alt="Die Notiz wurde inzwischen woanders geändert: deine Fassung wurde als Kopie gespeichert" width="720">

- **Gespeichert – erscheint in Joplin nach dem nächsten Sync.** Alles erledigt. Der Server hat die Notiz geschrieben
  und geprüft.
- **Die Notiz wurde inzwischen woanders geändert.** Jemand (oder eine deiner Joplin-Apps) hat die Notiz geändert,
  während du bearbeitet hast. Nichts wurde überschrieben: Dein Text wurde als **neue Notiz** mit *(Kopie aus der
  Online-Ansicht)* im Titel gespeichert, im selben Notizbuch (ohne Tags), in der Liste mit *neu* markiert. Du siehst jetzt die
  andere Fassung. Vergleiche beide, übernimm, was du brauchst, in eine davon und lösche danach die Kopie in Joplin.
- **Joplin synchronisiert gerade – bitte gleich noch einmal.** Nichts wurde gespeichert; dein Text steht
  noch im Feld. Warte kurz und klicke auf **Noch einmal speichern**.
- **Speichern nicht bestätigt** oder **Nicht gespeichert.** Dein Text steht noch im Feld. Sieh dir die Notiz in Joplin
  an. Kopiere deinen Text an einen sicheren Ort, wenn du unsicher bist.

<a id="share"></a>
## Teilen per Link

<img src="../screenshots/35-share-dialog-de.png" alt="Der Teilen-Dialog für das Notizbuch Rezepte" width="720">

Du kannst eine Notiz, ein ganzes Notizbuch oder alle Notizen mit einem Tag jemandem ohne Nextcloud-Konto zeigen. Die
Person bekommt einen Link auf eine Seite, die sie **nur lesen** kann.

1. Klicke in der Online-Ansicht mit der rechten Maustaste auf die Notiz, das Notizbuch oder den Tag (auf dem Handy:
   lange drücken, siehe [Auf dem Handy](#phone)).
2. Wähle **Teilen …**. Der Dialog sagt, wie viele Notizen sichtbar werden.
3. Wähle:
   - **mit Unter-Notizbüchern** (bei einem Notizbuch),
   - **Läuft ab nach** … Tagen – jeder Link endet,
   - ein **Passwort** (**Erzeugen** macht ein gutes; dein Admin kann eines vorschreiben),
   - ob dein Anzeigename gezeigt wird.
4. Klicke auf **Link erstellen**, dann auf **Kopieren**, und schicke den Link.
5. Schicke das Passwort **auf einem anderen Weg** als den Link (zum Beispiel den Link per E-Mail, das Passwort per
   Telefon).

**Nicht mitgeteilt werden:** Tags und Multitool-Markierungen, Notizen und Notizbücher, die du ausgeblendet hast,
verschlüsselte Notizen, Konflikte und der Papierkorb. **Vorsicht bei Tags:** Ein Link auf einen Tag zeigt auch jede
Notiz, der du diesen Tag **später** gibst.

**Vorsicht bei Fotos und Dateien:** Der Empfänger kann die Anhänge der geteilten Notizen öffnen und herunterladen.
Fotos werden unverändert weitergegeben, mit allen Standortdaten, die die Kamera darin gespeichert hat (das Entfernen
ist geplant, siehe [Roadmap](../ROADMAP.de.md)). Ist dir das wichtig, entferne den Standort aus dem Foto, bevor du es
anhängst.

Steht im Menü *Teilen – vom Admin nicht freigegeben* (oder dass das Element verschlüsselt oder ausgeblendet ist),
lässt es sich nicht teilen. Ein Element, das schon geteilt ist, zeigt stattdessen **Freigabe verwalten …**.

<a id="share-manage"></a>
## Deine Links verwalten

<img src="../screenshots/36-share-link-de.png" alt="Direkt nach dem Erstellen eines Links: Kopieren, Abrufzähler, Link aktiv, Neuer Link, Endgültig widerrufen" width="720">

Direkt nach dem Erstellen zeigt der Dialog den Link mit **Kopieren**, dem Abrufzähler, **Link aktiv**, **Neuer Link**
und **Endgültig widerrufen**. Später findest du alle Links an einer Stelle:

Klicke links oben auf **Geteilt**. Du siehst alle deine Links mit Status, Ablaufdatum und Zahl der Abrufe. Für jeden
Link:

- **Ändern** – Ablaufdatum, Passwort oder die Anzeige deines Namens ändern,
- **Kopieren** – den Link noch einmal kopieren,
- **Deaktivieren** / **Aktivieren** – den Link pausieren (er zeigt dann „ungültig“) und wieder einschalten,
- **Neuer Link** – der alte Link funktioniert sofort nicht mehr; schicke den neuen,
- **Widerrufen** – die Freigabe endgültig löschen (die Seite fragt noch einmal nach).

Der Abrufzähler speichert keine IP-Adressen. Abgelaufene Links werden 30 Tage nach ihrem Ende gelöscht.

<a id="share-recipient"></a>
## Was der Empfänger sieht

<img src="../screenshots/38-shared-page-de.png" alt="Die geteilte Seite: die Liste der geteilten Rezepte und die Notiz Kürbissuppe" width="720">

1. Der Empfänger öffnet den Link in einem beliebigen Browser – ohne Konto, ohne App.
2. Gibt es ein Passwort, tippt er es einmal ein; dieser Browser merkt es sich bis zu 12 Stunden.
3. Er sieht die Liste der geteilten Notizen und kann sie durchklicken. Bilder der geteilten Notizen werden angezeigt.

Der Empfänger kann die Seite nicht ändern, Suchmaschinen finden sie nicht, und sie führt keine Skripte aus. Links auf
Notizen, die nicht geteilt sind, erscheinen als „(nicht geteilte Notiz)“. Nach 10 falschen Passwörtern ist der Link
15 Minuten gesperrt.

<a id="phone"></a>
## Auf dem Handy

<img src="../screenshots/33-online-mobile-de.png" alt="Auf dem Handy: erst die Notizbücher, dann die Liste, dann die Notiz" width="720">

Auf einem kleinen Bildschirm zeigt die Online-Ansicht immer eine Spalte: Notizbücher → Notizen → die Notiz. **Zurück**
oben führt einen Schritt zurück.

Das Menü eines Elements (teilen, ausblenden, filtern) öffnet sich am Computer mit einem Rechtsklick. Auf dem Handy
drückst du das Element lange: Das klappt in Chrome auf Android; Safari auf dem iPhone öffnet das Menü möglicherweise
nicht (noch nicht getestet).

Bearbeiten geht auch auf dem Handy; **Speichern** und **Abbrechen** bleiben oben, über der Tastatur.

<a id="home-screen"></a>
## Auf dem Startbildschirm

<img src="../screenshots/43-home-screen-de.png" alt="Tipp: Zum Startbildschirm hinzufügen, mit den Schritten für Android und iPhone" width="720">

Du kannst die Online-Ansicht auf den Startbildschirm deines Handys legen und wie eine App öffnen. Auf dem Handy
erscheint ein Tipp, bis du *Nicht mehr zeigen* drückst. Tippe auf **So geht's**, um die Schritte zu sehen:

- **Android (Chrome):** Menü ⋮ → *Zum Startbildschirm hinzufügen* oder *App installieren*.
- **iPhone (Safari):** Teilen □↑ → *Zum Home-Bildschirm*.

Von deinen Notizen wird nichts auf dem Handy gespeichert, deshalb
braucht das Symbol eine Internetverbindung. Eventuell musst du dich im neuen Fenster einmal an Nextcloud anmelden.
(Getestet in Chrome; noch nicht auf einem echten iPhone.)

<a id="privacy"></a>
## Was wo bleibt (Datenschutz)

- **Online-Ansicht:** Von deinen Notizen bleibt nichts im Browser (keine Datenbank, kein Cache). Gut für gemeinsam
  genutzte Computer. Deine Ansichts-Einstellungen (Spaltenbreiten, Ausgeblendetes) liegen in deinem Nextcloud-Konto.
- **Joplin-Web-App:** legt in jedem Browser, in dem du sie öffnest, eine **unverschlüsselte Kopie** deiner Notizen
  ab, auch wenn du Joplins Verschlüsselung nutzt. Das Abmelden von Nextcloud löscht diese Kopie **nicht**. Auf einem
  Computer, den auch andere benutzen, nimm ein privates Fenster oder lösche danach die Website-Daten in den
  Browser-Einstellungen. Auf deinen eigenen Geräten schützen Gerätesperre und Festplattenverschlüsselung die Kopie.
- **Geteilte Links:** Wer den Link (und gegebenenfalls das Passwort) hat, kann lesen, was du geteilt hast, und die
  Anhänge herunterladen (Fotos samt darin gespeicherter Standortdaten) – bis der Link abläuft oder du ihn widerrufst.
- **Deine Notizen bleiben auf deinem Server.** Die Online-Ansicht stellt sie auf deinem Nextcloud-Server dar; nichts
  wird anderswohin geschickt.

<a id="admin"></a>
## Für Admins

Unter *Administrationseinstellungen → Note4ALL*:

- **Notizadresse** – ein zweiter Name deiner Nextcloud für die Joplin-Web-App (nötig, bevor die Web-App startet,
  außer du lässt sie bewusst auf der Nextcloud-Adresse laufen). Siehe [README](../README.de.md#notizadresse-admin).
- **Bearbeiten von Notizen in der Online-Ansicht erlauben** – standardmäßig an; schaltest du es ab, kann niemand in
  der Online-Ansicht bearbeiten.
- **Teilen per Link** – standardmäßig aus. Wähle die Gruppen, die teilen dürfen, ob ein Passwort vorgeschrieben ist
  (standardmäßig ja), die voreingestellte und die längste Laufzeit (in Tagen), ob Notizbücher und Tags geteilt werden
  dürfen und die Höchstzahl aktiver Links je Benutzer. *Alle Links löschen* (mit angehakter Bestätigung) entfernt
  jeden Link. Die Teilen-Regeln von Nextcloud gelten zusätzlich; die strengere
  gewinnt.

Bevor du die App endgültig entfernst, klicke auf *Alle Links löschen*. Einzelheiten: [README](../README.de.md) und
[SECURITY.md](../SECURITY.md) (Englisch).

<a id="help"></a>
## Probleme und Hilfe

- **„Es gibt keinen Ordner Joplin in deinen Dateien“** – dein Joplin-Ordner heißt anders oder liegt woanders. Stelle
  ihn unter *Persönliche Einstellungen → Note4ALL* ein.
- **Eine neue Notiz aus Joplin fehlt** – warte, bis Joplin synchronisiert hat, und lade die Seite neu.
- **Die Web-App hängt bei „Loading“** – schließe den Tab und öffne Note4ALL erneut aus dem Nextcloud-Menü.
- **Die Web-App sagt, du sollst deinen Admin fragen** – die Notizadresse ist noch nicht eingerichtet; das muss dein
  Admin einmal erledigen.
- **Etwas anderes** – frag deinen Nextcloud-Admin oder lege ein Issue an:
  <https://github.com/notDIRK/note4all/issues>. Bitte dort nie Passwörter oder Inhalte privater Notizen
  veröffentlichen.
