<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use PDO;

/**
 * The Tusome Assistant's knowledge base: the user manual, one row per task, in assistant_knowledge.
 *
 * The manual is written in backend/resources/manual/*.md (everyone, student, teacher, hod, admin -
 * format described at the top of everyone.md) and loaded into the table by sync(), which runs by
 * itself when the files change - so editing the manual and deploying is enough.
 *
 * Every row says who it is for (audience). A question only ever searches the rows for the asker's
 * role: a learner gets everyone + student, a teacher everyone + teacher, an HOD everyone + teacher +
 * hod, an admin everyone + admin. So the assistant can't describe pages a person can't open.
 */
class KnowledgeBase
{
    public const AUDIENCES = [
        'student' => ['everyone', 'student'],
        'teacher' => ['everyone', 'teacher'],
        'hod' => ['everyone', 'teacher', 'hod'],
        'admin' => ['everyone', 'admin'],
        'super_admin' => ['everyone', 'admin'],
    ];
    private const FILES = ['everyone', 'student', 'teacher', 'hod', 'admin'];

    private const STOP = ['what', 'which', 'when', 'where', 'who', 'why', 'how', 'the', 'and', 'for', 'are', 'was', 'were', 'is',
        'am', 'be', 'does', 'did', 'do', 'has', 'have', 'had', 'with', 'from', 'that', 'this', 'into', 'about', 'can', 'could',
        'would', 'should', 'will', 'may', 'its', 'it', 'they', 'them', 'their', 'there', 'then', 'you', 'your', 'our', 'not',
        'any', 'all', 'some', 'please', 'get', 'see', 'use', 'tusome', 'want', 'need', 'way', 'one', 'my', 'me', 'i', 'a', 'an',
        'to', 'of', 'in', 'on', 'at', 'it', 'or', 'if', 'so', 'just', 'like', 'also', 'still', 'now', 'here', 'hello', 'hi', 'sir', 'madam'];

    public function __construct(private PDO $db)
    {
    }

    public function ensureTables(): void
    {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS assistant_knowledge (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(160) NOT NULL,
                audience VARCHAR(20) NOT NULL,
                title VARCHAR(200) NOT NULL,
                questions TEXT NULL,
                keywords VARCHAR(500) NULL,
                answer TEXT NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                source VARCHAR(20) NOT NULL DEFAULT 'manual',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_assistant_slug (slug),
                KEY idx_assistant_audience (audience, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS assistant_meta (
                k VARCHAR(50) PRIMARY KEY,
                v VARCHAR(255) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    private static function manualDir(): string
    {
        return __DIR__ . '/../../resources/manual';
    }

    /** Loads the manual into the table when the files have changed since the last load. Returns how many entries were loaded, or null when nothing changed. */
    public function sync(bool $force = false): ?int
    {
        $this->ensureTables();
        $texts = [];
        foreach (self::FILES as $f) {
            $path = self::manualDir() . "/{$f}.md";
            $texts[$f] = is_file($path) ? (string) file_get_contents($path) : '';
        }
        $hash = sha1(implode("\0", $texts));
        $stored = $this->db->query("SELECT v FROM assistant_meta WHERE k = 'manual_hash'")->fetchColumn();
        if (!$force && $stored === $hash) {
            return null;
        }

        $entries = [];
        foreach ($texts as $text) {
            foreach (self::parse($text) as $e) {
                $entries[$e['slug']] = $e;
            }
        }
        if (!$entries) {
            return 0; // never empty the table because a file went missing
        }

        $this->db->beginTransaction();
        try {
            $up = $this->db->prepare(
                "INSERT INTO assistant_knowledge (slug, audience, title, questions, keywords, answer, sort_order, is_active, source)
                 VALUES (:slug, :audience, :title, :questions, :keywords, :answer, :sort, 1, 'manual')
                 ON DUPLICATE KEY UPDATE audience = VALUES(audience), title = VALUES(title), questions = VALUES(questions),
                    keywords = VALUES(keywords), answer = VALUES(answer), sort_order = VALUES(sort_order), is_active = 1"
            );
            foreach ($entries as $e) {
                $up->execute(['slug' => $e['slug'], 'audience' => $e['audience'], 'title' => $e['title'], 'questions' => $e['questions'],
                    'keywords' => $e['keywords'], 'answer' => $e['answer'], 'sort' => $e['sort']]);
            }
            // entries taken out of the manual stop being used (kept, in case they come back)
            $in = implode(',', array_fill(0, count($entries), '?'));
            $this->db->prepare("UPDATE assistant_knowledge SET is_active = 0 WHERE source = 'manual' AND slug NOT IN ({$in})")
                ->execute(array_keys($entries));
            $this->db->prepare("REPLACE INTO assistant_meta (k, v) VALUES ('manual_hash', ?)")->execute([$hash]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return count($entries);
    }

    /** @return array<int, array{slug: string, audience: string, title: string, questions: string, keywords: string, answer: string, sort: int}> */
    public static function parse(string $text): array
    {
        $text = (string) preg_replace('/<!--.*?-->/s', '', str_replace("\r\n", "\n", $text));
        if (!preg_match('/^#\s*Audience:\s*(everyone|student|teacher|hod|admin)\s*$/mi', $text, $m)) {
            return [];
        }
        $audience = strtolower($m[1]);
        $out = [];
        foreach (preg_split('/^##\s+/m', $text) as $i => $block) {
            if ($i === 0) {
                continue; // the "# Audience" line
            }
            $lines = explode("\n", trim($block));
            $title = trim((string) array_shift($lines));
            $questions = [];
            $keywords = '';
            $body = [];
            foreach ($lines as $line) {
                if (preg_match('/^Q:\s*(.+)$/', trim($line), $q)) {
                    $questions[] = trim($q[1]);
                } elseif (preg_match('/^Keywords:\s*(.+)$/i', trim($line), $k)) {
                    $keywords = trim($k[1]);
                } else {
                    $body[] = rtrim($line);
                }
            }
            $answer = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $body)) ?? '');
            if ($title === '' || $answer === '') {
                continue;
            }
            $slug = $audience . '-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
            $out[] = ['slug' => mb_substr($slug, 0, 160), 'audience' => $audience, 'title' => mb_substr($title, 0, 200),
                'questions' => implode("\n", $questions), 'keywords' => mb_substr($keywords, 0, 500), 'answer' => $answer, 'sort' => $i];
        }
        return $out;
    }

    /**
     * The entries for this role that best match the question, best first.
     * Scored in PHP over the role's rows (a few hundred at most): each word counts by how rare it
     * is across the entries, more in the title and the example questions than in the answer.
     *
     * @return array<int, array{id: int, slug: string, audience: string, title: string, answer: string, score: float}>
     */
    public function search(string $role, string $question, int $limit = 6): array
    {
        $audiences = self::AUDIENCES[$role] ?? ['everyone'];
        $in = implode(',', array_fill(0, count($audiences), '?'));
        $stmt = $this->db->prepare("SELECT id, slug, audience, title, questions, keywords, answer FROM assistant_knowledge WHERE is_active = 1 AND audience IN ({$in})");
        $stmt->execute($audiences);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            return [];
        }

        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [], 'strlen'));
        $terms = array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) > 2 && !in_array($w, self::STOP, true))));
        if (!$terms) {
            return [];
        }
        // "marks" finds "mark", "marking": compare on the first letters of longer words
        $stems = array_map(fn ($w) => mb_strlen($w) > 5 ? mb_substr($w, 0, mb_strlen($w) - 2) : $w, $terms);
        $pairs = [];
        for ($i = 0; $i + 1 < count($words); $i++) {
            if (in_array($words[$i], $terms, true) && in_array($words[$i + 1], $terms, true)) {
                $pairs[] = $words[$i] . ' ' . $words[$i + 1];
            }
        }

        $docs = [];
        foreach ($rows as $r) {
            $docs[] = [
                'title' => mb_strtolower($r['title']),
                'ask' => mb_strtolower($r['questions'] . "\n" . $r['keywords']),
                'body' => mb_strtolower($r['answer']),
            ];
        }
        $n = count($docs);
        $weight = [];
        foreach (array_merge($stems, $pairs) as $s) {
            $df = 0;
            foreach ($docs as $d) {
                if (str_contains($d['title'], $s) || str_contains($d['ask'], $s) || str_contains($d['body'], $s)) $df++;
            }
            $weight[$s] = $df ? log(($n + 1) / $df) : 0.0;
        }

        $scored = [];
        foreach ($rows as $i => $r) {
            $d = $docs[$i];
            $score = 0.0;
            $hits = 0;
            foreach ($stems as $s) {
                $f = (str_contains($d['title'], $s) ? 3 : 0) + min(mb_substr_count($d['ask'], $s), 3) * 1.5 + min(mb_substr_count($d['body'], $s), 3) * 0.5;
                if ($f > 0) $hits++;
                $score += $weight[$s] * $f;
            }
            foreach ($pairs as $p) {
                $score += 2 * $weight[$p] * ((str_contains($d['title'], $p) ? 3 : 0) + min(mb_substr_count($d['ask'], $p), 2) * 1.5 + min(mb_substr_count($d['body'], $p), 2) * 0.5);
            }
            // an entry matching more of the question's words is a better fit
            $score *= 1 + 0.25 * $hits;
            if ($score > 0) {
                $scored[] = ['id' => (int) $r['id'], 'slug' => $r['slug'], 'audience' => $r['audience'], 'title' => $r['title'], 'answer' => $r['answer'], 'score' => round($score, 2)];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $limit);
    }
}
