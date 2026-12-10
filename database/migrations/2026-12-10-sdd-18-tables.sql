-- Brings an existing dsms_db to the 18 tables of the latest SRS/SDD (Data Dictionary, Section 3.2).
--   sudo mysql dsms_db < database/migrations/2026-12-10-sdd-18-tables.sql
-- Safe to run more than once (idempotent). No request, task or user is deleted.
--
-- driver   : start_date renamed join_date; new driver_category
-- request  : new pickup_location_id, pickup_location_other, document_type, is_outstation; supporting_doc renamed document_path
--            (waiting_location is kept: it holds the pickup name as text so the existing pages, e-mails and driver messages still read it)
-- task     : new vendor_bus_id (FK); vehicle_id and driver_id already allow NULL
-- new      : vendor, pickup_location, vendor_bus, filter_rule (the rule engine of UC009 stage 1)

DELIMITER //
DROP PROCEDURE IF EXISTS dsms_add_column//
CREATE PROCEDURE dsms_add_column(IN t VARCHAR(64), IN c VARCHAR(64), IN ddl TEXT)
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) = 0 THEN
    SET @s = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', ddl);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END//
DROP PROCEDURE IF EXISTS dsms_rename_column//
CREATE PROCEDURE dsms_rename_column(IN t VARCHAR(64), IN oldc VARCHAR(64), IN newc VARCHAR(64), IN ddl TEXT)
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = oldc) = 1
     AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = newc) = 0 THEN
    SET @s = CONCAT('ALTER TABLE `', t, '` CHANGE COLUMN `', oldc, '` `', newc, '` ', ddl);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END//
DELIMITER ;

-- New tables (vendor comes first: vendor_bus refers to it)
CREATE TABLE IF NOT EXISTS `vendor` (
  `vendor_id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `location` VARCHAR(150) NOT NULL,
  `phone_no` VARCHAR(30) NOT NULL,
  PRIMARY KEY (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pickup_location` (
  `pickup_location_id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' COMMENT 'deactivated, never deleted',
  PRIMARY KEY (`pickup_location_id`),
  UNIQUE KEY `uq_pickup_location_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vendor_bus` (
  `vendor_bus_id` INT NOT NULL AUTO_INCREMENT,
  `vendor_id` INT NOT NULL,
  `plate_no` VARCHAR(15) NOT NULL,
  `grant_copy_path` VARCHAR(255) NOT NULL COMMENT 'PDF, JPG or PNG, up to 5 MB',
  `permit_copy_path` VARCHAR(255) NOT NULL COMMENT 'PDF, JPG or PNG, up to 5 MB',
  `driver_name` VARCHAR(120) NOT NULL,
  `driver_ic` VARCHAR(20) NOT NULL,
  `driver_phone` VARCHAR(30) NOT NULL,
  `licence_copy_path` VARCHAR(255) NOT NULL COMMENT 'PDF, JPG or PNG, up to 5 MB',
  PRIMARY KEY (`vendor_bus_id`),
  KEY `idx_vendor_bus_vendor` (`vendor_id`),
  CONSTRAINT `fk_vendor_bus_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- (an earlier draft table of the rule engine is replaced)
DROP TABLE IF EXISTS `recommendation_rule`;
CREATE TABLE IF NOT EXISTS `filter_rule` (
  `rule_id` INT NOT NULL AUTO_INCREMENT,
  `rule_code` VARCHAR(30) NOT NULL COMMENT 'e.g. R01_ACTIVE',
  `rule_name` VARCHAR(100) NOT NULL,
  `fact` VARCHAR(50) NOT NULL COMMENT 'must be one of FactBuilder::FACTS',
  `operator` VARCHAR(10) NOT NULL COMMENT 'one of =, !=, <, <=, >, >=, IN, NOT IN',
  `value` VARCHAR(100) NOT NULL COMMENT 'compared value: text, number, list (a,b) or true/false',
  `sequence_no` TINYINT NOT NULL COMMENT 'order of execution',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `description` VARCHAR(255) DEFAULT NULL COMMENT 'when the condition is TRUE the driver is REMOVED',
  PRIMARY KEY (`rule_id`),
  UNIQUE KEY `uq_filter_rule_code` (`rule_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- driver
CALL dsms_rename_column('driver', 'start_date', 'join_date', "DATE NOT NULL COMMENT 'date the driver joined UIS, used to count years of experience'");
CALL dsms_add_column('driver', 'driver_category', "ENUM('Carpool','Management') NOT NULL DEFAULT 'Carpool' COMMENT 'Management drivers serve top management only'");

-- request
CALL dsms_add_column('request', 'pickup_location_id', "INT DEFAULT NULL COMMENT 'empty when the user selects Others'");
CALL dsms_add_column('request', 'pickup_location_other', "VARCHAR(150) DEFAULT NULL COMMENT 'typed by the user when Others is selected'");
CALL dsms_add_column('request', 'document_type', "ENUM('Minuted Invitation Letter','Minuted Instruction','Meeting Minutes','Working Paper with Budget') DEFAULT NULL COMMENT 'empty for Personal requests'");
CALL dsms_add_column('request', 'is_outstation', "TINYINT NOT NULL DEFAULT 0 COMMENT '1 when the return date is later than the departure date'");
CALL dsms_rename_column('request', 'supporting_doc', 'document_path', "VARCHAR(255) DEFAULT NULL COMMENT 'PDF, JPG or PNG, up to 5 MB; empty for Personal requests'");
UPDATE request SET is_outstation = (DATE(return_datetime) > DATE(depart_datetime));

-- task
CALL dsms_add_column('task', 'vendor_bus_id', "INT DEFAULT NULL COMMENT 'empty unless the task uses a vendor bus'");

DROP PROCEDURE IF EXISTS dsms_add_fk;
DELIMITER //
CREATE PROCEDURE dsms_add_fk(IN t VARCHAR(64), IN fk VARCHAR(64), IN ddl TEXT)
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = t AND CONSTRAINT_NAME = fk) = 0 THEN
    SET @s = CONCAT('ALTER TABLE `', t, '` ADD CONSTRAINT `', fk, '` ', ddl);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END//
DELIMITER ;
CALL dsms_add_fk('request', 'fk_request_pickup_location', 'FOREIGN KEY (`pickup_location_id`) REFERENCES `pickup_location` (`pickup_location_id`)');
CALL dsms_add_fk('task', 'fk_task_vendor_bus', 'FOREIGN KEY (`vendor_bus_id`) REFERENCES `vendor_bus` (`vendor_bus_id`)');

-- Starter pickup locations (only when the table is empty)
INSERT INTO pickup_location (name, status)
SELECT * FROM (SELECT 'Main entrance, Block A (Canselori)' AS name, 'Active' AS status
               UNION ALL SELECT 'Vehicle yard', 'Active' UNION ALL SELECT 'Library', 'Active' UNION ALL SELECT 'Student Affairs Division', 'Active') x
WHERE NOT EXISTS (SELECT 1 FROM pickup_location);
-- Pickup names already typed in older requests become pickup locations too, and the old requests point to them
INSERT IGNORE INTO pickup_location (name, status) SELECT DISTINCT waiting_location, 'Active' FROM request WHERE waiting_location <> '';
UPDATE request r JOIN pickup_location p ON p.name = r.waiting_location SET r.pickup_location_id = p.pickup_location_id WHERE r.pickup_location_id IS NULL;

-- UC009 stage 1 rules (only when the table is empty)
INSERT INTO filter_rule (rule_code, rule_name, fact, operator, value, sequence_no, is_active, description)
SELECT * FROM (
  SELECT 'R01_ACTIVE' c, 'Active account' n, 'driver.status' f, '!=' o, 'Active' v, 1 s, 1 a, 'Remove the driver whose account is not Active' d
  UNION ALL SELECT 'R02_LICENCE', 'Required licence', 'has_required_licence', '=', 'false', 2, 1, 'Remove the driver who does not hold the licence class the vehicle needs'
  UNION ALL SELECT 'R03_MANAGEMENT', 'Not a Management driver', 'driver.driver_category', '=', 'Management', 3, 1, 'Remove Management drivers (chosen only through Select Management Driver)'
  UNION ALL SELECT 'R04_LEAVE', 'No approved leave', 'on_approved_leave', '=', 'true', 4, 1, 'Remove the driver with an approved schedule change (leave) on the trip date'
  UNION ALL SELECT 'R05_OVERLAP', 'No overlapping task', 'has_overlap', '=', 'true', 5, 1, 'Remove the driver with a task where start1 < end2 AND start2 < end1'
) x WHERE NOT EXISTS (SELECT 1 FROM filter_rule);

DROP PROCEDURE IF EXISTS dsms_add_column;
DROP PROCEDURE IF EXISTS dsms_rename_column;
DROP PROCEDURE IF EXISTS dsms_add_fk;
