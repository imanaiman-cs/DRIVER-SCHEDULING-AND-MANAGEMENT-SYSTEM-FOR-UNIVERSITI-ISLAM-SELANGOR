# DSMS Storyboard — one per function (UC001–UC034)

Driver Scheduling & Management System, Universiti Islam Selangor (UIS) Vehicle Section (BPI).
Source: `README.md`, `docs/SYSTEM_OVERVIEW.md`, `docs/SRS_SDD_REFERENCE.md`, `docs/SRS_TRACEABILITY.md`.

**How to read.** Each storyboard is a sequence of frames. A frame is one screen: *what the user sees → what the user does → what the system does.*
Actors: **Staff**, **HoD** (Head of Department), **Driver**, **AA** (Administrative Assistant), **HoA** (Head of Admin), **System** (scheduled job).
`⚠` marks an alternative or error frame.

Contents
1. Account: UC013, UC014, UC015, UC016, Sign in
2. Requests: UC018, UC017, UC021, UC019, UC020
3. Approval: UC025, UC028, UC026, UC027
4. Assignment: UC003, UC009, UC004, UC005, UC006, UC007, UC008
5. Driver: UC023, UC024, UC022
6. Admin: UC001/UC031–033, UC002, UC034
7. Schedule and reports: UC010, UC011, UC012
8. Notifications: UC029, UC030

---

## 1. Account

### UC013 Register Account (Staff / HoD) — `register.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Register, step 1: Staff ID + UIS email | Types staff ID and `@uis.edu.my` email, taps **Request Code** | Validates domain, runs UC014 |
| 2 | Step 2: Code box | Enters the 6-digit code | Verifies code (15 min, 5 tries) |
| 3 | Step 3: Details form (Department first, then Role) | Fills name, phone, department, role (Staff / HoD), password ×2 | Checks password (8+ chars, letters and numbers). HoD option is disabled if the department already has one |
| 4 | Success banner, redirect to Login | Taps **Register** | Creates account as **Staff**. If HoD was chosen the role is *pending* and the AA is notified |

⚠ Staff ID or email already registered → refused, link to Forgot Password.

### UC014 Send Verification Email — `register.php`, `forgot_password.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Any form with **Request Code** | Taps Request Code | Generates 6-digit code, stores expiry |
| 2 | "Code sent" notice | Opens mailbox | UIS HTML email, label VERIFICATION CODE, code shown large |
| 3 | Code box | Types code | ⚠ 5 wrong tries or 15 min → code dies, user must request a new one |

### UC015 Reset Password — `forgot_password.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Login → **Forgot password** | Enters staff ID + email | Accepts only an **active** account, sends code (UC014) |
| 2 | Code box | Enters code | Verifies |
| 3 | New password form | Enters new password ×2 | Saves bcrypt hash, shows "Password changed" |
| 4 | Login | Signs in with new password | — |

### UC016 Manage Profile — `profile.php`, `change_password.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Profile (details; drivers also see licence classes, expiry, start date) | Opens profile from sidebar | Loads account |
| 2 | Edit panel | Changes phone, address, photo (validated for size and type) | Saves, shows new avatar |
| 3 | Change password | Current + new + confirm | Verifies current, saves new |

### Sign in / out — `login.php`, `logout.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Login | Staff ID **or** UIS email + password | Checks credentials |
| 2 | Role dashboard | — | Redirects by role (Staff, HoD → `staff/`, Driver → `driver/`, AA, HoA → `admin/`) |
| 3 | ⚠ Wrong password ×5 | — | Locks account 15 min, auto-unlocks. Inactive accounts cannot sign in |

---

## 2. Requests

### UC018 Submit Vehicle Request (every role) — `staff/request_vehicle.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | **Trip period**: departure and return date/time, passengers | Fills, taps **Check Availability** | Computes units left per type (`Vehicle::unitsLeft`, 1 h return buffer). Marks **Urgent** if departure is less than 2 days from today; **Outstation** if return date is after departure date |
| 2 | **Vehicle**: cards Car / MPV / Van / Bus / Lorry with units free | Picks a type, driver option (With Driver, Pay and Claim for car, Self Drive for lorry with GDL), quantity | Types outside the passenger range are greyed with the reason; quantity auto-fills (100 passengers → 3 buses). AA / HoA see **Use anyway** with a reason |
| 3 | **Trip details**: purpose type, purpose, destination, address, **map pin**, pickup location, waiting place, officer name/phone | Official / Unofficial: uploads supporting letter (PDF/JPG/PNG, 5 MB). Personal (lorry): enters round-trip km, sees RM3/km charge | Inline upload validation; destination suggestions (`api/destination_suggestions.php`); pin saved as `dest_lat`/`dest_lng` |
| 4 | Review → **Submit** | Taps Submit | Locks the vehicle type (`FOR UPDATE`), rechecks units, saves request (FCFS). Buses above units left become **Vendor Bus Needed**. Routes to approver, emails them (UC019) |
| 5 | Request detail page, status **Pending** | — | Shown in My Requests |

⚠ Not enough units → "no longer available", choose another type or quantity. ⚠ Department has no head → cannot submit.
Routing: HoD of the requester's department; BPI (AA, drivers) → HoA; HoA → parent department head; **Personal** → AA → HoA.

### UC017 View Request — `staff/my_requests.php`, `staff/request.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | **My Requests** list (Urgent on top; filter by status, date) | Opens menu | Lists own requests. HoD sees Department Requests, AA / HoA see All Requests |
| 2 | Request detail: trip, vehicles, drivers, supporting letter | Taps a row | Access-checked (`isVisibleTo`) |
| 3 | Status history timeline (who, when, reason) | Scrolls | Reads `request_status_history` |
| 4 | **Approval letter** button (Pay and Claim / Personal, approved) | Taps | Printable page, save as PDF |

### UC021 Cancel Vehicle Request — `staff/request.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Request detail, active status, before departure | Taps **Cancel request** | Opens reason dialog |
| 2 | Reason dialog | Enters reason, confirms | Status → **Cancelled**; tasks cancelled (completed kept); pending replacements rejected; units released |
| 3 | Banner "Cancelled" | — | Notifies requester, approver, AA, drivers involved |

Who: requester, HoD, AA, HoA.

### UC019 Send Approval Email — System, on submit
| # | Screen | Actor | System response |
|---|---|---|---|
| 1 | — | Requester submits | In-app notification + email to approver (label ACTION NEEDED, button to the request) |
| 2 | Approver's inbox | Approver opens email | Link lands on the request page |
| 3 | ⚠ Email failed | — | Hourly job retries failed emails |

### UC020 Send Approval Reminder Email — System, `cron/run_jobs.php`
| # | Trigger | System response |
|---|---|---|
| 1 | Request pending 24 h | One reminder email to approver |
| 2 | Non-Personal request not approved 48 h after submission, or at departure time (Urgent) | Status → **Lapsed**, units released, requester notified. Personal requests never lapse |
| 3 | Return time passes | Request → **Completed** (Pay and Claim / Self Drive / Personal, or when all reports are in) |

---

## 3. Approval

### UC025 Approve / Reject Vehicle Request (HoD, HoA for BPI) — `supervisor/approvals.php`, `admin/approvals.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Bell shows new item, **Approvals** queue (Urgent first, then FCFS) | Opens a request | Shows trip, letter, vehicles |
| 2 | Request with **Approve** / **Reject** | Taps Approve | With Driver → **Approved by HoD**, AA notified. Pay and Claim / Self Drive → goes to HoA, then **Approved** |
| 3 | ⚠ Reject → reason dialog (UC028) | Types reason | **Rejected**, units released, requester notified |

### UC028 Add Comment — reason dialog (`assets/js/ui.js`)
| # | Screen | Action | Result |
|---|---|---|---|
| 1 | Any Reject or Cancel | Tap button | Modal "Reason (required)" |
| 2 | Modal | Types, confirms | Saved in `request_status_history.remark` and reject / cancel reason columns; empty reason is blocked |

### UC026 Approve / Reject Driver Assignment (HoA) — `admin/approvals.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Pending Approval: assignments, internal tasks, welfare weeks, replacements | Opens an item | Shows vehicle, drivers, trips |
| 2 | **Approve** | Taps | Rechecks driver availability. Tasks → **Approved**; when all tasks done, request → **Approved**. Requester, drivers, AA notified; each driver gets one WhatsApp (Malay) |
| 3 | ⚠ **Reject** + reason | Types reason | Tasks → **Rejected**, AA assigns again, reservation kept |

### UC027 Approve / Reject Schedule Change (HoA) — `admin/schedule_changes.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Schedule Changes list, Pending | Opens request | Shows dates, reason, affected tasks |
| 2 | **Approve** | Taps | Driver excluded from recommendations on those dates; affected tasks listed under *Needs replacement*; AA notified |
| 3 | ⚠ **Reject** + reason | Types | Driver notified |

---

## 4. Assignment

### UC003 Assign Request Task (AA) — `admin/assign_driver.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Vehicle Requests waiting queue (Urgent first) | Opens a request in *Approved by HoD* | Shows units reserved |
| 2 | Per vehicle: vehicle picker (free for the period) | Chooses the actual vehicle | Lists `freeForRequest` only |
| 3 | Driver picker with Recommended badges (UC009) | Picks outbound and return driver | Warning if not in top 3 |
| 4 | Task times (default 1 h each) | Adjusts for long trips | Creates outbound task at departure and return task at return |
| 5 | Vendor bus (if needed): vendor, plate, driver, grant / permit / licence copies | Uploads documents | Saved in `vendor`, `vendor_bus` |
| 6 | **Assign** | Taps | Request → **Driver Assigned**, HoA notified |

Personal lorry: AA picks a driver or confirms the Self Drive charge.

### UC009 Recommend Driver (inside UC003 / 005 / 007 / 008)
| # | Frame | System response |
|---|---|---|
| 1 | Driver list opens | **Stage 1** `RuleEngine` removes: inactive; wrong or expired licence class (D car/MPV/van, GDL lorry, PSV bus); Management drivers (unless AA uses **Select Management Driver**); approved schedule change; overlapping tasks |
| 2 | Scoring | **Stage 2** score: tasks this month 50%, weekend tasks 30%, years of service 20%. Top 3 flagged **Recommended**; welfare duty / returned under 24 h flagged but selectable |
| 3 | ⚠ AA picks non-recommended driver | Warning with that driver's task count, confirmation required |

### UC004 Manage Internal Task (AA) — `admin/internal_tasks.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Internal Tasks list | Taps **Add** | Opens form |
| 2 | Form: type (Workshop, Refuelling, Test Drive, Operations, Other), date, times, vehicle, purpose, locations (one per line), waiting point, officer | Fills; suggestions and "Often used" buttons help | Checks `Vehicle::unitsLeft`, saves as **Waiting for Driver** |
| 3 | Edit / delete | Taps | Allowed until completed; past or completed ones cannot be deleted |

### UC005 Assign Internal Task (AA) — `admin/internal_tasks.php?assign=`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Task row **Assign** | Taps | Driver list from UC009 |
| 2 | Picks driver, confirms | — | **Driver Assigned**, HoA notified (UC026) |

### UC006 Manage Welfare Duty (AA) — `admin/welfare.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Welfare list | **New week** | Form |
| 2 | Week grid: 7 days, 24 h from 12:00 am, car or van per day | Fills days | Checks units, saves week as **Waiting for Driver** |
| 3 | Edit / delete day or week | — | Allowed per rules |

### UC007 Assign Welfare Duty Task (AA) — `admin/welfare.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Week grid | Picks driver per day (UC009; drivers with a request or internal task that day are not recommended) | Welfare duty does not block request tasks |
| 2 | **Assign** | Taps | **Driver Assigned**, HoA approves the whole week |

### UC008 Replace Driver (AA) — `admin/replace_driver.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Task (approved, not started) or *Driver Schedule → Needs replacement* | Taps **Replace driver** | Opens form |
| 2 | New driver (UC009) + reason | Selects, types reason | Creates replacement **Pending**; previous driver keeps the task |
| 3 | HoA approves | — | Previous driver, new driver and requester notified (WhatsApp *PEMBATALAN* / *GANTIAN*) |

---

## 5. Driver

### UC023 View Assigned Task — `driver/tasks.php`, `driver/task.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | WhatsApp message (Malay, with link) or **My Tasks** | Opens link | Lists upcoming and past tasks |
| 2 | Task detail: status, date/time, vehicle, destination, address, waiting place, purpose, passengers, officer with **Call** | — | Loads `getTaskDetails` |
| 3 | **Destination map** with pin | Taps **Google Maps** or **Waze** | Opens navigation. Older requests without a pin search by destination and address. Internal tasks: buttons per location |

### UC024 Task Report — `driver/task.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Task detail after departure time shows **Report** form | Opens | — |
| 2 | Form: actual depart and return, end mileage, fuel level, condition | Fills | Mileage cannot be lower than the vehicle's last |
| 3 | Problem section: type (Plate, Tyre, Lights, Body Damage, Engine, Others), description, photo, *still usable?* | Fills if any | "No" sets vehicle **Under Maintenance** |
| 4 | **Submit** | Taps | Task → **Completed**; vehicle mileage and fuel updated; AA notified (problems first) |
| 5 | ⚠ Same-day edit | Corrects fields | Saved; every change (field, old → new, who, when) in **Edit history** |

### UC022 Request Schedule Change — `driver/schedule_change.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Schedule Change page (history of requests) | **New request** | Form |
| 2 | Dates from–to + reason, or **Request Change** on one task | Submits | **Pending**, HoA notified |
| 3 | ⚠ Pending item | **Cancel** | Request withdrawn |

---

## 6. Admin

### UC001 Manage Staff and Driver Account, UC031 View, UC032 Update Role, UC033 Approve / Reject Role (AA) — `admin/users.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Users list with search, filters and **Pending** tab | Opens Users | Lists accounts |
| 2 | Pending tab: HoD role requests | **Confirm** or **Reject** (UC033) | User notified; only one HoD per department |
| 3 | `admin/view_user.php` → `edit_user.php` | Changes department, role, licence, start date (UC032) | Saved |
| 4 | **Deactivate / Activate** | Taps | Accounts are never deleted. ⚠ Blocked, with list, if a driver has upcoming tasks or a HoD has pending requests |

### UC001A Create Driver Account (AA) — `admin/add_driver.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Add Driver form | Name, staff ID, UIS email, phone, licence classes (D, GDL, PSV) with expiry, start date | Validates per-class licence |
| 2 | **Create** | Taps | Account created; login details emailed (UIS layout) |

### UC002 Manage Vehicle (AA) — `admin/vehicles.php`, `add_vehicle.php`, `view_vehicle.php`, `edit_vehicle.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Fleet grid with photos, status filter | **Add vehicle** | Form: plate, type, brand, model, fuel, capacity, licence needed, mileage, fuel level, photo, vendor |
| 2 | Vehicle page | **Edit** | Update details |
| 3 | Set **Under Maintenance** or **Inactive** | Taps | ⚠ If upcoming bookings exist, each must be moved to another vehicle first (`moveBooking`) |

### UC034 Manage Pickup Location (AA) — `admin/pickup_locations.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Pickup Locations list | **Add** | Name saved as active |
| 2 | Row | **Edit** or **Deactivate** | Used in the request form dropdown (plus *Other*), emails and WhatsApp |

---

## 7. Schedule and reports

### UC010 View Driver Schedule (AA, HoA) — `admin/schedule.php`, `admin/task.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Calendar (week / month), OT hours (17:00–08:00) and weekends shaded | Filters by driver or vehicle | Draws tasks |
| 2 | **Needs replacement** view | Opens | Tasks of drivers with approved schedule change (links to UC008) |
| 3 | Task page | Taps a task | Details, report, replacements |

### UC011 View Report — `admin/reports.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Reports: Driver Workload, Driver Replacement, Vehicle Usage | Picks report and month | Table on screen |

### UC012 Export Report — `admin/reports.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Report view | Taps **Print**, **PDF** or **Excel** | Downloads via `includes/report_export.php` |

---

## 8. Notifications

### UC029 View Notification — `notifications.php`, bell, `ajax/notifications.php`
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Bell with unread count | Taps bell | Dropdown of latest |
| 2 | **Notifications** page | Taps a notification | Marks read, goes to its page |
| 3 | **Mark all read** | Taps | All read |

### UC030 Delete Notification
| # | Screen | User action | System response |
|---|---|---|---|
| 1 | Notification row | Taps × | Deleted |
| 2 | Toolbar | **Delete read** (keeps unread) | Read ones removed |
| 3 | Toolbar | **Select all / Delete selected** | Selected removed |
| 4 | Toolbar | **Delete all** → confirmation | All removed |

---

## End-to-end overview (the main story)

```
Staff submits (UC018) ─► HoD approves (UC025) ─► AA assigns vehicle + driver (UC003 + UC009)
   ─► HoA approves (UC026) ─► Driver gets WhatsApp (UC023) ─► Driver reports (UC024) ─► Completed
Side paths: Reject / Cancel (UC021, UC028) · Lapse (UC020) · Replace driver (UC008) · Schedule change (UC022, UC027)
```
