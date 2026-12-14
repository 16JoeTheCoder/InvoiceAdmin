<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CompanySetting extends Model
{
    protected $table = 'company_settings';

    protected $guarded = ['id'];

    /** Built-in marks shipped in public/branding/starters (our own SVGs, not user uploads). */
    public const BRAND_MARKS = ['gauge' => 'Gauge', 'tread' => 'Tread', 'hub' => 'Wheel hub', 'ledger' => 'Ledger'];

    protected function casts(): array
    {
        return ['invoice_numbering_confirmed' => 'boolean', 'invoice_next_number' => 'integer', 'access_synced_at' => 'datetime'];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['name' => 'PT Kairos Sukses Sejahtera']);
    }

    /** Logo for the dashboard: upload, else chosen starter mark, else the Gauge mark. */
    public function logoUrl(): string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : $this->markUrl();
    }

    public function faviconUrl(): string
    {
        return $this->favicon_path ? Storage::disk('public')->url($this->favicon_path) : $this->markUrl();
    }

    /** Local file for printed documents: an upload or a starter mark the user picked; nothing by default. */
    public function pdfLogoPath(): ?string
    {
        $upload = $this->logo_path ? storage_path('app/public/'.ltrim($this->logo_path, '/')) : null;
        if ($upload && is_file($upload)) {
            return $upload;
        }

        return isset(self::BRAND_MARKS[$this->brand_mark]) ? public_path("branding/starters/{$this->brand_mark}.svg") : null;
    }

    private function markUrl(): string
    {
        $mark = isset(self::BRAND_MARKS[$this->brand_mark]) ? $this->brand_mark : 'gauge';

        return asset("branding/starters/{$mark}.svg");
    }
}
