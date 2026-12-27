<?php
// ============================================================
// SDD_CLASS_203 - RequestController (Domain Layer, SDD_PKG_200)
// Rules for checking availability, submitting (UC018, UC019), viewing (UC017) and cancelling (UC021) requests.
//
// Who approves a request: the head of the requester's department (its Head of Department, or the Head of Admin for
// BPI). A request from a head (Head of Department or Head of Admin) goes to the head of the parent department.
// A Personal request goes to the Administrative Assistant, then the Head of Admin.
// ============================================================

class RequestController
{
    /** Hours added after the return time for the reservation (1). */
    private int $bufferHours;
    /** Charge for a Personal request (RM3 per km). */
    private float $chargePerKm;
    private NotificationService $notifier;

    /** Remark written when the Assistant confirms the charge of a Personal Self Drive request (it then waits for the Head of Admin). */
    public const CHARGE_CONFIRMED = 'Distance and charge confirmed by the Administrative Assistant';

    public function __construct()
    {
        $this->bufferHours = (int)setting('BUFFER_HOURS');
        $this->chargePerKm = (float)setting('CHARGE_PER_KM');
        $this->notifier = new NotificationService();
    }

    public function getChargePerKm(): float { return $this->chargePerKm; }

    /** Passengers one vehicle of the type may carry, [min, max], or null when the type has no rule (lorry). */
    public function passengerRange(string $type): ?array
    {
        $r = (array)setting('PASSENGER_RANGES');
        return isset($r[$type]) ? [(int)$r[$type][0], (int)$r[$type][1]] : null;
    }

    /** True when $qty vehicles of the type suit $n passengers (every vehicle within the range). */
    public function passengersFit(string $type, int $n, int $qty): bool
    {
        $r = $this->passengerRange($type);
        if (!$r) { return true; }
        if ($qty < 1 || $n < 1) { return false; }
        return intdiv($n, $qty) >= $r[0] && (int)ceil($n / $qty) <= $r[1];
    }

    /** The smallest quantity (up to $maxQty) of the type that suits $n passengers, or null when none does. */
    public function fitQuantity(string $type, int $n, int $maxQty): ?int
    {
        for ($q = 1; $q <= max(1, $maxQty); $q++) {
            if ($this->passengersFit($type, $n, $q)) { return $q; }
        }
        return null;
    }

    /** The Administrative Assistant and the Head of Admin may pick a vehicle outside the passenger rule (with a reason). */
    public function canOverridePassengerRule(array $user): bool
    {
        return in_array($user['role'] ?? '', [User::AA, User::HOA], true);
    }

    /** The end of a reservation: the return time + the buffer. */
    public function reservationEnd(string $return): string
    {
        return date('Y-m-d H:i:s', strtotime($return) + $this->bufferHours * 3600);
    }

    // ---------------------------------------------------------------- rules shared with other controllers

    /** The user who approves the request as head (null for a Personal request, or when there is no head). */
    public function approverOf(array $r): ?array
    {
        if ($r['purpose_type'] === Request::PERSONAL) { return null; }
        $requesterIsHead = in_array($r['requester_role'], [User::HOD, User::HOA], true);
        if ($requesterIsHead) {
            return Department::findAncestorHead((int)($r['parent_department_id'] ?? 0), (int)$r['requester_id']);
        }
        return Department::getHead((int)$r['department_id'], (int)$r['requester_id']);
    }

    /** Who approves requests of this user: the head of the department, or the nearest parent head for a head. */
    public function approverForUser(array $user): ?array
    {
        $isHead = in_array($user['role'], [User::HOD, User::HOA], true);
        if ($isHead) {
            return Department::findAncestorHead((int)($user['parent_department_id'] ?? 0), (int)$user['user_id']);
        }
        return Department::getHead((int)$user['department_id'], (int)$user['user_id']);
    }

    /** Is the request waiting for this user's approval as head (UC025 main flow)? */
    public function isWaitingForHead(array $r, int $userID): bool
    {
        return $r['status'] === Request::PENDING && $r['purpose_type'] !== Request::PERSONAL && (int)($this->approverOf($r)['user_id'] ?? 0) === $userID;
    }

    /** Has the Assistant confirmed the charge of a Personal Self Drive request? */
    public function chargeConfirmed(array $r): bool
    {
        return RequestStatusHistory::hasRemark((int)$r['request_id'], self::CHARGE_CONFIRMED);
    }

    /** Is the request waiting for the Head of Admin as a request (UC025 A2)? */
    public function isWaitingForHoa(array $r): bool
    {
        return ($r['status'] === Request::APPROVED_BY_HOD && in_array($r['driver_option'], [Request::PAY_AND_CLAIM, Request::SELF_DRIVE], true))
            || ($r['status'] === Request::PENDING && $r['purpose_type'] === Request::PERSONAL && $r['driver_option'] === Request::SELF_DRIVE && $this->chargeConfirmed($r));
    }

    /** Is the request waiting for the Administrative Assistant (UC003)? */
    public function isWaitingForAssignment(array $r): bool
    {
        return ($r['status'] === Request::APPROVED_BY_HOD && $r['driver_option'] === Request::WITH_DRIVER)
            || ($r['status'] === Request::PENDING && $r['purpose_type'] === Request::PERSONAL && !$this->chargeConfirmed($r));
    }

    /** What the request is waiting for, in words. */
    public function waitingText(array $r): string
    {
        if ($r['status'] === Request::PENDING) {
            if ($r['purpose_type'] === Request::PERSONAL) { return $this->chargeConfirmed($r) ? 'Waiting for the Head of Admin' : 'Waiting for the Administrative Assistant'; }
            return 'Waiting for ' . ($this->approverOf($r)['name'] ?? 'the head of the department');
        }
        if ($r['status'] === Request::APPROVED_BY_HOD) { return $r['driver_option'] === Request::WITH_DRIVER ? 'Waiting for driver assignment' : 'Waiting for the Head of Admin'; }
        if ($r['status'] === Request::DRIVER_ASSIGNED) { return 'Waiting for the Head of Admin'; }
        return '';
    }

    /** Which driver options the user may pick for a vehicle type (Pay and Claim for a car; Self Drive for a lorry, GDL drivers only). */
    public function driverOptionsFor(array $user, string $type): array
    {
        $opts = [Request::WITH_DRIVER];
        if ($type === 'Car') { $opts[] = Request::PAY_AND_CLAIM; }
        if ($type === 'Lorry' && $user['role'] === User::DRIVER && Driver::hasLicence($user, 'GDL')) { $opts[] = Request::SELF_DRIVE; }
        return $opts;
    }

    /** Purpose types of a vehicle type (Personal for lorries only). */
    public function purposeTypesFor(string $type): array
    {
        return $type === 'Lorry' ? [Request::OFFICIAL, Request::UNOFFICIAL, Request::PERSONAL] : [Request::OFFICIAL, Request::UNOFFICIAL];
    }

    // ---------------------------------------------------------------- UC018 Submit Vehicle Request

    /** Checks the trip period. Returns [errors, depart, return]. */
    public function checkPeriod(string $dDate, string $dTime, string $rDate, string $rTime): array
    {
        $errors = [];
        $depart = joinDateTime($dDate, $dTime); $return = joinDateTime($rDate, $rTime);
        if (!$depart) { $errors['depart'] = 'Enter a valid departure date and time.'; }
        if (!$return) { $errors['return'] = 'Enter a valid return date and time.'; }
        if ($depart && strtotime($depart) <= time()) { $errors['depart'] = 'The departure date and time must be in the future.'; }
        if ($depart && $return && strtotime($return) <= strtotime($depart)) { $errors['return'] = 'The return date and time must be later than the departure date and time.'; }
        return [$errors, $depart, $return];
    }

    /** Returns the units left of each vehicle type for the period (SDD 5.14.2.1). */
    public function checkAvailability(string $depart, string $return): array
    {
        $units = [];
        foreach (Vehicle::TYPES as $type) { $units[$type] = Vehicle::unitsLeft($type, $depart, $this->reservationEnd($return)); }
        return $units;
    }

    /** Is the departure date less than two days after the submission date (date-based, not 48 hours)? */
    public function isUrgent(string $depart, ?string $submitted = null): bool
    {
        $subDate = new DateTimeImmutable(substr($submitted ?? date('Y-m-d'), 0, 10));
        $depDate = new DateTimeImmutable(substr($depart, 0, 10));
        return (int)$subDate->diff($depDate)->format('%r%a') < (int)setting('URGENT_DAYS');
    }

    /**
     * Validates the request, reserves the vehicles and sends the approval email (SDD 5.14.2.2).
     * $file: the supporting letter ($_FILES entry) or null.
     */
    public function submitRequest(array $user, array $f, ?array $file): array
    {
        $errors = [];
        [$pe, $depart, $return] = $this->checkPeriod((string)($f['depart_date'] ?? ''), (string)($f['depart_time'] ?? ''), (string)($f['return_date'] ?? ''), (string)($f['return_time'] ?? ''));
        $errors += $pe;
        $type = (string)($f['vehicle_type'] ?? '');
        if (!in_array($type, Vehicle::TYPES, true)) { $errors['vehicle_type'] = 'Select a vehicle type.'; }
        $option = (string)($f['driver_option'] ?? Request::WITH_DRIVER);
        if ($type && !in_array($option, $this->driverOptionsFor($user, $type), true)) { $errors['driver_option'] = 'This option is not available for the selected vehicle type.'; }
        $qty = max(1, (int)($f['quantity'] ?? 1));
        if ($option !== Request::WITH_DRIVER) { $qty = 1; }
        if ($qty > 20) { $errors['quantity'] = 'Enter a quantity of 20 or less.'; }
        $ptype = (string)($f['purpose_type'] ?? '');
        if ($type && !in_array($ptype, $this->purposeTypesFor($type), true)) { $errors['purpose_type'] = 'Select the purpose type.'; }
        $vals = [];
        foreach (['purpose' => 255, 'destination' => 255, 'address' => 255] as $k => $max) {
            $vals[$k] = mb_substr(trim((string)($f[$k] ?? '')), 0, $max);
            if ($vals[$k] === '') { $errors[$k] = 'This field is required.'; }
        }
        // Pickup location: one of the Active locations (UC034), or Other with the place typed by the user
        $pick = (string)($f['pickup_location_id'] ?? '');
        $vals += ['pickup_location_id' => null, 'pickup_location_other' => null];
        if ($pick === 'other') {
            $other = mb_substr(trim((string)($f['pickup_location_other'] ?? '')), 0, 150);
            if ($other === '') { $errors['pickup_location_other'] = 'Please type the pickup location.'; }
            $vals['pickup_location_other'] = $other;
        } else {
            $loc = ctype_digit($pick) ? PickupLocation::findByID((int)$pick) : null;
            if (!$loc || $loc['status'] !== PickupLocation::ACTIVE) { $errors['pickup_location_id'] = 'Select the pickup location.'; }
            else { $vals['pickup_location_id'] = (int)$loc['pickup_location_id']; }
        }
        $offName = mb_substr(trim((string)($f['officer_name'] ?? '')), 0, 120);
        $offPhone = mb_substr(trim((string)($f['officer_phone'] ?? '')), 0, 30);
        $vals['officer_name'] = $offName !== '' ? $offName : null;
        $vals['officer_phone'] = $offPhone !== '' ? $offPhone : null;
        // Pin of the destination from the New Request map (optional; both values or none)
        $lat = filter_var($f['dest_lat'] ?? '', FILTER_VALIDATE_FLOAT);
        $lng = filter_var($f['dest_lng'] ?? '', FILTER_VALIDATE_FLOAT);
        if ($lat !== false && $lng !== false && abs($lat) <= 90 && abs($lng) <= 180 && ($lat != 0 || $lng != 0) && Request::coordsEnabled()) {
            $vals['dest_lat'] = round($lat, 6);
            $vals['dest_lng'] = round($lng, 6);
        }
        $passengers = (int)($f['no_of_passengers'] ?? 0);
        if ($passengers < 1) { $errors['no_of_passengers'] = 'Enter the number of passengers.'; }
        if ($passengers > 500) { $errors['no_of_passengers'] = 'Enter 500 passengers or fewer.'; }
        // Passenger rule: the vehicle type must suit the number of passengers (PASSENGER_RANGES)
        $override = null;
        if ($type && $passengers >= 1 && !isset($errors['vehicle_type']) && !$this->passengersFit($type, $passengers, $qty)) {
            $reason = mb_substr(trim((string)($f['override_reason'] ?? '')), 0, 200);
            $r = $this->passengerRange($type);
            if ($this->canOverridePassengerRule($user) && !empty($f['passenger_override']) && mb_strlen($reason) >= 3) {
                $override = 'Passenger rule override (' . $passengers . ' passengers, ' . $qty . ' x ' . $type . '): ' . $reason;
            } elseif ($this->canOverridePassengerRule($user) && !empty($f['passenger_override'])) {
                $errors['vehicle_type'] = 'Write the reason for using this vehicle outside the passenger rule.';
            } else {
                $errors['vehicle_type'] = "This vehicle does not suit $passengers passenger(s): each $type carries {$r[0]} to {$r[1]} passengers. Pick another vehicle type or change the quantity.";
            }
        }
        $distance = null; $charge = null;
        if ($ptype === Request::PERSONAL) {
            $distance = round((float)($f['distance_km'] ?? 0), 1);
            if ($distance <= 0) { $errors['distance_km'] = 'Enter the round-trip distance in kilometres.'; }
            $charge = Request::calculateCharge($distance, $this->chargePerKm);
        }
        $hasFile = $file && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $docType = (string)($f['document_type'] ?? '');
        if (in_array($ptype, [Request::OFFICIAL, Request::UNOFFICIAL], true)) {
            if (!in_array($docType, Request::DOCUMENT_TYPES, true)) { $errors['document_type'] = 'Select the document type.'; }
            if (!$hasFile) { $errors['document'] = 'The supporting letter is required.'; }
        }
        if ($ptype !== Request::PERSONAL && !$errors && !$this->approverForUser($user)) {
            $errors['general'] = 'Your department has no head in the system yet to approve the request. Please contact the Vehicle Section.';
        }
        if ($errors) { return wfFail('Please correct the highlighted fields.', ['errors' => $errors]); }

        $doc = null;
        if ($hasFile && $ptype !== Request::PERSONAL) {
            $doc = saveUploadedDocument($file, 5242880);
            if (!$doc['ok']) { return wfFail($doc['error'], ['errors' => ['document' => $doc['error']]]); }
        }
        $resEnd = $this->reservationEnd($return);
        $vendor = 0;
        Database::beginTransaction();
        try {
            if ($option !== Request::PAY_AND_CLAIM) {
                Vehicle::lockActiveByType($type);
                $left = Vehicle::unitsLeft($type, $depart, $resEnd);
                if ($left < $qty) {
                    if ($type !== 'Bus') {
                        Database::rollback();
                        if ($doc) { deleteStoredDocument($doc['path']); }
                        return wfFail('The vehicles are no longer available. Please select the vehicle again.', ['errors' => ['vehicle_type' => "Not enough vehicles are available ($left left)."]]);
                    }
                    $vendor = $qty - $left;
                }
            }
            $id = Request::create(['requester_id' => (int)$user['user_id'], 'department_id' => (int)$user['department_id'], 'vehicle_type' => $type, 'quantity' => $qty,
                'driver_option' => $option, 'purpose_type' => $ptype, 'depart_datetime' => $depart, 'return_datetime' => $return, 'no_of_passengers' => $passengers,
                'document_type' => $doc ? $docType : null, 'document_path' => $doc['path'] ?? null, 'distance_km' => $distance, 'charge' => $charge, 'is_urgent' => $this->isUrgent($depart) ? 1 : 0] + $vals);
            $remark = implode('. ', array_filter([$this->isUrgent($depart) ? 'Urgent request' : null, $override]));
            RequestStatusHistory::record($id, null, Request::PENDING, (int)$user['user_id'], $remark !== '' ? $remark : null);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollback();
            if ($doc) { deleteStoredDocument($doc['path']); }
            appLog('error', 'submitRequest: ' . $e->getMessage());
            return wfFail('The request could not be saved. Please try again.');
        }

        $r = Request::findByID($id);
        $line = $this->oneLine($r);
        if ($ptype === Request::PERSONAL) {
            $this->notifier->notifyAdmins(($r['is_urgent'] ? 'URGENT. ' : '') . "New Personal lorry request $line.", 'admin/assign_driver.php?id=' . $id);
            $to = 'the Administrative Assistant';
        } else {
            $head = $this->approverOf($r);
            $this->notifier->notify([(int)$head['user_id']], ($r['is_urgent'] ? 'URGENT. ' : '') . "New vehicle request waiting for your approval $line.", 'staff/request.php?id=' . $id);
            $to = $head['name'] . ' for approval';
        }
        return wfOk("Your request #$id was submitted to $to." . ($vendor ? " The Vehicle Section will review and arrange the remaining $vendor bus(es)." : ''), ['request_id' => $id]);
    }

    /** "#12 from Name (Department): Car x 1, With Driver to X, period" */
    public function oneLine(array $r): string
    {
        return '#' . $r['request_id'] . ' from ' . $r['requester_name'] . ' (' . $r['department_name'] . '): ' . $r['vehicle_type'] . ' x ' . $r['quantity'] . ', '
             . $r['driver_option'] . ' to ' . $r['destination'] . ', ' . fmtPeriod($r['depart_datetime'], $r['return_datetime']);
    }

    // ---------------------------------------------------------------- UC017 View Request

    /** My Request, Department Request or All Request. Returns ['rows', 'total']. */
    public function listRequests(array $user, string $scope, array $filter = []): array
    {
        if ($scope === 'department') { return Request::findByDepartment((int)$user['department_id'], (int)$user['user_id'], $filter); }
        if ($scope === 'all' && in_array($user['role'], [User::AA, User::HOA], true)) { return Request::findAll($filter); }
        return Request::findByRequester((int)$user['user_id'], $filter);
    }

    /**
     * Requests per month for the dashboard charts, split into three groups: done (Approved, Completed), in progress
     * (Pending, Approved by HoD, Driver Assigned) and not approved (Rejected, Cancelled, Lapsed). The last $months
     * months up to this one, by departure date. $scope: 'mine', 'department' or 'all' (AA or HOA).
     * @return array{labels:string[], done:int[], open:int[], closed:int[]}
     */
    public function monthlyTrend(array $user, string $scope, int $months = 6): array
    {
        $first = date('Y-m', strtotime('first day of this month -' . ($months - 1) . ' months'));
        if ($scope === 'department') { [$sql, $p] = Request::departmentScope((int)$user['department_id'], (int)$user['user_id']); }
        elseif ($scope === 'all' && in_array($user['role'], [User::AA, User::HOA], true)) { [$sql, $p] = ['1 = 1', []]; }
        else { [$sql, $p] = ['r.requester_id = ?', [(int)$user['user_id']]]; }
        $rows = Request::countByMonth($sql, $p, $first, date('Y-m'));
        $out = ['months' => [], 'done' => [], 'open' => [], 'closed' => []];
        for ($i = 0; $i < $months; $i++) {
            $m = date('Y-m', strtotime($first . '-01 +' . $i . ' months'));
            $c = $rows[$m] ?? [];
            $out['months'][] = $m;
            $out['done'][] = ($c[Request::APPROVED] ?? 0) + ($c[Request::COMPLETED] ?? 0);
            $out['open'][] = ($c[Request::PENDING] ?? 0) + ($c[Request::APPROVED_BY_HOD] ?? 0) + ($c[Request::DRIVER_ASSIGNED] ?? 0);
            $out['closed'][] = ($c[Request::REJECTED] ?? 0) + ($c[Request::CANCELLED] ?? 0) + ($c[Request::LAPSED] ?? 0);
        }
        return $out;
    }

    /**
     * Every open request by the person it waits for, for the Head of Admin dashboard: head (a head of department),
     * driver (driver assignment or the charge check), hoa (this Head of Admin) and approved (not departed yet).
     */
    public function pipeline(array $user): array
    {
        $out = ['head' => [], 'driver' => [], 'hoa' => [], 'approved' => []];
        if (!in_array($user['role'], [User::AA, User::HOA], true)) { return $out; }
        $rows = Request::search("(r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned') OR (r.status = 'Approved' AND r.depart_datetime > NOW()))", [], ['order' => 'r.is_urgent DESC, r.depart_datetime'])['rows'];
        foreach ($rows as $r) {
            if ($r['status'] === Request::APPROVED) { $k = 'approved'; }
            elseif ($r['status'] === Request::DRIVER_ASSIGNED || $this->isWaitingForHoa($r) || $this->isWaitingForHead($r, (int)$user['user_id'])) { $k = 'hoa'; }
            elseif ($this->isWaitingForAssignment($r)) { $k = 'driver'; }
            else { $k = 'head'; }
            $out[$k][] = $r;
        }
        return $out;
    }

    /** The department's active requests that travel in the next seven days (today included), for the week on the dashboard. */
    public function listDepartmentWeek(array $user): array
    {
        return Request::findByDepartment((int)$user['department_id'], (int)$user['user_id'], ['order' => 'r.depart_datetime',
            'where' => "r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned', 'Approved') AND r.return_datetime >= CURDATE() AND r.depart_datetime < DATE_ADD(CURDATE(), INTERVAL 7 DAY)"])['rows'];
    }

    /** Requests waiting for this head's approval (Urgent first). */
    public function listWaitingForHead(array $user): array
    {
        $rows = Request::findByDepartment((int)$user['department_id'], (int)$user['user_id'], ['status' => Request::PENDING, 'order' => 'r.is_urgent DESC, r.date_submitted'])['rows'];
        return array_values(array_filter($rows, fn($r) => $this->isWaitingForHead($r, (int)$user['user_id'])));
    }

    /** Returns the request with its status history, tasks and vendor bus count. */
    public function getRequestDetails(int $requestID): ?array
    {
        $r = Request::findByID($requestID);
        if (!$r) { return null; }
        $r['history'] = RequestStatusHistory::findByRequest($requestID);
        $r['tasks'] = Task::findByRequest($requestID);
        $r['vendor_needed'] = 0;
        if ($r['vehicle_type'] === 'Bus' && $r['driver_option'] !== Request::PAY_AND_CLAIM && in_array($r['status'], Request::ACTIVE_STATUSES, true)) {
            $uisLeft = Vehicle::unitsLeft('Bus', $r['depart_datetime'], $this->reservationEnd($r['return_datetime']), 0, 0, $requestID);
            $r['vendor_needed'] = max(0, (int)$r['quantity'] - $uisLeft);
        }
        return $r;
    }

    /**
     * Can the user see the request? The requester, the head who approves it or the head of its department, the
     * Administrative Assistant and the Head of Admin, and a driver with an approved task on it.
     */
    public function isVisibleTo(array $r, array $user): bool
    {
        $uid = (int)$user['user_id'];
        if ((int)$r['requester_id'] === $uid || in_array($user['role'], [User::AA, User::HOA], true)) { return true; }
        if ($user['role'] === User::HOD && ((int)$r['department_id'] === (int)$user['department_id'] || (int)($this->approverOf($r)['user_id'] ?? 0) === $uid)) { return true; }
        if ($user['role'] === User::DRIVER) {
            foreach (Task::findByRequest((int)$r['request_id']) as $t) { if ((int)$t['driver_id'] === $uid && in_array($t['status'], [Task::APPROVED, Task::COMPLETED], true)) { return true; } }
        }
        return false;
    }

    // ---------------------------------------------------------------- UC021 Cancel Vehicle Request

    /** May the user cancel the request now? */
    public function canCancel(array $r, array $user): bool
    {
        if (!in_array($r['status'], Request::ACTIVE_STATUSES, true) || strtotime($r['depart_datetime']) <= time()) { return false; }
        $uid = (int)$user['user_id'];
        if ((int)$r['requester_id'] === $uid || in_array($user['role'], [User::AA, User::HOA], true)) { return true; }
        return $user['role'] === User::HOD && ((int)$r['department_id'] === (int)$user['department_id'] || (int)($this->approverOf($r)['user_id'] ?? 0) === $uid);
    }

    /** Cancels the request and notifies everyone involved (SDD 5.14.2.3). */
    public function cancelRequest(array $user, int $requestID, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') { return wfFail('The reason is required.'); }
        Database::beginTransaction();
        $r = Request::findByID($requestID, true);
        if (!$r || !$this->canCancel($r, $user)) { Database::rollback(); return wfFail('This request cannot be cancelled.'); }
        $tasks = Task::findByRequest($requestID);
        Request::updateStatus($requestID, Request::CANCELLED, (int)$user['user_id'], $reason, ['cancel_reason' => mb_substr($reason, 0, 255), 'cancelled_by' => (int)$user['user_id'], 'cancelled_date' => date('Y-m-d H:i:s')]);
        foreach ($tasks as $t) {
            if ($t['status'] !== Task::COMPLETED) { Task::updateStatus((int)$t['task_id'], Task::CANCELLED); }
            if ($p = DriverReplacement::findPendingByTask((int)$t['task_id'])) { DriverReplacement::updateStatus((int)$p['replacement_id'], DriverReplacement::REJECTED, (int)$user['user_id']); }
        }
        Database::commit();
        $users = array_merge([(int)$r['requester_id'], (int)($this->approverOf($r)['user_id'] ?? 0)], array_column(User::findByRole(User::AA), 'user_id'), array_column($tasks, 'driver_id'));
        $users = array_diff(array_unique(array_filter(array_map('intval', $users))), [(int)$user['user_id']]);
        $this->notifier->notify($users, "Vehicle request #$requestID (" . $r['destination'] . ', ' . fmtDT($r['depart_datetime']) . ") was cancelled by {$user['name']} ({$user['role']}). Reason: $reason", 'staff/request.php?id=' . $requestID);
        return wfOk("Request #$requestID was cancelled.");
    }

    // ---------------------------------------------------------------- UC017 A3 Print Approval Letter

    /** Does the request have an approval letter (an approved Pay and Claim or Personal request)? */
    public function hasApprovalLetter(array $r): bool
    {
        return in_array($r['status'], [Request::APPROVED, Request::COMPLETED], true) && ($r['driver_option'] === Request::PAY_AND_CLAIM || $r['purpose_type'] === Request::PERSONAL);
    }

    /** Builds the approval letter data for an approved Pay and Claim or Personal request. */
    public function getApprovalLetter(int $requestID, array $user): ?array
    {
        $r = $this->getRequestDetails($requestID);
        if (!$r || !$this->isVisibleTo($r, $user) || !$this->hasApprovalLetter($r)) { return null; }
        if ($r['purpose_type'] === Request::PERSONAL) {
            foreach ($r['history'] as $h) { if (str_starts_with((string)$h['remark'], self::CHARGE_CONFIRMED) || ($h['new_status'] === Request::DRIVER_ASSIGNED)) { $r['confirmed_at'] = $h['changed_at']; } }
        }
        return $r;
    }
}
