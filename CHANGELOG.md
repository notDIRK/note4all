# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Documentation: the screenshots 31–65, 68 and 69 (EN/DE) show the 0.6 interface (ribbon, notes opening in the
  editor, the sections of the first column); the guide names the section *References* and *Links to this note*, the
  ribbon on the phone and *Attach file* on the tab *Insert*.

## [0.6.0] - 2026-12-27

**Highlights:**

- **Network view and mind map:** see how your notes link to each other – around one note (one or two link steps), a
  notebook or all notes, coloured by notebook – or a notebook as an expandable mind map. Good for the Zettelkasten
  method; the user guide has an example.
- **A ribbon like in Office:** the editor has tabs (Start, Insert, View, Note) with one set of sharp icons, a
  simplified one-row ribbon or the classic one with named groups, and the tabs Table and Picture when you need them.
- **Notes open straight in the editor:** no *Edit* button any more; reading only where editing is not possible, or on
  request.
- **Organise faster:** select several notes and notebooks, drag and drop them (also into the text of a note, as a
  link), your own order or A–Z / Z–A, favourites and pins.
- **Icons and colours for notebooks:** the icon is Joplin's own notebook icon (Joplin desktop shows it too); colours,
  order and favourites use the format of the Notebook Multitool plugin, so Joplin with that plugin shows them too.
- **Quick note** with Alt+N or the button in the page head, into a default notebook you choose.
- **Light or dark** chosen in the page head, kept for your account.
- **More robust:** no more frozen lists or notes during a big Joplin sync; every request has a time limit and a
  *Try again*. *Copy diagnostics* helps to find faults.
- **Hidden notebooks stay hidden on every device** (Fixes #1), and a reload comes back to the same place.

### Upgrade notes

- After updating, reload every open Note4ALL tab once (pages opened before the update still use the old way to save
  hidden notebooks).
- The Nextcloud menu has one entry, *Note4ALL* (the online view). The optional Joplin web app is off unless the admin
  switches it on (see Changed).

### Added

- Network view: *Show in network view* in *⋯* (in the reading view also the button *Network view*) shows a note's
  links as a graph – depth 1 or 2 link steps, the whole notebook or all notes – coloured by notebook; pointing at a note
  highlights its neighbours, a click opens it; zoom and pan, arrow keys and Enter, *As list*. *Mind map* shows a
  notebook as an expandable tree (also *Show as mind map* in a notebook's menu). Read only; it never sends a note's
  text to the page, only titles, notebooks and links, and leaves out what the lists hide. At most 2000 notes and
  10 000 links at once (around a note the nearest, otherwise the most recently changed); 1300 notes are laid out in about 0.15 s.
- Navigation: the first column has the sections Notebooks · References · Tags · Hidden, with splitters you can drag
  (or move with the keyboard), sizes kept, sections collapsible, stacked on a phone. *Expand / collapse all* (menu,
  section head, numpad * and -), bigger triangles.
- Select several notes or notebooks (Ctrl/Shift+click, Ctrl+A, Shift+arrow keys) and move them or put them into the
  trash at once, each with *Undo*.
- Drag and drop like in a file manager: a badge with the number of items, targets that are not allowed greyed out, a
  line for "place next to" (your own order) and an area for "into"; the note list of the open notebook is a target
  too; notebooks open after a short hover, the list scrolls by itself, Esc cancels.
- Sort notebooks A–Z, Z–A or in your own order (the order of the Notebook Multitool plugin); *Move up / down* with
  Alt+arrow keys.
- Favourites (view *Favourites*) and pins (pinned items stay on top) for notebooks and notes.
- Notebook icons (a symbol picker with search, stored as Joplin's own notebook icon) and nine colours (a dot next to
  the count, stored in the Notebook Multitool's format). Data of other plugins stays byte for byte as it was.
- An own context menu everywhere except text fields and the editor (Shift+right click opens the browser's menu).
- *Shared* is always listed (greyed while sharing is off); *Links to this note (n)* lists the notes linking to the open
  note and explains itself when there are none.
- Ribbon in the editor instead of the old toolbar: tabs Start · Insert · View · Note, the simplified one-row ribbon by
  default, the classic one with named groups (Font, Paragraph, Lists) switchable and kept for the account; the
  tabs Table and Picture while the cursor is in a table or a picture is selected; collapsible (Ctrl+F1); undo, redo
  and the save state in the note's row; key tips with Alt (pressed and released alone; AltGr and Ctrl+Alt never show
  them). The note's actions are on the tab Note and in *⋯*.
- One set of sharp SVG icons (light and dark), buttons at least 34 px (44 px on a phone), clear icons for indent and
  outdent, every button with its name and shortcut.
- Notes open straight in the editor; the button *Edit* is gone. The reading view comes by itself where editing is not
  possible (encrypted, conflict copy, editing off – with the reason) and on request in *⋯ › Reading view* (also for
  printing); on a phone the editor opens without the keyboard. No *Done* / *Cancel* any more: leaving saves
  (autosave) or asks.
- Quick note: *Quick note* in the page head (also on a phone) and Alt+N make a note in the default notebook at once,
  the cursor in its text. The default notebook is a setting of the account (*Aa View* › *Default notebook for new
  notes*), marked *Default* in the tree; without one, the notebook *Quick notes* is made.
- Light or dark in the page head (*Automatic* / *Light* / *Dark*), kept for the account. *Automatic* follows the theme
  chosen in Nextcloud, else the system. Nothing flickers; it applies to the note, the editor, the page history and the
  dialogs.
- Drag a note from the list into the text of the note being edited: its link goes where it is dropped (also in
  Markdown).
- A new note takes its title from its first line while you type (as in OneNote), without Markdown marks; a title typed
  by hand is kept.
- Restoring a version asks *Into this note* (default; the current one stays in the page history; changed elsewhere
  meanwhile: a copy) or *As a new note*.
- A modern note head under the title: the time relative ("2 days ago", the full date as tooltip), the notebook path as
  links, tags as chips.
- Search results and lists across notebooks (All notes, recently edited, tags, links) show the full path of each
  note's notebook; a click on a part opens that notebook.
- A way back to Nextcloud first in the page head (also in the online view installed on the home screen).
- *Appearance › Copy diagnostics* copies a log of the page's last 500 events for finding faults (requests without ids
  or values, status, duration, script errors, version, browser) and shows it first; no titles, texts, search words,
  file names or ids, kept only in the page's memory.
- User guide: "Linking notes" with the Zettelkasten method as an example; the help (i) of the section *Links* opens it.
- A refresh button above the notebooks; on touch screens pulling down at the top of a column does the same (the
  iPhone did not refresh the page by pulling down).

### Changed

- One entry in the Nextcloud menu: *Note4ALL* opens the online view. The Joplin web app is off unless the admin
  switches it on (Administration settings › Note4ALL › Offer the Joplin web app; then it has a second entry), also
  after an update; admins of an updated installation see once in the online view how to switch it on. Notes and the
  sync folder are unchanged; changes a browser's web app has not synced yet stay there until it is on again.
- Dates, times and numbers follow the Nextcloud locale (Settings › Personal info › Locale), not only the language:
  English with the locale Germany shows "18:42" instead of "6:42 PM".

### Fixed

- Notebooks, notes and tags hidden on one device could show up again (Fixes #1): a page opened earlier on another
  device (or in another tab) sent its own, older list when something was hidden or shown there, and so undid the
  other device's change or removed the whole list. The page now sends only what changed and the server applies it to
  the stored list; an open page takes over other devices' changes when it is shown again, and *All notes* says how
  many notebooks are hidden. View settings (line spacing, font size …), the notebook sort, collapsed sections,
  light/dark and the ribbon layout are kept the same way.
- A reload went to another place (for example a note left before) and the login page lost where the page was. The
  address now says where the page is (notebook, view, note; on a phone also the column); a reload and the way through
  the login come back there.
- The notes list and the note could stay frozen while the notebooks still reacted (for example during a big Joplin
  sync). Every request of the page now has a time limit; a list or note that does not come says so in its own column
  with *Try again*, a newer click aborts the older request of that column, the columns say "Will be updated after the
  sync …" while the server reads changes, and a click while a save hangs or fails is no longer lost (the page asks;
  the text in the editor is kept).
- A note moved and moved back (or otherwise rewritten with the same size) within one second was still listed in its
  old place until it changed again (seen as *Undo* of a move of several notes).
- A new note could leave its editor on its own and show the note opened before, when the notebooks were drawn again
  meanwhile (after a save or a tag change, on a slow server).
- Editor on Windows: Ctrl + left Alt + 2 / 3 typed "²" / "³" instead of making a heading (Windows reports both these
  keys and AltGr alike); the Alt key held now tells them apart, AltGr still types its characters.
- A line break made with Shift+Enter in the editor showed a visible "\" before the break; it is now a plain line
  break, as in Joplin. Code blocks are unchanged.
- *Show in notebook* on a note (for example in the search results) opened the notebook but did not select the note.
- The browser tab shows the Note4ALL icon again.

## [0.5.0] - 2026-12-26

**For admins:** after the update, existing share links do **not** share location data: photos in them are delivered
without location, time and camera data, videos not at all (the owner can switch *Share location data* on per link).
Test features are off. Editing stays as it was; it now also covers creating, moving, renaming, tags, attachments,
restoring and the trash (*Allow editing notes in the online view*). A note is now saved automatically by default
(each user can switch that off).

### Added
- **Formatted editor:** *Edit note* opens the note as in a word processor (loaded only when you edit). Toolbar
  (headings 1–3, bold, italic, underline, strikethrough, highlight, bulleted and numbered lists, checklist, indent,
  quote, code, table with row/column tools, link, horizontal line, attach file, undo/redo; one scrolling row on
  phones), checkboxes ticked with a click, pictures resized by a handle or *Image size* (stored as Joplin's
  `<img … width="N"/>`), Joplin's `==mark==`, `++underline++`, `~sub~`, `^sup^`. Switch *Formatted* / *Markdown* at
  any time, kept for the account.
- **Safe mode:** the note stays Joplin Markdown; every block you did not touch is written back byte for byte. What the
  editor cannot keep unchanged (formulas, Mermaid, HTML, front matter, footnotes and reference links, rare Markdown)
  is a *protected part* with a dashed frame, a preview and *Edit source*. A note that would not come back byte for
  byte (or is over 400 000 characters) opens in Markdown with a notice.
- **View settings** per account: line spacing, font size, font, text width; for reading and editing, display only,
  also for page history versions and notes in the trash.
- **Save automatically:** a switch in the editor, on by default, kept for the account. Saves about 2 s after typing
  stops (at most every 5 s), on another note, *Back*, leaving the page and when the tab is hidden; *Saving …* /
  *Saved · x s ago* / *Unsaved*; *Done* closes the editor; Ctrl+S saves at once. Changed elsewhere: it pauses, writes
  nothing and makes no copy until you choose *Save my version as a copy* or *Load the newer version*. An emptied note
  or one that lost more than half of a longer text waits for *Save anyway*. Off: *Save* / *Cancel*, and leaving asks
  *Save* / *Discard* / *Cancel*.
- **Page history:** the earlier versions Nextcloud keeps of a note (app *Versions*), compared with now (+ / −) or
  shown whole; *Restore as new version* (the current text stays in the history) or as a note of its own; changed in
  between = a copy, nothing overwritten. Read only towards Nextcloud's versions (never rolled back or changed).
- **Links between notes:** *Linked from (n)* below a note, a sidebar section *Links* with *Links to "…"* and
  *Without links*, and the search term `link:"title"`; on shared links only notes inside the share.
- **Create** notes, notebooks and sub-notebooks (*+ New*); a new note is created on its first save.
- **Move** notes and notebooks (*More → Move …*, the notebook menu, or drag and drop on desktop); the message offers
  *Undo* (also Ctrl+Z).
- **Rename a notebook** (*⋯ Notebook actions → Rename …*), with *Undo*; a name changed elsewhere meanwhile is never
  overwritten.
- **Tags:** add, create and remove tags of a note (*＋ Tag*); an existing tag of the same name is reused.
- **Joplin's trash:** move a note or a notebook with everything in it to the trash, a *Trash* view, restore (a note
  whose notebook is gone goes where you choose); items that went into the trash at the same moment without their
  notebook are one entry and are restored together (or one by one). Nothing is ever deleted for good; only Joplin does that.
- **Attachments:** upload one or several files, paste a screenshot (Ctrl+V) or drop files into the editor, take a
  photo or pick one from the library on phones; at most 20 MiB per file, the type is read from the bytes, HTML and SVG
  are refused (tip: save as PDF). Switch *Keep photo data* (on by default, remembered): off removes Exif/GPS/XMP from
  JPEG, PNG, WebP and GIF before saving and refuses formats that cannot be cleaned. *Remove from the note* takes out
  only the link.
- **Map links** below photos with a place: OpenStreetMap (default), Google Maps, Apple Maps, or Nextcloud Maps if
  installed; the coordinates go to the service only when you click.
- **Recently edited:** notes changed in the last 14 days (at most 50).
- **Keyboard shortcuts** as in OneNote: Ctrl+1 checklist / tick, Ctrl+Alt+1–3 headings, Ctrl+B/I/U, Ctrl+Alt+H
  highlight, Ctrl+K link, Ctrl+. and Ctrl+/ lists (Ctrl+Shift+7 on German keyboards), Tab in the last table cell adds
  a row; characters typed with AltGr are never taken as shortcuts.
- **Home screen:** a shortcut *New note*; on Android *Share → Note4ALL* opens a new note filled in, saved only when
  you save.
- **Share links:** switch *Share location data* per link, off by default. Off: photos are delivered without location,
  time and camera data (a cleaned copy, no re-encoding; the originals never change); pictures that cannot be cleaned
  safely (TIFF, HEIC/AVIF, JPEG XL, JPEG 2000, over 20 MiB) and videos are not shown. PDFs, also signed ones, and
  other files are always delivered byte for byte.
- **Test features:** an admin switch *Allow test features* (off) plus an opt-in per user in the personal settings;
  marked *Test*, without any promise. First test feature: **Export** of a note as a ZIP in Markdown (Joplin's
  *Markdown + Front Matter* layout, with attachments); read only.
- **Help:** a small (i) next to each main function opens a short explanation with a link to the matching section of
  the new [user guide](https://github.com/notDIRK/note4all/blob/main/docs/guide.en.md) (English, German, Spanish); works with the keyboard and on phones.
- **Spanish** texts for the online view and the settings (machine translation, corrections welcome). German: `de`
  says *du*, `de_DE` says *Sie*.
- **notDIRK style** in light and dark mode, with the fonts Montserrat and Roboto Mono bundled (nothing loaded from
  elsewhere).
- The admin page and the editor say whether Nextcloud keeps file versions (app *Versions*).
- **Links to notes from the editor:** `[[` or Ctrl+K opens a note search; the editor writes Joplin's `[title](:/id)`,
  which works in every Joplin app and counts in *Linked from*. A pasted address of a note in the online view becomes
  such a link; `[ ] ` and `[x] ` at the start of a line make a checklist item.
- **Keyboard:** Ctrl+Alt+N new note, `/` or Ctrl+E search, `?` an overview of all shortcuts (also from the head of the
  page and every help box), arrow keys in the notebook column and the note list, F2 or a double click renames a
  notebook, Delete on a note in the list moves it to the trash (asks first; Enter confirms, *Undo* stays). Enter or
  arrow down in the title goes on to the text.
- **Open notes straight in the editor:** a switch in *View* (off by default, only where editing is allowed).

### Changed
- Saving holds Nextcloud's file lock from the version check to the write: a Joplin upload of the same note in that
  moment is refused and comes again with Joplin's next sync, instead of being overwritten.
- At most 30 conflict copies per user per hour; beyond that nothing is written and the text stays in the page.
- A note opened by its link shows its title and notebook at once; the copy, not the original, is highlighted after a
  conflict; encrypted notes have no *Copy link*.
- Store text, READMEs and settings: a note is saved automatically (no longer only on *Save*).
- Leaving the editor through its dialog puts the focus on where you went, never on nothing.
- German texts: Nextcloud's app is called „Versionen“, a state of a note „Fassung“.
- The search reads the links of a large note (over 256 KB) from the whole file; an index built by 0.4 picks them up
  at the next change of the sync folder.
- Page history: *Changes* shows the changes formatted as in the note (added parts marked, removed ones struck
  through, unchanged parts folded); *Markdown* shows the changed lines. Versions within one minute are told apart by
  their seconds.
- On phones only *Edit* and *⋯* stay above the note (*Open in Joplin*, *Copy link*, *View*, *Page history* and
  attachments are in *⋯*); the home screen tip is a one-line message, shown once and never over the editor.
- *Remove from the note* below a picture is in a small menu *⋯*; *Rename …* is first in the notebook menu.
- Pasted pictures are named *Screenshot YYYY-MM-DD HH-MM* (local time) instead of all *image.png*.
- The trash shows and sorts by the time an item went into it, not by its last edit.

### Fixed
- A new account without the sync folder `Joplin/` can sync from the web app: its first sync creates the folder (before,
  it failed with *MKCOL locks/: 404* and the notes stayed in the browser).
- A note changed on another device and then moved while open in the editor is no longer overwritten by the next
  autosave; a save on its way and a move wait for each other.
- Trashing the note open in the editor (or its notebook) leaves the editor first (autosave writes, otherwise *Save* /
  *Discard* / *Cancel*); before, the typed text vanished.
- Ctrl+Z on the editor's buttons no longer undoes a move or a trash.
- A notebook trash or restore that stopped midway is one entry in the trash and is restored as a whole; trashing the
  notebook again gives the items of the stopped run the same time. Only a run Note4ALL itself recorded counts: notes
  deleted together in Joplin (one time) are never re-stamped and stay in the trash when their notebook is restored,
  and the trash calls them "at the same moment", not a stopped notebook trash.
- Restoring a notebook that was trashed in Joplin brings back its notes and sub-notebooks: Joplin gives them trash
  times some milliseconds apart, so everything below the notebook within 2 s of its time counts as trashed with it
  (before, only items of exactly its time came back). Deleted on its own earlier (over 2 s), or inside a sub-notebook
  that stays in the trash: stays.
- An attachment whose item could not be written no longer leaves its bytes behind in the sync folder.
- Export: one export per user at a time, at most two on the whole server, and only with enough free temporary space;
  otherwise a clear message (429 / 507), nothing exported.
- Text shared into Note4ALL from another app or link is marked as such above the title until it is saved.
- Read view: a backslash before punctuation is an escape as in Joplin (`\<` from OneNote imports); an image first in a
  list item stands on its own line; U+FFFC in a tag stays a space also inside quoted attribute values.
- Formatted editor: empty lines at the end of a new or changed text are dropped instead of being saved as `<br />`
  (which opened as a protected part next time); untouched blocks stay byte for byte.
- Formatted editor: a picture added to a checklist no longer puts blank lines into it where lists touch without one
  (items with another marker, a list right below a line of text); a blank line is added only where the two would
  otherwise run together.
- The title of a version restored as a note of its own has the time in the browser's time zone, as in the list.
- A note opened by its address brings its notebook into the list; the *Without links* count follows a new link.
- A note saved a moment ago could show "refused to connect" while another request was updating the index; the note
  now waits for it (at most about 2 s). After *Delete* in the list the focus goes on with the next note.

### Security
- Every new write (create, move, rename, tags, attachments, trash, restore) has the same protection as editing: login,
  CSRF token, own header, same origin, never on the notes address, only in the own sync folder, refused for a sync
  target with end-to-end encryption; every change is checked before writing and read back, and a new file never
  replaces one.
- Attachments: the type comes from the bytes, never from the name alone; HTML and SVG are refused; files with a
  program or script extension are stored as `.bin`.
- Pasted HTML keeps text and safe links only (no raw HTML, no external images, no `javascript:`); links in the editor
  only to http(s), mailto and notes. The editor's code is loaded only from the app's own address allowed by the
  page's policy.
- Test features: while switched off, every test route answers 404 (also without login and on the notes address).
- Share links do not leak location data by default (see above); videos are withheld. The share dialog says plainly
  that only pictures are cleaned: PDFs, Office documents and ZIP archives keep what is embedded in them.
- Cleaned pictures of share links are made once per file version and link and kept in the app data (per link, at most
  64 MiB per link and 512 MiB in all; removed with the link, for deactivated or ended links and after 7 days by the
  daily purge), not cleaned again on every request.

### For admins
- *Allow test features* (off by default) on the admin page; each user still opts in.
- Without Nextcloud's app *Versions* there is no page history and no safety net for older states of a note; the admin
  page says so.
- A notebook trash or restore changes at most 2000 items at once; larger ones are refused (do them in Joplin).

### Known limits
- A block you change in the formatted editor is written in the editor's own Markdown style (e.g. `-` bullets, padded
  table cells); external images in a note are not loaded.
- Changes past Nextcloud (directly on an external storage) at the moment of saving are not covered by the file lock.
- After a hard kill of the server process an export lock can block a new export for up to 1 hour (Nextcloud's lock
  time-out).
- Old trash entries (from before 0.5.0) are not grouped in the trash until their files change.
- Notes and notebooks with titles over 300 characters cannot be renamed online.
- Moving by drag and drop works only with a mouse, not on phones.
- Android's *Share → Note4ALL* needs the online view installed from Chrome; Safari on the iPhone does not offer it.
- The Spanish texts are a machine translation.
- Joplin before 2.15 has no trash and ignores `deleted_time`: what the online view moves to the trash stays visible
  there, and a change there can bring it back out of the trash.
- Export (test feature): the two server-wide slots are held until a download has finished; very slow downloads can
  keep others waiting (429), at most until Nextcloud's lock time-out after a killed process.
- Items left in the trash by a restore that stopped midway keep their trash time: restoring their notebook does not
  bring them back, they stay one entry in the trash (restore them there).
- Cleaned copies of shared pictures stay in the app data until the link is revoked, deactivated or ends, at most
  7 days (also when the picture was deleted meanwhile; nothing is served for it).
- A save writes the note file in place (Nextcloud's file API has no atomic replace that keeps the file id, versions
  and locks): a server stop in that moment can leave the file incomplete; Nextcloud's versions keep the state before.

## [0.4.0] - 2026-12-25

**For admins:** after the update, editing in the online view is **on** for all users. To switch it off: Administration
settings → Note4ALL → *Allow editing notes in the online view* (or `occ config:app:set note4all edit_enabled
--value=no`). Reading never changes a file; a note file is written only when a user presses *Save*. Shared links stay
read only.

### Added
- Online view, edit a note (0.4; mockup states a–g): button *Edit* next to *Open in Joplin*; title field and
  Markdown text field, *Save* / *Cancel* on top, "unsaved changes" mark, a question before leaving with unsaved changes
  (also `beforeunload`), "Saving …" (no double save), "Saved – shows up in Joplin after the next sync" only after the
  server's read-back, then the note is shown again from the server; a conflict shows the newer version and a link to
  the copy with the own text; "Joplin is syncing right now" with *Save again*; "Saving not confirmed" and errors keep
  the text. Not editable notes: the button is disabled with the reason in one line (encrypted, end-to-end encrypted
  sync target, HTML, locked, in the trash, over 1 MB, shared read only, switched off by the admin). Collapsible box
  "What happens when you edit" (goal, protects against, does not protect against: no atomic write in Nextcloud, a
  window of milliseconds, file versions as the safety net). Phone layout: full width, buttons above the keyboard. No
  preview yet (0.4.1). Never on shared links. After saving, the list shows the change (a conflict copy marked
  *new*); while the index is still being read the list asks again (`api/notes` says `updating`).
- Online view on the home screen (PWA stage 1): web app manifest `online/manifest.webmanifest` (*Note4ALL
  Online*, standalone, start URL = the online view) with icons from the app logo (192, 512, maskable 512,
  apple-touch-icon 180); a one-time hint "Add to home screen" on phones (*Don't show again* is a Nextcloud user
  setting). No service worker, nothing offline. Page CSP: `manifest-src` the manifest, `img-src` also `online/icon/`.
- Tests: `tests/online/check-edit-browser.js` (70 browser checks, run by `check-edit.sh` with PW/CHROME: states a–h,
  real conflict by WebDAV, real lock file, read-only share and E2EE users, admin switch, phone, manifest and icons,
  Chrome installability via DevTools, no CSP violation, nothing stored); HTTP checks for the manifest/icons (also 404
  on the notes address) and the hint setting.
- Online view, edit a note (0.4, stage 1: server part): `GET online/api/note/{id}/source`
  (title, text, version token = Nextcloud ETag ":" SHA-256) and `POST online/api/note/{id}` (save). Owner only,
  logged in, header `X-Note4ALL`, same origin, Nextcloud's CSRF token; never on the notes address or on shared links.
- NoteWriter, the only class that writes users' files: Joplin 3.7 format as `BaseItem.serialize` (all property lines
  kept byte for byte, `updated_time` = `user_updated_time` = max(now, old + 1 ms)), version check right before writing,
  read-back check after it; a note changed meanwhile is never overwritten: the text is saved as a new note "… (copy
  from the online view)" in the same notebook. Refuses with "busy" (423) on active lock files of old Joplin
  clients or Nextcloud's file lock; no editing at all on end-to-end encrypted sync targets; not for
  encrypted, HTML, locked, trashed notes or notes over 1 MiB.
- Admin page: switch "Allow editing notes in the online view" (default on; `edit_enabled`).
- Tests: `tests/online/unit-edit.php` (format, golden files of the Joplin CLI), `unit-writer.php` (own lock, file lock,
  read-back, copy never over an existing file), `check-edit.sh` (HTTP, own test users, round trip with SyncItem);
  `check-readonly-code.py` keeps every reader strict and allows only NoteWriter its two write calls.

### Fixed
- Online view, edit (findings of the security review): a conflict copy is in the original's notebook also when the
  note file is gone (from the stored index; top level if that notebook is in the trash) and is never locked; a save
  for an id that never existed answers 404 instead of making a copy; the own edit lock is per note file, so two users
  with a writable share of one sync folder cannot overwrite each other; `info.json` without `e2ee` or with a master
  key counts as encrypted (fail-closed); a refused file or an offline storage while opening gives a fixed JSON answer
  instead of a server error page.
- Texts: the App Store summary and description, the READMEs and SECURITY.md no longer call the online view read only
  (it can edit since 0.4; reading changes nothing, saving writes one note file).
- Online view and shared pages: the character U+FFFC (object replacement character), which some imports leave where
  line breaks were and which browsers show as a box "OBJ", is shown as a line break and separates words in the
  search. The note files are not changed.
- Online view: a request that met the index lock while its holder was just releasing it (heartbeat file still in
  Nextcloud's file cache, gone on disk) ended in a server error instead of "busy" (seen on the note right after saving
  an edit, when the note and the list are asked for at once).

### Changed
- Online view: header pill "Read only · no copy in the browser" is now "No copy in the browser".
- Release: a tag push no longer starts a second CI run. The release gate takes the green CI run of the tagged commit
  on `main` (the commit must be on `main` anyway), so the release starts right after the approval instead of waiting
  for the same checks again.

## [0.3.0] - 2026-12-24

Share by link: notes, notebooks and tags on a public, read-only page.

### Added
- Share by link (stage 1): table `note4all_shares` (one row per link: owner, kind note/notebook/tag, item, with
  sub-notebooks, expiry, password hash, active, display name shown, view counter, failed attempts, lock). Shares
  service: the link token has 256 bits from Nextcloud's secure random source; the table keeps only its SHA-256 hash
  (checked on every visit) and a copy encrypted with Nextcloud's `ICrypto` (instance secret), only for "Copy link"
  by the logged-in owner; passwords only as `IHasher` hashes.
- Share scope (ShareScope): a link shows exactly its note, the notes of its notebook (optionally with
  sub-notebooks) or the notes with its tag (dynamic), never encrypted (E2EE) notes, conflicts, the trash, or notes
  and notebooks the owner hides; links to notes outside the share become plain text without title; only attachments
  of shared notes.
- Public page `…/apps/note4all/s/<token>` without login and without JavaScript, rendered on the server with the
  online view's sanitizer: strict CSP (`script-src 'none'`, sandbox), `noindex`, no referrer, no caching; list and
  note side by side, on phones one at a time. Optional password page with an own cookie (HttpOnly, SameSite=Strict,
  path of the link, 12 h, invalid when the password changes); a lock of 15 minutes after 10 wrong passwords;
  Nextcloud's brute-force protection and a rate limit per address. Unknown, expired, deactivated, revoked links and
  links of users who may not share any more: one and the same "not valid" page (404). Served on the notes address
  when there is one (own origin, no Nextcloud cookies).
- Life cycle: a user's links are deleted with the user. Disabling the app keeps the links: while it is disabled
  they do not answer, enabled again they work as before. Nextcloud runs an app's clean-up steps on disabling as well
  as on removing and cannot tell the two apart, so removing the app keeps the links too: before removing it for good,
  press "Delete all links" in the admin settings; afterwards at most the empty table is left.
- Admin settings of share by link in Administration settings > Note4ALL (also for a group the admin delegated the
  setting to): on/off (off by default), allowed groups, password required (on by default), default and maximum
  expiry (14 and 90 days by default; 1 to 90 days, default not longer than the maximum, checked on the server),
  notebooks and tags allowed, most active links per user (100), the number of active links, and "Delete all links"
  (only with a ticked confirmation). The same values as `occ config:app:set note4all share_*` keys
  (`share_enabled`, `share_groups`, `share_default_days`, `share_max_days`, `share_password_required`,
  `share_folders`, `share_tags`, `share_max_per_user`).
- Background job (daily): links are deleted 30 days after they ended (expired).
- Share by link (stage 2): the owner's API in the online view (`online/api/shares`: list, preview, create, change,
  new link, copy, revoke; own header, same origin, Nextcloud CSRF token; only the owner's own links).
- Online view: "Share …" / "Manage share …" in the context menus of notes, notebooks (also sub-notebook rows) and
  tags; disabled with the reason for encrypted or hidden items and when the admin does not allow it.
- Online view: share dialog as in the approved mockup: sub-notebooks with the number of notes that become visible,
  the notice what is never shared (tags and Multitool marks, hidden and encrypted notes, conflicts, trash), the
  warning that tag shares are dynamic, expiry in days (admin's default and maximum), password (with "Generate"),
  display name on or off; then the link with "Copy", the view counter (no IP addresses), "Link active/deactivated",
  "New link" and "Revoke for good".
- Online view: marks for shared items (people icon in the tree and the list, orange when the link ends in under
  two days, grey when deactivated) and a pill with "Manage share" in the note's head.
- Online view: filter "Shared" at the top of column 1 with the overview of the user's links (object, kind, status,
  expiry, views; edit, copy, deactivate/activate, new link, revoke; expired ones on request); usable on phones.
- Own line icons for sharing (no third-party graphics).
- Stricter admin settings apply at once to existing links: while a password is required, a link without one is not
  available (the same "not valid" page) until its owner sets a password; a lowered maximum expiry ends a link at its
  last change + the new maximum (the owner can extend it again within the maximum); the overview and the dialog tell
  the owner why.
- Documentation of share by link (README, SECURITY.md); the store texts mention it.
- Share by link follows Nextcloud's own sharing rules as well (the stricter rule wins, at once also for existing
  links): with public links or sharing off for the owner no link can be made and every link shows "not valid"; a
  password Nextcloud enforces for links is required (except for the groups it excludes), an expiry it enforces
  lowers the maximum; a sync folder in a folder shared with the owner without the right to share it again allows no
  links (the overview says why). The admin section shows Nextcloud's rules in force.

### Fixed
- Public page: wrong passwords sent at the same time are all counted (the lock after 10 holds against parallel
  attempts); nothing is written to nextcloud.log while a link is visited (Nextcloud adds the URL with the token).
- Public page: a password post to a link that shows nothing (its item gone or hidden) answers the same 404 page.
- Public page: the password form failed in browsers with "Cross-site request" (the page's no-referrer policy makes
  the browser send `Origin: null`); now accepted when `Sec-Fetch-Site` says same origin.
- Public page: a note changed in the sync folder after the index was made (moved out of the share, deleted, a
  conflict, encrypted) is checked again when its page is read and answers the same 404 page.
- Public page: Joplin's own links (`joplin://x-callback-url/openNote|openFolder?id=…`) are treated like `:/id`:
  a shared note is linked, anything else becomes "(note not shared)" without its text.
- Public page: `X-Robots-Tag: noindex, nofollow, noarchive` also on the 401, 403 and 303 answers.
- Links ended early by a lowered maximum are now deleted 30 days after that end and no longer count as active (admin
  page, limit per user).
- SECURITY.md: what a visit writes (the index in the app data), the rate limits (pages 120, attachments 600,
  password posts 30 per minute), the brute-force log at log level info or debug, the lock as a way to block a link.
- Online view: two processes could both win the index lock when they took over the lock of a killed process at the
  same time (rare race); the take-over now writes a fresh heartbeat before it frees the lock.

### Tests
- Units of the share rules, HTTP checks of the public page and of the owner's API (2 users, a group), browser checks
  of the dialog, marks and overview (owner) and of the public page on desktop and phone (also a note the owner hides
  after sharing: gone from the list and its page), the XSS corpus as Markdown and HTML notes through a link (nothing
  runs, nothing loads from outside, no script in any answer); admin page (HTTP, browser, delegation), background job,
  stricter settings, parallel wrong passwords, no token in nextcloud.log; Nextcloud's sharing rules (links off,
  sharing off, enforced password and expiry, a sync folder shared without the right to share it again, with two
  users); a note changed after the index was made; X-Robots-Tag on every answer.
- Index lock: a unit test replays the take-over race step by step; check-lock.sh runs 10 instead of 3 races after a
  killed holder.

## [0.2.0] - 2026-12-23

The online view (read only).

### Added
- Online view (read only): "Note4ALL Online" in the Nextcloud menu shows the Joplin notes like a file explorer in
  three levels (notebooks | sub-notebooks and notes | the note), rendered on the server from the user's sync folder,
  without a copy in the browser. Runs on the Nextcloud address with the Nextcloud login (two-factor authentication applies),
  never on the notes address. Notes with Joplin's end-to-end encryption show a notice.
- Online view: button "Open in Joplin" per note (`joplin://x-callback-url/openNote?id=...`), "Copy link", print.
- Online view: Joplin's marks (notebook icons, to-dos with due date, tags, attachments, conflicts) and the Notebook
  Multitool plugin's colours, emoji, order, favourites and sub-pages.
- Online view: search in title, text and tag names (`#tag`), tag filter across all notebooks (include, exclude, all
  or any), context menus (mouse and keyboard; "Move" and "Share" shown disabled, not built).
- Online view: column widths (drag or arrow keys), collapsed columns and hidden notebooks, notes and tags are kept
  as Nextcloud user settings (CSRF-protected endpoint), not in the browser and not in the Joplin data; phone layout
  with one level at a time.
- Online view: the first index of a large collection is built in steps and by a background job; the page shows the
  progress. Afterwards only changed files are read again.
- Personal settings > Note4ALL: the folder of the user's Joplin sync target for the online view (default `Joplin`).
  Folders shared with the user, group folders and external storages work as far as the user can read them.
- The online view's index and note texts of a user (in the app data) are removed when the user is deleted.
- Vendored Parsedown 1.7.4 (MIT) for Markdown on the server (NOTICE.md).
- Online view limits against hostile or huge notes (each measured on PHP 8.5, `tests/online/render-case.php`):
  Markdown over 256 KB and HTML over 2 MB are shown as plain text with a notice; runs of more than 20 block markers
  (`>>>>`, `- - -`) are cut to 20; Markdown formatting has a budget of 2 s and 100 MB (Parsedown 1.7.4 is quadratic
  in tables, lists, quotes and emphasis runs: a 1 MB table took 79 s, 120 KB of `___…x___…` 7 s and 420 MB). The
  HTML parser only gets HTML the app wrote itself (HTML notes, raw HTML in Markdown, Parsedown's output): a linear
  tokenizer writes the allowed elements and attributes, every element closed and strictly nested, comments and
  raw text (`script`, `style`, `textarea`, ...) dropped, tables complete, at most 100 levels deep and 120 000
  elements (more: plain text). Formatting bombs, stray end tags and deep nesting no longer reach the parser (128 KB
  of `<b x=i><!--</b>-->` needed 1.7 GB; 2 MB of `</p>` ran out of memory). Broken HTML may look different from
  Joplin. Worst of 121 hostile cases: about 2 s and
  104 MB. Notes over 8 MB open with their beginning (before: "Not found").
- Online view: notes shown as plain text for their size (Markdown over 256 KB, HTML over 2 MB) up to 4 MB have a button "Show formatted": the
  note is formatted for that request only, with the same brake and limits; too complex stays plain text with a
  notice. One formatted render per user at a time (a loop on the button gets plain text).
- Online view: notebook parent loops in broken data appear at the top level (before: hidden, counts multiplied, the
  page could hang); hiding a notebook hides what the tree shows below it. Subpage loops of notes (own parent,
  A <-> B) and chains deeper than 20 lose no note in the list.
- Online view index of large collections: the note texts for the search are kept in 256 parts by a keyed hash of the
  note id (key from the instance secret), at most 16 MB of text per part (`online_text_part_max`; notes over it are
  not in the full-text search and are counted on the page); a step
  reads and writes only the parts of its notes, a search reads one part at a time (one block of 150 MB text made
  every step fail with out of memory: 20 000 notes of 20 KB never finished, search found nothing). A sync file the
  index cannot read (over 16 MB with its properties not in the last 64 KB, or not a sync item) is left out until it
  changes and counted on the page; a large file on which two steps died (out of memory, killed) is skipped until it
  changes. Notes over 256 KB have the beginning of their text (80 KB) in the search. Sync files are parsed without splitting them into lines (that took about 65 times the file size).
- Online view data (indexes, note texts) of all users is removed when the app is disabled or removed, and a user's
  when the sync folder no longer exists (not while it cannot be read, e.g. external storage offline). A stale index
  lock of a killed process is taken over after 5 minutes, by one process only; a long step renews its heartbeat; the
  background job stays within PHP's `max_execution_time`. A partial layout update keeps the other stored values.
  Plugin data (`user_data`) over 256 KB is not read.
- Online view on servers with Xdebug in develop mode (`xdebug.max_nesting_level`, 256 in Ubuntu's package): a deeply
  nested note (lists, quotes, emphasis runs, HTML) ended the whole request with a fatal error, because Parsedown and the
  sanitizer recurse once per level. Near Xdebug's limit the note is now shown as plain text with the notice; without
  Xdebug nothing changes.
- Notebook icons: with PCRE2 10.42 (Ubuntu 24.04) `\X` keeps two pictographs in one character, so `📁📁` was taken
  as one icon. How `\X` segments emoji is now probed once; where it is wrong the app counts itself.

### Tests
- Online view: `tests/online/unit.php` (parser with real Joplin CLI files, sanitizer with an XSS corpus of 136
  inputs, renderer, folder setting; PHP 8.1 and 8.5), `tests/online/check-readonly-code.py` (static: reads only
  through the file API, no write call), `tests/online/check-online.sh` (HTTP on Nextcloud 33, 34, 35 with own test
  users: read-only proof over files and file cache, steps and background job, shared folder, folder setting,
  traversal, other users, notes address, user deletion; optional browser checks),
  `tests/online/check-online-extra.sh` (throwaway container only: audit log, two-factor login, group folder,
  external storage).
- Online view robustness: `tests/online/render-case.php` (121 hostile notes, each in its own process with
  `memory_limit=512M`; limits 3 s and 150 MB in `unit.php`), `tests/online/unit-in-container.sh` (`unit.php` with the
  container's PHP 8.5, in `tests/run.sh` and CI), `tests/online/check-lock.sh` (lock after a fatal error and SIGKILL,
  races of 8 claims), `tests/online/check-folder-gone.sh` (external storage offline), `tests/online/check-bad-files.sh`
  (unreadable and memory-killing sync files), `tests/online/check-bigtext.sh` (20 000 notes of 20 KB: memory and time
  per step and per search, every note found; not in `run.sh`, takes several minutes).
- `tests/online/unit-locks.php`: every lock key of the online view fits `oc_file_locks.key` (varchar(64)); the lock of
  "Show formatted" had 90 characters (PostgreSQL: error 500; MySQL: cut off).
- `tests/online/unit.php` renders the robustness cases with Xdebug off (time and formatting as on a production server;
  the CI runner's PHP has Xdebug, which made two cases miss the 2 s budget) and, where Xdebug is installed (CI), once
  more with Xdebug in develop mode from 120 frames deep: no fatal error in any case.

## [0.1.4] - 2026-12-23

### Fixed
- The first start of the web app after an app update could hang at "Loading" (update test 0.1.2 -> 0.2.0 on NC 34,
  0.1.3 on NC 33): the web app reloaded itself as soon as the new service worker was found, while it was starting or
  syncing, and that reload hung. A page that already runs under the service worker now keeps running; the next
  start uses the new version.

## [0.1.3] - 2026-12-23

### Fixed
- Accounts of a group the admin delegated the Note4ALL admin setting to (Administration settings > Administration
  privileges) were told "Please ask your admin" and could not open the setting. The setting can now be delegated;
  such accounts get the link, can open and save the page. Only this setting counts, not other delegated ones.
  The opt-in to the Nextcloud address itself (weaker isolation) stays with the admins: delegated accounts see it
  disabled and their save leaves it as it is.

### Changed
- Web app: no "Welcome!" notebook and welcome notes on the first start in a browser (they were synced into the
  user's existing notes, again from every new browser). Welcome items that exist already are left as they are.
- Web app: the sync progress "Fetched items: x/y" shows the number of items to fetch in all from the start, instead
  of a total that grew by 50 with every page. Display only; what is synced is unchanged.
- Web app build `webapp-v3.7.24-nd2` (Joplin v3.7.24, upstream commit 20301fd, source patches 0001-0003; asset
  SHA-256 `b502668159c235e53e88649833b0b6ccdaef47041ed6a426c9ba7009131fd49b`, 11 388 696 bytes) instead of
  `webapp-v3.7.24-nd1` (source patch 0001 only). Its release carries the three source patches (10 files).
- README (English and German), Usage: the first sync of a large collection (notebooks appear once all notes are
  loaded, progress with a fixed total), no welcome notes, attachments downloaded when a note is opened (upstream's
  first-start setting of the web app, unchanged).
- README (English and German): new section "Local data": the web app keeps an unencrypted copy of the notes in the
  browser (also with Joplin's end-to-end encryption), logging out of Nextcloud does not remove it, what to do on
  shared and on own devices.

### Tests
- `tests/check-delegation.sh` (in `tests/run.sh` and CI): delegated admins on Nextcloud 33, 34, 35.
- `tests/check-source-patches.sh` / `.mjs`: the source patches 0002 and 0003 on the upstream source (anchors,
  idempotence, only additions; the basic delta returns the same items and context as upstream; fixed progress total;
  no welcome items under Note4ALL); upstream's first-start attachment setting.
- `tests/check-webapp-build.sh`: every source patch is in the pinned build; the attachment setting is in the bundle.
- `tests/check-update.sh` (+ `check-update-browser.js`): update from the previous release with a synced test
  collection (over 120 items, attachments, a tag) and a kept browser profile, with a note changed locally and not
  synced before the update; afterwards the sync folder is unchanged except that note (now with the change, plus its
  revisions), nothing deleted, no conflicts, and the app shows the same notebooks, notes and the changed text.
  `PROBE=delete-note` calibrates it. Required in `RELEASING.md` when the web app build changes.
- CI job "Web app source patches" (required): `tests/check-source-patches.sh` on a sparse clone of the upstream tag.
- `tests/check-store.py`: the README sections on the first sync and on local data.
- `webapp-build/build.sh --list-markers`: each source patch has a text it leaves in the bundle, checked after the
  build (`tests/test-release.sh`).

## [0.1.2] - 2026-12-16

### Added
- German translation (informal `de` and formal `de_DE`) of the admin and personal settings pages and of the
  warning shown in the app when it runs on the Nextcloud address itself; that warning was English for every user.
- Screenshots (English and German) in `screenshots/`, shown in the READMEs and, in English, in the App Store
  (`info.xml`, pinned to the release tag). They are not part of the app archive.
- App Store texts in German (`summary` and `description` with `lang="de"`); the English texts now lead with the
  four main points (works with Joplin, no setup for users, isolated from the Nextcloud login, your own server).

### Changed
- README (English and German): lead line, the main points with a picture each, a gallery of the other views;
  installation from the App Store first, building by hand second.

### Tests
- `tests/check-l10n.py`: every text translated, translations keep placeholders and HTML tags, the formal German
  file stays formal, the templates escape every value they print unescaped.
- `tests/check-bridge.js`: the warning text from the server stays text.
- `tests/check-store.py`: screenshot URLs pinned to the release tag and present in the repository, store texts in
  English and German, README pictures present and in the README's language, screenshots outside the app archive;
  "does not start without a notes address" names the opt-in exception; the German README says "Benutzer".

## [0.1.1] - 2026-12-16

First published release. The tag 0.1.0 was never released: its release build stopped at code signing.

### Fixed
- Release build: code signing works with a relative certificate path (occ changes into the Nextcloud server
  folder, so the path pointed there).

### Changed
- App Store: listed under "Organization" as well as "Office & text".

## [0.1.0] - 2026-12-16

### Added
- Notes address: the web app runs at a second name of the Nextcloud (admin setting, also `occ`), with its
  own login there (one-time code handed over from the Nextcloud address, HttpOnly cookie of the notes address,
  valid only for the sync passthrough); it never sees the Nextcloud session. A Nextcloud login on the notes address
  stops it with a notice. "Sign out of Note4ALL in all browsers" in personal settings; password change, user
  disabled/deleted and a new notes address end the logins. Service workers that are not the app's own are removed
  from the notes address.
- Admin settings page (notes address, checks for trusted_domains, same site, `overwritehost`, `cookie_domain`;
  Hetzner Storage Share steps). `SECURITY.md` with the threat model.
- Notes address, round 2 (critic R6): the notes login ends with the Nextcloud login it was opened from (logout,
  session revoked or expired) and is a session cookie; Nextcloud logins on the notes address are canceled; the
  cookie is always `__Host-n4a_session` (https only; http only with the test switch `test_insecure`) and requests
  carrying it twice or under a name PHP reads as it are refused (cookie tossing); codes only from the configured
  Nextcloud address and from a browser login, limited per user; a new login never pushes out one in use; no brute
  force throttle on codes; secrets marked `#[\SensitiveParameter]`. Tests over https (`tests/run-https.sh`,
  `tests/tls-proxy.js`).
- Notes address, round 3 (critic R7): logins on the notes address are also stopped before they happen
  (`BeforeUserLoggedInEvent`: single sign-on apps such as user_saml, passwords; WebDAV answers 401 without an error
  log); notes logins only from browser sessions (not app passwords) and only while that login of the same account
  exists; every online start of the app goes through the hand-over (it sets the login cookie again), and the
  passthrough refuses a login of another account than the app's (cookie-jar overflow by a script); recommended web
  server setup for the notes address (README); the version change runs the token migration on existing installs.
- Notes address, round 4 (critic R8): the recommended Apache block now really refuses every Nextcloud page on the
  notes address (own `ErrorDocument` lines, host with any port) and is checked by `tests/check-vhost.sh`; a server
  answering 502/503/504 counts as offline in the bridge; SECURITY.md names what a script in the app can still do
  with the hand-over mark and that used-up codes block app starts for up to 10 minutes.
- Shared origin only as admin opt-in, with a warning in the app (own frame in the top layer, cannot be hidden
  by the app's CSS); without a notes address and without the
  opt-in the web app does not start (setup notice).
- Tests: `tests/check-origin.sh` (HTTP: modes, hand-over one-time/expiry/origin/replay, token scope, revocation,
  settings), `tests/check-notes-origin.js` (browser: cookies, Nextcloud login on the notes address, warning, notice);
  the browser checks take `NOTES` to run at the notes address.
- Nextcloud app that serves the Joplin web app (AGPL-3.0-or-later) under the Nextcloud address, for Nextcloud 33–35.
- Sync pre-configured to the folder `Joplin/` in the user's Nextcloud files; login = Nextcloud session
  (bridge adds the CSRF token to WebDAV requests).
- Own Content Security Policy for the web app (wasm, workers, plugin iframes).
- Note4ALL logo: navigation icon (`img/app.svg`, `img/app-dark.svg`) and the web app's favicon,
  manifest icons and apple-touch-icon (`patches/replace-logos.sh`).
- HTTP checks (`tests/check-http.sh`), browser end-to-end check (`tests/check-browser.js`), CI with
  Nextcloud 33/34/35, secret scan and `info.xml` schema check.
- Source offer (AGPL-3.0 §13): the web app has a page `source.html` (corresponding source of this version, upstream
  commit, build script and patch, list of modifications, licences), linked as "Note4ALL: source code and licences"
  in Configuration > More info (`patches/add-source-notice.sh`); `NOTICE.md` lists every modification of the web
  app with its date; `webapp-build/THIRD-PARTY-LICENSES.md` lists the 1644 packages the web app can contain with
  their licence texts (generated by `webapp-build/third-party-licenses.py`), including Mermaid and what it bundles,
  Joplin's forks with their own licences, vendored code and the fonts (Font Awesome Free: SIL OFL 1.1), shipped in
  the package and the web app; `tests/check-licence-coverage.py` checks every shipped asset, font and wasm file
  against it.
- Release workflow (`.github/workflows/release.yml`, tags `v*`, environment `appstore`): checks tag = `info.xml`
  version and that the tagged commit is on `main` (`release/check-tag.sh`), checks that occ runs (PHP, database
  driver; `release/occ-preflight.sh`), builds the archive `note4all-X.Y.Z.tar.gz` (one folder `note4all/`, < 20 MB), code-signs the app with
  `occ integrity:sign-app` (certificate `release/note4all.crt`), signs the archive, verifies both independently
  (`release/verify-package.py`), creates the GitHub release (a re-run continues only if the published assets are
  identical, `release/publish-github.sh`) and uploads it to the Nextcloud App Store. The archive holds only files
  tracked by git plus the built web app. `release/dry-run.sh` runs the same build with a throwaway key,
  `release/runner-test.sh` on Ubuntu 24.04 with the real `occ integrity:check-app`; `tests/test-release.sh` checks
  the tooling offline.

### Fixed
- The web app did not start when another service worker of the same origin controlled the first visit (the start
  logic then stopped reloading). Only the app's own service worker counts now.

### Security
- Script policy as on Nextcloud's own pages: the web app's document allows no inline script, no event handler
  attributes, no `eval`/`new Function` and no `blob:`/`data:` scripts. The sandboxed frames of the web app (note
  viewer, editors, attachment viewer) load their own document `sandbox-frame.html` instead of `srcdoc`
  (`patches/patch-sandbox-frame.sh`); it allows inline script and eval, but only sandboxed without
  `allow-same-origin` and embeddable only by the app; it takes its content only from the window that created it,
  with a one-time token per frame. Loaded under a versioned, cacheable URL, so notes and the editor also open
  offline (the service worker does not answer sandboxed frames). The info page allows its one inline script by
  hash; the service worker stamps these pages with their own policy. Checks `tests/check-csp.js`,
  `tests/check-offline.js`.
- The bridge sets up the sync access only in the app's top window, not in a frame that loads the app's scripts.
- Containment of scripts injected into the web app:
  - Content Security Policy on every answer of the app (also error pages, the service worker script and a
    catch-all route for unknown app paths): network only to the web app and the sync passthrough; frames only
    `blob:`/`data:`/`about:`; workers only the web app's worker scripts; no forms, no object/embed, no framing.
    Answers that are not HTML pages or worker scripts are sandboxed.
  - Sync passthrough `/apps/note4all/dav/` (folder `Joplin/` only; GET, HEAD, PUT, DELETE, MKCOL, PROPFIND
    depth 0/1; own CSRF header instead of Nextcloud's token); the bridge routes the web app's WebDAV requests there,
    the page no longer carries a CSRF token.
  - Service worker patch (`patches/patch-serviceworker.sh`): the app's policy on every answer, also from its cache;
    cache only for the web app's own path.
  - `Cross-Origin-Opener-Policy: same-origin` on the app's pages.
  - Web app stored compressed under names without a type (`patches/pack-webapp.sh`), so no web server (Apache or
    nginx) serves its pages directly without the policy; `.htaccess` deny as a second layer.
  - Service worker cache: written only for the build's files, read only offline, served only with the build's
    SHA-256; never for answers that are not OK.
  - Passthrough: file names checked with Nextcloud's rules (no hidden names except Joplin's folders, no part
    files); uploads via a temporary file with length and quota check (an aborted upload no longer empties the
    file), raw bodies only (415 otherwise); every error and other methods answered with the app's policy.
  - Scripts, styles, fonts, images and media only from the web app's path (images and media also data:, blob:,
    external https:): no reading of other files or images through a canvas.
  - Passthrough: no file names ending in a dot (Windows clients cannot create them).
  - Known limit: the shared origin (admin opt-in) does not contain a script in the web app; documented in the
    README and in `SECURITY.md`. The notes address does.
- Checks: `tests/check-isolation.js` (injected script against OCS, WebDAV, the passthrough, frames and popups on
  every kind of same-origin document incl. error pages, the service worker script and a poisoned service worker
  cache entry), `tests/check-bridge.js`, `tests/check-sync-write.js`, more HTTP checks; the browser checks now
  fail when the sync shows an error; `tests/check-static.sh` (web server paths with nginx), `tests/check-swcache.js`
  (poisoned service worker cache).

### Changed
- The web app is built from source instead of taken from the hosted build: `fetch-webapp.sh` downloads the build
  `joplin-web-v3.7.24-notdirk.tar.gz` and refuses it unless SHA-256 and size match `webapp-build/webapp.conf`
  (also in CI; location configurable with `WEBAPP_URL`). The sync preset is now a source patch
  (`webapp-build/patches/`) instead of a patch of the minified bundle. Build script, patch and how to rebuild:
  `webapp-build/`.
- No upstream logo is shipped: besides the icon files, the Joplin Cloud logo that the sync wizard draws
  from the bundle is removed (`patches/replace-logos.sh`). The release build checks the signed archive for the
  hardened app and the patched web app (`release/check-package-hardening.py`, run by `release/build-release.sh`).
- The web app is called Note4ALL in the browser and as an installed app (`patches/rename-app.sh`): web
  manifest `name`/`short_name`, page titles, home screen name, page descriptions ("based on the Joplin web app"),
  the closed and one-tab pages, the due-date notice. Copyright, licence notices, the attribution and the source
  offer are unchanged; texts translated through the catalogs and the welcome notes still say Joplin. Checked in
  the release archive (`release/check-package-hardening.py`).

### Upstream
- Joplin web app from [laurent22/joplin](https://github.com/laurent22/joplin) tag v3.7.24, commit
  [20301fd](https://github.com/laurent22/joplin/commit/20301fdae662c52eae22ba6b2f008e83a00fd5bf)
  (`packages/app-mobile`, `yarn web`, Node 22.24.0, Yarn 4.16.0), with the source patch `webapp-build/notdirk.patch`.
