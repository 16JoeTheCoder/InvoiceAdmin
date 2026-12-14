# Kairos ERP design system ("Operate")

Back-office ERP for PT Kairos Sukses Sejahtera (tires and wheels, Jakarta). Staff work on desktop all day; the owner checks numbers on a phone. The screen is a working ERP first: standard Filament navigation, with type, palette, density and one signature move on top.

## Type
- UI: IBM Plex Sans 400/500/600. Codes (SKU, NPWP, NSFP, DOT): IBM Plex Mono. No Inter/Roboto.
- Every money or quantity figure uses tabular lining numerals (`.kairos-num`), right-aligned in tables.
- Scale (rem): 0.75 meta, 0.8125 table, 0.875 body, 1 subhead, 1.25 page title, 1.75 KPI.

## Themes (`app/Support/ThemeCatalog.php`, tokens in `theme.css`)
Five themes, each with light and dark: Kairos Steel (default, navy on graphite), Ledger (green ink on paper, light sidebar), Harbour (teal and copper), Asphalt (amber on charcoal), Mono (black and white). Plus "Custom brand" from UI Studio colours.
- Each theme sets: bg, surface, shell, text, muted, border, primary, soft, accent, success, warning, danger, radius, gray family.
- Company default in UI Studio; each user can override theme, language and mode from the user menu.
- Contrast: muted text at least 4.5:1 on surface in every theme and mode.

## Density
4px unit, 40px table rows, 12/16px form gaps, 24-32px between sections. Hairline borders, no card-in-card. Shadows only on overlays.

## Signature: the ledger rule
Grand totals carry a hairline above and a double rule below (`.kairos-ledger-total`), in the builder, reports and every PDF.

## Icons and visuals
Heroicons only, outline at 20px in navigation and module cards, solid at 16px inside chips. Module store cards each carry their icon; status chips use info/warning/danger tones only where they carry meaning.

## Command palette (Ctrl/Cmd+K)
Full-screen, the one place glass is allowed: backdrop rgb(10 14 20 / .55) with blur, panel 90% surface with blur(28px), page behind dimmed. Results grouped (Actions, Create, Records, Go to, Settings), keyboard first.

## Motion
GSAP, one authored moment per screen, 0.25-0.8s, `expo.out`/`power2.out`. Animate only transform and opacity, never `transition: all`. `prefers-reduced-motion` gets no movement.

## Banned
Purple-blue gradients, gradient text, all-caps eyebrows, emoji as icons, one-sided coloured bars on rounded boxes, decorative glass outside the palette, lorem ipsum.
