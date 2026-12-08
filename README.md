# Multi-Merchant Product Catalogue API

A small Symfony (7.4 LTS or 8, whichever Composer resolves without security advisories) / PHP 8.4 / PostgreSQL / Doctrine API for a hub that sells through many merchant webshops. Every request is made on behalf of exactly one merchant, and **a merchant can never see another merchant's assortment or prices**.

## Data model (hub model)

| Table | Owned by | Meaning |
|---|---|---|
| `product` | Hub | Master catalogue. **SKU is globally unique**: one product, one SKU, pushed to every webshop that sells it |
| `stock` | Hub | Master stock: quantity per product per warehouse, shared by all merchants selling the product |
| `merchant` | Hub | A webshop, authenticated by an API key |
| `merchant_product` | Merchant (private) | Which products a merchant sells and at which regular and member prices. Unique per (merchant, product) |

Orders would be merchant-private too; they are out of scope for this assignment.

## Run it (one command)

```bash
docker compose up --build
```

This starts PostgreSQL 16 and the API on **http://localhost:8000**, runs the migrations and loads demo data with two merchants:

| Merchant | `X-API-Key` |
|---|---|
| Alpha Store | `demo-key-alpha` |
| Beta Mart | `demo-key-beta` |

Both merchants sell `WATER-500`, at **different prices**, on purpose. Alpha also sells `JUICE-1L` and `CHIPS-150`; Beta also sells `COFFEE-250`.

### Run the tests (real PostgreSQL)

```bash
docker compose exec app composer test
```

This creates a separate `catalogue_test` database in the same PostgreSQL container, migrates it and runs the integration tests. The same tests run in GitHub Actions on every push (`.github/workflows/ci.yml`).

## API

All endpoints require the header `X-API-Key`. Prices are integers in **minor units** (150 = 1.50).

### List products with total stock

```bash
curl -s "http://localhost:8000/api/products?page=1&limit=20" -H "X-API-Key: demo-key-alpha"
```

```json
{
  "data": [
    {"sku": "CHIPS-150", "name": "Potato Chips 150g", "regularPrice": 450, "memberPrice": 400, "totalStock": 0},
    {"sku": "JUICE-1L", "name": "Orange Juice 1L", "regularPrice": 650, "memberPrice": 590, "totalStock": 12},
    {"sku": "WATER-500", "name": "Mineral Water 500ml", "regularPrice": 150, "memberPrice": 120, "totalStock": 65}
  ],
  "meta": {"page": 1, "limit": 20, "total": 3, "totalPages": 1, "currencyMinorUnits": true}
}
```

`limit` defaults to 20 and is capped at 100.

### Set stock for one warehouse

```bash
curl -s -X PATCH "http://localhost:8000/api/products/WATER-500/stock" \
  -H "X-API-Key: demo-key-alpha" -H "Content-Type: application/json" \
  -d '{"warehouse": "DXB-1", "quantity": 25}'
```

```json
{"data": {"sku": "WATER-500", "warehouse": "DXB-1", "quantity": 25, "totalStock": 50}}
```

### Errors

| Status | When |
|---|---|
| 401 | Missing or unknown API key |
| 404 | The merchant does not sell this SKU (whether it exists in the hub or not) |
| 400 | Invalid `page` / `limit` |
| 415 | PATCH without `Content-Type: application/json` |
| 422 | Invalid body, e.g. negative quantity (with a `violations` list) |

All errors use one shape: `{"error": {"status": 422, "message": "...", "violations": [...]}}`.

### Create a real merchant

```bash
docker compose exec app php bin/console app:merchant:create "My Shop"
```

Prints a random API key once. Only its SHA-256 hash is stored.

## Design decisions

**Merchant isolation: four layers**
1. **Identity comes only from the API key.** A custom Symfony authenticator resolves the merchant from `X-API-Key`. Nothing in the URL or body can select a merchant.
2. **Scoped queries.** Merchant-facing reads go only through `MerchantProductRepository`, where every method takes the `Merchant` as a required argument. A merchant sees only products it sells, and only its own prices.
3. **404, not 403,** for a SKU the merchant does not sell, so the API never reveals another merchant's assortment or the rest of the master catalogue.
4. **Database constraints:** SKU is globally unique, a merchant can list a product only once (`merchant_id, product_id`), and prices and stock cannot be negative (CHECK constraints).

The integration test `tests/Api/MerchantIsolationTest.php` proves this against real PostgreSQL. Next step for a larger codebase: a Doctrine SQL filter or PostgreSQL row-level security as an extra safety net.

**API keys are hashed (SHA-256), never stored in plain text.** A fast hash is right here (unlike passwords) because keys are 32 random bytes, so brute force is not feasible, and a deterministic hash allows an indexed lookup.

**Money as integers.** Prices are stored in minor units to avoid floating-point rounding errors.

**Who may change master stock (open question).** Stock belongs to the hub and is shared by every merchant selling a product, so a stock change is visible to all of them (the test `testUpdatingStockOfASharedSkuUpdatesMasterStockButNotOtherMerchantsData` shows this). As the assignment asks, a merchant can update stock, but only for SKUs in its own assortment. In a real hub I would expect stock writes to come from the warehouse system or a hub-internal role rather than from merchants. I would like to discuss this.

**Stock PATCH sets an absolute quantity** with a single PostgreSQL `INSERT ... ON CONFLICT (product_id, warehouse) DO UPDATE`. It is atomic (two concurrent requests for a new warehouse cannot create duplicate rows) and idempotent (a retried request gives the same result). A `CHECK (quantity >= 0)` constraint protects the data even if application validation is bypassed. If the business needed relative changes (sold 3, received 10), I would add a separate endpoint with an atomic `quantity = quantity + :delta WHERE quantity + :delta >= 0` and an idempotency key.

**No N+1 in the list.** One query joins products to stock and sums per product, then a second query counts for pagination. Products with no stock rows still appear with `totalStock: 0`.

**Validation** uses a DTO (`UpdateStockRequest`) with Symfony Validator constraints, mapped by `#[MapRequestPayload]`.

## Coming from Laravel: what maps to what

| Laravel | Symfony (this project) |
|---|---|
| Middleware / guard | Security firewall + `ApiKeyAuthenticator` |
| `auth()->user()` | `#[CurrentUser] Merchant $merchant` |
| FormRequest | DTO + `#[MapRequestPayload]` + Validator attributes |
| Eloquent model | Doctrine entity (plain PHP object) + repository |
| `php artisan make:migration` / `migrate` | `doctrine:migrations:diff` / `migrate` |
| Exception Handler | `ApiExceptionSubscriber` |
| Artisan command | `#[AsCommand]` console command |
| `RefreshDatabase` | `TRUNCATE ... RESTART IDENTITY` in `setUp()` |

## With more time

- PostgreSQL row-level security or a Doctrine filter as a second isolation layer
- Rate limiting per API key (Symfony RateLimiter) and key rotation / expiry
- Audit log of stock changes (who, when, old and new value)
- Cursor-based pagination for very large catalogues
- OpenAPI documentation, PHPStan at max level, and FrankenPHP or Nginx + PHP-FPM instead of PHP's built-in server

## Project layout

```
src/Entity/          Merchant, Product (master), Stock (master), MerchantProduct (private listing)
src/Repository/      merchant-scoped queries, atomic stock upsert
src/Security/        ApiKeyAuthenticator
src/Controller/      ProductController (GET list, PATCH stock)
src/Dto/             UpdateStockRequest (validation)
src/EventSubscriber/ consistent JSON errors
src/Command/         app:merchant:create, app:demo:seed
migrations/          schema with unique and CHECK constraints
tests/Api/           integration tests against real PostgreSQL
docs/                written part: first two weeks on a large monolith
```

AI coding tools were used to speed up the work. I have reviewed every file and am happy to walk through any decision.
