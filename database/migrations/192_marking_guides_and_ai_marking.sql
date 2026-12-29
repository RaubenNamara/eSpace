-- 192: a marking guide on each question (and each part of a scenario), written by the teacher when
-- setting the assessment (optional), and marking against it by the AI once the teacher allows it.
--   assignment_questions.marking_guide  what earns the marks; for teachers only, never sent to learners
--   assignments.ai_marking              1 = the teacher who set it allows the AI to mark it (off by default)
--   question_marks.ai_marked            1 = this mark was given by the AI and not yet changed or confirmed
--                                       by a teacher, 2 = the same, and the AI was not sure of it, 0 = a teacher's
-- Safe to run again.
ALTER TABLE `assignment_questions`
  ADD COLUMN IF NOT EXISTS `marking_guide` TEXT NULL DEFAULT NULL;
ALTER TABLE `assignments`
  ADD COLUMN IF NOT EXISTS `ai_marking` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `question_marks`
  ADD COLUMN IF NOT EXISTS `ai_marked` TINYINT(1) NOT NULL DEFAULT 0;
