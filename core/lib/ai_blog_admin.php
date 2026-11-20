<?php
/** Admin controller for admin/appearance/blog/ai (AI auto-blog). */

require_once __DIR__ . "/ai_blog.php";

function aiBlogAdminRedirect(bool $ok, string $message, string $query = ""): void
{
    // The appearance templates print the flash text unescaped.
    $_SESSION["client"]["data"] = $ok
        ? ["success" => 1, "successText" => htmlspecialchars($message, ENT_QUOTES, "UTF-8")]
        : ["error" => 1, "errorText" => htmlspecialchars($message, ENT_QUOTES, "UTF-8")];
    header("Location:" . site_url("admin/appearance/blog/ai" . $query));
    exit();
}

function aiBlogAdminText(string $key, int $max): string
{
    return mb_substr(trim(strip_tags((string) ($_POST[$key] ?? ""))), 0, $max);
}

/** Handles POST actions (then redirects) and returns the data the page shows. */
function aiBlogAdminHandle(PDO|LoggedPDO $conn, array $config): array
{
    $view = [
        "installed" => aiBlogTablesInstalled($conn),
        "catalog" => aiBlogProviderCatalog(),
        "providers" => [],
        "campaigns" => [],
        "runs" => [],
        "categories" => [],
        "editProvider" => null,
        "editCampaign" => null,
    ];
    if (!$view["installed"]) {
        return $view;
    }
    $secret = (string) ($config["cron_secret_key"] ?? "");
    $catalog = $view["catalog"];

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        validateBlogCsrf();
        $action = (string) ($_POST["ai_action"] ?? "");
        $id = (int) ($_POST["id"] ?? 0);
        try {
            if ($action === "save_provider") {
                $type = (string) ($_POST["provider"] ?? "");
                if (!isset($catalog[$type])) throw new RuntimeException("Choose a provider.");
                $label = aiBlogAdminText("label", 100);
                if ($label === "") $label = $catalog[$type]["name"];
                $baseUrl = aiBlogAdminText("base_url", 255);
                if ($type === "custom" && $baseUrl === "") throw new RuntimeException("A custom provider needs an API URL.");
                if ($baseUrl !== "") aiBlogPinEndpoint($baseUrl);
                $textModel = aiBlogAdminText("text_model", 120);
                $imageModel = aiBlogAdminText("image_model", 120);
                if ($textModel === "" && $imageModel === "") throw new RuntimeException("Enter a text model, an image model, or both.");
                $apiKey = trim((string) ($_POST["api_key"] ?? ""));
                $status = !empty($_POST["status"]) ? 1 : 0;
                if ($id > 0) {
                    $existing = aiBlogLoadProvider($conn, $id);
                    if ($existing === null) throw new RuntimeException("Model connection not found.");
                    $newBase = aiBlogProviderBase(["provider" => $type, "base_url" => $baseUrl]);
                    if ($apiKey === "" && ($type !== $existing["provider"] || $newBase !== aiBlogProviderBase($existing))) {
                        throw new RuntimeException("Enter a new API key when changing the provider or API URL.");
                    }
                    $affected = $conn->prepare("SELECT name FROM ai_blog_campaigns WHERE status='active' AND ((text_provider_id=? AND ?=1) OR (image_provider_id=? AND ?=1)) ORDER BY id LIMIT 1");
                    $affected->execute([$id, (int) (!$status || $textModel === ""), $id, (int) (!$status || $imageModel === "")]);
                    if (($name = $affected->fetchColumn()) !== false) throw new RuntimeException("Pause or reconfigure schedule " . $name . " before disabling its model.");
                    $encrypted = $apiKey !== "" ? aiBlogEncryptKey($apiKey, $secret) : $existing["api_key_enc"];
                    $conn->prepare("UPDATE ai_blog_providers SET label=?, provider=?, base_url=?, api_key_enc=?, text_model=?, image_model=?, status=? WHERE id=?")
                        ->execute([$label, $type, $baseUrl !== "" ? $baseUrl : null, $encrypted, $textModel, $imageModel, $status, $id]);
                } else {
                    if ($apiKey === "") throw new RuntimeException("Enter the API key.");
                    $conn->prepare("INSERT INTO ai_blog_providers SET label=?, provider=?, base_url=?, api_key_enc=?, text_model=?, image_model=?, status=?, created_at=?")
                        ->execute([$label, $type, $baseUrl !== "" ? $baseUrl : null, aiBlogEncryptKey($apiKey, $secret), $textModel, $imageModel, $status, date("Y-m-d H:i:s")]);
                }
                aiBlogAdminRedirect(true, "Model connection saved.");
            } elseif ($action === "delete_provider") {
                $used = $conn->prepare("SELECT COUNT(*) FROM ai_blog_campaigns WHERE text_provider_id=? OR image_provider_id=?");
                $used->execute([$id, $id]);
                if ((int) $used->fetchColumn() > 0) throw new RuntimeException("This connection is used by a schedule. Change or delete the schedule first.");
                $conn->prepare("DELETE FROM ai_blog_providers WHERE id=?")->execute([$id]);
                aiBlogAdminRedirect(true, "Model connection deleted.");
            } elseif ($action === "test_provider") {
                $provider = aiBlogLoadProvider($conn, $id);
                if ($provider === null) throw new RuntimeException("Model connection not found.");
                $models = aiBlogListModels($provider, aiBlogDecryptKey((string) $provider["api_key_enc"], $secret));
                $missing = [];
                foreach (["text_model", "image_model"] as $field) {
                    if ($provider[$field] !== "" && $provider[$field] !== null && $models !== [] && !in_array($provider[$field], $models, true)) $missing[] = $provider[$field];
                }
                $message = "Connection to \"" . $provider["label"] . "\" works. " . count($models) . " models available"
                    . ($models !== [] ? ": " . implode(", ", array_slice($models, 0, 60)) . (count($models) > 60 ? ", ..." : "") : ".");
                if ($missing !== []) $message .= " Note: not in that list: " . implode(", ", $missing) . " - check the model ID.";
                aiBlogAdminRedirect(true, $message);
            } elseif ($action === "save_campaign") {
                $name = aiBlogAdminText("name", 150);
                if ($name === "") throw new RuntimeException("Give the schedule a name.");
                $textProvider = aiBlogLoadProvider($conn, (int) ($_POST["text_provider_id"] ?? 0));
                if ($textProvider === null || !(int) $textProvider["status"] || trim((string) $textProvider["text_model"]) === "") throw new RuntimeException("Choose a writing model (a connection with a text model).");
                $imageProviderId = (int) ($_POST["image_provider_id"] ?? 0);
                if ($imageProviderId > 0) {
                    $imageProvider = aiBlogLoadProvider($conn, $imageProviderId);
                    if ($imageProvider === null || !(int) $imageProvider["status"] || trim((string) $imageProvider["image_model"]) === "") throw new RuntimeException("The image connection has no image model.");
                }
                $topics = mb_substr(trim((string) ($_POST["topics"] ?? "")), 0, 20000);
                $niche = aiBlogAdminText("niche", 255);
                $keywords = mb_substr(trim(strip_tags((string) ($_POST["keywords"] ?? ""))), 0, 5000);
                if ($topics === "" && $niche === "" && $keywords === "") throw new RuntimeException("Enter a subject area, keywords or a topic list so the AI knows what to write about.");
                $frequency = (string) ($_POST["frequency"] ?? "daily");
                if (!in_array($frequency, ["daily", "weekly", "monthly", "custom"], true)) $frequency = "daily";
                $weekdays = implode(",", aiBlogParseWeekdays(implode(",", array_map("strval", (array) ($_POST["weekdays"] ?? [])))));
                $intervalValue = max(1, (int) ($_POST["interval_value"] ?? 1));
                $intervalHours = min(8760, $intervalValue * (($_POST["interval_unit"] ?? "days") === "hours" ? 1 : 24));
                $categoryIds = implode(",", array_slice(array_unique(array_filter(array_map("intval", (array) ($_POST["categories"] ?? [])))), 0, 30));
                $row = [
                    "name" => $name,
                    "status" => ($_POST["status"] ?? "active") === "paused" ? "paused" : "active",
                    "text_provider_id" => (int) $textProvider["id"],
                    "image_provider_id" => $imageProviderId > 0 ? $imageProviderId : null,
                    "niche" => $niche,
                    "topics" => $topics,
                    "keywords" => $keywords,
                    "language" => aiBlogAdminText("language", 60) ?: "English",
                    "tone" => aiBlogAdminText("tone", 60) ?: "Friendly and professional",
                    "word_count" => min(3000, max(300, (int) ($_POST["word_count"] ?? 1000))),
                    "faq_count" => min(10, max(0, (int) ($_POST["faq_count"] ?? 0))),
                    "featured_image" => !empty($_POST["featured_image"]) ? 1 : 0,
                    "inline_images" => min(3, max(0, (int) ($_POST["inline_images"] ?? 0))),
                    "image_style" => aiBlogAdminText("image_style", 255),
                    "category_ids" => $categoryIds,
                    "publish_status" => ($_POST["publish_status"] ?? "published") === "draft" ? "draft" : "published",
                    "custom_instructions" => mb_substr(trim((string) ($_POST["custom_instructions"] ?? "")), 0, 5000),
                    "frequency" => $frequency,
                    "run_time" => aiBlogNormalizeTime((string) ($_POST["run_time"] ?? "09:00")),
                    "weekdays" => $weekdays,
                    "month_day" => min(28, max(1, (int) ($_POST["month_day"] ?? 1))),
                    "interval_hours" => $intervalHours,
                ];
                $row["next_run_at"] = aiBlogNextRun($row, time());
                $assignments = implode(", ", array_map(static fn($column) => "`$column`=?", array_keys($row)));
                if ($id > 0) {
                    $conn->prepare("UPDATE ai_blog_campaigns SET $assignments, fail_count=0 WHERE id=?")->execute([...array_values($row), $id]);
                } else {
                    $conn->prepare("INSERT INTO ai_blog_campaigns SET $assignments, created_at=?")->execute([...array_values($row), date("Y-m-d H:i:s")]);
                }
                aiBlogAdminRedirect(true, "Schedule saved. Next post: " . date("D, d M Y H:i", $row["next_run_at"]) . ".");
            } elseif ($action === "delete_campaign") {
                $conn->prepare("DELETE FROM ai_blog_campaigns WHERE id=?")->execute([$id]);
                aiBlogAdminRedirect(true, "Schedule deleted. Posts it already created are kept.");
            } elseif ($action === "toggle_campaign") {
                $stmt = $conn->prepare("SELECT * FROM ai_blog_campaigns WHERE id=?");
                $stmt->execute([$id]);
                $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$campaign) throw new RuntimeException("Schedule not found.");
                if ($campaign["status"] === "active") {
                    $conn->prepare("UPDATE ai_blog_campaigns SET status='paused' WHERE id=?")->execute([$id]);
                    aiBlogAdminRedirect(true, "Schedule paused.");
                }
                foreach (["text" => $campaign["text_provider_id"], "image" => $campaign["image_provider_id"]] as $role => $providerId) {
                    if ($role === "image" && !$providerId) continue;
                    $provider = aiBlogLoadProvider($conn, (int) $providerId);
                    if (empty($provider["status"]) || trim((string) ($provider[$role . "_model"] ?? "")) === "") {
                        throw new RuntimeException("Choose an enabled " . $role . " model before resuming.");
                    }
                }
                $next = aiBlogNextRun($campaign, time());
                $conn->prepare("UPDATE ai_blog_campaigns SET status='active', fail_count=0, next_run_at=? WHERE id=?")->execute([$next, $id]);
                aiBlogAdminRedirect(true, "Schedule resumed. Next post: " . date("D, d M Y H:i", $next) . ".");
            } elseif ($action === "run_now") {
                $stmt = $conn->prepare("SELECT * FROM ai_blog_campaigns WHERE id=?");
                $stmt->execute([$id]);
                $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$campaign) throw new RuntimeException("Schedule not found.");
                // Generation can take a few minutes: keep going if the browser gives up, and free the session meanwhile.
                @set_time_limit(330);
                ignore_user_abort(true);
                session_write_close();
                $result = aiBlogRunCampaign($conn, $campaign, "manual", [
                    "root" => PATH,
                    "secret" => $secret,
                    "site" => ["name" => (string) ($GLOBALS["settings"]["site_name"] ?? ""), "url" => site_url("")],
                    "budget" => 280,
                ]);
                @session_start();
                if (!$result["ok"]) aiBlogAdminRedirect(false, "Generation failed: " . $result["note"]);
                aiBlogAdminRedirect(true, "Post created" . ($campaign["publish_status"] === "draft" ? " as a draft" : " and published") . ": \"" . $result["title"] . "\"." . ($result["note"] !== "" ? " " . $result["note"] : ""));
            }
        } catch (Throwable $e) {
            if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
            $back = $action === "save_provider" && $id > 0 ? "?edit_provider=" . $id : ($action === "save_campaign" && $id > 0 ? "?edit_campaign=" . $id : "");
            aiBlogAdminRedirect(false, $e instanceof PDOException ? "Database error. Nothing was saved." : mb_substr($e->getMessage(), 0, 400), $back);
        }
        aiBlogAdminRedirect(false, "Unknown action.");
    }

    $view["providers"] = $conn->query("SELECT id, label, provider, base_url, text_model, image_model, status FROM ai_blog_providers ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $view["campaigns"] = $conn->query("SELECT * FROM ai_blog_campaigns ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $view["runs"] = $conn->query(
        "SELECT r.*, c.name AS campaign_name, b.url AS post_url, b.blog_status AS post_status
           FROM ai_blog_runs r
           LEFT JOIN ai_blog_campaigns c ON c.id = r.campaign_id
           LEFT JOIN blogs b ON b.id = r.post_id
          ORDER BY r.id DESC LIMIT 25",
    )->fetchAll(PDO::FETCH_ASSOC);
    $view["categories"] = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($view["providers"] as $provider) {
        if ((int) $provider["id"] === (int) ($_GET["edit_provider"] ?? 0)) $view["editProvider"] = $provider;
    }
    foreach ($view["campaigns"] as $campaign) {
        if ((int) $campaign["id"] === (int) ($_GET["edit_campaign"] ?? 0)) $view["editCampaign"] = $campaign;
    }
    return $view;
}
