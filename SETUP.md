# Kairos ERP setup and deploy

Live: https://invoice.kairosjakarta.com (Hostinger shared hosting, PHP 8.3, MySQL). DNS on Cloudflare. Firebase is not used by this app.

## Local (your computer or a cloud agent)
```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed --seeder=KairosDemoSeeder
KAIROS_MFA_REQUIRED=false php artisan serve   # http://127.0.0.1:8000/admin, admin@kairosjakarta.com / password
php artisan test
```

## Deploy an update (agent or SSH, on the Hostinger server)
App folder: `~/domains/invoice.kairosjakarta.com/kairos`; `public_html` is a symlink to `kairos/public`; `.env` exists only there.
```bash
cd ~/domains/invoice.kairosjakarta.com/kairos && git pull origin main && bash scripts/hostinger-deploy.sh
```
The script: maintenance mode, composer install, **database backup** (`kairos:backup`, stops if it fails), forward-only `migrate --force`, one-time Essentials module set, cache rebuild, back up. Never run `migrate:fresh` or demo seeders on live.
No SSH? Add a one-off hPanel cron job: `/bin/bash /home/<user>/domains/invoice.kairosjakarta.com/kairos/scripts/hostinger-deploy.sh` (one program per job, no `cd`/`&&`), then delete it.

## Agent tools
- Hostinger: the Hostinger connector (hPanel API: files, cron, databases, backups). Credentials stay in the server `.env`, never in the repo.
- Cloudflare: the Cloudflare connector or API token with Zone DNS Edit + Zone Settings Edit for kairosjakarta.com. Keep `invoice` proxied (orange cloud), SSL mode Full (strict).
- Firebase: not needed. If a future front end moves to Firebase Hosting, add a `firebase.json` and deploy with `firebase deploy --only hosting --token "$FIREBASE_TOKEN"`.

## After the Phase 2 deploy
- Two-factor sign-in is required: the first visit to /admin asks you to scan a QR code with an authenticator app and save the recovery codes.
- Modules start on Essentials; switch more on in Settings > Modules.
- API and MCP for AI assistants: switch on the "API & AI access" module, then create a key under API keys. MCP endpoint: `POST /api/v1/mcp` with `Authorization: Bearer <key>`.
