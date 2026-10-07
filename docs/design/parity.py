"""Visual parity check: screenshot a page with headless Chrome and compare it with a design mockup.

Usage:
  python docs/design/parity.py <url> "<mockup.png>" <out_prefix> [--width 1536] [--height 1024] [--full]

Writes <out_prefix>-shot.png (the page), <out_prefix>-side.png (mockup | page) and
<out_prefix>-diff.png (heat map), and prints an SSIM score (1.0 = identical).
Generated mockups are not pixel-exact references (AI renders, photos, fake text), so use the
side-by-side image to judge layout, spacing, colour and typography; SSIM is a regression signal.
"""
import argparse
import os
import subprocess
import sys

import numpy as np
from PIL import Image
from skimage.metrics import structural_similarity

CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"


def screenshot(url: str, out: str, width: int, height: int) -> None:
    profile = os.path.normpath(os.path.abspath(out + "-profile"))
    subprocess.run([
        CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1",
        f"--user-data-dir={profile}", f"--window-size={width},{height}",
        "--virtual-time-budget=8000", f"--screenshot={os.path.normpath(os.path.abspath(out))}", url,
    ], check=True, capture_output=True, timeout=120)


def main() -> int:
    p = argparse.ArgumentParser()
    p.add_argument("url")
    p.add_argument("mockup")
    p.add_argument("out")
    p.add_argument("--width", type=int)
    p.add_argument("--height", type=int)
    p.add_argument("--full", action="store_true", help="use the mockup height (long pages)")
    a = p.parse_args()

    mock = Image.open(a.mockup).convert("RGB")
    width = a.width or mock.width
    height = a.height or (mock.height if a.full or not a.height else a.height)
    shot_path = a.out + "-shot.png"
    os.makedirs(os.path.dirname(os.path.abspath(shot_path)), exist_ok=True)
    screenshot(a.url, shot_path, width, height)

    shot = Image.open(shot_path).convert("RGB").resize(mock.size, Image.LANCZOS)
    side = Image.new("RGB", (mock.width * 2 + 16, mock.height), (255, 255, 255))
    side.paste(mock, (0, 0))
    side.paste(shot, (mock.width + 16, 0))
    side.save(a.out + "-side.png")

    g1 = np.asarray(mock.convert("L"), dtype=np.float32)
    g2 = np.asarray(shot.convert("L"), dtype=np.float32)
    score, diff = structural_similarity(g1, g2, full=True, data_range=255)
    heat = (np.clip(1 - diff, 0, 1) * 255).astype(np.uint8)
    Image.fromarray(heat).save(a.out + "-diff.png")
    print(f"SSIM {score:.3f}  shot={shot_path}  side={a.out}-side.png")
    return 0


if __name__ == "__main__":
    sys.exit(main())
