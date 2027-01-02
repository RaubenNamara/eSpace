<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

/**
 * Easy reading: the signed-in person's own text size, contrast and spacing (every role).
 *
 * GET /reading-settings
 * PUT /reading-settings  { text_size: normal|large|largest, contrast: bool, spacing: bool }
 */
class ReadingSettingsController extends Controller
{
    public const SIZES = ['normal', 'large', 'largest'];

    public function show(): void
    {
        $who = $this->who();
        if (!$who) {
            $this->unauthorized();
            return;
        }
        $row = null;
        try {
            $stmt = \eSpace\Config\Database::getInstance()->prepare('SELECT text_size, contrast, spacing FROM reading_settings WHERE role = ? AND user_id = ?');
            $stmt->execute($who);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\PDOException $e) {
            error_log('Reading settings: ' . $e->getMessage());
        }
        $this->success(['text_size' => $row['text_size'] ?? 'normal', 'contrast' => (bool) ($row['contrast'] ?? false), 'spacing' => (bool) ($row['spacing'] ?? false)]);
    }

    public function update(): void
    {
        $who = $this->who();
        if (!$who) {
            $this->unauthorized();
            return;
        }
        $size = $this->input('text_size');
        $contrast = $this->input('contrast');
        $spacing = $this->input('spacing');
        if (!in_array($size, self::SIZES, true) || !is_bool($contrast) || !is_bool($spacing)) {
            $this->error('Choose a text size, and contrast and spacing on or off.', 422);
            return;
        }
        // an admin looking through someone's account, or a demo visitor, changes nobody's settings
        if (empty($_SESSION['impersonator']) && empty($_SESSION['demo'])) {
            try {
                \eSpace\Config\Database::getInstance()->prepare(
                    'INSERT INTO reading_settings (role, user_id, text_size, contrast, spacing) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE text_size = VALUES(text_size), contrast = VALUES(contrast), spacing = VALUES(spacing)'
                )->execute([...$who, $size, (int) $contrast, (int) $spacing]);
            } catch (\PDOException $e) {
                error_log('Reading settings: ' . $e->getMessage());
                $this->error('Could not save this to your account. It still works on this device.', 422);
                return;
            }
        }
        $this->success(['text_size' => $size, 'contrast' => $contrast, 'spacing' => $spacing]);
    }

    /** @return array{0: string, 1: int}|null */
    private function who(): ?array
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);
        $role = (string) ($_SESSION['role'] ?? '');
        return $this->isAuthenticated() && $id && $role !== '' ? [$role, $id] : null;
    }
}
