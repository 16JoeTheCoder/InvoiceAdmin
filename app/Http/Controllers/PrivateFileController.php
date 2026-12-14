<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\VendorBill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Receipts and bill scans live on the private disk and are only served after the record's view policy passes. */
class PrivateFileController extends Controller
{
    public const TYPES = ['expense' => Expense::class, 'vendor-bill' => VendorBill::class];

    /** Types the browser may show inline; anything else downloads. */
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __invoke(string $type, int $id): StreamedResponse
    {
        $class = self::TYPES[$type] ?? abort(404);
        $record = $class::query()->findOrFail($id);
        Gate::authorize('view', $record);

        $path = (string) $record->receipt_path;
        $disk = Storage::disk('local');
        abort_if($path === '' || str_contains($path, '..') || ! $disk->exists($path), 404);

        $mime = (string) $disk->mimeType($path);
        $disposition = in_array($mime, self::INLINE, true) ? 'inline' : 'attachment';

        return $disk->response($path, basename($path), [
            'Content-Type' => in_array($mime, self::INLINE, true) ? $mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }

    public static function url(Model $record): ?string
    {
        $type = array_search($record::class, self::TYPES, true);

        return $type && $record->receipt_path
            ? route('filament.admin.file', ['type' => $type, 'id' => $record->getKey()])
            : null;
    }
}
