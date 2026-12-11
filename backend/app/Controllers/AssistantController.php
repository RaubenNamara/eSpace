<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\GeminiAssistantService;
use eSpace\App\Services\KnowledgeBase;

/**
 * The Tusome Assistant: anyone signed in chats with it about using Tusome, and it answers from the
 * knowledge base (assistant_knowledge - the user manual, see KnowledgeBase) like a person at the
 * help desk would.
 *
 * Each message: the manual entries for the asker's role that best match it are found here, and
 * only those go to the AI (GeminiAssistantService) with the last few messages of the chat. With no
 * AI key, in the demo, past the day's limit or if the AI fails, it answers with the best entry as
 * written - so the assistant always answers. Every message is kept (assistant_questions), which
 * shows what people ask and what the manual is missing.
 *
 * GET  /assistant       - suggested questions, answers left today
 * POST /assistant/ask   - {question, history?: [{q, a}]}
 */
class AssistantController extends Controller
{
    private const DAILY_AI = 40;
    private const ENTRIES = 6;

    private const ROLE_LABEL = [
        'student' => 'a student (learner)',
        'teacher' => 'a teacher',
        'hod' => 'a head of department (who also teaches)',
        'admin' => 'a school administrator',
        'super_admin' => 'the school super admin',
    ];
    private const SUGGESTIONS = [
        'student' => ['How do I hand in my work?', 'Where are my marks?', 'How do I download my summaries?', 'I forgot my password'],
        'teacher' => ['How do I set an assessment?', 'How do I mark handed-in work?', 'How do I arrange my eNotes?', 'How do I message a whole class?'],
        'hod' => ['How do I check if teachers have marked?', 'How do I message all my teachers?', 'How do I print the term report?', 'How do I switch to teacher view?'],
        'admin' => ['How do I add a student?', 'How do I reset a password?', 'How do I release report cards?', 'Where are login help messages?'],
    ];

    private const GREETING = '/^(hi+|hey+|hello+|hallo|good\s+(morning|afternoon|evening|day)|morning|evening|oli\s+otya|agandi|gyebale(\s+ko)?|wasuze\s+otya|how\s+are\s+you|yo)\b[\s\p{P}\p{L}]{0,25}$/iu';
    private const THANKS = '/^(thanks?|thank\s+you|thanx|thx|webale(\s+nyo)?|ok(ay)?\s+thanks?|great|cool|nice|ok(ay)?|alright|noted)\b[\s\p{P}\p{L}]{0,20}$/iu';

    private function db(): \PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function ensureLog(): void
    {
        $this->db()->exec(
            "CREATE TABLE IF NOT EXISTS assistant_questions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                role VARCHAR(20) NOT NULL,
                question VARCHAR(300) NOT NULL,
                answer TEXT NULL,
                found TINYINT(1) NOT NULL DEFAULT 0,
                used_ai TINYINT(1) NOT NULL DEFAULT 0,
                entries VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_assistant_q_user (user_id, role, created_at),
                KEY idx_assistant_q_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /** [user id, role] of the person asking, or null */
    private function asker(): ?array
    {
        if (!$this->isAuthenticated()) {
            return null;
        }
        $role = (string) $this->getCurrentUserRole();
        return isset(KnowledgeBase::AUDIENCES[$role]) ? [(int) $_SESSION['user_id'], $role] : null;
    }

    private function firstName(int $uid, string $role): string
    {
        $table = ['student' => 'students', 'teacher' => 'teachers', 'hod' => 'hods'][$role] ?? 'users';
        $col = $table === 'users' ? 'username' : "COALESCE(NULLIF(first_name, ''), username)";
        try {
            $stmt = $this->db()->prepare("SELECT {$col} FROM {$table} WHERE id = ?");
            $stmt->execute([$uid]);
            $name = (string) $stmt->fetchColumn();
        } catch (\PDOException $e) {
            return '';
        }
        $name = strtolower((string) preg_split('/[\s@._]+/', trim($name))[0]);
        return $name === '' || preg_match('/\d/', $name) ? '' : ucfirst(mb_substr($name, 0, 30));
    }

    private function usedToday(int $uid, string $role): int
    {
        $stmt = $this->db()->prepare("SELECT COUNT(*) FROM assistant_questions WHERE user_id = ? AND role = ? AND used_ai = 1 AND created_at >= CURDATE()");
        $stmt->execute([$uid, $role]);
        return (int) $stmt->fetchColumn();
    }

    private function aiAvailable(): bool
    {
        return empty($_SESSION['demo']) && (new GeminiAssistantService())->isConfigured();
    }

    private function knowledge(): KnowledgeBase
    {
        $kb = new KnowledgeBase($this->db());
        try {
            $kb->sync();
        } catch (\Throwable $e) {
            error_log('Tusome Assistant: manual sync failed - ' . $e->getMessage());
        }
        return $kb;
    }

    public function index(): void
    {
        $who = $this->asker();
        if (!$who) {
            $this->forbidden();
            return;
        }
        [$uid, $role] = $who;
        $this->ensureLog();
        $this->knowledge();
        $ai = $this->aiAvailable();
        $this->success([
            'name' => $this->firstName($uid, $role),
            'ai' => $ai,
            'left' => $ai ? max(0, self::DAILY_AI - $this->usedToday($uid, $role)) : 0,
            'suggestions' => self::SUGGESTIONS[$role === 'super_admin' ? 'admin' : $role],
        ]);
    }

    public function ask(): void
    {
        $who = $this->asker();
        if (!$who) {
            $this->forbidden();
            return;
        }
        [$uid, $role] = $who;
        $question = trim(preg_replace('/\s+/u', ' ', (string) $this->input('question', '')) ?? '');
        if (mb_strlen($question) < 2) {
            $this->validationError(['question' => 'Type a message first.']);
            return;
        }
        $question = mb_substr($question, 0, 300);
        $history = [];
        foreach (array_slice((array) $this->input('history', []), -4) as $h) {
            if (is_array($h) && is_string($h['q'] ?? null) && is_string($h['a'] ?? null)) {
                $history[] = ['q' => mb_substr(trim($h['q']), 0, 300), 'a' => mb_substr(trim($h['a']), 0, 1200)];
            }
        }

        $this->ensureLog();
        $kb = $this->knowledge();
        $name = $this->firstName($uid, $role);
        // a follow-up ("and on a phone?") is searched together with the message before it
        $found = $kb->search($role, $question, self::ENTRIES);
        if (!$found && $history) {
            $found = $kb->search($role, end($history)['q'] . ' ' . $question, self::ENTRIES);
        }

        $answer = null;
        $ok = false;
        $usedAi = false;
        $used = [];
        $ai = $this->aiAvailable();
        $left = $ai ? max(0, self::DAILY_AI - $this->usedToday($uid, $role)) : 0;

        if ($ai && $left > 0) {
            $numbered = [];
            foreach ($found as $i => $e) {
                $numbered[$i + 1] = ['title' => $e['title'], 'answer' => $e['answer']];
            }
            try {
                $res = (new GeminiAssistantService())->answer($question, $numbered, self::ROLE_LABEL[$role], $name, $history);
                $answer = $res['answer'];
                $ok = $res['found'];
                $usedAi = true;
                $left--;
                foreach ($res['sources'] as $n) {
                    $used[] = $found[$n - 1]['slug'];
                }
            } catch (\Throwable $e) {
                error_log('Tusome Assistant: ' . $e->getMessage());
            }
        }

        // no AI answer: greet, thank, or give the best entry as written
        if (!$usedAi) {
            $hi = $name !== '' ? " {$name}" : '';
            if (preg_match(self::GREETING, $question)) {
                $answer = "Hello{$hi}! I'm the Tusome Assistant. What would you like help with in Tusome today?";
                $ok = true;
            } elseif (preg_match(self::THANKS, $question)) {
                $answer = "You're welcome{$hi}! Anything else you'd like help with?";
                $ok = true;
            } elseif ($found) {
                $best = $found[0];
                $answer = "Here's how - **{$best['title']}**\n\n" . $best['answer'];
                $ok = true;
                $used[] = $best['slug'];
            } else {
                $answer = "Sorry{$hi}, I'm not sure about that one. Could you ask it another way? If it's about your account or something I can't answer, the super admin can help - use the round message button at the bottom left.";
            }
        }

        try {
            $this->db()->prepare(
                "INSERT INTO assistant_questions (user_id, role, question, answer, found, used_ai, entries) VALUES (?, ?, ?, ?, ?, ?, ?)"
            )->execute([$uid, $role, $question, $answer, $ok ? 1 : 0, $usedAi ? 1 : 0, mb_substr(implode(',', $used), 0, 255)]);
        } catch (\PDOException $e) {
            error_log('Tusome Assistant log: ' . $e->getMessage());
        }

        $this->success(['answer' => $answer, 'found' => $ok, 'left' => $left]);
    }
}
