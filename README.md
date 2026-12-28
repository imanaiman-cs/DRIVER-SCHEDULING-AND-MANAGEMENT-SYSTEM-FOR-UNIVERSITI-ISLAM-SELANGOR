# Driver Scheduling & Management System — Universiti Islam Selangor (UIS)

A web system for the UIS Vehicle Section, built on the updated SRS (use cases UC001–UC034) and SDD (three-layer design,
18-table schema of `dsms_db`).
Staff request vehicles, the Head of Department approves, the Administrative Assistant assigns the vehicles and drivers
with a two-stage driver recommendation, the Head of Admin approves, and drivers see their tasks and report each trip.

Plain PHP 8 + MySQL/MariaDB (PDO). No PHP framework. Tailwind CSS + DaisyUI (built file committed, no Node needed on the server).
Documentation: `docs/SYSTEM_OVERVIEW.md`, `docs/DATABASE_STRUCTURE.md`, `docs/SRS_TRACEABILITY.md`.

## Architecture (SDD)

```
View Layer          the pages (admin/ staff/ supervisor/ driver/ + register, login, profile, notifications) and includes/ui.php
                    -> call the Domain Layer only (no SQL in a page)
Domain Layer        app/domain/   AccountController, VehicleController, RequestController, ApprovalController,
                                  AssignmentController, RecommendationService, TaskController, DriverTaskController,
                                  ReportController, NotificationService, ScheduledJob, EmailTemplate, DriverMessage,
                                  RuleEngine, FactBuilder                                  (SDD_CLASS_201-215)
Data Access Layer   app/data/     Database (PDO) + 18 tables: Department, User, Driver (+ driver_licence), Vehicle,
                                  Vendor, VendorBus, PickupLocation, FilterRule, Request, WelfareDuty, Task,
                                  TaskReport, TaskReportChange, ScheduleChange, DriverReplacement, Notification,
                                  RequestStatusHistory                                     (SDD_CLASS_301-318)
```

The classes are loaded automatically (`config/database.php`). The rules (weights, days/hours, charge) are in `config/settings.php`.

## Roles

| Role | Stored as | Main use cases |
|------|-----------|----------------|
| Staff | `Staff` | Register (UC013), New Request (UC018), My Request (UC017), Cancel (UC021), Profile (UC016) |
| Head of Department | `Head of Department` | Department Request: approve / reject (UC025, UC028) + everything Staff does. Confirmed by the Assistant. One per department. |
| Driver | `Driver` | My Task (UC023), Task Report (UC024), Schedule Change (UC022) + request vehicles (Self Drive lorry with valid GDL) |
| Administrative Assistant | `Administrative Assistant` | New Request / My Request (UC018, UC017); **AA-only:** User Account (UC001, UC031–UC033), Vehicle (UC002), Assign Request Task (UC003), Internal Task (UC004, UC005), Welfare Duty (UC006, UC007), Replace Driver (UC008), Pickup Location (UC034); **Shared with HoA:** Driver Schedule (UC010), All Request (UC017), Report (UC011/012) |
| Head of Admin | `Head of Admin` | Head of BPI: approves BPI staff requests (UC025), Pending Approval for assignments, internal tasks, welfare duty, replacements, Pay and Claim / Self Drive (UC025 A2, UC026, UC028), Schedule Change (UC027), plus Driver Schedule (UC010), All Request (UC017), Report (UC011/012), and own requests (routed to Registrar Office) |

Staff and Heads of Department register themselves (UIS email + verification code). Drivers are created by the Assistant
(login details e-mailed). The Assistant and Head of Admin accounts come with `database.sql`. Demo accounts: `LOGIN_ACCOUNTS.txt`.

## Request flow (UC018 → UC025 → UC003 → UC026)

```
With Driver      Pending ─HoD─► Approved by HoD ─Assistant─► Driver Assigned ─Head of Admin─► Approved ─► Completed
                                                              ◄── rejected assignment (reason) ──┘
Pay and Claim /  Pending ─HoD─► Approved by HoD ─Head of Admin─► Approved
Self Drive
Personal (lorry) Pending ─Assistant (driver, or confirm charge)─► Driver Assigned / ─Head of Admin─► Approved
Pending ─► Rejected (reason) | Lapsed (non-Personal: not approved 2 days after submission, or at departure time, whichever is first)
any active status ─► Cancelled (reason)
```

- **Passengers first**: Trip period asks for the number of passengers. Each vehicle type has a passenger range (`PASSENGER_RANGES`: car 1–4, MPV 3–6, van 7–13, bus 14–44 each; lorry none), so 2 passengers cannot ask for a van or a bus, and 100 passengers get 3 buses. Types outside the range are greyed out and the server refuses them. The Administrative Assistant and the Head of Admin can still pick one ("Use anyway") with a reason, saved in the request history.
- **Check availability & FCFS hold (`Vehicle::unitsLeft`)**: Availability is computed directly from active `vehicle` rows minus active non-Pay-and-Claim `request.quantity` (with a 1-hour return buffer) and overlapping non-Rejected/non-Cancelled Internal and Welfare Duty `task` vehicles (no `vehicle_reservation` table). On submit, `Vehicle::lockActiveByType()` (`SELECT ... FOR UPDATE`) serializes concurrent requests for that type, recomputes `Vehicle::unitsLeft()`, and inserts the request (or returns "no longer available"). Rejected, Cancelled, and Lapsed requests release units automatically. Bus units above `unitsLeft` are handled as **Vendor Bus Needed** (vendor, bus, driver, and grant/permit/licence copies saved in `vendor` and `vendor_bus`).
- **Pickup location**: Chosen from active `pickup_location` entries (UC034) or `Other` (`pickup_location_other`), resolved across pages, emails, and WhatsApp messages via `LEFT JOIN pickup_location`.
- **Purpose type**: Official / Unofficial need the supporting letter (PDF/JPG/PNG, 5 MB); Personal (lorry only) needs the round-trip distance, charged RM3/km, goes to the Assistant instead of the HoD, and **never lapses**.
- **Urgent (date-based)**: departure date is less than 2 days after the submission date (`URGENT_DAYS = 2`, calendar dates, not 48 hours); shown at the top of every queue.
- **Outstation (automatic)**: set automatically when the return date is later than the departure date (no manual checkbox).
- **Who can request**: every role (Staff, HoD, Driver, Administrative Assistant, Head of Admin). The Assistant and the drivers belong to BPI, so their requests go to the head of BPI, the Head of Admin; the Head of Admin's own request goes to the head of the parent department (Registrar Office).
- **Approver**: the head of the requester's department (HoD, or the Head of Admin for BPI); a head's own request goes to the head of the parent department.
- **Approval email** on submit (retried hourly if it failed), **one reminder email** after 1 day, **Lapsed** for non-Personal requests not approved 2 days (48 hours) after submission, or by the departure time, whichever comes first.
- **Tasks**: each vehicle has an outbound task at the departure and a return task at the return time, 1 hour each by default (the Assistant can change it for long trips). The driver is free between them.
- **Approval letter**: approved Pay and Claim and Personal requests can be printed / saved as PDF.

## Recommend Driver (UC009)

Runs in two stages:
1. **Rule-based filtering (`RuleEngine` + `FactBuilder` + `filter_rule`)**: removes inactive drivers, drivers without the required licence class (`D` car/MPV/van, `GDL` lorry, `PSV` bus) **or whose `driver_licence.licence_expiry` for that specific class is earlier than the trip end date**, Management drivers (unless the Assistant uses **Select Management Driver**, available on any request), drivers on approved schedule change, and drivers with overlapping tasks.
2. **Weighted scoring (`RecommendationService`)**: tasks this month 50% (fewer is better), weekend tasks this month 30% (fewer is better), years of service from `driver.join_date` 20% (more is better). Drivers on welfare duty or recently returned (< 24 h) are flagged but remain selectable. The best 3 are *Recommended*; choosing another driver shows a warning with the driver's task count and needs a confirmation.

## Other rules

- **Database (18 tables)**: `department`, `user`, `driver`, `driver_licence` (per-class `licence_expiry`), `vehicle` (with `photo`), `vendor`, `pickup_location`, `vendor_bus`, `filter_rule`, `request`, `welfare_duty`, `task` (`task_type` includes `Operations`), `task_report`, `task_report_change`, `schedule_change`, `driver_replacement`, `notification`, `request_status_history`. Existing databases can be upgraded idempotently with `database/migrations/2026-12-11-schema-cleanup.sql`.
- **Internal tasks** (Workshop, Refuelling, Test Drive, Operations, Other) and **weekly welfare duty** (24 h from 12:00 am, car or van) verify `Vehicle::unitsLeft()` before saving, get drivers assigned by the Administrative Assistant, and are approved by the Head of Admin. Past or completed ones cannot be deleted (they count in the task count).
- **Navigation for drivers**: the pin chosen on the New Request map is saved with the request (`dest_lat`, `dest_lng`). The driver's task page shows it on a map with **Google Maps** and **Waze** buttons; without a pin (older requests) the buttons search the destination and address. Each line of an internal task's Locations gets its own buttons.
- **Internal task places**: the Locations box suggests places typed in earlier internal tasks (most used first, as you type a line, plus up to 8 "Often used" buttons), and Waiting point suggests earlier waiting points. Starter places can be listed in `INTERNAL_PLACES` / `INTERNAL_WAITING` (`config/settings.php`).
- **Replace Driver** (UC008, AA or HOA; approved task, not started, reason required) → Head of Admin approves → previous driver, new driver and requester are notified. Every replacement is in the Driver Replacement report.
- **Schedule Change**: a driver gives dates they cannot work (or asks to be removed from a task); once approved they are not recommended on those dates and their tasks appear under *Driver Schedule → Needs replacement* (AA view).
- **Task report**: actual times, end mileage (not lower than before), fuel level, condition; a problem (Plate Number, Tyre, Lights, Body Damage, Engine, Others) with description and photo; *cannot be used* sets the vehicle Under Maintenance. The vehicle's mileage and fuel level follow its latest report. The driver may correct the report on the day it was sent; every correction (field: old -> new, who, when) is kept in `task_report_change` and shown as *Edit history*.
- **Vehicles** and **accounts** are never deleted, only deactivated (AA or HOA). A vehicle with upcoming bookings cannot go Under Maintenance or be deactivated until each booking is moved to another vehicle (on the vehicle page). A driver with upcoming tasks or a HoD with pending requests cannot be deactivated.
- **Notifications** are always saved in the system. Staff, Heads of Department, the Assistant and the Head of Admin also get an **e-mail** (English, one UIS HTML layout: `EmailTemplate`). **Drivers** get **WhatsApp** instead (Malay, `TUGASAN PEMANDU` format: `DriverMessage`, layout `WHATSAPP_STYLE`) through OpenWA (`docs/OPENWA_SETUP.md`); only their login details are e-mailed. Both are logged in `logs/`.
- **Reports** (month): Driver Workload, Driver Replacement, Vehicle Usage — on screen, print, PDF, Excel.
- **History**: every status change of a request is stored with the reason, user, date and time (insert-only table `request_status_history`).

## Security

- bcrypt passwords; registration and password reset use a 6-digit code sent to the UIS email (expires after 15 minutes, 5 tries).
- 5 failed sign-ins block the account for 15 minutes (`MAX_FAILED_ATTEMPTS`, `LOCKOUT_MINUTES`); it unblocks by itself.
- No idle logout by default (`IDLE_TIMEOUT_MIN` 0): users stay signed in until they sign out or close the browser. Open pages ping `ajax/keepalive.php` every 10 minutes so the server does not delete the session.
- Role check on every page and endpoint, CSRF token on every POST, prepared statements for every query, upload type/size checks.
- `config/local.php` (and `/local.php`) are gitignored; keep DB passwords out of version control.
- `.htaccess` denies web access to `config/`, `includes/`, `cron/`, `tests/`, `tools/` and `*.sql`.

## Install (XAMPP)

1. Copy the folder to `C:\xampp\htdocs\DRIVER-SCHEDULING-AND-MANAGEMENT-SYSTEM-FOR-UNIVERSITI-ISLAM-SELANGOR`.
2. Start **Apache** and **MySQL**.
3. Import `database.sql` (phpMyAdmin → Import). It **re-creates** `dsms_db` with the 18-table schema, the base data and demo
   data dated relative to the day of the import.
4. Check `config/database.php` (host, user, password, `SITE_URL`), or put them in `config/local.php` (copy `config/local.sample.php`).
5. Open `…/login.php`.

E-mail: copy `config/mail.sample.php` to `config/mail.php` and fill in the SMTP details (PHPMailer). While e-mail is
switched off, notifications still work in the system, and the register / reset pages show the verification code on
screen (test mode) so the system can be tried locally.

**Real server (VPS):** see `docs/VPS_SETUP.md`.

## Background job (hourly)

```
php cron/run_jobs.php        # Windows Task Scheduler: C:\xampp\php\php.exe cron\run_jobs.php, every hour
```

Re-sends failed approval e-mails, sends the one-day reminder, lapses eligible requests, completes finished trips. It also runs on page loads (at most every 5 minutes).

## Settings (`config/settings.php`)

`W_TASKS` 0.5, `W_WEEKEND` 0.3, `W_EXPERIENCE` 0.2 (add up to 1), `RECOMMEND_TOP` 3, `LAPSE_HOURS` 48, `REMINDER_HOURS` 24,
`URGENT_DAYS` 2, `TASK_DURATION_HOURS` 1, `BUFFER_HOURS` 1, `CHARGE_PER_KM` 3.00, `UIS_EMAIL_DOMAINS` uis.edu.my,
`CODE_EXPIRY_MINUTES` 15, `IDLE_TIMEOUT_MIN` 0 (off), `MAX_FAILED_ATTEMPTS` 5, `LOCKOUT_MINUTES` 15.

## Styling

The pages use [Tailwind CSS 4](https://tailwindcss.com) and [DaisyUI 5](https://daisyui.com) components (drawer, menu,
card, stats, table, tabs, modal, badge, alert). There is no Bootstrap and no jQuery.

- **Source:** `assets/css/src/app.css`, with the `uis` DaisyUI theme (UIS green as the one accent colour, a grey
  ramp for surfaces), the IBM Plex fonts and the few app-specific classes (dashboard panels, number plates).
- **Built file:** `assets/css/app.css`, which is committed and linked by every page.
- **Rebuild after changing classes** in a PHP file or the source CSS (Tailwind only keeps classes it finds in the files):
  ```
  npm install
  npm run build:css      # or: npm run watch:css while editing
  ```
- **Dialogs:** `assets/js/ui.js` gives `UIS.confirm()`, `UIS.alert()`, `UIS.askReason()` and `data-confirm="…"` on
  links/buttons, built on DaisyUI's `<dialog class="modal">`.
- **Plates:** print a registration number with `plate($plateNumber)` (PHP), which sets it like a number plate.
- **Design system:** colours, type, components, rules and the pre-delivery checklist are in
  `design-system/uis-driver-management/MASTER.md` (page overrides in `pages/`). Read it before adding a page.

## Tests

```
php tests/run.php            # unit tests (each test is rolled back; needs the database)
python3 tests/e2e_flow.py    # end-to-end HTTP flow across every role (needs php -S and config/local.php)
```

## Demo data

`database.sql` ends with a generated DEMO DATA section. To rebuild it: import `database.sql` without that section, run
`php tools/seed_demo.php` (creates the demo through the Domain Layer controllers), then `python3 tools/make_demo_sql.py`.

## Folders

```
admin/ staff/ supervisor/ driver/   role pages            register.php forgot_password.php profile.php   account pages
app/domain/                         Domain Layer (controllers and services)
app/data/                           Data Access Layer (one class per table, PDO)
includes/                           ui.php (shared view helpers), sidebar, mailer, WhatsApp, upload, report_export (PDF/Excel)
ajax/get_document.php               access-checked download of the supporting letter (request.document_path)
config/                             database.php (connection, autoload, session + security), settings.php (rules)
database/migrations/                idempotent SQL migrations
docs/                               SYSTEM_OVERVIEW.md, DATABASE_STRUCTURE.md, SRS_TRACEABILITY.md, VPS_SETUP.md, OPENWA_SETUP.md
logs/                               e-mail and WhatsApp logs (not served)
cron/run_jobs.php                   hourly jobs
tools/                              demo data generator
tests/                              unit tests (php) and the end-to-end flow (python)
```

## Assumptions (where the SRS leaves room)

- Every request (Personal included) that is not fully approved lapses 48 hours after submission or when its departure time comes, whichever is first (Urgent requests too). A lapsed request cancels its tasks, which frees the assigned drivers.
- The Head of Admin returning a driver assignment sets its tasks to Rejected (kept for the record); the Assistant assigns again while the request remains `Approved by HoD` (continuing to hold its vehicle units in `Vehicle::unitsLeft()`).
- "Recommended" = the best `RECOMMEND_TOP` drivers of the ranked list; drivers failing the UC009 filters can never be chosen.
- A replacement keeps the previous driver on the task until the Head of Admin approves it.
- A welfare duty day runs 24 hours from 12:00 am. Welfare duty does not block a driver from request tasks (it is marked), but a driver with a request or internal task that day is not recommended for the duty.
- Request completion is by time (return passed); a task is completed by its report.
