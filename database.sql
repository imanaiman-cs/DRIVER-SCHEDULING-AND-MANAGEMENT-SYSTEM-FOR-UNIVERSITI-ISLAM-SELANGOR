-- ============================================================
-- UIS Driver Scheduling and Management System (DSMS)
-- database.sql  -  dsms_db, the 18 tables of the SDD (Section 3, Table 3.1 and the data dictionary
-- in Section 3.2), plus demo data.
--
-- Import it with phpMyAdmin (Import) or:   mysql -uroot < database.sql
-- It DROPS and re-creates the database dsms_db.
-- Demo passwords are listed in LOGIN_ACCOUNTS.txt (stored as bcrypt hashes).
-- Demo dates are relative to the day of the import.
--
-- All tables use InnoDB (foreign keys, transactions) and utf8mb4. Records are never deleted: accounts,
-- vehicles and departments are made Inactive. Verification codes are kept in the server session, not here.
-- ============================================================

DROP DATABASE IF EXISTS dsms_db;
CREATE DATABASE dsms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dsms_db;
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '+08:00';

-- Table 3.2
CREATE TABLE `department` (
  `department_id` INT NOT NULL AUTO_INCREMENT,
  `department_name` VARCHAR(150) NOT NULL,
  `parent_department_id` INT DEFAULT NULL COMMENT 'the department this department reports to; empty for top management',
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`department_id`),
  UNIQUE KEY `uq_department_name` (`department_name`),
  KEY `idx_department_parent` (`parent_department_id`),
  CONSTRAINT `fk_department_parent` FOREIGN KEY (`parent_department_id`) REFERENCES `department` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.3
CREATE TABLE `user` (
  `user_id` INT NOT NULL AUTO_INCREMENT,
  `staff_id` VARCHAR(20) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL COMMENT 'must end with the UIS email domain',
  `phone_no` VARCHAR(20) NOT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL COMMENT 'bcrypt',
  `department_id` INT NOT NULL,
  `role` ENUM('Staff','Head of Department','Administrative Assistant','Head of Admin','Driver') NOT NULL DEFAULT 'Staff',
  `pending_role` ENUM('Head of Department') DEFAULT NULL COMMENT 'Head of Department role waiting for confirmation',
  `failed_attempts` TINYINT NOT NULL DEFAULT 0,
  `locked_until` DATETIME DEFAULT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_user_staff_id` (`staff_id`),
  UNIQUE KEY `uq_user_email` (`email`),
  KEY `idx_user_department` (`department_id`,`role`,`status`),
  CONSTRAINT `fk_user_department` FOREIGN KEY (`department_id`) REFERENCES `department` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.4
CREATE TABLE `driver` (
  `driver_id` INT NOT NULL COMMENT 'user ID of the driver',
  `join_date` DATE NOT NULL COMMENT 'date the driver joined UIS, used to count years of experience',
  `driver_category` ENUM('Carpool','Management') NOT NULL DEFAULT 'Carpool' COMMENT 'Management drivers are excluded from normal recommendation; chosen via Select Management Driver',
  PRIMARY KEY (`driver_id`),
  CONSTRAINT `fk_driver_user` FOREIGN KEY (`driver_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.5
CREATE TABLE `driver_licence` (
  `driver_id` INT NOT NULL,
  `licence_class` ENUM('D','GDL','PSV') NOT NULL,
  `licence_expiry` DATE NOT NULL,
  PRIMARY KEY (`driver_id`,`licence_class`),
  CONSTRAINT `fk_licence_driver` FOREIGN KEY (`driver_id`) REFERENCES `driver` (`driver_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.6
CREATE TABLE `vehicle` (
  `vehicle_id` INT NOT NULL AUTO_INCREMENT,
  `plate_no` VARCHAR(15) NOT NULL,
  `type` ENUM('Car','MPV','Van','Bus','Lorry') NOT NULL,
  `brand` VARCHAR(50) NOT NULL,
  `model` VARCHAR(50) NOT NULL,
  `fuel_type` ENUM('Petrol','Diesel') NOT NULL,
  `capacity` SMALLINT NOT NULL,
  `licence_required` ENUM('D','GDL','PSV') NOT NULL,
  `current_mileage` INT NOT NULL DEFAULT 0,
  `fuel_level` ENUM('Full','3/4','1/2','1/4','Empty') NOT NULL DEFAULT 'Full',
  `status` ENUM('Active','Under Maintenance','Inactive') NOT NULL DEFAULT 'Active',
  `photo` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`vehicle_id`),
  UNIQUE KEY `uq_vehicle_plate` (`plate_no`),
  KEY `idx_vehicle_type` (`type`,`status`),
  CONSTRAINT `chk_vehicle_capacity` CHECK (`capacity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.16 vendor, 3.17 pickup_location, 3.18 vendor_bus
CREATE TABLE `vendor` (
  `vendor_id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `location` VARCHAR(150) NOT NULL,
  `phone_no` VARCHAR(30) NOT NULL,
  PRIMARY KEY (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pickup_location` (
  `pickup_location_id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' COMMENT 'deactivated, never deleted',
  PRIMARY KEY (`pickup_location_id`),
  UNIQUE KEY `uq_pickup_location_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vendor_bus` (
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

-- Rule engine of UC009 stage 1: each row is a rule (fact, operator, value); TRUE removes the driver. Run by RuleEngine in sequence_no order
CREATE TABLE `filter_rule` (
  `rule_id` INT NOT NULL AUTO_INCREMENT,
  `rule_code` VARCHAR(30) NOT NULL COMMENT 'e.g. R01_ACTIVE',
  `rule_name` VARCHAR(100) NOT NULL,
  `type` ENUM('filter','warning') NOT NULL DEFAULT 'filter' COMMENT 'filter: TRUE removes the driver; warning: TRUE only shows a warning, the driver stays',
  `fact` VARCHAR(50) NOT NULL COMMENT 'must be one of FactBuilder::FACTS',
  `operator` VARCHAR(10) NOT NULL COMMENT 'one of =, !=, <, <=, >, >=, IN, NOT IN',
  `value` VARCHAR(100) NOT NULL COMMENT 'compared value: text, number, list (a,b) or true/false',
  `sequence_no` TINYINT NOT NULL COMMENT 'order of execution',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `description` VARCHAR(255) DEFAULT NULL COMMENT 'when the condition is TRUE the driver is REMOVED',
  PRIMARY KEY (`rule_id`),
  UNIQUE KEY `uq_filter_rule_code` (`rule_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.7
CREATE TABLE `request` (
  `request_id` INT NOT NULL AUTO_INCREMENT,
  `requester_id` INT NOT NULL,
  `department_id` INT NOT NULL COMMENT 'department of the requester at the time of the request',
  `vehicle_type` ENUM('Car','MPV','Van','Bus','Lorry') NOT NULL,
  `quantity` TINYINT NOT NULL DEFAULT 1,
  `driver_option` ENUM('With Driver','Pay and Claim','Self Drive') NOT NULL DEFAULT 'With Driver',
  `purpose_type` ENUM('Official','Unofficial','Personal') NOT NULL,
  `purpose` VARCHAR(255) NOT NULL,
  `destination` VARCHAR(255) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `dest_lat` DECIMAL(9,6) DEFAULT NULL COMMENT 'pin of the destination (New Request map), for the driver''s navigation',
  `dest_lng` DECIMAL(9,6) DEFAULT NULL,
  `pickup_location_id` INT DEFAULT NULL COMMENT 'empty when the user selects Others',
  `pickup_location_other` VARCHAR(150) DEFAULT NULL COMMENT 'typed by the user when Others is selected',
  `officer_name` VARCHAR(120) DEFAULT NULL COMMENT 'person in charge for the trip; defaults to requester if blank',
  `officer_phone` VARCHAR(30) DEFAULT NULL,
  `depart_datetime` DATETIME NOT NULL,
  `return_datetime` DATETIME NOT NULL,
  `no_of_passengers` SMALLINT NOT NULL,
  `document_type` ENUM('Minuted Invitation Letter','Minuted Instruction','Meeting Minutes','Working Paper with Budget') DEFAULT NULL COMMENT 'empty for Personal requests',
  `document_path` VARCHAR(255) DEFAULT NULL COMMENT 'PDF, JPG or PNG, up to 5 MB; empty for Personal requests',
  `distance_km` DECIMAL(7,1) DEFAULT NULL,
  `charge` DECIMAL(8,2) DEFAULT NULL,
  `is_urgent` TINYINT NOT NULL DEFAULT 0 COMMENT '1 when departure date is less than 2 days after submission date',
  `is_outstation` TINYINT NOT NULL DEFAULT 0 COMMENT '1 when the return date is later than the departure date',
  `status` ENUM('Pending','Approved by HoD','Driver Assigned','Approved','Rejected','Cancelled','Lapsed','Completed') NOT NULL DEFAULT 'Pending',
  `date_submitted` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reminder_sent` TINYINT NOT NULL DEFAULT 0,
  `hod_id` INT DEFAULT NULL,
  `hod_approved_date` DATETIME DEFAULT NULL,
  `hoa_id` INT DEFAULT NULL,
  `hoa_approved_date` DATETIME DEFAULT NULL,
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `rejected_date` DATETIME DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `cancelled_by` INT DEFAULT NULL,
  `cancelled_date` DATETIME DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  KEY `idx_request_requester` (`requester_id`),
  KEY `idx_request_department` (`department_id`,`status`),
  KEY `idx_request_status` (`status`,`date_submitted`),
  KEY `idx_request_period` (`depart_datetime`,`return_datetime`),
  CONSTRAINT `fk_request_requester` FOREIGN KEY (`requester_id`) REFERENCES `user` (`user_id`),
  CONSTRAINT `fk_request_department` FOREIGN KEY (`department_id`) REFERENCES `department` (`department_id`),
  CONSTRAINT `fk_request_pickup_location` FOREIGN KEY (`pickup_location_id`) REFERENCES `pickup_location` (`pickup_location_id`),
  CONSTRAINT `fk_request_hod` FOREIGN KEY (`hod_id`) REFERENCES `user` (`user_id`),
  CONSTRAINT `fk_request_hoa` FOREIGN KEY (`hoa_id`) REFERENCES `user` (`user_id`),
  CONSTRAINT `fk_request_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `user` (`user_id`),
  CONSTRAINT `chk_request_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_request_passengers` CHECK (`no_of_passengers` > 0),
  CONSTRAINT `chk_request_return` CHECK (`return_datetime` > `depart_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.8
CREATE TABLE `welfare_duty` (
  `duty_id` INT NOT NULL AUTO_INCREMENT,
  `week_start_date` DATE NOT NULL COMMENT 'Monday of the week',
  `status` ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected') NOT NULL DEFAULT 'Waiting for Driver',
  `created_by` INT NOT NULL,
  PRIMARY KEY (`duty_id`),
  UNIQUE KEY `uq_welfare_week` (`week_start_date`),
  CONSTRAINT `fk_welfare_created_by` FOREIGN KEY (`created_by`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.9
CREATE TABLE `task` (
  `task_id` INT NOT NULL AUTO_INCREMENT,
  `task_source` ENUM('Request','Internal','Welfare Duty') NOT NULL,
  `task_type` ENUM('Workshop','Refuelling','Test Drive','Operations','Other') DEFAULT NULL COMMENT 'internal tasks only',
  `trip_type` ENUM('Outbound','Return') DEFAULT NULL COMMENT 'request tasks only',
  `request_id` INT DEFAULT NULL,
  `duty_id` INT DEFAULT NULL,
  `vehicle_id` INT DEFAULT NULL COMMENT 'empty for a vendor bus',
  `driver_id` INT DEFAULT NULL COMMENT 'empty for a vendor bus',
  `vendor_bus_id` INT DEFAULT NULL COMMENT 'empty unless the task uses a vendor bus',
  `start_datetime` DATETIME NOT NULL,
  `end_datetime` DATETIME NOT NULL COMMENT 'one hour after start by default',
  `description` VARCHAR(255) DEFAULT NULL,
  `locations` TEXT DEFAULT NULL COMMENT 'internal task destinations (one per line)',
  `waiting_point` VARCHAR(150) DEFAULT NULL COMMENT 'internal task pickup/waiting location',
  `internal_officer_name` VARCHAR(120) DEFAULT NULL,
  `internal_officer_phone` VARCHAR(30) DEFAULT NULL,
  `status` ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected','Completed','Cancelled') NOT NULL DEFAULT 'Waiting for Driver',
  `assigned_by` INT DEFAULT NULL,
  `approved_by` INT DEFAULT NULL,
  `approved_date` DATETIME DEFAULT NULL,
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `rejected_date` DATETIME DEFAULT NULL,
  PRIMARY KEY (`task_id`),
  KEY `idx_task_driver_period` (`driver_id`,`start_datetime`,`end_datetime`),
  KEY `idx_task_vehicle_period` (`vehicle_id`,`start_datetime`,`end_datetime`),
  KEY `idx_task_request` (`request_id`),
  KEY `idx_task_duty` (`duty_id`),
  KEY `idx_task_status` (`task_source`,`status`,`start_datetime`),
  CONSTRAINT `fk_task_request` FOREIGN KEY (`request_id`) REFERENCES `request` (`request_id`),
  CONSTRAINT `fk_task_duty` FOREIGN KEY (`duty_id`) REFERENCES `welfare_duty` (`duty_id`),
  CONSTRAINT `fk_task_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicle` (`vehicle_id`),
  CONSTRAINT `fk_task_vendor_bus` FOREIGN KEY (`vendor_bus_id`) REFERENCES `vendor_bus` (`vendor_bus_id`),
  CONSTRAINT `fk_task_driver` FOREIGN KEY (`driver_id`) REFERENCES `driver` (`driver_id`),
  CONSTRAINT `fk_task_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `user` (`user_id`),
  CONSTRAINT `fk_task_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.11
CREATE TABLE `task_report` (
  `report_id` INT NOT NULL AUTO_INCREMENT,
  `task_id` INT NOT NULL,
  `actual_depart` DATETIME NOT NULL,
  `actual_return` DATETIME NOT NULL,
  `end_mileage` INT NOT NULL,
  `fuel_level` ENUM('Full','3/4','1/2','1/4','Empty') NOT NULL,
  `vehicle_condition` ENUM('Good','Problem') NOT NULL DEFAULT 'Good',
  `problem_type` VARCHAR(50) DEFAULT NULL,
  `problem_desc` VARCHAR(255) DEFAULT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `can_be_used` TINYINT NOT NULL DEFAULT 1,
  `submitted_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`report_id`),
  UNIQUE KEY `uq_report_task` (`task_id`),
  CONSTRAINT `fk_report_task` FOREIGN KEY (`task_id`) REFERENCES `task` (`task_id`),
  CONSTRAINT `chk_report_return` CHECK (`actual_return` > `actual_depart`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Edit history of task reports: the fields a driver changed (old -> new), who and when. Insert-only.
CREATE TABLE `task_report_change` (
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

-- Table 3.12
CREATE TABLE `schedule_change` (
  `change_id` INT NOT NULL AUTO_INCREMENT,
  `driver_id` INT NOT NULL,
  `task_id` INT DEFAULT NULL COMMENT 'task affected by the change',
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `approved_by` INT DEFAULT NULL,
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `decision_date` DATETIME DEFAULT NULL,
  PRIMARY KEY (`change_id`),
  KEY `idx_change_driver` (`driver_id`,`status`,`start_date`,`end_date`),
  CONSTRAINT `fk_change_driver` FOREIGN KEY (`driver_id`) REFERENCES `driver` (`driver_id`),
  CONSTRAINT `fk_change_task` FOREIGN KEY (`task_id`) REFERENCES `task` (`task_id`),
  CONSTRAINT `fk_change_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `user` (`user_id`),
  CONSTRAINT `chk_change_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.13
CREATE TABLE `driver_replacement` (
  `replacement_id` INT NOT NULL AUTO_INCREMENT,
  `task_id` INT NOT NULL,
  `old_driver_id` INT NOT NULL,
  `new_driver_id` INT NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `date_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `approved_by` INT DEFAULT NULL,
  PRIMARY KEY (`replacement_id`),
  KEY `idx_replacement_task` (`task_id`,`status`),
  KEY `idx_replacement_date` (`date_time`),
  CONSTRAINT `fk_replacement_task` FOREIGN KEY (`task_id`) REFERENCES `task` (`task_id`),
  CONSTRAINT `fk_replacement_old` FOREIGN KEY (`old_driver_id`) REFERENCES `driver` (`driver_id`),
  CONSTRAINT `fk_replacement_new` FOREIGN KEY (`new_driver_id`) REFERENCES `driver` (`driver_id`),
  CONSTRAINT `fk_replacement_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.14
CREATE TABLE `notification` (
  `notification_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `message` VARCHAR(255) NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `date_sent` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_read` TINYINT NOT NULL DEFAULT 0,
  `email_sent` TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notification_user` (`user_id`,`is_read`,`date_sent`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 3.15
CREATE TABLE `request_status_history` (
  `history_id` INT NOT NULL AUTO_INCREMENT,
  `request_id` INT NOT NULL,
  `old_status` VARCHAR(30) DEFAULT NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `changed_by` INT DEFAULT NULL COMMENT 'empty when the system made the change',
  `remark` VARCHAR(255) DEFAULT NULL,
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`history_id`),
  KEY `idx_history_request` (`request_id`,`changed_at`),
  CONSTRAINT `fk_history_request` FOREIGN KEY (`request_id`) REFERENCES `request` (`request_id`),
  CONSTRAINT `fk_history_user` FOREIGN KEY (`changed_by`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The status history is the audit record: insert only.
DELIMITER //
CREATE TRIGGER trg_history_no_update BEFORE UPDATE ON request_status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'request_status_history is insert-only'//
CREATE TRIGGER trg_history_no_delete BEFORE DELETE ON request_status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'request_status_history is insert-only'//
DELIMITER ;

-- ============================================================
-- BASE DATA
-- ============================================================
-- Departments (reports to = parent). BPI is headed by the Head of Admin, who approves the requests of the
-- Administrative Assistant and the drivers as the head of BPI.
INSERT INTO department (department_id, department_name, parent_department_id, status) VALUES
 (1,  'Office of the Vice-Chancellor', NULL, 'Active'),
 (2,  'Registrar Office', 1, 'Active'),
 (7,  'Bursary', 1, 'Active'),
 (8,  'Office of the Deputy Vice-Chancellor (Academic & Internationalisation)', 1, 'Active'),
 (9,  'Office of the Deputy Vice-Chancellor (Student Affairs & Alumni)', 1, 'Active'),
 (10, 'Office of the Deputy Vice-Chancellor (Research, Community & Industry Network)', 1, 'Active'),
 (11, 'Office of the Chief Information Officer (CIO)', 1, 'Active'),
 (3,  'Faculty of Education', 8, 'Active'),
 (4,  'Student Affairs Division', 9, 'Active'),
 (5,  'Administration and Infrastructure Division (BPI)', 2, 'Active'),
 (6,  'Faculty of Creative Multimedia and Computing (FMKK)', 8, 'Active'),
 (12, 'Corporate Communications Division', 1, 'Active'),
 (13, 'Business Development Division', 1, 'Active'),
 (14, 'Strategic Planning and Quality Division', 1, 'Active'),
 (15, 'Internal Audit Division', 1, 'Active'),
 (16, 'Faculty of Islamic Civilisation Studies (FPPI)', 8, 'Active'),
 (17, 'Faculty of Shariah and Law (FSU)', 8, 'Active'),
 (18, 'Faculty of Economics, Accountancy and Management (FEPP)', 8, 'Active'),
 (19, 'Faculty of Social Sciences (FSS)', 8, 'Active'),
 (20, 'Centre for Postgraduate Studies (PPS)', 8, 'Active'),
 (21, 'Matriculation Centre', 8, 'Active'),
 (22, 'Centre for Learning', 8, 'Active'),
 (23, 'Centre for International Relations', 8, 'Active'),
 (24, 'Student Residential Management Division', 9, 'Active'),
 (25, 'Alumni Division', 9, 'Active'),
 (26, 'Sports Centre', 9, 'Active'),
 (27, 'Al-Azhar Mosque', 9, 'Active'),
 (28, 'Research Management and Innovation Centre (RMIC)', 10, 'Active'),
 (29, 'UIS Press', 10, 'Active'),
 (30, 'TVET Education Centre', 10, 'Active'),
 (31, 'International Research Centre of Islamic Economics and Finance (IAEIS)', 10, 'Active'),
 (32, 'Institute of Hadith and Aqidah Studies (INHAD)', 10, 'Active'),
 (33, 'ICESCO Educational Centre in Malaysia', 10, 'Active'),
 (34, 'Centre for Islamic Technology Innovation', 10, 'Active'),
 (35, 'Halal Centre of Excellence', 10, 'Active'),
 (36, 'Centre for Orang Asli Ethnic Studies', 10, 'Active'),
 (37, 'Human Resource Management Division', 2, 'Active'),
 (38, 'Academic Management Division (BPA)', 2, 'Active'),
 (39, 'Secretariat and Governance Division', 2, 'Active'),
 (40, 'Marketing Division', 2, 'Active'),
 (41, 'Security Division', 2, 'Active'),
 (42, 'Development and Facility Management Division', 2, 'Active'),
 (43, 'Legal Governance Division (BTUP)', 2, 'Active'),
 (44, 'Centralised Payment and Operations Division', 7, 'Active'),
 (45, 'Information Resource Management Division (Imam Al-Syafi''i Library)', 11, 'Active');

INSERT INTO `user` (user_id, staff_id, name, email, phone_no, address, photo, password_hash, role, pending_role, department_id, status) VALUES
 (1,'hos005','Prof. Dr. Ahmad Zaki bin Mansor','zaki.mansor@uis.edu.my','03-5543 0001','UIS Bandar Seri Putra, 43000 Kajang',NULL,'$2y$10$K2ZXXz5T9W0w8wfX3AKCvullQC44VzVKoXJUvZtk2nIs0K6gqlpfG','Head of Department',NULL,1,'Active'),
 (2,'hos001','Mohd Hafizi bin Harun','hafizi@uis.edu.my','03-5543 0002',NULL,NULL,'$2y$10$0HskJaNxtjsuPTFfwCHWxuDFiXwLFhhrbiib4F0v7VVXapfIRswb.','Head of Department',NULL,7,'Active'),
 (3,'hos002','Hajah Rohana binti Ismail','rohana@uis.edu.my','03-5543 0003',NULL,NULL,'$2y$10$EMt3gvCOw8VPZYTePeAHMe4g.Jnqic7ZOKbPJFYVnc5yTpVzQAKgC','Head of Department',NULL,3,'Active'),
 (4,'hos003','Dr. Nor Azlina binti Hashim','azlina@uis.edu.my','03-5543 0004',NULL,NULL,'$2y$10$Dp2tDjvqnNaV6a3tgJHGVOEmcGNdO4845UMA6iln3fzdV41dPh9Yi','Head of Department',NULL,2,'Active'),
 (5,'hos004','Azman bin Yusof','azman@uis.edu.my','03-5543 0005',NULL,NULL,'$2y$10$A1K5YcFRgoCEECRP5kKAeuup3ytDP8gnJXJ.H2Om/4q0g5MJ/EF2e','Head of Department',NULL,4,'Active'),
 (6,'3304','Khairul Hafizi bin Jamal','khairulhafizi@uis.edu.my','03-8911 7000',NULL,'uploads/avatars/3304.png','$2y$10$tmBpnZk4T.328S32nigTr.dlo8UDVlZ3Krtfq8GQf27E6Otn.mRpq','Administrative Assistant',NULL,5,'Active'),
 (7,'1109','Mohd Inzar bin Mohd Tajuddin','mohdinzar@uis.edu.my','03-8925 4458',NULL,'uploads/avatars/1109.png','$2y$10$v2.jmXmoAS7XeU.WoxwtQectjUj5ILl8p5nxdF4DU4nA57ve19ufy','Head of Admin',NULL,5,'Active'),
 (8,'stf001','Norliza binti Abdul Rahman','norliza@uis.edu.my','012-300 0001','No. 4, Jalan Bangi Avenue 2, 43000 Kajang',NULL,'$2y$10$gn6GEc7uhHJ2aTRhSmXXOOjRmv1lrkuzSfYYpDsSC5GYte.211j52','Staff',NULL,3,'Active'),
 (9,'stf002','Muhammad Syafiq bin Zainal','syafiq@uis.edu.my','012-300 0002',NULL,NULL,'$2y$10$X3kvDYNDTKbDTG3O/f7LY.gv5cN3Olxi7CjSm5kZL8pHfWhbkQIIO','Staff',NULL,2,'Active'),
 (10,'stf003','Siti Aishah binti Mohd Yusof','aishah@uis.edu.my','012-300 0003',NULL,NULL,'$2y$10$HFOsO8WRHtC0UbpnUneC3edSsZKmJbshoFljCo/qu65hJwFm2zmVO','Staff',NULL,4,'Active'),
 (11,'drv001','Ahmad Faizal bin Mohd Rashid','faizal.rashid@uis.edu.my','012-3456789','No. 12, Jalan Cempaka 3, 40150 Shah Alam',NULL,'$2y$10$X8Gb1JTnmNAOOg7T9Ec4zO9BmtN8PwtFU3RKsXQA68O0VgD3DY69u','Driver',NULL,5,'Active'),
 (12,'drv002','Mohd Hafizuddin bin Zulkifli','hafizuddin@uis.edu.my','013-2345678',NULL,NULL,'$2y$10$11Q6R2D63AN0/zg5Muinzuc3VzbzFn5znPeEde0Tt3G14NsNVQpAy','Driver',NULL,5,'Active'),
 (13,'drv003','Norhaslinda binti Abdul Karim','haslinda@uis.edu.my','011-34567890',NULL,NULL,'$2y$10$wrzpngcdR.g7UCdcE1clzuBArn/j1VBQqLp9oNpUPeLX2lAcOKx7m','Driver',NULL,5,'Active'),
 (14,'drv004','Khairul Anuar bin Ismail','khairul@uis.edu.my','019-4567890',NULL,NULL,'$2y$10$5DsGkRd3CdkkTTDj5U/UGODeRKWDHJzBtatPL2flxnCv2Dqzd3JGi','Driver',NULL,5,'Active'),
 (15,'drv005','Siti Norzaharah binti Othman','zaharah@uis.edu.my','017-5678901',NULL,NULL,'$2y$10$gUWZSPd6RURQRZ1hVAN8.etAkTWkEUAIHJNnxfdIc47AhhWriak1i','Driver',NULL,5,'Active'),
 (16,'drv006','Zulkarnain bin Hamzah','zulkarnain@uis.edu.my','014-6789012',NULL,NULL,'$2y$10$4XaGUlyBm37Y2DHrD4Rcru/ORHscCrz552DZlE8u4FBu1kOvbwaXi','Driver',NULL,5,'Active'),
 (17,'drv007','Roslan bin Abdul Wahab','roslan@uis.edu.my','016-7890123',NULL,NULL,'$2y$10$1EFz74fVyV4kH77vp9V6ZejkZ6glayepCOSgdwo5sl.WrKwJi.gDS','Driver',NULL,5,'Active'),
 (18,'drv008','Muhammad Asyraf bin Che Hassan','asyraf@uis.edu.my','018-8901234',NULL,NULL,'$2y$10$3ROV7zuusW0l5g8VMBD7t.KwMeajlO9TsmhBEEQjOnwuAnj4Q0nPu','Driver',NULL,5,'Active'),
 (19,'drv009','Fadzillah bin Mohd Noor','fadzillah@uis.edu.my','012-9012345',NULL,NULL,'$2y$10$wzb3rP/RedFaPvfE7CAQDuTq.ZyZo8YVJt3grNyqZ3Z17h1DE6X2u','Driver',NULL,5,'Active'),
 (20,'drv010','Nurul Ain binti Saharuddin','nurulain@uis.edu.my','011-0123456',NULL,NULL,'$2y$10$IEV452U7aIVbFJGDLi9SM.DDUdDIM2e80gOWOftYbh.y40xfdVV3.','Driver',NULL,5,'Active'),
 (21,'drv011','Hairul Nizam bin Kamaruddin','hairul@uis.edu.my','013-1234567',NULL,NULL,'$2y$10$O2arGw2BzBnUfPdVX4wFM.D9YOubc80sXGz1qkue4UbiYemtL7hiq','Driver',NULL,5,'Inactive'),
 (22,'drv012','Azhari bin Mahmud','azhari@uis.edu.my','017-2345670',NULL,NULL,'$2y$10$bUci0/04gG6b3KbmnwIBt.po6zAfSGCntKArIekZq18VpPAS0Ejny','Driver',NULL,5,'Active'),
 (23,'stf004','Dr. Hakim bin Razali','hakim.razali@uis.edu.my','012-300 0004',NULL,NULL,'$2y$10$/owAZis1ncpLEBEaWM/SY.lGlOKtIQENYPcZt6oPdXvPL/URQ4PS6','Staff','Head of Department',6,'Active'),
 (24,'1303','Nur Zahidah binti Mustafa','nurzahidah@uis.edu.my','03-8911 7000',NULL,'uploads/avatars/1303.png','$2y$10$v2.jmXmoAS7XeU.WoxwtQectjUj5ILl8p5nxdF4DU4nA57ve19ufy','Head of Admin',NULL,5,'Active'),
 (25,'2120','Normala binti Mohamed Najib','normala@uis.edu.my','03-8911 7000',NULL,'uploads/avatars/2120.png','$2y$10$v2.jmXmoAS7XeU.WoxwtQectjUj5ILl8p5nxdF4DU4nA57ve19ufy','Head of Admin',NULL,5,'Active');

-- Drivers (driver_id = user_id). drv008's licence has expired (never recommended); drv011 is inactive.
INSERT INTO driver (driver_id, join_date) VALUES
 (11, '2011-03-01'), (12, '2016-01-04'), (13, '2019-07-01'), (14, '2014-05-12'),
 (15, '2023-02-01'), (16, '2018-09-03'), (17, '2024-06-03'), (18, '2021-08-16'),
 (19, '2008-01-02'), (20, '2022-04-11'), (21, '2020-10-01'), (22, '2017-11-20');
-- Licence classes: D = car, MPV, van; GDL = lorry; PSV = bus (each class has its own expiry date)
INSERT INTO driver_licence (driver_id, licence_class, licence_expiry) VALUES
 (11,'D','2027-08-31'),(11,'GDL','2027-08-31'),(11,'PSV','2027-08-31'),
 (12,'D','2027-12-31'),(12,'GDL','2027-12-31'),(12,'PSV','2027-12-31'),
 (13,'D','2027-03-15'),(13,'GDL','2027-03-15'),
 (14,'D','2028-01-20'),(14,'PSV','2028-01-20'),
 (15,'D','2027-06-30'),
 (16,'D','2027-11-10'),(16,'GDL','2027-11-10'),(16,'PSV','2027-11-10'),
 (17,'D','2027-09-14'),(17,'PSV','2027-09-14'),
 (18,'D','2026-10-31'),
 (19,'D','2028-05-15'),(19,'GDL','2028-05-15'),(19,'PSV','2028-05-15'),
 (20,'D','2027-10-30'),(20,'GDL','2027-10-30'),
 (21,'D','2027-12-01'),
 (22,'D','2028-03-20'),(22,'PSV','2028-03-20');

-- Vehicles (18 UIS fleet vehicles with photos). One van is Under Maintenance, one car is Inactive.
INSERT INTO vehicle (vehicle_id, plate_no, type, brand, model, fuel_type, capacity, licence_required, current_mileage, fuel_level, status, photo) VALUES
 (1,'BPV 9551','Car','Perodua','Bezza','Petrol',5,'D',48210,'Full','Active','assets/images/vehicles/fleet/bpv-9551.webp'),
 (2,'BLH 953','Car','Nissan','Sylphy','Petrol',5,'D',31540,'3/4','Active','assets/images/vehicles/fleet/blh-953.webp'),
 (3,'BKL 950','Car','Proton','Saga','Petrol',5,'D',152300,'1/2','Inactive','assets/images/vehicles/fleet/bkl-950.webp'),
 (4,'BLC 9555','MPV','Nissan','Serena','Petrol',7,'D',60415,'Full','Active','assets/images/vehicles/fleet/blc-9555.webp'),
 (5,'BPT 9555','MPV','Nissan','Serena','Petrol',7,'D',22870,'3/4','Active','assets/images/vehicles/fleet/bpt-9555.webp'),
 (6,'BMV 952','Van','Toyota','Hiace','Diesel',14,'D',98750,'Full','Active','assets/images/vehicles/fleet/bmv-952.webp'),
 (7,'BKC 9955','Van','Nissan','Urvan','Diesel',12,'D',143020,'1/4','Under Maintenance','assets/images/vehicles/fleet/bkc-9955.webp'),
 (8,'BGN 9595','Bus','Hino','RK8J','Diesel',44,'PSV',210400,'Full','Active','assets/images/vehicles/fleet/bgn-9595.webp'),
 (9,'BNJ 9276','Bus','Hino','RN8J','Diesel',44,'PSV',120750,'3/4','Active','assets/images/vehicles/fleet/bnj-9276.webp'),
 (10,'BKH 9555','Bus','Nissan','Civilian','Diesel',40,'PSV',187320,'Full','Active','assets/images/vehicles/fleet/bkh-9555.webp'),
 (11,'BHW 8595','Lorry','Daihatsu','Delta','Diesel',3,'GDL',134800,'1/2','Active','assets/images/vehicles/fleet/bhw-8595.webp'),
 (12,'BLJ 9955','Lorry','Daihatsu','Gran Max','Petrol',3,'GDL',56200,'Full','Active','assets/images/vehicles/fleet/blj-9955.webp'),
 (13,'BKL 955','Car','Proton','Saga','Petrol',5,'D',112400,'3/4','Active','assets/images/vehicles/fleet/bkl-955.webp'),
 (14,'BKL 995','Car','Proton','Saga','Petrol',5,'D',128650,'1/2','Active','assets/images/vehicles/fleet/bkl-995.webp'),
 (15,'BKU 9555','Van','Nissan','Urvan','Diesel',12,'D',118400,'3/4','Active','assets/images/vehicles/fleet/bku-9555.webp'),
 (16,'BMV 995','Van','Toyota','Hiace','Diesel',14,'D',84320,'Full','Active','assets/images/vehicles/fleet/bmv-995.webp'),
 (17,'BNE 3611','Bus','Hino','RN8J','Diesel',44,'PSV',95600,'Full','Active','assets/images/vehicles/fleet/bne-3611.webp'),
 (18,'BQC 9552','Lorry','Hino','300','Diesel',3,'GDL',42150,'Full','Active','assets/images/vehicles/fleet/bqc-9552.webp');

-- Pickup locations (UC034, managed by the Administrative Assistant). Deactivated, never deleted.
INSERT INTO pickup_location (pickup_location_id, name, status) VALUES
 (1,'Main entrance, Block A (Canselori)','Active'), (2,'Vehicle yard','Active'), (3,'Library','Active'), (4,'Student Affairs Division','Active'), (5,'Old hostel gate','Inactive');
-- Vendors for the Vendor Bus option of UC003 (the buses themselves are added by the Administrative Assistant)
INSERT INTO vendor (vendor_id, name, location, phone_no) VALUES
 (1,'Syarikat Bas Ekspres Maju Sdn Bhd','Kajang, Selangor','03-8736 1122'), (2,'Bas Kenangan Sdn Bhd','Bangi, Selangor','03-8925 7788');
-- UC009 stage 1 rules (the rule engine reads them)
INSERT INTO filter_rule (rule_code, rule_name, fact, operator, value, sequence_no, is_active, description) VALUES
 ('R01_ACTIVE',     'Active account',         'driver.status',          '!=', 'Active',     1, 1, 'Remove the driver whose account is not Active'),
 ('R02_LICENCE',    'Required licence',       'has_required_licence',   '=',  'false',      2, 1, 'Remove the driver who does not hold the licence class the vehicle needs'),
 ('R03_MANAGEMENT', 'Not a Management driver','driver.driver_category', '=',  'Management', 3, 1, 'Remove Management drivers (chosen only through Select Management Driver)'),
 ('R04_UNAVAILABLE', 'Driver Unavailability',  'has_approved_unavailability', '=', 'true',       4, 1, 'Remove the driver with an approved schedule change (unavailability) on the trip date'),
 ('R05_OVERLAP',    'No overlapping task',    'has_overlap',            '=',  'true',       5, 1, 'Remove the driver with a task where start1 < end2 AND start2 < end1');
-- Warnings (type = 'warning'): the driver stays in the list and is not scored differently; the Administrative Assistant decides
INSERT INTO filter_rule (rule_code, rule_name, type, fact, operator, value, sequence_no, is_active, description) VALUES
 ('ON_WELFARE_DUTY',            'On welfare duty',            'warning', 'on_welfare_duty',            '=', 'true', 6, 1, 'Warn when any part of the task overlaps the welfare duty of the driver (24 hours, 12:00 am to 12:00 am)'),
 ('JUST_FINISHED_WELFARE_DUTY', 'Just finished welfare duty', 'warning', 'just_finished_welfare_duty', '=', 'true', 7, 1, 'Warn when the task starts on the calendar day after the welfare duty of the driver');
-- drv012 (user 22) serves top management only (Management category)
UPDATE driver SET driver_category = 'Management' WHERE driver_id = 22;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- DEMO DATA (generated by tools/seed_demo.php + tools/make_demo_sql.py; dates relative to the day of the import)
-- ============================================================
SET FOREIGN_KEY_CHECKS = 0;
DROP TRIGGER IF EXISTS trg_history_no_update;
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (1,9,2,'Car',1,'With Driver','Official','Registrar Office meeting at the Ministry of Higher Education','Kementerian Pendidikan Tinggi','No. 2, Menara 2, Jalan P5/6, Presint 5, 62200 Putrajaya',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '15:30:00'),2,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Completed',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,4,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (2,10,4,'Van',1,'With Driver','Official','Student leaders programme at Pusat Islam Selangor','Pusat Islam Selangor','Jalan Masjid, Seksyen 5, 40000 Shah Alam, Selangor',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '15:30:00'),10,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Completed',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,5,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (3,8,3,'MPV',1,'With Driver','Official','School visit for the teaching practicum','SMK Seksyen 9 Shah Alam','Jalan Sepana 9/9, Seksyen 9, 40100 Shah Alam, Selangor',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '15:30:00'),5,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Completed',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,3,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (4,9,2,'Car',1,'With Driver','Official','Collect documents from the Land Office','Pejabat Tanah dan Galian Selangor','Bangunan Sultan Salahuddin Abdul Aziz Shah, 40000 Shah Alam',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '15:30:00'),1,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Completed',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,4,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (5,8,3,'Car',1,'With Driver','Official','National higher education forum (faculty delegation)','Putrajaya International Convention Centre (PICC)','Dataran Gemilang, Presint 5, 62000 Putrajaya',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '08:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '17:00:00'),3,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Approved',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,3,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (6,10,4,'Van',1,'With Driver','Official','Student counselling outreach','Kolej Komuniti Hulu Langat','Jalan Hulu Langat, 43100 Hulu Langat, Selangor',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '18:00:00'),8,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Approved',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,5,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (7,8,3,'Bus',4,'With Driver','Official','Faculty students field trip (Bachelor of Education)','Muzium Negara','Jalan Damansara, 50480 Kuala Lumpur',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '07:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '18:00:00'),150,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Driver Assigned',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,3,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (8,9,2,'MPV',1,'With Driver','Official','Benchmarking visit to the Registrar of UNISEL','Universiti Selangor (UNISEL)','Jalan Timur Tambahan, 45600 Bestari Jaya, Selangor',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '09:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:00:00'),4,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,1,0,'Approved by HoD',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,4,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (9,10,4,'Van',1,'With Driver','Official','Leadership camp (two days)','Kem Bina Negara Bukit Tinggi','Bukit Tinggi, 28750 Bentong, Pahang',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 6 DAY), '08:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 7 DAY), '17:00:00'),12,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,1,'Pending',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (10,3,3,'Car',1,'With Driver','Official','Deans meeting','Universiti Malaya','Jalan Profesor Diraja Ungku Aziz, 50603 Kuala Lumpur',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '10:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '16:00:00'),1,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Pending',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (11,6,5,'Car',1,'With Driver','Official','Road tax renewal for the fleet','JPJ Shah Alam','Persiaran Damai, Seksyen 11, 40000 Shah Alam',NULL,NULL,2,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 6 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 6 DAY), '12:00:00'),1,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Pending',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (12,9,2,'Car',1,'Pay and Claim','Official','Seminar on records management','Arkib Negara Malaysia','Jalan Tuanku Abdul Halim, 50480 Kuala Lumpur',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '12:00:00'),1,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Approved',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,4,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (13,11,5,'Lorry',1,'Self Drive','Personal','Moving house','Taman Bukit Mewah','Jalan BM 1/2, Taman Bukit Mewah, 43000 Kajang',NULL,NULL,2,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 8 DAY), '08:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 8 DAY), '14:00:00'),1,NULL,NULL,46.0,138.00,0,0,'Approved',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (14,10,4,'Lorry',1,'With Driver','Personal','Transport furniture for a family wedding','Kampung Sungai Merab','Kampung Sungai Merab Luar, 43000 Kajang',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 11 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 11 DAY), '13:00:00'),1,NULL,NULL,24.0,72.00,0,0,'Pending',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (15,9,2,'MPV',1,'With Driver','Official','Collect certificates from the printer','Percetakan Nasional Malaysia','Jalan Chan Sow Lin, 55200 Kuala Lumpur',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '12:00:00'),3,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Rejected',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,4,NULL,NULL,NULL,'The printer will deliver the certificates by courier.',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL,NULL);
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (16,8,3,'Car',1,'With Driver','Official','Technology in education seminar','Cyberjaya Convention Centre','Persiaran Multimedia, 63000 Cyberjaya',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 7 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 7 DAY), '12:30:00'),2,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Cancelled',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,NULL,NULL,NULL,NULL,NULL,NULL,'The seminar was postponed to next month.',8,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request` (`request_id`, `requester_id`, `department_id`, `vehicle_type`, `quantity`, `driver_option`, `purpose_type`, `purpose`, `destination`, `address`, `dest_lat`, `dest_lng`, `pickup_location_id`, `pickup_location_other`, `officer_name`, `officer_phone`, `depart_datetime`, `return_datetime`, `no_of_passengers`, `document_type`, `document_path`, `distance_km`, `charge`, `is_urgent`, `is_outstation`, `status`, `date_submitted`, `reminder_sent`, `hod_id`, `hod_approved_date`, `hoa_id`, `hoa_approved_date`, `reject_reason`, `rejected_date`, `cancel_reason`, `cancelled_by`, `cancelled_date`) VALUES (17,10,4,'Car',1,'With Driver','Official','Student welfare visit','Hospital Kajang','Jalan Semenyih, 43000 Kajang',NULL,NULL,1,NULL,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '13:00:00'),2,'Meeting Minutes','uploads/documents/demo_supporting_letter.pdf',NULL,NULL,0,0,'Pending',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '13:52:59'),1,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL);
INSERT INTO `welfare_duty` (`duty_id`, `week_start_date`, `status`, `created_by`) VALUES (1,DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 0 DAY),'Approved',6);
INSERT INTO `welfare_duty` (`duty_id`, `week_start_date`, `status`, `created_by`) VALUES (2,DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY),'Waiting for Driver',6);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (1,'Request',NULL,'Outbound',1,NULL,13,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (2,'Request',NULL,'Return',1,NULL,13,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '16:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (3,'Request',NULL,'Outbound',2,NULL,7,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '10:00:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (4,'Request',NULL,'Return',2,NULL,7,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '16:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (5,'Request',NULL,'Outbound',3,NULL,4,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (6,'Request',NULL,'Return',3,NULL,4,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '16:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (7,'Request',NULL,'Outbound',4,NULL,13,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '10:00:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (8,'Request',NULL,'Return',4,NULL,13,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '16:30:00'),NULL,NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (9,'Request',NULL,'Outbound',5,NULL,13,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '08:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '09:00:00'),NULL,NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (10,'Request',NULL,'Return',5,NULL,13,11,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '17:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '18:00:00'),NULL,NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (11,'Request',NULL,'Outbound',6,NULL,7,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:00:00'),NULL,NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (12,'Request',NULL,'Return',6,NULL,7,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '18:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '19:00:00'),NULL,NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (13,'Request',NULL,'Outbound',7,NULL,10,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '07:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (14,'Request',NULL,'Return',7,NULL,10,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '18:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '20:00:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (15,'Request',NULL,'Outbound',7,NULL,8,11,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '07:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (16,'Request',NULL,'Return',7,NULL,8,11,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '18:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '20:00:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (17,'Request',NULL,'Outbound',7,NULL,17,14,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '07:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (18,'Request',NULL,'Return',7,NULL,17,14,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '18:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '20:00:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (19,'Request',NULL,'Outbound',7,NULL,9,12,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '07:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '09:30:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (20,'Request',NULL,'Return',7,NULL,9,12,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '18:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 9 DAY), '20:00:00'),NULL,NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (21,'Internal','Workshop',NULL,NULL,NULL,7,NULL,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '11:00:00'),'Collect the Urvan after the gearbox repair (Auto Service Klang)',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (22,'Internal','Refuelling',NULL,NULL,NULL,8,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:45:00'),'Refuel bus BGN 9595 before the field trip',NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (23,'Internal','Test Drive',NULL,NULL,NULL,12,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '14:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '15:00:00'),'Test drive after the brake service',NULL,NULL,NULL,NULL,'Driver Assigned',6,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (24,'Internal','Workshop',NULL,NULL,NULL,4,19,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '10:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '12:00:00'),'Service at 60,000 km',NULL,NULL,NULL,NULL,'Completed',6,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -5 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (25,'Welfare Duty',NULL,NULL,NULL,1,6,11,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 4 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 5 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 3 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (26,'Welfare Duty',NULL,NULL,NULL,1,2,19,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 5 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 6 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 3 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (27,'Welfare Duty',NULL,NULL,NULL,1,6,14,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 6 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Approved',6,7,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 3 DAY), '13:52:59'),NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (28,'Welfare Duty',NULL,NULL,NULL,2,2,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 8 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (29,'Welfare Duty',NULL,NULL,NULL,2,6,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 8 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 9 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (30,'Welfare Duty',NULL,NULL,NULL,2,2,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 9 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 10 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (31,'Welfare Duty',NULL,NULL,NULL,2,6,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 10 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 11 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (32,'Welfare Duty',NULL,NULL,NULL,2,2,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 11 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 12 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (33,'Welfare Duty',NULL,NULL,NULL,2,6,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 12 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 13 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task` (`task_id`, `task_source`, `task_type`, `trip_type`, `request_id`, `duty_id`, `vehicle_id`, `driver_id`, `vendor_bus_id`, `start_datetime`, `end_datetime`, `description`, `locations`, `waiting_point`, `internal_officer_name`, `internal_officer_phone`, `status`, `assigned_by`, `approved_by`, `approved_date`, `reject_reason`, `rejected_date`) VALUES (34,'Welfare Duty',NULL,NULL,NULL,2,2,NULL,NULL,TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 13 DAY), '00:00:00'),TIMESTAMP(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 14 DAY), '00:00:00'),'24-hour welfare duty',NULL,NULL,NULL,NULL,'Waiting for Driver',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (1,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '10:00:00'),112431,'3/4','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (2,2,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -12 DAY), '17:00:00'),112463,'1/2','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (3,3,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '10:30:00'),143044,'3/4','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (4,4,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '17:00:00'),143069,'1/2','Problem','Lights','Left brake light not working.',NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (5,5,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '08:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '10:00:00'),60433,'3/4','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (6,6,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '17:00:00'),60452,'1/2','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (7,7,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '09:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '10:30:00'),112483,'3/4','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (8,8,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '15:30:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '17:00:00'),112504,'1/2','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `task_report` (`report_id`, `task_id`, `actual_depart`, `actual_return`, `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`) VALUES (9,24,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '10:00:00'),TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '12:30:00'),60466,'Full','Good',NULL,NULL,NULL,1,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `schedule_change` (`change_id`, `driver_id`, `task_id`, `start_date`, `end_date`, `reason`, `status`, `approved_by`, `reject_reason`, `decision_date`) VALUES (1,15,NULL,DATE_ADD(CURDATE(), INTERVAL 12 DAY),DATE_ADD(CURDATE(), INTERVAL 13 DAY),'Family wedding in Kelantan','Pending',NULL,NULL,NULL);
INSERT INTO `schedule_change` (`change_id`, `driver_id`, `task_id`, `start_date`, `end_date`, `reason`, `status`, `approved_by`, `reject_reason`, `decision_date`) VALUES (2,17,NULL,DATE_ADD(CURDATE(), INTERVAL 15 DAY),DATE_ADD(CURDATE(), INTERVAL 15 DAY),'Court summons as a witness','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `driver_replacement` (`replacement_id`, `task_id`, `old_driver_id`, `new_driver_id`, `reason`, `date_time`, `status`, `approved_by`) VALUES (1,10,19,11,'The driver has a medical appointment.',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),'Approved',7);
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (1,1,NULL,'Pending',9,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (2,1,'Pending','Approved by HoD',4,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (3,1,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (4,1,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (5,1,'Approved','Completed',NULL,'Every task of the request was reported',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (6,2,NULL,'Pending',10,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (7,2,'Pending','Approved by HoD',5,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (8,2,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (9,2,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (10,2,'Approved','Completed',NULL,'Every task of the request was reported',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (11,3,NULL,'Pending',8,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (12,3,'Pending','Approved by HoD',3,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (13,3,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (14,3,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (15,3,'Approved','Completed',NULL,'Every task of the request was reported',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (16,4,NULL,'Pending',9,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (17,4,'Pending','Approved by HoD',4,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (18,4,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (19,4,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (20,4,'Approved','Completed',NULL,'Every task of the request was reported',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (21,5,NULL,'Pending',8,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (22,5,'Pending','Approved by HoD',3,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (23,5,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (24,5,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (25,6,NULL,'Pending',10,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (26,6,'Pending','Approved by HoD',5,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (27,6,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (28,6,'Driver Assigned','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (29,5,'Approved','Approved',6,'Driver replacement (return): Fadzillah bin Mohd Noor -> Ahmad Faizal bin Mohd Rashid. Reason: The driver has a medical appointment.',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (30,5,'Approved','Approved',7,'Driver replacement approved: Fadzillah bin Mohd Noor -> Ahmad Faizal bin Mohd Rashid',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (31,7,NULL,'Pending',8,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (32,7,'Pending','Approved by HoD',3,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (33,7,'Approved by HoD','Driver Assigned',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (34,8,NULL,'Pending',9,'Urgent request',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (35,8,'Pending','Approved by HoD',4,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (36,9,NULL,'Pending',10,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (37,10,NULL,'Pending',3,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (38,11,NULL,'Pending',6,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (39,12,NULL,'Pending',9,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (40,12,'Pending','Approved by HoD',4,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (41,12,'Approved by HoD','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (42,13,NULL,'Pending',11,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (43,13,'Pending','Pending',6,'Distance and charge confirmed by the Administrative Assistant',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (44,13,'Pending','Approved',7,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (45,14,NULL,'Pending',10,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (46,15,NULL,'Pending',9,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (47,15,'Pending','Rejected',4,'The printer will deliver the certificates by courier.',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (48,16,NULL,'Pending',8,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (49,16,'Pending','Cancelled',8,'The seminar was postponed to next month.',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (50,17,NULL,'Pending',10,NULL,TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '13:52:59'));
INSERT INTO `request_status_history` (`history_id`, `request_id`, `old_status`, `new_status`, `changed_by`, `remark`, `changed_at`) VALUES (51,17,'Pending','Pending',NULL,'Reminder email sent to Azman bin Yusof',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'));
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (1,4,'URGENT. New vehicle request waiting for your approval #1 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Kementerian Pendidikan Tinggi, Fri, 11 Dec 2026, 8:30 am - 3:30 pm.','staff/request.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (2,6,'URGENT. Request #1 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Kementerian Pendidikan Tinggi, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for driver assignment.','admin/assign_driver.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (3,9,'Your vehicle request #1 was approved by the Head of Department.','staff/request.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (4,7,'URGENT. Driver assignment of request #1 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Kementerian Pendidikan Tinggi, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (5,25,'URGENT. Driver assignment of request #1 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Kementerian Pendidikan Tinggi, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (6,24,'URGENT. Driver assignment of request #1 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Kementerian Pendidikan Tinggi, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (7,9,'Your vehicle request #1 was approved. Outbound: Fadzillah bin Mohd Noor (BKL 955); Return: Fadzillah bin Mohd Noor (BKL 955).','staff/request.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (8,19,'New outbound task: Fri, 11 Dec 2026, 8:30 am, BKL 955, to Kementerian Pendidikan Tinggi. Wait at Main entrance, Block A (Canselori). Officer: Muhammad Syafiq bin Zainal 012-300 0002.','driver/task.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:57'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (9,19,'New return task: Fri, 11 Dec 2026, 3:30 pm, BKL 955, to Kementerian Pendidikan Tinggi. Wait at Main entrance, Block A (Canselori). Officer: Muhammad Syafiq bin Zainal 012-300 0002.','driver/task.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (10,6,'The driver assignment of request #1 was approved by the Head of Admin.','staff/request.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (11,6,'Task report: Request task, Sat, 28 Nov 2026, 8:30 am by Fadzillah bin Mohd Noor. End mileage 112,431 km, fuel 3/4.','admin/task.php?id=1',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (12,6,'Task report: Request task, Sat, 28 Nov 2026, 3:30 pm by Fadzillah bin Mohd Noor. End mileage 112,463 km, fuel 1/2.','admin/task.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (13,5,'URGENT. New vehicle request waiting for your approval #2 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Pusat Islam Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm.','staff/request.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (14,6,'URGENT. Request #2 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Pusat Islam Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for driver assignment.','admin/assign_driver.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (15,10,'Your vehicle request #2 was approved by the Head of Department.','staff/request.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (16,7,'URGENT. Driver assignment of request #2 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Pusat Islam Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (17,25,'URGENT. Driver assignment of request #2 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Pusat Islam Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (18,24,'URGENT. Driver assignment of request #2 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Pusat Islam Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (19,10,'Your vehicle request #2 was approved. Outbound: Fadzillah bin Mohd Noor (BKC 9955); Return: Fadzillah bin Mohd Noor (BKC 9955).','staff/request.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (20,19,'New outbound task: Fri, 11 Dec 2026, 9:00 am, BKC 9955, to Pusat Islam Selangor. Wait at Main entrance, Block A (Canselori). Officer: Siti Aishah binti Mohd Yusof 012-300 0003.','driver/task.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (21,19,'New return task: Fri, 11 Dec 2026, 3:30 pm, BKC 9955, to Pusat Islam Selangor. Wait at Main entrance, Block A (Canselori). Officer: Siti Aishah binti Mohd Yusof 012-300 0003.','driver/task.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (22,6,'The driver assignment of request #2 was approved by the Head of Admin.','staff/request.php?id=2',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (23,6,'Task report: Request task, Mon, 30 Nov 2026, 9:00 am by Fadzillah bin Mohd Noor. End mileage 143,044 km, fuel 3/4.','admin/task.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (24,6,'VEHICLE PROBLEM (Lights) on BKC 9955: Left brake light not working.. It can still be used. Task report: Request task, Mon, 30 Nov 2026, 3:30 pm by Fadzillah bin Mohd Noor. End mileage 143,069 km, fuel 1/2.','admin/task.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (25,3,'URGENT. New vehicle request waiting for your approval #3 from Norliza binti Abdul Rahman (Faculty of Education): MPV x 1, With Driver to SMK Seksyen 9 Shah Alam, Fri, 11 Dec 2026, 8:30 am - 3:30 pm.','staff/request.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (26,6,'URGENT. Request #3 from Norliza binti Abdul Rahman (Faculty of Education): MPV x 1, With Driver to SMK Seksyen 9 Shah Alam, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for driver assignment.','admin/assign_driver.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (27,8,'Your vehicle request #3 was approved by the Head of Department.','staff/request.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (28,7,'URGENT. Driver assignment of request #3 from Norliza binti Abdul Rahman (Faculty of Education): MPV x 1, With Driver to SMK Seksyen 9 Shah Alam, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (29,25,'URGENT. Driver assignment of request #3 from Norliza binti Abdul Rahman (Faculty of Education): MPV x 1, With Driver to SMK Seksyen 9 Shah Alam, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (30,24,'URGENT. Driver assignment of request #3 from Norliza binti Abdul Rahman (Faculty of Education): MPV x 1, With Driver to SMK Seksyen 9 Shah Alam, Fri, 11 Dec 2026, 8:30 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (31,8,'Your vehicle request #3 was approved. Outbound: Fadzillah bin Mohd Noor (BLC 9555); Return: Fadzillah bin Mohd Noor (BLC 9555).','staff/request.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (32,19,'New outbound task: Fri, 11 Dec 2026, 8:30 am, BLC 9555, to SMK Seksyen 9 Shah Alam. Wait at Main entrance, Block A (Canselori). Officer: Norliza binti Abdul Rahman 012-300 0001.','driver/task.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (33,19,'New return task: Fri, 11 Dec 2026, 3:30 pm, BLC 9555, to SMK Seksyen 9 Shah Alam. Wait at Main entrance, Block A (Canselori). Officer: Norliza binti Abdul Rahman 012-300 0001.','driver/task.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (34,6,'The driver assignment of request #3 was approved by the Head of Admin.','staff/request.php?id=3',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (35,6,'Task report: Request task, Wed, 02 Dec 2026, 8:30 am by Fadzillah bin Mohd Noor. End mileage 60,433 km, fuel 3/4.','admin/task.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (36,6,'Task report: Request task, Wed, 02 Dec 2026, 3:30 pm by Fadzillah bin Mohd Noor. End mileage 60,452 km, fuel 1/2.','admin/task.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (37,4,'URGENT. New vehicle request waiting for your approval #4 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Pejabat Tanah dan Galian Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm.','staff/request.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (38,6,'URGENT. Request #4 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Pejabat Tanah dan Galian Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for driver assignment.','admin/assign_driver.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (39,9,'Your vehicle request #4 was approved by the Head of Department.','staff/request.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (40,7,'URGENT. Driver assignment of request #4 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Pejabat Tanah dan Galian Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (41,25,'URGENT. Driver assignment of request #4 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Pejabat Tanah dan Galian Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (42,24,'URGENT. Driver assignment of request #4 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, With Driver to Pejabat Tanah dan Galian Selangor, Fri, 11 Dec 2026, 9:00 am - 3:30 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (43,9,'Your vehicle request #4 was approved. Outbound: Fadzillah bin Mohd Noor (BKL 955); Return: Fadzillah bin Mohd Noor (BKL 955).','staff/request.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (44,19,'New outbound task: Fri, 11 Dec 2026, 9:00 am, BKL 955, to Pejabat Tanah dan Galian Selangor. Wait at Main entrance, Block A (Canselori). Officer: Muhammad Syafiq bin Zainal 012-300 0002.','driver/task.php?id=7',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (45,19,'New return task: Fri, 11 Dec 2026, 3:30 pm, BKL 955, to Pejabat Tanah dan Galian Selangor. Wait at Main entrance, Block A (Canselori). Officer: Muhammad Syafiq bin Zainal 012-300 0002.','driver/task.php?id=8',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (46,6,'The driver assignment of request #4 was approved by the Head of Admin.','staff/request.php?id=4',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL -7 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (47,6,'Task report: Request task, Fri, 04 Dec 2026, 9:00 am by Fadzillah bin Mohd Noor. End mileage 112,483 km, fuel 3/4.','admin/task.php?id=7',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (48,6,'Task report: Request task, Fri, 04 Dec 2026, 3:30 pm by Fadzillah bin Mohd Noor. End mileage 112,504 km, fuel 1/2.','admin/task.php?id=8',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (49,3,'New vehicle request waiting for your approval #5 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Putrajaya International Convention Centre (PICC), Sun, 13 Dec 2026, 8:00 am - 5:00 pm.','staff/request.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (50,6,'Request #5 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Putrajaya International Convention Centre (PICC), Sun, 13 Dec 2026, 8:00 am - 5:00 pm is waiting for driver assignment.','admin/assign_driver.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (51,8,'Your vehicle request #5 was approved by the Head of Department.','staff/request.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (52,7,'Driver assignment of request #5 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Putrajaya International Convention Centre (PICC), Sun, 13 Dec 2026, 8:00 am - 5:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (53,25,'Driver assignment of request #5 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Putrajaya International Convention Centre (PICC), Sun, 13 Dec 2026, 8:00 am - 5:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (54,24,'Driver assignment of request #5 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Putrajaya International Convention Centre (PICC), Sun, 13 Dec 2026, 8:00 am - 5:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (55,8,'Your vehicle request #5 was approved. Outbound: Fadzillah bin Mohd Noor (BKL 955); Return: Fadzillah bin Mohd Noor (BKL 955).','staff/request.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (56,19,'New outbound task: Sun, 13 Dec 2026, 8:00 am, BKL 955, to Putrajaya International Convention Centre (PICC). Wait at Main entrance, Block A (Canselori). Officer: Norliza binti Abdul Rahman 012-300 0001.','driver/task.php?id=9',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (57,19,'New return task: Sun, 13 Dec 2026, 5:00 pm, BKL 955, to Putrajaya International Convention Centre (PICC). Wait at Main entrance, Block A (Canselori). Officer: Norliza binti Abdul Rahman 012-300 0001.','driver/task.php?id=10',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (58,6,'The driver assignment of request #5 was approved by the Head of Admin.','staff/request.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (59,5,'URGENT. New vehicle request waiting for your approval #6 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kolej Komuniti Hulu Langat, Fri, 11 Dec 2026, 2:00 pm - 6:00 pm.','staff/request.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (60,6,'URGENT. Request #6 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kolej Komuniti Hulu Langat, Fri, 11 Dec 2026, 2:00 pm - 6:00 pm is waiting for driver assignment.','admin/assign_driver.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (61,10,'Your vehicle request #6 was approved by the Head of Department.','staff/request.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (62,7,'URGENT. Driver assignment of request #6 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kolej Komuniti Hulu Langat, Fri, 11 Dec 2026, 2:00 pm - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (63,25,'URGENT. Driver assignment of request #6 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kolej Komuniti Hulu Langat, Fri, 11 Dec 2026, 2:00 pm - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (64,24,'URGENT. Driver assignment of request #6 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kolej Komuniti Hulu Langat, Fri, 11 Dec 2026, 2:00 pm - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (65,10,'Your vehicle request #6 was approved. Outbound: Fadzillah bin Mohd Noor (BKC 9955); Return: Fadzillah bin Mohd Noor (BKC 9955).','staff/request.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (66,19,'New outbound task: Fri, 11 Dec 2026, 2:00 pm, BKC 9955, to Kolej Komuniti Hulu Langat. Wait at Main entrance, Block A (Canselori). Officer: Siti Aishah binti Mohd Yusof 012-300 0003.','driver/task.php?id=11',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (67,19,'New return task: Fri, 11 Dec 2026, 6:00 pm, BKC 9955, to Kolej Komuniti Hulu Langat. Wait at Main entrance, Block A (Canselori). Officer: Siti Aishah binti Mohd Yusof 012-300 0003.','driver/task.php?id=12',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:58'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (68,6,'The driver assignment of request #6 was approved by the Head of Admin.','staff/request.php?id=6',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (69,7,'Driver replacement on Sun, 13 Dec 2026, 5:00 pm - 6:00 pm (BKL 955): Fadzillah bin Mohd Noor -> Ahmad Faizal bin Mohd Rashid is waiting for your approval. Reason: The driver has a medical appointment.','admin/approvals.php?tab=replacement',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (70,25,'Driver replacement on Sun, 13 Dec 2026, 5:00 pm - 6:00 pm (BKL 955): Fadzillah bin Mohd Noor -> Ahmad Faizal bin Mohd Rashid is waiting for your approval. Reason: The driver has a medical appointment.','admin/approvals.php?tab=replacement',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (71,24,'Driver replacement on Sun, 13 Dec 2026, 5:00 pm - 6:00 pm (BKL 955): Fadzillah bin Mohd Noor -> Ahmad Faizal bin Mohd Rashid is waiting for your approval. Reason: The driver has a medical appointment.','admin/approvals.php?tab=replacement',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (72,19,'You were replaced on the task of Sun, 13 Dec 2026, 5:00 pm - 6:00 pm (BKL 955). Reason: The driver has a medical appointment.','driver/tasks.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (73,11,'New task (replacement): Sun, 13 Dec 2026, 5:00 pm - 6:00 pm, BKL 955, to Putrajaya International Convention Centre (PICC). Officer: Norliza binti Abdul Rahman 012-300 0001.','driver/task.php?id=10',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (74,8,'The driver of the return trip of your request #5 was changed to Ahmad Faizal bin Mohd Rashid.','staff/request.php?id=5',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (75,6,'The Head of Admin approved the driver replacement on Sun, 13 Dec 2026, 5:00 pm - 6:00 pm (Ahmad Faizal bin Mohd Rashid).','admin/task.php?id=10',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (76,3,'New vehicle request waiting for your approval #7 from Norliza binti Abdul Rahman (Faculty of Education): Bus x 4, With Driver to Muzium Negara, Sat, 19 Dec 2026, 7:30 am - 6:00 pm.','staff/request.php?id=7',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (77,6,'Request #7 from Norliza binti Abdul Rahman (Faculty of Education): Bus x 4, With Driver to Muzium Negara, Sat, 19 Dec 2026, 7:30 am - 6:00 pm is waiting for driver assignment.','admin/assign_driver.php?id=7',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (78,8,'Your vehicle request #7 was approved by the Head of Department.','staff/request.php?id=7',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (79,7,'Driver assignment of request #7 from Norliza binti Abdul Rahman (Faculty of Education): Bus x 4, With Driver to Muzium Negara, Sat, 19 Dec 2026, 7:30 am - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (80,25,'Driver assignment of request #7 from Norliza binti Abdul Rahman (Faculty of Education): Bus x 4, With Driver to Muzium Negara, Sat, 19 Dec 2026, 7:30 am - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (81,24,'Driver assignment of request #7 from Norliza binti Abdul Rahman (Faculty of Education): Bus x 4, With Driver to Muzium Negara, Sat, 19 Dec 2026, 7:30 am - 6:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (82,4,'URGENT. New vehicle request waiting for your approval #8 from Muhammad Syafiq bin Zainal (Registrar Office): MPV x 1, With Driver to Universiti Selangor (UNISEL), Fri, 11 Dec 2026, 9:30 am - 1:00 pm.','staff/request.php?id=8',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (83,6,'URGENT. Request #8 from Muhammad Syafiq bin Zainal (Registrar Office): MPV x 1, With Driver to Universiti Selangor (UNISEL), Fri, 11 Dec 2026, 9:30 am - 1:00 pm is waiting for driver assignment.','admin/assign_driver.php?id=8',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (84,9,'Your vehicle request #8 was approved by the Head of Department.','staff/request.php?id=8',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (85,5,'New vehicle request waiting for your approval #9 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Van x 1, With Driver to Kem Bina Negara Bukit Tinggi, Wed, 16 Dec 2026, 8:00 am - Thu, 17 Dec 2026, 5:00 pm.','staff/request.php?id=9',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (86,1,'New vehicle request waiting for your approval #10 from Hajah Rohana binti Ismail (Faculty of Education): Car x 1, With Driver to Universiti Malaya, Tue, 15 Dec 2026, 10:00 am - 4:00 pm.','staff/request.php?id=10',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (87,7,'New vehicle request waiting for your approval #11 from Khairul Hafizi bin Jamal (Administration and Infrastructure Division (BPI)): Car x 1, With Driver to JPJ Shah Alam, Wed, 16 Dec 2026, 9:00 am - 12:00 pm.','staff/request.php?id=11',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (88,4,'New vehicle request waiting for your approval #12 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, Pay and Claim to Arkib Negara Malaysia, Mon, 14 Dec 2026, 9:00 am - 12:00 pm.','staff/request.php?id=12',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (89,7,'Request #12 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, Pay and Claim to Arkib Negara Malaysia, Mon, 14 Dec 2026, 9:00 am - 12:00 pm (Pay and Claim) is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (90,25,'Request #12 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, Pay and Claim to Arkib Negara Malaysia, Mon, 14 Dec 2026, 9:00 am - 12:00 pm (Pay and Claim) is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (91,24,'Request #12 from Muhammad Syafiq bin Zainal (Registrar Office): Car x 1, Pay and Claim to Arkib Negara Malaysia, Mon, 14 Dec 2026, 9:00 am - 12:00 pm (Pay and Claim) is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (92,9,'Your vehicle request #12 was approved by the Head of Department.','staff/request.php?id=12',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (93,9,'Your vehicle request #12 was approved by the Head of Admin. You can print the approval letter from the request.','staff/request.php?id=12',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (94,6,'Request #12 (Pay and Claim) was approved by the Head of Admin.','staff/request.php?id=12',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (95,6,'New Personal lorry request #13 from Ahmad Faizal bin Mohd Rashid (Administration and Infrastructure Division (BPI)): Lorry x 1, Self Drive to Taman Bukit Mewah, Fri, 18 Dec 2026, 8:00 am - 2:00 pm.','admin/assign_driver.php?id=13',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (96,7,'Personal Self Drive request #13 from Ahmad Faizal bin Mohd Rashid (Administration and Infrastructure Division (BPI)): Lorry x 1, Self Drive to Taman Bukit Mewah, Fri, 18 Dec 2026, 8:00 am - 2:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (97,25,'Personal Self Drive request #13 from Ahmad Faizal bin Mohd Rashid (Administration and Infrastructure Division (BPI)): Lorry x 1, Self Drive to Taman Bukit Mewah, Fri, 18 Dec 2026, 8:00 am - 2:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (98,24,'Personal Self Drive request #13 from Ahmad Faizal bin Mohd Rashid (Administration and Infrastructure Division (BPI)): Lorry x 1, Self Drive to Taman Bukit Mewah, Fri, 18 Dec 2026, 8:00 am - 2:00 pm is waiting for your approval.','admin/approvals.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (99,11,'Your vehicle request #13 was approved by the Head of Admin. You can print the approval letter from the request.','staff/request.php?id=13',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (100,6,'Request #13 (Self Drive) was approved by the Head of Admin.','staff/request.php?id=13',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (101,6,'New Personal lorry request #14 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Lorry x 1, With Driver to Kampung Sungai Merab, Mon, 21 Dec 2026, 9:00 am - 1:00 pm.','admin/assign_driver.php?id=14',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (102,4,'New vehicle request waiting for your approval #15 from Muhammad Syafiq bin Zainal (Registrar Office): MPV x 1, With Driver to Percetakan Nasional Malaysia, Tue, 15 Dec 2026, 9:00 am - 12:00 pm.','staff/request.php?id=15',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (103,9,'Your vehicle request #15 was rejected by Dr. Nor Azlina binti Hashim. Reason: The printer will deliver the certificates by courier.','staff/request.php?id=15',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (104,3,'New vehicle request waiting for your approval #16 from Norliza binti Abdul Rahman (Faculty of Education): Car x 1, With Driver to Cyberjaya Convention Centre, Thu, 17 Dec 2026, 8:30 am - 12:30 pm.','staff/request.php?id=16',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (105,3,'Vehicle request #16 (Cyberjaya Convention Centre, Thu, 17 Dec 2026, 8:30 am) was cancelled by Norliza binti Abdul Rahman (Staff). Reason: The seminar was postponed to next month.','staff/request.php?id=16',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (106,6,'Vehicle request #16 (Cyberjaya Convention Centre, Thu, 17 Dec 2026, 8:30 am) was cancelled by Norliza binti Abdul Rahman (Staff). Reason: The seminar was postponed to next month.','staff/request.php?id=16',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (107,5,'New vehicle request waiting for your approval #17 from Siti Aishah binti Mohd Yusof (Student Affairs Division): Car x 1, With Driver to Hospital Kajang, Mon, 14 Dec 2026, 9:00 am - 1:00 pm.','staff/request.php?id=17',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (108,7,'Driver assignment of internal task Refuelling, Fri, 11 Dec 2026, 8:00 am - 8:45 am (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (109,25,'Driver assignment of internal task Refuelling, Fri, 11 Dec 2026, 8:00 am - 8:45 am (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (110,24,'Driver assignment of internal task Refuelling, Fri, 11 Dec 2026, 8:00 am - 8:45 am (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (111,19,'New internal task: Refuelling, Fri, 11 Dec 2026, 8:00 am - 8:45 am, BGN 9595. Refuel bus BGN 9595 before the field trip','driver/task.php?id=22',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (112,6,'The Head of Admin approved internal task Refuelling, Fri, 11 Dec 2026, 8:00 am - 8:45 am (Fadzillah bin Mohd Noor).','admin/internal_tasks.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (113,7,'Driver assignment of internal task Test Drive, Sun, 13 Dec 2026, 2:00 pm - 3:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (114,25,'Driver assignment of internal task Test Drive, Sun, 13 Dec 2026, 2:00 pm - 3:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (115,24,'Driver assignment of internal task Test Drive, Sun, 13 Dec 2026, 2:00 pm - 3:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (116,7,'Driver assignment of internal task Workshop, Fri, 11 Dec 2026, 10:00 am - 12:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (117,25,'Driver assignment of internal task Workshop, Fri, 11 Dec 2026, 10:00 am - 12:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (118,24,'Driver assignment of internal task Workshop, Fri, 11 Dec 2026, 10:00 am - 12:00 pm (Fadzillah bin Mohd Noor) is waiting for your approval.','admin/approvals.php?tab=internal',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (119,19,'New internal task: Workshop, Fri, 11 Dec 2026, 10:00 am - 12:00 pm, BLC 9555. Service at 60,000 km','driver/task.php?id=24',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (120,6,'The Head of Admin approved internal task Workshop, Fri, 11 Dec 2026, 10:00 am - 12:00 pm (Fadzillah bin Mohd Noor).','admin/internal_tasks.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (121,6,'Task report: Workshop, Sun, 06 Dec 2026, 10:00 am by Fadzillah bin Mohd Noor. End mileage 60,466 km, fuel Full.','admin/task.php?id=24',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (122,7,'The welfare duty schedule of the week of 07 Dec 2026 is waiting for your approval.','admin/approvals.php?tab=welfare',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (123,25,'The welfare duty schedule of the week of 07 Dec 2026 is waiting for your approval.','admin/approvals.php?tab=welfare',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (124,24,'The welfare duty schedule of the week of 07 Dec 2026 is waiting for your approval.','admin/approvals.php?tab=welfare',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (125,11,'Welfare duty (24 hours) on Friday, 11 Dec 2026, vehicle BMV 952.','driver/task.php?id=25',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (126,19,'Welfare duty (24 hours) on Saturday, 12 Dec 2026, vehicle BLH 953.','driver/task.php?id=26',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (127,14,'Welfare duty (24 hours) on Sunday, 13 Dec 2026, vehicle BMV 952.','driver/task.php?id=27',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (128,6,'The Head of Admin approved the welfare duty schedule of the week of 07 Dec 2026.','admin/welfare.php?week=2026-12-07',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (129,7,'Schedule change: Siti Norzaharah binti Othman cannot work on 22 Dec 2026 - 23 Dec 2026. Reason: Family wedding in Kelantan','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (130,25,'Schedule change: Siti Norzaharah binti Othman cannot work on 22 Dec 2026 - 23 Dec 2026. Reason: Family wedding in Kelantan','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (131,24,'Schedule change: Siti Norzaharah binti Othman cannot work on 22 Dec 2026 - 23 Dec 2026. Reason: Family wedding in Kelantan','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (132,7,'Schedule change: Roslan bin Abdul Wahab cannot work on 25 Dec 2026. Reason: Court summons as a witness','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (133,25,'Schedule change: Roslan bin Abdul Wahab cannot work on 25 Dec 2026. Reason: Court summons as a witness','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (134,24,'Schedule change: Roslan bin Abdul Wahab cannot work on 25 Dec 2026. Reason: Court summons as a witness','admin/schedule_changes.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,0);
INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `link`, `date_sent`, `is_read`, `email_sent`) VALUES (135,17,'Your schedule change for 25 Dec 2026 was approved. You will not be given tasks on those dates.','driver/schedule_change.php',TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '13:52:59'),0,1);
UPDATE vehicle SET current_mileage = 48210, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 1;
UPDATE vehicle SET current_mileage = 31540, fuel_level = '3/4', status = 'Active' WHERE vehicle_id = 2;
UPDATE vehicle SET current_mileage = 152300, fuel_level = '1/2', status = 'Inactive' WHERE vehicle_id = 3;
UPDATE vehicle SET current_mileage = 60466, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 4;
UPDATE vehicle SET current_mileage = 22870, fuel_level = '3/4', status = 'Active' WHERE vehicle_id = 5;
UPDATE vehicle SET current_mileage = 98750, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 6;
UPDATE vehicle SET current_mileage = 143069, fuel_level = '1/2', status = 'Under Maintenance' WHERE vehicle_id = 7;
UPDATE vehicle SET current_mileage = 210400, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 8;
UPDATE vehicle SET current_mileage = 120750, fuel_level = '3/4', status = 'Active' WHERE vehicle_id = 9;
UPDATE vehicle SET current_mileage = 187320, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 10;
UPDATE vehicle SET current_mileage = 134800, fuel_level = '1/2', status = 'Active' WHERE vehicle_id = 11;
UPDATE vehicle SET current_mileage = 56200, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 12;
UPDATE vehicle SET current_mileage = 112504, fuel_level = '1/2', status = 'Active' WHERE vehicle_id = 13;
UPDATE vehicle SET current_mileage = 128650, fuel_level = '1/2', status = 'Active' WHERE vehicle_id = 14;
UPDATE vehicle SET current_mileage = 118400, fuel_level = '3/4', status = 'Active' WHERE vehicle_id = 15;
UPDATE vehicle SET current_mileage = 84320, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 16;
UPDATE vehicle SET current_mileage = 95600, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 17;
UPDATE vehicle SET current_mileage = 42150, fuel_level = 'Full', status = 'Active' WHERE vehicle_id = 18;
CREATE TRIGGER trg_history_no_update BEFORE UPDATE ON request_status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'request_status_history is insert-only';
SET FOREIGN_KEY_CHECKS = 1;
