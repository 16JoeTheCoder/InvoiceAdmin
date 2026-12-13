<?php

use App\Services\InvoiceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hostinger cron runs `php artisan schedule:run` every minute (see docs/HOSTINGER_DEPLOY.md).
Schedule::command('kairos:backup-cleanup')->daily();
Schedule::call(fn () => app(InvoiceService::class)->markOverdue())->dailyAt('00:10')->name('kairos:mark-overdue');
