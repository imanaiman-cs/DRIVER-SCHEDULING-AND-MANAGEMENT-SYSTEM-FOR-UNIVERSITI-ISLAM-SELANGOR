-- Adds the pin of the destination to request (shown to the driver with Google Maps / Waze buttons).
-- The system adds these columns by itself on the first New Request or driver task page; run this file only
-- if the database user may not ALTER tables:   sudo mysql dsms_db < database/migrations/2026-12-01-request-dest-coords.sql
-- It does not change or delete any data. Running it twice gives "Duplicate column name" and changes nothing.
ALTER TABLE request
  ADD COLUMN dest_lat DECIMAL(9,6) DEFAULT NULL COMMENT 'pin of the destination (New Request map), for the driver''s navigation' AFTER address,
  ADD COLUMN dest_lng DECIMAL(9,6) DEFAULT NULL AFTER dest_lat;
