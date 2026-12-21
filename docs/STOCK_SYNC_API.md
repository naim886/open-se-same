# Stock Sync Integration Guide (for the Stock Management App Developer)

This document describes the complete contract between **OpenSesame BD (Laravel shop)** and the **external Stock Management application**.

The shop and the stock app keep stock quantities in sync **keyed by SKU**. Every stock record is matched by its exact `sku` string.

---

## 1. High-level behaviour

| Direction | Trigger | Transport |
|---|---|---|
| **Shop → Stock App** | Local stock change in shop (admin product edit, variation edit, order placed, order cancelled/returned/reactivated, CSV import, etc.) | Queued HTTP `PUT {base}/api/stock/{sku}` |
| **Stock App → Shop (real-time)** | Stock change in stock app | HTTP webhook `POST {shop}/api/stock-sync/webhook` |
| **Stock App → Shop (scheduled)** | Every 5 minutes | Shop pulls `GET {base}/api/stock` via `stock-sync:pull` |
| **Manual (all)** | Admin clicks **Sync All Stock** in shop admin | Shop pulls `GET {base}/api/stock` and updates all matching SKUs |
| **Manual (single)** | Admin clicks **Sync Stock** on a product | Shop pulls `GET {base}/api/stock/{sku}` for the product and its variation SKUs |

### Core rules

1. **SKU is the unique key.** The shop's `products.sku` (simple products) and `product_variations.sku` (variant products) must be globally unique. SKUs are compared after `trim()`.
2. **Stock is always an absolute integer quantity**, never a delta. Sending `stock: 12` means “set stock to 12”.
3. **Stock must be a non-negative integer.** Negative values sent by the stock app are clamped to `0` on the shop side.
4. **Idempotency:** setting the same stock twice must be harmless.
5. **Timestamps** (`updated_at`) should be ISO-8601 UTC, e.g. `2026-12-21T10:35:00Z`.
6. **Two-way loop prevention:** when the shop applies a stock value received from the stock app, it does **not** call the update API back. Similarly, the stock app should avoid echoing a webhook back to the shop when it is applying a shop-originated update (or ensure the echo is harmless/idempotent).

---

## 2. Shop-side configuration (environment variables)

The shop stores the integration credentials in its **`.env`** file (never in the database):

```dotenv
STOCK_SYNC_ENABLED=true
STOCK_SYNC_BASE_URL=https://stock.example.com
STOCK_SYNC_API_KEY=a-long-random-shared-secret
STOCK_SYNC_TIMEOUT=15
STOCK_SYNC_AUTO_PUSH=true
STOCK_SYNC_AUTO_PULL=true
```

- **STOCK_SYNC_ENABLED** – master switch for pushes, pulls, buttons and webhook
- **STOCK_SYNC_BASE_URL** – base URL of the stock app API (no trailing slash)
- **STOCK_SYNC_API_KEY** – shared secret used in both directions
- **STOCK_SYNC_TIMEOUT** – HTTP timeout in seconds (1–120, default 15)
- **STOCK_SYNC_AUTO_PUSH** – push local shop stock changes to the stock app
- **STOCK_SYNC_AUTO_PULL** – run scheduled `stock-sync:pull` every 5 minutes

After editing `.env`, run `php artisan config:clear` (or rebuild the config cache in production).

The same **API Key** is used both ways:

- Outbound shop → stock app: sent as `Authorization: Bearer <API_KEY>`
- Inbound stock app → shop webhook: stock app sends `X-Stock-Sync-Key: <API_KEY>` (Bearer token is also accepted)

Shop webhook URL:

```
https://<shop-domain>/api/stock-sync/webhook
```

Production domain: `https://opensesame.com.bd/api/stock-sync/webhook` (use the actual shop domain in staging/dev).

---

## 3. Endpoints the Stock App must expose

Base URL is configured in shop admin. All endpoints are JSON over HTTPS.

### 3.1 Common request headers (sent by the shop)

```http
Authorization: Bearer <API_KEY>
Accept: application/json
X-Source: opensesame-shop
```

All responses should be JSON with `Content-Type: application/json`.

Error responses should use:

```json
{ "message": "Human readable reason" }
```

Use appropriate status codes (`400/422` validation, `401/403` auth, `404` SKU not found, `429` rate limited, `5xx` server error).

---

### 3.2 Get all stock (used by “Sync All Stock” and scheduled pull)

```http
GET {base}/api/stock
```

Optional pagination is supported by the shop (it follows `links.next`, `meta.next_page_url`, or `meta.current_page` + `meta.last_page`).

**Recommended response:**

```json
{
  "data": [
    { "sku": "BLN75", "stock": 42, "updated_at": "2026-12-21T10:00:00Z" },
    { "sku": "ZL62-W", "stock": 15, "updated_at": "2026-12-21T10:10:00Z" }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "total": 2
  }
}
```

A plain JSON array is also accepted:

```json
[
  { "sku": "BLN75", "stock": 42, "updated_at": "2026-12-21T10:00:00Z" }
]
```

A nested `{ "data": { "items": [...] } }` shape is also accepted.

**Pagination example (optional):**

```json
{
  "data": [ /* rows */ ],
  "links": { "next": "https://stock.example.com/api/stock?page=2" },
  "meta": { "current_page": 1, "last_page": 2 }
}
```

**Rules:**
- Include all active/tracked SKUs.
- `stock` must be numeric and `sku` non-empty. Rows with missing/invalid values cause sync failure (or are rejected).
- `updated_at` is optional but recommended.

---

### 3.3 Get single SKU

```http
GET {base}/api/stock/{sku}
```

`{sku}` is URL-encoded by the shop (`rawurlencode`).

**200 response:**

```json
{
  "data": {
    "sku": "BLN75",
    "stock": 42,
    "updated_at": "2026-12-21T10:00:00Z"
  }
}
```

A flat object `{ "sku": "...", "stock": 42, "updated_at": "..." }` is also accepted.

**404 response (must be used when SKU is unknown):**

```json
{ "message": "SKU not found" }
```

The shop treats `404` as “SKU not found in stock app” (logs `unknown_sku`, does not change local stock).

---

### 3.4 Update single SKU stock (called by the shop on local changes)

```http
PUT {base}/api/stock/{sku}
Content-Type: application/json
Authorization: Bearer <API_KEY>
```

**Request body sent by the shop:**

```json
{
  "stock": 41,
  "source": "opensesame_shop"
}
```

**Expected response (200):**

```json
{
  "data": {
    "sku": "BLN75",
    "stock": 41,
    "updated_at": "2026-12-21T10:35:00Z"
  }
}
```

A flat object with `sku` is also accepted. An empty/204 response is acceptable too (the shop falls back to the value it sent).

**Important stock-app behaviour for this endpoint:**
- Set the **absolute** stock value for the SKU (not `+/-`).
- Update the SKU's `updated_at` timestamp.
- If the SKU does not exist, return `404`.
- If body is invalid (non-numeric/negative stock), return `422`.
- Persist atomically (transaction + row lock recommended) to avoid racing with the webhook/pull.
- Do **not** call the shop webhook for the exact change received from the shop (prevents echo loops; if you do send it, it must be idempotent with the same value).

---

## 4. Webhook: Stock App → Shop

The shop exposes:

```http
POST {shop}/api/stock-sync/webhook
Content-Type: application/json
X-Stock-Sync-Key: <API_KEY>
```

`Authorization: Bearer <API_KEY>` is also accepted instead of `X-Stock-Sync-Key`.

### 4.1 Single item payload

```json
{
  "sku": "BLN75",
  "stock": 38,
  "updated_at": "2026-12-21T11:00:00Z"
}
```

### 4.2 Batch payload (recommended)

```json
{
  "items": [
    { "sku": "BLN75", "stock": 38, "updated_at": "2026-12-21T11:00:00Z" },
    { "sku": "ZL62-W", "stock": 0, "updated_at": "2026-12-21T11:00:05Z" }
  ]
}
```

`data` as a list is also accepted: `{ "data": [ ... ] }`.

### 4.3 Success response

```json
{
  "success": true,
  "summary": {
    "updated": 1,
    "unchanged": 1,
    "unknown": 0,
    "duplicates": 0,
    "failed": 0
  }
}
```

### 4.4 Error responses

| Status | Meaning |
|---|---|
| `422` | Invalid payload (missing `sku`/`stock`, no items, malformed JSON) |
| `401` | Missing or wrong `X-Stock-Sync-Key` / Bearer token |
| `503` | Stock sync is disabled or not configured in shop |

Example 401:

```json
{ "success": false, "message": "Unauthorized." }
```

### 4.5 Webhook recommendations for the stock app

- Send a webhook **only when stock actually changes** for a SKU, and **not** as an echo of a `PUT /api/stock/{sku}` received from the shop.
- Send `updated_at` as ISO-8601 UTC.
- Retry failed webhook deliveries (network error, `5xx`, `429`) with exponential backoff (e.g. 5s, 30s, 2m, 10m). Do not retry `401`/`503` rapidly — check credentials/config.
- Treat the call as fire-and-forget after a short timeout (e.g. 5–10 seconds); optionally batch multiple changes into one `items` payload.
- The shop processes webhook updates synchronously and updates local stock immediately on `200`.

---

## 5. How matching works (important for SKU management)

The shop resolves an incoming/outgoing SKU against:

1. **Simple product:** `products.sku`
2. **Variant product:** each active variation's `product_variations.sku`

Rules:

- A variant product's stock is tracked **per variation SKU**. The parent product SKU (if any) is synced separately only if it exists in the stock app and in the shop. The shop does not automatically sum variation stock into the parent during sync.
- SKUs must be **globally unique** across products and variations. If a SKU matches multiple local records, the shop logs `conflict` / `duplicates` and skips it.
- Products/variations with an empty SKU are not synced. The single-product button shows “no SKU to sync”; the sync log records `missing_sku` only for that action.
- Unknown SKUs coming from the stock app are logged as `unknown_sku` and do not alter local data.
- Local SKUs not present in the stock app are counted as `not_in_stock_app` during “Sync All Stock” and are left untouched.
- Renaming a SKU on either side breaks the link. Keep SKUs stable once synced (or rename on both sides in a controlled manner).

---

## 6. Conflict / precedence rules

- **Shop local change:** shop updates immediately and queues a push (`PUT`) to the stock app with retries (3 attempts, backoff 10s / 60s / 300s).
- **Pull (scheduled / Sync All / single product) and webhook:** the shop treats the **stock app value as the source of truth** and sets local stock to the received value.
- `updated_at` is stored in the shop's sync log for audit; the shop does not block updates based on timestamps.
- Because values are absolute and pushes happen quickly, the last change processed wins. Avoid editing the same SKU in both systems at the exact same moment; use the stock app as the operational master where possible.

---

## 7. Shop-side behaviour reference

### Local changes that push to the stock app
- Admin product create/update (product `stock` / `sku` changed)
- Admin variation create/update (variation `stock` / `sku` changed)
- Order placed (web checkout, quick order, POS/admin order create, mobile API): simple product stock and variation stock
- Order cancelled / returned (stock restored) and reactivated (stock decremented again)
- Order edit stock adjustments
- Product CSV import updates
- (Pushes are skipped when sync is disabled or Auto Push is off.)

### Sync log statuses (`StockSyncLog`)
- `success` — stock changed / pushed successfully
- `unchanged` — remote value already matches local
- `failed` — HTTP/network error, invalid response, retryable
- `unknown_sku` — SKU exists on one side only
- `missing_sku` — product/variation has no SKU for single sync
- `conflict` — duplicated SKU locally or similar conflict

### Admin UI locations
- **Stock Sync** (left menu under Catalog) — “Sync All Stock” button, env status, sync log + last summary
- **Products** — “Sync All Stock” button at top; per-row sync button; “Sync Stock” button on Product Edit page
- Configuration is done in the shop's `.env` (see section 2); values are never stored in the database.

### Queue & scheduler
- Pushes and Sync All run through Laravel queues (`QUEUE_CONNECTION=database` in production, workers run under supervisor).
- `stock-sync:pull` is scheduled every 5 minutes (`routes/console.php`) and does nothing when sync is disabled or Auto Pull is off.
- For production Docker, the scheduler process (`laravel-schedule`) is included in `docker/supervisor.conf`.

---

## 8. Quick cURL examples for the stock app developer

Set variables:

```bash
BASE="https://stock.example.com"
KEY="your-shared-api-key"
```

### Fetch all stock

```bash
curl -s "$BASE/api/stock" \
  -H "Authorization: Bearer $KEY" \
  -H "Accept: application/json"
```

### Fetch one SKU

```bash
curl -s "$BASE/api/stock/BLN75" \
  -H "Authorization: Bearer $KEY" \
  -H "Accept: application/json"
```

### Update one SKU (as shop does)

```bash
curl -s -X PUT "$BASE/api/stock/BLN75" \
  -H "Authorization: Bearer $KEY" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"stock":41,"source":"opensesame_shop"}'
```

### Send webhook to shop

```bash
curl -s -X POST "https://opensesame.com.bd/api/stock-sync/webhook" \
  -H "X-Stock-Sync-Key: $KEY" \
  -H "Content-Type: application/json" \
  -d '{"items":[{"sku":"BLN75","stock":38,"updated_at":"2026-12-21T11:00:00Z"}]}'
```

Expected response:

```json
{"success":true,"summary":{"updated":1,"unchanged":0,"unknown":0,"duplicates":0,"failed":0}}
```

---

## 9. Acceptance checklist for the stock app developer

1. [ ] `GET /api/stock` returns all tracked SKUs with `sku`, `stock`, optional `updated_at` (JSON, supports optional pagination).
2. [ ] `GET /api/stock/{sku}` returns `200` with the row or `404` when unknown.
3. [ ] `PUT /api/stock/{sku}` sets absolute `stock`, updates `updated_at`, returns `200` with the updated row or `404`/`422` on errors.
4. [ ] Auth rejects missing/invalid `Authorization: Bearer` with `401`.
5. [ ] SKU comparison is exact/trimmed, URL-encoded SKUs (spaces, slashes, etc.) work.
6. [ ] Negative/missing/non-numeric stock is rejected (`422`) on write endpoints; list endpoint always returns valid numeric stock.
7. [ ] Stock changes made manually in the stock app call the shop webhook (`POST /api/stock-sync/webhook` with `X-Stock-Sync-Key`) in real time, or are covered by the 5-minute pull.
8. [ ] Applying a shop `PUT` does not bounce an echo webhook back (or the echo is idempotent).
9. [ ] Webhook retries/backoff implemented for network/5xx failures.
10. [ ] End-to-end test with shop admin:
    - change stock in shop → appears in stock app within a few seconds
    - change stock in stock app → shop updates via webhook / within 5-minute pull
    - click **Sync All Stock** in shop admin → see counts in Stock Sync log
    - click **Sync Stock** on a product edit page → product/variation stocks update from stock app and log shows result.
