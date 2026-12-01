# DSMS — SRS & SDD Reference (as built)

Driver Scheduling & Management System, Universiti Islam Selangor (UIS) Vehicle Section.
This document describes the system **exactly as it is built and running** (repository `main`), so the SRS and the SDD can be
brought up to date. Part A follows the SRS (use cases UC001–UC028), Part B follows the SDD (three-layer design, classes,
data dictionary). The class / method list and the data dictionary in the appendices are generated from the code.

**Legend:** **[NEW]** added after the original SRS/SDD · **[CHANGED]** behaviour differs from the original wording.

---

## 0. Summary of changes to bring into the SRS / SDD

| # | Area | What changed | SRS | SDD |
|---|---|---|---|---|
| 1 | UC018 Submit Vehicle Request | **[NEW]** Number of passengers is asked in *Trip period*; each vehicle type has a passenger range (car 1–4, MPV 3–6, van 7–13, bus 14–44 per vehicle, lorry no rule); unsuitable types cannot be chosen; quantity suggested (100 → 3 buses); Administrative Assistant / Head of Admin can override with a reason | UC018 flow + business rule | `RequestController::passengerRange`, `passengersFit`, `fitQuantity`, `canOverridePassengerRule`; setting `PASSENGER_RANGES` |
| 2 | UC018 / UC023 | **[NEW]** The destination map pin is saved with the request; the driver sees a map and Google Maps / Waze buttons | UC018 step, UC023 step | columns `request.dest_lat`, `request.dest_lng`; `Request::coordsEnabled`, `findCoords`; `DriverTaskController::getDestinationPoint` |
| 3 | UC004 Manage Internal Task | **[NEW]** Locations / waiting point suggestions from earlier internal tasks ("Often used" buttons, suggestions while typing) | UC004 step | `TaskController::getPlaceSuggestions`, `Task::findInternalPlaces`; settings `INTERNAL_PLACES`, `INTERNAL_WAITING` |
| 4 | UC024 Task Report | **[NEW]** Every correction of a report is kept (field old → new, who, when) and shown as *Edit history* | UC024 alternative flow | **new table** `task_report_change`; **new class** `TaskReportChange`; `DriverTaskController::reportChanges`, `getReportHistory` |
| 5 | Notifications (UC019 and all workflow messages) | **[CHANGED]** Drivers get **WhatsApp** (Malay, *TUGASAN PEMANDU* format) instead of e-mail; everyone else gets **e-mail** (English, UIS HTML layout, "Assalamualaikum") | Notification requirement | **new classes** `DriverMessage`, `EmailTemplate`; `NotificationService::notify(…, $whatsapp)`, `sendTemplate`; settings `WHATSAPP_STYLE`; `config/whatsapp.php` |
| 6 | NotificationUI | **[NEW]** Mark all read; delete one, delete read, delete all, delete selected (bell menu and Notifications page) | NotificationUI requirement | `ajax/notifications.php`; `NotificationService::deleteNotification`, `deleteRead`, `deleteAll`, `deleteMany`; `Notification::delete…` |
| 7 | Security / session | **[CHANGED]** No idle auto-logout (setting `IDLE_TIMEOUT_MIN` = 0); open pages keep the session alive | NFR security | `ajax/keepalive.php` |
| 8 | Driver task page (UC023) | **[CHANGED]** Layout: task details and map side by side (same height); report below | UI description | `driver/task.php` |
| 9 | Data dictionary | **[NEW]** 15 tables (was 14): `task_report_change`; `request` has `dest_lat`, `dest_lng` | — | Data dictionary |

---

# PART A — SRS

## A1. Actors and roles

| Actor (role in `user.role`) | Who | Main use cases |
|---|---|---|
| Staff | UIS staff who register themselves | UC013–UC018, UC021 |
| Head of Department (HoD) | one per department; registers as Staff + HoD, confirmed by the Assistant | everything Staff does + UC025, UC028 (department requests) |
| Driver | created by the Administrative Assistant (BPI) | UC022–UC024, UC016, UC018 (Self Drive lorry with a GDL licence) |
| Administrative Assistant | Vehicle Section (BPI) | UC001–UC012 + UC017/UC018 |
| Head of Admin | head of BPI (may be more than one account) | everything the Assistant does + UC025 (BPI requests), UC026, UC027 |
| System (ScheduledJob) | hourly job + light run on page loads | UC019 retry, UC020, lapse, completion |

## A2. Status models

**Request (`request.status`)**

| Status | Meaning | Next |
|---|---|---|
| Pending | submitted, waiting for the approver (or the Assistant for Personal) | Approved by HoD · Driver Assigned (Personal, by the Assistant) · Rejected · Lapsed · Cancelled |
| Approved by HoD | approved by the head of the department | Driver Assigned (With Driver, by the Assistant) · Approved (Pay and Claim / Self Drive, by the Head of Admin) · Cancelled |
| Driver Assigned | the Assistant chose vehicles and drivers | Approved (Head of Admin) · back to Approved by HoD, or Pending for Personal (assignment returned) · Cancelled |
| Approved | final approval by the Head of Admin | Completed · Cancelled |
| Rejected / Lapsed / Cancelled | closed; the reservation is released | — |
| Completed | trip done | — |

- With Driver requests become **Completed** when every task of the request has its Task Report; Pay and Claim / Self Drive / Personal without tasks become Completed when the return time passes (hourly job).
- Every change is stored in `request_status_history` (insert-only) with the user, time and reason.

**Task (`task.status`)**: Waiting for Driver → Driver Assigned → Approved → Completed (by its report); Rejected (assignment returned) · Cancelled.

**Schedule change / driver replacement**: Pending → Approved / Rejected. **Welfare week**: Waiting for Driver → Driver Assigned → Approved / Rejected. **Vehicle**: Active · Under Maintenance · Inactive.

## A3. Use cases

### UC013 Register Account (Staff / HoD)
**Main flow**
1. User enters staff ID and UIS e-mail (domain `uis.edu.my` only) — *Send code*.
2. System sends a 6-digit verification code (UC014).
3. User enters the code.
4. User enters name, phone number, department, role (Staff or Head of Department) and password (min. 8 characters with letters and numbers) twice.
5. System creates the account with role **Staff**. If Head of Department was chosen, the role is **pending** and the Administrative Assistant is notified to confirm it (UC001). The user can use the system as Staff meanwhile.

**Alternative / rules**: staff ID or e-mail already registered → refused (use Forgot Password). The department already has a HoD → HoD cannot be chosen. While e-mail is switched off (test mode) the code is shown on the page.

### UC014 Send Verification Email
Code of 6 digits; expires after 15 minutes (`CODE_EXPIRY_MINUTES`); 5 wrong tries end it. **[CHANGED]** Sent in the UIS HTML e-mail layout (label *VERIFICATION CODE*, code shown large).

### UC015 Reset Password
Staff ID + e-mail of an **active** account → code (UC014) → new password + confirmation → sign in.

### UC016 Manage Profile
View account details; update phone number, address and profile photo; change password (current + new + confirm). Drivers also see licence class, licence expiry and start date of service.

### Sign in / out (part of UC013–UC016)
Staff ID **or** UIS e-mail + password. 5 failed attempts lock the account for 15 minutes (`MAX_FAILED_ATTEMPTS`, `LOCKOUT_MINUTES`); it unlocks by itself. Inactive accounts cannot sign in. **[CHANGED]** No idle auto-logout: the user stays signed in until Log Out or the browser is closed.

### UC001 Manage Staff and Driver Account (Administrative Assistant)
- List / search / filter accounts; tab for pending HoD roles → **confirm** or **reject** (the user is notified).
- **UC001A Create Driver Account**: name, staff ID, UIS e-mail, phone, licence classes (D, GDL, PSV) and expiry, start date → the login details are e-mailed to the driver (**[CHANGED]** UIS HTML layout, table with staff ID and password).
- **UC001B–D** view, update (department, role; for drivers licence and start date), deactivate / activate.
- Rules: accounts are never deleted, only deactivated. A driver with upcoming tasks or a HoD with pending requests cannot be deactivated (the blocking tasks are listed).

### UC002 Manage Vehicle (Administrative Assistant)
Add / view / update vehicle (plate, type, brand, model, fuel type, capacity, licence required, mileage, fuel level, status, vendor). Vehicles are never deleted (deactivated). A vehicle with upcoming bookings cannot be set Under Maintenance / Inactive until each booking is moved to another vehicle (on the vehicle page).

### UC018 Submit Vehicle Request (every role)
**Main flow**
1. **Trip period**: departure date and time, return date and time, **[NEW] number of passengers** (1–500) → *Check Availability*.
2. **Vehicle**: the system shows each type (Car, MPV, Van, Bus, Lorry) with the units still free for the period.
   - **[NEW]** Passenger rule: a type can be chosen only if its vehicles suit the passengers (per vehicle: car 1–4, MPV 3–6, van 7–13, bus 14–44; lorry no rule). Unsuitable types are greyed out with the reason ("Too big for N passengers" / "Not enough seats for N"). Choosing a type fills the quantity that suits the passengers (e.g. 8 passengers on MPV → 2; 100 → 3 buses).
   - Driver option: **With Driver**; **Pay and Claim** (car, the requester's own car, nothing reserved); **Self Drive** (lorry, only drivers with a GDL licence).
   - Quantity (With Driver), max 20.
3. **Trip details**
   - Purpose type: **Official** / **Unofficial** (supporting letter PDF/JPG/PNG, max 5 MB, required) or **Personal** (lorry only; round-trip distance in km, charge RM3/km shown).
   - Purpose, destination (place suggestions; multi-stop allowed, 255 characters), full address (*Find on map*), **[NEW]** the map pin (drag to the exact place; saved with the request), waiting location, officer name and phone (default: the requester).
4. **Submit**: vehicles are reserved first-submitted-first-served from the departure until 1 hour after the return (`BUFFER_HOURS`). Buses not available are reserved as **vendor** buses. A departure within 48 hours makes the request **Urgent** (shown first in every queue).
5. Routing and notification (UC019).

**Alternative flows**
- A2 Not enough units (not bus) → cannot submit; choose another type or quantity.
- A3 Passenger rule not met → error; **[NEW]** the Administrative Assistant / Head of Admin may press *Use anyway* and give a reason; the reason is saved in the request history ("Passenger rule override (…): reason").
- A4 The department has no head yet → cannot submit (contact the Vehicle Section).

**Routing (approver)**: head of the requester's department; the Assistant and the drivers (BPI) → Head of Admin; a head's own request → head of the parent department. **Personal** → Administrative Assistant → Head of Admin.

### UC019 Send Approval Email
On submit the approver gets an in-system notification and an e-mail (**[CHANGED]** UIS HTML layout, label *ACTION NEEDED*, button to the request). A failed e-mail is retried hourly.

### UC020 Send Approval Reminder Email
One reminder e-mail after 24 hours (`REMINDER_HOURS`). The request **lapses** after 48 hours without a decision (`LAPSE_HOURS`) or when its departure time comes; the reservation is released and the requester is notified.

### UC025 Approve / Reject Vehicle Request (HoD; Head of Admin for BPI)
- **Approve**: With Driver → *Approved by HoD* → the Assistant is notified (UC003). Pay and Claim / Self Drive → Head of Admin → *Approved* (approval letter printable / PDF).
- **Reject**: reason required (UC028) → *Rejected*, reservation released, requester notified.
- Personal requests: the Assistant chooses the driver (or confirms the charge for Self Drive) → Head of Admin.

### UC017 View Request
My Request (own), Department Request (HoD), All Request (Assistant / Head of Admin) with filters. Details: trip, vehicles and drivers, status history (who / when / reason), supporting letter (access-checked), approval letter (Pay and Claim / Personal, approved).

### UC021 Cancel Vehicle Request
Who: the requester, the HoD / approver of the department, the Assistant, the Head of Admin. When: active status and before the departure. Reason required. Tasks cancelled (completed ones kept), pending replacements rejected, reservation released, everyone involved notified.

### UC003 Assign Request Task (Administrative Assistant)
For each reserved vehicle: choose the actual vehicle (free for the period) and the driver (UC009). Outbound task at the departure and return task at the return, 1 hour each by default (`TASK_DURATION_HOURS`; can be lengthened for long trips; the driver is free between). Vendor buses: vendor name and plate. → *Driver Assigned* → Head of Admin is notified.

### UC009 Recommend Driver
**Filters** (cannot be chosen otherwise): active driver; valid licence of the class the vehicle needs (D car/MPV/van, GDL lorry, PSV bus); no request or internal task in the task period; no approved schedule change on that date.
**Score** (settings): tasks this month 50 % (fewer is better), weekend tasks this month 30 % (fewer is better), years of service 20 % (more is better). The best 3 are *Recommended* (`RECOMMEND_TOP`); drivers on welfare duty that day are marked. Choosing a non-recommended driver shows a warning with the task count and needs confirmation.

### UC026 Approve / Reject Driver Assignment (Head of Admin)
Applies to request tasks, an internal task, a welfare week and a driver replacement.
- **Approve**: tasks → *Approved*; when every task of the request is approved the request → *Approved*. The requester, the drivers and the Assistant are notified. **[CHANGED]** Each driver gets **one WhatsApp** for the request (both trips in one message when it is the same driver) and **no e-mail**.
- **Reject**: reason required; tasks → *Rejected*; the Assistant assigns again; the reservation is kept.
- The driver's availability is checked again at approval.

### UC028 Add Comment
A reason / comment is required on every Reject and Cancel; it is stored with the status change (`request_status_history.remark`, `reject_reason`, `cancel_reason`).

### UC004 Manage Internal Task (Administrative Assistant)
Add: type (Workshop, Refuelling, Test Drive, Operations, Other), date, start and end time, vehicle (reserved), purpose / description, locations (one per line), waiting point, officer name and phone → *Waiting for Driver*.
**[NEW]** Locations suggest places typed in earlier internal tasks (up to 8 *Often used* buttons; suggestions while typing a line; numbering and letter case ignored); waiting point suggests earlier waiting points.
Edit / delete while not completed; past or completed tasks cannot be deleted (they count in the task count).

### UC005 Assign Internal Task
Driver from UC009 → *Driver Assigned* → Head of Admin (UC026).

### UC006 / UC007 Manage and Assign Welfare Duty
A week of 24-hour duty days (from 12:00 am), car or van per day; driver per day from UC009 (a driver with a request or internal task that day is not recommended; welfare duty itself does not block request tasks) → Head of Admin approves the week.

### UC008 Replace Driver (Administrative Assistant)
For an approved task that has not started: choose the new driver (UC009) and give the reason → Head of Admin approves → the previous driver keeps the task until then. On approval the previous driver, the new driver and the requester are notified (**[CHANGED]** drivers by WhatsApp: *PEMBATALAN TUGASAN PEMANDU* / *TUGASAN PEMANDU (GANTIAN)*). Tasks of drivers with an approved schedule change are listed under *Driver Schedule → Needs replacement*.

### UC010 View Driver Schedule
Week / month calendar of every task, filter by driver or vehicle; OT hours (17:00–08:00) and weekends shaded; *Needs replacement* view; task page with details, report and replacements.

### UC011 / UC012 View and Export Report
Monthly: **Driver Workload**, **Driver Replacement**, **Vehicle Usage** — on screen, print, PDF, Excel.

### UC023 View Assigned Task (Driver)
Upcoming and past tasks. Task details: status, date and time, task type, vehicle, destination and full address, waiting location, purpose, passengers, officer with a **call** button.
**[NEW]** *Destination on the map* beside the details (same height on large screens): the requester's exact pin, or an approximate place found from the destination and address for older requests; **Google Maps** and **Waze** buttons open navigation. Internal tasks: each location has its own Google Maps / Waze buttons.

### UC024 Task Report (Driver)
After the departure time: actual departure and return, end mileage (not lower than the vehicle's previous mileage), fuel level, vehicle condition. Problem: type (Plate Number, Tyre, Lights, Body Damage, Engine, Others), description, photo, *can the vehicle still be used* (No → vehicle Under Maintenance). The vehicle's mileage and fuel follow its latest report. The task becomes *Completed*; the Assistant is notified (vehicle problems first).
**Alternative**: the driver may correct the report on the day it was submitted. **[NEW]** Every correction is stored (changed fields old → new, who, when; insert-only) and shown as *Edit history* to the driver and the admin.

### UC022 Request Schedule Change (Driver)
Dates the driver cannot work (start–end) with a reason, or *Request Change* on one upcoming task (to be removed from it) → Head of Admin (UC027). A pending request can be cancelled by the driver.

### UC027 Approve / Reject Schedule Change (Head of Admin)
Approve → the driver is not recommended on those dates; affected tasks appear under *Needs replacement* and the Assistant is notified. Reject → reason required; the driver is notified.

## A4. Notifications [CHANGED]

| Channel | Staff / HoD / Administrative Assistant / Head of Admin | Driver |
|---|---|---|
| In-system (bell + Notifications page) | yes | yes |
| E-mail — English, UIS HTML layout ("Assalamualaikum <name>,", label, title, message box, button, footer) | yes | only the account login details |
| WhatsApp — Malay, *TUGASAN PEMANDU* format with Google Maps link, task link and a reminder to send the Task Report | no | yes |

**NotificationUI [NEW]**: open a notification (marks it read and goes to its page); **Mark all read**; delete one (×), **Delete read** (keep unread), **Delete all** (confirmation); on the Notifications page also **Select all / Delete selected**.

**WhatsApp message (driver, request task, layout `compact`)**
```
*TUGASAN PEMANDU*

*Nama Pemandu :* <NAME>
*Tarikh Tugasan :* 04.12.2026
*Masa :* 8.00 PAGI - 5.00 PETANG          (one trip only: + *Perjalanan :* PERGI SAHAJA / BALIK SAHAJA)
*Kenderaan :* PROTON X70 - BDF 4400

*Lokasi :* <DESTINATION>
*Peta :* https://maps.google.com/?q=<pin or place>
*Tempat Menunggu :* <WAITING LOCATION>

*Tujuan :* <PURPOSE>

*Pegawai :* <OFFICER>
*No. Tel :* 0123000001

*Butiran Lanjut :* https://<site>/driver/task.php?id=<task>
_Selepas tugasan selesai, jangan lupa hantar Laporan Tugasan melalui pautan di atas._

_Sekiranya Pegawai lewat daripada masa ditetapkan, Pemandu adalah dipohon untuk menghubungi Pegawai berkaitan untuk tindakan selanjutnya._
```
Other driver messages use the same format: internal task (*Jenis Tugasan*, one map link per location), welfare duty (24 hours), replacement (*GANTIAN*), removal (*PEMBATALAN TUGASAN PEMANDU* with *Sebab*).

## A5. Business rules and settings (`config/settings.php`)

| Setting | Value | Rule |
|---|---|---|
| `MAX_FAILED_ATTEMPTS` / `LOCKOUT_MINUTES` | 5 / 15 | sign-in lockout |
| `IDLE_TIMEOUT_MIN` | 0 | **[CHANGED]** 0 = no idle logout |
| `CODE_EXPIRY_MINUTES` | 15 | verification code |
| `UIS_EMAIL_DOMAINS` | uis.edu.my | registration |
| `BUFFER_HOURS` | 1 | reservation ends 1 h after the return |
| `CHARGE_PER_KM` | 3.00 | Personal request charge (RM / km, round trip) |
| `PASSENGER_RANGES` | Car 1–4, MPV 3–6, Van 7–13, Bus 14–44 | **[NEW]** passengers per vehicle |
| `URGENT_HOURS` | 48 | Urgent request |
| `TASK_DURATION_HOURS` | 1 | outbound / return task length |
| `INTERNAL_PLACES` / `INTERNAL_WAITING` | [] | **[NEW]** starter place suggestions |
| `WHATSAPP_STYLE` | compact | **[NEW]** WhatsApp layout (classic / compact / icons) |
| `W_TASKS` / `W_WEEKEND` / `W_EXPERIENCE` | 0.5 / 0.3 / 0.2 | recommendation weights |
| `RECOMMEND_TOP` | 3 | drivers marked Recommended |
| `REMINDER_HOURS` / `LAPSE_HOURS` | 24 / 48 | reminder and lapse |

## A6. Non-functional requirements

- **Security**: bcrypt passwords; role check on every page and endpoint; CSRF token on every POST (also added to `fetch` / XHR automatically); prepared statements for every query; upload type / size checks; supporting letters served only to people who can see the request; `.htaccess` blocks `config/`, `includes/`, `cron/`, `tests/`, `tools/`, `*.sql`, `logs/`.
- **Session**: **[CHANGED]** no idle logout; signed-in pages ping `ajax/keepalive.php` every 10 minutes so the server keeps the session.
- **Usability**: responsive (phone to desktop), light / dark theme, English / Bahasa Melayu switch, keyboard focus states.
- **Reliability**: an e-mail or WhatsApp failure never stops the action (logged in `logs/email.log`, `logs/whatsapp.log`; e-mail retried hourly).
- **Audit**: `request_status_history` (insert-only, enforced by a trigger) and **[NEW]** `task_report_change` (insert-only).

## A7. Assumptions (where the SRS leaves room)

- A request still not approved when its departure time comes also lapses.
- When the Head of Admin returns a driver assignment, its tasks become Rejected (kept for the record) and the reservation is kept.
- A replacement keeps the previous driver on the task until the Head of Admin approves it.
- A welfare duty day runs 24 hours from 12:00 am; welfare duty does not block request tasks, but a driver busy that day is not recommended for the duty.
- With Driver requests are completed by the drivers' Task Reports; requests without tasks are completed when the return time passes.

---

# PART B — SDD

## B1. Architecture (three layers)

| Layer | Folder | Rule |
|---|---|---|
| View Layer (SDD_CLASS_101–111) | pages in `/`, `admin/`, `staff/`, `supervisor/`, `driver/`, `ajax/` + `includes/ui.php`, `includes/sidebar.php` | calls the Domain Layer only, no SQL (checked by `tests/e2e_flow.py`) |
| Domain Layer (SDD_CLASS_201–211 + helpers) | `app/domain/` | business rules, workflow, notifications |
| Data Access Layer (SDD_CLASS_301–314 + new) | `app/data/` | one class per table, PDO prepared statements |

Technology: PHP 8, MySQL / MariaDB (PDO), Apache, Tailwind CSS 4 + DaisyUI 5 (built file), MapLibre GL + OpenFreeMap (maps), PHPMailer (SMTP), OpenWA (WhatsApp gateway, Docker). Hourly job: `cron/run_jobs.php`.

## B2. View Layer — classes and pages

| SDD class | Pages |
|---|---|
| 101 AccountUI | `login.php`, `register.php`, `forgot_password.php`, `profile.php`, `logout.php` |
| 102 UserManagementUI | `admin/users.php`, `view_user.php`, `edit_user.php`, `add_driver.php` |
| 103 VehicleUI | `admin/vehicles.php`, `add_vehicle.php`, `view_vehicle.php`, `edit_vehicle.php` |
| 104 RequestUI | `staff/request_vehicle.php`, `my_requests.php`, `request.php`, `approval_letter.php`, `admin/vehicle_requests.php` |
| 105 ApprovalUI | `supervisor/approvals.php`, `admin/approvals.php`, `admin/schedule_changes.php` |
| 106 AssignmentUI | `admin/assign_driver.php`, `admin/replace_driver.php` |
| 107 InternalTaskUI | `admin/internal_tasks.php`, `admin/welfare.php` |
| 108 DriverTaskUI | `driver/tasks.php`, `driver/task.php`, `driver/schedule_change.php` |
| 109 ScheduleUI | `admin/schedule.php`, `admin/task.php` |
| 110 ReportUI | `admin/reports.php` |
| 111 NotificationUI | `notifications.php`, the bell in `includes/sidebar.php`, **[NEW]** `ajax/notifications.php` |
| Dashboards | `admin/dashboard.php`, `staff/dashboard.php`, `supervisor/dashboard.php`, `driver/dashboard.php` |
| Endpoints | `ajax/get_document.php` (supporting letter), **[NEW]** `ajax/keepalive.php`, **[NEW]** `ajax/notifications.php`, `api/destination_suggestions.php` (place search / reverse geocoding) |

## B3. Domain Layer — classes

| Class | SDD | Responsibility |
|---|---|---|
| AccountController | 201 | register, verification code, sign-in / lockout, profile, password, accounts, HoD role |
| VehicleController | 202 | vehicles, availability, moving bookings |
| RequestController | 203 | availability, submit (**[NEW]** passenger rule, map pin), routing, cancel, view, approval letter |
| ApprovalController | 204 | UC025, UC026 (request, internal, welfare, replacement), UC027 |
| AssignmentController | 205 | UC003, UC005, UC007, UC008 |
| RecommendationService | 206 | UC009 filters and score |
| TaskController | 207 | internal tasks, welfare duty, **[NEW]** place suggestions, report history (admin) |
| DriverTaskController | 208 | driver tasks, reports (**[NEW]** edit history), schedule change, **[NEW]** destination point |
| ReportController | 209 | schedule, monthly reports, PDF / Excel |
| NotificationService | 210 | in-system notification + e-mail (non-drivers) + WhatsApp (drivers); **[NEW]** delete / delete read / delete all / delete selected |
| ScheduledJob | 211 | reminders, lapse, completion, e-mail retry |
| **[NEW]** EmailTemplate | helper of 210 | HTML e-mail layout; label, title and button chosen from the notification |
| **[NEW]** DriverMessage | helper of 210 | Malay WhatsApp text for drivers (*TUGASAN PEMANDU*), layouts classic / compact / icons |

## B4. Data Access Layer — classes

`Database` (301) and one class per table: `User`, `Driver` (+ `driver_licence`), `Department`, `Vehicle`, `Request`, `VehicleReservation`, `RequestStatusHistory`, `Task`, `WelfareDuty`, `TaskReport`, `ScheduleChange`, `DriverReplacement`, `Notification` (302–314) and **[NEW]** `TaskReportChange` (table `task_report_change`).

## B5. Key sequences

**Submit → approve → assign → approve (With Driver)**
`RequestUI` → `RequestController::checkAvailability` → `submitRequest` (passenger rule, reserve `VehicleReservation`, history, `NotificationService::notify` approver) → `ApprovalUI` → `ApprovalController::decideRequest` → `AssignmentUI` → `RecommendationService::recommendDrivers` → `AssignmentController::assignRequestTask` (`Task` outbound/return) → `ApprovalController::decideAssignment` → `NotificationService::notify` (requester: e-mail via `EmailTemplate::notification`; drivers: WhatsApp via `DriverMessage::requestTask`, one per driver).

**Task report**
`DriverTaskUI` → `DriverTaskController::submitReport` (`TaskReport::create`, `Vehicle::updateFromReport`, task Completed, request Completed when all tasks reported, notify Assistant) · correction: `updateReport` → `TaskReport::update` + `TaskReportChange::record(field old → new)`.

**Notification delivery**
`NotificationService::notify($userIDs, $message, $link, $whatsapp)` → `Notification::create` → driver: `sendWhatsApp(DriverMessage …)` and the e-mail is marked done; others: `sendTemplate(EmailTemplate::notification …)` → `sendMail` (PHPMailer). Failures are logged; e-mails retried by `ScheduledJob`.

## B6. Database changes and migrations

| Change | File | Applied |
|---|---|---|
| `request.dest_lat`, `request.dest_lng` DECIMAL(9,6) | `database/migrations/2026-12-01-request-dest-coords.sql` | automatically by `Request::coordsEnabled()` on first use |
| table `task_report_change` | `database/migrations/2026-12-01-task-report-change.sql` | automatically by `TaskReportChange::ready()` on first use |

`database.sql` (fresh install) already contains both. Do **not** re-import `database.sql` on a server with data (it drops the database).

## B7. External services

| Service | Use |
|---|---|
| ArcGIS World Geocoding, OpenStreetMap Nominatim, Photon | destination suggestions, address → map pin, pin → address (`api/destination_suggestions.php`) |
| OpenFreeMap + MapLibre GL | maps on New Request and the driver's task page |
| Google Maps / Waze (links only) | navigation from the driver's task page and WhatsApp |
| SMTP (PHPMailer, `config/mail.php`) | e-mail |
| OpenWA (`config/whatsapp.php`) | WhatsApp to drivers (unofficial gateway; dedicated number) |

---

# APPENDIX 1 — Domain and Data classes: public methods (generated from the code)

### Domain Layer (`app/domain/`)

**AccountController** (SDD_CLASS_201)

- `getIdleTimeout(): int`
- `isUisEmail(string $email): bool` — Is it a UIS email?
- `passwordProblem(string $p): ?string` — At least 8 characters with letters and numbers. Returns the problem, or null.
- `expiringLicences(): array` — Active drivers whose licence expires within 30 days (or has expired).
- `listDepartments(): array` — Active departments, for the registration and account forms.
- `requestCode(string $staffID, string $email, string $purpose): array` — Checks the staff ID and UIS email, keeps a code in the session and e-mails it (SDD 5.12.2.1). $purpose: 'Register' or 'Reset Password'. While e-mail is switched off the result also carries 'dev_code'.
- `verifyCode(string $code): array` — Checks the code against the one kept in the session and its expiry time (SDD 5.12.2.4).
- `verifiedFor(string $purpose): ?array` — The verified staff ID and email of the session for a purpose, or null.
- `clearVerification(): void`
- `register(array $formData): array` — Creates a Staff account; a Head of Department role is sent for confirmation (SDD 5.12.2.2).
- `login(string $staffID, string $password): array` — Checks the password, counts failed attempts and starts the session (SDD 5.12.2.3). Login is by staff ID or UIS email.
- `resetPassword(string $newPw, string $confirm): array` — Sets a new password after the code is verified.
- `getProfile(int $userID): ?array`
- `updateProfile(int $userID, array $formData, ?array $photoFile = NULL): array` — Updates the user's own name, phone number and address.
- `changePassword(int $userID, string $oldPw, string $newPw, string $confirm): array` — Checks the current password and saves the new one.
- `listAccounts(array $filter): array` — Accounts that match the filter (q, role, pending, limit, offset). Returns ['rows', 'total'].
- `createDriverAccount(array $formData): array` — UC001A: creates a driver account (BPI) and e-mails the default password.
- `updateAccount(int $userID, array $formData): array` — UC001C: the department and role of a staff account; the department, licence and start date of a driver.
- `confirmRole(int $userID, bool $approve): array` — UC001C A1: confirms or rejects a pending Head of Department role.
- `deactivateBlockers(array $u): array` — UC001D exceptions: why the account cannot be deactivated now, with the tasks to replace first.
- `deactivateAccount(int $userID): array` — Sets an account to Inactive.
- `activateAccount(int $userID): array` — Makes an inactive account active again.

**ApprovalController** (SDD_CLASS_204)

- `listPending(array $user, string $type): array` — Items the user can approve. $type: head (requests waiting for the user as head), request (Head of Admin: requests with a driver assignment, Pay and Claim, Self Drive, Personal Self Drive), internal, welfare, replacement, schedule.
- `driverTaskCount(int $driverID, string $date): int` — A driver's task count in the month of a date (shown with every assignment, UC026 2.1).
- `countPending(array $user): array` — The counts for the menu badges.
- `decideRequest(array $user, int $requestID, string $decision, string $comment = ''): array` — Approves or rejects a vehicle request (SDD 5.15.2.1). $decision: 'Approve' or 'Reject'.
- `decideAssignment(array $user, array $taskIDs, string $decision, string $comment = ''): array` — Approves or rejects the driver assignment of tasks (SDD 5.15.2.2): request tasks, an internal task or the days of a welfare week. A rejected task goes back to the Administrative Assistant with the reason.
- `replacementTask(array $replacement): ?array` — The task of a replacement.
- `decideReplacement(array $user, int $replacementID, string $decision, string $comment = ''): array` — UC026 for a driver replacement (UC008).
- `listDecidedScheduleChanges(): array` — Schedule changes that were approved or rejected (latest first).
- `affectedTasks(array $sc): array` — The tasks of the driver on the dates of a schedule change (and the task it names).
- `decideScheduleChange(array $user, int $changeID, string $decision, string $comment = ''): array` — Approves or rejects a schedule change.

**AssignmentController** (SDD_CLASS_205)

- `listWaiting(string $source): array` — Requests (source Request), internal tasks (Internal) or tasks needing a new driver (Replacement) waiting for the Assistant.
- `taskWindows(array $r, float $hours): array` — The outbound and return task periods of a request for a task length of $hours.
- `assignRequestTask(array $user, int $requestID, array $assignments, float $hours, ?float $distance = NULL): array` — Creates the outbound and return tasks with the chosen vehicles and drivers (SDD 5.16.2.1). $assignments = [reservationID => ['vehicle_id', 'outbound', 'return', 'vendor_name', 'vendor_plate_no'], ...] $hours: task length (1 hour by default; longer for a long-distance trip). $distance: corrected distance of a Personal request.
- `recordVendorBus(int $requestID, int $reservationID, string $vendorName, string $plateNo, array $win, int $userID): bool` — Records a vendor bus for a Vendor Bus Needed unit: an outbound and a return task with the vendor and no UIS driver.
- `assignInternalTask(array $user, int $taskID, int $driverID): array` — UC005: assigns a driver to an internal task (Waiting for Driver, or returned by the Head of Admin).
- `assignWelfareDuty(array $user, int $dutyID, array $driverIDs): array` — UC007: assigns a driver to each waiting day of a welfare duty week and sends the week to the Head of Admin.
- `canReplace(array $t): bool` — Can the driver of this task be replaced now (approved, not started, no replacement waiting)?
- `replaceDriver(array $user, int $taskID, int $newDriverID, string $reason): array` — UC008: records the replacement with the reason and sends it to the Head of Admin (SDD 5.16.2.2).

**DriverMessage**

- `static requestTask(array $request, array $tasks, bool $replacement = false): string` — A request trip. $tasks are this driver's tasks of the request (outbound and/or return). Both trips: the whole period (departure to return). One trip: that trip only, marked PERGI / BALIK SAHAJA.
- `static internalTask(array $t, bool $replacement = false): string` — An internal task (workshop, refuelling, ...). Each line of Locations gets its own map link.
- `static welfareDuty(array $t): string` — One day of welfare duty (24 hours).
- `static removedFromTask(array $t, string $driverName, string $reason): string` — The driver who was taken off a task (replacement approved).

**DriverTaskController** (SDD_CLASS_208)

- `listAssignedTasks(int $driverID, string $period): array` — The driver's tasks. $period: upcoming (approved, not ended), report (approved, started, no report) or past (completed).
- `monthCounts(int $driverID): array` — The driver's counts this month: request, internal, welfare, weekend, tasks, hours.
- `pendingChangeForTask(int $driverID, int $taskID): ?array` — The pending schedule change that names this task, or null.
- `getTaskDetails(int $driverID, int $taskID): ?array` — The full details of one task of the driver, or null.
- `getDestinationPoint(array $task): ?array` — The saved pin of a request task's destination (['lat', 'lng']), or null (internal task, or no pin saved).
- `getReport(int $taskID): ?array`
- `canCreateReport(array $t, int $driverID): bool` — May the driver create the report now (own approved task whose departure time has passed, no report yet)?
- `canUpdateReport(array $report): bool` — May the driver still correct the report (on the day it was submitted)?
- `submitReport(int $driverID, int $taskID, array $f, ?array $photo): array` — UC024A: saves the task report and updates the vehicle (SDD 5.19.2.1).
- `updateReport(int $driverID, int $reportID, array $f, ?array $photo): array` — UC024C: corrects a report (on the day it was submitted); the vehicle follows its latest report.
- `static reportChanges(array $old, array $new): array` — The fields of a report that an edit changed: [field => [old, new]].
- `getReportHistory(int $reportID): array` — The edit history of a report (oldest first).
- `listScheduleChanges(int $driverID): array`
- `requestScheduleChange(int $driverID, array $f): array` — Saves a schedule change and sends it to the Head of Admin (SDD 5.19.2.2). $f: start_date, end_date, reason, task_id (Request Change from a task: the dates are the task's).
- `cancelScheduleChange(int $driverID, int $changeID): array` — The driver cancels a Pending request (recorded as Rejected with the remark, records are never deleted).

**EmailTemplate**

- `static notification(string $name, string $message, ?string $link): array` — The e-mail of an in-system notification: ['subject', 'html', 'text'].
- `static reminder(string $name, string $requestLine, int $hoursLeft, string $url, int $requestID): array` — The one-day reminder to an approver (ScheduledJob).
- `static code(string $code, string $what, int $minutes): array` — The verification code of Register / Reset Password.
- `static driverAccount(string $name, string $staffID, string $password, string $loginUrl): array` — The login details of a new driver account.
- `static plain(string $subject, string $text): string` — Any other e-mail: the subject as the title and the text as the message.

**NotificationService** (SDD_CLASS_210)

- `notify(array $userIDs, string $message, ?string $link = NULL, ?string $whatsapp = NULL): void` — Saves a notification for each user and sends the same message by e-mail (SDD 5.21.2.1). $whatsapp: the WhatsApp text for drivers (DriverMessage); null = the message and the link; '' = no WhatsApp.
- `notifyRole(string $role, string $message, ?string $link = NULL): void` — Notifies every active user with the role.
- `sendEmail(?string $to, string $subject, string $body, ?string $html = NULL): bool` — Sends one e-mail through SMTP. True when it was sent (or e-mail is switched off and it was only logged).
- `sendTemplate(?string $to, array $mail): bool` — Sends an e-mail made by EmailTemplate (['subject', 'html', 'text']).
- `countUnread(int $userID): int` — Returns the number of unread notifications.
- `listForUser(int $userID, int $limit, int $offset): array` — The notifications of the user, a page at a time.
- `openNotification(int $notificationID, int $userID): string` — Marks the notification as read and returns the page it opens (relative links of this system only).
- `markAllRead(int $userID): void`
- `deleteNotification(int $notificationID, int $userID): bool` — Removes one of the user's notifications.
- `deleteAll(int $userID): int` — Removes all the user's notifications; returns how many.
- `deleteMany(array $notificationIDs, int $userID): int` — Removes the chosen notifications of the user; returns how many.
- `deleteRead(int $userID): int` — Removes all the notifications the user has read; returns how many.
- `retryFailedEmails(): int` — E-mails of recent notifications that failed are sent again (called by the ScheduledJob).
- `static url(?string $link): string` — A stored link (page below SITE_URL) as a full address.

**RecommendationService** (SDD_CLASS_206)

- `recommendDrivers(string $licence, string $start, string $end, array $o = array (
)): array` — Returns available drivers ranked by score (SDD 5.17.2.1). $licence: the licence class the vehicle needs. $o: except_task (int[]), except_request, exclude_driver.
- `calculateScore(array $c, array $max): float` — The weighted score of one driver, between 0 and 1 (SDD 5.17.2.2). $c: tasks, weekend, years of the driver. $max: the highest of each among the drivers (at least 1).
- `unavailableReason(array $driver, string $licence, string $start, string $end, array $exceptTaskIDs = array (
), int $exceptRequestID = 0): ?string` — Why a driver cannot take a task, or null. Every assignment checks it, so a driver who fails the filters can never be saved, even when chosen outside the recommendation.
- `driverUnavailableReason(int $driverID, string $licence, string $start, string $end, array $exceptTaskIDs = array (
), int $exceptRequestID = 0): ?string` — The reason for one driver by ID.

**ReportController** (SDD_CLASS_209)

- `getSchedule(string $from, string $to, array $filter = array (
)): array` — All tasks of the period for the calendar. Filter: driver_id, vehicle_id.
- `driverList(): array` — Every driver (also inactive), for the schedule filter.
- `generateReport(string $type, string $month): array` — Builds a report (SDD 5.20.2.1).
- `exportReport(string $type, string $month, string $format): never` — Exports the report as a PDF or Excel file (sends the download and stops).

**RequestController** (SDD_CLASS_203)

- `getChargePerKm(): float`
- `passengerRange(string $type): ?array` — Passengers one vehicle of the type may carry, [min, max], or null when the type has no rule (lorry).
- `passengersFit(string $type, int $n, int $qty): bool` — True when $qty vehicles of the type suit $n passengers (every vehicle within the range).
- `fitQuantity(string $type, int $n, int $maxQty): ?int` — The smallest quantity (up to $maxQty) of the type that suits $n passengers, or null when none does.
- `canOverridePassengerRule(array $user): bool` — The Administrative Assistant and the Head of Admin may pick a vehicle outside the passenger rule (with a reason).
- `reservationEnd(string $return): string` — The end of a reservation: the return time + the buffer.
- `approverOf(array $r): ?array` — The user who approves the request as head (null for a Personal request, or when there is no head).
- `approverForUser(array $user): ?array` — Who approves requests of this user: the head of the department, or of the parent department for a head.
- `isWaitingForHead(array $r, int $userID): bool` — Is the request waiting for this user's approval as head (UC025 main flow)?
- `chargeConfirmed(array $r): bool` — Has the Assistant confirmed the charge of a Personal Self Drive request?
- `isWaitingForHoa(array $r): bool` — Is the request waiting for the Head of Admin as a request (UC025 A2)?
- `isWaitingForAssignment(array $r): bool` — Is the request waiting for the Administrative Assistant (UC003)?
- `waitingText(array $r): string` — What the request is waiting for, in words.
- `driverOptionsFor(array $user, string $type): array` — Which driver options the user may pick for a vehicle type (Pay and Claim for a car; Self Drive for a lorry, GDL drivers only).
- `purposeTypesFor(string $type): array` — Purpose types of a vehicle type (Personal for lorries only).
- `checkPeriod(string $dDate, string $dTime, string $rDate, string $rTime): array` — Checks the trip period. Returns [errors, depart, return].
- `checkAvailability(string $depart, string $return): array` — Returns the units left of each vehicle type for the period (SDD 5.14.2.1).
- `isUrgent(string $depart): bool` — Is the departure within the urgent window (two days)?
- `submitRequest(array $user, array $f, ?array $file): array` — Validates the request, reserves the vehicles and sends the approval email (SDD 5.14.2.2). $file: the supporting letter ($_FILES entry) or null.
- `oneLine(array $r): string` — "#12 from Name (Department): Car x 1, With Driver to X, period"
- `listRequests(array $user, string $scope, array $filter = array (
)): array` — My Request, Department Request or All Request. Returns ['rows', 'total'].
- `listWaitingForHead(array $user): array` — Requests waiting for this head's approval (Urgent first).
- `getRequestDetails(int $requestID): ?array` — Returns the request with its status history, reservations and tasks.
- `isVisibleTo(array $r, array $user): bool` — Can the user see the request? The requester, the head who approves it or the head of its department, the Administrative Assistant and the Head of Admin, and a driver with an approved task on it.
- `canCancel(array $r, array $user): bool` — May the user cancel the request now?
- `cancelRequest(array $user, int $requestID, string $reason): array` — Cancels the request, releases the vehicles and notifies everyone involved (SDD 5.14.2.3).
- `hasApprovalLetter(array $r): bool` — Does the request have an approval letter (an approved Pay and Claim or Personal request)?
- `getApprovalLetter(int $requestID, array $user): ?array` — Builds the approval letter data for an approved Pay and Claim or Personal request.

**ScheduledJob** (SDD_CLASS_211)

- `run(): array` — Runs every job and returns the counts.
- `sendReminders(): int` — One reminder e-mail to the approving head for each request pending more than one day (SDD 5.22.2.2).
- `lapseRequests(): int` — Marks requests pending more than two days as Lapsed and releases their vehicles (SDD 5.22.2.1). A request that is still not approved when its departure time comes lapses too.
- `completeRequests(): int` — Approved requests without UIS drivers (Pay and Claim, Self Drive) are Completed once the return time has passed.
- `static runThrottled(): void` — Runs the jobs at most once every 5 minutes (page loads).

**TaskController** (SDD_CLASS_207)

- `getTask(int $taskID): ?array`
- `getReport(int $taskID): ?array` — The report of a task, or null.
- `getReportHistory(int $reportID): array` — The edit history of a task report (oldest first).
- `getReplacements(int $taskID): array` — The driver replacements of a task (latest first).
- `listInternalTasks(array $filter = array (
)): array`
- `addInternalTask(array $user, array $f): array` — UC004A: adds an internal task (Waiting for Driver) and reserves the vehicle.
- `updateInternalTask(int $taskID, array $f): array` — UC004C: updates an internal task that is not completed; the assigned driver is notified.
- `deleteInternalTask(int $taskID): array` — UC004D: cancels an internal task that is not completed and releases the vehicle (records are never deleted).
- `welfareWindow(string $date): array` — The 24-hour period of a welfare duty day: 12:00 am to 12:00 am the next day.
- `dayPassed(string $date): bool` — Has the duty of this day started (it can no longer be changed)?
- `welfareVehicles(string $date, int $exceptTaskID = 0): array` — Cars and vans free for the duty of a day.
- `createWelfareWeek(array $user, string $weekStart, array $vehicles): array` — UC006A: creates the seven days of a week (days that have passed are skipped) - SDD 5.18.2.1.
- `getWelfareWeek(string $weekStart): array` — Returns the week and its seven days [Y-m-d => task or null].
- `getWelfareWeekByID(int $dutyID): array` — The days (tasks) of a week by its ID.
- `updateWelfareDay(string $weekStart, string $date, int $vehicleID): array` — UC006C: changes the vehicle of a day (or sets the vehicle of a day without duty). The assigned driver is notified.
- `deleteWelfareDay(int $taskID): array` — UC006D: deletes the duty of one day that has not started (cancelled; the vehicle is released).
- `deleteWelfareWeek(int $dutyID): array` — Deletes a week that has not started.
- `getPlaceSuggestions(): array` — Place suggestions for the internal task form: the locations and waiting points typed in earlier internal tasks, most used first (ties: most recent first), plus the starter lists of config/settings.php. Numbering such as "1." or "2)" is removed and the same place in another letter case is counted once.

**VehicleController** (SDD_CLASS_202)

- `listVehicles(array $filter = array (
)): array`
- `getVehicle(int $vehicleID): ?array`
- `addVehicle(array $f): array` — UC002A: checks the plate number is unique and adds the vehicle (Active).
- `updateVehicle(int $vehicleID, array $f): array` — UC002C: updates the current fuel level, current mileage and status (Active or Under Maintenance).
- `deactivateVehicle(int $vehicleID): array` — UC002D: sets the vehicle to Inactive if it has no future booking.
- `upcomingBookings(int $vehicleID): array` — Upcoming bookings of a vehicle: reservations that hold it, and internal tasks and welfare days that use it. Each: kind (reservation|task), id, start, end, label, link.
- `recentProblems(): array` — Task reports with a vehicle problem in the last two weeks.
- `latestReports(int $vehicleID): array` — The latest task reports of the vehicle.
- `freeForReservation(array $reservation): array` — Vehicles of the type that are free for a reservation's period (the Assistant chooses one, UC003 step 3).
- `alternatives(array $booking, array $vehicle): array` — Other vehicles a booking can move to (same type for a reservation; car or van for welfare duty).
- `moveBooking(string $kind, int $id, int $newVehicleID): array` — Moves one booking to another vehicle.

### Data Access Layer (`app/data/`)

**Database** (SDD_CLASS_301)

- `static getConnection(): PDO` — Returns the open connection (opens it the first time).
- `static query(string $sql, array $params = array (
)): array` — Runs a SELECT with bound parameters and returns all rows.
- `static queryOne(string $sql, array $params = array (
)): ?array` — Runs a SELECT and returns the first row, or null.
- `static value(string $sql, array $params = array (
))` — Runs a SELECT and returns the first column of the first row, or null.
- `static execute(string $sql, array $params = array (
)): int` — Runs an INSERT, UPDATE or DELETE with bound parameters and returns the number of rows changed.
- `static lastInsertId(): int` — ID of the last inserted row.
- `static beginTransaction(): void` — Starts a transaction (nested calls join the open one).
- `static commit(): void` — Saves the transaction.
- `static rollback(): void` — Cancels the transaction.
- `static placeholders(array $values): string` — "?, ?, ?" for an IN (...) list.

**Department** (SDD_CLASS_304)

- `static findAll(): array` — Active departments.
- `static findByID(int $departmentID): ?array`
- `static getHead(?int $departmentID, int $exceptUserID = 0): ?array` — The head of the department: its active Head of Department, or the Head of Admin for BPI. $exceptUserID leaves one user out (the head is never asked to approve their own request).
- `static getParent(int $departmentID): ?array` — The parent department, or null for top management.
- `static findChildren(int $departmentID): array` — IDs of the departments that report to this one.

**Driver** (SDD_CLASS_303)

- `static create(int $userID, array $licenceClasses, string $licenceExpiry, string $startDate): bool` — Inserts the driver and licence rows.
- `static update(int $driverID, array $licenceClasses, string $licenceExpiry, string $startDate): bool` — Saves changes to the licence details and the start date of service.
- `static findByID(int $driverID): ?array`
- `static findActive(): array` — Active drivers.
- `static findAll(): array` — Every driver (also inactive), for filters and reports.
- `static hasLicence(array $driver, string $licenceClass, ?string $onDate = NULL): bool` — Does the driver hold the licence class, and is the licence still valid on $onDate?
- `static isAvailable(int $driverID, string $start, string $end, array $exceptTaskIDs = array (
), int $exceptRequestID = 0): bool` — Is the driver free in [start, end)? No overlapping request or internal task that is not Cancelled or Rejected, and no approved schedule change on those dates (SDD 5.25.2.1).
- `static countTasks(int $driverID, string $month): int` — Tasks this month: request tasks, internal tasks and welfare duty (SRS UC009 1.3).
- `static countWeekendTasks(int $driverID, string $month): int` — Tasks this month that start on a Saturday or Sunday.
- `static getYearsOfExperience(array $driver, ?string $onDate = NULL): float` — Years since the start date of service.
- `static isOnWelfareDuty(int $driverID, string $start, string $end): bool` — Is the driver on welfare duty during [start, end)?
- `static monthCounts(string $month): array` — Counts of every driver for a month (Y-m): request, internal, welfare, weekend, tasks (total) and hours. Tasks that are Driver Assigned, Approved or Completed are counted.

**DriverReplacement** (SDD_CLASS_313)

- `static create(int $taskID, int $oldDriverID, int $newDriverID, string $reason): int` — Inserts the replacement (Pending) and returns its ID.
- `static findByID(int $replacementID): ?array`
- `static findPending(): array`
- `static findPendingByTask(int $taskID): ?array`
- `static findByTask(int $taskID): array`
- `static updateStatus(int $replacementID, string $newStatus, int $userID): bool` — Approves or rejects the replacement.
- `static findByMonth(string $month): array` — Replacements of a month (Y-m), for the Driver Replacement report.

**Notification** (SDD_CLASS_314)

- `static create(int $userID, string $message, ?string $link = NULL): int` — Inserts the notification and returns its ID.
- `static findByUser(int $userID, int $limit = 20, int $offset = 0): array` — Notifications of the user, unread first then newest.
- `static countByUser(int $userID): int`
- `static countUnread(int $userID): int`
- `static findByID(int $notificationID, int $userID): ?array`
- `static markRead(int $notificationID, int $userID): bool` — Sets isRead to true.
- `static markAllRead(int $userID): void`
- `static delete(int $notificationID, int $userID): bool` — Deletes one notification of the user.
- `static deleteAll(int $userID): int` — Deletes all the user's notifications; returns how many.
- `static deleteMany(array $notificationIDs, int $userID): int` — Deletes the chosen notifications of the user (others' IDs are ignored); returns how many.
- `static deleteRead(int $userID): int` — Deletes the notifications the user has already read; returns how many.
- `static markEmailSent(int $notificationID): void`
- `static findEmailNotSent(): array` — Notifications of the last two days whose e-mail was not sent (they are tried again by the scheduled job).

**Request** (SDD_CLASS_306)

- `static create(array $d): int` — Inserts the request (Pending) and returns its ID.
- `static coordsEnabled(): bool` — True when request.dest_lat / dest_lng exist. A database imported before they were added gets them here (ALTER TABLE, once; same as database/migrations/2026-12-01-request-dest-coords.sql). Call it outside a transaction: ALTER TABLE commits.
- `static findCoords(int $requestID): ?array` — The pin of the destination: ['lat' => float, 'lng' => float], or null when none was saved.
- `static findByID(int $requestID, bool $forUpdate = false): ?array`
- `static findByRequester(int $userID, array $filter = array (
)): array` — My Request.
- `static findByDepartment(int $departmentID, int $headUserID, array $filter = array (
)): array` — Department Request: requests from the department (not the head's own), and requests of the heads of the departments that report to it (they are approved here).
- `static departmentScope(int $departmentID, int $headUserID): array`
- `static findAll(array $filter = array (
)): array` — All Request.
- `static search(string $scope, array $params, array $filter = array (
)): array` — Search with the filter: status, from, to (departure date), q (ID, destination or requester), order, limit, offset. Returns ['rows' => [...], 'total' => n].
- `static updateStatus(int $requestID, string $newStatus, ?int $userID, ?string $remark = NULL, array $extra = array (
)): bool` — Changes the status and writes RequestStatusHistory. $extra: other columns to set at the same time.
- `static update(int $requestID, array $fields): bool` — Saves other columns (distance and charge, reminder flag).
- `static findPendingOlderThan(int $hours): array` — Pending requests (not Personal) submitted more than $hours hours ago.
- `static findUnapprovedDeparted(): array` — Requests that are still not approved when their departure time comes.
- `static findApprovedReturned(): array` — Approved requests whose return time has passed.
- `static calculateCharge(float $distanceKm, float $chargePerKm = 3.0): float` — distanceKm x the charge per km (RM3).

**RequestStatusHistory** (SDD_CLASS_308)

- `static record(int $requestID, ?string $oldStatus, string $newStatus, ?int $userID, ?string $remark = NULL): void` — Inserts one history row. $userID null = done by the system.
- `static findByRequest(int $requestID): array` — The history of a request, oldest first, with the name and role of the user.
- `static hasRemark(int $requestID, string $prefix): bool` — Is there a history row of the request whose remark starts with $prefix?

**ScheduleChange** (SDD_CLASS_312)

- `static create(array $d): int` — Inserts the change (Pending) and returns its ID.
- `static findByID(int $changeID): ?array`
- `static findPending(): array` — Pending changes.
- `static findDecided(int $limit = 100): array` — Decided changes (latest first).
- `static findByDriver(int $driverID): array`
- `static updateStatus(int $changeID, string $newStatus, ?int $userID, ?string $reason = NULL): bool` — Approves or rejects the change.
- `static isApprovedOn(int $driverID, string $date, ?string $endDate = NULL): bool` — Does the driver have an approved change on the date (or on any date of a period)?

**Task** (SDD_CLASS_309)

- `static create(array $d): int` — Inserts the task and returns its ID.
- `static findByID(int $taskID, bool $forUpdate = false): ?array`
- `static findWaiting(string $source): array` — Tasks waiting for a driver (Waiting for Driver, or returned by the Head of Admin) of one source.
- `static findAssigned(string $source): array` — Tasks of one source with the Driver Assigned status (waiting for the Head of Admin).
- `static findByDriver(int $driverID, ?string $from = NULL, ?string $to = NULL, array $statuses = array (
  0 => 'Driver Assigned',
  1 => 'Approved',
  2 => 'Completed',
), string $order = 'ASC'): array` — Tasks of a driver in a period (by start), with the given statuses.
- `static findByWeek(string $start, string $end, array $filter = array (
)): array` — All tasks (not cancelled or rejected) in a period, for the schedule. Filter: driver_id, vehicle_id.
- `static findByRequest(int $requestID, bool $all = false): array` — The current tasks of a request (rejected and cancelled ones are kept as records but left out).
- `static findByDuty(int $dutyID): array` — The days of a welfare duty week.
- `static findInternal(array $filter = array (
)): array` — Internal tasks with a filter: date, task_type, status.
- `static assignDriver(int $taskID, int $driverID, ?int $vehicleID, int $userID): bool` — Sets the driver and vehicle and the Driver Assigned status.
- `static updateStatus(int $taskID, string $newStatus, ?int $userID = NULL, ?string $reason = NULL): bool` — Approves, rejects, completes or cancels the task.
- `static update(int $taskID, array $fields): bool` — Saves other columns (vehicle, driver, times, description, vendor, type).
- `static findOverlapping(int $driverID, string $start, string $end, array $exceptTaskIDs = array (
), int $exceptRequestID = 0): array` — Request tasks and internal tasks of the driver that overlap [start, end) and are not Cancelled or Rejected. Welfare duty does not block a driver (the driver is only marked, SRS UC009).
- `static findUpcomingByVehicle(int $vehicleID): array` — Internal tasks and welfare duty days that hold the vehicle and have not ended.
- `static findNeedingReplacement(): array` — Approved tasks that need a new driver: the driver has an approved schedule change on that date or asked to be removed from the task, or the driver is no longer active. Tasks with a replacement waiting are left out.
- `static findInternalPlaces(int $limit = 500): array` — Locations and waiting points of the latest internal tasks (for the place suggestions).

**TaskReport** (SDD_CLASS_311)

- `static create(array $d): int` — Inserts the report and returns its ID.
- `static findByTask(int $taskID): ?array`
- `static findByID(int $reportID): ?array`
- `static update(int $reportID, array $d): bool` — Saves changes.
- `static previousMileage(int $vehicleID, int $exceptReportID, string $before): ?int` — The end mileage of the vehicle's report before this one (the mileage before the trip), or null.
- `static isLatestForVehicle(int $reportID, int $vehicleID): bool` — Is this the vehicle's latest report?
- `static findByVehicle(int $vehicleID, int $limit = 10): array` — The latest reports of a vehicle.
- `static findRecentProblems(int $days = 14): array` — Reports with a vehicle problem in the last days.

**TaskReportChange**

- `static ready(): bool` — True when the table exists. A database imported before it was added gets it here (CREATE TABLE IF NOT EXISTS, same as database/migrations/2026-12-01-task-report-change.sql). Call it outside a transaction.
- `static record(int $reportID, ?int $userID, array $changes): void` — Saves one edit: $changes = [field => [old, new]].
- `static findByReport(int $reportID): array` — The edits of a report, oldest first, with the name of the user; 'changes' decoded.

**User** (SDD_CLASS_302)

- `static findByID(int $userID): ?array`
- `static findByStaffID(string $staffID): ?array`
- `static findByEmail(string $email): ?array`
- `static create(array $data): int` — Inserts the user and returns the new ID. $data: staff_id, name, email, phone_no, address, password_hash, department_id, role, pending_role
- `static update(int $userID, array $fields): bool` — Saves changes to the given columns.
- `static deactivate(int $userID): bool` — Sets the status to Inactive (an account is never deleted).
- `static findPendingRoles(): array` — Users with a pending role (UC001C A1).
- `static findByRole(string $roleName): array` — Active users with the role.
- `static findAll(array $filter = array (
)): array` — Accounts that match the filter: q (staff ID or name), role, status, pending (true), limit, offset.
- `static countAll(array $filter = array (
)): int`
- `static exists(string $staffID, string $email, int $exceptUserID = 0): bool` — Is the staff ID or email already registered (by another user)?

**Vehicle** (SDD_CLASS_305)

- `static ensureVendorCols(): void` — Adds is_vendor / vendor_name columns automatically if an older database is missing them.
- `static findAll(array $filter = array (
)): array` — Vehicles that match the filter (type, status, ownership).
- `static findVendors(?string $type = 'Bus'): array` — Active saved vendor vehicles (ordered by vendor name and plate).
- `static findByID(int $vehicleID, bool $forUpdate = false): ?array`
- `static findByPlate(string $plateNo): ?array`
- `static create(array $d): int` — Inserts the vehicle (Active) and returns its ID.
- `static update(int $vehicleID, array $fields): bool` — Saves the current fuel level, current mileage and status.
- `static deactivate(int $vehicleID): bool` — Sets the status to Inactive.
- `static countActive(string $type): int` — Counts active UIS-owned vehicles of a type.
- `static updateFromReport(int $vehicleID, int $mileage, string $fuelLevel, bool $canBeUsed): void` — Updates mileage, fuel level and status after a task report (a vehicle that cannot be used goes Under Maintenance).
- `static findFree(?string $type, string $start, string $end, int $exceptReservationID = 0, int $exceptTaskID = 0): array` — Active UIS-owned vehicles (of a type, or of any type) that are free in [start, end): not chosen for another active reservation and not used by an internal task or welfare duty in that period.

**VehicleReservation** (SDD_CLASS_307)

- `static countUnitsLeft(string $type, string $start, string $end, int $exceptRequestID = 0): int` — Active vehicles of the type minus the overlapping active reservations (SDD 5.29.2.1). Vehicles of the type used by an internal task or welfare duty in the period are taken out as well, because those tasks also hold a vehicle.
- `static reserve(int $requestID, string $type, int $quantity, string $start, string $end): int` — Creates up to $quantity reservations inside the open transaction and returns the number reserved (SDD 5.29.2.2). The vehicle rows of the type are locked first, so two users who submit at the same time cannot both get the last unit.
- `static reserveVendor(int $requestID, string $type, int $quantity, string $start, string $end): void` — Reserves bus units that must be hired from a vendor (Vendor Bus Needed).
- `static release(int $requestID): void` — Sets all reservations of the request to Released.
- `static setVehicle(int $reservationID, ?int $vehicleID): bool` — Stores the vehicle chosen by the Administrative Assistant.
- `static findByID(int $reservationID): ?array`
- `static findByRequest(int $requestID): array` — The reservations of a request (with the chosen vehicle), vendor units last.
- `static findUpcomingByVehicle(int $vehicleID): array` — Active reservations that hold this vehicle and have not ended.
- `static findUpcomingByType(string $type): array` — Active reservations of a type (any vehicle or none) that have not ended.

**WelfareDuty** (SDD_CLASS_310)

- `static create(string $weekStart, int $createdBy): int` — Inserts the week (Waiting for Driver) and returns its ID.
- `static findByWeek(string $weekStart): ?array`
- `static findByID(int $dutyID): ?array`
- `static findByStatus(string $status): array` — Weeks with the status (e.g. Driver Assigned for the Head of Admin).
- `static updateStatus(int $dutyID, string $newStatus): bool`
- `static delete(int $dutyID): bool` — Deletes a week that has not started (with its days).

---

# APPENDIX 2 — Data dictionary (`dsms_db`, 15 tables, generated from `database.sql`)

#### 1. `department`

Table 3.2

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `department_id` | INT | NOT NULL, auto increment |  |
| `department_name` | VARCHAR(150) | NOT NULL |  |
| `parent_department_id` | INT | NULL, default NULL | the department this department reports to; empty for top management |
| `status` | ENUM('Active','Inactive') | NOT NULL, default 'Active' |  |

Keys and constraints:
- PRIMARY KEY (department_id)
- UNIQUE KEY uq_department_name (department_name)
- KEY idx_department_parent (parent_department_id)
- CONSTRAINT fk_department_parent FOREIGN KEY (parent_department_id) REFERENCES department (department_id)

#### 2. `user`

Table 3.3

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `user_id` | INT | NOT NULL, auto increment |  |
| `staff_id` | VARCHAR(20) | NOT NULL |  |
| `name` | VARCHAR(150) | NOT NULL |  |
| `email` | VARCHAR(150) | NOT NULL | must end with the UIS email domain |
| `phone_no` | VARCHAR(20) | NOT NULL |  |
| `address` | VARCHAR(255) | NULL, default NULL |  |
| `photo` | VARCHAR(255) | NULL, default NULL |  |
| `password_hash` | VARCHAR(255) | NOT NULL | bcrypt |
| `department_id` | INT | NOT NULL |  |
| `role` | ENUM('Staff','Head of Department','Administrative Assistant','Head of Admin','Driver') | NOT NULL, default 'Staff' |  |
| `pending_role` | ENUM('Head of Department') | NULL, default NULL | Head of Department role waiting for confirmation |
| `failed_attempts` | TINYINT | NOT NULL, default 0 |  |
| `locked_until` | DATETIME | NULL, default NULL |  |
| `status` | ENUM('Active','Inactive') | NOT NULL, default 'Active' |  |
| `created_at` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |

Keys and constraints:
- PRIMARY KEY (user_id)
- UNIQUE KEY uq_user_staff_id (staff_id)
- UNIQUE KEY uq_user_email (email)
- KEY idx_user_department (department_id,role,status)
- CONSTRAINT fk_user_department FOREIGN KEY (department_id) REFERENCES department (department_id)

#### 3. `driver`

Table 3.4

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `driver_id` | INT | NOT NULL | user ID of the driver |
| `licence_expiry` | DATE | NOT NULL |  |
| `start_date` | DATE | NOT NULL | start date of service, used to count years of experience |

Keys and constraints:
- PRIMARY KEY (driver_id)
- CONSTRAINT fk_driver_user FOREIGN KEY (driver_id) REFERENCES user (user_id)

#### 4. `driver_licence`

Table 3.5

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `driver_id` | INT | NOT NULL |  |
| `licence_class` | ENUM('D','GDL','PSV') | NOT NULL |  |

Keys and constraints:
- PRIMARY KEY (driver_id,licence_class)
- CONSTRAINT fk_licence_driver FOREIGN KEY (driver_id) REFERENCES driver (driver_id)

#### 5. `vehicle`

Table 3.6

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `vehicle_id` | INT | NOT NULL, auto increment |  |
| `plate_no` | VARCHAR(15) | NOT NULL |  |
| `type` | ENUM('Car','MPV','Van','Bus','Lorry') | NOT NULL |  |
| `brand` | VARCHAR(50) | NOT NULL |  |
| `model` | VARCHAR(50) | NOT NULL |  |
| `fuel_type` | ENUM('Petrol','Diesel') | NOT NULL |  |
| `capacity` | SMALLINT | NOT NULL |  |
| `licence_required` | ENUM('D','GDL','PSV') | NOT NULL |  |
| `current_mileage` | INT | NOT NULL, default 0 |  |
| `fuel_level` | ENUM('Full','3/4','1/2','1/4','Empty') | NOT NULL, default 'Full' |  |
| `status` | ENUM('Active','Under Maintenance','Inactive') | NOT NULL, default 'Active' |  |
| `is_vendor` | TINYINT | NOT NULL, default 0 |  |
| `vendor_name` | VARCHAR(150) | NULL, default NULL |  |

Keys and constraints:
- PRIMARY KEY (vehicle_id)
- UNIQUE KEY uq_vehicle_plate (plate_no)
- KEY idx_vehicle_type (type,status)
- CONSTRAINT chk_vehicle_capacity CHECK (capacity > 0)

#### 6. `request`

Table 3.7

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `request_id` | INT | NOT NULL, auto increment |  |
| `requester_id` | INT | NOT NULL |  |
| `department_id` | INT | NOT NULL | department of the requester at the time of the request |
| `vehicle_type` | ENUM('Car','MPV','Van','Bus','Lorry') | NOT NULL |  |
| `quantity` | TINYINT | NOT NULL, default 1 |  |
| `driver_option` | ENUM('With Driver','Pay and Claim','Self Drive') | NOT NULL, default 'With |  |
| `purpose_type` | ENUM('Official','Unofficial','Personal') | NOT NULL |  |
| `purpose` | VARCHAR(255) | NOT NULL |  |
| `destination` | VARCHAR(255) | NOT NULL |  |
| `address` | VARCHAR(255) | NOT NULL |  |
| `dest_lat` | DECIMAL(9,6) | NULL, default NULL | pin of the destination (New Request map), for the driver's navigation |
| `dest_lng` | DECIMAL(9,6) | NULL, default NULL |  |
| `waiting_location` | VARCHAR(150) | NOT NULL |  |
| `officer_name` | VARCHAR(120) | NULL, default NULL | person in charge for the trip; defaults to requester if blank |
| `officer_phone` | VARCHAR(30) | NULL, default NULL |  |
| `depart_datetime` | DATETIME | NOT NULL |  |
| `return_datetime` | DATETIME | NOT NULL |  |
| `no_of_passengers` | SMALLINT | NOT NULL |  |
| `supporting_doc` | VARCHAR(255) | NULL, default NULL | file path of the supporting letter; empty for Personal requests |
| `distance_km` | DECIMAL(7,1) | NULL, default NULL |  |
| `charge` | DECIMAL(8,2) | NULL, default NULL |  |
| `is_urgent` | TINYINT | NOT NULL, default 0 |  |
| `status` | ENUM('Pending','Approved by HoD','Driver Assigned','Approved','Rejected','Cancelled','Lapsed','Completed') | NOT NULL, default 'Pending' |  |
| `date_submitted` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |
| `reminder_sent` | TINYINT | NOT NULL, default 0 |  |
| `hod_id` | INT | NULL, default NULL |  |
| `hod_approved_date` | DATETIME | NULL, default NULL |  |
| `hoa_id` | INT | NULL, default NULL |  |
| `hoa_approved_date` | DATETIME | NULL, default NULL |  |
| `reject_reason` | VARCHAR(255) | NULL, default NULL |  |
| `rejected_date` | DATETIME | NULL, default NULL |  |
| `cancel_reason` | VARCHAR(255) | NULL, default NULL |  |
| `cancelled_by` | INT | NULL, default NULL |  |
| `cancelled_date` | DATETIME | NULL, default NULL |  |

Keys and constraints:
- PRIMARY KEY (request_id)
- KEY idx_request_requester (requester_id)
- KEY idx_request_department (department_id,status)
- KEY idx_request_status (status,date_submitted)
- KEY idx_request_period (depart_datetime,return_datetime)
- CONSTRAINT fk_request_requester FOREIGN KEY (requester_id) REFERENCES user (user_id)
- CONSTRAINT fk_request_department FOREIGN KEY (department_id) REFERENCES department (department_id)
- CONSTRAINT fk_request_hod FOREIGN KEY (hod_id) REFERENCES user (user_id)
- CONSTRAINT fk_request_hoa FOREIGN KEY (hoa_id) REFERENCES user (user_id)
- CONSTRAINT fk_request_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES user (user_id)
- CONSTRAINT chk_request_quantity CHECK (quantity > 0)
- CONSTRAINT chk_request_passengers CHECK (no_of_passengers > 0)
- CONSTRAINT chk_request_return CHECK (return_datetime > depart_datetime)

#### 7. `vehicle_reservation`

Table 3.8

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `reservation_id` | INT | NOT NULL, auto increment |  |
| `request_id` | INT | NOT NULL |  |
| `vehicle_type` | ENUM('Car','MPV','Van','Bus','Lorry') | NOT NULL |  |
| `vehicle_id` | INT | NULL, default NULL | actual vehicle given by the Administrative Assistant; empty until a vehicle is chosen |
| `is_vendor` | TINYINT | NOT NULL, default 0 | Vendor Bus Needed |
| `start_datetime` | DATETIME | NOT NULL | same as the departure time |
| `end_datetime` | DATETIME | NOT NULL | one hour after the return time |
| `status` | ENUM('Active','Released') | NOT NULL, default 'Active' |  |

Keys and constraints:
- PRIMARY KEY (reservation_id)
- KEY idx_reservation_request (request_id)
- KEY idx_reservation_period (vehicle_type,status,start_datetime,end_datetime)
- KEY idx_reservation_vehicle (vehicle_id,status)
- CONSTRAINT fk_reservation_request FOREIGN KEY (request_id) REFERENCES request (request_id)
- CONSTRAINT fk_reservation_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicle (vehicle_id)

#### 8. `welfare_duty`

Table 3.9

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `duty_id` | INT | NOT NULL, auto increment |  |
| `week_start_date` | DATE | NOT NULL | Monday of the week |
| `status` | ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected') | NOT NULL, default 'Waiting |  |
| `created_by` | INT | NOT NULL |  |

Keys and constraints:
- PRIMARY KEY (duty_id)
- UNIQUE KEY uq_welfare_week (week_start_date)
- CONSTRAINT fk_welfare_created_by FOREIGN KEY (created_by) REFERENCES user (user_id)

#### 9. `task`

Table 3.10

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `task_id` | INT | NOT NULL, auto increment |  |
| `task_source` | ENUM('Request','Internal','Welfare Duty') | NOT NULL |  |
| `task_type` | ENUM('Workshop','Refuelling','Test Drive','Operations','Other') | NULL, default NULL | internal tasks only |
| `trip_type` | ENUM('Outbound','Return') | NULL, default NULL | request tasks only |
| `request_id` | INT | NULL, default NULL |  |
| `duty_id` | INT | NULL, default NULL |  |
| `vehicle_id` | INT | NULL, default NULL | empty for a vendor bus |
| `driver_id` | INT | NULL, default NULL | empty for a vendor bus |
| `vendor_name` | VARCHAR(150) | NULL, default NULL |  |
| `vendor_plate_no` | VARCHAR(15) | NULL, default NULL |  |
| `start_datetime` | DATETIME | NOT NULL |  |
| `end_datetime` | DATETIME | NOT NULL | one hour after start by default |
| `description` | VARCHAR(255) | NULL, default NULL |  |
| `locations` | TEXT | NULL, default NULL | internal task destinations (one per line) |
| `waiting_point` | VARCHAR(150) | NULL, default NULL | internal task pickup/waiting location |
| `internal_officer_name` | VARCHAR(120) | NULL, default NULL |  |
| `internal_officer_phone` | VARCHAR(30) | NULL, default NULL |  |
| `status` | ENUM('Waiting for Driver','Driver Assigned','Approved','Rejected','Completed','Cancelled') | NOT NULL, default 'Waiting |  |
| `assigned_by` | INT | NULL, default NULL |  |
| `approved_by` | INT | NULL, default NULL |  |
| `approved_date` | DATETIME | NULL, default NULL |  |
| `reject_reason` | VARCHAR(255) | NULL, default NULL |  |
| `rejected_date` | DATETIME | NULL, default NULL |  |

Keys and constraints:
- PRIMARY KEY (task_id)
- KEY idx_task_driver_period (driver_id,start_datetime,end_datetime)
- KEY idx_task_vehicle_period (vehicle_id,start_datetime,end_datetime)
- KEY idx_task_request (request_id)
- KEY idx_task_duty (duty_id)
- KEY idx_task_status (task_source,status,start_datetime)
- CONSTRAINT fk_task_request FOREIGN KEY (request_id) REFERENCES request (request_id)
- CONSTRAINT fk_task_duty FOREIGN KEY (duty_id) REFERENCES welfare_duty (duty_id)
- CONSTRAINT fk_task_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicle (vehicle_id)
- CONSTRAINT fk_task_driver FOREIGN KEY (driver_id) REFERENCES driver (driver_id)
- CONSTRAINT fk_task_assigned_by FOREIGN KEY (assigned_by) REFERENCES user (user_id)
- CONSTRAINT fk_task_approved_by FOREIGN KEY (approved_by) REFERENCES user (user_id)

#### 10. `task_report`

Table 3.11

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `report_id` | INT | NOT NULL, auto increment |  |
| `task_id` | INT | NOT NULL |  |
| `actual_depart` | DATETIME | NOT NULL |  |
| `actual_return` | DATETIME | NOT NULL |  |
| `end_mileage` | INT | NOT NULL |  |
| `fuel_level` | ENUM('Full','3/4','1/2','1/4','Empty') | NOT NULL |  |
| `vehicle_condition` | ENUM('Good','Problem') | NOT NULL, default 'Good' |  |
| `problem_type` | VARCHAR(50) | NULL, default NULL |  |
| `problem_desc` | VARCHAR(255) | NULL, default NULL |  |
| `photo` | VARCHAR(255) | NULL, default NULL |  |
| `can_be_used` | TINYINT | NOT NULL, default 1 |  |
| `submitted_date` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |

Keys and constraints:
- PRIMARY KEY (report_id)
- UNIQUE KEY uq_report_task (task_id)
- CONSTRAINT fk_report_task FOREIGN KEY (task_id) REFERENCES task (task_id)
- CONSTRAINT chk_report_return CHECK (actual_return > actual_depart)

#### 11. `task_report_change`

Edit history of task reports: the fields a driver changed (old -> new), who and when. Insert-only.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `change_id` | INT | NOT NULL, auto increment |  |
| `report_id` | INT | NOT NULL |  |
| `changed_by` | INT | NULL, default NULL |  |
| `changed_at` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |
| `changes` | TEXT | NOT NULL | JSON: {field: [old, new]} |

Keys and constraints:
- PRIMARY KEY (change_id)
- KEY idx_report_change_report (report_id,changed_at)
- CONSTRAINT fk_report_change_report FOREIGN KEY (report_id) REFERENCES task_report (report_id)
- CONSTRAINT fk_report_change_user FOREIGN KEY (changed_by) REFERENCES user (user_id)

#### 12. `schedule_change`

Table 3.12

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `change_id` | INT | NOT NULL, auto increment |  |
| `driver_id` | INT | NOT NULL |  |
| `task_id` | INT | NULL, default NULL | task affected by the change |
| `start_date` | DATE | NOT NULL |  |
| `end_date` | DATE | NOT NULL |  |
| `reason` | VARCHAR(255) | NOT NULL |  |
| `status` | ENUM('Pending','Approved','Rejected') | NOT NULL, default 'Pending' |  |
| `approved_by` | INT | NULL, default NULL |  |
| `reject_reason` | VARCHAR(255) | NULL, default NULL |  |
| `decision_date` | DATETIME | NULL, default NULL |  |

Keys and constraints:
- PRIMARY KEY (change_id)
- KEY idx_change_driver (driver_id,status,start_date,end_date)
- CONSTRAINT fk_change_driver FOREIGN KEY (driver_id) REFERENCES driver (driver_id)
- CONSTRAINT fk_change_task FOREIGN KEY (task_id) REFERENCES task (task_id)
- CONSTRAINT fk_change_approved_by FOREIGN KEY (approved_by) REFERENCES user (user_id)
- CONSTRAINT chk_change_dates CHECK (end_date >= start_date)

#### 13. `driver_replacement`

Table 3.13

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `replacement_id` | INT | NOT NULL, auto increment |  |
| `task_id` | INT | NOT NULL |  |
| `old_driver_id` | INT | NOT NULL |  |
| `new_driver_id` | INT | NOT NULL |  |
| `reason` | VARCHAR(255) | NOT NULL |  |
| `date_time` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |
| `status` | ENUM('Pending','Approved','Rejected') | NOT NULL, default 'Pending' |  |
| `approved_by` | INT | NULL, default NULL |  |

Keys and constraints:
- PRIMARY KEY (replacement_id)
- KEY idx_replacement_task (task_id,status)
- KEY idx_replacement_date (date_time)
- CONSTRAINT fk_replacement_task FOREIGN KEY (task_id) REFERENCES task (task_id)
- CONSTRAINT fk_replacement_old FOREIGN KEY (old_driver_id) REFERENCES driver (driver_id)
- CONSTRAINT fk_replacement_new FOREIGN KEY (new_driver_id) REFERENCES driver (driver_id)
- CONSTRAINT fk_replacement_approved_by FOREIGN KEY (approved_by) REFERENCES user (user_id)

#### 14. `notification`

Table 3.14

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `notification_id` | INT | NOT NULL, auto increment |  |
| `user_id` | INT | NOT NULL |  |
| `message` | VARCHAR(255) | NOT NULL |  |
| `link` | VARCHAR(255) | NULL, default NULL |  |
| `date_sent` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |
| `is_read` | TINYINT | NOT NULL, default 0 |  |
| `email_sent` | TINYINT | NOT NULL, default 0 |  |

Keys and constraints:
- PRIMARY KEY (notification_id)
- KEY idx_notification_user (user_id,is_read,date_sent)
- CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES user (user_id)

#### 15. `request_status_history`

Table 3.15

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `history_id` | INT | NOT NULL, auto increment |  |
| `request_id` | INT | NOT NULL |  |
| `old_status` | VARCHAR(30) | NULL, default NULL |  |
| `new_status` | VARCHAR(30) | NOT NULL |  |
| `changed_by` | INT | NULL, default NULL | empty when the system made the change |
| `remark` | VARCHAR(255) | NULL, default NULL |  |
| `changed_at` | DATETIME | NOT NULL, default CURRENT_TIMESTAMP |  |

Keys and constraints:
- PRIMARY KEY (history_id)
- KEY idx_history_request (request_id,changed_at)
- CONSTRAINT fk_history_request FOREIGN KEY (request_id) REFERENCES request (request_id)
- CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES user (user_id)
