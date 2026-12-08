-- Adds vehicle.photo and updates the fleet to the 18 real UIS vehicles with their photos.
-- Safe to run on an existing local or VPS database without deleting requests, tasks or users:
--   sudo mysql dsms_db < database/migrations/2026-12-08-vehicle-photos-and-uis-fleet.sql
-- Safe to run more than once (idempotent).

-- 1. Add photo column if missing
SET @has_photo := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vehicle'
      AND COLUMN_NAME = 'photo'
);
SET @sql := IF(
    @has_photo = 0,
    'ALTER TABLE vehicle ADD COLUMN photo VARCHAR(255) DEFAULT NULL AFTER vendor_name',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Replace old demo dummy plates in place (preserves vehicle_id foreign keys in task and vehicle_reservation)
UPDATE vehicle SET plate_no = 'BPV 9551', brand = 'Perodua', model = 'Bezza', fuel_type = 'Petrol', capacity = 5, licence_required = 'D', photo = 'assets/images/vehicles/fleet/bpv-9551.webp'
 WHERE plate_no = 'BDF 4400' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BPV 9551');

UPDATE vehicle SET plate_no = 'BLH 953', brand = 'Nissan', model = 'Sylphy', fuel_type = 'Petrol', capacity = 5, licence_required = 'D', photo = 'assets/images/vehicles/fleet/blh-953.webp'
 WHERE plate_no = 'BDG 5500' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BLH 953');

UPDATE vehicle SET plate_no = 'BKL 950', brand = 'Proton', model = 'Saga', fuel_type = 'Petrol', capacity = 5, licence_required = 'D', photo = 'assets/images/vehicles/fleet/bkl-950.webp'
 WHERE plate_no = 'BDF 7700' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BKL 950');

UPDATE vehicle SET plate_no = 'BLC 9555', brand = 'Nissan', model = 'Serena', fuel_type = 'Petrol', capacity = 7, licence_required = 'D', photo = 'assets/images/vehicles/fleet/blc-9555.webp'
 WHERE plate_no = 'BQA 1188' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BLC 9555');

UPDATE vehicle SET plate_no = 'BPT 9555', brand = 'Nissan', model = 'Serena', fuel_type = 'Petrol', capacity = 7, licence_required = 'D', photo = 'assets/images/vehicles/fleet/bpt-9555.webp'
 WHERE plate_no = 'BQB 2299' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BPT 9555');

UPDATE vehicle SET plate_no = 'BMV 952', brand = 'Toyota', model = 'Hiace', fuel_type = 'Diesel', capacity = 14, licence_required = 'D', photo = 'assets/images/vehicles/fleet/bmv-952.webp'
 WHERE plate_no = 'WA 2211 C' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BMV 952');

UPDATE vehicle SET plate_no = 'BKC 9955', brand = 'Nissan', model = 'Urvan', fuel_type = 'Diesel', capacity = 12, licence_required = 'D', photo = 'assets/images/vehicles/fleet/bkc-9955.webp'
 WHERE plate_no = 'WB 3322 D' AND NOT EXISTS (SELECT 1 FROM (SELECT plate_no FROM vehicle) t WHERE t.plate_no = 'BKC 9955');

-- 3. Update existing real UIS plates (attach photos and correct BLJ 9955 model to Daihatsu Gran Max)
UPDATE vehicle SET brand = 'Daihatsu', model = 'Gran Max', fuel_type = 'Petrol', photo = COALESCE(NULLIF(photo, ''), 'assets/images/vehicles/fleet/blj-9955.webp')
 WHERE plate_no = 'BLJ 9955';

-- 4. Ensure all 18 real UIS vehicles exist and have their fleet photos assigned
INSERT INTO vehicle (plate_no, type, brand, model, fuel_type, capacity, licence_required, current_mileage, fuel_level, status, is_vendor, photo) VALUES
 ('BPV 9551','Car','Perodua','Bezza','Petrol',5,'D',48210,'Full','Active',0,'assets/images/vehicles/fleet/bpv-9551.webp'),
 ('BLH 953','Car','Nissan','Sylphy','Petrol',5,'D',31540,'3/4','Active',0,'assets/images/vehicles/fleet/blh-953.webp'),
 ('BKL 950','Car','Proton','Saga','Petrol',5,'D',152300,'1/2','Inactive',0,'assets/images/vehicles/fleet/bkl-950.webp'),
 ('BKL 955','Car','Proton','Saga','Petrol',5,'D',112400,'3/4','Active',0,'assets/images/vehicles/fleet/bkl-955.webp'),
 ('BKL 995','Car','Proton','Saga','Petrol',5,'D',128650,'1/2','Active',0,'assets/images/vehicles/fleet/bkl-995.webp'),
 ('BLC 9555','MPV','Nissan','Serena','Petrol',7,'D',60415,'Full','Active',0,'assets/images/vehicles/fleet/blc-9555.webp'),
 ('BPT 9555','MPV','Nissan','Serena','Petrol',7,'D',22870,'3/4','Active',0,'assets/images/vehicles/fleet/bpt-9555.webp'),
 ('BMV 952','Van','Toyota','Hiace','Diesel',14,'D',98750,'Full','Active',0,'assets/images/vehicles/fleet/bmv-952.webp'),
 ('BMV 995','Van','Toyota','Hiace','Diesel',14,'D',84320,'Full','Active',0,'assets/images/vehicles/fleet/bmv-995.webp'),
 ('BKC 9955','Van','Nissan','Urvan','Diesel',12,'D',143020,'1/4','Under Maintenance',0,'assets/images/vehicles/fleet/bkc-9955.webp'),
 ('BKU 9555','Van','Nissan','Urvan','Diesel',12,'D',118400,'3/4','Active',0,'assets/images/vehicles/fleet/bku-9555.webp'),
 ('BGN 9595','Bus','Hino','RK8J','Diesel',44,'PSV',210400,'Full','Active',0,'assets/images/vehicles/fleet/bgn-9595.webp'),
 ('BNJ 9276','Bus','Hino','RN8J','Diesel',44,'PSV',120750,'3/4','Active',0,'assets/images/vehicles/fleet/bnj-9276.webp'),
 ('BKH 9555','Bus','Nissan','Civilian','Diesel',40,'PSV',187320,'Full','Active',0,'assets/images/vehicles/fleet/bkh-9555.webp'),
 ('BNE 3611','Bus','Hino','RN8J','Diesel',44,'PSV',95600,'Full','Active',0,'assets/images/vehicles/fleet/bne-3611.webp'),
 ('BHW 8595','Lorry','Daihatsu','Delta','Diesel',3,'GDL',134800,'1/2','Active',0,'assets/images/vehicles/fleet/bhw-8595.webp'),
 ('BLJ 9955','Lorry','Daihatsu','Gran Max','Petrol',3,'GDL',56200,'Full','Active',0,'assets/images/vehicles/fleet/blj-9955.webp'),
 ('BQC 9552','Lorry','Hino','300','Diesel',3,'GDL',42150,'Full','Active',0,'assets/images/vehicles/fleet/bqc-9552.webp')
ON DUPLICATE KEY UPDATE
 photo = COALESCE(NULLIF(photo, ''), VALUES(photo));

-- 5. Keep existing demo notification text consistent with the updated plates
UPDATE notification SET message = REPLACE(message, 'BDF 4400', 'BPV 9551') WHERE message LIKE '%BDF 4400%';
UPDATE notification SET message = REPLACE(message, 'BDG 5500', 'BLH 953')  WHERE message LIKE '%BDG 5500%';
UPDATE notification SET message = REPLACE(message, 'BQA 1188', 'BLC 9555') WHERE message LIKE '%BQA 1188%';
UPDATE notification SET message = REPLACE(message, 'WA 2211 C', 'BMV 952') WHERE message LIKE '%WA 2211 C%';
UPDATE notification SET message = REPLACE(message, 'WB 3322 D', 'BKC 9955') WHERE message LIKE '%WB 3322 D%';
