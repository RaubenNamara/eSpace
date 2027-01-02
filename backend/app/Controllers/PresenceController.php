<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Repositories\UserRepository;
use eSpace\App\Services\ModuleUse;

/**
 * Presence Controller
 *
 * Shared across every role (student/teacher/hod/admin) - a single heartbeat endpoint the
 * frontend calls periodically while the app is open, so chat can show an "online"
 * indicator. Not chat-specific itself: it just stamps last_active_at on whichever role table the
 * current session belongs to (see UserRepository::updateLastActive).
 */
class PresenceController extends Controller
{
    /**
     * POST /presence/ping  { use?: [{ module, visits, seconds, quick, stuck, errors, help, trouble }] }
     * use: what was opened since the last signal, for the "What people use" report (ModuleUse)
     */
    public function ping(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            $this->error('User not found', 403);
            return;
        }

        // An admin looking through someone's account ("Log in as") doesn't make that person online
        if (empty($_SESSION['impersonator'])) {
            (new UserRepository())->updateLastActive((int) $userId, $_SESSION['role'] ?? null);
            $role = (string) ($_SESSION['role'] ?? '');
            $use = empty($_SESSION['demo']) ? ModuleUse::clean($this->input('use'), $role) : [];
            if ($use) {
                try {
                    ModuleUse::add(\eSpace\Config\Database::getInstance(), $role, (int) $userId, $use);
                } catch (\PDOException $e) {
                    error_log('Module use: ' . $e->getMessage()); // counting never gets in anyone's way
                }
            }
        }

        $this->success([], 'ok');
    }
}
