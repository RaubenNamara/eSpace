<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

/**
 * A learner's class and stream as their work is marked: their class in the department the
 * assessment's subject belongs to (an active enrolment first, then the latest), else the class on
 * their own record. Gives class_name ("S.3") and stream_name ("A") to show beside their name.
 */
final class LearnerClass
{
    /**
     * A LEFT JOIN of classes as $c for student alias $s on assessment alias $a (both trusted SQL
     * aliases written in the code, never input).
     */
    public static function joinSql(string $s = 's', string $a = 'a', string $c = 'lc'): string
    {
        return " LEFT JOIN classes {$c} ON {$c}.id = COALESCE(
                (SELECT lc_e.class_id FROM student_department_enrollments lc_e
                   JOIN subjects lc_s ON lc_s.department_id = lc_e.department_id AND lc_s.id = {$a}.subject_id
                  WHERE lc_e.student_id = {$s}.id AND lc_e.deleted_at IS NULL AND lc_e.class_id IS NOT NULL
                  ORDER BY (lc_e.status = 'active') DESC, lc_e.start_date DESC, lc_e.id DESC LIMIT 1),
                {$s}.class_id) ";
    }

    /** The columns to select with joinSql() */
    public static function columns(string $c = 'lc'): string
    {
        return " {$c}.name AS class_name, {$c}.stream_name AS stream_name ";
    }
}
