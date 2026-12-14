<?php

namespace App\Http\Responses;

use App\Support\CloudflareAccess;
use Filament\Auth\Http\Responses\LogoutResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/** Behind Cloudflare Access, signing out also ends the Google/Access session, so the next visit asks Google again. */
class AccessLogoutResponse extends LogoutResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        return CloudflareAccess::emailFrom($request) ? redirect()->to('/cdn-cgi/access/logout') : parent::toResponse($request);
    }
}
