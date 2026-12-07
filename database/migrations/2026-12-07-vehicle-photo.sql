-- Optional photo of a vehicle (uploaded by the Administrative Assistant when adding or updating a vehicle).
-- The system adds this column by itself the first time it is needed; run this file only if the database user
-- may not ALTER tables:   sudo mysql dsms_db < database/migrations/2026-12-07-vehicle-photo.sql
-- It does not change or delete any data. Run it once (it fails harmlessly if the column already exists).
ALTER TABLE `vehicle` ADD COLUMN `photo` VARCHAR(255) DEFAULT NULL;
