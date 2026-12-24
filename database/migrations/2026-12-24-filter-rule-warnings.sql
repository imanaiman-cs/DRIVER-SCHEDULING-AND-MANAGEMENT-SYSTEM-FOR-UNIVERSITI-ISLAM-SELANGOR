-- Adds filter_rule.type (filter | warning) and the welfare duty warning of Recommend Driver (UC009).
-- A 'warning' rule never removes the driver; it only shows a warning beside the name.
-- Safe to run more than once:   mysql -uroot dsms_db < database/migrations/2026-12-24-filter-rule-warnings.sql
-- (ADD COLUMN IF NOT EXISTS needs MariaDB 10.0+; on MySQL run the ALTER once.)
ALTER TABLE `filter_rule`
  ADD COLUMN IF NOT EXISTS `type` ENUM('filter','warning') NOT NULL DEFAULT 'filter'
  COMMENT 'filter: TRUE removes the driver; warning: TRUE only shows a warning, the driver stays' AFTER `rule_name`;

INSERT INTO filter_rule (rule_code, rule_name, type, fact, operator, value, sequence_no, is_active, description)
SELECT 'ON_WELFARE_DUTY', 'On welfare duty', 'warning', 'on_welfare_duty', '=', 'true', 6, 1,
       'Warn when any part of the task overlaps the welfare duty of the driver (24 hours, 12:00 am to 12:00 am)'
WHERE NOT EXISTS (SELECT 1 FROM filter_rule WHERE rule_code = 'ON_WELFARE_DUTY');
