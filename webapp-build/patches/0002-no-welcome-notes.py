#!/usr/bin/env python3
"""Fuegt die Startaufgabe 'no welcome notes under Note4ALL' direkt vor 'buildStartupTasks/set up welcome utils' ein:
unter Note4ALL (window.ndConfig) wird 'welcome.enabled' abgeschaltet (Upstreams eigener Schalter, wie im Dev-Modus),
WelcomeUtils.install legt dann kein Notizbuch 'Welcome!' und keine Willkommensnotizen an. Vorhandene Notizen und
Notizbuecher (auch fruehere Willkommensnotizen) bleiben unberuehrt: die Aufgabe setzt nur diese eine Einstellung.
Idempotent; bricht ab, wenn der Anker fehlt oder mehrfach vorkommt (dann Upstream geaendert -> pruefen)."""
import sys, pathlib
p = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'packages/app-mobile/utils/buildStartupTasks.ts')
s = p.read_text()
MARK = "buildStartupTasks/no welcome notes under Note4ALL"
if MARK in s:
    print("patch bereits enthalten"); sys.exit(0)
anchor = "\taddTask('buildStartupTasks/set up welcome utils', async () => {"
if s.count(anchor) != 1 or "const addTask = (name: string" not in s or "WelcomeUtils.install(" not in s:
    sys.exit("FEHLER: Anker 'set up welcome utils'/addTask nicht genau einmal gefunden - Upstream pruefen")
block = """\t// notDIRK Nextcloud app (Note4ALL, D-bb1): no welcome notebook and notes when served by the Nextcloud app
\t// (window.ndConfig is set by the app's bridge script): they would be synced into the user's existing notes, again
\t// from every new browser. Upstream's own switch (as in dev mode); items that exist already stay as they are.
\taddTask('buildStartupTasks/no welcome notes under Note4ALL', async () => {
\t\tif (typeof window !== 'undefined' && (window as any).ndConfig) {
\t\t\tSetting.setValue('welcome.enabled', false);
\t\t}
\t});
"""
p.write_text(s.replace(anchor, block + anchor, 1))
print("patch angewendet")
