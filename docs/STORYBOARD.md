# Storyboard DSMS (UC001-UC038)

Setiap skrin ialah wireframe tetingkap pelayar (sidebar mengikut peranan, kandungan sebenar). Fail lukisan: `docs/storyboard.drawio` (halaman S1-S8); pratonton: `docs/storyboard-preview/`. Kod `SCR-xxx-y` ada pada bar kapsyen setiap skrin.


## S1 Account: ACCOUNT & ACCESS: REGISTER, VERIFY, RESET, PROFILE, SIGN IN

UC013-UC016 and sign in. Guest pages use the centred card layout; signed-in pages use the role sidebar.


### UC013 Register Account (Staff / HoD)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-013-A | 1. Register - Step 1 Verify email | `register.php` | guest/emel | Request Code → |
| SCR-013-B | 2. Register - Step 2 Enter code | `register.php` | guest/emel | Code correct → |
| SCR-013-C | 3. Register - Step 3 Your details | `register.php` | guest/emel |  |

### UC014 Send Verification Email (Staff / HoD)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-014-A | 1. Verification email (UIS HTML layout) | `(email)` | guest/emel | User enters code → |
| SCR-014-B | 2. Code failed or expired | `register.php` | guest/emel |  |

### UC015 Reset Password (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-015-A | 1. Forgot password | `forgot_password.php` | guest/emel | Code correct → |
| SCR-015-B | 2. New password | `forgot_password.php` | guest/emel |  |

### UC016 View Profile (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-016-A | 1. My Profile | `profile.php` | staff |  |

### UC035 Update Profile (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-035-A | 1. My Profile | `profile.php` | staff | Edit Profile → |
| SCR-035-B | 2. Edit Profile | `profile.php` | staff |  |

### UC036 Change Password (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-036-A | 1. My Profile | `profile.php` | staff | Change Password → |
| SCR-036-B | 2. Change Password | `profile.php` | staff |  |

### Sign in / out (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-000-A | 1. Login | `login.php` | guest/emel | Admin / HoA role → |
| SCR-000-B | 2. Administrative Assistant Dashboard | `admin/dashboard.php` | aa | Driver role → |
| SCR-000-C | 3. Driver Dashboard | `driver/dashboard.php` | driver |  |

## S2 Requests: VEHICLE REQUESTS: SUBMIT, VIEW, CANCEL, EMAIL AND REMINDER

UC017-UC021. Every role can request a vehicle; the approver depends on the requester's department.


### UC018 Submit Vehicle Request (Every role)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-018-A | 1. Important Instructions | `staff/request_vehicle.php` | staff | I understand → |
| SCR-018-B | 2. New Vehicle Request - Trip period + Vehicle | `staff/request_vehicle.php` | staff | Check Availability → |
| SCR-018-C | 3. New Vehicle Request - Trip details | `staff/request_vehicle.php` | staff | Submit → |
| SCR-018-D | 4. Request submitted | `staff/request.php` | staff |  |

### UC017 View Request (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-017-A | 1. My Request | `staff/my_requests.php` | staff | Filter → |
| SCR-017-B | 2. All Request (Assistant / Head of Admin) | `staff/all_requests.php` | aa | View → |
| SCR-017-C | 3. Request #7 detail | `staff/request.php` | staff |  |

### UC021 Cancel Vehicle Request (Requester / HoD / AA / HoA)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-021-A | 1. Request detail - Cancel Request | `staff/request.php` | staff | Cancel Request → |
| SCR-021-B | 2. Cancel reason | `staff/request.php` | staff | Confirm → |
| SCR-021-C | 3. Request cancelled | `staff/request.php` | staff |  |

### UC019 Send Approval Email (System)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-019-A | 1. Bell notification (approver) | `notifications.php` | hod | Email sent → |
| SCR-019-B | 2. Approval email (UIS HTML layout) | `(email)` | guest/emel |  |

### UC020 Send Approval Reminder Email (System)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-020-A | 1. Reminder email (after 24 hours) | `(email)` | guest/emel | No decision in 48 h → |
| SCR-020-B | 2. All Request - Lapsed and Completed | `staff/all_requests.php` | aa |  |

## S3 Approval: APPROVALS: REQUESTS, ASSIGNMENTS AND SCHEDULE CHANGES

UC025-UC028. The head of department approves requests; the Head of Admin approves driver assignments, BPI requests and schedule changes.


### UC025 Approve / Reject Vehicle Request (Head of Department)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-025-A | 1. Department Request | `supervisor/approvals.php` | hod | Review → |
| SCR-025-B | 2. Review Request #9 | `supervisor/approvals.php?review=9&drawer=1` | hod | Full details → |
| SCR-025-C | 3. Request details - Full details | `staff/request.php?id=9` | hod |  |

### UC028 Add Comment (reason when rejecting) (Head of Department / Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-028-A | 1. Reject - reason dialog | `supervisor/approvals.php` | hod | Reject → |
| SCR-028-B | 2. Requester sees the reason | `staff/request.php?id=9` | staff |  |

### UC026 Approve / Reject Driver Assignment (Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-026-A | 1. Pending Approval - Requests | `admin/approvals.php` | hoa | Open Request → |
| SCR-026-B | 2. Request #7 - Your action | `staff/request.php?id=7` | hoa | Reject → |
| SCR-026-C | 3. Reject - goes back to the Assistant | `staff/request.php?id=7` | hoa |  |

### UC025 A2 / UC026 BPI requests, Internal tasks, Welfare duty, Replacements (Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-026-D | 1. BPI requests | `admin/approvals.php?tab=head` | hoa | Internal tasks → |
| SCR-026-E | 2. Internal tasks | `admin/approvals.php?tab=internal` | hoa | Welfare duty → |
| SCR-026-F | 3. Welfare duty | `admin/approvals.php?tab=welfare` | hoa | Replacements → |
| SCR-026-G | 4. Driver replacements | `admin/approvals.php?tab=replacement` | hoa |  |

### UC027 Approve / Reject Schedule Change (Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-027-A | 1. Schedule Change - Pending | `admin/schedule_changes.php` | hoa | Decided → |
| SCR-027-B | 2. Schedule Change - Decided | `admin/schedule_changes.php?tab=history` | hoa |  |

## S4 Assignment: ASSIGNMENT: REQUEST TASKS, INTERNAL TASKS, WELFARE DUTY, REPLACEMENT

UC003-UC009. The Administrative Assistant assigns vehicles and drivers using the recommendation; the Head of Admin approves.


### UC003 Assign Request Task (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-003-A | 1. Assign Request Task | `admin/assign_driver.php` | aa | Assign → |
| SCR-003-B | 2. Assign request #8 - drawer | `admin/assign_driver.php?id=8` | aa | Pick drivers → |
| SCR-003-C | 3. Driver card picked - summary | `admin/assign_driver.php?id=8` | aa | Submit → |
| SCR-003-D | 4. Waiting for the Head of Admin | `admin/approvals.php` | hoa |  |

### UC009 Recommend Driver (System (inside UC003 / UC005 / UC007 / UC008))

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-009-A | 1. Show all drivers / not available | `admin/assign_driver.php?id=8` | aa | Pick a driver outside → |
| SCR-009-B | 2. Driver outside the recommendation | `admin/assign_driver.php?id=8` | aa |  |

### UC004 Manage Internal Task (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-004-A | 1. Internal Task | `admin/internal_tasks.php` | aa | Add Task → |
| SCR-004-B | 2. Add Task | `admin/internal_tasks.php` | aa |  |

### UC005 Assign Internal Task (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-005-A | 1. Internal Task - Assign Driver | `admin/internal_tasks.php` | aa | Assign Driver → |
| SCR-005-B | 2. Assign Driver | `admin/internal_tasks.php?assign=1` | aa | Submit → |
| SCR-005-C | 3. Head of Admin approves | `admin/approvals.php?tab=internal` | hoa |  |

### UC006 Manage Welfare Duty (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-006-A | 1. Welfare Duty - next week | `admin/welfare.php?week=2026-12-14` | aa | Edit → |
| SCR-006-B | 2. Update Duty Vehicle | `admin/welfare.php?edit_modal=2026-12-14` | aa |  |

### UC007 Assign Welfare Duty (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-007-A | 1. Choose Driver | `admin/welfare.php?week=2026-12-14` | aa | Choose driver → |
| SCR-007-B | 2. Submit to the Head of Admin | `admin/welfare.php?week=2026-12-14` | aa | Submit → |
| SCR-007-C | 3. Head of Admin approves the week | `admin/approvals.php?tab=welfare` | hoa |  |

### UC008 Replace Driver (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-008-A | 1. Needs replacement | `admin/assign_driver.php?tab=replace` | aa | Choose driver → |
| SCR-008-B | 2. Replace Driver | `admin/replace_driver.php?task=9` | aa | Confirm → |
| SCR-008-C | 3. Head of Admin approves | `admin/approvals.php?tab=replacement` | hoa |  |

## S5 Driver: DRIVER: MY TASK, TASK REPORT, SCHEDULE CHANGE

UC022-UC024. Drivers are notified by WhatsApp (Malay) and report each trip.


### UC023 View Assigned Task (Driver)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-023-A | 1. My Task - Upcoming | `driver/tasks.php` | driver | Open View → |
| SCR-023-B | 2. Task details | `driver/task.php?id=10` | driver | Request Change → |
| SCR-023-C | 3. Request Change - reason dialog | `driver/task.php?id=10` | driver |  |

### UC024 Create Task Report (Driver)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-024-A | 1. Task after the trip - Create Report | `driver/task.php?id=9` | driver | Create Report → |
| SCR-024-B | 2. Create Report | `driver/task.php?id=9&report=1#report` | driver | Submit → |
| SCR-024-C | 3. Report sent - Edit | `driver/task.php?id=1` | driver |  |

### UC037 View Task Report (Driver / Administrative Assistant / Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-037-A | 1. Report on the task page | `driver/task.php?id=1` | driver | AA / HoA open the task → |
| SCR-037-B | 2. Task page with the report | `admin/task.php?id=1` | aa |  |

### UC038 Update Task Report (Driver)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-038-A | 1. Report sent - Edit | `driver/task.php?id=1` | driver | Edit → |
| SCR-038-B | 2. Update Report | `driver/task.php?id=1&edit=1` | driver |  |

### UC022 Request Schedule Change (Driver)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-022-A | 1. Schedule Change - New Request | `driver/schedule_change.php` | driver | Submit → |
| SCR-022-B | 2. Request sent | `driver/schedule_change.php` | driver | HoA decides → |
| SCR-022-C | 3. Decision | `driver/schedule_change.php` | driver |  |

## S6 Admin: MANAGE: ACCOUNTS, DRIVERS, VEHICLES, PICKUP LOCATIONS

UC001, UC001A, UC002, UC031-UC034. Administrative Assistant (and Head of Admin). Accounts and vehicles are never deleted, only deactivated.


### UC001 Manage Driver Account (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-001-A | 1. User Account - drivers | `admin/users.php` | aa | Create Driver → |
| SCR-001-B | 2. Create Driver | `admin/add_driver.php` | aa | Save → |
| SCR-001-C | 3. Login details email | `(UIS email)` | guest/emel | View → |
| SCR-001-D | 4. View driver account | `admin/view_user.php?id=19` | aa |  |

### UC031 View Staff Account (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-031-A | 1. User Account - All users | `admin/users.php` | aa | View → |
| SCR-031-B | 2. View account | `admin/view_user.php` | aa |  |

### UC032 Update Staff Role (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-032-A | 1. View account | `admin/view_user.php` | aa | Edit → |
| SCR-032-B | 2. Edit account | `admin/view_user.php?id=5` | aa |  |

### UC033 Approve/Reject Staff Role (Head of Department role request - Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-033-A | 1. Pending Role | `admin/users.php?tab=pending` | aa | Confirm / Reject → |
| SCR-033-B | 2. Confirm the role | `admin/users.php?tab=pending` | aa |  |

### UC002 Manage Vehicle (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-002-A | 1. Vehicle | `admin/vehicles.php` | aa | Add Vehicle → |
| SCR-002-B | 2. Add Vehicle | `admin/add_vehicle.php` | aa | View → |
| SCR-002-C | 3. View vehicle - upcoming bookings | `admin/view_vehicle.php?id=1` | aa |  |

### UC034 Manage Pickup Location (Administrative Assistant)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-034-A | 1. Pickup Location | `admin/pickup_locations.php` | aa | Add Pickup Location → |
| SCR-034-B | 2. Add Pickup Location | `admin/pickup_locations.php` | aa |  |

## S7 Schedule and Reports: SCHEDULE & REPORTS: DRIVER SCHEDULE, REPORT, EXPORT

UC010-UC012. Administrative Assistant and Head of Admin.


### UC010 View Driver Schedule (Administrative Assistant / Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-010-A | 1. Driver Schedule - Week | `admin/schedule.php` | aa | Open a task → |
| SCR-010-B | 2. Task page | `admin/task.php?id=9` | aa |  |

### UC011 View Report (Administrative Assistant / Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-011-A | 1. Report - Driver Workload | `admin/reports.php` | aa |  |

### UC012 Export Report (Administrative Assistant / Head of Admin)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-012-A | 1. Print / PDF / Excel | `admin/reports.php?export=pdf` | aa |  |

## S8 Notifications: NOTIFICATIONS: VIEW AND DELETE

UC029-UC030. In-system notifications for every role.


### UC029 View Notification (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-029-A | 1. Notifications | `notifications.php` | staff | Open → |
| SCR-029-B | 2. Opens the page | `staff/request.php` | staff |  |

### UC030 Delete Notification (All roles)

| Kod | Skrin | URL | Peranan | Aliran |
|---|---|---|---|---|
| SCR-030-A | 1. Select and delete | `notifications.php` | staff | Delete > Delete all → |
| SCR-030-B | 2. Delete all - confirmation | `notifications.php` | staff |  |
