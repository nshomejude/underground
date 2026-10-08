"""Build docs/design/parity-report.{md,html}: run parity.py for every mockup -> page mapping.

Usage:
  python docs/design/parity_report.py http://127.0.0.1:8900 [--out docs/design/parity-report]
         [--only home,admin] [--mobile-width 375] [--lang fr] [--skip-mobile]

Each mapping is screenshotted at desktop (mockup width) and at mobile width, compared with
the mockup through docs/design/parity.py, and summarised in a Markdown + HTML report with
side-by-side thumbnails and SSIM. Logged-in pages go through the dev-only
/__parity/login/{email}?to=<path> route (APP_ENV=local + PARITY_LOGIN=true on the server).
SSIM against AI renders is a regression signal, not a pass/fail; read the thumbnails.
"""
import argparse
import datetime as dt
import html
import os
import re
import subprocess
import sys
import urllib.parse

from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(HERE))
MOCKUPS = os.environ.get("FECAPME_MOCKUPS", r"C:\laragon\www\fecapme\screens and logos")

ADMIN = os.environ.get("PARITY_ADMIN_EMAIL", "admin@fecapme.example")
MEMBER = os.environ.get("PARITY_MEMBER_EMAIL", "approved.member@fecapme.example")

# key, mockup (relative to MOCKUPS), path, login-as (None = guest), full-page, owning agent
MAPPINGS = [
    ("shell-nav", r"05_Public_Website\Public_Website_Navigation_and_Responsive_System.png", "/", None, False, 1),
    ("home-long", r"05_Public_Website\Homepage_Full_Long_Page.png", "/", None, True, 2),
    ("home-v01", r"05_Public_Website\Homepage_Landing_Page_Variant_01.png", "/", None, False, 2),
    ("home-v02", r"05_Public_Website\Homepage_Hero_and_Missions_Variant_02.png", "/", None, False, 2),
    ("home-v03", r"05_Public_Website\Homepage_Hero_and_Missions_Variant_03.png", "/", None, False, 2),
    ("home-v04", r"05_Public_Website\Homepage_Hero_and_Missions_Variant_04.png", "/", None, False, 2),
    ("admin-dashboard", r"06_Admin_and_Member_Portals\Administration_Platform_Dashboard.png", "/admin", ADMIN, False, 7),
    ("member-dashboard", r"06_Admin_and_Member_Portals\Member_Portal_Dashboard.png", "/account", MEMBER, False, 8),
    ("membership-card", r"04_Membership_Cards_and_Stationery\Premium_Membership_Card_Front_and_Back.png", "/membership/cards", None, False, 6),
    ("certificate-standard", r"03_Membership_Certificates\Standard_Company_Membership_Certificate_Refined.png", "/account/certificate", MEMBER, True, 5),
]


def page_url(base: str, path: str, login: str | None, lang: str) -> str:
    sep = "&" if "?" in path else "?"
    target = f"{path}{sep}lang={lang}"
    if login is None:
        return base.rstrip("/") + target
    return f"{base.rstrip('/')}/__parity/login/{urllib.parse.quote(login)}?to={urllib.parse.quote(target, safe='')}"


def run_parity(url: str, mockup: str, out: str, width: int | None, full: bool) -> float | None:
    cmd = [sys.executable, os.path.join(HERE, "parity.py"), url, mockup, out]
    if width:
        cmd += ["--width", str(width), "--height", "812"]
    elif full:
        cmd.append("--full")
    try:
        res = subprocess.run(cmd, capture_output=True, text=True, timeout=900)
    except subprocess.TimeoutExpired:
        return None
    m = re.search(r"SSIM\s+([0-9.]+)", res.stdout)
    return float(m.group(1)) if m else None


def thumb(src: str, dst: str, width: int = 800) -> str | None:
    if not os.path.exists(src):
        return None
    im = Image.open(src).convert("RGB")
    if im.width > width:
        im = im.resize((width, max(1, round(im.height * width / im.width))), Image.LANCZOS)
    im.save(dst, "WEBP", quality=78)
    return dst


def main() -> int:
    p = argparse.ArgumentParser()
    p.add_argument("base_url")
    p.add_argument("--out", default=os.path.join(HERE, "parity-report"))
    p.add_argument("--only", default="")
    p.add_argument("--lang", default="fr")
    p.add_argument("--mobile-width", type=int, default=375)
    p.add_argument("--skip-mobile", action="store_true")
    a = p.parse_args()

    only = {k for k in a.only.split(",") if k}
    work = os.path.join(a.out, "raw")
    thumbs = os.path.join(a.out, "thumbs")
    os.makedirs(work, exist_ok=True)
    os.makedirs(thumbs, exist_ok=True)

    rows = []
    for key, rel, path, login, full, agent in MAPPINGS:
        if only and key not in only:
            continue
        mockup = os.path.join(MOCKUPS, rel)
        if not os.path.exists(mockup):
            rows.append(dict(key=key, rel=rel, path=path, agent=agent, error="mockup missing"))
            continue
        url = page_url(a.base_url, path, login, a.lang)
        row = dict(key=key, rel=rel, path=path, agent=agent, login=login, error=None)
        for variant, width in [("desktop", None)] + ([] if a.skip_mobile else [("mobile", a.mobile_width)]):
            out = os.path.join(work, f"{key}-{variant}")
            score = run_parity(url, mockup, out, width, full)
            if score is None:  # headless Chrome occasionally fails under load; retry once
                score = run_parity(url, mockup, out, width, full)
            row[f"{variant}_ssim"] = score
            t = thumb(out + "-side.png", os.path.join(thumbs, f"{key}-{variant}.webp"))
            row[f"{variant}_thumb"] = os.path.relpath(t, a.out).replace("\\", "/") if t else None
            print(f"{key:22} {variant:8} SSIM {score if score is not None else 'n/a'}")
        rows.append(row)

    write_reports(a, rows)
    return 0


def fmt(v):
    return "n/a" if v is None else f"{v:.3f}"


def write_reports(a, rows) -> None:
    stamp = dt.datetime.now().strftime("%Y-%m-%d %H:%M")
    md = [
        "# FECAPME design parity report",
        "",
        f"Generated {stamp} against `{a.base_url}` (lang `{a.lang}`) by `docs/design/parity_report.py`.",
        "SSIM compares each page with an AI-rendered mockup, so treat it as a regression signal and judge the thumbnails.",
        "Mobile shots are taken at {}px and stretched to the mockup frame; they check that the page renders, not that it matches a desktop mockup.".format(a.mobile_width),
        "",
        "| Area | Agent | Page | Mockup | Desktop SSIM | Mobile SSIM |",
        "|---|---|---|---|---|---|",
    ]
    for r in rows:
        md.append(f"| {r['key']} | {r['agent']} | `{r['path']}` | {os.path.basename(r['rel'])} | "
                  f"{r.get('error') or fmt(r.get('desktop_ssim'))} | {r.get('error') or fmt(r.get('mobile_ssim'))} |")
    md.append("")
    for r in rows:
        if r.get("error"):
            continue
        md.append(f"## {r['key']}")
        md.append("")
        for v in ("desktop", "mobile"):
            if r.get(f"{v}_thumb"):
                md.append(f"**{v}** (SSIM {fmt(r.get(f'{v}_ssim'))}): mockup | page")
                md.append("")
                md.append(f"![{r['key']} {v}](parity-report/{r[f'{v}_thumb']})")
                md.append("")
    with open(os.path.join(os.path.dirname(a.out), os.path.basename(a.out) + ".md"), "w", encoding="utf-8") as f:
        f.write("\n".join(md))

    cards = []
    for r in rows:
        imgs = "".join(
            f'<figure><img loading="lazy" src="{html.escape(os.path.basename(a.out) + "/" + r[f"{v}_thumb"])}" alt="{v} mockup and page side by side">'
            f'<figcaption>{v} SSIM {fmt(r.get(f"{v}_ssim"))}</figcaption></figure>'
            for v in ("desktop", "mobile") if r.get(f"{v}_thumb")
        )
        cards.append(f'<section><h2>{html.escape(r["key"])} <small>agent {r["agent"]} · {html.escape(r["path"])}</small></h2>'
                     f'<p>{html.escape(os.path.basename(r["rel"]))}{" — " + html.escape(r["error"]) if r.get("error") else ""}</p>{imgs}</section>')
    page = f"""<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>FECAPME parity report</title>
<style>body{{font:15px/1.5 system-ui,sans-serif;margin:0 auto;max-width:1700px;padding:16px;background:#FBF8EE;color:#00231D}}
h1{{font-family:Georgia,serif}}section{{border-top:2px solid #CD911A;padding:12px 0}}small{{color:#555;font-weight:400}}
figure{{display:inline-block;margin:0 12px 12px 0;max-width:calc(50% - 12px);vertical-align:top}}img{{max-width:100%;border:1px solid #ccc}}
@media(max-width:800px){{figure{{max-width:100%}}}}</style>
<h1>FECAPME design parity report</h1><p>Generated {stamp} against <code>{html.escape(a.base_url)}</code> (lang {a.lang}).</p>
{''.join(cards)}</html>"""
    with open(os.path.join(os.path.dirname(a.out), os.path.basename(a.out) + ".html"), "w", encoding="utf-8") as f:
        f.write(page)


if __name__ == "__main__":
    sys.exit(main())
