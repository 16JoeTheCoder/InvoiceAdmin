# Deploying Kairos ERP to Hostinger (Premium shared hosting)

> **Live setup (Dec 2026):** the app runs at `https://invoice.kairosjakarta.com`. Code is in `~/domains/invoice.kairosjakarta.com/kairos`, `public_html` is a symlink to `kairos/public`, and `.env` exists only on the server. To update: `git pull` in `kairos`, then `bash scripts/hostinger-deploy.sh`. First admin: `php artisan kairos:create-admin you@kairosjakarta.com --name=Josef` (asks for the password). hPanel cron jobs run without a shell, so `cd`, `&&` and `;` do not work there: call one program per job (for example `/bin/bash /home/u691435574/domains/invoice.kairosjakarta.com/kairos/scripts/hostinger-deploy.sh`).

Target: `https://erp.kairosjakarta.com`, PHP 8.3 or 8.4, MySQL 8, standard cron. No Node, Redis or queue worker is needed on the server: built CSS/JS (`public/build`, `public/css|js|fonts/filament`) is committed.

## 1. hPanel setup (once)

1. **Subdomain**: Domains → Subdomains → create `erp.kairosjakarta.com`. Its folder is `~/domains/erp.kairosjakarta.com/public_html`.
2. **PHP version**: Advanced → PHP Configuration → pick **8.3** (or 8.4) for that site. Under PHP extensions make sure these are on: `pdo_mysql`, `mbstring`, `intl`, `zip`, `gd`, `fileinfo`, `dom`, `xml`, `curl`, `openssl`, `tokenizer`, `ctype`, `sodium`. (`bcmath` is not required; money maths uses brick/math.)
   Recommended PHP options: `memory_limit 512M`, `max_execution_time 120`, `upload_max_filesize 32M`, `post_max_size 32M`.
3. **Database**: Databases → MySQL Databases → create DB + user (e.g. `u123456789_kairos`), note the password.
4. **SSL**: Security → SSL → install the free certificate for the subdomain. (If DNS is on Cloudflare: proxied record is fine; set SSL mode to Full (strict).)
5. **SSH**: Advanced → SSH Access → enable, note host, port (usually 65002) and user.

## 2. First deploy over SSH

```bash
ssh -p 65002 u123456789@<server-ip>

# PHP CLI on shared hosting may default to an older version: pin 8.3.
echo "alias php='/opt/alt/php83/usr/bin/php'" >> ~/.bashrc && source ~/.bashrc
php -v   # must print 8.3.x (use /opt/alt/php84/usr/bin/php for 8.4)

cd ~/domains/erp.kairosjakarta.com
git clone https://github.com/16JoeTheCoder/InvoiceAdmin.git kairos   # private repo: use a deploy key or token
cd kairos

php $(command -v composer) install --no-dev --optimize-autoloader --no-interaction
cp .env.hostinger.example .env
nano .env                      # fill DB_DATABASE / DB_USERNAME / DB_PASSWORD
php artisan key:generate --force

php artisan migrate --force
php artisan db:seed --force    # roles, chart of accounts, module rows, settings (no demo data)
# Optional demo data for a staging copy ONLY:
# php artisan db:seed --class=KairosDemoSeeder --force

php artisan storage:link
php artisan filament:optimize
php artisan optimize
chmod -R ug+rwX storage bootstrap/cache
```

### Point the web root at `public/`

Preferred (symlink):

```bash
cd ~/domains/erp.kairosjakarta.com
mv public_html public_html.bak
ln -s kairos/public public_html
```

If symlinks are not allowed on the plan, keep `public_html` and put this `.htaccess` in it instead:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTPS} !=on
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
    RewriteRule ^(.*)$ ../kairos/public/$1 [L]
</IfModule>
```

(If the host rejects the `../` rewrite, copy the contents of `kairos/public` into `public_html` and edit `public_html/index.php` so its two `__DIR__.'/../'` paths point to `__DIR__.'/../kairos/'`.)

`kairos/public/.htaccess` is Laravel's standard file; add the HTTPS redirect above it if Cloudflare/hPanel is not already forcing HTTPS.

### Create the first admin

```bash
php artisan tinker --execute '$u = App\Models\User::create(["name"=>"Josef","email"=>"you@kairosjakarta.com","password"=>bcrypt("CHANGE-ME")]); $u->assignRole("Super Admin");'
```

Then log in at `https://erp.kairosjakarta.com/admin`, open **Studio & Settings → Company** and fill the real NPWP (16 digits) and NITKU (22 digits), logo and bank details.

## 3. Cron (hPanel → Advanced → Cron Jobs, every minute)

```
* * * * * /opt/alt/php83/usr/bin/php /home/u123456789/domains/erp.kairosjakarta.com/kairos/artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks: `kairos:backup-cleanup` (daily, keeps 14 days of backups) and invoice overdue marking (00:10 Asia/Jakarta).

## 4. Updating

```bash
cd ~/domains/erp.kairosjakarta.com/kairos
php artisan down
git pull
php $(command -v composer) install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize:clear && php artisan filament:optimize && php artisan optimize
php artisan up
```

If you change CSS/JS locally, run `npm ci && npm run build` before committing; the server never builds assets.

## 5. Backups

**Studio & Settings → Backups** (Super Admin) creates a pure-PHP SQL dump and a media zip under `storage/app/backups`. Download them off-server regularly; hPanel's own daily backups are a second layer.

## 6. Troubleshooting

| Symptom | Fix |
|---|---|
| 500 after deploy | `tail -50 storage/logs/laravel-*.log`; usually `.env` DB values or folder permissions |
| `composer` uses PHP 7/8.1 | call it as `php $(command -v composer) …` with the 8.3 alias |
| Login loops | `SESSION_SECURE_COOKIE=true` needs HTTPS; check `APP_URL` matches the domain |
| Styles missing | `public/build` must exist in the repo; run `php artisan filament:assets` |
| PDFs slow or blank | raise `memory_limit` to 512M; DomPDF needs `gd` and `dom` |
| Times off by 7 hours | `APP_TIMEZONE=Asia/Jakarta` in `.env`, then `php artisan config:cache` |
