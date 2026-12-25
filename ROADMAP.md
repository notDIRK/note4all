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

Aimed at the next release, **0.5.0** (not a promise). What is not safely finished moves to a later release.

- **Edit what you see:** a word-processor-like editor instead of Markdown code — headings, bold, lists,
  checkboxes, tables and pictures look as they will appear. Markdown stays available, and notes the editor cannot
  handle safely open in Markdown, so nothing is changed by accident.
- **Autosave**, with a switch: on, your changes are saved while you type; off, you save by hand as today.
- **Shared pages without location data:** pictures and notes shown through a link no longer reveal where they were
  made, unless you choose to share it.
- **Version history:** look at earlier versions of a note (from Nextcloud's file versions), compare them, and restore
  one as a new version.
- **Backlinks:** see which notes link to the open note.
- **Organise in the browser:** create notes and notebooks, move them, add and remove tags, upload attachments
  (also straight from the phone camera), and delete — always into Joplin's trash, never for good.
- **Help in the app** in English, German and Spanish, with a link to the [user guide](docs/guide.en.md).
- **Test features** behind a switch: new things to try early. The admin decides whether they are offered, and each
  user decides whether to turn them on. Test features come without any promise.

## Test

No test features yet. When there are some, they are listed here, with what they do and what they do not do yet.

## Planned

In this order, without dates and without a promise:

- **0.6 — Bring things in:** import from other note apps; a document scanner with text recognition (OCR) so that
  scanned paper becomes searchable; e-invoices (XRechnung, ZUGFeRD) shown in readable form; audio notes with
  transcription.
- **Then — Tasks and reminders:** due dates you get reminded of, and a view of your open to-dos.
- **Then — Offline:** keep working in the online view without a connection, with the same care for your data as
  today.

## Ideas

Things we find interesting but have not planned yet:

- **Collaboration:** working together on notes with other people.
- **Checking signatures:** show whether a signed PDF is intact.
- **Trusted timestamps:** prove that a note existed at a certain time.
