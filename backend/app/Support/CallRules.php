<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/** The parts of voice calls that need no database (see Services\CallService) */
final class CallRules
{
    public const TIME_ZONE = 'Africa/Kampala';

    /** "7:00", "07:00", "07:00:00" -> "07:00"; null when it isn't a time */
    public static function hour(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($value), $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }
        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    /** Whether calls are allowed at $now ("H:i", Kampala): from $from up to, not including, $to */
    public static function withinHours(string $from, string $to, ?string $now = null): bool
    {
        $now ??= (new \DateTime('now', new \DateTimeZone(self::TIME_ZONE)))->format('H:i');
        return $now >= $from && $now < $to;
    }

    /** "07:00" -> "7:00 am" */
    public static function spoken(string $hour): string
    {
        return (new \DateTime('2000-01-01 ' . $hour, new \DateTimeZone('UTC')))->format('g:i a');
    }

    /** The line a finished call leaves in the chat */
    public static function summary(string $outcome, int $seconds): string
    {
        if ($outcome === 'answered') {
            return 'Voice call, ' . ($seconds < 60 ? max(1, $seconds) . ' sec' : (int) round($seconds / 60) . ' min');
        }
        return match ($outcome) {
            'declined' => 'Voice call declined',
            'failed' => 'Voice call could not connect',
            default => 'Missed voice call',
        };
    }

    /** Whether this is something one browser may hand the other: small, of a known kind, and voice only */
    public static function validSignal(string $kind, string $payload): bool
    {
        if (!in_array($kind, ['offer', 'answer', 'ice'], true) || $payload === '' || strlen($payload) > ($kind === 'ice' ? 2000 : 30000)) {
            return false;
        }
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            return false;
        }
        if ($kind === 'ice') {
            return is_string($data['candidate'] ?? null);
        }
        $sdp = $data['sdp'] ?? null;
        return ($data['type'] ?? null) === $kind && is_string($sdp)
            && preg_match('/^m=audio /m', $sdp) === 1 && preg_match('/^m=(?!audio )/m', $sdp) !== 1;
    }

    /**
     * How the two browsers find each other: STUN tells a phone its own address, and TURN relays the
     * sound when the networks allow no direct way (docs/voice-calls.md). TURN sign-ins are made here
     * for each call and stop working by themselves (coturn's "use-auth-secret").
     *
     * @return list<array<string, mixed>>
     */
    public static function iceServers(string $stun, string $turn, string $secret, string $who, int $now): array
    {
        $urls = fn (string $list): array => array_values(array_filter(array_map('trim', explode(',', $list))));
        $out = [];
        if ($urls($stun)) {
            $out[] = ['urls' => $urls($stun)];
        }
        if ($urls($turn) && $secret !== '') {
            $user = ($now + 4 * 3600) . ':' . $who;
            $out[] = ['urls' => $urls($turn), 'username' => $user, 'credential' => base64_encode(hash_hmac('sha1', $user, $secret, true))];
        }
        return $out;
    }
}
