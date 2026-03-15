<?php
// /core/module/client/cron/local_auto_orders.php

header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

// Load Config
$main_config = require_once __DIR__ . '/../../../../int/config.php';

// Security check
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

$db_config = $main_config['db'];

// DB Connection
try {
    $dsn = "mysql:host={$db_config['host']};dbname={$db_config['name']};charset=" . ($db_config['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db_config['user'], $db_config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit('DB connect failed');
}

// Fast ACK
echo "OK\n";
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } else { @ob_flush(); @flush(); }

$HARD_RUNTIME = 55; // Increased runtime
$deadline = microtime(true) + $HARD_RUNTIME;

// --- LOGGING ---
if (!function_exists('debug_cron_log')) {
    function debug_cron_log($message, $data = []) {
        $logFile = __DIR__ . '/../../../../debug_cron_local_subs.log';
        $entry = date('Y-m-d H:i:s') . " - [LOCAL_SUBS] " . $message . "\n";
        if (!empty($data)) {
            $entry .= print_r($data, true) . "\n";
        }
        $entry .= "--------------------------------------------------\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

// --- SCRAPER FUNCTIONS ---

// Configure settings in int/config.php:
// 'scraper_proxy' => 'http://user:pass@host:port'  (optional)
// 'rapidapi_key' => 'your-rapidapi-key'  (for Instagram scraping - RECOMMENDED)

$SCRAPER_PROXY = $main_config['scraper_proxy'] ?? '';
$RAPIDAPI_KEY = $main_config['rapidapi_key'] ?? '';

function fetch_url($url, $extra_headers = []) {
    global $SCRAPER_PROXY;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate');
    
    // Rotate User Agents
    $userAgents = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0',
    ];
    $ua = $userAgents[array_rand($userAgents)];
    curl_setopt($ch, CURLOPT_USERAGENT, $ua);
    
    // Standard browser headers
    $headers = [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
        'Cache-Control: no-cache',
        'Pragma: no-cache',
        'Sec-Fetch-Dest: document',
        'Sec-Fetch-Mode: navigate',
        'Sec-Fetch-Site: none',
        'Sec-Fetch-User: ?1',
        'Upgrade-Insecure-Requests: 1',
    ];
    if (!empty($extra_headers)) {
        $headers = array_merge($headers, $extra_headers);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    // Use proxy if configured
    if (!empty($SCRAPER_PROXY)) {
        curl_setopt($ch, CURLOPT_PROXY, $SCRAPER_PROXY);
    }
    
    $data = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($err) {
        debug_cron_log("Curl error fetching $url: $err");
        return ['html' => '', 'code' => 0, 'error' => $err];
    }
    
    debug_cron_log("Fetched $url - HTTP $http_code - Bytes: " . strlen($data));
    if (strlen($data) > 0 && $http_code != 200) {
        debug_cron_log("Response snippet: " . substr($data, 0, 300));
    }
    
    return ['html' => $data, 'code' => $http_code, 'error' => null];
}

// RapidAPI Instagram Scraper call
function fetch_rapidapi_instagram($username) {
    // Use provided key directly for now, but should be in config in production
    $rapidapi_key = '15b2408d91mshfda06d5e2556a7dp16c324jsn386c4a5a3ed3'; 
    
    debug_cron_log("Trying RapidAPI Instagram Scraper (Stable) for: $username");
    
    // Using instagram-scraper-stable-api
    $url = "https://instagram-scraper-stable-api.p.rapidapi.com/get_ig_user_posts.php";
    
    // Build the Instagram URL from username
    $ig_url = "https://www.instagram.com/" . urlencode($username) . "/";
    
    // Build POST body with correct parameters: username_or_url, amount
    $post_data = http_build_query([
        'username_or_url' => $ig_url,
        'amount' => '12'  // Get 12 posts
    ]);
    
    debug_cron_log("RapidAPI POST data: " . $post_data);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded',
        'x-rapidapi-host: instagram-scraper-stable-api.p.rapidapi.com',
        'x-rapidapi-key: ' . $rapidapi_key
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($err) {
        debug_cron_log("RapidAPI curl error: $err");
        return [];
    }
    
    debug_cron_log("RapidAPI response HTTP $http_code, bytes: " . strlen($response));
    
    // Log raw response for debugging (first 1000 chars)
    debug_cron_log("RapidAPI raw response: " . substr($response, 0, 1000));
    
    if ($http_code != 200) {
        debug_cron_log("RapidAPI error response: " . substr($response, 0, 500));
        return [];
    }
    
    $data = json_decode($response, true);
    $posts = [];
    
    // Parse response based on provided API structure (node inside posts array)
    // e.g. "posts": [ { "node": { "code": "..." } }, ... ]
    if (isset($data['posts']) && is_array($data['posts'])) {
        foreach ($data['posts'] as $item) {
            if (isset($item['node'])) {
                $node = $item['node'];
                $code = $node['code'] ?? $node['shortcode'] ?? null;
                if ($code) {
                    $posts[] = [
                        'id' => $code,
                        'url' => "https://www.instagram.com/p/$code/",
                        'time' => $node['taken_at'] ?? time()
                    ];
                }
            }
        }
    }
    
    // Fallback: try other structures just in case
    if (empty($posts) && isset($data['data']['items']) && is_array($data['data']['items'])) {
        foreach ($data['data']['items'] as $item) {
            $code = $item['code'] ?? $item['shortcode'] ?? null;
            if ($code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => $item['taken_at'] ?? time()
                ];
            }
        }
    } elseif (empty($posts) && is_array($data)) {
        // Sometimes it might return array directly
        foreach ($data as $item) {
            // Handle case where item is directly an array with code (unlikely for this specific API but keeping as fallback)
            if (is_array($item)) {
                $code = $item['code'] ?? $item['shortcode'] ?? null;
                if ($code) {
                    $posts[] = [
                        'id' => $code,
                        'url' => "https://www.instagram.com/p/$code/",
                        'time' => $item['taken_at'] ?? time()
                    ];
                }
            }
        }
    }
    
    debug_cron_log("RapidAPI found " . count($posts) . " posts");
    
    if (!empty($posts)) {
        debug_cron_log("RapidAPI Success Details (First Post):", $posts[0]);
    }
    
    return $posts;
}

// Datalama Instagram API (another free option)
function fetch_datalama_instagram($username) {
    debug_cron_log("Trying Datalama API for: $username");
    
    // Datalama free endpoint
    $url = "https://instagram-data1.p.rapidapi.com/user/feed?username=" . urlencode($username);
    
    global $RAPIDAPI_KEY;
    if (empty($RAPIDAPI_KEY)) {
        return [];
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-RapidAPI-Key: ' . $RAPIDAPI_KEY,
        'X-RapidAPI-Host: instagram-data1.p.rapidapi.com'
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code != 200) {
        debug_cron_log("Datalama API HTTP $http_code");
        return [];
    }
    
    $data = json_decode($response, true);
    $posts = [];
    
    if (isset($data['items']) && is_array($data['items'])) {
        foreach ($data['items'] as $item) {
            $code = $item['code'] ?? $item['shortcode'] ?? null;
            if ($code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => $item['taken_at'] ?? time()
                ];
            }
        }
    }
    
    debug_cron_log("Datalama found " . count($posts) . " posts");
    return $posts;
}

function get_instagram_posts($username) {
    global $RAPIDAPI_KEY;
    $username = trim($username, '/@');
    debug_cron_log("Scraping IG for: $username");
    $posts = [];
    
    // ===== METHOD 1: RapidAPI (MOST RELIABLE) =====
    // Calling the function regardless of config key since we hardcoded it for this test
    $posts = fetch_rapidapi_instagram($username);
    if (!empty($posts)) {
        debug_cron_log("SUCCESS: RapidAPI returned " . count($posts) . " posts");
        return $posts;
    }
    
    if (!empty($RAPIDAPI_KEY)) {
         // Try alternate RapidAPI endpoint if configured
        usleep(500000);
        $posts = fetch_datalama_instagram($username);
        if (!empty($posts)) {
            debug_cron_log("SUCCESS: Datalama API returned " . count($posts) . " posts");
            return $posts;
        }
    } else {
        debug_cron_log("WARNING: No global RapidAPI key configured (using hardcoded one for primary method).");
    }
    
    // ===== METHOD 2: Try Gramhir (newer IG viewer, sometimes works) =====
    debug_cron_log("Method 2: Trying Gramhir...");
    $gramhir_url = "https://gramhir.com/profile/" . urlencode($username);
    $result = fetch_url($gramhir_url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        // Look for post shortcodes in Gramhir
        if (preg_match_all('/data-id="([a-zA-Z0-9_-]{10,})"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (empty($posts) && preg_match_all('/\/p\/([a-zA-Z0-9_-]{10,})/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (!empty($posts)) {
            debug_cron_log("Gramhir found " . count($posts) . " posts");
            return $posts;
        }
    }
    
    // ===== METHOD 3: Pixwox (another IG viewer) =====
    debug_cron_log("Method 3: Trying Pixwox...");
    usleep(500000);
    $pixwox_url = "https://www.pixwox.com/profile/" . urlencode($username) . "/";
    $result = fetch_url($pixwox_url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        if (preg_match_all('/href="[^"]*\/post\/([a-zA-Z0-9_-]+)\/"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (empty($posts) && preg_match_all('/\/p\/([a-zA-Z0-9_-]{10,})/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (!empty($posts)) {
            debug_cron_log("Pixwox found " . count($posts) . " posts");
            return $posts;
        }
    }
    
    // ===== METHOD 4: Dumpor =====
    debug_cron_log("Method 4: Trying Dumpor...");
    usleep(500000);
    $dumpor_url = "https://dumpor.com/v/" . urlencode($username);
    $result = fetch_url($dumpor_url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        if (preg_match_all('/data-code="([a-zA-Z0-9_-]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (empty($posts) && preg_match_all('/\/p\/([a-zA-Z0-9_-]{10,})/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (!empty($posts)) {
            debug_cron_log("Dumpor found " . count($posts) . " posts");
            return $posts;
        }
    }

    // ===== METHOD 5: Picuki (often blocked but try) =====
    debug_cron_log("Method 5: Trying Picuki...");
    usleep(500000);
    $picuki_url = "https://www.picuki.com/profile/" . urlencode($username);
    $result = fetch_url($picuki_url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        if (preg_match_all('/href="https:\/\/www\.picuki\.com\/media\/([a-zA-Z0-9_-]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (empty($posts) && preg_match_all('/\/media\/([a-zA-Z0-9_-]{10,})/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (!empty($posts)) {
            debug_cron_log("Picuki found " . count($posts) . " posts");
            return $posts;
        }
    }
    
    // ===== METHOD 6: Direct IG (last resort, usually blocked) =====
    debug_cron_log("Method 6: Trying direct IG profile (usually blocked)...");
    usleep(1000000);
    $url = "https://www.instagram.com/$username/";
    $result = fetch_url($url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        if (preg_match_all('/"shortcode":"([^"]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (empty($posts) && preg_match_all('/href="\/p\/([a-zA-Z0-9_-]+)\/"/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.instagram.com/p/$code/",
                    'time' => time()
                ];
            }
        }
        if (!empty($posts)) {
            debug_cron_log("Direct IG found " . count($posts) . " posts");
            return $posts;
        }
    }
    
    // No posts found from any method
    debug_cron_log("FAILED: No posts found from any method. Configure RapidAPI key for reliable scraping.");

    // Deduplicate
    $unique = [];
    foreach ($posts as $p) {
        $unique[$p['id']] = $p;
    }
    
    debug_cron_log("Total unique IG posts: " . count($unique));
    return array_values($unique);
}

function get_threads_posts($username) {
    $username = trim($username, '/@');
    debug_cron_log("Scraping Threads for: $username");
    $posts = [];
    
    $url = "https://www.threads.net/@" . urlencode($username);
    $result = fetch_url($url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        // Try multiple patterns
        if (preg_match_all('/href="\/@[^\/]+\/post\/([^"\/?]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.threads.net/@$username/post/$code",
                    'time' => time()
                ];
            }
        }
        // Alt pattern for thread IDs
        if (empty($posts) && preg_match_all('/"code"\s*:\s*"([a-zA-Z0-9_-]+)"/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $code) {
                $posts[] = [
                    'id' => $code,
                    'url' => "https://www.threads.net/@$username/post/$code",
                    'time' => time()
                ];
            }
        }
    }
    
    debug_cron_log("Threads posts found: " . count($posts));
    return $posts;
}

function get_telegram_posts($username) {
    $username = str_replace(['@', 't.me/', 'https://', 'http://'], '', $username);
    $username = trim($username, '/');
    debug_cron_log("Scraping Telegram for: $username");
    $posts = [];
    
    // Telegram public channel preview - this usually works well
    $url = "https://t.me/s/" . urlencode($username);
    $result = fetch_url($url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        // Pattern 1: data-post attribute
        if (preg_match_all('/data-post="([^"]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $pid) {
                $posts[] = [
                    'id' => $pid,
                    'url' => "https://t.me/" . $pid,
                    'time' => time()
                ];
            }
        }
        // Pattern 2: tgme_widget_message with data-view
        if (empty($posts) && preg_match_all('/tgme_widget_message[^>]+data-post="([^"]+)"/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $pid) {
                $posts[] = [
                    'id' => $pid,
                    'url' => "https://t.me/" . $pid,
                    'time' => time()
                ];
            }
        }
    }
    
    debug_cron_log("Telegram posts found: " . count($posts));
    return $posts;
}

function get_vk_posts($username) {
    $username = trim($username, '/');
    debug_cron_log("Scraping VK for: $username");
    $posts = [];
    
    $url = "https://vk.com/" . urlencode($username);
    $result = fetch_url($url);
    
    if ($result['code'] == 200 && !empty($result['html'])) {
        // Pattern 1: data-post-id
        if (preg_match_all('/data-post-id="([^"]+)"/', $result['html'], $matches)) {
            foreach (array_unique($matches[1]) as $pid) {
                $posts[] = [
                    'id' => $pid,
                    'url' => "https://vk.com/wall" . $pid,
                    'time' => time()
                ];
            }
        }
        // Pattern 2: wall_post_id
        if (empty($posts) && preg_match_all('/wall_post_id["\s:]+([0-9_-]+)/', $result['html'], $matches2)) {
            foreach (array_unique($matches2[1]) as $pid) {
                $posts[] = [
                    'id' => $pid,
                    'url' => "https://vk.com/wall" . $pid,
                    'time' => time()
                ];
            }
        }
    }
    
    debug_cron_log("VK posts found: " . count($posts));
    return $posts;
}

function get_youtube_posts($username) {
    $username = trim($username, '/@');
    debug_cron_log("Scraping YouTube for: $username");
    $posts = [];
    
    // Method 1: Try RSS feed first (most reliable, works for channel IDs)
    if (strpos($username, 'UC') === 0 && strlen($username) >= 24) {
        debug_cron_log("Using channel ID RSS feed");
        $url = "https://www.youtube.com/feeds/videos.xml?channel_id=" . urlencode($username);
        $result = fetch_url($url);
        
        if ($result['code'] == 200 && !empty($result['html'])) {
            // RSS feed contains <yt:videoId>VIDEO_ID</yt:videoId>
            if (preg_match_all('/<yt:videoId>([^<]+)<\/yt:videoId>/', $result['html'], $matches)) {
                foreach (array_unique($matches[1]) as $vid) {
                    $posts[] = [
                        'id' => $vid,
                        'url' => "https://www.youtube.com/watch?v=$vid",
                        'time' => time()
                    ];
                }
            }
        }
    }
    
    // Method 2: Try videos page
    if (empty($posts)) {
        debug_cron_log("Trying videos page");
        $url = "https://www.youtube.com/@" . urlencode($username) . "/videos";
        $result = fetch_url($url);
        
        if ($result['code'] == 200 && !empty($result['html'])) {
            // JSON embedded in page: "videoId":"XXXXX"
            if (preg_match_all('/"videoId"\s*:\s*"([a-zA-Z0-9_-]{11})"/', $result['html'], $matches)) {
                foreach (array_unique($matches[1]) as $vid) {
                    $posts[] = [
                        'id' => $vid,
                        'url' => "https://www.youtube.com/watch?v=$vid",
                        'time' => time()
                    ];
                }
            }
        }
    }
    
    // Method 3: Channel page
    if (empty($posts)) {
        debug_cron_log("Trying channel page");
        $url = "https://www.youtube.com/c/" . urlencode($username) . "/videos";
        $result = fetch_url($url);
        
        if ($result['code'] == 200 && !empty($result['html'])) {
            if (preg_match_all('/"videoId"\s*:\s*"([a-zA-Z0-9_-]{11})"/', $result['html'], $matches)) {
                foreach (array_unique($matches[1]) as $vid) {
                    $posts[] = [
                        'id' => $vid,
                        'url' => "https://www.youtube.com/watch?v=$vid",
                        'time' => time()
                    ];
                }
            }
        }
    }
    
    // Deduplicate
    $unique = [];
    foreach ($posts as $p) {
        $unique[$p['id']] = $p;
    }
    
    debug_cron_log("YouTube posts found: " . count($unique));
    return array_values($unique);
}

function get_posts_by_package($package, $username) {
    switch ((int)$package) {
        case 11: // IG
        case 12:
            return get_instagram_posts($username);
        case 13: // Threads
            return get_threads_posts($username);
        case 14: // Telegram
            return get_telegram_posts($username);
        case 15: // YT
        case 16:
        case 17:
            return get_youtube_posts($username);
        case 18: // VK
            return get_vk_posts($username);
        default:
            return [];
    }
}

// --- MAIN LOGIC ---

$conn->query("UPDATE orders SET subscriptions_status = 'expired' WHERE subscriptions_type = 2 AND subscriptions_status = 'active' AND subscriptions_expiry IS NOT NULL AND subscriptions_expiry < NOW() AND subscriptions_expiry != '1970-01-01'");

$sql = "
    SELECT 
        o.order_id, o.client_id, o.service_id, o.subscriptions_username, 
        o.subscriptions_min, o.subscriptions_max, o.subscriptions_posts, o.subscriptions_old_posts,
        o.subscriptions_delay, o.subscriptions_delivery, o.subscriptions_expiry, o.order_create,
        s.service_package, s.service_api, s.api_service AS target_service_id,
        c.balance, c.spent
    FROM orders o
    JOIN services s ON s.service_id = o.service_id
    JOIN clients c ON c.client_id = o.client_id
    WHERE o.subscriptions_type = 2 
      AND o.subscriptions_status = 'active'
      AND s.service_api != 0 
      AND s.api_servicetype != 'Subscription reselling'
      AND s.api_servicetype != 'Subscriptions'
      AND (o.subscriptions_expiry IS NULL OR o.subscriptions_expiry > NOW() OR o.subscriptions_expiry = '1970-01-01')
      AND o.subscriptions_delivery < (o.subscriptions_posts + o.subscriptions_old_posts)
      AND o.last_check < (NOW() - INTERVAL 2 MINUTE)
    LIMIT 10
";

$stm = $conn->prepare($sql);
$stm->execute();
$subs = $stm->fetchAll();

debug_cron_log("Active Subscriptions Found: " . count($subs), $subs);

if (!$subs) exit;

try {
    $checkLog = $conn->prepare("SELECT id FROM subscription_logs WHERE subscription_id = :sub_id AND post_url = :url LIMIT 1");
    $checkLogCount = $conn->prepare("SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = :sub_id");
    $logInsert = $conn->prepare("INSERT INTO subscription_logs (subscription_id, post_url, created_at) VALUES (:sub_id, :url, NOW())");
    // Removed api_servicetype from INSERT as it likely doesn't exist in orders table
    $orderInsert = $conn->prepare("
        INSERT INTO orders SET 
            order_error = '-', order_detail = 'cron_auto', client_id = :cid, service_id = :sid, 
            order_quantity = :qty, order_charge = :charge, order_url = :url, 
            order_create = :created_at, last_check = :checked_at, 
            order_status = 'pending', api_charge = 0, order_profit = 0,
            order_api = :api_id, api_serviceid = :api_sid
    ");
    $updateSub = $conn->prepare("
        UPDATE orders 
        SET subscriptions_delivery = subscriptions_delivery + 1,
            last_check = NOW(),
            subscriptions_status = CASE WHEN subscriptions_delivery + 1 >= (subscriptions_posts + subscriptions_old_posts) THEN 'completed' ELSE subscriptions_status END
        WHERE order_id = :oid
    ");
    $updateClient = $conn->prepare("UPDATE clients SET balance = :bal, spent = :spent WHERE client_id = :cid");
    $updateCheck = $conn->prepare("UPDATE orders SET last_check = NOW() WHERE order_id = :oid");
} catch (Throwable $e) {
    debug_cron_log("Error preparing statements: " . $e->getMessage());
    exit;
}

foreach ($subs as $sub) {
    if (microtime(true) > $deadline) {
        debug_cron_log("Deadline reached.");
        break;
    }

    $username = $sub['subscriptions_username'];
    $package = $sub['service_package'];
    $subId = $sub['order_id'];
    
    debug_cron_log("Processing Sub ID: $subId, User: $username, Package: $package");

    $posts = get_posts_by_package($package, $username);
    debug_cron_log("Posts found: " . count($posts), $posts);

    if (empty($posts)) {
        $updateCheck->execute(['oid' => $sub['order_id']]);
        continue;
    }

    $processed_count = 0;
    $checkLogCount->execute(['sub_id' => $sub['order_id']]);
    $total_logged = $checkLogCount->fetchColumn();
    
    debug_cron_log("Total logged so far: $total_logged");
    
    $limit_old = (int)$sub['subscriptions_old_posts'];
    $limit_new = (int)$sub['subscriptions_posts'];
    
    // Reverse posts to process oldest first if they are old posts? 
    // Usually scrapers return newest first.
    // If we want to catch up old posts, we might want to look at them.
    // For now keeping order as is (newest first usually).
    
    foreach ($posts as $post) {
        $post_url = $post['url'];
        
        $checkLog->execute(['sub_id' => $sub['order_id'], 'url' => $post_url]);
        if ($checkLog->fetch()) {
            continue;
        }
        
        $is_target = false;
        if ($total_logged < $limit_old) {
            $is_target = true;
            debug_cron_log("Targeting OLD post: $post_url");
        } else {
            $new_processed = max(0, $total_logged - $limit_old);
            if ($new_processed < $limit_new) {
                $is_target = true;
                debug_cron_log("Targeting NEW post: $post_url");
            } else {
                debug_cron_log("New post limit reached. Skipping $post_url");
            }
        }
        
        if (!$is_target) continue;

        $qty = rand((int)$sub['subscriptions_min'], (int)$sub['subscriptions_max']);
        $target_sid = (int)$sub['target_service_id'];
        
        $svcStm = $conn->prepare("SELECT service_price, service_api, api_servicetype FROM services WHERE service_id = :id");
        $svcStm->execute(['id' => $sub['service_id']]);
        $svcInfo = $svcStm->fetch();
        
        if (!$svcInfo) {
            debug_cron_log("Service info not found for ID " . $sub['service_id']);
            continue;
        }
        
        $charge = ((float)$svcInfo['service_price'] / 1000) * $qty;
        
        if ($sub['balance'] < $charge) {
            debug_cron_log("Insufficient balance for User " . $sub['client_id']);
            continue;
        }
        
        try {
            $conn->beginTransaction();
            
            $newBal = $sub['balance'] - $charge;
            $newSpent = $sub['spent'] + $charge;
            $updateClient->execute(['bal' => $newBal, 'spent' => $newSpent, 'cid' => $sub['client_id']]);
            
            $currentTs = date('Y-m-d H:i:s');
            $orderInsert->execute([
                'cid'        => $sub['client_id'],
                'sid'        => $sub['service_id'],
                'qty'        => $qty,
                'charge'     => $charge,
                'url'        => $post_url,
                'created_at' => $currentTs,
                'checked_at' => $currentTs,
                'api_id'     => $sub['service_api'],
                'api_sid'    => $sub['target_service_id']
            ]);
            
            $logInsert->execute(['sub_id' => $sub['order_id'], 'url' => $post_url]);
            $updateSub->execute(['oid' => $sub['order_id']]);
            
            $conn->commit();
            debug_cron_log("Order created successfully for $post_url. Charge: $charge");
            
            $sub['balance'] = $newBal;
            $sub['spent'] = $newSpent;
            $processed_count++;
            $total_logged++;
            
        } catch (Throwable $e) {
            $conn->rollBack();
            debug_cron_log("Error creating order: " . $e->getMessage());
        }
    }
    
    if ($processed_count === 0) {
        $updateCheck->execute(['oid' => $sub['order_id']]);
    }
}
