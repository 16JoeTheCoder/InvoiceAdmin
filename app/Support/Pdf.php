<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\UiPreference;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Frozen PDF entry point. Every view extends `pdf.layout` and receives $company and $ui automatically.
 * Pure DomPDF (no Chromium) so it runs on Hostinger shared hosting.
 */
final class Pdf
{
    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data = [], string $orientation = 'portrait'): string
    {
        return DomPdf::loadView($view, self::withContext($data))
            ->setPaper('a4', $orientation)
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'chroot' => base_path()])
            ->output();
    }

    /** @param array<string, mixed> $data */
    public static function download(string $view, array $data, string $filename, string $orientation = 'portrait'): StreamedResponse
    {
        $bytes = self::render($view, $data, $orientation);

        return response()->streamDownload(fn () => print ($bytes), $filename, ['Content-Type' => 'application/pdf']);
    }

    /** Safe filename from a document number like INV/2026/12/0001. */
    public static function filename(string $number, string $prefix = ''): string
    {
        return trim($prefix.'-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $number), '-').'.pdf';
    }

    /** Absolute local path for an uploaded public-disk asset, or null. */
    public static function assetPath(?string $relative): ?string
    {
        if (! $relative) {
            return null;
        }
        $path = storage_path('app/public/'.ltrim($relative, '/'));

        return is_file($path) ? $path : null;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function withContext(array $data): array
    {
        return $data + [
            'company' => CompanySetting::current(),
            'ui' => UiPreference::current(),
        ];
    }
}
