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

## Google sign-in (Cloudflare Access)
- The whole `invoice` host sits behind a Cloudflare Access application (Zero Trust > Access > Applications). Its policy allows one Access group, `erp-users`.
- The ERP verifies Cloudflare's signed `Cf-Access-Jwt-Assertion` token (RS256 against `https://<team>/cdn-cgi/access/certs`, AUD tag, issuer, expiry). A valid token for an active ERP user signs straight in, with no ERP password or 2FA. A valid token for anyone else gets a "not allowed" page; nobody is auto-created. No token (someone reaching the server directly) means the normal password + 2FA login.
- Settings > Users is the allow list: adding, deactivating or deleting a user rewrites the `erp-users` group through the Cloudflare API (after the save commits, 3 HTTP retries). The page shows sync status and a "Sync with Google sign-in" button; `php artisan kairos:users --sync` does the same from the server.
- Server `.env`: `CF_ACCESS_TEAM_DOMAIN`, `CF_ACCESS_AUD` (turn on the sign-in) and `CF_ACCESS_ACCOUNT_ID`, `CF_ACCESS_GROUP_ID`, `CF_ACCESS_API_TOKEN` (turn on the sync). The token needs only "Access: Groups Write" for the account.
- Google-only admin: `php artisan kairos:create-admin someone@example.com --name="Name" --google` (random unusable password, no prompt).
- Deploy agent: SSH/cron deploys run on the server and don't pass through Access. Checking pages from outside now needs a Cloudflare Access service token or a signed-in browser.
