-- 178: HODs can be allowed to see report cards too (the learners of their department), turned on
-- from the Reports page beside Students / Teachers / Parents (migration 160). Starts off.
-- Safe to run again.
ALTER TABLE `school_settings`
  ADD COLUMN IF NOT EXISTS `report_cards_hods` TINYINT(1) NOT NULL DEFAULT 0;
