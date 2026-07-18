# Cron Overlap & Task Scheduling Tests

This directory contains comprehensive tests for RoyalPanel's cron job subsystem.

## Test Files

| File | Purpose |
|------|---------|
| `cron_pipeline_test.php` | Order processing pipeline logic, security, DB queries |
| `cron_overlap_deadlock_test.php` | Overlap protection, atomic claims, stale recovery, deadlocks |

## Running Tests

```bash
# Overlap/deadlock test
php tests/cron/cron_overlap_deadlock_test.php

# Pipeline test
php tests/cron/cron_pipeline_test.php

# All cron tests
php tests/cron/cron_pipeline_test.php && php tests/cron/cron_overlap_deadlock_test.php
```

## Protection Architecture (Post-Fix)

```
cron_manager.php              [CronLock self-overlap prevention]
  │
  ├── api_orders.php           [CronLock + DB claim: cronprocessing]
  ├── site_orders.php          [CronLock + Time claim: last_check < NOW()-5s]
  ├── dripfeed.php             [CronLock + Time claim]
  ├── local_auto_orders.php    [FLOCK + PID + stale takeover]
  ├── check_subs_status.php    [CronLock]
  ├── site_subscriptions.php   [CronLock + Time claim]
  ├── api_subscriptions.php    [CronLock + DB claim: cronprocessing]
  ├── refill.php               [CronLock + Time claim]
  ├── cancelOrders_cron.php    [CronLock]
  ├── balance_alert.php        [CronLock]
  ├── expire_payments.php      [CronLock]
  ├── providers.php            [CronLock]
  ├── sync.php                 [CronLock]
  └── currency_update.php      [CronLock]
```

All 14 cron files + cron_manager.php now have overlap protection (CronLock, flock, or DB atomic claim).
