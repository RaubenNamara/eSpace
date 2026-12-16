-- Virtual Lab experiments are no longer tied to a term: a class is given an experiment once and
-- it stays there across terms. New publications carry no term_id; a student's mark is put on the
-- term they handed the work in (VirtualLabService::gradeAttempt). Older rows keep their term as a
-- record only. Also done by itself on first publish (VirtualLabService::ensureTermOptional).
ALTER TABLE virtual_lab_assignments MODIFY term_id INT UNSIGNED NULL;
