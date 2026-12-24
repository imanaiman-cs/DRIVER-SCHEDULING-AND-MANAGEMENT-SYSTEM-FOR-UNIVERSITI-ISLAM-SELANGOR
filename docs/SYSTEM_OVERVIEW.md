# System Overview — Driver Scheduling & Management System (DSMS)

Universiti Islam Selangor (UIS) — Vehicle Section (Bahagian Pentadbiran & Infrastruktur, BPI).

DSMS manages official, unofficial, and personal vehicle requests, fleet availability, driver scheduling and recommendation, internal tasks, weekly welfare standby duty, schedule changes, trip reporting, and monthly reporting.

## 1. Three-Layer Architecture

| Layer | Location | Responsibility |
|---|---|---|
| **View Layer** | `admin/`, `staff/`, `supervisor/`, `driver/`, root account pages (`login.php`, `register.php`, `forgot_password.php`, `profile.php`, `notifications.php`, `help.php`), `includes/ui.php`, `includes/sidebar.php` | Renders DaisyUI/Tailwind HTML and submits POST actions to the Domain Layer. Contains **no SQL** (verified automatically by `tests/e2e_flow.py`). |
| **Domain Layer** | `app/domain/` | Business rules, workflows, validation, rule-based driver recommendation, notifications, and scheduled jobs. |
| **Data Access Layer** | `app/data/` | PDO wrapper (`Database`) plus one model class per table (all prepared statements). |

### Domain Layer Classes (`app/domain/`, `SDD_CLASS_201–215`)
- `AccountController` — authentication, lockouts, UIS email verification, registration (UC013–UC016), staff/driver account CRUD, per-class driver licence validation, HoD role confirmation, deactivation guards (UC001, UC031–UC033).
- `VehicleController` — vehicle CRUD, mileage/fuel/status updates, booking inspection & reassignment before maintenance/deactivation, `freeForRequest()` (UC002), and active pickup location management (`listLocations`, `addLocation`, `updateLocation`, `deactivateLocation`, UC034, AA or HOA).
- `RequestController` — availability check (`Vehicle::unitsLeft`), passenger range validation & admin override, date-based urgency, automatic outstation calculation, transactional FCFS submission (`Vehicle::lockActiveByType`), request listing/filtering, cancellation, approval letters (UC017, UC018, UC021).
- `ApprovalController` — HoD & HoA request approval/rejection, driver assignment approval/rejection, driver replacement approval/rejection, schedule change approval/rejection (UC025–UC028).
- `AssignmentController` — waiting queues (Urgent first, then FCFS), `requestUnits()`, vehicle & driver assignment for requests/internal tasks/welfare duty, vendor bus recording with grant/permit/licence uploads, Select Management Driver on any request, driver replacement (UC003, UC005, UC007, UC008).
- `RecommendationService` + `RuleEngine` + `FactBuilder` — two-stage driver recommendation (UC009).
- `TaskController` — internal task CRUD (Workshop, Refuelling, Test Drive, Operations, Other) and weekly welfare duty schedule CRUD (UC004, UC006, AA or HOA).
- `DriverTaskController` — driver's assigned tasks, same-day-editable task reports with edit history, and schedule change requests (UC022–UC024).
- `ReportController` — driver schedule calendar (`getSchedule`) and monthly reports (Driver Workload, Driver Replacement, Vehicle Usage) with print, PDF, and Excel exports (UC010–UC012).
- `NotificationService` + `EmailTemplate` + `DriverMessage` — in-app notifications (UC029–UC030), HTML email for staff/HoD/AA/HoA (UC019), and WhatsApp (OpenWA) messages in Malay for drivers.
- `ScheduledJob` — hourly cron (`cron/run_jobs.php`, plus throttled 5-minute web execution): 24 h approval reminders (UC020), request lapsing, trip completion, and failed email retries.

### Data Access Layer Classes (`app/data/`, `SDD_CLASS_301–318`)
`Database`, `User`, `Driver` (+ `driver_licence`), `Department`, `Vehicle`, `Request`, `RequestStatusHistory`, `Task`, `WelfareDuty`, `TaskReport`, `ScheduleChange`, `DriverReplacement`, `Notification`, `TaskReportChange`, `Vendor`, `PickupLocation`, `VendorBus`, `FilterRule`.

> Note: `VehicleReservation` and the `vehicle_reservation` table have been removed. Fleet availability and first-submitted, first-served holds are computed directly from `vehicle`, `request`, and `task` via `Vehicle::unitsLeft()`.

## 2. Actors & Role Permissions (SRS)

| Role | Permitted Use Cases |
|---|---|
| **Staff** | Register (UC013–UC014), Reset Password (UC015), Profile (UC016), Submit/View/Cancel Request (UC017, UC018, UC021), Notifications (UC029–UC030). |
| **Head of Department (HoD)** | Everything Staff does + Approve/Reject/Cancel Department Requests (UC025, UC028) for own department and heads of child departments. One HoD per department (confirmed by AA). |
| **Driver** | Everything Staff does (plus Self Drive Lorry if holding a valid GDL licence) + View Assigned Tasks (UC023), Task Report (UC024), Request Schedule Change (UC022). |
| **Administrative Assistant (AA)** | Submit/View/Cancel own requests (routed to HoA as head of BPI) + **AA-only:** Manage Staff & Driver Accounts (UC001, UC031–UC033), Manage Vehicles (UC002), Assign Request Task (UC003), Manage & Assign Internal Tasks (UC004, UC005), Manage & Assign Welfare Duty (UC006, UC007), Replace Driver (UC008), Manage Pickup Locations (UC034) + **Shared with HoA:** View Driver Schedule (UC010), View/Export Reports (UC011–UC012), View All Requests (UC017). |
| **Head of Admin (HoA)** | Submit/View/Cancel own requests (routed to parent department head, Registrar Office) + Approve/Reject BPI requests as head of BPI (UC025), Approve/Reject Driver Assignments, Internal Tasks, Welfare Duty Schedules, Driver Replacements, Pay and Claim & Self Drive requests (UC025 A2, UC026, UC028), Approve/Reject Schedule Changes (UC027) + View Driver Schedule (UC010), View All Requests (UC017), View/Export Reports (UC011–UC012). **Cannot** access UC001, UC002, UC003, UC004, UC005, UC006, UC007, UC008, or UC034. |

## 3. Core Workflows & Business Rules

### 3.1 Vehicle Request & FCFS Availability (UC018)
1. **Period & Passengers**: Requester enters departure/return date & time and passenger count.
2. **Computed Units Left (`Vehicle::unitsLeft`)**:
   ```
   unitsLeft(type, start, end) = max(0,
       COUNT(active vehicles of type)
     - SUM(request.quantity for active non-Pay-and-Claim requests of type overlapping [start, end] with 1-hour return buffer)
     - COUNT(DISTINCT task.vehicle_id for non-Rejected/non-Cancelled Internal & Welfare Duty tasks of type overlapping [start, end])
   )
   ```
   Active request statuses: `Pending`, `Approved by HoD`, `Driver Assigned`, `Approved`.
3. **Concurrency-Safe FCFS Submit**: Inside a database transaction, `Vehicle::lockActiveByType($type)` (`SELECT ... FOR UPDATE`) serializes concurrent submissions for that vehicle type, recomputes `Vehicle::unitsLeft()`, and inserts into `request`. If insufficient units remain (for non-Bus types), submission fails with `"The vehicles are no longer available."`. For Buses, units above `unitsLeft` remain **Vendor Bus Needed**.
4. **Automatic Release**: When a request becomes `Rejected`, `Cancelled`, or `Lapsed` — or an Internal/Welfare task is deleted/cancelled/rejected — it automatically drops out of `Vehicle::unitsLeft()`. No reservation rows or `release()` calls exist.
5. **Urgent Flag (Date-Based)**: `is_urgent = 1` when `departure_date - submission_date < 2 days` (`URGENT_DAYS = 2`, calendar-date difference, not 48 hours).
6. **Outstation Flag (Automatic Only)**: `is_outstation = 1` strictly when `return_date > depart_date`. There is no manual checkbox.
7. **Pickup Location**: Selected from active `pickup_location` rows or `Other` (`pickup_location_other`). Displayed across pages, emails, and WhatsApp messages via `LEFT JOIN pickup_location` (`COALESCE(NULLIF(pl.name, ''), r.pickup_location_other)`).
8. **Personal Requests**: Lorry only, charged `RM 3.00 / km` (`CHARGE_PER_KM`), no supporting letter, routed directly to the AA (skipping HoD), and **never lapse**.

### 3.2 Request Lifecycle & Scheduled Jobs
- **With Driver**: `Pending` → (HoD) `Approved by HoD` → (AA assigns vehicle & outbound/return drivers) `Driver Assigned` → (HoA approves) `Approved` → (after return time) `Completed`.
- **Pay and Claim / Self Drive**: `Pending` → (HoD) `Approved by HoD` → (HoA) `Approved` → `Completed`.
- **Personal (Lorry)**: `Pending` → (AA assigns driver or confirms Self Drive charge) `Driver Assigned` / `Pending` → (HoA) `Approved` → `Completed`.
- **Lapsing (`ScheduledJob::lapseRequests`)**:
  - **Personal requests**: skipped — they **never lapse**.
  - **Pending, non-Personal requests**: lapse once `date_submitted` is older than 48 hours (`LAPSE_HOURS`) without a decision (`Not approved within two days`).
  - **Any unapproved, non-Personal request** (`Pending`, `Approved by HoD`, `Driver Assigned`, including Urgent): lapses once its departure time passes (`depart_datetime <= NOW()`, `Not approved before the departure time`).

### 3.3 Driver Recommendation Engine (UC009)
- **Stage 1 — Rule-Based Filtering (`RuleEngine` + `FactBuilder` + `filter_rule`)**:
  Evaluates active rules in `sequence_no` order. A driver is removed if:
  1. `driver.status != 'Active'`
  2. `has_required_licence = false` — TRUE only when the driver holds the required class (`D`, `GDL`, or `PSV`) **and** that specific class's `driver_licence.licence_expiry >= trip end date`.
  3. `driver.driver_category = 'Management'` (skipped when the AA uses **Select Management Driver**, available on any request).
  4. `has_approved_unavailability = true` (approved `schedule_change` covering the trip date).
  5. `has_overlap = true` (overlapping non-rejected/non-cancelled request or internal task).
- **Stage 2 — Weighted Scoring (`RecommendationService::calculateScore`)**:
  - Monthly task count (50%, lower is better)
  - Monthly weekend task count (30%, lower is better)
  - Years of service from `driver.join_date` (20%, higher is better)
  - Top 3 (`RECOMMEND_TOP`) are marked *Recommended*. Welfare duty and recently returned (< 24 h) appear as informational flags without removing the driver.

## 4. Configuration & Security
- `config/settings.php` — business rule constants (`URGENT_DAYS`, `BUFFER_HOURS`, `LAPSE_HOURS`, `REMINDER_HOURS`, `PASSENGER_RANGES`, weights, charge rate, login lockout).
- `config/local.php` (gitignored, template at `config/local.sample.php`) — server-specific DB credentials and `site_url`.
- CSRF protection on all POST requests, bcrypt password hashing, account lockout (5 failed attempts / 15 min), role enforcement (`requireRoles`) on every page and AJAX endpoint, and `.htaccess` blocking web access to internal directories.
