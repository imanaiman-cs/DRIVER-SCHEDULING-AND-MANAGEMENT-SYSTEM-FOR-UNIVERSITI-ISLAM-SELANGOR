# SRS / SDD traceability — use case → class → file

The system follows the updated SRS (UC001–UC034) and the SDD (three layers: `SDD_CLASS_101–111`, `SDD_CLASS_201–215`,
`SDD_CLASS_301–318`, 18-table schema of `dsms_db`). Every use case below is covered by `tests/e2e_flow.py` (end-to-end
over HTTP) and the rules by `tests/RulesTest.php`, `tests/RecommenderTest.php`, `tests/AssignmentTest.php`,
`tests/PickupLocationTest.php`, and `tests/ScheduledJobTest.php`.

## Layers

| SDD layer | Folder | Rule |
|---|---|---|
| View Layer (`SDD_CLASS_101–111`) | the pages + `includes/ui.php` | calls Domain classes only; no SQL (checked by `tests/e2e_flow.py`) |
| Domain Layer (`SDD_CLASS_201–215`) | `app/domain/` | business rules, workflow, rule-based recommendation, notifications |
| Data Access Layer (`SDD_CLASS_301–318`) | `app/data/` | one class per table (+ `Database`), PDO prepared statements |

## Classes

### View Layer (`SDD_CLASS_101–111`)

| SDD class | Implemented in |
|---|---|
| `SDD_CLASS_101` AccountUI | `login.php`, `register.php`, `forgot_password.php`, `profile.php` |
| `SDD_CLASS_102` UserManagementUI | `admin/users.php`, `admin/view_user.php`, `admin/edit_user.php`, `admin/add_driver.php` |
| `SDD_CLASS_103` VehicleUI | `admin/vehicles.php`, `admin/add_vehicle.php`, `admin/view_vehicle.php`, `admin/edit_vehicle.php`, `admin/pickup_locations.php` |
| `SDD_CLASS_104` RequestUI | `staff/request_vehicle.php`, `staff/my_requests.php`, `staff/request.php`, `staff/approval_letter.php`, `admin/vehicle_requests.php` |
| `SDD_CLASS_105` ApprovalUI | `supervisor/approvals.php`, `admin/approvals.php`, `admin/schedule_changes.php` |
| `SDD_CLASS_106` AssignmentUI | `admin/assign_driver.php`, `admin/replace_driver.php` |
| `SDD_CLASS_107` InternalTaskUI | `admin/internal_tasks.php`, `admin/welfare.php` |
| `SDD_CLASS_108` DriverTaskUI | `driver/tasks.php`, `driver/task.php`, `driver/schedule_change.php` |
| `SDD_CLASS_109` ScheduleUI | `admin/schedule.php`, `admin/task.php` |
| `SDD_CLASS_110` ReportUI | `admin/reports.php` |
| `SDD_CLASS_111` NotificationUI | `notifications.php`, the bell in `includes/sidebar.php` |

### Domain Layer (`SDD_CLASS_201–215`)

| SDD class | Implemented in |
|---|---|
| `SDD_CLASS_201` AccountController | `app/domain/AccountController.php` |
| `SDD_CLASS_202` VehicleController | `app/domain/VehicleController.php` (vehicles + UC034 pickup locations: `listLocations`, `addLocation`, `updateLocation`, `deactivateLocation`) |
| `SDD_CLASS_203` RequestController | `app/domain/RequestController.php` |
| `SDD_CLASS_204` ApprovalController | `app/domain/ApprovalController.php` |
| `SDD_CLASS_205` AssignmentController | `app/domain/AssignmentController.php` |
| `SDD_CLASS_206` RecommendationService | `app/domain/RecommendationService.php` |
| `SDD_CLASS_207` TaskController | `app/domain/TaskController.php` |
| `SDD_CLASS_208` DriverTaskController | `app/domain/DriverTaskController.php` |
| `SDD_CLASS_209` ReportController | `app/domain/ReportController.php` (+ `includes/report_export.php` for PDF / Excel) |
| `SDD_CLASS_210` NotificationService | `app/domain/NotificationService.php` (+ `includes/mailer.php`, `includes/whatsapp.php`) |
| `SDD_CLASS_211` ScheduledJob | `app/domain/ScheduledJob.php`, run by `cron/run_jobs.php` and on page loads |
| `SDD_CLASS_212` EmailTemplate | `app/domain/EmailTemplate.php` |
| `SDD_CLASS_213` DriverMessage | `app/domain/DriverMessage.php` |
| `SDD_CLASS_214` RuleEngine | `app/domain/RuleEngine.php` |
| `SDD_CLASS_215` FactBuilder | `app/domain/FactBuilder.php` |

### Data Access Layer (`SDD_CLASS_301–318`)

> `VehicleReservation` (formerly `SDD_CLASS_307`) was removed; `SDD_CLASS_308–319` shifted down by one to `SDD_CLASS_307–318`.

| SDD class | Implemented in | Notes / Key Methods |
|---|---|---|
| `SDD_CLASS_301` Database | `app/data/Database.php` | PDO wrapper, transactions, prepared statements |
| `SDD_CLASS_302` User | `app/data/User.php` | `user` |
| `SDD_CLASS_303` Driver | `app/data/Driver.php` | `driver` + `driver_licence` (per-class `licence_expiry`) |
| `SDD_CLASS_304` Department | `app/data/Department.php` | `department` |
| `SDD_CLASS_305` Vehicle | `app/data/Vehicle.php` | `vehicle`; includes `Vehicle::unitsLeft` and `Vehicle::lockActiveByType` |
| `SDD_CLASS_306` Request | `app/data/Request.php` | `request` (pickup name via `LEFT JOIN pickup_location`) |
| `SDD_CLASS_307` RequestStatusHistory | `app/data/RequestStatusHistory.php` | `request_status_history` (insert-only; formerly `308`) |
| `SDD_CLASS_308` Task | `app/data/Task.php` | `task` (vendor details via `JOIN vendor_bus` + `vendor`; formerly `309`) |
| `SDD_CLASS_309` WelfareDuty | `app/data/WelfareDuty.php` | `welfare_duty` (formerly `310`) |
| `SDD_CLASS_310` TaskReport | `app/data/TaskReport.php` | `task_report` (formerly `311`) |
| `SDD_CLASS_311` ScheduleChange | `app/data/ScheduleChange.php` | `schedule_change` (formerly `312`) |
| `SDD_CLASS_312` DriverReplacement | `app/data/DriverReplacement.php` | `driver_replacement` (formerly `313`) |
| `SDD_CLASS_313` Notification | `app/data/Notification.php` | `notification` (formerly `314`) |
| `SDD_CLASS_314` TaskReportChange | `app/data/TaskReportChange.php` | `task_report_change` (insert-only; formerly `315`) |
| `SDD_CLASS_315` Vendor | `app/data/Vendor.php` | `vendor` (formerly `316`) |
| `SDD_CLASS_316` PickupLocation | `app/data/PickupLocation.php` | `pickup_location` (formerly `317`) |
| `SDD_CLASS_317` VendorBus | `app/data/VendorBus.php` | `vendor_bus` (formerly `318`) |
| `SDD_CLASS_318` FilterRule | `app/data/FilterRule.php` | `filter_rule` (formerly `319`) |

## Use cases (UC001–UC034)

| Use case | Actor(s) | Page(s) | Domain / Data method(s) |
|---|---|---|---|
| UC001 Manage Staff and Driver Account | AA or HOA | `admin/users.php` | `AccountController::listAccounts`, `confirmRole`, `deactivateAccount`, `activateAccount` |
| UC001A Create Driver Account | AA or HOA | `admin/add_driver.php` | `AccountController::createDriverAccount` |
| UC001B–D View / Update / Deactivate | AA or HOA | `admin/view_user.php`, `admin/edit_user.php` | `AccountController::getProfile`, `updateAccount`, `deactivateBlockers` |
| UC002 Manage Vehicle | AA or HOA | `admin/vehicles.php`, `add_vehicle.php`, `view_vehicle.php`, `edit_vehicle.php` | `VehicleController::addVehicle`, `updateVehicle`, `deactivateVehicle`, `moveBooking` |
| UC003 Assign Request Task | AA or HOA | `admin/assign_driver.php` | `AssignmentController::assignRequestTask`, `requestUnits`, `taskWindows`, `VehicleController::freeForRequest` |
| UC004 Manage Internal Task | AA or HOA | `admin/internal_tasks.php` | `TaskController::addInternalTask`, `updateInternalTask`, `deleteInternalTask` |
| UC005 Assign Internal Task | AA or HOA | `admin/internal_tasks.php?assign=` | `AssignmentController::assignInternalTask` |
| UC006 Manage Welfare Duty | AA or HOA | `admin/welfare.php` | `TaskController::createWelfareWeek`, `updateWelfareDay`, `deleteWelfareDay`, `deleteWelfareWeek` |
| UC007 Assign Welfare Duty Task | AA or HOA | `admin/welfare.php` | `AssignmentController::assignWelfareDuty` |
| UC008 Replace Driver | AA or HOA | `admin/replace_driver.php`, `admin/schedule.php?view=replace` | `AssignmentController::replaceDriver`, `listWaiting('Replacement')` |
| UC009 Recommend Driver | inside UC003/005/007/008 | — | `RecommendationService::recommendDrivers`, `calculateScore`, `unavailableReason`, `RuleEngine`, `FactBuilder` |
| UC010 View Driver Schedule | AA, HoA | `admin/schedule.php`, `admin/task.php` | `ReportController::getSchedule` |
| UC011 View Report / UC012 Export | AA, HoA | `admin/reports.php` | `ReportController::generateReport`, `exportReport` |
| UC013 Register Account | Staff, HoD | `register.php` | `AccountController::register` |
| UC014 Send Verification Email | Staff, HoD | `register.php`, `forgot_password.php` | `AccountController::requestCode`, `verifyCode` |
| UC015 Reset Password | All roles | `forgot_password.php` | `AccountController::resetPassword` |
| UC016 Manage Profile | All roles | `profile.php` | `AccountController::updateProfile`, `changePassword` |
| UC017 View Request | All roles | `staff/my_requests.php`, `staff/request.php`, `supervisor/approvals.php`, `admin/vehicle_requests.php`, `staff/approval_letter.php` | `RequestController::listRequests`, `getRequestDetails`, `isVisibleTo`, `getApprovalLetter` |
| UC018 Submit Vehicle Request | All roles | `staff/request_vehicle.php` | `RequestController::checkAvailability`, `submitRequest`, `Vehicle::unitsLeft`, `Vehicle::lockActiveByType` |
| UC019 Send Approval Email | System | on submit | `NotificationService::notify`, `retryFailedEmails`, `EmailTemplate` |
| UC020 Send Approval Reminder Email | System | `cron/run_jobs.php` | `ScheduledJob::sendReminders` |
| UC021 Cancel Vehicle Request | Requester, HoD, AA, HoA | `staff/request.php` | `RequestController::cancelRequest` |
| UC022 Request Schedule Change | Driver | `driver/schedule_change.php`, `driver/task.php` | `DriverTaskController::requestScheduleChange`, `cancelScheduleChange` |
| UC023 View Assigned Task | Driver | `driver/tasks.php`, `driver/task.php` | `DriverTaskController::listAssignedTasks`, `getTaskDetails` |
| UC024 Task Report | Driver | `driver/task.php` | `DriverTaskController::submitReport`, `updateReport` (same day only) |
| UC025 Approve/Reject Vehicle Request | HoD, HoA | `staff/request.php`, `admin/approvals.php` | `ApprovalController::decideRequest` |
| UC026 Approve/Reject Driver Assignment | HoA only | `admin/approvals.php`, `staff/request.php` | `ApprovalController::decideAssignment`, `decideReplacement` |
| UC027 Approve/Reject Schedule Change | HoA only | `admin/schedule_changes.php` | `ApprovalController::decideScheduleChange` |
| UC028 Add Comment | HoD, HoA | reason dialog on every Reject (`assets/js/ui.js`) | stored in `request_status_history.remark` and `reject_reason` columns |
| UC029 View Notification | All roles | `notifications.php`, bell in `includes/sidebar.php`, `ajax/notifications.php` | `NotificationService::listForUser`, `openNotification`, `markAllRead`, `countUnread` |
| UC030 Delete Notification | All roles | `notifications.php`, `ajax/notifications.php` | `NotificationService::deleteNotification`, `deleteMany`, `deleteRead`, `deleteAll` |
| UC031 View Staff Account | AA or HOA | `admin/users.php`, `admin/view_user.php` | `AccountController::listAccounts`, `getProfile` |
| UC032 Update Staff Role | AA or HOA | `admin/edit_user.php`, `admin/view_user.php` | `AccountController::updateAccount`, `deactivateAccount`, `activateAccount`, `deactivateBlockers` |
| UC033 Approve/Reject Staff Role | AA or HOA | `admin/users.php` (Pending tab) | `AccountController::confirmRole` |
| UC034 Manage Pickup Location | AA or HOA | `admin/pickup_locations.php` | `VehicleController::listLocations`, `addLocation`, `updateLocation`, `deactivateLocation` |

## Data dictionary → tables (`dsms_db`, 18 tables)

`department` · `user` · `driver` · `driver_licence` · `vehicle` · `vendor` · `pickup_location` · `vendor_bus` · `filter_rule` · `request` · `welfare_duty` · `task` · `task_report` · `task_report_change` (insert-only) · `schedule_change` · `driver_replacement` · `notification` · `request_status_history` (insert-only).
