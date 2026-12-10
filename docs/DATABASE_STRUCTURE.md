# Struktur pangkalan data `dsms_db` (19 jadual)

Dijana daripada `database.sql`. PK = primary key, FK = foreign key, UQ = unique.

## Ringkasan hubungan (FK)

| Jadual | Lajur | Merujuk |
|---|---|---|
| `department` | `parent_department_id` | `department.department_id` |
| `driver` | `driver_id` | `user.user_id` |
| `driver_licence` | `driver_id` | `driver.driver_id` |
| `driver_replacement` | `approved_by` | `user.user_id` |
| `driver_replacement` | `new_driver_id` | `driver.driver_id` |
| `driver_replacement` | `old_driver_id` | `driver.driver_id` |
| `driver_replacement` | `task_id` | `task.task_id` |
| `notification` | `user_id` | `user.user_id` |
| `request` | `cancelled_by` | `user.user_id` |
| `request` | `department_id` | `department.department_id` |
| `request` | `hoa_id` | `user.user_id` |
| `request` | `hod_id` | `user.user_id` |
| `request` | `pickup_location_id` | `pickup_location.pickup_location_id` |
| `request` | `requester_id` | `user.user_id` |
| `request_status_history` | `changed_by` | `user.user_id` |
| `request_status_history` | `request_id` | `request.request_id` |
| `schedule_change` | `approved_by` | `user.user_id` |
| `schedule_change` | `driver_id` | `driver.driver_id` |
| `schedule_change` | `task_id` | `task.task_id` |
| `task` | `approved_by` | `user.user_id` |
| `task` | `assigned_by` | `user.user_id` |
| `task` | `driver_id` | `driver.driver_id` |
| `task` | `duty_id` | `welfare_duty.duty_id` |
| `task` | `request_id` | `request.request_id` |
| `task` | `vehicle_id` | `vehicle.vehicle_id` |
| `task` | `vendor_bus_id` | `vendor_bus.vendor_bus_id` |
| `task_report` | `task_id` | `task.task_id` |
| `task_report_change` | `changed_by` | `user.user_id` |
| `task_report_change` | `report_id` | `task_report.report_id` |
| `user` | `department_id` | `department.department_id` |
| `vehicle_reservation` | `request_id` | `request.request_id` |
| `vehicle_reservation` | `vehicle_id` | `vehicle.vehicle_id` |
| `vendor_bus` | `vendor_id` | `vendor.vendor_id` |
| `welfare_duty` | `created_by` | `user.user_id` |

## 1. `department`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `department_id` | int(11) | Tidak | PK |  | auto_increment |
| `department_name` | varchar(150) | Tidak | UQ |  |  |
| `parent_department_id` | int(11) | Ya | idx, FK → department.department_id | NULL | the department this department reports to; empty for top management |
| `status` | enum('Active','Inactive') | Tidak |  | 'Active' |  |

## 2. `user`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `user_id` | int(11) | Tidak | PK |  | auto_increment |
| `staff_id` | varchar(20) | Tidak | UQ |  |  |
| `name` | varchar(150) | Tidak |  |  |  |
| `email` | varchar(150) | Tidak | UQ |  | must end with the UIS email domain |
| `phone_no` | varchar(20) | Tidak |  |  |  |
| `address` | varchar(255) | Ya |  | NULL |  |
| `photo` | varchar(255) | Ya |  | NULL |  |
| `password_hash` | varchar(255) | Tidak |  |  | bcrypt |
| `department_id` | int(11) | Tidak | idx, FK → department.department_id |  |  |
| `role` | enum('Staff','Head of Department','Administrative Assistant','Head of Admin','Driver') | Tidak |  | 'Staff' |  |
| `pending_role` | enum('Head of Department') | Ya |  | NULL | Head of Department role waiting for confirmation |
| `failed_attempts` | tinyint(4) | Tidak |  | 0 |  |
| `locked_until` | datetime | Ya |  | NULL |  |
| `status` | enum('Active','Inactive') | Tidak |  | 'Active' |  |
| `created_at` | datetime | Tidak |  | current_timestamp() |  |

## 3. `driver`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `driver_id` | int(11) | Tidak | PK, FK → user.user_id |  | user ID of the driver |
| `licence_expiry` | date | Tidak |  |  |  |
| `join_date` | date | Tidak |  |  | date the driver joined UIS, used to count years of experience |
| `driver_category` | enum('Carpool','Management') | Tidak |  | 'Carpool' | Management drivers serve top management only |

## 4. `driver_licence`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `driver_id` | int(11) | Tidak | PK, FK → driver.driver_id |  |  |
| `licence_class` | enum('D','GDL','PSV') | Tidak | PK |  |  |

## 5. `vehicle`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `vehicle_id` | int(11) | Tidak | PK |  | auto_increment |
| `plate_no` | varchar(15) | Tidak | UQ |  |  |
| `type` | enum('Car','MPV','Van','Bus','Lorry') | Tidak | idx |  |  |
| `brand` | varchar(50) | Tidak |  |  |  |
| `model` | varchar(50) | Tidak |  |  |  |
| `fuel_type` | enum('Petrol','Diesel') | Tidak |  |  |  |
| `capacity` | smallint(6) | Tidak |  |  |  |
| `licence_required` | enum('D','GDL','PSV') | Tidak |  |  |  |
| `current_mileage` | int(11) | Tidak |  | 0 |  |
| `fuel_level` | enum('Full','3/4','1/2','1/4','Empty') | Tidak |  | 'Full' |  |
| `status` | enum('Active','Under Maintenance','Inactive') | Tidak |  | 'Active' |  |
| `is_vendor` | tinyint(4) | Tidak |  | 0 |  |
| `vendor_name` | varchar(150) | Ya |  | NULL |  |
| `photo` | varchar(255) | Ya |  | NULL |  |

## 6. `vendor`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `vendor_id` | int(11) | Tidak | PK |  | auto_increment |
| `name` | varchar(150) | Tidak |  |  |  |
| `location` | varchar(150) | Tidak |  |  |  |
| `phone_no` | varchar(30) | Tidak |  |  |  |

## 7. `pickup_location`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `pickup_location_id` | int(11) | Tidak | PK |  | auto_increment |
| `name` | varchar(150) | Tidak | UQ |  |  |
| `status` | enum('Active','Inactive') | Tidak |  | 'Active' | deactivated, never deleted |

## 8. `vendor_bus`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `vendor_bus_id` | int(11) | Tidak | PK |  | auto_increment |
| `vendor_id` | int(11) | Tidak | idx, FK → vendor.vendor_id |  |  |
| `plate_no` | varchar(15) | Tidak |  |  |  |
| `grant_copy_path` | varchar(255) | Tidak |  |  | PDF, JPG or PNG, up to 5 MB |
| `permit_copy_path` | varchar(255) | Tidak |  |  | PDF, JPG or PNG, up to 5 MB |
| `driver_name` | varchar(120) | Tidak |  |  |  |
| `driver_ic` | varchar(20) | Tidak |  |  |  |
| `driver_phone` | varchar(30) | Tidak |  |  |  |
| `licence_copy_path` | varchar(255) | Tidak |  |  | PDF, JPG or PNG, up to 5 MB |

## 9. `filter_rule`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `rule_id` | int(11) | Tidak | PK |  | auto_increment |
| `rule_code` | varchar(30) | Tidak | UQ |  | e.g. R01_ACTIVE |
| `rule_name` | varchar(100) | Tidak |  |  |  |
| `fact` | varchar(50) | Tidak |  |  | must be one of FactBuilder::FACTS |
| `operator` | varchar(10) | Tidak |  |  | one of =, !=, <, <=, >, >=, IN, NOT IN |
| `value` | varchar(100) | Tidak |  |  | compared value: text, number, list (a,b) or true/false |
| `sequence_no` | tinyint(4) | Tidak |  |  | order of execution |
| `is_active` | tinyint(1) | Tidak |  | 1 |  |
| `description` | varchar(255) | Ya |  | NULL | when the condition is TRUE the driver is REMOVED |

## 10. `request`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `request_id` | int(11) | Tidak | PK |  | auto_increment |
| `requester_id` | int(11) | Tidak | idx, FK → user.user_id |  |  |
| `department_id` | int(11) | Tidak | idx, FK → department.department_id |  | department of the requester at the time of the request |
| `vehicle_type` | enum('Car','MPV','Van','Bus','Lorry') | Tidak |  |  |  |
| `quantity` | tinyint(4) | Tidak |  | 1 |  |
| `driver_option` | enum('With Driver','Pay and Claim','Self Drive') | Tidak |  | 'With Driver' |  |
| `purpose_type` | enum('Official','Unofficial','Personal') | Tidak |  |  |  |
| `purpose` | varchar(255) | Tidak |  |  |  |
| `destination` | varchar(255) | Tidak |  |  |  |
| `address` | varchar(255) | Tidak |  |  |  |
| `dest_lat` | decimal(9,6) | Ya |  | NULL | pin of the destination (New Request map), for the driver's navigation |
| `dest_lng` | decimal(9,6) | Ya |  | NULL |  |
| `pickup_location_id` | int(11) | Ya | idx, FK → pickup_location.pickup_location_id | NULL | empty when the user selects Others |
| `pickup_location_other` | varchar(150) | Ya |  | NULL | typed by the user when Others is selected |
| `waiting_location` | varchar(150) | Tidak |  |  | the pickup name as text (read by pages, e-mails and driver messages) |
| `officer_name` | varchar(120) | Ya |  | NULL | person in charge for the trip; defaults to requester if blank |
| `officer_phone` | varchar(30) | Ya |  | NULL |  |
| `depart_datetime` | datetime | Tidak | idx |  |  |
| `return_datetime` | datetime | Tidak |  |  |  |
| `no_of_passengers` | smallint(6) | Tidak |  |  |  |
| `document_type` | enum('Minuted Invitation Letter','Minuted Instruction','Meeting Minutes','Working Paper with Budget') | Ya |  | NULL | empty for Personal requests |
| `document_path` | varchar(255) | Ya |  | NULL | PDF, JPG or PNG, up to 5 MB; empty for Personal requests |
| `distance_km` | decimal(7,1) | Ya |  | NULL |  |
| `charge` | decimal(8,2) | Ya |  | NULL |  |
| `is_urgent` | tinyint(4) | Tidak |  | 0 | 1 when the departure is less than 2 days away |
| `is_outstation` | tinyint(4) | Tidak |  | 0 | 1 when the return date is later than the departure date |
| `status` | enum('Pending','Approved by HoD','Driver Assigned','Approved','Rejected','Cancelled','Lapsed','Completed') | Tidak | idx | 'Pending' |  |
| `date_submitted` | datetime | Tidak |  | current_timestamp() |  |
| `reminder_sent` | tinyint(4) | Tidak |  | 0 |  |
| `hod_id` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `hod_approved_date` | datetime | Ya |  | NULL |  |
| `hoa_id` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `hoa_approved_date` | datetime | Ya |  | NULL |  |
| `reject_reason` | varchar(255) | Ya |  | NULL |  |
| `rejected_date` | datetime | Ya |  | NULL |  |
| `cancel_reason` | varchar(255) | Ya |  | NULL |  |
| `cancelled_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `cancelled_date` | datetime | Ya |  | NULL |  |

## 11. `vehicle_reservation`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `reservation_id` | int(11) | Tidak | PK |  | auto_increment |
| `request_id` | int(11) | Tidak | idx, FK → request.request_id |  |  |
| `vehicle_type` | enum('Car','MPV','Van','Bus','Lorry') | Tidak | idx |  |  |
| `vehicle_id` | int(11) | Ya | idx, FK → vehicle.vehicle_id | NULL | actual vehicle given by the Administrative Assistant; empty until a vehicle is chosen |
| `is_vendor` | tinyint(4) | Tidak |  | 0 | Vendor Bus Needed |
| `start_datetime` | datetime | Tidak |  |  | same as the departure time |
| `end_datetime` | datetime | Tidak |  |  | one hour after the return time |
| `status` | enum('Active','Released') | Tidak |  | 'Active' |  |

## 12. `welfare_duty`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `duty_id` | int(11) | Tidak | PK |  | auto_increment |
| `week_start_date` | date | Tidak | UQ |  | Monday of the week |
| `status` | enum('Waiting for Driver','Driver Assigned','Approved','Rejected') | Tidak |  | 'Waiting for Driver' |  |
| `created_by` | int(11) | Tidak | idx, FK → user.user_id |  |  |

## 13. `task`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `task_id` | int(11) | Tidak | PK |  | auto_increment |
| `task_source` | enum('Request','Internal','Welfare Duty') | Tidak | idx |  |  |
| `task_type` | enum('Workshop','Refuelling','Test Drive','Operations','Other') | Ya |  | NULL | internal tasks only |
| `trip_type` | enum('Outbound','Return') | Ya |  | NULL | request tasks only |
| `request_id` | int(11) | Ya | idx, FK → request.request_id | NULL |  |
| `duty_id` | int(11) | Ya | idx, FK → welfare_duty.duty_id | NULL |  |
| `vehicle_id` | int(11) | Ya | idx, FK → vehicle.vehicle_id | NULL | empty for a vendor bus |
| `driver_id` | int(11) | Ya | idx, FK → driver.driver_id | NULL | empty for a vendor bus |
| `vendor_bus_id` | int(11) | Ya | idx, FK → vendor_bus.vendor_bus_id | NULL | empty unless the task uses a vendor bus |
| `vendor_name` | varchar(150) | Ya |  | NULL | older vendor bus tasks (before vendor_bus) |
| `vendor_plate_no` | varchar(15) | Ya |  | NULL | older vendor bus tasks (before vendor_bus) |
| `start_datetime` | datetime | Tidak |  |  |  |
| `end_datetime` | datetime | Tidak |  |  | one hour after start by default |
| `description` | varchar(255) | Ya |  | NULL |  |
| `locations` | text | Ya |  | NULL | internal task destinations (one per line) |
| `waiting_point` | varchar(150) | Ya |  | NULL | internal task pickup/waiting location |
| `internal_officer_name` | varchar(120) | Ya |  | NULL |  |
| `internal_officer_phone` | varchar(30) | Ya |  | NULL |  |
| `status` | enum('Waiting for Driver','Driver Assigned','Approved','Rejected','Completed','Cancelled') | Tidak |  | 'Waiting for Driver' |  |
| `assigned_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `approved_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `approved_date` | datetime | Ya |  | NULL |  |
| `reject_reason` | varchar(255) | Ya |  | NULL |  |
| `rejected_date` | datetime | Ya |  | NULL |  |

## 14. `task_report`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `report_id` | int(11) | Tidak | PK |  | auto_increment |
| `task_id` | int(11) | Tidak | UQ, FK → task.task_id |  |  |
| `actual_depart` | datetime | Tidak |  |  |  |
| `actual_return` | datetime | Tidak |  |  |  |
| `end_mileage` | int(11) | Tidak |  |  |  |
| `fuel_level` | enum('Full','3/4','1/2','1/4','Empty') | Tidak |  |  |  |
| `vehicle_condition` | enum('Good','Problem') | Tidak |  | 'Good' |  |
| `problem_type` | varchar(50) | Ya |  | NULL |  |
| `problem_desc` | varchar(255) | Ya |  | NULL |  |
| `photo` | varchar(255) | Ya |  | NULL |  |
| `can_be_used` | tinyint(4) | Tidak |  | 1 |  |
| `submitted_date` | datetime | Tidak |  | current_timestamp() |  |

## 15. `task_report_change`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `change_id` | int(11) | Tidak | PK |  | auto_increment |
| `report_id` | int(11) | Tidak | idx, FK → task_report.report_id |  |  |
| `changed_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `changed_at` | datetime | Tidak |  | current_timestamp() |  |
| `changes` | text | Tidak |  |  | JSON: {field: [old, new]} |

## 16. `schedule_change`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `change_id` | int(11) | Tidak | PK |  | auto_increment |
| `driver_id` | int(11) | Tidak | idx, FK → driver.driver_id |  |  |
| `task_id` | int(11) | Ya | idx, FK → task.task_id | NULL | task affected by the change |
| `start_date` | date | Tidak |  |  |  |
| `end_date` | date | Tidak |  |  |  |
| `reason` | varchar(255) | Tidak |  |  |  |
| `status` | enum('Pending','Approved','Rejected') | Tidak |  | 'Pending' |  |
| `approved_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |
| `reject_reason` | varchar(255) | Ya |  | NULL |  |
| `decision_date` | datetime | Ya |  | NULL |  |

## 17. `driver_replacement`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `replacement_id` | int(11) | Tidak | PK |  | auto_increment |
| `task_id` | int(11) | Tidak | idx, FK → task.task_id |  |  |
| `old_driver_id` | int(11) | Tidak | idx, FK → driver.driver_id |  |  |
| `new_driver_id` | int(11) | Tidak | idx, FK → driver.driver_id |  |  |
| `reason` | varchar(255) | Tidak |  |  |  |
| `date_time` | datetime | Tidak | idx | current_timestamp() |  |
| `status` | enum('Pending','Approved','Rejected') | Tidak |  | 'Pending' |  |
| `approved_by` | int(11) | Ya | idx, FK → user.user_id | NULL |  |

## 18. `notification`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `notification_id` | int(11) | Tidak | PK |  | auto_increment |
| `user_id` | int(11) | Tidak | idx, FK → user.user_id |  |  |
| `message` | varchar(255) | Tidak |  |  |  |
| `link` | varchar(255) | Ya |  | NULL |  |
| `date_sent` | datetime | Tidak |  | current_timestamp() |  |
| `is_read` | tinyint(4) | Tidak |  | 0 |  |
| `email_sent` | tinyint(4) | Tidak |  | 0 |  |

## 19. `request_status_history`

| Lajur | Jenis | Null | Kunci | Lalai | Catatan |
|---|---|---|---|---|---|
| `history_id` | int(11) | Tidak | PK |  | auto_increment |
| `request_id` | int(11) | Tidak | idx, FK → request.request_id |  |  |
| `old_status` | varchar(30) | Ya |  | NULL |  |
| `new_status` | varchar(30) | Tidak |  |  |  |
| `changed_by` | int(11) | Ya | idx, FK → user.user_id | NULL | empty when the system made the change |
| `remark` | varchar(255) | Ya |  | NULL |  |
| `changed_at` | datetime | Tidak |  | current_timestamp() |  |
