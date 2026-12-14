@php
    $left = \App\Support\Onboarding::remaining();
    $show = $left > 0 && ! session('onboarding.snoozed') && ! request()->routeIs('filament.admin.pages.setup-guide');
    $canEdit = \App\Filament\Pages\SetupGuidePage::canAccess();
@endphp
@if ($show)
    <div class="kairos-onboarding-banner" role="status" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;margin:0 0 1rem;padding:.75rem 1rem;border:1px solid var(--primary-300, #c8ccd2);border-radius:.75rem;font-size:.875rem">
        <span>
            @if ($canEdit)
                {{ trans_choice('{1} 1 setup step still has empty details.|[2,*] :count setup steps still have empty details.', $left, ['count' => $left]) }}
            @else
                {{ __('Some company details are still empty. Ask an admin to finish the setup guide.') }}
            @endif
        </span>
        <span style="display:flex;gap:.5rem">
            @if ($canEdit)
                <x-filament::button size="sm" tag="a" :href="\App\Filament\Pages\SetupGuidePage::getUrl()">{{ __('Continue setup') }}</x-filament::button>
            @endif
            <x-filament::button size="sm" color="gray" tag="a" :href="route('filament.admin.onboarding.snooze')">{{ __('Remind me later') }}</x-filament::button>
        </span>
    </div>
@endif
