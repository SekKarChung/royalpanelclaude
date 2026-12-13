<?php

if (!function_exists("royalpanel_menu_registry")) {
    function royalpanel_menu_registry(): array
    {
        static $registry = null;
        if ($registry !== null) {
            return $registry;
        }

        $items = [
            [
                "tag" => "login",
                "name" => "Login",
                "path" => "/",
                "icon_class" => "fas fa-right-to-bracket",
                "status_default" => 2,
                "public_default" => 1,
                "menu_order" => 10,
                "menu_order_signed" => 0,
                "supports_guest" => true,
                "supports_auth" => false,
                "guest_locked" => true,
                "auth_locked" => false,
                "guest_placement" => "guest_action",
                "auth_placement" => "",
            ],
            [
                "tag" => "signup",
                "name" => "Sign Up",
                "path" => "/signup",
                "icon_class" => "fas fa-user-plus",
                "status_default" => 2,
                "public_default" => 1,
                "menu_order" => 20,
                "menu_order_signed" => 0,
                "supports_guest" => true,
                "supports_auth" => false,
                "guest_locked" => true,
                "auth_locked" => false,
                "guest_placement" => "guest_action",
                "auth_placement" => "",
            ],
            [
                "tag" => "services",
                "name" => "Services",
                "path" => "/services",
                "icon_class" => "fas fa-list",
                "status_default" => 2,
                "public_default" => 2,
                "menu_order" => 30,
                "menu_order_signed" => 30,
                "supports_guest" => true,
                "supports_auth" => true,
                "guest_locked" => true,
                "auth_locked" => true,
                "guest_placement" => "guest_nav",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "faq",
                "name" => "FAQ",
                "path" => "/faq",
                "icon_class" => "fas fa-circle-question",
                "status_default" => 2,
                "public_default" => 2,
                "menu_order" => 40,
                "menu_order_signed" => 140,
                "supports_guest" => true,
                "supports_auth" => true,
                "guest_locked" => true,
                "auth_locked" => true,
                "guest_placement" => "guest_nav",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "blog",
                "name" => "Blog",
                "path" => "/blog",
                "icon_class" => "fas fa-blog",
                "status_default" => 2,
                "public_default" => 2,
                "menu_order" => 50,
                "menu_order_signed" => 150,
                "supports_guest" => true,
                "supports_auth" => true,
                "guest_locked" => true,
                "auth_locked" => true,
                "guest_placement" => "guest_nav",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "terms",
                "name" => "Terms",
                "path" => "/terms",
                "icon_class" => "fas fa-file-contract",
                "status_default" => 2,
                "public_default" => 2,
                "menu_order" => 60,
                "menu_order_signed" => 160,
                "supports_guest" => true,
                "supports_auth" => true,
                "guest_locked" => true,
                "auth_locked" => true,
                "guest_placement" => "guest_nav",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "api",
                "name" => "API",
                "path" => "/api",
                "icon_class" => "fas fa-code",
                "status_default" => 2,
                "public_default" => 2,
                "menu_order" => 70,
                "menu_order_signed" => 130,
                "supports_guest" => true,
                "supports_auth" => true,
                "guest_locked" => true,
                "auth_locked" => true,
                "guest_placement" => "guest_nav",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "neworder",
                "name" => "New Order",
                "path" => "/",
                "icon_class" => "fas fa-plus",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 10,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "massorder",
                "name" => "Mass Order",
                "path" => "/massorder",
                "icon_class" => "fas fa-basket-shopping",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 20,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "orders",
                "name" => "Orders",
                "path" => "/orders",
                "icon_class" => "fas fa-box-archive",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 40,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "refill",
                "name" => "Refill",
                "path" => "/refill",
                "icon_class" => "fas fa-recycle",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 50,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "dripfeeds",
                "name" => "Drip Feeds",
                "path" => "/dripfeeds",
                "icon_class" => "fas fa-fill-drip",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 60,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "subscriptions",
                "name" => "Subscriptions",
                "path" => "/subscriptions",
                "icon_class" => "fas fa-check-double",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 70,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "addfunds",
                "name" => "Add Funds",
                "path" => "/addfunds",
                "icon_class" => "fas fa-money-bill",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 80,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "kupon",
                "name" => "Coupons",
                "path" => "/kupon",
                "icon_class" => "fas fa-percent",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 90,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "transferfunds",
                "name" => "Transfer Funds",
                "path" => "/transferfunds",
                "icon_class" => "fas fa-money-bill-transfer",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 100,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "affiliates",
                "name" => "Affiliates",
                "path" => "/affiliates",
                "icon_class" => "fas fa-share-from-square",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 110,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "child-panels",
                "name" => "Child Panels",
                "path" => "/child-panels",
                "icon_class" => "fas fa-link",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 120,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "tickets",
                "name" => "Tickets",
                "path" => "/tickets",
                "icon_class" => "fas fa-headset",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 170,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "updates",
                "name" => "Updates",
                "path" => "/updates",
                "icon_class" => "fas fa-bell",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 180,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "completed-orders",
                "name" => "Completed Orders",
                "path" => "/completed-orders",
                "icon_class" => "fas fa-clipboard-check",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 190,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "scheduled-orders",
                "name" => "Scheduled Orders",
                "path" => "/scheduled-orders",
                "icon_class" => "fas fa-calendar-alt",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 195,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
            [
                "tag" => "mass-order-formatter",
                "name" => "Mass Order Formatter",
                "path" => "/mass-order-formatter",
                "icon_class" => "fas fa-table-list",
                "status_default" => 1,
                "public_default" => 2,
                "menu_order" => 0,
                "menu_order_signed" => 25,
                "supports_guest" => false,
                "supports_auth" => true,
                "guest_locked" => false,
                "auth_locked" => true,
                "guest_placement" => "",
                "auth_placement" => "auth_sidebar",
            ],
        ];

        $registry = [];
        foreach ($items as $item) {
            $registry[$item["tag"]] = $item;
        }

        return $registry;
    }
}

if (!function_exists("royalpanel_menu_reserved_tags")) {
    function royalpanel_menu_reserved_tags(): array
    {
        static $tags = null;
        if ($tags !== null) {
            return $tags;
        }

        $tags = array_keys(royalpanel_menu_registry());
        $tags = array_merge(
            $tags,
            ["account", "logout", "verify", "admin", "ajax_data", "auth", "custom", "404"],
        );

        return array_values(array_unique($tags));
    }
}

if (!function_exists("royalpanel_menu_is_system_tag")) {
    function royalpanel_menu_is_system_tag(string $tag): bool
    {
        $registry = royalpanel_menu_registry();
        return isset($registry[$tag]);
    }
}

if (!function_exists("royalpanel_menu_supports_audience")) {
    function royalpanel_menu_supports_audience(string $tag, string $audience): bool
    {
        $registry = royalpanel_menu_registry();
        if (!isset($registry[$tag])) {
            return true;
        }

        $key = $audience === "auth" ? "supports_auth" : "supports_guest";
        return !empty($registry[$tag][$key]);
    }
}

if (!function_exists("royalpanel_menu_is_locked_for_audience")) {
    function royalpanel_menu_is_locked_for_audience(string $tag, string $audience): bool
    {
        $registry = royalpanel_menu_registry();
        if (!isset($registry[$tag])) {
            return false;
        }

        $key = $audience === "auth" ? "auth_locked" : "guest_locked";
        return !empty($registry[$tag][$key]);
    }
}

if (!function_exists("royalpanel_menu_is_tag_editable")) {
    function royalpanel_menu_is_tag_editable(string $tag): bool
    {
        return !royalpanel_menu_is_system_tag($tag);
    }
}

if (!function_exists("royalpanel_menu_is_deletable")) {
    function royalpanel_menu_is_deletable(string $tag): bool
    {
        return !royalpanel_menu_is_system_tag($tag);
    }
}

if (!function_exists("royalpanel_menu_sanitize_icon_class")) {
    function royalpanel_menu_sanitize_icon_class($value): string
    {
        $value = trim((string) $value);
        if ($value === "") {
            return "";
        }

        return preg_match('/\A[a-zA-Z0-9 _-]{1,120}\z/', $value) === 1
            ? $value
            : "";
    }
}

if (!function_exists("royalpanel_menu_column_exists")) {
    function royalpanel_menu_column_exists($conn, string $column): bool
    {
        // SHOW COLUMNS does not support prepared statement parameters.
        // Column name is always a hardcoded internal constant, so string
        // interpolation with backtick quoting is safe here.
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        $stmt = $conn->query("SHOW COLUMNS FROM `menu` LIKE '$column'");
        return $stmt && $stmt->rowCount() > 0;
    }
}

if (!function_exists("royalpanel_menu_ensure_schema")) {
    function royalpanel_menu_ensure_schema($conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        if (!royalpanel_menu_column_exists($conn, "menu_order_signed")) {
            $conn->exec(
                "ALTER TABLE menu ADD COLUMN menu_order_signed INT NOT NULL DEFAULT 0",
            );
        }

        if (!royalpanel_menu_column_exists($conn, "icon_class")) {
            $conn->exec(
                "ALTER TABLE menu ADD COLUMN icon_class VARCHAR(120) NOT NULL DEFAULT ''",
            );
        }

        $done = true;
    }
}

if (!function_exists("royalpanel_menu_sync_system_rows")) {
    function royalpanel_menu_sync_system_rows($conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        royalpanel_menu_ensure_schema($conn);
        royalpanel_menu_seed_system_rows($conn);
        $done = true;
    }

    // Seed every new panel within its own transaction, without request caching or DDL.
    function royalpanel_menu_seed_system_rows($conn): void
    {
        $existingStmt = $conn->query("SELECT * FROM menu ORDER BY id ASC");
        $existingRows = $existingStmt
            ? $existingStmt->fetchAll(PDO::FETCH_ASSOC)
            : [];

        $byTag = [];
        foreach ($existingRows as $row) {
            $tag = (string) ($row["tag"] ?? "");
            if ($tag !== "" && !isset($byTag[$tag])) {
                $byTag[$tag] = $row;
            }
        }

        foreach (royalpanel_menu_registry() as $tag => $definition) {
            if (!isset($byTag[$tag])) {
                $insert = $conn->prepare(
                    "INSERT INTO menu
                        (name, tag, status, public, edit, unique_id, menu_order, menu_order_signed, icon_class)
                     VALUES
                        (:name, :tag, :status, :public, 0, 0, :menu_order, :menu_order_signed, :icon_class)",
                );
                $insert->execute([
                    "name" => $definition["name"],
                    "tag" => $tag,
                    "status" => (int) $definition["status_default"],
                    "public" => (int) $definition["public_default"],
                    "menu_order" => (int) $definition["menu_order"],
                    "menu_order_signed" => (int) $definition["menu_order_signed"],
                    "icon_class" => $definition["icon_class"],
                ]);
                continue;
            }

            $row = $byTag[$tag];
            $updates = [];
            $params = ["id" => (int) $row["id"]];

            if ((string) ($row["name"] ?? "") === "") {
                $updates[] = "name = :name";
                $params["name"] = $definition["name"];
            }

            if ((string) ($row["icon_class"] ?? "") === "") {
                $updates[] = "icon_class = :icon_class";
                $params["icon_class"] = $definition["icon_class"];
            }

            if (royalpanel_menu_is_locked_for_audience($tag, "guest") && (int) ($row["status"] ?? 1) !== 2) {
                $updates[] = "status = :status";
                $params["status"] = 2;
            }

            if (royalpanel_menu_is_locked_for_audience($tag, "auth") && (int) ($row["public"] ?? 1) !== 2) {
                $updates[] = "public = :public";
                $params["public"] = 2;
            }

            if (!empty($updates)) {
                $stmt = $conn->prepare(
                    "UPDATE menu SET " . implode(", ", $updates) . " WHERE id = :id",
                );
                $stmt->execute($params);
            }
        }
    }
}

if (!function_exists("royalpanel_menu_fetch_by_tag")) {
    function royalpanel_menu_fetch_by_tag($conn, string $tag): ?array
    {
        royalpanel_menu_sync_system_rows($conn);

        $stmt = $conn->prepare(
            "SELECT *
             FROM menu
             WHERE tag = :tag
             ORDER BY id ASC
             LIMIT 1",
        );
        $stmt->execute(["tag" => $tag]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}

if (!function_exists("royalpanel_menu_fetch_by_id")) {
    function royalpanel_menu_fetch_by_id($conn, int $id): ?array
    {
        royalpanel_menu_sync_system_rows($conn);

        $stmt = $conn->prepare(
            "SELECT *
             FROM menu
             WHERE id = :id
             LIMIT 1",
        );
        $stmt->execute(["id" => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}

if (!function_exists("royalpanel_menu_is_enabled_for_audience")) {
    function royalpanel_menu_is_enabled_for_audience(array $row, string $audience): bool
    {
        if ($audience === "auth") {
            return (int) ($row["public"] ?? 1) === 2;
        }

        return (int) ($row["status"] ?? 1) === 2;
    }
}

if (!function_exists("royalpanel_menu_order_for_audience")) {
    function royalpanel_menu_order_for_audience(array $row, string $audience): int
    {
        if ($audience === "auth") {
            return (int) ($row["menu_order_signed"] ?? $row["menu_order"] ?? 0);
        }

        return (int) ($row["menu_order"] ?? 0);
    }
}

if (!function_exists("royalpanel_menu_url")) {
    function royalpanel_menu_url(array $row): string
    {
        $tag = (string) ($row["tag"] ?? "");
        $registry = royalpanel_menu_registry();
        if (isset($registry[$tag])) {
            $path = trim((string) $registry[$tag]["path"]);
            if ($path === "" || $path === "/") {
                return site_url("");
            }

            return site_url(ltrim($path, "/"));
        }

        return site_url($tag);
    }
}

if (!function_exists("royalpanel_menu_build_navigation")) {
    function royalpanel_menu_build_navigation(array $rows, string $audience, array $availability = []): array
    {
        $items = [];

        foreach ($rows as $row) {
            $tag = (string) ($row["tag"] ?? "");
            if ($tag === "") {
                continue;
            }

            if (!royalpanel_menu_supports_audience($tag, $audience)) {
                continue;
            }

            if (!royalpanel_menu_is_enabled_for_audience($row, $audience)) {
                continue;
            }

            if (array_key_exists($tag, $availability) && !$availability[$tag]) {
                continue;
            }

            $definition = royalpanel_menu_registry()[$tag] ?? null;
            $placement = $definition[$audience === "auth" ? "auth_placement" : "guest_placement"] ?? "";
            if ($placement === "") {
                $placement = $audience === "auth" ? "auth_sidebar" : "guest_nav";
            }

            $items[] = [
                "id" => (int) ($row["id"] ?? 0),
                "tag" => $tag,
                "name" => (string) ($row["name"] ?? $tag),
                "url" => royalpanel_menu_url($row),
                "icon_class" => royalpanel_menu_sanitize_icon_class(
                    $row["icon_class"] ?? ($definition["icon_class"] ?? ""),
                ),
                "placement" => $placement,
                "order" => royalpanel_menu_order_for_audience($row, $audience),
                "is_system" => royalpanel_menu_is_system_tag($tag),
            ];
        }

        usort($items, function (array $left, array $right): int {
            if ($left["order"] === $right["order"]) {
                return strcmp($left["name"], $right["name"]);
            }

            return $left["order"] <=> $right["order"];
        });

        return $items;
    }
}

if (!function_exists("royalpanel_menu_split_by_placement")) {
    function royalpanel_menu_split_by_placement(array $items): array
    {
        $split = [];
        foreach ($items as $item) {
            $placement = (string) ($item["placement"] ?? "");
            if ($placement === "") {
                $placement = "default";
            }
            if (!isset($split[$placement])) {
                $split[$placement] = [];
            }
            $split[$placement][] = $item;
        }

        return $split;
    }
}

if (!function_exists("royalpanel_menu_find_item")) {
    function royalpanel_menu_find_item(array $items, string $tag): ?array
    {
        foreach ($items as $item) {
            if ((string) ($item["tag"] ?? "") === $tag) {
                return $item;
            }
        }

        return null;
    }
}

if (!function_exists("royalpanel_menu_resolve_active_tag")) {
    function royalpanel_menu_resolve_active_tag(array $route, ?string $requestedRouteSlug, bool $isLoggedIn): string
    {
        $current = (string) ($route[0] ?? "");
        if ($current === "custom" && $requestedRouteSlug) {
            return $requestedRouteSlug;
        }

        if ($current === "auth") {
            return "login";
        }

        return $current;
    }
}
