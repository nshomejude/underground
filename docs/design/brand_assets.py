from PIL import Image, ImageFilter
import numpy as np, os
SRC = r"C:\laragon\www\fecapme\screens and logos"
OUT = r"C:\laragon\www\fecapme\public\images\brand"
os.makedirs(OUT, exist_ok=True)
def knockout(im, lo=228, hi=250):
    a = np.asarray(im.convert("RGB")).astype(np.float32)
    m = a.min(axis=2)  # brightness of the darkest channel: white bg -> high
    alpha = np.clip((hi - m) / (hi - lo), 0, 1) * 255
    rgba = np.dstack([a, alpha]).astype(np.uint8)
    out = Image.fromarray(rgba, "RGBA")
    bbox = out.getchannel("A").point(lambda v: 255 if v > 16 else 0).getbbox()
    return out.crop(bbox)
def save(img, name, widths):
    img.save(os.path.join(OUT, f"{name}.png"), optimize=True)
    for w in widths:
        h = round(img.height * w / img.width)
        r = img.resize((w, h), Image.LANCZOS)
        r.save(os.path.join(OUT, f"{name}-{w}.png"), optimize=True)
        r.save(os.path.join(OUT, f"{name}-{w}.webp"), quality=90, method=6)
h = knockout(Image.open(os.path.join(SRC, "01_Logos_and_Emblems", "Horizontal_Logo_High_Resolution.png")))
save(h, "fecapme-logo-horizontal", [240, 480, 960])
em = h.crop((0, 0, round(h.height * 1.02), h.height))
em = em.crop(em.getchannel("A").point(lambda v: 255 if v > 16 else 0).getbbox())
save(em, "fecapme-emblem", [64, 128, 256, 512])
v = knockout(Image.open(os.path.join(SRC, "01_Logos_and_Emblems", "Vertical_Logo_and_Emblem.png")))
save(v, "fecapme-logo-vertical", [240, 480])
s = knockout(Image.open(os.path.join(SRC, "02_Seals_and_Brand_System", "Official_Seal_High_Resolution.png")))
save(s, "fecapme-seal", [128, 256, 512])
# app icons / favicon from the emblem on ivory
def icon(size, pad, bg=(251,248,238,255), name=None):
    c = Image.new("RGBA", (size, size), bg)
    e = em.copy(); e.thumbnail((size - 2*pad, size - 2*pad), Image.LANCZOS)
    c.alpha_composite(e, ((size - e.width)//2, (size - e.height)//2))
    return c
for sz in (192, 512): icon(sz, sz//12).save(os.path.join(OUT, f"app-icon-{sz}.png"), optimize=True)
icon(512, 80).save(os.path.join(OUT, "app-icon-maskable-512.png"), optimize=True)
icon(180, 14).save(os.path.join(OUT, "apple-touch-icon.png"), optimize=True)
icon(64, 2, bg=(0,0,0,0)).save(os.path.join(OUT, "favicon.ico"), sizes=[(16,16),(32,32),(48,48),(64,64)])
print("ok", h.size, em.size, v.size, s.size)
