-- ============================================================
-- Migration: 2026-12-11-schema-cleanup.sql
-- Cleans up dsms_db to match the updated SRS/SDD (18 tables):
--   1. DROP TABLE vehicle_reservation (hold is computed live via Vehicle::unitsLeft)
--   2. DROP vehicle.is_vendor and vehicle.vendor_name (keep vehicle.photo)
--   3. Move task.vendor_name / task.vendor_plate_no into vendor + vendor_bus, then DROP both
--   4. Backfill request.pickup_location_id / pickup_location_other from request.waiting_location, then DROP waiting_location
--   5. Move licence_expiry from driver to driver_licence (one expiry per licence class), then DROP driver.licence_expiry
--   (Keeps vehicle.photo and task.task_type 'Operations'.)
--
-- Safe to run more than once (idempotent).
-- Usage: mysql -uroot dsms_db < database/migrations/2026-12-11-schema-cleanup.sql
-- ============================================================

DELIMITER //

DROP PROCEDURE IF EXISTS dsms_drop_column//
CREATE PROCEDURE dsms_drop_column(IN t VARCHAR(64), IN c VARCHAR(64))
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) = 1 THEN
    SET @s = CONCAT('ALTER TABLE `', t, '` DROP COLUMN `', c, '`');
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END//

DROP PROCEDURE IF EXISTS dsms_migrate_licence_expiry//
CREATE PROCEDURE dsms_migrate_licence_expiry()
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'driver_licence' AND COLUMN_NAME = 'licence_expiry') = 0 THEN
    ALTER TABLE `driver_licence` ADD COLUMN `licence_expiry` DATE DEFAULT NULL AFTER `licence_class`;
  END IF;

  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'driver' AND COLUMN_NAME = 'licence_expiry') = 1 THEN
    SET @s = 'UPDATE `driver_licence` dl JOIN `driver` d ON d.driver_id = dl.driver_id SET dl.licence_expiry = d.licence_expiry WHERE dl.licence_expiry IS NULL';
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;

  UPDATE `driver_licence` SET `licence_expiry` = CURDATE() WHERE `licence_expiry` IS NULL;
  ALTER TABLE `driver_licence` MODIFY COLUMN `licence_expiry` DATE NOT NULL;

  CALL dsms_drop_column('driver', 'licence_expiry');
END//

DROP PROCEDURE IF EXISTS dsms_migrate_task_vendor//
CREATE PROCEDURE dsms_migrate_task_vendor()
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'task' AND COLUMN_NAME = 'vendor_name') = 1
     AND (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'task' AND COLUMN_NAME = 'vendor_plate_no') = 1 THEN
    SET @s1 = "INSERT INTO `vendor` (`name`, `location`, `phone_no`)
               SELECT DISTINCT TRIM(t.vendor_name), '-', '-'
               FROM `task` t
               WHERE t.vendor_bus_id IS NULL AND t.vendor_name IS NOT NULL AND TRIM(t.vendor_name) <> ''
                 AND NOT EXISTS (SELECT 1 FROM `vendor` v WHERE v.name = TRIM(t.vendor_name))";
    PREPARE st FROM @s1; EXECUTE st; DEALLOCATE PREPARE st;

    SET @s2 = "INSERT INTO `vendor_bus` (`vendor_id`, `plate_no`, `grant_copy_path`, `permit_copy_path`, `driver_name`, `driver_ic`, `driver_phone`, `licence_copy_path`)
               SELECT DISTINCT v.vendor_id, COALESCE(NULLIF(TRIM(t.vendor_plate_no), ''), 'UNKNOWN'), '', '', '-', '-', '-', ''
               FROM `task` t
               JOIN `vendor` v ON v.name = TRIM(t.vendor_name)
               WHERE t.vendor_bus_id IS NULL AND t.vendor_name IS NOT NULL AND TRIM(t.vendor_name) <> ''
                 AND NOT EXISTS (
                   SELECT 1 FROM `vendor_bus` vb
                   WHERE vb.vendor_id = v.vendor_id
                     AND vb.plate_no = COALESCE(NULLIF(TRIM(t.vendor_plate_no), ''), 'UNKNOWN')
                 )";
    PREPARE st FROM @s2; EXECUTE st; DEALLOCATE PREPARE st;

    SET @s3 = "UPDATE `task` t
               JOIN `vendor` v ON v.name = TRIM(t.vendor_name)
               JOIN `vendor_bus` vb ON vb.vendor_id = v.vendor_id
                 AND vb.plate_no = COALESCE(NULLIF(TRIM(t.vendor_plate_no), ''), 'UNKNOWN')
               SET t.vendor_bus_id = vb.vendor_bus_id
               WHERE t.vendor_bus_id IS NULL AND t.vendor_name IS NOT NULL AND TRIM(t.vendor_name) <> ''";
    PREPARE st FROM @s3; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;

  CALL dsms_drop_column('task', 'vendor_name');
  CALL dsms_drop_column('task', 'vendor_plate_no');
END//

DROP PROCEDURE IF EXISTS dsms_migrate_waiting_location//
CREATE PROCEDURE dsms_migrate_waiting_location()
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'request' AND COLUMN_NAME = 'waiting_location') = 1 THEN
    SET @s1 = "UPDATE `request` r
               JOIN `pickup_location` pl ON pl.name = r.waiting_location
               SET r.pickup_location_id = pl.pickup_location_id
               WHERE r.pickup_location_id IS NULL
                 AND (r.pickup_location_other IS NULL OR r.pickup_location_other = '')";
    PREPARE st FROM @s1; EXECUTE st; DEALLOCATE PREPARE st;

    SET @s2 = "UPDATE `request`
               SET pickup_location_other = waiting_location
               WHERE pickup_location_id IS NULL
                 AND (pickup_location_other IS NULL OR pickup_location_other = '')
                 AND waiting_location IS NOT NULL AND waiting_location <> ''";
    PREPARE st FROM @s2; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;

  CALL dsms_drop_column('request', 'waiting_location');
END//

DELIMITER ;

-- 1. Drop vehicle_reservation
DROP TABLE IF EXISTS `vehicle_reservation`;

-- 2. Drop vehicle.is_vendor and vehicle.vendor_name (keep vehicle.photo)
CALL dsms_drop_column('vehicle', 'is_vendor');
CALL dsms_drop_column('vehicle', 'vendor_name');

-- 3. Move task.vendor_name / task.vendor_plate_no into vendor + vendor_bus, then drop both
CALL dsms_migrate_task_vendor();

-- 4. Backfill pickup_location_id / pickup_location_other and drop request.waiting_location
CALL dsms_migrate_waiting_location();

-- 5. Move licence_expiry from driver to driver_licence, then drop driver.licence_expiry
CALL dsms_migrate_licence_expiry();

-- Clean up helper procedures
DROP PROCEDURE IF EXISTS dsms_drop_column;
DROP PROCEDURE IF EXISTS dsms_migrate_licence_expiry;
DROP PROCEDURE IF EXISTS dsms_migrate_task_vendor;
DROP PROCEDURE IF EXISTS dsms_migrate_waiting_location;
