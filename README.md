<p align="center"><img src="images/logo.svg" width="128" height="128" alt="Note4ALL logo"></p>

# Note4ALL — Markdown notes in your Nextcloud

**English** · [Deutsch](README.de.md)

**Your Joplin notes in the browser, served by your own Nextcloud — the same notes as on your phone and desktop. Read,
search, edit, link and share them online, without a copy in the browser.**

<p align="center"><img src="screenshots/00-store-hero-en.png" alt="Note4ALL: your Joplin notes, served by your own Nextcloud" width="860"></p>

**Why Note4ALL**

- **Works with Joplin:** the same notes in Joplin desktop, Android and iOS and in your browser — no export, no second
  note system.
- **See how your notes connect:** a [network view](docs/guide.en.md#network-view) of the links between your notes
  and a [mind map](docs/guide.en.md#mind-map) of each notebook — made for [Zettelkasten-style linking](docs/guide.en.md#link-notes):
  link with `[[`, follow links back with *Linked from*, find loose notes with *Without links*.
- **Write like in Office:** notes open straight in a formatted editor with a ribbon (simplified or classic); only the
  parts you change are written.
- **Nothing to set up for users:** they open it from the Nextcloud menu; sync is pre-configured.
- **Online view without a copy in the browser:** read, search and edit your notes straight from the server — good for
  shared devices and very large collections.
- **Never overwrites:** if a note was changed elsewhere while you edited it, saving pauses or your text is saved as a
  copy; a formatted edit changes only the parts you touched.
- **Share by link, carefully:** read-only pages with expiry and password; never encrypted, hidden or trashed notes
  (attachments are passed on as they are, see [Share by link](#share-by-link)).
- **Your server, your rules:** notes stay in your Nextcloud; the optional Joplin web app runs on its own notes
  address, isolated from your Nextcloud login.

> **Version 0.6.0 in the Nextcloud App Store:** <https://apps.nextcloud.com/apps/note4all> ·
> **[User guide](docs/guide.en.md)** · **[Roadmap](ROADMAP.md)** · [Changelog](CHANGELOG.md)

## Features

- **Joplin web app in Nextcloud** (optional, since 0.6 off unless the admin switches it on) — the full Joplin editor
  in the browser, served from your own server, sync pre-configured with the folder `Joplin/` in your files. It runs on
  a separate *notes address* with its own login that opens only the sync folder, and has its own entry *Joplin web
  app* in the Nextcloud menu. See [Usage](#usage) and [Notes address](#notes-address-admin).
- **Online view** (since 0.2; since 0.6 the entry **Note4ALL** of the Nextcloud menu) — your notes like a file explorer: notebooks, sub-notebooks, notes,
  to-dos, tags, attachments (pictures inline), the colours and order of the Notebook Multitool plugin. Search in title,
  text and tags, a tag filter across all notebooks, *Open in Joplin*, print. Rendered on the server, nothing kept in the
  browser; phone layout. See [Online view](#online-view).
- **Network view and mind map** (since 0.6) — the links around a note (one or two steps), in a notebook or across
  all notes as a graph coloured by notebook, or a notebook as an expandable mind map; read only, keyboard and list
  view included. See [Network view](#network-view-and-mind-map-06).
- **Organise like a file manager** (since 0.6) — select several notes and notebooks, drag and drop (also between
  notebooks for your own order), sort A–Z / Z–A, favourites and pins, notebook symbols (Joplin's own icon) and
  colours (the Notebook Multitool's format), a [quick note](docs/guide.en.md#quick-note) with Alt+N, light or dark
  chosen in the page head. See [Navigation](docs/guide.en.md#navigation).
- **Edit in the online view** (since 0.4) — title and text of a note, since 0.5 in a
  [formatted editor](docs/guide.en.md#editor) (or Markdown), since 0.6 with a [ribbon](docs/guide.en.md#ribbon) and opened
  straight in the editor, that writes back every untouched part byte for byte, and
  [saved automatically](docs/guide.en.md#autosave) (a switch). The server checks right before writing that the note is
  unchanged, writes only that one file and reads it back; a note changed meanwhile is never overwritten. Admins can
  switch editing off. See [Editing](#editing-in-the-online-view), also for what it does not protect against.
- **Organise in the browser** (since 0.5) — [create](docs/guide.en.md#create) notes and notebooks,
  [move](docs/guide.en.md#move) them (menu or drag and drop), [rename notebooks](docs/guide.en.md#rename),
  [tags](docs/guide.en.md#tags-edit), [attachments](docs/guide.en.md#attachments-upload) (upload, paste, drop, phone camera;
  a switch keeps or removes photo data) and [Joplin's trash](docs/guide.en.md#trash) with restore — nothing is deleted for
  good. [Page history](docs/guide.en.md#history) with restore, [links between notes](docs/guide.en.md#backlinks),
  [recently edited](docs/guide.en.md#recent), [view settings](docs/guide.en.md#view-settings),
  [map links](docs/guide.en.md#map-links), [keyboard shortcuts](docs/guide.en.md#shortcuts) and a help (i) next to each
  function ([help](docs/guide.en.md#help-icons)). Admins can switch writing off.
- **Share by link** (since 0.3) — a note, a notebook or a tag as a public, read-only page without login and without
  JavaScript; expiry, password (required by default), view counter without IP addresses, deactivate, new link, revoke.
  Off until the admin allows it. See [Share by link](#share-by-link).
- **On the home screen** (since 0.4) — add the online view to your phone's home screen and open it like an app;
  nothing is stored on the phone. See [Home screen](#home-screen-web-app).
- **Test features** (since 0.5) — unfinished things to try early, behind an admin switch and a per-user opt-in; the
  first is an export of a note as ZIP. See [Test features](docs/guide.en.md#test-features). What comes next: the
  [roadmap](ROADMAP.md).

## Screenshots

**Online view** (fictitious sample notes)

| | |
|---|---|
| <img src="screenshots/70-network-view-en.png" alt="The network view: notes as dots, links as arrows, coloured by notebook" width="420"><br>Network view | <img src="screenshots/71-mind-map-en.png" alt="A notebook as a mind map" width="420"><br>Mind map |
| <img src="screenshots/30-online-view-en.png" alt="The online view: notebooks, notes and a note in the editor" width="420"><br>Notebooks, notes, the note in the editor | <img src="screenshots/72-navigation-en.png" alt="Sections, symbols, colours, favourites, a pin and three notes selected" width="420"><br>Symbols, colours, favourites, selecting several |
| <img src="screenshots/73-ribbon-classic-en.png" alt="The classic ribbon with the tab Table" width="420"><br>The ribbon (classic, with the tab Table) | <img src="screenshots/66-online-dark-en.png" alt="The online view in dark mode" width="420"><br>Light or dark |
| <img src="screenshots/32-online-search-en.png" alt="Search across all notebooks" width="420"><br>Search | <img src="screenshots/74-quick-note-en.png" alt="A quick note just written" width="420"><br>Quick note (Alt+N) |
| <img src="screenshots/39-edit-en.png" alt="Editing a note in the formatted editor" width="420"><br>Editing, with what it protects against | <img src="screenshots/41-edit-conflict-en.png" alt="Changed elsewhere: your version saved as a copy, nothing overwritten" width="420"><br>Changed elsewhere: your text becomes a copy |
| <img src="screenshots/35-share-dialog-en.png" alt="Share dialog: expiry, password, display name" width="420"><br>Share by link | <img src="screenshots/38-shared-page-en.png" alt="The shared page the recipient sees, read only" width="420"><br>What the recipient sees |
| <img src="screenshots/33-online-mobile-en.png" alt="On the phone: notebooks, list, note" width="420"><br>On the phone | <img src="screenshots/43-home-screen-en.png" alt="Tip: add to home screen, with the steps for Android and iPhone" width="420"><br>On the home screen |

**Joplin web app in Nextcloud**

| | |
|---|---|
| <img src="screenshots/20-usp-joplin-en.png" alt="The same notes in Joplin Desktop and in Note4ALL" width="420"><br>Works with Joplin | <img src="screenshots/21-usp-no-setup-en.png" alt="Sync pre-configured" width="420"><br>Sync pre-configured |
| <img src="screenshots/22-usp-isolated-en.png" alt="The notes address in the admin settings" width="420"><br>Isolated: the notes address | <img src="screenshots/23-usp-your-server-en.png" alt="The sync folder Joplin/ in Nextcloud Files" width="420"><br>Notes stay in your Nextcloud |

<details>
<summary><strong>More screenshots</strong></summary>

**Online view**

| | |
|---|---|
| <img src="screenshots/31-online-tags-en.png" alt="Tag filter across all notebooks, context menu of a note" width="420"><br>Tag filter, context menu | <img src="screenshots/34-online-note-image-en.png" alt="A note with a picture" width="420"><br>A note with a picture |
| <img src="screenshots/36-share-link-en.png" alt="The link was created: copy, view counter, link active, new link, revoke" width="420"><br>Managing a link | <img src="screenshots/37-shared-password-en.png" alt="The password page of a shared link" width="420"><br>Password page for the recipient |
| <img src="screenshots/40-edit-saved-en.png" alt="Saved – shows up in Joplin after the next sync" width="420"><br>Saved | <img src="screenshots/42-edit-phone-en.png" alt="Editing on the phone, then saved" width="420"><br>Editing on the phone |

**Joplin web app**

| | |
|---|---|
| <img src="screenshots/01-notes-in-nextcloud-en.png" alt="A note in Note4ALL, opened from the Nextcloud menu" width="420"><br>Opened from the Nextcloud menu | <img src="screenshots/02-nextcloud-menu-en.png" alt="The Note4ALL entry in the Nextcloud menu" width="420"><br>The entry in the Nextcloud menu |
| <img src="screenshots/03-notebooks-synced-en.png" alt="Notebooks and synced notes" width="420"><br>Notebooks, synced | <img src="screenshots/04-notebook-todos-en.png" alt="A notebook with to-dos" width="420"><br>A notebook with to-dos |
| <img src="screenshots/06-edit-markdown-en.png" alt="Markdown editor with a checklist and a table" width="420"><br>Markdown editor | <img src="screenshots/07-note-with-image-en.png" alt="A note with a picture" width="420"><br>A note with a picture |
| <img src="screenshots/05-tags-en.png" alt="Tags" width="420"><br>Tags | <img src="screenshots/08-search-en.png" alt="Search" width="420"><br>Search |
| <img src="screenshots/09-sync-preconfigured-en.png" alt="Sync pre-configured over https" width="420"><br>Sync pre-configured | <img src="screenshots/10-same-notes-in-joplin-desktop-en.png" alt="The same notes in Joplin Desktop" width="420"><br>Joplin Desktop and Note4ALL |
| <img src="screenshots/11-nextcloud-files-joplin-folder-en.png" alt="The sync folder Joplin/ in Nextcloud Files" width="420"><br>The sync folder in Nextcloud Files | <img src="screenshots/12-admin-settings-en.png" alt="Admin settings: the notes address" width="420"><br>Admin settings |
| <img src="screenshots/13-personal-settings-en.png" alt="Personal settings: sign out of Note4ALL in all browsers" width="420"><br>Personal settings | <img src="screenshots/14-mobile-en.png" alt="Note4ALL on the phone" width="420"><br>On the phone |

</details>

## Installation

### From the Nextcloud App Store

Requirements: Nextcloud 33, 34 or 35, and a notes address (next section) or the admin's opt-in to the Nextcloud
address (see [Security](#security)).

1. As admin: **Apps → Office & text** (or **Organization**) **→ Note4ALL → Download and enable**.
2. Set up the notes address under **Administration settings → Note4ALL** (next section).

Until a notes address is set, the notes app does not start, unless the admin opts in to the Nextcloud address (see
[Security](#security)); users see a notice, admins the way to the settings.

### Build it by hand

```bash
./fetch-webapp.sh                       # downloads the web app build (SHA-256 checked) into app/note4all/webapp and patches it
cp -r app/note4all <nextcloud>/custom_apps/
sudo -u www-data php <nextcloud>/occ app:enable note4all
```

Nextcloud 32 and older refuse the app ("not compatible with this version of the server").

Then set up a notes address (next section).

## Notes address (admin)

The web app runs at a second name of the same Nextcloud, used for nothing else. Users open it from the entry *Joplin
web app* of the Nextcloud menu and are handed over to the notes address (one-time code, posted; no password, no token
in a URL).

**Switch it on first (since 0.6):** the Joplin web app is off unless an admin ticks *Administration settings →
Note4ALL → Offer the Joplin web app*; only then the menu gets its entry. Off, its pages, the hand-over and the sync
passthrough do not answer; the online view and shared links do not need it (shared links still use the notes address,
if one is set). This holds after an update too: an installation updated from 0.5 or earlier has the web app off, and
its admins see a hint once in the online view how to switch it on. Switching it off deletes nothing: the sync folder
stays as it is, and changes a browser's web app has not synced yet stay in that browser until it is on again.

1. **DNS:** a second name for your Nextcloud server, e.g. `notes.example.com` (CNAME to your Nextcloud's name, or
   A/AAAA records).
2. **Web server + certificate:** the name must reach the same Nextcloud (same web root) over HTTPS
   (Let's Encrypt or your certificate for that name).
3. **trusted_domains:** `sudo -u www-data php occ config:system:set trusted_domains 5 --value=notes.example.com`
   (use a free index; `occ config:system:get trusted_domains` lists them).
4. **Settings:** at your usual Nextcloud address, *Administration settings → Note4ALL*: enter
   `https://notes.example.com`, save. The page checks the name against trusted_domains and shows warnings
   (same site, `overwritehost`, `cookie_domain`). Save it at the Nextcloud address your users use: only that
   address hands users over to the notes address. The notes address must be https. By command line:
   `occ config:app:set note4all notes_origin --value=https://notes.example.com` and
   `occ config:app:set note4all main_origin --value=https://cloud.example.com` (takes up to 3 s).

**Hetzner Storage Share:** your instance already has its own name `nxNNNN.your-storageshare.de` with a
certificate. If your users work with your own domain (e.g. `cloud.example.com`, a CNAME to the nx name), enter
`https://nxNNNN.your-storageshare.de` as notes address: it is a different site from your domain, the best case,
and needs no DNS change. Check that it is in trusted_domains (Hetzner sets it up) and that no sync client uses that
name. Otherwise add a subdomain in konsoleH (Storage Share → your instance → domains; CNAME to the nx name; Hetzner
issues the certificate; from NX11 3/7/10 extra domains depending on the plan).

**Rules for the notes address:** use it for the notes app only: no desktop/mobile sync clients. Nextcloud logins
there are canceled by the app (login page, WebDAV, API, single sign-on); if a Nextcloud session reaches it anyway, the
notes app does not start there and says why.

**Recommended: let the web server of the notes address pass only the notes app** (`/index.php/apps/note4all/`).
Otherwise all of Nextcloud (login page, share pages, other apps) is also served at that name, in the same origin as
the notes app (SECURITY.md, "Limits"). Apache, in the Nextcloud vhost or a vhost of the notes name with the same web
root (the name with any port; the two `ErrorDocument` lines are needed: Nextcloud's `.htaccess` would otherwise turn
the refusal into a call of `index.php`, which serves the page anyway; `tests/check-vhost.sh` checks this block):

    <If "%{HTTP_HOST} =~ m#^notes\.example\.com(:[0-9]+)?$#i && %{REQUEST_URI} !~ m#^/index\.php/apps/note4all/#">
        Require all denied
        ErrorDocument 403 "Forbidden"
        ErrorDocument 404 "Not found"
    </If>

Apache must see the notes name in the `Host` header: behind a reverse proxy, pass the original Host through
(`ProxyPreserveHost On`, nginx `proxy_set_header Host $host`); with separate vhosts for http and https, put the block
into the one that serves Nextcloud. Otherwise the block stays silent. **Self-check:**
`curl -s -o /dev/null -w '%{http_code}\n' https://notes.example.com/index.php/login` must answer `403`; the app
(`https://notes.example.com/index.php/apps/note4all/web/`) must still reach the app (not 403).

Other web servers or proxies (nginx, …): the same rule, only that path for that name; there is no tested example
yet.

`overwritehost` must be empty; a `cookie_domain` covering the notes address must not be set. A name on a
different domain isolates better than a subdomain of the same domain (see SECURITY.md, "Same site or different
site"). Before switching an existing installation: let users sync once (local changes not yet synced stay in the
browser data of the old address).

**Without a notes address (opt-in, weaker):** *Administration settings → Note4ALL → run the notes app on the
Nextcloud address itself*, or `occ config:app:set note4all shared_origin --value=yes`. The web app then shares
the origin with all of Nextcloud and runs with the user's Nextcloud session; a script in it is **not contained**.
Users see a warning in the app. See SECURITY.md.

## Usage

1. Open **Joplin web app** from the Nextcloud app menu (the browser moves to the notes address); the entry is there
   once the admin has switched the web app on (see [Notes address](#notes-address-admin)).
2. The web app starts and syncs with the folder `Joplin/` in your Nextcloud files.
3. The login of the notes app ends with your Nextcloud login (log out of Nextcloud, and it ends too) and when the
   browser closes: then open Note4ALL from Nextcloud again. Offline, the app still opens from the browser's cache
   with your notes; it syncs again once opened from Nextcloud. *Personal settings → Security → Note4ALL*: sign out
   of the notes app in all browsers (the login also ends after 7 days without use, after 30 days in any case, and
   when you change your password).
4. To use the same notes in Joplin desktop or mobile, choose *Nextcloud* as sync target there with the
   WebDAV URL `https://<your-nextcloud>/remote.php/dav/files/<user>/Joplin`.

The first sync of a large collection takes a while; the progress shows *Fetched items: x/y* with the number of items
to fetch in all. Notes can show up under *All notes* before their notebooks: the web app fetches the files of the
sync folder oldest first, and Joplin usually uploads the notebooks after their notes, so the notebooks appear once
all notes are loaded. The web app adds no welcome notebook or welcome notes to your notes. Attachments are downloaded only
when you open the note that has them (Joplin's setting *Attachment download behaviour*: Auto, set on the first start
of the web app in a browser; it can be changed under Configuration > Synchronisation, advanced settings).

The web app can be open in one browser tab at a time (an upstream limit).

To read (or quickly edit) your notes without a copy in the browser, open **Note4ALL** from the Nextcloud menu
instead (see [Online view](#online-view)).

## Local data

The web app keeps a copy of your notes in the browser of each device you open it on (its database and cache under
the notes address), unencrypted. Joplin's end-to-end encryption does not change that: it protects the notes on the
server and in transfer, the web app stores them decrypted. When you log out of Nextcloud, the notes app's login
ends, but the copy in the browser stays.

- On a shared or someone else's device, use a private window, or afterwards delete the site data of the notes
  address in the browser's settings (cookies and site data).
- On your own devices, the copy is protected by disk encryption and the device lock, like other files there.

## Online view

**Note4ALL** in the Nextcloud menu (since 0.6 the app's main entry; before, *Note4ALL Online*) opens the online view.
It shows your Joplin notes like a file explorer, rendered on
the server straight from your sync folder: notebooks | the chosen notebook's sub-notebooks and notes | the note.
Reading changes nothing; what you do on purpose writes: edit a note (formatted or Markdown, see
[Editing](#editing-in-the-online-view)), create, move, rename, tag, attach and trash (see
[Organise](#organise-in-the-online-view-05) below). Nothing is copied into the browser (no database, no cache, no service worker), so it suits shared
devices and very large collections. It works with any Joplin client that syncs to your Nextcloud (desktop, mobile,
the web app).

| <img src="screenshots/30-online-view-en.png" alt="Notebooks, sub-notebooks and notes, the note" width="420"><br>Three levels | <img src="screenshots/31-online-tags-en.png" alt="Tag filter across all notebooks, context menu" width="420"><br>Tag filter, context menu |
|---|---|
| <img src="screenshots/32-online-search-en.png" alt="Search in title, text and tags" width="420"><br>Search: title, text, tags | <img src="screenshots/33-online-mobile-en.png" alt="On a phone: one level at a time" width="420"><br>On a phone |
| <img src="screenshots/34-online-note-image-en.png" alt="A note with a picture" width="420"><br>A note with a picture | |

- **Help:** a small (i) next to each main function (edit, autosave, page history, links, move, rename, trash, tags,
  attachments and photo data, map service, share, the menu *More*, view settings) opens a short explanation with a link to the
  matching section of the [user guide](docs/guide.en.md) (German, English or Spanish, by your Nextcloud language).
  Works with the keyboard (Escape closes it) and on a phone. See [Help buttons](docs/guide.en.md#help-icons).
- **Languages:** English, German (`de` says *du*, `de_DE` says *Sie*, as in Nextcloud) and Spanish. The Spanish texts
  are a **machine translation**; corrections are welcome.
- **Look:** the notDIRK style in light and dark mode (dark header with the logo, cyan buttons, contrast checked against
  WCAG AA); fonts Montserrat and Roboto Mono come with the app (SIL OFL 1.1), nothing is loaded from elsewhere.
- **Like Joplin:** notebook icons (emoji; pictures), to-dos (checkbox, done ones struck through, due date in red when
  open), tags as coloured chips (Joplin has no tag colours: the colour comes from the name), 📎 for notes with
  attachments, conflict copies marked. Colours, emoji, order and ★ favourites of the
  [Notebook Multitool](https://github.com/notDIRK/joplin-plugin-notebook-multitool) plugin are shown, as are its
  sub-pages (notes below notes).
- **Find:** search in title, text and tag names; `#tag` in the search box narrows to a tag. Clicking tags builds a
  filter across all notebooks: include or exclude (`not #x`), all of them or any of them.
- **Your view:** drag the separators (or use the arrow keys on them), collapse columns, hide notebooks, notes or tags
  (right-click or the context menu key); on a phone one level at a time with *Back*. These settings are kept as
  your Nextcloud user settings, never in the browser and never in your Joplin data.
- **Sync folder:** `Joplin/` in your files, the same folder the web app's sync preset uses. A different folder (for
  example `Documents/Joplin`, or a folder someone shared with you) is set under *Personal settings → Note4ALL*.
  Folders shared with you, group folders and external storages work as far as you can read them.
- **First visit:** the server reads the sync folder once and keeps an index (titles, notebooks, times, tags, and
  the note texts for the search) in the app's data on the server. For a large collection this runs in steps and as a background job;
  the page shows the progress. Afterwards only changed files are read again.
- **Open in Joplin:** each note has a button *Open in Joplin* (`joplin://x-callback-url/openNote?id=…`). It opens
  the note in the Joplin app installed on that device, once the note has been synced there. The browser asks the
  first time whether to open Joplin. Tested with Joplin desktop 3.7 on Linux (`tests/online/check-joplin-open.js`); Android and iOS not tested.
- **Shown as text, not rendered:** math (KaTeX), Mermaid diagrams, plugin syntax. Notes with Joplin's end-to-end
  encryption show a notice (the key stays in your Joplin apps). Attachments: pictures inline; SVG, PDF and other
  files as downloads. Images linked from other sites are not loaded; they become links.
- **Large notes:** Markdown over 256 KB (HTML over 2 MB) is shown as plain text. Up to 4 MB the notice has a button
  *Show formatted*: it formats the note once, on request, with the same limits; if formatting would take too long or
  too much memory, the note stays plain text ("too complex"). One such request per user at a time.
- **Reading changes nothing:** showing, searching and filtering never change a file in your sync folder (tested:
  files and Nextcloud's file cache are identical before and after).
- **[Links between notes](docs/guide.en.md#backlinks) (0.5):** below a note, *Linked from (n)* lists the notes that link to it (title and
  notebook; only notes you can see: no conflict copies, nothing from the trash or hidden by you). The first column has
  a section *References*: *Links to this note (n)* (the notes linking to the open note) and *Without links* (notes with no link to
  or from another note). In the search box `link:"Kickoff Nordlicht"` (or `link:word`, or `link:<note id>`) finds the
  notes linking to such a note; it combines with words and `#tag`. The links of large notes (over 256 KB) are read
  from the whole file; an index built by 0.4 picks them up when the sync folder next changes.
- **[Page history](docs/guide.en.md#history) (0.5):** *Page history* next to *Copy link* lists the earlier versions Nextcloud keeps of the note's
  file (Nextcloud's app *Versions*: every upload from a Joplin app and every save in the online view leaves one;
  Nextcloud thins them out over time). Pick one to see its changes against now (+ added since then, − removed since
  then, also marked by sign) or the whole version. *Restore as new version* saves the old title and text as the new
  current version through the same checked write as editing: the current text is not lost, it becomes a version in
  the history; if the note changed in between, nothing is overwritten and the old text becomes a note of its own.
  Or choose *As a new note* instead of *Into this note* (its title carries the date and time of the version). Restoring needs editing switched on; it brings back title and
  text only (notebook, tags, attachments stay as they are now); HTML versions and encrypted notes cannot be restored.
  Without the app *Versions* the page history says so (and so does the edit view and the admin page).
- **Edit a note (0.4, formatted since 0.5):** a note opens straight in the editor where editing is allowed and changes
  title and text of that note. See [Editing](#editing-in-the-online-view) below and the [user guide](docs/guide.en.md#edit).
- **On the home screen (0.4):** on a phone, *Add to home screen* (Android: Chrome menu; iPhone: Safari's share menu)
  opens the online view in its own window like an app. See [Home screen](#home-screen-web-app).
- It runs on the Nextcloud address with your Nextcloud login (also with two-factor authentication), never on the
  notes address. Security: see [Security](#security) and [SECURITY.md](SECURITY.md).

For admins: the index lives in the app data folder of Nextcloud (`appdata_<instance>/note4all/online/`, two files
per user, named by a hash of the user id: titles and structure, and the note texts for the full-text search, not
encrypted) and is removed when the user is deleted or changes the sync folder. Reading goes through Nextcloud's
file API (file locks, storage wrappers, the read event of the audit log). With file locking in the database (no
Redis) the first index of a large collection takes some minutes (see Testing, measurements); `memcache.locking`
with Redis, as Nextcloud recommends, makes it much faster. `occ config:app:set note4all online_index_step
--value=<n>` limits how many files one request reads (default 1000; the time budget per request is 1.5 s). On a
server with Xdebug in develop mode (`xdebug.max_nesting_level`), a deeply nested note is shown as plain text with the
notice instead of formatted; without Xdebug this does not happen.

### Network view and mind map (0.6)

<img src="screenshots/70-network-view-en.png" alt="The network view: notes as dots, links as arrows, coloured by notebook; the neighbours of the note pointed at highlighted" width="720">

*⋯ → Show in network view* (or the button *Network view* in the reading view) shows the links of a note as a graph:
the notes linked with it one or two link steps away, all notes of its notebook, or all notes. Colours are the
notebooks, the size of a dot the number of links, an arrow points from the linking note to the linked one. Point at a
note to highlight its neighbours, click to open it; zoom, pan, fit, arrow keys and Enter, and *As list* for screen
readers. *Mind map* (also *Show as mind map* in a notebook's menu) shows a notebook as a tree of sub-notebooks and
notes that opens and closes. It is a good companion for the Zettelkasten method ([Linking notes](docs/guide.en.md#link-notes)):
it shows where your notes cluster and which ones are still alone.

Read only: the server (`online/api/graph`) sends titles, notebooks and links from its index, never a note's text, and
leaves out what the lists hide (hidden items, conflict copies, the trash) and encrypted notes. At most 2000 notes and
10 000 links at once (around a note the nearest, otherwise the most recently changed; the status line says so); its script loads only when you open it.
Details: [user guide](docs/guide.en.md#network-view).

### Organise in the online view (0.5)

All of these need editing switched on by the admin, work only in your own sync folder, are refused for a sync target
with end-to-end encryption, and use the same checked write as editing (version check under the file lock, read back,
a new file never replaces one). Your Joplin apps take each change at their next sync. Step by step: the
[user guide](docs/guide.en.md).

- **[Create](docs/guide.en.md#create):** *+ New* → *New note*, *New notebook …*, *New sub-notebook*; a new note is created on
  its first save.
- **[Move](docs/guide.en.md#move):** *More → Move …*, the notebook menu (*⋯ Notebook actions*), or drag and drop onto a
  notebook (mouse only). The message offers *Undo* (also Ctrl+Z).
- **[Rename a notebook](docs/guide.en.md#rename):** *⋯ Notebook actions → Rename …*, with *Undo*; a name changed elsewhere
  meanwhile is never overwritten.
- **[Tags](docs/guide.en.md#tags-edit):** *＋ Tag* below the title: add, create, remove (the tag stays for other notes).
- **[Attachments](docs/guide.en.md#attachments-upload):** *Attachment* above the note, *Attach file* in the editor, paste a
  screenshot (Ctrl+V) or drop files into the text; *Take photo* / *From photos* on phones. At most 20 MiB per file,
  the type is read from the bytes, HTML and SVG are refused (tip: save as PDF). *Keep photo data* (on by default,
  remembered): off removes Exif/GPS/XMP from JPEG, PNG, WebP and GIF before writing.
- **[Trash](docs/guide.en.md#trash):** *Move to trash …* puts a note or a notebook with everything in it into Joplin's trash;
  the *Trash* view restores it (items that went into the trash together are one entry). Nothing is deleted for good:
  only Joplin empties its trash.
- **[Map links](docs/guide.en.md#map-links):** below photos with a place; OpenStreetMap by default, Google Maps, Apple Maps or
  Nextcloud Maps; the coordinates go there only on a click.
- **[Select several, drag, sort](docs/guide.en.md#navigation) (0.6):** Ctrl/Shift+click, Ctrl+A, Shift+arrow keys; move
  or trash the selection at once (with *Undo*); drag *into* a notebook or *between* two (your own order, the
  Multitool's `o`), A–Z / Z–A; sections Notebooks · References · Tags · Hidden with splitters.
- **[Favourites, pins, symbols, colours](docs/guide.en.md#marks) (0.6):** the symbol is Joplin's own notebook `icon`
  (Joplin desktop shows it); colour, order and favourite go into the Notebook Multitool's `user_data` entry, the pin into
  an extra entry `pin` of the same plugin id; other plugins' data stays byte for byte.
- **[Quick note](docs/guide.en.md#quick-note) (0.6):** Alt+N or *Quick note* in the page head, into the default notebook
  (*Aa View*), else a notebook *Quick notes*.
- **[Recently edited](docs/guide.en.md#recent)**, **[view settings](docs/guide.en.md#view-settings)** (line spacing, font size, font,
  width; display only) and **[keyboard shortcuts](docs/guide.en.md#shortcuts)**.
- **[Share into Note4ALL](docs/guide.en.md#share-target):** with the online view on an Android home screen, *Share →
  Note4ALL* opens a new note filled in (saved only when you save); the icon has a shortcut *New note*.
- **[Test features](docs/guide.en.md#test-features):** an admin switch *Allow test features* plus a per-user opt-in;
  marked *Test*, without any promise. First: *More → Export …* (a note as ZIP in Markdown).

### Editing in the online view

**Goal:** change the title and Markdown text of a single note on the server, without a Joplin app and without a copy
of your notes in the browser. The server writes only that note's file (`<id>.md`) in your own sync folder; your
Joplin apps take the change at their next sync like a change from another device (the note gets a newer
`updated_time`; all its other properties stay byte for byte).

**In the page:** opening a note in the editor loads title and text of that one note from the server (nothing is loaded before). A title
field, the text in the [formatted editor](docs/guide.en.md#editor) or as Markdown, and a box *What happens when you edit* with goal, protection and limits. A switch
*Save automatically* sits above the text (0.5, on by default, kept for your account on all devices):
- **On:** about 2 s after you stop typing (at most one save every 5 s, never per key), when you switch to another
  note, go back or leave the page, the server writes the note (same checks as *Save*: only if unchanged since you
  opened it or since the last autosave, read back). The bar says *Saving …*, *Saved · 3 s ago* or *Unsaved*.
  "Joplin is syncing right now" is retried silently. **Changed elsewhere in the meantime:**
  autosave stops (*Paused – not saved*), nothing is written and no copy is made until you choose *Save my version as
  a copy* or *Load the newer version* (your changes are then lost). An emptied note, or one that lost more than
  half of a longer text, is not saved automatically: *Save anyway* confirms it (a slip like Ctrl+A, Delete would
  otherwise reach every device). Ctrl+S saves at once. Every intermediate state reaches your Joplin devices at the
  next sync, half sentences too.
- **Off:** as in 0.4, *Save* and *Cancel* on top (on a phone too, above the keyboard), a mark "Unsaved changes";
  leaving with unsaved changes (*Cancel*, *Back*, another note) asks *Save* / *Discard* / *Cancel*, closing the tab
  shows the browser's own question. After *Save*:
- *Saved – shows up in Joplin after the next sync.* Only after the server has written, read back and checked the
  file; the note is then shown again from the server.
- *Changed elsewhere:* your text was saved as a copy (link to it), the newer version is shown, nothing overwritten.
- *Joplin is syncing right now:* nothing written, the text stays in the field, *Save again*.
- *Saving not confirmed* or an error: the text stays in the field, nothing is reported as saved.
- Not editable (encrypted note or end-to-end encrypted sync target, HTML note, locked note, in the trash, over 1 MB,
  folder shared read only, switched off by the admin): the button is disabled with the reason in one line.
The text exists only in the page's memory while you edit (no draft store: unsaved text is lost when the tab closes;
with autosave on, the page still tries to send it when the tab is hidden or closed).
On shared links there is no editor.

| <img src="screenshots/39-edit-en.png" alt="Editing: the editor bar with Save automatically, the title and the text" width="420"><br>Editing | <img src="screenshots/40-edit-saved-en.png" alt="Saved – shows up in Joplin after the next sync" width="420"><br>Saved |
|---|---|
| <img src="screenshots/41-edit-conflict-en.png" alt="The note was changed elsewhere: your version saved as a copy, the newer version shown" width="420"><br>Changed elsewhere: a copy, nothing overwritten | <img src="screenshots/42-edit-phone-en.png" alt="Editing on the phone, saved by itself" width="420"><br>On the phone |

**Formatted editor (0.5):** the editor shows the note formatted, as in a word processor (switch *Formatted* / *Markdown*
at any time; kept for your account). Toolbar and shortcuts as in OneNote (Ctrl+1 checklist / tick, Ctrl+Alt+1–3
headings, Ctrl+B/I/U, Ctrl+K link), ticking a checkbox, image size by its handle (stored as Joplin's
HTML image tag with `width="N"`), tables. *View* sets line spacing, font size, font and text width for reading and
editing (only the display; the note does not change). **Goal:** the note stays Joplin Markdown and only what you
change changes. Every block you did not touch is written back byte for byte; a block the editor cannot show without
changing it (formulas, Mermaid diagrams, HTML, front matter, footnotes and reference links, rare Markdown) is a
*protected part*: a preview with a dashed frame and *Edit source*; a note that does not come back byte for byte when
opened opens in the Markdown mode with a notice. **Limits:** a block you change is written in the editor's own
Markdown style (e.g. `-` bullets, table cells padded); external images in a note are not loaded (only its own
attachments). The editor (about 640 KB, 210 KB compressed) is loaded only when a note opens in the editor; its third-party code and
licences: `online/editor.js.LICENSES.txt`, build: `editor-build/` (reproducible, pinned, no install scripts).

**Protects against:**
- *Overwriting someone else's change:* right before writing, the server compares the file with the version you
  opened (Nextcloud's ETag **and** a SHA-256 of the bytes, so a change on the disk that Nextcloud has not seen yet
  counts too). Changed meanwhile (also deleted or moved to the trash): nothing is overwritten, your text is saved as a
  **new note** "… (copy from the online view)" in the same notebook (if the note file is gone, the notebook
  the index last knew; if that notebook is in the trash, the top level; a copy is never in the trash and never
  locked). Merge by hand. A save for a note that never existed (no file, not in the index) is refused (404).
- *Writing while Joplin syncs:* an active lock file of an older Joplin client in `locks/` (sync or exclusive lock) or Nextcloud's own file lock: "busy", nothing written, your text stays in the page.
- *Plain text in an encrypted sync target:* with Joplin's end-to-end encryption on, a master key set up, or no
  E2EE entry at all in `info.json`, editing is off completely (fail-closed); encrypted notes, HTML notes, locked notes, notes in the trash and notes over 1 MiB are not
  editable; read-only shared folders count (Nextcloud's permissions).
- *Two users saving at once:* two saves of the same note file never run at the same time, also not of two users with
  a writable share of one sync folder (the server's lock is per file); the second gets "busy" or a copy. Not covered:
  the same files reached through two separate mounts (e.g. each user mounts the same SMB share with own credentials).
- *Others:* only the logged-in owner, only the own sync folder (no user or path parameter), Nextcloud's CSRF token,
  own header and same origin required; never on the notes address and never on shared links (`/s/…` stays read
  only). Every write is read back and checked before "saved" is reported. Admins can switch editing off
  (*Administration settings → Note4ALL → Edit in the online view*, on by default; or
  `occ config:app:set note4all edit_enabled --value=no`).

**Does not protect against:**
- *Changes past Nextcloud:* from the check to the write Note4ALL holds Nextcloud's file lock, so a Joplin upload of
  the same note in that moment gets "locked" and comes again with Joplin's next sync (tested with a real WebDAV
  upload, `tests/online/check-filelock.sh`). Not covered are files changed past Nextcloud, e.g. directly on an external
  storage, or the same files reached through two separate mounts: such a change in the moment of saving is
  overwritten; its version then stays in Nextcloud's file versions (app *Versions*, on by default; if an admin
  switched it off there is no such safety net) and in that Joplin app.
- *Two versions to merge:* a conflict copy is a second note; nothing is merged automatically. Tags are not copied.
- *A Joplin app with its own unsynced change of the same note:* Joplin then makes its own conflict note at its next
  sync (Joplin's normal behaviour).
- Checked with the Joplin file format of version 3.7, the app's own parser and a real Joplin client
  (`tests/online/check-joplin-sync.sh`: the terminal app 3.7 takes the edit, makes its own conflict note, receives a
  conflict copy as a normal note, a second client gets the same, E2EE is refused; opt-in, required for every
  release). **Not tested:** a server write and a Joplin sync within the same second (Joplin's WebDAV delta sees whole
  seconds; the test waits over a second), and a server clock that differs from the clients' (the rule old + 1 ms
  covers only a server clock behind the file).

### Home screen (web app)

<p><img src="screenshots/43-home-screen-en.png" alt="The one-time hint Add to home screen, with the steps for Android and iPhone" width="560"></p>

The online view has a web app manifest (`online/manifest.webmanifest`: name *Note4ALL Online*, opens the online view
in its own window, icons from the app logo in 192 and 512 px, also maskable, and an apple-touch-icon). On a phone the
page shows a small hint *Add to home screen* once (closed with ✕ or by itself after 20 s); that it was shown is kept as
your Nextcloud user setting, not in the browser.

- **No service worker, nothing offline:** without a network the phone shows its normal error page. Nothing of your
  notes is stored on the phone, also not by the home screen icon.
- **Chrome / Android:** installs from the menu without a service worker since Chrome 108 (Android) and 112 (desktop)
  ([Chrome's criteria](https://developer.chrome.com/blog/update-install-criteria)); tested in headless Chromium: no
  installability errors. Chrome's own automatic install banner still wants a service worker, so it does not appear;
  the page's hint explains the menu way instead. HTTPS is required (as for Nextcloud anyway).
- **iPhone / iPad (Safari):** *Share → Add to Home Screen* works for any page; the manifest gives the name and the
  window mode, the apple-touch-icon the icon. **Not tested on a real device.** An app on the home screen may have its
  own cookies, so you may have to log in to Nextcloud there once (unverified).
- A session that has expired shows the Nextcloud login in that window.

## Share by link

From the online view you can share a **note**, a **notebook** (optionally with its sub-notebooks) or a **tag** (all
notes with that tag, also ones you tag later) as a public, **read-only** link. Right-click the item (or use the
context menu key) and choose *Share …*; the dialog shows how many notes become visible.

- **Recipients** need no account and no app: the link opens a plain page with the list of the shared notes and the
  note, on phones one at a time. The page has no JavaScript at all and is rendered on the server with the online
  view's sanitizer; it shows attachments (pictures inline) only of shared notes. A link inside a note to a note that
  is not shared is shown as "(note not shared)", without its title. With a notes address configured, links use it.
- **Password:** optional, or required by the admin (the default). The recipient enters it once per browser; it
  holds for up to 12 hours. After 10 wrong passwords the link is locked for 15 minutes.
- **Expiry:** every link ends, after a number of days you choose (the admin sets the default and the maximum). You
  can extend it, change the password, show or hide your display name, deactivate and activate the link, make a new
  link (the old one stops) or revoke it for good. A view counter shows how often it was opened (no IP addresses).
  Your links: filter *Shared* at the top of the first column; shared items carry a people icon.
- **[Location data](docs/guide.en.md#share-location):** per link, *Share location data* is off by default (also for links made before 0.5). Then photos
  (JPEG, PNG, WebP, GIF) are delivered without EXIF/GPS/XMP data (a cleaned copy; the original never changes);
  images that cannot be cleaned safely (TIFF, HEIC, AVIF, …) and **videos** (MP4, MOV, 3GP, M4A, WebM, AVI) are not
  delivered at all, because phones write the place into them. On: everything as stored. Only pictures are cleaned:
  PDFs, Office documents, ZIP archives and all other files are always delivered as stored, with everything embedded
  in them. A cleaned copy is made once per file version and link (app data, at most 64 MiB per link, 512 MiB in all,
  removed with the link, at the latest after 7 days).
- **Links between notes:** *Linked from* below a shared note lists only notes inside the same link; no title of a
  note outside it is shown.
- **Never shared:** tags and Notebook Multitool marks of the notes, notes and notebooks you hid in the online view
  (also when you hide them later), notes with Joplin's end-to-end encryption, conflict copies, the trash. A link
  that is not valid (unknown, expired, deactivated, revoked, its item gone) shows the same "not valid" page.


| <img src="screenshots/35-share-dialog-en.png" alt="Share dialog of a notebook: sub-notebooks, what is never shared, expiry, password, display name" width="420"><br>The share dialog | <img src="screenshots/36-share-link-en.png" alt="The link created: copy, views, link active, new link, revoke for good" width="420"><br>The link |
|---|---|
| <img src="screenshots/37-shared-password-en.png" alt="The recipient enters the password" width="420"><br>The recipient: password | <img src="screenshots/38-shared-page-en.png" alt="The shared page: list of the shared notes and the note, read only" width="420"><br>The recipient: the shared page |

**For admins:** *Administration settings → Note4ALL*, section *Share by link* (also for a group you delegated the
Note4ALL setting to): on/off (**off** by default), the groups that may share (none by default), password required
(on), default and maximum expiry (14 and 90 days; at most 90), whether notebooks and tags may be shared (yes), the
most active links per user (100), the number of links, and *Delete all links* (with a confirmation). Stricter values
apply at once to existing links: while a password is required, a link without one is not available until its owner
sets one; a lower maximum expiry ends links at their last change plus the new maximum (the owner can extend them
again); the owner's overview says why. Links that ended are deleted 30 days later by a daily background job; a
user's links are deleted with the user. The same values as `occ config:app:set note4all share_*` keys
(`share_enabled`, `share_groups`, `share_default_days`, `share_max_days`, `share_password_required`,
`share_folders`, `share_tags`, `share_max_per_user`).

**Nextcloud's own sharing rules apply as well** (*Administration settings → Sharing*); the stricter rule wins, at
once also for existing links, and the Note4ALL admin section shows the ones in force. With *Allow users to share via
link and emails* off (or sharing off, or the user in a group excluded from sharing) no link can be made and every link shows
"not valid". If Nextcloud enforces a password for links, Note4ALL requires one too (except for the groups Nextcloud
excludes from that rule); if it enforces an expiry, the maximum is the smaller of the two. If your sync folder lies
in a folder someone shared with you **without the right to share it again**, you cannot make links and your existing
links show "not valid"; your overview says why.

Limits:

- Only public links; no sharing with other Nextcloud users or groups, and recipients can only read.
- Notes with end-to-end encryption cannot be shared (the server cannot read them).
- **Removing the app:** disabling it keeps the links (they do not answer while it is disabled and work again when it
  is enabled). Nextcloud runs the same clean-up on disabling and removing and cannot tell them apart, so removing
  the app keeps the links too: **press *Delete all links* before you remove the app for good**; afterwards at most
  the empty table is left.

## How it works

- `app/note4all/appinfo/` — `info.xml` (navigation entry, settings), `routes.php` (`/` entry, `/web/{path}`,
  `/dav/{path}`, `/handover`, `/revoke`, `/settings`)
- `lib/Service/Origins.php` — which address the request came in on and the mode (notes address, shared origin
  opt-in, not set up); `lib/Service/Tokens.php` — one-time hand-over codes and the notes address's tokens (SHA-256
  only, table `note4all_tokens`, `lib/Migration/`)
- `lib/Controller/HandoverController.php` — hand-over to the notes address (code → HttpOnly cookie there) and
  "sign out everywhere"; `lib/Controller/SettingsController.php`, `lib/Settings/`, `templates/` — admin and
  personal settings; `lib/Listener/RevokeListener.php` — password change, user deleted/disabled end the tokens
- `lib/Http/PageResponse.php` — notices and the hand-over page (own strict policy, no referrer, not stored)
- `lib/Controller/PageController.php` — entry (hand-over page, web app or setup notice, by mode), serves the files
  of the web app through PHP (only files of the build's list, with their types and cache headers) and fills in
  `<meta name="nd-config">` (user, WebDAV URL of the sync folder, passthrough URL, shared-origin flag) on the entry
  page; on the Nextcloud address with a notes address set, an old service worker of the app removes itself
- `lib/Http/WebAppFileResponse.php` — every answer of the app with the app's own Content Security Policy (wasm,
  workers, plugin iframes) instead of Nextcloud's, limited to the web app and the sync passthrough (see Security)
- `lib/Controller/DavController.php` — sync passthrough `/apps/note4all/dav/`: a minimal WebDAV for the user's
  folder `Joplin/` only (GET, HEAD, PUT, DELETE, MKCOL, PROPFIND depth 0/1); uploads via a temporary file
- `bridge/bridge.js` — sends the web app's WebDAV requests for the sync folder to the passthrough (the sync target
  stays the usual Nextcloud WebDAV URL), drops Basic auth (the login is the notes address's cookie, or the
  Nextcloud session on the shared origin) and refuses any other WebDAV request; reloads the page when the
  passthrough refuses (login ended, Nextcloud login at the notes address); on the notes address removes service
  workers that are not the app's own; on the shared origin shows the warning
- `webapp-build/` — how the web app is built from the Joplin source (`build.sh`, source patches that preset the
  sync target, switch off the welcome notes and give the sync progress a fixed total, `notdirk.patch`), the pinned build (`webapp.conf`: SHA-256, upstream commit) and the third-party
  licence list; see `webapp-build/README.md`
- `fetch-webapp.sh` — downloads the pinned web app build and refuses it unless SHA-256 and size match (location:
  `WEBAPP_URL`), takes the files of `webapp-files.txt`, sets `__DEV__=false`, and runs `patches/replace-logos.sh`,
  `patches/rename-app.sh`, `patches/patch-sandbox-frame.sh`, `patches/patch-serviceworker.sh`, `patches/add-source-notice.sh` and
  `patches/pack-webapp.sh`
- `patches/add-source-notice.sh` — adds `source.html` (where the source of this version is, modifications,
  licences) and `third-party-licenses.txt` to the web app and links them in Configuration > More info
- `release/` — App Store release: `package.sh`, `sign-app.sh` (`occ integrity:sign-app`), `build-release.sh`,
  `verify-package.py`, `check-package-hardening.py` (the archive holds the hardened app and the
  patched web app: frame document, service worker, logos, policy), `upload-appstore.sh`, `check-tag.sh`, `get-nextcloud.sh` + `occ-preflight.sh`,
  `publish-github.sh` (re-runs continue only with identical assets), `release.conf` (licence wording, upstream source
  archive on the release), the app certificate `note4all.crt`, `dry-run.sh` (throwaway key), `runner-test.sh`
  (Ubuntu 24.04 runner + real `occ integrity:check-app`, throwaway CA) and `install-test.sh`; run by
  `.github/workflows/release.yml`
- `patches/patch-sandbox-frame.sh` — the web app's sandboxed frames (note viewer, editors, attachment viewer) load
  their own document `sandbox-frame.html` with its own policy instead of `srcdoc` (which inherits the page's
  policy), so the main document needs neither inline script nor eval
- `patches/patch-serviceworker.sh` — the web app's service worker puts the app's policy on every answer it gives;
  its cache holds only the web app's build files and is read only offline, and only entries with the build
  file's SHA-256
- `patches/pack-webapp.sh` — stores the web app compressed under names without a type (`index~html.n4a`), so that
  no web server serves its pages directly (past the app and its policy); writes the file list with SHA-256
- `patches/replace-logos.sh` — replaces the Joplin logo files of the web app (favicon, manifest icons,
  apple-touch-icon) with the Note4ALL logo from `images/` and removes the Joplin Cloud logo the bundle draws in
  the sync wizard
- `patches/rename-app.sh` — Note4ALL as the app name in the browser and as an installed app (manifest, page
  titles, home screen name); attribution, licences and translated texts stay
- Online view: `lib/Controller/OnlineController.php` (routes `/online/`, `/online/api/tree`, `/online/api/notes`,
  `/online/note/{id}`, `/online/res/{id}`, `/online/api/prefs`), `online/online.js` (the page's own script),
  `lib/Http/OnlineResponse.php` (its policy, never stored), `lib/Online/` (`SyncItem` reads Joplin's sync files,
  `Index` + `IndexStore` the index in the app data, `Search`, `Marks`, `Renderer` with `SafeParsedown` (vendored
  Parsedown 1.7.4 with a time and memory budget), `HtmlNormalizer` + `Sanitizer`), `lib/BackgroundJob/BuildOnlineIndex.php`,
  `lib/Service/OnlineSettings.php` + `lib/Settings/OnlinePersonal.php` (the folder setting),
  `lib/Listener/OnlineCleanupListener.php` and `lib/Migration/RemoveOnlineData.php` (index removed with the user and
  with the app)
- `deploy-test.sh` — `CONTAINER=<name>` (required): copies the app into a throwaway test container, enables
  it (running its database migrations) and clears the PHP opcache

## Security

Summary and threat model: [SECURITY.md](SECURITY.md). A script injected into the web app (a bug in the app or its
Markdown renderer, a note, a plugin) must not get at the rest of your Nextcloud.

**Notes address (own origin):** the web app runs at a second name of your Nextcloud. Nextcloud's session
cookies are host-only and never reach it; the web app signs in there with its own token (session cookie
`__Host-n4a_session`: HttpOnly, Secure, `SameSite=Strict`, no Domain), which opens only the sync passthrough (your
folder `Joplin/`) — no WebDAV, OCS, Files or other app of Nextcloud accepts it. The token comes from a one-time code
(256 bit, 60 s, posted, used up by the first attempt, issued only at the configured Nextcloud address to a browser
login, bound to the notes address and to that Nextcloud address via the browser's `Origin`); it ends with the
Nextcloud login it came from, with the browser session, after 7 days unused, after 30 days, on "sign out
everywhere", a password change, or when the user is disabled/deleted or the notes address changes. Requests that
carry the login cookie twice (a cookie planted by another page) or a login of another account than the app's are
refused, and every online start goes through the hand-over again. Nextcloud logins on the notes address
are canceled (also single sign-on); with a Nextcloud session there anyway the web app does not start and the passthrough refuses. Service workers that are not the web
app's own are removed from the notes address when it starts.

**Shared origin (admin opt-in):** without a notes address the web app runs under your Nextcloud's own
origin, with your Nextcloud session, and users see a warning (above the app, in its own frame: the app's CSS,
e.g. a plugin's, cannot hide it). A script in it is not contained there (see Known limits).

**Online view (Nextcloud address):** it runs no Joplin code and shows note content in a document with
`script-src 'none'`, in a frame sandboxed without `allow-scripts`, after an allowlist sanitizer on the server; it
reads the sync folder, and editing writes only the opened note's file, never over a newer version (details:
SECURITY.md, "Online view" and "Editing in the online view").

**Share by link (public page):** no JavaScript, `script-src 'none'` and a sandbox without scripts, `noindex`, no
referrer, no caching; the link token has 256 bits and is stored only as a hash (plus an encrypted copy for "Copy
link" by its owner); wrong tokens and passwords count for Nextcloud's brute-force protection; Nextcloud's own sharing
rules (public links allowed, enforced password and expiry, the right to share a folder shared with you again) apply
in addition (details: SECURITY.md, "Share by link").

For the web app, in both cases Note4ALL keeps an injected script from running and limits what it could reach if it ran anyway:

- **Scripts:** like Nextcloud's own pages, the web app's document allows scripts only from the web app's files:
  no inline script, no event handler attributes, no `eval`/`new Function`, no `blob:`/`data:` scripts
  (`'wasm-unsafe-eval'` only for WebAssembly). The upstream app renders notes and runs its editors in sandboxed
  frames that need inline script and eval; Note4ALL loads them as their own document (`sandbox-frame.html`) with
  its own policy: inline script and eval allowed there, but always sandboxed without `allow-same-origin` (opaque
  origin, no Nextcloud session, also when opened by itself) and embeddable only by the app. It takes its content only
  from the window that created it and only with that frame's one-time token. It is loaded under a versioned URL
  (`sandbox-frame.html?v=<hash>`, cached for good), because the service worker does not answer sandboxed frames:
  so notes and the editor also open offline. Styles still allow
  `'unsafe-inline'` (the upstream app sets styles at run time throughout).

- **Network:** the Content Security Policy allows requests only to the web app's own files and to the app's sync
  passthrough. No Nextcloud WebDAV, no OCS API, no other files, no calendars, contacts or admin endpoints.
- **Sync passthrough** (`/apps/note4all/dav/`): serves only your folder `Joplin/` and only what Joplin's sync
  uses (GET, HEAD, PUT, DELETE, MKCOL, PROPFIND with depth 0 or 1); no COPY/MOVE, no PROPPATCH/REPORT/LOCK,
  names below the folder limited to letters, digits, `.`, `_`, `-` (no hidden names except Joplin's folders)
  and checked by Nextcloud's file name rules. Uploads are written to a temporary file and replace the target
  only when complete and within the quota, so an aborted sync never cuts a note. Instead of Nextcloud's CSRF token (which
  the page would have to carry) it requires the header `X-Note4ALL: 1`, which cannot be sent cross-site.
  The page carries no CSRF token.
- **No weaker documents:** every answer of the app carries this policy (also error pages, other methods and the
  service worker script); answers that are not HTML pages are additionally sandboxed. The web app's files are
  stored so that the web server cannot serve them by itself (Apache and nginx alike); scripts, styles, fonts,
  images and media only from the web app's path (images also `data:`, `blob:` and external `https:`), so a script
  cannot read other files or images of your Nextcloud through a canvas. Frames are allowed only for `blob:`,
  `data:`, `about:` and the frame document (no other same-origin URL), workers only from the web app's worker scripts. The web
  app's service worker is patched to put the policy on every answer it gives; what a page writes into its cache
  is never served (the cache is read only offline, and only for build files with the build's SHA-256).
- **No detours:** no form submissions, no `<object>`/`<embed>`, the app cannot be framed; pages opened from the
  app get their own browsing context group (`Cross-Origin-Opener-Policy: same-origin`).
- Note content is rendered by the upstream app in a sandboxed frame without `allow-same-origin` (its own
  opaque origin), so a script in a note does not run in the Nextcloud origin in the first place.

Known limits:

- A script in the web app can still read and change your notes and the sync folder (that is the app's job),
  and it can send note content to other sites through images (`img-src https:`, needed for images in notes).
- **Shared origin (opt-in): not contained.** There a script in the web app can get out of the app's policy through
  other parts of the same origin and act with your full Nextcloud session; browser storage, cookies that are not
  HttpOnly and `BroadcastChannel` are shared with Nextcloud. The measures above make an attack harder there, they
  do not contain it; use a notes address.
- **Notes address as a subdomain** of the same domain (same site): a script that got past the policy could still
  set cookies for the whole domain or send same-site requests to Nextcloud (Nextcloud's CSRF protection applies).
  A name on a different domain avoids this.
- A script can store itself in the web app's own data (its database in the browser), like in any web app;
  "sign out everywhere" ends the login, not that data.
- Sync from the web app works with the sync folder `Joplin/` of your own Nextcloud only; other sync targets are
  blocked by the policy.
- Checked in Chromium only.

## Testing (developers)

Supported: Nextcloud 33–35 (`info.xml`). One throwaway container per version (official image, sqlite, bound
to 127.0.0.1) and a test user with a Joplin sync folder `Joplin/` in their files (`docker cp` + `occ files:scan`):

    docker run -d --name nc-v33 -p 127.0.0.1:8183:80 -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
      -e NEXTCLOUD_ADMIN_PASSWORD=.. -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" nextcloud:33-apache
    # likewise nc-v34 → 8184 (nextcloud:34-apache), nc-v35 → 8185 (nextcloud:35-apache)

For the notes address each container also answers to the test names `notes.n4a.test` and `cloud.n4a.test`
(`occ config:system:set trusted_domains 3 --value=notes.n4a.test`, likewise 4 → `cloud.n4a.test`). curl resolves
them itself (`--resolve`), the browser checks pass `--host-resolver-rules` and treat these http addresses as secure
(`tests/browser-env.js`); `/etc/hosts` stays untouched. http notes addresses and a Nextcloud address on 127.0.0.1
need the app's test switch (`occ config:app:set note4all test_insecure --value=yes`; the checks set it themselves). The browser checks run at the notes address with
`NOTES=http://notes.n4a.test:81$((v+50))` (different site from `127.0.0.1`; same site: `NC=http://cloud.n4a.test:…`),
without `NOTES` on the shared origin (opt-in) — set the matching mode first
(`occ config:app:set note4all notes_origin --value=…` and `main_origin`, or `shared_origin --value=yes`).

Per version (`v` = 33/34/35):

    CONTAINER=nc-v$v ./deploy-test.sh
    NC=http://127.0.0.1:81$((v+50)) ENVFILE=<file with NC_USER/NC_PASS> WEBAPP=app/note4all/webapp \
      CONTAINER=nc-v$v tests/check-http.sh                                             # 178 HTTP checks (shared origin)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) NOTES=http://notes.n4a.test:81$((v+50)) ENVFILE=.. \
      ADMINENV=<file with ADMIN_PASS> tests/check-origin.sh   # 118: modes, hand-over, token scope, revocation, logout, cookie tossing, abuse, settings
    CONTAINER=nc-v$v NC=.. ENVFILE=.. tests/check-delegation.sh   # delegated admins (Administration privileges)
    tests/check-source-patches.sh <joplin clone at v3.7.24>          # web app source patches, no install
    CONTAINER=.. NC=.. [NOTES=..] PW=.. CHROME=.. OLD_APP=<previous release's app with webapp/> NEW_VERSION=X.Y.Z \
      tests/check-update.sh   # update keeps every note: same items on the server, no deletions, conflicts or new items
    CONTAINER=.. NC=.. NOTES=.. PW=.. CHROME=.. PROFILE=<empty dir> NC_USER=.. NC_PASS=.. ADMINENV=.. EXPECT_NOTE=.. \
      node tests/check-notes-origin.js # 31: notes address in the browser (cookies, tossing, login canceled, logout, warning, notice)
    CONTAINER=nc-v$v ENVFILE=.. ADMINENV=.. PW=.. CHROME=.. PROFILE=<empty dir> EXPECT_NOTE=.. \
      tests/run-https.sh               # the two above over https (tests/tls-proxy.js, self-signed; __Host- cookie, no test switch)
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> \
      [SHOTS=<dir>] NC_USER=.. NC_PASS=.. EXPECT_NOTE="Project Alpha" node tests/check-browser.js  # 13, end to end
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<scratch dir> NC_USER=.. NC_PASS=.. \
      node tests/check-isolation.js    # 286: what an injected script can do with the session (with and without service worker)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> \
      node tests/check-sync-write.js   # 5: own new account: first sync creates the folder, a new note arrives as a file
    NC=http://127.0.0.1:81$((v+50)) PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> NC_USER=.. NC_PASS=.. \
      node tests/check-swcache.js      # 5: what a page writes into the service worker cache is never served
    NC=.. PW=.. CHROME=.. PROFILE=<empty dir> NC_USER=.. NC_PASS=.. node tests/check-csp.js  # 29: no inline/eval, frame document's limits, app still works
    NC=.. PW=.. CHROME=.. PROFILE=<empty dir> NC_USER=.. NC_PASS=.. node tests/check-offline.js  # 6: note and editor open offline
    tests/check-static.sh              # 2: nginx serves no file of the app as a page (needs docker)
    CONTAINER=.. NC=.. PW=.. CHROME=.. PROFILE=<empty dir> node tests/check-attachment.js  # 4: note image shown (own account)
    node tests/check-bridge.js         # 74: bridge rules (sync folder only, methods, passthrough), no network
    tests/test-release.sh              # release tooling, offline: hash check, packaging, signatures, source notice, workflows
    tests/check-webapp-build.sh        # after ./fetch-webapp.sh: pinned source build with the source offer
    PHP=<php 8.2+> release/dry-run.sh  # release build as in the workflow, with a throwaway key (see the script);
                                       # runs tests/test-hardening-sabotage.py (12 regressions must be caught)
    release/runner-test.sh             # same on Ubuntu 24.04 in docker + real occ integrity:check-app (throwaway CA)
    WEBAPP_URL=<asset> tests/release-conf-matrix.sh  # all settings of release/release.conf keep the checks green

Online view (reading, and editing since 0.4), per version and once on a throwaway container with PostgreSQL:

    php tests/online/unit.php                    # 847: parser (real Joplin CLI files), sanitizer + XSS corpus, HTML normalizer
                                                 # (with a differential fuzz against \Dom\HTMLDocument on PHP 8.4+), renderer,
                                                 # folder setting, renderer limits (each hostile case in its own process, memory_limit=512M)
    php tests/online/unit-locks.php              # every lock key fits oc_file_locks.key (varchar(64))
    php tests/online/unit-edit.php               # 260: editing: Joplin format (golden files of the Joplin CLI), time rule, input,
                                                 # lock files, E2EE/format of info.json, conflict copy
    php tests/online/unit-writer.php             # 119: NoteWriter with stand-ins: own lock, file lock, read-back, copy never overwrites,
                                                 # no orphan attachment bytes, trash groups (0.5)
    php tests/online/unit-struct.php             # 118: new items, move, tags, attachments, trash, notebook rename (0.5)
    php tests/online/unit-export.php             # 18: the export (test feature): Joplin's Markdown + Front Matter layout
    php tests/online/unit-diff.php               # 15: the formatted changes of the page history (blocks, LCS, folded runs)
    python3 tests/online/check-readonly-code.py  # static: reads only through the file API, no write call
    python3 tests/online/check-testgate.py       # static: every test route below online/api/test/ passes TestGate first, POST keeps CSRF
    python3 tests/online/check-vendor.py         # vendored code listed in NOTICE.md with version and licence
    python3 tests/check-style.py                 # 40: one palette, WCAG AA of 34 colour pairs in light and dark and of every
                                                 # colour written into the CSS, cyan never text or checkbox, own fonts
                                                 # (woff2, OFL.txt, NOTICE.md), no external URL
    python3 tests/check-l10n.py                  # 29: every text in de, de_DE and es; de says du, de_DE Sie, es never usted
    tests/check-ids.sh                           # no internal decision IDs in published files
    [DOCS=<docs>] python3 tests/check-help-anchors.py  # 6: every help link's section exists in guide.{en,de,es}.md
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [SHOTS=<dir>] tests/online/check-style-browser.sh
                                     # 94: style and help in the browser, light and dark: colours, fonts from the app, WCAG AA
                                     # of every visible text (page, note, editor, shared page), the (i) popovers by mouse,
                                     # keyboard (Tab and Escape in dialogs) and on a phone (pairs, turning), guide link; no request to elsewhere
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-online.sh
                                     # 248 HTTP (+ 59 browser with PW/CHROME): own test users, read-only proof (files and
                                     # file cache before/after), steps + background job, shared folder, folder setting,
                                     # traversal, other users, notes address, user deletion, notebook loops, huge and
                                     # deeply nested notes, app disabled; takes the config lock
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-edit.sh
                                     # 205 HTTP (+ 109 + 47 browser with PW/CHROME: edit UI states, formatted editor, phone, home screen
                                     # manifest/icons, Chrome installability): editing (0.4): guards, round trip (SyncItem + Joplin's reader), conflict
                                     # copy (WebDAV, disk, trash, deleted), lock files, Nextcloud file lock, 4 sessions at
                                     # once, E2EE target, read-only share, shared links, admin switch; takes the config lock
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) tests/online/check-filelock.sh
                                     # 6: a real WebDAV upload between check and write gets 423, the save is ok
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) [PW=.. CHROME=..] tests/online/check-history.sh
                                     # 79 HTTP (+ 49 browser): page history (list, read, formatted changes, whole, restore,
                                     # as a note, time zone, refusals, edit off, Versions off), links between notes (Linked from, link:,
                                     # Without links, large notes, a 0.4 index, shared links show no outside title), A6
    PW=.. CHROME=.. node tests/online/check-editor-corpus.js
                                     # 27: the formatted editor's safe mode over 432 Markdown samples (Joplin + CommonMark
                                     # spec): unedited byte for byte, an edit stays in its block, a checkbox = one character,
                                     # neighbours keep their meaning, a picture in a checklist adds no blank line, no empty line saved as <br />, "[ ] ", note links
                                     # ("[[", Ctrl+K, pasted note address), strict CSP (no Nextcloud needed; also in run.sh)
    tests/check-editor-build.sh      # editor bundle: exact versions, lockfile integrity, no install scripts, rebuilt byte
                                     # for byte, licence list (also in run.sh and CI)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) tests/online/check-write.sh
                                     # 245 (+3 with JOPLIN): the write routes of 0.5 over HTTP (protection, new, move, notebook
                                     # rename, tags, attachments, trash, an interrupted notebook trash vs. a Joplin multi-delete, export and its limits)
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [MOCK=1] tests/online/check-write-browser.sh
                                     # 146 (MOCK: 124): stage C in the browser (new, move, rename, tags, attachments, trash, share target)
                                     # and with the formatted editor: toolbar attach, paste, drop, photo-data switch, move and
                                     # trash while editing, a change elsewhere before a move; view settings in every note view
    CONTAINER=nc-v$v NC=http://127.0.0.1:81$((v+50)) PW=.. CHROME=.. [SHOTS=<dir>] tests/online/check-ux-browser.sh
                                     # 54: the usability fixes of 0.5 (also in run.sh with PW/CHROME): links to notes, title →
                                     # text, open in the editor, shortcuts and "?", arrow keys, rename by F2, trash date,
                                     # Delete asks, picture names and menu, fresh lists and counts, phone (message, "⋯", toolbar),
                                     # a new note opens at once while the index is busy
    JOPLIN=<joplin terminal app>/main.js [SABOTAGE=..] tests/online/check-joplin-sync.sh
                                     # 116, slow, opt-in (run.sh: JOPLIN_SYNC=1; PW/CHROME for step 6w): a real Joplin client (Nextcloud target)
                                     # against the edit routes in its own throwaway container: takes the edit, Joplin's own
                                     # conflict note, conflict copy as a normal note, second client, an edit with the
                                     # formatted editor read byte for byte outside it, E2EE refused
    CONTAINER=nc-v$v tests/online/check-lock.sh  # 27: index lock after a fatal error and after SIGKILL (stale take-over),
                                                 # races of 8 claims (normal and after SIGKILL): one winner; heartbeat renewal;
                                                 # heartbeat gone on disk = busy, not a server error
    CONTAINER=nc-v$v tests/online/check-folder-gone.sh  # 4: external storage offline keeps the index, missing folder removes it
    CONTAINER=nc-v$v tests/online/unit-in-container.sh  # unit.php with the container's PHP 8.5 (\Dom\HTMLDocument)
    CONTAINER=nc-v$v tests/online/check-bad-files.sh    # 12: unreadable sync files counted; a large file skipped after two steps
                                                        # died on it; beginning of large notes searchable; text part limit
    CONTAINER=<own container> NC=.. tests/online/check-bigtext.sh  # 5: 20 000 notes of 20 KB (about 400 MB text), not in run.sh:
                                     # every step under 150 MB (measured: 3.2 s, 82 MB), search finds every note (5.7 s)
    THROWAWAY=yes CONTAINER=<own container> NC=.. python3 tests/online/check-online-extra.py
                                     # 21, changes the instance: audit log, two-factor (twofactor_totp), external storage, group folder
    xvfb-run -a env PW=.. JOPLIN=<squashfs-root/joplin> WORK=<empty dir> node tests/online/check-joplin-open.js
                                     # 5: "Open in Joplin" opens the note in Joplin desktop (PROBE_ID=<other id> must fail)

`ONLINE_NOTES=17000 ONLINE_BIG_MB=1100` gives the large collection of the measurements (about 21 300 files, > 1 GB).

Measurements (2026-12-17, Nextcloud 34 + PostgreSQL 16 in a container on one desktop machine, 21 232 files,
17 028 notes, a 220 MB attachment):

| | DB file locking (default) | Redis `memcache.locking` |
|---|---|---|
| first request (step of 50 files, progress shown) | 463 ms | 389 ms |
| first index by the background job | 422 s (2 runs) | 78 s |
| tree / note list / search, index complete | 53-72 ms | 53-63 ms |
| open a note / a 2.9 MB note | 70-82 ms / 186 ms | 59-65 ms / 169 ms |
| one changed file picked up | 294 ms | 306 ms |
| 220 MB attachment: first bytes / complete (local network) | 74 ms / 263 ms | 67 ms / 229 ms |

With the full-text index (0.2.0, same collection, DB file locking): first request 486 ms, background job 460 s
(2 runs), tree 57-64 ms, note list 63-80 ms, search in title, text and tags over 17 000 notes 82-99 ms (of which
15-17 ms reading the text index), open a note 76-89 ms, one changed file picked up 374 ms.

All checks except the browser tests in one command (static checks, bridge unit check, `info.xml` schema,
private-data scan, deploy, HTTP checks, nginx check); the local pre-push hook runs it against `nc-v33`:

    CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS> ADMINENV=<file with ADMIN_PASS> tests/run.sh

From Nextcloud 34 on, the navigation entry sits in the app menu (grid button); the browser test opens it and
closes the welcome dialog first. Counter-checks (done per version): without the CSP replacement 2 CSP checks
fail; without the bridge the config/sync checks fail; with the upstream logo files the logo checks fail; with
the earlier policies (unrestricted, or per-user without passthrough) the isolation check fails (26 checks on the
latter) and 36 HTTP checks fail; with a broken passthrough the browser and write checks fail (sync error).

**CI** (`.github/workflows/ci.yml`) runs the HTTP checks and the online view checks (`unit.php`, `unit-locks.php`,
`unit-edit.php`, `unit-writer.php`, `unit-in-container.sh`, `check-readonly-code.py`, `check-online.sh`, `check-edit.sh`) against Nextcloud 33, 34 and 35 on every push and
pull request, plus a secret scan, an `info.xml` schema check and the web app source patches. The runner's PHP has
Xdebug and PCRE2 10.42 (Ubuntu 24.04) and is slower than a desktop machine (the two 250 KB timing cases accept the brake's plain
text there): `unit.php` renders the robustness cases with Xdebug
off and once more with Xdebug in develop mode. The browser test is not run in CI: it needs a
pinned Chromium plus playwright-core and a prepared Joplin sync folder with notes, and takes minutes per
version; it is run locally before every release.

How a release is made (release commit, checks on exactly that commit, tag): `RELEASING.md`.

## User guide

Step-by-step help for every feature, in simple words: **[User guide (English)](docs/guide.en.md)** ·
[Anleitung (Deutsch)](docs/guide.de.md) · [Guía (español, machine translation)](docs/guide.es.md).

## Roadmap

What is available, what is being worked on and what is planned (without dates or promises):
**[ROADMAP.md](ROADMAP.md)**. Wishes are welcome as [GitHub issues](https://github.com/notDIRK/note4all/issues).

## Support

Please open an [issue](https://github.com/notDIRK/note4all/issues).

## Author

**notDIRK** – [notdirk.de](https://notdirk.de) · GitHub [@notDIRK](https://github.com/notDIRK)

## How I work

This app was written with the help of an AI coding assistant (Claude). Every change is reviewed and tested by
me before it is released. Tests are written before the code.

## Disclaimer

Note4ALL is an independent community project. It is not affiliated with or endorsed by Joplin or Nextcloud.
Joplin is a trademark of JOPLIN SAS. Nextcloud is a trademark of Nextcloud GmbH. Use at your own risk.

## License

[AGPL-3.0-or-later](LICENSE). The shipped web app is built from the source of
[laurent22/joplin](https://github.com/laurent22/joplin) (AGPL-3.0-or-later), commit
`20301fdae662c52eae22ba6b2f008e83a00fd5bf`, with the patches listed in [NOTICE.md](NOTICE.md); how to rebuild it:
[webapp-build/README.md](webapp-build/README.md). Licences of the packages it contains:
[webapp-build/THIRD-PARTY-LICENSES.md](webapp-build/THIRD-PARTY-LICENSES.md). Inside the app, Configuration >
More info > "Note4ALL: source code and licences" leads to the source of the running version.
