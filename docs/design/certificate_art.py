"""Generates the pre-rendered certificate art layers (A4 portrait, 300 dpi) used by dompdf.

    python docs/design/certificate_art.py

Writes to resources/certificates/art/:
  frame-classic.jpg        guilloche green border, gold inner frame, Cameroon flag ribbons,
                           heritage line-art (Monument de la Réunification, Mont Cameroun,
                           la Pagode, palms), map outline and footer microtext. Opaque, so
                           dompdf embeds it without its slow per-pixel alpha path.
  frame-institutional.jpg  gold art-deco frame with green side panels and line-art skylines.
  hologram.png             iridescent security sticker (a printed stand-in: real holograms are
                           physical foils applied after printing).
All drawing is procedural; the only raster input is the brand emblem.
"""

from __future__ import annotations

import math
import os
import random

from PIL import Image, ImageDraw, ImageFilter, ImageFont

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OUT = os.path.join(ROOT, "resources", "certificates", "art")
EMBLEM = os.path.join(ROOT, "public", "images", "brand", "fecapme-emblem-512.png")
FONT_DIR = os.path.join(ROOT, "vendor", "dompdf", "dompdf", "lib", "fonts")

W, H = 2480, 3508  # A4 @ 300 dpi
MM = 300 / 25.4

PAPER = (251, 247, 232)
PAPER_EDGE = (240, 229, 196)
GREEN = (0, 72, 40)
GREEN_DARK = (0, 45, 26)
GREEN_MID = (34, 120, 62)
GREEN_LIGHT = (150, 200, 140)
GOLD = (205, 145, 26)
GOLD_LIGHT = (238, 205, 120)
GOLD_DARK = (150, 100, 20)
LINE = (196, 170, 112)  # heritage line-art sepia
RED = (206, 17, 38)
YELLOW = (252, 209, 22)
FLAG_GREEN = (0, 122, 61)


def mm(v: float) -> int:
    return int(round(v * MM))


def font(size: int, name: str = "DejaVuSans-Bold.ttf") -> ImageFont.FreeTypeFont:
    return ImageFont.truetype(os.path.join(FONT_DIR, name), size)


def blend(a, b, t):
    return tuple(int(a[i] + (b[i] - a[i]) * t) for i in range(3))


def parchment() -> Image.Image:
    img = Image.new("RGB", (W, H), PAPER)
    vign = Image.new("L", (W // 8, H // 8), 0)
    px = vign.load()
    for y in range(H // 8):
        for x in range(W // 8):
            dx = (x - W / 16) / (W / 16)
            dy = (y - H / 16) / (H / 16)
            px[x, y] = int(min(255, max(0, (dx * dx + dy * dy - 0.35) * 200)))
    vign = vign.resize((W, H), Image.BILINEAR)
    img = Image.composite(Image.new("RGB", (W, H), PAPER_EDGE), img, vign)
    # faint security lattice
    d = ImageDraw.Draw(img)
    c = blend(PAPER, GOLD, 0.10)
    for k in range(-40, 120):
        y0 = k * 34
        pts = [(x, y0 + 14 * math.sin(x / 60)) for x in range(0, W + 20, 20)]
        d.line(pts, fill=c, width=1)
    return img


def wave_band(d: ImageDraw.ImageDraw, x0, y0, x1, y1, horizontal: bool, colors, lines=10, amp=None, period=90):
    """Fills a rectangle with interleaved sine strands — the guilloche rope."""
    length = (x1 - x0) if horizontal else (y1 - y0)
    breadth = (y1 - y0) if horizontal else (x1 - x0)
    amp = amp or breadth * 0.42
    mid = (y0 + y1) / 2 if horizontal else (x0 + x1) / 2
    for i in range(lines):
        phase = 2 * math.pi * i / lines
        col = colors[i % len(colors)]
        pts = []
        for t in range(0, int(length) + 6, 5):
            o = mid + amp * math.sin(2 * math.pi * t / period + phase) * math.cos(math.pi * t / (period * 7) + phase / 3)
            pts.append((x0 + t, o) if horizontal else (o, y0 + t))
        d.line(pts, fill=col, width=3)


def rosette(d, cx, cy, R, r, dd, col, width=2, steps=900):
    pts = []
    for i in range(steps + 1):
        t = 6 * math.pi * i / steps
        x = (R - r) * math.cos(t) + dd * math.cos((R - r) / r * t)
        y = (R - r) * math.sin(t) - dd * math.sin((R - r) / r * t)
        pts.append((cx + x, cy + y))
    d.line(pts, fill=col, width=width)


def star(d, cx, cy, r, col):
    pts = []
    for i in range(10):
        a = -math.pi / 2 + i * math.pi / 5
        rr = r if i % 2 == 0 else r * 0.4
        pts.append((cx + rr * math.cos(a), cy + rr * math.sin(a)))
    d.polygon(pts, fill=col)


def flag_vertical(d, cx, y0, y1, width):
    """Vertical tricolour ribbon (green | red + star | yellow) with gold edges."""
    s = width / 3
    x = cx - width / 2
    d.rectangle([x - 6, y0, x + width + 6, y1], fill=GOLD)
    d.rectangle([x, y0, x + s, y1], fill=FLAG_GREEN)
    d.rectangle([x + s, y0, x + 2 * s, y1], fill=RED)
    d.rectangle([x + 2 * s, y0, x + width, y1], fill=YELLOW)
    star(d, cx, (y0 + y1) / 2, s * 0.42, YELLOW)


def flag_chevron(d, x_edge, cy, depth, half, pointing_right: bool):
    """Side ribbon: a tricolour chevron pointing into the page."""
    sgn = 1 if pointing_right else -1
    for i, col in enumerate([GOLD, FLAG_GREEN, RED, YELLOW]):
        inset = i * half * 0.22
        tip = x_edge + sgn * (depth - inset * 0.9)
        d.polygon([(x_edge, cy - half + inset), (tip, cy), (x_edge, cy + half - inset)], fill=col)
    star(d, x_edge + sgn * depth * 0.35, cy, half * 0.14, YELLOW)


def palm(d, x, base, h, col, w=3, lean=0.0):
    top = (x + lean * h, base - h)
    pts = [(x + lean * h * (t / 10) ** 1.4, base - h * t / 10) for t in range(11)]
    d.line(pts, fill=col, width=w + 1)
    L = h * 0.45
    for a in [10, 35, 60, 90, 120, 145, 170]:
        r = math.radians(a)
        frond = [(top[0] + math.cos(r) * L * u / 8, top[1] - math.sin(r) * L * 0.55 * u / 8 + L * 0.6 * (u / 8) ** 2) for u in range(9)]
        d.line(frond, fill=col, width=w)
        for u in range(2, 9):
            fx, fy = frond[u]
            d.line([(fx, fy), (fx + math.cos(r) * 8, fy + 14)], fill=col, width=1)


def reunification_monument(d, cx, base, h, col):
    """Monument de la Réunification: a tapering tower wrapped by a spiral ramp."""
    w0, w1 = h * 0.13, h * 0.05
    d.line([(cx - w0 / 2, base), (cx - w1 / 2, base - h)], fill=col, width=4)
    d.line([(cx + w0 / 2, base), (cx + w1 / 2, base - h)], fill=col, width=4)
    d.line([(cx, base - h), (cx, base - h * 1.12)], fill=col, width=3)
    for i in range(9):
        y = base - h * (0.08 + i * 0.1)
        rw = h * (0.17 - i * 0.012)
        d.arc([cx - rw, y - rw * 0.18, cx + rw, y + rw * 0.18], 0, 360, fill=col, width=3)
        d.arc([cx - rw, y - rw * 0.18 + 14, cx + rw, y + rw * 0.18 + 14], 0, 180, fill=col, width=2)
    d.rectangle([cx - h * 0.42, base, cx + h * 0.42, base + 22], outline=col, width=3)
    for k in range(-6, 7):
        d.line([(cx + k * h * 0.06, base), (cx + k * h * 0.06, base + 22)], fill=col, width=2)


def pagoda(d, cx, base, h, col):
    """La Pagode (Palais du Roi Manga Bell, Douala): tiered roofs over a colonnaded house."""
    bw = h * 0.95
    d.rectangle([cx - bw / 2, base - h * 0.42, cx + bw / 2, base], outline=col, width=3)
    for k in range(9):
        x = cx - bw / 2 + k * bw / 8
        d.line([(x, base - h * 0.42), (x, base)], fill=col, width=2)
        d.arc([x - 10, base - h * 0.30, x + 10 + bw / 8 - 20, base - h * 0.18], 180, 360, fill=col, width=2)
    d.line([(cx - bw / 2, base - h * 0.21), (cx + bw / 2, base - h * 0.21)], fill=col, width=2)
    for t, (wid, y) in enumerate([(1.15, 0.42), (0.75, 0.62), (0.45, 0.80)]):
        rw = bw * wid / 2
        yb = base - h * y
        d.polygon([(cx - rw, yb), (cx - rw * 0.7, yb - h * 0.1), (cx + rw * 0.7, yb - h * 0.1), (cx + rw, yb)], outline=col, width=3)
        if t < 2:
            d.rectangle([cx - rw * 0.55, yb - h * 0.2, cx + rw * 0.55, yb - h * 0.1], outline=col, width=2)
    d.line([(cx, base - h * 0.9), (cx, base - h * 1.02)], fill=col, width=3)


def mountain(d, x0, x1, base, peak_x, peak_h, col, seed=3):
    rnd = random.Random(seed)
    pts = []
    for x in range(int(x0), int(x1) + 1, 12):
        t = (x - peak_x) / ((x1 - x0) / 2)
        y = base - peak_h * math.exp(-3.2 * t * t) * (1 + 0.03 * rnd.random())
        pts.append((x, y))
    d.line(pts, fill=col, width=4)
    # ridges
    for k in range(18):
        sx = peak_x + rnd.uniform(-0.18, 0.18) * (x1 - x0)
        t = (sx - peak_x) / ((x1 - x0) / 2)
        sy = base - peak_h * math.exp(-3.2 * t * t)
        d.line([(sx, sy + 8), (sx + rnd.uniform(-90, 90), sy + rnd.uniform(120, 300))], fill=col, width=2)


def skyline(d, x0, base, col, seed=5, n=14, maxh=260):
    rnd = random.Random(seed)
    x = x0
    for _ in range(n):
        w = rnd.randint(40, 80)
        h = rnd.randint(maxh // 3, maxh)
        d.rectangle([x, base - h, x + w, base], outline=col, width=2)
        for yy in range(int(base - h + 18), int(base), 26):
            d.line([(x + 8, yy), (x + w - 8, yy)], fill=col, width=1)
        x += w + rnd.randint(4, 18)


CAMEROON = [(0.55, 0.0), (0.62, 0.08), (0.58, 0.2), (0.7, 0.32), (0.66, 0.42), (0.78, 0.5), (0.95, 0.56), (1.0, 0.7),
            (0.92, 0.82), (0.95, 1.0), (0.55, 0.96), (0.2, 0.98), (0.1, 0.9), (0.18, 0.78), (0.0, 0.62), (0.18, 0.5),
            (0.35, 0.48), (0.45, 0.35), (0.5, 0.18)]


def map_outline(d, x, y, w, h, col):
    pts = [(x + px * w, y + py * h) for px, py in CAMEROON]
    d.line(pts + [pts[0]], fill=col, width=3)


SEPIA = (170, 138, 82)


def monument_rich(d, cx, base, h, col, thin):
    """Monument de la Réunification: tapering shaft, spiral ramp bands, crown spire and stepped plinth."""
    w0, w1 = h * 0.16, h * 0.06
    for side in (-1, 1):
        d.line([(cx + side * w0 / 2, base), (cx + side * w1 / 2, base - h)], fill=col, width=5)
        d.line([(cx + side * w0 * 0.3, base), (cx + side * w1 * 0.25, base - h)], fill=thin, width=2)
    d.line([(cx, base - h), (cx, base - h * 1.18)], fill=col, width=4)
    d.polygon([(cx - w1, base - h), (cx, base - h * 1.06), (cx + w1, base - h)], outline=col, width=3)
    turns = 11
    for i in range(turns):
        t = i / turns
        y = base - h * (0.06 + t * 0.86)
        rw = h * (0.21 - t * 0.13)
        th = rw * 0.22
        d.arc([cx - rw, y - th, cx + rw, y + th], 0, 180, fill=col, width=4)
        d.arc([cx - rw, y - th - 10, cx + rw, y + th - 10], 0, 180, fill=thin, width=2)
        d.arc([cx - rw, y - th, cx + rw, y + th], 180, 360, fill=thin, width=2)
        for k in range(-5, 6):
            xx = cx + k * rw / 6
            yy = y + th * math.sqrt(max(0.0, 1 - (k / 6) ** 2))
            d.line([(xx, yy), (xx, yy - 10)], fill=thin, width=1)
    for step, wd in enumerate([0.55, 0.47, 0.39]):
        y = base + step * 18
        d.rectangle([cx - h * wd, y, cx + h * wd, y + 18], outline=col, width=3)
    for k in range(-12, 13):
        d.line([(cx + k * h * 0.04, base + 36), (cx + k * h * 0.04, base + 54)], fill=thin, width=2)


def mountain_rich(d, x0, x1, base, peak_x, peak_h, col, thin, seed=3):
    """Mont Cameroun: twin-shouldered massif with hatched flanks and a foothill ridge."""
    rnd = random.Random(seed)
    def prof(x):
        t = (x - peak_x) / ((x1 - x0) / 2)
        return base - peak_h * (0.86 * math.exp(-4.2 * t * t) + 0.22 * math.exp(-9 * (t + 0.35) ** 2)) * (1 + 0.012 * math.sin(x / 9))
    pts = [(x, prof(x)) for x in range(int(x0), int(x1) + 1, 8)]
    d.line(pts, fill=col, width=5)
    for x in range(int(x0) + 30, int(x1) - 30, 22):
        y = prof(x)
        L = (base - y) * rnd.uniform(0.25, 0.7)
        slope = 1 if x < peak_x else -1
        d.line([(x, y + 6), (x - slope * L * 0.25, y + L)], fill=thin, width=2)
    hill = [(x, base - mm(6) - mm(3) * math.sin((x - x0) / mm(14))) for x in range(int(x0) - mm(20), int(x1) + mm(20), 10)]
    d.line(hill, fill=col, width=3)


def palm_rich(d, x, base, h, col, thin, lean=0.0):
    top = (x + lean * h, base - h)
    trunk = [(x + lean * h * (t / 12) ** 1.6, base - h * t / 12) for t in range(13)]
    d.line(trunk, fill=col, width=5)
    for i in range(1, 12):
        tx, ty = trunk[i]
        d.line([(tx - 7, ty), (tx + 7, ty - 3)], fill=thin, width=2)
    L = h * 0.5
    for a in [5, 25, 48, 72, 95, 120, 145, 168, 182]:
        r = math.radians(a)
        frond = [(top[0] + math.cos(r) * L * u / 10, top[1] - math.sin(r) * L * 0.5 * u / 10 + L * 0.65 * (u / 10) ** 2) for u in range(11)]
        d.line(frond, fill=col, width=3)
        for u in range(2, 11):
            fx, fy = frond[u]
            ln = 22 * (1 - u / 13)
            d.line([(fx, fy), (fx + math.cos(r + 0.9) * ln, fy + ln)], fill=thin, width=2)
            d.line([(fx, fy), (fx + math.cos(r - 0.9) * ln, fy + ln)], fill=thin, width=2)


def skyline_rich(d, x0, x1, base, col, thin, seed=5):
    rnd = random.Random(seed)
    x = x0
    while x < x1:
        w = rnd.randint(mm(3), mm(7))
        h = rnd.randint(mm(5), mm(20))
        d.rectangle([x, base - h, x + w, base], outline=col, width=3)
        for yy in range(int(base - h + 14), int(base) - 6, 18):
            for xx in range(int(x + 8), int(x + w - 8), 16):
                d.rectangle([xx, yy, xx + 6, yy + 8], outline=thin, width=1)
        if rnd.random() < 0.3:
            d.line([(x + w / 2, base - h), (x + w / 2, base - h - mm(3))], fill=col, width=2)
        x += w + rnd.randint(4, 30)


def heritage(img: Image.Image, with_pagoda: bool = True):
    layer = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    col = SEPIA + (205,)
    thin = SEPIA + (140,)
    ground = mm(224)
    mountain_rich(d, mm(45), mm(170), ground - mm(6), mm(106), mm(36), col, thin)
    skyline_rich(d, mm(140), mm(186), ground, col, thin)
    monument_rich(d, mm(172), mm(186), mm(58), col, thin)
    if with_pagoda:
        pagoda(d, mm(44), mm(218), mm(40), col)
    for x, h, lean in [(24, 30, -0.08), (32, 38, 0.1), (60, 26, -0.1), (70, 32, 0.06), (82, 20, -0.05), (92, 16, 0.08),
                       (128, 18, -0.08), (138, 24, 0.05), (152, 20, -0.06), (190, 28, 0.08)]:
        palm_rich(d, mm(x), ground + mm(4), mm(h), col, thin, lean=lean)
    for k in range(40):
        bx = mm(22) + k * mm(4.2)
        d.arc([bx, ground - mm(1), bx + mm(5), ground + mm(3)], 180, 360, fill=thin, width=2)
    d.line([(mm(20), ground + mm(4)), (mm(190), ground + mm(4))], fill=col, width=3)
    map_outline(d, mm(26), mm(26), mm(26), mm(40), SEPIA + (130,))
    em = Image.open(EMBLEM).convert("RGBA").resize((mm(85), mm(85)), Image.LANCZOS)
    a = em.split()[3]
    tint = Image.new("RGBA", em.size, SEPIA + (0,))
    tint.putalpha(a.point(lambda v: int(v * 0.13)))
    layer.alpha_composite(tint, (mm(105) - mm(42), mm(122)))
    img.paste(layer, (0, 0), layer)


def fleuron(d, cx, cy, s, col, flip=1):
    """A small gold fleur ornament: centre lozenge with curled leaves."""
    d.polygon([(cx, cy - s), (cx + s * 0.55, cy), (cx, cy + s), (cx - s * 0.55, cy)], fill=col)
    for sy in (-1, 1):
        d.arc([cx + flip * s * 0.2, cy + sy * s * 0.15 - s * 0.8, cx + flip * s * 0.2 + s * 1.6, cy + sy * s * 0.15 + s * 0.8], 200 if flip > 0 else -20, 340 if flip > 0 else 160, fill=col, width=5)


def cartouche() -> Image.Image:
    """Ornate company-name cartouche: parchment panel, gold double rule, scroll ends with fleurons."""
    w, h = 2060, 300
    img = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    r = h // 2 - 20
    body = [r + 60, 20, w - r - 60, h - 20]
    d.rounded_rectangle([60, 20, w - 60, h - 20], radius=r, fill=(246, 236, 206, 245))
    for inset, wd, c in [(0, 9, GOLD), (14, 3, GOLD_DARK), (24, 3, GOLD_LIGHT)]:
        d.rounded_rectangle([60 + inset, 20 + inset, w - 60 - inset, h - 20 - inset], radius=max(10, r - inset), outline=c, width=wd)
    # scroll ends: curled volutes around a gold quatrefoil fleuron, with a tendril rule inward
    for side in (-1, 1):
        cx = w / 2 + side * (w / 2 - 78)
        cy = h / 2
        for dy in (-1, 1):
            d.arc([cx - 70, cy + dy * 52 - 52, cx + 70, cy + dy * 52 + 52], 0, 360, fill=GOLD, width=7)
            d.arc([cx - 44, cy + dy * 52 - 30, cx + 44, cy + dy * 52 + 30], 0, 360, fill=GOLD_DARK, width=3)
        for ang in range(0, 360, 90):
            r0 = math.radians(ang)
            px, py = cx + 26 * math.cos(r0), cy + 26 * math.sin(r0)
            d.ellipse([px - 20, py - 20, px + 20, py + 20], fill=GOLD)
        d.ellipse([cx - 14, cy - 14, cx + 14, cy + 14], fill=GOLD_DARK)
        fleuron(d, cx - side * 150, cy, 40, GOLD, flip=-side)
        d.line([(cx - side * 200, cy), (cx - side * 330, cy)], fill=GOLD, width=5)
        d.ellipse([cx - side * 330 - 9, cy - 9, cx - side * 330 + 9, cy + 9], fill=GOLD)
    # gold double rule with centre diamond under the name
    y = h - 72
    d.line([(w * 0.28, y), (w * 0.72, y)], fill=GOLD, width=3)
    d.line([(w * 0.30, y + 9), (w * 0.70, y + 9)], fill=GOLD_DARK, width=2)
    return img


def footer_micro(d, y, text, color, size=22):
    f = font(size, "DejaVuSans.ttf")
    line = (text + "  •  ") * 6
    w = d.textlength(line, font=f)
    d.text(((W - w) / 2 if w < W else mm(18), y), line, font=f, fill=color)


def frame_classic() -> Image.Image:
    img = parchment()
    heritage(img)
    d = ImageDraw.Draw(img)
    band = mm(13)
    # green guilloche band
    for box, hor in [((0, 0, W, band), True), ((0, H - band, W, H), True), ((0, 0, band, H), False), ((W - band, 0, W, H), False)]:
        d.rectangle(box, fill=GREEN)
    strands = [GREEN_MID, GREEN_LIGHT, (70, 150, 90), (200, 230, 190)]
    wave_band(d, 0, 0, W, band, True, strands, lines=18, period=110)
    wave_band(d, 0, H - band, W, H, True, strands, lines=18, period=110)
    wave_band(d, 0, 0, band, H, False, strands, lines=18, period=110)
    wave_band(d, W - band, 0, W, H, False, strands, lines=18, period=110)
    # outer gold hairline and inner gold frames
    d.rectangle([mm(1.6), mm(1.6), W - mm(1.6), H - mm(1.6)], outline=GOLD_LIGHT, width=4)
    for inset, wdt, col in [(band - 3, 4, GOLD_DARK), (band, mm(1.1), GOLD_LIGHT), (band + mm(1.1), mm(1.0), GOLD), (band + mm(2.1), 4, GOLD_DARK), (band + mm(5.2), 5, GOLD), (band + mm(6.3), 3, GOLD_LIGHT)]:
        d.rectangle([inset, inset, W - inset, H - inset], outline=col, width=wdt)
    # microtext ribbon between the gold rules
    f = font(21, "DejaVuSans.ttf")
    micro = "FECAPME • FÉDÉRATION CAMEROUNAISE DES PETITES ET MOYENNES ENTREPRISES • CAMEROONIAN FEDERATION OF SMALL AND MEDIUM SIZED ENTERPRISES • "
    y_top = band + mm(2.4)
    y_bot = H - band - mm(4.6)
    for y in (y_top, y_bot):
        for x0, x1 in [(band + mm(10), W / 2 - mm(11)), (W / 2 + mm(11), W - band - mm(10))]:
            txt = micro * 2
            while d.textlength(txt, font=f) > x1 - x0:
                txt = txt[:-1]
            d.text((x0, y), txt, font=f, fill=GOLD_DARK)
    # corner rosettes
    for cx, cy in [(band + mm(3), band + mm(3)), (W - band - mm(3), band + mm(3)), (band + mm(3), H - band - mm(3)), (W - band - mm(3), H - band - mm(3))]:
        d.ellipse([cx - mm(7), cy - mm(7), cx + mm(7), cy + mm(7)], fill=PAPER, outline=GOLD, width=5)
        rosette(d, cx, cy, mm(6.4), mm(1.75), mm(2.5), GREEN_MID, 2)
        rosette(d, cx, cy, mm(3.6), mm(1.0), mm(1.4), GOLD_DARK, 2)
    # flag ribbons: top/bottom centre, left/right middle
    flag_vertical(d, W / 2, 0, band + mm(4), mm(15))
    flag_vertical(d, W / 2, H - band - mm(4), H, mm(15))
    flag_chevron(d, 0, H * 0.485, mm(17), mm(11), True)
    flag_chevron(d, W, H * 0.485, mm(17), mm(11), False)
    # footer microtext under the frame (on the green band, light)
    f2 = font(20, "DejaVuSans.ttf")
    t = "FECAPME • FÉDÉRATION CAMEROUNAISE DES PETITES ET MOYENNES ENTREPRISES • CAMEROONIAN FEDERATION OF SMALL AND MEDIUM SIZED ENTERPRISES"
    tw = d.textlength(t, font=f2)
    d.rectangle([(W - tw) / 2 - 20, H - mm(5.2), (W + tw) / 2 + 20, H - mm(1.8)], fill=GREEN_DARK)
    d.text(((W - tw) / 2, H - mm(4.9)), t, font=f2, fill=GOLD_LIGHT)
    return img


def frame_institutional() -> Image.Image:
    img = parchment()
    layer = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    col = LINE + (150,)
    # line-art skylines (Douala left, Yaoundé right) and Mont Cameroun lower left
    reunification_monument(d, mm(26), mm(92), mm(55), col)
    skyline(d, mm(36), mm(92), col, seed=9, n=4, maxh=mm(20))
    skyline(d, mm(170), mm(84), col, seed=11, n=3, maxh=mm(22))
    # Monument du Cinquantenaire style twin blades
    d.polygon([(mm(184), mm(140)), (mm(196), mm(98)), (mm(200), mm(140))], outline=col, width=4)
    d.polygon([(mm(196), mm(140)), (mm(186), mm(104)), (mm(204), mm(140))], outline=col, width=4)
    mountain(d, mm(8), mm(95), mm(270), mm(40), mm(38), col, seed=4)
    map_outline(d, mm(176), mm(22), mm(24), mm(36), LINE + (110,))
    em = Image.open(EMBLEM).convert("RGBA").resize((mm(110), mm(110)), Image.LANCZOS)
    a = em.split()[3].point(lambda v: int(v * 0.10))
    tint = Image.new("RGBA", em.size, LINE + (0,))
    tint.putalpha(a)
    layer.alpha_composite(tint, (mm(105) - mm(55), mm(150)))
    img.paste(layer, (0, 0), layer)
    d = ImageDraw.Draw(img)
    # green diagonal side panels with gold edges and a maze pattern
    for left in (True, False):
        x0 = 0 if left else W
        s = 1 if left else -1
        poly = [(x0, mm(118)), (x0 + s * mm(30), mm(150)), (x0 + s * mm(30), mm(210)), (x0, mm(240))]
        d.polygon(poly, fill=GREEN)
        d.line(poly[1:3], fill=GOLD, width=8)
        d.line([poly[0], poly[1]], fill=GOLD, width=8)
        d.line([poly[2], poly[3]], fill=GOLD, width=8)
        for k in range(10):
            yy = mm(140) + k * mm(9)
            d.line([(x0 + s * mm(4), yy), (x0 + s * mm(20), yy), (x0 + s * mm(20), yy + mm(5))], fill=GOLD_DARK, width=3)
    # gold frame
    for inset, wdt, col2 in [(mm(3), mm(2.2), GOLD), (mm(6), 4, GOLD_DARK), (mm(7.5), 3, GOLD_LIGHT)]:
        d.rectangle([inset, inset, W - inset, H - inset], outline=col2, width=wdt)
    # art-deco corner triangles
    for cx, cy, sx, sy in [(0, 0, 1, 1), (W, 0, -1, 1), (0, H, 1, -1), (W, H, -1, -1)]:
        for k, c in enumerate([GOLD, GREEN, GOLD_LIGHT]):
            L = mm(22 - k * 6)
            d.polygon([(cx + sx * mm(3), cy + sy * mm(3)), (cx + sx * L, cy + sy * mm(3)), (cx + sx * mm(3), cy + sy * L)], fill=c)
    return img


def hologram() -> Image.Image:
    size = (600, 560)
    img = Image.new("RGB", size, PAPER)
    holo = Image.new("RGB", size)
    px = holo.load()
    for y in range(size[1]):
        for x in range(size[0]):
            t = (x + y) / (size[0] + size[1])
            u = math.sin(x / 23.0) * math.cos(y / 31.0)
            r = int(200 + 45 * math.sin(6.28 * (t * 2.2) + u))
            g = int(205 + 40 * math.sin(6.28 * (t * 2.2) + 2.1 + u))
            b = int(215 + 40 * math.sin(6.28 * (t * 2.2) + 4.2 + u))
            px[x, y] = (min(255, r), min(255, g), min(255, b))
    d = ImageDraw.Draw(holo)
    for k in range(-size[1], size[0], 9):
        d.line([(k, 0), (k + size[1], size[1])], fill=(235, 235, 245), width=1)
    em = Image.open(EMBLEM).convert("RGBA").resize((330, 330), Image.LANCZOS)
    gray = em.convert("LA").convert("RGBA")
    r, g, b, a = gray.split()
    silver = Image.merge("RGBA", (r.point(lambda v: 90 + v // 2), g.point(lambda v: 95 + v // 2), b.point(lambda v: 110 + v // 2), a.point(lambda v: int(v * 0.85))))
    holo.paste(silver, ((size[0] - 330) // 2, 40), silver)
    f = font(64)
    tw = d.textlength("FECAPME", font=f)
    d.text(((size[0] - tw) / 2 + 3, 423), "FECAPME", font=f, fill=(110, 110, 130))
    d.text(((size[0] - tw) / 2, 420), "FECAPME", font=f, fill=(248, 248, 255))
    mask = Image.new("L", size, 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, size[0] - 1, size[1] - 1], radius=36, fill=255)
    img.paste(holo, (0, 0), mask)
    ImageDraw.Draw(img).rounded_rectangle([2, 2, size[0] - 3, size[1] - 3], radius=36, outline=(190, 175, 140), width=5)
    return img


def main() -> None:
    os.makedirs(OUT, exist_ok=True)
    frame_classic().save(os.path.join(OUT, "frame-classic.jpg"), quality=82, optimize=True, dpi=(300, 300))
    frame_institutional().save(os.path.join(OUT, "frame-institutional.jpg"), quality=82, optimize=True, dpi=(300, 300))
    hologram().save(os.path.join(OUT, "hologram.jpg"), quality=88, dpi=(300, 300))
    cartouche().save(os.path.join(OUT, "cartouche.png"), optimize=True)
    print("written to", OUT)


if __name__ == "__main__":
    main()
