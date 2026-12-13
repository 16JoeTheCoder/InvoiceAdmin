# Kairos ERP — Design System ("Operate")

Product: back-office ERP for PT Kairos Sukses Sejahtera, a Jakarta tire & wheel distributor (Kumho).
Users: finance staff, warehouse leads and sales admins working 8 hours a day on desktop, plus an owner checking numbers on a phone.
Mode: **Operate** (Impeccable). People came to get a job done; the screen is first a working ERP. The world lends only type, palette, density and one signature move. Navigation and controls stay standard Filament.

## 1. Type

| Role | Face | Notes |
|---|---|---|
| UI / body | **IBM Plex Sans** (400/500/600) via `->font('IBM Plex Sans')` | industrial, legible at 13–14px, not the Inter default |
| Codes & figures in data cells | **IBM Plex Mono** only for codes (SKU, NPWP, NITKU, NSFP, DOT) | never as a "technical costume" |
| Numerals | `font-variant-numeric: tabular-nums lining-nums` on **every** money/qty figure (`.kairos-num`) | right-aligned in tables |

Scale (rem): 0.75 meta · 0.8125 table · 0.875 body · 1 subhead · 1.25 page title · 1.75 KPI value. Tracking floor −0.02em on headings only. No all-caps eyebrows above headings (banned).

## 2. Palette (tokens in `resources/css/filament/admin/theme.css`)

| Token | Light | Dark | Job |
|---|---|---|---|
| `--k-ground` | `#F5F6F8` | `#0B0F17` (obsidian) | page background |
| `--k-surface` | `#FFFFFF` | `#111827` | panels, tables |
| `--k-shell` | `#0F1726` | `#070A11` | sidebar: committed dark slate shell in BOTH modes |
| `--k-hairline` | `#E3E7EE` | `#1F2937` | 1px borders, table rules |
| `--k-text` | `#1B2230` | `#E6E9EF` | body |
| `--k-muted` | `#5B6476` | `#9AA3B2` | secondary (≥4.5:1 on surface) |
| `--kairos-brand` (primary, cobalt) | `#2F5BEA` | same, 400 step in dark | actions, focus, selection |
| `--kairos-accent` (emerald) | `#0E9F6E` | `#34D399` | money in, paid, positive variance |
| danger rose `#E11D48`, warning amber `#D97706`, info sky | | | state only, where it carries meaning |

Brand primary/accent are editable in UI Studio and injected as CSS custom properties (`--kairos-brand`, `--kairos-accent`) through the HEAD_END render hook; Filament's `primary`/`success` palettes are generated from the same hex.

## 3. Density & spacing

Executive B2B density (Stripe/Linear/Ramp): 4px base unit; table rows 40px; form gaps 12/16px; section separation 24–32px; more space above a heading than below. Cards never nest inside cards. Hairline 1px borders instead of shadows; the only shadow is a soft, offset one on overlays (dropdowns, slide-overs, modals).

## 4. Signature move — "the ledger rule"

Totals are set like an accountant's ledger: the grand total row of every invoice, statement and summary carries a single hairline above and a **double rule below** (`.kairos-ledger-total`), figures in tabular numerals. It appears in the invoice builder totals block, financial statements, tax summary and every PDF. Nothing else is decorative.

## 5. Browser surfaces

Themed `::selection` (brand at 20% alpha), `caret-color: var(--kairos-brand)`, thin styled scrollbars using `--k-hairline`, 2px focus rings with 2px offset in brand color, underline offset 3px. Sticky table headers on long lists.

## 6. States

Every table has: loading skeleton (Filament default), empty state with a real CTA ("Create first invoice"), error notification copy that names the problem and the fix ("NPWP must be 16 digits — edit the customer"). Status badges use the enum colors only.

## 7. Motion (GSAP, `resources/js/kairos-motion.js`)

One authored moment per screen; operational UI never waits on animation.

| Hook (`data-gsap=`) | Plugin | Duration / ease |
|---|---|---|
| `kpi` (value in `data-value`) | `gsap.to` numeric proxy count-up | 0.8s `expo.out`, once per navigation |
| `stagger` (children) | `ScrollTrigger` batch reveal of report/chart blocks | 0.35s `power2.out`, 0.04 stagger, y 8px |
| `flip-grid` | `Flip` for module card reflow, filter tabs | 0.35s `power2.inOut` |
| `drawer` | `Observer` keyboard/wheel nudges in slide-overs | ≤0.25s |
| `split` | `SplitText` on empty-state / onboarding headline only | 0.5s, words, once |
| toast feedback (`kairos:celebrate` browser event) | spring/expo scale pulse | 0.3s `back.out(1.6)` |

Rules: everything inside `gsap.context()` + `gsap.matchMedia()`; `(prefers-reduced-motion: reduce)` gets no movement (values set instantly). Contexts revert on `livewire:navigating`, re-init on `livewire:navigated`. Never leave `opacity: 0` on an element after a transition: always animate **from** a visible default (`gsap.from` with `clearProps`).

## 8. Banned (Impeccable craft floor)

Card-in-card nesting; decorative glass/blur; gradient text; rows of identical icon cards as page structure; all-caps eyebrows/kickers above headings; one-sided colored bars on rounded boxes; emoji as icons (use Heroicons); hard offset shadows; sparkline/ring stand-ins for content.
