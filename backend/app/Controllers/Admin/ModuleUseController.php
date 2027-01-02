<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ModuleUse;

/**
 * "What people use": which parts of Tusome are used most, hardly or not at all, and where people
 * get stuck. Numbers only, no names.
 *
 * GET /admin/module-use?span=day|week|month&date=YYYY-MM-DD (any day in it; today when left out)
 */
class ModuleUseController extends Controller
{
    public function index(): void
    {
        if (!$this->isAuthenticated() || !in_array($this->getCurrentUserRole(), ['admin', 'super_admin'], true)) {
            $this->forbidden();
            return;
        }
        $span = $this->query('span');
        $date = $this->query('date');
        try {
            $report = ModuleUse::report(\eSpace\Config\Database::read(), in_array($span, ['day', 'week', 'month'], true) ? $span : 'week', is_string($date) ? $date : '');
        } catch (\PDOException $e) {
            error_log('Module use: ' . $e->getMessage());
            $this->error('This report is not ready yet: the database update 198 has not been run.', 422);
            return;
        }
        foreach (['active', 'active_before', 'modules'] as $map) {
            $report[$map] = (object) $report[$map];
        }
        $this->success($report);
    }
}
