#!/bin/bash
# Loads the web app's sandboxed frames (note viewer, editors, attachment viewer) as their own document,
# sandbox-frame.html, instead of srcdoc, so that the main document can have a policy without 'unsafe-inline'
# and 'unsafe-eval'.
# Usage: patches/patch-sandbox-frame.sh <web app build dir>
#
# Why: upstream creates these frames in makeSandboxedIframe (packages/lib/utils/dom/makeSandboxedIframe.ts) with
# srcdoc. A srcdoc frame inherits the Content-Security-Policy of the page that creates it, and the frames need
# inline scripts and eval (their content and the WebView stand-in's injectJs), so the whole app had to allow both.
# With this patch, in the top window of the app (window.ndConfig set by the bridge) the frame loads
# sandbox-frame.html, which the app serves with its own policy: inline scripts and eval allowed, but always
# sandboxed without allow-same-origin (opaque origin, no Nextcloud session), also when opened by itself. The
# frame's (inline) script takes the frame's HTML once from the window that created the frame and writes
# it into its document; the frame keeps the policy of its own answer. The load event the app waits for is held
# back until the content is written. Frames created inside a frame (plugins) stay srcdoc and inherit the frame
# document's policy. The sandbox attribute of each frame is unchanged.
# Offline: a sandboxed frame is not answered by the service worker (measured), so the frame document is loaded
# under a versioned URL (sandbox-frame.html?v=<first 16 hex digits of its SHA-256>), which the app serves as
# cacheable for good; the browser's HTTP cache has it offline. Each frame gets a one-time token in the URL
# fragment that the init message must carry: the frame takes its HTML only from its creator and only with the
# token (does not rely on the opener policy alone). Once the content is written, the app removes its listeners.
# On the hosted build this works on the minified bundle; a source build carries the same change as a source
# patch (.planning/R5-build-patch-sandbox-frame.py).
set -euo pipefail
W=${1:?web app build dir missing}
# The frame document's script is inline: as an opaque document the frame loads every file of the app cross-origin,
# and the cross-origin isolated app's embedder policy blocks such files without a resource policy (measured).
cat > "$W/sandbox-frame.html" <<'HTML'
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"/><script>
'use strict';
// Note4ALL frame document (patches/patch-sandbox-frame.sh): takes the frame's HTML once from the window that
// created the frame (the parent, or the opener of a preview window the app opened and filled), with the one-time
// token of this frame's URL, and writes it into this document, which keeps the policy of its own answer.
(() => {
	const token = location.hash.slice(1);
	const onInit = (event) => {
		if (!event.data || event.data.kind !== 'sandbox-frame-init') return;
		let creator = parent;
		try {
			if (event.source !== parent && parent.opener && event.source === parent.opener) creator = parent.opener;
		} catch (error) {
			// no opener: only the parent counts
		}
		if (event.source !== creator || typeof event.data.html !== 'string') return;
		if (token.length < 32 || event.data.token !== token) return;
		window.removeEventListener('message', onInit);
		document.open();
		document.write(event.data.html);
		document.close();
		creator.postMessage({ kind: 'sandbox-frame-ready', token }, '*');
	};
	window.addEventListener('message', onInit);
})();
</script></head>
<body></body>
</html>
HTML
V=$(sha256sum "$W/sandbox-frame.html" | cut -c1-16)
python3 -I - "$W/app.bundle.js" "$V" <<'PY'
import sys
p, v = sys.argv[1], sys.argv[2]; s = open(p, encoding='utf-8').read()
assert len(v) == 16, 'patch-sandbox-frame: version missing'
assert 'sandbox-frame-init' not in s, 'patch-sandbox-frame: already patched'
start = 'u=document.createElement("iframe");return u.setAttribute("sandbox",i)'
assert s.count(start) == 1, 'patch-sandbox-frame: makeSandboxedIframe not found exactly once (upstream changed)'
mod = s.index(start)
def rep(old, new):
    global s
    i = s.find(old, mod)
    assert i > 0 and i - mod < 2500 and s.count(old) == 1, 'patch-sandbox-frame: anchor not found exactly once near makeSandboxedIframe: ' + old[:50]
    s = s[:i] + new + s[i + len(old):]
# 1: before the app's own load listener: on the frame document's (real) load send it the HTML with the frame's token
#    and hold the event back; when the frame reports the content as written, remove both listeners and give the app
#    its load event.
rep('l&&(u.allow=l),u.addEventListener("load",(0,r.default)',
    'l&&(u.allow=l),(u.n4aFrame=window.top===window&&/^https?:$/.test(location.protocol)&&!!window.ndConfig)&&('
    'u.n4aToken=Array.from(crypto.getRandomValues(new Uint8Array(16)),(function(b){return b.toString(16).padStart(2,"0")})).join(""),'
    'u.n4aLoad=function(ev){ev.isTrusted&&(ev.stopImmediatePropagation(),u.contentWindow.postMessage({kind:"sandbox-frame-init",token:u.n4aToken,html:u.n4aHtml},"*"))},'
    'u.n4aReady=function(ev){ev.source===u.contentWindow&&ev.data&&"sandbox-frame-ready"===ev.data.kind&&ev.data.token===u.n4aToken&&(ev.stopImmediatePropagation(),'
    'window.removeEventListener("message",u.n4aReady),u.removeEventListener("load",u.n4aLoad),u.dispatchEvent(new Event("load")))},'
    'u.addEventListener("load",u.n4aLoad),window.addEventListener("message",u.n4aReady)),'
    'u.addEventListener("load",(0,r.default)')
# 2: the frame's HTML is built once, then either sent to the frame document or used as srcdoc (nested frames).
rep('u.srcdoc=`\\n\\t\\t<!DOCTYPE html>', 'u.n4aHtml=`\\n\\t\\t<!DOCTYPE html>')
rep('\\n\\t\\t</html>\\n\\t`,{iframe:u,',
    '\\n\\t\\t</html>\\n\\t`,u.n4aFrame?u.src=new URL("sandbox-frame.html?v=' + v + '#"+u.n4aToken,document.baseURI).href:u.srcdoc=u.n4aHtml,{iframe:u,')
open(p, 'w', encoding='utf-8').write(s)
PY
grep -q 'sandbox-frame-init' "$W/app.bundle.js"
grep -q "sandbox-frame.html?v=$V#" "$W/app.bundle.js"
node --check "$W/app.bundle.js"
