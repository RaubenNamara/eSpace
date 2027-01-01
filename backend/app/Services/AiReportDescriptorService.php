<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use RuntimeException;

/**
 * Writes report-card descriptors with the AI (AiEngine: our own first)
 *
 * A sibling to AiExplanationService (AI Tutor), not an extension of it - that service is
 * scoped specifically to AI Tutor's paragraph-narration use case. This one writes the
 * descriptor/remark column on a report card: one short, formal comment per subject, referencing
 * the specific assessed items (assignment titles) behind that subject's grade.
 */
class AiReportDescriptorService
{
    private const SYSTEM_INSTRUCTION = 'You are an experienced secondary-school teacher writing report-card '
        . 'comments. You will be given a numbered list of subjects a student took this term, each with their '
        . 'computed grade and the individual assessed items (title and percentage) behind it. For EACH subject, '
        . 'write ONE concise, formal report-card comment (1 to 2 sentences, about 15 to 30 words) evaluating the '
        . "student's performance, referencing specific assessed work by title where it reads naturally, in an "
        . 'encouraging but honest teacher tone suitable for a printed report. Return a JSON array of strings, one '
        . 'comment per subject, in the exact same order as the input.';

    private const SUMMARY_SYSTEM_INSTRUCTION = 'You are writing the two summary comments on a student\'s printed '
        . 'term report card, based only on their overall computed performance for the term (not any single '
        . 'subject). You will be given the student\'s first name, total points, overall average weight (1-5 '
        . 'scale), overall performance level, and the list of subjects they were graded in with their individual '
        . 'grades. Write TWO comments: (1) "class_teacher_comment" - in the voice of their class teacher who '
        . 'knows them day-to-day: warm and personal, may reference specific subjects where they did well or need '
        . 'support, 15 to 30 words. (2) "head_teacher_comment" - in the voice of the head teacher: more formal, '
        . 'focused on overall standing and effort, forward-looking and encouraging, 15 to 30 words. Return a JSON '
        . 'object with exactly those two keys.';

    public function isConfigured(): bool
    {
        return AiEngine::isConfigured();
    }

    /**
     * @param array<int, array{subject_name: string, grade: string, performance_level: string, avg_weight: float, items: array<int, array{title: string, percentage: float}>}> $subjects
     * @return string[] One descriptor per subject, same order, same length as $subjects.
     */
    public function generateDescriptors(array $subjects): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Report card descriptors are not configured yet.');
        }

        if (empty($subjects)) {
            throw new RuntimeException('No graded subjects to describe.');
        }

        $lines = [];
        foreach ($subjects as $i => $subject) {
            $lines[] = ($i + 1) . '. Subject: ' . $subject['subject_name']
                . ' | Grade: ' . $subject['grade'] . ' (' . $subject['performance_level']
                . ', avg ' . $subject['avg_weight'] . '/5)';
            foreach ($subject['items'] as $item) {
                $lines[] = '   - ' . $item['title'] . ': ' . round($item['percentage'], 1) . '%';
            }
        }

        $userPrompt = implode("\n", $lines);

        $text = AiEngine::ask([
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'systemInstruction' => [
                'parts' => [['text' => self::SYSTEM_INSTRUCTION]],
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 4000,
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'ARRAY',
                    'minItems' => count($subjects),
                    'maxItems' => count($subjects),
                    'items' => ['type' => 'STRING'],
                ],
            ],
        ], 'careful', 90);
        $descriptors = is_string($text) ? json_decode($text, true) : null;

        if (!is_array($descriptors) || count($descriptors) !== count($subjects)) {
            throw new RuntimeException('Could not generate report card descriptors. Please try again.');
        }

        return array_map(fn($d) => trim((string) $d), $descriptors);
    }

    /**
     * @param array{student_first_name: string, total_points: int, overall_avg_weight: float, performance_level: ?string, subjects: array<int, array{subject_name: string, grade: string, performance_level: string}>} $context
     * @return array{class_teacher_comment: string, head_teacher_comment: string}
     */
    public function generateSummaryComments(array $context): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Report card comments are not configured yet.');
        }

        $lines = [
            'Student: ' . $context['student_first_name'],
            'Total Points: ' . $context['total_points'],
            'Overall Average Weight: ' . $context['overall_avg_weight'] . '/5',
            'Overall Performance Level: ' . ($context['performance_level'] ?? 'N/A'),
            'Subjects:',
        ];
        foreach ($context['subjects'] as $subject) {
            $lines[] = '- ' . $subject['subject_name'] . ': Grade ' . $subject['grade'] . ' (' . $subject['performance_level'] . ')';
        }
        $userPrompt = implode("\n", $lines);

        $text = AiEngine::ask([
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'systemInstruction' => [
                'parts' => [['text' => self::SUMMARY_SYSTEM_INSTRUCTION]],
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 1000,
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'class_teacher_comment' => ['type' => 'STRING'],
                        'head_teacher_comment' => ['type' => 'STRING'],
                    ],
                    'required' => ['class_teacher_comment', 'head_teacher_comment'],
                ],
            ],
        ], 'careful', 60);
        $result = is_string($text) ? json_decode($text, true) : null;

        if (!is_array($result) || empty($result['class_teacher_comment']) || empty($result['head_teacher_comment'])) {
            throw new RuntimeException('Could not generate report card comments. Please try again.');
        }

        return [
            'class_teacher_comment' => trim((string) $result['class_teacher_comment']),
            'head_teacher_comment' => trim((string) $result['head_teacher_comment']),
        ];
    }
}
