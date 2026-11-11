<?php
/**
 * Development router script for PHP built-in server.
 *
 * Blocks direct access to sensitive files/directories that would normally
 * be protected by .htaccess in production (Apache/Nginx).
 *
 * Usage:
 *   php -S 127.0.0.1:8080 dev_router.php
 */

// --- Paths that must NEVER be served ---
$blockedPrefixes = [
    '/core/google/',
    '/core/language/',
    '/core/lib/',
    '/core/module/',
    '/core/temp/',
    '/int/',
    '/logs/',
    '/tests/',
    '/uploads/',
    '/node_modules/',
    '/.git/',
    '/.qoder/',
    '/.vscode/',
    '/.zed/',
    '/vendor/',
    '/vendors/',
];

$blockedExtensions = [
    '.log',
    '.txt',
    '.sql',
    '.md',
    '.lock',
    '.json',
    '.env',
    '.htaccess',
    '.gitignore',
    '.ps1',
    '.bat',
    '.phtml',
    '.pht',
    '.phps',
    '.inc',
    '.bak',
    '.backup',
    '.old',
    '.orig',
    '.dist',
    '.pem',
    '.key',
];

$requestUri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$requestUri = '/' . ltrim($requestUri, '/');

// Reject traversal and private/legacy receipt URLs before any static serving.
$normalizedRequest = str_replace('\\', '/', $requestUri);
if (strpos($normalizedRequest, "\0") !== false
    || preg_match('~(?:^|/)\.\.(?:/|$)~', $normalizedRequest)
    || preg_match('~^/(?:public/)?assets/images/bank_payments(?:/|$)~i', $normalizedRequest)
    || preg_match('~^/(?:public/)?private(?:/|$)~i', $normalizedRequest)) {
    http_response_code(403);
    exit("403 Forbidden\n");
}

// Only these upload directories contain public images. Ticket attachments and
// other uploads must go through their authenticated application endpoints.
if (strncasecmp($normalizedRequest, '/uploads/', strlen('/uploads/')) === 0) {
    if (!preg_match('~^/uploads/(builder|category-icons)/([a-zA-Z0-9_-]+\.(?:png|jpe?g|gif|webp))$~i', $normalizedRequest, $matches)) {
        http_response_code(403);
        exit("403 Forbidden\n");
    }
    $uploadRoot = realpath(__DIR__ . '/uploads/' . $matches[1]);
    $uploadFile = realpath(__DIR__ . $normalizedRequest);
    if ($uploadRoot === false || $uploadFile === false || !is_file($uploadFile)
        || strncasecmp($uploadFile, $uploadRoot . DIRECTORY_SEPARATOR, strlen($uploadRoot . DIRECTORY_SEPARATOR)) !== 0) {
        http_response_code(404);
        exit("404 Not Found\n");
    }
    $mimeTypes = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    header('Content-Type: ' . $mimeTypes[strtolower(pathinfo($uploadFile, PATHINFO_EXTENSION))]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($uploadFile));
    readfile($uploadFile);
    exit;
}


// Development: proxy /assets/ requests to public/assets/ then root assets/
if (strpos($requestUri, '/assets/') === 0) {
    // Only allow static asset extensions (same policy as /core/temp/)
    $allowedStaticExts = ['css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'json', 'map', 'txt'];
    $ext = strtolower(pathinfo($requestUri, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedStaticExts, true)) {
        http_response_code(403);
        echo "403 Forbidden — Only static assets are allowed from this path.\n";
        exit;
    }
    $mimeTypes = [
        'css' => 'text/css', 'js' => 'application/javascript',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
        'webp' => 'image/webp', 'json' => 'application/json', 'map' => 'application/json',
    ];
    // Try public/assets/ first (theme assets copied for production)
    $publicAssetPath = __DIR__ . '/public' . $requestUri;
    // Fall back to root assets/ (shared vendor files like bootstrap, jquery)
    $rootAssetPath = __DIR__ . $requestUri;
    $assetPath = null;
    foreach ([[$publicAssetPath, __DIR__ . '/public/assets'], [$rootAssetPath, __DIR__ . '/assets']] as [$candidate, $root]) {
        $realRoot = realpath($root);
        $realFile = realpath($candidate);
        if ($realRoot !== false && $realFile !== false && is_file($realFile)
            && strncasecmp($realFile, $realRoot . DIRECTORY_SEPARATOR, strlen($realRoot . DIRECTORY_SEPARATOR)) === 0) {
            $assetPath = $realFile;
            break;
        }
    }
    if ($assetPath) {
        $ext = strtolower(pathinfo($assetPath, PATHINFO_EXTENSION));
        $mime = $mimeTypes[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($assetPath));
        header('Cache-Control: public, max-age=86400');
        // Sandboxed builder preview frames have an opaque origin; icon fonts
        // need an explicit CORS allowance to render there.
        if (in_array($ext, ['woff', 'woff2', 'ttf', 'eot'], true)) {
            header('Access-Control-Allow-Origin: *');
        }
        readfile($assetPath);
        exit;
    }
    // Asset not found — let index.php handle it (404 page)
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require __DIR__ . '/index.php';
    return true;
}

$filePath = __DIR__ . $requestUri;

// Block sensitive directories
foreach ($blockedPrefixes as $prefix) {
    if (strncasecmp($requestUri, $prefix, strlen($prefix)) === 0) {
        // Only allow specific static asset extensions from /core/temp/.
        if ($prefix === '/core/temp/') {
            $ext = strtolower(pathinfo($requestUri, PATHINFO_EXTENSION));
            $allowedStaticExts = ['css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'json', 'map', 'txt'];
            if (!in_array($ext, $allowedStaticExts, true)) {
                http_response_code(403);
                echo "403 Forbidden — Only static assets are allowed from this path.\n";
                exit;
            }
            // Allowed static asset: let it through (return false below will serve it)
            continue;
        }
        http_response_code(403);
        echo "403 Forbidden — Direct access to this path is blocked by the development router.\n";
        exit;
    }
}

// Block sensitive file extensions (checks both URL path and actual file on disk)
$ext = strtolower(pathinfo($requestUri, PATHINFO_EXTENSION));
$blockExt = in_array('.' . $ext, $blockedExtensions, true);
if (!$blockExt && is_file($filePath)) {
    $realExt = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $blockExt = in_array('.' . $realExt, $blockedExtensions, true);
}
if ($blockExt) {
    http_response_code(403);
    echo "403 Forbidden — Files with extension .{$ext} are blocked by the development router.\n";
    exit;
}

// If the file exists and is a safe static file, let PHP built-in server serve it
if (is_file($filePath) && strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'php') {
    return false;
}

// Only front controllers may be addressed as PHP, including missing paths.
if ($ext === 'php' && !in_array(strtolower($requestUri), ['/index.php', '/public/index.php'], true)) {
    http_response_code(403);
    exit("403 Forbidden\n");
}

// If the file exists and is a PHP file, serve it
if (is_file($filePath)) {
    if (!in_array(strtolower($requestUri), ['/index.php', '/public/index.php'], true)) {
        http_response_code(403);
        exit("403 Forbidden\n");
    }
    require $filePath;
    return true;
}

// For directories and non-existent paths, route through index.php (front controller)
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
return true;

// For all other static files, return false to let PHP built-in server handle them
return false;
