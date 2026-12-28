<?php

declare(strict_types=1);

namespace eSpace\App\Support;

final class StudentAccess
{
    private const ACCESS_COLUMNS = [
        'is_content_only',
        'all_classes_access',
        'can_use_chat',
        'can_view_classmates',
        'standing',
    ];

    public static function hasColumn(\PDO $db, string $column): bool
    {
        if (!in_array($column, self::ACCESS_COLUMNS, true)) {
            throw new \InvalidArgumentException('Unsupported student access column');
        }

        // Schema keeps the answer (for the request, and between requests where it can)
        return Schema::hasColumn($db, 'students', $column);
    }

    public static function authSelectFields(\PDO $db): string
    {
        $defaults = [
            'is_content_only' => 0,
            'all_classes_access' => 0,
            'can_use_chat' => 1,
            'can_view_classmates' => 1,
            // finished S.4/S.6 or left: read-only (Middleware\StandingGuard)
            'standing' => "'active'",
        ];

        $fields = [];
        foreach ($defaults as $column => $default) {
            $fields[] = self::hasColumn($db, $column) ? $column : "{$default} AS {$column}";
        }

        return implode(', ', $fields);
    }

    public static function allows(\PDO $db, int $studentId, string $column, bool $default): bool
    {
        if (!in_array($column, self::ACCESS_COLUMNS, true)) {
            throw new \InvalidArgumentException('Unsupported student access column');
        }
        if (!self::hasColumn($db, $column)) {
            return $default;
        }

        $stmt = $db->prepare("SELECT {$column} FROM students WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$studentId]);
        $value = $stmt->fetchColumn();
        return $value === false ? false : (bool) $value;
    }

    /**
     * Keeps class-targeted resources inside a content-only student's assigned class, unless the
     * student was explicitly granted access across classes. Other students retain existing scope.
     */
    public static function contentClassScopeSql(\PDO $db, string $resourceAlias, string $enrollmentAlias = 'sde'): string
    {
        self::assertAlias($resourceAlias);
        self::assertAlias($enrollmentAlias);
        if (!self::hasColumn($db, 'is_content_only') || !self::hasColumn($db, 'all_classes_access')) {
            return '1=1';
        }

        return "(
            NOT EXISTS (
                SELECT 1 FROM students content_scope_student
                WHERE content_scope_student.id = {$enrollmentAlias}.student_id
                  AND content_scope_student.deleted_at IS NULL
                  AND content_scope_student.is_content_only = 1
                  AND content_scope_student.all_classes_access = 0
            )
            OR (
                ({$resourceAlias}.class_id IS NULL AND {$resourceAlias}.class_group_name IS NULL)
                OR {$enrollmentAlias}.class_id = {$resourceAlias}.class_id
                OR (
                    {$resourceAlias}.class_group_name IS NOT NULL
                    AND EXISTS (
                        SELECT 1 FROM classes content_scope_class
                        WHERE content_scope_class.id = {$enrollmentAlias}.class_id
                          AND content_scope_class.name = {$resourceAlias}.class_group_name
                    )
                )
            )
        )";
    }

    public static function assignmentClassScopeSql(\PDO $db, string $resourceAlias = 'a', string $enrollmentAlias = 'sde', string $classAlias = 'sde_c'): string
    {
        self::assertAlias($resourceAlias);
        self::assertAlias($enrollmentAlias);
        self::assertAlias($classAlias);

        return "(
            {$enrollmentAlias}.class_id = {$resourceAlias}.class_id
            OR ({$resourceAlias}.class_group_name IS NOT NULL AND {$classAlias}.name = {$resourceAlias}.class_group_name)
            OR EXISTS (
                SELECT 1 FROM assignment_classes ac
                WHERE ac.assignment_id = {$resourceAlias}.id AND ac.class_id = {$enrollmentAlias}.class_id
            )
            " . IndependentStudentAccess::classAccessOverrideSql($db, "{$enrollmentAlias}.student_id") . "
        ) AND " . self::contentClassScopeSql($db, $resourceAlias, $enrollmentAlias);
    }

    /**
     * Enrolment statuses that still let a learner open what was given to that class: the one they
     * are in now, and the ones they finished here (moved up, completed S.4/S.6, changed school).
     * Content queries pair this with "published before the enrolment's end date", so after moving
     * up a learner keeps every eNote, book, video and assessment from their old class, and nothing
     * the old class is given after they left. 'withdrawn' (taken off a subject, or suspended) is not
     * kept.
     */
    public const KEPT_ENROLLMENT_STATUSES = ['active', 'promoted', 'completed', 'transferred'];

    public static function keptEnrollmentSql(string $enrollmentAlias = 'sde'): string
    {
        self::assertAlias($enrollmentAlias);
        return "{$enrollmentAlias}.status IN ('" . implode("','", self::KEPT_ENROLLMENT_STATUSES) . "')";
    }

    public static function nonContentOnlyFilterSql(\PDO $db, string $studentAlias): string
    {
        self::assertAlias($studentAlias);
        return self::hasColumn($db, 'is_content_only') ? " AND {$studentAlias}.is_content_only = 0" : '';
    }

    public static function chatEnabledFilterSql(\PDO $db, string $studentAlias): string
    {
        self::assertAlias($studentAlias);
        return self::hasColumn($db, 'can_use_chat') ? " AND {$studentAlias}.can_use_chat = 1" : '';
    }

    private static function assertAlias(string $alias): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/i', $alias)) {
            throw new \InvalidArgumentException('Invalid SQL alias');
        }
    }
}
