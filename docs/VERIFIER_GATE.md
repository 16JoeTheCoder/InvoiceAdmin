# Verifier gate (V1)

V1 is read-only on `app/` and `resources/`; owns `database/seeders/KairosDemoSeeder.php`, `tests/Feature/KairosErpSmokeTest.php`, `docs/VERIFIER_REPORT.md`. Defects found → reported to Lead with file:line, Lead fixes.

Gate passes only when all of these hold:
1. `php artisan migrate:fresh --seed` (DatabaseSeeder → KairosDemoSeeder) succeeds; demo login `admin@kairosjakarta.com` / `password` (Super Admin) + finance/warehouse/sales users.
2. `php artisan test` green with the non-vacuous scenarios of the master prompt §5.2 (PO + landed cost WAC; Quotation→Invoice code 04 math 9166666.67 / 1100000.00 / 11100000.00 + stock + balanced GL + activity log; 8 PDFs `%PDF-`; Faktur XML + BPPU XML; void & credit note reversals; KlikBCA reconcile → paid + commission; module toggle 403 + canAccess/shouldRegisterNavigation; custom field persistence).
3. `vendor/bin/phpstan analyse` (level in phpstan.neon) clean.
4. `npm run build` clean; `php artisan route:list` clean.
5. Browser QA at 1440×900 and 390×844, light + dark: Dashboard, Invoice builder, Module manager (toggle + Flip), UI Studio, Coretax export, Stock opname, Financial statements — no console/Livewire errors, no stuck opacity, no horizontal overflow.
