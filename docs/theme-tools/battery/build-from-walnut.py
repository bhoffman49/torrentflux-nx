#!/usr/bin/env python3
"""Build the battery theme from the walnut theme.

battery = walnut's layout and Material icons, recoloured: neutral charcoal panels and one
teal accent (a dark "admin dashboard" look) instead of warm charcoal and bronze, plus
Inter Tight (Regular 400 body text) and title-case headings instead of Outfit and spaced capitals.

Every walnut icon is a single flat colour with an alpha channel (see the walnut
build-*.sh scripts), so swapping the colour and keeping the alpha is exact.

Usage (from the repo root):  python docs/theme-tools/battery/build-from-walnut.py
Needs Pillow.  Overwrites html/themes/battery.
"""
import os, re, shutil, sys
from PIL import Image

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", ".."))
SRC = os.path.join(ROOT, "html", "themes", "walnut")
DST = os.path.join(ROOT, "html", "themes", "battery")

# walnut colour -> battery colour (CSS, index.php, dtree.css and icons)
COLOURS = {
    "#1e1c1b": "#242424",  # page
    "#2a2725": "#2e2e2e",  # panel
    "#2f2c29": "#333333",  # panel alt (dir.php rows)
    "#24211f": "#292929",  # heads
    "#3a3633": "#3c3c3c",  # lines
    "#4a4541": "#4a4a4a",  # input lines
    "#5a544e": "#555555",  # off icons
    "#6f6862": "#666666",  # dtree lines
    "#e8e2d9": "#e6e6e6",  # text
    "#d9d2c7": "#cfcfcf",  # soft text
    "#9a928a": "#8e8e8e",  # muted
    "#c9a46b": "#3cc4c0",  # accent: bronze -> teal
    "#e2c48f": "#6fd8d4",  # accent light
    "#a8854f": "#2a9a97",  # accent dark
    "#8fae7a": "#6cc08b",  # green
    "#a9c793": "#86d3a1",  # green light
    "#c97a64": "#d96b6b",  # red
    "#d98b74": "#e58585",  # red light
    "#d8b56a": "#e0b860",  # amber
    "#b49a8a": "#9aa7c7",  # violet (file icons)
    "#3a2a24": "#3a2828",  # error box
}
RGBA = {  # rgba() tints in style.css
    "143,174,122": "108,192,139",
    "201,122,100": "217,107,107",
}

def hex2rgb(h):
    return tuple(int(h[i:i + 2], 16) for i in (1, 3, 5))

def recolour_text(s):
    for a, b in COLOURS.items():
        s = re.sub(re.escape(a), b, s, flags=re.I)
    for a, b in RGBA.items():
        s = s.replace("rgba(" + a, "rgba(" + b)
    s = s.replace("bronze", "teal").replace("wide thin wordmark", "plain wordmark")
    return s.replace("walnut", "battery")

def recolour_image(path):
    im = Image.open(path)
    fmt = im.format
    if fmt not in ("PNG", "GIF"):
        return "skip"
    rgba = im.convert("RGBA")
    px = rgba.load()
    pal = [(hex2rgb(a), hex2rgb(b)) for a, b in COLOURS.items()]
    cache, unmapped = {}, 0
    for y in range(rgba.height):
        for x in range(rgba.width):
            r, g, b, a = px[x, y]
            if a == 0:
                continue
            key = (r, g, b)
            if key not in cache:
                best, dist = None, 1e9
                for src, dst in pal:
                    d = sum((p - q) ** 2 for p, q in zip(key, src))
                    if d < dist:
                        best, dist = dst, d
                # exact palette colours, plus edge pixels that resizing blended a little
                cache[key] = best if dist <= 40 ** 2 * 3 else None
                cache[key + ("any",)] = best
            new = cache[key]
            if new is None and a < 16:          # near-invisible stray pixel: nearest colour is fine
                new = cache[key + ("any",)]
            if new is None:
                unmapped += 1
            else:
                px[x, y] = new + (a,)
    if fmt == "PNG":
        rgba.save(path, "PNG")
    else:
        _save_gif(rgba, path)   # a real GIF: palette + one transparent index
    return unmapped

def _save_gif(rgba, path):
    alpha = rgba.getchannel("A")
    p = rgba.convert("RGB").convert("P", palette=Image.ADAPTIVE, colors=255)
    mask = Image.eval(alpha, lambda a: 255 if a < 128 else 0)
    p.paste(255, mask)
    p.save(path, "GIF", transparency=255)

HEADER = """/* TorrentFlux "battery" theme - neutral charcoal panels with one teal accent, title-case
   headings, Inter Tight (Regular 400 body text) and teal line icons (dark admin-dashboard look).
   Built from walnut by docs/theme-tools/battery/build-from-walnut.py - change the script, not this file. */
/* palette: page #242424  panel #2e2e2e  panel-alt #333333  head #292929  line #3c3c3c  input-line #4a4a4a
            text #e6e6e6  soft #cfcfcf  muted text #bdbdb9 (dim icons stay grey)
            teal #3cc4c0  teal-light #6fd8d4  teal-dark #2a9a97
            green #6cc08b  red #d96b6b  amber #e0b860 */
"""

# (pattern, replacement) on style.css after the colour swap: font and heading style
STYLE = [
    (r"\A/\* TorrentFlux \"battery\".*?amber #e0b860 \*/\n", HEADER),
    (r"family=Outfit:wght@200;300;400;600", "family=Inter+Tight:wght@400;500;600"),
    (r"Outfit", '"Inter Tight"'),
    # page, panel and box titles: title case, no wide spacing (walnut: spaced capitals)
    (r"(\.titleblack\t\{[^}]*?)TEXT-TRANSFORM: uppercase; LETTER-SPACING: [0-9.]+px", r"\1LETTER-SPACING: .3px"),
    (r"(\.title\t\t\{[^}]*?)FONT-WEIGHT: 300;([^}]*?)FONT-SIZE: 15px; TEXT-TRANSFORM: uppercase; LETTER-SPACING: 2.5px", r"\1FONT-WEIGHT: 400;\2FONT-SIZE: 16px; LETTER-SPACING: .2px"),
    (r"(\.block-title\t\{[^}]*?)FONT-WEIGHT: 300; TEXT-TRANSFORM: uppercase; LETTER-SPACING: 2.5px", r"\1FONT-WEIGHT: 400; LETTER-SPACING: .2px"),
    (r"(\.boxtitle\t\{[^}]*?)FONT-WEIGHT: 300; TEXT-TRANSFORM: uppercase; LETTER-SPACING: 2.5px", r"\1FONT-WEIGHT: 400; LETTER-SPACING: .2px"),
    # table column headings stay small capitals, like the chart axis labels
    (r"(TD:not\(\[background\]\) > DIV\.title\t\{[^}]*?)LETTER-SPACING: 2px\}", r"\1TEXT-TRANSFORM: uppercase; LETTER-SPACING: 1px}"),
    # page header wordmark
    (r"(\.title\t\{FONT-SIZE: 16px; )FONT-WEIGHT: 200; LETTER-SPACING: 2px\}", r"\1FONT-WEIGHT: 400; LETTER-SPACING: .3px}"),
    # buttons: squarer, normal case
    (r"(INPUT\[type=submit\], INPUT\[type=button\], BUTTON\t\{[^}]*?)BORDER-RADIUS: 999px;", r"\1BORDER-RADIUS: 3px;"),
    (r"(INPUT\[type=submit\], INPUT\[type=button\], BUTTON\t\{[^}]*?)TEXT-TRANSFORM: uppercase; LETTER-SPACING: 1.5px", r"\1LETTER-SPACING: .3px"),
    (r"(INPUT, TEXTAREA, SELECT\t\{[^}]*?)BORDER-RADIUS: 4px", r"\1BORDER-RADIUS: 3px"),
    # menu links: normal case
    (r"(A\.tf-nav, A\.tf-nav:link, A\.tf-nav:visited\t\{[^}]*?)TEXT-TRANSFORM: uppercase; LETTER-SPACING: 1px", r"\1LETTER-SPACING: .2px"),
    # (these run last: the rules above still match walnut's weights)
    # one step heavier than walnut for a clean, clear read on the dark panels: headings and labels
    # 400 -> 500 first, then body text 300 -> 400 (Thin 100 and Light 300 were tried on 2026-12-16;
    # their thin strokes smeared at 12-14px on a normal screen). Buttons stay 600.
    (r"FONT-WEIGHT: 400", "FONT-WEIGHT: 500"),
    (r"font-weight: 400", "font-weight: 500"),
    (r"FONT-WEIGHT: 300", "FONT-WEIGHT: 400"),
    (r"font-weight: 300", "font-weight: 400"),
    # muted text a little lighter than the dim icons (user's choice, 2026-12-16)
    (r"#8e8e8e", "#bdbdb9"),
]

# buttons and progress bars: a calmer teal than the links and icons (user's choice, 2026-12-16).
# Dark text on it: #1c1c1c on #508f86 is 4.6:1.
BUTTON_BAR = """
/* ---- buttons and progress bars: calmer teal #508f86 (links and icons keep #3cc4c0) ---- */
INPUT[type=submit], INPUT[type=button], BUTTON	{BACKGROUND-COLOR: #508f86; COLOR: #1c1c1c}
INPUT[type=submit]:hover, INPUT[type=button]:hover, BUTTON:hover	{BACKGROUND-COLOR: #5fa197}
INPUT[type=button].tf-run-secondary	{BACKGROUND: transparent; COLOR: #5fa197; BOX-SHADOW: inset 0 0 0 1px #508f86}
INPUT[type=button].tf-run-secondary:hover	{BACKGROUND: rgba(80,143,134,.18); COLOR: #7cc0b5}
INPUT[type=button]:disabled, INPUT[type=submit]:disabled	{OPACITY: .55; CURSOR: progress}
.fg, TD[background*="proglass.gif"], TD[background*="progressbar.gif"]	{BACKGROUND: #508f86}
TD[background*="proglass.gif"] .tinypercent	{COLOR: #1c1c1c}
.tf-run-bar SPAN, .tf-run-progress SPAN	{BACKGROUND: #508f86}
"""

def style_tweaks(s):
    for pat, rep in STYLE:
        s, n = re.subn(pat, rep, s, flags=re.S)
        if n == 0:
            raise SystemExit("style tweak did not match: " + pat[:60])
    return s + BUTTON_BAR

def main():
    if os.path.exists(DST):
        shutil.rmtree(DST)
    shutil.copytree(SRC, DST)
    for name in ("index.php", "style.css", "dtree.css"):
        p = os.path.join(DST, name)
        with open(p, encoding="utf-8", newline="") as f:
            s = f.read()
        s = recolour_text(s)
        if name == "style.css":
            s = style_tweaks(s)
        elif name == "dtree.css":
            s = s.replace("Outfit", '"Inter Tight"').replace("font-weight: 300", "font-weight: 400").replace("#8e8e8e", "#bdbdb9")
        with open(p, "w", encoding="utf-8", newline="") as f:
            f.write(s)
    report = []
    for dirpath, _, files in os.walk(os.path.join(DST, "images")):
        for fn in sorted(files):
            if fn.lower().endswith((".png", ".gif")):
                p = os.path.join(dirpath, fn)
                n = recolour_image(p)
                if n not in (0, "skip"):
                    report.append((os.path.relpath(p, DST), n))
    for p, n in report:
        print("unmapped pixels kept as-is: %s (%d)" % (p, n))
    print("battery built from walnut")

if __name__ == "__main__":
    sys.exit(main())
