#!/usr/bin/env python3
"""The notDIRK look of the online view, the editor and the shared pages (0.5, stage E1), checked without a server:
- the colours live in one place (lib/Online/Theme.php, light and dark) and every pair of text and background the pages
  use meets WCAG 2.2 AA (text 4.5:1, controls, focus rings and borders that carry a state 3:1), in both modes;
- cyan (#00F2FF) is never text on a light background: no rule uses the accent variable as text colour, and no button
  with the accent as background has white text; the old accents (#00a3ad, #007a82, #2bb8c1) are gone;
- the fonts are the app's own files: Latin subsets as woff2, about 40 KB together, with the SIL OFL 1.1 text and the
  copyright lines next to them and a row in NOTICE.md; the styles load nothing from elsewhere (no http(s) URL, no
  @import), every @font-face uses font-display:swap.
Usage: python3 tests/check-style.py
"""
import re
import sys
from pathlib import Path

R = Path(__file__).resolve().parent.parent
APP = R / 'app' / 'note4all'
results = []


def check(name, ok, info=''):
    results.append(ok)
    print(f"{'PASS' if ok else 'FAIL'} {name}{' — ' + info if info else ''}")


def lum(hexc):
    h = hexc.lstrip('#')
    if len(h) == 3:
        h = ''.join(c * 2 for c in h)
    ch = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    ch = [c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in ch]
    return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2]


def ratio(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)


# Self-test of the formula (WCAG examples): black on white 21:1, #777 on white about 4.48:1.
check('contrast formula', round(ratio('#000000', '#ffffff'), 2) == 21.0 and 4.47 < ratio('#777777', '#ffffff') < 4.49)

theme_php = APP / 'lib' / 'Online' / 'Theme.php'
src = theme_php.read_text() if theme_php.exists() else ''
check('Theme.php exists', bool(src))


def palette(name):
    m = re.search(r'const ' + name + r'\s*=\s*\[(.*?)\];', src, re.S)
    return dict(re.findall(r"'([a-z0-9-]+)'\s*=>\s*'(#[0-9a-fA-F]{3,6})'", m.group(1))) if m else {}


LIGHT, DARK = palette('LIGHT'), palette('DARK')
DARK = {**LIGHT, **DARK}  # dark overrides the light values it names
check('light and dark palettes', len(LIGHT) >= 20 and len(palette('DARK')) >= 10, f'{len(LIGHT)} / {len(palette("DARK"))}')
check('brand colours as approved: cyan #00F2FF buttons, header #0D0D0D, link #00636B in light mode',
      LIGHT.get('acc', '').lower() == '#00f2ff' and LIGHT.get('hdr', '').lower() == '#0d0d0d' and LIGHT.get('link', '').lower() == '#00636b'
      and LIGHT.get('mag', '').lower() == '#ff00d4', str({k: LIGHT.get(k) for k in ('acc', 'hdr', 'link', 'mag')}))

TEXT, UI = 4.5, 3.0
PAIRS = [  # (foreground, background, minimum, what)
    ('fg', 'bg', TEXT, 'text'), ('fg', 'bg2', TEXT, 'text on the side panel'), ('fg', 'sel', TEXT, 'text of a selected row'),
    ('fg', 'hov', TEXT, 'text of a hovered row'), ('fg', 'chip', TEXT, 'tag chip'), ('fg', 'note', TEXT, 'notice text'),
    ('muted', 'bg', TEXT, 'secondary text'), ('muted', 'bg2', TEXT, 'secondary text on the side panel'),
    ('muted', 'sel', TEXT, 'secondary text of a selected row'), ('muted', 'hov', TEXT, 'secondary text, hovered'),
    ('link', 'bg', TEXT, 'link'), ('link', 'bg2', TEXT, 'link on the side panel'), ('link', 'sel', TEXT, 'link in a selected row'),
    ('on', 'acc', TEXT, 'button text on cyan'), ('on', 'acch', TEXT, 'button text on cyan, hovered'),
    ('badgefg', 'mag', TEXT, 'badge text on magenta'),
    ('hdrfg', 'hdr', TEXT, 'header text'), ('hdrmuted', 'hdr', TEXT, 'header secondary text'), ('hdracc', 'hdr', TEXT, 'cyan in the header'),
    ('hdrfg', 'hdrin', TEXT, 'search field text in the header'), ('hdrmuted', 'hdrin', TEXT, 'search placeholder in the header'),
    ('danger', 'bg', TEXT, 'error and due date'), ('ok', 'bg', TEXT, 'saved / success'),
    ('toastfg', 'toast', TEXT, 'message bar'), ('toastacc', 'toast', TEXT, 'action in the message bar'),
    ('ring', 'bg', UI, 'focus ring'), ('ring', 'bg2', UI, 'focus ring on the side panel'), ('ring', 'sel', UI, 'focus ring on a selected row'),
    ('field', 'bg', UI, 'field border'), ('selbar', 'bg', UI, 'bar of the selected row'), ('selbar', 'sel', UI, 'bar on the selection'),
    ('mag', 'bg', UI, 'notice border'), ('swoff', 'bg', UI, 'switch off'), ('swon', 'bg', UI, 'switch on (border)'),
]
for mode, pal in (('light', LIGHT), ('dark', DARK)):
    bad, missing = [], []
    for fg, bg, need, what in PAIRS:
        if fg not in pal or bg not in pal:
            missing.append(f'{fg}/{bg}')
            continue
        r = ratio(pal[fg], pal[bg])
        if r < need:
            bad.append(f'{what} {pal[fg]} on {pal[bg]} {r:.2f}:1 < {need}')
    check(f'{mode}: every colour pair is in the palette', not missing, ', '.join(missing))
    check(f'{mode}: WCAG AA contrast of all {len(PAIRS)} pairs', not bad, '; '.join(bad))

# Cyan is an area or a border only: never `color:var(--acc)`, never white text on a cyan button.
css_files = {
    'OnlineController PAGE_CSS': (APP / 'lib/Controller/OnlineController.php').read_text(),
    'ShareController CSS': (APP / 'lib/Controller/ShareController.php').read_text(),
    'Theme.php': src,
    'editor.css': (APP / 'online/editor.css').read_text(),
}
for name, text in css_files.items():
    check(f'{name}: no old accent colour', not re.search(r'#(00a3ad|007a82|2bb8c1|00747b)\b', text, re.I),
          ', '.join(sorted(set(re.findall(r'#(?:00a3ad|007a82|2bb8c1|00747b)\b', text, re.I)))))
    check(f'{name}: the accent (cyan) is never a text colour', not re.search(r'(?<![-\w])color:\s*var\(--(acc|n4a-acc)\b', text),
          ', '.join(re.findall(r'[^{}]{0,40}(?<![-\w])color:\s*var\(--(?:acc|n4a-acc)\b', text))[:200])
    # The checked state of a checkbox or radio button is drawn in the accent-color: cyan on white would be 1.4:1.
    check(f'{name}: checkboxes and radio buttons not in cyan (accent-color)', not re.search(r'accent-color:\s*var\(--(acc|n4a-acc)\b', text),
          ', '.join(re.findall(r'[^{}]{0,40}accent-color:\s*var\(--(?:acc|n4a-acc)\b', text))[:200])
    blocks = re.findall(r'\{([^{}]*)\}', text)
    white = [b for b in blocks if re.search(r'background(-color)?:\s*var\(--(acc|n4a-acc)\)', b) and re.search(r'(?<![-\w])color:\s*#fff(fff)?\b', b, re.I)]
    check(f'{name}: no white text on cyan', not white, '; '.join(white)[:200])
    check(f'{name}: nothing loaded from elsewhere (no http(s) URL, no @import)',
          not re.search(r'url\(\s*["\']?(https?:)?//|@import', text), '')

# Colours written into the CSS instead of the palette: a text colour with its own background must reach 4.5:1 with
# it; one without must reach 4.5:1 on the page backgrounds (bg, bg2) of light mode and, unless a dark-mode rule of the
# same selector changes it, of dark mode too. Colours with transparency and print rules are left out.
def php_const(text, name):
    m = re.search(r'const ' + name + r"\s*=(.*?)';\s*\n", text, re.S)
    return ''.join(x.replace("\\'", "'") for x in re.findall(r"'((?:[^'\\]|\\.)*)'", (m.group(1) + "'") if m else ''))

def rules(css):
    out, i, stack = [], 0, []  # (media, selector, declarations)
    for m in re.finditer(r'([^{}]*)\{|\}', css):
        if m.group(0) == '}':
            if stack: stack.pop()
            continue
        sel = m.group(1).strip()
        if sel.startswith('@'):
            stack.append(sel); continue
        end = css.index('}', m.end())
        out.append((' '.join(stack), sel, css[m.end():end]))
        stack.append(None)
    return out

def opaque(v):
    v = v.lower()
    if not re.fullmatch(r'#([0-9a-f]{3}|[0-9a-f]{6})', v): return None
    return '#' + ''.join(c * 2 for c in v[1:]) if len(v) == 4 else v

ctrl = (APP / 'lib/Controller/OnlineController.php').read_text()
sheets = {'PAGE_CSS': php_const(ctrl, 'PAGE_CSS'), 'NOTE_CSS': php_const(ctrl, 'NOTE_CSS'),
          'ShareController CSS': php_const((APP / 'lib/Controller/ShareController.php').read_text(), 'CSS'),
          'editor.css': re.sub(r'var\(--[\w-]+,(#[0-9a-fA-F]+)\)', 'var(--x)', (APP / 'online/editor.css').read_text())}
check('literal colours: the style sheets were found', all(len(v) > 500 for v in sheets.values()), str({k: len(v) for k, v in sheets.items()}))
for name, css in sheets.items():
    rs = rules(css)
    dark_sel = {sel for media, sel, d in rs if 'prefers-color-scheme:dark' in media.replace(' ', '') and re.search(r'(?<![-\w])color:', d)}
    bad = []
    for media, sel, d in rs:
        mq = media.replace(' ', '')
        if 'print' in mq: continue
        fg = re.search(r'(?<![-\w])color:\s*(#[0-9a-fA-F]+)', d)
        fg = opaque(fg.group(1)) if fg else None
        if not fg: continue
        bgm = re.search(r'background(?:-color)?:\s*(#[0-9a-fA-F]+)\s*[;}]?', d + ';')
        if bgm and re.search(r'background(?:-color)?:\s*#[0-9a-fA-F]+\s*(;|$)', d):
            bg = opaque(bgm.group(1))
            if bg and ratio(fg, bg) < 4.5: bad.append(f'{sel} {fg} on {bg} {ratio(fg, bg):.2f}')
            continue
        if re.search(r'background(?:-color)?:', d): continue  # a background from the palette: the pair checks cover it
        modes = ['dark'] if 'prefers-color-scheme:dark' in mq else ['light'] + ([] if sel in dark_sel else ['dark'])
        for mode in modes:
            pal = LIGHT if mode == 'light' else DARK
            for b in ('bg', 'bg2'):
                r = ratio(fg, pal[b])
                if r < 4.5: bad.append(f'{mode} {sel} {fg} on {b} {r:.2f}')
    check(f'{name}: literal text colours reach 4.5:1 where they are shown', not bad, '; '.join(bad)[:900])

# Fonts: own files, Latin subsets, OFL next to them, listed in NOTICE.md.
FONTS = APP / 'fonts'
woff = sorted(FONTS.glob('*.woff2')) if FONTS.exists() else []
check('fonts: Montserrat.woff2 and RobotoMono.woff2', [f.name for f in woff] == ['Montserrat.woff2', 'RobotoMono.woff2'], str([f.name for f in woff]))
check('fonts: real woff2 files', all(f.read_bytes()[:4] == b'wOF2' for f in woff) and bool(woff))
total = sum(f.stat().st_size for f in woff)
check('fonts: about 40 KB together (at most 48 KB)', 0 < total <= 48 * 1024, f'{total} bytes')
ofl = (FONTS / 'OFL.txt').read_text() if (FONTS / 'OFL.txt').exists() else ''
check('fonts: OFL.txt with the licence and both copyright lines', 'SIL OPEN FONT LICENSE Version 1.1' in ofl
      and 'The Montserrat Project Authors' in ofl and 'The Roboto Mono Project Authors' in ofl)
notice = (R / 'NOTICE.md').read_text()
check('NOTICE.md lists both fonts with their licence file', 'Montserrat' in notice and 'Roboto Mono' in notice and '`fonts/OFL.txt`' in notice)
import subprocess
try:
    rendered = subprocess.run(['php', '-r', 'require $argv[1]; echo OCA\\Note4All\\Online\\Theme::css("/F/");', str(theme_php)],
                              capture_output=True, text=True, timeout=30).stdout
except Exception as e:  # no php
    rendered = ''
faces = re.findall(r'@font-face\{[^}]*\}', rendered)
check('Theme: two @font-face rules, each with font-display:swap and a woff2 file of the app',
      len(faces) == 2 and all('font-display:swap' in f and 'format("woff2")' in f and re.search(r'url\("/F/(Montserrat|RobotoMono)\.woff2"\)', f) for f in faces), str(faces)[:200])
check('Theme: rendered CSS uses the dark-mode block and no external URL', '@media (prefers-color-scheme:dark)' in rendered
      and not re.search(r'url\(\s*["\']?(https?:)?//|@import', rendered), rendered[:100])

print(f'{sum(results)}/{len(results)} passed')
sys.exit(0 if all(results) else 1)
