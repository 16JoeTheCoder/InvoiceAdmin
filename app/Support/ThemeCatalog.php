<?php

namespace App\Support;

use App\Models\UiPreference;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\Schema;

/**
 * The five panel themes (each light + dark) drafted in the Phase 2 theme canvas, plus "custom",
 * which keeps the UI Studio brand colours on Kairos Steel neutrals. Tokens feed the --k-* CSS variables.
 */
final class ThemeCatalog
{
    public const DEFAULT = 'steel';

    private const T = [
        'steel' => [
            'name' => 'Kairos Steel', 'icon' => 'heroicon-o-cube', 'gray' => 'Slate', 'radius' => 8,
            'display' => 'IBM Plex Sans', 'body' => 'IBM Plex Sans', 'mono' => 'IBM Plex Mono',
            'fonts' => 'IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500',
            'blurb' => 'Graphite and steel blue. Calm and corporate.',
            'light' => ['bg' => '#F3F4F6', 'surface' => '#FFFFFF', 'shell' => '#161A20', 'shellText' => '#C9CED6', 'shellMuted' => '#8B939F', 'text' => '#15191F', 'muted' => '#59616D', 'border' => '#DDE1E6', 'primary' => '#1F4E86', 'onPrimary' => '#FFFFFF', 'soft' => '#E6EDF6', 'accent' => '#5B616B', 'success' => '#1E7A4C', 'warning' => '#9A5B00', 'danger' => '#C8102E'],
            'dark' => ['bg' => '#0E1116', 'surface' => '#161A21', 'shell' => '#0A0C10', 'shellText' => '#C9CED6', 'shellMuted' => '#7D8590', 'text' => '#E7EAEE', 'muted' => '#9AA2AE', 'border' => '#262C35', 'primary' => '#7AA8E0', 'onPrimary' => '#0B1626', 'soft' => '#1A2738', 'accent' => '#C8CCD2', 'success' => '#4CC38A', 'warning' => '#E2A33B', 'danger' => '#F0656F'],
        ],
        'ledger' => [
            'name' => 'Ledger', 'icon' => 'heroicon-o-book-open', 'gray' => 'Stone', 'radius' => 4,
            'display' => 'Source Serif 4', 'body' => 'Source Sans 3', 'mono' => 'Source Code Pro',
            'fonts' => 'Source+Serif+4:wght@500;600;700&family=Source+Sans+3:wght@400;500;600;700&family=Source+Code+Pro:wght@400;500',
            'blurb' => 'Paper ledger. Serif headings, bottle green, light sidebar.',
            'light' => ['bg' => '#F6F6F3', 'surface' => '#FFFFFF', 'shell' => '#FFFFFF', 'lightShell' => true, 'shellText' => '#2A2A27', 'shellMuted' => '#6B6B65', 'text' => '#1A1A18', 'muted' => '#5E5E58', 'border' => '#E2E1DA', 'primary' => '#1D5C45', 'onPrimary' => '#FFFFFF', 'soft' => '#E5EFEA', 'accent' => '#8A6A2E', 'success' => '#1D6B45', 'warning' => '#8F5A00', 'danger' => '#B3261E'],
            'dark' => ['bg' => '#121311', 'surface' => '#1A1B19', 'shell' => '#161715', 'shellText' => '#D8D7D0', 'shellMuted' => '#8F8E87', 'text' => '#ECEBE4', 'muted' => '#A3A29A', 'border' => '#2C2D2A', 'primary' => '#6CC3A0', 'onPrimary' => '#0D1F18', 'soft' => '#1C2E27', 'accent' => '#D2B074', 'success' => '#6CC3A0', 'warning' => '#E3B25A', 'danger' => '#F08A80'],
        ],
        'harbour' => [
            'name' => 'Harbour', 'icon' => 'heroicon-o-lifebuoy', 'gray' => 'Slate', 'radius' => 12,
            'display' => 'Manrope', 'body' => 'Manrope', 'mono' => 'JetBrains Mono',
            'fonts' => 'Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500',
            'blurb' => 'Port and freight. Deep teal with a signal orange.',
            'light' => ['bg' => '#EEF3F3', 'surface' => '#FFFFFF', 'shell' => '#0F3B3F', 'shellText' => '#CFE3E2', 'shellMuted' => '#86ABA9', 'text' => '#102527', 'muted' => '#4E6668', 'border' => '#D3E0E0', 'primary' => '#0F6E73', 'onPrimary' => '#FFFFFF', 'soft' => '#DDEFEF', 'accent' => '#C46F1E', 'success' => '#23784F', 'warning' => '#A55B00', 'danger' => '#C0392B'],
            'dark' => ['bg' => '#0A1617', 'surface' => '#102123', 'shell' => '#071112', 'shellText' => '#BFD8D6', 'shellMuted' => '#6F9492', 'text' => '#E2EFEE', 'muted' => '#93ADAC', 'border' => '#1E3537', 'primary' => '#4FC2C0', 'onPrimary' => '#052224', 'soft' => '#12302F', 'accent' => '#F0A25A', 'success' => '#5CCB92', 'warning' => '#F0B35A', 'danger' => '#F27D6F'],
        ],
        'asphalt' => [
            'name' => 'Asphalt', 'icon' => 'heroicon-o-truck', 'gray' => 'Stone', 'radius' => 4,
            'display' => 'Barlow Condensed', 'body' => 'Barlow', 'mono' => 'JetBrains Mono',
            'fonts' => 'Barlow+Condensed:wght@500;600;700&family=Barlow:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500',
            'blurb' => 'Warehouse floor. Road-marking amber, sharp corners.',
            'light' => ['bg' => '#E9E9E6', 'surface' => '#F8F8F6', 'shell' => '#1B1B1A', 'shellText' => '#D4D4CF', 'shellMuted' => '#8E8E88', 'text' => '#141413', 'muted' => '#55554F', 'border' => '#CFCFCA', 'primary' => '#7E5000', 'onPrimary' => '#FFFFFF', 'soft' => '#F3E7CF', 'accent' => '#E5A100', 'success' => '#237A45', 'warning' => '#A04E00', 'danger' => '#B42318'],
            'dark' => ['bg' => '#111110', 'surface' => '#1A1A18', 'shell' => '#0B0B0A', 'shellText' => '#D4D4CF', 'shellMuted' => '#86867F', 'text' => '#EDEDE8', 'muted' => '#A0A09A', 'border' => '#2A2A27', 'primary' => '#F2B21B', 'onPrimary' => '#1A1200', 'soft' => '#2B2412', 'accent' => '#F2B21B', 'success' => '#57C785', 'warning' => '#F08A3C', 'danger' => '#FF6B5E'],
        ],
        'mono' => [
            'name' => 'Mono', 'icon' => 'heroicon-o-square-2-stack', 'gray' => 'Neutral', 'radius' => 6,
            'display' => 'Geist', 'body' => 'Geist', 'mono' => 'Geist Mono',
            'fonts' => 'Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500',
            'blurb' => 'Black and white. Colour only where it means something.',
            'light' => ['bg' => '#FAFAFA', 'surface' => '#FFFFFF', 'shell' => '#FAFAFA', 'lightShell' => true, 'shellText' => '#262626', 'shellMuted' => '#6B6B6B', 'text' => '#0A0A0A', 'muted' => '#5C5C5C', 'border' => '#E5E5E5', 'primary' => '#0A0A0A', 'onPrimary' => '#FFFFFF', 'soft' => '#EFEFEF', 'accent' => '#737373', 'success' => '#15803D', 'warning' => '#A16207', 'danger' => '#B91C1C'],
            'dark' => ['bg' => '#0A0A0A', 'surface' => '#141414', 'shell' => '#0A0A0A', 'shellText' => '#E5E5E5', 'shellMuted' => '#8A8A8A', 'text' => '#F5F5F5', 'muted' => '#A3A3A3', 'border' => '#262626', 'primary' => '#F5F5F5', 'onPrimary' => '#0A0A0A', 'soft' => '#1F1F1F', 'accent' => '#A3A3A3', 'success' => '#4ADE80', 'warning' => '#FACC15', 'danger' => '#F87171'],
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $ui = self::ui();
        $custom = self::T['steel'];
        $custom['name'] = 'Custom brand';
        $custom['icon'] = 'heroicon-o-swatch';
        $custom['blurb'] = 'Your UI Studio brand colours on Steel neutrals.';
        $custom['light']['primary'] = $custom['dark']['primary'] = $ui?->brand_primary_hex ?: '#2F5BEA';
        $custom['light']['accent'] = $custom['dark']['accent'] = $ui?->brand_accent_hex ?: '#0E9F6E';

        return self::T + ['custom' => $custom];
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, string> id => name, for selects */
    public static function options(): array
    {
        return array_map(fn (array $t) => $t['name'], self::all());
    }

    /** The signed-in user's theme, else the company default, else Kairos Steel. */
    public static function current(): string
    {
        $id = auth()->user()?->theme ?: self::ui()?->theme;

        return in_array($id, self::ids(), true) ? $id : self::DEFAULT;
    }

    /** @return array<string, mixed> */
    public static function get(?string $id = null): array
    {
        return self::all()[$id ?? self::current()] ?? self::T[self::DEFAULT];
    }

    /** Filament colour palettes for the theme. @return array<string, mixed> */
    public static function filamentColors(?string $id = null): array
    {
        $t = self::get($id);
        $gray = constant(Color::class.'::'.$t['gray']);

        return [
            'primary' => Color::hex($t['light']['primary']),
            'success' => Color::hex($t['light']['success']),
            'warning' => Color::hex($t['light']['warning']),
            'danger' => Color::hex($t['light']['danger']),
            'info' => Color::Sky,
            'gray' => $gray,
        ];
    }

    public static function fontsUrl(?string $id = null): string
    {
        return 'https://fonts.googleapis.com/css2?family='.self::get($id)['fonts'].'&display=swap';
    }

    /** CSS variables for the theme, light on :root and dark on .dark. */
    public static function css(?string $id = null): string
    {
        $t = self::get($id);
        $font = fn (string $f, string $fallback) => "'{$f}', {$fallback}";
        $css = ':root{--k-radius:'.$t['radius'].'px;--radius-lg:'.$t['radius'].'px;--radius-xl:'.($t['radius'] + 4).'px;'
            .'--font-family:'.$font($t['body'], 'ui-sans-serif, system-ui, sans-serif').';'
            .'--k-font-display:'.$font($t['display'], 'ui-sans-serif, system-ui, sans-serif').';'
            .'--k-mono:'.$font($t['mono'], 'ui-monospace, SFMono-Regular, Menlo, monospace').';'
            .self::vars($t['light']).'}'
            .'.dark{'.self::vars($t['dark']).'}';

        return $css;
    }

    /** @param array<string, string|bool> $c */
    private static function vars(array $c): string
    {
        $light = ! empty($c['lightShell']);

        return implode(';', [
            '--kairos-brand:'.$c['primary'], '--kairos-accent:'.$c['accent'], '--k-on-primary:'.$c['onPrimary'],
            '--k-ground:'.$c['bg'], '--k-surface:'.$c['surface'], '--k-shell:'.$c['shell'],
            '--k-shell-text:'.$c['shellText'], '--k-shell-muted:'.$c['shellMuted'],
            '--k-shell-hover:'.($light ? 'rgb(0 0 0 / 0.05)' : 'rgb(255 255 255 / 0.06)'),
            '--k-shell-strong:'.($light ? $c['text'] : '#FFFFFF'),
            '--k-shell-line:'.($light ? $c['border'] : 'rgb(255 255 255 / 0.08)'),
            '--k-shell-active:'.($light ? $c['soft'] : 'color-mix(in srgb, '.$c['primary'].' 24%, transparent)'),
            '--k-shell-active-icon:'.($light ? $c['primary'] : 'color-mix(in srgb, '.$c['primary'].' 55%, #FFFFFF)'),
            '--k-hairline:'.$c['border'], '--k-text:'.$c['text'], '--k-muted:'.$c['muted'], '--k-soft:'.$c['soft'],
            '--k-success:'.$c['success'], '--k-warning:'.$c['warning'], '--k-danger:'.$c['danger'],
        ]).';';
    }

    private static function ui(): ?UiPreference
    {
        return once(function () {
            try {
                return Schema::hasTable('ui_preferences') ? UiPreference::current() : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
