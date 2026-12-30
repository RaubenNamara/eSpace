<?php

declare(strict_types=1);

namespace eSpace\Tests;

use eSpace\App\Support\ENotePages;
use PHPUnit\Framework\TestCase;

/** Deleting a topic whose earlier pages were already deleted. */
class ENotePagesTest extends TestCase
{
    private \PDO $db;
    private string $name = '';

    protected function setUp(): void
    {
        try {
            $this->db = new \PDO(
                'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('TEST_DB_NAME') ?: 'espace'),
                getenv('TEST_DB_USER') ?: 'root',
                getenv('TEST_DB_PASS') ?: '',
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 3]
            );
        } catch (\PDOException $e) {
            $this->markTestSkipped('No local database');
        }
        // a throwaway database: the update reads the table twice, which temporary tables don't allow
        $this->name = 'tusome_test_' . bin2hex(random_bytes(4));
        try {
            $this->db->exec("CREATE DATABASE {$this->name}");
        } catch (\PDOException $e) {
            $this->name = '';
            $this->markTestSkipped('Cannot make a test database');
        }
        $this->db->exec("USE {$this->name}");
        $this->db->exec('CREATE TABLE enote_topics (id INT PRIMARY KEY, deleted_at TIMESTAMP NULL)');
        $this->db->exec('CREATE TABLE enote_pages (id INT AUTO_INCREMENT PRIMARY KEY, topic_id INT, order_number INT, deleted_at TIMESTAMP NULL,
                         UNIQUE KEY unique_topic_order (topic_id, order_number, deleted_at))');
        $this->db->exec('INSERT INTO enote_topics (id) VALUES (1), (2), (3)');
    }

    protected function tearDown(): void
    {
        if ($this->name !== '') {
            $this->db->exec("DROP DATABASE {$this->name}");
        }
    }

    private function howMany(string $sql): int
    {
        return (int) $this->db->query($sql)->fetchColumn();
    }

    public function testPagesDeletedEarlierFromTheSamePlaceDoNotStopTheDelete(): void
    {
        $this->db->exec("INSERT INTO enote_pages (topic_id, order_number, deleted_at) VALUES
            (1, 2, '2026-12-01 10:00:00'), (1, 2, '2026-12-02 10:00:00'), (1, 1, NULL), (1, 2, NULL), (2, 1, NULL)");
        try {
            $this->db->exec('UPDATE enote_pages SET deleted_at = NOW() WHERE topic_id = 1');
            $this->fail('stamping every page again is what used to fail');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('unique_topic_order', $e->getMessage());
        }
        ENotePages::deleteTopics($this->db, [1]);

        $this->assertSame(0, $this->howMany('SELECT COUNT(*) FROM enote_pages WHERE topic_id = 1 AND deleted_at IS NULL'));
        $this->assertSame(1, $this->howMany("SELECT COUNT(*) FROM enote_pages WHERE deleted_at = '2026-12-01 10:00:00'"), 'earlier deletion times are kept');
        $this->assertSame(1, $this->howMany('SELECT COUNT(*) FROM enote_topics WHERE deleted_at IS NOT NULL'));
        $this->assertSame(1, $this->howMany('SELECT COUNT(*) FROM enote_pages WHERE topic_id = 2 AND deleted_at IS NULL'), 'other topics untouched');
    }

    public function testAPageDeletedThisVerySecondAndTwoPagesInOnePlace(): void
    {
        $this->db->exec('SET timestamp = 1798700000');
        $this->db->exec('INSERT INTO enote_pages (topic_id, order_number, deleted_at) VALUES (1, 1, NOW()), (1, 1, NULL), (1, 1, NULL), (2, 1, NULL)');
        ENotePages::deleteTopics($this->db, [1, 2, 2]);
        $this->assertSame(0, $this->howMany('SELECT COUNT(*) FROM enote_pages WHERE deleted_at IS NULL'));
        $this->assertSame(2, $this->howMany('SELECT COUNT(*) FROM enote_topics WHERE deleted_at IS NOT NULL'));
    }

    public function testNothingIsDeletedWhenThePagesFail(): void
    {
        $this->db->exec('INSERT INTO enote_pages (topic_id, order_number) VALUES (3, 1)');
        $this->db->exec("CREATE TRIGGER stop_it BEFORE UPDATE ON enote_pages FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'no'");
        try {
            ENotePages::deleteTopics($this->db, [3]);
            $this->fail('should have thrown');
        } catch (\PDOException $e) {
            $this->assertSame(0, $this->howMany('SELECT COUNT(*) FROM enote_topics WHERE deleted_at IS NOT NULL'));
        }
    }
}
