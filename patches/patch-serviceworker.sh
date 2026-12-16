#!/bin/bash
# Patches the web app's service worker (serviceWorker.bundle.js) so that no answer it gives lacks the app's
# Content Security Policy and nothing a page wrote into its cache comes back as part of the web app.
# Usage: patches/patch-serviceworker.sh <web app build dir>
#
# Why: the upstream service worker answers every request of the app (network first, its cache "v1" as
# fallback on errors and on answers that are not OK) and rebuilds each answer with its own headers. The page
# can write into that cache (Cache API, same origin), and answers that never passed through the app (web
# server error pages) carry no policy at all.
# The patch:
#  1. every answer of the service worker gets the app's policy appended (self.N4A_CSP, which the app puts in
#     front of the service worker script; without it: a policy that allows nothing) and
#     Cross-Origin-Opener-Policy: same-origin; the pages with their own policy (self.N4A_CSP_PAGES: the info page
#     with the hash of its inline script, the sandboxed frame document) get that one instead;
#  2. the cache is written only for the web app's own build files (self.N4A_FILES, the list of build files
#     with their SHA-256 and type, also put in front of the script by the app);
#  3. the cache is read only when the network fails (offline), never for an answer that is not OK (error,
#     login redirect after the session ended), and only an entry whose content has the SHA-256 of the build
#     file is served, with the build file's type. In the entry page the only part that may differ is the
#     content of the app's config element (per user), which is left out of the comparison;
#  4. in the page: only the web app's own service worker counts as "controlling". Another service worker of the
#     same origin (another app's) could control the page on the first visit, and the upstream start logic took
#     that as "isolation failed" and stopped reloading, so the web app did not start.
# On the hosted build this works on the minified bundle; a source build carries the same change as a source
# patch of the service worker (packages/app-mobile/web, upstream).
set -euo pipefail
W=${1:?web app build dir missing}
python3 -I - "$W/serviceWorker.bundle.js" <<'PY'
import sys
p = sys.argv[1]; s = open(p, encoding='utf-8').read()
def rep(old, new):
    global s
    assert s.count(old) == 1, 'patch-serviceworker: anchor not found exactly once (upstream changed): ' + old[:60]
    s = s.replace(old, new)
helpers = r'''var n4aStamp=function(u,p){var g=n4aRel(new URL(u)),c=null!==g&&Object.prototype.hasOwnProperty.call(self.N4A_CSP_PAGES||{},g)?self.N4A_CSP_PAGES[g]:self.N4A_CSP;return Promise.resolve(p).then(function(r){if(!r||0===r.status||"opaqueredirect"===r.type)return r;var h=new Headers(r.headers);h.append("Content-Security-Policy",c||"sandbox; default-src 'none'");h.set("Cross-Origin-Opener-Policy","same-origin");var b=101===r.status||204===r.status||205===r.status||304===r.status?null:r.body;return new Response(b,{status:r.status,statusText:r.statusText,headers:h})})};
var n4aRel=function(u){var c=new URL(self.registration.scope);if(u.origin!==c.origin||!u.pathname.startsWith(c.pathname))return null;var r;try{r=decodeURIComponent(u.pathname.slice(c.pathname.length))}catch(e){return null}return""===r?"index.html":r};
var n4aFile=function(u){var r=n4aRel(u);if(null===r)return null;var f=self.N4A_FILES||{};return Object.prototype.hasOwnProperty.call(f,r)?f[r]:null};
var n4aFromCache=function(c,q,u){var f=n4aFile(u);return f?c.match(q).then(function(m){return m?m.arrayBuffer().then(function(b){var d=b;if(f[1].startsWith("text/html")){var t=new TextDecoder().decode(b).replace(/<meta name="nd-config" content="[^"<>]*"\/>/,'<meta name="nd-config" content=""/>');d=new TextEncoder().encode(t)}return crypto.subtle.digest("SHA-256",d).then(function(x){if(btoa(String.fromCharCode.apply(null,new Uint8Array(x)))!==f[0])return void 0;var e=m.headers.get("Cross-Origin-Embedder-Policy");return new Response(b,{status:200,headers:{"Content-Type":f[1],"Cross-Origin-Embedder-Policy":"credentialless"===e?e:"require-corp","Cross-Origin-Resource-Policy":"same-origin","Cross-Origin-Opener-Policy":"same-origin"}})})}):void 0}):Promise.resolve(void 0)};
'''
head = '/*! For license information please see serviceWorker.bundle.js.LICENSE.txt */\n'
rep(head, head + helpers)
rep('e.respondWith((0,o.default)((function*(){', 'e.respondWith(n4aStamp(e.request.url,(0,o.default)((function*(){')
# 3: offline only, verified entries only
rep('return console.error("ERROR requesting",e.request.url,":",t),o.match(s)}}))())}))}',
    'return console.error("ERROR requesting",e.request.url,":",t),n4aFromCache(o,s,r)}}))()))}))}')
# 2: write only the build files
rep('"GET"===s.method&&r.ok&&o.origin===self.location.origin&&(',
    '"GET"===s.method&&r.ok&&n4aFile(o)&&(')
# 3: no cache for answers that are not OK
rep('r.origin===self.location.origin&&!a.ok){', '!1){')
# 4: our worker only (the script that registers it is the worker script itself)
rep('i=n.serviceWorker&&n.serviceWorker.controller;',
    'i=n.serviceWorker&&n.serviceWorker.controller&&n.serviceWorker.controller.scriptURL===new URL(window.document.currentScript.getAttribute("src"),location.href).href?n.serviceWorker.controller:null;')
rep('l.active&&!n.serviceWorker.controller&&(', 'l.active&&!i&&(')
open(p, 'w', encoding='utf-8').write(s)
PY
grep -q 'e.respondWith(n4aStamp(e.request.url,' "$W/serviceWorker.bundle.js"
node --check "$W/serviceWorker.bundle.js"
