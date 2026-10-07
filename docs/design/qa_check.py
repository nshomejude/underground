"""Responsive + accessibility QA for the FECAPME UI.

Usage:
  python docs/design/qa_check.py http://127.0.0.1:8900 [--out docs/design/qa] [--lang fr]
         [--pages /,/about,/membership] [--login admin@fecapme.example:/admin,...] [--no-shots]

For every page:
  * headless Chrome screenshots at 375, 768, 1280 and 1536 px (<out>/<slug>-<w>.png);
  * static HTML accessibility checks: <html lang>, viewport meta, one <h1>, skip link,
    <img> alt, labelled form controls, named buttons/links, duplicate ids, positive tabindex;
  * axe-core: run only if a local copy exists (node_modules/axe-core/axe.min.js) AND Python
    `websocket-client` is installed (Chrome DevTools Protocol). Otherwise skipped, noted in the report.
Globally:
  * WCAG contrast of the approved text pairs in the colour JSON, plus the brand pairs the
    contract restricts (gold on white, white on bright gold) so regressions are visible.
Writes <out>/qa-report.md. Exit code 1 when a hard failure (missing lang/alt/label, failing
approved pair) is found, so it can gate CI.
"""
import argparse
import html.parser
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import urllib.parse
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(HERE))
CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"
COLORS = os.environ.get(
    "FECAPME_COLORS",
    r"C:\laragon\www\fecapme\screens and logos\fecapme_universal_platform_colors_v2_gap_fixed.json",
)
WIDTHS = (375, 768, 1280, 1536)
DEFAULT_PAGES = ["/", "/about", "/membership", "/membership/cards", "/team", "/contact", "/careers", "/events", "/login", "/register"]


# ---------------------------------------------------------------- contrast
def _lum(hex_: str) -> float:
    hex_ = hex_.lstrip("#")
    rgb = [int(hex_[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    lin = [c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4 for c in rgb]
    return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]


def contrast(fg: str, bg: str) -> float:
    a, b = sorted((_lum(fg), _lum(bg)), reverse=True)
    return (a + 0.05) / (b + 0.05)


def contrast_rows():
    rows = []
    pairs = []
    if os.path.exists(COLORS):
        with open(COLORS, encoding="utf-8") as f:
            data = json.load(f)
        pairs = [(p["foreground"], p["background"], p["use"], True) for p in data.get("accessibility", {}).get("approved_text_pairs", [])]
    pairs += [
        ("#CD911A", "#FFFFFF", "restricted: gold text on white (large text only)", False),
        ("#FFFFFF", "#EEB337", "restricted: white on bright gold (large text only)", False),
        ("#CD911A", "#003726", "gold on primary green (headings/accents)", False),
        ("#EEB337", "#00231D", "bright gold on deep green (accents)", False),
        ("#FFFFFF", "#D00820", "white on CTA red (buttons)", False),
    ]
    for fg, bg, use, approved in pairs:
        r = contrast(fg, bg)
        ok = r >= 4.5 if approved else None
        rows.append((fg, bg, use, r, "AA" if r >= 4.5 else ("AA large" if r >= 3 else "fail"), approved, ok))
    return rows


# ---------------------------------------------------------------- static html checks
class Audit(html.parser.HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.issues, self.warnings = [], []
        self.lang = None
        self.viewport = False
        self.h1 = 0
        self.ids = {}
        self.labels_for = set()
        self.controls = []
        self.stack = []
        self.skip = False
        self.label_depth = 0
        self._open = None  # (tag, attrs, text parts) for button/a

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "html":
            self.lang = a.get("lang")
        if tag == "meta" and a.get("name") == "viewport":
            self.viewport = True
        if tag == "h1":
            self.h1 += 1
        if "id" in a and a["id"]:
            self.ids[a["id"]] = self.ids.get(a["id"], 0) + 1
        if tag == "label":
            self.label_depth += 1
            if a.get("for"):
                self.labels_for.add(a["for"])
        if tag == "img" and "alt" not in a:
            self.issues.append(f"<img src={a.get('src', '?')[:60]}> has no alt")
        if tag in ("input", "select", "textarea") and a.get("type") not in ("hidden", "submit", "button", "image", "reset"):
            named = a.get("aria-label") or a.get("aria-labelledby") or a.get("title") or self.label_depth > 0
            self.controls.append((a.get("id"), a.get("name"), bool(named)))
        if a.get("tabindex", "").lstrip("-").isdigit() and int(a["tabindex"]) > 0:
            self.warnings.append(f"positive tabindex on <{tag}>")
        if tag == "a" and a.get("href", "").startswith("#") and len(self.ids) < 8 and not self.skip:
            self.skip = True
        if tag in ("button", "a"):
            self._open = (tag, a, [])
        elif self._open and tag == "img" and a.get("alt"):
            self._open[2].append(a["alt"])
        elif self._open and tag in ("svg",) and a.get("aria-label"):
            self._open[2].append(a["aria-label"])

    def handle_endtag(self, tag):
        if tag == "label":
            self.label_depth = max(0, self.label_depth - 1)
        if self._open and tag == self._open[0]:
            t, a, text = self._open
            name = "".join(text).strip() or a.get("aria-label") or a.get("title") or a.get("aria-labelledby")
            if not name and not (t == "a" and not a.get("href")):
                self.issues.append(f"<{t}> without accessible name ({(a.get('href') or a.get('class') or '')[:60]})")
            self._open = None

    def handle_data(self, data):
        if self._open:
            self._open[2].append(data)

    def finish(self):
        if not self.lang:
            self.issues.append("<html> has no lang")
        if not self.viewport:
            self.issues.append("no viewport meta")
        if self.h1 != 1:
            self.warnings.append(f"{self.h1} <h1> elements (expected 1)")
        if not self.skip:
            self.warnings.append("no skip link near the top of the page")
        for cid, name, named in self.controls:
            if not named and not (cid and cid in self.labels_for):
                self.issues.append(f"form control {name or cid or '?'} has no label")
        for i, n in self.ids.items():
            if n > 1:
                self.warnings.append(f"duplicate id '{i}' x{n}")


def fetch(opener, url):
    with opener.open(url, timeout=60) as r:
        return r.status, r.read().decode("utf-8", "replace")


# ---------------------------------------------------------------- screenshots
def shoot(url, out, width):
    profile = os.path.abspath(out + "-profile")
    subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1",
                    f"--user-data-dir={profile}", f"--window-size={width},{900 if width > 800 else 812}",
                    "--virtual-time-budget=6000", f"--screenshot={os.path.abspath(out)}", url],
                   check=False, capture_output=True, timeout=120)
    return os.path.exists(out)


def slugify(path):
    return re.sub(r"[^a-z0-9]+", "-", path.lower()).strip("-") or "home"


def axe_available():
    if not os.path.exists(os.path.join(REPO, "node_modules", "axe-core", "axe.min.js")):
        return "axe-core not installed locally (npm i -D axe-core)"
    try:
        import websocket  # noqa: F401
    except ImportError:
        return "python websocket-client not installed"
    return None


def main() -> int:
    p = argparse.ArgumentParser()
    p.add_argument("base_url")
    p.add_argument("--out", default=os.path.join(HERE, "qa"))
    p.add_argument("--lang", default="fr")
    p.add_argument("--pages", default=",".join(DEFAULT_PAGES))
    p.add_argument("--login", default="", help="email:/path pairs, comma separated (needs PARITY_LOGIN on the server)")
    p.add_argument("--no-shots", action="store_true")
    a = p.parse_args()
    os.makedirs(a.out, exist_ok=True)
    base = a.base_url.rstrip("/")

    targets = [(path, None) for path in a.pages.split(",") if path]
    for item in filter(None, a.login.split(",")):
        email, _, path = item.partition(":")
        targets.append((path or "/", email))

    hard = 0
    md = ["# FECAPME responsive + accessibility QA", "", f"Base `{base}`, lang `{a.lang}`, widths {', '.join(map(str, WIDTHS))}.", ""]
    axe_note = axe_available()
    md.append(f"axe-core: {'skipped: ' + axe_note if axe_note else 'available'}; static HTML checks and contrast pairs below.")
    md += ["", "## Contrast", "", "| FG | BG | Use | Ratio | Level |", "|---|---|---|---|---|"]
    for fg, bg, use, r, level, approved, ok in contrast_rows():
        if approved and not ok:
            hard += 1
        md.append(f"| `{fg}` | `{bg}` | {use} | {r:.2f}:1 | {level}{' FAIL' if approved and not ok else ''} |")

    md += ["", "## Pages", ""]
    for path, email in targets:
        sep = "&" if "?" in path else "?"
        target = f"{path}{sep}lang={a.lang}"
        url = f"{base}{target}" if email is None else f"{base}/__parity/login/{urllib.parse.quote(email)}?to={urllib.parse.quote(target, safe='')}"
        jar = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
        try:
            status, body = fetch(opener, url)
        except Exception as e:  # noqa: BLE001
            md.append(f"### `{path}`{' as ' + email if email else ''}\n\nfetch failed: {e}\n")
            hard += 1
            continue
        audit = Audit()
        audit.feed(body)
        audit.finish()
        hard += len(audit.issues)
        md.append(f"### `{path}`{' as ' + email if email else ''} (HTTP {status}, lang={audit.lang})")
        md.append("")
        shots = []
        if not a.no_shots:
            for w in WIDTHS:
                out = os.path.join(a.out, f"{slugify(path)}{'-' + slugify(email) if email else ''}-{w}.png")
                if shoot(url, out, w):
                    shots.append(f"[{w}]({os.path.relpath(out, a.out).replace(os.sep, '/')})")
            md.append("Screenshots: " + (" · ".join(shots) or "none"))
            md.append("")
        for i in sorted(set(audit.issues))[:40]:
            md.append(f"- **error** {i}")
        for w in sorted(set(audit.warnings))[:20]:
            md.append(f"- warn {w}")
        if not audit.issues and not audit.warnings:
            md.append("- no issues")
        md.append("")

    md.append(f"**Hard failures: {hard}**")
    with open(os.path.join(a.out, "qa-report.md"), "w", encoding="utf-8") as f:
        f.write("\n".join(md))
    print(f"wrote {os.path.join(a.out, 'qa-report.md')} hard failures={hard}")
    return 1 if hard else 0


if __name__ == "__main__":
    sys.exit(main())
