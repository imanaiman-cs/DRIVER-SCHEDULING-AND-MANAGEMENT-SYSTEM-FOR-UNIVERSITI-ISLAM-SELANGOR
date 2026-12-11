<?php
// ============================================================
// SDD_CLASS_205 - AssignmentController (Domain Layer, SDD_PKG_200)
// Rules for assigning drivers to request tasks (UC003), internal tasks (UC005) and welfare duty (UC007), recording
// vendor buses (UC003 A3) and replacing drivers (UC008). Every assignment goes to the Head of Admin (UC026).
// ============================================================

class AssignmentController
{
    private NotificationService $notifier;
    private RecommendationService $recommender;
    private RequestController $requests;

    public function __construct()
    {
        $this->notifier = new NotificationService();
        $this->recommender = new RecommendationService();
        $this->requests = new RequestController();
    }

    /** Requests (source Request), internal tasks (Internal) or tasks needing a new driver (Replacement) waiting for the Assistant. */
    public function listWaiting(string $source): array
    {
        if ($source === 'Request') {
            $rows = Request::search("((r.status = 'Approved by HoD' AND r.driver_option = 'With Driver') OR (r.status = 'Pending' AND r.purpose_type = 'Personal'))", [],
                ['order' => 'r.is_urgent DESC, r.date_submitted'])['rows'];   // priority-based: Urgent first, then first come first served
            return array_values(array_filter($rows, fn($r) => $this->requests->isWaitingForAssignment($r)));
        }
        if ($source === 'Replacement') { return Task::findNeedingReplacement(); }
        return Task::findWaiting($source === 'Welfare Duty' ? Task::WELFARE : Task::INTERNAL);
    }

    /** The outbound and return task periods of a request for a task length of $hours. */
    public function taskWindows(array $r, float $hours): array
    {
        $len = (int)round($hours * 3600);
        $d = strtotime($r['depart_datetime']); $ret = strtotime($r['return_datetime']);
        return ['Outbound' => [date('Y-m-d H:i:s', $d), date('Y-m-d H:i:s', min($d + $len, $ret))],
                'Return'   => [date('Y-m-d H:i:s', $ret), date('Y-m-d H:i:s', $ret + $len)]];
    }

    /** One uploaded file of a field named like grant_copy[<reservationID>] as a plain $_FILES entry, or null. */
    private function nestedFile(array $files, string $field, int $key): ?array
    {
        if (!isset($files[$field]['name'][$key])) { return null; }
        $f = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $k) { $f[$k] = $files[$field][$k][$key] ?? null; }
        return (int)$f['error'] === UPLOAD_ERR_NO_FILE ? null : $f;
    }

    /**
     * Checks the vendor bus details of one unit and, for a new bus, stores its three copies and the bus. Returns [vendor_bus_id, null] or [0, error].
     * $a: vendor_bus_id (a saved bus) or vendor_id / vendor_name, vendor_location, vendor_phone, plate_no, driver_name, driver_ic, driver_phone.
     * $saved collects the stored files so the caller can delete them when the assignment fails later.
     */
    private function prepareVendorBus(array $a, array $files, int $reservationID, array &$saved): array
    {
        if ((int)($a['vendor_bus_id'] ?? 0) > 0) {
            return VendorBus::findByID((int)$a['vendor_bus_id']) ? [(int)$a['vendor_bus_id'], null] : [0, 'The saved vendor bus was not found.'];
        }
        $t = fn(string $k, int $max) => mb_substr(trim((string)($a[$k] ?? '')), 0, $max);
        $plate = strtoupper($t('plate_no', 15));
        $drv = ['driver_name' => $t('driver_name', 120), 'driver_ic' => $t('driver_ic', 20), 'driver_phone' => $t('driver_phone', 30)];
        if ($plate === '') { return [0, 'Enter the plate number of the vendor bus.']; }
        foreach (['driver_name' => 'name', 'driver_ic' => 'IC number', 'driver_phone' => 'phone number'] as $k => $label) {
            if ($drv[$k] === '') { return [0, "Enter the $label of the vendor driver."]; }
        }
        $vendorID = (int)($a['vendor_id'] ?? 0);
        if ($vendorID > 0) {
            if (!Vendor::findByID($vendorID)) { return [0, 'The vendor was not found.']; }
        } else {
            $vn = $t('vendor_name', 150); $vl = $t('vendor_location', 150); $vp = $t('vendor_phone', 30);
            if ($vn === '' || $vl === '' || $vp === '') { return [0, 'Select a vendor, or enter the name, location and phone number of a new vendor.']; }
        }
        $paths = [];
        foreach (['grant_copy' => 'grant', 'permit_copy' => 'permit', 'licence_copy' => 'driver licence'] as $field => $label) {
            $file = $this->nestedFile($files, $field, $reservationID);
            if (!$file) { return [0, "Upload the copy of the $label of the vendor bus."]; }
            $doc = saveUploadedDocument($file, 5242880);
            if (!$doc['ok']) { return [0, "The copy of the $label: " . $doc['error']]; }
            $saved[] = $doc['path']; $paths[$field] = $doc['path'];
        }
        if ($vendorID <= 0) { $vendorID = Vendor::create($vn, $vl, $vp); }
        return [VendorBus::create(['vendor_id' => $vendorID, 'plate_no' => $plate, 'grant_copy_path' => $paths['grant_copy'], 'permit_copy_path' => $paths['permit_copy'],
                                   'licence_copy_path' => $paths['licence_copy']] + $drv), null];
    }

    /**
     * The units of a request (1..quantity): whether each unit must be a vendor bus (Bus units above unitsLeft
     * considering earlier requests FCFS), and any vehicle previously assigned to it.
     */
    public function requestUnits(array $r): array
    {
        if ($r['driver_option'] === Request::PAY_AND_CLAIM) { return []; }
        $rid = (int)$r['request_id'];
        $qty = max(1, (int)$r['quantity']);
        $start = $r['depart_datetime'];
        $end = $this->requests->reservationEnd($r['return_datetime']);
        $uisLeft = Vehicle::unitsLeft($r['vehicle_type'], $start, $end, 0, 0, $rid);
        $uisSlots = $r['vehicle_type'] === 'Bus' ? min($qty, $uisLeft) : $qty;
        $assignedVehicles = [];
        foreach (Task::findByRequest($rid) as $t) {
            if ($t['vehicle_id'] && !in_array((int)$t['vehicle_id'], $assignedVehicles, true)) {
                $assignedVehicles[] = (int)$t['vehicle_id'];
            }
        }
        $units = [];
        for ($i = 1; $i <= $qty; $i++) {
            $isVendor = $r['vehicle_type'] === 'Bus' && $i > $uisSlots;
            $units[] = [
                'unit' => $i,
                'vehicle_type' => $r['vehicle_type'],
                'start_datetime' => $start,
                'end_datetime' => $end,
                'is_vendor' => $isVendor ? 1 : 0,
                'vehicle_id' => $isVendor ? null : ($assignedVehicles[$i - 1] ?? null),
            ];
        }
        return $units;
    }

    /**
     * Creates the outbound and return tasks with the chosen vehicles and drivers (SDD 5.16.2.1).
     * $assignments = [unitNo => ['vehicle_id', 'outbound', 'return', 'use_vendor', vendor bus fields (see prepareVendorBus)], ...]
     * $hours: task length (1 hour by default; longer for a long-distance trip). $distance: corrected distance of a Personal request.
     * $files: $_FILES (grant_copy, permit_copy, licence_copy of each vendor bus, keyed by unit number 1..quantity).
     */
    public function assignRequestTask(array $user, int $requestID, array $assignments, float $hours, ?float $distance = null, array $files = []): array
    {
        $saved = [];
        $res = $this->assign($user, $requestID, $assignments, $hours, $distance, $files, $saved);
        if (!$res['ok']) { foreach ($saved as $path) { deleteStoredDocument($path); } }
        return $res;
    }

    private function assign(array $user, int $requestID, array $assignments, float $hours, ?float $distance, array $files, array &$saved): array
    {
        if ($hours < 0.5 || $hours > 24) { return wfFail('The task duration must be between 0.5 and 24 hours.'); }
        $uid = (int)$user['user_id'];
        Database::beginTransaction();
        try {
            $r = Request::findByID($requestID, true);
            if (!$r || !$this->requests->isWaitingForAssignment($r)) { Database::rollback(); return wfFail('This request is not waiting for driver assignment.'); }
            if ($r['purpose_type'] === Request::PERSONAL && $distance !== null && abs($distance - (float)$r['distance_km']) > 0.001) {
                if ($distance <= 0) { Database::rollback(); return wfFail('Enter a valid distance.'); }
                $charge = Request::calculateCharge($distance, $this->requests->getChargePerKm());
                Request::update($requestID, ['distance_km' => $distance, 'charge' => $charge]);
                RequestStatusHistory::record($requestID, $r['status'], $r['status'], $uid, 'Distance corrected from ' . $r['distance_km'] . ' km to ' . $distance . ' km (' . money($charge) . ')');
            }
            // UC003 A4: Personal Self Drive - no driver; the charge goes to the Head of Admin
            if ($r['purpose_type'] === Request::PERSONAL && $r['driver_option'] === Request::SELF_DRIVE) {
                RequestStatusHistory::record($requestID, $r['status'], $r['status'], $uid, RequestController::CHARGE_CONFIRMED);
                Database::commit();
                $this->notifier->notifyRole(User::HOA, 'Personal Self Drive request ' . $this->requests->oneLine(Request::findByID($requestID)) . ' is waiting for your approval.', 'admin/approvals.php');
                return wfOk("The charge of request #$requestID was confirmed and sent to the Head of Admin.");
            }
            $win = $this->taskWindows($r, $hours);
            $used = []; $plan = [];
            foreach ($this->requestUnits($r) as $u) {
                $unitNo = (int)$u['unit'];
                $a = $assignments[$unitNo] ?? [];
                // Vendor Bus: a unit the system could not cover with a UIS bus, or a bus unit the Administrative Assistant chooses to hire
                if ($u['is_vendor'] || ($u['vehicle_type'] === 'Bus' && !empty($a['use_vendor']))) {
                    [$vbID, $err] = $this->prepareVendorBus($a, $files, $unitNo, $saved);
                    if ($err) { Database::rollback(); return wfFail($err); }
                    $plan[] = ['vendor', $u, $vbID];
                    continue;
                }
                $vid = (int)($a['vehicle_id'] ?? 0);
                $free = array_map('intval', array_column(Vehicle::findFree($u['vehicle_type'], $u['start_datetime'], $u['end_datetime'], $requestID), 'vehicle_id'));
                if (!$vid || !in_array($vid, $free, true)) { Database::rollback(); return wfFail('Select a free ' . $u['vehicle_type'] . ' for each requested unit.'); }
                if (in_array($vid, array_column($plan, 4), true)) { Database::rollback(); return wfFail('The same vehicle is selected twice.'); }
                $vehicle = Vehicle::findByID($vid);
                $drivers = [];
                foreach (['Outbound', 'Return'] as $leg) {
                    $did = (int)($a[strtolower($leg)] ?? 0);
                    if ($did <= 0) { Database::rollback(); return wfFail("Select a driver for the " . strtolower($leg) . " trip of {$vehicle['plate_no']}."); }
                    [$s, $e] = $win[$leg];
                    if ($why = $this->recommender->driverUnavailableReason($did, $vehicle['licence_required'], $s, $e, [], $requestID, true)) {
                        Database::rollback(); return wfFail(Driver::findByID($did)['name'] . ' cannot take the ' . strtolower($leg) . " trip of {$vehicle['plate_no']}: $why.");
                    }
                    foreach ($used[$did] ?? [] as [$us, $ue]) {
                        if ($s < $ue && $e > $us) { Database::rollback(); return wfFail(Driver::findByID($did)['name'] . ' is selected for two tasks at the same time.'); }
                    }
                    $used[$did][] = [$s, $e];
                    $drivers[$leg] = $did;
                }
                $plan[] = ['vehicle', $u, $drivers, $vehicle, $vid];
            }
            foreach (Task::findByRequest($requestID) as $old) { Task::updateStatus((int)$old['task_id'], Task::CANCELLED); }
            foreach ($plan as $p) {
                if ($p[0] === 'vendor') { $this->recordVendorBus($requestID, (int)$p[1]['unit'], (int)$p[2], $win, $uid); continue; }
                [, $u, $drivers, , $vid] = $p;
                foreach (['Outbound', 'Return'] as $leg) {
                    $tid = Task::create(['task_source' => Task::REQUEST, 'trip_type' => $leg, 'request_id' => $requestID, 'vehicle_id' => $vid,
                                         'start_datetime' => $win[$leg][0], 'end_datetime' => $win[$leg][1], 'status' => Task::WAITING]);
                    Task::assignDriver($tid, $drivers[$leg], $vid, $uid);
                }
            }
            Request::updateStatus($requestID, Request::DRIVER_ASSIGNED, $uid);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            appLog('error', 'assignRequestTask: ' . $e->getMessage());
            return wfFail('The assignment could not be saved. Please try again.');
        }
        $this->notifier->notifyRole(User::HOA, ($r['is_urgent'] ? 'URGENT. ' : '') . 'Driver assignment of request ' . $this->requests->oneLine($r) . ' is waiting for your approval.', 'admin/approvals.php');
        return wfOk("The drivers of request #$requestID were assigned and sent to the Head of Admin for approval.");
    }

    /** Records a vendor bus for a unit: an outbound and a return task with vendor_bus_id, and no UIS vehicle or driver. */
    public function recordVendorBus(int $requestID, int $unitNo, int $vendorBusID, array $win, int $userID): bool
    {
        foreach (['Outbound', 'Return'] as $leg) {
            Task::create(['task_source' => Task::REQUEST, 'trip_type' => $leg, 'request_id' => $requestID, 'vendor_bus_id' => $vendorBusID,
                          'start_datetime' => $win[$leg][0], 'end_datetime' => $win[$leg][1],
                          'description' => 'Vendor bus (unit #' . $unitNo . ')', 'status' => Task::DRIVER_ASSIGNED, 'assigned_by' => $userID]);
        }
        return true;
    }

    /** UC005: assigns a driver to an internal task (Waiting for Driver, or returned by the Head of Admin). */
    public function assignInternalTask(array $user, int $taskID, int $driverID): array
    {
        $t = Task::findByID($taskID);
        if (!$t || $t['task_source'] !== Task::INTERNAL || !(($t['status'] === Task::WAITING && empty($t['driver_id'])) || $t['status'] === Task::REJECTED)) { return wfFail('This task is not waiting for a driver.'); }
        if ($driverID <= 0) { return wfFail('Select a driver.'); }
        if ($why = $this->recommender->driverUnavailableReason($driverID, $t['licence_required'], $t['start_datetime'], $t['end_datetime'], [$taskID])) {
            return wfFail(Driver::findByID($driverID)['name'] . " cannot take this task: $why.");
        }
        Task::assignDriver($taskID, $driverID, null, (int)$user['user_id']);
        $this->notifier->notifyRole(User::HOA, 'Driver assignment of internal task ' . $t['task_type'] . ', ' . fmtPeriod($t['start_datetime'], $t['end_datetime']) . ' (' . Driver::findByID($driverID)['name'] . ') is waiting for your approval.', 'admin/approvals.php?tab=internal');
        return wfOk('The driver was assigned and the task was sent to the Head of Admin for approval.');
    }

    /** UC007: assigns a driver to each waiting day of a welfare duty week and sends the week to the Head of Admin. */
    public function assignWelfareDuty(array $user, int $dutyID, array $driverIDs): array
    {
        $week = WelfareDuty::findByID($dutyID);
        if (!$week) { return wfFail('No schedule exists for the selected week.'); }
        $days = array_filter(Task::findByDuty($dutyID), fn($t) => (($t['status'] === Task::WAITING && empty($t['driver_id'])) || $t['status'] === Task::REJECTED) && strtotime($t['start_datetime']) > time());
        if (!$days) { return wfFail('No day of this week is waiting for a driver.'); }
        foreach ($days as $t) { if ((int)($driverIDs[(int)$t['task_id']] ?? 0) <= 0) { return wfFail('Every day needs a driver.'); } }
        Database::beginTransaction();
        foreach ($days as $t) {
            $did = (int)$driverIDs[(int)$t['task_id']];
            if ($why = $this->recommender->driverUnavailableReason($did, $t['licence_required'], $t['start_datetime'], $t['end_datetime'], [(int)$t['task_id']])) {
                Database::rollback();
                return wfFail(Driver::findByID($did)['name'] . ' cannot take the duty on ' . fmtD($t['start_datetime']) . ": $why.");
            }
            Task::assignDriver((int)$t['task_id'], $did, null, (int)$user['user_id']);
        }
        WelfareDuty::updateStatus($dutyID, WelfareDuty::DRIVER_ASSIGNED);
        Database::commit();
        $this->notifier->notifyRole(User::HOA, 'The welfare duty schedule of the week of ' . fmtD($week['week_start_date']) . ' is waiting for your approval.', 'admin/approvals.php?tab=welfare');
        return wfOk('The drivers were assigned and the schedule was sent to the Head of Admin for approval.');
    }

    /** Can the driver of this task be replaced now (approved or waiting for replacement driver, not started, no replacement waiting)? */
    public function canReplace(array $t): bool
    {
        return in_array($t['status'], [Task::APPROVED, Task::WAITING], true) && !empty($t['driver_id']) && strtotime($t['start_datetime']) > time() && !DriverReplacement::findPendingByTask((int)$t['task_id']);
    }

    /** Suggested replacement reason from an approved schedule change (or inactive driver), or empty string. */
    public function replacementReasonHint(array $t): string
    {
        if (empty($t['driver_id'])) { return ''; }
        if (($t['driver_status'] ?? 'Active') !== User::ACTIVE) { return 'Driver account is inactive'; }
        $scReason = ScheduleChange::approvedReasonForTask((int)$t['driver_id'], (int)$t['task_id'], (string)$t['start_datetime'], (string)$t['end_datetime']);
        return $scReason !== null ? 'Schedule change: ' . $scReason : '';
    }

    /** UC008: records the replacement with the reason and sends it to the Head of Admin (SDD 5.16.2.2). */
    public function replaceDriver(array $user, int $taskID, int $newDriverID, string $reason): array
    {
        $reason = trim($reason);
        $t = Task::findByID($taskID);
        if ($reason === '') { return wfFail('The reason is required.'); }
        if (!$t || !$this->canReplace($t)) { return wfFail('The driver of this task cannot be replaced (it must be approved, not started, and without a replacement waiting).'); }
        if ($newDriverID === (int)$t['driver_id']) { return wfFail('Select a different driver.'); }
        if ($why = $this->recommender->driverUnavailableReason($newDriverID, $t['licence_required'], $t['start_datetime'], $t['end_datetime'], [$taskID])) {
            return wfFail(Driver::findByID($newDriverID)['name'] . " cannot take this task: $why.");
        }
        DriverReplacement::create($taskID, (int)$t['driver_id'], $newDriverID, $reason);
        $new = Driver::findByID($newDriverID)['name'];
        if ($t['request_id']) {
            $r = Request::findByID((int)$t['request_id']);
            RequestStatusHistory::record((int)$t['request_id'], $r['status'], $r['status'], (int)$user['user_id'], 'Driver replacement (' . strtolower((string)$t['trip_type']) . "): {$t['driver_name']} -> $new. Reason: $reason");
        }
        $this->notifier->notifyRole(User::HOA, 'Driver replacement on ' . fmtPeriod($t['start_datetime'], $t['end_datetime']) . " ({$t['plate_no']}): {$t['driver_name']} -> $new is waiting for your approval. Reason: $reason", 'admin/approvals.php?tab=replacement');
        return wfOk('The replacement was recorded and sent to the Head of Admin for approval.');
    }
}
