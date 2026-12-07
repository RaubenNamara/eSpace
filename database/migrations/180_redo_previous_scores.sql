-- Redo for learners who failed (Teacher\MarkingController::redoForLearners): the mark of each
-- attempt that was cleared for a redo is kept here, so the teacher still sees "1st try: 4/20" after
-- the learner starts again. JSON list, oldest first: [{"score":4,"total":20,"at":"2026-12-07 10:00:00"}]
-- The app adds this itself the first time it is needed. Safe to run again.
ALTER TABLE assignment_redo_grants ADD COLUMN IF NOT EXISTS previous_scores TEXT NULL DEFAULT NULL;
