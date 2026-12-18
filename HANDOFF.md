# Kairos ERP — handoff

Laravel 13.46 + Filament 5.12, PHP 8.3+, MySQL 8 (SQLite locally). Panel at `/` (login `/login`); live at https://erp.kairosjakarta.com.

**Demo logins** (only after `php artisan db:seed --class=KairosDemoSeeder`; never on production):
admin@ / finance@ / warehouse@ / sales@kairosjakarta.com, password `password`.

**Roles**: Super Admin (all), Staff (daily work, no delete/void/admin), Finance, Warehouse, Sales. Editable under Settings > Roles & Permissions; catalogue in `app/Support/Permissions.php`.

**Modules**: all 19 on by default; toggle in Studio & Settings → Modules (Super Admin). Minimal preset keeps Coretax Faktur only.

**Checks**: `php artisan test` → 82 passed. `npm run build` OK. phpstan not run (GitHub blocked in build VM); run `vendor/bin/phpstan analyse` once.

**Placeholders to replace**: company NPWP/NITKU, address, logo, bank details, invoice numbering (the setup guide at /setup-guide walks an admin through them); real users; real Kumho SKUs/prices; Coretax XML is generated locally only (upload to DJP by hand); KlikBCA import reads the CSV you download, no bank API.

**Deploy**: `docs/HOSTINGER_DEPLOY.md`. Env template: `.env.hostinger.example`. Cron: `schedule:run` every minute.

**Docs**: `decision.md`, `log.md`, `VERIFIER_REPORT.md`, `docs/` (contract + module specs), `DESIGN.md`.
