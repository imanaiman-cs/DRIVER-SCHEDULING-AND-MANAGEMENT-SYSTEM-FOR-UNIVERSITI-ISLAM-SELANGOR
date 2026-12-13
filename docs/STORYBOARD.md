# DSMS Storyboard — one per function (UC001–UC034)

Driver Scheduling & Management System, Universiti Islam Selangor (UIS) Vehicle Section (BPI).

Format: UX storyboard. Each function is a row of numbered screens. For each screen: the **screen**, what the **user does**, the **transition** to the next screen (blue box in the diagram) and what the **system** does.
Visual version: `storyboard.drawio` (pages S1–S8) and the PNG previews in `storyboard-preview/` (S1–S8). Real screenshots of the running system are in `screenshots/`.

Actors: Staff, HoD (Head of Department), Driver, AA (Administrative Assistant), HoA (Head of Admin), System (scheduled job).

Sources: `README.md`, `docs/SYSTEM_OVERVIEW.md`, `docs/SRS_SDD_REFERENCE.md`, `docs/SRS_TRACEABILITY.md`, and the page labels in the PHP pages.

## Account  (preview: `storyboard-preview/S1.png`)

### UC013 Register Account

Actor: **Staff / HoD**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Verify email** | Register; Staff ID; UIS email; Request Code | User enters staff ID and a UIS email (name@uis.edu.my) and taps Request Code. | Code sent | Checks the domain, sends a 6-digit code (UC014). |
| 2 | **Enter code** | Verification code; Submit; Resend Code | User types the 6-digit code from the email. | Code correct | Verifies the code (15 min, 5 tries). |
| 3 | **Your details** | Full name; Department; Phone number; Role; Password; Register | User fills in the details. Head of Department is disabled when the department already has one. | Account created | Creates the account as Staff. A HoD role stays pending and the AA is notified. |
| 4 | **Login** | Welcome Back; Staff ID or UIS email; Password; Log in | User signs in with the new account. | — | Goes to the dashboard of the role. |

### UC014 Send Verification Email

Actor: **Staff / HoD**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Request code** | UIS email | User asks for a verification code on Register or Forgot Password. | Code generated | Creates a 6-digit code, expires in 15 minutes. |
| 2 | **Email** | VERIFICATION CODE; Your verification code; 1 2 3 4 5 6; Expires in 15 minutes | The UIS HTML email shows the code in large type. | User copies code | Sent through the mailer, one email per request. |
| 3 | **Enter code** | Verification code; Submit; Resend Code | User enters the code. | Wrong 5 times or expired | Verifies the code. |
| 4 | **Code failed** | The code has expired or was wrong 5 times; Resend Code; Use another staff ID or email | The code stops working. | — | User must request a new code. |

### UC015 Reset Password

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Forgot password** | Staff ID; UIS email; Request Code | User gives staff ID and UIS email of an active account. | Code sent | Only active accounts get a code. |
| 2 | **Enter code** | Verification code; Submit; Start again | User enters the emailed code. | Code correct | Verifies the code (UC014). |
| 3 | **New password** | Confirm password; Save | User chooses a new password (8+ characters, letters and numbers). | Password saved | Saves the bcrypt hash. |
| 4 | **Login** | Welcome Back; Staff ID; Password; Log in | User signs in with the new password. | — | — |

### UC016 Manage Profile

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **My Profile** | Name, role, department; Account details; Edit Profile; Change Password | User opens My Profile from the top-right menu. | Edit Profile | Drivers also see licence classes and start date. |
| 2 | **Edit Profile** | Phone number; Address; Profile picture; Save; Cancel | User changes phone, address or photo. | Save | Checks photo size and type before saving. |
| 3 | **Change Password** | Current password; New password; Confirm password; Save | User changes the password. | Save | Verifies the current password. |
| 4 | **Profile updated** | Changes saved; Account details | The profile shows the new details. | — | — |

### Sign in / out

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Login** | Universiti Islam Selangor; Welcome Back; Staff ID or UIS email; Password; Log in | User enters Staff ID or UIS email and password. | Credentials correct | Checks the password hash. |
| 2 | **Dashboard** | Today / Pending / Tasks | User lands on the dashboard of the role. | Log Out | Redirects by role: Staff, HoD, Driver, AA, HoA. |
| 3 | **Locked** | Too many failed attempts; Try again in 15 minutes; Forgot password | After 5 wrong passwords the account is locked. | — | Unlocks by itself after 15 minutes. |

## Requests  (preview: `storyboard-preview/S2.png`)

### UC018 Submit Vehicle Request

Actor: **Every role**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Trip period** | Departure date / time; Return date / time; Passengers; Check Availability | User enters the trip dates, times and passengers. | Check Availability | Computes units left per type (Vehicle::unitsLeft). Urgent if less than 2 days. |
| 2 | **Vehicle** | Car / MPV / Van / Bus / Lorry; Driver; Quantity | Types that do not suit the passengers are greyed out. User picks a type and driver option. | Vehicle chosen | Fills the quantity that suits the passengers. |
| 3 | **Trip details** | Purpose type; Purpose; Destination; Pickup location; Supporting letter; Submit | User fills purpose, destination, map pin, pickup location and attaches the letter. | Submit | Locks the vehicle type, rechecks units, saves the request (first come, first served). |
| 4 | **Request saved** | Pending; Request #101; Waiting for approval | The request page shows status Pending. | — | Notifies and emails the approver (UC019). |

### UC017 View Request

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **My Request** | New Request; Filter; Urgent / Lapsed | User sees own requests. HoD sees Department Request, AA and HoA see All Request. | Open a request | Urgent requests are shown first. |
| 2 | **Request detail** | Driver Assigned; Request details; Cancel Request | Trip, purpose, destination, approver and supporting letter. | Scroll | Access is checked per role. |
| 3 | **Status history** | Who, when, reason | Every status change with who, when and the reason. | Approved | History is insert-only. |
| 4 | **Approval letter** | Print Approval Letter | Approved Pay and Claim and Personal requests can be printed or saved as PDF. | — | — |

### UC021 Cancel Vehicle Request

Actor: **Requester / HoD / AA / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Request detail** | Driver Assigned; Cancel Request | User opens an active request before departure and taps Cancel Request. | Cancel Request | Only active requests before the departure can be cancelled. |
| 2 | **Reason** | Cancel request; Reason (required); Cancel Request; Back | A reason is required (UC028). | Confirm | Cancels tasks, rejects pending replacements, releases units. |
| 3 | **Cancelled** | History updated | The request shows Cancelled with the reason in the history. | — | Notifies requester, approver, AA and drivers. |

### UC019 Send Approval Email

Actor: **System**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Submit** |  | The requester submits a request. | Request saved | Finds the approver by department. |
| 2 | **Bell** | 3; Request #101 needs your approval | The approver gets an in-system notification. | Email sent | Notification is stored. |
| 3 | **Email** | ACTION NEEDED; Request #101 needs your approval; View request #101 | The UIS HTML email has a button to the request. | Opens the link | A failed email is retried every hour. |
| 4 | **Request page** | Request #101; Pending; Approve; Reject | The approver lands on the request page. | — | — |

### UC020 Send Approval Reminder Email

Actor: **System**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Reminder** | Request #101 is waiting for your approval; Review request #101 | One reminder email after 24 hours without a decision. | Still no decision | Sent by the hourly job (cron/run_jobs.php). |
| 2 | **Lapsed** | Not approved within two days | After 48 hours (or at departure for Urgent) the request lapses. | — | Releases the units and notifies the requester. Personal requests never lapse. |
| 3 | **Completed** | Return time has passed | After the return time the request is completed. | — | Completes Pay and Claim, Self Drive and Personal requests. |

## Approval  (preview: `storyboard-preview/S3.png`)

### UC025 Approve / Reject Vehicle Request

Actor: **HoD / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Department Request** | Waiting / All; Full details | The approver sees requests waiting for approval (Urgent first). | Open a request | Requests lapse after 48 hours. |
| 2 | **Request detail** | Request #101; Supporting letter; Approve; Reject | The approver reviews the trip and the letter. | Approve | With Driver goes to the AA. Pay and Claim and Self Drive go to the HoA. |
| 3 | **Approved by HoD** | Request #101 | The request is approved. | — | Notifies the AA to assign vehicle and driver. |
| 4 | **Rejected** | Reason: ... | If rejected, the reason is shown to the requester. | — | Releases the units and notifies the requester. |

### UC028 Add Comment

Actor: **HoD / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Request detail** | Approve; Reject | The approver taps Reject (or Cancel). | Reject | Opens the reason dialog. |
| 2 | **Reason** | Reject request #101; Reason (required); Confirm reject | A reason is required; an empty reason is blocked. | Confirm | Stores the reason with the status change. |
| 3 | **History** | Status history; Reason is shown | The reason is shown in the status history. | — | Saved in request_status_history.remark. |

### UC026 Approve / Reject Driver Assignment

Actor: **HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Pending Approval** | Requests / Internal / Welfare; Request #7 | The HoA sees assignments waiting for approval. | Review | Also lists internal tasks, welfare duty and replacements. |
| 2 | **Check drivers** | Vehicle, trip, time, driver; Approve; Reject | The HoA checks the drivers are free and approves. | Approve | Rechecks driver availability on approve. |
| 3 | **Approved** | Drivers notified | Tasks and the request become Approved. | — | Each driver gets one WhatsApp message. Requester and AA are notified. |
| 4 | **Rejected** | Reason: ...; Assign again | If rejected, the AA assigns again. | — | Tasks become Rejected, the reservation is kept. |

### UC027 Approve / Reject Schedule Change

Actor: **HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Schedule Change** | Pending / Decided | The HoA sees driver unavailability requests. | Open request | Pending tab first. |
| 2 | **Detail** | Driver, dates, reason; Tasks on those dates; Approve; Reject | The HoA sees the dates and affected tasks. | Approve | Reject needs a reason. |
| 3 | **Approved** | Driver not recommended on those dates | The driver is skipped in recommendations on those dates. | — | Affected tasks appear under Needs replacement. AA notified. |

## Assignment  (preview: `storyboard-preview/S4.png`)

### UC003 Assign Request Task

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Waiting queue** | Assign Request Task; Urgent; Assign | The AA sees Approved by HoD requests, Urgent first. | Open request | First come, first served. |
| 2 | **Assign request** | Assign request #8; Vehicle; Outbound driver; Return driver; Same driver for return; Task duration (hours) | The AA picks the actual vehicle and the task duration (default 1 hour). | Pick drivers | Shows only vehicles free for the period. |
| 3 | **Driver cards** | Outbound / Return; #1 89% / #2 88% / #3 86%; Show all drivers (6 more) | The AA clicks a recommended driver card (UC009). | Driver selected | Selecting fills outbound and return. |
| 4 | **Summary** | Assignment summary; Submit; Cancel | The AA checks the summary and submits. | Submit | Request becomes Driver Assigned. HoA is notified. |

### UC009 Recommend Driver

Actor: **System**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Stage 1: filter** | Rule-based filter; Active, licence, not Management, no leave, no overlap | Drivers who cannot do the task are removed. | Eligible drivers | RuleEngine + FactBuilder + filter_rule. |
| 2 | **Stage 2: score** | Weighted score; Tasks 50% / Weekend 30% / Service 20% | The remaining drivers are scored. | Ranked | Fewer tasks and more service score higher. |
| 3 | **Recommended** | #1 89% / #2 88% / #3 86%; Show all drivers | The best 3 are marked Recommended. | Pick another driver | Welfare duty and recently returned drivers are flagged. |
| 4 | **Warning** | Not recommended; 4 tasks this month; Confirm; Back | Choosing a non-recommended driver needs confirmation. | — | Shows the driver's task count. |

### UC004 Manage Internal Task

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Internal Task** | Add Task; Task type; Status | The AA sees all internal tasks. | Add Task | Workshop, Refuelling, Test Drive, Operations, Other. |
| 2 | **Add Task** | Task type; Date; Start / End time; Vehicle; Locations; Waiting point; Save | The AA fills the task and picks the vehicle. | Save | Checks Vehicle::unitsLeft. |
| 3 | **Saved** | Waiting for Driver; View | The task is saved as Waiting for Driver. | — | Past or completed tasks cannot be deleted. |

### UC005 Assign Internal Task

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Internal Task** | Waiting for Driver; Assign Driver | The AA taps Assign Driver on a waiting task. | Assign Driver | Opens the driver list. |
| 2 | **Assign Driver** | #1 / #2 / #3 | The AA picks a driver from the recommendation (UC009). | Select | Same filters as request tasks. |
| 3 | **Driver Assigned** | Waiting for the Head of Admin | The task is waiting for approval. | HoA approves | HoA approves in Pending Approval (UC026). |

### UC006 Manage Welfare Duty

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Welfare Duty** | Previous / Next week; Week of 07 Dec | The AA opens a week of 24-hour duty days. | Pick a day | Days Monday to Sunday. |
| 2 | **Add day** | Monday; Vehicle (car or van); Save; Clear | The AA picks a vehicle for the day. | Save | Checks Vehicle::unitsLeft. |
| 3 | **Week saved** | Waiting for Driver | The days show their vehicle. | — | Edit or delete a day or the whole week. |

### UC007 Assign Welfare Duty

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Week** | Week of 07 Dec; Waiting for Driver | Each day needs a driver. | Pick a driver | Drivers with a request that day are not recommended. |
| 2 | **Pick driver** | #1 / #2 / #3; Friday - Van BMV 952 | The AA picks a driver per day (UC009). | All days assigned | Welfare duty does not block request tasks. |
| 3 | **Submit week** | Submit to the Head of Admin | The AA submits the whole week. | HoA approves | Week becomes Driver Assigned. |

### UC008 Replace Driver

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Needs replacement** | Week / Month / Needs replacement | Tasks of drivers with approved unavailability are listed. | Replace Driver | Also opened from an approved task not yet started. |
| 2 | **Replace** | New driver; Reason; Submit | The AA picks a new driver (UC009) and gives the reason. | Submit | The previous driver keeps the task until approval. |
| 3 | **Pending** | Waiting for the Head of Admin | The replacement waits for approval. | HoA approves | UC026. |
| 4 | **Notified** | New driver assigned; Previous driver notified; Requester notified | Everyone involved is told. | — | Drivers receive a WhatsApp message (Malay). |

## Driver  (preview: `storyboard-preview/S5.png`)

### UC023 View Assigned Task

Actor: **Driver**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **WhatsApp** | TUGASAN PEMANDU; Tarikh, Masa, Kenderaan; Lokasi + Peta; Butiran Lanjut | The driver receives the task by WhatsApp with a link. | Open link | One message per request, in Malay. |
| 2 | **My Task** | Upcoming / Past; Approved | The driver sees upcoming and past tasks. | Open a task | Shows tasks in date order. |
| 3 | **Task detail** | Request task (return); Request Change | Status, vehicle, destination, officer and the destination map. | Navigate | Uses the requester's map pin. |
| 4 | **Navigate** | Google Maps; Waze | The driver taps Google Maps or Waze. | — | Opens navigation to the destination. |

### UC024 Task Report

Actor: **Driver**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Task detail** | Request task; Approved; You can create the report after the departure time; Create Report | After the departure time the driver can create the report. | Create Report | Shown only after departure. |
| 2 | **Report** | Actual departure time; Actual return time; End mileage (km); Fuel level; Vehicle condition | The driver enters times, mileage and fuel. | Next | Mileage cannot be lower than before. |
| 3 | **Problem** | Problem type; Description; Photo; Can still be used; Submit | If the vehicle has a problem the driver describes it. | Submit | Cannot be used sets the vehicle Under Maintenance. |
| 4 | **Completed** | Edit history | The task is Completed. The driver can correct the report the same day. | — | Every correction is kept as Edit history. AA is notified. |

### UC022 Request Schedule Change

Actor: **Driver**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Schedule Change** | New request | The driver sees past requests and their status. | New request | Pending requests can be cancelled. |
| 2 | **Request** | From date; To date; Reason; Submit | The driver gives dates they cannot work. | Submit | Can also start from Request Change on one task. |
| 3 | **Pending** | Cancel | The request waits for the Head of Admin. | HoA decides | UC027. |
| 4 | **Decided** | Approved; Decided by HoA | The driver sees the decision. | — | If approved the driver is skipped in recommendations on those dates. |

## Admin  (preview: `storyboard-preview/S6.png`)

### UC001 Manage Accounts (UC031-033)

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **User Account** | All users / Pending Role; Search; Create Driver | The AA sees all accounts. | Pending Role | Accounts are never deleted. |
| 2 | **Pending Role** | Asks: Head of Department; Confirm; Reject | The AA confirms or rejects a Head of Department role. | Confirm | The user is notified. One HoD per department. |
| 3 | **Edit** | Name / phone; Department; Role; Save | The AA updates the department or role. | Deactivate | UC032. |
| 4 | **Deactivate** | Cannot deactivate; Driver has upcoming tasks | A driver with upcoming tasks or a HoD with pending requests is blocked. | — | The blocking items are listed. |

### UC001A Create Driver Account

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **User Account** | Create Driver | The AA taps Create Driver. | Create Driver | AA only. |
| 2 | **Create Driver** | Staff ID / Name; UIS email / Phone; Class D / GDL / PSV; Expiry dates; Join date; Driver category; Save | The AA enters the driver details and licence classes. | Save | Licence expiry is checked per class. |
| 3 | **Email** | LOGIN DETAILS; Staff ID and password; Log in | The driver gets the login details by email. | — | — |
| 4 | **User list** | Active | The new driver is in the list. | — | — |

### UC002 Manage Vehicle

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Vehicle** | All / Car / MPV / Van / Bus; Saga / Serena / Hiace; Add Vehicle | The AA sees the fleet with photos and status. | Add Vehicle | Vehicles are never deleted. |
| 2 | **Add Vehicle** | Plate number; Vehicle type; Required licence class; Brand / Model; Mileage; Vehicle photo; Save | The AA adds a vehicle. | Save | Licence class filters drivers in UC009. |
| 3 | **Vehicle page** | Edit; Deactivate | The AA views, edits or deactivates a vehicle. | Deactivate | Upcoming bookings must be moved first. |
| 4 | **Move booking** | Upcoming bookings; Move to another vehicle | Each booking is moved to another vehicle. | — | Then maintenance or deactivation is allowed. |

### UC034 Manage Pickup Location

Actor: **AA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Pickup Location** | Add Pickup Location; All / Active / Inactive | The AA sees the pickup places. | Add | Locations are never deleted. |
| 2 | **Add / Update** | Name; Save; Cancel | The AA adds or renames a place. | Save | Offered in the New Request form. |
| 3 | **Deactivate** | Inactive | A place can be deactivated or activated again. | — | Old requests keep the name. |

## Schedule and Reports  (preview: `storyboard-preview/S7.png`)

### UC010 View Driver Schedule

Actor: **AA / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Week** | Week / Day / Month / Needs replacement; Request / Internal / Welfare | The calendar shows all tasks. OT hours and weekends are shaded. | Filter | Dashed = waiting for approval. |
| 2 | **Filter** | Date; All drivers; All vehicles | Filter by driver or vehicle. | Open a task | UC010. |
| 3 | **Needs replacement** | Week / Day / Month / Needs replacement; Replace Driver | Tasks of drivers who cannot work (AA only). | Replace | Links to UC008. |
| 4 | **Task page** | Task details; Report; Replacements | Details, report and replacements. | — | — |

### UC011 View Report

Actor: **AA / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Report** | Choose a report and a month; Month; Show | The user picks Driver Workload, Driver Replacement or Vehicle Usage. | Show | Monthly. |
| 2 | **Driver Workload** | Driver Workload - December 2026; Total | The report is shown on screen. | — | Request, internal and welfare tasks, weekend tasks. |

### UC012 Export Report

Actor: **AA / HoA**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Report** | Driver Workload; Print; PDF; Excel | The user taps Print, PDF or Excel. | Export | includes/report_export.php. |
| 2 | **File** | driver-workload.xlsx | The file is downloaded. | — | — |

## Notifications  (preview: `storyboard-preview/S8.png`)

### UC029 View Notification

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Bell** | 6 new; Mark all read | The bell shows the unread count and latest items. | Open a notification | Poll via ajax/notifications.php. |
| 2 | **Notifications** | Mark all as read | The full list. | Open | Pagination. |
| 3 | **Target page** | Request #101; Pending | The notification opens its page and is marked read. | — | — |

### UC030 Delete Notification

Actor: **All roles**

| # | Screen | Shows | User does | Transition | System |
|---|---|---|---|---|---|
| 1 | **Notifications** | Select all; Delete selected | The user selects notifications. | Delete | Delete one (x), Delete read, Delete selected or Delete all. |
| 2 | **Confirm** | Delete all notifications?; Delete all; Cancel | Delete all asks for confirmation. | Confirm | Unread items are kept by Delete read. |
| 3 | **Empty** | Notifications; No notification | The list is empty. | — | — |

## End-to-end overview

```
Staff submits (UC018) -> HoD approves (UC025) -> AA assigns vehicle + driver (UC003 + UC009)
   -> HoA approves (UC026) -> Driver gets WhatsApp (UC023) -> Driver reports (UC024) -> Completed
Side paths: Reject / Cancel (UC021, UC028) | Lapse (UC020) | Replace driver (UC008) | Schedule change (UC022, UC027)
```
