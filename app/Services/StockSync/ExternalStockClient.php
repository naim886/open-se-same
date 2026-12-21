<?php

namespace App\Services\StockSync;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * HTTP client for the external Stock Management application.
 *
 * Contract (see docs/STOCK_SYNC_API.md):
 *   GET  {base}/api/stock              -> list of stock rows
 *   GET  {base}/api/stock/{sku}        -> single stock row
 *   PUT  {base}/api/stock/{sku}        -> set absolute stock for one SKU
 */
class ExternalStockClient
{
    public function baseUrl(): string
    {
        return rtrim(trim((string) config('stock_sync.base_url', '')), '/');
    }

    public function apiKey(): string
    {
        return trim((string) config('stock_sync.api_key', ''));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '';
    }

    public function timeout(): int
    {
        return max(1, min(120, (int) config('stock_sync.timeout', 15)));
    }

    /**
     * Fetch the complete stock list, following simple pagination when present.
     *
     * @return array<int, array{sku:string, stock:int, updated_at:?string}>
     */
    public function fetchAll(): array
    {
        $items = [];
        $next  = $this->url('/api/stock');
        $seen  = [];
        $guard = 0;

        while ($next !== null && $guard < 200) {
            $guard++;

            if (isset($seen[$next])) {
                break;
            }
            $seen[$next] = true;

            $json = $this->decode($this->send('get', $next));

            [$rows, $next] = $this->extractList($json, $next);

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $items[] = $this->normalizeRow($row);
            }
        }

        return $items;
    }

    /**
     * Fetch one SKU from the stock app. Returns null when the app responds 404.
     *
     * @return array{sku:string, stock:int, updated_at:?string}|null
     */
    public function fetchOne(string $sku): ?array
    {
        $response = $this->send('get', $this->url('/api/stock/' . rawurlencode($sku)), [], true);

        if ($response->status() === 404) {
            return null;
        }

        $json = $this->decode($response);

        $row = (is_array($json) && array_key_exists('data', $json) && ! array_is_list($json))
            ? $json['data']
            : $json;

        if (! is_array($row) || array_is_list($row)) {
            throw new StockSyncException('Unexpected response from stock app for SKU ' . $sku . '.');
        }

        return $this->normalizeRow($row);
    }

    /**
     * Push an absolute stock quantity to the stock app for one SKU.
     *
     * @return array{sku:string, stock:int, updated_at:?string}
     */
    public function push(string $sku, int $stock): array
    {
        $response = $this->send('put', $this->url('/api/stock/' . rawurlencode($sku)), [
            'stock'  => max(0, $stock),
            'source' => 'opensesame_shop',
        ]);

        $json = $this->decode($response);

        $row = null;

        if (is_array($json)) {
            if (isset($json['data']) && is_array($json['data']) && ! array_is_list($json['data'])) {
                $row = $json['data'];
            } elseif (isset($json['sku'])) {
                $row = $json;
            }
        }

        if (is_array($row) && isset($row['sku'])) {
            return $this->normalizeRow($row);
        }

        return [
            'sku'        => $sku,
            'stock'      => max(0, $stock),
            'updated_at' => null,
        ];
    }

    private function url(string $path): string
    {
        return $this->baseUrl() . '/' . ltrim($path, '/');
    }

    private function request()
    {
        return Http::withToken($this->apiKey())
            ->withHeaders([
                'Accept'   => 'application/json',
                'X-Source' => 'opensesame-shop',
            ])
            ->timeout($this->timeout());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $method, string $url, array $data = [], bool $allowNotFound = false): Response
    {
        try {
            $response = $this->request()->{$method}($url, $data);
        } catch (ConnectionException $e) {
            throw new StockSyncException(
                'Could not connect to the stock app: ' . Str::limit($e->getMessage(), 240),
                0,
                $e
            );
        } catch (Throwable $e) {
            throw new StockSyncException(
                'Stock app request failed: ' . Str::limit($e->getMessage(), 240),
                0,
                $e
            );
        }

        if ($allowNotFound && $response->status() === 404) {
            return $response;
        }

        $this->ensureSuccessful($response);

        return $response;
    }

    private function ensureSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('message')
            ?? $response->json('error')
            ?? trim(strip_tags($response->body()));

        throw new StockSyncException(
            'Stock app returned HTTP ' . $response->status() . ': ' . Str::limit((string) $message, 300)
        );
    }

    private function decode(Response $response): mixed
    {
        try {
            return $response->json();
        } catch (Throwable $e) {
            throw new StockSyncException('Stock app returned invalid JSON.', 0, $e);
        }
    }

    /**
     * @return array{0: array<int, mixed>, 1: ?string}
     */
    private function extractList(mixed $json, string $currentUrl): array
    {
        if (! is_array($json)) {
            throw new StockSyncException('Stock app returned an invalid stock list response.');
        }

        if (array_is_list($json)) {
            return [$json, null];
        }

        $rows = $json['data'] ?? null;
        $next = null;

        if (is_array($rows) && array_key_exists('items', $rows) && is_array($rows['items'])) {
            $rows = $rows['items'];
        }

        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new StockSyncException('Stock app response is missing the data list.');
        }

        // Pagination: support Laravel-style links.next / meta.next_page_url or meta.current_page/last_page.
        $candidate = $json['links']['next'] ?? $json['meta']['next_page_url'] ?? null;

        if (is_string($candidate) && $candidate !== '') {
            $next = $candidate;
        } elseif (isset($json['meta']['current_page'], $json['meta']['last_page'])
            && (int) $json['meta']['current_page'] < (int) $json['meta']['last_page']) {
            $nextPage = (int) $json['meta']['current_page'] + 1;
            $next     = preg_replace('/([?&])page=\d+/', '$1page=' . $nextPage, $currentUrl) ?? $currentUrl;
            if ($next === $currentUrl) {
                $next .= (str_contains($currentUrl, '?') ? '&' : '?') . 'page=' . $nextPage;
            }
        }

        return [$rows, $next];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{sku:string, stock:int, updated_at:?string}
     */
    private function normalizeRow(array $row): array
    {
        $sku = trim((string) ($row['sku'] ?? ''));

        if ($sku === '') {
            throw new StockSyncException('Stock app returned a row without a SKU.');
        }

        if (! array_key_exists('stock', $row) || ! is_numeric($row['stock'])) {
            throw new StockSyncException("Stock app returned an invalid stock value for SKU {$sku}.");
        }

        return [
            'sku'        => $sku,
            'stock'      => max(0, (int) $row['stock']),
            'updated_at' => isset($row['updated_at']) ? (string) $row['updated_at'] : null,
        ];
    }
}
