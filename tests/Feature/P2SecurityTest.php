<?php

namespace Tests\Feature;

use App\Contracts\JournalEngineInterface;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Http\Controllers\PrivateFileController;
use App\Models\Account;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P2SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function expenseWithReceipt(): \App\Models\Expense
    {
        app(JournalEngineInterface::class)->ensureChart();
        Storage::disk('local')->put('expenses/nota.pdf', '%PDF-1.4 test');

        return ExpenseResource::createAndBook([
            'expense_date' => '2026-12-08', 'account_id' => Account::query()->where('code', '6-1500')->value('id'),
            'payee_name' => 'Toko', 'description' => 'ATK', 'amount' => '100000', 'vat_amount' => '0', 'pph_type' => null,
            'receipt_path' => 'expenses/nota.pdf',
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    public function test_receipts_are_served_only_after_the_policy_check(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $expense = $this->expenseWithReceipt();
        $url = PrivateFileController::url($expense);

        $this->assertStringContainsString('/files/expense/', $url);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->user('Warehouse'))->get($url)->assertForbidden();
        $this->actingAs($this->user('Finance'))->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->user('Finance'))->get('/files/other/'.$expense->id)->assertNotFound();
        $this->assertFalse(Storage::disk('public')->exists('expenses/nota.pdf'));
    }

    public function test_svg_receipts_are_rejected(): void
    {
        Storage::fake('local');
        app(JournalEngineInterface::class)->ensureChart();
        $this->actingAs($this->user('Finance'));
        $svg = UploadedFile::fake()->createWithContent('nota.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'expense_date' => '2026-12-15', 'account_id' => Account::query()->where('code', '6-1500')->value('id'), 'payee_name' => 'Toko',
                'description' => 'ATK', 'amount' => '100000', 'vat_amount' => '0', 'pph_type' => null, 'receipt_path' => $svg,
            ])
            ->call('create')
            ->assertHasErrors(['data.receipt_path']);

        $pdf = UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        Livewire::test(CreateExpense::class)
            ->fillForm([
                'expense_date' => '2026-12-15', 'account_id' => Account::query()->where('code', '6-1500')->value('id'), 'payee_name' => 'Toko',
                'description' => 'ATK', 'amount' => '100000', 'vat_amount' => '0', 'pph_type' => null, 'receipt_path' => $pdf,
            ])
            ->call('create')
            ->assertHasNoErrors();
        $this->assertCount(1, Storage::disk('local')->files('expenses'));
    }

    public function test_two_factor_sign_in_is_set_up_for_the_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertInstanceOf(AppAuthentication::class, $panel->getMultiFactorAuthenticationProviders()['app'] ?? null);

        $user = User::factory()->create();
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $user->refresh();
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->getAppAuthenticationSecret());
        $this->assertNotSame('JBSWY3DPEHPK3PXP', $user->getRawOriginal('app_authentication_secret'));
    }

    public function test_cloudflare_headers_give_the_real_ip_and_https_but_never_a_new_host(): void
    {
        \Illuminate\Support\Facades\Route::get('/_ip', fn (\Illuminate\Http\Request $r) => $r->ip().' '.url('/x'));

        $this->withServerVariables(['REMOTE_ADDR' => '162.158.1.1'])
            ->get('/_ip', ['X-Forwarded-For' => '1.2.3.4, 36.80.1.2', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
            ->assertSee('36.80.1.2 https://localhost', false)
            ->assertDontSee('evil.example');
    }

    public function test_deploy_backup_is_written_and_verified(): void
    {
        User::factory()->create();
        $this->artisan('kairos:backup')->expectsOutputToContain('written and verified')->assertSuccessful();
        array_map('unlink', glob(storage_path('app/backups/db-*.sql')) ?: []);
    }
}
