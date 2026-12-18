# decision.md — decisions made mid-build

- 2026-12-13 · Stack versions: Laravel 13.46, Filament 5.12, Livewire 4.4, Tailwind 4, PHP 8.3 (the versions the prompt asked for were available).
- Money maths uses `brick/math` (pure PHP, already a Laravel dependency) inside `App\Support\MoneyMath` instead of the BCMath extension: exact decimals with no PHP extension requirement on Hostinger. HALF_UP rounding = DJP `round(x, 2)`.
- Invoice header VAT is computed on the summed DPP (not the sum of rounded lines); the Coretax XML's last line absorbs any rounding difference so lines match the header.
- Build happens on local disk (`/home/user/InvoiceAdmin`); source (without vendor/node_modules) is mirrored to `/mnt/project-files/InvoiceAdmin` at checkpoints because the shared folder is a network mount and too slow for vendor/.
- Role gating: `HasModuleToggle` carries an optional `$moduleRoles` list (Super Admin always passes) instead of ~30 policy classes. Leaner, same 403 behaviour.
- `TaxCalculatorService` and `ModuleRegistry` were moved from S6/S7 to Lead (Phase 0) because every other domain depends on them on turn 1.
- Domain events (`InvoiceFinalized`, `InvoicePaid`, `InvoiceVoided`, `PurchaseOrderReceived`) decouple S3 from S4's commission accrual.
- Fonts: IBM Plex Sans/Mono (Impeccable flags Inter-everywhere as a default tell). Vite's Bunny font plugin removed because build machines may be offline; Filament loads the font at runtime.
- Credit notes settle receivables by increasing the source invoice's `paid_amount` (status recalculated), keeping AR on one table.
- `Model::preventLazyLoading()` outside production so N+1 queries fail loudly during development and tests.

## Phase 2 (Lead integration)
- Roles: one abstract `App\Policies\RolePolicy` (read/write role lists, Super Admin passes via `before`) + one tiny policy per model, auto-discovered. Pages use `$moduleRoles`. Users with no role see only the dashboard.
- Settings pages (Module manager, UI studio, Company) are Super Admin only.
- UI studio settings applied in `AdminPanelProvider`: default theme mode, nav group labels; collapsed sidebar is seeded into localStorage on first visit only.
- Built assets (`public/build`, Filament's published css/js/fonts) are committed, because Hostinger shared hosting has no Node build step.
- Larastan/phpstan could not be installed in the build VM (GitHub downloads blocked by the egress proxy). `phpstan.neon` (level 5) is committed; run `vendor/bin/phpstan analyse` after `composer install` on a machine with GitHub access. Substitute checks: `php -l` on every file, autoload of every app class, full test suite.

## Phase 3
- PPh 22 import is creditable prepaid tax: excluded from landed-cost allocation (WAC), booked to PPh 22 Dibayar Dimuka. Fixes the stock-vs-GL mismatch V1 found.
- App timezone defaults to Asia/Jakarta (tax periods, overdue job). `/` redirects to `/admin`.
- Queue is `sync` (no worker on shared hosting).

## 2026-12-13 Live deploy at invoice.kairosjakarta.com
- Site lives at invoice.kairosjakarta.com (not erp.). App in ~/domains/invoice.kairosjakarta.com/kairos, public_html is a symlink to kairos/public. .env only on the server.
- `/` is now a small public page that says what the system is (for search and AI tools). /admin, /livewire and /storage are blocked in robots.txt and the panel sends X-Robots-Tag: noindex.
- First admin is created with `php artisan kairos:create-admin you@example.com --name=Josef` (hidden password prompt), so no password ever sits in code or chat.
- Static files get 1-year browser caching (Filament assets are versioned by ?v=, Vite assets are hashed) and gzip.

- 2026-12-13: Cloudflare A record invoice -> 145.79.14.23 (DNS only, so Hostinger issues SSL). AI visibility: Organization JSON-LD graph, Content-Signal (ai-train=no), sitemap lastmod, Link header to llms.txt. No MCP card / WebMCP / markdown variant: private ERP, not worth it.

- 2026-12-14: First admin via one-time web link (SSH sign-in failed for Josef). Token hash only in storage/app/private, 24h expiry, burns after one use or once any Super Admin exists, throttled, HTTPS-only, noindex. `kairos:admin-setup-link --revoke` kills it.

## 2026-12-14 Phase 2 build plan (final)
Scope from Josef's messages (Dec 14). AKT Indonesia replication is a later phase.
1. Lego modules: new `essentials` preset (Products, Customers, Invoices, Payments, Surat jalan, Coretax e-Faktur). Module store shows icon, what each module adds and needs; switching one on pulls its dependencies, switching off takes its dependants with it. New modules: Document templates and API access.
2. Themes: Kairos Steel (default), Ledger, Harbour, Asphalt, Mono, each light + dark, tokens from the approved artifact. Per-user choice, admin sets the default.
3. ID/EN: per-user locale, top-bar switch. Filament's own Indonesian strings + `lang/id.json` for ours. Accounting terms stay as used in Indonesia (DPP Nilai Lain, Faktur, Surat Jalan). Printed documents never follow the interface language; their labels come from the template.
4. Ctrl+K: full-screen command palette (opaque glass, dimmed page) with a parser for invoice numbers, tyre sizes, customers, amounts, statuses and "new invoice <customer> 2x <product> <final price>".
5. Invoice engine (one PricingEngine used by the form, the PDF and the books):
   - line discount as % or Rp; invoice discount as % or Rp, allocated to lines (Faktur needs per-line discounts);
   - final price: type the payable amount, the discount moves (Josef's call), list price stays;
   - prices that include PPN; codes 01/04/08;
   - rounding only on the commercial total, booked to Pendapatan/Beban Lain, never on DPP or PPN;
   - warnings, not blocks: below cost, discount over limit, credit limit, stock short, NPWP missing, final price out of reach.
6. Document templates: block builder with ready examples (Kairos, Classic + terbilang, Minimal, Compact) and an .xlsx importer. A finalised invoice keeps a snapshot of its template.
7. Print pack: one A4 PDF per job = invoice, invoice copy, surat jalan + copy (two-up on one sheet). COPY/LUNAS/BATAL marks follow status.
8. API keys + read-only MCP endpoint for AI tools: hashed tokens, scoped, rate-limited, logged.

Defaults for the plan's open questions: the copy's discount 783,784 was a typo (590,090 is right); titip jual waits for his accountant; Kairos template keeps comma thousands; surat jalan two-up per A4.

Build choices:
- Composer needs `--prefer-source` here because GitHub zip downloads are blocked by the proxy.
- Grand-total rounding step defaults to Rp0.01 (no rounding) so existing invoices don't change; a typed final price always lands exactly.
- The essentials preset is applied once at deploy (`php artisan kairos:modules essentials`), not by a migration, so tests and existing data aren't touched by schema changes.

## 2026-12-14 Phase 2 defaults (chosen without asking, per Josef's "build, no questions")
- Default theme Kairos Steel; each user can override theme, language and light/dark from the user menu.
- Start view = Essentials preset (applied once on deploy with `kairos:modules essentials --once`); module store shows what each module adds and needs.
- Ctrl+K palette replaces Filament global search. Parsing covers EN and ID ("buat faktur budi 4 ban 1,2jt", "unpaid over 5jt", "dark mode").
- API & AI access module is off by default. API and MCP are read-only; keys are hashed, scoped, rate-limited (60/min) and logged.
- Printed documents ignore the interface language (they follow the template).
- Security quick fixes pulled forward from Phase 3 (Josef, 14 Dec): receipts and bill scans on the private disk, served only after the record's view policy; SVG and other active types blocked, file type checked by content; two-factor sign-in (authenticator app + recovery codes) required for everyone in the panel.
- Deploy takes a PHP database dump (`kairos:backup`) before every migration and aborts if it fails.
- Browser screenshot audit could not run: the cloud blocks the Chromium download. UI was checked in code and by Livewire/HTTP tests instead.
- Cloudflare proxy is on (Phase 3 thread), so TrustProxies trusts Cloudflare's published ranges only (`config/trustedproxy.php`), never '*'. Refresh the list from Cloudflare's /ips API if it changes.
- Hostinger manual backups aren't on this plan, so the deploy backup is the ERP's own SQL dump in `storage/app/backups` (outside public_html), verified (complete file, users and migrations tables, user rows) before migrating.

## 2026-12-14 Trusted devices, setup guide, invoice numbering, branding
- Trusted device = a random 64-char token in an httpOnly, Secure, SameSite=Lax cookie (`kairos_td`), stored as a SHA-256 hash, valid 90 days. Not IP-based: an office IP changes and is shared by everyone behind the router. Last IP is only logged.
- A device can only be trusted after a full sign-in with two-factor (password + authenticator), from the login box or Settings > Trusted devices.
- On a trusted device, these pages still ask for the password (valid 15 min): profile, two-factor setup, trusted devices, modules, backups, API keys, users, roles. Company settings and the setup guide do not, so the office PC can finish setup.
- Changing the password or the authenticator removes every trusted device. Logging out leaves the device trusted but sets a 12-hour skip cookie so the next visit shows the login page (otherwise logout would bounce straight back in).
- Invoice number default pattern `{MR}-T-{N}` (e.g. VI-T-1127), taken from Josef's Kairos PDF. "T" is copied as-is; its meaning is assumed, change the pattern in Company settings if needed. Counter is continuous (no monthly reset) by default; yearly or monthly reset is an option.
- The counter is a stored "next number". Saving an invoice whose number fits the pattern moves the counter past it, so typing a number on the invoice page teaches the sequence. Numbers already used are skipped.
- Duplicates stay blocked (unique index). Gaps, off-pattern numbers and a later date with a lower number only warn.
- Concurrency: the number is claimed at save time with up to 5 retries on a unique-key clash, and the counter advances with one atomic UPDATE. If the number shown in the form was taken meanwhile, the invoice saves with the next free one and the user is told.
- Setup guide: an admin is sent to it once per session while company, tax, bank, numbering or branding is incomplete; every step is skippable; a banner keeps reminding (snooze per session). Non-admins only see "ask an admin".
- Branding: logo PNG/JPG/WebP up to 2 MB, favicon PNG/WebP/ICO up to 512 KB. SVG uploads stay blocked (Phase 2 rule). Four starter marks (Gauge, Tread, Wheel hub, Ledger) are our own SVG files in public/branding/starters; the dashboard falls back to Gauge, PDFs show a starter mark only if one is chosen.
- Composer here: phpstan's zip is refused by the proxy, so tests ran on a temporary composer file without larastan/phpstan (not committed).

## 2026-12-14 Google sign-in through Cloudflare Access
- Josef's Access app "erp" covered erp.kairosjakarta.com, which Hostinger doesn't serve. invoice.kairosjakarta.com was added as its first destination; the old hostname stays (harmless).
- Replaced the "Everyone" policy on that app only with "ERP users" (Access group `erp-users`). The shared "Everyone" policy still exists and is still used by the separate "kairosjakarta admin" app; not touched.
- Identity providers left as Josef set them (Google, One-time PIN, Cloudflare). Instant auth is his call.
- SSO trusts only the signed `Cf-Access-Jwt-Assertion` header (RS256, kid from the team certs, AUD, issuer, exp/nbf/iat with 60 s leeway, type=app). The unsigned `Cf-Access-Authenticated-User-Email` header is never read. Certs cached 1 h.
- A Google sign-in skips the ERP password and required 2FA set-up (Google + Access is the gate). Password sessions keep both. Trusted devices are unchanged and run after the SSO step.
- A valid token whose email isn't an active user gets a 403 "not allowed" page; never auto-created. If the Access identity changes under an SSO session, the old session ends first.
- Signing out while behind Access redirects to /cdn-cgi/access/logout, so a shared PC goes back to Google.
- Allow list = active users, written as a full replace of the group on every user add/email change/(de)activate/delete (idempotent, self-healing). Never sends an empty list. Status (last OK time or error) is stored on company_settings and shown on the Users page.
- New Settings > Users page (Super Admin only): name, email (lower-cased), one role, active, optional password. Users added there are Google-only by default (random unusable password). An admin can't deactivate, delete or change the role of themselves.
- `active` column on users: a deactivated user fails canAccessPanel at once and loses trusted devices.
- Public landing page, robots/llms.txt and /api are now behind Access too (whole host gated). API clients would need an Access service token; the API module is off.

## 2026-12-18 Own sign-in, roles matrix, move to erp.kairosjakarta.com
- Cloudflare Access removed (Josef). The ERP's `/login` is the only gate: password + 2FA, or Google (Socialite). Allow list = active users; nobody is auto-created.
- Google: unverified emails refused; an account already linked to another Google ID is refused until an admin disconnects it; changing a user's email drops the link. The button needs ID and secret. No forced 2FA set-up for Google sessions.
- The existing `users.active` column is used (no duplicate `is_active`). `company_settings.access_*` columns are left in place, unused.
- TrustProxies is `*` (Josef's instruction), for IP/port/scheme only, never the forwarded Host. Consequence: someone hitting the origin IP directly could fake their client IP.
- Panel at `/`; `/admin/*` 301s. Landing page, sitemap and llms.txt removed; robots disallows everything.
- Roles: spatie permissions `<group>.<action>`; `Gate::before` for Super Admin. Finance/Warehouse/Sales kept with matching defaults; Staff added. Posting a credit note needs `invoices.void`.
- Delete guards moved to `getDeleteAuthorizationResponse()`: Filament 5's DeleteAction ignored the old `canDelete()` overrides.
- Code stays in the old `invoice.` folder on Hostinger; `erp.`'s web root links to it.
