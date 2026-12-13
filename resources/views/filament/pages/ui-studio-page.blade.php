@php
    $hex = fn ($v, $fallback) => is_string($v) && preg_match('/^#[0-9A-Fa-f]{6}$/', $v) ? $v : $fallback;
    $primary = $hex($data['brand_primary_hex'] ?? null, '#2F5BEA');
    $accent = $hex($data['brand_accent_hex'] ?? null, '#0E9F6E');
@endphp

<x-filament-panels::page>
    <div class="kairos-studio">
        <form wire:submit="save" class="kairos-studio-form">
            {{ $this->form }}

            <div class="kairos-form-actions">
                <x-filament::button type="submit">Save preferences</x-filament::button>
            </div>
        </form>

        <aside class="kairos-studio-preview" aria-label="Live preview" style="--preview-brand: {{ $primary }}; --preview-accent: {{ $accent }};">
            <h2 class="kairos-preview-title">Preview</h2>

            <div class="kairos-preview-swatches">
                <div><span class="kairos-swatch" style="background: var(--preview-brand)"></span> Primary <code class="kairos-code">{{ strtoupper($primary) }}</code></div>
                <div><span class="kairos-swatch" style="background: var(--preview-accent)"></span> Accent <code class="kairos-code">{{ strtoupper($accent) }}</code></div>
            </div>

            <div class="kairos-preview-sample">
                <span class="kairos-preview-button">Finalize invoice</span>
                <span class="kairos-preview-paid">Paid</span>
            </div>

            <table class="kairos-preview-numbers">
                <tbody>
                    @foreach (array_keys(\App\Support\DocumentNumber::TYPES) as $type)
                        <tr>
                            <th scope="row">{{ \Illuminate\Support\Str::headline($type) }}</th>
                            <td class="kairos-code">{{ $this->sampleNumber($type) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </aside>
    </div>
</x-filament-panels::page>
