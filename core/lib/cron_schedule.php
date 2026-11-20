<?php
/** Authoritative scheduler job definitions and intervals in seconds. */
return [
    "timeout" => 180,
    "job_delay" => 2,
    "monitor_grace" => 60,
    "jobs" => [
    // High frequency - orders
    [
        "name" => "Scheduled Orders",
        "file" => "scheduled_orders.php",
        "interval" => 60,
        "priority" => 1,
    ],
    [
        "name" => "API Orders",
        "file" => "api_orders.php",
        "interval" => 60,
        "priority" => 2,
    ],
    [
        "name" => "Site Orders",
        "file" => "site_orders.php",
        "interval" => 60,
        "priority" => 3,
    ],
    [
        "name" => "Dripfeed",
        "file" => "dripfeed.php",
        "interval" => 60,
        "priority" => 4,
    ],

    // Subscriptions (the critical ones)
    [
        "name" => "Local Auto Orders",
        "file" => "local_auto_orders.php",
        "interval" => 120,
        "priority" => 5,
    ],
    [
        "name" => "Check Subs Status",
        "file" => "check_subs_status.php",
        "interval" => 300,
        "priority" => 6,
    ],
    [
        "name" => "Site Subscriptions",
        "file" => "site_subscriptions.php",
        "interval" => 300,
        "priority" => 7,
    ],
    [
        "name" => "API Subscriptions",
        "file" => "api_subscriptions.php",
        "interval" => 300,
        "priority" => 8,
    ],

    // Maintenance
    [
        "name" => "Refill",
        "file" => "refill.php",
        "interval" => 300,
        "priority" => 9,
    ],
    [
        "name" => "Cancel Orders",
        "file" => "cancelOrders_cron.php",
        "interval" => 300,
        "priority" => 10,
    ],
    [
        "name" => "Balance Alert",
        "file" => "balance_alert.php",
        "interval" => 600,
        "priority" => 11,
    ],
    [
        "name" => "Expire Payments",
        "file" => "expire_payments.php",
        "interval" => 1800,
        "priority" => 12,
    ],

    // Low frequency - sync
    [
        "name" => "Providers",
        "file" => "providers.php",
        "interval" => 1800,
        "priority" => 13,
    ],
    [
        "name" => "Sync",
        "file" => "sync.php",
        "interval" => 1800,
        "priority" => 14,
    ],
    [
        "name" => "Currency Update",
        "file" => "currency_update.php",
        "interval" => 3600,
        "priority" => 15,
    ],

    // Child panels. "scope" => "main" runs only for the main panel; every
    // other job also runs once per active child panel.
    [
        "name" => "Child Panel Install & Billing",
        "file" => "child_panel_provision.php",
        "interval" => 120,
        "priority" => 16,
        "scope" => "main",
    ],
    [
        "name" => "Child Panel Ticket Sync",
        "file" => "child_ticket_sync.php",
        "interval" => 120,
        "priority" => 17,
    ],

    // AI auto-blog. Checks every 5 minutes; writes at most one post per run.
    // A post with images can take minutes, so this job gets a longer timeout.
    [
        "name" => "AI Blog Generate",
        "file" => "ai_blog_generate.php",
        "interval" => 300,
        "priority" => 18,
        "timeout" => 240,
    ],

    // Maintenance - log pruning
    [
        "name" => "Log Prune",
        "file" => "log_prune.php",
        "interval" => 86400, // Once per day
        "priority" => 20,
        "scope" => "main", // log files are shared by every panel
    ],
    ],
];
