#!/usr/bin/env python3
"""Fuegt die Startaufgabe 'preset Nextcloud sync target' direkt vor 'buildStartupTasks/load folders' ein.
Idempotent; bricht ab, wenn der Anker fehlt oder mehrfach vorkommt (dann Upstream geaendert -> pruefen)."""
import sys, pathlib
p = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'packages/app-mobile/utils/buildStartupTasks.ts')
s = p.read_text()
MARK = "buildStartupTasks/preset Nextcloud sync target"
if MARK in s:
    print("patch bereits enthalten"); sys.exit(0)
anchor = "\taddTask('buildStartupTasks/load folders', async () => {"
if s.count(anchor) != 1 or "const addTask = (name: string" not in s:
    sys.exit("FEHLER: Anker 'load folders'/addTask nicht genau einmal gefunden - Upstream pruefen")
block = """\t// notDIRK Nextcloud app (Note4ALL): preset the sync target when served by the Nextcloud app
\t// (window.ndConfig is set by the app's bridge script). Only if no sync target is chosen yet.
\taddTask('buildStartupTasks/preset Nextcloud sync target', async () => {
\t\tconst nd = typeof window !== 'undefined' ? (window as any).ndConfig : null;
\t\tif (nd && Setting.value('sync.target') === 0) {
\t\t\tSetting.setValue('sync.5.path', nd.davUrl);
\t\t\tSetting.setValue('sync.5.username', nd.user);
\t\t\tSetting.setValue('sync.5.password', 'nextcloud-session');
\t\t\tSetting.setValue('sync.target', 5); // 5 = Nextcloud
\t\t\tSetting.setValue('sync.wizard.autoShowOnStartup', false);
\t\t}
\t});
"""
p.write_text(s.replace(anchor, block + anchor, 1))
print("patch angewendet")
