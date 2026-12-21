<?php

namespace App\Http\Controllers;

use App\Services\StockSync\StockSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockSyncWebhookController extends Controller
{
    public function handle(Request $request, StockSyncService $service): JsonResponse
    {
        if (! config('stock_sync.enabled', false)) {
            return response()->json(['success' => false, 'message' => 'Stock sync is disabled.'], 503);
        }

        $expectedKey = trim((string) config('stock_sync.api_key', ''));

        if ($expectedKey === '') {
            return response()->json(['success' => false, 'message' => 'Stock sync is not configured.'], 503);
        }

        $providedKey = trim((string) $request->header('X-Stock-Sync-Key', ''));

        if ($providedKey === '') {
            $authorization = (string) $request->header('Authorization', '');

            if (stripos($authorization, 'Bearer ') === 0) {
                $providedKey = trim(substr($authorization, 7));
            }
        }

        if ($providedKey === '' || ! hash_equals($expectedKey, $providedKey)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        if (isset($payload['items']) && is_array($payload['items'])) {
            $items = $payload['items'];
        } elseif (isset($payload['data']) && is_array($payload['data']) && array_is_list($payload['data'])) {
            $items = $payload['data'];
        } elseif (isset($payload['sku'])) {
            $items = [$payload];
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Invalid payload. Send {"sku":"...","stock":10} or {"items":[...]}.',
            ], 422);
        }

        $summary = [
            'updated'   => 0,
            'unchanged' => 0,
            'unknown'   => 0,
            'duplicates' => 0,
            'failed'    => 0,
        ];

        foreach ($items as $item) {
            if (! is_array($item)) {
                $summary['failed']++;
                continue;
            }

            $sku = trim((string) ($item['sku'] ?? ''));

            if ($sku === '' || ! array_key_exists('stock', $item) || ! is_numeric($item['stock'])) {
                $summary['failed']++;
                continue;
            }

            $result = $service->applyWebhookItem(
                $sku,
                (int) $item['stock'],
                isset($item['updated_at']) ? (string) $item['updated_at'] : null
            );

            $status = $result['status'] ?? 'failed';

            if ($status === 'updated') {
                $summary['updated']++;
            } elseif ($status === 'unchanged') {
                $summary['unchanged']++;
            } elseif ($status === 'unknown') {
                $summary['unknown']++;
            } elseif ($status === 'duplicate') {
                $summary['duplicates']++;
            } else {
                $summary['failed']++;
            }
        }

        return response()->json([
            'success' => true,
            'summary' => $summary,
        ]);
    }
}
