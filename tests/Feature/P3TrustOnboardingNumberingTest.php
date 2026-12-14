<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Pages\CompanySettingsPage;
use App\Filament\Pages\ConfirmPasswordPage;
use App\Filament\Pages\SetupGuidePage;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Support\InvoiceNumber;
use App\Support\Onboarding;
use App\Support\TrustedDevices;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P3TrustOnboardingNumberingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-03 10:00:00');
    }

    private function admin(): User
    {
        $user = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $user;
    }

    private function invoice(string $number, string $date = '2026-06-03'): Invoice
    {
        $customer = Customer::query()->firstOrCreate(['code' => 'C1'], ['name' => 'Sekawan Ban']);
        $warehouse = Warehouse::query()->firstOrCreate(['code' => 'JKT'], ['name' => 'Jakarta', 'is_default' => true]);

        return Invoice::query()->create([
            'invoice_number' => $number, 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'draft', 'issue_date' => $date, 'due_date' => $date,
        ]);
    }

    public function test_pdf_renders_with_starter_mark(): void
    {
        CompanySetting::current()->update(['brand_mark' => 'gauge']);
        $this->assertNotNull(CompanySetting::current()->pdfLogoPath());
        $invoice = $this->invoice('VI-T-1')->load(['customer', 'items.product', 'items.batch', 'payments']);

        $this->assertStringStartsWith('%PDF-', \App\Support\Pdf::render('pdf.invoice', ['invoice' => $invoice]));
    }

    // ---- Invoice numbering ----

    public function test_default_pattern_matches_kairos_format_and_counts_on(): void
    {
        CompanySetting::current()->update(['invoice_next_number' => 1127]);
        $this->assertSame('VI-T-1127', InvoiceNumber::preview());

        $this->invoice('VI-T-1127');
        $this->assertSame('VI-T-1128', InvoiceNumber::preview());
        // Continuous: a new month keeps counting, only the Roman month changes.
        $this->assertSame('VII-T-1128', InvoiceNumber::preview(Carbon::parse('2026-07-01')));
    }

    public function test_typed_number_teaches_the_sequence_and_used_numbers_are_skipped(): void
    {
        $this->invoice('VI-T-500');
        $this->assertSame('VI-T-501', InvoiceNumber::preview());

        CompanySetting::current()->update(['invoice_next_number' => 499]); // set lower than used ones
        $this->invoice('VI-T-499');
        $this->assertSame('VI-T-501', InvoiceNumber::preview()); // 500 already used, skipped

        $this->invoice('MANUAL-1'); // doesn't fit the pattern: counter untouched
        $this->assertSame('VI-T-501', InvoiceNumber::preview());
    }

    public function test_tokens_padding_and_monthly_reset(): void
    {
        CompanySetting::current()->update(['invoice_number_pattern' => 'INV/{YYYY}/{MM}/{0000}', 'invoice_number_reset' => 'monthly', 'invoice_next_number' => 7, 'invoice_number_period' => '2026-06']);
        $this->assertSame('INV/2026/06/0007', InvoiceNumber::preview());
        $this->assertSame('INV/2026/07/0001', InvoiceNumber::preview(Carbon::parse('2026-07-02')));
        $this->assertSame(7, InvoiceNumber::parse('INV/2026/06/0007', Carbon::parse('2026-06-30')));
        $this->assertSame('XII-12-5', InvoiceNumber::render('{MR}-{M}-{N}', Carbon::parse('2026-12-01'), 5));
        $this->assertFalse(InvoiceNumber::isValidPattern('INV/{YYYY}'));
        $this->assertFalse(InvoiceNumber::isValidPattern('{N}-{000}'));
    }

    public function test_warnings_flag_gaps_and_out_of_order_dates_without_blocking(): void
    {
        CompanySetting::current()->update(['invoice_next_number' => 10]);
        $this->assertSame([], InvoiceNumber::warnings('VI-T-10', '2026-06-03'));
        $this->assertStringContainsString('10 to 12', InvoiceNumber::warnings('VI-T-13', '2026-06-03')[0]);

        $this->invoice('VI-T-10', '2026-06-20');
        $this->assertStringContainsString('VI-T-10', implode(' ', InvoiceNumber::warnings('VI-T-11', '2026-06-03')));
    }

    public function test_claim_retries_when_another_save_took_the_number(): void
    {
        CompanySetting::current()->update(['invoice_next_number' => 5]);
        $calls = 0;
        $invoice = InvoiceNumber::claim('VI-T-5', today(), function (string $number) use (&$calls) {
            if ($calls++ === 0) {
                $this->invoice($number); // someone else saves VI-T-5 first
            }

            return $this->invoice($number);
        });

        $this->assertSame('VI-T-6', $invoice->invoice_number);
        $this->assertSame('VI-T-7', InvoiceNumber::preview());
    }

    public function test_invoice_form_defaults_to_today_and_next_number(): void
    {
        $this->actingAs($this->admin());
        CompanySetting::current()->update(['invoice_next_number' => 1127]);

        Livewire::test(CreateInvoice::class)
            ->assertSet('data.invoice_number', 'VI-T-1127')
            ->assertSet('data.issue_date', '2026-06-03')
            ->set('data.issue_date', '2026-07-01')
            ->assertSet('data.invoice_number', 'VII-T-1127');
    }

    public function test_duplicate_invoice_uses_the_counter(): void
    {
        CompanySetting::current()->update(['invoice_next_number' => 40]);
        $original = $this->invoice('VI-T-40');
        $this->actingAs($this->admin());

        $copy = app(InvoiceService::class)->duplicate($original->load('items', 'customer'));
        $this->assertSame('VI-T-41', $copy->invoice_number);
    }

    // ---- Settings, onboarding, branding ----

    public function test_settings_save_numbering_branding_and_reject_svg_favicon(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        Livewire::test(CompanySettingsPage::class)
            ->set('data.invoice_next_number', 1200)
            ->set('data.brand_mark', 'tread')
            ->set('data.favicon_path', [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
            ->call('save')
            ->assertHasErrors(['data.favicon_path']);

        Livewire::test(CompanySettingsPage::class)
            ->set('data.invoice_next_number', 1200)
            ->set('data.invoice_number_pattern', 'NO-COUNTER')
            ->call('save')
            ->assertHasErrors(['data.invoice_number_pattern']);

        Livewire::test(CompanySettingsPage::class)
            ->set('data.invoice_next_number', 1200)
            ->set('data.brand_mark', 'tread')
            ->call('save')
            ->assertHasNoErrors();

        $c = CompanySetting::current();
        $this->assertTrue($c->invoice_numbering_confirmed);
        $this->assertSame('VI-T-1200', InvoiceNumber::preview());
        $this->assertStringEndsWith('branding/starters/tread.svg', $c->faviconUrl());
        $this->assertStringEndsWith('tread.svg', (string) $c->pdfLogoPath());
        $this->get('/admin/invoices')->assertOk()->assertSee('branding/starters/tread.svg', false);
    }

    public function test_onboarding_prompts_once_then_banner_until_complete(): void
    {
        $this->actingAs($this->admin());
        $this->assertGreaterThan(0, Onboarding::remaining());

        $this->get('/admin')->assertRedirect(SetupGuidePage::getUrl());
        $this->get('/admin')->assertOk()->assertSee('Continue setup');
        $this->get('/admin/onboarding/snooze')->assertRedirect();
        $this->get('/admin')->assertOk()->assertDontSee('Continue setup');
        $this->get(SetupGuidePage::getUrl())->assertOk();

        CompanySetting::current()->update([
            'address' => 'Jl. Pluit', 'phone' => '0812', 'npwp_16' => '0912345678031000',
            'bank_name' => 'BCA', 'bank_account' => '5205066664', 'bank_holder' => 'PT Kairos', 'brand_mark' => 'gauge',
        ]);
        Livewire::test(SetupGuidePage::class)->call('saveStep', 'numbering');
        $this->assertTrue(Onboarding::complete());
    }

    public function test_non_admin_sees_ask_an_admin_banner_and_no_prompt(): void
    {
        $staff = User::query()->create(['name' => 'Staff', 'email' => 's@example.test', 'password' => 'x-password-1']);
        $this->actingAs($staff)->get('/admin')->assertOk()->assertSee('Ask an admin');
        $this->get(SetupGuidePage::getUrl())->assertForbidden();
    }

    // ---- Trusted devices ----

    public function test_trusted_cookie_signs_in_and_sensitive_pages_ask_for_password(): void
    {
        $user = $this->admin();
        $device = TrustedDevices::trust($user, 'Office PC', request());
        $token = collect(\Illuminate\Support\Facades\Cookie::getQueuedCookies())->firstWhere(fn ($c) => $c->getName() === TrustedDevices::COOKIE)->getValue();
        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $this->assertNotSame($token, TrustedDevice::query()->value('token_hash')); // only the hash is stored

        $this->withCookie(TrustedDevices::COOKIE, $token)->withSession(['onboarding.prompted' => true])
            ->get('/admin/login')->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($device->fresh()->last_used_at);

        $this->get('/admin/invoices')->assertOk();
        $this->get('/admin/settings/trusted-devices')->assertRedirectContains('/admin/confirm-password');
        $this->get('/admin/profile')->assertRedirectContains('/admin/confirm-password');

        Livewire::test(ConfirmPasswordPage::class, ['return' => '/admin/settings/trusted-devices'])
            ->set('data.password', 'wrong')->call('confirm')->assertHasErrors(['data.password']);
        Livewire::test(ConfirmPasswordPage::class, ['return' => 'https://evil.example/x'])
            ->set('data.password', 'secret-password')->call('confirm')->assertRedirect(Filament::getUrl());
        $this->get('/admin/settings/trusted-devices')->assertOk()->assertSee('Office PC');
    }

    public function test_expired_wrong_or_skipped_cookies_do_not_sign_in(): void
    {
        $user = $this->admin();
        TrustedDevices::trust($user, 'Old', request())->update(['expires_at' => now()->subDay()]);
        $this->withCookie(TrustedDevices::COOKIE, str_repeat('a', 64))->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();

        $device = TrustedDevices::trust($user, 'PC', request());
        $token = collect(\Illuminate\Support\Facades\Cookie::getQueuedCookies())->filter(fn ($c) => $c->getName() === TrustedDevices::COOKIE)->last()->getValue();
        $this->withCookie(TrustedDevices::COOKIE, $token)->withCookie(TrustedDevices::SKIP_COOKIE, '1')->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->assertTrue($device->exists);
    }

    public function test_password_or_authenticator_change_removes_all_trust(): void
    {
        $user = $this->admin();
        TrustedDevices::trust($user, 'A', request());
        TrustedDevices::trust($user, 'B', request());
        $this->assertSame(2, $user->trustedDevices()->count());

        $user->update(['password' => 'new-secret-password']);
        $this->assertSame(0, $user->trustedDevices()->count());

        TrustedDevices::trust($user, 'C', request());
        $user->forceFill(['app_authentication_secret' => 'ABCDEFGHIJKLMNOP'])->save();
        $this->assertSame(0, $user->trustedDevices()->count());
    }

    public function test_login_with_trust_box_trusts_device_only_with_two_factor(): void
    {
        $user = $this->admin();

        Livewire::test(Login::class)
            ->set('data.email', 'admin@example.test')->set('data.password', 'secret-password')
            ->set('data.trust_device', true)->set('data.device_name', 'Office PC')
            ->call('authenticate');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, TrustedDevice::count()); // no authenticator set up: not trusted

        auth()->logout();
        $user->forceFill(['app_authentication_secret' => 'ABCDEFGHIJKLMNOP'])->save();
        config(['app.mfa_required' => false]);
        // With an authenticator the login asks for the code first; trusting happens only after it passes.
        Livewire::test(Login::class)
            ->set('data.email', 'admin@example.test')->set('data.password', 'secret-password')
            ->set('data.trust_device', true)->call('authenticate');
        $this->assertGuest();
        $this->assertSame(0, TrustedDevice::count());
    }

    public function test_trusted_devices_page_lists_and_removes(): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        TrustedDevices::trust($user, 'Office PC', request());
        TrustedDevices::trust($user, 'Laptop', request());

        Livewire::test(\App\Filament\Pages\TrustedDevicesPage::class)
            ->assertSee('Office PC')
            ->callAction('removeAll');
        $this->assertSame(0, TrustedDevice::count());
    }
}
