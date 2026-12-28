<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\DataChecks;

/**
 * The admin's Checks page: school data to put right before releasing reports, when setting up a
 * term, and in accounts, plus marks changed after release (Services\DataChecks). Read-only.
 * GET /admin/checks
 */
class DataChecksController extends Controller
{
    public function index(): void
    {
        if (!in_array($this->getCurrentUserRole(), ['admin', 'super_admin'], true)) {
            $this->forbidden();
            return;
        }
        $checks = (new DataChecks(\eSpace\Config\Database::getInstance()))->all();
        $this->success(['checks' => $checks, 'checked_at' => date('c')]);
    }
}
