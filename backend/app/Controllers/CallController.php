<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\CallService;
use eSpace\App\Services\ChatService;
use eSpace\App\Support\CallRecording;
use eSpace\App\Support\CallRules;
use eSpace\Config\Config;

/**
 * Voice calls in Chats (see Services\CallService for the rules).
 * /api/chat/calls/... for the people calling, /api/admin/calls for the log
 * and the recordings.
 */
class CallController extends Controller
{
    private ?CallService $service = null;

    private function calls(): CallService
    {
        return $this->service ??= new CallService();
    }

    /**
     * The student, teacher, HOD or super admin asking; an HOD who also teaches is that teacher
     * (CallService::people). Null (with the answer
     * sent) for anyone else. The session is let go at once, as calls ask every second.
     *
     * @return array{id: int, role: string}|null
     */
    private function me(bool $change = true): ?array
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return null;
        }
        $role = (string) ($_SESSION['role'] ?? '');
        $teaches = $role === 'hod' && !empty($_SESSION['teacher_id']);
        $id = (int) ($teaches ? $_SESSION['teacher_id'] : ($_SESSION['user_id'] ?? 0));
        // an administrator signed in "as" someone must not speak as them
        $pretending = !empty($_SESSION['impersonator']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!$id || !in_array($role, ['teacher', 'student', 'hod', 'super_admin'], true) || $pretending) {
            if ($change) {
                $this->forbidden($pretending ? 'Calls are off while you are logged in as someone else.' : 'Calls are for students, teachers, HODs and the super admin.');
            } else {
                $this->success(['enabled' => false]);
            }
            return null;
        }
        return ['id' => $id, 'role' => $teaches ? 'teacher' : ($role === 'super_admin' ? ChatService::SUPER_ADMIN_ROLE : $role)];
    }

    private function device(): ?string
    {
        $d = $this->input('device') ?? $this->query('device');
        if (is_string($d) && preg_match('/^[a-f0-9]{32}$/', $d)) {
            return $d;
        }
        $this->validationError(['device' => 'Missing']);
        return null;
    }

    /** GET /chat/calls/state - whether calls are on, the ring key, and who is ringing now */
    public function state(): void
    {
        CallRecording::purge();
        if (!$me = $this->me(false)) {
            return;
        }
        $s = $this->calls()->settings();
        if (!$s['enabled']) {
            $this->success(['enabled' => false]);
            return;
        }
        $this->success([
            'enabled' => true,
            'ring_key' => $this->calls()->ringKey($me['id'], $me['role']),
            'incoming' => $this->calls()->incoming($me),
            'students_can_call' => $me['role'] === 'teacher' ? $this->calls()->studentsCanCall($me['id']) : null,
        ]);
    }

    /** PUT /chat/calls/preference { students_can_call } - a teacher's own switch */
    public function preference(): void
    {
        if (!$me = $this->me()) {
            return;
        }
        if ($me['role'] !== 'teacher' || !$this->calls()->settings()['enabled']) {
            $this->forbidden('Calls are not available.');
            return;
        }
        $on = filter_var($this->input('students_can_call'), FILTER_VALIDATE_BOOLEAN);
        $this->calls()->setStudentsCanCall($me['id'], $on);
        $this->success(['students_can_call' => $on]);
    }

    /** GET /chat/calls/options/{id} - the call button of one conversation */
    public function options($id): void
    {
        if ($me = $this->me(false)) {
            $this->success($this->calls()->options((int) $id, $me));
        }
    }

    /** POST /chat/calls { conversation_id, device } */
    public function start(): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $out = $this->calls()->start((int) $this->input('conversation_id'), $me, $device);
        if (isset($out['error'])) {
            $this->error($out['error'], 409);
            return;
        }
        $this->success($out + ['ice_servers' => $this->ice($me)]);
    }

    /** POST /chat/calls/{id}/answer { device } */
    public function answer($id): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $out = $this->calls()->answer((int) $id, $me, $device);
        if (isset($out['error'])) {
            $this->error($out['error'], 409);
            return;
        }
        $this->success($out + ['ice_servers' => $this->ice($me)]);
    }

    /** POST /chat/calls/{id}/signal { device, kind, payload } */
    public function signal($id): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $kind = $this->input('kind');
        $payload = $this->input('payload');
        if (!is_string($kind) || !is_string($payload) || !CallRules::validSignal($kind, $payload)) {
            $this->validationError(['payload' => 'Not a voice call message']);
            return;
        }
        if (!$this->calls()->signal((int) $id, $me, $device, $kind, $payload)) {
            $this->error('This call has ended.', 409);
            return;
        }
        $this->success([]);
    }

    /** GET /chat/calls/{id}?device=&after= */
    public function poll($id): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $out = $this->calls()->poll((int) $id, $me, $device, (int) $this->query('after', 0));
        $out ? $this->success($out) : $this->notFound('Call not found');
    }

    /** POST /chat/calls/{id}/end { device, failed? } */
    public function end($id): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $call = $this->calls()->end((int) $id, $me, $device, filter_var($this->input('failed', false), FILTER_VALIDATE_BOOLEAN));
        $call ? $this->success(['call' => $call]) : $this->notFound('Call not found');
    }

    /** POST /chat/calls/{id}/recording?device=&part=&type=webm|mp4 - the sound itself is the body */
    public function record($id): void
    {
        if (!($me = $this->me()) || !($device = $this->device())) {
            return;
        }
        $type = (string) $this->query('type');
        $part = filter_var($this->query('part'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (!in_array($type, ['webm', 'mp4'], true) || $part === false) {
            $this->validationError(['part' => 'Not a recording']);
            return;
        }
        $sound = (string) file_get_contents('php://input', false, null, 0, CallRecording::MAX_PART + 1);
        $problem = $this->calls()->record((int) $id, $me, $device, $part, $type, $sound);
        $problem === null ? $this->success([]) : $this->error($problem, 409);
    }

    /** GET /admin/calls/{id}/recording - administrators only; each time is noted */
    public function listen($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if (!$this->hasAnyRole(['admin', 'super_admin'])) {
            $this->forbidden();
            return;
        }
        $found = $this->calls()->listen((int) $id, (int) $_SESSION['user_id'], (string) $_SESSION['role']);
        if (!$found) {
            $this->notFound('There is no recording of this call. Recordings are deleted after ' . CallRecording::DAYS . ' days.');
            return;
        }
        header('Content-Type: audio/' . $found['type']);
        header('Content-Length: ' . strlen($found['sound']));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $found['sound'];
        exit;
    }

    /** DELETE /admin/calls/{id}/recording - the super admin only */
    public function deleteRecording($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if (!$this->hasAnyRole(['super_admin'])) {
            $this->forbidden('Only the super admin can delete a recording');
            return;
        }
        $done = $this->calls()->deleteRecording((int) $id, (int) $_SESSION['user_id']);
        match ($done) {
            true => $this->success([], 'Recording deleted'),
            false => $this->error('The recording could not be deleted. Please try again.', 500),
            null => $this->notFound('There is no recording of this call any more.'),
        };
    }

    /** POST /chat/calls/request { conversation_id } - a student asks to be called */
    public function request(): void
    {
        if (!$me = $this->me()) {
            return;
        }
        $problem = $this->calls()->request((int) $this->input('conversation_id'), $me);
        $problem === null ? $this->success([], 'Call request sent') : $this->error($problem, 409);
    }

    /** GET /admin/calls?from=&to=&search=&page=&format=csv */
    public function log(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if (!$this->hasAnyRole(['admin', 'super_admin'])) {
            $this->forbidden();
            return;
        }
        $day = function (mixed $v, string $else): string {
            return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : $else;
        };
        $now = new \DateTime('now', new \DateTimeZone(CallRules::TIME_ZONE));
        $to = $day($this->query('to'), $now->format('Y-m-d'));
        $from = $day($this->query('from'), (clone $now)->modify('-29 days')->format('Y-m-d'));
        $search = mb_substr(trim((string) $this->query('search', '')), 0, 80);
        $csv = $this->query('format') === 'csv';
        $page = max(1, (int) $this->query('page', 1));
        $out = $this->calls()->log($from, $to, $search, $csv ? 5000 : 50, $csv ? 0 : ($page - 1) * 50);
        if ($csv) {
            $this->downloadCsv(
                "voice-calls-{$from}-to-{$to}.csv",
                ['Date and time' => 'started', 'Called by' => 'caller', 'Caller is a' => 'caller_role', 'Called' => 'callee', 'Called is a' => 'callee_role',
                    'Class' => 'class_name', 'Result' => 'result', 'Seconds' => 'seconds'],
                array_map(fn ($c) => $c + ['result' => $c['outcome'] ?? $c['status']], $out['calls'])
            );
            return;
        }
        $this->success($out + ['from' => $from, 'to' => $to, 'page' => $page, 'pages' => (int) max(1, ceil($out['total'] / 50))]);
    }

    private function ice(array $me): array
    {
        return CallRules::iceServers(
            (string) Config::get('STUN_URLS', ''), (string) Config::get('TURN_URLS', ''), trim((string) Config::get('TURN_SECRET', '')),
            substr($this->calls()->ringKey($me['id'], $me['role']), 0, 12), time()
        );
    }
}
