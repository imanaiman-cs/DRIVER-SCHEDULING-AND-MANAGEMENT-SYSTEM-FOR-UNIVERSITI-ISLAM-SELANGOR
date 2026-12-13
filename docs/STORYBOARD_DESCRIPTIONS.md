# Storyboard descriptions (one per use case)

Each description goes with the figure of the same use case in `docs/png-by-uc/`. Use cases follow the 38-use-case list; "Sign in / out" and "UC026 other tabs" are two extra figures. The screen codes (SCR-xxx-y) are printed on the caption bar of each screen.


## Account: Account & Access: Register, Verify, Reset, Profile, Sign In


### Figure 1: UC013 Register Account

**Actor:** Staff / HoD

A new staff member or Head of Department creates an account in three steps. In step 1 the user enters the staff ID and a UIS email address and requests a verification code. In step 2 the user types the 6-digit code that was sent to that email. In step 3 the user fills in the full name, department, phone number, role and password. Drivers do not register; their accounts are created by the Administrative Assistant (UC001).

**Screens:**

- SCR-013-A: Register - Step 1 Verify email
- SCR-013-B: Register - Step 2 Enter code
- SCR-013-C: Register - Step 3 Your details

### Figure 2: UC014 Send Verification Email

**Actor:** Staff / HoD

After the user requests a code in UC013, the system sends a verification email in the UIS layout that shows the code and how long it is valid. If the user enters a wrong or expired code, the system shows an error and lets the user request a new code, so registration cannot continue with an unverified email.

**Screens:**

- SCR-014-A: Verification email (UIS HTML layout)
- SCR-014-B: Code failed or expired

### Figure 3: UC015 Reset Password

**Actor:** All roles

A user who forgot the password enters the staff ID and UIS email to receive a verification code. Once the code is accepted, the user sets a new password and returns to the login page.

**Screens:**

- SCR-015-A: Forgot password
- SCR-015-B: New password

### Figure 4: UC016 View Profile

**Actor:** All roles

Every signed-in user can open My Profile to see the account details: staff ID, UIS email, phone number, address, department and role, plus the licence and start date for a driver. The summary shows the number of requests made. The page is the same for all roles.

**Screens:**

- SCR-016-A: My Profile

### Figure 5: UC035 Update Profile

**Actor:** All roles

From My Profile the user clicks Edit Profile. A dialog lets the user change the profile picture, name, phone number and address. The staff ID, UIS email, department and role cannot be changed here; the Administrative Assistant manages them (UC032).

**Screens:**

- SCR-035-A: My Profile
- SCR-035-B: Edit Profile

### Figure 6: UC036 Change Password

**Actor:** All roles

From My Profile the user clicks Change Password. A dialog asks for the current password, the new password and the confirmation. The new password must have at least 8 characters with letters and numbers.

**Screens:**

- SCR-036-A: My Profile
- SCR-036-B: Change Password

### Figure 7: Sign in / out

**Actor:** All roles

The entry point of the system. A registered user signs in with the staff ID (or UIS email) and password. The system then opens the dashboard that belongs to the user's role, so an Administrative Assistant or Head of Admin lands on the admin dashboard and a Driver lands on the driver dashboard. Signing out returns to the login page.

**Screens:**

- SCR-000-A: Login
- SCR-000-B: Administrative Assistant Dashboard
- SCR-000-C: Driver Dashboard

## Requests: Vehicle Requests: Submit, View, Cancel, Email And Reminder


### Figure 8: UC018 Submit Vehicle Request

**Actor:** Every role

Any signed-in user can ask for a vehicle. First the user enters the trip period and number of passengers and clicks Check Availability; the system shows the vehicle types that still have units free for that period. The user then chooses the vehicle type, driver option and quantity, and fills in the trip details (purpose, destination, pickup location, officer, supporting letter). After Submit, the request is created with the status Pending and the approver is notified.

**Screens:**

- SCR-018-A: New Vehicle Request - Trip period + Vehicle
- SCR-018-B: New Vehicle Request - Trip details
- SCR-018-C: Request submitted

### Figure 9: UC017 View Request

**Actor:** All roles

A user follows the requests they have made in My Request, which can be filtered. The Administrative Assistant and the Head of Admin also have All Request, which lists every request. Opening a request shows its details, the vehicles and drivers once assigned, and the status history that records each change, who made it and when.

**Screens:**

- SCR-017-A: My Request
- SCR-017-B: All Request (Assistant / Head of Admin)
- SCR-017-C: Request #7 detail

### Figure 10: UC021 Cancel Vehicle Request

**Actor:** Requester / HoD / AA / HoA

A request can be cancelled from its detail page. The system asks for a reason in a dialog. After the user confirms, the status changes to Cancelled, the reason is written to the status history, the reserved units are released and everyone involved is notified.

**Screens:**

- SCR-021-A: Request detail - Cancel Request
- SCR-021-B: Cancel reason
- SCR-021-C: Request cancelled

### Figure 11: UC019 Send Approval Email

**Actor:** System

When a request needs a decision, the system tells the approver in two ways: a bell notification inside the system and an email in the UIS layout with the request summary and a button to open it. This is done by the system, so the storyboard shows what the approver receives.

**Screens:**

- SCR-019-A: Bell notification (approver)
- SCR-019-B: Approval email (UIS HTML layout)

### Figure 12: UC020 Send Approval Reminder Email

**Actor:** System

If the approver has not decided after 24 hours, the system sends a reminder email. If there is still no decision after 48 hours, the request lapses, and All Request shows it as Lapsed. Completed requests are shown in the same list.

**Screens:**

- SCR-020-A: Reminder email (after 24 hours)
- SCR-020-B: All Request - Lapsed and Completed

## Approval: Approvals: Requests, Assignments And Schedule Changes


### Figure 13: UC025 Approve / Reject Vehicle Request

**Actor:** Head of Department

The Head of Department sees the requests of the department in Department Request. Under Waiting for my approval each request has a Review button that opens a panel with the vehicle, destination, pickup location, purpose, passengers and the supporting letter. The head of department can open Full details, or Approve or Reject. An approved request goes to the Administrative Assistant for assignment.

**Screens:**

- SCR-025-A: Department Request
- SCR-025-B: Review Request #9
- SCR-025-C: Request details - Full details

### Figure 14: UC028 Add Comment (reason when rejecting)

**Actor:** Head of Department / Head of Admin

When a request is rejected, or when the Head of Admin rejects an assignment, the system asks for a reason in a dialog. The reason is required. It is saved in the status history and the requester sees it on the request page.

**Screens:**

- SCR-028-A: Reject - reason dialog
- SCR-028-B: Requester sees the reason

### Figure 15: UC026 Approve / Reject Driver Assignment

**Actor:** Head of Admin

After the Administrative Assistant assigns vehicles and drivers, the Head of Admin sees the request under Pending Approval. The table lists each vehicle, trip, time, driver and the number of tasks the driver has this month, so the head can check for availability. Approve confirms the assignment and notifies the requester and the drivers. Reject returns the task to the Administrative Assistant to assign another driver; the request itself is not rejected.

**Screens:**

- SCR-026-A: Pending Approval - Requests
- SCR-026-B: Request #7 - Your action
- SCR-026-C: Reject - goes back to the Assistant

### Figure 16: UC025 A2 / UC026 BPI requests, Internal tasks, Welfare duty, Replacements

**Actor:** Head of Admin

Pending Approval has more tabs for the Head of Admin: BPI requests (requests from the Administrative Assistant and the drivers, which the Head of Admin approves as head of BPI), Internal tasks (approve or reject a task with the driver and the number of tasks this month), Welfare duty (weekly schedules) and Driver replacements. Each tab shows a message when nothing is waiting.

**Screens:**

- SCR-026-D: BPI requests
- SCR-026-E: Internal tasks
- SCR-026-F: Welfare duty
- SCR-026-G: Driver replacements

### Figure 17: UC027 Approve / Reject Schedule Change

**Actor:** Head of Admin

A driver's request for dates when he or she cannot work reaches the Head of Admin under Schedule Change. The Pending tab lists the driver, dates, reason and the tasks on those dates, with Approve and Reject. The Decided tab keeps the history. An approved driver is not recommended for tasks on those dates, and tasks that fall on them need a replacement driver.

**Screens:**

- SCR-027-A: Schedule Change - Pending
- SCR-027-B: Schedule Change - Decided

## Assignment: Assignment: Request Tasks, Internal Tasks, Welfare Duty, Replacement


### Figure 18: UC003 Assign Request Task

**Actor:** Administrative Assistant

The Administrative Assistant opens Assign Request Task and chooses a request that the head of department has approved. The assignment panel shows the request details and one block for each requested unit. The assistant selects a vehicle and a driver for the outbound and the return trip, either from the select list or by clicking a recommended driver card. The Assignment summary shows the choice, and Submit sends it to the Head of Admin for approval (UC026).

**Screens:**

- SCR-003-A: Assign Request Task
- SCR-003-B: Assign request #8 - drawer
- SCR-003-C: Driver card picked - summary
- SCR-003-D: Waiting for the Head of Admin

### Figure 19: UC009 Recommend Driver

**Actor:** System (inside UC003 / UC005 / UC007 / UC008)

The system recommends drivers inside the assignment screens. It first removes drivers who cannot take the task (wrong licence class, expired licence, approved schedule change or an overlapping task) and then ranks the rest by tasks this month (50%), weekend tasks (30%) and experience (20%). The top three appear as cards with a score. All other drivers are under Show all drivers. If the assistant picks a driver outside the recommendation, the system asks for a confirmation first.

**Screens:**

- SCR-009-A: Show all drivers / not available
- SCR-009-B: Driver outside the recommendation

### Figure 20: UC004 Manage Internal Task

**Actor:** Administrative Assistant

Internal tasks are work with no passenger request: workshop, refuelling and test drives. The Administrative Assistant sees them in Internal Task, can filter by date, type and status, and creates a task with Add Task by filling in the type, date, times, vehicle and description. A task without a driver has the status Waiting for Driver.

**Screens:**

- SCR-004-A: Internal Task
- SCR-004-B: Add Task

### Figure 21: UC005 Assign Internal Task

**Actor:** Administrative Assistant

For an internal task that is waiting for a driver, the Administrative Assistant clicks Assign Driver and picks a driver from the recommended cards or the select list. After Submit the task goes to the Head of Admin, who approves it under Pending Approval > Internal tasks.

**Screens:**

- SCR-005-A: Internal Task - Assign Driver
- SCR-005-B: Assign Driver
- SCR-005-C: Head of Admin approves

### Figure 22: UC006 Manage Welfare Duty

**Actor:** Administrative Assistant

Welfare duty is a 24-hour standby duty with a car or van. The Administrative Assistant opens Welfare Duty, moves between weeks, and sets the duty vehicle for each day with Edit. Each day card shows the vehicle and its driver, and the weekend days are marked.

**Screens:**

- SCR-006-A: Welfare Duty - next week
- SCR-006-B: Update Duty Vehicle

### Figure 23: UC007 Assign Welfare Duty

**Actor:** Administrative Assistant

For each day of a welfare week the assistant clicks Choose driver. A dialog lists the recommended drivers and the others with their scores. When every day has a driver, Submit to the Head of Admin sends the week for approval. Welfare duty counts in each driver's task count, so it rotates among the drivers.

**Screens:**

- SCR-007-A: Choose Driver
- SCR-007-B: Submit to the Head of Admin
- SCR-007-C: Head of Admin approves the week

### Figure 24: UC008 Replace Driver

**Actor:** Administrative Assistant

When a driver has an approved schedule change or is no longer active, the affected task shows under Needs replacement in Assign Request Task, and the assistant opens Replace Driver. The page shows the current driver, a list of drivers ranked by the recommendation, and a field for the new driver and the reason. The Head of Admin approves the replacement under Driver replacements.

**Screens:**

- SCR-008-A: Needs replacement
- SCR-008-B: Replace Driver
- SCR-008-C: Head of Admin approves

## Driver: Driver: My Task, Task Report, Schedule Change


### Figure 25: UC023 View Assigned Task

**Actor:** Driver

The driver sees the approved tasks in My Task, in three tabs: Upcoming, Waiting for report and Past Tasks. Each card shows the vehicle, time, destination, waiting location and officer. The task page adds the full details and a map with links to Google Maps and Waze. The driver can click Request Change and give a reason if he or she cannot do the task.

**Screens:**

- SCR-023-A: My Task - Upcoming
- SCR-023-B: Task details
- SCR-023-C: Request Change - reason dialog

### Figure 26: UC024 Create Task Report

**Actor:** Driver

After the departure time the driver opens the task and clicks Create Report. The form asks for the actual departure and return time, the end mileage, the fuel level and the vehicle condition (Good or Problem). When Problem is chosen, the problem type and description are asked, a photo can be added, and the driver says whether the vehicle can still be used. After Submit the report is saved and the vehicle's mileage and fuel level are updated.

**Screens:**

- SCR-024-A: Task after the trip - Create Report
- SCR-024-B: Create Report
- SCR-024-C: Report sent - Edit

### Figure 27: UC037 View Task Report

**Actor:** Driver / Administrative Assistant / Head of Admin

A saved task report is shown on the task page. The driver sees it on his or her own task; the Administrative Assistant and the Head of Admin open the task from Driver Schedule and see the same report beside the task details: actual times, end mileage, fuel level and vehicle condition.

**Screens:**

- SCR-037-A: Report on the task page
- SCR-037-B: Task page with the report

### Figure 28: UC038 Update Task Report

**Actor:** Driver

A driver can correct a report on the day it was submitted. Edit opens the Update Report form with the saved values, and Save updates the report and the vehicle. The change is kept in the report history. After that day the page only shows the report.

**Screens:**

- SCR-038-A: Report sent - Edit
- SCR-038-B: Update Report

### Figure 29: UC022 Request Schedule Change

**Actor:** Driver

The driver tells the Vehicle Section the dates when he or she cannot work by entering From date, To date and a reason. The request shows as Pending, and it can be cancelled until it is decided. The Head of Admin approves or rejects it (UC027), and the driver sees the result in the same table.

**Screens:**

- SCR-022-A: Schedule Change - New Request
- SCR-022-B: Request sent
- SCR-022-C: Decision

## Admin: Manage: Accounts, Drivers, Vehicles, Pickup Locations


### Figure 30: UC001 Manage Driver Account

**Actor:** Administrative Assistant

The Administrative Assistant manages driver accounts in User Account, which can be filtered by role. Drivers do not register, so Create Driver asks for the staff ID, name, UIS email, phone number, the expiry date of each licence class (D, GDL, PSV), the join date and the driver category. The system emails the login details to the driver. The account page shows the details, with Edit to update them and Deactivate. An account is never deleted. A driver with upcoming tasks cannot be deactivated until the tasks are replaced.

**Screens:**

- SCR-001-A: User Account - drivers
- SCR-001-B: Create Driver
- SCR-001-C: Login details email
- SCR-001-D: View driver account

### Figure 31: UC031 View Staff Account

**Actor:** Administrative Assistant

The Administrative Assistant sees all staff and Head of Department accounts in User Account, with search by staff ID or name and a filter by role. View opens the account page with the details, the number of requests and the request list.

**Screens:**

- SCR-031-A: User Account - All users
- SCR-031-B: View account

### Figure 32: UC032 Update Staff Role

**Actor:** Administrative Assistant

On the account page the Administrative Assistant clicks Edit. A dialog changes the department and the role (Staff or Head of Department). Only one Head of Department is allowed in each department.

**Screens:**

- SCR-032-A: View account
- SCR-032-B: Edit account

### Figure 33: UC033 Approve/Reject Staff Role

**Actor:** Head of Department role request - Administrative Assistant

A staff member who registered as Head of Department waits in the Pending Role tab. The Administrative Assistant clicks Confirm, and after a confirmation the user becomes the Head of Department of the department and can approve its requests. Reject keeps the user as Staff.

**Screens:**

- SCR-033-A: Pending Role
- SCR-033-B: Confirm the role

### Figure 34: UC002 Manage Vehicle

**Actor:** Administrative Assistant

The Administrative Assistant manages the vehicles in Vehicle, filtered by type. Add Vehicle asks for the plate number, type, required licence class, brand, model, fuel type, seats, mileage, fuel level and a photo. The vehicle page shows the details, the upcoming bookings and the latest task reports. A booking can be moved to another vehicle with Move. Vehicles are never deleted, only deactivated.

**Screens:**

- SCR-002-A: Vehicle
- SCR-002-B: Add Vehicle
- SCR-002-C: View vehicle - upcoming bookings

### Figure 35: UC034 Manage Pickup Location

**Actor:** Administrative Assistant

The Administrative Assistant manages the pickup locations that appear in the vehicle request form. Locations can be searched and filtered as Active or Inactive. Add Pickup Location creates one with a name, Update renames it, and Deactivate or Activate switches it on or off. A location is never deleted.

**Screens:**

- SCR-034-A: Pickup Location
- SCR-034-B: Add Pickup Location

## Schedule and Reports: Schedule & Reports: Driver Schedule, Report, Export


### Figure 36: UC010 View Driver Schedule

**Actor:** Administrative Assistant / Head of Admin

Driver Schedule shows request tasks, internal tasks and welfare duty by date and time in the Week, Day and Month views. It can be filtered by date, driver and vehicle. Each type has its own colour, a dashed task is waiting for approval and the shaded area is overtime (17:00 to 08:00) and weekends. Clicking a task opens its page with the driver, vehicle, destination and the task report.

**Screens:**

- SCR-010-A: Driver Schedule - Week
- SCR-010-B: Task page

### Figure 37: UC011 View Report

**Actor:** Administrative Assistant / Head of Admin

In Report the user chooses a report (Driver Workload) and a month. The table lists each driver with the request tasks, internal tasks, welfare duties, total tasks and weekend tasks, and a total row. The Administrative Assistant and the Head of Admin use it to see how evenly the work is shared.

**Screens:**

- SCR-011-A: Report - Driver Workload

### Figure 38: UC012 Export Report

**Actor:** Administrative Assistant / Head of Admin

The report can be printed or exported as PDF or Excel with the Print, PDF and Excel buttons above the table. The exported file has the same columns as the report on the screen.

**Screens:**

- SCR-012-A: Print / PDF / Excel

## Notifications: Notifications: View And Delete


### Figure 39: UC029 View Notification

**Actor:** All roles

The bell and the Notifications page list the messages of the system, such as an approved request or a changed driver. The count of new messages is shown, Mark all as read clears it, and opening a message goes to the page it is about.

**Screens:**

- SCR-029-A: Notifications
- SCR-029-B: Opens the page

### Figure 40: UC030 Delete Notification

**Actor:** All roles

The user can delete notifications that are no longer needed: select some and use Delete selected, or use Delete to remove all or only the read ones. A confirmation dialog asks first before everything is deleted.

**Screens:**

- SCR-030-A: Select and delete
- SCR-030-B: Delete all - confirmation
