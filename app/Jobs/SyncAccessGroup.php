<?php

namespace App\Jobs;

use App\Support\CloudflareAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Pushes the active users' emails to the Cloudflare Access group, after the DB commit (HTTP call retries 3x). */
class SyncAccessGroup implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        CloudflareAccess::syncGroup();
    }
}
