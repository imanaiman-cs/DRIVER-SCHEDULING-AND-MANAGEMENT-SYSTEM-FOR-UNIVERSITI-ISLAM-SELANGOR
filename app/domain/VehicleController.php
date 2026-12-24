<?php
// ============================================================
// SDD_CLASS_202 - VehicleController (Domain Layer, SDD_PKG_200)
// Rules for adding, viewing, updating and deactivating vehicles (UC002) and pickup locations (UC034, AA and HOA).
// A vehicle with upcoming bookings cannot go Under Maintenance or be deactivated until each booking is moved to
// another vehicle (UC002C 3.2, UC002D 3.1).
// ============================================================

class VehicleController
{
    public function listVehicles(array $filter = []): array
    {
        return Vehicle::findAll($filter);
    }

    public function getVehicle(int $vehicleID): ?array
    {
        return Vehicle::findByID($vehicleID);
    }

    /** UC002A: checks the plate number is unique and adds the vehicle (Active). */
    public function addVehicle(array $f, ?array $photoFile = null): array
    {
        $errors = [];
        $plateNo = strtoupper(preg_replace('/\s+/', ' ', trim((string)($f['plate_no'] ?? ''))));
        $type = (string)($f['type'] ?? '');
        $d = ['plate_no' => $plateNo, 'type' => $type, 'brand' => trim((string)($f['brand'] ?? '')), 'model' => trim((string)($f['model'] ?? '')),
              'fuel_type' => (string)($f['fuel_type'] ?? ''), 'capacity' => (int)($f['capacity'] ?? 0),
              'licence_required' => (string)($f['licence_required'] ?? ''),
              'current_mileage' => trim((string)($f['current_mileage'] ?? '')),
              'fuel_level' => (string)($f['fuel_level'] ?? ''), 'photo' => null];
        if ($plateNo === '' || mb_strlen($plateNo) > 15) { $errors['plate_no'] = 'Enter the plate number.'; }
        if (!in_array($d['type'], Vehicle::TYPES, true)) { $errors['type'] = 'Select the vehicle type.'; }
        if ($d['brand'] === '') { $errors['brand'] = 'Enter the brand.'; }
        if ($d['model'] === '') { $errors['model'] = 'Enter the model.'; }
        if (!in_array($d['fuel_type'], Vehicle::FUEL_TYPES, true)) { $errors['fuel_type'] = 'Select the fuel type.'; }
        if ($d['capacity'] < 1 || $d['capacity'] > 100) { $errors['capacity'] = 'Enter the seating capacity.'; }
        if (!isset(Driver::LICENCE_CLASSES[$d['licence_required']])) { $errors['licence_required'] = 'Select the required licence class.'; }
        if ($d['current_mileage'] === '' || !ctype_digit($d['current_mileage'])) { $errors['current_mileage'] = 'Enter the current mileage.'; }
        if (!in_array($d['fuel_level'], Vehicle::FUEL_LEVELS, true)) { $errors['fuel_level'] = 'Select the current fuel level.'; }
        if ($errors) { return wfFail('Please fill in all required fields.', ['errors' => $errors]); }
        if (Vehicle::findByPlate($plateNo)) { return wfFail('The vehicle already exists.', ['errors' => ['plate_no' => 'This plate number is already registered.']]); }
        if ($photoFile && (int)($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveUploadedImage($photoFile, 'vehicles');
            if (!$up['ok']) { return wfFail((string)$up['error'], ['errors' => ['photo' => $up['error']]]); }
            $d['photo'] = $up['path'];
        }
        $id = Vehicle::create($d);
        return wfOk("The vehicle $plateNo was added with the Active status.", ['vehicle_id' => $id]);
    }

    /** UC002C: updates the current fuel level, current mileage, status (Active or Under Maintenance) and optional photo. */
    public function updateVehicle(int $vehicleID, array $f, ?array $photoFile = null): array
    {
        $v = Vehicle::findByID($vehicleID);
        if (!$v || $v['status'] === Vehicle::INACTIVE) { return wfFail('Only an active vehicle can be updated.'); }
        $errors = [];
        $mil = trim((string)($f['current_mileage'] ?? '')); $lvl = (string)($f['fuel_level'] ?? ''); $st = (string)($f['status'] ?? '');
        if ($mil === '' || !ctype_digit($mil)) { $errors['current_mileage'] = 'Enter the current mileage.'; }
        elseif ((int)$mil < (int)$v['current_mileage']) { $errors['current_mileage'] = 'The mileage is not valid: it is lower than the current mileage (' . number_format((int)$v['current_mileage']) . ' km).'; }
        if (!in_array($lvl, Vehicle::FUEL_LEVELS, true)) { $errors['fuel_level'] = 'Select the fuel level.'; }
        if (!in_array($st, [Vehicle::ACTIVE, Vehicle::MAINTENANCE], true)) { $errors['status'] = 'Select the status.'; }
        if ($errors) { return wfFail('Please correct the highlighted fields.', ['errors' => $errors]); }
        if ($st === Vehicle::MAINTENANCE && $v['status'] !== Vehicle::MAINTENANCE && ($b = $this->blockingBookings($v))) {
            return wfFail('The vehicle has ' . count($b) . ' upcoming booking(s). Assign another vehicle to each booking first.', ['bookings' => $b]);
        }
        $upd = ['current_mileage' => (int)$mil, 'fuel_level' => $lvl, 'status' => $st];
        $newPhoto = null;
        if ($photoFile && (int)($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveUploadedImage($photoFile, 'vehicles');
            if (!$up['ok']) { return wfFail((string)$up['error'], ['errors' => ['photo' => $up['error']]]); }
            $newPhoto = $up['path'];
            $upd['photo'] = $newPhoto;
        }
        Vehicle::update($vehicleID, $upd);
        if ($newPhoto !== null && !empty($v['photo']) && $v['photo'] !== $newPhoto) {
            deleteUploadedImage($v['photo']);
        }
        return wfOk('The vehicle ' . $v['plate_no'] . ' was updated.');
    }

    /** UC002D: sets the vehicle to Inactive if it has no future booking. */
    public function deactivateVehicle(int $vehicleID): array
    {
        $v = Vehicle::findByID($vehicleID);
        if (!$v || $v['status'] === Vehicle::INACTIVE) { return wfFail('The vehicle is already inactive.'); }
        if ($b = $this->blockingBookings($v)) {
            return wfFail('The vehicle has ' . count($b) . ' upcoming booking(s). Assign another vehicle to each booking first.', ['bookings' => $b]);
        }
        Vehicle::deactivate($vehicleID);
        return wfOk('The vehicle ' . $v['plate_no'] . ' was deactivated. It is no longer offered when a request is submitted.');
    }

    /**
     * Upcoming bookings of a vehicle: active request tasks on it, and internal tasks and welfare days that use it.
     * Each: kind (request|task), id, start, end, label, link.
     */
    public function upcomingBookings(int $vehicleID): array
    {
        $out = [];
        $rc = new RequestController();
        foreach (Task::findUpcomingRequestBookingsByVehicle($vehicleID) as $r) {
            $out[] = ['kind' => 'request', 'id' => (int)$r['request_id'], 'vehicle_id' => $vehicleID,
                      'start' => $r['depart_datetime'], 'end' => $rc->reservationEnd($r['return_datetime']), 'type' => $r['vehicle_type'],
                      'label' => 'Request #' . $r['request_id'] . ' (' . $r['request_status'] . '), ' . $r['requester_name'] . ' to ' . $r['destination'],
                      'link' => 'staff/request.php?id=' . $r['request_id']];
        }
        foreach (Task::findUpcomingByVehicle($vehicleID) as $t) {
            $out[] = ['kind' => 'task', 'id' => (int)$t['task_id'], 'start' => $t['start_datetime'], 'end' => $t['end_datetime'], 'source' => $t['task_source'],
                      'label' => ($t['task_source'] === Task::WELFARE ? 'Welfare duty' : $t['task_type']) . ($t['description'] ? ': ' . $t['description'] : ''), 'link' => 'admin/task.php?id=' . $t['task_id']];
        }
        usort($out, fn($a, $b) => strcmp($a['start'], $b['start']));
        return $out;
    }

    /**
     * The bookings that stop the vehicle leaving service: the ones that hold it, and, when one unit fewer of its type
     * would leave an upcoming active request short of units, that request too.
     */
    private function blockingBookings(array $v): array
    {
        $b = $this->upcomingBookings((int)$v['vehicle_id']);
        if ($v['status'] === Vehicle::ACTIVE) {
            $rc = new RequestController();
            $listed = [];
            foreach ($b as $bk) { if ($bk['kind'] === 'request') { $listed[$bk['id']] = true; } }
            foreach (Request::findUpcomingActiveByType($v['type']) as $r) {
                $rid = (int)$r['request_id'];
                if (isset($listed[$rid])) { continue; }
                $end = $rc->reservationEnd($r['return_datetime']);
                if (Vehicle::unitsLeft($v['type'], $r['depart_datetime'], $end) < 1) {
                    $b[] = ['kind' => 'shortage', 'id' => $rid, 'start' => $r['depart_datetime'], 'end' => $end,
                            'label' => 'Request #' . $rid . ' needs every ' . $v['type'] . ' of that period', 'link' => 'staff/request.php?id=' . $rid];
                }
            }
        }
        return $b;
    }

    /** Task reports with a vehicle problem in the last two weeks. */
    public function recentProblems(): array
    {
        return TaskReport::findRecentProblems(14);
    }

    /** The latest task reports of the vehicle. */
    public function latestReports(int $vehicleID): array
    {
        return TaskReport::findByVehicle($vehicleID, 10);
    }

    /** Vehicles of the type that are free for a request's period (the Assistant chooses one, UC003 step 3). */
    public function freeForRequest(array $request): array
    {
        $end = (new RequestController())->reservationEnd($request['return_datetime']);
        return Vehicle::findFree($request['vehicle_type'], $request['depart_datetime'], $end, (int)$request['request_id']);
    }

    /** Other vehicles a booking can move to (same type for a request; car or van for welfare duty). */
    public function alternatives(array $booking, array $vehicle): array
    {
        if ($booking['kind'] === 'request') { return Vehicle::findFree($vehicle['type'], $booking['start'], $booking['end']); }
        if ($booking['kind'] !== 'task') { return []; }
        $list = array_filter(Vehicle::findFree(null, $booking['start'], $booking['end'], 0, $booking['id']), fn($x) => (int)$x['vehicle_id'] !== (int)$vehicle['vehicle_id']);
        if (($booking['source'] ?? '') === Task::WELFARE) { $list = array_filter($list, fn($x) => in_array($x['type'], ['Car', 'Van'], true)); }
        return array_values($list);
    }

    /** Moves one booking to another vehicle. */
    public function moveBooking(string $kind, int $id, int $newVehicleID, int $oldVehicleID = 0): array
    {
        $nv = Vehicle::findByID($newVehicleID);
        if (!$nv || $nv['status'] !== Vehicle::ACTIVE) { return wfFail('Select another vehicle.'); }
        $notifier = new NotificationService();
        if ($kind === 'request') {
            $req = Request::findByID($id);
            if (!$req || !in_array($req['status'], Request::ACTIVE_STATUSES, true)) { return wfFail('Unknown booking.'); }
            if ($nv['type'] !== $req['vehicle_type']) { return wfFail('Select a vehicle of the same type (' . $req['vehicle_type'] . ').'); }
            $end = (new RequestController())->reservationEnd($req['return_datetime']);
            if (!in_array($newVehicleID, array_map('intval', array_column(Vehicle::findFree($nv['type'], $req['depart_datetime'], $end), 'vehicle_id')), true)) {
                return wfFail($nv['plate_no'] . ' is not free for that period.');
            }
            $matching = array_values(array_filter(Task::findByRequest($id), fn($t) => (int)$t['vehicle_id'] === $oldVehicleID));
            if (!$matching) { return wfFail('Unknown booking.'); }
            foreach ($matching as $t) {
                if ($t['driver_id'] && !Driver::hasLicence(Driver::findByID((int)$t['driver_id']), $nv['licence_required'], substr($t['end_datetime'], 0, 10))) {
                    return wfFail('The assigned driver does not hold the licence for ' . $nv['plate_no'] . '.');
                }
            }
            Database::beginTransaction();
            $old = $matching[0]['plate_no'];
            foreach ($matching as $t) { Task::update((int)$t['task_id'], ['vehicle_id' => $newVehicleID]); }
            RequestStatusHistory::record($id, $req['status'], $req['status'], (int)$_SESSION['user_id'], "Vehicle changed: $old -> {$nv['plate_no']}");
            Database::commit();
            $users = [(int)$req['requester_id']];
            foreach ($matching as $t) { if ($t['status'] === Task::APPROVED && $t['driver_id']) { $users[] = (int)$t['driver_id']; } }
            $notifier->notify($users, "The vehicle of request #$id was changed from $old to {$nv['plate_no']}.", 'staff/request.php?id=' . $id);
            return wfOk("The booking was moved to {$nv['plate_no']}.");
        }
        $t = Task::findByID($id);
        if (!$t || !in_array($t['task_source'], [Task::INTERNAL, Task::WELFARE], true)) { return wfFail('Unknown booking.'); }
        if ($t['task_source'] === Task::WELFARE && !in_array($nv['type'], ['Car', 'Van'], true)) { return wfFail('Only cars and vans can be used for welfare duty.'); }
        if (!in_array($newVehicleID, array_map('intval', array_column(Vehicle::findFree(null, $t['start_datetime'], $t['end_datetime'], 0, $id), 'vehicle_id')), true)) {
            return wfFail($nv['plate_no'] . ' is not free for that period.');
        }
        if ($t['driver_id'] && !Driver::hasLicence(Driver::findByID((int)$t['driver_id']), $nv['licence_required'], substr($t['end_datetime'], 0, 10))) {
            return wfFail('The assigned driver does not hold the licence for ' . $nv['plate_no'] . '.');
        }
        Task::update($id, ['vehicle_id' => $newVehicleID]);
        if ($t['driver_id']) { $notifier->notify([(int)$t['driver_id']], 'The vehicle of your task on ' . fmtDT($t['start_datetime']) . " was changed to {$nv['plate_no']}.", 'driver/task.php?id=' . $id); }
        return wfOk("The booking was moved to {$nv['plate_no']}.");
    }

    // ---------------------------------------------------------------- UC034 Manage Pickup Location (AA and HOA)

    /** UC034B: lists pickup locations (all or Active only). */
    public function listLocations(bool $activeOnly = false): array
    {
        return PickupLocation::findAll($activeOnly);
    }

    public function getLocation(int $id): ?array
    {
        return PickupLocation::findByID($id);
    }

    /** Validates length and uniqueness of a pickup location name; returns [name, error]. */
    private function checkLocationName(string $raw, int $exceptID = 0): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $raw));
        if ($name === '') { return [$name, 'Enter the pickup location name.']; }
        if (mb_strlen($name) > 150) { return [$name, 'The name can be up to 150 characters.']; }
        if (PickupLocation::findByName($name, $exceptID)) { return [$name, 'This pickup location already exists.']; }
        return [$name, null];
    }

    /** UC034A: adds an Active pickup location. */
    public function addLocation(array $user, string $name): array
    {
        if (!in_array($user['role'] ?? '', [User::AA, User::HOA], true)) { return wfFail('Only admin staff can manage pickup locations.'); }
        [$name, $err] = $this->checkLocationName($name);
        if ($err) { return wfFail($err, ['errors' => ['name' => $err]]); }
        PickupLocation::create($name);
        return wfOk('The pickup location was added.');
    }

    /** UC034C: updates a pickup location name. */
    public function updateLocation(array $user, int $id, string $name): array
    {
        if (!in_array($user['role'] ?? '', [User::AA, User::HOA], true)) { return wfFail('Only admin staff can manage pickup locations.'); }
        if (!PickupLocation::findByID($id)) { return wfFail('The pickup location was not found.'); }
        [$name, $err] = $this->checkLocationName($name, $id);
        if ($err) { return wfFail($err, ['errors' => ['name' => $err]]); }
        PickupLocation::update($id, $name);
        return wfOk('The pickup location was updated.');
    }

    /** UC034D: sets a pickup location to Inactive (default; kept for old requests) or back to Active. */
    public function deactivateLocation(array $user, int $id, bool $active = false): array
    {
        if (!in_array($user['role'] ?? '', [User::AA, User::HOA], true)) { return wfFail('Only admin staff can manage pickup locations.'); }
        if (!PickupLocation::findByID($id)) { return wfFail('The pickup location was not found.'); }
        PickupLocation::setStatus($id, $active ? PickupLocation::ACTIVE : PickupLocation::INACTIVE);
        return wfOk($active ? 'The pickup location is active again.' : 'The pickup location was deactivated. It is no longer offered in new requests.');
    }
}
