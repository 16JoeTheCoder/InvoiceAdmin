<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminSetup;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_time_link_creates_admin_then_shuts_off(): void
    {
        $this->seed(RoleSeeder::class);
        $token = AdminSetup::issue(1);

        $this->get('/setup/'.str_repeat('a', 48))->assertNotFound();
        $this->get("/setup/$token")->assertOk()->assertSee('Create the first admin');

        $this->post("/setup/$token", [
            'name' => 'Josef', 'email' => 'owner@example.com',
            'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1',
        ])->assertRedirect('/admin/login');

        $this->assertTrue(User::where('email', 'owner@example.com')->first()->hasRole('Super Admin'));
        $this->get("/setup/$token")->assertNotFound();
        $this->artisan('kairos:admin-setup-link')->assertFailed();
    }
}
