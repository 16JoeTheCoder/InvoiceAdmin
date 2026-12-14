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
