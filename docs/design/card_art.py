"""Generates the membership-card art layers (design agent 6).

INTERIM art cropped from the Premium_Membership_Card mockup with the text
regions painted out. Written to resources/cards/art/ (read from disk by the
dompdf card view) and public/images/fx/card/ (web component).

Re-run: python docs/design/card_art.py
"""
import math
from pathlib import Path

from PIL import Image, ImageDraw

ROOT = Path(__file__).resolve().parents[2]
SRC = Path(r"C:\laragon\www\fecapme\screens and logos\04_Membership_Cards_and_Stationery\Premium_Membership_Card_Front_and_Back.png")
OUTS = [ROOT / "resources/cards/art", ROOT / "public/images/fx/card"]
SCALE = 2  # the mockup card is ~337 dpi at CR80 size; x2 gives a ~670 dpi print master

im = Image.open(SRC).convert("RGB")


def fill(img, box, ref=None, dark_text=False):
    """Inpaint the text glyphs inside box (light glyphs on dark, or dark on light)."""
    import cv2
    import numpy as np

    a = np.array(img)
    lum = a.mean(axis=2)
    mask = np.zeros(lum.shape, np.uint8)
    for x0, y0, x1, y1 in (box if isinstance(box[0], tuple) else [box]):
        sub = lum[y0:y1, x0:x1]
        mask[y0:y1, x0:x1] = ((sub < 120) if dark_text else (sub > 70)).astype(np.uint8) * 255
    mask = cv2.dilate(mask, np.ones((5, 5), np.uint8), iterations=2)
    out = cv2.inpaint(a, mask, 9, cv2.INPAINT_TELEA)
    img.paste(Image.fromarray(out))


def rounded(img, r, corners):
    w, h = img.size
    m = Image.new("L", img.size, 0)
    d = ImageDraw.Draw(m)
    d.rounded_rectangle((0, 0, w - 1, h - 1), r, fill=255)
    for c in ("tl", "tr", "bl", "br"):
        if c not in corners:
            x = 0 if c[1] == "l" else w - r
            y = 0 if c[0] == "t" else h - r
            m.paste(255, (x, y, x + r, y + r))
    img = img.convert("RGBA")
    img.putalpha(m)
    return img


def save(img, name):
    img = img.resize((img.width * SCALE, img.height * SCALE), Image.Resampling.LANCZOS)
    for out in OUTS:
        out.mkdir(parents=True, exist_ok=True)
        img.save(out / f"{name}.png", optimize=True)


# FRONT: the card spans x 200..1335, y 27..533 in the mockup.
panel = im.crop((200, 27, 556, 533))
# emblem, wordmark, federation names and chip (each re-placed as its own layer)
fill(panel, ((30, 30, 250, 205), (30, 205, 280, 262), (30, 262, 268, 330), (80, 340, 195, 440)))
# The mockup card is 2.24:1; CR80 is 1.586:1. Narrow the plain green field so the
# panel keeps its art proportions at card height (removes 93 px of flat green).
narrow = panel.crop((93, 0, panel.width, panel.height))
save(rounded(narrow, 26, ("tl", "bl")), "front-panel")
save(im.crop((285, 371, 389, 463)), "chip")
save(rounded(im.crop((1190, 398, 1306, 512)), 12, ("tl", "tr", "bl", "br")), "hologram")
def feather(img, edge):
    """Fade the crop's edges to transparent so line art blends into the card paper."""
    import numpy as np

    img = img.convert("RGBA")
    w, h = img.size
    ys, xs = np.mgrid[0:h, 0:w]
    d = np.minimum.reduce([xs, w - 1 - xs, ys, h - 1 - ys]).astype(float)
    a = np.clip(d / edge, 0, 1) ** 1.5
    img.putalpha(Image.fromarray((a * 255).astype("uint8")))
    return img


save(feather(im.crop((1022, 92, 1168, 445)), 24), "monument")

# BACK: the card spans x 200..1335, y 556..993.
band = im.crop((200, 556, 1335, 628))
fill(band, (40, 12, 230, 62))
fill(band, (470, 12, 1010, 62))
# Keep the band's aspect at CR80 width (7.7 mm tall): crop to 800 px wide.
# Pattern sits only between the wordmark and the motto; both text zones are plain
# green so the gold type stays fully legible.
wide = band.crop((240, 0, 330, 72)).resize((800, 72), Image.Resampling.BICUBIC)
wide.paste(band.crop((0, 0, 210, 72)), (0, 0))
pat = band.crop((335, 0, 495, 72))
m = Image.new("L", pat.size, 0)
ImageDraw.Draw(m).rectangle((0, 0, pat.width, 72), fill=255)
fade = Image.linear_gradient("L").rotate(90).resize((30, 72))
m.paste(fade.transpose(Image.Transpose.FLIP_LEFT_RIGHT), (pat.width - 30, 0))
m.paste(fade, (0, 0))
wide.paste(pat, (140, 0), m)
save(rounded(wide, 26, ("tl", "tr")), "back-band")
save(feather(im.crop((203, 636, 592, 866)), 20), "douala")
cmap = im.crop((1118, 722, 1300, 990))
fill(cmap, (0, 0, 92, 160), dark_text=True)
save(feather(cmap, 22), "cameroon-map")

# Flag of Cameroon, drawn (not cropped).
W, H = 300, 200
flag = Image.new("RGB", (W, H), "#007a5e")
d = ImageDraw.Draw(flag)
d.rectangle((100, 0, 199, H), fill="#ce1126")
d.rectangle((200, 0, W, H), fill="#fcd116")
pts = []
for i in range(10):
    a = -math.pi / 2 + i * math.pi / 5
    rad = 30 if i % 2 == 0 else 12
    pts.append((150 + rad * math.cos(a), 100 + rad * math.sin(a)))
d.polygon(pts, fill="#fcd116")
for out in OUTS:
    flag.save(out / "flag-cm.png", optimize=True)

# Contact icons (Lucide paths) rasterised for dompdf, whose SVG support is partial.
import fitz  # PyMuPDF

ICONS = {
    "icon-web": '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
    "icon-mail": '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"/><rect x="2" y="4" width="20" height="16" rx="2"/>',
    "icon-phone": '<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"/>',
    "icon-pin": '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
}
for name, paths in ICONS.items():
    svg = ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" '
           'stroke="#0d3b2c" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + paths + '</svg>')
    pix = fitz.open(stream=svg.encode(), filetype="svg")[0].get_pixmap(matrix=fitz.Matrix(8, 8), alpha=True)
    for out in OUTS:
        pix.save(str(out / f"{name}.png"))
print("ok")
