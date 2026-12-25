# Security of Note4ALL

## Reporting a vulnerability

Please report security problems privately through GitHub's *Report a vulnerability* (Security tab of
[notDIRK/note4all](https://github.com/notDIRK/note4all/security)), not in a public issue. You get an answer
within a week. Problems of the Joplin web app itself belong to [Joplin](https://github.com/laurent22/joplin/security),
problems of Nextcloud to [Nextcloud's HackerOne programme](https://hackerone.com/nextcloud).

## What Note4ALL protects, and how

Note4ALL serves the Joplin web app, a large single-page app that renders user content (Markdown, HTML in notes,
plugins). The design assumes that **a script may one day run inside the web app** (a bug in the app or its renderer,
a malicious note or plugin) and limits what such a script can reach.

### Recommended: a notes address (own origin)

The admin gives the web app a second name of the same Nextcloud, e.g. `notes.example.com` next to
`cloud.example.com` (Administration settings → Note4ALL; README "Notes address"). Then:

- The web app runs at the notes address only. It never sees the Nextcloud session: Nextcloud's cookies are
  host-only and are not sent there, and the web app signs in with **its own token**, which opens nothing but the
  app's sync passthrough (the user's folder `Joplin/`). It is no Nextcloud login and no app password: Nextcloud's
  WebDAV, OCS API, Files and every other app refuse it.
- **Hand-over:** users still open Note4ALL from the Nextcloud menu, at the Nextcloud address the admin set up (other
  names of the server, e.g. `localhost`, hand nobody over). That address issues a one-time code (256 bit, valid
  60 s) to a browser session of Nextcloud (not to app passwords: they never end) and posts it to the notes address (never in a URL, so not in history, logs
  or a referrer). The notes address uses the code up on the first attempt (also a failed one), checks that it was
  issued for exactly this notes address and that the browser's `Origin` is exactly the Nextcloud address, and sets
  the token as a session cookie `__Host-n4a_session` of the notes address: `Secure`, `Path=/`, no `Domain`,
  `HttpOnly`, `SameSite=Strict`. Other sites cannot make a browser redeem a code (they would log the user's notes
  app in to their own account).
- **Planted logins:** the notes address must be https (http only in test setups). The `__Host-` name cannot be set
  by another host of the site (no `Domain`) or for another path, and the server refuses requests that carry the
  login cookie twice, or a cookie whose name it would read as that name (`__Host-n4a.session`). A script running
  *in* the web app can still replace the HttpOnly cookie: it pushes it out of the browser's cookie jar with many
  cookies of its own and then sets the token of another account (e.g. its author's). Against that: the app names
  the account it was started for in every sync request, and the passthrough refuses a login of another account
  (the app then goes through the hand-over again); every online start of the app goes through the hand-over from
  Nextcloud, which sets the login cookie again (a mark of the hand-over, per tab and used once; offline the app
  opens from its cache without it; with Nextcloud down, 502/503/504, too); and logins come only from browser
  sessions, so a planted one ends with its author's Nextcloud session. **Left:** while such a script runs, it can
  itself send the notes it can read to the other account through the passthrough (as it could send them to other
  sites through images, see below). And the mark is no protection against the script itself: it can set the mark
  and reload the app, which then starts with the planted login and names that account, so the passthrough accepts
  it. **That tab then stays with the other account until it is closed** (also after reloads, if the script set the
  mark again), and syncs notes written later there too. A browser restart with session restore can bring that tab
  back the same way (the browser restores the tab's session storage and session cookies; the script may have set the
  mark again before). A new tab, or a browser start without session restore, goes through the hand-over again.
- **Token lifetime:** the token ends with the Nextcloud login it was opened from (logout, the session revoked under
  Devices & sessions, the session expired), with the browser session (session cookie; after a browser restart
  users open Note4ALL from Nextcloud again; offline, the app opens from its cache and syncs once it is opened from
  Nextcloud), after 7 days without use and after 30 days in any case, with "Sign out of Note4ALL in all browsers"
  (Personal settings → Security), with a password change, when the user is disabled or deleted, and when the admin
  changes the notes address. Only SHA-256 hashes of codes and tokens are stored. It also ends when Nextcloud renews
  the session's login (a remember-me login after the PHP session expired, or entering the password of a protected
  share in the same browser): the app then shows "Open Note4ALL from your Nextcloud" although Nextcloud is still
  logged in; opening it again hands over anew. A browser that restores session cookies ("continue where you left
  off") keeps the notes login until the Nextcloud login ends.
- **Abuse by other sites:** a site can open the Nextcloud entry in the user's browser, which then hands over by
  itself. Codes are limited (30 per user in 10 minutes), and a new login never pushes out one in use (only logins
  unused for a day make room; otherwise the new one is refused). Opening the app again from the same Nextcloud login
  replaces that login's notes login, and notes logins of ended Nextcloud logins do not count, so 20 means 20 browsers
  in use. Failed codes are not throttled per address: they cannot be guessed, and throttling would let other sites
  slow the user down. A site can use up the 30 codes (by opening the entry again and again in a window the user
  opened from it); the user then gets "opened too often" for up to 10 minutes, also on every start or reload of the
  app in that time (each goes through the hand-over). Nothing else. (Counting only redeemed codes would not help:
  the hand-over page in the user's browser redeems them by itself.)
- **No Nextcloud login on the notes address:** the app cancels Nextcloud logins there before they happen (login page,
  password on WebDAV and the API, single sign-on apps such as user_saml that log in through Nextcloud's Apache
  backend path) or right after (app passwords and other token logins, remember-me cookie); WebDAV answers 401. This
  relies on Nextcloud's login events; a login app that bypasses them is not covered, hence the recommended web
  server setup below. If a Nextcloud session reaches the notes address anyway
  (e.g. a `cookie_domain` that covers it), the web app does not start and shows a notice, and the passthrough
  refuses; no token is issued to such a browser. Service workers of other Nextcloud apps found on the notes address
  are removed when the web app starts.
- Inside the web app all measures of the shared origin apply as well (strict Content Security Policy without inline
  script or eval, sandboxed note frames, network only to the web app and the passthrough, every answer with the
  app's policy, service worker cache only for build files).

What a script in the web app can still do there: read and change the user's notes and sync folder (the app's
job), and send note content to other sites through images (`img-src https:`, needed for images in notes).

**Same site or different site.** A subdomain (`notes.example.com` next to `cloud.example.com`) is the *same site*:
Nextcloud's cookies still stay away from it (host-only), and the app's policy forbids requests to Nextcloud, but a
script that got past the policy could set cookies for the whole domain (`Domain=example.com`, which Nextcloud would
then receive; Nextcloud's session cookie has no `__Host-` prefix) or send same-site requests (blocked by
Nextcloud's CSRF protection, but SameSite gives no protection between the two). In the other direction, another
host of the site cannot plant the app's login (see above), but can make the app refuse to start with a cookie of
the same name. A name on a **different registrable
domain** avoids this, e.g. on Hetzner Storage Share the instance's own `nx….your-storageshare.de` name next to your
own domain (`your-storageshare.de` is not on the Public Suffix List, so all Storage Share instances share that site
among each other; that only matters if other instances' notes addresses are on it, which the app's policy also
keeps out of reach).

### Opt-in: shared origin (no notes address)

Without a notes address the web app **does not start**; the admin sees how to set one up. The admin can instead
allow the web app on the Nextcloud address itself (Administration settings → Note4ALL, "run the notes app on the
Nextcloud address itself"). Then every user sees a warning in the app (in its own frame above the app, which the
app's CSS, e.g. a plugin's, cannot hide; it cannot be closed), and:

- **Not contained:** the web app shares the origin with all of Nextcloud. A script that runs in the web app can
  get out of the app's policy through other parts of the same origin and then act with the user's **full Nextcloud
  session** (files, calendars, contacts, settings of that user). Browser storage,
  non-HttpOnly cookies and `BroadcastChannel` are shared with Nextcloud. The measures above make an attack harder;
  they do not contain a script in the web app.
- Use it only where all users and all notes and plugins are trusted, or as a short transition.

### Online view (Nextcloud address)

The online view (`/index.php/apps/note4all/online/`, "Note4ALL Online" in the menu) renders notes **on the server**
and shows them on the **Nextcloud address with the Nextcloud session**. No Joplin code runs there; the page is the
app's own small script. Note content is untrusted (any HTML), so three independent layers keep it from acting with
the session, each tested on its own (`tests/online/`):

1. **Sanitizer** (`lib/Online/Sanitizer.php`): the note is parsed (PHP 8.4+: HTML5 parser, older: libxml) and written
   out again by the app, never by the parser: only allowlisted elements and attributes, every value escaped. No
   script, style, SVG/MathML, frames, forms, media, `meta`/`link`/`base`; no event handler, `style`, `class`, `id`;
   links only http(s)/mailto (new tab, `rel="noopener noreferrer nofollow"`), `#anchors`, the online view's own
   note links and the attachment endpoint; images only from the attachment endpoint or inline raster `data:` URLs
   (no SVG). Images from other sites are not loaded (they become links). Tested with an XSS corpus of 136 inputs as
   HTML and as Markdown (`tests/online/xss-corpus.txt`): output invariants, and the browser's parse of the output
   equals the output (no mutation on re-parsing).
2. **CSP of the note document:** `default-src 'none'; script-src 'none'`, images only from the attachment endpoint
   and `data:`, style only by hash, `form-action 'none'`, `base-uri 'none'`, plus `sandbox` without `allow-scripts`.
3. **iframe sandbox** without `allow-scripts` on the page (`allow-modals` only so that the page can print the note;
   without scripts nothing in the note can open a dialog). The browser test injects a script, an event handler, an
   external image and CSS into the shown note document: nothing runs, nothing loads.

The page itself: CSP `default-src 'none'`, its own script file only, style by hash, images only `data:` (notebook
icons) and the app's own web app icons (`online/icon/`, PNG files of the app), `manifest-src` only the app's manifest,
`connect-src` only the online API. Every value from the notes (titles, tag and notebook names, icons) goes
into the page through DOM APIs as text or attribute, never as HTML (browser test with markup in a tag name).
Notebook icons: an emoji, or a picture only as a small PNG/JPEG/GIF/WebP whose bytes the server decodes, checks
(image type, at most 1024 px) and writes as a new data URL (the image itself is not re-encoded; no SVG); FontAwesome
names are not loaded (no font is fetched).

Attachments are served inline only for raster images; everything else (SVG, HTML, PDF, ...) as
`application/octet-stream` with `Content-Disposition: attachment`, `nosniff`, a `sandbox` CSP and
`Cross-Origin-Resource-Policy: same-origin`. Every answer is `Cache-Control: no-store`.

Requests: GET only (other methods 404/405), except one POST (`api/prefs`) that stores the page's own settings
(column widths, collapsed columns, hidden notebooks/notes/tags) as Nextcloud user settings: it needs Nextcloud's
CSRF token and the header below, accepts only those keys and values (ids, numbers in a range, booleans) and touches no
file and no Joplin data (static check). The JSON endpoints want the header `X-Note4ALL: 1` (a cross-site page
cannot send it without a CORS preflight) and refuse `Sec-Fetch-Site: cross-site`/`same-site`; documents and
attachments refuse cross-site requests. Login: the routes check the Nextcloud login themselves (so the notes
address never shows a Nextcloud login: there every online path answers 404). Nextcloud's two-factor middleware
applies: a login that has not passed its second factor gets nothing (tested with `twofactor_totp`). Each user reads
only their own sync folder (or a folder shared with them); ids are checked (32 hex characters), paths come only
from the index, never from the request; the folder setting refuses `..`, empty segments and absolute paths.

Reading goes through Nextcloud's file API only (user folder, nodes, `fopen('r')`): file locks, storage wrappers
(server-side encryption, access control) and the audit log's read event apply. The code has no write call on users'
files (static check `tests/online/check-readonly-code.py`); the HTTP check compares the sync folders and
Nextcloud's file cache before and after the whole run. The index (titles, notebook structure, times, tags) and the
note texts for the full-text search (lower case, up to 20 000 characters per note; not of end-to-end encrypted notes)
are stored in the app's data folder, **not** in the user's files: server-side encryption of user files does not cover
them. Both are removed when the user is deleted or changes the sync folder, when the sync folder is gone (moved,
deleted, not readable), and for all users when the app is disabled or removed (uninstall step). The index is renewed
when the sync folder's etag changes: on a storage that does not pass changes up to the folder's etag (e.g. an external
storage changed outside Nextcloud without update detection), the online view keeps showing the old state.

Resource limits against hostile notes (memory and time per request, `tests/online/unit.php` measures each case in a
process with `memory_limit=512M`, also with the PHP 8.5 of the test containers): a note is read up to 8 MB (larger
ones: the beginning, properties from the file's end); Markdown over 256 KB and HTML over 2 MB are shown as escaped
plain text instead of being formatted (up to 4 MB the user can ask for the formatted view of one note: a GET
parameter of that request only, nothing stored, same brake, normalizer, limits, sanitizer and CSP; at most one such
render per user at a time, a lock released at the end of the request, others get plain text); runs of more than 20 block markers at the start of a line (`>>>>`, `- - -`)
are cut to 20. Parsedown is quadratic in more constructs than limits on the input can catch (emphasis runs like
`___…x___…`: 120 KB took 7 s and 420 MB), so it runs with a budget of 2 s and 100 MB, checked before every line,
inline construct and element; over it the note is shown as plain text. The HTML parser never sees the note's HTML:
for every parse (HTML notes, raw HTML in Markdown, Parsedown's output) `HtmlNormalizer` reads the input once with its
own linear tokenizer and writes canonical HTML: only the elements and attributes the Sanitizer allows (values
escaped and quoted), comments, doctype and processing instructions dropped, raw text elements (`script`, `style`,
`textarea`, `title`, `xmp`, `iframe`, `noembed`, `noframes`, `noscript`; `plaintext` to the end) dropped with their
content, every element closed explicitly and strictly nested (formatting elements are closed with their block, not
rebuilt), end tags without an open element dropped, the end tags the parser would imply written first, tables
written complete with content outside cells dropped (no foster parenting), at most 100 levels (deeper start tags are
not written) and 120 000 elements (more: plain text). So the parser has nothing to repair: a differential fuzz test
(`tests/online/unit.php`, 4000 random inputs with the constructs below) checks that `\Dom\HTMLDocument` builds exactly
the elements written and that after the Sanitizer no event attribute or `javascript:` URL is left. The earlier
approach, a scan that predicted the parser's work, was bypassed by tokenizing differently (an end tag inside a
comment, quotes, stray `</p>`): 128 KB of `<b x=i><!--</b>-->` needed 1.7 GB. Worst of 121 hostile cases now:
about 2 s and 104 MB (PHP 8.5; the slowest are Parsedown's, the normalizer's worst 0.3 s).
Parsedown and the Sanitizer recurse once per nesting level. On a server with Xdebug in develop mode
(`xdebug.max_nesting_level`, 256 in Ubuntu's package) a deeply nested note would end the whole request with a fatal
error; near Xdebug's limit the note is shown as plain text with the notice instead (`lib/Online/StackGuard.php`,
checked in `tests/online/unit.php` where Xdebug is installed). Without Xdebug nothing changes.

Index of large collections: the note texts for the search are stored in 256 parts by an HMAC of the note id (key
derived from the instance secret, so ids cannot be chosen to fill one part), at most 16 MB of text per part (more:
not searchable, counted on the page); a step and a search hold one part at a time (20 000 notes of 20 KB: see README, Testing). Sync files are parsed without splitting them
into lines; a file over 16 MB whose properties are not in its last 64 KB is not read, and a step that dies on a large
file (out of memory, killed) leaves a marker with the file's signature; after two such steps the file is skipped
until it changes. Unreadable files are counted on the page. Plugin data (`user_data`) over
256 KB is not decoded.

Notebook parent loops in broken data are shown at the top level. The index lock of a process killed while building
(no shutdown handler) is taken over after 5 minutes (`online_lock_stale`), not only after the locking TTL of 1 hour;
one process only (second lock, heartbeat with a random token checked again); a long step renews its heartbeat. An
index is removed only when the sync folder does not exist, not while it cannot be read (external storage offline).

### Editing in the online view (0.4)

**Goal:** the logged-in owner changes title and text of one note; the server writes only that note's `<id>.md` in the
owner's own sync folder (Index::syncFolder(): the session user's folder, through Nextcloud's Node API, so shares,
permissions, group folders, external storages, server-side encryption, versions and the audit log apply).

**Protects against, and how:**
- *Code that should only read writes:* `lib/Online/NoteWriter.php` is the only class that writes users' files; the
  static check `tests/online/check-readonly-code.py` allows it exactly one `putContent` (the note) and one `newFile`
  (the conflict copy), its own lock and nothing else of the write list, no PHP file function, no storage/view/root
  folder; all readers (online view, index, shared links, background job) stay without any write call; `EditController`
  reaches files only through NoteWriter; exactly two routes (`GET online/api/note/{id}/source`,
  `POST online/api/note/{id}`, id = 32 hex digits). Mutations of each rule are self-tested (`tests/test-checks.sh`).
- *Requests from elsewhere:* as the online view's other JSON endpoints: header `X-Note4ALL`, `Sec-Fetch-Site` not
  cross-site/same-site, Nextcloud login; the save additionally needs Nextcloud's CSRF token (`requesttoken`; no
  `NoCSRFRequired`). Never on the notes address (404) and no route on shared links (`/s/…`: other methods 405).
- *Overwriting a change made elsewhere:* the page sends back the version it opened (ETag ":" SHA-256 of the bytes);
  the server reads the file again right before writing and compares both (the hash also catches a stale ETag, e.g. an
  external storage changed outside Nextcloud). Different, deleted, trashed or encrypted meanwhile: the text is saved
  as a new note (new random id; `Folder::newFile()` would replace an existing file, so the name is checked first),
  the original is not touched. The copy is in the original's notebook (from the current file, else from the stored
  index; the top level if that notebook is in the trash), never in the trash, never locked. A save for an id that
  never existed (no file, not in the stored index) is 404, no copy. Two saves of the same note file never run at once,
  also not of two users with a writable share of one sync folder (own lock `n4a-edit/…`, keyed by the sync folder's
  file id and the note id; not covered: the same files through two separate mounts, e.g. one SMB share mounted by
  each user with own credentials, which Nextcloud sees as two storages).
- *Corrupting the note file:* the new file is built from the current bytes (title and text replaced, only
  `updated_time` and `user_updated_time` lines changed to max(now, old + 1 ms)), parsed before writing, and read back
  byte for byte after writing; titles lose line breaks, text line breaks become `\n`, invalid UTF-8 and sizes over
  1 MiB (text) / 64 KiB (title) are refused (400).
- *Plain text in an end-to-end encrypted target:* fail-closed on `info.json`: `e2ee.value = true`, a non-empty
  `activeMasterKeyId` or `masterKeys`, no `e2ee` entry, or an unknown format: editing off for the whole target.
  Nextcloud refusing the file or an offline storage give a fixed answer (403 readonly / 503), never a stack trace. Encrypted, HTML, locked and trashed notes are not editable.
- *Writing during a sync of old Joplin clients:* active lock files in `locks/` (sync or exclusive, younger than 3
  minutes) and Nextcloud's file lock answer 423, nothing written. (Joplin 3.7 writes no lock files.)
- *Admins who do not want it:* switch "Allow editing notes in the online view" (admin page, default on); the page
  then shows no *Edit* button.
- *The page (online.js):* nothing is fetched before *Edit*; title and text go into the input fields as values and all
  messages (also the conflict copy's title) as text, never as HTML; the copy link is built only from a 32-hex id. The
  text is kept only in the page's memory (no storage, no draft); leaving with unsaved changes asks (`beforeunload`,
  *Cancel*, *Back*, another note). "Saved" is shown only on the server's `ok` (after its read-back); a busy, refused,
  unconfirmed or failed save keeps the text in the field. Browser test `tests/online/check-edit-browser.js`.

**Does not protect against:**
- *The window between check and write:* Nextcloud's public API has no atomic conditional write (its own WebDAV
  `If-Match` also checks before writing). An upload of the same note by a Joplin client within those milliseconds is
  overwritten; Nextcloud's file versions (app `files_versions`) keep the previous version, the client keeps its own.
  Without `files_versions` there is no server-side copy.
- *A session that is taken over:* whoever acts with the owner's logged-in Nextcloud session can edit the owner's notes
  (as they could with the Files app).
- *Content:* the saved text is shown through the same Sanitizer, CSP and sandbox as any note; editing adds no new way
  to run script in the page.

### Home screen web app (0.4, PWA stage 1)

`online/manifest.webmanifest` and four icons (`online/icon/{192,512,maskable-512,apple-180}.png`, files of the app)
are public: browsers fetch a manifest without credentials. They contain no user data (the same for everyone) and are
404 on the notes address. There is **no service worker** and no offline storage: the installed icon opens the online
view with the normal login and network, so nothing of the notes is kept on the device. Chrome installs from its menu
without a service worker (since 108 on Android, 112 on desktop; tested headless: no installability errors); its
automatic install banner would want one and does not appear. iOS (Safari) uses the manifest and the apple-touch-icon;
not tested on a device. The "add to home screen" hint can be turned off; that is a Nextcloud user setting
(`api/prefs`, CSRF token), not browser storage.

### Share by link (public page, 0.3)

Off by default; the admin chooses the groups that may share. A link shows a note, a notebook (optionally with
sub-notebooks) or the notes with a tag at `…/apps/note4all/s/<token>`, without login, read only; on the notes address
when one is configured (own origin, no Nextcloud cookies there), else on the Nextcloud address.

- **Page:** rendered on the server, no JavaScript at all. Note content goes through the online view's Sanitizer and
  normalizer (above). CSP `default-src 'none'; script-src 'none'`, styles only by hash, images only from the link's own
  attachment path and `data:`, `form-action 'none'` (the password page: only its own address), `base-uri 'none'`,
  `frame-ancestors 'none'`, and `sandbox` without `allow-scripts` (forms only on the password page). Attachments: only those linked from shared notes, by per-link
  references (never Joplin ids), raster images inline and everything else as a download, `nosniff`, with
  `default-src 'none'; sandbox`. Every answer: `X-Robots-Tag: noindex, nofollow, noarchive`,
  `Referrer-Policy: no-referrer` (the token is in the path), `Cache-Control: no-store` (also on the 401, 403, 303 and
  404 answers). The public controller never uses the Nextcloud session (checked statically) and never writes to the
  user's files. What a visit writes: the link's view counter and failed password attempts in the app's table, and,
  as the online view does, the owner's online view index in the app's own app data (brought up to date from the sync
  folder; the first build may be queued as a background job).
- **Scope:** exactly the shared item, checked on every request (also attachments and the password cookie). Never
  shown: encrypted (E2EE) notes, conflicts, the trash, notes and notebooks the owner hides in the online view (also
  when hidden later), tags and Notebook Multitool marks; links to notes outside the share become plain text without
  title or id (also Joplin's own `joplin://x-callback-url/openNote|openFolder` links). The note file read for a page
  is checked again against the link (same note, same notebook, not deleted, no conflict, not encrypted), as the index
  may be older than the file.
- **Token:** 256 bits from Nextcloud's secure random source (43 characters). The table stores only its SHA-256 hash
  (looked up on every visit) and a copy encrypted with Nextcloud's `ICrypto` (instance secret), used only for
  "Copy link" by the logged-in owner through the owner's API (own header, same origin, Nextcloud CSRF token, only the
  owner's own links). "New link" replaces the token; the old one stops at once.
- **Password:** optional or required by the admin (default: required); stored as an `IHasher` hash. The right
  password sets a cookie of its own (HttpOnly, SameSite=Strict, Secure on https, only the link's path, at most 12 h,
  bound to the link, its token and its password: a new password or a new link ends it), never a Nextcloud session.
  The password form is refused from other origins. After 10 wrong passwords the link is locked for 15 minutes; the
  counter is updated atomically, so parallel attempts all count. **Trade-off:** anyone who knows the link but not the
  password can keep it locked for its rightful recipients by sending wrong passwords again and again (10 per 15
  minutes suffice). The owner's list shows the lock; setting a new password ends it at once, and "New link" stops an
  attacker who knows only the old link.
- **Guessing:** unknown tokens and wrong passwords count for Nextcloud's brute-force protection; rate limits per
  address and minute: 120 for the pages, 600 for attachments, 30 for password posts. Unknown, expired, deactivated, revoked links, links whose item is gone or hidden,
  links of users who are disabled or may no longer share, and sharing switched off all answer the same 404 page (also
  for a password post), so the page does not tell whether a link existed.
- **Admin rules apply at once:** sharing off or a group removed stops the links on the next request; a required
  password stops links without one until their owner sets one; a lower maximum expiry ends links earlier. Links are
  deleted with their user and by a daily job 30 days after they ended. Disabling the app keeps the links (its routes
  are gone, links do not answer); Nextcloud cannot tell disabling from removing, so "Delete all links" in the admin
  settings is the way to remove them before removing the app.
- **Nextcloud's own sharing rules apply in addition** (Administration settings > Sharing; the stricter one wins, at
  once also for existing links; the Note4ALL admin section shows the ones in force): sharing or public links off for
  the owner (`shareapi_enabled`, `shareapi_allow_links` and its excluded groups, `shareapi_exclude_groups`) = no new
  link and every link, its attachments and its password post the same 404; an enforced link password
  (`shareapi_enforce_links_password`, except its excluded groups) = password required; an enforced expiry
  (`shareapi_enforce_expire_date`, `shareapi_expire_after_n_days`) = maximum days at most Nextcloud's. A sync folder
  that lies in a folder shared with the owner without the right to share it again (no share permission on it or a
  folder above it, also a group folder) = no new link and existing links the same 404; the owner's list says why.
- **Logs:** the app never writes the token to a log (its own messages name the link's number); while a link is
  visited, nothing is written to `nextcloud.log` by the app. But **Nextcloud's own error and exception logs** record
  the request URL with an entry, so an error of Nextcloud itself during a public visit can put the URL with the token
  into `nextcloud.log`; **web server access logs** (and proxies) normally record every URL. Nextcloud's
  **brute-force protection** logs every counted attempt (unknown or invalid link, wrong password) at log level info,
  with the request URL: with `loglevel` 0 or 1 in `config.php`, `nextcloud.log` holds such URLs with their token
  (the default level 2, warning, does not). Treat those logs as containing live links, or keep them short. No IP addresses are stored by the app (the owner sees a view counter).

## Limits

- Editing in the online view (0.4): between the version check and the write lies a window of milliseconds (no atomic
  conditional write in Nextcloud); Nextcloud's file versions are the safety net. A real Joplin client is tested
  against the edit routes by `tests/online/check-joplin-sync.sh` (the terminal app 3.7 with the Nextcloud target in a
  throwaway container: takes the edit, own conflict note, conflict copy as a normal note, second client, E2EE
  refused); it is slow and opt-in (`JOPLIN_SYNC=1` for `tests/run.sh`), and required before every release
  (RELEASING.md section 2). Not tested: a server write and a Joplin sync within the same second (Joplin's WebDAV delta
  sees whole seconds; the test waits over a second between them), and clocks that differ between server and clients
  (the rule old + 1 ms covers only a server clock behind the file's time).

- Checked in Chromium (desktop) only; Firefox and Safari behaviour of the policies is not verified.
- Share by link: anyone who has the link (and the password, if set) can read what it shows until it ends or is
  revoked; links cannot be limited to Nextcloud users. A recipient can copy what they read.
- **Recommended setup: the web server or proxy of the notes address passes only `/index.php/apps/note4all/`**
  (README "Notes address", an Apache block checked by `tests/check-vhost.sh`; a plain `Require all denied` is not
  enough with Apache, Nextcloud's `.htaccess` turns it into a call of `index.php` that serves the page anyway). Without it Nextcloud serves all its pages at that name too: its login
  page (logins are canceled, see above), public share pages and other apps. They are then in the same origin as the
  notes app, so a flaw in any of them (a script there) reaches the app's data and its passthrough, and a login app
  that bypasses Nextcloud's login events would log in there. The notes address must be used for nothing else (no
  sync clients).
- Nextcloud config `overwritehost` must be empty (it would make both names the same for Nextcloud); a
  `cookie_domain` that covers the notes address sends the Nextcloud login there (the app then refuses to start).
- Persistence inside the web app (its database in the browser, plugins) is possible for any script that runs
  there, as in any web app; "Sign out everywhere" ends the token, not that data (clear the site data of the notes
  address in the browser).
