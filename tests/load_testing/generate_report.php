<?php
/**
 * Unified Performance Report Generator
 *
 * Aggregates all test results into a single HTML report:
 * - Single-user baseline (benchmark_single.php)
 * - AJAX benchmark (benchmark_ajax.php)
 * - API benchmark (benchmark_api.php)
 * - k6 concurrent load scenarios
 * - Playwright browser metrics
 * - DB connection pool usage
 * - Resource usage timeline
 * - Log growth analysis
 *
 * Usage:
 *   php tests/load_testing/generate_report.php
 */

declare(strict_types=1);

$resultsDir = __DIR__ . "/results";
$timestamp = date("Ymd_His");
$reportFile = "{$resultsDir}/perf_report_{$timestamp}.html";
$reportJson = "{$resultsDir}/perf_report_{$timestamp}.json";

$sections = [];

// ============================================================
// SECTION 1: Summary Header
// ============================================================
$sections[] = [
    "title" => "Load Test Results",
    "content" => [],
];

// Load all available result files
$baseline = loadJson("{$resultsDir}/baseline.json");
$ajaxResults = loadJson("{$resultsDir}/ajax_benchmark.json");
$apiResults = loadJson("{$resultsDir}/api_benchmark.json");
$dbPool = loadJson("{$resultsDir}/db_pool_usage.json");
$resourceCsv = "{$resultsDir}/resource_usage.csv";

// Collect k6 result files
$k6Files = glob("{$resultsDir}/k6_*.json");
$k6Summaries = glob("{$resultsDir}/k6_*.summary.txt");

// ============================================================
// SECTION 2: Baseline Single-User Results
// ============================================================
if ($baseline && !empty($baseline["results"])) {
    $results = $baseline["results"];

    // Grade calculation
    $fast = $baseline["fast"] ?? 0;
    $medium = $baseline["medium"] ?? 0;
    $slow = $baseline["slow"] ?? 0;
    $avg = $baseline["average_ms"] ?? 0;

    $grade = "NEEDS OPTIMIZATION";
    $gradeColor = "#dc3545";
    if ($slow === 0 && $avg < 500) {
        $grade = "EXCELLENT";
        $gradeColor = "#28a745";
    } elseif ($slow === 0 && $avg < 1500) {
        $grade = "GOOD";
        $gradeColor = "#17a2b8";
    } elseif ($slow <= 3) {
        $grade = "ACCEPTABLE";
        $gradeColor = "#ffc107";
    }

    $rows = "";
    foreach ($results as $r) {
        $color = $r["avg_ms"] < 1000 ? "#28a745" : ($r["avg_ms"] < 3000 ? "#ffc107" : "#dc3545");
        $rows .= "<tr>
            <td>{$r["label"]}</td>
            <td style='color:{$color}'><strong>{$r["avg_ms"]} ms</strong></td>
            <td>{$r["p95_ms"]} ms</td>
            <td>{$r["p50_ms"]} ms</td>
            <td>" . ($r["avg_queries"] ?? "-") . "</td>
            <td>{$r["avg_size_kb"]} KB</td>
            <td>{$r["http_code"]}</td>
        </tr>";
    }

    // Sort by speed for slowest list
    usort($results, fn($a, $b) => $b["avg_ms"] - $a["avg_ms"]);
    $slowestRows = "";
    foreach (array_slice($results, 0, 5) as $i => $r) {
        $slowestRows .= "<tr><td>" . ($i + 1) . "</td><td>{$r["label"]}</td><td><strong>{$r["avg_ms"]} ms</strong></td><td>" . ($r["avg_queries"] ?? "-") . " queries</td></tr>";
    }

    // Sort by query count
    usort($results, fn($a, $b) => ($b["avg_queries"] ?? 0) - ($a["avg_queries"] ?? 0));
    $queryRows = "";
    foreach (array_slice($results, 0, 5) as $i => $r) {
        if (($r["avg_queries"] ?? 0) === 0) continue;
        $queryRows .= "<tr><td>" . ($i + 1) . "</td><td>{$r["label"]}</td><td>{$r["avg_queries"]} queries</td><td>{$r["avg_ms"]} ms</td></tr>";
    }

    $sections[] = [
        "title" => "Single-User Baseline Performance",
        "html" => "
        <div class='grade-box' style='background:{$gradeColor}20; border:2px solid {$gradeColor}; border-radius:8px; padding:15px; margin:15px 0;'>
            <h3 style='margin:0; color:{$gradeColor};'>Grade: {$grade}</h3>
            <p style='margin:5px 0 0;'>Average: {$avg} ms | Fast: {$fast} | Medium: {$medium} | Slow: {$slow} | Total: " . count($results) . " pages</p>
        </div>

        <h3>All Pages</h3>
        <table>
        <tr><th>Page</th><th>Avg</th><th>P95</th><th>P50</th><th>Queries</th><th>Size</th><th>HTTP</th></tr>
        {$rows}
        </table>

        <h3>5 Slowest Pages</h3>
        <table><tr><th>#</th><th>Page</th><th>Avg Time</th><th>Queries</th></tr>{$slowestRows}</table>

        <h3>5 Highest Query Count</h3>
        <table><tr><th>#</th><th>Page</th><th>Queries</th><th>Avg Time</th></tr>{$queryRows}</table>
        ",
    ];
}

// ============================================================
// SECTION 3: AJAX Results
// ============================================================
if ($ajaxResults && !empty($ajaxResults["results"])) {
    $rows = "";
    foreach ($ajaxResults["results"] as $r) {
        $color = $r["avg_ms"] < 500 ? "#28a745" : ($r["avg_ms"] < 1500 ? "#ffc107" : "#dc3545");
        $errStr = !empty($r["errors"]) ? implode(", ", $r["errors"]) : "0";
        $rows .= "<tr>
            <td>{$r["action"]}</td>
            <td style='color:{$color}'>{$r["avg_ms"]} ms</td>
            <td>{$r["p95_ms"]} ms</td>
            <td>{$r["min_ms"]} ms</td>
            <td>{$r["max_ms"]} ms</td>
            <td>" . ($r["avg_queries"] ?? "-") . "</td>
            <td>{$errStr}</td>
        </tr>";
    }

    $sections[] = [
        "title" => "AJAX Endpoint Benchmarks",
        "html" => "
        <table>
        <tr><th>Action</th><th>Avg</th><th>P95</th><th>Min</th><th>Max</th><th>Queries</th><th>Errors</th></tr>
        {$rows}
        </table>
        ",
    ];
}

// ============================================================
// SECTION 4: API Results
// ============================================================
if ($apiResults && !empty($apiResults["results"])) {
    $rows = "";
    foreach ($apiResults["results"] as $r) {
        $color = $r["avg_ms"] < 500 ? "#28a745" : ($r["avg_ms"] < 2000 ? "#ffc107" : "#dc3545");
        $httpCodes = is_array($r["http_codes"]) ? max($r["http_codes"]) : ($r["http_codes"] ?? "?");
        $rows .= "<tr>
            <td>{$r["action"]}</td>
            <td style='color:{$color}'>{$r["avg_ms"]} ms</td>
            <td>{$r["p95_ms"]} ms</td>
            <td>{$r["min_ms"]} ms</td>
            <td>{$r["max_ms"]} ms</td>
            <td>{$r["avg_size_bytes"]} B</td>
            <td>{$httpCodes}</td>
        </tr>";
    }

    $sections[] = [
        "title" => "API Endpoint Benchmarks",
        "html" => "
        <table>
        <tr><th>Action</th><th>Avg</th><th>P95</th><th>Min</th><th>Max</th><th>Size</th><th>HTTP</th></tr>
        {$rows}
        </table>
        ",
    ];
}

// ============================================================
// SECTION 5: k6 Concurrent Load Results
// ============================================================
$k6Section = "";
foreach ($k6Files as $k6File) {
    $scenarioName = basename($k6File, ".json");
    $scenarioLabel = str_replace(["k6_", "_"], ["", " "], $scenarioName);
    $scenarioLabel = ucwords($scenarioLabel);

    $k6Data = loadJson($k6File);
    if (!$k6Data) continue;

    // Try to extract key metrics from k6 JSON output
    $metrics = $k6Data["metrics"] ?? $k6Data;
    $httpReqDuration = $metrics["http_req_duration"] ?? [];
    $httpReqs = $metrics["http_reqs"] ?? [];
    $httpReqFailed = $metrics["http_req_failed"] ?? [];

    $avgMs = round(($httpReqDuration["avg"] ?? 0) * 1000, 1);
    $p50Ms = round((($httpReqDuration["percentiles"] ?? [])["50"] ?? 0) * 1000, 1);
    $p90Ms = round((($httpReqDuration["percentiles"] ?? [])["90"] ?? 0) * 1000, 1);
    $p95Ms = round((($httpReqDuration["percentiles"] ?? [])["95"] ?? 0) * 1000, 1);
    $p99Ms = round((($httpReqDuration["percentiles"] ?? [])["99"] ?? 0) * 1000, 1);
    $reqRate = round($httpReqs["rate"] ?? 0, 1);
    $failRate = round(($httpReqFailed["rate"] ?? 0) * 100, 2);

    $k6Section .= "<tr>
        <td>{$scenarioLabel}</td>
        <td>{$avgMs} ms</td>
        <td>{$p50Ms} ms</td>
        <td>{$p90Ms} ms</td>
        <td>{$p95Ms} ms</td>
        <td>{$p99Ms} ms</td>
        <td>{$reqRate}/s</td>
        <td>{$failRate}%</td>
    </tr>";
}

// Also try to read k6 summary export files
if (empty($k6Section)) {
    foreach ($k6Summaries as $sumFile) {
        $summary = file_get_contents($sumFile);
        $scenarioName = basename($sumFile, ".summary.txt");
        $scenarioLabel = str_replace(["k6_", "_"], ["", " "], $scenarioName);
        $scenarioLabel = ucwords($scenarioLabel);

        // Try to parse summary JSON
        $sumData = json_decode($summary, true);
        if (!$sumData) continue;

        $metrics = $sumData["metrics"] ?? [];
        $durations = $metrics["http_req_duration"] ?? [];
        $reqs = $metrics["http_reqs"] ?? [];

        $k6Section .= "<tr>
            <td>{$scenarioLabel}</td>
            <td>" . round(($durations["avg"] ?? 0) * 1000, 1) . " ms</td>
            <td>" . round((($durations["percentiles"] ?? [])[50] ?? 0) * 1000, 1) . " ms</td>
            <td>" . round((($durations["percentiles"] ?? [])[90] ?? 0) * 1000, 1) . " ms</td>
            <td>" . round((($durations["percentiles"] ?? [])[95] ?? 0) * 1000, 1) . " ms</td>
            <td>" . round((($durations["percentiles"] ?? [])[99] ?? 0) * 1000, 1) . " ms</td>
            <td>" . round($reqs["rate"] ?? 0, 1) . "/s</td>
            <td>" . round(($metrics["http_req_failed"]["rate"] ?? 0) * 100, 2) . "%</td>
        </tr>";
    }
}

if ($k6Section) {
    $sections[] = [
        "title" => "k6 Concurrent Load Testing",
        "html" => "
        <table>
        <tr><th>Scenario</th><th>Avg</th><th>P50</th><th>P90</th><th>P95</th><th>P99</th><th>Throughput</th><th>Error Rate</th></tr>
        {$k6Section}
        </table>
        ",
    ];
}

// ============================================================
// SECTION 6: DB Connection Pool
// ============================================================
if ($dbPool && !empty($dbPool["samples"])) {
    $samples = $dbPool["samples"];
    $peakConns = max(array_column($samples, "threads_connected"));
    $maxConns = $dbPool["max_connections"] ?? 151;
    $peakPct = round(($peakConns / $maxConns) * 100, 1);
    $avgConns = round(array_sum(array_column($samples, "threads_connected")) / count($samples), 1);
    $lockEvents = count(array_filter($samples, fn($s) => ($s["locked_queries"] ?? 0) > 0));

    $sections[] = [
        "title" => "Database Connection Pool",
        "html" => "
        <div class='metrics-row'>
            <div class='metric'><span class='metric-value'>" . ($avgConns) . "</span><span class='metric-label'>Avg Connections</span></div>
            <div class='metric'><span class='metric-value'>{$peakConns}</span><span class='metric-label'>Peak Connections ({$peakPct}% of {$maxConns})</span></div>
            <div class='metric'><span class='metric-value'>{$lockEvents}</span><span class='metric-label'>Lock Events</span></div>
        </div>
        <p>Samples collected: " . count($samples) . "</p>
        ",
    ];
}

// ============================================================
// SECTION 7: Resource Usage
// ============================================================
if (is_file($resourceCsv)) {
    $lines = file($resourceCsv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (count($lines) > 1) {
        $dataRows = array_slice($lines, 1);
        $phpMemValues = $cpuValues = [];
        foreach ($dataRows as $line) {
            $cols = str_getcsv($line);
            if (count($cols) >= 5) {
                $cpuValues[] = (float) $cols[1];
                $phpMemValues[] = (float) $cols[4];
            }
        }
        $avgCpu = count($cpuValues) > 0 ? round(array_sum($cpuValues) / count($cpuValues), 1) : 0;
        $peakCpu = count($cpuValues) > 0 ? round(max($cpuValues), 1) : 0;
        $avgPhpMem = count($phpMemValues) > 0 ? round(array_sum($phpMemValues) / count($phpMemValues), 1) : 0;
        $peakPhpMem = count($phpMemValues) > 0 ? round(max($phpMemValues), 1) : 0;
        $totalSamples = count($dataRows);

        $sections[] = [
            "title" => "System Resource Usage",
            "html" => "
            <div class='metrics-row'>
                <div class='metric'><span class='metric-value'>{$avgCpu}%</span><span class='metric-label'>Avg CPU</span></div>
                <div class='metric'><span class='metric-value'>{$peakCpu}%</span><span class='metric-label'>Peak CPU</span></div>
                <div class='metric'><span class='metric-value'>{$avgPhpMem} MB</span><span class='metric-label'>Avg PHP Memory</span></div>
                <div class='metric'><span class='metric-value'>{$peakPhpMem} MB</span><span class='metric-label'>Peak PHP Memory</span></div>
            </div>
            <p>Samples collected: {$totalSamples} | Data file: resource_usage.csv</p>
            ",
        ];
    }
}

// ============================================================
// SECTION 8: Recommendations
// ============================================================
$recommendations = [];
if ($baseline && !empty($baseline["results"])) {
    $queryHeavy = array_filter($baseline["results"], fn($r) => ($r["avg_queries"] ?? 0) > 30);
    if (!empty($queryHeavy)) {
        $recommendations[] = "<strong>Query-heavy pages:</strong> " . implode(", ", array_map(fn($r) => $r["label"] ?? $r["path"], array_slice($queryHeavy, 0, 3))) . " — investigate N+1 queries or add eager loading.";
    }
    $slowPages = array_filter($baseline["results"], fn($r) => $r["avg_ms"] >= 3000);
    if (!empty($slowPages)) {
        $recommendations[] = "<strong>Slow pages (" . count($slowPages) . "):</strong> " . implode(", ", array_map(fn($r) => $r["label"] ?? $r["path"], array_slice($slowPages, 0, 5))) . " — consider caching or query optimization.";
    }
}

$recHtml = "";
if (!empty($recommendations)) {
    $recHtml = "<ul>";
    foreach ($recommendations as $rec) {
        $recHtml .= "<li>{$rec}</li>";
    }
    $recHtml .= "</ul>";
} else {
    $recHtml = "<p>No specific recommendations — performance looks good.</p>";
}

$sections[] = [
    "title" => "Analysis & Recommendations",
    "html" => $recHtml,
];

// ============================================================
// RENDER HTML
// ============================================================
$allSections = "";
foreach ($sections as $section) {
    $html = $section["html"] ?? "<p>No data available.</p>";
    $allSections .= "
    <div class='section'>
        <h2>{$section["title"]}</h2>
        {$html}
    </div>";
}

// Compute report timestamp
$reportTimestamp = $baseline["timestamp"] ?? date("Y-m-d H:i:s");

$html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>RoyalPanel Performance Report - {$timestamp}</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; background:#f5f5f5; color:#333; padding:20px; }
.container { max-width:1200px; margin:0 auto; }
h1 { font-size:24px; margin-bottom:5px; }
h2 { font-size:18px; color:#495057; margin-bottom:15px; padding-bottom:8px; border-bottom:2px solid #dee2e6; }
h3 { font-size:15px; color:#495057; margin:20px 0 10px; }
.section { background:white; border-radius:8px; padding:20px; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.1); }
table { width:100%; border-collapse:collapse; margin:10px 0; font-size:13px; }
th { background:#f8f9fa; text-align:left; padding:8px 12px; border-bottom:2px solid #dee2e6; font-weight:600; }
td { padding:8px 12px; border-bottom:1px solid #e9ecef; }
tr:hover { background:#f8f9fa; }
.metrics-row { display:flex; gap:15px; flex-wrap:wrap; margin:15px 0; }
.metric { background:#f8f9fa; border-radius:8px; padding:15px 20px; text-align:center; flex:1; min-width:140px; }
.metric-value { display:block; font-size:28px; font-weight:700; color:#007bff; }
.metric-label { display:block; font-size:12px; color:#6c757d; margin-top:4px; }
.grade-box h3 { font-size:22px; border:none; padding:0; }
p { margin:8px 0; line-height:1.5; }
ul { margin:10px 0 10px 20px; }
li { margin:5px 0; line-height:1.4; }
.timestamp { color:#6c757d; font-size:13px; margin-bottom:20px; }
</style>
</head>
<body>
<div class="container">
    <h1>RoyalPanel Performance Report</h1>
    <p class="timestamp">Generated: {$reportTimestamp} | Report: {$timestamp}</p>
    {$allSections}
    <p style="text-align:center; color:#6c757d; font-size:12px; margin:30px 0;">
        Generated by RoyalPanel Load Testing Framework
    </p>
</div>
</body>
</html>
HTML;

file_put_contents($reportFile, $html);
echo "Report generated: {$reportFile}\n";

// Also save as JSON
$reportData = [
    "timestamp" => $timestamp,
    "sections" => array_map(fn($s) => ["title" => $s["title"]], $sections),
    "baseline_summary" => $baseline ? [
        "grade" => $grade ?? "N/A",
        "average_ms" => $baseline["average_ms"] ?? 0,
        "fast" => $baseline["fast"] ?? 0,
        "medium" => $baseline["medium"] ?? 0,
        "slow" => $baseline["slow"] ?? 0,
    ] : null,
];
file_put_contents($reportJson, json_encode($reportData, JSON_PRETTY_PRINT));
echo "JSON report: {$reportJson}\n";

/**
 * Load JSON file, returning null if not found.
 */
function loadJson(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : null;
}
