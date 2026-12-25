# Note4ALL user guide

**English** · [Deutsch](guide.de.md) · [Español](guide.es.md)

This guide explains every feature of Note4ALL 0.4.0 step by step. Each section has a fixed link (for example
`guide.en.md#edit`), so help buttons can point straight to it. Admins find the technical details in the
[README](../README.md); what comes next is in the [roadmap](../ROADMAP.md).

The pictures show made-up sample notes.

## Contents

- [What Note4ALL is](#about)
- [Opening Note4ALL](#start)
- [The Joplin web app](#web-app)
- [Using the same notes in the Joplin apps](#joplin-apps)
- [The online view](#online-view)
- [Searching](#search)
- [Filtering by tags](#tag-filter)
- [Hiding things and arranging the columns](#hide)
- [Open in Joplin, copy link, print](#open-in-joplin)
- [Pictures, attachments and large notes](#attachments)
- [Editing a note](#edit)
- [What the messages mean when you save](#edit-messages)
- [Sharing by link](#share)
- [Managing your links](#share-manage)
- [What the recipient sees](#share-recipient)
- [On the phone](#phone)
- [On the home screen](#home-screen)
- [What stays where (privacy)](#privacy)
- [For admins](#admin)
- [Problems and help](#help)

<a id="about"></a>
## What Note4ALL is

Note4ALL brings your [Joplin](https://joplinapp.org) notes into your Nextcloud. Joplin is a note app for the
computer and the phone; it keeps your notes as files in a folder of your Nextcloud (usually `Joplin/`). Note4ALL shows
the same notes in the browser, in two ways:

- **Note4ALL** — the Joplin web app: the full Joplin editor in the browser.
- **Note4ALL Online** — the online view: read, search, edit and share your notes straight from the server, without a
  copy in the browser.

Your notes stay on your own server. Nothing is sent to anyone else, unless you share a link yourself.

<a id="start"></a>
## Opening Note4ALL

1. Log in to your Nextcloud.
2. Open the app menu at the top. You see two entries:
   - **Note4ALL** for the Joplin web app,
   - **Note4ALL Online** for the online view.
3. Click the one you want.

Users need no setup of their own: your notes are found in the folder `Joplin/` of your files. If your Joplin folder
lies somewhere else, set it under *Personal settings → Note4ALL* (for the online view). The web app (**Note4ALL**)
starts once your admin has set it up (see [For admins](#admin)).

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
Joplin shows up in Note4ALL, and the other way round.

<a id="online-view"></a>
## The online view

<img src="../screenshots/30-online-view-en.png" alt="The online view: notebooks on the left, the notes of a notebook in the middle, the note on the right" width="720">

**Note4ALL Online** shows your notes in three columns, like a file explorer:

1. **Notebooks** (left): *All notes*, your notebooks with their sub-notebooks, and your tags. Click the small arrow
   to open or close a notebook.
2. **Content** (middle): the sub-notebooks and notes of the chosen notebook. The path at the top (for example
   *Work › Projects › Project Aurora*) takes you back up.
3. **Note** (right): the chosen note.

What the marks mean:

- a checkbox: a to-do; ticked and struck through when done; a red date when it is due,
- coloured chips like `#garden`: tags,
- 📎: the note has attachments,
- colours, emoji and ★ next to notebooks: set in Joplin with the Notebook Multitool plugin,
- a people icon: shared by link (see [Sharing by link](#share)).

The online view reads your notes on the server and only shows them. Looking around never changes a note. The first
time, the server reads all your notes once; with a large collection you see a progress note for a few minutes.

<a id="search"></a>
## Searching

<img src="../screenshots/32-online-search-en.png" alt="Search for Lisbon: two notes found across all notebooks" width="720">

1. Click the search box at the top (*Search title, text and tags*).
2. Type a word. The list shows all notes across all notebooks whose title, text or tags contain it.
3. Click a note to open it.

Tip: type `#` and a tag name (for example `#travel`) to look only at notes with that tag.

<a id="tag-filter"></a>
## Filtering by tags

<img src="../screenshots/31-online-tags-en.png" alt="Filter by the tag vegetarian; in front, the menu of a note (right-click)" width="720">

1. Click a tag in the left column. The middle column shows all notes with this tag, from all notebooks.
2. Click more tags to combine them. Choose whether a note needs **all of them** or **any of them**.
3. Click a tag chip above the list to switch it to *not #tag*: then the notes with that tag are left out.
4. **Clear filter** shows everything again.

Right-click a tag (on a phone: press and hold it, see [On the phone](#phone)) for more: *Filter by this tag*, *Exclude notes with this tag*, *Only
this tag*, *Hide tag*.

<a id="hide"></a>
## Hiding things and arranging the columns

You can make the online view tidier. This changes **only this view** — your notes in Joplin stay as they are.

- **Hide a notebook, note or tag:** right-click it and choose *Hide* (*Hide note*, *Hide tag*). A line such as
  *2 notebooks hidden · show / manage* brings them back.
- **Column width:** drag the line between two columns (or use the arrow keys on it).
- **Fold a column away:** the « button at the top of a column.

These choices are kept in your Nextcloud account, so you find them again on every device.

<a id="open-in-joplin"></a>
## Open in Joplin, copy link, print

Above each note:

- **Open in Joplin** opens the note in the Joplin app on this device (if Joplin is installed and the note has been
  synced there). The browser may ask once whether it may open Joplin.
- **Copy link** copies a link to this note in the online view. It works only for you (after logging in), not for
  others — to show a note to someone else, see [Sharing by link](#share).
- **Print / save as PDF** (right-click the note in the list) prints the note or saves it as a PDF.

<a id="attachments"></a>
## Pictures, attachments and large notes

<img src="../screenshots/34-online-note-image-en.png" alt="A note with a picture of a garden bed plan" width="720">

- **Pictures** are shown inside the note. Other files (PDF, documents) appear as links to download.
- **Pictures from other websites** are not loaded (for your privacy); they become links.
- **Not drawn:** maths formulas, diagrams (Mermaid) and plugin content are shown as plain text.
- **Large notes** are shown as plain text at first. Up to 4 MB there is a button *Show formatted*.
- **Encrypted notes** (Joplin's end-to-end encryption) cannot be shown here; you see a notice. Only your Joplin apps
  have the key.

<a id="edit"></a>
## Editing a note

<img src="../screenshots/39-edit-en.png" alt="Editing the note Shopping list: Save, Cancel, Unsaved changes, the text field, the box What happens when you edit" width="720">

1. Open the note.
2. Click **Edit note**.
3. Change the **title** or the **text**. The text is Markdown, as in Joplin: `- ` starts a list item, `**bold**`
   makes bold text. Pictures appear as `![…](:/…)` — leave those lines as they are.
4. Click **Save**. Or **Cancel** to throw your changes away.

While you edit, *Unsaved changes* reminds you that nothing is saved yet. If you try to leave (another note, *Back*,
closing the tab), the page asks first.

Good to know:

- Saving changes **only this one note**. Your Joplin apps get the change at their next sync.
- Your text is only in the page while you type. If you close the window or the connection breaks before saving, the
  text is lost.
- The box **What happens when you edit** explains what is protected and what is not. In short: a note that was
  changed elsewhere is never overwritten (see the next section). A tiny gap of milliseconds remains; for that case
  Nextcloud keeps the older version in its file versions (if the *Versions* app is on).

**A note cannot be edited here?** Encrypted notes show **Edit note** greyed out at once. For other notes that cannot
be edited here, the button greys out when you click it, and a short line next to it says why: an HTML note, locked or
in the trash in Joplin, larger than 1 MB, a folder shared with you for reading only, or a sync folder with Joplin's
end-to-end encryption. Edit such notes in Joplin. If your admin has switched editing off, there is no **Edit note**
button at all.

<a id="edit-messages"></a>
## What the messages mean when you save

<img src="../screenshots/41-edit-conflict-en.png" alt="The note was changed elsewhere in the meantime: your version was saved as a copy" width="720">

- **Saved – shows up in Joplin after the next sync.** All done. The server has written the note and checked it.
- **The note was changed elsewhere in the meantime.** Someone (or one of your Joplin apps) changed the note while
  you were editing. Nothing was overwritten: your text was saved as a **new note** with *(copy from the online view)*
  in its title, in the same notebook (without tags), marked *new* in the list. You now see the other version. Compare the two, copy
  what you need into one of them, then delete the copy in Joplin.
- **Joplin is syncing right now – please try again in a moment.** Nothing was saved; your text is still in the field.
  Wait a moment and click **Save again**.
- **Saving not confirmed** or **Not saved.** Your text is still in the field. Check the note in Joplin. Copy your text
  somewhere safe if you are unsure.

<a id="share"></a>
## Sharing by link

<img src="../screenshots/35-share-dialog-en.png" alt="The share dialog for the notebook Recipes" width="720">

You can show a note, a whole notebook or all notes with a tag to someone without a Nextcloud account. They get a
link to a page that they can **only read**.

1. In the online view, right-click the note, notebook or tag (on a phone: press and hold it, see
   [On the phone](#phone)).
2. Choose **Share …**. The dialog says how many notes will be visible.
3. Choose:
   - **include sub-notebooks** (for a notebook),
   - **Expires after** … days — every link ends,
   - a **password** (**Generate** makes a good one; your admin may require one),
   - whether your display name is shown.
4. Click **Create link**, then **Copy**, and send the link.
5. Send the password **in another way** than the link (for example the link by e-mail, the password by phone).

**Never shared:** tags and Multitool marks, notes and notebooks you have hidden, encrypted notes, conflicts and the
trash. **Careful with tags:** a link to a tag also shows every note you give that tag **later**.

**Careful with photos and files:** the recipient can open and download the attachments of the shared notes. Photos
are passed on as they are, including any location data the camera stored in them (removing it is planned, see the
[roadmap](../ROADMAP.md)). If that matters, remove the location from the photo before you attach it.

If the menu says *Share – not allowed by the admin* (or that the item is encrypted or hidden), this item cannot be
shared. An item that is already shared shows **Manage share …** instead.

<a id="share-manage"></a>
## Managing your links

<img src="../screenshots/36-share-link-en.png" alt="Right after creating a link: Copy, view counter, Link active, New link, Revoke for good" width="720">

Right after you create a link, the dialog shows it with **Copy**, the view counter, **Link active**, **New link** and
**Revoke for good**. Later you find all links in one place:

Click **Shared** at the top of the left column. You see all your links with their status, expiry and number of
views. For each link:

- **Edit** — change the expiry, the password or whether your name is shown,
- **Copy** — copy the link again,
- **Deactivate** / **Activate** — pause the link (it shows "not valid") and turn it back on,
- **New link** — the old link stops working at once; send the new one,
- **Revoke** — delete the share for good (the page asks once more).

The view counter does not store IP addresses. Expired links are deleted 30 days after they end.

<a id="share-recipient"></a>
## What the recipient sees

<img src="../screenshots/38-shared-page-en.png" alt="The shared page: the list of shared recipes and the note Pumpkin soup" width="720">

1. The recipient opens the link in any browser — no account, no app.
2. If there is a password, they type it once; it is remembered in that browser for up to 12 hours.
3. They see the list of shared notes and can click through them. Pictures of the shared notes are shown.

The page cannot be changed by the recipient, is not found by search engines and runs no scripts. Links to notes that
are not shared show "(note not shared)". After 10 wrong passwords the link is locked for 15 minutes.

<a id="phone"></a>
## On the phone

<img src="../screenshots/33-online-mobile-en.png" alt="On the phone: notebooks, then the list, then the note" width="720">

On a small screen the online view shows one column at a time: notebooks → notes → the note. **Back** at the top takes
you one step back.

The menu of an item (share, hide, filter) opens with a right-click on the computer. On a phone, press and hold the
item: this works in Chrome on Android; Safari on the iPhone may not open the menu (not tested yet).

Editing works on the phone as well; **Save** and **Cancel** stay at the top, above the keyboard.

<a id="home-screen"></a>
## On the home screen

<img src="../screenshots/43-home-screen-en.png" alt="Tip: add to home screen, with the steps for Android and iPhone" width="720">

You can put the online view on your phone's home screen and open it like an app. On the phone, a tip appears until
you press *Don't show again*. Tap **How to** to see the steps:

- **Android (Chrome):** menu ⋮ → *Add to home screen* or *Install app*.
- **iPhone (Safari):** Share □↑ → *Add to Home Screen*.

Nothing of your notes is stored on the phone, so the icon needs an
internet connection. You may have to log in to Nextcloud once in the new window. (Tested in Chrome; not yet on a
real iPhone.)

<a id="privacy"></a>
## What stays where (privacy)

- **Online view:** nothing of your notes is kept in the browser (no database, no cache). Good for shared computers.
  Your view settings (column widths, hidden items) are kept in your Nextcloud account.
- **Joplin web app:** keeps an **unencrypted copy** of your notes in each browser where you open it, also if you use
  Joplin's encryption. Logging out of Nextcloud does **not** delete this copy. On a computer that others use, use a
  private window or delete the site data in the browser settings afterwards. On your own devices the copy is protected
  by the device lock and disk encryption.
- **Shared links:** anyone who has the link (and the password, if there is one) can read what you shared and
  download its attachments (photos with any location data in them), until it expires or you revoke it.
- **Your notes stay on your server.** The online view draws them on your Nextcloud server; nothing is sent elsewhere.

<a id="admin"></a>
## For admins

Under *Administration settings → Note4ALL*:

- **Notes address** — a second name of your Nextcloud for the Joplin web app (needed before the web app starts,
  unless you choose to run it on the Nextcloud address). See the [README](../README.md#notes-address-admin).
- **Allow editing notes in the online view** — on by default; switch it off and nobody can edit in the online view.
- **Share by link** — off by default. Choose the groups who may share, whether a password is required (on by
  default), the default and the longest expiry in days, whether notebooks and tags may be shared, and the most active
  links per user. *Delete all links* (with a ticked confirmation) removes every link. Nextcloud's own sharing rules apply as well; the stricter one wins.

Before removing the app for good, press *Delete all links*. Details: [README](../README.md) and
[SECURITY.md](../SECURITY.md).

<a id="help"></a>
## Problems and help

- **"There is no folder Joplin in your files"** — your Joplin folder has another name or place. Set it under
  *Personal settings → Note4ALL*.
- **A new note from Joplin is missing** — wait until Joplin has synced, then reload the page.
- **The web app hangs at "Loading"** — close the tab and open Note4ALL again from the Nextcloud menu.
- **The web app says to ask your admin** — the notes address is not set up yet; your admin has to do that once.
- **Something else** — ask your Nextcloud admin, or open an issue: <https://github.com/notDIRK/note4all/issues>.
  Please never post passwords or the content of private notes there.
