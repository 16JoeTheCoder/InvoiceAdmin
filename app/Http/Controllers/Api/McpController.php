<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\ApiReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Minimal read-only MCP server (Streamable HTTP, JSON responses) at POST /api/v1/mcp.
 * Lets an AI assistant (Claude, ChatGPT, a local model) look up invoices, customers, products and a summary.
 * It cannot create, change or delete anything. Tools are filtered by the key's scopes.
 */
class McpController extends Controller
{
    private const PROTOCOL = '2025-06-18';

    private const TOOLS = [
        'business_summary' => ['scope' => 'reports:read', 'description' => 'Sales this month, receivables outstanding, open, overdue and draft invoice counts (IDR).', 'properties' => []],
        'search_invoices' => ['scope' => 'invoices:read', 'description' => 'List invoices, newest first. Filter by status (draft, sent, partial, paid, overdue, void, unpaid), customer name, invoice number or issue-date range.', 'properties' => [
            'status' => ['type' => 'string'], 'customer' => ['type' => 'string'], 'number' => ['type' => 'string'],
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'], 'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'], 'limit' => ['type' => 'integer'],
        ]],
        'get_invoice' => ['scope' => 'invoices:read', 'description' => 'One invoice with its lines, DPP, PPN and rounding, by id or full invoice number.', 'properties' => ['invoice' => ['type' => 'string']], 'required' => ['invoice']],
        'search_customers' => ['scope' => 'customers:read', 'description' => 'Find customers by name or code.', 'properties' => ['q' => ['type' => 'string'], 'limit' => ['type' => 'integer']]],
        'search_products' => ['scope' => 'products:read', 'description' => 'Find products by SKU, name, brand or tire size (e.g. 205/55R16), with prices and stock on hand.', 'properties' => ['q' => ['type' => 'string'], 'limit' => ['type' => 'integer']]],
    ];

    public function __construct(private readonly ApiReader $reader) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');
        $message = $request->json()->all();

        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->error(null, -32600, 'Invalid JSON-RPC request.');
        }
        $id = $message['id'] ?? null;
        if (! array_key_exists('id', $message)) {
            return response()->noContent(202); // notifications such as notifications/initialized
        }
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => $this->result($id, [
                'protocolVersion' => self::PROTOCOL,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'kairos-erp', 'version' => '2.0.0'],
                'instructions' => 'Read-only access to Kairos ERP. Money is IDR as decimal strings. Ask the user before quoting amounts to anyone outside the company.',
            ]),
            'ping' => $this->result($id, []),
            'tools/list' => $this->result($id, ['tools' => $this->tools($key)]),
            'tools/call' => $this->call($id, $key, $params),
            default => $this->error($id, -32601, 'Method not found.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function tools(ApiKey $key): array
    {
        $out = [];
        foreach (self::TOOLS as $name => $tool) {
            if (! $key->allows($tool['scope'])) {
                continue;
            }
            $schema = ['type' => 'object', 'properties' => (object) $tool['properties']];
            if (isset($tool['required'])) {
                $schema['required'] = $tool['required'];
            }
            $out[] = ['name' => $name, 'description' => $tool['description'], 'inputSchema' => $schema, 'annotations' => ['readOnlyHint' => true]];
        }

        return $out;
    }

    private function call(mixed $id, ApiKey $key, array $params): JsonResponse
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $tool = self::TOOLS[$name] ?? null;
        if ($tool === null) {
            return $this->error($id, -32602, "Unknown tool {$name}.");
        }
        if (! $key->allows($tool['scope'])) {
            return $this->result($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => "This key does not have the {$tool['scope']} scope."]]]);
        }
        $args = array_map(fn ($v) => is_scalar($v) ? (string) $v : null, array_intersect_key($args, $tool['properties']));

        $data = match ($name) {
            'business_summary' => $this->reader->summary(),
            'search_invoices' => $this->reader->invoices($args),
            'get_invoice' => $this->reader->invoice((string) ($args['invoice'] ?? '')) ?? ['error' => 'Invoice not found.'],
            'search_customers' => $this->reader->customers($args),
            'search_products' => $this->reader->products($args),
        };

        return $this->result($id, [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'structuredContent' => array_is_list($data) ? ['items' => $data] : $data,
        ]);
    }

    private function result(mixed $id, array $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result]);
    }

    private function error(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }
}
