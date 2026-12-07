# FECAPME style specification (v1, draft)

Reference points: U.S. Web Design System (USWDS) patterns for structure and accessibility; established
federation and chamber sites for tone. Goal: calm, credible, dense with real structure, never decorative.

## 1. Principles
1. **Institutional, not promotional.** Plain headlines, real navigation, visible structure. No gradients on surfaces, no glass, no glow, no blobs.
2. **One brand colour.** Deep green carries the identity. Neutrals do the work. Gold is a rare accent. Red exists only in the 4px flag strip.
3. **Content before decoration.** Every visual explains something: a globe (reach), icons (services), progress bars (petitions).
4. **Accessible by default.** WCAG 2.2 AA contrast, 44px minimum targets, visible focus, reduced-motion support, semantic landmarks.
5. **Never invent facts.** Unknown figures, dates, names and prices show a labelled placeholder.

## 2. Colour tokens
| Token | Hex | Use | Contrast on white / on dark |
|---|---|---|---|
| `--green-950` | #072A20 | Hero, footer, dark bands | on dark base |
| `--green-900` | #0A3A2C | Hover for primary, dark cards | |
| `--green-800` | #0F4D3A | **Primary** (buttons, headings accents, logo) | 9.3:1 white text on it |
| `--green-700` | #1B6B4F | Links, icons on light | 6.3:1 on white |
| `--green-100` | #E4EEE9 | Icon tiles, selected rows | |
| `--green-50`  | #F3F7F5 | Alternate section background | |
| `--gold-400`  | #D8B25A | Accent on dark only (eyebrows, rules, nodes) | 9:1 on green-950 |
| `--gold-600`  | #9A7420 | Accent text on light (large only), focus ring | 4.6:1 on white |
| `--ink`       | #1A1F1D | Headings | 16:1 |
| `--body`      | #3B4541 | Body text | 9.6:1 |
| `--muted`     | #5F6A65 | Secondary text, captions | 5.6:1 |
| `--line`      | #D8DDDA | Borders, dividers | |
| `--mist`      | #F4F6F5 | Neutral section background | |
| `--flag-*`    | #007A5E / #C8102E / #F2C318 | 4px flag strip only | decorative |

Rules: max 2 brand-family hues visible in any viewport (green + gold). Red never appears on buttons, text or icons. Backgrounds alternate white, `--green-50`, `--green-950` only.

## 3. Typography
- **Sans (UI + body):** Public Sans (the USWDS face). **Serif (headlines):** Source Serif 4.
- Body 17px / 1.6. Weights: 400 body, 500 labels, 600 buttons and card titles, 700 sparingly.
- Scale (desktop → mobile): H1 56→38 / 1.1 serif 600 · H2 36→28 / 1.2 serif 600 · H3 22→20 / 1.3 sans 600 · H4 17 / 1.4 sans 600 · Eyebrow 13 uppercase +0.12em sans 600 · Small 14 · Caption 13.
- Line length 60–72 characters for prose. Headlines never exceed 3 lines at 1200px.

## 4. Spacing, grid, shape
- 4px base unit; scale 4 · 8 · 12 · 16 · 24 · 32 · 48 · 64 · 96.
- Container 1200px, side gutters 32px desktop / 20px mobile, 12-column grid with 24px gaps.
- Section padding 96px desktop / 64px mobile. Card padding 24–32px. Never fewer than 24px between cards.
- Radius: 6px controls, 8px cards, 12px large panels. Borders 1px `--line`. Shadow only on overlays (menu, drawer).

## 5. Buttons
| Type | Height | Padding | Font | Look |
|---|---|---|---|---|
| Primary | 48px (44 min) | 0 24px | 16/600 | Green-800 fill, white text; hover green-900 |
| Secondary | 48px | 0 24px | 16/600 | 1.5px green-800 border, green-800 text; hover green-50 |
| On dark primary | 48px | 0 24px | 16/600 | White fill, green-900 text |
| On dark secondary | 48px | 0 24px | 16/600 | 1.5px white/60% border, white text |
| Text link | 44px target | 0 | 16/600 | Green-700 with arrow, underline on hover |
| Small | 40px | 0 16px | 14/600 | Inside cards and tables only |
Focus: 3px gold-600 ring with 2px offset. Disabled: 45% opacity. One primary button per section.

## 6. Cards
1. **Service card:** icon tile 48px (green-100, icon green-800), H3, 2–3 line description, text link. White, 1px border, 8px radius, 32px padding.
2. **Stat block:** large serif figure, label, placeholder dash until verified.
3. **Petition card:** title, owner, progress bar (green-800 on green-100), supporters/goal, small button.
4. **Company card:** initials avatar, name, sector chip, region, verified badge, link.
5. **News card:** category, serif title, date; optional image slot.
6. **Document row:** file badge, title, meta, download link.
Hover: border darkens to green-700, no lift, no shadow.

## 7. Iconography
Custom 24×24 outline set: 1.75px stroke, round caps and joins, no fills (except the logo star). Single colour (`currentColor`). Set: globe, trade, company, growth, network, collaboration, petition, document, shield-check, user, search, calendar, graduation, map-pin, coins, megaphone, chat, lock, download, arrow, check, chevron.

## 8. Motion (purposeful, calm)
- Scroll reveal: 12px rise + fade, 480ms ease-out, 80ms stagger, once.
- Globe: slow rotation (~8°/s), great-circle arcs from Yaoundé with travelling pulses; pauses off-screen.
- Petition bars fill once when visible. Menu and accordion open in 200–280ms.
- Status chip: soft pulse on the live dot, rotating sample activity every 4s.
- `prefers-reduced-motion`: no rotation, no reveals, instant state changes.

## 9. Page structure (homepage)
1. Official site banner (expandable verification note) · 2. Utility bar · 3. Header with mega-menu
4. Hero: headline, search with popular links, animated globe
5. "What are you looking for?" quick access (6) · 6. At a glance (verified-facts panel + figures)
7. Domains of action (6 cards) · 8. Petitions and consultations · 9. Business directory & networking
10. Membership: one fee, four steps · 11. News and events · 12. Resources
13. FAQ accordion · 14. Partners · 15. Newsletter · 16. Footer with identifier block

## 10. Membership model
One federation membership with a **single annual fee** (amount to be set by FECAPME). All members get the same rights: directory listing, networking, petitions, votes, resources, API access. No tiers on the public site.

## 11. Content rules
Placeholders are visibly labelled (`À renseigner`, `Exemple`). Verified facts only: official name; Yaoundé base; departmental delegations; focus on social and solidarity economy, local development, decentralisation.
