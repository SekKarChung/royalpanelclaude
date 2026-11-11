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
                require __DIR__ . "/appearance_builder.php";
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
