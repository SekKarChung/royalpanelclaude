<?php
require_once __DIR__ . "/debug_helper.php";
require_once __DIR__ . "/../../lib/menu_registry.php";

if (!function_exists("fetch_decoration_settings")) {
    function fetch_decoration_settings($conn, array &$debug = null): array
    {
        return [];
    }
}
if (!route(2)):
    header("Location:" . site_url("admin/appearance/menu"));
    exit();
endif;

// Initialize safe defaults to avoid undefined variable warnings
$success = 0;
$error = 0;
$successText = "";
$errorText = "";
$referrer = "";
$decoration = []; // Initialize decoration array
$decorationDebugInfo = [];

if (
    isset($_SESSION["client"], $_SESSION["client"]["data"]) &&
    is_array($_SESSION["client"]["data"])
):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

$menuList = [
    "Announcements" => "news",
    "Blog" => "blog",
    "Menu" => "menu",
    "Pages" => "pages",
    "Themes" => "themes",
    "Folders" => "files",
    "Decorations" => "decorations",
];

if (array_search(route(2), $menuList) === false):
    header("Location:" . site_url("admin/appearance"));
    exit();
elseif (route(2) == "pages"):
    $access = $user["access"]["pages"];

    // Generate CSRF token for page operations
    if (empty($_SESSION["pages_csrf_token"])) {
        $_SESSION["pages_csrf_token"] = bin2hex(random_bytes(32));
    }
    $pagesCsrfToken = $_SESSION["pages_csrf_token"];

    function validatePagesCsrf() {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["pages_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/pages"));
            exit();
        }
    }

    if ($access):
        // Page deletion endpoint
        if (route(3) == "delete_page" && route(4)) {
            validatePagesCsrf();
            $slug = route(4);
            $systemSlugs = [
                "dashboard", "neworder", "massorder", "login", "signup", "services",
                "orders", "tickets", "blog", "blogpost", "terms", "faq", "addfunds",
                "affiliates", "api", "subscriptions", "child-panels", "kupon",
                "dripfeeds", "refill", "resetpassword", "transferfunds", "verify",
                "viewticket", "account", "updates", "completed-orders",
                "header", "footer", "custom", "404"
            ];

            if (in_array($slug, $systemSlugs, true)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Reserved system pages cannot be deleted.";
            } else {
                $conn->beginTransaction();
                try {
                    $deletePage = $conn->prepare("DELETE FROM pages WHERE page_get = :slug");
                    $deletePage->execute(["slug" => $slug]);

                    $deleteMenu = $conn->prepare("DELETE FROM menu WHERE tag = :slug");
                    $deleteMenu->execute(["slug" => $slug]);

                    $deleteLayouts = $conn->prepare("DELETE FROM theme_layouts WHERE page_slug = :slug");
                    $deleteLayouts->execute(["slug" => $slug]);

                    $deleteVersions = $conn->prepare(
                        "DELETE FROM theme_layout_versions WHERE page_slug = :slug",
                    );
                    $deleteVersions->execute(["slug" => $slug]);

                    $conn->commit();
                    $_SESSION["client"]["data"]["success"] = 1;
                    $_SESSION["client"]["data"]["successText"] = "Page deleted successfully.";
                } catch (Exception $e) {
                    $conn->rollBack();
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Failed to delete page.";
                }
            }
            header("Location:" . site_url("admin/appearance/pages"));
            exit();
        }

        // Page creation endpoint
        if (route(3) == "new_page" && $_POST) {
            validatePagesCsrf();
            $name = strip_tags($_POST["name"]);
            $slug = strtolower(trim(strip_tags($_POST["slug"])));
            $slug = preg_replace("/[^a-z0-9_-]/", "", $slug);

            if (!empty($name) && !empty($slug)) {
                $systemSlugs = [
                    "dashboard", "neworder", "massorder", "login", "signup", "services",
                    "orders", "tickets", "blog", "blogpost", "terms", "faq", "addfunds",
                    "affiliates", "api", "subscriptions", "child-panels", "kupon",
                    "dripfeeds", "refill", "resetpassword", "transferfunds", "verify",
                    "viewticket", "account", "updates", "completed-orders",
                    "header", "footer", "custom", "404"
                ];

                $stmt = $conn->prepare("SELECT COUNT(*) FROM pages WHERE page_get = :slug");
                $stmt->execute(["slug" => $slug]);
                $exists = $stmt->fetchColumn() > 0 || in_array($slug, $systemSlugs, true);

                if ($exists) {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Page slug already exists or is reserved.";
                } else {
                    $conn->beginTransaction();
                    try {
                        $insert = $conn->prepare(
                            "INSERT INTO pages (page_name, page_get, page_content) VALUES (:name, :slug, '')",
                        );
                        $insert->execute(["name" => $name, "slug" => $slug]);
                        if ($insert && $insert->rowCount() > 0) {
                            // Auto-create a corresponding menu entry so the page
                            // appears in the header/sidebar without a separate step.
                            royalpanel_menu_ensure_schema($conn);
                            $menuCheckStmt = $conn->prepare(
                                "SELECT COUNT(*) FROM menu WHERE tag = :tag"
                            );
                            $menuCheckStmt->execute(["tag" => $slug]);
                            if ($menuCheckStmt->fetchColumn() == 0) {
                                $maxOrder = $conn->query(
                                    "SELECT MAX(menu_order) FROM menu"
                                )->fetchColumn();
                                $maxSignedOrder = $conn->query(
                                    "SELECT MAX(menu_order_signed) FROM menu"
                                )->fetchColumn();
                                $menuInsert = $conn->prepare(
                                    "INSERT INTO menu
                                        (name, tag, status, public, edit, menu_order, menu_order_signed, icon_class)
                                     VALUES
                                        (:name, :tag, 2, 2, 0, :menu_order, :menu_order_signed, '')"
                                );
                                $menuInsert->execute([
                                    "name" => $name,
                                    "tag" => $slug,
                                    "menu_order" => ((int) $maxOrder) + 10,
                                    "menu_order_signed" => ((int) $maxSignedOrder) + 10,
                                ]);
                            }

                            $conn->commit();
                            $_SESSION["client"]["data"]["success"] = 1;
                            $_SESSION["client"]["data"]["successText"] = "Custom page created successfully.";
                        } else {
                            $conn->rollBack();
                            $_SESSION["client"]["data"]["error"] = 1;
                            $_SESSION["client"]["data"]["errorText"] = "Failed to create page.";
                        }
                    } catch (Exception $e) {
                        $conn->rollBack();
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Failed to create page.";
                    }
                }
            }
            header("Location:" . site_url("admin/appearance/pages"));
            exit();
        }

        if (!route(3)):
            // Ensure system pages have rows in the pages table so they
            // appear in the admin listing alongside custom pages.
            // Only sync once per session to avoid DB writes on every GET load.
            if (empty($_SESSION["pages_synced"])) {
                $_SESSION["pages_synced"] = true;
            $systemPages = [
                "neworder"    => "New Order",
                "massorder"   => "Mass Order",
                "services"    => "Services",
                "orders"      => "Orders",
                "addfunds"    => "Add Funds",
                "kupon"       => "Coupons",
                "dripfeeds"   => "Drip Feeds",
                "subscriptions" => "Subscriptions",
                "refill"      => "Refill",
                "transferfunds" => "Transfer Funds",
                "affiliates"  => "Affiliates",
                "child-panels" => "Child Panels",
                "tickets"     => "Tickets",
                "blog"        => "Blog",
                "blogpost"    => "Blog Post",
                "faq"         => "FAQ",
                "terms"       => "Terms",
                "api"         => "API",
                "login"       => "Login",
                "signup"      => "Sign Up",
                "resetpassword" => "Reset Password",
                "verify"      => "Verify",
                "viewticket"  => "View Ticket",
                "account"     => "Account",
                "updates"     => "Updates",
                "completed-orders" => "Completed Orders",
            ];
            foreach ($systemPages as $slug => $name) {
                $checkStmt = $conn->prepare(
                    "SELECT COUNT(*) FROM pages WHERE page_get = :slug"
                );
                $checkStmt->execute(["slug" => $slug]);
                if ($checkStmt->fetchColumn() == 0) {
                    $ins = $conn->prepare(
                        "INSERT INTO pages (page_name, page_get, page_content) VALUES (:name, :slug, '')"
                    );
                    $ins->execute(["name" => $name, "slug" => $slug]);
                }
            }
            }

            $pageList = $conn->prepare("SELECT * FROM pages ORDER BY page_name ASC");
            $pageList->execute([]);
            $pageList = $pageList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/appearance/pages"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/appearance/pages"));
    endif;
elseif (route(2) == "menu"):
    $access = $user["access"]["menu"];

    if (empty($_SESSION["menu_csrf_token"])) {
        $_SESSION["menu_csrf_token"] = bin2hex(random_bytes(32));
    }
    $menuCsrfToken = $_SESSION["menu_csrf_token"];

    royalpanel_menu_sync_system_rows($conn);
    $hasSignedOrder = royalpanel_menu_column_exists($conn, "menu_order_signed");
    $nopublicOrderCol = $hasSignedOrder ? "menu_order_signed" : "menu_order";
    $systemRegistry = royalpanel_menu_registry();

    function validateMenuCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["menu_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }
    }

    if ($access):
        $id = route(4);

        if ($id):
            $menuRow = royalpanel_menu_fetch_by_id($conn, (int) $id);
            if ($menuRow) {
                $tag = (string) ($menuRow["tag"] ?? "");
                if (route(3) == "public_true" || route(3) == "public_false") {
                    validateMenuCsrf();
                    if (!royalpanel_menu_supports_audience($tag, "guest")) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "This menu item is not available for guests.";
                    } elseif (
                        route(3) == "public_false" &&
                        royalpanel_menu_is_locked_for_audience($tag, "guest")
                    ) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "This guest menu item must always stay enabled.";
                    } else {
                        $statusValue = route(3) == "public_true" ? 2 : 1;
                        $update = $conn->prepare(
                            "UPDATE menu SET status = :status WHERE id = :id",
                        );
                        $update->execute([
                            "status" => $statusValue,
                            "id" => (int) $id,
                        ]);
                    }

                    header("Location:" . site_url("admin/appearance/menu"));
                    exit();
                } elseif (route(3) == "nopublic_true" || route(3) == "nopublic_false") {
                    validateMenuCsrf();
                    if (!royalpanel_menu_supports_audience($tag, "auth")) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "This menu item is not available for logged-in users.";
                    } elseif (
                        route(3) == "nopublic_false" &&
                        royalpanel_menu_is_locked_for_audience($tag, "auth")
                    ) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "This logged-in menu item must always stay enabled.";
                    } else {
                        $publicValue = route(3) == "nopublic_true" ? 2 : 1;
                        $update = $conn->prepare(
                            "UPDATE menu SET public = :public WHERE id = :id",
                        );
                        $update->execute([
                            "public" => $publicValue,
                            "id" => (int) $id,
                        ]);
                    }

                    header("Location:" . site_url("admin/appearance/menu"));
                    exit();
                }
            }
        endif;

        if (route(3) == "edit" && $_POST) {
            validateMenuCsrf();
            $id = (int) ($_POST["id"] ?? 0);
            $name = trim(strip_tags($_POST["name"] ?? ""));
            $tag = trim(strip_tags($_POST["tag"] ?? ""));
            $iconClass = royalpanel_menu_sanitize_icon_class($_POST["icon_class"] ?? "");

            if ($id > 0 && $name !== "") {
                $menuRow = royalpanel_menu_fetch_by_id($conn, $id);
                if ($menuRow) {
                    $existingTag = (string) ($menuRow["tag"] ?? "");
                    if (!royalpanel_menu_is_tag_editable($existingTag)) {
                        $tag = $existingTag;
                    }

                    if ($tag === "") {
                        $tag = $existingTag;
                    }

                    $checkTag = $conn->prepare("SELECT COUNT(*) FROM menu WHERE tag = :tag AND id != :id");
                    $checkTag->execute(["tag" => $tag, "id" => $id]);
                    if ($checkTag->fetchColumn() > 0) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "A menu item with this tag already exists.";
                        header("Location:" . site_url("admin/appearance/menu"));
                        exit();
                    }

                    if (
                        $existingTag !== $tag &&
                        in_array($tag, royalpanel_menu_reserved_tags(), true)
                    ) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "This tag is reserved for a system route and cannot be used.";
                        header("Location:" . site_url("admin/appearance/menu"));
                        exit();
                    }

                    $update = $conn->prepare(
                        "UPDATE menu
                         SET name = :name, tag = :tag, icon_class = :icon_class
                         WHERE id = :id",
                    );
                    $update->execute([
                        "id" => $id,
                        "name" => $name,
                        "tag" => $tag,
                        "icon_class" => $iconClass,
                    ]);
                    $_SESSION["client"]["data"]["success"] = 1;
                    $_SESSION["client"]["data"]["successText"] = "Menu item updated.";
                }
            }

            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }

        if (route(3) == "new" && $_POST) {
            validateMenuCsrf();
            $name = trim(strip_tags($_POST["name"] ?? ""));
            $tag = strtolower(trim(strip_tags($_POST["tag"] ?? "")));
            $tag = preg_replace("/[^a-z0-9_-]/", "", $tag);
            $iconClass = royalpanel_menu_sanitize_icon_class($_POST["icon_class"] ?? "");
            $visibility = in_array($_POST["visibility"] ?? "", ["public", "signed", "both"], true)
                ? $_POST["visibility"]
                : "public";

            if ($name !== "" && $tag !== "") {
                $checkTag = $conn->prepare("SELECT COUNT(*) FROM menu WHERE tag = :tag");
                $checkTag->execute(["tag" => $tag]);
                if ($checkTag->fetchColumn() > 0) {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "A menu item with this tag already exists.";
                    header("Location:" . site_url("admin/appearance/menu"));
                    exit();
                }

                if (in_array($tag, royalpanel_menu_reserved_tags(), true)) {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "This tag is reserved for a system route and cannot be used.";
                    header("Location:" . site_url("admin/appearance/menu"));
                    exit();
                }

                $status = ($visibility == "public" || $visibility == "both") ? 2 : 1;
                $public = ($visibility == "signed" || $visibility == "both") ? 2 : 1;

                $maxOrder = $conn->query("SELECT MAX(menu_order) FROM menu")->fetchColumn();
                $maxSignedOrder = $conn->query("SELECT MAX($nopublicOrderCol) FROM menu")->fetchColumn();
                $newOrder = ((int) $maxOrder) + 10;
                $newSignedOrder = ((int) $maxSignedOrder) + 10;

                $insert = $conn->prepare(
                    "INSERT INTO menu
                        (name, tag, status, public, edit, menu_order, menu_order_signed, icon_class)
                     VALUES
                        (:name, :tag, :status, :public, 0, :menu_order, :menu_order_signed, :icon_class)",
                );
                $insert->execute([
                    "name" => $name,
                    "tag" => $tag,
                    "status" => $status,
                    "public" => $public,
                    "menu_order" => $newOrder,
                    "menu_order_signed" => $newSignedOrder,
                    "icon_class" => $iconClass,
                ]);

                // If the admin opted to also create a page, insert a blank
                // pages row so the menu link loads real content (not an empty
                // placeholder). The admin can edit the page later.
                if (!empty($_POST["create_page"])) {
                    $pageCheck = $conn->prepare(
                        "SELECT COUNT(*) FROM pages WHERE page_get = :slug"
                    );
                    $pageCheck->execute(["slug" => $tag]);
                    if ($pageCheck->fetchColumn() == 0) {
                        $pageInsert = $conn->prepare(
                            "INSERT INTO pages (page_name, page_get, page_content) VALUES (:name, :slug, '')"
                        );
                        $pageInsert->execute(["name" => $name, "slug" => $tag]);
                    }
                }

                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Menu item created.";
            }

            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }

        if (route(3) == "delete" && is_numeric(route(4))) {
            validateMenuCsrf();
            $id = (int) route(4);
            $menuRow = royalpanel_menu_fetch_by_id($conn, $id);
            if ($menuRow && !royalpanel_menu_is_deletable((string) $menuRow["tag"])) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "System menu items cannot be deleted.";
            } else {
                $delete = $conn->prepare("DELETE FROM menu WHERE id = :id");
                $delete->execute(["id" => $id]);
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Menu item deleted.";
            }

            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }

        if (route(3) == "save_order" && $_POST) {
            validateMenuCsrf();
            $public_order = $_POST["public_order"] ?? [];
            $signed_order = $_POST["signed_order"] ?? [];

            $conn->beginTransaction();
            try {
                foreach ($public_order as $index => $id) {
                    $update = $conn->prepare(
                        "UPDATE menu SET menu_order = :menu_order WHERE id = :id",
                    );
                    $update->execute([
                        "menu_order" => $index * 10,
                        "id" => (int) $id,
                    ]);
                }

                foreach ($signed_order as $index => $id) {
                    $update = $conn->prepare(
                        "UPDATE menu SET menu_order_signed = :menu_order_signed WHERE id = :id",
                    );
                    $update->execute([
                        "menu_order_signed" => $index * 10,
                        "id" => (int) $id,
                    ]);
                }

                $conn->commit();
                echo json_encode(["success" => true]);
            } catch (Exception $e) {
                $conn->rollBack();
                error_log("[appearance:menu-reorder] " . $e->getMessage());
                http_response_code(500);
                echo json_encode([
                    "success" => false,
                    "error" => "The menu order could not be saved.",
                ]);
            }
            exit();
        }

        $allMenusStmt = $conn->query("SELECT * FROM menu WHERE edit = 0 ORDER BY id ASC");
        $allMenus = $allMenusStmt ? $allMenusStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $byTag = [];
        foreach ($allMenus as $row) {
            $tag = (string) ($row["tag"] ?? "");
            if ($tag !== "" && !isset($byTag[$tag])) {
                $row["icon_class"] = royalpanel_menu_sanitize_icon_class(
                    $row["icon_class"] ?? ($systemRegistry[$tag]["icon_class"] ?? ""),
                );
                $row["is_system"] = royalpanel_menu_is_system_tag($tag);
                $row["tag_locked"] = !royalpanel_menu_is_tag_editable($tag);
                $row["is_deletable"] = royalpanel_menu_is_deletable($tag);
                $row["guest_locked"] = royalpanel_menu_is_locked_for_audience($tag, "guest");
                $row["auth_locked"] = royalpanel_menu_is_locked_for_audience($tag, "auth");
                $row["supports_guest"] = royalpanel_menu_supports_audience($tag, "guest");
                $row["supports_auth"] = royalpanel_menu_supports_audience($tag, "auth");
                $row["display_path"] = !empty($row["is_system"])
                    ? ((string) ($systemRegistry[$tag]["path"] ?? "/"))
                    : ("/" . ltrim($tag, "/"));
                $byTag[$tag] = $row;
            }
        }
        $allMenus = array_values($byTag);

        $public = array_values(array_filter($allMenus, function (array $row): bool {
            return !royalpanel_menu_is_system_tag((string) $row["tag"]) || !empty($row["supports_guest"]);
        }));
        usort($public, function (array $left, array $right): int {
            return royalpanel_menu_order_for_audience($left, "guest") <=> royalpanel_menu_order_for_audience($right, "guest");
        });

        $nopublic = array_values(array_filter($allMenus, function (array $row): bool {
            return !royalpanel_menu_is_system_tag((string) $row["tag"]) || !empty($row["supports_auth"]);
        }));
        usort($nopublic, function (array $left, array $right): int {
            return royalpanel_menu_order_for_audience($left, "auth") <=> royalpanel_menu_order_for_audience($right, "auth");
        });
    endif;
elseif (route(2) == "blog"):
    $titleAdmin = "Blog";
    $access = $user["access"]["blog"];

    // Generate CSRF token for blog operations
    if (empty($_SESSION["blog_csrf_token"])) {
        $_SESSION["blog_csrf_token"] = bin2hex(random_bytes(32));
    }
    $blogCsrfToken = $_SESSION["blog_csrf_token"];

    function validateBlogCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["blog_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/blog"));
            exit();
        }
    }

    if ($access):
        function permalink($str, $options = [])
        {
            $str = mb_convert_encoding(
                (string) $str,
                "UTF-8",
                mb_list_encodings(),
            );
            $defaults = [
                "delimiter" => "-",
                "limit" => null,
                "lowercase" => true,
                "replacements" => [],
                "transliterate" => true,
            ];
            $options = array_merge($defaults, $options);
            $char_map = [
                "À" => "A",
                "Á" => "A",
                "Â" => "A",
                "Ã" => "A",
                "Ä" => "A",
                "Å" => "A",
                "Æ" => "AE",
                "Ç" => "C",
                "È" => "E",
                "É" => "E",
                "Ê" => "E",
                "Ë" => "E",
                "Ì" => "I",
                "Í" => "I",
                "Î" => "I",
                "Ï" => "I",
                "Ð" => "D",
                "Ñ" => "N",
                "Ò" => "O",
                "Ó" => "O",
                "Ô" => "O",
                "Õ" => "O",
                "Ő" => "O",
                "Ø" => "O",
                "Ù" => "U",
                "Ú" => "U",
                "Û" => "U",
                "Ű" => "U",
                "Ý" => "Y",
                "Þ" => "TH",
                "ß" => "ss",
                "à" => "a",
                "á" => "a",
                "â" => "a",
                "ã" => "a",
                "ä" => "a",
                "å" => "a",
                "æ" => "ae",
                "è" => "e",
                "é" => "e",
                "ê" => "e",
                "ë" => "e",
                "ì" => "i",
                "í" => "i",
                "î" => "i",
                "ï" => "i",
                "ð" => "d",
                "ñ" => "n",
                "ò" => "o",
                "ó" => "o",
                "ô" => "o",
                "õ" => "o",
                "ő" => "o",
                "ø" => "o",
                "ù" => "u",
                "ú" => "u",
                "û" => "u",
                "ü" => "u",
                "ű" => "u",
                "ý" => "y",
                "þ" => "th",
                "ÿ" => "y",
                "©" => "(c)",
                "Α" => "A",
                "Β" => "B",
                "Γ" => "G",
                "Δ" => "D",
                "Ε" => "E",
                "Ζ" => "Z",
                "Η" => "H",
                "Θ" => "8",
                "Ι" => "I",
                "Κ" => "K",
                "Λ" => "L",
                "Μ" => "M",
                "Ν" => "N",
                "Ξ" => "3",
                "Ο" => "O",
                "Π" => "P",
                "Ρ" => "R",
                "Σ" => "S",
                "Τ" => "T",
                "Υ" => "Y",
                "Φ" => "F",
                "Χ" => "X",
                "Ψ" => "PS",
                "Ω" => "W",
                "Ά" => "A",
                "Έ" => "E",
                "Ί" => "I",
                "Ό" => "O",
                "Ύ" => "Y",
                "Ή" => "H",
                "Ώ" => "W",
                "Ϊ" => "I",
                "Ϋ" => "Y",
                "α" => "a",
                "β" => "b",
                "γ" => "g",
                "δ" => "d",
                "ε" => "e",
                "ζ" => "z",
                "η" => "h",
                "θ" => "8",
                "ι" => "i",
                "κ" => "k",
                "λ" => "l",
                "μ" => "m",
                "ν" => "n",
                "ξ" => "3",
                "ο" => "o",
                "π" => "p",
                "ρ" => "r",
                "σ" => "s",
                "τ" => "t",
                "υ" => "y",
                "φ" => "f",
                "χ" => "x",
                "ψ" => "ps",
                "ω" => "w",
                "ά" => "a",
                "έ" => "e",
                "ί" => "i",
                "ό" => "o",
                "ύ" => "y",
                "ή" => "h",
                "ώ" => "w",
                "ς" => "s",
                "ϊ" => "i",
                "ΰ" => "y",
                "ϋ" => "y",
                "ΐ" => "i",
                "Ş" => "S",
                "İ" => "I",
                "Ç" => "C",
                "Ü" => "U",
                "Ö" => "O",
                "Ğ" => "G",
                "ş" => "s",
                "ı" => "i",
                "ç" => "c",
                "ü" => "u",
                "ö" => "o",
                "ğ" => "g",
                "А" => "A",
                "Б" => "B",
                "В" => "V",
                "Г" => "G",
                "Д" => "D",
                "Е" => "E",
                "Ё" => "Yo",
                "Ж" => "Zh",
                "З" => "Z",
                "И" => "I",
                "Й" => "J",
                "К" => "K",
                "Л" => "L",
                "М" => "M",
                "Н" => "N",
                "О" => "O",
                "П" => "P",
                "Р" => "R",
                "С" => "S",
                "Т" => "T",
                "У" => "U",
                "Ф" => "F",
                "Х" => "H",
                "Ц" => "C",
                "Ч" => "Ch",
                "Ш" => "Sh",
                "Щ" => "Sh",
                "Ъ" => "",
                "Ы" => "Y",
                "Ь" => "",
                "Э" => "E",
                "Ю" => "Yu",
                "Я" => "Ya",
                "а" => "a",
                "б" => "b",
                "в" => "v",
                "г" => "g",
                "д" => "d",
                "е" => "e",
                "ё" => "yo",
                "ж" => "zh",
                "з" => "z",
                "и" => "i",
                "й" => "j",
                "к" => "k",
                "л" => "l",
                "м" => "m",
                "н" => "n",
                "о" => "o",
                "п" => "p",
                "р" => "r",
                "с" => "s",
                "т" => "t",
                "у" => "u",
                "ф" => "f",
                "х" => "h",
                "ц" => "c",
                "ч" => "ch",
                "ш" => "sh",
                "щ" => "sh",
                "ъ" => "",
                "ы" => "y",
                "ь" => "",
                "э" => "e",
                "ю" => "yu",
                "я" => "ya",
                "Є" => "Ye",
                "І" => "I",
                "Ї" => "Yi",
                "Ґ" => "G",
                "є" => "ye",
                "і" => "i",
                "ї" => "yi",
                "ґ" => "g",
                "Č" => "C",
                "Ď" => "D",
                "Ě" => "E",
                "Ň" => "N",
                "Ř" => "R",
                "Š" => "S",
                "Ť" => "T",
                "Ů" => "U",
                "Ž" => "Z",
                "č" => "c",
                "ď" => "d",
                "ě" => "e",
                "ň" => "n",
                "ř" => "r",
                "š" => "s",
                "ť" => "t",
                "ů" => "u",
                "ž" => "z",
                "Ą" => "A",
                "Ć" => "C",
                "Ę" => "e",
                "Ł" => "L",
                "Ń" => "N",
                "Ó" => "o",
                "Ś" => "S",
                "Ź" => "Z",
                "ą" => "a",
                "ć" => "c",
                "ę" => "e",
                "ł" => "l",
                "ń" => "n",
                "ó" => "o",
                "ś" => "s",
                "ź" => "z",
                "Ā" => "A",
                "Č" => "C",
                "Ē" => "E",
                "Ģ" => "G",
                "Ī" => "i",
                "Ķ" => "k",
                "Ļ" => "L",
                "Ņ" => "N",
                "Š" => "S",
                "Ū" => "u",
                "Ž" => "Z",
                "ā" => "a",
                "č" => "c",
                "ē" => "e",
                "ģ" => "g",
                "ī" => "i",
                "ķ" => "k",
                "ļ" => "l",
                "ņ" => "n",
                "š" => "s",
                "ū" => "u",
                "ž" => "z",
            ];
            $str = preg_replace(
                array_keys($options["replacements"]),
                $options["replacements"],
                $str,
            );
            if ($options["transliterate"]) {
                $str = str_replace(array_keys($char_map), $char_map, $str);
            }
            $str = preg_replace(
                "/[^\p{L}\p{Nd}]+/u",
                $options["delimiter"],
                $str,
            );
            $str = preg_replace(
                "/(" . preg_quote($options["delimiter"], "/") . "){2,}/",
                '$1',
                $str,
            );
            $str = mb_substr(
                $str,
                0,
                $options["limit"]
                    ? $options["limit"]
                    : mb_strlen($str, "UTF-8"),
                "UTF-8",
            );
            $str = trim($str, $options["delimiter"]);
            return $options["lowercase"] ? mb_strtolower($str, "UTF-8") : $str;
        }

        if (route(3) == "categories"):
            if (route(4) == "delete"):
                validateBlogCsrf();
                $id = route(5);
                if (
                    !countRow([
                        "table" => "blog_categories",
                        "where" => ["id" => $id],
                    ])
                ):
                    $error = 1;
                    $errorText = "Please select a valid category.";
                else:
                    $delete = $conn->prepare(
                        "DELETE FROM blog_categories WHERE id=:id ",
                    );
                    $delete->execute(["id" => $id]);

                    $deleteCatRel = $conn->prepare(
                        "DELETE FROM blog_post_categories WHERE category_id=:id",
                    );
                    $deleteCatRel->execute(["id" => $id]);
                    if ($delete):
                        $success = 1;
                        $successText = "Category deleted successfully.";
                    else:
                        $error = 1;
                        $errorText = "Operation failed.";
                    endif;
                endif;
            endif;

            if ($_POST):
                validateBlogCsrf();
                $name = strip_tags($_POST["name"]);
                $slug = permalink($name);

                if (empty($name)):
                    $error = 1;
                    $errorText = "Category name cannot be empty.";
                else:
                    $insert = $conn->prepare(
                        "INSERT INTO blog_categories SET name=:name, slug=:slug",
                    );
                    $insert->execute(["name" => $name, "slug" => $slug]);
                    if ($insert):
                        $success = 1;
                        $successText = "Category created successfully.";
                    else:
                        $error = 1;
                        $errorText = "Operation failed.";
                    endif;
                endif;
            endif;

            $categories = $conn->prepare(
                "SELECT * FROM blog_categories ORDER BY name ASC",
            );
            $categories->execute();
            $categories = $categories->fetchAll(PDO::FETCH_ASSOC);
        endif;

        if (!function_exists('blogSanitizeHtml')) {
            function blogSanitizeHtml(string $html): string
            {
                // Strip dangerous tags, keep safe formatting
                $allowedTags = '<p><br><strong><b><em><i><u><s><del><ins><mark><sub><sup>'
                    . '<h1><h2><h3><h4><h5><h6>'
                    . '<ul><ol><li><dl><dt><dd>'
                    . '<a><img><span><div><blockquote><pre><code><hr>'
                    . '<table><thead><tbody><tfoot><tr><th><td><caption><colgroup><col>';
                $html = strip_tags($html, $allowedTags);

                // Route through the shared DOM sanitizer: it strips on*/
                // srcdoc/formaction, drops control bytes and validates every
                // URL attribute (quoted or unquoted) instead of relying on
                // strip_tags() attribute handling.
                require_once __DIR__ .
                    "/../../lib/theme_builder_html_sanitizer.php";
                try {
                    return themeBuilderSanitizeCustomHtmlFragment($html);
                } catch (InvalidArgumentException $e) {
                    return "";
                }
            }
        }

        if (route(3) == "edit"):
            $id = route(4);
            if (!countRow(["table" => "blogs", "where" => ["id" => $id]])) {
                header("Location:" . site_url("admin/appearance/blog"));
                exit();
            }
            $post = $conn->prepare("SELECT * FROM blogs WHERE id=:id");
            $post->execute(["id" => $id]);
            $post = $post->fetch(PDO::FETCH_ASSOC);

            if ($_POST):
                validateBlogCsrf();
                $name = strip_tags($_POST["name"]);
                $content = blogSanitizeHtml((string)($_POST["content"] ?? ""));
                $status = in_array($_POST["status"], ["published", "draft"])
                    ? $_POST["status"]
                    : "draft";
                $meta_title = strip_tags($_POST["meta_title"]);
                $meta_description = strip_tags($_POST["meta_description"]);
                $meta_keywords = strip_tags($_POST["meta_keywords"]);
                $categories =
                    isset($_POST["categories"]) &&
                    is_array($_POST["categories"])
                        ? $_POST["categories"]
                        : [];

                $faqs = [];
                if (
                    isset($_POST["faq_question"]) &&
                    is_array($_POST["faq_question"])
                ) {
                    foreach ($_POST["faq_question"] as $k => $q) {
                        if (!empty($q) && !empty($_POST["faq_answer"][$k])) {
                            $faqs[] = [
                                "question" => $q,
                                "answer" => $_POST["faq_answer"][$k],
                            ];
                        }
                    }
                }
                $faqs_json = !empty($faqs)
                    ? json_encode($faqs, JSON_UNESCAPED_UNICODE)
                    : null;

                $logo_newname = $post["blog_image"];

                if (
                    isset($_FILES["logo"]) &&
                    $_FILES["logo"]["error"] == 0
                ):
                    $tmpPath = $_FILES["logo"]["tmp_name"];
                    // Server-side MIME detection
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = finfo_file($finfo, $tmpPath);
                    finfo_close($finfo);

                    $allowedMimeMap = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/gif" => "gif",
                    ];

                    if (!isset($allowedMimeMap[$detectedMime])) {
                        $error = 1;
                        $errorText = "Invalid image type. Only JPEG, PNG, and GIF are allowed.";
                    } else {
                        $ext = $allowedMimeMap[$detectedMime];
                        $logo_newname = "images/blog/" . bin2hex(random_bytes(16)) . "." . $ext;
                        move_uploaded_file($tmpPath, $logo_newname);
                    }
                endif;

                if (empty($content)):
                    $error = 1;
                    $errorText = "Please write a blog";
                    $icon = "error";
                elseif (empty($name)):
                    $error = 1;
                    $errorText = "Write name";
                    $icon = "error";
                else:
                    // faqs column is pre-created by migrations

                    $conn->beginTransaction();
                    try {
                        $update = $conn->prepare(
                            "UPDATE blogs SET blog_content=:content, blog_title=:name, blog_image=:logo, blog_status=:status, meta_title=:meta_title, meta_description=:meta_description, meta_keywords=:meta_keywords, faqs=:faqs WHERE id=:id ",
                        );
                        $update = $update->execute([
                            "id" => $id,
                            "content" => $content,
                            "name" => $name,
                            "logo" => $logo_newname,
                            "status" => $status,
                            "meta_title" => $meta_title,
                            "meta_description" => $meta_description,
                            "meta_keywords" => $meta_keywords,
                            "faqs" => $faqs_json,
                        ]);

                        $delete = $conn->prepare(
                            "DELETE FROM blog_post_categories WHERE post_id=:id",
                        );
                        $delete->execute(["id" => $id]);
                        foreach ($categories as $category_id) {
                            $insert = $conn->prepare(
                                "INSERT INTO blog_post_categories SET post_id=:post_id, category_id=:category_id",
                            );
                            $insert->execute([
                                "post_id" => $id,
                                "category_id" => $category_id,
                            ]);
                        }

                        $conn->commit();
                        if ($update):
                            header(
                                "Location: " .
                                    site_url("admin/appearance/blog/edit/" . $id),
                            );
                            $_SESSION["client"]["data"]["success"] = 1;
                            $_SESSION["client"]["data"]["successText"] =
                                "Transaction successful";
                            exit();
                        else:
                            $error = 1;
                            $errorText = "Operation failed";
                        endif;
                    } catch (Exception $e) {
                        $conn->rollBack();
                        $error = 1;
                        $errorText = "Operation failed";
                    }
                endif;
            endif;
            $post = $conn->prepare(
                "SELECT * FROM blogs WHERE id=:id ORDER BY blog_created DESC ",
            );
            $post->execute(["id" => route(4)]);
            $post = $post->fetch(PDO::FETCH_ASSOC);
            if (!$post):
                header("Location:" . site_url("admin/appearance/blog"));
            endif;

            $all_categories = $conn
                ->query("SELECT * FROM blog_categories ORDER BY name ASC")
                ->fetchAll(PDO::FETCH_ASSOC);
            $post_categories = $conn
                ->query(
                    "SELECT category_id FROM blog_post_categories WHERE post_id=" .
                        (int) $id,
                )
                ->fetchAll(PDO::FETCH_COLUMN);
        elseif (!route(3)):
            if ($_POST):
                validateBlogCsrf();
                $name = strip_tags($_POST["name"]);
                $content = blogSanitizeHtml((string)($_POST["content"] ?? ""));
                $status = in_array($_POST["status"], ["published", "draft"])
                    ? $_POST["status"]
                    : "draft";
                $meta_title = strip_tags($_POST["meta_title"]);
                $meta_description = strip_tags($_POST["meta_description"]);
                $meta_keywords = strip_tags($_POST["meta_keywords"]);
                $categories =
                    isset($_POST["categories"]) &&
                    is_array($_POST["categories"])
                        ? $_POST["categories"]
                        : [];

                $faqs = [];
                if (
                    isset($_POST["faq_question"]) &&
                    is_array($_POST["faq_question"])
                ) {
                    foreach ($_POST["faq_question"] as $k => $q) {
                        if (!empty($q) && !empty($_POST["faq_answer"][$k])) {
                            $faqs[] = [
                                "question" => $q,
                                "answer" => $_POST["faq_answer"][$k],
                            ];
                        }
                    }
                }
                $faqs_json = !empty($faqs)
                    ? json_encode($faqs, JSON_UNESCAPED_UNICODE)
                    : null;

                $logo_newname = "";

                if (
                    isset($_FILES["logo"]) &&
                    $_FILES["logo"]["error"] == 0
                ):
                    $tmpPath = $_FILES["logo"]["tmp_name"];
                    // Server-side MIME detection
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = finfo_file($finfo, $tmpPath);
                    finfo_close($finfo);

                    $allowedMimeMap = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/gif" => "gif",
                    ];

                    if (!isset($allowedMimeMap[$detectedMime])) {
                        $error = 1;
                        $errorText = "Invalid image type. Only JPEG, PNG, and GIF are allowed.";
                    } else {
                        $ext = $allowedMimeMap[$detectedMime];
                        $logo_newname = "images/blog/" . bin2hex(random_bytes(16)) . "." . $ext;
                        move_uploaded_file($tmpPath, $logo_newname);
                    }
                endif;

                if (empty($content)):
                    $error = 1;
                    $errorText = "Please write a blog";
                    $icon = "error";
                elseif (empty($name)):
                    $error = 1;
                    $errorText = "Write name";
                    $icon = "error";
                else:
                    // faqs column is pre-created by migrations

                    $conn->beginTransaction();
                    try {
                        $insert = $conn->prepare(
                            "INSERT INTO blogs SET blog_content=:content, blog_title=:name, blog_image=:logo, blog_created=:date, url=:url, blog_status=:status, meta_title=:meta_title, meta_description=:meta_description, meta_keywords=:meta_keywords, faqs=:faqs ",
                        );
                        $insert = $insert->execute([
                            "content" => $content,
                            "name" => $name,
                            "logo" => $logo_newname,
                            "date" => date("Y-m-d H:i:s"),
                            "url" => permalink($name),
                            "status" => $status,
                            "meta_title" => $meta_title,
                            "meta_description" => $meta_description,
                            "meta_keywords" => $meta_keywords,
                            "faqs" => $faqs_json,
                        ]);

                        if ($insert):
                            $post_id = $conn->lastInsertId();
                            foreach ($categories as $category_id) {
                                $insertCat = $conn->prepare(
                                    "INSERT INTO blog_post_categories SET post_id=:post_id, category_id=:category_id",
                                );
                                $insertCat->execute([
                                    "post_id" => $post_id,
                                    "category_id" => $category_id,
                                ]);
                            }
                            $conn->commit();
                            $success = 1;
                            $successText = "Transaction successful";
                            $referrer = site_url("admin/appearance/blog");
                        else:
                            $conn->rollBack();
                            if ($logo_newname && file_exists($logo_newname)) {
                                unlink($logo_newname);
                            }
                            $error = 1;
                            $errorText = "Operation failed";
                        endif;
                    } catch (Exception $e) {
                        $conn->rollBack();
                        if ($logo_newname && file_exists($logo_newname)) {
                            unlink($logo_newname);
                        }
                        $error = 1;
                        $errorText = "Operation failed";
                    }
                endif;
            endif;

            $page = 1;
            if (isset($_GET["page"]) && is_numeric($_GET["page"])) {
                $page = intval($_GET["page"]);
            }
            $perPage = 10;
            $total = $conn->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
            $posts = $conn->prepare(
                "SELECT * FROM blogs ORDER BY blog_created DESC LIMIT :offset, :limit",
            );
            $posts->bindValue(
                ":offset",
                ($page - 1) * $perPage,
                PDO::PARAM_INT,
            );
            $posts->bindValue(":limit", $perPage, PDO::PARAM_INT);
            $posts->execute();
            $postList = $posts->fetchAll(PDO::FETCH_ASSOC);

            $all_categories = $conn
                ->query("SELECT * FROM blog_categories ORDER BY name ASC")
                ->fetchAll(PDO::FETCH_ASSOC);
        elseif (route(3) == "delete-image"):
            validateBlogCsrf();
            $id = route(4);
            $post = $conn->prepare("SELECT * FROM blogs WHERE id=:id");
            $post->execute(["id" => $id]);
            $post = $post->fetch(PDO::FETCH_ASSOC);

            if ($post):
                if (file_exists($post["blog_image"])):
                    unlink($post["blog_image"]);
                endif;
                $update = $conn->prepare(
                    "UPDATE blogs SET blog_image=:image WHERE id=:id ",
                );
                $update->execute(["image" => "", "id" => $id]);
            endif;

            header("Location:" . site_url("admin/appearance/blog/edit/" . $id));
            exit();
        elseif (route(3) == "delete"):
            validateBlogCsrf();
            $id = route(4);
            if (!countRow(["table" => "blogs", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select a valid blog post";
            else:
                $conn->beginTransaction();
                try {
                    $delPostQuery = $conn->prepare(
                        "SELECT blog_image FROM blogs WHERE id=:id",
                    );
                    $delPostQuery->execute(["id" => $id]);
                    $delPostItem = $delPostQuery->fetch(PDO::FETCH_ASSOC);

                    $deleteCatRel = $conn->prepare(
                        "DELETE FROM blog_post_categories WHERE post_id=:id",
                    );
                    $deleteCatRel->execute(["id" => $id]);

                    $delete = $conn->prepare("DELETE FROM blogs WHERE id=:id ");
                    $delete->execute(["id" => $id]);

                    $conn->commit();

                    if (
                        $delPostItem &&
                        $delPostItem["blog_image"] &&
                        file_exists($delPostItem["blog_image"])
                    ) {
                        unlink($delPostItem["blog_image"]);
                    }

                    if ($delete):
                        $success = 1;
                        $icon = "success";
                        $successText = "Transaction successful";
                        $referrer = site_url("admin/appearance/blog");
                    else:
                        $error = 1;
                        $icon = "error";
                        $errorText = "Operation failed";
                    endif;
                } catch (Exception $e) {
                    $conn->rollBack();
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                }
            endif;
            header("Location:" . site_url("admin/appearance/blog"));
            exit();
        else:
            if (route(3) != "categories") {
                header("Location:" . site_url("admin/appearance/blog"));
            }
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/appearance/blog"));
    endif;
elseif (route(2) == "themes"):
    $titleAdmin = "Themes";
    $access = $user["access"]["themes"];

    // Generate CSRF token for theme operations
    if (empty($_SESSION["themes_csrf_token"])) {
        $_SESSION["themes_csrf_token"] = bin2hex(random_bytes(32));
    }
    $themesCsrfToken = $_SESSION["themes_csrf_token"];

    function validateThemesCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["themes_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/themes"));
            exit();
        }
    }

    if ($access):
        if (
            route(3) == "active" &&
            countRow([
                "table" => "themes",
                "where" => ["theme_dirname" => route(4)],
            ])
        ):
            validateThemesCsrf();
            $update = $conn->prepare(
                "UPDATE settings SET site_theme=:theme WHERE id=:id ",
            );
            $update->execute(["id" => 1, "theme" => route(4)]);

            unset($_SESSION["theme"]);

            header("Location:" . site_url("admin/appearance/themes"));
            exit();
        elseif (
            route(3) &&
            countRow([
                "table" => "themes",
                "where" => ["theme_dirname" => route(3)],
            ])
        ):
            if (route(4) !== "builder" && empty($_GET["file"])) {
                header("Location: " . site_url("admin/appearance/themes"));
                exit();
            }

            $theme = $conn->prepare(
                "SELECT * FROM themes WHERE theme_dirname=:name",
            );
            $theme->execute(["name" => route(3)]);
            $theme = $theme->fetch(PDO::FETCH_ASSOC);

            if (route(4) == "builder") {
                require_once __DIR__ . "/../../lib/theme_builder_pages.php";
                require_once __DIR__ . "/../../lib/theme_builder_blocks.php";
                require_once __DIR__ .
                    "/../../lib/theme_builder_base_nodes.php";
                require_once __DIR__ . "/../../lib/theme_builder_validator.php";
                require_once __DIR__ . "/../../lib/theme_builder_schema.php";
                require_once __DIR__ . "/../../lib/theme_builder_migrator.php";
                require_once __DIR__ . "/../../lib/layout_renderer.php";
                require_once __DIR__ . "/../../lib/theme_builder_http.php";
                require_once __DIR__ .
                    "/../../lib/theme_builder_html_sanitizer.php";

                if (!function_exists("themeBuilderFallbackBlockData")) {
                    function themeBuilderFallbackBlockData(
                        string $blockType,
                    ): array {
                        return [
                            "type" => $blockType,
                            "items" => [],
                            "fallback" => true,
                        ];
                    }
                }

                $builderThemeName = route(3);
                $requestedBuilderPage = $_GET["page"] ?? "dashboard";
                $builderPageSlug = themeBuilderResolvePageSlug(
                    $requestedBuilderPage,
                );

                if ($builderPageSlug === null && $requestedBuilderPage !== "") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    http_response_code(400);
                    header("Content-Type: application/json; charset=utf-8");
                    echo json_encode([
                        "success" => false,
                        "code" => "PAGE_INVALID",
                        "message" => "Unknown builder page.",
                    ]);
                    exit();
                }

                if ($builderPageSlug === null) {
                    $builderPageSlug = "dashboard";
                }
                $builderAction = route(5);

                // Comprehensive audit Step 24: every state-changing builder
                // endpoint is POST-only. A GET must never mutate drafts,
                // settings or assets (verified by the integration suite).
                $builderMutationActions = [
                    "save",
                    "publish",
                    "revert",
                    "restore-version",
                    "upload-image",
                    "theme-settings-save",
                    "theme-settings-publish",
                    "theme-settings-revert",
                    "save-branding",
                    "preview-link",
                ];
                if (
                    in_array($builderAction, $builderMutationActions, true) &&
                    ($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                ) {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    http_response_code(405);
                    header("Allow: POST");
                    header("Content-Type: application/json; charset=utf-8");
                    echo json_encode([
                        "success" => false,
                        "code" => "METHOD_NOT_ALLOWED",
                        "message" => "Use POST for this builder action.",
                    ]);
                    exit();
                }

                if (!$builderAction) {
                    try {
                        $builderSchemaStatus = themeBuilderSchemaStatus($conn);
                    } catch (Throwable $schemaError) {
                        $builderSchemaStatus = [
                            "ready" => false,
                            "version" => 0,
                            "missing" => ["(schema check failed: " . $schemaError->getMessage() . ")"],
                        ];
                    }
                    if (!$builderSchemaStatus["ready"]) { ?><!DOCTYPE html>
                        <html lang="en">
                        <head>
                          <meta charset="utf-8">
                          <meta name="viewport" content="width=device-width, initial-scale=1">
                          <title>Migration Required — RoyalPanel</title>
                          <style>
                            body { font-family: system-ui, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; background: #0f172a; color: #e2e8f0; }
                            .card { max-width: 520px; padding: 40px; background: #1e293b; border-radius: 12px; border: 1px solid #334155; }
                            h1 { font-size: 20px; margin: 0 0 12px; }
                            p { color: #94a3b8; font-size: 14px; line-height: 1.6; }
                            code { background: #334155; padding: 2px 6px; border-radius: 4px; font-size: 13px; }
                            ul { padding-left: 18px; }
                            li { color: #94a3b8; font-size: 13px; }
                          </style>
                        </head>
                        <body>
                          <div class="card">
                            <h1>Theme Builder Migration Required</h1>
                            <p>Database migration version <?= htmlspecialchars((string) THEME_BUILDER_SCHEMA_VERSION, ENT_QUOTES, "UTF-8") ?> must be applied before the theme builder can load.</p>
                            <p><strong>Missing tables:</strong></p>
                            <ul>
                              <?php foreach (
                                  $builderSchemaStatus["missing"]
                                  as $missingTable
                              ): ?>
                                <li><code><?= htmlspecialchars(
                                    $missingTable,
                                ) ?></code></li>
                              <?php endforeach; ?>
                            </ul>
                            <p>Run <code>core/module/admin/migrations/20260609_theme_builder_v7.sql</code> against your database, then reload this page.</p>
                          </div>
                        </body>
                        </html><?php exit();}
                    // Optional preview snapshot availability (Step 5-F):
                    // reported to the boot payload without joining the
                    // global schemaReady blocking gate.
                    $builderPreviewSnapshotStatus = null;
                    if (function_exists("themeBuilderPreviewSnapshotStatus")) {
                        try {
                            $builderPreviewSnapshotStatus =
                                themeBuilderPreviewSnapshotStatus($conn);
                        } catch (Throwable $snapshotStatusError) {
                            $builderPreviewSnapshotStatus = null;
                        }
                    }
                    include admin_view("appearance/themes-builder");
                    exit();
                }
                if ($builderAction == "csrf") {
                    if (empty($_SESSION["csrf_token"])) {
                        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "token" => $_SESSION["csrf_token"],
                    ]);
                }

                if ($builderAction == "preview") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");

                    $templateFile = themeBuilderTemplateForPage(
                        $builderPageSlug,
                    );

                    $guestPreviewPages = [
                        "login",
                        "signup",
                        "resetpassword",
                        "verify",
                    ];

                    $requestedAudience = $_GET["audience"] ?? "";
                    if (
                        in_array($builderPageSlug, ["header", "footer"], true) &&
                        in_array($requestedAudience, ["auth", "guest"], true)
                    ) {
                        $previewMode = $requestedAudience;
                    } else {
                        $previewMode = in_array(
                            $builderPageSlug,
                            $guestPreviewPages,
                            true,
                        )
                            ? "guest"
                            : "auth";
                    }
                    $templatePath =
                        "core/temp/client/" .
                        $builderThemeName .
                        "/" .
                        $templateFile;

                    if (!file_exists($templatePath)) {
                        while (ob_get_level() > 0) {
                            ob_end_clean();
                        }
                        header("Content-Type: application/json; charset=utf-8");
                        http_response_code(404);
                        echo json_encode([
                            "success" => false,
                            "message" => "Template not found: " . $templateFile,
                        ]);
                        exit();
                    }

                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_data.php";
                    require_once __DIR__ . "/../../lib/theme_builder_preview_renderer.php";
                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_link.php";
                    require_once __DIR__ . "/../../lib/autoload.php";

                    try {
                        ob_start();
                        $loader = new \Twig\Loader\FilesystemLoader(
                            "core/temp/client/" . $builderThemeName,
                        );
                        $twig = new \Twig\Environment($loader, [
                            "autoescape" => false,
                        ]);

                        $previewExtraData = [];
                        if ($templateFile === "custom.twig") {
                            // Custom pages render from the pages DB row. Fetch
                            // only this page's own title/content (F02): a custom
                            // page must never reuse another page's data or be
                            // remapped to the dashboard.
                            try {
                                $customPageStmt = $conn->prepare(
                                    "SELECT page_name, page_content
                                     FROM pages WHERE page_get = :slug LIMIT 1",
                                );
                                $customPageStmt->execute([
                                    "slug" => $builderPageSlug,
                                ]);
                                $customPageRow = $customPageStmt->fetch(
                                    PDO::FETCH_ASSOC,
                                );
                            } catch (Throwable $e) {
                                $customPageRow = false;
                            }
                            if ($customPageRow) {
                                $customTitle = (string) (
                                    $customPageRow["page_name"] ?? ""
                                );
                                if ($customTitle !== "") {
                                    $previewExtraData["title"] = $customTitle;
                                }
                                $customContent = (string) (
                                    $customPageRow["page_content"] ?? ""
                                );
                                if (trim($customContent) !== "") {
                                    $previewExtraData["contentText"] = $customContent;
                                }
                            }
                        }

                        // Base-template semantics: the editor separately
                        // applies the loaded draft after import, so the pane
                        // renders the template without a saved layout.
                        $pane = themeBuilderRenderPreviewPane(
                            $twig,
                            $builderThemeName,
                            $builderPageSlug,
                            $previewMode,
                            null,
                            "",
                            $previewExtraData,
                        );
                        $strayOutput = ob_get_clean();
                        if (!empty($strayOutput)) {
                            error_log(
                                "[builder] Stray output during template render for " .
                                    $templateFile .
                                    ": " .
                                    substr($strayOutput, 0, 200),
                            );
                        }

                        while (ob_get_level() > 0) {
                            ob_end_clean();
                        }
                        header("Content-Type: application/json; charset=utf-8");
                        echo json_encode([
                            "success" => true,
                            "html" => $pane["html"],
                            "css" => $pane["css"],
                            "assets" => $pane["assets"],
                            "body_class" => $pane["body_class"],
                            "page" => $builderPageSlug,
                            "theme" => $builderThemeName,
                            "previewMode" => $pane["audience"],
                            "audience" => $pane["audience"],
                        ]);
                    } catch (Throwable $e) {
                        while (ob_get_level() > 0) {
                            ob_end_clean();
                        }
                        error_log(
                            "[builder:preview] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        http_response_code(500);
                        header("Content-Type: application/json; charset=utf-8");
                        echo json_encode([
                            "success" => false,
                            "code" => "PREVIEW_RENDER_FAILED",
                            "message" =>
                                "The page preview could not be rendered.",
                        ]);
                        exit();
                    }
                    exit();
                }

                try {
                    $builderSchemaStatus = themeBuilderSchemaStatus($conn);
                } catch (Throwable $schemaError) {
                    $builderSchemaStatus = [
                        "ready" => false,
                        "version" => 0,
                        "missing" => ["(schema check failed: " . $schemaError->getMessage() . ")"],
                    ];
                }
                if (!$builderSchemaStatus["ready"]) {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    http_response_code(503);
                    header("Content-Type: application/json; charset=utf-8");
                    echo json_encode([
                        "success" => false,
                        "code" => "BUILDER_MIGRATION_REQUIRED",
                        "message" =>
                            "Theme Builder database migration is required. Run the latest migration SQL.",
                        "missing" => $builderSchemaStatus["missing"],
                        "current_version" => $builderSchemaStatus["version"],
                    ]);
                    exit();
                }

                if ($builderAction == "block-data") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $blockType = preg_replace(
                        "/[^a-zA-Z0-9_-]/",
                        "",
                        $_GET["type"] ?? "",
                    );

                    $blockData = [];

                    try {
                        switch ($blockType) {
                            case "balance-widget":
                                $blockData = [
                                    "balance" => "0.00",
                                    "currency" => '$',
                                ];
                                break;

                            case "total-spent-card":
                                $blockData = [
                                    "spent" => "0.00",
                                    "currency" => '$',
                                    "period" => "All time",
                                ];
                                break;

                            case "active-orders-card":
                                $blockData = ["count" => 12];
                                break;

                            case "total-orders-card":
                                $blockData = ["count" => 248];
                                break;

                            case "recent-orders-table":
                                $blockData = [
                                    "items" => [
                                        [
                                            "order_id" => 10001,
                                            "service_name" =>
                                                "Instagram Followers",
                                            "link" =>
                                                "https://example.com/profile",
                                            "quantity" => 1000,
                                            "status" => "completed",
                                            "created_at" =>
                                                "2026-06-01 10:00:00",
                                        ],
                                        [
                                            "order_id" => 10002,
                                            "service_name" => "TikTok Views",
                                            "link" =>
                                                "https://example.com/video",
                                            "quantity" => 5000,
                                            "status" => "processing",
                                            "created_at" =>
                                                "2026-06-02 11:30:00",
                                        ],
                                    ],
                                ];
                                break;

                            case "services-preview":
                                $limit = max(
                                    1,
                                    min(50, (int) ($_GET["limit"] ?? 6)),
                                );
                                $stmt = $conn->prepare(
                                    "SELECT
                                                        s.service_id,
                                                        s.service_name,
                                                        s.service_price,
                                                        s.service_min,
                                                        s.service_max,
                                                        s.service_description,
                                                        COALESCE(c.category_name, 'Uncategorized') AS category_name
                                                     FROM services s
                                                     LEFT JOIN categories c ON c.category_id = s.category_id
                                                     WHERE s.service_type = 2
                                                     ORDER BY s.service_line ASC, s.service_id ASC
                                                     LIMIT :limit_value",
                                );
                                $stmt->bindValue(
                                    ":limit_value",
                                    $limit,
                                    PDO::PARAM_INT,
                                );
                                $stmt->execute();
                                $blockData = [
                                    "items" => $stmt->fetchAll(
                                        PDO::FETCH_ASSOC,
                                    ),
                                ];
                                break;

                            case "announcement-banner":
                                $row = $conn
                                    ->query(
                                        "SELECT news_title, news_content FROM news ORDER BY news_date DESC, id DESC LIMIT 1",
                                    )
                                    ->fetch(PDO::FETCH_ASSOC);
                                $blockData = [
                                    "heading" =>
                                        $row["news_title"] ??
                                        "🎉 Welcome to Our SMM Panel!",
                                    "body" =>
                                        $row["news_content"] ??
                                        "Get the best social media services.",
                                    "cta_text" => "Get Started",
                                    "cta_url" => "#",
                                ];
                                break;

                            case "faq-accordion":
                                // The legacy `faq` table does not exist in this
                                // schema; never query it. Use the shared
                                // fallback the storefront renderer also uses.
                                $blockData = [
                                    "items" => themeBuilderFallbackFaqItems(),
                                ];
                                break;

                            case "news-slider":
                                $stmt = $conn->query(
                                    "SELECT
                                    news_title,
                                    news_content,
                                    news_date,
                                    news_icon,
                                    action_text,
                                    action_link,
                                    action_style
                                FROM news
                                ORDER BY news_date DESC, id DESC
                                LIMIT 5",
                                );
                                $news = $stmt
                                    ? $stmt->fetchAll(PDO::FETCH_ASSOC)
                                    : [];
                                $blockData = ["items" => $news];
                                break;

                            default:
                                themeBuilderJsonError(
                                    "BLOCK_TYPE_UNKNOWN",
                                    "Unknown block type: " . $blockType,
                                    400,
                                );
                        }
                    } catch (PDOException $e) {
                        error_log(
                            "[builder:block-data] " .
                                $blockType .
                                " failed: " .
                                $e->getMessage(),
                        );
                        $blockData = themeBuilderFallbackBlockData($blockType);
                    }

                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    echo json_encode([
                        "success" => true,
                        "type" => $blockType,
                        "data" => $blockData,
                    ]);
                    exit();
                }

                $serializeBuilderLayoutRow = static function (
                    ?array $row,
                ): array {
                    if (!$row) {
                        return [
                            "layout" => null,
                            "status" => null,
                            "checksum" => null,
                            "version" => null,
                            "schema_version" => null,
                            "layout_mode" => null,
                            "updated_at" => null,
                            "published_at" => null,
                        ];
                    }

                    $layout = json_decode((string) $row["layout_json"], true);
                    if (
                        is_array($layout) &&
                        themeBuilderIsRuntimeLayoutSupported($layout)
                    ) {
                        try {
                            $layout = themeBuilderMigrateLayoutToCurrent(
                                $layout,
                            );
                        } catch (InvalidArgumentException $e) {
                            error_log(
                                "[builder] Layout migration failed: " .
                                    $e->getMessage(),
                            );
                        }
                    }
                    return [
                        "layout" => is_array($layout) ? $layout : null,
                        "status" => (string) $row["status"],
                        "checksum" => $row["checksum"] ?: null,
                        "version" => isset($row["version"])
                            ? (int) $row["version"]
                            : null,
                        "schema_version" => isset($row["schema_version"])
                            ? (int) $row["schema_version"]
                            : null,
                        "layout_mode" => $row["layout_mode"] ?: null,
                        "updated_at" => $row["updated_at"] ?: null,
                        "published_at" => $row["published_at"] ?: null,
                    ];
                };

                if (!function_exists("themeBuilderMockRendererData")) {
                    function themeBuilderMockRendererData(): array
                    {
                        return [
                            "user" => [
                                "auth" => 1,
                                "username" => "builder_preview",
                                "balance" => "0.00",
                                "currency" => "$",
                            ],
                            "site" => [],
                            "balance" => "0.00",
                            "currency" => "$",
                            "total_spent" => "0.00",
                            "active_orders" => 0,
                            "total_orders" => 0,
                        ];
                    }
                }

                if (!function_exists("themeBuilderReadPaneBrandRow")) {
                    function themeBuilderReadPaneBrandRow(
                        $conn,
                        string $theme,
                        string $status,
                    ): ?array {
                        try {
                            $stmt = $conn->prepare(
                                "SELECT color_vars_json, checksum, updated_at
                                 FROM theme_builder_theme_settings
                                 WHERE theme_name=:theme AND status=:status
                                 LIMIT 1",
                            );
                            $stmt->execute([
                                "theme" => $theme,
                                "status" => $status,
                            ]);
                            $row = $stmt->fetch(PDO::FETCH_ASSOC);
                            return $row === false ? null : $row;
                        } catch (Throwable $e) {
                            return null;
                        }
                    }
                }

                if (!function_exists("themeBuilderReadPaneBrand")) {
                    /**
                     * Decodes brand settings from a theme-settings row and
                     * returns the canonical checksum actually used for
                     * rendering. Mirrors Step 5's decision table so draft and
                     * published checksums compare like-for-like.
                     */
                    function themeBuilderReadPaneBrand(?array $row): array
                    {
                        if (!$row) {
                            return [
                                "color_vars" => [],
                                "checksum" => null,
                                "updated_at" => null,
                            ];
                        }
                        $colorVars = json_decode(
                            (string) ($row["color_vars_json"] ?? ""),
                            true,
                        );
                        if (!is_array($colorVars)) {
                            $colorVars = [];
                        }
                        $checksum = null;
                        if ($colorVars) {
                            try {
                                $checksum = hash(
                                    "sha256",
                                    json_encode(
                                        themeBuilderCanonicalize($colorVars),
                                        JSON_UNESCAPED_SLASHES |
                                            JSON_UNESCAPED_UNICODE |
                                            JSON_THROW_ON_ERROR,
                                    ),
                                );
                            } catch (Throwable $e) {
                                $checksum = null;
                            }
                        }
                        if ($checksum === null) {
                            $stored = (string) ($row["checksum"] ?? "");
                            $checksum =
                                $stored !== "" ? $stored : null;
                        }
                        return [
                            "color_vars" => $colorVars,
                            "checksum" => $checksum,
                            "updated_at" => $row["updated_at"] ?? null,
                        ];
                    }
                }

                if (!function_exists("themeBuilderPaneBrandCss")) {
                    function themeBuilderPaneBrandCss(array $colorVars): string
                    {
                        if (!$colorVars) {
                            return "";
                        }
                        $css = "";
                        if (function_exists("renderBuilderThemeColorCss")) {
                            $css .= renderBuilderThemeColorCss($colorVars);
                        }
                        if (function_exists("renderBuilderThemeStyleExtras")) {
                            $css .=
                                "\n" .
                                renderBuilderThemeStyleExtras($colorVars);
                        }
                        return trim($css);
                    }
                }

                if (!function_exists("themeBuilderLoadPreviewPaneRows")) {
                    /**
                     * Loads saved draft/published layout rows and brand rows
                     * for one page. Returns migrated layouts plus canonical
                     * checksums; brand CSS is ready for the pane renderer.
                     */
                    function themeBuilderLoadPreviewPaneRows(
                        $conn,
                        string $theme,
                        string $page,
                    ): array {
                        $fetchLayout = function (string $status) use (
                            $conn,
                            $theme,
                            $page,
                        ): array {
                            try {
                                $stmt = $conn->prepare(
                                    "SELECT layout_json, checksum
                                     FROM theme_layouts
                                     WHERE theme_name=:theme
                                       AND page_slug=:page
                                       AND status=:status
                                     ORDER BY updated_at DESC, id DESC
                                     LIMIT 1",
                                );
                                $stmt->execute([
                                    "theme" => $theme,
                                    "page" => $page,
                                    "status" => $status,
                                ]);
                                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                            } catch (Throwable $e) {
                                return [
                                    "layout" => null,
                                    "checksum" => null,
                                    "updated_at" => null,
                                ];
                            }
                            if ($row === false) {
                                return [
                                    "layout" => null,
                                    "checksum" => null,
                                    "updated_at" => null,
                                ];
                            }
                            $json = (string) ($row["layout_json"] ?? "");
                            $layout = null;
                            if (trim($json) !== "") {
                                $decoded = json_decode($json, true);
                                if (is_array($decoded)) {
                                    if (
                                        themeBuilderIsRuntimeLayoutSupported(
                                            $decoded,
                                        ) &&
                                        function_exists(
                                            "themeBuilderMigrateLayoutToCurrent",
                                        )
                                    ) {
                                        try {
                                            $migrated = themeBuilderMigrateLayoutToCurrent(
                                                $decoded,
                                            );
                                            if (is_array($migrated)) {
                                                $decoded = $migrated;
                                            }
                                        } catch (Throwable $e) {
                                            // Preview the stored layout as-is.
                                        }
                                    }
                                    $layout = $decoded;
                                }
                            }
                            $checksum = null;
                            if (is_array($layout)) {
                                try {
                                    $checksum = themeBuilderLayoutChecksum(
                                        $layout,
                                    );
                                } catch (Throwable $e) {
                                    $checksum = null;
                                }
                            }
                            if ($checksum === null) {
                                $stored = (string) ($row["checksum"] ?? "");
                                $checksum =
                                    $stored !== "" ? $stored : null;
                            }
                            return [
                                "layout" => $layout,
                                "checksum" => $checksum,
                                "updated_at" => null,
                            ];
                        };

                        $draft = $fetchLayout("draft");
                        $published = $fetchLayout("published");
                        $brandDraft = themeBuilderReadPaneBrand(
                            themeBuilderReadPaneBrandRow(
                                $conn,
                                $theme,
                                "draft",
                            ),
                        );
                        $brandPublished = themeBuilderReadPaneBrand(
                            themeBuilderReadPaneBrandRow(
                                $conn,
                                $theme,
                                "published",
                            ),
                        );
                        return [
                            "draft" => $draft,
                            "published" => $published,
                            "brand_draft" => $brandDraft,
                            "brand_published" => $brandPublished,
                        ];
                    }
                }

                if ($builderAction == "load") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    try {
                        $stmt = $conn->prepare(
                            "SELECT * FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $row = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$row) {
                            $stmt = $conn->prepare(
                                "SELECT * FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='published' LIMIT 1",
                            );
                            $stmt->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                            ]);
                            $row = $stmt->fetch(PDO::FETCH_ASSOC);
                        }

                        echo json_encode([
                            "success" => true,
                            "data" => $serializeBuilderLayoutRow($row ?: null),
                        ]);
                    } catch (PDOException $e) {
                        error_log(
                            "[builder:load] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "LOAD_FAILED",
                            "The saved layout could not be loaded.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "save") {
                    $input = themeBuilderReadJsonBody();
                    themeBuilderRequireCsrf($input);

                    $expectedChecksum = $input["expected_checksum"] ?? null;
                    unset($input["expected_checksum"], $input["_csrf"]);
                    try {
                        $input = themeBuilderMigrateLayoutToCurrent($input);
                    } catch (InvalidArgumentException $e) {
                        themeBuilderJsonError(
                            "LAYOUT_MIGRATION_FAILED",
                            "The saved layout could not be normalized.",
                            422,
                        );
                    }

                    $validation = themeBuilderValidateLayout(
                        $input,
                        $builderThemeName,
                        $builderPageSlug,
                    );

                    if (!$validation["valid"]) {
                        themeBuilderJsonError(
                            "LAYOUT_INVALID",
                            "The layout contains changes that cannot be published safely.",
                            422,
                            [
                                "errors" => $validation["errors"],
                                "warnings" => $validation["warnings"],
                            ],
                        );
                    }

                    $checksum = themeBuilderLayoutChecksum($input);
                    $validationJson = json_encode(
                        $validation,
                        JSON_UNESCAPED_SLASHES,
                    );

                    try {
                        $layoutCss = renderBuilderLayoutCss($input);
                        renderBuilderSectionFragments(
                            $input,
                            themeBuilderMockRendererData(),
                            null,
                            true,
                        );
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "RENDER_FAILED",
                            "Layout rendering validation failed.",
                            422,
                        );
                    }

                    $layoutJson = json_encode(
                        $input,
                        JSON_UNESCAPED_SLASHES |
                            JSON_UNESCAPED_UNICODE |
                            JSON_THROW_ON_ERROR,
                    );

                    $maxJsonSize = 1048576;
                    if (strlen($layoutJson) > $maxJsonSize) {
                        themeBuilderJsonError(
                            "LAYOUT_TOO_LARGE",
                            "Layout data exceeds 1MB limit. Reduce the number of components.",
                            413,
                        );
                    }

                    $maxCssSize = 524288;
                    if (strlen($layoutCss) > $maxCssSize) {
                        themeBuilderJsonError(
                            "CSS_TOO_LARGE",
                            "Layout CSS exceeds 512KB limit.",
                            413,
                        );
                    }

                    $transactionStarted = false;
                    try {
                        $conn->beginTransaction();
                        $transactionStarted = true;

                        $stmt = $conn->prepare(
                            "SELECT id, checksum FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1 FOR UPDATE",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                        if ($existing) {
                            if ($expectedChecksum === null) {
                                $conn->rollBack();
                                $transactionStarted = false;
                                themeBuilderJsonError(
                                    "DRAFT_CHECKSUM_REQUIRED",
                                    "Expected checksum is required when a draft exists.",
                                    409,
                                );
                            }
                            if (
                                !hash_equals(
                                    (string) $existing["checksum"],
                                    (string) $expectedChecksum,
                                )
                            ) {
                                $conn->rollBack();
                                $transactionStarted = false;
                                themeBuilderJsonError(
                                    "DRAFT_CHANGED",
                                    "The saved draft changed before save. Reload and retry.",
                                    409,
                                    [
                                        "current_checksum" =>
                                            $existing["checksum"],
                                    ],
                                );
                            }

                            $update = $conn->prepare(
                                "UPDATE theme_layouts SET
                                    layout_json=:json,
                                    layout_html=NULL,
                                    layout_css=:css,
                                    checksum=:checksum,
                                    validation_json=:validation_json,
                                    updated_at=NOW()
                                WHERE id=:id",
                            );
                            $update->execute([
                                "json" => $layoutJson,
                                "css" => $layoutCss,
                                "checksum" => $checksum,
                                "validation_json" => $validationJson,
                                "id" => $existing["id"],
                            ]);
                        } else {
                            if ($expectedChecksum !== null) {
                                $conn->rollBack();
                                $transactionStarted = false;
                                themeBuilderJsonError(
                                    "DRAFT_CHECKSUM_MISMATCH",
                                    "Expected checksum provided but no draft exists.",
                                    409,
                                );
                            }

                            $insert = $conn->prepare(
                                "INSERT INTO theme_layouts
                                    (theme_name, page_slug, layout_json, layout_html, layout_css, checksum, validation_json, status, updated_at)
                                VALUES
                                    (:theme, :page, :json, NULL, :css, :checksum, :validation_json, 'draft', NOW())",
                            );
                            $insert->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                                "json" => $layoutJson,
                                "css" => $layoutCss,
                                "checksum" => $checksum,
                                "validation_json" => $validationJson,
                            ]);
                        }

                        $conn->commit();
                        $transactionStarted = false;

                        themeBuilderJsonResponse([
                            "success" => true,
                            "message" => "Draft saved",
                            "checksum" => $checksum,
                            "component_count" => $validation["component_count"],
                            "warnings" => $validation["warnings"],
                        ]);
                    } catch (Throwable $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log(
                            "[builder:save] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "SAVE_FAILED",
                            "The draft could not be saved due to a server error.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "validate") {
                    $input = themeBuilderReadJsonBody();
                    themeBuilderRequireCsrf($input);
                    unset($input["_csrf"]);

                    $validation = themeBuilderValidateLayout(
                        $input,
                        $builderThemeName,
                        $builderPageSlug,
                    );
                    if (!$validation["valid"]) {
                        themeBuilderJsonError(
                            "LAYOUT_INVALID",
                            "Layout validation failed.",
                            422,
                            [
                                "errors" => $validation["errors"],
                                "warnings" => $validation["warnings"],
                            ],
                        );
                    }

                    try {
                        renderBuilderSectionFragments(
                            $input,
                            themeBuilderMockRendererData(),
                            null,
                            true,
                        );
                        themeBuilderJsonResponse([
                            "success" => true,
                            "warnings" => $validation["warnings"],
                        ]);
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:validate] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "RENDER_FAILED",
                            "Layout rendering validation failed.",
                            422,
                        );
                    }
                    exit();
                } elseif ($builderAction == "status") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    try {
                        $stmt = $conn->prepare(
                            "SELECT version, checksum, updated_at FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $draft = $stmt->fetch(PDO::FETCH_ASSOC);

                        $stmt = $conn->prepare(
                            "SELECT version, checksum, published_at FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='published' LIMIT 1",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $published = $stmt->fetch(PDO::FETCH_ASSOC);

                        echo json_encode([
                            "success" => true,
                            "draft" => [
                                "exists" => !empty($draft),
                                "checksum" => $draft
                                    ? $draft["checksum"]
                                    : null,
                                "updated_at" => $draft
                                    ? $draft["updated_at"]
                                    : null,
                            ],
                            "published" => [
                                "exists" => !empty($published),
                                "checksum" => $published
                                    ? $published["checksum"]
                                    : null,
                                "version" => $published
                                    ? (int) $published["version"]
                                    : null,
                                "published_at" => $published
                                    ? $published["published_at"]
                                    : null,
                            ],
                        ]);
                    } catch (PDOException $e) {
                        error_log(
                            "[builder:status] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "STATUS_FAILED",
                            "The page status could not be read.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "publish") {
                    $rawInput = file_get_contents("php://input");
                    $csrfHeader =
                        $_SERVER["HTTP_X_CSRF_TOKEN"] ??
                        ($_SERVER["HTTP_X_CSRF"] ?? "");
                    if (empty($csrfHeader)) {
                        $inputData = json_decode($rawInput, true);
                        $csrfHeader = $inputData["_csrf"] ?? "";
                    }
                    if (
                        empty($csrfHeader) ||
                        !is_string($csrfHeader) ||
                        !hash_equals(
                            (string) ($_SESSION["csrf_token"] ?? ""),
                            (string) $csrfHeader
                        )
                    ) {
                        themeBuilderJsonError(
                            "CSRF_INVALID",
                            "Your session token expired. Refresh the page (F5) and try again.",
                            403,
                        );
                    }

                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");

                    $publishInput = json_decode($rawInput, true);
                    if (!is_array($publishInput)) {
                        $publishInput = [];
                    }
                    $expectedChecksum =
                        $publishInput["expected_checksum"] ?? null;

                    if (
                        !is_string($expectedChecksum) ||
                        !preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)
                    ) {
                        themeBuilderJsonError(
                            "INVALID_CHECKSUM",
                            "Expected checksum is missing or invalid.",
                            400,
                        );
                    }

                    $publishLockName =
                        "theme_builder_publish:" .
                        hash(
                            "sha256",
                            $builderThemeName . ":" . $builderPageSlug,
                        );

                    $lockStmt = $conn->prepare(
                        "SELECT GET_LOCK(:lock_name, 10)",
                    );
                    $lockStmt->execute(["lock_name" => $publishLockName]);
                    if ((int) $lockStmt->fetchColumn() !== 1) {
                        http_response_code(423);
                        echo json_encode([
                            "success" => false,
                            "code" => "PUBLISH_LOCKED",
                            "message" =>
                                "This page is already being published. Retry in a few seconds.",
                        ]);
                        exit();
                    }

                    $conn->beginTransaction();

                    // Releases the named publish lock and terminates the
                    // request. Needed because exit() inside a try{} block
                    // does NOT run the finally{} clause in PHP, which would
                    // otherwise leak the MySQL lock on every validation error.
                    $publishFail = function (
                        int $status,
                        array $payload,
                    ) use ($conn, $publishLockName): void {
                        if ($conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        try {
                            $releaseStmt = $conn->prepare(
                                "SELECT RELEASE_LOCK(:lock_name)",
                            );
                            $releaseStmt->execute([
                                "lock_name" => $publishLockName,
                            ]);
                        } catch (Throwable $releaseError) {
                            error_log(
                                "[builder:publish] lock release failed: " .
                                    $releaseError->getMessage(),
                            );
                        }
                        http_response_code($status);
                        echo json_encode($payload);
                        exit();
                    };
                    try {
                        $draftStmt = $conn->prepare(
                            "SELECT * FROM theme_layouts
                             WHERE theme_name=:theme AND page_slug=:page AND status='draft'
                             LIMIT 1 FOR UPDATE",
                        );
                        $draftStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $draft = $draftStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$draft) {
                            $publishFail(404, [
                                "success" => false,
                                "code" => "NO_DRAFT",
                                "message" =>
                                    "No saved draft exists for this page.",
                            ]);
                        }

                        if (
                            !hash_equals(
                                (string) $draft["checksum"],
                                (string) $expectedChecksum,
                            )
                        ) {
                            $publishFail(409, [
                                "success" => false,
                                "code" => "DRAFT_CHANGED",
                                "message" =>
                                    "The saved draft changed before publish. Save again and retry.",
                            ]);
                        }

                        $draftLayout = json_decode(
                            (string) $draft["layout_json"],
                            true,
                        );
                        $publishValidation = is_array($draftLayout)
                            ? themeBuilderValidateLayout(
                                $draftLayout,
                                $builderThemeName,
                                $builderPageSlug,
                            )
                            : [
                                "valid" => false,
                                "errors" => [
                                    [
                                        "code" => "JSON_INVALID",
                                        "path" => "layout_json",
                                        "message" =>
                                            "The saved draft JSON is invalid.",
                                    ],
                                ],
                            ];

                        if (!$publishValidation["valid"]) {
                            $publishFail(422, [
                                "success" => false,
                                "code" => "LAYOUT_INVALID",
                                "message" =>
                                    "The saved draft failed publish validation.",
                                "errors" => $publishValidation["errors"],
                            ]);
                        }

                        try {
                            renderBuilderSectionFragments(
                                $draftLayout,
                                themeBuilderMockRendererData(),
                                null,
                                true,
                            );
                        } catch (Throwable $e) {
                            error_log(
                                "[builder:publish] render validation failed: " .
                                    $e->getMessage(),
                            );
                            $publishFail(422, [
                                "success" => false,
                                "code" => "RENDER_FAILED",
                                "message" =>
                                    "Publish rendering validation failed. Please review the page and try again.",
                            ]);
                        }

                        $publishValidationJson = json_encode(
                            $publishValidation,
                            JSON_UNESCAPED_SLASHES,
                        );

                        $publishedStmt = $conn->prepare(
                            "SELECT * FROM theme_layouts
                             WHERE theme_name=:theme AND page_slug=:page AND status='published'
                             LIMIT 1 FOR UPDATE",
                        );
                        $publishedStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $published = $publishedStmt->fetch(PDO::FETCH_ASSOC);

                        // Publishing an unchanged draft is a no-op: keep the
                        // existing published version instead of creating a
                        // duplicate history row on every click.
                        if (
                            $published &&
                            hash_equals(
                                (string) $published["checksum"],
                                (string) $draft["checksum"],
                            ) &&
                            (string) $published["layout_json"] ===
                                (string) $draft["layout_json"]
                        ) {
                            if ($conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            try {
                                $releaseNoop = $conn->prepare(
                                    "SELECT RELEASE_LOCK(:lock_name)",
                                );
                                $releaseNoop->execute([
                                    "lock_name" => $publishLockName,
                                ]);
                            } catch (Throwable $releaseNoopError) {
                                error_log(
                                    "[builder:publish] lock release failed: " .
                                        $releaseNoopError->getMessage(),
                                );
                            }
                            themeBuilderJsonResponse([
                                "success" => true,
                                "message" => "Already live - nothing to publish",
                                "version" => (int) $published["version"],
                                "checksum" => $draft["checksum"],
                                "unchanged" => true,
                            ]);
                        }

                        $newVersion = $published
                            ? (int) $published["version"] + 1
                            : 1;

                        $historyStmt = $conn->prepare(
                            "SELECT version
                             FROM theme_layout_versions
                             WHERE theme_name=:theme AND page_slug=:page
                             ORDER BY version DESC
                             LIMIT 1
                             FOR UPDATE",
                        );
                        $historyStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $historyVersion =
                            (int) ($historyStmt->fetchColumn() ?: 0);
                        $publishedVersion = $published
                            ? (int) $published["version"]
                            : 0;
                        $newVersion =
                            max($historyVersion, $publishedVersion) + 1;
                        $publishedBy = isset($user["client_id"])
                            ? (int) $user["client_id"]
                            : null;

                        if ($published) {
                            $update = $conn->prepare(
                                "UPDATE theme_layouts SET
                                    layout_json=:json,
                                    layout_html=NULL,
                                    layout_css=:css,
                                    schema_version=:schema_version,
                                    layout_mode=:layout_mode,
                                    checksum=:checksum,
                                    validation_json=:validation_json,
                                    version=:version,
                                    published_by=:published_by,
                                    published_at=NOW()
                                 WHERE id=:id",
                            );
                            $update->execute([
                                "json" => $draft["layout_json"],
                                "css" => $draft["layout_css"],
                                "schema_version" => THEME_BUILDER_SCHEMA_VERSION,
                                "layout_mode" => THEME_BUILDER_MODE,
                                "checksum" => $draft["checksum"],
                                "validation_json" => $publishValidationJson,
                                "version" => $newVersion,
                                "published_by" => $publishedBy,
                                "id" => $published["id"],
                            ]);
                        } else {
                            $insert = $conn->prepare(
                                "INSERT INTO theme_layouts
                                    (theme_name, page_slug, schema_version, layout_mode,
                                     layout_json, layout_html, layout_css, checksum,
                                     validation_json, status, version, published_by, published_at)
                                 VALUES
                                    (:theme, :page, :schema_version, :layout_mode,
                                     :json, NULL, :css, :checksum,
                                     :validation_json, 'published', :version, :published_by, NOW())",
                            );
                            $insert->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                                "schema_version" => THEME_BUILDER_SCHEMA_VERSION,
                                "layout_mode" => THEME_BUILDER_MODE,
                                "json" => $draft["layout_json"],
                                "css" => $draft["layout_css"],
                                "checksum" => $draft["checksum"],
                                "validation_json" => $publishValidationJson,
                                "version" => $newVersion,
                                "published_by" => $publishedBy,
                            ]);
                        }

                        $history = $conn->prepare(
                            "INSERT INTO theme_layout_versions
                                (theme_name, page_slug, version, schema_version, layout_mode,
                                 layout_json, layout_html, layout_css, checksum,
                                 published_by, published_at)
                             VALUES
                                (:theme, :page, :version, :schema_version, :layout_mode,
                                 :json, NULL, :css, :checksum, :published_by, NOW())",
                        );
                        $history->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                            "version" => $newVersion,
                            "schema_version" => THEME_BUILDER_SCHEMA_VERSION,
                            "layout_mode" => THEME_BUILDER_MODE,
                            "json" => $draft["layout_json"],
                            "css" => $draft["layout_css"],
                            "checksum" => $draft["checksum"],
                            "published_by" => $publishedBy,
                        ]);

                        $conn->commit();

                        echo json_encode([
                            "success" => true,
                            "message" => "Published successfully",
                            "version" => $newVersion,
                            "checksum" => $draft["checksum"],
                        ]);
                    } catch (Throwable $e) {
                        if ($conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log("[builder:publish] " . $e->getMessage());
                        http_response_code(500);
                        echo json_encode([
                            "success" => false,
                            "code" => "PUBLISH_FAILED",
                            "message" => "The layout could not be published.",
                        ]);
                    } finally {
                        $releaseStmt = $conn->prepare(
                            "SELECT RELEASE_LOCK(:lock_name)",
                        );
                        $releaseStmt->execute([
                            "lock_name" => $publishLockName,
                        ]);
                    }
                    exit();
                } elseif ($builderAction == "revert") {
                    $input = [];
                    $rawBody = file_get_contents("php://input");
                    if ($rawBody) {
                        $input = json_decode($rawBody, true) ?? [];
                    }
                    themeBuilderRequireCsrf($input);

                    $transactionStarted = false;
                    try {
                        $conn->beginTransaction();
                        $transactionStarted = true;

                        $pubStmt = $conn->prepare(
                            "SELECT * FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='published' LIMIT 1 FOR UPDATE",
                        );
                        $pubStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $publishedRow = $pubStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$publishedRow) {
                            $conn->rollBack();
                            $transactionStarted = false;
                            themeBuilderJsonError(
                                "NO_PUBLISHED",
                                "No published layout exists to revert to.",
                                404,
                            );
                        }

                        $draftStmt = $conn->prepare(
                            "SELECT id FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1 FOR UPDATE",
                        );
                        $draftStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $draftRow = $draftStmt->fetch(PDO::FETCH_ASSOC);

                        if ($draftRow) {
                            $delStmt = $conn->prepare(
                                "DELETE FROM theme_layouts WHERE id=:id",
                            );
                            $delStmt->execute(["id" => $draftRow["id"]]);
                        }

                        $conn->commit();
                        $transactionStarted = false;

                        themeBuilderJsonResponse([
                            "success" => true,
                            "data" => $serializeBuilderLayoutRow($publishedRow),
                        ]);
                    } catch (Throwable $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log(
                            "[builder:revert] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "REVERT_FAILED",
                            "Could not revert to published layout.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "history") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    try {
                        $stmt = $conn->prepare(
                            "SELECT v.version, v.checksum, v.published_by, v.published_at,
                                    COALESCE(c.username, c.email, CONCAT('Admin #', v.published_by)) AS published_by_name
                             FROM theme_layout_versions v
                             LEFT JOIN clients c ON c.client_id = v.published_by
                             WHERE v.theme_name=:theme AND v.page_slug=:page
                             ORDER BY v.version DESC
                             LIMIT 50",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        echo json_encode([
                            "success" => true,
                            "items" => $stmt->fetchAll(PDO::FETCH_ASSOC),
                        ]);
                    } catch (PDOException $e) {
                        error_log(
                            "[builder:history] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "HISTORY_FAILED",
                            "The restore points could not be loaded.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "export") {
                    try {
                        $stmt = $conn->prepare(
                            "SELECT * FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                        ]);
                        $row = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$row) {
                            $stmt = $conn->prepare(
                                "SELECT * FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='published' LIMIT 1",
                            );
                            $stmt->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                            ]);
                            $row = $stmt->fetch(PDO::FETCH_ASSOC);
                        }

                        if (!$row) {
                            themeBuilderJsonError(
                                "NO_LAYOUT",
                                "No layout found for this page.",
                                404,
                            );
                        }

                        $layout = json_decode(
                            (string) $row["layout_json"],
                            true,
                            512,
                            JSON_THROW_ON_ERROR,
                        );
                        if (!is_array($layout)) {
                            themeBuilderJsonError(
                                "LAYOUT_INVALID",
                                "Invalid layout data.",
                                422,
                            );
                        }

                        $validation = themeBuilderValidateLayout(
                            $layout,
                            $builderThemeName,
                            $builderPageSlug,
                        );
                        if (!$validation["valid"]) {
                            themeBuilderJsonError(
                                "LAYOUT_INVALID",
                                "The layout failed validation.",
                                422,
                                ["errors" => $validation["errors"]],
                            );
                        }

                        $checksum = (string) $row["checksum"];
                        if (!preg_match('/^[a-f0-9]{64}$/', $checksum)) {
                            $checksum = themeBuilderLayoutChecksum($layout);
                        }

                        $css = renderBuilderLayoutCss($layout);
                        $fragments = renderBuilderSectionFragments(
                            $layout,
                            themeBuilderMockRendererData(),
                            null,
                            true,
                        );

                        themeBuilderJsonResponse([
                            "success" => true,
                            "format" => "theme-builder-layout-v7",
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                            "checksum" => $checksum,
                            "layout" => $layout,
                            "css" => $css,
                            "fragments" => $fragments,
                        ]);
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:export] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        http_response_code(500);
                        echo json_encode([
                            "success" => false,
                            "code" => "EXPORT_FAILED",
                            "message" =>
                                "The builder export could not be generated.",
                        ]);
                    }
                    exit();
                } elseif ($builderAction == "restore-version") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    try {
                        $rawInput = file_get_contents("php://input");
                        $input = json_decode($rawInput, true);

                        $csrfHeader =
                            $_SERVER["HTTP_X_CSRF_TOKEN"] ??
                            ($_SERVER["HTTP_X_CSRF"] ?? "");
                        if (empty($csrfHeader)) {
                            $csrfHeader = $input["_csrf"] ?? "";
                        }
                        if (
                            empty($csrfHeader) ||
                            !hash_equals(
                                (string) ($_SESSION["csrf_token"] ?? ""),
                                (string) $csrfHeader
                            )
                        ) {
                            http_response_code(403);
                            echo json_encode([
                                "success" => false,
                                "message" => "Invalid CSRF token.",
                            ]);
                            exit();
                        }

                        $version = filter_var(
                            $input["version"] ?? null,
                            FILTER_VALIDATE_INT,
                            ["options" => ["min_range" => 1]],
                        );
                        if (!$version) {
                            http_response_code(404);
                            echo json_encode([
                                "success" => false,
                                "message" => "Invalid or missing version.",
                            ]);
                            exit();
                        }

                        $stmt = $conn->prepare(
                            "SELECT * FROM theme_layout_versions WHERE theme_name=:theme AND page_slug=:page AND version=:version LIMIT 1",
                        );
                        $stmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                            "version" => $version,
                        ]);
                        $historyRow = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$historyRow) {
                            themeBuilderJsonError(
                                "VERSION_NOT_FOUND",
                                "Version not found.",
                                404,
                            );
                        }

                        $historicalLayout = json_decode(
                            (string) $historyRow["layout_json"],
                            true,
                            512,
                            JSON_THROW_ON_ERROR,
                        );

                        $historicalLayout = themeBuilderMigrateLayoutToCurrent(
                            $historicalLayout,
                        );

                        $validation = themeBuilderValidateLayout(
                            $historicalLayout,
                            $builderThemeName,
                            $builderPageSlug,
                        );
                        if (!$validation["valid"]) {
                            themeBuilderJsonError(
                                "HISTORICAL_LAYOUT_INVALID",
                                "Historical layout data is invalid and cannot be restored.",
                                422,
                            );
                        }

                        $restoredJson = json_encode(
                            $historicalLayout,
                            JSON_UNESCAPED_SLASHES |
                                JSON_UNESCAPED_UNICODE |
                                JSON_THROW_ON_ERROR,
                        );
                        $restoredCss = renderBuilderLayoutCss(
                            $historicalLayout,
                        );
                        $restoredChecksum = themeBuilderLayoutChecksum(
                            $historicalLayout,
                        );
                        $validationJson = json_encode(
                            $validation,
                            JSON_UNESCAPED_SLASHES |
                                JSON_UNESCAPED_UNICODE |
                                JSON_THROW_ON_ERROR,
                        );

                        // $input was already decoded from php://input at line 2661.
                        $expectedChecksum = $input["expected_checksum"] ?? null;

                        $transactionStarted = false;
                        try {
                            $conn->beginTransaction();
                            $transactionStarted = true;

                            $draftStmt = $conn->prepare(
                                "SELECT id, checksum FROM theme_layouts WHERE theme_name=:theme AND page_slug=:page AND status='draft' LIMIT 1 FOR UPDATE",
                            );
                            $draftStmt->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                            ]);
                            $existingDraft = $draftStmt->fetch(
                                PDO::FETCH_ASSOC,
                            );

                            if ($existingDraft) {
                                if (
                                    $expectedChecksum === null ||
                                    !hash_equals(
                                        (string) $existingDraft["checksum"],
                                        (string) $expectedChecksum,
                                    )
                                ) {
                                    $conn->rollBack();
                                    $transactionStarted = false;
                                    themeBuilderJsonError(
                                        "DRAFT_CHANGED",
                                        "The current draft changed before restore.",
                                        409,
                                        [
                                            "current_checksum" =>
                                                $existingDraft["checksum"],
                                        ],
                                    );
                                }
                            }

                            renderBuilderSectionFragments(
                                $historicalLayout,
                                themeBuilderMockRendererData(),
                                null,
                                true,
                            );

                            $upsert = $conn->prepare(
                                "INSERT INTO theme_layouts
                                    (theme_name, page_slug, layout_json, layout_html, layout_css, checksum, validation_json, status, updated_at)
                                 VALUES
                                    (:theme, :page, :layout_json, NULL, :layout_css, :checksum, :validation_json, 'draft', NOW())
                                 ON DUPLICATE KEY UPDATE
                                    layout_json=VALUES(layout_json),
                                    layout_html=NULL,
                                    layout_css=VALUES(layout_css),
                                    checksum=VALUES(checksum),
                                    validation_json=VALUES(validation_json),
                                    updated_at=NOW()",
                            );
                            $upsert->execute([
                                "theme" => $builderThemeName,
                                "page" => $builderPageSlug,
                                "layout_json" => $restoredJson,
                                "layout_css" => $restoredCss,
                                "checksum" => $restoredChecksum,
                                "validation_json" => $validationJson,
                            ]);

                            $conn->commit();
                            $transactionStarted = false;

                            themeBuilderJsonResponse([
                                "success" => true,
                                "message" =>
                                    "Version " .
                                    $version .
                                    " restored to draft.",
                                "checksum" => $restoredChecksum,
                            ]);
                        } catch (Throwable $e) {
                            if ($transactionStarted && $conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            throw $e;
                        }
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:restore] {$builderThemeName}/{$builderPageSlug}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "RESTORE_FAILED",
                            "The version could not be restored.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "policy") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    echo json_encode([
                        "success" => true,
                        "data" => [
                            "block_policy" => themeBuilderBlockPolicyForPage(
                                $builderPageSlug,
                            ),
                            "base_nodes" => themeBuilderBaseNodesForPage(
                                $builderPageSlug,
                            ),
                        ],
                    ]);
                    exit();
                } elseif ($builderAction == "theme-settings-load") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");

                    $stmt = $conn->prepare(
                        "SELECT *
                         FROM theme_builder_theme_settings
                         WHERE theme_name=:theme
                           AND status IN ('draft', 'published')
                         ORDER BY CASE WHEN status = 'draft' THEN 0 ELSE 1 END
                         LIMIT 1",
                    );
                    $stmt->execute(["theme" => $builderThemeName]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);

                    $colorVars = [];
                    $source = "theme-settings";
                    if ($row) {
                        $decoded = json_decode(
                            (string) $row["color_vars_json"],
                            true,
                        );
                        if (is_array($decoded)) {
                            $colorVars = $decoded;
                        }
                    }

                    if (!$colorVars) {
                        $legacyStmt = $conn->prepare(
                            "SELECT layout_json
                             FROM theme_layouts
                             WHERE theme_name=:theme
                               AND status IN ('draft','published')
                             ORDER BY CASE WHEN status='draft' THEN 0 ELSE 1 END,
                                      updated_at DESC
                             LIMIT 1",
                        );
                        $legacyStmt->execute(["theme" => $builderThemeName]);
                        $legacyJson = $legacyStmt->fetchColumn();
                        if ($legacyJson) {
                            $legacyLayout = json_decode(
                                (string) $legacyJson,
                                true,
                            );
                            $legacyVars = $legacyLayout["bld-color-vars"] ?? [];
                            if (is_array($legacyVars)) {
                                foreach ($legacyVars as $name => $value) {
                                    if (
                                        in_array(
                                            $name,
                                            [
                                                "--smm-primary",
                                                "--smm-secondary",
                                                "--smm-accent",
                                                "--smm-surface",
                                                "--smm-bg",
                                                "--smm-text",
                                                "--smm-border",
                                            ],
                                            true,
                                        ) &&
                                        is_string($value) &&
                                        preg_match(
                                            '/^#[0-9a-fA-F]{6}$/',
                                            $value,
                                        )
                                    ) {
                                        $colorVars[$name] = $value;
                                    }
                                }
                            }
                        }
                        if ($colorVars) {
                            $source = "legacy-layout";
                        }
                    }

                    if (empty($colorVars)) {
                        $source = "defaults";
                    }

                    // Branding images live in the global settings row; the
                    // Brand drawer shows them next to the colour controls.
                    $branding = ["logo" => "", "favicon" => ""];
                    try {
                        $brandStmt = $conn->query(
                            "SELECT site_logo, favicon FROM settings WHERE id = 1 LIMIT 1",
                        );
                        $brandRow = $brandStmt
                            ? $brandStmt->fetch(PDO::FETCH_ASSOC)
                            : null;
                        if ($brandRow) {
                            $branding["logo"] = (string) ($brandRow["site_logo"] ?? "");
                            $branding["favicon"] = (string) ($brandRow["favicon"] ?? "");
                        }
                    } catch (Throwable $e) {
                        // Branding is optional; colours still load without it.
                    }

                    // Decide pending from the server, not from draft-row
                    // existence: a retained draft that is byte-identical to
                    // the published settings row is already live. This mirrors
                    // the pages has_unpublished_changes decision (Step 14).
                    $publishedSettingsChecksum = null;
                    try {
                        $pubStmt = $conn->prepare(
                            "SELECT checksum
                             FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='published'
                             LIMIT 1",
                        );
                        $pubStmt->execute(["theme" => $builderThemeName]);
                        $pubChk = $pubStmt->fetchColumn();
                        $publishedSettingsChecksum =
                            $pubChk === false ? null : (string) $pubChk;
                    } catch (Throwable $e) {
                        $publishedSettingsChecksum = null;
                    }
                    $settingsHasUnpublished = false;
                    if ($row && ($row["status"] ?? "") === "draft") {
                        $draftSettingsChecksum = (string) ($row["checksum"] ?? "");
                        $settingsHasUnpublished =
                            $publishedSettingsChecksum === null ||
                            !hash_equals(
                                $publishedSettingsChecksum,
                                $draftSettingsChecksum,
                            );
                    }

                    echo json_encode([
                        "success" => true,
                        "color_vars" => $colorVars,
                        "branding" => $branding,
                        "source" => $source,
                        "checksum" => $row["checksum"] ?? null,
                        "status" => $row["status"] ?? null,
                        "has_unpublished_changes" => $settingsHasUnpublished,
                        "updated_at" => $row["updated_at"] ?? null,
                    ]);
                    exit();
                } elseif ($builderAction == "theme-settings-save") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $rawBody = file_get_contents("php://input");
                    $input = json_decode($rawBody, true);
                    $csrfHeader =
                        $_SERVER["HTTP_X_CSRF_TOKEN"] ??
                        ($_SERVER["HTTP_X_CSRF"] ?? ($input["_csrf"] ?? ""));
                    if (
                        empty($csrfHeader) ||
                        !hash_equals(
                            (string) ($_SESSION["csrf_token"] ?? ""),
                            (string) $csrfHeader
                        )
                    ) {
                        http_response_code(403);
                        echo json_encode([
                            "success" => false,
                            "message" => "Invalid CSRF token.",
                        ]);
                        exit();
                    }

                    $allowedColorNames = [
                        "--smm-primary",
                        "--smm-secondary",
                        "--smm-accent",
                        "--smm-surface",
                        "--smm-bg",
                        "--smm-text",
                        "--smm-border",
                    ];

                    $colorVars = $input["color_vars"] ?? null;
                    if (!is_array($colorVars) || array_is_list($colorVars)) {
                        http_response_code(422);
                        echo json_encode([
                            "success" => false,
                            "code" => "COLOR_VARS_INVALID",
                            "message" => "Color settings must be an object.",
                        ]);
                        exit();
                    }

                    // Beyond colours, the same blob carries brand choices the
                    // renderer applies as CSS: font pairing and button style.
                    $allowedStyleChoices = [
                        "font_pairing" => [
                            "modern",
                            "elegant",
                            "friendly",
                            "classic",
                        ],
                        "button_style" => ["square", "rounded", "pill"],
                    ];

                    foreach ($colorVars as $name => $value) {
                        if (array_key_exists($name, $allowedStyleChoices)) {
                            if (
                                !is_string($value) ||
                                !in_array(
                                    $value,
                                    $allowedStyleChoices[$name],
                                    true,
                                )
                            ) {
                                http_response_code(422);
                                echo json_encode([
                                    "success" => false,
                                    "code" => "STYLE_VALUE_INVALID",
                                    "message" =>
                                        "One or more brand style choices are invalid.",
                                ]);
                                exit();
                            }
                            continue;
                        }
                        if (
                            !in_array($name, $allowedColorNames, true) ||
                            !is_string($value) ||
                            !preg_match('/^#[0-9a-fA-F]{6}$/', $value)
                        ) {
                            http_response_code(422);
                            echo json_encode([
                                "success" => false,
                                "code" => "COLOR_VALUE_INVALID",
                                "message" =>
                                    "One or more color values are invalid.",
                            ]);
                            exit();
                        }
                    }

                    // Decision flow (F04): the save is guarded by an explicit
                    // expected checksum and runs inside one transaction so a
                    // competing draft can never be silently overwritten.
                    if (
                        !array_key_exists("expected_checksum", $input)
                    ) {
                        themeBuilderJsonError(
                            "EXPECTED_CHECKSUM_REQUIRED",
                            "Expected checksum is missing or invalid.",
                            400,
                        );
                    }
                    $expectedChecksum = $input["expected_checksum"];
                    if (
                        $expectedChecksum !== null &&
                        (!is_string($expectedChecksum) ||
                            ($expectedChecksum !== "" &&
                                !preg_match(
                                    '/^[a-f0-9]{64}$/',
                                    $expectedChecksum,
                                )))
                    ) {
                        themeBuilderJsonError(
                            "EXPECTED_CHECKSUM_REQUIRED",
                            "Expected checksum is missing or invalid.",
                            400,
                        );
                    }

                    $canonical = themeBuilderCanonicalize($colorVars);
                    $json = json_encode(
                        $canonical,
                        JSON_UNESCAPED_SLASHES |
                            JSON_UNESCAPED_UNICODE |
                            JSON_THROW_ON_ERROR,
                    );
                    $checksum = hash("sha256", $json);
                    $updatedBy = isset($user["client_id"])
                        ? (int) $user["client_id"]
                        : null;

                    $transactionStarted = false;
                    try {
                        $conn->beginTransaction();
                        $transactionStarted = true;

                        $settingsDraftStmt = $conn->prepare(
                            "SELECT id, checksum
                             FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='draft'
                             LIMIT 1 FOR UPDATE",
                        );
                        $settingsDraftStmt->execute([
                            "theme" => $builderThemeName,
                        ]);
                        $settingsDraftRow = $settingsDraftStmt->fetch(
                            PDO::FETCH_ASSOC,
                        );

                        if (
                            $settingsDraftRow &&
                            !hash_equals(
                                (string) $settingsDraftRow["checksum"],
                                (string) $expectedChecksum,
                            )
                        ) {
                            $conn->rollBack();
                            $transactionStarted = false;
                            themeBuilderJsonError(
                                "DRAFT_CONFLICT",
                                "The draft settings changed in another window.",
                                409,
                                [
                                    "current_checksum" =>
                                        $settingsDraftRow["checksum"],
                                ],
                            );
                        }
                        if (
                            !$settingsDraftRow &&
                            $expectedChecksum !== null
                        ) {
                            $conn->rollBack();
                            $transactionStarted = false;
                            themeBuilderJsonError(
                                "DRAFT_CONFLICT",
                                "The draft settings changed in another window.",
                                409,
                                ["current_checksum" => null],
                            );
                        }

                        $settingsSaveStmt = $conn->prepare(
                            "INSERT INTO theme_builder_theme_settings
                                (theme_name, status, color_vars_json, checksum, updated_by, updated_at)
                             VALUES
                                (:theme, 'draft', :json, :checksum, :updated_by, NOW())
                             ON DUPLICATE KEY UPDATE
                                color_vars_json=VALUES(color_vars_json),
                                checksum=VALUES(checksum),
                                updated_by=VALUES(updated_by),
                                updated_at=NOW()",
                        );
                        $settingsSaveStmt->execute([
                            "theme" => $builderThemeName,
                            "json" => $json,
                            "checksum" => $checksum,
                            "updated_by" => $updatedBy,
                        ]);

                        $publishedSettingsStmt = $conn->prepare(
                            "SELECT checksum
                             FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='published'
                             LIMIT 1",
                        );
                        $publishedSettingsStmt->execute([
                            "theme" => $builderThemeName,
                        ]);
                        $publishedSettingsChecksum = $publishedSettingsStmt->fetchColumn();
                        $publishedSettingsChecksum =
                            is_string($publishedSettingsChecksum) &&
                            $publishedSettingsChecksum !== ""
                                ? $publishedSettingsChecksum
                                : null;

                        $settingsHasUnpublished =
                            $publishedSettingsChecksum === null ||
                            !hash_equals(
                                $publishedSettingsChecksum,
                                $checksum,
                            );

                        $conn->commit();
                        $transactionStarted = false;
                    } catch (PDOException $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        if ($e->getCode() === "23000") {
                            // Unique key lost a concurrent initial insert race:
                            // never overwrite the competing draft.
                            themeBuilderJsonError(
                                "DRAFT_CONFLICT",
                                "The draft settings changed in another window.",
                                409,
                                ["current_checksum" => null],
                            );
                        }
                        error_log(
                            "[builder:settings-save] {$builderThemeName}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "SETTINGS_SAVE_FAILED",
                            "The color settings could not be saved.",
                            500,
                        );
                    } catch (Throwable $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log(
                            "[builder:settings-save] {$builderThemeName}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "SETTINGS_SAVE_FAILED",
                            "The color settings could not be saved.",
                            500,
                        );
                    }

                    themeBuilderJsonResponse([
                        "success" => true,
                        "message" => "Color settings saved.",
                        "checksum" => $checksum,
                        "draft_checksum" => $checksum,
                        "published_checksum" => $publishedSettingsChecksum,
                        "has_unpublished_changes" =>
                            $settingsHasUnpublished,
                    ]);
                    exit();
                } elseif ($builderAction == "theme-settings-publish") {
                    $input = themeBuilderReadJsonBody();
                    themeBuilderRequireCsrf($input);

                    $expectedChecksum = $input["expected_checksum"] ?? null;
                    if (
                        $expectedChecksum === null ||
                        !preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)
                    ) {
                        themeBuilderJsonError(
                            "INVALID_CHECKSUM",
                            "Expected checksum is missing or invalid.",
                            400,
                        );
                    }

                    $lockName =
                        "theme_builder_settings_publish:" .
                        hash("sha256", $builderThemeName);

                    $lockAcquired = false;
                    $transactionStarted = false;

                    try {
                        $lockStmt = $conn->prepare(
                            "SELECT GET_LOCK(:lock_name, 10)",
                        );
                        $lockStmt->execute(["lock_name" => $lockName]);
                        if ((int) $lockStmt->fetchColumn() !== 1) {
                            themeBuilderJsonError(
                                "PUBLISH_LOCKED",
                                "Theme settings are already being published.",
                                423,
                            );
                        }
                        $lockAcquired = true;

                        $conn->beginTransaction();
                        $transactionStarted = true;

                        $draftStmt = $conn->prepare(
                            "SELECT * FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='draft'
                             LIMIT 1 FOR UPDATE",
                        );
                        $draftStmt->execute(["theme" => $builderThemeName]);
                        $draft = $draftStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$draft) {
                            themeBuilderThrowHttp(
                                "NO_DRAFT_SETTINGS",
                                "No draft color settings to publish.",
                                404,
                            );
                        }

                        if (
                            !hash_equals(
                                (string) $draft["checksum"],
                                (string) $expectedChecksum,
                            )
                        ) {
                            themeBuilderThrowHttp(
                                "DRAFT_CHANGED",
                                "The draft settings changed before publish.",
                                409,
                                ["current_checksum" => $draft["checksum"]],
                            );
                        }

                        $pubStmt = $conn->prepare(
                            "SELECT * FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='published'
                             LIMIT 1 FOR UPDATE",
                        );
                        $pubStmt->execute(["theme" => $builderThemeName]);
                        $published = $pubStmt->fetch(PDO::FETCH_ASSOC);

                        $settingsVersionStmt = $conn->prepare(
                            "SELECT COALESCE(MAX(version), 0)
                             FROM theme_builder_theme_setting_versions
                             WHERE theme_name=:theme
                             FOR UPDATE",
                        );
                        $settingsVersionStmt->execute([
                            "theme" => $builderThemeName,
                        ]);
                        $latestHistoryVersion = (int) $settingsVersionStmt->fetchColumn();

                        $newVersion =
                            max(
                                (int) ($published["version"] ?? 0),
                                $latestHistoryVersion,
                            ) + 1;
                        $publishedBy = isset($user["client_id"])
                            ? (int) $user["client_id"]
                            : null;

                        if ($published) {
                            $updatePub = $conn->prepare(
                                "UPDATE theme_builder_theme_settings SET
                                    color_vars_json=:json,
                                    checksum=:checksum,
                                    version=:version,
                                    published_by=:published_by,
                                    published_at=NOW(),
                                    updated_by=:updated_by,
                                    updated_at=NOW()
                                 WHERE id=:id",
                            );
                            $updatePub->execute([
                                "json" => $draft["color_vars_json"],
                                "checksum" => $draft["checksum"],
                                "version" => $newVersion,
                                "published_by" => $publishedBy,
                                "updated_by" => $publishedBy,
                                "id" => $published["id"],
                            ]);
                        } else {
                            $insertPub = $conn->prepare(
                                "INSERT INTO theme_builder_theme_settings
                                    (theme_name, status, version, color_vars_json, checksum, published_by, published_at, updated_by, updated_at)
                                 VALUES
                                    (:theme, 'published', :version, :json, :checksum, :published_by, NOW(), :updated_by, NOW())",
                            );
                            $insertPub->execute([
                                "theme" => $builderThemeName,
                                "version" => $newVersion,
                                "json" => $draft["color_vars_json"],
                                "checksum" => $draft["checksum"],
                                "published_by" => $publishedBy,
                                "updated_by" => $publishedBy,
                            ]);
                        }

                        $historyStmt = $conn->prepare(
                            "INSERT INTO theme_builder_theme_setting_versions
                                (theme_name, version, color_vars_json, checksum, published_by, published_at)
                             VALUES
                                (:theme, :version, :json, :checksum, :published_by, NOW())",
                        );
                        $historyStmt->execute([
                            "theme" => $builderThemeName,
                            "version" => $newVersion,
                            "json" => $draft["color_vars_json"],
                            "checksum" => $draft["checksum"],
                            "published_by" => $publishedBy,
                        ]);

                        $conn->commit();
                        $transactionStarted = false;

                        // Do not emit the response inside the try{} — an
                        // exit() here would skip the finally{} clause and
                        // leak the named lock. The payload is emitted after
                        // the lock is released, below.
                        $settingsSuccessPayload = [
                            "success" => true,
                            "message" => "Color settings published.",
                            "version" => $newVersion,
                        ];
                    } catch (Throwable $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        if ($e instanceof ThemeBuilderHttpException) {
                            // Domain error (no draft / checksum changed).
                            // Re-thrown so the finally{} clause releases the
                            // named lock before the response is emitted.
                            $settingsErrorPayload = array_merge(
                                [
                                    "success" => false,
                                    "code" => $e->errorCode,
                                    "message" => $e->getMessage(),
                                ],
                                $e->extra,
                            );
                            $settingsErrorStatus = $e->status;
                        } else {
                            error_log(
                                "[builder:settings-publish] {$builderThemeName}: " .
                                    $e->getMessage(),
                            );
                            $settingsErrorPayload = [
                                "success" => false,
                                "code" => "PUBLISH_FAILED",
                                "message" =>
                                    "The color settings could not be published.",
                            ];
                            $settingsErrorStatus = 500;
                        }
                    } finally {
                        if ($lockAcquired) {
                            $relStmt = $conn->prepare(
                                "SELECT RELEASE_LOCK(:lock_name)",
                            );
                            $relStmt->execute(["lock_name" => $lockName]);
                        }
                    }
                    if (isset($settingsSuccessPayload)) {
                        themeBuilderJsonResponse($settingsSuccessPayload);
                    }
                    themeBuilderJsonResponse(
                        $settingsErrorPayload,
                        $settingsErrorStatus,
                    );
                } elseif ($builderAction == "theme-settings-revert") {
                    $input = [];
                    $rawBody = file_get_contents("php://input");
                    if ($rawBody) {
                        $input = json_decode($rawBody, true) ?? [];
                    }
                    themeBuilderRequireCsrf($input);

                    $transactionStarted = false;
                    try {
                        $conn->beginTransaction();
                        $transactionStarted = true;

                        $pubStmt = $conn->prepare(
                            "SELECT * FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='published'
                             LIMIT 1 FOR UPDATE",
                        );
                        $pubStmt->execute(["theme" => $builderThemeName]);
                        $publishedRow = $pubStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$publishedRow) {
                            $conn->rollBack();
                            $transactionStarted = false;
                            themeBuilderJsonError(
                                "NO_PUBLISHED_SETTINGS",
                                "No published color settings exist to revert to.",
                                404,
                            );
                        }

                        $delStmt = $conn->prepare(
                            "DELETE FROM theme_builder_theme_settings
                             WHERE theme_name=:theme AND status='draft'",
                        );
                        $delStmt->execute(["theme" => $builderThemeName]);

                        $conn->commit();
                        $transactionStarted = false;

                        themeBuilderJsonResponse([
                            "success" => true,
                            "data" => [
                                "color_vars" => json_decode(
                                    (string) $publishedRow["color_vars_json"],
                                    true,
                                ),
                                "checksum" => $publishedRow["checksum"],
                            ],
                        ]);
                    } catch (Throwable $e) {
                        if ($transactionStarted && $conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log(
                            "[builder:settings-revert] {$builderThemeName}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "REVERT_FAILED",
                            "Could not revert color settings.",
                            500,
                        );
                    }
                    exit();
                } elseif ($builderAction == "upload-image") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $csrfHeader =
                        $_SERVER["HTTP_X_CSRF_TOKEN"] ??
                        ($_SERVER["HTTP_X_CSRF"] ?? "");
                    if (
                        $csrfHeader === "" ||
                        !hash_equals(
                            (string) ($_SESSION["csrf_token"] ?? ""),
                            (string) $csrfHeader,
                        )
                    ) {
                        themeBuilderJsonError(
                            "CSRF_INVALID",
                            "Your session token expired. Refresh the builder and retry.",
                            403,
                        );
                    }
                    $upload = $_FILES["file"] ?? null;
                    if (
                        !is_array($upload) ||
                        (int) ($upload["error"] ?? UPLOAD_ERR_NO_FILE) !==
                            UPLOAD_ERR_OK
                    ) {
                        themeBuilderJsonError(
                            "UPLOAD_MISSING",
                            "No picture arrived. Choose a file and try again.",
                            400,
                        );
                    }
                    if ((int) ($upload["size"] ?? 0) > 4 * 1024 * 1024) {
                        themeBuilderJsonError(
                            "UPLOAD_TOO_LARGE",
                            "That picture is larger than 4 MB. Pick a smaller one - the builder compresses automatically.",
                            413,
                        );
                    }
                    $uploadMimes = [
                        "image/png" => "png",
                        "image/jpeg" => "jpg",
                        "image/gif" => "gif",
                        "image/webp" => "webp",
                    ];
                    $uploadExt = null;
                    if (class_exists("finfo")) {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $detected = $finfo->file((string) $upload["tmp_name"]);
                        if (isset($uploadMimes[$detected])) {
                            $uploadExt = $uploadMimes[$detected];
                        }
                    }
                    if ($uploadExt === null) {
                        themeBuilderJsonError(
                            "UPLOAD_TYPE",
                            "Only PNG, JPG, GIF or WebP pictures can be used.",
                            415,
                        );
                    }
                    $uploadDir = PATH . "/uploads/builder";
                    if (
                        !is_dir($uploadDir) &&
                        !@mkdir($uploadDir, 0775, true) &&
                        !is_dir($uploadDir)
                    ) {
                        themeBuilderJsonError(
                            "UPLOAD_DIR",
                            "The uploads folder could not be created. Ask your developer to check folder permissions.",
                            500,
                        );
                    }
                    $uploadFile =
                        bin2hex(random_bytes(12)) . "." . $uploadExt;
                    if (
                        !move_uploaded_file(
                            (string) $upload["tmp_name"],
                            $uploadDir . "/" . $uploadFile,
                        )
                    ) {
                        themeBuilderJsonError(
                            "UPLOAD_SAVE",
                            "The picture could not be saved. Try again.",
                            500,
                        );
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "url" => site_url("uploads/builder/" . $uploadFile),
                        "path" => "uploads/builder/" . $uploadFile,
                    ]);
                    exit();
                } elseif ($builderAction == "list-uploads") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $uploadItems = [];
                    $uploadDir = PATH . "/uploads/builder";
                    if (is_dir($uploadDir)) {
                        $uploadPaths = glob($uploadDir . "/*") ?: [];
                        $uploadPaths = array_values(
                            array_filter(
                                $uploadPaths,
                                static function ($path): bool {
                                    return is_file($path) &&
                                        in_array(
                                            strtolower(
                                                pathinfo(
                                                    $path,
                                                    PATHINFO_EXTENSION,
                                                ),
                                            ),
                                            ["png", "jpg", "jpeg", "gif", "webp"],
                                            true,
                                        );
                                },
                            ),
                        );
                        usort($uploadPaths, static function ($a, $b): int {
                            return (int) filemtime($b) <=> (int) filemtime($a);
                        });
                        foreach (array_slice($uploadPaths, 0, 60) as $path) {
                            $uploadItems[] = [
                                "url" => site_url(
                                    "uploads/builder/" . basename($path),
                                ),
                                "name" => basename($path),
                                "uploaded_at" => date(
                                    "Y-m-d H:i",
                                    (int) filemtime($path),
                                ),
                            ];
                        }
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "items" => $uploadItems,
                    ]);
                    exit();
                } elseif ($builderAction == "version-layout") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    themeBuilderRequireCsrf([
                        "_csrf" => (string) ($_GET["_csrf"] ?? ""),
                    ]);
                    $versionNumber = (int) ($_GET["version"] ?? 0);
                    if ($versionNumber < 1) {
                        themeBuilderJsonError(
                            "VERSION_INVALID",
                            "Unknown restore point.",
                            422,
                        );
                    }
                    $versionPage = strtolower(
                        trim((string) ($_GET["page"] ?? "dashboard")),
                    );
                    if (!preg_match('/^[a-z0-9_-]{1,64}$/', $versionPage)) {
                        themeBuilderJsonError(
                            "PAGE_INVALID",
                            "Unknown page.",
                            422,
                        );
                    }
                    try {
                        $versionStmt = $conn->prepare(
                            "SELECT layout_json, checksum, published_at
                             FROM theme_layout_versions
                             WHERE theme_name=:theme
                               AND page_slug=:page
                               AND version=:version
                             LIMIT 1",
                        );
                        $versionStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $versionPage,
                            "version" => $versionNumber,
                        ]);
                        $versionRow = $versionStmt->fetch(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "VERSION_READ_FAILED",
                            "Could not load that restore point.",
                            500,
                        );
                    }
                    if (!$versionRow) {
                        themeBuilderJsonError(
                            "VERSION_NOT_FOUND",
                            "That restore point no longer exists.",
                            404,
                        );
                    }
                    $versionLayout = json_decode(
                        (string) $versionRow["layout_json"],
                        true,
                    );
                    if (!is_array($versionLayout)) {
                        themeBuilderJsonError(
                            "VERSION_INVALID",
                            "That restore point is not readable.",
                            500,
                        );
                    }
                    if (function_exists("themeBuilderMigrateLayoutToCurrent")) {
                        try {
                            $migrated = themeBuilderMigrateLayoutToCurrent(
                                $versionLayout,
                            );
                            if (is_array($migrated)) {
                                $versionLayout = $migrated;
                            }
                        } catch (Throwable $e) {
                            // Preview the stored layout as-is when migration fails.
                        }
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "layout" => $versionLayout,
                        "checksum" => (string) ($versionRow["checksum"] ?? ""),
                        "published_at" => (string) (
                            $versionRow["published_at"] ?? ""
                        ),
                    ]);
                    exit();
                } elseif ($builderAction == "pages-status") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $pagesStatus = [];
                    try {
                        // Decision table (F03): row existence alone cannot say
                        // whether a draft differs from what is live, so pending
                        // state compares canonically re-hashed checksums.
                        foreach (
                            array_keys(themeBuilderPages())
                            as $statusPageSlug
                        ) {
                            $layoutStmt = $conn->prepare(
                                "SELECT status, layout_json
                                 FROM theme_layouts
                                 WHERE theme_name = :theme
                                   AND page_slug = :page
                                   AND status IN ('draft', 'published')",
                            );
                            $layoutStmt->execute([
                                "theme" => $builderThemeName,
                                "page" => $statusPageSlug,
                            ]);
                            $draftChecksum = null;
                            $publishedChecksum = null;
                            $hasDraft = false;
                            $hasPublished = false;
                            while (
                                $layoutRow = $layoutStmt->fetch(
                                    PDO::FETCH_ASSOC,
                                )
                            ) {
                                $layoutJson = (string) ($layoutRow["layout_json"] ??
                                    "");
                                $checksum = null;
                                if (trim($layoutJson) !== "") {
                                    $decodedLayout = json_decode(
                                        $layoutJson,
                                        true,
                                    );
                                    if (is_array($decodedLayout)) {
                                        try {
                                            $checksum = themeBuilderLayoutChecksum(
                                                $decodedLayout,
                                            );
                                        } catch (Throwable $e) {
                                            $checksum = null;
                                        }
                                    }
                                }
                                if (
                                    ($layoutRow["status"] ?? "") === "draft"
                                ) {
                                    $hasDraft = true;
                                    $draftChecksum = $checksum;
                                } else {
                                    $hasPublished = true;
                                    $publishedChecksum = $checksum;
                                }
                            }
                            $hasUnpublishedChanges =
                                $hasDraft &&
                                (!$hasPublished ||
                                    !hash_equals(
                                        (string) $publishedChecksum,
                                        (string) $draftChecksum,
                                    ));
                            $pagesStatus[$statusPageSlug] = [
                                "published" => $hasPublished,
                                "draft" => $hasDraft,
                                "draft_checksum" => $draftChecksum,
                                "published_checksum" => $publishedChecksum,
                                "has_draft" => $hasDraft,
                                "has_published" => $hasPublished,
                                "has_unpublished_changes" =>
                                    $hasUnpublishedChanges,
                            ];
                        }
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "PAGES_STATUS_FAILED",
                            "Could not check the page statuses.",
                            500,
                        );
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "pages" => $pagesStatus,
                    ]);
                    exit();
                } elseif ($builderAction == "preview-link") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
                        themeBuilderJsonError(
                            "METHOD_NOT_ALLOWED",
                            "Use POST to create a preview link.",
                            405,
                        );
                    }
                    themeBuilderRequireCsrf([
                        "_csrf" => (string) ($_SERVER["HTTP_X_CSRF_TOKEN"] ??
                            ($_GET["_csrf"] ?? "")),
                    ]);
                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_renderer.php";
                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_link.php";

                    // Explicit flow (F05): strictly resolve the page, verify
                    // the caller's expectations against the SAVED state, render
                    // with sample data and store an inert snapshot. Arbitrary
                    // target URLs or client-supplied HTML are never accepted.
                    $previewLinkInput = json_decode(
                        (string) file_get_contents("php://input"),
                        true,
                    );
                    if (!is_array($previewLinkInput)) {
                        $previewLinkInput = [];
                    }
                    $previewLinkPage = themeBuilderResolvePageSlug(
                        $previewLinkInput["page"] ?? $builderPageSlug,
                    );
                    if ($previewLinkPage === null) {
                        themeBuilderJsonError(
                            "PAGE_NOT_SUPPORTED",
                            "That page does not support preview links.",
                            400,
                        );
                    }
                    $previewLinkAudience =
                        ($previewLinkInput["audience"] ?? "") === "guest"
                            ? "guest"
                            : "auth";
                    $expectedLayoutChecksum =
                        $previewLinkInput["expected_checksum"] ?? null;
                    $expectedBrandChecksum =
                        $previewLinkInput["expected_brand_checksum"] ?? null;

                    $previewSnapshotStatus = themeBuilderPreviewSnapshotStatus(
                        $conn,
                    );
                    if (!$previewSnapshotStatus["ready"]) {
                        themeBuilderJsonError(
                            "PREVIEW_SNAPSHOTS_UNAVAILABLE",
                            "Phone preview is unavailable until the preview " .
                                "snapshot migration is applied.",
                            503,
                        );
                    }

                    try {
                        $previewRows = themeBuilderLoadPreviewPaneRows(
                            $conn,
                            $builderThemeName,
                            $previewLinkPage,
                        );
                        $previewLayout = $previewRows["draft"]["layout"] !==
                            null
                            ? $previewRows["draft"]["layout"]
                            : $previewRows["published"]["layout"];
                        $previewLayoutChecksum =
                            $previewRows["draft"]["checksum"] ??
                            $previewRows["published"]["checksum"];
                        $previewBrandColorVars =
                            $previewRows["brand_draft"]["color_vars"]
                                ? $previewRows["brand_draft"]["color_vars"]
                                : $previewRows["brand_published"]["color_vars"];
                        $previewBrandChecksum =
                            $previewRows["brand_draft"]["checksum"] ??
                            $previewRows["brand_published"]["checksum"];

                        if (
                            $expectedLayoutChecksum !== null &&
                            !hash_equals(
                                (string) $previewLayoutChecksum,
                                (string) $expectedLayoutChecksum,
                            )
                        ) {
                            themeBuilderJsonError(
                                "PREVIEW_CHANGED",
                                "The saved page changed. Save and try again.",
                                409,
                                [
                                    "current_checksum" =>
                                        $previewLayoutChecksum,
                                ],
                            );
                        }
                        if (
                            $expectedBrandChecksum !== null &&
                            !hash_equals(
                                (string) $previewBrandChecksum,
                                (string) $expectedBrandChecksum,
                            )
                        ) {
                            themeBuilderJsonError(
                                "PREVIEW_CHANGED",
                                "The saved brand changed. Save and try again.",
                                409,
                                [
                                    "current_brand_checksum" =>
                                        $previewBrandChecksum,
                                ],
                            );
                        }

                        $previewLoader = new \Twig\Loader\FilesystemLoader(
                            "core/temp/client/" . $builderThemeName,
                        );
                        $previewTwig = new \Twig\Environment($previewLoader, [
                            "autoescape" => false,
                        ]);
                        $previewPane = themeBuilderRenderPreviewPane(
                            $previewTwig,
                            $builderThemeName,
                            $previewLinkPage,
                            $previewLinkAudience,
                            is_array($previewLayout) ? $previewLayout : null,
                            themeBuilderPaneBrandCss($previewBrandColorVars),
                        );
                        $previewTitle = "Preview - " .
                            (themeBuilderPageLabels()[$previewLinkPage] ??
                                $previewLinkPage);
                        $previewDocument = themeBuilderPreviewInertDocument(
                            $previewPane,
                            (string) $previewTitle,
                        );
                        $previewTtl = 1800;
                        $previewToken = themeBuilderPreviewSnapshotCreate(
                            $conn,
                            [
                                "theme" => $builderThemeName,
                                "page" => $previewLinkPage,
                                "audience" => $previewLinkAudience,
                                "html" => $previewDocument,
                                "layout_checksum" =>
                                    is_string($previewLayoutChecksum)
                                        ? $previewLayoutChecksum
                                        : null,
                                "brand_checksum" =>
                                    is_string($previewBrandChecksum)
                                        ? $previewBrandChecksum
                                        : null,
                            ],
                            $previewTtl,
                        );
                    } catch (Throwable $e) {
                        error_log(
                            "[builder] preview-link failed: " . $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "PREVIEW_LINK_FAILED",
                            "Could not create a preview link.",
                            500,
                        );
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "token" => $previewToken,
                        "url" => "/?bld_preview=" . rawurlencode($previewToken),
                        "expires_in" => $previewTtl,
                        "page" => $previewLinkPage,
                        "audience" => $previewLinkAudience,
                        "layout_checksum" => $previewLayoutChecksum,
                        "brand_checksum" => $previewBrandChecksum,
                    ]);
                    exit();
                } elseif ($builderAction == "compare-pages") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    themeBuilderRequireCsrf([
                        "_csrf" => (string) ($_GET["_csrf"] ?? ""),
                    ]);

                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_data.php";
                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_renderer.php";
                    require_once __DIR__ . "/../../lib/autoload.php";

                    $cmpAudience =
                        ($_GET["audience"] ?? "") === "guest"
                            ? "guest"
                            : "auth";

                    $cmpPaneRows = null;
                    $cmpBeforeLayout = null;
                    $cmpAfterLayout = null;
                    $cmpBeforeBrandCss = "";
                    $cmpAfterBrandCss = "";
                    try {
                        $cmpPaneRows = themeBuilderLoadPreviewPaneRows(
                            $conn,
                            $builderThemeName,
                            $builderPageSlug,
                        );
                        $cmpBeforeLayout =
                            $cmpPaneRows["published"]["layout"];
                        $cmpAfterLayout = $cmpPaneRows["draft"]["layout"] !==
                            null
                            ? $cmpPaneRows["draft"]["layout"]
                            : $cmpBeforeLayout;
                        $cmpBeforeBrandCss = themeBuilderPaneBrandCss(
                            $cmpPaneRows["brand_published"]["color_vars"],
                        );
                        $cmpAfterBrandColorVars =
                            $cmpPaneRows["brand_draft"]["color_vars"]
                                ? $cmpPaneRows["brand_draft"]["color_vars"]
                                : $cmpPaneRows["brand_published"]["color_vars"];
                        $cmpAfterBrandCss = themeBuilderPaneBrandCss(
                            $cmpAfterBrandColorVars,
                        );
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:compare-pages] " .
                                $builderPageSlug .
                                ": " .
                                $e->getMessage(),
                        );
                    }

                    try {
                        $cmpLoader = new \Twig\Loader\FilesystemLoader(
                            "core/temp/client/" . $builderThemeName,
                        );
                        $cmpTwig = new \Twig\Environment($cmpLoader, [
                            "autoescape" => false,
                        ]);
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "PREVIEW_FAILED",
                            "Could not prepare the page preview.",
                            500,
                        );
                    }

                    $cmpBuildPane = function (
                        ?array $layout,
                        string $brandCss,
                    ) use (
                        $cmpTwig,
                        $builderThemeName,
                        $builderPageSlug,
                        $cmpAudience,
                    ): array {
                        try {
                            return themeBuilderRenderPreviewPane(
                                $cmpTwig,
                                $builderThemeName,
                                $builderPageSlug,
                                $cmpAudience,
                                $layout,
                                $brandCss,
                            );
                        } catch (Throwable $e) {
                            error_log(
                                "[builder:compare] " .
                                    $builderPageSlug .
                                    ": " .
                                    $e->getMessage(),
                            );
                            // Missing markers or render errors must not be
                            // reported as a successful blank pane (F19).
                            themeBuilderJsonError(
                                "COMPARE_RENDER_FAILED",
                                "The page comparison could not be rendered.",
                                500,
                                ["page" => $builderPageSlug],
                            );
                            exit();
                        }
                    };

                    $cmpLive = $cmpBuildPane(
                        is_array($cmpBeforeLayout)
                            ? $cmpBeforeLayout
                            : null,
                        $cmpBeforeBrandCss,
                    );
                    $cmpDraft = $cmpBuildPane(
                        is_array($cmpAfterLayout) ? $cmpAfterLayout : null,
                        $cmpAfterBrandCss,
                    );

                    themeBuilderJsonResponse([
                        "success" => true,
                        "page" => $builderPageSlug,
                        "audience" => $cmpAudience,
                        "live" => $cmpLive,
                        "draft" => $cmpDraft,
                        "draft_checksum" =>
                            $cmpPaneRows["draft"]["checksum"] ?? null,
                        "published_checksum" =>
                            $cmpPaneRows["published"]["checksum"] ?? null,
                        "brand_draft_checksum" =>
                            $cmpPaneRows["brand_draft"]["checksum"] ?? null,
                        "brand_published_checksum" =>
                            $cmpPaneRows["brand_published"]["checksum"] ??
                            null,
                    ]);
                    exit();
                } elseif ($builderAction == "version-preview") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    themeBuilderRequireCsrf([
                        "_csrf" => (string) ($_GET["_csrf"] ?? ""),
                    ]);

                    $pvVersion = (int) ($_GET["version"] ?? 0);
                    if ($pvVersion < 1) {
                        themeBuilderJsonError(
                            "VERSION_INVALID",
                            "Unknown restore point.",
                            422,
                        );
                    }

                    $pvTemplate = themeBuilderTemplateForPage($builderPageSlug);

                    $pvAudience =
                        ($_GET["audience"] ?? "") === "guest"
                            ? "guest"
                            : "auth";

                    $pvTemplatePath =
                        "core/temp/client/" .
                        $builderThemeName .
                        "/" .
                        $pvTemplate;
                    if (!file_exists($pvTemplatePath)) {
                        themeBuilderJsonError(
                            "PREVIEW_TEMPLATE_MISSING",
                            "Template not found for this page.",
                            404,
                        );
                    }

                    try {
                        $pvStmt = $conn->prepare(
                            "SELECT layout_json FROM theme_layout_versions
                             WHERE theme_name=:theme
                               AND page_slug=:page
                               AND version=:version
                             LIMIT 1",
                        );
                        $pvStmt->execute([
                            "theme" => $builderThemeName,
                            "page" => $builderPageSlug,
                            "version" => $pvVersion,
                        ]);
                        $pvJson = $pvStmt->fetchColumn();
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "VERSION_READ_FAILED",
                            "Could not load that restore point.",
                            500,
                        );
                    }

                    $pvLayout = null;
                    if (is_string($pvJson) && trim($pvJson) !== "") {
                        $pvDecoded = json_decode($pvJson, true);
                        if (is_array($pvDecoded)) {
                            if (
                                function_exists(
                                    "themeBuilderMigrateLayoutToCurrent",
                                )
                            ) {
                                try {
                                    $pvMigrated = themeBuilderMigrateLayoutToCurrent(
                                        $pvDecoded,
                                    );
                                    if (is_array($pvMigrated)) {
                                        $pvDecoded = $pvMigrated;
                                    }
                                } catch (Throwable $e) {
                                    // Render the stored layout as-is.
                                }
                            }
                            $pvLayout = $pvDecoded;
                        }
                    }
                    if ($pvLayout === null) {
                        themeBuilderJsonError(
                            "VERSION_NOT_FOUND",
                            "That restore point no longer exists.",
                            404,
                        );
                    }

                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_data.php";
                    require_once __DIR__ . "/../../lib/theme_builder_preview_renderer.php";
                    require_once __DIR__ . "/../../lib/autoload.php";
                    require_once __DIR__ . "/../../lib/layout_renderer.php";

                    try {
                        $pvLoader = new \Twig\Loader\FilesystemLoader(
                            "core/temp/client/" . $builderThemeName,
                        );
                        $pvTwig = new \Twig\Environment($pvLoader, [
                            "autoescape" => false,
                        ]);
                    } catch (Throwable $e) {
                        themeBuilderJsonError(
                            "PREVIEW_FAILED",
                            "Could not prepare the page preview.",
                            500,
                        );
                    }

                    // The historical layout renders against the CURRENT
                    // PUBLISHED Brand settings. No historical Brand snapshot is
                    // claimed to exist.
                    $pvBrandCss = "";
                    try {
                        $pvBrandRow = themeBuilderReadPaneBrandRow(
                            $conn,
                            $builderThemeName,
                            "published",
                        );
                        $pvBrand = themeBuilderReadPaneBrand($pvBrandRow);
                        $pvBrandCss = themeBuilderPaneBrandCss(
                            $pvBrand["color_vars"],
                        );
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:version-preview] brand settings: " .
                                $e->getMessage(),
                        );
                    }

                    try {
                        $pvPane = themeBuilderRenderPreviewPane(
                            $pvTwig,
                            $builderThemeName,
                            $builderPageSlug,
                            $pvAudience,
                            $pvLayout,
                            $pvBrandCss,
                        );
                    } catch (Throwable $e) {
                        error_log(
                            "[builder:version-preview] " .
                                $builderPageSlug .
                                "/v" .
                                $pvVersion .
                                ": " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "VERSION_PREVIEW_FAILED",
                            "That restore point could not be rendered.",
                            500,
                        );
                        exit();
                    }

                    themeBuilderJsonResponse([
                        "success" => true,
                        "page" => $builderPageSlug,
                        "version" => $pvVersion,
                        "audience" => $pvAudience,
                        "brand_source" => "current-published",
                        "html" => $pvPane["html"],
                        "css" => $pvPane["css"],
                        "assets" => $pvPane["assets"],
                        "body_class" => $pvPane["body_class"],
                        "has_layout" => true,
                    ]);
                    exit();
                } elseif ($builderAction == "save-branding") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    $csrfHeader =
                        $_SERVER["HTTP_X_CSRF_TOKEN"] ??
                        ($_SERVER["HTTP_X_CSRF"] ?? "");
                    if (
                        $csrfHeader === "" ||
                        !hash_equals(
                            (string) ($_SESSION["csrf_token"] ?? ""),
                            (string) $csrfHeader,
                        )
                    ) {
                        themeBuilderJsonError(
                            "CSRF_INVALID",
                            "Your session token expired. Refresh the builder and retry.",
                            403,
                        );
                    }
                    $brandingMimes = [
                        "image/png" => "png",
                        "image/jpeg" => "jpg",
                        "image/gif" => "gif",
                        "image/webp" => "webp",
                    ];
                    $brandingDir = PATH . "/uploads/builder";
                    if (
                        !is_dir($brandingDir) &&
                        !@mkdir($brandingDir, 0775, true) &&
                        !is_dir($brandingDir)
                    ) {
                        themeBuilderJsonError(
                            "UPLOAD_DIR",
                            "The uploads folder could not be created. Ask your developer to check folder permissions.",
                            500,
                        );
                    }
                    $brandingSaveOne = static function (
                        string $field,
                    ) use ($brandingMimes, $brandingDir): ?string {
                        $brandFile = $_FILES[$field] ?? null;
                        if (
                            !is_array($brandFile) ||
                            (int) ($brandFile["error"] ?? UPLOAD_ERR_NO_FILE) !==
                                UPLOAD_ERR_OK
                        ) {
                            return null;
                        }
                        if ((int) ($brandFile["size"] ?? 0) > 4 * 1024 * 1024) {
                            themeBuilderJsonError(
                                "UPLOAD_TOO_LARGE",
                                ucfirst($field) .
                                    " is larger than 4 MB. Pick a smaller file.",
                                413,
                            );
                        }
                        $brandExt = null;
                        if (class_exists("finfo")) {
                            $finfo = new finfo(FILEINFO_MIME_TYPE);
                            $detected = $finfo->file(
                                (string) $brandFile["tmp_name"],
                            );
                            if (isset($brandingMimes[$detected])) {
                                $brandExt = $brandingMimes[$detected];
                            }
                        }
                        if ($brandExt === null) {
                            themeBuilderJsonError(
                                "UPLOAD_TYPE",
                                ucfirst($field) .
                                    " must be a PNG, JPG, GIF or WebP image.",
                                415,
                            );
                        }
                        $brandName =
                            $field .
                            "-" .
                            bin2hex(random_bytes(12)) .
                            "." .
                            $brandExt;
                        if (
                            !move_uploaded_file(
                                (string) $brandFile["tmp_name"],
                                $brandingDir . "/" . $brandName,
                            )
                        ) {
                            themeBuilderJsonError(
                                "UPLOAD_SAVE",
                                "The file could not be saved. Try again.",
                                500,
                            );
                        }
                        return "uploads/builder/" . $brandName;
                    };
                    $newLogo = $brandingSaveOne("logo");
                    $newFavicon = $brandingSaveOne("favicon");
                    if ($newLogo === null && $newFavicon === null) {
                        themeBuilderJsonError(
                            "UPLOAD_MISSING",
                            "Choose a logo or favicon file first.",
                            400,
                        );
                    }
                    try {
                        $conn->beginTransaction();
                        $oldBrandStmt = $conn->query(
                            "SELECT site_logo, favicon FROM settings WHERE id = 1 LIMIT 1 FOR UPDATE",
                        );
                        $oldBrandRow = $oldBrandStmt
                            ? $oldBrandStmt->fetch(PDO::FETCH_ASSOC)
                            : null;
                        if ($newLogo !== null) {
                            $conn->prepare(
                                "UPDATE settings SET site_logo=:path WHERE id=1",
                            )->execute(["path" => $newLogo]);
                        }
                        if ($newFavicon !== null) {
                            $conn->prepare(
                                "UPDATE settings SET favicon=:path WHERE id=1",
                            )->execute(["path" => $newFavicon]);
                        }
                        $conn->commit();
                        // Clean up replaced files that this builder wrote.
                        foreach (
                            ["site_logo" => $newLogo, "favicon" => $newFavicon]
                            as $column => $newPath
                        ) {
                            $oldPath = (string) ($oldBrandRow[$column] ?? "");
                            if (
                                $newPath === null ||
                                $oldPath === "" ||
                                $oldPath === $newPath ||
                                strpos($oldPath, "uploads/builder/") !== 0
                            ) {
                                continue;
                            }
                            $oldAbsolute = PATH . "/" . $oldPath;
                            if (is_file($oldAbsolute)) {
                                @unlink($oldAbsolute);
                            }
                        }
                    } catch (Throwable $e) {
                        if ($conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        error_log(
                            "[builder:branding] {$builderThemeName}: " .
                                $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "BRANDING_SAVE_FAILED",
                            "The logo could not be saved. Try again.",
                            500,
                        );
                    }
                    $brandStmt = $conn->query(
                        "SELECT site_logo, favicon FROM settings WHERE id = 1 LIMIT 1",
                    );
                    $brandRow = $brandStmt
                        ? $brandStmt->fetch(PDO::FETCH_ASSOC)
                        : null;
                    themeBuilderJsonResponse([
                        "success" => true,
                        "branding" => [
                            "logo" => (string) ($brandRow["site_logo"] ?? ""),
                            "favicon" => (string) ($brandRow["favicon"] ?? ""),
                        ],
                    ]);
                    exit();
                } else {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    http_response_code(404);
                    echo json_encode([
                        "success" => false,
                        "message" =>
                            "Unknown builder action: " . $builderAction,
                    ]);
                    exit();
                }
            }
            $builderTheme = route(3);
            $themesDir = realpath(__DIR__ . "/../../temp/client");
            $themeDir = $themesDir
                ? realpath($themesDir . DIRECTORY_SEPARATOR . $builderTheme)
                : false;

            if (
                !$builderTheme ||
                !$themesDir ||
                !$themeDir ||
                strpos($themeDir, $themesDir) !== 0 ||
                !is_dir($themeDir)
            ) {
                header("Location: " . site_url("admin/appearance/themes"));
                exit();
            }

            $layouts = [];
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $themeDir,
                    FilesystemIterator::SKIP_DOTS,
                ),
            );
            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $extension = strtolower($fileInfo->getExtension());
                if (!in_array($extension, ["twig", "css", "js"], true)) {
                    continue;
                }
                $relativePath = str_replace(
                    "\\",
                    "/",
                    substr($fileInfo->getPathname(), strlen($themeDir) + 1),
                );
                $layouts[] = $relativePath;
            }
            sort($layouts);

            $lyt = $_GET["file"] ?? ($layouts[0] ?? null);
            if ($lyt !== null) {
                $lyt = str_replace("\\", "/", $lyt);
            }

            if ($lyt === null || !in_array($lyt, $layouts, true)) {
                $lyt = $layouts[0] ?? null;
            }

            $filePath = $lyt
                ? realpath(
                    $themeDir .
                        DIRECTORY_SEPARATOR .
                        str_replace("/", DIRECTORY_SEPARATOR, $lyt),
                )
                : false;
            if (
                $lyt &&
                (!$filePath ||
                    strpos($filePath, $themeDir) !== 0 ||
                    !is_file($filePath))
            ) {
                $lyt = $layouts[0] ?? null;
                $filePath = $lyt
                    ? realpath(
                        $themeDir .
                            DIRECTORY_SEPARATOR .
                            str_replace("/", DIRECTORY_SEPARATOR, $lyt),
                    )
                    : false;
            }

            if (
                $_SERVER["REQUEST_METHOD"] === "POST" &&
                isset($_POST["code"]) &&
                $filePath
            ) {
                validateThemesCsrf();
                if (strlen((string) $_POST["code"]) < 10) {
                    $error = 1;
                    $errorText =
                        "Refusing to overwrite a template with empty content.";
                } elseif (
                    @file_put_contents($filePath, (string) $_POST["code"]) ===
                    false
                ) {
                    $error = 1;
                    $errorText = "Could not write the template file.";
                } else {
                    // Twig runs with auto_reload enabled, so no cache purge is
                    // required after a successful template write.
                    header(
                        "Location: " .
                            site_url(
                                "admin/appearance/themes/" .
                                    urlencode($builderTheme) .
                                    "?file=" .
                                    rawurlencode($lyt) .
                                    "&saved=1",
                            ),
                    );
                    exit();
                }
            }

            $fn = $filePath ?: "";
            $dir = $builderTheme;

            include admin_view("appearance/themes");
            exit();
        elseif (
            route(3) &&
            !countRow([
                "table" => "themes",
                "where" => ["theme_dirname" => route(3)],
            ])
        ):
            header("Location:" . site_url("admin/appearance/themes"));
            exit();
        else:
            $themes = $conn->prepare("SELECT * FROM themes ORDER BY id DESC");
            $themes->execute([]);
            $themes = $themes->fetchAll(PDO::FETCH_ASSOC);
        endif;
    endif;
elseif (route(2) == "language"):
    // Language management has been removed. The frontend uses Google Translate.
    // Always redirect to the appearance main page.
    header("Location:" . site_url("admin/appearance"));
    exit();
elseif (route(2) == "news"):
    $access = $user["access"]["pages"];

    // Generate CSRF token for news operations
    if (empty($_SESSION["news_csrf_token"])) {
        $_SESSION["news_csrf_token"] = bin2hex(random_bytes(32));
    }
    $newsCsrfToken = $_SESSION["news_csrf_token"];

    function validateNewsCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["news_csrf_token"], $token)) {
            header("Content-Type: application/json");
            echo json_encode([
                "t" => "error",
                "m" => "Invalid security token. Please refresh the page.",
                "s" => "error",
                "time" => 0,
            ]);
            exit();
        }
    }

    if (!function_exists('newsSanitizeHtml')) {
        function newsSanitizeHtml(string $html): string
        {
            // Allow only safe formatting tags
            $allowedTags = '<p><a><img><b><i><u><h1><h2><h3><h4><h5><h6><br><ul><ol><li><blockquote>';
            $html = strip_tags($html, $allowedTags);

            // Strip all attributes from <img> except src, alt, width, height
            $html = preg_replace_callback(
                '/<img\s+[^>]*>/i',
                function (array $m): string {
                    $attrs = [];
                    if (preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $m[0], $srcMatch)) {
                        $src = $srcMatch[1];
                        // Only allow https?:// or relative paths starting with /
                        if (preg_match('#^(https?://|/)#i', $src)) {
                            $attrs[] = 'src="' . $src . '"';
                        }
                    }
                    if (preg_match('/\balt\s*=\s*"([^"]*)"/i', $m[0], $altMatch)) {
                        $attrs[] = 'alt="' . htmlspecialchars($altMatch[1], ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (preg_match('/\bwidth\s*=\s*"(\d+)"/i', $m[0], $wMatch)) {
                        $attrs[] = 'width="' . $wMatch[1] . '"';
                    }
                    if (preg_match('/\bheight\s*=\s*"(\d+)"/i', $m[0], $hMatch)) {
                        $attrs[] = 'height="' . $hMatch[1] . '"';
                    }
                    return '<img ' . implode(' ', $attrs) . '>';
                },
                $html ?? ''
            );

            // Strip all attributes from <a> except href; validate href protocol
            $html = preg_replace_callback(
                '/<a\s+[^>]*>/i',
                function (array $m): string {
                    if (preg_match('/\bhref\s*=\s*"([^"]*)"/i', $m[0], $hrefMatch)) {
                        $href = $hrefMatch[1];
                        if (preg_match('#^(https?://|/|mailto:)#i', $href)) {
                            return '<a href="' . $href . '" rel="noopener noreferrer">';
                        }
                    }
                    return '<a>';
                },
                $html ?? ''
            );

            // Route through the shared DOM sanitizer: it removes on*/srcdoc/
            // formaction (quoted or unquoted), drops control bytes and
            // validates every URL attribute.
            require_once __DIR__ .
                "/../../lib/theme_builder_html_sanitizer.php";
            try {
                return themeBuilderSanitizeCustomHtmlFragment($html ?? "");
            } catch (InvalidArgumentException $e) {
                return "";
            }
        }
    }

    if ($access):
        if (route(3) == "new" && $_POST):
            validateNewsCsrf();
            $icon = strip_tags($_POST["icon"]);
            $title = strip_tags($_POST["title"]);
            $content = newsSanitizeHtml((string)($_POST["content"] ?? ""));
            $action_text = strip_tags($_POST["action_text"]);
            $action_link = strip_tags($_POST["action_link"]);
            $action_style = strip_tags($_POST["action_style"]);

            if (
                isset($_FILES["image"]) &&
                $_FILES["image"]["error"] == 0
            ) {
                $tmpPath = $_FILES["image"]["tmp_name"];

                // Size limit: 5MB
                if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {
                    $error = 1;
                    $errorText = "Image must be under 5MB.";
                    $icon = "error";
                } else {
                    // Server-side MIME detection
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = finfo_file($finfo, $tmpPath);
                    finfo_close($finfo);

                    $allowedMimeMap = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/gif" => "gif",
                    ];

                    if (!isset($allowedMimeMap[$detectedMime])) {
                        $error = 1;
                        $errorText = "Invalid image type. Only JPEG, PNG, and GIF are allowed.";
                        $icon = "error";
                    } else {
                        if (!is_dir("images/news")) {
                            mkdir("images/news", 0777, true);
                        }
                        $ext = $allowedMimeMap[$detectedMime];
                        $new_image_name = "images/news/" . bin2hex(random_bytes(16)) . "." . $ext;
                        if (
                            move_uploaded_file(
                                $tmpPath,
                                $new_image_name,
                            )
                        ) {
                            $icon = $new_image_name;
                        }
                    }
                }
            }

            if (empty($icon)):
                $error = 1;
                $errorText = "Select icon.";
                $icon = "error";
            elseif (empty($title)):
                $error = 1;
                $errorText = "Announcement name cannot be empty";
                $icon = "error";
            elseif (empty($content)):
                $error = 1;
                $errorText = "Announcement content cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $insert = $conn->prepare(
                    "INSERT INTO news SET news_icon=:icon, news_title=:title, news_content=:content, news_date=:date, action_text=:action_text, action_link=:action_link, action_style=:action_style ",
                );
                $insert = $insert->execute([
                    "icon" => $icon,
                    "title" => $title,
                    "content" => $content,
                    "date" => date("Y-m-d H:i:s"),
                    "action_text" => $action_text,
                    "action_link" => $action_link,
                    "action_style" => $action_style,
                ]);

                $responseStatus = "error";
                if ($insert):
                    $conn->commit();
                    $referrer = site_url("admin/appearance/news");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $responseStatus = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $responseStatus = "error";
                endif;
            endif;
            echo json_encode([
                "t" => $responseStatus,
                "m" => $errorText,
                "s" => $responseStatus,
                "r" => $referrer,
                "time" => 1,
            ]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            validateNewsCsrf();
            $id = route(4);
            $icon = strip_tags($_POST["icon"]);
            $title = strip_tags($_POST["title"]);
            $content = newsSanitizeHtml((string)($_POST["content"] ?? ""));
            $action_text = strip_tags($_POST["action_text"]);
            $action_link = strip_tags($_POST["action_link"]);
            $action_style = strip_tags($_POST["action_style"]);

            if (
                isset($_FILES["image"]) &&
                $_FILES["image"]["error"] == 0
            ) {
                $tmpPath = $_FILES["image"]["tmp_name"];

                // Size limit: 5MB
                if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {
                    $error = 1;
                    $errorText = "Image must be under 5MB.";
                    $icon = "error";
                } else {
                    // Server-side MIME detection
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = finfo_file($finfo, $tmpPath);
                    finfo_close($finfo);

                    $allowedMimeMap = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/gif" => "gif",
                    ];

                    if (!isset($allowedMimeMap[$detectedMime])) {
                        $error = 1;
                        $errorText = "Invalid image type. Only JPEG, PNG, and GIF are allowed.";
                        $icon = "error";
                    } else {
                        if (!is_dir("images/news")) {
                            mkdir("images/news", 0777, true);
                        }
                        $ext = $allowedMimeMap[$detectedMime];
                        $new_image_name = "images/news/" . bin2hex(random_bytes(16)) . "." . $ext;
                        if (
                            move_uploaded_file(
                                $tmpPath,
                                $new_image_name,
                            )
                        ) {
                            $icon = $new_image_name;
                        }
                    }
                }
            }

            if (empty($icon)):
                $error = 1;
                $errorText = "Select icon.";
                $icon = "error";
            elseif (empty($title)):
                $error = 1;
                $errorText = "Announcement name cannot be empty";
                $icon = "error";
            elseif (empty($content)):
                $error = 1;
                $errorText = "Announcement content cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $update = $conn->prepare(
                    "UPDATE news SET news_icon=:icon, news_title=:title, news_content=:content, action_text=:action_text, action_link=:action_link, action_style=:action_style WHERE id=:id ",
                );
                $update = $update->execute([
                    "icon" => $icon,
                    "title" => $title,
                    "content" => $content,
                    "id" => $id,
                    "action_text" => $action_text,
                    "action_link" => $action_link,
                    "action_style" => $action_style,
                ]);

                $responseStatus = "error";
                if ($update):
                    $conn->commit();
                    $referrer = site_url("admin/appearance/news");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $responseStatus = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $responseStatus = "error";
                endif;
            endif;
            echo json_encode([
                "t" => $responseStatus,
                "m" => $errorText,
                "s" => $responseStatus,
                "r" => $referrer,
                "time" => 1,
            ]);
            exit();
        elseif (route(3) == "delete"):
            validateNewsCsrf();
            $id = route(4);
            if (!countRow(["table" => "news", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid announcement";
            else:
                $delete = $conn->prepare("DELETE FROM news WHERE id=:id ");
                $delete->execute(["id" => $id]);
                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/appearance/news");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode([
                "t" => "error",
                "m" => $errorText,
                "s" => $icon,
                "r" => $referrer,
                "time" => 0,
            ]);
            exit();
        elseif (!route(3)):
            $newsList = $conn->prepare("SELECT * FROM news ");
            $newsList->execute([]);
            $newsList = $newsList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/appearance/news"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/appearance/news"));
    endif;
elseif (route(2) == "files"):
    $access = $user["access"]["themes"];

    // Generate CSRF token for file operations
    if (empty($_SESSION["files_csrf_token"])) {
        $_SESSION["files_csrf_token"] = bin2hex(random_bytes(32));
    }
    $filesCsrfToken = $_SESSION["files_csrf_token"];

    function validateFilesCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["files_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/files"));
            exit();
        }
    }

    if ($access):
        // name column is pre-created by migrations

        if (isset($_FILES["logo"]) && is_array($_FILES["logo"])):
            validateFilesCsrf();

            $tmpPath = $_FILES["logo"]["tmp_name"];

            // Size limit: 10MB
            if ($_FILES["logo"]["size"] > 10 * 1024 * 1024) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "File must be under 10MB.";
                header("Location:" . site_url("admin/appearance/files"));
                exit();
            }

            // Server-side MIME detection
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detectedMime = finfo_file($finfo, $tmpPath);
            finfo_close($finfo);

            $allowedMimeMap = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/gif" => "gif",
            ];

            if (isset($allowedMimeMap[$detectedMime])):
                $ext = $allowedMimeMap[$detectedMime];
                $logo_newname = "img/files/" . bin2hex(random_bytes(16)) . "." . $ext;
                $upload_logo = move_uploaded_file(
                    $_FILES["logo"]["tmp_name"],
                    $logo_newname,
                );
                $image_name_input = isset($_POST["image_name"])
                    ? strip_tags($_POST["image_name"])
                    : null;

                if ($upload_logo) {
                    $url = site_url($logo_newname);

                    $insert = $conn->prepare(
                        "INSERT INTO files SET link=:link, date=:date, name=:name",
                    );
                    $insert->execute([
                        "link" => $url,
                        "date" => date("Y-m-d H:i:s"),
                        "name" => $image_name_input,
                    ]);

                    $_SESSION["client"]["data"]["success"] = 1;
                    $_SESSION["client"]["data"]["successText"] =
                        "File uploaded successfully";
                } else {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] =
                        "File upload failed";
                }

                header("Location:" . site_url("admin/appearance/files"));
                exit();
            endif;
        endif;

        $fileList = $conn->prepare("SELECT * FROM files ORDER BY date DESC ");
        $fileList->execute([]);
        $fileList = $fileList->fetchAll(PDO::FETCH_ASSOC);

        if (route(3) == "delete"):
            validateFilesCsrf();
            $id = route(4);

            $fileQuery = $conn->prepare("SELECT * FROM files WHERE id=:id");
            $fileQuery->execute(["id" => $id]);
            $fileRow = $fileQuery->fetch(PDO::FETCH_ASSOC);

            if ($fileRow):
                $localPath = str_replace(site_url(""), "", $fileRow["link"]);
                $localPath = ltrim($localPath, "/");
                // Canonical path containment: prevent directory traversal
                $realPath = realpath($localPath);
                $safeBase = realpath(".");
                if ($realPath && $safeBase && strpos($realPath, $safeBase) === 0 && is_file($realPath)) {
                    unlink($realPath);
                }

                $delete = $conn->prepare("DELETE FROM files WHERE id=:id ");
                $delete->execute(["id" => $id]);

                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] =
                    "File deleted successfully";
            endif;

            header("Location:" . site_url("admin/appearance/files"));
            exit();
        endif;
    endif;

    if (route(5)):
        header("Location:" . site_url("admin/appearance/files"));
    endif;
elseif (route(2) == "decorations"):
    $access = $user["access"]["themes"];

    // Generate CSRF token for decorations operations
    if (empty($_SESSION["decorations_csrf_token"])) {
        $_SESSION["decorations_csrf_token"] = bin2hex(random_bytes(32));
    }
    $decorationsCsrfToken = $_SESSION["decorations_csrf_token"];

    function validateDecorationsCsrf()
    {
        $token = $_POST["_csrf"] ?? "";
        if (empty($token) || !hash_equals($_SESSION["decorations_csrf_token"], $token)) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Invalid security token. Please refresh the page.";
            header("Location:" . site_url("admin/appearance/decorations"));
            exit();
        }
    }

    if ($access):
        if ($_POST):
            validateDecorationsCsrf();
            $is_active = isset($_POST["is_active"])
                ? (int) $_POST["is_active"]
                : 0;

            $snow_fall = isset($_POST["snow_fall"]) && $_POST["snow_fall"] === "true"
                ? "true"
                : "false";
            $garlands = isset($_POST["garlands"]) && $_POST["garlands"] === "true"
                ? "true"
                : "false";
            $fire_works = isset($_POST["fire_works"]) && $_POST["fire_works"] === "true"
                ? "true"
                : "false";
            $toys = isset($_POST["toys"]) && $_POST["toys"] === "true" ? "true" : "false";
            $confetti = isset($_POST["confetti"]) && $_POST["confetti"] === "true"
                ? "true"
                : "false";
            $balloons = isset($_POST["balloons"]) && $_POST["balloons"] === "true"
                ? "true"
                : "false";
            $cursor_trail = isset($_POST["cursor_trail"]) && $_POST["cursor_trail"] === "true"
                ? "true"
                : "false";

            // Validate numeric inputs
            $snowflakes = isset($_POST["snowflakes"]) ? max(10, min(200, (int) $_POST["snowflakes"])) : 50;
            $snow_speed = isset($_POST["snow_speed"]) ? max(1, min(20, (int) $_POST["snow_speed"])) : 5;
            $toy_size = isset($_POST["toy_size"]) ? max(10, min(500, (int) $_POST["toy_size"])) : 50;
            $toy_quantity = isset($_POST["toy_quantity"]) ? max(1, min(100, (int) $_POST["toy_quantity"])) : 20;
            $toy_speed = isset($_POST["toy_speed"]) ? max(1, min(20, (int) $_POST["toy_speed"])) : 3;
            $music_volume = isset($_POST["music_volume"]) ? max(0, min(100, (int) $_POST["music_volume"])) : 50;
            $fire_size = isset($_POST["fire_size"]) ? (string) max(0.1, min(10.0, (float) $_POST["fire_size"])) : "1.0";

            // Validate enum inputs
            $gar_shape = isset($_POST["gar_shape"]) && in_array($_POST["gar_shape"], ["round", "star"], true)
                ? $_POST["gar_shape"]
                : "round";
            $gar_style = isset($_POST["gar_style"]) && in_array($_POST["gar_style"], ["classic", "warm", "cool"], true)
                ? $_POST["gar_style"]
                : "classic";
            $fire_speed = isset($_POST["fire_speed"]) && in_array($_POST["fire_speed"], ["slow", "medium", "fast"], true)
                ? $_POST["fire_speed"]
                : "slow";
            $toy_launch = isset($_POST["toy_launch"]) && in_array($_POST["toy_launch"], ["infinite", "1"], true)
                ? $_POST["toy_launch"]
                : "infinite";

            $toy_a = isset($_POST["toy_a"]) ? 1 : 0;
            $toy_b = isset($_POST["toy_b"]) ? 1 : 0;
            $toy_c = isset($_POST["toy_c"]) ? 1 : 0;
            $toy_d = isset($_POST["toy_d"]) ? 1 : 0;
            $toy_e = isset($_POST["toy_e"]) ? 1 : 0;
            $toy_f = isset($_POST["toy_f"]) ? 1 : 0;
            $toy_g = isset($_POST["toy_g"]) ? 1 : 0;
            $toy_h = isset($_POST["toy_h"]) ? 1 : 0;
            $toy_i = isset($_POST["toy_i"]) ? 1 : 0;
            $toy_j = isset($_POST["toy_j"]) ? 1 : 0;
            $toy_k = isset($_POST["toy_k"]) ? 1 : 0;
            $toy_l = isset($_POST["toy_l"]) ? 1 : 0;

            $music_file = $decoration["music_file"] ?? "";
            if (
                isset($_FILES["music_upload"]) &&
                $_FILES["music_upload"]["error"] == 0
            ) {
                $tmpPath = $_FILES["music_upload"]["tmp_name"];

                // Size limit: 20MB
                if ($_FILES["music_upload"]["size"] > 20 * 1024 * 1024) {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Audio file must be under 20MB.";
                } else {
                    // Server-side MIME detection
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = finfo_file($finfo, $tmpPath);
                    finfo_close($finfo);

                    $allowedMimeMap = [
                        "audio/mpeg" => "mp3",
                        "audio/wav" => "wav",
                        "audio/x-wav" => "wav",
                        "audio/mp3" => "mp3",
                    ];

                    if (!isset($allowedMimeMap[$detectedMime])) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Invalid audio type. Only MP3 and WAV are allowed.";
                    } else {
                        $ext = $allowedMimeMap[$detectedMime];
                        $target_dir = "assets/uploads/music/";
                        if (!file_exists($target_dir)) {
                            mkdir($target_dir, 0777, true);
                        }
                        $new_filename = bin2hex(random_bytes(16)) . "." . $ext;
                        $target_file = $target_dir . $new_filename;

                        if (
                            move_uploaded_file(
                                $tmpPath,
                                $target_file,
                            )
                        ) {
                            $music_file = $target_file;
                        }
                    }
                }
            }

            $check = $conn->query("SELECT id FROM decoration WHERE id=1");
            if ($check->rowCount() == 0) {
                $conn->query("INSERT INTO decoration (id) VALUES (1)");
            }

            // decoration columns are pre-created by migrations

            $update = $conn->prepare("UPDATE decoration SET
                is_active=:is_active,
                snow_fall=:snow_fall,
                garlands=:garlands,
                fire_works=:fire_works,
                toys=:toys,
                confetti=:confetti,
                balloons=:balloons,
                cursor_trail=:cursor_trail,
                music_file=:music_file,
                music_volume=:music_volume,
                snowflakes=:snowflakes,
                snow_speed=:snow_speed,
                gar_shape=:gar_shape,
                gar_style=:gar_style,
                fire_size=:fire_size,
                fire_speed=:fire_speed,
                toy_size=:toy_size,
                toy_quantity=:toy_quantity,
                toy_speed=:toy_speed,
                toy_launch=:toy_launch,
                toy_a=:toy_a, toy_b=:toy_b, toy_c=:toy_c, toy_d=:toy_d,
                toy_e=:toy_e, toy_f=:toy_f, toy_g=:toy_g, toy_h=:toy_h,
                toy_i=:toy_i, toy_j=:toy_j, toy_k=:toy_k, toy_l=:toy_l
                WHERE id=1");

            $result = $update->execute([
                "is_active" => $is_active,
                "snow_fall" => $snow_fall,
                "garlands" => $garlands,
                "fire_works" => $fire_works,
                "toys" => $toys,
                "confetti" => $confetti,
                "balloons" => $balloons,
                "cursor_trail" => $cursor_trail,
                "music_file" => $music_file,
                "music_volume" => $music_volume,
                "snowflakes" => $snowflakes,
                "snow_speed" => $snow_speed,
                "gar_shape" => $gar_shape,
                "gar_style" => $gar_style,
                "fire_size" => $fire_size,
                "fire_speed" => $fire_speed,
                "toy_size" => $toy_size,
                "toy_quantity" => $toy_quantity,
                "toy_speed" => $toy_speed,
                "toy_launch" => $toy_launch,
                "toy_a" => $toy_a,
                "toy_b" => $toy_b,
                "toy_c" => $toy_c,
                "toy_d" => $toy_d,
                "toy_e" => $toy_e,
                "toy_f" => $toy_f,
                "toy_g" => $toy_g,
                "toy_h" => $toy_h,
                "toy_i" => $toy_i,
                "toy_j" => $toy_j,
                "toy_k" => $toy_k,
                "toy_l" => $toy_l,
            ]);

            if ($result):
                $success = 1;
                $successText = "Settings updated successfully";
                $referrer = site_url("admin/appearance/decorations");
            else:
                $error = 1;
                $errorText = "Operation failed";
            endif;
        endif;

        $decoration = $conn
            ->query("SELECT * FROM decoration WHERE id=1")
            ->fetch(PDO::FETCH_ASSOC);
        if (!$decoration) {
            $conn->query("INSERT INTO decoration (id) VALUES (1)");
            $decoration = $conn
                ->query("SELECT * FROM decoration WHERE id=1")
                ->fetch(PDO::FETCH_ASSOC);
        }
    endif;
endif;

require admin_view("appearance");
