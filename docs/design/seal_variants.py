"""Generate FECAPME seal variants (Seal_Variants_Board) from the official colour seal.

Usage: python docs/design/seal_variants.py
Writes public/images/brand/seal-variants/fecapme-seal-<variant>[-<size>].png/.webp
"""
from pathlib import Path

import numpy as np
from PIL import Image, ImageChops, ImageFilter, ImageOps

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "public/images/brand/fecapme-seal.png"
OUT = ROOT / "public/images/brand/seal-variants"
SIZES = (128, 256, 512)

INKS = {
    "black": (17, 17, 17),   # monochrome (board #2)
    "green": (0, 122, 61),   # encre verte (board #3)
    "red": (208, 8, 32),     # encre rouge, cta-red (board #4)
    "blue": (22, 54, 160),   # encre bleue (board #7)
}


def square(im: Image.Image) -> Image.Image:
    s = max(im.size)
    canvas = Image.new("RGBA", (s, s), (0, 0, 0, 0))
    canvas.paste(im, ((s - im.width) // 2, (s - im.height) // 2))
    return canvas


def ink(im: Image.Image, rgb) -> Image.Image:
    """One-colour stamp: darkness of the artwork becomes ink coverage."""
    a = np.asarray(im).astype(np.float32) / 255.0
    lum = 0.299 * a[..., 0] + 0.587 * a[..., 1] + 0.114 * a[..., 2]
    cov = np.clip((1.0 - lum) * 1.6, 0, 1) ** 0.85
    # Radial zones (fraction of radius): the dark lettering band is inverted so
    # the text prints as ink on paper, and the rims become thin solid rules,
    # as on the stamp variants of the board.
    h, w = lum.shape
    yy, xx = np.mgrid[0:h, 0:w]
    r = np.hypot(xx - w / 2, yy - h / 2) / (w / 2)
    band = (r > 0.665) & (r < 0.872)
    cov = np.where(band, np.clip((lum - 0.18) * 3.0, 0, 1), cov)
    rims = ((r > 0.872) & (r < 0.892)) | ((r > 0.95) & (r < 0.985)) | ((r > 0.655) & (r < 0.672))
    cov = np.where(rims, 1.0, cov)
    cov = np.where((r >= 0.892) & (r <= 0.95), 0.0, cov)
    cov = cov * a[..., 3]
    out = np.zeros_like(a)
    out[..., :3] = np.array(rgb, dtype=np.float32) / 255.0
    out[..., 3] = cov
    return Image.fromarray((out * 255).astype(np.uint8), "RGBA")


def gold(im: Image.Image) -> Image.Image:
    """Ceremonial gold foil: luminance mapped onto a gold ramp."""
    g = ImageOps.autocontrast(ImageOps.grayscale(im.convert("RGB")), cutoff=1)
    foil = ImageOps.colorize(g, black=(92, 58, 8), mid=(205, 145, 26), white=(250, 222, 140))
    foil.putalpha(im.getchannel("A"))
    return foil


def embossed(im: Image.Image) -> Image.Image:
    """Blind emboss on light paper: relief from the artwork's luminance."""
    g = ImageOps.grayscale(im.convert("RGB")).filter(ImageFilter.GaussianBlur(1.2))
    relief = ImageOps.autocontrast(g.filter(ImageFilter.EMBOSS), cutoff=2)
    paper = Image.new("RGB", im.size, (238, 236, 230))
    lit = ImageChops.multiply(paper, relief.convert("RGB").point(lambda v: 150 + v * 105 // 255))
    lit = lit.convert("RGBA")
    lit.putalpha(im.getchannel("A"))
    return lit


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    base = square(Image.open(SRC).convert("RGBA"))
    variants = {"official": base, "gold": gold(base), "embossed": embossed(base)}
    variants.update({k: ink(base, v) for k, v in INKS.items()})
    for name, im in variants.items():
        for s in SIZES:
            r = im.resize((s, s), Image.LANCZOS)
            r.save(OUT / f"fecapme-seal-{name}-{s}.png", optimize=True)
            r.save(OUT / f"fecapme-seal-{name}-{s}.webp", quality=90, method=4)
    print("wrote", len(variants), "variants to", OUT)


if __name__ == "__main__":
    main()
