<?php

declare(strict_types=1);

use eSpace\App\Controllers\ReadingSettingsController;
use PHPUnit\Framework\TestCase;

/** Easy reading: the sizes the page offers, the server accepts and the table stores are the same */
final class ReadingSettingsTest extends TestCase
{
    public function testTheSizesAgreeEverywhere(): void
    {
        $root = dirname((string) (new ReflectionClass(ReadingSettingsController::class))->getFileName(), 4);
        $sizes = ReadingSettingsController::SIZES;
        $sql = (string) file_get_contents($root . '/database/migrations/199_reading_settings.sql');
        $this->assertSame(1, preg_match('/text_size`?\s+ENUM\(([^)]+)\)/i', $sql, $m));
        $this->assertSame($sizes, array_map(fn ($s) => trim($s, " '"), explode(',', $m[1])));
        $store = (string) file_get_contents($root . '/frontend/src/stores/reading.ts');
        $this->assertStringContainsString("TextSize = '" . implode("' | '", $sizes) . "'", $store);
        $css = (string) file_get_contents($root . '/frontend/src/assets/reading.css');
        foreach (array_diff($sizes, ['normal']) as $size) {
            $this->assertStringContainsString("html[data-text='$size'] { font-size:", $css);
        }
    }
}
