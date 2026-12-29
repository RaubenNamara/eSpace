<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\NotificationService;
use eSpace\App\Support\Schema;
use eSpace\Config\Database;
use eSpace\App\Utils\Grading;
use Exception;
use PDO;

/**
 * Teacher Marking Controller
 *
 * Handles the teacher-marking layer: annotating directly over a student's
 * submitted work, awarding per-question marks, general feedback, and the
 * submission status workflow (submitted -> marking -> graded -> returned).
 */
class MarkingController extends Controller
{
    private function getDb(): PDO
    {
        return Database::getInstance();
    }

    private function getTeacherId(): ?int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return $_SESSION['teacher_id'] ?? null;
        }
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Verify the teacher owns the assignment this submission belongs to.
     * Returns the submission row (with assignment_id/student_id) on success, else null.
     */
    private function verifySubmissionOwnership(int $submissionId, int $teacherId): ?array
    {
        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT sub.* FROM assignment_submissions sub
             INNER JOIN assignments a ON sub.assignment_id = a.id
             WHERE sub.id = :submission_id AND a.teacher_id = :teacher_id AND a.deleted_at IS NULL"
        );
        $stmt->execute(['submission_id' => $submissionId, 'teacher_id' => $teacherId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * The questions a colleague was given to mark on someone else's assessment (shared marking,
     * assignment_markers), or null when they were given none.
     */
    private function markerQuestions(int $assignmentId, int $teacherId): ?array
    {
        try {
            $stmt = $this->getDb()->prepare('SELECT question_ids FROM assignment_markers WHERE assignment_id = ? AND teacher_id = ?');
            $stmt->execute([$assignmentId, $teacherId]);
            $raw = $stmt->fetchColumn();
        } catch (\PDOException $e) {
            return null; // the table isn't there yet
        }
        if ($raw === false) {
            return null;
        }
        return array_values(array_map('intval', json_decode((string) $raw, true) ?: []));
    }

    /**
     * A script on an assessment a colleague shared some questions of with this teacher:
     * [submission row, the question ids they mark], or [null, null] when it isn't shared with them.
     * The script must belong to the assessment in the URL.
     */
    private function sharedScript(int $submissionId, int $teacherId): array
    {
        $stmt = $this->getDb()->prepare('SELECT * FROM assignment_submissions WHERE id = ? AND assignment_id = ?');
        $stmt->execute([$submissionId, (int) $this->routeParam('id')]);
        $sub = $stmt->fetch(PDO::FETCH_ASSOC);
        $mine = $sub ? $this->markerQuestions((int) $sub['assignment_id'], $teacherId) : null;
        return $sub && $mine !== null ? [$sub, $mine] : [null, null];
    }

    /**
     * Full combined payload for the marking workspace: question + teacher's question
     * annotations + student's answers + student's answer annotations + existing marking
     * annotations + existing per-question marks.
     * GET /teacher/assignments/{id}/submissions/{submissionId}/marking
     */
    public function getSubmissionForMarking(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        $submission = $this->verifySubmissionOwnership($submissionId, $teacherId);
        $onlyQuestions = null;
        if (!$submission) {
            // a colleague sharing the marking sees the script's answers to their questions only
            [$submission, $onlyQuestions] = $this->sharedScript($submissionId, (int) $teacherId);
        }
        if (!$submission) {
            $this->forbidden('You do not have permission to view this submission');
            return;
        }

        try {
            $db = $this->getDb();

            $stmt = $db->prepare(
                "SELECT sub.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, s.admission_number,
                        a.title as assignment_title, a.total_marks, a.pass_mark," . \eSpace\App\Utils\LearnerClass::columns() . "
                 FROM assignment_submissions sub
                 INNER JOIN students s ON sub.student_id = s.id
                 INNER JOIN assignments a ON sub.assignment_id = a.id" . \eSpace\App\Utils\LearnerClass::joinSql() . "
                 WHERE sub.id = :submission_id"
            );
            $stmt->execute(['submission_id' => $submissionId]);
            $submissionDetail = $stmt->fetch();

            $stmt = $db->prepare(
                "SELECT * FROM assignment_questions WHERE assignment_id = :assignment_id AND parent_question_id IS NULL AND deleted_at IS NULL ORDER BY display_order ASC"
            );
            $stmt->execute(['assignment_id' => $submission['assignment_id']]);
            $questions = $stmt->fetchAll();
            if ($onlyQuestions !== null) {
                $questions = array_values(array_filter($questions, static fn ($q) => in_array((int) $q['id'], $onlyQuestions, true)));
            }

            $stmt = $db->prepare("SELECT * FROM assignment_answers WHERE submission_id = :submission_id");
            $stmt->execute(['submission_id' => $submissionId]);
            $answersByQuestion = [];
            foreach ($stmt->fetchAll() as $answer) {
                $answersByQuestion[(int) $answer['question_id']] = $answer;
            }

            $stmt = $db->prepare("SELECT * FROM question_marks WHERE submission_id = :submission_id");
            $stmt->execute(['submission_id' => $submissionId]);
            $marksByQuestion = [];
            foreach ($stmt->fetchAll() as $mark) {
                $marksByQuestion[(int) $mark['question_id']] = $mark;
            }

            foreach ($questions as &$question) {
                $questionId = (int) $question['id'];

                if (in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
                    $optStmt = $db->prepare("SELECT * FROM assignment_question_options WHERE question_id = :question_id ORDER BY display_order ASC");
                    $optStmt->execute(['question_id' => $questionId]);
                    $question['options'] = $optStmt->fetchAll();
                }

                if ($question['question_type'] === 'scenario') {
                    $subStmt = $db->prepare("SELECT * FROM assignment_questions WHERE parent_question_id = :parent_id AND deleted_at IS NULL ORDER BY display_order ASC");
                    $subStmt->execute(['parent_id' => $questionId]);
                    $question['sub_questions'] = $subStmt->fetchAll();
                }

                // Every non-objective question offers typed, drawn, and PDF-upload input together
                // (not a single locked mode), so load its drawing/annotation layers regardless of
                // whether the student actually used them.
                if (!in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
                    $qaStmt = $db->prepare("SELECT page_number, annotation_data FROM question_annotations WHERE question_id = :question_id ORDER BY page_number ASC");
                    $qaStmt->execute(['question_id' => $questionId]);
                    $questionPages = [];
                    foreach ($qaStmt->fetchAll() as $row) {
                        $questionPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
                    }
                    $question['question_annotations'] = $questionPages;

                    $saStmt = $db->prepare("SELECT page_number, annotation_data FROM student_answer_annotations WHERE submission_id = :submission_id AND question_id = :question_id ORDER BY page_number ASC");
                    $saStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                    $answerPages = [];
                    foreach ($saStmt->fetchAll() as $row) {
                        $answerPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
                    }
                    $question['answer_annotations'] = $answerPages;

                    // attachment_id IS NULL scopes this to the primary evidence file only - each
                    // supplementary file below gets its own marking_annotations, keyed separately
                    // by attachment_id, so page 1 of one file never collides with page 1 of another.
                    $maStmt = $db->prepare("SELECT page_number, annotation_data FROM assignment_annotations WHERE submission_id = :submission_id AND question_id = :question_id AND attachment_id IS NULL ORDER BY page_number ASC");
                    $maStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                    $markingPages = [];
                    foreach ($maStmt->fetchAll() as $row) {
                        $markingPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
                    }
                    $question['marking_annotations'] = $markingPages;

                    // Supplementary "additional files" - each independently annotatable by the
                    // teacher via its own attachment_id-scoped marking_annotations, distinct from
                    // the primary student_attachment_path/marking_annotations above.
                    $afStmt = $db->prepare(
                        "SELECT id, file_path, original_name, file_type FROM assignment_answer_attachments
                         WHERE submission_id = :submission_id AND question_id = :question_id ORDER BY display_order ASC, id ASC"
                    );
                    $afStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                    $question['answer_attachments'] = array_map(function ($row) use ($db, $submissionId, $questionId) {
                        $fileMaStmt = $db->prepare(
                            "SELECT page_number, annotation_data FROM assignment_annotations
                             WHERE submission_id = :submission_id AND question_id = :question_id AND attachment_id = :attachment_id
                             ORDER BY page_number ASC"
                        );
                        $fileMaStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId, 'attachment_id' => $row['id']]);
                        $filePages = [];
                        foreach ($fileMaStmt->fetchAll() as $faRow) {
                            $filePages[(int) $faRow['page_number']] = json_decode($faRow['annotation_data'] ?? '[]', true) ?: [];
                        }

                        return [
                            'id' => (int) $row['id'],
                            'path' => $row['file_path'],
                            'original_name' => $row['original_name'],
                            'file_type' => $row['file_type'],
                            'marking_annotations' => $filePages,
                        ];
                    }, $afStmt->fetchAll());
                }

                $question['answer'] = $answersByQuestion[$questionId] ?? null;
                $question['practical_files'] = \eSpace\App\Utils\Practical::files($db, (int) $submissionId, $question, $question['answer']);
                $question['question_mark'] = $marksByQuestion[$questionId] ?? null;

                // Read-only curriculum context (section 24: informational labels only, never
                // touches marking/grading logic) - additive fields, absent for any question
                // without a linked curriculum_topic_id/learning_outcome_id.
                if (!empty($question['curriculum_topic_id'])) {
                    $topicStmt = $db->prepare('SELECT theme_branch, topic FROM enote_curriculum_topics WHERE id = :id');
                    $topicStmt->execute(['id' => $question['curriculum_topic_id']]);
                    $topicRow = $topicStmt->fetch();
                    $question['curriculum_topic_name'] = $topicRow['topic'] ?? null;
                    $question['curriculum_theme_branch'] = $topicRow['theme_branch'] ?? null;
                }
                if (!empty($question['learning_outcome_id'])) {
                    $loStmt = $db->prepare('SELECT learning_outcome FROM enote_learning_outcomes WHERE id = :id');
                    $loStmt->execute(['id' => $question['learning_outcome_id']]);
                    $loRow = $loStmt->fetch();
                    $question['curriculum_learning_outcome_text'] = $loRow['learning_outcome'] ?? null;
                }
            }

            unset($question);
            // A scenario's answers are on its parts (a), (b)...: each part gets its answer, files and
            // layers, so the teacher can read and mark on them (the mark stays on the scenario)
            foreach ($questions as &$question) {
                if (!empty($question['sub_questions'])) {
                    $question['sub_questions'] = array_map(
                        fn ($sub) => \eSpace\App\Services\SubmissionScriptService::questionWithLayers($db, $sub, (int) $submissionId, ['multiple_choice_single', 'multiple_choice_multiple', 'true_false']),
                        $question['sub_questions']
                    );
                }
            }
            unset($question);

            $this->success([
                'submission' => $submissionDetail,
                'questions' => $questions,
            ]);
        } catch (Exception $e) {
            error_log('getSubmissionForMarking failed: ' . $e->getMessage());
            $this->serverError('Failed to load submission for marking');
        }
    }

    /**
     * Turn a learner's handed-in photo a quarter turn, with every mark on it (AnswerFileRotation).
     * The teacher who set the assessment, or a colleague marking that question.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/rotate-answer-file
     * body: question_id, attachment_id (null = the answer's own file), direction 'left' | 'right'
     */
    public function rotateAnswerFile(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');
        $data = $this->input();
        $questionId = (int) ($data['question_id'] ?? 0);

        $submission = $this->verifySubmissionOwnership($submissionId, $teacherId);
        if (!$submission || (int) $submission['assignment_id'] !== (int) $this->routeParam('id')) {
            [$sub, $mine] = $this->sharedScript($submissionId, $teacherId);
            if (!$sub || !in_array($questionId, $mine, true)) {
                $this->forbidden('You do not have permission to change this submission');
                return;
            }
        }

        try {
            $attachmentId = !empty($data['attachment_id']) ? (int) $data['attachment_id'] : null;
            $this->success(\eSpace\App\Services\AnswerFileRotation::rotate($this->getDb(), $submissionId, $questionId, $attachmentId, (string) ($data['direction'] ?? '')));
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            error_log('Rotate answer file: ' . $e->getMessage());
            $this->error('The picture could not be turned. Try again.', 500);
        }
    }

    /**
     * Save (upsert) the teacher's marking annotations for one page of a question.
     * PUT /teacher/assignments/{id}/submissions/{submissionId}/marking-annotations
     */
    public function saveMarkingAnnotations(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        $data = $this->input();
        $questionId = (int) ($data['question_id'] ?? 0);

        if (!$this->verifySubmissionOwnership($submissionId, $teacherId)) {
            // a colleague sharing the marking writes on their own questions, on an unfinished script
            [$sub, $mine] = $this->sharedScript($submissionId, (int) $teacherId);
            if (!$sub || !in_array($questionId, $mine, true)) {
                $this->forbidden('You do not have permission to mark this submission');
                return;
            }
            if (in_array($sub['status'], ['graded', 'returned'], true)) {
                $this->error('This script has been finished - the teacher who set it can reopen it', 409);
                return;
            }
        }

        $pageNumber = (int) ($data['page_number'] ?? 1);
        $annotationData = is_array($data['annotation_data'] ?? null) ? $data['annotation_data'] : [];
        // Which file these marks belong to - null (the default, and the only value every row
        // saved before migration 085 has) means the single primary evidence file; a real id
        // targets one of the supplementary files in assignment_answer_attachments instead, since
        // page_number alone can't disambiguate between multiple files' own page 1s.
        $attachmentId = !empty($data['attachment_id']) ? (int) $data['attachment_id'] : null;

        try {
            $db = $this->getDb();

            $stmt = $db->prepare(
                "SELECT id FROM assignment_annotations WHERE submission_id = :submission_id AND question_id = :question_id AND page_number = :page_number AND attachment_id <=> :attachment_id"
            );
            $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId, 'page_number' => $pageNumber, 'attachment_id' => $attachmentId]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $db->prepare("UPDATE assignment_annotations SET annotation_data = :data, updated_at = NOW() WHERE id = :id");
                $stmt->execute(['data' => json_encode($annotationData), 'id' => $existing['id']]);
            } else {
                $stmt = $db->prepare(
                    "INSERT INTO assignment_annotations (submission_id, question_id, attachment_id, teacher_id, type, page_number, x, y, annotation_data, created_at, updated_at)
                     VALUES (:submission_id, :question_id, :attachment_id, :teacher_id, 'shape', :page_number, 0, 0, :data, NOW(), NOW())"
                );
                $stmt->execute([
                    'submission_id' => $submissionId,
                    'question_id' => $questionId,
                    'attachment_id' => $attachmentId,
                    'teacher_id' => $teacherId,
                    'page_number' => $pageNumber,
                    'data' => json_encode($annotationData),
                ]);
            }

            // Marking has started - move out of plain "submitted" so the teacher's in-progress
            // work is visible as a distinct status, without touching marks/feedback yet.
            $stmt = $db->prepare("UPDATE assignment_submissions SET status = 'marking', updated_at = NOW() WHERE id = :id AND status = 'submitted'");
            $stmt->execute(['id' => $submissionId]);

            $this->success([], 'Marking annotations saved successfully');
        } catch (Exception $e) {
            error_log('saveMarkingAnnotations failed: ' . $e->getMessage());
            $this->serverError('Failed to save marking annotations');
        }
    }

    /**
     * Save marks + feedback for one question of a submission.
     * PUT /teacher/assignments/{id}/submissions/{submissionId}/marks
     */
    public function saveQuestionMarks(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');
        $data = $this->input();
        $questionId = (int) ($data['question_id'] ?? 0);

        if (!$this->verifySubmissionOwnership($submissionId, $teacherId)) {
            // a colleague sharing the marking: only their questions, only before the script is finished
            [$sub, $mine] = $this->sharedScript($submissionId, (int) $teacherId);
            if (!$sub || !in_array($questionId, $mine, true)) {
                $this->forbidden('You do not have permission to mark this submission');
                return;
            }
            if (in_array($sub['status'], ['graded', 'returned'], true)) {
                $this->error('This script has been finished - the teacher who set it can reopen it', 409);
                return;
            }
        }
        $marksAwarded = isset($data['marks_awarded']) && $data['marks_awarded'] !== '' ? (float) $data['marks_awarded'] : null;
        $feedback = $data['feedback'] ?? null;

        try {
            $db = $this->getDb();

            // a score is from 0 to the question's marks (a question in parts: what its parts add up to)
            if ($marksAwarded !== null) {
                $stmt = $db->prepare(
                    "SELECT q.marks, (SELECT SUM(p.marks) FROM assignment_questions p WHERE p.parent_question_id = q.id AND p.deleted_at IS NULL) AS parts
                       FROM assignment_questions q WHERE q.id = ?"
                );
                $stmt->execute([$questionId]);
                $q = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$q) {
                    $this->notFound('Question not found');
                    return;
                }
                $max = $q['parts'] !== null && (float) $q['parts'] > 0 ? (float) $q['parts'] : (float) $q['marks'];
                if (!is_finite($marksAwarded) || $marksAwarded < 0 || $marksAwarded > $max + 0.0001) {
                    $this->validationError(['marks_awarded' => 'The score must be from 0 to ' . rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.')]);
                    return;
                }
            }

            $stmt = $db->prepare("SELECT id FROM question_marks WHERE submission_id = :submission_id AND question_id = :question_id");
            $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $db->prepare(
                    "UPDATE question_marks SET marks_awarded = :marks_awarded, feedback = :feedback, marked_by = :marked_by, marked_at = NOW(), updated_at = NOW() WHERE id = :id"
                );
                $stmt->execute([
                    'marks_awarded' => $marksAwarded,
                    'feedback' => $feedback,
                    'marked_by' => $teacherId,
                    'id' => $existing['id'],
                ]);
                // the teacher has now marked it themselves (or confirmed what the AI gave)
                if (Schema::hasColumn($db, 'question_marks', 'ai_marked')) {
                    $db->prepare('UPDATE question_marks SET ai_marked = 0 WHERE id = ?')->execute([$existing['id']]);
                }
            } else {
                $stmt = $db->prepare(
                    "INSERT INTO question_marks (submission_id, question_id, marks_awarded, feedback, marked_by, marked_at, created_at, updated_at)
                     VALUES (:submission_id, :question_id, :marks_awarded, :feedback, :marked_by, NOW(), NOW(), NOW())"
                );
                $stmt->execute([
                    'submission_id' => $submissionId,
                    'question_id' => $questionId,
                    'marks_awarded' => $marksAwarded,
                    'feedback' => $feedback,
                    'marked_by' => $teacherId,
                ]);
            }

            $stmt = $db->prepare("UPDATE assignment_submissions SET status = 'marking', updated_at = NOW() WHERE id = :id AND status = 'submitted'");
            $stmt->execute(['id' => $submissionId]);
            $this->retotalIfFinished($submissionId);

            $this->success([], 'Marks saved successfully');
        } catch (Exception $e) {
            error_log('saveQuestionMarks failed: ' . $e->getMessage());
            $this->serverError('Failed to save marks');
        }
    }

    /**
     * Save the general feedback box (draft-safe: does not change submission status).
     * PUT /teacher/assignments/{id}/submissions/{submissionId}/general-feedback
     */
    public function saveGeneralFeedback(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        if (!$this->verifySubmissionOwnership($submissionId, $teacherId)) {
            $this->forbidden('You do not have permission to mark this submission');
            return;
        }

        $data = $this->input();
        $feedback = $data['feedback'] ?? '';

        try {
            $db = $this->getDb();
            $stmt = $db->prepare("UPDATE assignment_submissions SET feedback = :feedback, updated_at = NOW() WHERE id = :id");
            $stmt->execute(['feedback' => $feedback, 'id' => $submissionId]);

            $this->success([], 'Feedback saved successfully');
        } catch (Exception $e) {
            error_log('saveGeneralFeedback failed: ' . $e->getMessage());
            $this->serverError('Failed to save feedback');
        }
    }

    /**
     * Finalize marking: sum question_marks against the assignment's total_marks,
     * compute percentage/grade, and move status to 'graded'.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/complete-marking
     */
    public function completeMarking(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        $submission = $this->verifySubmissionOwnership($submissionId, $teacherId);
        if (!$submission) {
            $this->forbidden('You do not have permission to mark this submission');
            return;
        }

        try {
            // every question must have a score (0 counts) before the script is finished
            $stmt = $this->getDb()->prepare(
                "SELECT q.id, q.marks, qm.marks_awarded,
                        (SELECT SUM(p.marks) FROM assignment_questions p WHERE p.parent_question_id = q.id AND p.deleted_at IS NULL) AS parts
                   FROM assignment_questions q
                   LEFT JOIN question_marks qm ON qm.question_id = q.id AND qm.submission_id = :submission_id
                  WHERE q.assignment_id = :assignment_id AND q.parent_question_id IS NULL AND q.deleted_at IS NULL
                  ORDER BY q.display_order, q.id"
            );
            $stmt->execute(['submission_id' => $submissionId, 'assignment_id' => $submission['assignment_id']]);
            $missing = [];
            $tooHigh = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $i => $row) {
                $max = $row['parts'] !== null && (float) $row['parts'] > 0 ? (float) $row['parts'] : (float) $row['marks'];
                if ($row['marks_awarded'] === null) {
                    $missing[] = 'Q' . ($i + 1);
                } elseif ((float) $row['marks_awarded'] > $max + 0.0001 || (float) $row['marks_awarded'] < 0) {
                    $tooHigh[] = 'Q' . ($i + 1);
                }
            }
            if ($missing) {
                $this->error('Give a score for every question first (0 if nothing is right). Not scored: ' . implode(', ', $missing), 422);
                return;
            }
            if ($tooHigh) {
                $this->error('A score is more than the question is worth: ' . implode(', ', $tooHigh) . '. Correct it first.', 422);
                return;
            }

            $summary = $this->totalScript($submission, (int) $teacherId);
            $this->success($summary, 'Marking completed successfully');
        } catch (Exception $e) {
            error_log('completeMarking failed: ' . $e->getMessage());
            $this->serverError('Failed to complete marking');
        }
    }

    /**
     * Publish the marked work to the student.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/return
     */
    public function returnToStudent(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        $submission = $this->verifySubmissionOwnership($submissionId, $teacherId);
        if (!$submission) {
            $this->forbidden('You do not have permission to mark this submission');
            return;
        }

        if ($submission['status'] !== 'graded') {
            $this->error('Complete marking before returning this submission to the student', 400);
            return;
        }

        try {
            $this->releaseScript($submission);
            $this->success([], 'Submission returned to student');
        } catch (Exception $e) {
            error_log('returnToStudent failed: ' . $e->getMessage());
            $this->serverError('Failed to return submission');
        }
    }

    /** Adds up a script's question marks and finishes it (status 'graded'); returns the summary */
    /**
     * A finished (totalled or returned) script whose teacher changes a question's mark: its total
     * and percentage follow at once, and it stays finished - the student sees the new mark.
     */
    private function retotalIfFinished(int $submissionId): void
    {
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT s.status, a.total_marks FROM assignment_submissions s INNER JOIN assignments a ON a.id = s.assignment_id WHERE s.id = ?");
        $stmt->execute([$submissionId]);
        $row = $stmt->fetch();
        if (!$row || !in_array($row['status'], ['graded', 'returned'], true)) {
            return;
        }
        $stmt = $db->prepare("SELECT COALESCE(SUM(marks_awarded), 0) FROM question_marks WHERE submission_id = ?");
        $stmt->execute([$submissionId]);
        $summary = Grading::computeSummary((float) $stmt->fetchColumn(), (float) $row['total_marks']);
        $before = \eSpace\App\Support\MarkChangeLog::before($db, $submissionId);
        $db->prepare("UPDATE assignment_submissions SET manual_score = ?, total_score = ?, percentage = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$summary['marks_awarded'], $summary['marks_awarded'], $summary['percentage'], $submissionId]);
        \eSpace\App\Support\MarkChangeLog::after($db, $submissionId, $before, 'marking');
    }

    private function totalScript(array $submission, int $teacherId): array
    {
        $db = $this->getDb();

        $stmt = $db->prepare("SELECT total_marks FROM assignments WHERE id = :assignment_id");
        $stmt->execute(['assignment_id' => $submission['assignment_id']]);
        $totalMarks = (float) ($stmt->fetch()['total_marks'] ?? 0);

        $stmt = $db->prepare("SELECT COALESCE(SUM(marks_awarded), 0) as total FROM question_marks WHERE submission_id = :submission_id");
        $stmt->execute(['submission_id' => $submission['id']]);
        $marksAwarded = (float) $stmt->fetch()['total'];

        $summary = Grading::computeSummary($marksAwarded, $totalMarks);
        $before = \eSpace\App\Support\MarkChangeLog::before($db, (int) $submission['id']);

        $stmt = $db->prepare(
            "UPDATE assignment_submissions
             SET manual_score = :manual_score, total_score = :total_score, percentage = :percentage,
                 marked_by = :marked_by, marked_at = NOW(), status = 'graded', updated_at = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            'manual_score' => $summary['marks_awarded'],
            'total_score' => $summary['marks_awarded'],
            'percentage' => $summary['percentage'],
            'marked_by' => $teacherId,
            'id' => $submission['id'],
        ]);
        \eSpace\App\Support\MarkChangeLog::after($db, (int) $submission['id'], $before, 'marking');
        return $summary;
    }

    private function releaseScript(array $submission): void
    {
        \eSpace\App\Services\SubmissionScriptService::release($this->getDb(), $submission);
    }

    /**
     * Shared (conveyor-belt) marking: the colleagues marking some of this assessment's questions,
     * and the teachers it can be shared with. Only the teacher who set it.
     * GET /teacher/assignments/{id}/markers
     */
    public function markers(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');
        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        if (!$this->ownsAssignment($assignmentId, $teacherId)) {
            $this->notFound('Assessment not found');
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare(
            'SELECT m.teacher_id, m.question_ids, t.first_name, t.last_name
               FROM assignment_markers m JOIN teachers t ON t.id = m.teacher_id
              WHERE m.assignment_id = ? ORDER BY t.first_name, t.last_name'
        );
        $stmt->execute([$assignmentId]);
        $markers = array_map(static fn ($m) => [
            'teacher_id' => (int) $m['teacher_id'],
            'name' => trim($m['first_name'] . ' ' . $m['last_name']),
            'question_ids' => array_map('intval', json_decode((string) $m['question_ids'], true) ?: []),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));

        // Colleagues in the assessment's department only
        $teachers = [];
        $departmentId = $this->assignmentDepartmentId($assignmentId);
        if ($departmentId) {
            $stmt = $db->prepare(
                'SELECT t.id, t.first_name, t.last_name
                   FROM teachers t
                  WHERE t.deleted_at IS NULL AND t.id <> ? AND ' . self::IN_DEPARTMENT . '
                  ORDER BY t.first_name, t.last_name'
            );
            $stmt->execute([$teacherId, $departmentId, $departmentId]);
            $teachers = array_map(static fn ($t) => [
                'id' => (int) $t['id'],
                'name' => trim($t['first_name'] . ' ' . $t['last_name']),
                'same_department' => true,
            ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        $this->success(['markers' => $markers, 'teachers' => $teachers]);
    }

    /** Teacher t is in department ? (primary, or a member through teacher_department_assignments); binds the id twice */
    private const IN_DEPARTMENT = '(t.department_id = ? OR EXISTS (SELECT 1 FROM teacher_department_assignments tda
                                   WHERE tda.teacher_id = t.id AND tda.department_id = ? AND tda.deleted_at IS NULL))';

    /** The assessment's department: its subject's, else the department of the teacher who set it */
    private function assignmentDepartmentId(int $assignmentId): ?int
    {
        $stmt = $this->getDb()->prepare(
            'SELECT COALESCE(s.department_id, t.department_id)
               FROM assignments a
               LEFT JOIN subjects s ON s.id = a.subject_id
               LEFT JOIN teachers t ON t.id = a.teacher_id
              WHERE a.id = ?'
        );
        $stmt->execute([$assignmentId]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Give a colleague questions to mark (replaces what they had); no questions takes them off.
     * PUT /teacher/assignments/{id}/markers   { teacher_id, question_ids: [] }
     */
    public function saveMarker(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');
        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        if (!$this->ownsAssignment($assignmentId, $teacherId)) {
            $this->notFound('Assessment not found');
            return;
        }
        $data = $this->input();
        $colleagueId = (int) ($data['teacher_id'] ?? 0);
        $db = $this->getDb();

        $stmt = $db->prepare('SELECT id, first_name, last_name FROM teachers WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$colleagueId]);
        $colleague = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$colleague || $colleagueId === $teacherId) {
            $this->error('Choose a colleague to share the marking with', 422);
            return;
        }
        $departmentId = $this->assignmentDepartmentId($assignmentId);
        $stmt = $db->prepare('SELECT 1 FROM teachers t WHERE t.id = ? AND ' . self::IN_DEPARTMENT);
        $stmt->execute([$colleagueId, $departmentId, $departmentId]);
        if (!$departmentId || !$stmt->fetchColumn()) {
            // taking questions back off someone is always allowed
            if (!empty($data['question_ids'])) {
                $this->error('Marking can only be shared with teachers in this department', 422);
                return;
            }
        }

        // only this assessment's own (top-level) questions
        $stmt = $db->prepare('SELECT id FROM assignment_questions WHERE assignment_id = ? AND parent_question_id IS NULL AND deleted_at IS NULL');
        $stmt->execute([$assignmentId]);
        $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $ids = array_values(array_unique(array_intersect(array_map('intval', (array) ($data['question_ids'] ?? [])), $valid)));

        $stmt = $db->prepare('SELECT question_ids FROM assignment_markers WHERE assignment_id = ? AND teacher_id = ?');
        $stmt->execute([$assignmentId, $colleagueId]);
        $before = $stmt->fetchColumn();

        if (!$ids) {
            $db->prepare('DELETE FROM assignment_markers WHERE assignment_id = ? AND teacher_id = ?')->execute([$assignmentId, $colleagueId]);
            $this->success([], 'Marking no longer shared with ' . $colleague['first_name']);
            return;
        }
        $db->prepare(
            'INSERT INTO assignment_markers (assignment_id, teacher_id, question_ids, created_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE question_ids = VALUES(question_ids), updated_at = NOW()'
        )->execute([$assignmentId, $colleagueId, json_encode($ids), $teacherId]);

        // Tell the colleague the first time they're given questions on it
        if ($before === false) {
            $stmt = $db->prepare('SELECT a.title, t.first_name, t.last_name FROM assignments a JOIN teachers t ON t.id = a.teacher_id WHERE a.id = ?');
            $stmt->execute([$assignmentId]);
            $a = $stmt->fetch(PDO::FETCH_ASSOC);
            try {
                (new NotificationService())->notify(
                    $colleagueId,
                    'teacher',
                    'shared_marking',
                    'Marking shared with you',
                    trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? '')) . ' asked you to mark ' . (count($ids) === 1 ? 'a question' : count($ids) . ' questions') . ' of "' . ($a['title'] ?? 'an assessment') . '".',
                    ['assignment_id' => $assignmentId]
                );
            } catch (\Throwable $e) {
                error_log('shared marking notification failed: ' . $e->getMessage());
            }
        }
        $this->success(['question_ids' => $ids], 'Shared with ' . $colleague['first_name']);
    }

    /**
     * Assessments colleagues shared with this teacher to mark, with how far each has got.
     * GET /teacher/shared-marking
     */
    public function sharedWithMe(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');
        $teacherId = (int) $this->getTeacherId();
        $db = $this->getDb();
        try {
            $stmt = $db->prepare(
                'SELECT m.assignment_id, m.question_ids, a.title, t.first_name, t.last_name
                   FROM assignment_markers m
                   JOIN assignments a ON a.id = m.assignment_id AND a.deleted_at IS NULL
                   JOIN teachers t ON t.id = a.teacher_id
                  WHERE m.teacher_id = ?
                  ORDER BY m.updated_at DESC'
            );
            $stmt->execute([$teacherId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            $rows = [];
        }

        $items = [];
        foreach ($rows as $r) {
            $aid = (int) $r['assignment_id'];
            $qids = array_map('intval', json_decode((string) $r['question_ids'], true) ?: []);
            // open scripts (handed in, not yet finished) and the marks still owed on my questions
            $stmt = $db->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND submitted_at IS NOT NULL AND status NOT IN ('graded', 'returned')");
            $stmt->execute([$aid]);
            $open = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $done = 0;
            if ($open && $qids) {
                $done = (int) $db->query(
                    'SELECT COUNT(*) FROM question_marks WHERE marks_awarded IS NOT NULL AND submission_id IN (' . implode(',', $open) . ') AND question_id IN (' . implode(',', $qids) . ')'
                )->fetchColumn();
            }
            $items[] = [
                'assignment_id' => $aid,
                'title' => $r['title'],
                'owner' => trim($r['first_name'] . ' ' . $r['last_name']),
                'questions' => count($qids),
                'to_mark' => max(0, count($open) * count($qids) - $done),
            ];
        }
        $this->success($items);
    }

    /**
     * Totals every script whose questions are all marked (by whoever marked them) and, when asked,
     * returns them to their students - the end of conveyor-belt marking. Only the teacher who set it.
     * POST /teacher/assignments/{id}/finish-marked   { return: bool }
     */
    public function finishMarked(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');
        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        if (!$this->ownsAssignment($assignmentId, $teacherId)) {
            $this->notFound('Assessment not found');
            return;
        }
        $andReturn = !empty($this->input()['return']);
        $db = $this->getDb();
        try {
            $finished = 0;
            $returned = 0;
            foreach ($this->scriptProgress($assignmentId) as $p) {
                if (!$p['complete'] || $p['status'] === 'returned') {
                    continue;
                }
                $stmt = $db->prepare('SELECT * FROM assignment_submissions WHERE id = ?');
                $stmt->execute([$p['submission_id']]);
                $submission = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($p['status'] !== 'graded') {
                    $this->totalScript($submission, $teacherId);
                    $finished++;
                }
                if ($andReturn) {
                    $this->releaseScript($submission);
                    $returned++;
                }
            }
            $this->success(['finished' => $finished, 'returned' => $returned], $andReturn ? "{$returned} returned to students" : "{$finished} totalled");
        } catch (Exception $e) {
            error_log('finishMarked failed: ' . $e->getMessage());
            $this->serverError('Could not finish the marked scripts');
        }
    }

    /** A question's marking guides as the teacher wrote them: its own, then each part's */
    private function markingGuides(PDO $db, int $questionId): array
    {
        if (!Schema::hasColumn($db, 'assignment_questions', 'marking_guide')) {
            return [];
        }
        $stmt = $db->prepare(
            'SELECT parent_question_id, marking_guide FROM assignment_questions
              WHERE (id = ? OR parent_question_id = ?) AND deleted_at IS NULL ORDER BY parent_question_id IS NOT NULL, display_order, id'
        );
        $stmt->execute([$questionId, $questionId]);
        $guides = [];
        $part = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $label = $row['parent_question_id'] === null ? '' : '(' . chr(97 + $part++) . ')';
            if (trim((string) $row['marking_guide']) !== '') {
                $guides[] = ['label' => $label, 'text' => $row['marking_guide']];
            }
        }
        return $guides;
    }

    private function ownsAssignment(int $assignmentId, int $teacherId): bool
    {
        $stmt = $this->getDb()->prepare('SELECT 1 FROM assignments WHERE id = ? AND teacher_id = ? AND deleted_at IS NULL');
        $stmt->execute([$assignmentId, $teacherId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Each handed-in script: its marks so far (added up across everyone marking it), how many of
     * the questions carry a mark, and whether all of them do.
     */
    private function scriptProgress(int $assignmentId): array
    {
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT id FROM assignment_questions WHERE assignment_id = ? AND parent_question_id IS NULL AND deleted_at IS NULL");
        $stmt->execute([$assignmentId]);
        $qids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $in = $qids ? implode(',', $qids) : '0';
        $ai = Schema::hasColumn($db, 'question_marks', 'ai_marked') ? 'SUM(COALESCE(qm.ai_marked, 0) > 0)' : '0';
        $stmt = $db->prepare(
            "SELECT sub.id, sub.status, s.first_name, s.last_name, {$ai} AS ai_marks,
                    COALESCE(SUM(qm.marks_awarded), 0) AS total,
                    COUNT(CASE WHEN qm.marks_awarded IS NOT NULL AND qm.question_id IN ({$in}) THEN 1 END) AS marked
               FROM assignment_submissions sub
               JOIN students s ON s.id = sub.student_id
               LEFT JOIN question_marks qm ON qm.submission_id = sub.id
              WHERE sub.assignment_id = ? AND sub.submitted_at IS NOT NULL
              GROUP BY sub.id, sub.status, s.first_name, s.last_name
              ORDER BY s.first_name, s.last_name"
        );
        $stmt->execute([$assignmentId]);
        return array_map(static fn ($r) => [
            'submission_id' => (int) $r['id'],
            'student' => trim($r['first_name'] . ' ' . $r['last_name']),
            'status' => $r['status'],
            'total' => (float) $r['total'],
            'marked' => (int) $r['marked'],
            'complete' => $qids && (int) $r['marked'] >= count($qids),
            // marks the AI gave that no teacher has confirmed or changed
            'ai_marks' => (int) $r['ai_marks'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Reopen a graded/returned submission for re-marking. This does not unlock the
     * student's own answers - only a fresh submit/reopen of the attempt itself would.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/reopen
     */
    public function reopenSubmission(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $submissionId = (int) $this->routeParam('submissionId');

        if (!$this->verifySubmissionOwnership($submissionId, $teacherId)) {
            $this->forbidden('You do not have permission to reopen this submission');
            return;
        }

        try {
            $db = $this->getDb();
            $stmt = $db->prepare("UPDATE assignment_submissions SET status = 'submitted', released_at = NULL, updated_at = NOW() WHERE id = :id");
            $stmt->execute(['id' => $submissionId]);

            $this->success([], 'Submission reopened for marking');
        } catch (Exception $e) {
            error_log('reopenSubmission failed: ' . $e->getMessage());
            $this->serverError('Failed to reopen submission');
        }
    }

    /**
     * Delete a learner's work on this assessment so they can do it again from the start, e.g. when
     * they handed in the wrong thing. Their answers, files, the marks and comments on them and the
     * "marked" notification go; the assessment is then new to them again. If the deadline has passed
     * they get redo_days (1-14, default 3) to do it again (Utils\AssignmentRedo). Only the teacher
     * who set the assessment can do this.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/clear-for-redo  { redo_days?, reason? }
     */
    public function clearForRedo(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $submissionId = (int) $this->routeParam('submissionId');

        $sub = $this->verifySubmissionOwnership($submissionId, $teacherId);
        if (!$sub || (int) $sub['assignment_id'] !== $assignmentId) {
            $this->forbidden('Only the teacher who set this assessment can delete a learner\'s work');
            return;
        }

        $data = $this->input();
        $days = max(1, min(14, (int) ($data['redo_days'] ?? 3)));
        $reason = trim(mb_substr(strip_tags((string) ($data['reason'] ?? '')), 0, 255));

        $db = $this->getDb();
        \eSpace\App\Utils\Practical::ensureSchema($db);
        \eSpace\App\Utils\AssignmentRedo::ensureSchema($db);
        $a = $this->redoAssessment($assignmentId);
        try {
            $redoUntil = $this->redoScript($sub, $a, $teacherId, $days, $reason);
        } catch (Exception $e) {
            error_log('clearForRedo failed: ' . $e->getMessage());
            $this->serverError('The work could not be deleted');
            return;
        }

        $this->success(['redo_until' => $redoUntil], $redoUntil
            ? 'Work deleted. They can do it again until ' . date('j M Y, g:i a', (int) strtotime($redoUntil)) . '.'
            : 'Work deleted. They can do it again before the deadline.');
    }

    /**
     * Let several learners do an assessment again (those who failed, or any the teacher picks):
     * each one's work is cleared and they start afresh, with a new deadline when the old one has
     * passed; the mark of the cleared attempt is kept (assignment_redo_grants.previous_scores) so
     * the teacher still sees "1st try: 4/20". The new attempt's mark is the one that counts.
     * POST /teacher/assignments/{id}/redo   { submission_ids: [..], redo_days?, reason? }
     */
    public function redoForLearners(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $data = $this->input();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($data['submission_ids'] ?? [])))));
        if (!$ids) {
            $this->validationError(['submission_ids' => 'Choose the learners who should redo it']);
            return;
        }
        if (count($ids) > 500) {
            $this->validationError(['submission_ids' => 'Choose at most 500 learners at a time']);
            return;
        }
        $days = max(1, min(14, (int) ($data['redo_days'] ?? 3)));
        $reason = trim(mb_substr(strip_tags((string) ($data['reason'] ?? '')), 0, 255));

        $db = $this->getDb();
        // the teacher who set it only (a colleague sharing the marking can't)
        $own = $db->prepare('SELECT id FROM assignments WHERE id = ? AND teacher_id = ? AND deleted_at IS NULL');
        $own->execute([$assignmentId, $teacherId]);
        if (!$own->fetchColumn()) {
            $this->forbidden('Only the teacher who set this assessment can let learners redo it');
            return;
        }
        \eSpace\App\Utils\Practical::ensureSchema($db);
        \eSpace\App\Utils\AssignmentRedo::ensureSchema($db);
        $a = $this->redoAssessment($assignmentId);

        $in = implode(',', $ids);
        $subs = $db->query("SELECT * FROM assignment_submissions WHERE assignment_id = {$assignmentId} AND id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC);
        $done = 0;
        $redoUntil = null;
        foreach ($subs as $sub) {
            try {
                $redoUntil = $this->redoScript($sub, $a, $teacherId, $days, $reason);
                $done++;
            } catch (Exception $e) {
                error_log('redoForLearners: submission ' . $sub['id'] . ' failed: ' . $e->getMessage());
            }
        }
        if ($done === 0) {
            $this->error('None of those learners could be given a redo', 422);
            return;
        }
        $who = $done === 1 ? '1 learner' : "{$done} learners";
        $this->success(['done' => $done, 'redo_until' => $redoUntil], $redoUntil
            ? "{$who} can redo it until " . date('j M Y, g:i a', (int) strtotime($redoUntil)) . '.'
            : "{$who} can redo it before the deadline.");
    }

    /** The assessment a redo is for: its title, total marks and whether its deadline has passed */
    private function redoAssessment(int $assignmentId): array
    {
        $stmt = $this->getDb()->prepare('SELECT title, total_marks, COALESCE(deadline_at, due_date) < NOW() AS past FROM assignments WHERE id = ?');
        $stmt->execute([$assignmentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['title' => 'an assessment', 'total_marks' => null, 'past' => 0];
    }

    /**
     * Clears one learner's script so they can do the assessment again from the start: their
     * answers, files and marks go; the mark it had (when marked) is kept with the redo grant; a
     * new deadline when the old one has passed; the learner is told. Returns the redo deadline
     * (null when the assessment's own deadline still stands). Throws if the clearing failed.
     */
    private function redoScript(array $sub, array $a, int $teacherId, int $days, string $reason): ?string
    {
        $db = $this->getDb();
        $submissionId = (int) $sub['id'];
        $assignmentId = (int) $sub['assignment_id'];
        $studentId = (int) $sub['student_id'];

        // the learner's files (and the teacher's voice comment on this script), removed after
        $files = [];
        $q = $db->prepare('SELECT student_attachment_path FROM assignment_answers WHERE submission_id = ? AND student_attachment_path IS NOT NULL');
        $q->execute([$submissionId]);
        $files = array_merge($files, $q->fetchAll(PDO::FETCH_COLUMN));
        $q = $db->prepare('SELECT file_path FROM assignment_answer_attachments WHERE submission_id = ?');
        $q->execute([$submissionId]);
        $files = array_merge($files, $q->fetchAll(PDO::FETCH_COLUMN));
        $q = $db->prepare('SELECT path FROM assignment_practical_files WHERE submission_id = ?');
        $q->execute([$submissionId]);
        $files = array_merge($files, $q->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($sub['voice_feedback_path'])) {
            $files[] = $sub['voice_feedback_path'];
        }

        // the mark this attempt had, kept with the earlier ones
        $marked = in_array($sub['status'] ?? '', ['graded', 'returned'], true) && $sub['total_score'] !== null;
        $q = $db->prepare('SELECT previous_scores FROM assignment_redo_grants WHERE assignment_id = ? AND student_id = ?');
        $q->execute([$assignmentId, $studentId]);
        $previous = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
        if ($marked) {
            $previous[] = [
                'score' => (float) $sub['total_score'],
                'total' => $a['total_marks'] !== null ? (float) $a['total_marks'] : null,
                'at' => $sub['submitted_at'] ?? null,
            ];
        }

        $redoUntil = null;
        Database::beginTransaction();
        try {
            $db->prepare('DELETE FROM assignment_practical_files WHERE submission_id = ?')->execute([$submissionId]);
            // answers, their files, annotations and marks go with it (foreign keys ON DELETE CASCADE)
            $db->prepare('DELETE FROM assignment_submissions WHERE id = ?')->execute([$submissionId]);
            $db->prepare(
                "DELETE FROM notifications WHERE user_role = 'student' AND user_id = ? AND type = 'assignment_graded'
                   AND CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.submission_id')) AS UNSIGNED) = ?"
            )->execute([$studentId, $submissionId]);
            if ((int) $a['past'] === 1) {
                $redoUntil = date('Y-m-d H:i:s', strtotime("+{$days} days", (int) strtotime((string) $db->query('SELECT NOW()')->fetchColumn())));
            }
            $db->prepare(
                'INSERT INTO assignment_redo_grants (assignment_id, student_id, redo_until, granted_by, reason, previous_scores) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE redo_until = VALUES(redo_until), granted_by = VALUES(granted_by), reason = VALUES(reason),
                                         previous_scores = VALUES(previous_scores), created_at = NOW()'
            )->execute([$assignmentId, $studentId, $redoUntil, $teacherId, $reason !== '' ? $reason : null, $previous ? json_encode($previous) : null]);
            Database::commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                Database::rollback();
            }
            throw $e;
        }

        // files nothing else points at any more (never the shared blank answer sheet)
        $public = realpath(__DIR__ . '/../../../public');
        foreach (array_unique(array_filter($files)) as $path) {
            $path = (string) $path;
            if (!str_starts_with($path, '/uploads/') || str_starts_with($path, '/uploads/defaults/') || str_contains($path, '..')) {
                continue;
            }
            $still = $db->prepare(
                'SELECT (SELECT COUNT(*) FROM assignment_answers WHERE student_attachment_path = ?)
                      + (SELECT COUNT(*) FROM assignment_answer_attachments WHERE file_path = ?)
                      + (SELECT COUNT(*) FROM assignment_practical_files WHERE path = ?)'
            );
            $still->execute([$path, $path, $path]);
            if ((int) $still->fetchColumn() === 0 && $public && is_file($public . $path)) {
                @unlink($public . $path);
            }
        }

        try {
            $by = $redoUntil ? ' by ' . date('j M Y, g:i a', (int) strtotime($redoUntil)) : '';
            (new NotificationService())->notify(
                $studentId,
                'student',
                'assignment_redo',
                'Do this assessment again',
                'Your teacher cleared your work on "' . $a['title'] . '" so you can do it again from the start' . $by . '.' . ($reason !== '' ? ' ' . $reason : ''),
                ['assignment_id' => $assignmentId]
            );
        } catch (\Throwable $e) {
            error_log('redo notification failed: ' . $e->getMessage());
        }

        return $redoUntil;
    }

    /**
     * Own-work checks across an assessment's handed-in scripts (Utils\AnswerIntegrity), for the
     * teacher to judge - nothing is decided here. For each script: the questions whose typed answer
     * came in mostly by pasting, and classmates whose typed answer to the same question is nearly
     * the same. A colleague sharing the marking sees only their questions.
     * GET /teacher/assignments/{id}/integrity
     */
    public function integrity(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $db = $this->getDb();

        $stmt = $db->prepare("SELECT id, teacher_id FROM assignments WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$assignmentId]);
        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
        $isOwner = $assignment && (int) $assignment['teacher_id'] === $teacherId;
        $mine = $assignment && !$isOwner ? $this->markerQuestions($assignmentId, $teacherId) : null;
        if (!$assignment || (!$isOwner && $mine === null)) {
            $this->notFound('Assessment not found');
            return;
        }
        $hasStats = \eSpace\App\Utils\AnswerIntegrity::ensureSchema($db);

        // Question labels as the script shows them: Q1, Q2, and Q2(a) for a scenario's parts
        $stmt = $db->prepare(
            "SELECT id, parent_question_id, question_type, question_text FROM assignment_questions
              WHERE assignment_id = ? AND deleted_at IS NULL ORDER BY display_order, id"
        );
        $stmt->execute([$assignmentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $labels = [];
        $texts = [];
        $top = 0;
        $subCount = [];
        foreach ($rows as $r) {
            if (!$r['parent_question_id']) {
                $labels[(int) $r['id']] = 'Q' . (++$top);
            }
        }
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $texts[$id] = (string) $r['question_text'];
            if ($r['parent_question_id']) {
                $parent = (int) $r['parent_question_id'];
                $n = $subCount[$parent] = ($subCount[$parent] ?? 0) + 1;
                $labels[$id] = ($labels[$parent] ?? 'Q') . '(' . chr(96 + min(26, $n)) . ')';
                if ($mine !== null && in_array($parent, $mine, true)) {
                    $mine[] = $id;
                }
            }
        }
        $objective = array_flip(array_map(static fn ($r) => (int) $r['id'], array_filter($rows, static fn ($r) => in_array($r['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true))));

        $stmt = $db->prepare(
            "SELECT ans.submission_id, ans.question_id, ans.answer_text" . ($hasStats ? ', ans.typing_stats' : ', NULL AS typing_stats') . ",
                    CONCAT(s.first_name, ' ', s.last_name) AS student_name
               FROM assignment_answers ans
               JOIN assignment_submissions sub ON sub.id = ans.submission_id
               JOIN students s ON s.id = sub.student_id
              WHERE sub.assignment_id = ? AND sub.submitted_at IS NOT NULL"
        );
        $stmt->execute([$assignmentId]);

        $names = [];
        $byQuestion = [];
        $choices = [];
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $qid = (int) $a['question_id'];
            $sid = (int) $a['submission_id'];
            $names[$sid] = $a['student_name'];
            if (isset($objective[$qid])) {
                // multiple-choice: only for the teacher who set it (a colleague marks typed questions)
                if ($mine === null) {
                    $choices[$qid][$sid] = \eSpace\App\Utils\AnswerIntegrity::choiceKey($a['answer_text']);
                }
                continue;
            }
            if ($mine !== null && !in_array($qid, $mine, true)) {
                continue;
            }
            if (trim((string) $a['answer_text']) !== '') {
                $byQuestion[$qid][$sid] = (string) $a['answer_text'];
            }
            if (\eSpace\App\Utils\AnswerIntegrity::mostlyPasted($a['typing_stats'])) {
                $out[$sid]['pasted'][] = $labels[$qid] ?? 'Q';
            }
        }

        foreach (\eSpace\App\Utils\AnswerIntegrity::similarPairs($byQuestion, $texts) as $p) {
            $label = $labels[$p['question_id']] ?? 'Q';
            foreach ([[$p['a'], $p['b']], [$p['b'], $p['a']]] as [$one, $other]) {
                $out[$one]['similar'][] = [
                    'submission_id' => $other,
                    'student_name' => $names[$other] ?? '',
                    'question' => $label,
                    'percent' => $p['percent'],
                ];
            }
        }
        // The same unusual wrong options on several multiple-choice questions
        if ($choices) {
            $correct = [];
            $ids = array_keys($choices);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $opt = $db->prepare("SELECT question_id, id FROM assignment_question_options WHERE is_correct = 1 AND question_id IN ({$in})");
            $opt->execute($ids);
            $right = [];
            foreach ($opt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $right[(int) $r['question_id']][] = (int) $r['id'];
            }
            foreach ($right as $qid => $optIds) {
                $correct[$qid] = \eSpace\App\Utils\AnswerIntegrity::choiceKey(implode(',', $optIds));
            }
            foreach (\eSpace\App\Utils\AnswerIntegrity::sameWrongPairs($choices, $correct) as $p) {
                $qs = array_map(static fn ($q) => $labels[$q] ?? 'Q', $p['questions']);
                foreach ([[$p['a'], $p['b']], [$p['b'], $p['a']]] as [$one, $other]) {
                    $out[$one]['same_wrong'][] = [
                        'submission_id' => $other,
                        'student_name' => $names[$other] ?? '',
                        'questions' => $qs,
                    ];
                }
            }
        }

        // Exam fairness signs and marks changed after release: for the teacher who set it
        if ($mine === null) {
            $this->addFairnessSigns($db, $assignmentId, $out);
        }

        foreach ($out as &$o) {
            if (!empty($o['similar'])) {
                usort($o['similar'], static fn ($x, $y) => $y['percent'] <=> $x['percent']);
            }
            if (!empty($o['same_wrong'])) {
                usort($o['same_wrong'], static fn ($x, $y) => count($y['questions']) <=> count($x['questions']));
            }
        }
        unset($o);

        $this->success(['scripts' => (object) $out]);
    }

    /**
     * Adds to each script's signs (Utils\ExamFairness): too_fast, shared_device, other_place, and
     * mark_changes (a mark changed after the learner had it back: Support\MarkChangeLog).
     */
    private function addFairnessSigns(\PDO $db, int $assignmentId, array &$out): void
    {
        $tracked = \eSpace\App\Support\Schema::hasColumn($db, 'assignment_submissions', 'submitted_device');
        $stmt = $db->prepare(
            "SELECT sub.id, sub.student_id, sub.started_at, sub.submitted_at, sub.percentage,
                    " . ($tracked ? 'sub.submitted_ip, sub.submitted_device' : 'NULL AS submitted_ip, NULL AS submitted_device') . ",
                    CONCAT(s.first_name, ' ', s.last_name) AS student_name
               FROM assignment_submissions sub JOIN students s ON s.id = sub.student_id
              WHERE sub.assignment_id = ? AND sub.submitted_at IS NOT NULL AND sub.deleted_at IS NULL"
        );
        $stmt->execute([$assignmentId]);
        $subs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$subs) {
            return;
        }
        $timing = [];
        $devices = [];
        foreach ($subs as $s) {
            $id = (int) $s['id'];
            $start = $s['started_at'] ? strtotime((string) $s['started_at']) : null;
            $end = strtotime((string) $s['submitted_at']) ?: null;
            $timing[$id] = [
                'minutes' => $start && $end && $end > $start ? ($end - $start) / 60 : null,
                'percent' => $s['percentage'] !== null ? (float) $s['percentage'] : null,
            ];
            $devices[$id] = ['student_id' => (int) $s['student_id'], 'name' => (string) $s['student_name'], 'device' => $s['submitted_device'], 'at' => $end];
        }
        foreach (\eSpace\App\Utils\ExamFairness::tooFast($timing) as $id => $sign) {
            $out[$id]['too_fast'] = $sign;
        }
        foreach (\eSpace\App\Utils\ExamFairness::sharedDevices($devices) as $id => $others) {
            $out[$id]['shared_device'] = $others;
        }

        // signed in somewhere else during the attempt
        $studentIds = array_values(array_unique(array_map(static fn ($s) => (int) $s['student_id'], $subs)));
        $starts = array_filter(array_map(static fn ($s) => $s['started_at'], $subs));
        if ($starts) {
            $in = implode(',', array_fill(0, count($studentIds), '?'));
            $hasDevice = \eSpace\App\Support\Schema::hasColumn($db, 'login_logs', 'device_id');
            $logins = $db->prepare(
                "SELECT user_id, logged_in_at, ip_address, " . ($hasDevice ? 'device_id' : 'NULL AS device_id') . "
                   FROM login_logs WHERE role = 'student' AND user_id IN ({$in}) AND logged_in_at BETWEEN ? AND ?"
            );
            $logins->execute(array_merge($studentIds, [min($starts), max(array_map(static fn ($s) => $s['submitted_at'], $subs))]));
            $byStudent = [];
            foreach ($logins->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $byStudent[(int) $l['user_id']][] = ['at' => (int) strtotime((string) $l['logged_in_at']), 'device' => $l['device_id'], 'ip' => $l['ip_address']];
            }
            foreach ($subs as $s) {
                $list = $byStudent[(int) $s['student_id']] ?? [];
                if (!$list) {
                    continue;
                }
                $sign = \eSpace\App\Utils\ExamFairness::otherPlaces([
                    'start' => $s['started_at'] ? (int) strtotime((string) $s['started_at']) : null,
                    'end' => (int) strtotime((string) $s['submitted_at']),
                    'device' => $s['submitted_device'],
                    'ip' => $s['submitted_ip'],
                ], $list);
                if ($sign) {
                    $out[(int) $s['id']]['other_place'] = ['count' => $sign['count'], 'first_at' => date('c', $sign['first_at'])];
                }
            }
        }

        if (\eSpace\App\Support\Schema::hasTable($db, 'mark_changes')) {
            $changes = $db->prepare(
                "SELECT submission_id, old_score, new_score, changed_by_name, changed_by_role, source, changed_at
                   FROM mark_changes WHERE assignment_id = ? ORDER BY changed_at"
            );
            $changes->execute([$assignmentId]);
            foreach ($changes->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $out[(int) $c['submission_id']]['mark_changes'][] = [
                    'old' => $c['old_score'], 'new' => $c['new_score'],
                    'by' => $c['changed_by_name'] ?: ($c['source'] === 'auto-marking' ? 'Auto-marking' : 'Unknown'),
                    'at' => $c['changed_at'],
                ];
            }
        }
    }

    /**
     * Two learners' scripts side by side, for the teacher to judge an own-work sign: each typed
     * question both answered, how alike the answers are, and the plain text of both (the page
     * marks the wording they share); and the multiple-choice questions where both chose the same
     * wrong option, with what they chose, the right answer and how many others chose the same.
     * GET /teacher/assignments/{id}/integrity/compare?a=<submission id>&b=<submission id>
     */
    public function compareScripts(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $subA = (int) $this->query('a', 0);
        $subB = (int) $this->query('b', 0);
        $db = $this->getDb();

        $stmt = $db->prepare("SELECT id, teacher_id FROM assignments WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$assignmentId]);
        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
        $isOwner = $assignment && (int) $assignment['teacher_id'] === $teacherId;
        $mine = $assignment && !$isOwner ? $this->markerQuestions($assignmentId, $teacherId) : null;
        if (!$assignment || (!$isOwner && $mine === null)) {
            $this->notFound('Assessment not found');
            return;
        }
        if ($subA <= 0 || $subB <= 0 || $subA === $subB) {
            $this->validationError(['b' => 'Choose two different scripts to compare']);
            return;
        }
        // both scripts must be handed-in work on this assessment
        $stmt = $db->prepare(
            "SELECT sub.id, CONCAT(s.first_name, ' ', s.last_name) AS student_name
               FROM assignment_submissions sub JOIN students s ON s.id = sub.student_id
              WHERE sub.assignment_id = ? AND sub.id IN (?, ?) AND sub.submitted_at IS NOT NULL"
        );
        $stmt->execute([$assignmentId, $subA, $subB]);
        $who = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $who[(int) $r['id']] = $r['student_name'];
        }
        if (count($who) !== 2) {
            $this->notFound('Script not found');
            return;
        }

        $stmt = $db->prepare(
            "SELECT id, parent_question_id, question_type, question_text FROM assignment_questions
              WHERE assignment_id = ? AND deleted_at IS NULL ORDER BY display_order, id"
        );
        $stmt->execute([$assignmentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $labels = [];
        $top = 0;
        $subCount = [];
        foreach ($rows as $r) {
            if (!$r['parent_question_id']) {
                $labels[(int) $r['id']] = 'Q' . (++$top);
            }
        }
        foreach ($rows as $r) {
            if ($r['parent_question_id']) {
                $parent = (int) $r['parent_question_id'];
                $n = $subCount[$parent] = ($subCount[$parent] ?? 0) + 1;
                $labels[(int) $r['id']] = ($labels[$parent] ?? 'Q') . '(' . chr(96 + min(26, $n)) . ')';
                if ($mine !== null && in_array($parent, $mine, true)) {
                    $mine[] = (int) $r['id'];
                }
            }
        }
        $objectiveTypes = ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'];
        $plain = static fn (string $html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</div>'], [' <br', ' </p>', ' </li>', ' </div>'], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        $stmt = $db->prepare("SELECT submission_id, question_id, answer_text FROM assignment_answers WHERE submission_id IN (?, ?)");
        $stmt->execute([$subA, $subB]);
        $ans = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ans[(int) $r['question_id']][(int) $r['submission_id']] = (string) $r['answer_text'];
        }

        $typed = [];
        $objective = [];
        foreach ($rows as $r) {
            $qid = (int) $r['id'];
            $isObjective = in_array($r['question_type'], $objectiveTypes, true);
            if ($r['question_type'] === 'scenario' || ($isObjective ? $mine !== null : ($mine !== null && !in_array($qid, $mine, true)))) {
                continue;
            }
            $a = $ans[$qid][$subA] ?? '';
            $b = $ans[$qid][$subB] ?? '';
            if ($isObjective) {
                $objective[$qid] = [\eSpace\App\Utils\AnswerIntegrity::choiceKey($a), \eSpace\App\Utils\AnswerIntegrity::choiceKey($b)];
                continue;
            }
            $ta = $plain($a);
            $tb = $plain($b);
            if ($ta === '' || $tb === '') {
                continue;
            }
            $typed[] = [
                'question_id' => $qid,
                'label' => $labels[$qid] ?? 'Q',
                'question' => mb_substr($plain((string) $r['question_text']), 0, 300),
                'percent' => \eSpace\App\Utils\AnswerIntegrity::percentAlike($a, $b, (string) $r['question_text']),
                'a' => $ta,
                'b' => $tb,
            ];
        }
        usort($typed, static fn ($x, $y) => $y['percent'] <=> $x['percent']);

        // multiple-choice: the same wrong option, with the option texts and how many others chose it
        $sameWrong = [];
        if ($objective) {
            $ids = array_keys($objective);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare("SELECT id, question_id, option_text, is_correct FROM assignment_question_options WHERE question_id IN ({$in}) ORDER BY display_order, id");
            $stmt->execute($ids);
            $optText = [];
            $right = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
                $optText[(int) $o['id']] = $plain((string) $o['option_text']);
                if ((int) $o['is_correct']) {
                    $right[(int) $o['question_id']][] = (int) $o['id'];
                }
            }
            $stmt = $db->prepare(
                "SELECT ans.question_id, ans.answer_text FROM assignment_answers ans
                   JOIN assignment_submissions sub ON sub.id = ans.submission_id
                  WHERE sub.assignment_id = ? AND sub.submitted_at IS NOT NULL AND ans.question_id IN ({$in})"
            );
            $stmt->execute([$assignmentId, ...$ids]);
            $freq = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = \eSpace\App\Utils\AnswerIntegrity::choiceKey($r['answer_text']);
                if ($k !== '') {
                    $freq[(int) $r['question_id']][$k] = ($freq[(int) $r['question_id']][$k] ?? 0) + 1;
                }
            }
            $text = static fn (string $key) => implode(' + ', array_map(static fn ($id) => $optText[(int) $id] ?? '?', explode(',', $key)));
            foreach ($objective as $qid => [$ka, $kb]) {
                $rk = \eSpace\App\Utils\AnswerIntegrity::choiceKey(implode(',', $right[$qid] ?? []));
                if ($ka === '' || $rk === '' || $ka !== $kb || $ka === $rk) {
                    continue;
                }
                $sameWrong[] = [
                    'question_id' => $qid,
                    'label' => $labels[$qid] ?? 'Q',
                    'chosen' => $text($ka),
                    'correct' => $text($rk),
                    'others' => max(0, ($freq[$qid][$ka] ?? 2) - 2),
                    'answered' => array_sum($freq[$qid] ?? []),
                ];
            }
        }

        $this->success([
            'a' => ['submission_id' => $subA, 'student_name' => $who[$subA]],
            'b' => ['submission_id' => $subB, 'student_name' => $who[$subB]],
            'typed' => $typed,
            'same_wrong' => $sameWrong,
        ]);
    }

    /**
     * Marking one question across the whole class: every handed-in script's answer to that
     * question side by side, with its mark and comment - so a teacher marks question 1 for
     * everyone, then question 2, instead of one whole script at a time. Saving uses the same
     * per-question marks endpoint as the script-by-script view (saveQuestionMarks).
     * GET /teacher/assignments/{id}/marking-by-question?question_id=
     */
    public function markingByQuestion(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = (int) $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $db = $this->getDb();

        $stmt = $db->prepare("SELECT id, title, total_marks, teacher_id FROM assignments WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$assignmentId]);
        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
        $isOwner = $assignment && (int) $assignment['teacher_id'] === $teacherId;
        // a colleague sharing the marking sees only the questions they were given
        $mine = $assignment && !$isOwner ? $this->markerQuestions($assignmentId, $teacherId) : null;
        if (!$assignment || (!$isOwner && $mine === null)) {
            $this->notFound('Assessment not found');
            return;
        }

        // Handed-in scripts only - an answer still being written isn't ready to mark
        $stmt = $db->prepare(
            "SELECT sub.id, sub.status, sub.submitted_at, s.first_name, s.last_name, s.admission_number," . \eSpace\App\Utils\LearnerClass::columns() . "
               FROM assignment_submissions sub
               JOIN students s ON s.id = sub.student_id
               JOIN assignments a ON a.id = sub.assignment_id" . \eSpace\App\Utils\LearnerClass::joinSql() . "
              WHERE sub.assignment_id = ? AND sub.submitted_at IS NOT NULL
              ORDER BY s.first_name, s.last_name"
        );
        $stmt->execute([$assignmentId]);
        $scripts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $scriptIds = array_map(static fn ($r) => (int) $r['id'], $scripts);

        \eSpace\App\Utils\Practical::ensureSchema($db);
        $stmt = $db->prepare(
            "SELECT id, question_type, question_text, marks, practical_app FROM assignment_questions
              WHERE assignment_id = ? AND parent_question_id IS NULL AND deleted_at IS NULL ORDER BY display_order, id"
        );
        $stmt->execute([$assignmentId]);
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $numberOf = [];
        foreach ($questions as $i => $q) {
            $numberOf[(int) $q['id']] = $i + 1;
        }
        if (!$isOwner) {
            $questions = array_values(array_filter($questions, static fn ($q) => in_array((int) $q['id'], $mine, true)));
        }

        // Who marks which question (shared marking) - names on the question strip
        $markerNames = [];
        try {
            $stmt = $db->prepare('SELECT m.question_ids, t.first_name FROM assignment_markers m JOIN teachers t ON t.id = m.teacher_id WHERE m.assignment_id = ?');
            $stmt->execute([$assignmentId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                foreach (json_decode((string) $m['question_ids'], true) ?: [] as $qid) {
                    $markerNames[(int) $qid][] = $m['first_name'];
                }
            }
        } catch (\PDOException $e) {
            // no shared marking yet
        }

        // How far marking has got on each question
        $marked = [];
        $answered = [];
        if ($scriptIds) {
            $in = implode(',', $scriptIds);
            foreach ($db->query("SELECT question_id, COUNT(*) n FROM question_marks WHERE submission_id IN ({$in}) AND marks_awarded IS NOT NULL GROUP BY question_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $marked[(int) $r['question_id']] = (int) $r['n'];
            }
            foreach ($db->query(
                "SELECT question_id, COUNT(*) n FROM assignment_answers
                  WHERE submission_id IN ({$in})
                    AND (COALESCE(answer_text, '') <> '' OR student_attachment_path IS NOT NULL OR drawing_path IS NOT NULL OR answer_mode = 'practical')
                  GROUP BY question_id"
            )->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $answered[(int) $r['question_id']] = (int) $r['n'];
            }
        }

        $objective = ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'];
        $list = [];
        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $list[] = [
                'id' => $qid,
                'number' => $numberOf[$qid],
                'markers' => $markerNames[$qid] ?? [],
                // an ICT practical is named by its app (Utils/Practical)
                'type' => $q['practical_app'] ? $q['practical_app'] . ' practical' : $q['question_type'],
                'objective' => in_array($q['question_type'], $objective, true),
                'text' => mb_strimwidth(trim(html_entity_decode(strip_tags((string) $q['question_text']), ENT_QUOTES, 'UTF-8')), 0, 140, '…'),
                'marks' => (float) $q['marks'],
                'marked' => $marked[$qid] ?? 0,
                'answered' => $answered[$qid] ?? 0,
            ];
        }

        $detail = null;
        $questionId = (int) $this->query('question_id', 0) ?: (int) ($list[0]['id'] ?? 0);
        $question = null;
        foreach ($questions as $q) {
            if ((int) $q['id'] === $questionId) {
                $question = $q;
            }
        }

        if ($question) {
            $options = [];
            if (in_array($question['question_type'], $objective, true)) {
                $stmt = $db->prepare("SELECT id, option_text, is_correct FROM assignment_question_options WHERE question_id = ? ORDER BY display_order, id");
                $stmt->execute([$questionId]);
                $options = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            $optionText = [];
            foreach ($options as $o) {
                $optionText[(int) $o['id']] = trim(strip_tags((string) $o['option_text']));
            }

            $answers = [];
            $marks = [];
            $files = [];
            if ($scriptIds) {
                $in = implode(',', $scriptIds);
                $stmt = $db->prepare("SELECT * FROM assignment_answers WHERE question_id = ? AND submission_id IN ({$in})");
                $stmt->execute([$questionId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $answers[(int) $a['submission_id']] = $a;
                }
                $aiMarked = Schema::hasColumn($db, 'question_marks', 'ai_marked') ? 'ai_marked' : '0 AS ai_marked';
                $stmt = $db->prepare("SELECT submission_id, marks_awarded, feedback, {$aiMarked} FROM question_marks WHERE question_id = ? AND submission_id IN ({$in})");
                $stmt->execute([$questionId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    $marks[(int) $m['submission_id']] = $m;
                }
                // every file handed in for this question, so it can be opened from here (a
                // colleague sharing the marking has no script view to open)
                foreach ($answers as $sid => $a) {
                    if (!empty($a['student_attachment_path'])) {
                        $files[$sid][] = ['path' => $a['student_attachment_path'], 'name' => $a['student_attachment_original_name'] ?? basename((string) $a['student_attachment_path'])];
                    }
                }
                $stmt = $db->prepare("SELECT submission_id, file_path, original_name FROM assignment_answer_attachments WHERE question_id = ? AND submission_id IN ({$in}) ORDER BY display_order, id");
                $stmt->execute([$questionId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                    $files[(int) $f['submission_id']][] = ['path' => $f['file_path'], 'name' => $f['original_name']];
                }
            }

            $rows = [];
            foreach ($scripts as $s) {
                $sid = (int) $s['id'];
                $a = $answers[$sid] ?? null;
                $text = $a ? trim((string) ($a['answer_text'] ?? '')) : '';
                $chosen = null;
                if ($a && $question['question_type'] === 'true_false') {
                    $chosen = $text !== '' ? ucfirst(strtolower($text)) : null;
                } elseif ($a && $options) {
                    preg_match_all('/\d+/', $text, $ids);
                    $picked = array_values(array_filter(array_map(static fn ($id) => $optionText[(int) $id] ?? null, $ids[0])));
                    $chosen = $picked ? implode(' · ', $picked) : null;
                }
                $m = $marks[$sid] ?? null;
                $rows[] = [
                    'submission_id' => $sid,
                    'student' => trim($s['first_name'] . ' ' . $s['last_name']),
                    'admission_number' => $s['admission_number'],
                    'class_name' => $s['class_name'] ?? null,
                    'stream_name' => $s['stream_name'] ?? null,
                    'status' => $s['status'],
                    'answer_text' => $options || $question['question_type'] === 'true_false' ? null : html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES, 'UTF-8'),
                    'chosen' => $chosen,
                    'has_file' => $a && (!empty($a['student_attachment_path']) || ($a['answer_mode'] ?? '') === 'practical'),
                    'has_drawing' => $a && !empty($a['drawing_path']),
                    'files' => $files[$sid] ?? [],
                    'drawing' => $a && !empty($a['drawing_path']) ? $a['drawing_path'] : null,
                    'auto_mark' => $a && $a['auto_mark'] !== null ? (float) $a['auto_mark'] : null,
                    'marks_awarded' => $m && $m['marks_awarded'] !== null ? (float) $m['marks_awarded'] : null,
                    'feedback' => $m['feedback'] ?? null,
                    'ai_marked' => (int) ($m['ai_marked'] ?? 0),
                    'locked' => !$isOwner && in_array($s['status'], ['graded', 'returned'], true),
                ];
            }

            $correct = array_values(array_map(static fn ($o) => trim(strip_tags((string) $o['option_text'])), array_filter($options, static fn ($o) => (int) $o['is_correct'] === 1)));
            $detail = [
                'id' => $questionId,
                'type' => $question['question_type'],
                'html' => $question['question_text'],
                'marks' => (float) $question['marks'],
                'correct' => $question['question_type'] === 'true_false' ? null : $correct,
                'guides' => $this->markingGuides($db, $questionId),
                'rows' => $rows,
            ];
        }

        $owner = null;
        if (!$isOwner) {
            $stmt = $db->prepare('SELECT first_name, last_name FROM teachers WHERE id = ?');
            $stmt->execute([(int) $assignment['teacher_id']]);
            $o = $stmt->fetch(PDO::FETCH_ASSOC);
            $owner = $o ? trim($o['first_name'] . ' ' . $o['last_name']) : null;
        }

        $this->success([
            'assignment' => ['id' => (int) $assignment['id'], 'title' => $assignment['title'], 'total_marks' => (float) $assignment['total_marks']],
            'role' => $isOwner ? 'owner' : 'marker',
            'owner' => $owner,
            'questions' => $list,
            'scripts' => count($scripts),
            'question' => $detail,
            // the owner's view of the totals: every script's marks added up so far
            'progress' => $isOwner ? $this->scriptProgress($assignmentId) : null,
        ]);
    }

    /**
     * A spoken note on a script - recorded in the browser, up to two minutes. Replaces any note
     * already there; the student hears it with their returned script.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/voice-feedback  (multipart: audio, seconds)
     */
    public function saveVoiceFeedback(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $submissionId = (int) $this->routeParam('submissionId');
        $submission = $this->verifySubmissionOwnership($submissionId, (int) $this->getTeacherId());
        if (!$submission) {
            $this->forbidden('You do not have permission to mark this submission');
            return;
        }

        $file = $_FILES['audio'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $this->error('The recording did not arrive - try again.', 400);
            return;
        }
        if ($file['size'] > 6 * 1024 * 1024) {
            $this->error('That recording is too long - keep voice notes under two minutes.', 400);
            return;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        $ext = match (true) {
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a'), str_contains($mime, 'aac') => 'm4a',
            str_contains($mime, 'mpeg') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            default => null,
        };
        if ($ext === null) {
            $this->error('That is not an audio recording.', 400);
            return;
        }

        $dir = __DIR__ . '/../../../public/uploads/voice-feedback/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->serverError('Could not store the recording');
            return;
        }
        $name = $submissionId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
            $this->serverError('Could not store the recording');
            return;
        }

        $old = $submission['voice_feedback_path'] ?? null;
        $seconds = max(1, min(600, (int) ($this->input()['seconds'] ?? $_POST['seconds'] ?? 0)));
        $path = '/uploads/voice-feedback/' . $name;
        $this->getDb()->prepare("UPDATE assignment_submissions SET voice_feedback_path = ?, voice_feedback_seconds = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$path, $seconds, $submissionId]);
        if ($old && str_starts_with($old, '/uploads/voice-feedback/')) {
            @unlink(__DIR__ . '/../../../public' . $old);
        }

        $this->success(['voice_feedback_path' => $path, 'voice_feedback_seconds' => $seconds], 'Voice note saved');
    }

    /**
     * DELETE /teacher/assignments/{id}/submissions/{submissionId}/voice-feedback
     */
    public function deleteVoiceFeedback(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $submissionId = (int) $this->routeParam('submissionId');
        $submission = $this->verifySubmissionOwnership($submissionId, (int) $this->getTeacherId());
        if (!$submission) {
            $this->forbidden('You do not have permission to mark this submission');
            return;
        }
        $old = $submission['voice_feedback_path'] ?? null;
        $this->getDb()->prepare("UPDATE assignment_submissions SET voice_feedback_path = NULL, voice_feedback_seconds = NULL, updated_at = NOW() WHERE id = ?")
            ->execute([$submissionId]);
        if ($old && str_starts_with($old, '/uploads/voice-feedback/')) {
            @unlink(__DIR__ . '/../../../public' . $old);
        }
        $this->success([], 'Voice note removed');
    }
}
