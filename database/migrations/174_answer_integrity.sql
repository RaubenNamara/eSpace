-- Own work checks on assessments (Utils\AnswerIntegrity):
--  - assignments.no_paste: the teacher's "No pasting" switch - typed answer boxes refuse pastes.
--  - assignment_answers.typing_stats: how a typed answer got into the box (JSON: characters typed,
--    characters pasted, largest single paste, number of pastes, seconds spent writing, times the
--    learner left the page), shown to the teacher when marking.
-- The app adds these itself the first time they are needed; running this is still the clean way.
-- Safe to run again.
ALTER TABLE assignments ADD COLUMN IF NOT EXISTS no_paste TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE assignment_answers ADD COLUMN IF NOT EXISTS typing_stats TEXT NULL DEFAULT NULL;
