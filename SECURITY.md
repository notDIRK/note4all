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

## Limits

- Checked in Chromium (desktop) only; Firefox and Safari behaviour of the policies is not verified.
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
