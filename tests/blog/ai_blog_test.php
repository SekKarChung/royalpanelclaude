<?php
/** AI auto-blog: scheduling, reply parsing, key storage and wiring. No database or network. */
date_default_timezone_set("UTC");
$root = realpath(__DIR__ . "/../..");
require $root . "/core/lib/ai_blog.php";

$failures = 0;
function check(bool $ok, string $label): void
{
    global $failures;
    if (!$ok) $failures++;
    echo ($ok ? "  ok   " : "  FAIL ") . $label . "\n";
}

// Scheduling. 2026-11-14 is a Saturday.
$at = static fn(string $s): int => strtotime($s . " UTC");
$base = ["run_time" => "09:00", "weekdays" => "1,4", "month_day" => 31, "interval_hours" => 72];
check(aiBlogNextRun(["frequency" => "daily"] + $base, $at("2026-11-14 08:00")) === $at("2026-11-14 09:00"), "daily: later today");
check(aiBlogNextRun(["frequency" => "daily"] + $base, $at("2026-11-14 09:00")) === $at("2026-11-15 09:00"), "daily: slot is strictly after now");
check(aiBlogNextRun(["frequency" => "weekly"] + $base, $at("2026-11-14 10:00")) === $at("2026-11-16 09:00"), "weekly: next Monday");
check(aiBlogNextRun(["frequency" => "weekly"] + $base, $at("2026-11-16 09:30")) === $at("2026-11-19 09:00"), "weekly: then Thursday");
check(aiBlogNextRun(["frequency" => "monthly"] + $base, $at("2026-11-14 10:00")) === $at("2026-11-28 09:00"), "monthly: day is capped at 28");
check(aiBlogNextRun(["frequency" => "custom"] + $base, $at("2026-11-14 10:00")) === $at("2026-11-15 09:00"), "custom: first run at the next run time");
check(aiBlogNextRun(["frequency" => "custom"] + $base, $at("2026-11-15 09:02"), $at("2026-11-15 09:00")) === $at("2026-11-18 09:00"), "custom: every 72 hours from the slot");
check(aiBlogNextRun(["frequency" => "custom"] + $base, $at("2026-11-30 12:00"), $at("2026-11-15 09:00")) === $at("2026-12-03 09:00"), "custom: missed slots are skipped, not replayed");
check(aiBlogNormalizeTime("25:00") === "09:00" && aiBlogNormalizeTime("23:59") === "23:59", "invalid times fall back");

// Topic rotation.
$campaign = ["topics" => "One\n\nTwo\n", "topic_cursor" => 1, "niche" => "", "keywords" => ""];
check(aiBlogPickTopic($campaign) === "Two", "topics are used in order");
check(aiBlogPickTopic(["topic_cursor" => 2] + $campaign) === "One", "list wraps when there is no subject area");
check(aiBlogPickTopic(["topic_cursor" => 2, "niche" => "SMM"] + $campaign) === null, "model chooses once the list is used up");

// Reply parsing.
$reply = "```json\n" . json_encode([
    "title" => "<b>Hello</b> World",
    "meta_keywords" => ["a", "b"],
    "content_html" => "<h2>Hi</h2><p>Body</p>",
    "faqs" => [["question" => "Q?", "answer" => "A."], ["question" => "", "answer" => "x"], "junk"],
    "inline_images" => [["prompt" => "a cat", "alt" => "Cat"]],
]) . "\n```";
$article = aiBlogParseArticle($reply);
check($article["title"] === "Hello World" && $article["meta_title"] === "Hello World", "title is plain text and seeds the meta title");
check($article["meta_keywords"] === "a, b" && count($article["faqs"]) === 1 && $article["inline_images"][0]["alt"] === "Cat", "keywords, FAQs and images are normalized");
check(aiBlogParseArticle("Sure! " . json_encode(["title" => "T", "content_html" => "<p>x</p>"]) . " Done.")["title"] === "T", "JSON wrapped in chatter is still read");
$threw = false;
try { aiBlogParseArticle("not json"); } catch (RuntimeException $e) { $threw = true; }
check($threw, "non-JSON replies are rejected");
$threw = false;
try { aiBlogParseArticle(json_encode(["title" => "T", "content_html" => "<p> </p>"])); } catch (RuntimeException $e) { $threw = true; }
check($threw, "an empty article body is rejected");

// Generated HTML goes through the same cleaner as the editor.
$clean = blogSanitizeHtml('<h2 onclick="x()">T</h2><script>alert(1)</script><p><a href="javascript:alert(1)">l</a></p>');
check(!str_contains($clean, "onclick") && !str_contains($clean, "<script") && !str_contains($clean, "javascript:"), "generated HTML is sanitized");

// Slugs, key storage, endpoint rules.
check(aiBlogSlug("Hello, World! 10 Tips") === "hello-world-10-tips", "slug is url safe");
check(blogSlugBase("12") === "post-12" && blogSlugBase("1e2") === "post-1e2", "numeric slugs do not collide with public ID routes");
check(blogSlugBase("") === "post", "empty titles after slug conversion have a usable URL");
check(blogStoreUpload(["error" => UPLOAD_ERR_NO_FILE], sys_get_temp_dir()) === null, "omitting an optional image preserves the post");
$threw = false;
try { blogStoreUpload(["error" => UPLOAD_ERR_PARTIAL], sys_get_temp_dir()); } catch (RuntimeException $e) { $threw = true; }
check($threw, "partial uploads stop the post save");
$stored = aiBlogEncryptKey("sk-test-123", "app-secret");
check($stored !== "sk-test-123" && !str_contains($stored, "sk-test") && aiBlogDecryptKey($stored, "app-secret") === "sk-test-123", "API keys are encrypted at rest");
$threw = false;
try { aiBlogDecryptKey($stored, "other-secret"); } catch (RuntimeException $e) { $threw = true; }
check($threw, "a key cannot be read with a different secret");
foreach (["http://api.openai.com/v1", "https://127.0.0.1/v1", "https://10.0.0.5/v1", "https://169.254.169.254/latest", "https://user:pw@8.8.8.8/v1"] as $bad) {
    $threw = false;
    try { aiBlogPinEndpoint($bad); } catch (RuntimeException $e) { $threw = true; }
    check($threw, "endpoint rejected: " . $bad);
}
check(aiBlogPinEndpoint("https://8.8.8.8/v1") === ["8.8.8.8:443:8.8.8.8"], "public endpoint is pinned to its address");

// Image validation.
$threw = false;
try { aiBlogSaveImage("<?php echo 1;", sys_get_temp_dir()); } catch (RuntimeException $e) { $threw = true; }
check($threw, "non-image bytes are never written");

// Wiring.
$schedule = require $root . "/core/lib/cron_schedule.php";
$job = null;
foreach ($schedule["jobs"] as $candidate) if ($candidate["file"] === "ai_blog_generate.php") $job = $candidate;
check($job !== null && !isset($job["scope"]) && ($job["timeout"] ?? 0) > $schedule["timeout"], "cron job is registered for every panel with a longer timeout");
check(is_file($root . "/core/module/client/cron/ai_blog_generate.php"), "cron script exists");
$registry = require $root . "/core/module/admin/migrations/migration_registry.php";
check(isset($registry["20261202_ai_blog.php"]), "migration is registered");
$schema = file_get_contents($root . "/db/schema.sql");
foreach (["ai_blog_providers", "ai_blog_campaigns", "ai_blog_runs"] as $table) {
    check(str_contains($schema, "CREATE TABLE IF NOT EXISTS `$table`"), "base schema has $table");
}
$admin = file_get_contents($root . "/core/lib/ai_blog_admin.php");
check(str_contains($admin, "validateBlogCsrf();"), "admin actions check the CSRF token");
$list = file_get_contents($root . "/core/lib/ai_blog_admin.php");
check(!preg_match('/SELECT \*\s+FROM ai_blog_providers ORDER/', $list) && !str_contains(file_get_contents($root . "/core/temp/admin/appearance/blog-ai.php"), "api_key_enc"), "stored keys are never sent to the page");

echo $failures === 0 ? "AI blog checks passed\n" : "AI blog checks FAILED: $failures\n";
exit($failures === 0 ? 0 : 1);
