<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** One-time first-admin sign-up. 404s unless the token is valid and no Super Admin exists. */
class AdminSetupController extends Controller
{
    public function show(Request $request, string $token)
    {
        $this->guard($request, $token);

        return response()->view('setup', ['token' => $token])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, string $token)
    {
        $this->guard($request, $token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        DB::transaction(function () use ($data) {
            $user = User::updateOrCreate(['email' => $data['email']], ['name' => $data['name'], 'password' => $data['password']]);
            $user->assignRole('Super Admin');
        });
        AdminSetup::burn();

        return redirect('/admin/login')->with('status', 'Admin created. Sign in.');
    }

    private function guard(Request $request, string $token): void
    {
        abort_unless(($request->secure() || ! app()->isProduction()) && AdminSetup::valid($token), 404);
    }
}
