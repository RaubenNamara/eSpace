-- 195: parents by WhatsApp, and the term report.
-- last_whatsapp_at: when the super admin last opened this parent's weekly message in WhatsApp.
-- not_on_whatsapp: the number turned out not to be on WhatsApp, so it is not offered again.
-- report_term_id / report_sent_at: the last term whose report card was sent (email or WhatsApp).
-- Safe to run again.
ALTER TABLE `parent_links`
  ADD COLUMN IF NOT EXISTS `last_whatsapp_at` DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `not_on_whatsapp` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `report_term_id` INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `report_sent_at` DATETIME NULL;
