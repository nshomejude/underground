import json, re
src = r"C:\laragon\www\fecapme\screens and logos\fecapme_universal_platform_colors_v2_gap_fixed.json"
d = json.load(open(src, encoding="utf-8"))
HEX = re.compile(r"^#[0-9A-Fa-f]{3,8}$")
out = []
def slug(s): return re.sub(r"[^a-z0-9]+", "-", str(s).lower()).strip("-")
def walk(node, path):
    if isinstance(node, dict):
        if "hex" in node and isinstance(node["hex"], str) and HEX.match(node["hex"]):
            out.append(("-".join(path), node["hex"]))
        for k, v in node.items():
            if k in ("hex", "rgb", "usage", "notes", "description"): continue
            walk(v, path + [slug(k)])
    elif isinstance(node, str) and HEX.match(node):
        out.append(("-".join(path), node))
skip = {"brand","do_and_dont","accessibility","validation","design_token_architecture","print_and_security","platform_mappings"}
for k, v in d.items():
    if k in skip: continue
    walk(v, [slug(k)])
seen = {}
for n, h in out: seen.setdefault(n, h)
lines = ["/* FECAPME design tokens - generated from screens and logos/fecapme_universal_platform_colors_v2_gap_fixed.json.",
         " * Do not edit by hand: regenerate with docs/design/tokens.py. Prefix --fx- = FECAPME. */", ":root {"]
lines += [f"  --fx-{n}: {h};" for n, h in seen.items()]
lines.append("}")
open(r"C:\laragon\www\fecapme\resources\css\fecapme-tokens.css","w",encoding="utf-8").write("\n".join(lines)+"\n")
print(len(seen), "tokens")
