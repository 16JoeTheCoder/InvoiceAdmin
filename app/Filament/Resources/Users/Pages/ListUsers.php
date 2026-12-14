<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\CompanySetting;
use App\Support\CloudflareAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('Sync with Google sign-in')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(CloudflareAccess::syncEnabled())
                ->action(function (): void {
                    CloudflareAccess::syncGroup()
                        ? Notification::make()->success()->title(__('Google sign-in list is up to date'))->send()
                        : Notification::make()->danger()->persistent()->title(__('Sync failed'))
                            ->body(CompanySetting::current()->access_sync_error)->send();
                }),
            CreateAction::make()->using(fn (array $data) => UserResource::save(null, $data))->after(fn () => $this->warnIfSyncFailed()),
        ];
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! CloudflareAccess::syncEnabled()) {
            return __('Google sign-in list: not connected. Add the Cloudflare settings to the server .env to keep it in step with this list.');
        }
        $c = CompanySetting::current();
        if ($c->access_sync_error) {
            return __('Google sign-in list is out of date: :error Press "Sync with Google sign-in" to try again.', ['error' => $c->access_sync_error]);
        }

        return $c->access_synced_at
            ? __('Active users can sign in with Google. Last synced :time.', ['time' => $c->access_synced_at->diffForHumans()])
            : __('Active users can sign in with Google. Not synced yet.');
    }

    /** Saving a user syncs the allow list; tell the admin at once if Cloudflare refused it. */
    public function warnIfSyncFailed(): void
    {
        if (CloudflareAccess::syncEnabled() && ($error = CompanySetting::current()->access_sync_error)) {
            Notification::make()->warning()->persistent()->title(__('Saved, but the Google sign-in list didn’t update'))->body($error)->send();
        }
    }
}
