-- Edit history of task reports (shown under the Task Report on the driver's and the admin's task page).
-- The system creates this table by itself the first time it is needed; run this file only if the database user
-- may not CREATE tables:   sudo mysql dsms_db < database/migrations/2026-12-01-task-report-change.sql
-- It does not change or delete any data, and it is safe to run more than once.
CREATE TABLE IF NOT EXISTS `task_report_change` (
  `change_id` INT NOT NULL AUTO_INCREMENT,
  `report_id` INT NOT NULL,
  `changed_by` INT DEFAULT NULL,
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `changes` TEXT NOT NULL COMMENT 'JSON: {field: [old, new]}',
  PRIMARY KEY (`change_id`),
  KEY `idx_report_change_report` (`report_id`,`changed_at`),
  CONSTRAINT `fk_report_change_report` FOREIGN KEY (`report_id`) REFERENCES `task_report` (`report_id`),
  CONSTRAINT `fk_report_change_user` FOREIGN KEY (`changed_by`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
