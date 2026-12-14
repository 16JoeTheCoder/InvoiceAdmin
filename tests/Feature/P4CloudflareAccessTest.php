<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Http\Middleware\RequireMfaUnlessAccessSso;
use App\Http\Middleware\SignInWithCloudflareAccess;
use App\Models\CompanySetting;
use App\Models\User;
use App\Support\CloudflareAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P4CloudflareAccessTest extends TestCase
{
    use RefreshDatabase;

    private const TEAM = 'team.cloudflareaccess.com';

    private const AUD = 'aud-tag-123';

    private static $key;

    private bool $cfOk = true;

    protected function setUp(): void
    {
        parent::setUp();
        self::$key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        config(['services.cloudflare_access' => [
            'team_domain' => self::TEAM, 'aud' => self::AUD, 'account_id' => 'acc', 'group_id' => 'grp',
            'group_name' => 'erp-users', 'api_token' => 'tok',
        ]]);
        $csr = openssl_csr_new(['commonName' => 'test'], self::$key);
        openssl_x509_export(openssl_csr_sign($csr, null, self::$key, 1), $cert);
        Http::fake([
            self::TEAM.'/cdn-cgi/access/certs' => Http::response(['public_certs' => [['kid' => 'k1', 'cert' => $cert]]]),
            'api.cloudflare.com/*' => fn () => $this->cfOk
                ? Http::response(['success' => true, 'result' => []])
                : Http::response(['success' => false, 'errors' => [['message' => 'Authentication error']]], 403),
        ]);
    }

    private function jwt(array $claims = [], string $kid = 'k1', $key = null): string
    {
        $b = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
        $head = $b(['alg' => 'RS256', 'kid' => $kid, 'typ' => 'JWT']);
        $body = $b(array_merge([
            'aud' => [self::AUD], 'email' => 'Boss@Example.test', 'exp' => time() + 600, 'iat' => time(),
            'nbf' => time(), 'iss' => 'https://'.self::TEAM, 'type' => 'app', 'sub' => 'x',
        ], $claims));
        openssl_sign("$head.$body", $sig, $key ?? self::$key, OPENSSL_ALGO_SHA256);

        return "$head.$body.".rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
    }

    private function user(string $email = 'boss@example.test', bool $admin = true, bool $active = true): User
    {
        $u = User::query()->create(['name' => 'Boss', 'email' => $email, 'password' => 'secret-password', 'active' => $active]);
        if ($admin) {
            $u->assignRole(Role::findOrCreate('Super Admin', 'web'));
        }

        return $u;
    }

    public function test_token_checks(): void
    {
        $this->assertSame('boss@example.test', CloudflareAccess::verify($this->jwt()));
        $this->assertNull(CloudflareAccess::verify($this->jwt(['aud' => ['other']])));
        $this->assertNull(CloudflareAccess::verify($this->jwt(['exp' => time() - 3600])));
        $this->assertNull(CloudflareAccess::verify($this->jwt(['iss' => 'https://evil.cloudflareaccess.com'])));
        $this->assertNull(CloudflareAccess::verify($this->jwt(['nbf' => time() + 3600])));
        $this->assertNull(CloudflareAccess::verify($this->jwt([], 'unknown-kid')));
        $this->assertNull(CloudflareAccess::verify($this->jwt([], 'k1', openssl_pkey_new(['private_key_bits' => 2048]))));
        $this->assertNull(CloudflareAccess::verify('a.b.c'));
        $forged = explode('.', $this->jwt());
        $forged[1] = rtrim(strtr(base64_encode(json_encode(['aud' => [self::AUD], 'email' => 'x@y.z', 'exp' => time() + 99, 'iss' => 'https://'.self::TEAM])), '+/', '-_'), '=');
        $this->assertNull(CloudflareAccess::verify(implode('.', $forged)));
    }

    public function test_valid_token_signs_matching_user_straight_in(): void
    {
        $user = $this->user();

        $this->withHeader(CloudflareAccess::HEADER, $this->jwt())->get('/admin/login')->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('boss@example.test', session(SignInWithCloudflareAccess::SESSION));
    }

    public function test_no_or_bad_token_keeps_password_login(): void
    {
        $this->user();
        $this->get('/admin/login')->assertOk();
        $this->withHeader(CloudflareAccess::HEADER, $this->jwt(['aud' => ['nope']]))->get('/admin/login')->assertOk();
        $this->assertGuest();
    }

    public function test_unknown_or_inactive_email_is_refused_never_created(): void
    {
        $this->withHeader(CloudflareAccess::HEADER, $this->jwt(['email' => 'stranger@example.test']))
            ->get('/admin/login')->assertForbidden()->assertSee('stranger@example.test');
        $this->assertSame(0, User::query()->where('email', 'stranger@example.test')->count());

        $this->user('former@example.test', false, false);
        $this->withHeader(CloudflareAccess::HEADER, $this->jwt(['email' => 'former@example.test']))->get('/admin/login')->assertForbidden();
        $this->assertGuest();
    }

    public function test_google_session_skips_required_2fa_setup_but_password_session_does_not(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $mw = new RequireMfaUnlessAccessSso;
        $request = Request::create('/admin');
        $request->setLaravelSession($session = app('session.store'));

        $session->put(SignInWithCloudflareAccess::SESSION, 'boss@example.test');
        $this->assertSame('next', $mw->handle($request, fn () => 'next'));

        $session->forget(SignInWithCloudflareAccess::SESSION);
        try {
            $this->assertNotSame('next', $mw->handle($request, fn () => 'next'));
        } catch (\Symfony\Component\Routing\Exception\RouteNotFoundException) {
            $this->addToAssertionCount(1); // tests run with 2FA off, so the set-up route isn't registered: it still tried to redirect
        }
    }

    public function test_logout_behind_access_ends_the_access_session(): void
    {
        $this->user();
        $this->withHeader(CloudflareAccess::HEADER, $this->jwt())->get('/admin/login');
        $this->withHeader(CloudflareAccess::HEADER, $this->jwt())->post('/admin/logout')->assertRedirect('/cdn-cgi/access/logout');
    }

    public function test_user_changes_sync_active_emails_to_the_access_group(): void
    {
        $this->user();
        $other = $this->user('Staff@Example.test', false);
        $other->update(['active' => false]);

        Http::assertSent(function (HttpRequest $r) {
            return $r->method() === 'PUT' && str_ends_with($r->url(), '/accounts/acc/access/groups/grp')
                && $r['include'] === [['email' => ['email' => 'boss@example.test']]] && $r->hasHeader('Authorization', 'Bearer tok');
        });
        $this->assertNull(CompanySetting::current()->access_sync_error);
        $this->assertNotNull(CompanySetting::current()->access_synced_at);
    }

    public function test_sync_failure_is_recorded_and_empty_list_never_sent(): void
    {
        $this->cfOk = false;
        $this->assertFalse(CloudflareAccess::syncGroup()); // no users: nothing sent
        Http::assertNothingSent();
        $this->user();
        $this->assertFalse(CloudflareAccess::syncGroup());
        $this->assertStringContainsString('Authentication error', CompanySetting::current()->access_sync_error);
    }

    public function test_admin_adds_user_from_users_page(): void
    {
        $this->actingAs($this->user());
        Livewire::test(ListUsers::class)
            ->callAction('create', ['name' => 'Rina', 'email' => 'Rina@Kairos.test', 'role' => 'Finance', 'active' => true])
            ->assertHasNoActionErrors();

        $rina = User::query()->where('email', 'rina@kairos.test')->firstOrFail();
        $this->assertTrue($rina->hasRole('Finance'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && count($r['include']) === 2);
    }

    public function test_only_super_admin_manages_users(): void
    {
        $staff = $this->user('staff@example.test', false);
        $staff->assignRole(Role::findOrCreate('Sales', 'web'));
        $this->actingAs($staff)->get('/admin/users')->assertForbidden();
    }

    public function test_create_admin_command_google_only(): void
    {
        Role::findOrCreate('Super Admin', 'web');
        $this->artisan('kairos:create-admin', ['email' => 'Second@Example.test', '--name' => 'Josef', '--google' => true])->assertSuccessful();
        $this->assertTrue(User::query()->where('email', 'second@example.test')->firstOrFail()->hasRole('Super Admin'));
    }
}
