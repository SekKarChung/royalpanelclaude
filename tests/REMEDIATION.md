# RoyalPanel Third-Party API Resiliency - Status & Remaining Steps

## Fix Status Summary

| Issue | Severity | Status | What Was Done |
|-------|----------|--------|---------------|
| Drop-Out / Double-Order | CRITICAL | **FIXED** | `api_orderid` pre-check prevents resubmission of already-submitted orders |
| Rate limit handling (429) | HIGH | **FIXED** | SMMApi exposes HTTP code; api_orders.php handles 429 with `rate_limited` status |
| Service sync fragmentation | HIGH | **FIXED** | providers.php auto-updates `api_detail`, detects service ID changes, detects loss |
| REST API idempotency | MEDIUM | **FIXED** | Duplicate prevention via `deny_duplicates` flag in api.php |

---

## Files Modified

| File | Change |
|------|--------|
| `int/classes/smmapi.php` | Exposes `_http_code` in response; returns object on error (not false) |
| `core/module/client/cron/smmapi.php` | Exposes `_http_code` in response; sets `_http_code` in error arrays |
| `core/module/client/cron/api_orders.php` | Idempotency pre-check, 429 handling, `rate_limited` status, per-provider rate limit tracking |
| `core/module/client/api.php` | Duplicate order prevention via `deny_duplicates` check |
| `core/module/client/cron/providers.php` | Auto-updates `api_detail`, service ID remapping by name, loss detection alerts |

## Required Database Migration

Run `tests/migrations.sql` to add the `rate_limit_until` column:

```sql
ALTER TABLE service_api
  ADD COLUMN IF NOT EXISTS rate_limit_until DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS rate_limit_retry_after INT DEFAULT 0;

ALTER TABLE service_api
  ADD INDEX IF NOT EXISTS idx_rate_limit_until (rate_limit_until);
```

## Remaining Manual Configuration

### 1. Enable Service `deny_duplicates` Flag

The REST API idempotency fix relies on the `deny_duplicates` column in the `services` table. Enable it for services where you want to prevent duplicate API submissions:

```sql
UPDATE services SET deny_duplicates = 1 WHERE service_api != 0;
```

### 2. (Optional) Provider-Specific Idempotency Keys

If your upstream provider supports idempotency keys, uncomment this line in
`core/module/client/cron/api_orders.php` (around line 178):

```php
// Change this:
// $addPayload['idempotency_key'] = 'rp_' . $order['order_id'];

// To this:
$addPayload['idempotency_key'] = 'rp_' . $order['order_id'];
```

This adds a second layer of protection beyond the local `api_orderid` check.

### 3. Recover Stuck Orders

After deploying the fixes, recover orders that were stuck in `retry_exhausted`
due to rate limits:

```sql
UPDATE orders SET last_error = 2, order_detail = 'cronpending'
WHERE order_detail = 'retry_exhausted'
  AND order_error LIKE '%rate_limit%'
  AND last_error > 0;
```

## Verification

Run the test suite to verify all fixes are in place:

```bash
php tests/run_all_tests.php
```

The `Fix Verification` test suite will confirm all applied fixes are present.
The integration tests require the mock provider:

```bash
# Terminal 1:
php -S 127.0.0.1:9801 tests/mock/mock_provider.php

# Terminal 2:
php tests/test_integration.php
```
