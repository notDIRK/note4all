#!/usr/bin/env python3
"""Sync-Fortschritt 'Fetched items: x/y' mit fester Gesamtzahl (Note4ALL, D-bb2). Nur Anzeige.
packages/lib/file-api.ts, basicDelta (WebDAV/Nextcloud): bei einem frischen Listing (statsCache war leer) zaehlt es
einmal, wie viele Eintraege die Delta-Seiten insgesamt liefern werden (gleiche Bedingungen wie die Schleife, plus die
auf dem Ziel geloeschten), und gibt die Zahl als 'n4aTotal' neben items/hasMore/context zurueck - nicht im Kontext,
Eintraege und Kontext bleiben wie upstream.
packages/lib/Synchronizer.ts: meldet fetchingTotal ueber n4aFetchingTotalIncrement (einmal die Gesamtzahl; ohne sie
wie upstream je Seite; nie unter der Zahl der verarbeiteten Eintraege).
Aufruf aus dem Quellbaum (wie build.sh) oder mit dem Quellbaum als Argument. Idempotent; bricht ab, wenn ein Anker
fehlt oder mehrfach vorkommt, ohne eine Datei zu schreiben."""
import sys, pathlib
root = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else '.')
fa = root / 'packages/lib/file-api.ts'
sy = root / 'packages/lib/Synchronizer.ts'
a, b = fa.read_text(), sy.read_text()
MARK = "n4aFetchingTotalIncrement"
if MARK in b and "n4aTotal" in a:
    print("patch bereits enthalten"); sys.exit(0)
if MARK in b or "n4aTotal" in a:
    sys.exit("FEHLER: Patch nur teilweise enthalten - Quellbaum pruefen")

N = "notDIRK Nextcloud app (Note4ALL, D-bb2)"
edits_fa = [
    # 1 frisches Listing erkennen (vor dem Fuellen des statsCache)
    ("\t// Stats are cached until all items have been processed (until hasMore is false)\n\tif (newContext.statsCache === null) {\n",
     f"\t// {N}: a fresh listing (not one resumed from an earlier page or sync)\n"
     "\tconst n4aFresh = newContext.statsCache === null;\n\n", 'before'),
    # 2 zaehlen, mit denselben Bedingungen wie die Schleife darunter (liest nur)
    ("\t// Find out which files have been changed since the last time. Note that we keep\n",
     f"\t// {N}: on a fresh listing, count once how many items this delta returns over all its pages, so\n"
     "\t// that the progress shows a fixed total (\"Fetched items: x/y\"). Display only: same conditions as the loop below,\n"
     "\t// reads the listing, writes neither the context nor the items.\n"
     "\tlet n4aTotal: number | null = null;\n"
     "\tif (n4aFresh) {\n"
     "\t\tn4aTotal = 0;\n"
     "\t\tfor (const stat of newContext.statsCache) {\n"
     "\t\t\tif (stat.isDir || !BaseItem.isSystemPath(stat.path)) continue;\n"
     "\t\t\tif (enableEnhancedBasicDeltaAlgorithm()) {\n"
     "\t\t\t\tconst metadata = remoteItemMetadata.get(BaseItem.pathToId(stat.path));\n"
     "\t\t\t\tif (metadata && stat.updated_time === metadata.updated_time) continue;\n"
     "\t\t\t} else {\n"
     "\t\t\t\tif (stat.updated_time < context.timestamp) continue;\n"
     "\t\t\t\tif (stat.updated_time === context.timestamp && context.filesAtTimestamp.indexOf(stat.path) >= 0) continue;\n"
     "\t\t\t}\n"
     "\t\t\tn4aTotal++;\n"
     "\t\t}\n"
     "\t}\n\n", 'before'),
    # 3 die auf dem Ziel geloeschten Eintraege (kommen mit der ersten Seite)
    ("\t\toutput = output.concat(deletedItems);\n",
     "\t\tif (n4aTotal !== null) n4aTotal += deletedItems.length; // " + N + "\n", 'after'),
    # 4 zurueckgeben, neben (nicht in) context
    ("\t\titems: output,\n\t};\n}\n\nexport { FileApi, basicDelta };",
     "\t\t// " + N + ": display only, not part of the stored context\n"
     "\t\t...(n4aTotal !== null ? { n4aTotal } : {}),\n", 'after-first-line'),
]
edits_sy = [
    ("export default class Synchronizer {\n",
     f"// {N}: \"Fetched items: x/y\" with a fixed total. The basic delta (WebDAV, Nextcloud) returns its\n"
     "// items in pages of 50 and reports on the first page of a fresh listing how many it returns in all (n4aTotal).\n"
     "// Returns what to add to the report's fetchingTotal for a page: that total at once, later only if more items come\n"
     "// than counted; without a total (other targets, a listing resumed from an earlier sync) the page length, as\n"
     "// upstream. Display only.\n"
     "const n4aFetchingTotalIncrement = (report: ProgressReport, total: unknown, pageLength: number): number => {\n"
     "\tconst current = typeof report.fetchingTotal === 'number' ? report.fetchingTotal : 0;\n"
     "\tconst processed = typeof report.fetchingProcessed === 'number' ? report.fetchingProcessed : 0;\n"
     "\tconst target = Math.max(typeof total === 'number' ? total : 0, processed + pageLength);\n"
     "\treturn Math.max(0, target - current);\n"
     "};\n\n", 'before'),
    ("this.logSyncOperation('fetchingTotal', null, null, 'Fetching delta items from sync target', remotes.length);",
     "this.logSyncOperation('fetchingTotal', null, null, 'Fetching delta items from sync target', n4aFetchingTotalIncrement(this.progressReport_, (listResult as PaginatedList & { n4aTotal?: number }).n4aTotal, remotes.length));",
     'replace'),
]

def apply(s, edits, name):
    for anchor, text, how in edits:
        if s.count(anchor) != 1:
            sys.exit(f"FEHLER: Anker in {name} nicht genau einmal gefunden - Upstream pruefen: {anchor.splitlines()[0]!r}")
    for anchor, text, how in edits:
        if how == 'before':
            s = s.replace(anchor, text + anchor, 1)
        elif how == 'after':
            s = s.replace(anchor, anchor + text, 1)
        elif how == 'after-first-line':
            first, rest = anchor.split('\n', 1)
            s = s.replace(anchor, first + '\n' + text + rest, 1)
        else:
            s = s.replace(anchor, text, 1)
    return s

if "PaginatedList" not in b or "progressReport_" not in b:
    sys.exit("FEHLER: PaginatedList/progressReport_ nicht in Synchronizer.ts - Upstream pruefen")
na, nb = apply(a, edits_fa, 'file-api.ts'), apply(b, edits_sy, 'Synchronizer.ts')
fa.write_text(na); sy.write_text(nb)
print("patch angewendet")
