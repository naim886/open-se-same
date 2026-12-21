# Stock Management App – Integration Guide

**For:** Stock Management Application Developer
**Integration with:** OpenSesame BD e-commerce shop (Laravel)
**Sync key:** `sku` (exact, trimmed string)
**Transport:** HTTPS + JSON

---

## 1. Overview

The shop and the stock application keep stock quantities synchronised in both directions:

1. **Shop → Stock App** – when stock changes in the shop (order placed, order cancelled/returned, admin edit, CSV import, etc.), the shop sends an update to your app.
2. **Stock App → Shop** – when stock changes in your app, your app notifies the shop via a **webhook** (real-time) and/or the shop pulls the data every **5 minutes**.

The shop admin can also manually trigger:

- **Sync All Stock** – pulls the complete stock list from your app and updates all matching SKUs in the shop.
- **Sync Stock** (single product) – pulls the current stock for that product and its variation SKUs from your app.

All values are **absolute quantities** (`stock = 25` means "set stock to 25"), never increments/decrements, so every request is safe to retry.

---

## 2. Configuration values the shop admin will provide

Before starting, get these three values from the shop admin:

| Value | Example | Notes |
|---|---|---|
| **Base URL** of your API | `https://stock.example.com` | No trailing slash; shop appends `/api/stock...` (shop `.env`: `STOCK_SYNC_BASE_URL`) |
| **API Key / Token** | `a-long-random-secret` | Same key is used in both directions (shop `.env`: `STOCK_SYNC_API_KEY`) |
| **Shop Webhook URL** | `https://opensesame.com.bd/api/stock-sync/webhook` | Your app calls this URL on stock changes |

---

## 3. Authentication

### Requests from the shop to your app
Every request from the shop includes:

```http
Authorization: Bearer <API_KEY>
Accept: application/json
X-Source: opensesame-shop
```

Your API must validate the Bearer token and return `401` if it is missing or wrong.

### Requests (webhooks) from your app to the shop
Send the API key in this header:

```http
X-Stock-Sync-Key: <API_KEY>
Content-Type: application/json
```

The shop also accepts `Authorization: Bearer <API_KEY>`.

---

## 4. Data model

Each stock record:

```json
{
  "sku": "BLN75",
  "stock": 42,
  "updated_at": "2026-12-21T10:00:00Z"
}
```

Rules:

- `sku` — **required, non-empty string**, unique in your system, exact match (trim whitespace). Case-sensitive as stored in the shop.
- `stock` — **required integer >= 0**. Never send negative stock.
- `updated_at` — optional but strongly recommended, ISO-8601 UTC timestamp of when the stock last changed.
- Errors should be JSON: `{ "message": "Human readable reason" }`
- Successful responses: `Content-Type: application/json`.

---

## 5. Endpoints your Stock App must provide

All endpoints are under the configured **Base URL**.

### 5.1 List all stock

```http
GET {base}/api/stock
Authorization: Bearer <API_KEY>
```

Used by the shop for **Sync All Stock** and the scheduled 5-minute pull.

**Response `200` – recommended shape:**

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

**Accepted variations:**
- Plain JSON array: `[ { "sku": "...", "stock": 42 } ]`
- Nested: `{ "data": { "items": [ ... ] } }`

**Pagination (optional):**
If you return many SKUs, the shop will follow:
- `links.next` or `meta.next_page_url` (full URL), or
- `meta.current_page` + `meta.last_page` (shop requests `?page=2`, `?page=3`, …)

**Important:** Include every active/tracked SKU. Any SKU omitted from this list is counted as "not in stock app" and left unchanged in the shop.

---

### 5.2 Get stock for one SKU

```http
GET {base}/api/stock/{sku}
Authorization: Bearer <API_KEY>
```

`{sku}` is URL-encoded by the shop (spaces/slashes are encoded). Use the decoded path value as the SKU.

**Response `200`:**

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

**Response `404` when SKU does not exist:**

```json
{ "message": "SKU not found" }
```

The shop treats `404` as "not found in stock app" — it logs it and does **not** change local stock. Do not return `200` with `stock: 0` for unknown SKUs.

---

### 5.3 Update stock for one SKU

```http
PUT {base}/api/stock/{sku}
Authorization: Bearer <API_KEY>
Content-Type: application/json
```

The shop calls this whenever local stock changes in the shop.

**Request body:**

```json
{
  "stock": 41,
  "source": "opensesame_shop"
}
```

**What your app must do:**
1. Set the SKU's stock to the **absolute** value in `stock`.
2. Update its `updated_at` timestamp.
3. Perform the update atomically (database transaction/row lock recommended) to avoid racing with the webhook/pull.
4. Return `200` with the updated record (recommended):

```json
{
  "data": {
    "sku": "BLN75",
    "stock": 41,
    "updated_at": "2026-12-21T10:35:00Z"
  }
}
```

A flat `{ "sku": "...", "stock": 41, ... }` or empty `204` response is also accepted.

**Error responses:**
- `404` — SKU not found in your app
- `422` — invalid body (missing/non-numeric/negative `stock`)
- `401` — invalid/missing Bearer token
- `5xx` — server error (the shop will retry up to 3 times with backoff: 10s, 60s, 300s)

**Loop prevention:** Do **not** send a webhook back to the shop for the exact stock change received via this endpoint. If your system does echo it, the echo must be idempotent with the same value.

---

## 6. Webhook: Stock App → Shop

Whenever stock changes in your application (manual edit, goods received, stock take, etc.), call the shop webhook:

```http
POST {SHOP_WEBHOOK_URL}
Content-Type: application/json
X-Stock-Sync-Key: <API_KEY>
```

Example URL: `https://opensesame.com.bd/api/stock-sync/webhook`

### 6.1 Single item payload

```json
{
  "sku": "BLN75",
  "stock": 38,
  "updated_at": "2026-12-21T11:00:00Z"
}
```

### 6.2 Batch payload (recommended for bulk changes)

```json
{
  "items": [
    { "sku": "BLN75", "stock": 38, "updated_at": "2026-12-21T11:00:00Z" },
    { "sku": "ZL62-W", "stock": 0, "updated_at": "2026-12-21T11:00:05Z" }
  ]
}
```

`{ "data": [ ... ] }` is also accepted as a list wrapper.

### 6.3 Success response (`200`)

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

### 6.4 Error responses

| HTTP status | Meaning |
|---|---|
| `422` | Invalid payload (missing `sku`/`stock`, not numeric, no items) |
| `401` | Missing or wrong `X-Stock-Sync-Key` / Bearer token |
| `503` | Stock sync is disabled/not configured in the shop |

### 6.5 Webhook best practices

- Send a webhook **only when stock actually changes**, and **not** as an echo of a shop push.
- Send `updated_at` in ISO-8601 UTC.
- Use a short timeout (5–10 seconds).
- Retry on network errors, `429` and `5xx` with exponential backoff (e.g. 5s → 30s → 2m → 10m). Do not retry `401`/`503` in a tight loop.
- Batch multiple updates into one `items` call when possible.
- If webhooks are not possible initially, the shop's 5-minute scheduled pull will still pick up changes from `GET /api/stock` (webhook is preferred for real-time sync).

---

## 7. SKU matching rules in the shop

The shop matches a SKU against:

1. **Simple products:** `products.sku`
2. **Variant products:** each active variation's `product_variations.sku`

Important:

- Variant products are tracked **per variation SKU**. The parent product SKU (if it exists) is a separate SKU and is synced only if it also exists in your app.
- SKUs must be **globally unique** across products and variations in the shop. If the shop finds duplicates for a SKU, it logs `conflict` / `duplicates` and skips it.
- Products/variations with an empty SKU are not synced.
- Unknown SKUs sent in a webhook are logged as `unknown_sku` and ignored (shop still returns `200` with summary counts).
- Shop SKUs not present in your app are reported as `not_in_stock_app` during Sync All and left unchanged.
- Keep SKUs stable. Renaming a SKU on one side breaks the link with the other side.

---

## 8. Sync behaviour summary

| Action | Who wins / behaviour |
|---|---|
| Stock changes in shop | Shop updates immediately and queues `PUT /api/stock/{sku}` to your app (absolute stock) |
| Stock changes in your app | Your app calls the webhook (real-time); shop sets local stock to your value |
| Scheduled pull | Every 5 minutes, shop calls `GET /api/stock` and sets local stock to your values |
| Sync All Stock button | Shop calls `GET /api/stock`, updates matching SKUs, reports counts in Sync Log |
| Sync Stock (single product) | Shop calls `GET /api/stock/{sku}` for that product + variation SKUs and updates them |
| Conflict | Your stock app value is treated as the source of truth on pulls and webhooks |

---

## 9. Practical examples (cURL)

Replace `BASE`, `KEY`, and `SHOP` with your values.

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

### Update one SKU (as the shop does)

```bash
curl -s -X PUT "$BASE/api/stock/BLN75" \
  -H "Authorization: Bearer $KEY" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"stock":41,"source":"opensesame_shop"}'
```

### Send webhook to shop (batch)

```bash
curl -s -X POST "$SHOP/api/stock-sync/webhook" \
  -H "X-Stock-Sync-Key: $KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "items": [
      {"sku":"BLN75","stock":38,"updated_at":"2026-12-21T11:00:00Z"},
      {"sku":"ZL62-W","stock":0,"updated_at":"2026-12-21T11:00:05Z"}
    ]
  }'
```

Expected:

```json
{"success":true,"summary":{"updated":2,"unchanged":0,"unknown":0,"duplicates":0,"failed":0}}
```

---

## 10. Acceptance checklist

- [ ] `GET /api/stock` returns all tracked SKUs with `sku`, `stock` and optional `updated_at` (JSON, pagination optional).
- [ ] `GET /api/stock/{sku}` returns `200` with the record, or `404` for an unknown SKU.
- [ ] `PUT /api/stock/{sku}` sets absolute stock, updates `updated_at`, returns `200` with the updated record, `404` for unknown SKU, `422` for invalid stock.
- [ ] All endpoints require and validate `Authorization: Bearer <API_KEY>` (`401` otherwise).
- [ ] SKUs with spaces/special characters work when URL-encoded.
- [ ] Negative or missing stock is rejected with `422` on update; list/get always return valid integers.
- [ ] Stock changes in your app trigger the shop webhook with `X-Stock-Sync-Key`, or are picked up by the 5-minute pull.
- [ ] A `PUT` received from the shop does not cause an echo webhook loop (or is idempotent).
- [ ] Webhook failures are retried with backoff.
- [ ] End-to-end test with the shop admin:
  - [ ] Change stock in shop → your app reflects it within seconds.
  - [ ] Change stock in your app → shop reflects it (webhook / ≤5 minutes).
  - [ ] **Sync All Stock** in shop admin → counts appear in Stock Sync log.
  - [ ] **Sync Stock** on a product edit page → product + variation stock updates and log shows success.
