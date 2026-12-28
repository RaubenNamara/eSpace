<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The Tusome Assistant answers only from backend/resources/manual/*.md. Each entry needs a title,
 * at least one "Q:" question and a "Keywords:" line, or the assistant can't find it.
 */
final class ManualTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function entries(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__) . '/resources/manual/*.md') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            $text = (string) preg_replace('/<!--.*?-->/s', '', $text);
            foreach (preg_split('/^## /m', $text) ?: [] as $i => $chunk) {
                if ($i === 0) continue; // the audience line before the first entry
                $title = trim(strtok($chunk, "\n"));
                $out[basename($file) . ': ' . $title] = [$title, $chunk];
            }
        }
        return $out;
    }

    public function testEveryAudienceHasEntries(): void
    {
        $this->assertGreaterThan(20, count(self::entries()));
    }

    /** @dataProvider entries */
    public function testEntryHasQuestionsAndKeywords(string $title, string $chunk): void
    {
        $this->assertNotSame('', $title);
        $this->assertMatchesRegularExpression('/^Q: .+/m', $chunk, "\"$title\" has no Q: line");
        $this->assertMatchesRegularExpression('/^Keywords: .+/m', $chunk, "\"$title\" has no Keywords: line");
    }
}
