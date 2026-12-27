# Note4ALL roadmap

**English** · [Deutsch](ROADMAP.de.md)

What Note4ALL can do today, what we are working on, and where it may go. Only the section *Available* describes
finished features. Everything below *In progress* is a plan: it can change, move or be dropped, and there are no
dates. Each release is published only after its tests have passed, including an update test that makes sure existing
notes stay intact.

**Your wishes count.** Missing something, or is one of the plans important to you? Open an issue on GitHub:
<https://github.com/notDIRK/note4all/issues>. Please write what you want to do, not only which button you would
like — that helps us find the right solution.

## Available

Details of every version are in the [changelog](CHANGELOG.md).

- **0.6.0** — **Network view and mind map:** see the links between your notes as a graph (around a note, in a
  notebook, across all notes) and a notebook as a mind map — made for the Zettelkasten method. **A ribbon like in
  Office** with sharp icons; notes open straight in the editor. **Organise like a file manager:** select several, drag
  and drop, your own order or A–Z, favourites and pins, notebook symbols and colours (compatible with Joplin and the
  Notebook Multitool). **Quick note** (Alt+N), light or dark in the page head, diagnostics, no more frozen lists
  during a big sync, hidden notebooks stay hidden on every device. One entry in the Nextcloud menu; the Joplin web app
  is optional.
- **0.5.0** — **Formatted editor:** edit a note as in a word processor (toolbar, shortcuts, checkboxes, tables,
  pictures); parts you do not touch stay byte for byte, parts the editor cannot show safely stay protected; Markdown
  stays one click away. **Saving automatically**, with a switch, and paused (never overwriting) when a note was
  changed elsewhere. **Page history:** compare and restore earlier versions from Nextcloud. **Links between notes**
  (*Linked from*, `link:` search). **Organise in the browser:** create notes and notebooks, move, rename notebooks,
  tags, attachments (upload, paste, drag and drop, phone camera; photo data kept or removed by a switch), Joplin's
  trash with restore — nothing is ever deleted for good. **Recently edited**, map links below photos, view settings,
  keyboard shortcuts, help (i) next to each function, Android *Share → Note4ALL*. **Shared pages without location
  data** unless you switch it on per link. Spanish texts (machine translation). **Test features** behind a switch.
- **0.4.0** — **Edit in the online view:** change the title and Markdown text of a note in the browser. Nothing is
  ever overwritten: if the note was changed elsewhere in the meantime, your text is saved as a copy. Admins can switch
  editing off. **Home screen:** add the online view to your phone's home screen and open it like an app (nothing is
  stored on the phone, it needs a connection).
- **0.3.0** — **Share by link:** share a note, a notebook or a tag as a public, read-only page, with expiry,
  password (required by default; the admin can make it optional), view counter and revoke. Off until the admin switches it on.
- **0.2.0** — **Online view** *Note4ALL Online*: read your notes in the browser straight from the server, without a
  copy in the browser. Notebooks, sub-notebooks, to-dos, tags, attachments, search and a tag filter across all
  notebooks; marks of the Notebook Multitool plugin; phone layout.
- **0.1.4** — Fix: the web app no longer hangs at "Loading" after an app update.
- **0.1.3** — No welcome notes added to your notes; clearer sync progress; admins can let a group manage the
  Note4ALL settings.
- **0.1.2** — German translation, screenshots and store texts in English and German.
- **0.1.1** — First release in the Nextcloud App Store.
- **0.1.0** — First version (tagged, never published: its release build stopped). The Joplin web app served from your
  Nextcloud, sync pre-configured, its own login on a separate notes address.

## In progress

Aimed at a coming release (not a promise). What is not safely finished moves to a later release.

- **Bring things in:** import from other note apps, so that you can move to Joplin and Note4ALL without retyping.
- **Document scanner with text recognition (OCR):** scan paper with the phone camera; the text becomes searchable.
- **E-invoices readable:** e-invoices (XRechnung, ZUGFeRD) shown in readable form instead of raw data.
- **Audio notes:** record a voice note, with a transcription.
- **Small follow-ups:** check the editor's keyboard shortcuts on Windows keyboards with AltGr (so that characters such
  as @ { € are never taken as a shortcut), and smaller fixes from your feedback.

## Test

Test features are unfinished and come without any promise: they may change or go away. Your admin must allow them,
and you switch them on in your personal settings (see the [user guide](docs/guide.en.md#test-features)).

- **Export:** downloads a note as a ZIP file in Markdown (with front matter and its attachments), from the menu *More*.
  Nothing changes in your notes; encrypted notes are left out. **Not yet in the page:** exporting a whole notebook, a
  selection or all notes, and a layout for Nextcloud Notes.

## Planned

In this order, without dates and without a promise:

- **0.7 — Tasks and reminders:** due dates you get reminded of, and a view of your open to-dos.
- **0.8 — Offline:** keep working in the online view without a connection, with the same care for your data as
  today.

## Ideas

Things we find interesting but have not planned yet:

- **Collaboration:** working together on notes with other people.
- **Checking signatures:** show whether a signed PDF is intact.
- **Trusted timestamps:** prove that a note existed at a certain time.
