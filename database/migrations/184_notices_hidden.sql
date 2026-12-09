-- Noticeboard: a notice can be hidden (and shown again) by its author or an admin without
-- removing it. Hidden notices are left out for everyone else and off the dashboard tickers.
-- Also added on first use (NoticeController::ensureSchema), so running this by hand is optional.
ALTER TABLE `notices` ADD COLUMN `hidden` TINYINT(1) NOT NULL DEFAULT 0 AFTER `pinned`;
