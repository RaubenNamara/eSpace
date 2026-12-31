<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Support\ParentContact;

/**
 * Parents' contacts from the school's Excel list. plan() decides what each row would do and says
 * what is wrong with it - nothing is saved; apply() saves a plan. Learners are matched by their
 * admission number only: a name is never enough to send a child's results to somebody.
 */
final class ParentImport
{
    public const MAX_ROWS = 6000;

    /**
     * @param array $rows     the sheet: row, admission_number, student_name?, guardian_name?, relationship?, phone?, email?
     * @param array $students admission number (upper case, no spaces) => [id, name, class_label]
     * @param array $links    student id => its parent_links rows
     * @return array each row with status: new | update | same | error, and a note
     */
    public static function plan(array $rows, array $students, array $links): array
    {
        $out = [];
        $planned = []; // student id => rows already planned from this same sheet
        foreach ($rows as $i => $r) {
            $r = is_array($r) ? $r : [];
            $text = fn (string $k, int $max) => mb_substr(trim(strip_tags(is_scalar($r[$k] ?? null) ? (string) $r[$k] : '')), 0, $max);
            $res = [
                'row' => (int) ($r['row'] ?? $i + 2),
                'admission_number' => $text('admission_number', 40),
                'student_id' => null,
                'student_name' => $text('student_name', 120),
                'class_label' => null,
                'guardian_name' => $text('guardian_name', 120),
                'relationship' => $text('relationship', 40),
                'phone' => null,
                'email' => null,
                'link_id' => null,
                'status' => 'error',
                'note' => '',
            ];
            $rawPhone = $text('phone', 80);
            $rawEmail = $text('email', 150);
            $number = ParentContact::whatsapp($rawPhone);
            $res['phone'] = $number ? '+' . $number : null;
            $res['email'] = filter_var($rawEmail, FILTER_VALIDATE_EMAIL) ? strtolower($rawEmail) : null;

            $student = $students[self::key($res['admission_number'])] ?? null;
            if ($res['admission_number'] === '') {
                $res['note'] = 'No admission number';
            } elseif (!$student) {
                $res['note'] = 'No learner has this admission number';
            } elseif ($res['student_name'] !== '' && !self::sameChild($res['student_name'], $student['name'])) {
                $res['note'] = "This number belongs to {$student['name']}, but the list says {$res['student_name']}";
            } elseif ($res['phone'] === null && $res['email'] === null) {
                $res['note'] = $rawPhone === '' && $rawEmail === '' ? 'No phone number or email' : 'The phone number or email is not right: ' . trim("$rawPhone $rawEmail");
            } else {
                $sid = (int) $student['id'];
                $res['student_id'] = $sid;
                $res['student_name'] = $student['name'];
                $res['class_label'] = $student['class_label'];
                if (self::find($planned[$sid] ?? [], $res)) {
                    $res['note'] = 'This parent is already higher up in the list';
                } else {
                    self::decide($res, $links[$sid] ?? []);
                    if ($res['status'] !== 'error') {
                        $planned[$sid][] = ['guardian_name' => $res['guardian_name'], 'guardian_phone' => $res['phone'], 'guardian_email' => $res['email']];
                        if ($rawPhone !== '' && $res['phone'] === null) {
                            $res['note'] = "The phone number is not right and is left out: {$rawPhone}";
                        } elseif ($rawEmail !== '' && $res['email'] === null) {
                            $res['note'] = "The email is not right and is left out: {$rawEmail}";
                        }
                    }
                }
            }
            $out[] = $res;
        }
        return $out;
    }

    private static function decide(array &$res, array $links): void
    {
        $active = array_values(array_filter($links, fn ($l) => empty($l['revoked_at'])));
        $match = self::find($active, $res);
        if ($match) {
            $res['link_id'] = (int) $match['id'];
            // blanks in the list never wipe what is already there
            $changed = ($res['phone'] !== null && $res['phone'] !== '+' . ParentContact::whatsapp($match['guardian_phone']))
                || ($res['email'] !== null && $res['email'] !== strtolower((string) $match['guardian_email']))
                || ($res['guardian_name'] !== '' && $res['guardian_name'] !== $match['guardian_name'])
                || ($res['relationship'] !== '' && $res['relationship'] !== (string) $match['relationship']);
            $res['status'] = $changed ? 'update' : 'same';
            return;
        }
        // Somebody turned this parent off on purpose: a new list must not quietly bring them back
        $off = array_filter($links, fn ($l) => !empty($l['revoked_at']));
        if (self::find($off, ['guardian_name' => ''] + $res)) {
            $res['note'] = 'This parent\'s link was turned off. Add them by hand if they should have one again';
            return;
        }
        $res['status'] = 'new';
    }

    /** The parent in $links with the same number, the same email, or the same name */
    private static function find(array $links, array $res): ?array
    {
        foreach ($links as $l) {
            $phone = ParentContact::whatsapp($l['guardian_phone'] ?? null);
            if (($res['phone'] !== null && $phone !== null && '+' . $phone === $res['phone'])
                || ($res['email'] !== null && strtolower((string) ($l['guardian_email'] ?? '')) === $res['email'])) {
                return $l;
            }
        }
        $name = mb_strtolower($res['guardian_name']);
        foreach ($links as $l) {
            if ($name !== '' && $name !== 'parent' && mb_strtolower((string) $l['guardian_name']) === $name) {
                return $l;
            }
        }
        return null;
    }

    public static function key(string $admission): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $admission));
    }

    /** At least one name in common, in any order */
    private static function sameChild(string $a, string $b): bool
    {
        $words = fn (string $s) => array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($s)) ?: [], fn ($w) => mb_strlen($w) > 1);
        return (bool) array_intersect($words($a), $words($b));
    }

    /** The learners and links a sheet needs, then its plan */
    public static function planFor($db, array $rows): array
    {
        $keys = [];
        foreach ($rows as $r) {
            $k = self::key(is_array($r) && is_scalar($r['admission_number'] ?? null) ? (string) $r['admission_number'] : '');
            if ($k !== '') {
                $keys[$k] = true;
            }
        }
        $students = [];
        $links = [];
        foreach (array_chunk(array_map('strval', array_keys($keys)), 500) as $part) {
            $in = implode(',', array_fill(0, count($part), '?'));
            $stmt = $db->prepare(
                "SELECT st.id, st.first_name, st.last_name, st.admission_number, c.name AS class_name, c.stream_name
                 FROM students st LEFT JOIN classes c ON c.id = st.class_id
                 WHERE st.deleted_at IS NULL AND st.admission_number IN ($in)"
            );
            $stmt->execute($part);
            $ids = [];
            foreach ($stmt->fetchAll() as $s) {
                $ids[] = (int) $s['id'];
                $students[self::key((string) $s['admission_number'])] = [
                    'id' => (int) $s['id'],
                    'name' => trim($s['first_name'] . ' ' . $s['last_name']),
                    'class_label' => $s['class_name'] ? $s['class_name'] . ($s['stream_name'] ? '-' . $s['stream_name'] : '') : null,
                ];
            }
            if ($ids) {
                $stmt = $db->prepare('SELECT * FROM parent_links WHERE student_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
                $stmt->execute($ids);
                foreach ($stmt->fetchAll() as $l) {
                    $links[(int) $l['student_id']][] = $l;
                }
            }
        }
        return self::plan($rows, $students, $links);
    }

    /** @return array{new: int, update: int} */
    public static function apply($db, array $plan, ?int $by): array
    {
        $add = $db->prepare(
            "INSERT INTO parent_links (student_id, token, guardian_name, relationship, guardian_email, guardian_phone, send_digest, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)"
        );
        // a new number deserves a new try on WhatsApp (not_on_whatsapp is set before the number changes)
        $edit = $db->prepare(
            "UPDATE parent_links SET
                not_on_whatsapp = IF(? IS NOT NULL AND ? <> COALESCE(guardian_phone, ''), 0, not_on_whatsapp),
                guardian_name = COALESCE(?, guardian_name), relationship = COALESCE(?, relationship),
                guardian_email = COALESCE(?, guardian_email), guardian_phone = COALESCE(?, guardian_phone)
             WHERE id = ? AND revoked_at IS NULL"
        );
        $done = ['new' => 0, 'update' => 0];
        $db->beginTransaction();
        try {
            foreach ($plan as $p) {
                if ($p['status'] === 'new') {
                    $add->execute([$p['student_id'], ParentDigestService::newToken(), $p['guardian_name'] ?: 'Parent', $p['relationship'] ?: null, $p['email'], $p['phone'], $by]);
                    $done['new']++;
                } elseif ($p['status'] === 'update') {
                    $edit->execute([$p['phone'], $p['phone'], $p['guardian_name'] ?: null, $p['relationship'] ?: null, $p['email'], $p['phone'], $p['link_id']]);
                    $done['update']++;
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $done;
    }
}
