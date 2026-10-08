# FECAPME responsive + accessibility QA

Base `http://127.0.0.1:8900`, lang `fr`, widths 375, 768, 1280, 1536.

axe-core: skipped: axe-core not installed locally (npm i -D axe-core); static HTML checks and contrast pairs below.

## Contrast

| FG | BG | Use | Ratio | Level |
|---|---|---|---|---|
| `#1A1F1D` | `#FFFFFF` | primary body text | 16.70:1 | AA |
| `#1A1F1D` | `#FBF8EE` | primary text on ivory | 15.71:1 | AA |
| `#FFFFFF` | `#003726` | primary inverse | 13.34:1 | AA |
| `#FFFFFF` | `#00231D` | dark navigation/footer | 16.69:1 | AA |
| `#00231D` | `#FFF4D9` | premium light callout | 15.26:1 | AA |
| `#8E1717` | `#FDE8E8` | error content | 7.83:1 | AA |
| `#14663E` | `#E8F6EE` | success content | 6.28:1 | AA |
| `#CD911A` | `#FFFFFF` | restricted: gold text on white (large text only) | 2.74:1 | fail |
| `#FFFFFF` | `#EEB337` | restricted: white on bright gold (large text only) | 1.89:1 | fail |
| `#CD911A` | `#003726` | gold on primary green (headings/accents) | 4.87:1 | AA |
| `#EEB337` | `#00231D` | bright gold on deep green (accents) | 8.85:1 | AA |
| `#FFFFFF` | `#D00820` | white on CTA red (buttons) | 5.62:1 | AA |

## Pages

### `/` (HTTP 200, lang=fr)

Screenshots: [375](home-375.png) · [768](home-768.png) · [1280](home-1280.png) · [1536](home-1536.png)

- warn no skip link near the top of the page

### `/about` (HTTP 200, lang=fr)

Screenshots: [375](about-375.png) · [768](about-768.png) · [1280](about-1280.png) · [1536](about-1536.png)

- warn no skip link near the top of the page

### `/membership` (HTTP 200, lang=fr)

Screenshots: [375](membership-375.png) · [768](membership-768.png) · [1280](membership-1280.png) · [1536](membership-1536.png)

- warn no skip link near the top of the page

### `/membership/cards` (HTTP 200, lang=fr)

Screenshots: [375](membership-cards-375.png) · [768](membership-cards-768.png) · [1280](membership-cards-1280.png) · [1536](membership-cards-1536.png)

- warn no skip link near the top of the page

### `/team` (HTTP 200, lang=fr)

Screenshots: [375](team-375.png) · [768](team-768.png) · [1280](team-1280.png) · [1536](team-1536.png)

- warn no skip link near the top of the page

### `/contact` (HTTP 200, lang=fr)

Screenshots: [375](contact-375.png) · [768](contact-768.png) · [1280](contact-1280.png) · [1536](contact-1536.png)

- warn no skip link near the top of the page

### `/careers` (HTTP 200, lang=fr)

Screenshots: [375](careers-375.png) · [768](careers-768.png) · [1280](careers-1280.png) · [1536](careers-1536.png)

- warn no skip link near the top of the page

### `/events` (HTTP 200, lang=fr)

Screenshots: [375](events-375.png) · [768](events-768.png) · [1280](events-1280.png) · [1536](events-1536.png)

- warn no skip link near the top of the page

### `/login` (HTTP 200, lang=fr)

Screenshots: [375](login-375.png) · [768](login-768.png) · [1280](login-1280.png) · [1536](login-1536.png)

- warn no skip link near the top of the page

### `/register` (HTTP 200, lang=fr)

Screenshots: [375](register-375.png) · [768](register-768.png) · [1280](register-1280.png) · [1536](register-1536.png)

- warn no skip link near the top of the page

### `/admin` as admin@fecapme.example (HTTP 200, lang=fr)

Screenshots: [375](admin-admin-fecapme-example-375.png) · [768](admin-admin-fecapme-example-768.png) · [1280](admin-admin-fecapme-example-1280.png) · [1536](admin-admin-fecapme-example-1536.png)

- warn no skip link near the top of the page

### `/account` as approved.member@fecapme.example (HTTP 200, lang=fr)

Screenshots: [375](account-approved-member-fecapme-example-375.png) · [768](account-approved-member-fecapme-example-768.png) · [1280](account-approved-member-fecapme-example-1280.png) · [1536](account-approved-member-fecapme-example-1536.png)

- no issues

**Hard failures: 0**