<?php

declare(strict_types=1);

namespace eSpace\Routes;

use eSpace\App\Controllers\Controller;
use eSpace\App\Middleware\AuthMiddleware;
use eSpace\App\Middleware\RoleMiddleware;
use eSpace\App\Middleware\CSRFMiddleware;
use eSpace\App\Middleware\RateLimitMiddleware;
use eSpace\App\Middleware\MustChangePasswordMiddleware;

/**
 * Router Class
 * 
 * Handles URL routing and middleware execution.
 * Maps HTTP requests to controller methods.
 */

class Router
{
    private static array $routes = [];
    private static array $middleware = [];
    private static array $groupMiddleware = [];
    private static string $currentGroupPrefix = '';

    /**
     * Register a GET route
     */
    public static function get(string $path, array|string $handler, array $middleware = []): void
    {
        self::addRoute('GET', $path, $handler, $middleware);
    }

    /**
     * Register a POST route
     */
    public static function post(string $path, array|string $handler, array $middleware = []): void
    {
        self::addRoute('POST', $path, $handler, $middleware);
    }

    /**
     * Register a PUT route
     */
    public static function put(string $path, array|string $handler, array $middleware = []): void
    {
        self::addRoute('PUT', $path, $handler, $middleware);
    }

    /**
     * Register a PATCH route
     */
    public static function patch(string $path, array|string $handler, array $middleware = []): void
    {
        self::addRoute('PATCH', $path, $handler, $middleware);
    }

    /**
     * Register a DELETE route
     */
    public static function delete(string $path, array|string $handler, array $middleware = []): void
    {
        self::addRoute('DELETE', $path, $handler, $middleware);
    }

    /**
     * Add route to registry
     */
    private static function addRoute(string $method, string $path, array|string $handler, array $middleware): void
    {
        $fullPath = self::$currentGroupPrefix . $path;
        
        // Merge group middleware with route middleware
        $allMiddleware = array_merge(self::$groupMiddleware, $middleware);

        self::$routes[$method][$fullPath] = [
            'handler' => $handler,
            'middleware' => $allMiddleware
        ];
    }

    /**
     * Create a route group with shared middleware and prefix
     */
    public static function group(array $attributes, callable $callback): void
    {
        $previousPrefix = self::$currentGroupPrefix;
        $previousMiddleware = self::$groupMiddleware;

        if (isset($attributes['prefix'])) {
            self::$currentGroupPrefix .= $attributes['prefix'];
        }

        if (isset($attributes['middleware'])) {
            self::$groupMiddleware = array_merge(
                self::$groupMiddleware,
                (array) $attributes['middleware']
            );
        }

        $callback();

        // Restore previous state
        self::$currentGroupPrefix = $previousPrefix;
        self::$groupMiddleware = $previousMiddleware;
    }

    /**
     * Dispatch the incoming request
     */
    public static function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = self::getRequestUri();

        // Handle OPTIONS requests for CORS
        if ($method === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        // Find matching route
        $route = self::findRoute($method, $uri);

        if (!$route) {
            self::notFound();
            return;
        }

        // Extract parameters
        $params = self::extractParams($uri, $route['pattern']);

        // Execute handler
        self::executeHandler($route['handler'], $params, $route['middleware'], $route['pattern']);
    }

    /**
     * Get request URI
     */
    private static function getRequestUri(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // Remove query string
        if (($pos = strpos($uri, '?')) !== false) {
            $uri = substr($uri, 0, $pos);
        }

        // Remove base path if configured - this is the direct-hit case, where the request
        // physically lives under this script's own directory (e.g. /backend/public/api/... hit
        // straight on, or Vite's dev proxy forwarding /api/... through unchanged).
        $basePath = self::getBasePath();
        if ($basePath && str_starts_with($uri, $basePath)) {
            $uri = substr($uri, strlen($basePath));
        } elseif (($apiPos = strpos($uri, '/api/')) !== false) {
            // Reached through a rewritten alias instead (e.g. production's public-facing
            // /eSpace/api/... rewritten in .htaccess to this script) - SCRIPT_NAME then reflects
            // this script's own physical path, which the original REQUEST_URI never lived under,
            // so the stripping above can't match. Every API route is registered under /api, so
            // anchor on that segment instead.
            $uri = substr($uri, $apiPos);
        }

        return '/' . trim($uri, '/');
    }

    /**
     * Get base path from configuration
     */
    private static function getBasePath(): string
    {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        return dirname($scriptName);
    }

    /**
     * Find matching route
     */
    private static function findRoute(string $method, string $uri): ?array
    {
        if (!isset(self::$routes[$method])) {
            return null;
        }

        foreach (self::$routes[$method] as $pattern => $route) {
            $regex = self::convertToRegex($pattern);
            
            if (preg_match($regex, $uri, $matches)) {
                return [
                    'handler' => $route['handler'],
                    'middleware' => $route['middleware'],
                    'pattern' => $pattern
                ];
            }
        }

        return null;
    }

    /**
     * Convert route pattern to regex
     */
    private static function convertToRegex(string $pattern): string
    {
        // Replace {id} style parameters with regex
        $pattern = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '([^/]+)', $pattern);
        
        // Escape special characters except for the capture groups
        $pattern = str_replace('/', '\/', $pattern);
        
        return '/^' . $pattern . '$/';
    }

    /**
     * Extract parameters from URI
     */
    private static function extractParams(string $uri, string $pattern): array
    {
        $params = [];
        $regex = self::convertToRegex($pattern);
        
        if (preg_match($regex, $uri, $matches)) {
            array_shift($matches); // Remove full match
            $params = $matches;
        }

        return $params;
    }

    /**
     * Execute route handler with middleware
     */
    private static function executeHandler(array|string $handler, array $params, array $middleware, string $pattern = ''): void
    {
        
        // Parse string handler format "Controller@method"
        if (is_string($handler) && str_contains($handler, '@')) {
            [$controllerClass, $method] = explode('@', $handler);
            $handler = [$controllerClass, $method];
        }
        
        // Instantiate controller
        $controller = null;
        if (is_array($handler)) {
            [$controllerClass, $method] = $handler;
            try {
                $controller = new $controllerClass();
            } catch (\Throwable $e) {
                self::serverError($e, 'Controller instantiation failed', $controllerClass . ': ');
            }
        } else {
            // For closure handlers
            $method = $handler;
        }

        // Execute middleware
        foreach ($middleware as $mw) {
            $middlewareInstance = self::instantiateMiddleware($mw, $controller);
            
            if ($middlewareInstance && !$middlewareInstance->handle()) {
                error_log("Middleware blocked request: " . $mw);
                return; // Middleware stopped the request
            }
        }

        self::releaseSession($middleware, $pattern);

        // Execute handler
        try {
            if ($controller) {
                
                if (!method_exists($controller, $method)) {
                    error_log('Route points at a missing method: ' . get_class($controller) . '@' . $method);
                    http_response_code(404);
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Route not found'
                    ]);
                    exit;
                }
                
                // Set global route parameters for controllers that use routeParam()
                global $routeParams;
                $routeParams = [];
                
                // Extract parameter names from the pattern
                preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $pattern, $paramNames);
                
                // Map parameter names to values
                foreach ($paramNames[1] as $index => $paramName) {
                    if (isset($params[$index])) {
                        $routeParams[$paramName] = $params[$index];
                    }
                }
                
                $controller->$method(...$params);
            } elseif (is_callable($handler)) {
                call_user_func_array($handler, $params);
            }
        } catch (\Throwable $e) {
            self::serverError($e, 'Handler execution failed');
        }
        
    }

    /**
     * PHP locks a person's session for as long as a request has it open, so the several requests a
     * page sends at once were answered one after another. A signed-in GET only reads the session:
     * it is let go before the handler runs, and they are answered side by side. $_SESSION can still
     * be read; anything a GET handler puts in it lasts for that request only.
     * The sign-in and developer portal routes manage the session themselves and keep it.
     */
    private static function releaseSession(array $middleware, string $pattern): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !in_array('auth', $middleware, true)) {
            return;
        }
        if (str_starts_with($pattern, '/api/auth/') || str_starts_with($pattern, '/api/devportal/')) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * A server error the person can report: a short reference code goes in the answer and on the
     * same error_log line as the real error, so support finds it by searching the log for "ref ABC123".
     * \Throwable, not \Exception: PHP's own errors (a TypeError, a call to an undefined function)
     * would otherwise end in a blank 500 page.
     */
    private static function serverError(\Throwable $e, string $what, string $prefix = ''): never
    {
        $ref = strtoupper(bin2hex(random_bytes(3)));
        $where = ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . strtok($_SERVER['REQUEST_URI'] ?? '', '?');
        error_log("[ref {$ref}] {$what} ({$where}): " . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        error_log("[ref {$ref}] trace: " . \eSpace\App\Support\SafeTrace::of($e));
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode([
            'success' => false,
            'message' => "Something went wrong on the server. Please try again. If it keeps happening, tell support this code: {$ref}",
            'ref' => $ref,
        ] + (\eSpace\Config\Config::isDebug() ? ['error' => $prefix . $e->getMessage()] : []));
        exit;
    }

    /**
     * Instantiate middleware
     */
    private static function instantiateMiddleware(string $middleware, ?Controller $controller): ?object
    {
        // Skip middleware if controller is not available (for public routes)
        if ($controller === null && in_array($middleware, ['rate_limit'])) {
            return null;
        }
        
        // Handle role middleware (format: role:admin,role:teacher, etc.)
        if (str_starts_with($middleware, 'role:')) {
            $roles = explode(':', $middleware)[1];
            $rolesArray = explode(',', $roles);
            return self::instantiateRoleMiddleware($rolesArray, $controller);
        }
        
        return match ($middleware) {
            'auth' => new AuthMiddleware($controller),
            'csrf' => new CSRFMiddleware($controller),
            'rate_limit' => new RateLimitMiddleware($controller),
            'must_change_password' => new MustChangePasswordMiddleware($controller),
            default => null
        };
    }

    /**
     * Instantiate role middleware with parameters
     */
    private static function instantiateRoleMiddleware(array $roles, ?Controller $controller): RoleMiddleware
    {
        return new RoleMiddleware($controller, $roles);
    }

    /**
     * Handle 404 Not Found
     */
    private static function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Route not found'
        ]);
        exit;
    }

    /**
     * Get all registered routes (for debugging)
     */
    public static function getRoutes(): array
    {
        return self::$routes;
    }
}
