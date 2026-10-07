# FECAPME shared components (`x-fx.*`)

Styles live in `resources/css/fx/base.css` (loaded by `x-layout`). Wrap custom regions in `.fx` to get the reset and the sans body font; use `.fx-on-dark` on dark surfaces so focus rings switch to gold.

Semantic tokens: `--fx-color-brand|brand-deep|gold|gold-bright|cta|bg|surface|text|text-muted|border`, `--fx-font-serif|sans`, `--fx-radius(-sm|-lg)`, `--fx-shadow-1..3`, `--fx-container` (1280px). Utilities: `.fx-container`, `.fx-sr-only`, `.fx-display`, `.fx-h1..h4`, `.fx-eyebrow`, `.fx-lead`, `.fx-muted`, `.fx-gold-rule`, `.fx-stack`, `.fx-cluster`, `.fx-icon`.

| Component | Props | Slots | Notes |
|---|---|---|---|
| `x-fx.button` | `variant` = primary, cta, gold, outline-gold, outline, ghost, on-dark; `size` = sm, lg; `href` (renders `<a>`); `type` (default button); `icon`, `iconRight` (x-icon names); `block` (bool) | default (label) | |
| `x-fx.badge` | `tone` = brand, gold, success, warning, danger, info, neutral; `icon`; `solid` (bool) | default | Pill |
| `x-fx.card` | `href` (makes the card a link), `title`, `variant` = flat, raised, gold, dark (string or array), `tag` | default (body), `header`, `footer` | |
| `x-fx.section-heading` | `eyebrow`, `title` (or default slot), `tag` (h2), `align` = left or center, `onDark` | `aside` (text or CTA on the right) | Gold left rule, or centred eyebrow with side rules |
| `x-fx.stat` | `value`, `label`, `icon`, `onDark` | — | Pass real or config values only |
| `x-fx.status` | `status` = submitted, under-review, pending, information-required, approved, rejected, declined, draft, active, expired, pending-renewal, suspended, withdrawn; `label` (or slot) | default | Dot colour comes from the token workflow palette |
| `x-fx.empty-state` | `title`, `icon` (folder-open) | default (text), `actions` | |
| `x-fx.breadcrumbs` | `items`: list of `['label' => ..., 'href' => ...]`; the last item is the current page | — | |
| `x-fx.page-header` | `title`, `eyebrow`, `lead`, `breadcrumbs` (same shape), `variant` = dark (green, default) or light | default (extra content), `actions` | Inner-page hero |
| `x-fx.shell.language-switch` | — | — | FR/EN links (`?lang=`), pending agent 10's middleware |

`x-icon name="…"`: Lucide line icons; all existing names are kept. Added: calendar, chart-column, circle-help, clipboard-list, code, compass, external-link, facebook, factory, file-signature, gift, id-card, instagram, layers, linkedin, monitor, mountain, network, scale, trending-up, twitter, users-round, vote, youtube.

Shell navigation data: `App\View\PublicNavigation::primary()` / `utility()` / `url($route)`. Every link resolves through `Route::has`, so unregistered routes are dropped. Shell strings are in `lang/{fr,en}/shell.php`.
