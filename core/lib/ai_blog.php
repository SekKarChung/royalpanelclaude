<?php
/**
 * AI auto-blog: model connections, article + image generation, scheduling.
 *
 * Used by the admin page (admin/appearance/blog/ai) and by the
 * ai_blog_generate.php cron job. Everything here is plain functions over PDO
 * so both entry points share one code path.
 */

require_once __DIR__ . "/blog_content.php";

/** Supported providers. "protocol" picks the request format. */
function aiBlogProviderCatalog(): array
{
    return [
        "openai" => ["name" => "OpenAI", "protocol" => "openai", "base_url" => "https://api.openai.com/v1", "text_model" => "gpt-4.1", "image_model" => "gpt-image-1", "images" => true],
        "anthropic" => ["name" => "Anthropic Claude", "protocol" => "anthropic", "base_url" => "https://api.anthropic.com/v1", "text_model" => "claude-opus-5-5", "image_model" => "", "images" => false],
        "gemini" => ["name" => "Google Gemini", "protocol" => "gemini", "base_url" => "https://generativelanguage.googleapis.com/v1beta", "text_model" => "gemini-2.5-flash", "image_model" => "imagen-4.0-generate-001", "images" => true],
        "openrouter" => ["name" => "OpenRouter", "protocol" => "openai", "base_url" => "https://openrouter.ai/api/v1", "text_model" => "openai/gpt-4.1", "image_model" => "", "images" => false],
        "deepseek" => ["name" => "DeepSeek", "protocol" => "openai", "base_url" => "https://api.deepseek.com/v1", "text_model" => "deepseek-chat", "image_model" => "", "images" => false],
        "groq" => ["name" => "Groq", "protocol" => "openai", "base_url" => "https://api.groq.com/openai/v1", "text_model" => "llama-3.3-70b-versatile", "image_model" => "", "images" => false],
        "mistral" => ["name" => "Mistral", "protocol" => "openai", "base_url" => "https://api.mistral.ai/v1", "text_model" => "mistral-large-latest", "image_model" => "", "images" => false],
        "xai" => ["name" => "xAI Grok", "protocol" => "openai", "base_url" => "https://api.x.ai/v1", "text_model" => "grok-4", "image_model" => "grok-2-image", "images" => true],
        "custom" => ["name" => "Custom (OpenAI-compatible)", "protocol" => "openai", "base_url" => "", "text_model" => "", "image_model" => "", "images" => true],
    ];
}

function aiBlogTablesInstalled(PDO|LoggedPDO $conn): bool
{
    try {
        $conn->query("SELECT 1 FROM ai_blog_campaigns LIMIT 1");
        $conn->query("SELECT 1 FROM ai_blog_providers LIMIT 1");
        $conn->query("SELECT 1 FROM ai_blog_runs LIMIT 1");
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

// ── API key storage ─────────────────────────────────────────────────────────

/** Keys are encrypted with a key derived from the panel's CRON_SECRET_KEY. */
function aiBlogCipherKey(string $appSecret): string
{
    if ($appSecret === "") throw new RuntimeException("CRON_SECRET_KEY is not set; API keys cannot be stored.");
    return hash_hmac("sha256", "royalpanel-ai-blog-key-v1", $appSecret, true);
}

function aiBlogEncryptKey(string $plaintext, string $appSecret): string
{
    $iv = random_bytes(12);
    $tag = "";
    $cipher = openssl_encrypt($plaintext, "aes-256-gcm", aiBlogCipherKey($appSecret), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException("Could not encrypt the API key.");
    return "v1:" . base64_encode($iv . $tag . $cipher);
}

function aiBlogDecryptKey(string $stored, string $appSecret): string
{
    $raw = str_starts_with($stored, "v1:") ? base64_decode(substr($stored, 3), true) : false;
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException("Stored API key is unreadable. Re-enter it on the AI Auto Blog page.");
    $plain = openssl_decrypt(substr($raw, 28), "aes-256-gcm", aiBlogCipherKey($appSecret), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException("Stored API key could not be decrypted (did CRON_SECRET_KEY change?). Re-enter it on the AI Auto Blog page.");
    return $plain;
}

// ── HTTP ────────────────────────────────────────────────────────────────────

/**
 * Outbound calls go to admin-supplied URLs, so they must be HTTPS and resolve
 * to public addresses only. The resolved address is pinned for the request.
 * AI_BLOG_ALLOW_INSECURE_ENDPOINTS=1 (server environment) lifts this for local
 * model servers.
 */
function aiBlogPinEndpoint(string $url): array
{
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts["scheme"] ?? ""));
    $host = (string) ($parts["host"] ?? "");
    if ($host === "" || isset($parts["user"]) || isset($parts["pass"])) throw new RuntimeException("Invalid API URL.");
    if (getenv("AI_BLOG_ALLOW_INSECURE_ENDPOINTS") === "1") {
        if ($scheme !== "https" && $scheme !== "http") throw new RuntimeException("Invalid API URL.");
        return [];
    }
    if ($scheme !== "https") throw new RuntimeException("API URLs must use https://");
    $bare = trim($host, "[]");
    $ips = filter_var($bare, FILTER_VALIDATE_IP) ? [$bare] : (gethostbynamel($host) ?: []);
    if ($ips === []) throw new RuntimeException("Could not resolve API host: " . $host);
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException("API host resolves to a private or reserved address.");
        }
    }
    $port = (int) ($parts["port"] ?? 443);
    return [$host . ":" . $port . ":" . $ips[0]];
}

/** @return array{status:int, body:string} */
function aiBlogHttp(string $method, string $url, array $headers, ?array $json, int $timeout): array
{
    $pin = aiBlogPinEndpoint($url);
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => max(5, $timeout),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($pin !== []) {
        $options[CURLOPT_RESOLVE] = $pin;
        $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    if ($json !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $options[CURLOPT_HTTPHEADER][] = "Content-Type: application/json";
    }
    curl_setopt_array($ch, $options);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false) throw new RuntimeException("Request failed: " . ($error !== "" ? $error : "no response"));
    return ["status" => $status, "body" => (string) $body];
}

/** Decode a provider response, turning HTTP errors into a short readable message. */
function aiBlogDecodeResponse(array $response, string $who): array
{
    $data = json_decode($response["body"], true);
    if ($response["status"] < 200 || $response["status"] >= 300) {
        $message = "";
        if (is_array($data)) {
            $err = $data["error"] ?? ($data[0]["error"] ?? null);
            $message = is_array($err) ? (string) ($err["message"] ?? json_encode($err)) : (string) ($err ?? ($data["message"] ?? ""));
        }
        if ($message === "") $message = trim(strip_tags(substr($response["body"], 0, 200)));
        throw new RuntimeException($who . " returned HTTP " . $response["status"] . ": " . mb_substr($message, 0, 300));
    }
    if (!is_array($data)) throw new RuntimeException($who . " returned an unreadable response.");
    return $data;
}

function aiBlogProviderBase(array $provider): string
{
    $catalog = aiBlogProviderCatalog();
    $base = trim((string) ($provider["base_url"] ?? ""));
    if ($base === "") $base = $catalog[$provider["provider"]]["base_url"] ?? "";
    if ($base === "") throw new RuntimeException("This model connection has no API URL.");
    return rtrim($base, "/");
}

function aiBlogProviderProtocol(array $provider): string
{
    return aiBlogProviderCatalog()[$provider["provider"]]["protocol"] ?? "openai";
}

function aiBlogAuthHeaders(string $protocol, string $apiKey): array
{
    if ($protocol === "anthropic") return ["x-api-key: " . $apiKey, "anthropic-version: 2026-10-21"];
    if ($protocol === "gemini") return ["x-goog-api-key: " . $apiKey];
    return ["Authorization: Bearer " . $apiKey];
}

/** Model IDs the key can use. Doubles as the "test connection" call. */
function aiBlogListModels(array $provider, string $apiKey): array
{
    $protocol = aiBlogProviderProtocol($provider);
    $url = aiBlogProviderBase($provider) . "/models" . ($protocol === "gemini" ? "?pageSize=200" : "");
    $data = aiBlogDecodeResponse(aiBlogHttp("GET", $url, aiBlogAuthHeaders($protocol, $apiKey), null, 25), "Provider");
    $ids = [];
    foreach (($data["data"] ?? $data["models"] ?? []) as $model) {
        $id = (string) ($model["id"] ?? $model["name"] ?? "");
        if ($id !== "") $ids[] = preg_replace('~^models/~', "", $id);
    }
    sort($ids);
    return $ids;
}

// ── Text generation ─────────────────────────────────────────────────────────

/** Returns the model's raw text reply. */
function aiBlogGenerateText(array $provider, string $apiKey, string $system, string $user, int $timeout): string
{
    $model = trim((string) ($provider["text_model"] ?? ""));
    if ($model === "") throw new RuntimeException("No text model is set on \"" . $provider["label"] . "\".");
    $protocol = aiBlogProviderProtocol($provider);
    $base = aiBlogProviderBase($provider);
    $headers = aiBlogAuthHeaders($protocol, $apiKey);

    if ($protocol === "anthropic") {
        $body = ["model" => $model, "max_tokens" => 16000, "system" => $system, "messages" => [["role" => "user", "content" => $user]]];
        // Newer Claude models can decline a request; let the API retry it on a fallback model.
        $withFallback = (bool) preg_match('~^claude-(fable-5-[12]|opus-5(-5)?|sonnet-5-5)$~', $model);
        $response = null;
        if ($withFallback) {
            $response = aiBlogHttp("POST", $base . "/messages", array_merge($headers, ["anthropic-beta: server-side-fallback-2026-07-01"]), $body + ["fallbacks" => "default"], $timeout);
            if ($response["status"] === 400) $response = null;
        }
        if ($response === null) $response = aiBlogHttp("POST", $base . "/messages", $headers, $body, $timeout);
        $data = aiBlogDecodeResponse($response, "Claude");
        $stop = (string) ($data["stop_reason"] ?? "");
        if ($stop === "refusal") throw new RuntimeException("Claude declined to write this article. Try a different topic or wording.");
        if ($stop === "max_tokens") throw new RuntimeException("The article was cut off before it finished. Lower the word count.");
        $text = "";
        foreach (($data["content"] ?? []) as $block) {
            if (($block["type"] ?? "") === "text") $text .= $block["text"];
        }
    } elseif ($protocol === "gemini") {
        $body = [
            "systemInstruction" => ["parts" => [["text" => $system]]],
            "contents" => [["role" => "user", "parts" => [["text" => $user]]]],
            "generationConfig" => ["responseMimeType" => "application/json"],
        ];
        $data = aiBlogDecodeResponse(aiBlogHttp("POST", $base . "/models/" . rawurlencode($model) . ":generateContent", $headers, $body, $timeout), "Gemini");
        $text = "";
        foreach (($data["candidates"][0]["content"]["parts"] ?? []) as $part) {
            if (isset($part["text"]) && empty($part["thought"])) $text .= $part["text"];
        }
        if ($text === "" && !empty($data["promptFeedback"]["blockReason"])) {
            throw new RuntimeException("Gemini blocked this request: " . $data["promptFeedback"]["blockReason"]);
        }
    } else {
        $body = ["model" => $model, "messages" => [["role" => "system", "content" => $system], ["role" => "user", "content" => $user]], "response_format" => ["type" => "json_object"]];
        $response = aiBlogHttp("POST", $base . "/chat/completions", $headers, $body, $timeout);
        if ($response["status"] === 400 || $response["status"] === 422) {
            // Some OpenAI-compatible servers do not support JSON mode.
            unset($body["response_format"]);
            $response = aiBlogHttp("POST", $base . "/chat/completions", $headers, $body, $timeout);
        }
        $data = aiBlogDecodeResponse($response, "Model API");
        $content = $data["choices"][0]["message"]["content"] ?? "";
        if (is_array($content)) {
            $content = implode("", array_map(static fn($part) => is_array($part) ? (string) ($part["text"] ?? "") : (string) $part, $content));
        }
        $text = (string) $content;
        if ($text === "" && !empty($data["choices"][0]["message"]["refusal"])) {
            throw new RuntimeException("The model declined to write this article.");
        }
    }
    if (trim($text) === "") throw new RuntimeException("The model returned an empty reply.");
    return $text;
}

// ── Image generation ────────────────────────────────────────────────────────

/** Returns raw image bytes. */
function aiBlogGenerateImage(array $provider, string $apiKey, string $prompt, int $timeout): string
{
    $model = trim((string) ($provider["image_model"] ?? ""));
    if ($model === "") throw new RuntimeException("No image model is set on \"" . $provider["label"] . "\".");
    $protocol = aiBlogProviderProtocol($provider);
    if ($protocol === "anthropic") throw new RuntimeException("Claude does not generate images. Pick another connection for images.");
    $base = aiBlogProviderBase($provider);
    $headers = aiBlogAuthHeaders($protocol, $apiKey);
    $encoded = "";
    $url = "";

    if ($protocol === "gemini") {
        if (str_starts_with($model, "imagen")) {
            $body = ["instances" => [["prompt" => $prompt]], "parameters" => ["sampleCount" => 1, "aspectRatio" => "16:9"]];
            $data = aiBlogDecodeResponse(aiBlogHttp("POST", $base . "/models/" . rawurlencode($model) . ":predict", $headers, $body, $timeout), "Gemini");
            $encoded = (string) ($data["predictions"][0]["bytesBase64Encoded"] ?? "");
        } else {
            $body = ["contents" => [["role" => "user", "parts" => [["text" => $prompt]]]], "generationConfig" => ["responseModalities" => ["TEXT", "IMAGE"]]];
            $data = aiBlogDecodeResponse(aiBlogHttp("POST", $base . "/models/" . rawurlencode($model) . ":generateContent", $headers, $body, $timeout), "Gemini");
            foreach (($data["candidates"][0]["content"]["parts"] ?? []) as $part) {
                $inline = $part["inlineData"] ?? $part["inline_data"] ?? null;
                if (is_array($inline) && !empty($inline["data"])) {
                    $encoded = (string) $inline["data"];
                    break;
                }
            }
        }
    } else {
        $body = ["model" => $model, "prompt" => $prompt, "n" => 1];
        if (str_starts_with($model, "gpt-image")) {
            $body["size"] = "1536x1024";
        } elseif ($model === "dall-e-3") {
            $body["size"] = "1792x1024";
            $body["response_format"] = "b64_json";
        } elseif ($model === "dall-e-2") {
            $body["size"] = "1024x1024";
            $body["response_format"] = "b64_json";
        }
        $data = aiBlogDecodeResponse(aiBlogHttp("POST", $base . "/images/generations", $headers, $body, $timeout), "Image API");
        $encoded = (string) ($data["data"][0]["b64_json"] ?? "");
        $url = (string) ($data["data"][0]["url"] ?? "");
    }

    if ($encoded !== "") {
        $bytes = base64_decode($encoded, true);
        if ($bytes === false) throw new RuntimeException("The image API returned unreadable image data.");
        return $bytes;
    }
    if ($url !== "") {
        $download = aiBlogHttp("GET", $url, [], null, min(60, $timeout));
        if ($download["status"] !== 200 || $download["body"] === "") throw new RuntimeException("Could not download the generated image.");
        return $download["body"];
    }
    throw new RuntimeException("The image API returned no image.");
}

/**
 * Validate generated bytes as a real image and store them under images/blog/.
 * Returns the path relative to the site root, the same form manual uploads use.
 */
function aiBlogSaveImage(string $bytes, string $root): string
{
    if (strlen($bytes) > 20 * 1024 * 1024) throw new RuntimeException("Generated image is too large.");
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->buffer($bytes);
    $extensions = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp", "image/gif" => "gif"];
    if (!isset($extensions[$mime])) throw new RuntimeException("The image API returned a file that is not an image.");
    $extension = $extensions[$mime];

    // Re-encode to a web-sized JPEG when GD is available: model output is often a multi-megabyte PNG.
    if (function_exists("imagecreatefromstring") && function_exists("imagejpeg")) {
        $source = @imagecreatefromstring($bytes);
        if ($source !== false) {
            $width = imagesx($source);
            $height = imagesy($source);
            $targetWidth = min($width, 1280);
            $targetHeight = max(1, (int) round($height * $targetWidth / max(1, $width)));
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
            ob_start();
            $ok = imagejpeg($canvas, null, 84);
            $jpeg = (string) ob_get_clean();
            if ($ok && $jpeg !== "") {
                $bytes = $jpeg;
                $extension = "jpg";
            }
        }
    }

    $directory = rtrim($root, "/\\") . "/images/blog";
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException("Cannot create the images/blog folder.");
    }
    $relative = "images/blog/ai-" . bin2hex(random_bytes(12)) . "." . $extension;
    if (file_put_contents(rtrim($root, "/\\") . "/" . $relative, $bytes, LOCK_EX) !== strlen($bytes)) {
        throw new RuntimeException("Cannot write to the images/blog folder.");
    }
    return $relative;
}

// ── Scheduling ──────────────────────────────────────────────────────────────

function aiBlogNormalizeTime(string $time): string
{
    return preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $time) ? $time : "09:00";
}

/** Weekday numbers 0 (Sunday) .. 6 (Saturday). */
function aiBlogParseWeekdays(?string $weekdays): array
{
    $days = [];
    foreach (explode(",", (string) $weekdays) as $day) {
        if ($day !== "" && ctype_digit($day) && (int) $day <= 6) $days[(int) $day] = true;
    }
    return $days === [] ? [1] : array_keys($days);
}

/**
 * First scheduled slot strictly after $after (unix time), in the server
 * timezone. $previousSlot is the slot that just ran, used by "custom".
 */
function aiBlogNextRun(array $campaign, int $after, ?int $previousSlot = null): int
{
    [$hour, $minute] = array_map("intval", explode(":", aiBlogNormalizeTime((string) $campaign["run_time"])));
    $frequency = (string) $campaign["frequency"];

    if ($frequency === "custom") {
        $step = max(1, (int) $campaign["interval_hours"]) * 3600;
        if ($previousSlot === null || $previousSlot <= 0) {
            // First run: the next HH:MM, then every N hours from there.
            $slot = mktime($hour, $minute, 0, (int) date("n", $after), (int) date("j", $after), (int) date("Y", $after));
            return $slot > $after ? $slot : $slot + 86400;
        }
        $slot = $previousSlot + $step;
        if ($slot <= $after) $slot += (int) (floor(($after - $slot) / $step) + 1) * $step;
        return $slot;
    }

    $weekdays = aiBlogParseWeekdays($campaign["weekdays"] ?? null);
    $monthDay = min(28, max(1, (int) $campaign["month_day"]));
    for ($offset = 0; $offset <= 62; $offset++) {
        $slot = mktime($hour, $minute, 0, (int) date("n", $after), (int) date("j", $after) + $offset, (int) date("Y", $after));
        if ($slot <= $after) continue;
        if ($frequency === "weekly" && !in_array((int) date("w", $slot), $weekdays, true)) continue;
        if ($frequency === "monthly" && (int) date("j", $slot) !== $monthDay) continue;
        return $slot;
    }
    return $after + 86400;
}

function aiBlogDescribeSchedule(array $campaign): string
{
    $time = aiBlogNormalizeTime((string) $campaign["run_time"]);
    switch ($campaign["frequency"]) {
        case "weekly":
            $names = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
            return "Every week on " . implode(", ", array_map(static fn($d) => $names[$d], aiBlogParseWeekdays($campaign["weekdays"] ?? null))) . " at " . $time;
        case "monthly":
            return "Every month on day " . min(28, max(1, (int) $campaign["month_day"])) . " at " . $time;
        case "custom":
            $hours = max(1, (int) $campaign["interval_hours"]);
            return $hours % 24 === 0 ? "Every " . ($hours / 24) . " day(s), starting " . $time : "Every " . $hours . " hour(s), starting " . $time;
        default:
            return "Every day at " . $time;
    }
}

// ── Article building ────────────────────────────────────────────────────────

function aiBlogLines(?string $text): array
{
    $lines = [];
    foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
        $line = trim($line);
        if ($line !== "") $lines[] = $line;
    }
    return $lines;
}

/** Next topic from the admin's list, or null when the model should choose one. */
function aiBlogPickTopic(array $campaign): ?string
{
    $topics = aiBlogLines($campaign["topics"] ?? "");
    if ($topics === []) return null;
    $cursor = (int) $campaign["topic_cursor"];
    if ($cursor >= count($topics)) {
        // List used up: let the model pick within the niche, or start over if there is none.
        if (trim((string) ($campaign["niche"] ?? "")) !== "" || trim((string) ($campaign["keywords"] ?? "")) !== "") return null;
        $cursor %= count($topics);
    }
    return $topics[$cursor];
}

/** @return array{0:string,1:string} system prompt, user prompt */
function aiBlogBuildPrompt(array $campaign, ?string $topic, array $recentTitles, array $site): array
{
    $siteName = trim((string) ($site["name"] ?? ""));
    $system = "You are an experienced blog writer and SEO editor" . ($siteName !== "" ? " for the website \"" . $siteName . "\"" : "") . ". "
        . "You write original, accurate, genuinely useful articles for human readers. "
        . "Do not invent statistics, quotes, studies, prices or sources; if you are not sure of a fact, leave it out. "
        . "Do not mention that the text was written by AI. "
        . "Reply with one JSON object only: no markdown fences and no text before or after it.";

    $words = (int) $campaign["word_count"];
    $faqCount = (int) $campaign["faq_count"];
    $inline = (int) $campaign["inline_images"];
    $wantFeatured = (int) $campaign["featured_image"] === 1 && !empty($campaign["image_provider_id"]);
    if (empty($campaign["image_provider_id"])) $inline = 0;

    $lines = [];
    $lines[] = "Write one blog post.";
    if ($siteName !== "" || !empty($site["url"])) {
        $lines[] = "Website: " . trim($siteName . " " . ($site["url"] ?? ""));
    }
    if ($topic !== null) {
        $lines[] = "Topic: " . $topic;
    } else {
        $lines[] = "Choose a specific, useful topic yourself that fits the subject area below and has not been covered yet.";
    }
    if (trim((string) ($campaign["niche"] ?? "")) !== "") $lines[] = "Subject area: " . trim((string) $campaign["niche"]);
    $keywords = aiBlogLines(str_replace(",", "\n", (string) ($campaign["keywords"] ?? "")));
    if ($keywords !== []) $lines[] = "Keywords to work in naturally (do not stuff them): " . implode(", ", $keywords);
    $lines[] = "Language: " . $campaign["language"];
    $lines[] = "Tone: " . $campaign["tone"];
    $lines[] = "Length: about " . $words . " words in the article body.";
    if ($recentTitles !== []) {
        $lines[] = "Already published on this blog - do not repeat or closely rephrase these:\n- " . implode("\n- ", $recentTitles);
    }
    if (trim((string) ($campaign["custom_instructions"] ?? "")) !== "") {
        $lines[] = "Extra instructions from the site owner:\n" . trim((string) $campaign["custom_instructions"]);
    }

    $lines[] = "Article body rules:\n"
        . "- HTML only, using these tags: <h2> <h3> <p> <ul> <ol> <li> <strong> <em> <blockquote> <table> <thead> <tbody> <tr> <th> <td> <a>.\n"
        . "- No <h1> (the title is shown separately), no <img>, no inline styles, no scripts, no markdown.\n"
        . "- Start with a short introduction paragraph, use clear <h2> sections, end with a conclusion."
        . ($inline > 0 ? "\n- Put the markers " . implode(" ", array_map(static fn($i) => "[[IMAGE_" . $i . "]]", range(1, $inline))) . " each on its own line between sections, where an illustration fits best." : "");

    $schema = [
        "title" => "post title, under 70 characters",
        "meta_title" => "SEO title, under 60 characters",
        "meta_description" => "SEO description, 140-160 characters",
        "meta_keywords" => "5-8 comma separated keywords",
        "content_html" => "the article body as HTML",
        "faqs" => $faqCount > 0 ? "array of exactly " . $faqCount . " objects {\"question\": \"...\", \"answer\": \"plain text\"}" : "empty array",
    ];
    if ($wantFeatured) {
        $schema["featured_image_prompt"] = "a detailed visual description for the cover image (scene, subject, mood); no text in the image";
    }
    if ($inline > 0) {
        $schema["inline_images"] = "array of exactly " . $inline . " objects {\"prompt\": \"visual description, no text in the image\", \"alt\": \"short alt text\"}, in marker order";
    }
    $lines[] = "Return a JSON object with exactly these keys:\n" . json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return [$system, implode("\n\n", $lines)];
}

/** Parse the model's JSON reply into a normalized article. */
function aiBlogParseArticle(string $raw): array
{
    $text = trim($raw);
    $text = preg_replace('/\A```(?:json)?\s*|\s*```\z/i', "", $text);
    $data = json_decode((string) $text, true);
    if (!is_array($data)) {
        $start = strpos($text, "{");
        $end = strrpos($text, "}");
        if ($start !== false && $end !== false && $end > $start) {
            $data = json_decode(substr($text, $start, $end - $start + 1), true);
        }
    }
    if (!is_array($data)) throw new RuntimeException("The model did not return valid JSON. Try again or use a stronger model.");

    $plain = static fn($value, int $max): string => mb_substr(trim(preg_replace('/\s+/', " ", strip_tags(is_string($value) ? $value : ""))), 0, $max);
    $title = $plain($data["title"] ?? "", 200);
    $content = is_string($data["content_html"] ?? null) ? $data["content_html"] : "";
    if ($title === "" || trim(strip_tags($content)) === "") throw new RuntimeException("The model reply is missing the title or the article body.");

    $keywords = $data["meta_keywords"] ?? "";
    if (is_array($keywords)) $keywords = implode(", ", array_filter($keywords, "is_string"));

    $faqs = [];
    foreach ((is_array($data["faqs"] ?? null) ? $data["faqs"] : []) as $faq) {
        if (!is_array($faq)) continue;
        $question = $plain($faq["question"] ?? "", 300);
        $answer = $plain($faq["answer"] ?? "", 2000);
        if ($question !== "" && $answer !== "") $faqs[] = ["question" => $question, "answer" => $answer];
    }

    $inline = [];
    foreach ((is_array($data["inline_images"] ?? null) ? $data["inline_images"] : []) as $image) {
        if (!is_array($image)) continue;
        $prompt = $plain($image["prompt"] ?? "", 1500);
        if ($prompt !== "") $inline[] = ["prompt" => $prompt, "alt" => $plain($image["alt"] ?? "", 200)];
    }

    return [
        "title" => $title,
        "meta_title" => $plain($data["meta_title"] ?? "", 255) ?: mb_substr($title, 0, 255),
        "meta_description" => $plain($data["meta_description"] ?? "", 255),
        "meta_keywords" => $plain($keywords, 255),
        "content_html" => $content,
        "faqs" => $faqs,
        "featured_image_prompt" => $plain($data["featured_image_prompt"] ?? "", 1500),
        "inline_images" => $inline,
    ];
}

function aiBlogSlug(string $title): string
{
    $slug = $title;
    if (function_exists("transliterator_transliterate")) {
        $converted = transliterator_transliterate("Any-Latin; Latin-ASCII; Lower()", $slug);
        if (is_string($converted) && $converted !== "") $slug = $converted;
    } elseif (function_exists("iconv")) {
        $converted = @iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $slug);
        if (is_string($converted) && trim($converted) !== "") $slug = $converted;
    }
    $slug = trim(preg_replace('/[^a-z0-9]+/', "-", strtolower($slug)), "-");
    $slug = trim(substr($slug, 0, 150), "-");
    return $slug !== "" ? $slug : "post-" . date("Ymd-His");
}

function aiBlogImagePrompt(string $prompt, ?string $style): string
{
    $style = trim((string) $style);
    return $prompt . ($style !== "" ? " Style: " . $style . "." : "") . " Wide landscape composition. No text, letters, logos or watermarks in the image.";
}

// ── Running a schedule ──────────────────────────────────────────────────────

function aiBlogLoadProvider(PDO|LoggedPDO $conn, int $id): ?array
{
    $stmt = $conn->prepare("SELECT * FROM ai_blog_providers WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Generate and store one post for a schedule.
 *
 * $context: root (site root path), secret (CRON_SECRET_KEY), site [name, url],
 * budget (seconds this run may take in total).
 *
 * @return array{ok:bool, post_id:?int, title:string, note:string}
 */
function aiBlogRunCampaign(PDO|LoggedPDO $conn, array $campaign, string $trigger, array $context): array
{
    $lock = $conn->prepare("SELECT GET_LOCK(CONCAT('blog:', SHA1(DATABASE()), ':', ?), 0)");
    $id = (int) $campaign["id"];
    $lock->execute([$id]);
    $skip = ["ok" => false, "skipped" => true, "post_id" => null, "title" => "", "note" => "This schedule is already generating a post."];
    if ((int) $lock->fetchColumn() !== 1) return $skip;
    try {
        $read = $conn->prepare("SELECT * FROM ai_blog_campaigns WHERE id=?");
        $read->execute([$id]);
        $campaign = $read->fetch(PDO::FETCH_ASSOC);
        $now = time();
        if (!$campaign) return array_replace($skip, ["note" => "Schedule no longer exists."]);
        $slot = (int) $campaign["next_run_at"];
        $due = $campaign["status"] === "active" && $slot > 0 && $slot <= $now;
        if ($trigger === "schedule" && !$due) return array_replace($skip, ["note" => "Schedule is no longer due."]);
        if ($due) {
            $next = aiBlogNextRun($campaign, $now, $slot);
            $advance = $conn->prepare("UPDATE ai_blog_campaigns SET next_run_at=? WHERE id=? AND status='active' AND next_run_at=?");
            $advance->execute([$next, $id, $slot]);
            if (!$advance->rowCount()) return array_replace($skip, ["note" => "Schedule changed before generation."]);
        }
        $result = aiBlogGenerateCampaignPost($conn, $campaign, $trigger, $context);
        if ($due && !$result["ok"]) {
            $fails = (int) $campaign["fail_count"] + 1;
            if ($fails >= 6) {
                $conn->prepare("UPDATE ai_blog_campaigns SET status='paused' WHERE id=? AND next_run_at=?")->execute([$id, $next]);
            } elseif ($fails % 3 !== 0 && $now + 1800 < $next) {
                $conn->prepare("UPDATE ai_blog_campaigns SET next_run_at=? WHERE id=? AND next_run_at=?")->execute([$now + 1800, $id, $next]);
            }
        }
        return $result;
    } finally {
        $conn->prepare("SELECT RELEASE_LOCK(CONCAT('blog:', SHA1(DATABASE()), ':', ?))")->execute([$id]);
    }
}

function aiBlogGenerateCampaignPost(PDO|LoggedPDO $conn, array $campaign, string $trigger, array $context): array
{
    $deadline = microtime(true) + max(60, (int) ($context["budget"] ?? 200));
    $remaining = static fn(): int => (int) floor($deadline - microtime(true));
    $topic = aiBlogPickTopic($campaign);
    $usedListTopic = $topic !== null;

    $conn->prepare("INSERT INTO ai_blog_runs SET campaign_id=?, trigger_type=?, status='running', topic=?, started_at=?")
        ->execute([(int) $campaign["id"], $trigger, $topic !== null ? mb_substr($topic, 0, 255) : null, date("Y-m-d H:i:s")]);
    $runId = (int) $conn->lastInsertId();
    $finish = static function (string $status, array $fields) use ($conn, $runId): void {
        $fields += ["post_id" => null, "topic" => null, "text_model" => null, "image_model" => null, "images_made" => 0, "note" => null];
        $conn->prepare("UPDATE ai_blog_runs SET status=?, post_id=?, topic=COALESCE(?, topic), text_model=?, image_model=?, images_made=?, note=?, finished_at=? WHERE id=?")
            ->execute([$status, $fields["post_id"], $fields["topic"], $fields["text_model"], $fields["image_model"], $fields["images_made"], $fields["note"], date("Y-m-d H:i:s"), $runId]);
    };

    $savedFiles = [];
    $textModel = null;
    $imageModel = null;
    try {
        $textProvider = aiBlogLoadProvider($conn, (int) $campaign["text_provider_id"]);
        if ($textProvider === null || (int) $textProvider["status"] !== 1) throw new RuntimeException("The writing model connection is missing or disabled.");
        $textModel = (string) $textProvider["text_model"];
        $textKey = aiBlogDecryptKey((string) $textProvider["api_key_enc"], (string) $context["secret"]);

        $recentTitles = $conn->query("SELECT blog_title FROM blogs ORDER BY id DESC LIMIT 40")->fetchAll(PDO::FETCH_COLUMN);
        $recentTitles = array_values(array_filter(array_map(static fn($t) => mb_substr(trim((string) $t), 0, 120), $recentTitles)));

        [$system, $user] = aiBlogBuildPrompt($campaign, $topic, $recentTitles, (array) ($context["site"] ?? []));
        $article = aiBlogParseArticle(aiBlogGenerateText($textProvider, $textKey, $system, $user, max(30, $remaining() - 10)));

        $content = blogSanitizeHtml($article["content_html"]);
        if (trim(strip_tags($content)) === "") throw new RuntimeException("The article body was empty after HTML cleaning.");

        // Images are best effort: a failed image never blocks the post.
        $notes = [];
        $featuredPath = "";
        $imagesMade = 0;
        $imageProvider = !empty($campaign["image_provider_id"]) ? aiBlogLoadProvider($conn, (int) $campaign["image_provider_id"]) : null;
        if ($imageProvider !== null && (int) $imageProvider["status"] === 1) {
            $imageModel = (string) $imageProvider["image_model"];
            $jobs = [];
            if ((int) $campaign["featured_image"] === 1) {
                $jobs[] = ["slot" => 0, "prompt" => $article["featured_image_prompt"] !== "" ? $article["featured_image_prompt"] : "An editorial cover illustration for an article titled: " . $article["title"], "alt" => $article["title"]];
            }
            foreach (array_slice($article["inline_images"], 0, (int) $campaign["inline_images"]) as $index => $image) {
                $jobs[] = ["slot" => $index + 1, "prompt" => $image["prompt"], "alt" => $image["alt"] !== "" ? $image["alt"] : $article["title"]];
            }
            $imageKey = null;
            foreach ($jobs as $job) {
                if ($remaining() < 25) {
                    $notes[] = "Ran out of time before all images were made.";
                    break;
                }
                try {
                    $imageKey ??= aiBlogDecryptKey((string) $imageProvider["api_key_enc"], (string) $context["secret"]);
                    $bytes = aiBlogGenerateImage($imageProvider, $imageKey, aiBlogImagePrompt($job["prompt"], $campaign["image_style"] ?? null), min(120, $remaining() - 5));
                    $path = aiBlogSaveImage($bytes, (string) $context["root"]);
                    $savedFiles[] = $path;
                    $imagesMade++;
                    if ($job["slot"] === 0) {
                        $featuredPath = $path;
                    } else {
                        $tag = '<p><img src="' . htmlspecialchars($path, ENT_QUOTES, "UTF-8") . '" alt="' . htmlspecialchars($job["alt"], ENT_QUOTES, "UTF-8") . '" style="max-width:100%;height:auto;"></p>';
                        $content = preg_replace('/(<p>\s*)?\[\[IMAGE_' . $job["slot"] . '\]\](\s*<\/p>)?/', $tag, $content, 1);
                    }
                } catch (Throwable $imageError) {
                    // The remaining images would most likely fail the same way.
                    $notes[] = "Images skipped: " . mb_substr($imageError->getMessage(), 0, 200);
                    break;
                }
            }
        } elseif (!empty($campaign["image_provider_id"])) {
            $notes[] = "Image connection is missing or disabled; post created without images.";
        }
        $content = preg_replace('/(<p>\s*)?\[\[IMAGE_\d+\]\](\s*<\/p>)?/', "", $content);

        if (strlen($content) > 64000) throw new RuntimeException("The article is too long to store. Lower the word count.");

        $conn->beginTransaction();
        $insert = $conn->prepare("INSERT INTO blogs SET blog_content=:content, blog_title=:title, blog_image=:image, blog_created=:created, url=:url, blog_status=:status, meta_title=:meta_title, meta_description=:description, meta_keywords=:keywords, faqs=:faqs");
        blogInsertWithSlug($conn, $insert, [
            "content" => $content, "title" => $article["title"], "image" => $featuredPath,
            "created" => date("Y-m-d H:i:s"), "url" => aiBlogSlug($article["title"]),
            "status" => $campaign["publish_status"] === "draft" ? "draft" : "published",
            "meta_title" => $article["meta_title"], "description" => $article["meta_description"],
            "keywords" => $article["meta_keywords"],
            "faqs" => $article["faqs"] !== [] && (int) $campaign["faq_count"] > 0 ? json_encode(array_slice($article["faqs"], 0, (int) $campaign["faq_count"]), JSON_UNESCAPED_UNICODE) : null,
        ]);
        $postId = (int) $conn->lastInsertId();
        $categoryIds = array_filter(array_map("intval", explode(",", (string) ($campaign["category_ids"] ?? ""))));
        if ($categoryIds !== []) {
            $valid = $conn->query("SELECT id FROM blog_categories WHERE id IN (" . implode(",", $categoryIds) . ")")->fetchAll(PDO::FETCH_COLUMN);
            $link = $conn->prepare("INSERT INTO blog_post_categories SET post_id=?, category_id=?");
            foreach ($valid as $categoryId) $link->execute([$postId, (int) $categoryId]);
        }
        if ($usedListTopic) {
            $conn->prepare("UPDATE ai_blog_campaigns SET topic_cursor = topic_cursor + 1 WHERE id=?")->execute([(int) $campaign["id"]]);
        }
        $conn->prepare("UPDATE ai_blog_campaigns SET fail_count=0, last_run_at=? WHERE id=?")->execute([time(), (int) $campaign["id"]]);
        $note = implode(" ", $notes);
        $finish("success", ["post_id" => $postId, "topic" => mb_substr($article["title"], 0, 255), "text_model" => $textModel, "image_model" => $imageModel, "images_made" => $imagesMade, "note" => $note !== "" ? $note : null]);
        $conn->commit();
        return ["ok" => true, "post_id" => $postId, "title" => $article["title"], "note" => $note];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        foreach ($savedFiles as $file) @unlink(rtrim((string) $context["root"], "/\\") . "/" . $file);
        $message = mb_substr($e->getMessage(), 0, 500);
        $finish("failed", ["text_model" => $textModel, "image_model" => $imageModel, "note" => $message]);
        $conn->prepare("UPDATE ai_blog_campaigns SET fail_count = fail_count + 1, last_run_at=? WHERE id=?")->execute([time(), (int) $campaign["id"]]);
        return ["ok" => false, "post_id" => null, "title" => "", "note" => $message];
    }
}

/**
 * Cron entry: run at most one due schedule per call (a post can take minutes).
 * A failed run is retried twice, 30 minutes apart, then waits for its next
 * slot; six failures in a row pause the schedule.
 */
function aiBlogRunDue(PDO|LoggedPDO $conn, array $context): array
{
    $now = time();
    // A run left "running" by a killed process would otherwise stay that way forever.
    $conn->prepare("UPDATE ai_blog_runs SET status='failed', note='Interrupted before it finished.', finished_at=? WHERE status='running' AND started_at < ?")
        ->execute([date("Y-m-d H:i:s"), date("Y-m-d H:i:s", $now - 1800)]);

    $stmt = $conn->prepare("SELECT * FROM ai_blog_campaigns WHERE status='active' AND next_run_at > 0 AND next_run_at <= ? ORDER BY next_run_at ASC LIMIT 1");
    $stmt->execute([$now]);
    $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$campaign) return ["ran" => 0];

    $result = aiBlogRunCampaign($conn, $campaign, "schedule", $context);
    if (!empty($result["skipped"])) return ["ran" => 0];
    return ["ran" => 1, "campaign" => (int) $campaign["id"], "ok" => $result["ok"], "post_id" => $result["post_id"], "note" => mb_substr($result["note"], 0, 200)];
}
