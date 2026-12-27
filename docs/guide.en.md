# Note4ALL user guide

**English** · [Deutsch](guide.de.md) · [Español](guide.es.md)

This guide explains every feature of Note4ALL 0.6.0 step by step. Each section has a fixed link (for example
`guide.en.md#editor`), so the help buttons (i) in the app can point straight to it. Admins find the technical details
in the [README](../README.md); what comes next is in the [roadmap](../ROADMAP.md).

The pictures show made-up sample notes.

## Contents

- [What Note4ALL is](#about)
- [Opening Note4ALL](#start)
- [The Joplin web app](#web-app)
- [Using the same notes in the Joplin apps](#joplin-apps)
- [The online view](#online-view)
- [The help buttons (i)](#help-icons)
- [Searching](#search)
- [Filtering by tags](#tag-filter)
- [Recently edited](#recent)
- [Links between notes](#backlinks)
- [Linking notes (Zettelkasten)](#link-notes)
- [The network view and the mind map](#network-view)
- [Hiding things and arranging the columns](#hide)
- [Sections, selecting several, dragging, sorting](#navigation)
- [Favourites, pins, symbols and colours](#marks)
- [Light and dark](#appearance)
- [View settings: spacing, font, width](#view-settings)
- [Open in Joplin, copy link, print](#open-in-joplin)
- [Pictures, attachments and large notes](#attachments)
- [Map links below photos](#map-links)
- [The menu "More"](#more-menu)
- [Creating notes and notebooks](#create)
- [Quick note](#quick-note)
- [Editing a note](#edit)
- [The formatted editor](#editor)
- [The ribbon](#ribbon)
- [Saving automatically](#autosave)
- [What the messages mean when you save](#edit-messages)
- [Page history: earlier versions](#history)
- [Moving notes and notebooks](#move)
- [Renaming a notebook](#rename)
- [Adding and removing tags](#tags-edit)
- [Adding pictures and files](#attachments-upload)
- [The trash](#trash)
- [Keyboard shortcuts](#shortcuts)
- [Sharing by link](#share)
- [Location data on shared pages](#share-location)
- [Managing your links](#share-manage)
- [What the recipient sees](#share-recipient)
- [On the phone](#phone)
- [On the home screen](#home-screen)
- [Sharing into Note4ALL from other apps](#share-target)
- [Test features](#test-features)
- [What stays where (privacy)](#privacy)
- [Diagnostics for finding faults](#diagnostics)
- [For admins](#admin)
- [Problems and help](#help)

<a id="about"></a>
## What Note4ALL is

Note4ALL brings your [Joplin](https://joplinapp.org) notes into your Nextcloud. Joplin is a note app for the
computer and the phone; it keeps your notes as files in a folder of your Nextcloud (usually `Joplin/`). Note4ALL shows
the same notes in the browser, in two ways:

- **Note4ALL** — the online view: read, search, edit, organise and share your notes straight from the server,
  without a copy in the browser.
- **Joplin web app** — the full Joplin editor in the browser, if your admin offers it (off unless switched on).

Your notes stay on your own server. Nothing is sent to anyone else, unless you share a link yourself or open a map
link (see [Map links](#map-links)).

<a id="start"></a>
## Opening Note4ALL

1. Log in to your Nextcloud.
2. Open the app menu at the top and click **Note4ALL**: the online view opens.
3. If your admin has switched the Joplin web app on, the menu has a second entry, **Joplin web app**.

Users need no setup of their own: your notes are found in the folder `Joplin/` of your files. If your Joplin folder
lies somewhere else, set it under *Personal settings → Note4ALL* (for the online view). The web app (**Joplin web app**)
starts once your admin has switched it on and set it up (see [For admins](#admin)).

<a id="web-app"></a>
## The Joplin web app

**Note4ALL** opens the Joplin web app. It works like Joplin on the computer: notebooks on the left, notes in the
middle, the editor on the right.

- **First start:** the web app loads your notes from the server. With many notes this takes a while; you see
  *Fetched items: x/y*. Notebooks may show up only at the end — that is normal.
- **Attachments** are downloaded when you open the note that has them.
- **Only one tab:** the web app can be open in one browser tab at a time.
- **Logging in:** the web app has its own login, made for you when you open it from Nextcloud. It ends when you log
  out of Nextcloud or close the browser, after 7 days without use, after 30 days at the latest, and when you change
  your password; then open it from the Nextcloud menu again.
- **Sign out everywhere:** *Personal settings → Security → Note4ALL* signs the web app out in all browsers (shown
  when your admin has set up a notes address).

Important: the web app keeps a **copy of your notes in this browser**, not encrypted. On a computer that others use,
take the online view instead, or a private window. See [What stays where](#privacy).

<a id="joplin-apps"></a>
## Using the same notes in the Joplin apps

To have the same notes on your computer and phone, install Joplin there and choose as sync target **Nextcloud**. As
address (WebDAV URL) take the WebDAV address of your files and add `/Joplin`:

1. In Nextcloud, open **Files**, then **Files settings** (bottom left).
2. Copy the address shown under **WebDAV**. It looks like `https://<your-nextcloud>/remote.php/dav/files/<id>/`.
3. Add `Joplin` at the end and paste it into Joplin.

Use your Nextcloud user name and password (or an app password). Changes then travel both ways: what you write in
Joplin shows up in Note4ALL, and the other way round. Everything you change in the online view reaches your Joplin
apps at their next sync.

Limits to know:

- **Joplin before 2.15** has no trash and ignores its field (`deleted_time`): a note or notebook you move to the trash
  in the online view stays visible there as usual, and a change made there can bring it out of the trash again. Use
  Joplin 2.15 or newer on all devices.
- **Saving writes the note file in place**, as Nextcloud does for apps (not into a temporary file that then replaces
  it). If the server stops in exactly that moment (power cut, process killed), the file can be left incomplete; the
  page then does not confirm the save, and Nextcloud's *Versions* keep the state before. Notes are small, so the
  moment is a few milliseconds.

<a id="online-view"></a>
## The online view

<img src="../screenshots/30-online-view-en.png" alt="The online view: notebooks on the left, the notes of a notebook in the middle, the note on the right" width="720">

**Note4ALL Online** shows your notes in three columns, like a file explorer:

1. **Notebooks** (left): *All notes*, *Recently edited*, *Favourites*, *Shared*, then the sections **Notebooks**,
   **References** (links between notes), **Tags** and **Hidden**, and the *Trash* at the bottom. Click the small arrow
   to open or close a notebook. See [Sections, selecting several, dragging, sorting](#navigation).
2. **Content** (middle): the sub-notebooks and notes of the chosen notebook. The path at the top (for example
   *Work › Projects › Project Aurora*) takes you back up; the button **⋯** next to it opens the menu of that notebook
   (*Notebook actions*). **+ New** creates notes and notebooks (see [Creating](#create)).
3. **Note** (right): the chosen note. Where editing is allowed, it opens straight in the [editor](#edit); otherwise
   in the reading view with the buttons **Open in Joplin**, **Copy link**, **Page history**, **View**, **Attachment**
   and **More**. Under the title is a grey line: when the note was last changed (for example *2 days ago*; point at it
   with the mouse for the full date), its notebook path (a click opens the notebook) and its tags.

What the marks mean:

- a checkbox: a to-do; ticked and struck through when done; a red date when it is due,
- coloured chips like `#garden`: tags,
- 📎: the note has attachments,
- symbol, colour dot, ★ (favourite) and pin next to notebooks and notes: set here with a right click, or in Joplin
  with the Notebook Multitool plugin. The symbol is Joplin's own notebook icon; colour, order and favourite are stored
  in the Multitool's format, the pin as an extra entry of its own (`pin`) that older Multitool versions simply ignore,
- a people icon: shared by link (see [Sharing by link](#share)).

Looking around never changes a note; only what you do on purpose (edit, create, move, tag, attach, trash) writes.
The first time, the server reads all your notes once; with a large collection you see a progress note for a few
minutes.

**Light and dark:** the button ◐ (*Appearance*) in the page head chooses Automatic, Light or Dark (see
[Light and dark](#appearance)).

<img src="../screenshots/66-online-dark-en.png" alt="The online view in dark mode" width="720">

Some buttons are there only if your admin allows editing in the online view (see [For admins](#admin)).

<a id="help-icons"></a>
## The help buttons (i)

<img src="../screenshots/64-help-en.png" alt="An open help box next to its (i) button, with a short text and the link More in the guide" width="720">

Next to the main functions there is a small round **(i)**: next to *Save automatically*, *Page history*,
*View*, *More*, the entry *Links to this note* (while a note is open), and in the dialogs for moving, renaming, tags, attachments, the map service, the
trash and sharing.

- Click it: a small box shows what the function does, in two or three sentences.
- **More in the guide** opens the matching section of this guide in a new tab (in the language of your Nextcloud:
  English, German or Spanish).
- **Close** it with ✕, the Escape key or a click elsewhere. With the keyboard: Tab to the (i) and press Enter; the
  focus moves into the box, Tab goes on to ✕ and the link.

<a id="search"></a>
## Searching

<img src="../screenshots/32-online-search-en.png" alt="A search across all notebooks with two notes found" width="720">

1. Click the search box at the top (*Search title, text, tags (#tag) and links (link:)*).
2. Type a word. The list shows all notes across all notebooks whose title, text or tags contain it.
3. Click a note to open it.

Tips:

- type `#` and a tag name (for example `#travel`) to look only at notes with that tag,
- type `link:` and a note title in quotes (for example `link:"Shopping list"`) to find the notes that link to that
  note (see [Links between notes](#backlinks)).

<a id="tag-filter"></a>
## Filtering by tags

<img src="../screenshots/31-online-tags-en.png" alt="A filter by one tag; in front, the menu of a note (right-click)" width="720">

1. Click a tag in the left column. The middle column shows all notes with this tag, from all notebooks.
2. Click more tags to combine them. Choose whether a note needs **all of them** or **any of them**.
3. Click a tag chip above the list to switch it to *not #tag*: then the notes with that tag are left out.
4. **Clear filter** shows everything again.

Right-click a tag (on a phone: press and hold it, see [On the phone](#phone)) for more: *Filter by this tag*, *Exclude
notes with this tag*, *Only this tag*, *Hide tag*.

<a id="recent"></a>
## Recently edited

<img src="../screenshots/63-recent-en.png" alt="The list Recently edited: the notes changed last, newest first" width="720">

**Recently edited** at the top of the left column lists the notes changed in the last 14 days, newest first (at most
50). It counts changes from everywhere: the online view, the web app and your Joplin apps (after their sync).

<a id="backlinks"></a>
## Links between notes

<img src="../screenshots/55-backlinks-en.png" alt="Below a note the list Linked from with the notes that link to it; on the left the section References" width="720">

In Joplin you can link one note to another. The online view shows these links in both directions:

- **Linked from (n)** below a note in the reading view (**More → Reading view**) lists the notes that link to it, with their notebook. Click one to open it.
- The section **References** in the left column has:
  - **Links to this note (n)**: the notes that link to the note you have open,
  - **Without links**: notes that link to no other note and that no other note links to.
- In the search, `link:"title"` finds the notes that link to a note with that title.

**Linking a note while you edit** (formatted editor): type `[[`, or press Ctrl+K (or the link button) and use
**Or link to a note**. Type part of a title, pick the note with the arrow keys and Enter. The editor writes a Joplin
link `[title](:/id)`, so the link works in every Joplin app and counts in *Linked from*. Pasting the address of a note
in the online view (*Copy link*) also becomes such a link. Or drag a note from the list into the text (see
[Editing a note](#edit)).

Only notes you can see count: no conflict copies, nothing from the trash and nothing you have hidden.

<a id="link-notes"></a>
## Linking notes (example: the Zettelkasten method)

Links turn single notes into a web of thoughts. A well-known way to work like this is the **Zettelkasten** ("slip
box") method: each note holds **one idea** in your own words, and you link it to the notes it builds on or contradicts.
Over time you find your way by following links, not only by notebooks or tags.

**A small example with three notes:**

1. *Sleep and memory* — "During sleep the brain sorts what was learned during the day." Links to *Spaced repetition*.
2. *Spaced repetition* — "Repeating at growing intervals keeps things longer." Links to *Learning plan for the exam*.
3. *Learning plan for the exam* — "Repeat each chapter after 1, 3 and 7 days, never the night before." Links back to
   *Sleep and memory*.

**How to make a link:** while editing, type `[[` and a part of the title, pick the note and press Enter (or Ctrl+K and
*Or link to a note*). The editor writes a Joplin link `[title](:/id)` that works in every Joplin app.

**Following links back:** below a note, **Linked from (n)** shows the notes that link to it — in the example *Spaced
repetition* is linked from *Sleep and memory*. In the left column, **Links to this note (n)** lists them for the note you have
open, and `link:"title"` in the search finds them (see [Links between notes](#backlinks)).

**Finding loose notes:** **Without links** in the section *References* lists the notes that link to no other note and that
no note links to: in a Zettelkasten these are the slips still waiting for their place. Open one, think about which idea
it belongs to, and add a link.

Tips: one idea per note, a title that says the idea, and a sentence next to each link saying *why* it is there.

<a id="network-view"></a>
## The network view and the mind map

<img src="../screenshots/70-network-view-en.png" alt="The network view: notes as dots, links as arrows, coloured by notebook; the neighbours of the note pointed at are highlighted" width="720">

The **network view** shows how your notes are linked. Open a note and choose **⋯ → Show in network view** (in the reading view also the
button **Network view** above the note). It opens in the right column:

- **Scope:** **This note** (the note and the notes linked with it), **Notebook "…"** (all notes of its notebook) or
  **All** (all your notes). With *This note*, **Depth** 1 or 2 says how many link steps away notes are shown.
- Each dot is a note, its colour is the notebook (the legend is at the bottom), its size the number of its links. An
  arrow points from the note that contains the link to the note it links to.
- **Point at a note** to highlight its neighbours; **click** it to open the note. Zoom with **+** / **−** or the mouse
  wheel, drag the background to move, **⤢** fits everything into the view, **✕** closes the network view.
- With the keyboard: the arrow keys move from note to note, Enter opens one. **As list** shows the same notes as a
  list, for example for screen readers.

<a id="mind-map"></a>
<img src="../screenshots/71-mind-map-en.png" alt="The mind map: a notebook in the middle, its sub-notebooks as boxes and its notes as dots" width="720">

The **mind map** shows a notebook as a tree: the notebook in the middle, its sub-notebooks as boxes, its notes as
dots. Click a notebook to open or close it, click a note to open it (keyboard: arrow keys, right and left open and
close, Enter opens a note). Open it with **Mind map** at the top of the network view, or with **Show as mind map** in
the menu of a notebook (right click).

Good to know: the network view only shows, it never changes a note. It leaves out what the lists hide (hidden notes
and notebooks, conflict copies, the trash) and encrypted notes. At most 2000 notes are shown at once (around a note the
nearest, otherwise the most recently changed); the status line says so when there are more. Together with the [Zettelkasten method](#link-notes) it shows
where your thoughts cluster and which notes are still alone.

<a id="hide"></a>
## Hiding things and arranging the columns

You can make the online view tidier. This changes **only this view** — your notes in Joplin stay as they are.

- **Hide a notebook, note or tag:** right-click it and choose *Hide* (*Hide note*, *Hide tag*). A line such as
  *2 notebooks hidden · show / manage* brings them back.
- **Column width:** drag the line between two columns (or use the arrow keys on it).
- **Fold a column away:** the « button at the top of a column.

These choices are kept in your Nextcloud account, so you find them again on every device.

<a id="navigation"></a>
## Sections, selecting several, dragging, sorting

<img src="../screenshots/72-navigation-en.png" alt="The left column with sections, symbols, colour dots, favourites and a pin; three notes selected in the list" width="720">

**Sections:** the left column has the sections **Notebooks**, **References**, **Tags** and **Hidden**. Click a
section's heading to fold it; drag the line between two sections (or use the arrow keys on it) to change their
height. Sizes and folded sections are kept in your account. On a phone the sections are below each other.

**Open and close many at once:** **Expand the whole list** / **Collapse the whole list** (the buttons at the top, or
the menu of a notebook), **Expand all below** / **Collapse all below** for one notebook (numpad * and −).

**Selecting several:** Ctrl+click adds a note or notebook to the selection, Shift+click selects a range, Ctrl+A
selects all of a column, Shift+arrow keys extend it. A bar shows *n selected* with **Move …** and **Move to the
trash**; both can be undone right after. Escape clears the selection.

**Dragging** (on a computer with a mouse): drag notes or notebooks — one or several — onto a notebook (*into*), or
between two notebooks (a line: *place next to*, in your own order). The note list of the open notebook is a target
too. Targets that are not allowed are greyed out; a notebook you hold the mouse over opens after a moment, the list
scrolls when you come near its edge, and Escape cancels. Drag a note into the text of the note you are editing to
insert a link to it.

**Sorting notebooks:** **Custom order** (your own order: drag, or *Move up* / *Move down* with Alt+↑ / Alt+↓), **Name
A–Z** or **Name Z–A** — in the heading of the section *Notebooks*, or *Sort sub-notebooks* in a notebook's menu. Your
own order is the same as in the Notebook Multitool plugin for Joplin.

**Menus:** a right click opens Note4ALL's own menu on notebooks, notes and tags (Shift+right click opens the
browser's menu; in text fields and in the editor you always get the browser's menu).

<a id="marks"></a>
## Favourites, pins, symbols and colours

<img src="../screenshots/75-symbol-picker-en.png" alt="The dialog Choose a symbol with a search box, groups and the hint Stored as Joplin's notebook icon" width="720">

Right-click a notebook or a note:

- **Add to favourites:** it is marked ★ and listed under **Favourites** at the top of the left column.
- **Pin:** it stays at the top of its list (marked with a pin), also when the list is sorted.
- **Choose a symbol …** (notebooks): pick an emoji, or search for one (for example *house*). It is stored as Joplin's
  own notebook icon, so Joplin desktop shows it too. **Remove symbol** takes it away.
- **Colour** (notebooks): one of nine colours, shown as a dot next to the number of notes.

Colours, your own order and favourites are stored in the format of the
[Notebook Multitool](https://github.com/notDIRK/joplin-plugin-notebook-multitool) plugin, so Joplin with the plugin
shows the same; the pin is an extra entry that older versions of the plugin simply ignore. Data of other plugins stays
exactly as it was. Your Joplin apps get the change at their next sync. Setting marks needs editing switched on.

<a id="appearance"></a>
## Light and dark

<img src="../screenshots/66-online-dark-en.png" alt="The online view in dark mode" width="720">

The button ◐ (**Appearance**) in the page head chooses **Automatic (as the system)**, **Light** or **Dark**.
*Automatic* follows the theme you chose in Nextcloud, otherwise the setting of your device. The choice is kept for your
account and applies to the notes, the editor, the page history and the dialogs. The same menu has **Copy diagnostics**
(see [Diagnostics](#diagnostics)).

<a id="view-settings"></a>
## View settings: spacing, font, width

<img src="../screenshots/52-view-settings-en.png" alt="The open View panel with line spacing, font size, font and text width" width="720">

**View** (the button *Aa View* above the note and in the editor) changes how notes look, for reading and for editing:

- **Line spacing:** Tight, Normal, Relaxed, Very relaxed,
- **Font size:** Small, Normal, Large, Extra large,
- **Font:** Sans serif, Serif, Monospace,
- **Text width:** Narrow, Medium, Wide, Full.

The change shows at once. It changes **only the display, never the note**. It is a setting of your account, so it is
the same on every device. It also applies to earlier versions in the page history and to notes in the trash.
**Close**, Escape or a click outside closes the panel.


<a id="open-in-joplin"></a>
## Open in Joplin, copy link, print

Above each note (in the editor under **More**):

- **Open in Joplin** opens the note in the Joplin app on this device (if Joplin is installed and the note has been
  synced there). The browser may ask once whether it may open Joplin.
- **Copy link** copies a link to this note in the online view. It works only for you (after logging in), not for
  others — to show a note to someone else, see [Sharing by link](#share).
- **Print / save as PDF** (in **More**, or right-click the note in the list) prints the note or saves it as a PDF.
  From the editor, the note first switches to the reading view.

<a id="attachments"></a>
## Pictures, attachments and large notes

<img src="../screenshots/34-online-note-image-en.png" alt="A note with a picture" width="720">

- **Pictures** are shown inside the note. Other files (PDF, documents) appear as links to download.
- **Pictures from other websites** are not loaded (for your privacy); they become links.
- **Photo data:** below a photo you may see when it was taken and a link to its place on a map (see
  [Map links](#map-links)).
- **Not drawn:** maths formulas, diagrams (Mermaid) and plugin content are shown as plain text.
- **Large notes** are shown as plain text at first. Up to 4 MB there is a button *Show formatted*.
- **Encrypted notes** (Joplin's end-to-end encryption) cannot be shown here; you see a notice. Only your Joplin apps
  have the key.
- **Signed PDFs** and other files are never changed by Note4ALL.

To add pictures and files yourself, see [Adding pictures and files](#attachments-upload).

<a id="map-links"></a>
## Map links below photos

<img src="../screenshots/62-map-links-en.png" alt="The dialog Choose map service with OpenStreetMap, Google Maps and Apple Maps" width="720">

If a photo in a note contains the place where it was taken, the line below it shows *Place: … – open on
OpenStreetMap ↗* and *(the coordinates go to OpenStreetMap)*.

- The coordinates go to the map service **only when you click the link**. Showing the note sends nothing anywhere.
- **Choose map service** (below the photo) lets you pick where the link leads: **OpenStreetMap** (the default),
  **Google Maps** or **Apple Maps**; **Nextcloud Maps** as well if that app is installed on your Nextcloud. Click
  **Save**. It is a setting of your account.

If you do not want the place in your photos at all, switch off *Keep photo data* when you upload them (see
[Adding pictures and files](#attachments-upload)).

<a id="more-menu"></a>
## The menu "More"

The button **More** (⋯) above a note collects what you can do with it:

- **Move …** — to another notebook (see [Moving](#move)),
- **Edit tags** — see [Tags](#tags-edit),
- **Insert attachment …** — see [Adding pictures and files](#attachments-upload),
- **Reading view** — shows the note for reading instead of in the editor; **Open in the editor** brings it back,
- **Print / save as PDF** — see [Print](#open-in-joplin),
- **Page history** — see [Page history](#history),
- **Export …** — only if test features are on, marked *Test* (see [Test features](#test-features)),
- **Move to trash …** — see [The trash](#trash).

The menu of a notebook (right-click it, or the **⋯** button next to the path at the top of the middle column) has:
*New sub-notebook …*, *Move …*, *Rename …*, *Move to trash …*, as well as hiding and sharing. The right-click menu of a
note in the list also has *Move …* and *Move to trash …*.

These entries are there only if your admin allows editing in the online view; encrypted notes have fewer of them.

<a id="create"></a>
## Creating notes and notebooks

<img src="../screenshots/56-new-note-en.png" alt="The menu of the button New: New note, New notebook, New sub-notebook" width="720">

Click **+ New** at the top of the middle column:

- **New note** — a new note in the notebook you are in. It opens in the editor with the cursor in the title. The
  note is created when it is first saved (see [Saving automatically](#autosave)); until then the list shows *now ·
  not saved yet*.
- **New notebook …** — type a **Name**, choose **Where?** (the top level or inside another notebook), click
  **Create**.
- **New sub-notebook** — a new notebook inside the one you are in.

A new note needs a notebook: if you have none yet, create one first. New notes and notebooks appear in your Joplin
apps after their next sync.

<a id="quick-note"></a>
## Quick note

<img src="../screenshots/74-quick-note-en.png" alt="A quick note just written, in the notebook Quick notes, marked new in the list" width="720">

**Quick note** in the page head (on a phone its ⚡ icon), or **Alt+N** anywhere on the page (on a Mac not while typing), makes a new note at once
and puts the cursor into its text. The first line becomes the title while you type. It goes into your **default
notebook**: choose it under **Aa View → Default notebook for new notes**; it is marked *Default* in the left column.
Without a default notebook, Note4ALL makes a notebook **Quick notes** the first time and uses it from then on.

<a id="edit"></a>
## Editing a note

<img src="../screenshots/39-edit-en.png" alt="A note in the editor: the bar with Save automatically, the title, the switch Formatted / Markdown and the text" width="720">

1. Open the note. Where editing is allowed, it opens straight in the editor. On a phone the keyboard appears only
   when you tap into the text.
2. Change the **title** or the **text**. The text opens in the [formatted editor](#editor), as in a word processor;
   or switch to **Markdown** to see the plain text with its formatting marks.
3. With **Save automatically** on (the default), your changes are saved by themselves, also when you leave the note;
   there is no button to close. With it off, click **Save**; if you leave the note before, Note4ALL asks. See
   [Saving automatically](#autosave).

**Reading view:** in **More** (⋯), **Reading view** shows the note for reading, **Open in the editor** brings it back
to the editor.

**Linking a note by dragging** (on a computer with a mouse): drag a note from the list into the text of the note you
are editing. Where you let go, a link `[title](:/id)` appears, also in the Markdown field.

Good to know:

- Saving changes **only this one note**. Your Joplin apps get the change at their next sync.
- A note that was changed elsewhere is never overwritten (see [the messages](#edit-messages)).
- Text that is not saved yet is only in the page. With autosave on, the page still tries to save it when you leave or
  the tab is hidden; without a connection it is lost when you close the window.
- The box **What happens when you edit** explains what is protected and what is not. Nextcloud keeps older versions
  of your notes if its app *Versions* is on; you find them in the [page history](#history).

**A note opens in the reading view?** Then it cannot be edited here, and a short line under the buttons says why: an
encrypted note, a conflict copy, an HTML note, locked or in the trash in Joplin, larger than 1 MB, a folder shared with
you for reading only, a sync folder with Joplin's end-to-end encryption, or your admin has switched editing off. Edit
such notes in Joplin.

<a id="editor"></a>
## The formatted editor

<img src="../screenshots/50-editor-en.png" alt="The formatted editor with the ribbon above the text" width="720">

The editor shows the note formatted: headings, bold text, lists, checkboxes, tables and pictures look as they do
when you read the note. The note stays a normal Joplin note in Markdown.

**The switch Formatted / Markdown** above the text changes the editor at any time. *Markdown* shows the plain text with
its formatting marks (`# heading`, `**bold**`), for advanced users. Your choice is kept for your account.

**The ribbon** above the text holds the formatting buttons (see [The ribbon](#ribbon)): headings 1–3, bold, italic,
underline, strikethrough, highlight, lists and checklists, indent, quote, code, table, link, horizontal line, attach
file, undo and redo. In a table the tab **Table** appears (**Add row**, **Add column**, **Delete row**, **Delete
column**, **Delete table**). A picture can be made smaller or larger with its handle (*Drag to resize*) or with **Image size**. A click on a
checkbox ticks or unticks it. Links can lead to web addresses (`https://…`), e-mail (`mailto:…`) and other notes.
Hover over a button to see its keyboard shortcut (see [Keyboard shortcuts](#shortcuts)).

**Safe mode — only what you change changes.** When you save, every part of the note that you did not touch is written
back exactly as it was, byte for byte. Only the paragraphs, lists or tables you changed are written anew.

<img src="../screenshots/51-editor-protected-en.png" alt="A protected part with a dashed frame and the button Edit source" width="720">

**Protected parts.** Some things the editor cannot show without changing them: maths formulas, diagrams (Mermaid),
HTML, front matter at the top of a note, footnotes and reference links, and rare Markdown. They appear as a
**Protected part** with a **dashed frame** and a preview, and they stay exactly as written. To change one, click
**Edit source**: you edit the Markdown of this part, and it is saved exactly as you write it.

**Notes that open in Markdown.** If the editor could not show a note without changing it, the note opens in Markdown
with the notice *This note is edited as Markdown: the formatted editor could not show it without changing it. Nothing
was changed.* The same happens for very large notes and if the editor could not be loaded.

Limits: a paragraph or list you change is written in the editor's own Markdown style (for example `-` for bullets).
Pictures from other websites are not loaded in the editor either; pasted text keeps its text and safe links only.

<a id="ribbon"></a>
## The ribbon

<img src="../screenshots/73-ribbon-classic-en.png" alt="The classic ribbon with named groups and the tab Table while the cursor is in a table" width="720">

The editor's buttons sit in a **ribbon**, as in Office programs, with one set of clear icons (light and dark):

- **Tabs:** **Start** (font, paragraph, lists), **Insert** (link, link to a note, attachment, table, line, code block), **View** (view settings)
  and **Note** (the note's actions, also in **⋯**). While the cursor is in a table, the tab **Table** appears; while a
  picture is selected, the tab **Picture**.
- **Simplified** (the default) shows one row of buttons; **Classic** shows bigger buttons in named groups (Font,
  Paragraph, Lists). Switch at the right of the tabs; your choice is kept for your account.
- **Collapse** the ribbon with the arrow at the right, or **Ctrl+F1**; again brings it back.
- **Undo**, **Redo** and the save state (*Saving …*, *Saved*) are in the note's row above.
- **Key tips:** press and release the left **Alt** key alone: letters appear on the tabs and buttons; type one to use it. AltGr and
  Ctrl+Alt never show them, so characters such as @ € { are typed as always.
- Point at a button to see its name and shortcut. On a phone the ribbon is one row you can scroll sideways, with
  bigger buttons.

<a id="autosave"></a>
## Saving automatically

<img src="../screenshots/53-autosave-en.png" alt="The editor bar with the switch Save automatically and the status Saved" width="720">

The switch **Save automatically** sits in the bar above the text. It is **on** by default and is a setting of your
account (the same on every device).

**On:** the note is saved about 2 seconds after you stop typing, when you open another note, go *Back* or leave the
page. The bar says *Saving …*, *Saved · 5 s ago* or *Unsaved*. Ctrl+S saves at once. Keep in mind: every saved state reaches all your devices at the next sync, half sentences too.

**Paused when the note was changed elsewhere.** If the note was changed in the meantime (on another device or in
Joplin), saving stops: *Paused – not saved*. Nothing is overwritten and no copy is made until you choose:

- **Save my version as a copy** — your text becomes a new note next to it; or
- **Load the newer version** — your changes are then lost.

**Guard against slips.** If the note was emptied or lost more than half of a longer text, it is not saved by itself:
*Much text deleted – saving automatically waits.*, and the bar shows *Not saved – please confirm*. Click **Save
anyway** if you meant it.

**Off:** nothing is written until you click **Save**. If you leave with unsaved
changes, Note4ALL asks: **Save** (writes the note, then you go on), **Discard** (your changes are lost) or **Cancel**
(back to the text).

<a id="edit-messages"></a>
## What the messages mean when you save

<img src="../screenshots/41-edit-conflict-en.png" alt="The message that the note was changed elsewhere and your version was saved as a copy" width="720">

- **Saved – shows up in Joplin after the next sync.** (with autosave off; with autosave on the bar just says *Saved*)
  All done. The server has written the note and checked it.
- **Paused – not saved** (with autosave on): the note was changed elsewhere in the meantime. See
  [Saving automatically](#autosave).
- **The note was changed elsewhere in the meantime.** (with autosave off, when you click *Save*): someone (or one of
  your Joplin apps) changed the note while you were editing. Nothing was overwritten: your text was saved as a **new
  note** with *(copy from the online view)* in its title, in the same notebook (without tags), marked *new* in the
  list. You now see the other version. Compare the two, copy what you need into one of them, then delete the copy.
- **Joplin is syncing right now – please try again in a moment.** Nothing was saved; your text is still in the field.
  Wait a moment and click **Save again** (with autosave on, it tries again by itself).
- **Saving not confirmed** or **Not saved.** Your text is still in the field. Check the note in Joplin. Copy your text
  somewhere safe if you are unsure.

<a id="history"></a>
## Page history: earlier versions

<img src="../screenshots/54-history-en.png" alt="The page history: a list of earlier versions and the changes of one version against now" width="720">

Nextcloud keeps earlier versions of your note files (its app *Versions*): one each time a note is changed, by a Joplin
app or in the online view. **Page history** (above the note, or in **More**) shows them. From the editor, the note
first switches to the reading view (unsaved changes are saved first, or Note4ALL asks); closing the page history takes
you back to the editor.

1. Click **Page history**. The list on the right shows the versions with date and time; *current* marks the note as
   it is now.
2. Click a version. **Changes** shows what differs from now, formatted as in the note: added parts marked
   *+ added since then*, removed ones struck through (*− removed since then*), unchanged parts folded away.
   **Whole version** shows the version as a note, **Markdown** the changed lines of the text. Several versions within
   one minute are told apart by their seconds.
3. To bring it back, click **Restore as new version**. The dialog asks where to:
   - **Into this note** (the default): title and text from then are saved as the newest version; notebook, tags and
     attachments stay as they are now. The current state stays in the page history. The button says **Apply**.
   - **As a new note**: the old version becomes a new note in the same notebook, with the date and time of the
     version in its title. The button says **Create as a note**.

If the note was changed elsewhere meanwhile, nothing is overwritten: Note4ALL creates a copy instead.

Good to know: only the text is compared, attachments are not part of the history. Nextcloud thins out old versions
over time (for example one per day after a day, one per week after 30 days) and deletes them when space runs short.
Restoring works only while editing is allowed; HTML versions cannot be restored. Encrypted notes have no page
history. If the app
*Versions* is off on your Nextcloud, the page history says so; ask your admin to switch it on.

<a id="move"></a>
## Moving notes and notebooks

<img src="../screenshots/57-move-en.png" alt="The dialog Move with a search box and the list of notebooks" width="720">

**With the menu:** **More → Move …** above a note, or *Move …* in the menu of a note or notebook (right-click, or the
**⋯** next to the path).

1. Find the target in the list, or type part of its name in **Search notebook**.
2. Choose it and click **Move to "…"**. A notebook can also go to the **Top level (in no other notebook)**.

**By dragging** (on a computer with a mouse): drag a note or a notebook — or several selected ones — onto a notebook
in the left column or into the note list of the open notebook. Drop a notebook on the heading *Notebooks* to put it at
the top level, or between two notebooks to place it there. Dragging does not work on a phone; use the menu there. More
in [Sections, selecting several, dragging, sorting](#navigation).

Only the notebook changes; text, tags, attachments and links stay. A notebook moves with everything in it. A notebook
cannot go into itself or one of its sub-notebooks.

**Undo:** right after, the message *"…" moved to "…"* has a button **Undo** (also Ctrl+Z while the message is shown).
Your Joplin apps show the change after their next sync.

<a id="rename"></a>
## Renaming a notebook

<img src="../screenshots/58-rename-en.png" alt="The dialog Rename notebook with the name field" width="720">

1. Open the menu of the notebook: right-click it, or the **⋯** next to the path at the top of the middle column.
2. Choose **Rename …**, type the new **Name** and click **Rename**.

Its notes and sub-notebooks stay as they are. Right after, the message offers **Undo**. If the name was changed
elsewhere in the meantime, nothing is written; try again. Your Joplin apps show the new name after their next sync.

To rename a note, change its title in the [editor](#edit).

<a id="tags-edit"></a>
## Adding and removing tags

<img src="../screenshots/59-tags-edit-en.png" alt="The tag box below the title: suggested tags and a new tag to create" width="720">

1. Click **＋ Tag** below the note title (or **More → Edit tags**).
2. Type a name. The list shows **Suggested tags**; Enter adds the first one. A name that does not exist yet offers
   **Create new tag "…"**.
3. To remove a tag from this note, click **×** on its chip. The tag stays for your other notes.

An existing tag with the same name (in any upper or lower case) is used instead of making a second one.

**Careful:** if you have shared a tag by link, every note you give that tag **later** becomes visible through that
link as well.

<a id="attachments-upload"></a>
## Adding pictures and files

<img src="../screenshots/61-attach-en.png" alt="The dialog Insert attachment with the drop zone and the switch Keep photo data" width="720">

There are several ways to add pictures and files to a note:

- **More → Insert attachment …** (in the reading view also **Attachment** above the note): drag files into the box (*Drag files here*) or
  click **Choose files** — also several at once. The files are added at the end of the note.
- **In the editor:** **Attach file** on the tab **Insert** of the ribbon, **paste** a screenshot with Ctrl+V, or **drag and drop** a file
  into the text. The file goes in at the cursor.
- **On the phone:** **Take photo** (the camera), **From photos** (your photo library) or **Choose files (several at
  once)**.

**Keep photo data (time taken, place)** — this switch decides what happens to the data inside photos:

- **On** (the default): time taken, place and camera stay in the picture file and are shown below the picture. They
  reach all your Joplin devices with the sync, and anyone you send the file to can see the place.
- **Off:** Note4ALL removes these data before saving. The photo on your device stays as it is. Formats that cannot be
  cleaned (for example HEIC or video) are then refused; switch it on or convert the file.

Your choice is remembered for the next time. Shared links show the place only if you switch on *Share location
data* there (see [Location data on shared pages](#share-location)).

Limits: at most **20 MB per file**. **HTML and SVG files are not accepted**, because they can contain program code —
tip: save them as PDF. Each file is written and checked on its own; *Cancel the remaining files* stops only the ones
still waiting. A new note must be saved first (type a title or text), then you can add attachments.

**Remove an attachment:** below a picture, *Remove from the note* takes only the link out of the text (other files:
delete their link in the editor). The file itself is
cleaned up by Joplin later; until then you can undo the step in the [page history](#history).

<a id="trash"></a>
## The trash

<img src="../screenshots/60-trash-en.png" alt="The trash with a note and a row of notes that went into the trash together" width="720">

**Move to trash …** (in **More**, or in the menu of a note or notebook) puts a note — or a notebook with everything in
it — into **Joplin's trash**. Nothing is deleted for good. After the next sync it is in the trash of your Joplin apps
too. Right after, the message offers **Undo**.

**Trash** at the bottom of the left column shows what is in it. A note in the trash can only be read.

- **Restore** puts it back where it was. If its notebook is gone or in the trash itself, you choose where the note
  goes; a notebook whose parent is gone goes to the top level.
- Restoring a **notebook** brings back what went into the trash with it: the notes and notebooks below it whose trash
  time is within 2 seconds of the notebook's (Joplin trashes them a few milliseconds apart). Something you deleted on
  its own before (more than 2 seconds earlier) stays in the trash, and so does what is inside a sub-notebook that
  stays there. Joplin's own *Restore* brings back everything below the notebook.
- **Went into the trash together: …** is one row for items that went into the trash at the same moment without their
  notebook. Opened, it says why: *Moving a notebook to the trash stopped midway* only when Note4ALL itself recorded
  that its own notebook trash stopped; otherwise *at the same moment*, e.g. notes you deleted together in Joplin.
  **Restore** puts all of them back where they were; you can also restore each of them alone.
- When you move a notebook to the trash again after such a stop, the items of the stopped run get the new time too, so
  that restoring the notebook brings everything back. Notes you had deleted on their own before (also several at
  once in Joplin) keep their own time: restoring the notebook leaves them in the trash.

**Only Joplin deletes for good:** when you empty the trash there, or automatically after the period set in Joplin
(default 90 days). Note4ALL never deletes for good.

<a id="shortcuts"></a>
## Keyboard shortcuts

On a Mac, use ⌘ instead of Ctrl (and ⌥ instead of Alt).

**In the editor:**

| Keys | Does |
|---|---|
| Ctrl+S | save now |
| Ctrl+1 | checklist; on a checklist line: tick or untick |
| Ctrl+Alt+1, 2, 3 | heading 1, 2, 3 (again: back to normal text) |
| Ctrl+B, Ctrl+I, Ctrl+U | bold, italic, underline |
| Ctrl+Alt+X | strikethrough |
| Ctrl+Alt+H | highlight |
| Ctrl+E | code |
| Ctrl+K | link |
| Ctrl+. | bulleted list |
| Ctrl+/ (German keyboard: Ctrl+Shift+7) | numbered list |
| Tab, Shift+Tab | indent, outdent a list item; Tab in the last cell of a table adds a row |
| Ctrl+Z, Ctrl+Y (Mac: ⌘Z, ⌘⇧Z) | undo, redo |
| Alt (pressed and released alone) | key tips on the ribbon |
| Ctrl+F1 | collapse or show the ribbon |

In the toolbar, the arrow keys move between the buttons and Escape goes back to the text. In *Edit source*, Escape or
Ctrl+Enter finishes. Characters typed with AltGr (such as ² ³ { @ €) are always typed, never taken as a shortcut.

**Elsewhere:**

| Keys | Does |
|---|---|
| Ctrl+Z | undo a move, rename or trash, while its message is shown (not inside the editor or a text field) |
| Shift+F10 or the menu key | open the menu of a note, notebook or tag in the list |
| Arrow down on *More* or *⋯* | open that menu |
| Arrow keys on a column line | change the column width |
| Escape | close a dialog, menu, help box or the page history |
| Enter in a name field | confirm (create, rename) |
| ? | show all shortcuts (also the ⌨ button next to the search and the link in every help box) |
| / or Ctrl+E | go to the search |
| Alt+N | [quick note](#quick-note) in the default notebook |
| Ctrl+Alt+N | new note (in the notebook shown) |
| Ctrl+click, Shift+click, Ctrl+A, Shift+arrow keys | select several notes or notebooks; Escape clears the selection |
| Alt+↑, Alt+↓ | move a notebook up or down (custom order) |
| Numpad * and − | expand or collapse all below a notebook |
| Arrow up, down (Home, End) | previous or next notebook or note in its column; right, left: open or close a notebook |
| F2 or double click on a notebook | rename it |
| Delete on a note in the list | move it to the trash (asks first; Enter confirms, the message offers to undo it) |
| Enter or arrow down in the title of the editor | on to the text |

The shortcuts of the page (?, /, Ctrl+E, the arrow keys) work when no text field has the focus.

<a id="share"></a>
## Sharing by link

<img src="../screenshots/35-share-dialog-en.png" alt="The share dialog for a notebook" width="720">

You can show a note, a whole notebook or all notes with a tag to someone without a Nextcloud account. They get a
link to a page that they can **only read**.

1. In the online view, right-click the note, notebook or tag (on a phone: press and hold it, see
   [On the phone](#phone)).
2. Choose **Share …**. The dialog says how many notes will be visible.
3. Choose:
   - **include sub-notebooks** (for a notebook),
   - **Expires after** … days — every link ends,
   - a **password** (**Generate** makes a good one; your admin may require one),
   - whether your display name is shown,
   - **Share location data** — off by default (see [Location data](#share-location)).
4. Click **Create link**, then **Copy**, and send the link.
5. Send the password **in another way** than the link (for example the link by e-mail, the password by phone).

**Never shared:** tags and Multitool marks, notes and notebooks you have hidden, encrypted notes, conflicts and the
trash. **Careful with tags:** a link to a tag also shows every note you give that tag **later**.

**Attachments:** the recipient can open and download the attachments of the shared notes. Photos are passed on
without their location data unless you switch it on (see the next section).

If the menu says *Share – not allowed by the admin* (or that the item is encrypted or hidden), this item cannot be
shared. An item that is already shared shows **Manage share …** instead.

<a id="share-location"></a>
## Location data on shared pages

Phones store in each photo where and when it was taken — often that is your home address. That is why shared pages
leave these data out by default:

- **Share location data off** (the default): photos (JPEG, PNG, WebP, GIF) are shown without place, time taken and
  camera data; Note4ALL removes the data from a copy while sending, your originals stay unchanged. Pictures that
  cannot be cleaned (HEIC, TIFF, AVIF, over 20 MB) and **videos** are not shown at all, because phones write the place
  into them too.
- **On:** pictures and videos are delivered as stored, with their location data.
- **Only pictures are cleaned.** PDFs, Office documents, ZIP archives and all other files are always delivered exactly
  as stored, with everything embedded in them (author, comments, earlier edits, photos inside them with their place).
  Signed PDFs stay intact. Check such files before you share them.

The switch is set per link, in the share dialog and under **Edit** in *Shared*; it takes effect with **Save** or
**Create link**. Links made before Note4ALL 0.5.0 have it **off** after the update.

<a id="share-manage"></a>
## Managing your links

<img src="../screenshots/36-share-link-en.png" alt="Right after creating a link: Copy, view counter, Link active, New link, Revoke for good" width="720">

Right after you create a link, the dialog shows it with **Copy**, the view counter, **Link active**, **New link** and
**Revoke for good**. Later you find all links in one place:

Click **Shared** at the top of the left column. You see all your links with their status, expiry and number of
views. For each link:

- **Edit** — change the expiry, the password, whether your name is shown and *Share location data*,
- **Copy** — copy the link again,
- **Deactivate** / **Activate** — pause the link (it shows "not valid") and turn it back on,
- **New link** — the old link stops working at once; send the new one,
- **Revoke** — delete the share for good (the page asks once more).

The view counter does not store IP addresses. Expired links are deleted 30 days after they end.

<a id="share-recipient"></a>
## What the recipient sees

<img src="../screenshots/38-shared-page-en.png" alt="The shared page: the list of shared notes and one note" width="720">

1. The recipient opens the link in any browser — no account, no app.
2. If there is a password, they type it once; it is remembered in that browser for up to 12 hours.
3. They see the list of shared notes and can click through them. Pictures of the shared notes are shown (without
   location data, unless you switched it on).

The page cannot be changed by the recipient, is not found by search engines and runs no scripts. Links to notes that
are not shared show "(note not shared)"; *Linked from* lists only notes inside the same link. After 10 wrong
passwords the link is locked for 15 minutes.

<a id="phone"></a>
## On the phone

<img src="../screenshots/33-online-mobile-en.png" alt="On the phone: notebooks, then the list, then the note" width="720">

On a small screen the online view shows one column at a time: notebooks → notes → the note. **Back** at the top takes
you one step back.

The menu of an item (share, hide, filter, move) opens with a right-click on the computer. On a phone, press and hold
the item: this works in Chrome on Android; Safari on the iPhone may not open the menu (not tested yet). The **⋯** next
to the path and the button **More** above a note work everywhere.

<img src="../screenshots/65-editor-phone-en.png" alt="The formatted editor on the phone, with the ribbon in one row" width="720">

Editing works on the phone as well: the ribbon is one row that you scroll sideways, and the buttons stay at the
top, above the keyboard. **Take photo** and **From photos** add pictures straight from the phone (see
[Adding pictures and files](#attachments-upload)). Moving by dragging does not work on a phone; use **Move …**.

<a id="home-screen"></a>
## On the home screen

<img src="../screenshots/43-home-screen-en.png" alt="Tip: add to home screen, with the steps for Android and iPhone" width="720">

You can put the online view on your phone's home screen and open it like an app. On the phone, a tip appears once at
the bottom (it goes by itself after 20 seconds, or with ✕). Tap **How to** to see the steps:

- **Android (Chrome):** menu ⋮ → *Add to home screen* or *Install app*.
- **iPhone (Safari):** Share □↑ → *Add to Home Screen*.

Nothing of your notes is stored on the phone, so the icon needs an internet connection. You may have to log in to
Nextcloud once in the new window. (Tested in Chrome; not yet on a real iPhone.)

<a id="share-target"></a>
## Sharing into Note4ALL from other apps

Once the online view is on the home screen of an Android phone (installed from Chrome):

- **Share → Note4ALL:** in another app (a browser, a messenger), choose *Share* and then **Note4ALL**. The online view
  opens a **new note** filled with the shared title, text or address.
- **New note** as a shortcut: press and hold the Note4ALL icon on the home screen and choose **New note**.

The new note goes into the notebook of the note you changed last. A line above the title says that the text comes
from a shared link or another app and is not saved yet: check it before you save. **Text shared from another app is never saved
automatically**, even with *Save automatically* on: click **Save**. If you leave it, Note4ALL asks *Save* / *Discard*
/ *Cancel*. A note opened with the shortcut *New note* follows the switch as usual. A new note needs a notebook: if
you have none yet, create one first. (Android only: Safari on the iPhone does not offer sharing into web apps.)

<a id="test-features"></a>
## Test features

<img src="../screenshots/69-test-features-en.png" alt="The personal settings with the switch for test features, and the menu More with Export marked Test" width="720">

Test features are unfinished functions that you can try early. They come **without any promise**: they may change or
go away in the next version.

- Your **admin** must allow them first (*Allow test features*).
- Then **you** switch them on under *Personal settings → Note4ALL → Test features*.
- They are marked **Test** in the online view.

**Export** (the first test feature): **More → Export …** downloads the open note as a ZIP file in Markdown (with front
matter and its attachments). Nothing changes in your notes. Encrypted notes cannot be exported. Only one export per
user runs at a time; if you start a second one meanwhile, the page asks you to wait until the first download has
finished. The server runs at most two exports at once (of all users) and keeps free space on its temporary disk; if
it is busy or short of space, the page says so and nothing is exported — try again later.

<a id="privacy"></a>
## What stays where (privacy)

- **Online view:** nothing of your notes is kept in the browser (no database, no cache). Good for shared computers.
  Your view settings (column widths, hidden items, autosave, editor mode, view settings, map service) are kept in your
  Nextcloud account.
- **Joplin web app:** keeps an **unencrypted copy** of your notes in each browser where you open it, also if you use
  Joplin's encryption. Logging out of Nextcloud does **not** delete this copy. On a computer that others use, use a
  private window or delete the site data in the browser settings afterwards. On your own devices the copy is protected
  by the device lock and disk encryption.
- **Photos you upload:** keep their place and time unless you switch off *Keep photo data*.
- **Shared links:** anyone who has the link (and the password, if there is one) can read what you shared and
  download its attachments, until it expires or you revoke it. Photo location data only if you switched it on. The cleaned copies of its pictures are kept in the app's data on the server (not in your files) until the link is revoked, deactivated or ends, at most 7 days.
- **Map links:** the coordinates of a photo go to the map service only when you click the link.
- **Your notes stay on your server.** The online view draws them on your Nextcloud server; nothing is sent elsewhere.

<a id="diagnostics"></a>
## Diagnostics for finding faults

If the online view misbehaves (a column stays empty, saving hangs), whoever helps you can see more with a
**diagnostics log**. Open the menu **Appearance** (the round button at the top right) and choose
**Copy diagnostics**. The text goes to the clipboard and is shown in a dialog, so you can read it before you pass it on.

**What is in it:** the app version; the browser (name, main version, system, window size); the language and whether
editing is on; the last **500** events of this page: requests (method, address with every id replaced by `:id`, only
the *names* of parameters such as `q` or `folder`, never their values, status, duration, and whether the server was
still reading your notes), script errors (the message with quoted parts, addresses and ids removed, file and line) and
the *kind* of a view or note change (for example "view folder", "note open", "edit start").

**What is not in it:** no titles of notes, notebooks or tags, no note texts, no search words, no file names, no ids
and not your user name. As a last safety net the page removes every title it has shown from the text before copying.

**Where it is kept:** only in the memory of this browser tab. Nothing is stored or sent; it is gone when you close or
reload the page. You decide whether to pass the copied text on — for example in an issue on GitHub.

<a id="admin"></a>
## For admins

Under *Administration settings → Note4ALL*:

- **Notes address** — a second name of your Nextcloud for the Joplin web app (needed before the web app starts,
  unless you choose to run it on the Nextcloud address). See the [README](../README.md#notes-address-admin).
- **Allow editing notes in the online view** — on by default. It covers editing, creating, moving, renaming, tags,
  attachments, restoring from the page history and the trash. Switch it off and the online view only reads.
- **Versions:** the page shows whether Nextcloud keeps file versions (app *Versions*). Without it there is no page
  history and no safety net for older states of a note.
- **Test features** — off by default. *Allow test features (each user still opts in)*.
- **Share by link** — off by default. Choose the groups who may share, whether a password is required (on by
  default), the default and the longest expiry in days, whether notebooks and tags may be shared, and the most active
  links per user. *Delete all links* (with a ticked confirmation) removes every link. Nextcloud's own sharing rules
  apply as well; the stricter one wins. After the update to 0.5.0, existing links share no location data.

Before removing the app for good, press *Delete all links*. Details: [README](../README.md) and
[SECURITY.md](../SECURITY.md).

<a id="help"></a>
## Problems and help

- **"There is no folder Joplin in your files"** — your Joplin folder has another name or place. Set it under
  *Personal settings → Note4ALL*.
- **A new note from Joplin is missing** — wait until Joplin has synced, then reload the page.
- **Saving has stopped (*Paused*)** — the note was changed elsewhere; choose *Save my version as a copy* or *Load the
  newer version* (see [Saving automatically](#autosave)).
- **A part of a note has a dashed frame** — it is protected; use *Edit source* (see [The formatted editor](#editor)).
- **"Your Nextcloud storage is full"** — nothing was written; delete files in Nextcloud or ask your admin for more
  space.
- **The web app hangs at "Loading"** — close the tab and open Note4ALL again from the Nextcloud menu.
- **The web app says to ask your admin** — the notes address is not set up yet; your admin has to do that once.
- **Something goes wrong in the online view** — copy the [diagnostics](#diagnostics) and add them to your question.
- **Something else** — ask your Nextcloud admin, or open an issue: <https://github.com/notDIRK/note4all/issues>.
  Please never post passwords or the content of private notes there.
