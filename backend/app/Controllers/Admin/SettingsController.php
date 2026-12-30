<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Utils\MimeType;
use eSpace\App\Controllers\Controller;

/**
 * Admin Settings Controller
 *
 * School-wide settings (name, logo, contact info) shown in the report card header and
 * elsewhere. Single-row config table (school_settings, id=1, seeded by migration 038).
 */
class SettingsController extends Controller
{
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    private const MAX_LOGO_SIZE = 2 * 1024 * 1024; // 2MB

    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * GET /admin/settings
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $stmt = $this->getDb()->query('SELECT * FROM school_settings WHERE id = 1');
        $settings = $stmt->fetch();

        // without a relay (docs/voice-calls.md) many calls between two networks can't connect
        $this->success(($settings ?: []) + ['chat_calls_relay' => \eSpace\App\Services\CallService::hasRelay()]);
    }

    /**
     * PUT /admin/settings
     */
    public function update(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $data = $this->input();
        $fields = ['school_name', 'box_number', 'website', 'email', 'phone', 'motto', 'address'];

        $set = [];
        $params = ['id' => 1];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $set[] = "{$field} = :{$field}";
                $params[$field] = trim((string) $data[$field]);
            }
        }

        if (array_key_exists('max_awards_on_report_card', $data)) {
            // Clamped 1-4: at least one badge should be able to show, and the report card's
            // layout is only designed with room for a handful of award pills before it crowds
            // the definitions/comments sections below it.
            $set[] = 'max_awards_on_report_card = :max_awards_on_report_card';
            $params['max_awards_on_report_card'] = max(1, min(4, (int) $data['max_awards_on_report_card']));
        }

        // Student Voice button on the student dashboard (see Student\StudentVoiceController)
        if (array_key_exists('student_voice_enabled', $data)) {
            $set[] = 'student_voice_enabled = :student_voice_enabled';
            $params['student_voice_enabled'] = !empty($data['student_voice_enabled']) ? 1 : 0;
        }
        if (array_key_exists('student_voice_url', $data)) {
            $url = rtrim(trim((string) $data['student_voice_url']), '/');
            if ($url !== '' && !preg_match('#^https?://\S+$#i', $url)) {
                $this->validationError(['student_voice_url' => 'Use the full address, starting with https://']);
                return;
            }
            $set[] = 'student_voice_url = :student_voice_url';
            $params['student_voice_url'] = $url !== '' ? mb_substr($url, 0, 255) : null;
        }

        // Teachers may start an eNote from a Word document (off by default): the super admin's call
        if (array_key_exists('enote_word_import', $data)) {
            if ($this->getCurrentUserRole() !== 'super_admin') {
                $this->forbidden('Only the super admin can switch Word uploads for eNotes on or off.');
                return;
            }
            $set[] = 'enote_word_import = :enote_word_import';
            $params['enote_word_import'] = !empty($data['enote_word_import']) ? 1 : 0;
        }

        // Voice calls in Chats (Services\CallService)
        if (array_key_exists('chat_calls_enabled', $data)) {
            $from = \eSpace\App\Support\CallRules::hour($data['chat_calls_from'] ?? null);
            $to = \eSpace\App\Support\CallRules::hour($data['chat_calls_to'] ?? null);
            if ($from === null || $to === null || $from >= $to) {
                $this->validationError(['chat_calls_from' => 'Choose a start time that is before the end time']);
                return;
            }
            $set[] = 'chat_calls_enabled = :calls_on, chat_calls_from = :calls_from, chat_calls_to = :calls_to';
            $params += ['calls_on' => !empty($data['chat_calls_enabled']) ? 1 : 0, 'calls_from' => $from, 'calls_to' => $to];
            // students calling each other, and recording
            foreach (['chat_calls_students', 'chat_calls_record'] as $switch) {
                if (array_key_exists($switch, $data)) {
                    $set[] = "{$switch} = :{$switch}";
                    $params[$switch] = !empty($data[$switch]) ? 1 : 0;
                }
            }
        }

        if (empty($set)) {
            $this->validationError(['fields' => 'No valid fields provided']);
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare('UPDATE school_settings SET ' . implode(', ', $set) . ' WHERE id = :id');
        $stmt->execute($params);

        $stmt = $db->query('SELECT * FROM school_settings WHERE id = 1');
        $this->success($stmt->fetch(), 'Settings updated');
    }

    /**
     * POST /admin/settings/logo
     */
    public function uploadLogo(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            $this->error('No logo uploaded or upload error occurred', 400);
            return;
        }

        $file = $_FILES['logo'];

        if ($file['size'] > self::MAX_LOGO_SIZE) {
            $this->error('Logo exceeds maximum size of 2MB', 400);
            return;
        }

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);

        if (!isset(self::ALLOWED_MIME[$mimeType]) || getimagesize($file['tmp_name']) === false) {
            $this->error('Invalid file type. Only JPEG, PNG, and WebP images are allowed', 400);
            return;
        }

        $uploadDir = __DIR__ . '/../../../public/uploads/settings/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $db = $this->getDb();

        $stmt = $db->prepare('SELECT logo_path FROM school_settings WHERE id = 1');
        $stmt->execute();
        $existing = $stmt->fetch();

        $filename = 'logo_' . bin2hex(random_bytes(8)) . '.' . self::ALLOWED_MIME[$mimeType];
        $filepath = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            $this->serverError('Failed to save logo');
            return;
        }

        $logoUrl = '/uploads/settings/' . $filename;

        $stmt = $db->prepare('UPDATE school_settings SET logo_path = :logo_path WHERE id = 1');
        $stmt->execute(['logo_path' => $logoUrl]);

        if ($existing && $existing['logo_path']) {
            $oldPath = __DIR__ . '/../../../public' . $existing['logo_path'];
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $this->success(['logo_path' => $logoUrl], 'Logo updated');
    }
}
