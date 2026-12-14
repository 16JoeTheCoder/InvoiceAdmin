# Kairos ERP

Invoicing, stock (DOT batches, multi-warehouse, import landed cost), commercial sales, double-entry accounting and Indonesian Coretax tax for PT Kairos Sukses Sejahtera. Laravel 13 + Filament 5, built for Hostinger shared hosting.

## Local setup

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed --seeder=KairosDemoSeeder
php artisan serve   # http://127.0.0.1:8000/admin  (admin@kairosjakarta.com / password)
php artisan test
```

Setup and deploy: [SETUP.md](SETUP.md) (details in [docs/HOSTINGER_DEPLOY.md](docs/HOSTINGER_DEPLOY.md)). Design: [DESIGN.md](DESIGN.md). Handoff notes: [HANDOFF.md](HANDOFF.md).
