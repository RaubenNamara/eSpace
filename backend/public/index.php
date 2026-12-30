<?php

declare(strict_types=1);

// Error traces never carry function arguments (passwords, tokens, what people typed): see SafeTrace
ini_set('zend.exception_ignore_args', '1');

/**
 * eSpace Backend API Entry Point
 * 
 * This is the main entry point for all API requests.
 * It initializes the application and routes requests to appropriate controllers.
 */

// "Is my Tusome ringing?" - asked every few seconds by every open tab where calls are on, so it is
// answered here, before the session, the database and everything else (Support\RingFlag)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && preg_match('#/api/ring/?$#', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) {
    require __DIR__ . '/../app/Support/RingFlag.php';
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo \eSpace\App\Support\RingFlag::isRinging(is_string($_GET['k'] ?? null) ? $_GET['k'] : '') ? '{"ringing":true}' : '{"ringing":false}';
    exit;
}

// Set timezone
date_default_timezone_set('UTC');

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load configuration
require_once __DIR__ . '/../config/Config.php';
require_once __DIR__ . '/../config/Database.php';

use eSpace\Config\Config;

// Load configuration
Config::load();

// Enable error reporting based on environment - APP_DEBUG must be false in production, or PHP
// would print file paths/stack traces straight into the HTTP response body.
error_reporting(E_ALL);
ini_set('display_errors', Config::isDebug() ? '1' : '0');

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    // Configure session settings
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_secure', Config::get('APP_ENV') === 'production' ? '1' : '0');
    ini_set('session.cookie_samesite', Config::get('APP_ENV') === 'production' ? 'Strict' : 'Lax');
    
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Set CORS headers
header('Access-Control-Allow-Origin: ' . Config::get('FRONTEND_URL', 'http://localhost:3000'));
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Max-Age: 86400');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Set JSON header
header('Content-Type: application/json; charset=utf-8');

// A change (POST/PUT/PATCH/DELETE) sent from another website - including another *.tusome.ug
// address, which SameSite cookies count as the same site - is stopped here (Support\RequestOrigin)
$crossSite = \eSpace\App\Support\RequestOrigin::check();
if ($crossSite !== null) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $crossSite]);
    exit;
}
// API answers are live data (chats, marks, notifications): never kept by the browser or a proxy /
// CDN in front of the site, or a page checking for new messages would keep getting the old answer.
// A controller that wants caching (e.g. PublicStatsController) sets its own Cache-Control after this.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');

// An upload bigger than the server's post_max_size is thrown away by PHP before any of our code
// runs ($_POST and $_FILES arrive empty), which would otherwise surface as a confusing "choose a
// file" or validation error. Say plainly that the file is too big, and what the limit is.
$tooBig = (function (): ?array {
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $limit = trim((string) ini_get('post_max_size'));
    if ($length <= 0 || $limit === '' || $limit === '0') {
        return null;
    }
    $bytes = (int) $limit;
    $unit = strtolower(substr($limit, -1));
    $bytes *= match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };
    return $length > $bytes ? ['size' => $length, 'limit' => $bytes] : null;
})();
if ($tooBig !== null && empty($_POST) && empty($_FILES)) {
    $mb = fn (int $b) => $b >= 1024 ** 2 ? round($b / 1024 ** 2) . ' MB' : round($b / 1024) . ' KB';
    http_response_code(413);
    echo json_encode([
        'success' => false,
        'message' => "This file is {$mb($tooBig['size'])} - the server accepts uploads up to {$mb($tooBig['limit'])}. Use a smaller file or ask the administrator to raise the limit.",
        'errors' => ['file' => 'File too large'],
    ]);
    exit;
}

// Outside monitors ask whether Tusome is well (Support\Health) - answered before the maintenance
// switch and the tenant guard, so a monitor always gets a real answer
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && preg_match('#/api/health/?$#', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) {
    (new \eSpace\App\Controllers\HealthController())->index();
}

// The developer portal's "Suspend Tusome" switch (Support\Maintenance): while the team updates the
// system, every request gets 503 and the app shows its "being updated" screen. Sessions are kept,
// so everyone carries on where they were once it is switched off.
$maintenance = \eSpace\App\Support\Maintenance::blocks();
if ($maintenance !== null) {
    http_response_code(503);
    header('Retry-After: 120');
    echo json_encode(['success' => false, 'maintenance' => true] + \eSpace\App\Support\Maintenance::publicState($maintenance));
    exit;
}

// A signed-in session whose school has been paused or removed is signed out before anything runs
// (see Tenant - each school has its own database, chosen at login)
$tenantBlocked = \eSpace\App\Support\Tenant::guardSession();
if ($tenantBlocked !== null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => $tenantBlocked]);
    exit;
}

// A demo visitor (the website's "Try Tusome") can look at everything but not change what the next one finds
$demoBlocked = \eSpace\App\Middleware\DemoGuard::check();
if ($demoBlocked !== null) {
    http_response_code(\eSpace\App\Middleware\DemoGuard::$status);
    echo json_encode(['success' => false, 'message' => $demoBlocked, 'demo' => true]);
    exit;
}

// A grayed learner (finished S.4/S.6, or left) reads their old work but changes nothing
$standingBlocked = \eSpace\App\Middleware\StandingGuard::check();
if ($standingBlocked !== null) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $standingBlocked, 'read_only' => true]);
    exit;
}

// Load routes
require_once __DIR__ . '/../routes/api.php';

// The router will handle the request and send the response
