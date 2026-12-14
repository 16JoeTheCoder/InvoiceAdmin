<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ThemeCatalog;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P2InterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_screen_renders_in_both_languages_and_every_theme(): void
    {
        $user = $this->admin();
        app(\App\Contracts\ModuleRegistryInterface::class)->applyPreset('full');
        $this->withSession(['onboarding.prompted' => true]);
        $urls = $this->urls();
        $this->assertGreaterThan(30, count($urls));

        foreach (['en', 'id'] as $i => $locale) {
            $user->forceFill(['locale' => $locale, 'theme' => ThemeCatalog::ids()[$i]])->save();
            foreach ($urls as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_indonesian_interface_translates_labels_but_not_documents(): void
    {
        $user = $this->admin();
        $user->forceFill(['locale' => 'id'])->save();

        $this->get('/admin/invoices')->assertOk()->assertSee('Faktur')->assertSee('lang="id"', false);
        $this->get('/admin/invoices/create')->assertOk()->assertSee('Harga akhir (yang dibayar)');
    }

    public function test_preferences_switch_theme_and_language_for_one_user(): void
    {
        $user = $this->admin();
        $this->from('/admin/invoices')->post(route('kairos.prefs'), ['theme' => 'harbour'])->assertRedirect('/admin/invoices');
        $this->post(route('kairos.prefs'), ['locale' => 'id'])->assertRedirect();
        $this->post(route('kairos.prefs'), ['theme' => 'nope'])->assertSessionHasErrors('theme');

        $user->refresh();
        $this->assertSame(['harbour', 'id'], [$user->theme, $user->locale]);
        $this->withSession(['onboarding.prompted' => true])->get('/admin')->assertOk()->assertSee('data-kairos-theme="harbour"', false)->assertSee('Manrope');
    }

    public function test_every_theme_has_full_light_and_dark_tokens(): void
    {
        $keys = ['bg', 'surface', 'shell', 'shellText', 'shellMuted', 'text', 'muted', 'border', 'primary', 'onPrimary', 'soft', 'accent', 'success', 'warning', 'danger'];
        $this->assertCount(6, ThemeCatalog::all());
        foreach (ThemeCatalog::all() as $id => $theme) {
            foreach (['light', 'dark'] as $mode) {
                $this->assertSame([], array_diff($keys, array_keys($theme[$mode])), "$id $mode");
            }
            $this->assertStringContainsString('--k-ground', ThemeCatalog::css($id));
            $this->assertArrayHasKey('primary', ThemeCatalog::filamentColors($id));
        }
    }

    private function admin(): User
    {
        $user = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);

        return $user;
    }

    /** @return list<string> */
    private function urls(): array
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $urls = ['/admin'];
        foreach ($panel->getResources() as $resource) {
            foreach ($resource::getPages() as $name => $page) {
                $class = $page->getPage();
                if (is_subclass_of($class, ListRecords::class) || is_subclass_of($class, CreateRecord::class)) {
                    $urls[] = $resource::getUrl($name);
                }
            }
        }
        foreach ($panel->getPages() as $page) {
            $urls[] = $page::getUrl();
        }

        return array_values(array_unique($urls));
    }
}
