# Database Structure — `dsms_db` (18 Tables)

All tables use **InnoDB** (transactions & foreign keys) and **utf8mb4** (`utf8mb4_unicode_ci`). Records for departments, users, vehicles, and pickup locations are never hard-deleted (they are set to `Inactive`).

Schema source: `database.sql`
Latest cleanup migration (idempotent): `database/migrations/2026-12-11-schema-cleanup.sql`

## Table Index (18 Tables)

| # | Table | Purpose |
|---|---|---|
| 1 | `department` | Organizational hierarchy (`parent_department_id` self-FK for HoD approval routing). |
| 2 | `user` | All accounts (Staff, Head of Department, Administrative Assistant, Head of Admin, Driver). |
| 3 | `driver` | Driver-specific profile (`join_date`, `driver_category`: Carpool / Management). 1:1 with `user`. |
| 4 | `driver_licence` | Per-class driver licences (`D`, `GDL`, `PSV`) with **individual `licence_expiry` per class**. |
| 5 | `vehicle` | UIS fleet vehicles (plate, type, specs, mileage, fuel, status, `photo`). |
| 6 | `vendor` | External bus vendors (`name`, `location`, `phone_no`). |
| 7 | `pickup_location` | Active/Inactive UIS pickup locations managed by AA (UC034). |
| 8 | `vendor_bus` | Hired vendor bus & driver details plus grant, permit, and licence document paths. |
| 9 | `filter_rule` | Data-driven Stage 1 filter rules for UC009 driver recommendation (`RuleEngine`). |
| 10 | `request` | Vehicle requests (trip period, destination + optional pin, pickup FK/other, purpose, urgency, outstation, approval audit). |
| 11 | `welfare_duty` | Weekly 24-hour standby welfare duty schedule headers (unique by Monday `week_start_date`). |
| 12 | `task` | All scheduled work: Request outbound/return trips, Internal tasks (`Workshop`, `Refuelling`, `Test Drive`, `Operations`, `Other`), and Welfare Duty days. |
| 13 | `task_report` | Driver trip report per task (actual times, end mileage, fuel level, condition/problem). |
| 14 | `task_report_change` | Insert-only audit log of same-day edits to `task_report` (JSON diff). |
| 15 | `schedule_change` | Driver unavailability / task-removal requests decided by Head of Admin (UC022/UC027). |
| 16 | `driver_replacement` | Driver replacement audit records for approved tasks (UC008/UC026). |
| 17 | `notification` | In-app notifications and email delivery/retry tracking (UC019, UC029–UC030). |
| 18 | `request_status_history` | Insert-only audit log of every request status change (protected by `BEFORE UPDATE` and `BEFORE DELETE` triggers). |

> **Removed in latest cleanup:** `vehicle_reservation` table (availability is computed dynamically by `Vehicle::unitsLeft()`), `vehicle.is_vendor`, `vehicle.vendor_name`, `task.vendor_name`, `task.vendor_plate_no`, `request.waiting_location`, and `driver.licence_expiry`.

---

## Key Table Definitions

### 1. `department`
- `department_id` INT PK AUTO_INCREMENT
- `department_name` VARCHAR(150) NOT NULL UNIQUE
- `parent_department_id` INT NULL FK → `department(department_id)`
- `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'

### 2. `user`
- `user_id` INT PK AUTO_INCREMENT
- `staff_id` VARCHAR(20) NOT NULL UNIQUE
- `name` VARCHAR(150) NOT NULL
- `email` VARCHAR(150) NOT NULL UNIQUE
- `phone_no` VARCHAR(20) NOT NULL
- `address` VARCHAR(255) NULL
- `photo` VARCHAR(255) NULL
- `password_hash` VARCHAR(255) NOT NULL (bcrypt)
- `department_id` INT NOT NULL FK → `department(department_id)`
- `role` ENUM('Staff','Head of Department','Administrative Assistant','Head of Admin','Driver') NOT NULL DEFAULT 'Staff'
- `pending_role` ENUM('Head of Department') NULL
- `failed_attempts` TINYINT NOT NULL DEFAULT 0
- `locked_until` DATETIME NULL
- `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'
- `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP

### 3. `driver`
- `driver_id` INT PK FK → `user(user_id)`
- `join_date` DATE NOT NULL (used to calculate years of experience)
- `driver_category` ENUM('Carpool','Management') NOT NULL DEFAULT 'Carpool'

### 4. `driver_licence`
- `driver_id` INT NOT NULL FK → `driver(driver_id)`
- `licence_class` ENUM('D','GDL','PSV') NOT NULL
- `licence_expiry` DATE NOT NULL (per-class expiry checked against trip end date in `FactBuilder`)
- PRIMARY KEY (`driver_id`, `licence_class`)

### 5. `vehicle`
- `vehicle_id` INT PK AUTO_INCREMENT
- `plate_no` VARCHAR(15) NOT NULL UNIQUE
- `type` ENUM('Car','MPV','Van','Bus','Lorry') NOT NULL
- `brand` VARCHAR(50) NOT NULL
- `model` VARCHAR(50) NOT NULL
- `fuel_type` ENUM('Petrol','Diesel') NOT NULL
- `capacity` SMALLINT NOT NULL CHECK (`capacity` > 0)
- `licence_required` ENUM('D','GDL','PSV') NOT NULL
- `current_mileage` INT NOT NULL DEFAULT 0
- `fuel_level` ENUM('Full','3/4','1/2','1/4','Empty') NOT NULL DEFAULT 'Full'
- `status` ENUM('Active','Under Maintenance','Inactive') NOT NULL DEFAULT 'Active'
- `photo` VARCHAR(255) NULL

### 6. `vendor`
- `vendor_id` INT PK AUTO_INCREMENT
- `name` VARCHAR(150) NOT NULL
- `location` VARCHAR(150) NOT NULL
- `phone_no` VARCHAR(30) NOT NULL

### 7. `pickup_location`
- `pickup_location_id` INT PK AUTO_INCREMENT
- `name` VARCHAR(150) NOT NULL UNIQUE
- `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'

### 8. `vendor_bus`
- `vendor_bus_id` INT PK AUTO_INCREMENT
- `vendor_id` INT NOT NULL FK → `vendor(vendor_id)`
- `plate_no` VARCHAR(15) NOT NULL
- `grant_copy_path` VARCHAR(255) NOT NULL
- `permit_copy_path` VARCHAR(255) NOT NULL
- `driver_name` VARCHAR(120) NOT NULL
- `driver_ic` VARCHAR(20) NOT NULL
- `driver_phone` VARCHAR(30) NOT NULL
- `licence_copy_path` VARCHAR(255) NOT NULL

### 9. `filter_rule`
- `rule_id` INT PK AUTO_INCREMENT
- `rule_code` VARCHAR(30) NOT NULL UNIQUE
- `rule_name` VARCHAR(100) NOT NULL
- `fact` VARCHAR(50) NOT NULL (`FactBuilder::FACTS`)
- `operator` VARCHAR(10) NOT NULL (`=`, `!=`, `<`, `<=`, `>`, `>=`, `IN`, `NOT IN`)
- `value` VARCHAR(100) NOT NULL
- `sequence_no` TINYINT NOT NULL
- `is_active` TINYINT(1) NOT NULL DEFAULT 1
- `description` VARCHAR(255) NULL

### 10. `request`
- `request_id` INT PK AUTO_INCREMENT
- `requester_id` INT NOT NULL FK → `user(user_id)`
- `department_id` INT NOT NULL FK → `department(department_id)`
- `vehicle_type` ENUM('Car','MPV','Van','Bus','Lorry') NOT NULL
- `quantity` TINYINT NOT NULL DEFAULT 1 CHECK (`quantity` > 0)
- `driver_option` ENUM('With Driver','Pay and Claim','Self Drive') NOT NULL DEFAULT 'With Driver'
- `purpose_type` ENUM('Official','Unofficial','Personal') NOT NULL
- `purpose` VARCHAR(255) NOT NULL
- `destination` VARCHAR(255) NOT NULL
- `address` VARCHAR(255) NOT NULL
- `dest_lat` DECIMAL(9,6) NULL, `dest_lng` DECIMAL(9,6) NULL
- `pickup_location_id` INT NULL FK → `pickup_location(pickup_location_id)`
- `pickup_location_other` VARCHAR(150) NULL (used when `pickup_location_id` is NULL; pickup name resolved via `COALESCE(NULLIF(pl.name, ''), r.pickup_location_other)`)
- `officer_name` VARCHAR(120) NULL, `officer_phone` VARCHAR(30) NULL
- `depart_datetime` DATETIME NOT NULL, `return_datetime` DATETIME NOT NULL CHECK (`return_datetime` > `depart_datetime`)
- `no_of_passengers` SMALLINT NOT NULL CHECK (`no_of_passengers` > 0)
- `document_type` ENUM('Minuted Invitation Letter','Minuted Instruction','Meeting Minutes','Working Paper with Budget') NULL
- `document_path` VARCHAR(255) NULL
- `distance_km` DECIMAL(7,1) NULL, `charge` DECIMAL(8,2) NULL
- `is_urgent` TINYINT NOT NULL DEFAULT 0 (date-based: departure date < 2 days after submission date)
- `is_outstation` TINYINT NOT NULL DEFAULT 0 (automatic: return date > departure date)
- `status` ENUM('Pending','Approved by HoD','Driver Assigned','Approved','Rejected','Cancelled','Lapsed','Completed') NOT NULL DEFAULT 'Pending'
- `date_submitted` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
- `reminder_sent` TINYINT NOT NULL DEFAULT 0
- `hod_id` INT NULL FK → `user(user_id)`, `hod_approved_date` DATETIME NULL
- `hoa_id` INT NULL FK → `user(user_id)`, `hoa_approved_date` DATETIME NULL
- `reject_reason` VARCHAR(255) NULL, `rejected_date` DATETIME NULL
- `cancel_reason` VARCHAR(255) NULL, `cancelled_by` INT NULL FK → `user(user_id)`, `cancelled_date` DATETIME NULL

### 11. `welfare_duty`
- `duty_id` INT PK AUTO_INCREMENT
- `week_start_date` DATE NOT NULL UNIQUE
- `status` ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected') NOT NULL DEFAULT 'Waiting for Driver'
- `created_by` INT NOT NULL FK → `user(user_id)`

### 12. `task`
- `task_id` INT PK AUTO_INCREMENT
- `task_source` ENUM('Request','Internal','Welfare Duty') NOT NULL
- `task_type` ENUM('Workshop','Refuelling','Test Drive','Operations','Other') NULL
- `trip_type` ENUM('Outbound','Return') NULL
- `request_id` INT NULL FK → `request(request_id)`
- `duty_id` INT NULL FK → `welfare_duty(duty_id)`
- `vehicle_id` INT NULL FK → `vehicle(vehicle_id)` (NULL for vendor bus)
- `driver_id` INT NULL FK → `driver(driver_id)` (NULL for vendor bus or unassigned)
- `vendor_bus_id` INT NULL FK → `vendor_bus(vendor_bus_id)` (vendor name & plate resolved via JOIN to `vendor_bus` + `vendor`)
- `start_datetime` DATETIME NOT NULL, `end_datetime` DATETIME NOT NULL
- `description` VARCHAR(255) NULL
- `locations` TEXT NULL
- `waiting_point` VARCHAR(150) NULL
- `internal_officer_name` VARCHAR(120) NULL, `internal_officer_phone` VARCHAR(30) NULL
- `status` ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected','Completed','Cancelled') NOT NULL DEFAULT 'Waiting for Driver'
- `assigned_by` INT NULL FK → `user(user_id)`
- `approved_by` INT NULL FK → `user(user_id)`, `approved_date` DATETIME NULL
- `reject_reason` VARCHAR(255) NULL, `rejected_date` DATETIME NULL

### 13–18. Supporting & Audit Tables
- **`task_report`**: `report_id` PK, `task_id` UNIQUE FK → `task`, `actual_depart`, `actual_return` (`CHECK actual_return > actual_depart`), `end_mileage`, `fuel_level`, `vehicle_condition`, `problem_type`, `problem_desc`, `photo`, `can_be_used`, `submitted_date`.
- **`task_report_change`**: `change_id` PK, `report_id` FK → `task_report`, `changed_by` FK → `user`, `changed_at`, `changes` (JSON).
- **`schedule_change`**: `change_id` PK, `driver_id` FK → `driver`, `task_id` FK → `task`, `start_date`, `end_date` (`CHECK end_date >= start_date`), `reason`, `status`, `approved_by` FK → `user`, `reject_reason`, `decision_date`.
- **`driver_replacement`**: `replacement_id` PK, `task_id` FK → `task`, `old_driver_id` FK → `driver`, `new_driver_id` FK → `driver`, `reason`, `date_time`, `status`, `approved_by` FK → `user`.
- **`notification`**: `notification_id` PK, `user_id` FK → `user`, `message`, `link`, `date_sent`, `is_read`, `email_sent`.
- **`request_status_history`**: `history_id` PK, `request_id` FK → `request`, `old_status`, `new_status`, `changed_by` FK → `user`, `remark`, `changed_at`. Protected by `trg_history_no_update` and `trg_history_no_delete` triggers.

## Entity Relationships Overview

```
department ──< user ──1:1── driver ──< driver_licence (per-class expiry)
    │            │             │
    │            ├──< request ─┴──< task ──1:1── task_report ──< task_report_change
    │            │      │            │
    │            │      │            ├──> vehicle
    │            │      │            ├──> vendor_bus ──> vendor
    │            │      │            ├──> welfare_duty
    │            │      │            ├──< driver_replacement
    │            │      │            └──< schedule_change
    │            │      ├──> pickup_location
    │            │      └──< request_status_history (insert-only)
    │            └──< notification
    └── (self-parent)          filter_rule (standalone UC009 Stage 1 config)
```
