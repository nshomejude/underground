"""Side-by-side parity of a rendered certificate PDF against its mockup.

    python docs/design/certificate_parity.py <certificate.pdf> "<mockup.png>" <out-side.png>

Rasterises page 1 with PyMuPDF at the mockup's height and writes [render | mockup], max 1600 px wide.
"""

import sys

import fitz
from PIL import Image, ImageDraw


def main(pdf: str, mockup: str, out: str) -> None:
    ref = Image.open(mockup).convert("RGB")
    page = fitz.open(pdf)[0]
    zoom = ref.height / page.rect.height
    pix = page.get_pixmap(matrix=fitz.Matrix(zoom, zoom))
    ours = Image.frombytes("RGB", (pix.width, pix.height), pix.samples).resize(ref.size)
    side = Image.new("RGB", (ref.width * 2 + 20, ref.height + 40), "white")
    side.paste(ours, (0, 40))
    side.paste(ref, (ref.width + 20, 40))
    d = ImageDraw.Draw(side)
    d.text((10, 12), "BUILD (dompdf)", fill="black")
    d.text((ref.width + 30, 12), "MOCKUP", fill="black")
    if side.width > 1600:
        side = side.resize((1600, int(side.height * 1600 / side.width)), Image.LANCZOS)
    side.save(out)


if __name__ == "__main__":
    main(*sys.argv[1:4])
