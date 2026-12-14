<?php

use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\ReadController;
use Illuminate\Support\Facades\Route;

// Read-only API. Needs a key from Studio & Settings → API keys (module "API & AI access").
Route::prefix('v1')->middleware('throttle:60,1')->group(function (): void {
    Route::get('summary', [ReadController::class, 'summary'])->middleware('api.key:reports:read');
    Route::get('invoices', [ReadController::class, 'invoices'])->middleware('api.key:invoices:read');
    Route::get('invoices/{invoice}', [ReadController::class, 'invoice'])->middleware('api.key:invoices:read')->where('invoice', '.*');
    Route::get('customers', [ReadController::class, 'customers'])->middleware('api.key:customers:read');
    Route::get('products', [ReadController::class, 'products'])->middleware('api.key:products:read');
    Route::post('mcp', McpController::class)->middleware('api.key');
});
