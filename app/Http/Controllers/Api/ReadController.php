<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ApiReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only REST API, /api/v1. Every route needs an API key with the matching scope. */
class ReadController extends Controller
{
    public function __construct(private readonly ApiReader $reader) {}

    public function invoices(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => 'nullable|in:draft,sent,partial,paid,overdue,void,unpaid',
            'customer' => 'nullable|string|max:100',
            'number' => 'nullable|string|max:60',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        return response()->json(['data' => $this->reader->invoices($filters)]);
    }

    public function invoice(string $invoice): JsonResponse
    {
        $data = $this->reader->invoice($invoice);

        return $data ? response()->json(['data' => $data]) : response()->json(['error' => 'Invoice not found.'], 404);
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reader->customers($request->validate(['q' => 'nullable|string|max:100', 'limit' => 'nullable|integer|min:1|max:100']))]);
    }

    public function products(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reader->products($request->validate(['q' => 'nullable|string|max:100', 'limit' => 'nullable|integer|min:1|max:100']))]);
    }

    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->reader->summary()]);
    }
}
