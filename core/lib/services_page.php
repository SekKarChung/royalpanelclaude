<?php
declare(strict_types=1);

require_once __DIR__ . "/neworder_page.php";

function servicesPageLocalizedText(
    ?string $json,
    string $languageCode,
    string $fallback
): string {
    $localized = json_decode((string) $json, true);
    if (
        is_array($localized) &&
        isset($localized[$languageCode]) &&
        is_string($localized[$languageCode]) &&
        trim($localized[$languageCode]) !== ""
    ) {
        return trim($localized[$languageCode]);
    }
    return trim($fallback);
}

function servicesPageSearchFold(string $text): string
{
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_KC);
        if (is_string($normalized)) {
            $text = $normalized;
        }
    }
    // Twig 2.5 html_attr turns 4-byte characters into invalid &#xDC..; references: drop them.
    return (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text);
}

function servicesPageFormatRate(float $rate): string
{
    if (function_exists("rateFormat")) {
        return rateFormat($rate);
    }
    $fixed = number_format(round($rate, 8), 8, ".", "");
    $trimmed = rtrim(rtrim($fixed, "0"), ".");
    if (strpos($trimmed, ".") === false) {
        return $trimmed . ".00";
    }
    $decimals = strlen(substr(strrchr($trimmed, "."), 1));
    return $decimals === 1 ? $trimmed . "0" : $trimmed;
}

function servicesPageFormatDuration(int $seconds): string
{
    if ($seconds < 60) {
        return "< 1 minute";
    }

    $days = intdiv($seconds, 86400);
    $seconds %= 86400;
    $hours = intdiv($seconds, 3600);
    $seconds %= 3600;
    $minutes = intdiv($seconds, 60);

    $parts = [];
    if ($days > 0) {
        $parts[] = $days . ($days === 1 ? " day" : " days");
    }
    if ($hours > 0) {
        $parts[] = $hours . ($hours === 1 ? " hour" : " hours");
    }
    if ($minutes > 0 && count($parts) < 2) {
        $parts[] = $minutes . ($minutes === 1 ? " minute" : " minutes");
    }
    return implode(" ", array_slice($parts, 0, 2));
}

function servicesPageDetectPlatform(string $categoryName, string $serviceName): string
{
    $haystack = mb_strtolower($categoryName . " " . $serviceName, "UTF-8");
    $patterns = [
        "instagram" => "/(^|[^a-z0-9])(instagram|insta|ig)([^a-z0-9]|$)/u",
        "facebook" => "/(^|[^a-z0-9])(facebook|fb)([^a-z0-9]|$)/u",
        "twitter" => "/(^|[^a-z0-9])(twitter|x|x\\.com)([^a-z0-9]|$)/u",
        "youtube" => "/(^|[^a-z0-9])(youtube|youtu\\.be|yt)([^a-z0-9]|$)/u",
        "tiktok" => "/(^|[^a-z0-9])(tiktok|tik tok)([^a-z0-9]|$)/u",
        "spotify" => "/(^|[^a-z0-9])spotify([^a-z0-9]|$)/u",
        "twitch" => "/(^|[^a-z0-9])twitch([^a-z0-9]|$)/u",
        "snapchat" => "/(^|[^a-z0-9])(snapchat|snap)([^a-z0-9]|$)/u",
        "soundcloud" => "/(^|[^a-z0-9])(soundcloud|sound cloud)([^a-z0-9]|$)/u",
    ];

    foreach ($patterns as $platform => $pattern) {
        if (preg_match($pattern, $haystack) === 1) {
            return $platform;
        }
    }
    return "other";
}

function servicesPageSafeIconClass(?string $icon): string
{
    $icon = trim((string) $icon);
    return preg_match('/\A[a-zA-Z0-9 _-]{1,120}\z/', $icon) === 1
        ? $icon
        : "";
}

/** @param PDO|LoggedPDO $conn */
function servicesPageFetchCatalog(
    $conn,
    int $clientId,
    string $languageCode,
    array $currency,
    bool $showAverageTime,
    string $notEnoughDataLabel,
    ?array $user = null
): array {
    $stmt = $conn->prepare(
        "SELECT DISTINCT
            c.category_id,
            c.category_name,
            c.category_icon,
            c.category_line,
            s.service_id,
            s.service_name,
            s.name_lang,
            s.service_min,
            s.service_max,
            s.service_line,
            s.service_avg_seconds,
            COALESCE(cp.service_price, s.service_price) AS effective_price
         FROM services s
         INNER JOIN categories c
            ON c.category_id = s.category_id
           AND c.category_type = 2
         LEFT JOIN clients_service cs
            ON cs.service_id = s.service_id
           AND cs.client_id = :service_client_id
         LEFT JOIN clients_category cc
            ON cc.category_id = c.category_id
           AND cc.client_id = :category_client_id
         LEFT JOIN clients_price cp
            ON cp.service_id = s.service_id
           AND cp.client_id = :price_client_id
         WHERE s.service_type = 2
           AND (s.service_secret = 2 OR cs.client_id IS NOT NULL)
           AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)
         ORDER BY c.category_line ASC, s.service_line ASC, s.service_id ASC"
    );
    $stmt->execute([
        "service_client_id" => $clientId,
        "category_client_id" => $clientId,
        "price_client_id" => $clientId,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $averageByService = [];
    if ($showAverageTime) {
        $averageStmt = $conn->query(
            "SELECT service_id, sample_count, average_seconds
             FROM (
                 SELECT
                     service_id,
                     COUNT(*) AS sample_count,
                     ROUND(AVG(duration_seconds)) AS average_seconds
                 FROM (
                     SELECT
                         o.service_id,
                         TIMESTAMPDIFF(
                             SECOND,
                             o.order_create,
                             o.last_check
                         ) AS duration_seconds,
                         ROW_NUMBER() OVER (
                             PARTITION BY o.service_id
                             ORDER BY o.order_id DESC
                         ) AS recent_position
                     FROM orders o
                     WHERE o.order_status = 'completed'
                       AND o.last_check >= o.order_create
                 ) recent
                 WHERE recent_position <= 10
                 GROUP BY service_id
             ) averages"
        );
        foreach ($averageStmt->fetchAll(PDO::FETCH_ASSOC) as $averageRow) {
            $serviceId = (int) $averageRow["service_id"];
            $sampleCount = (int) $averageRow["sample_count"];
            $averageByService[$serviceId] =
                $sampleCount < 3
                    ? $notEnoughDataLabel
                    : servicesPageFormatDuration(
                        max(0, (int) $averageRow["average_seconds"])
                    );
        }
    }

    $currencyValue = (float) ($currency["value"] ?? 1);
    $categories = [];
    foreach ($rows as $row) {
        $categoryId = (int) $row["category_id"];
        if (!isset($categories[$categoryId])) {
            $categories[$categoryId] = [
                "category_id" => $categoryId,
                "category_name" => (string) $row["category_name"],
                "category_icon" => servicesPageSafeIconClass(
                    $row["category_icon"] ?? ""
                ),
                "services" => [],
            ];
        }

        $serviceId = (int) $row["service_id"];
        $name = servicesPageLocalizedText(
            $row["name_lang"] ?? "",
            $languageCode,
            (string) $row["service_name"]
        );
        $platform = servicesPageDetectPlatform(
            (string) $row["category_name"],
            $name
        );
        $convertedRate =
            (float) $row["effective_price"] * $currencyValue;

        // Apply client-level discounts when a user context is available
        if ($user !== null) {
            $discounts = neworderApplyClientDiscounts($conn, (float) $row["effective_price"], $user);
            $convertedRate = $discounts["rate"] * $currencyValue;
        }

        $categories[$categoryId]["services"][] = [
            "service_id" => $serviceId,
            "service_name" => $name,
            "service_price" => servicesPageFormatRate($convertedRate),
            "service_min" => (int) $row["service_min"],
            "service_max" => (int) $row["service_max"],
            // An average time imported from the main panel (child panels)
            // takes precedence over this panel's own, usually thinner, data.
            "service_speed" => $showAverageTime
                ? (($row["service_avg_seconds"] ?? null) !== null
                    ? servicesPageFormatDuration(max(0, (int) $row["service_avg_seconds"]))
                    : ($averageByService[$serviceId] ?? $notEnoughDataLabel))
                : "",
            "platform" => $platform,
            "search_text" => mb_strtolower(
                servicesPageSearchFold($serviceId . " " . $row["category_name"] . " " . $name),
                "UTF-8"
            ),
        ];
    }

    return array_values($categories);
}
