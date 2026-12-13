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
