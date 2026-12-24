-- Adds filter_rule.type (filter | warning) and the two welfare duty warnings of Recommend Driver (UC009).
-- A 'warning' rule never removes the driver; it only shows a warning beside the name.
-- Safe to run more than once:   mysql -uroot dsms_db < database/migrations/2026-12-24-filter-rule-warnings.sql
-- (MariaDB / MySQL 8 with XAMPP: ADD COLUMN IF NOT EXISTS needs MariaDB 10.0+; on MySQL run the ALTER once.)
ALTER TABLE `filter_rule`
  ADD COLUMN IF NOT EXISTS `type` ENUM('filter','warning') NOT NULL DEFAULT 'filter'
  COMMENT 'filter: TRUE removes the driver; warning: TRUE only shows a warning, the driver stays' AFTER `rule_name`;

INSERT INTO filter_rule (rule_code, rule_name, type, fact, operator, value, sequence_no, is_active, description)
SELECT * FROM (
  SELECT 'ON_WELFARE_DUTY' AS rule_code, 'On welfare duty' AS rule_name, 'warning' AS type, 'on_welfare_duty' AS fact, '=' AS operator, 'true' AS value, 6 AS sequence_no, 1 AS is_active,
         'Warn when any part of the task overlaps the welfare duty of the driver (24 hours, 12:00 am to 12:00 am)' AS description
  UNION ALL
  SELECT 'JUST_FINISHED_WELFARE_DUTY', 'Just finished welfare duty', 'warning', 'just_finished_welfare_duty', '=', 'true', 7, 1,
         'Warn when the task starts on the calendar day after the welfare duty of the driver'
) AS w
WHERE NOT EXISTS (SELECT 1 FROM filter_rule f WHERE f.rule_code = w.rule_code);
