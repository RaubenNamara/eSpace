<?php

declare(strict_types=1);

namespace eSpace\App\Support;

final class IndependentStudentAccess
{
    public static function supportsAllClassesAccess(\PDO $db): bool
    {
        return (bool) $db->query("SHOW COLUMNS FROM students LIKE 'all_classes_access'")->fetch();
    }

    public static function classAccessOverrideSql(\PDO $db, string $studentIdSql = 'sde.student_id'): string
    {
        if (!self::supportsAllClassesAccess($db)) {
            return '';
        }

        return " OR EXISTS (
            SELECT 1 FROM students all_classes_student
            WHERE all_classes_student.id = {$studentIdSql}
              AND all_classes_student.deleted_at IS NULL
              AND all_classes_student.is_active = 1
              AND all_classes_student.all_classes_access = 1
        )";
    }
}
