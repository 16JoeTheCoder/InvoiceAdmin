# Kairos ERP setup and deploy

Live: https://erp.kairosjakarta.com (Hostinger shared hosting, PHP 8.3, MySQL). DNS on Cloudflare. Firebase is not used by this app.

## Local (your computer or a cloud agent)
```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed --seeder=KairosDemoSeeder
KAIROS_MFA_REQUIRED=false php artisan serve   # http://127.0.0.1:8000, admin@kairosjakarta.com / password
php artisan test
```

## Deploy an update (agent or SSH, on the Hostinger server)
App folder (kept from the old hostname): `~/domains/invoice.kairosjakarta.com/kairos`; `~/domains/erp.kairosjakarta.com/public_html` is a symlink to `kairos/public`; `.env` exists only there.
```bash
cd ~/domains/invoice.kairosjakarta.com/kairos && git pull origin main && bash scripts/hostinger-deploy.sh
```
The script: maintenance mode, composer install, **database backup** (`kairos:backup`, stops if it fails), forward-only `migrate --force`, one-time Essentials module set, cache rebuild, back up. Never run `migrate:fresh` or demo seeders on live.
No SSH? Add a one-off hPanel cron job: `/bin/bash /home/<user>/domains/invoice.kairosjakarta.com/kairos/scripts/hostinger-deploy.sh` (one program per job, no `cd`/`&&`), then delete it.

## Agent tools
- Hostinger: the Hostinger connector (hPanel API: files, cron, databases, backups). Credentials stay in the server `.env`, never in the repo.
- Cloudflare: the Cloudflare connector or API token with Zone DNS Edit + Zone Settings Edit for kairosjakarta.com. Keep `erp` proxied (orange cloud), SSL mode Full (strict).
- Firebase: not needed. If a future front end moves to Firebase Hosting, add a `firebase.json` and deploy with `firebase deploy --only hosting --token "$FIREBASE_TOKEN"`.

## After the Phase 2 deploy
- Two-factor sign-in is required: the first password sign-in asks you to scan a QR code with an authenticator app and save the recovery codes.
- Modules start on Essentials; switch more on in Settings > Modules.
- API and MCP for AI assistants: switch on the "API & AI access" module, then create a key under API keys. MCP endpoint: `POST /api/v1/mcp` with `Authorization: Bearer <key>`.

## Sign-in and roles
- No Cloudflare Access. `https://erp.kairosjakarta.com` shows the ERP's own `/login`: email + password (with authenticator 2FA), or "Continue with Google".
- Google: set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` in the server `.env`, whitelist `https://erp.kairosjakarta.com/auth/google/callback` in Google Cloud Console, then `php artisan optimize`. The button stays hidden until both ID and secret exist.
- Only users already in Settings > Users (and active) get in. The first Google sign-in links the account. Google sign-ins don't force authenticator set-up.
- Settings > Roles & Permissions (Super Admin only) sets what each role may do. `db:seed --class=RoleSeeder` runs on every deploy and never overwrites your toggles.
