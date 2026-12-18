<?php

namespace App\Http\Controllers;

use App\Support\ThemeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Saves the signed-in user's own theme and interface language, then returns to the page they were on. */
class PreferenceController extends Controller
{
    public const LOCALES = ['en', 'id'];

    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['nullable', Rule::in(ThemeCatalog::ids())],
            'locale' => ['nullable', Rule::in(self::LOCALES)],
        ]);
        $user = $request->user();
        $user->forceFill(array_filter($data))->save();

        $back = url()->previous();

        return redirect()->to($back === url('/') || str_starts_with($back, url('/').'/') ? $back : url('/'));
    }
}
