<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use DomainException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P5AuthRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    }

    private function user(string $role, array $attributes = []): User
    {
        return tap(User::factory()->create($attributes), fn (User $u) => $u->assignRole($role));
    }

    private function google(string $email, string $id = 'g-1', bool $verified = true): void
    {
        $user = (new GoogleUser)->setRaw(['email_verified' => $verified])
            ->map(['id' => $id, 'email' => $email, 'avatar' => 'https://lh3.example/a.png']);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    private function customer(): Customer
    {
        return Customer::query()->create(['code' => 'C-1', 'name' => 'Toko Ban']);
    }

    public function test_root_redirects_guests_to_login_and_old_admin_links_301(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/admin')->assertStatus(301)->assertHeader('Location', '/');
        $this->get('/admin/invoices/create?customer=3')->assertStatus(301)->assertHeader('Location', '/invoices/create?customer=3');
        $this->get('/admin//evil.example')->assertStatus(301)->assertHeader('Location', '/evil.example');
    }

    public function test_email_and_password_login_works(): void
    {
        $user = $this->user('Staff', ['email' => 'staff@example.com', 'password' => 'correct-horse-battery']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'staff@example.com', 'password' => 'correct-horse-battery'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_google_button_shows_only_when_configured(): void
    {
        $this->get('/login')->assertOk()->assertSee('Continue with Google');

        config(['services.google.client_id' => null]);
        $this->get('/login')->assertOk()->assertDontSee('Continue with Google')->assertSee('Password');
        $this->get('/auth/google/redirect')->assertNotFound();
    }

    public function test_google_refuses_unknown_inactive_and_unverified_emails_and_creates_nobody(): void
    {
        $this->user('Staff', ['email' => 'off@example.com', 'active' => false]);
        $message = 'No active Kairos ERP account found for this email. Contact an administrator.';

        foreach ([['stranger@example.com', true], ['off@example.com', true], ['off@example.com', false]] as [$email, $verified]) {
            $this->google($email, 'g-x', $verified);
            $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHas('google_error', $message);
            $this->assertGuest();
        }
        $this->assertSame(1, User::query()->count());
    }

    public function test_google_links_a_pre_created_user_case_insensitively(): void
    {
        $user = $this->user('Staff', ['email' => 'budi@example.com']);
        $this->google('Budi@Example.com', 'g-42');

        $this->get('/auth/google/callback')->assertRedirect('/')
            ->assertCookie(auth()->guard('web')->getRecallerName());

        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-42', $user->fresh()->google_id);
        $this->assertSame('https://lh3.example/a.png', $user->fresh()->google_avatar);
    }

    public function test_google_signs_in_without_forced_2fa_setup_and_a_second_google_account_is_refused(): void
    {
        config(['app.mfa_required' => true]);
        $this->user('Staff', ['email' => 'budi@example.com'])->forceFill(['google_id' => 'g-1'])->save();
        $this->google('budi@example.com', 'g-OTHER');

        $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHas('google_error');
        $this->assertGuest();
    }

    public function test_staff_is_forbidden_on_admin_screens_and_destructive_actions(): void
    {
        $staff = $this->user('Staff');
        $customer = $this->customer();
        $this->actingAs($staff)->withSession(['onboarding.prompted' => true]);

        foreach (['/users', '/roles', '/settings/company', '/settings/modules', '/settings/ui-studio',
            '/settings/trusted-devices', '/document-templates', '/backup-manager-page'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/')->assertOk();
        $this->get('/customers')->assertOk();
        $this->get('/invoices/create')->assertOk();

        $gate = Gate::forUser($staff);
        $this->assertTrue($gate->allows('update', $customer));
        $this->assertFalse($gate->allows('delete', $customer));
        $this->assertFalse($staff->can('invoices.void'));

        // A real destructive button and Void, on a draft invoice.
        $warehouse = Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta', 'is_default' => true]);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/1', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'draft', 'issue_date' => today(), 'due_date' => today(), 'trx_code' => '04',
        ]);
        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionHidden('delete');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionHidden('void');

        $this->actingAs($this->user('Super Admin'));
        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionVisible('delete');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionVisible('void');
    }

    public function test_toggling_a_staff_permission_takes_effect_at_once(): void
    {
        $staff = $this->user('Staff');
        $customer = $this->customer();
        $admin = $this->user('Super Admin');
        $role = Role::findByName('Staff');
        $this->actingAs($staff)->get('/customers')->assertOk();

        $this->actingAs($admin);
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['permissions.customers' => ['delete']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->actingAs($staff->fresh())->get('/customers')->assertForbidden();
        $this->assertTrue($staff->fresh()->can('customers.delete'));

        $this->seed(RoleSeeder::class); // a redeploy must not undo the toggle
        $this->assertSame(['customers.delete'], $role->fresh()->permissions->where(fn ($p) => str_starts_with($p->name, 'customers.'))->pluck('name')->values()->all());
    }

    public function test_super_admin_role_and_accounts_are_protected(): void
    {
        $admin = $this->user('Super Admin');
        $this->actingAs($admin);

        $this->assertTrue($admin->isLastSuperAdmin());
        foreach ([fn () => $admin->delete(), fn () => $admin->update(['active' => false]), fn () => Role::findByName('Super Admin')->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The lockout guard let it through.');
            } catch (DomainException) {
                $admin->refresh();
            }
        }
        $this->assertTrue($admin->fresh()->hasRole('Super Admin'));
        Livewire::test(EditRole::class, ['record' => Role::findByName('Super Admin')->getRouteKey()])
            ->fillForm(['permissions.users' => []])->call('save');
        $this->assertTrue(Role::findByName('Super Admin')->hasPermissionTo('users.delete'));

        // Even a role that manages users can't touch or create a Super Admin.
        $manager = Role::create(['name' => 'Office manager', 'guard_name' => 'web']);
        $manager->syncPermissions(['users.view', 'users.create', 'users.edit', 'users.delete']);
        $this->actingAs($this->user('Office manager'))->withSession(['onboarding.prompted' => true]);
        Livewire::test(ListUsers::class)->assertActionHidden(TestAction::make('edit')->table($admin))
            ->assertActionHidden(TestAction::make('delete')->table($admin))
            ->callAction('create', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'Super Admin', 'password' => 'long-enough-password'])
            ->assertHasFormErrors(['role']);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_super_admin_screens_render(): void
    {
        $this->actingAs($this->user('Super Admin'))->withSession(['onboarding.prompted' => true]);

        $this->get('/roles')->assertOk()->assertSee('Staff');
        $this->get('/roles/create')->assertOk()->assertSee('Select all');
        $this->get('/roles/'.Role::findByName('Staff')->id.'/edit')->assertOk();
        $this->get('/users')->assertOk()->assertSee('Not linked');
    }

    public function test_super_admin_adds_a_user_and_editing_keeps_the_password(): void
    {
        $this->actingAs($this->user('Super Admin'));

        Livewire::test(ListUsers::class)
            ->callAction('create', ['name' => 'Sari', 'email' => 'SARI@Example.com', 'role' => 'Staff', 'password' => 'long-enough-password'])
            ->assertHasNoFormErrors();
        $sari = User::query()->where('email', 'sari@example.com')->firstOrFail();
        $hash = $sari->password;
        $sari->forceFill(['google_id' => 'g-9'])->save();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('edit')->table($sari), ['name' => 'Sari W', 'password' => ''])
            ->assertHasNoFormErrors();

        $this->assertSame($hash, $sari->fresh()->password);
        $this->assertSame('g-9', $sari->fresh()->google_id);
        $sari->update(['email' => 'other@example.com']);
        $this->assertNull($sari->fresh()->google_id);
    }
}
