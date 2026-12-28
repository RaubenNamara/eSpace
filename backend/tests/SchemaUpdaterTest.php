<?php

declare(strict_types=1);

use eSpace\App\Services\SchemaUpdater;
use PHPUnit\Framework\TestCase;

/** The database updates that run on every school (developer portal Updates, update_schools.php) */
final class SchemaUpdaterTest extends TestCase
{
    public function testSplitsOnSemicolonsOutsideQuotesAndComments(): void
    {
        $sql = "-- a comment; not a step\nCREATE TABLE a (x INT);\n"
            . "INSERT INTO a VALUES ('one; two', \"it''s\");\n/* block; comment */ UPDATE a SET x = 1;\n# hash comment;\n";
        $steps = SchemaUpdater::statements($sql);
        $this->assertCount(3, $steps);
        $this->assertSame('CREATE TABLE a (x INT)', $steps[0]);
        $this->assertStringContainsString("'one; two'", $steps[1]);
        $this->assertStringStartsWith('UPDATE a', trim($steps[2]));
    }

    public function testFilesAreTheNumberedOnesInOrder(): void
    {
        $files = SchemaUpdater::files();
        $this->assertNotEmpty($files);
        foreach ($files as $f) {
            $this->assertMatchesRegularExpression('/^\d+_.+\.sql$/', $f);
        }
        $numbers = array_map('intval', $files);
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers, 'files() keeps the order they were written in');
    }

    public function testEveryUpdateFileHasSteps(): void
    {
        $dir = dirname(__DIR__, 2) . '/database/migrations/';
        foreach (SchemaUpdater::files() as $f) {
            $this->assertNotEmpty(SchemaUpdater::statements((string) file_get_contents($dir . $f)), "$f has no SQL steps");
        }
    }

    public function testAlreadyInPlaceErrorsAreRecognised(): void
    {
        $e = new \PDOException('Duplicate column name');
        $e->errorInfo = ['42S21', 1060, 'Duplicate column name'];
        $this->assertTrue(SchemaUpdater::alreadyInPlace($e));

        $real = new \PDOException('Unknown column');
        $real->errorInfo = ['42S22', 1054, 'Unknown column'];
        $this->assertFalse(SchemaUpdater::alreadyInPlace($real));
    }
}
