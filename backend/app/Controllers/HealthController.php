<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Support\Health;

/**
 * GET /api/health - for outside monitors (UptimeRobot): {"status":"ok"} with 200, "degraded" with
 * 200, "down" with 503. The checks themselves (Support\Health) are shown only with the
 * X-Health-Token header (HEALTH_TOKEN in .env), since they name files and schools.
 */
class HealthController extends Controller
{
    public function index(): void
    {
        $result = Health::run();
        $token = (string) (\eSpace\Config\Config::get('HEALTH_TOKEN') ?: '');
        $given = (string) ($_SERVER['HTTP_X_HEALTH_TOKEN'] ?? '');
        $body = ['status' => $result['status'], 'time' => date('c')];
        if ($token !== '' && $given !== '' && hash_equals($token, $given)) {
            $body['checks'] = $result['checks'];
        }
        header('Cache-Control: no-store');
        http_response_code($result['status'] === 'down' ? 503 : 200);
        echo json_encode($body);
        exit;
    }
}
