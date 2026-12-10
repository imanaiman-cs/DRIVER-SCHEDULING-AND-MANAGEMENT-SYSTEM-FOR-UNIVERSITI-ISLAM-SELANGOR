<?php
// Business rules of the request (UC018, UC003) and vehicle availability - RequestController, AssignmentController,
// AccountController (Domain Layer) and Vehicle (Data Access Layer).
$rc = new RequestController();
$ac = new AssignmentController();
return [
    'outbound and return tasks last the task duration' => function () use ($ac) {
        $w = $ac->taskWindows(['depart_datetime' => '2026-12-01 08:00:00', 'return_datetime' => '2026-12-01 17:00:00'], 1);
        assert_same(['2026-12-01 08:00:00', '2026-12-01 09:00:00'], $w['Outbound']);
        assert_same(['2026-12-01 17:00:00', '2026-12-01 18:00:00'], $w['Return']);
    },
    'a short trip: the outbound task ends at the return time' => function () use ($ac) {
        $w = $ac->taskWindows(['depart_datetime' => '2026-12-01 08:00:00', 'return_datetime' => '2026-12-01 08:30:00'], 1);
        assert_same('2026-12-01 08:30:00', $w['Outbound'][1]);
    },
    'the reservation lasts until one hour after the return' => function () use ($rc) {
        assert_same('2026-12-01 18:00:00', $rc->reservationEnd('2026-12-01 17:00:00'));
    },
    'urgent is date-based: departure date < 2 days after submission date (not 48 hours)' => function () use ($rc) {
        assert_true($rc->isUrgent(date('Y-m-d 23:00:00'), date('Y-m-d 08:00:00')), 'same day is urgent');
        assert_true($rc->isUrgent('2026-12-11 23:00:00', '2026-12-10 08:00:00'), 'next calendar day (39h) is urgent');
        assert_true(!$rc->isUrgent('2026-12-12 08:00:00', '2026-12-10 23:00:00'), '2 calendar days later (33h) is NOT urgent');
        assert_true($rc->isUrgent(date('Y-m-d 23:59:00', strtotime('+1 day'))), '+1 day from today is urgent');
        assert_true(!$rc->isUrgent(date('Y-m-d 00:05:00', strtotime('+2 day'))), '+2 days from today is NOT urgent');
    },
    'return must be later than departure' => function () use ($rc) {
        [$e] = $rc->checkPeriod(date('Y-m-d', strtotime('+2 day')), '10:00', date('Y-m-d', strtotime('+2 day')), '09:00');
        assert_true(isset($e['return']));
    },
    'driver options per vehicle type' => function () use ($rc) {
        $staff = User::findByID(8);
        $gdl = User::findByID(11);    // drv001: D, GDL, PSV
        assert_same([Request::WITH_DRIVER, Request::PAY_AND_CLAIM], $rc->driverOptionsFor($staff, 'Car'));
        assert_same([Request::WITH_DRIVER], $rc->driverOptionsFor($staff, 'Lorry'));
        assert_same([Request::WITH_DRIVER, Request::SELF_DRIVE], $rc->driverOptionsFor($gdl, 'Lorry'));
        assert_same([Request::WITH_DRIVER], $rc->driverOptionsFor($gdl, 'Bus'));
    },
    'Personal is for lorries only' => function () use ($rc) {
        assert_true(in_array(Request::PERSONAL, $rc->purposeTypesFor('Lorry'), true));
        assert_true(!in_array(Request::PERSONAL, $rc->purposeTypesFor('Car'), true));
    },
    'the approver is the head of the department; a head goes to the parent department' => function () use ($rc) {
        $approver = fn(int $uid) => (int)($rc->approverForUser(User::findByID($uid))['user_id'] ?? 0);
        assert_same(3, $approver(8), 'stf001 -> hos002');
        assert_same(1, $approver(3), 'hos002 (Faculty of Education) -> hos005 (Vice-Chancellor)');
        assert_same(7, $approver(6), 'Administrative Assistant (BPI) -> Head of Admin, head of BPI');
        assert_same(4, $approver(7), 'Head of Admin -> hos003, head of the Registrar Office (parent of BPI)');
        assert_same(7, $approver(11), 'a driver (BPI) -> Head of Admin');
    },
    'units left drop when a request is active, come back after the buffer, and release automatically on reject/cancel/lapse' => function () use ($rc) {
        $s = date('Y-m-d 09:00:00', strtotime('+30 day')); $e = date('Y-m-d 12:00:00', strtotime('+30 day'));
        $before = $rc->checkAvailability($s, $e)['Van'];
        $rid = Request::create(['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Van', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
                                'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => $s, 'return_datetime' => $e, 'no_of_passengers' => 1, 'is_urgent' => 0]);
        assert_same($before - 1, $rc->checkAvailability($s, $e)['Van']);
        assert_same($before, $rc->checkAvailability($rc->reservationEnd($e), date('Y-m-d 18:00:00', strtotime('+30 day')))['Van']);
        Request::updateStatus($rid, Request::CANCELLED, 8, 'test');
        assert_same($before, $rc->checkAvailability($s, $e)['Van'], 'cancelled request drops out of unitsLeft');
    },
    'Pay and Claim does not reduce unitsLeft, and Internal / Welfare tasks do' => function () use ($rc) {
        $s = date('Y-m-d 09:00:00', strtotime('+32 day')); $e = date('Y-m-d 12:00:00', strtotime('+32 day'));
        $before = $rc->checkAvailability($s, $e)['Car'];
        Request::create(['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::PAY_AND_CLAIM, 'purpose_type' => Request::OFFICIAL,
                         'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => $s, 'return_datetime' => $e, 'no_of_passengers' => 1, 'is_urgent' => 0]);
        assert_same($before, $rc->checkAvailability($s, $e)['Car'], 'Pay and Claim does not hold a UIS vehicle');
        $carID = (int)Vehicle::findFree('Car', $s, $rc->reservationEnd($e))[0]['vehicle_id'];
        $tid = Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => $carID, 'start_datetime' => $s, 'end_datetime' => $e, 'description' => 'Service', 'status' => Task::WAITING]);
        assert_same($before - 1, $rc->checkAvailability($s, $e)['Car'], 'Internal task holds 1 unit');
        Task::updateStatus($tid, Task::REJECTED, 7, 'no');
        assert_same($before, $rc->checkAvailability($s, $e)['Car'], 'Rejected internal task does not hold a unit');
    },
    'Personal charge is RM3 per km' => function () {
        assert_near(180.0, (float)Request::calculateCharge(60));
    },
    'UIS email only' => function () {
        $a = new AccountController();
        assert_true($a->isUisEmail('ali@uis.edu.my'));
        assert_true(!$a->isUisEmail('ali@gmail.com'));
        assert_true(!$a->isUisEmail('ali@fakeuis.edu.my'));
    },
    'status history is written for every change' => function () {
        $rid = Request::create(['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
                                'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => date('Y-m-d 09:00:00', strtotime('+9 day')),
                                'return_datetime' => date('Y-m-d 12:00:00', strtotime('+9 day')), 'no_of_passengers' => 1, 'is_urgent' => 0]);
        Request::updateStatus($rid, Request::APPROVED_BY_HOD, 3, 'ok');
        $h = RequestStatusHistory::findByRequest($rid);
        assert_same([Request::PENDING . '>' . Request::APPROVED_BY_HOD], array_map(fn($x) => $x['old_status'] . '>' . $x['new_status'], $h));
        assert_same(3, (int)$h[0]['changed_by']);
    },
    'UC018 needs an Active pickup location, or Other with a typed place' => function () use ($rc) {
        $me = User::findByID(8);
        $base = ['depart_date' => date('Y-m-d', strtotime('+10 day')), 'depart_time' => '09:00', 'return_date' => date('Y-m-d', strtotime('+10 day')), 'return_time' => '12:00',
                 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => 'With Driver', 'purpose_type' => 'Official', 'purpose' => 'x', 'destination' => 'x', 'address' => 'x',
                 'no_of_passengers' => 2, 'document_type' => 'Meeting Minutes'];
        $r = $rc->submitRequest($me, $base, null);
        assert_true(isset($r['errors']['pickup_location_id']), 'no pickup selected');
        PickupLocation::setStatus(5, PickupLocation::INACTIVE);
        $r = $rc->submitRequest($me, $base + ['pickup_location_id' => '5'], null);
        assert_true(isset($r['errors']['pickup_location_id']), 'an Inactive location is refused');
        $r = $rc->submitRequest($me, $base + ['pickup_location_id' => 'other', 'pickup_location_other' => '  '], null);
        assert_true(isset($r['errors']['pickup_location_other']), 'Other needs the typed place');
        $r = $rc->submitRequest($me, $base + ['pickup_location_id' => '1'], null);
        assert_true(!isset($r['errors']['pickup_location_id']) && !isset($r['errors']['pickup_location_other']), 'a valid location passes');
    },
    'UC018 an Official request needs a document type' => function () use ($rc) {
        $me = User::findByID(8);
        $f = ['depart_date' => date('Y-m-d', strtotime('+10 day')), 'depart_time' => '09:00', 'return_date' => date('Y-m-d', strtotime('+10 day')), 'return_time' => '12:00',
              'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => 'With Driver', 'purpose_type' => 'Official', 'purpose' => 'x', 'destination' => 'x', 'address' => 'x',
              'no_of_passengers' => 2, 'pickup_location_id' => '1'];
        $r = $rc->submitRequest($me, $f, null);
        assert_true(isset($r['errors']['document_type']) && isset($r['errors']['document']));
        $r = $rc->submitRequest($me, ['document_type' => 'Bad'] + $f, null);
        assert_true(isset($r['errors']['document_type']), 'an unknown type is refused');
    },
    'is_outstation is automatic only (set solely when return date is later than departure date)' => function () {
        $mk = fn($ret, $extra = []) => Request::findByID(Request::create(['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER,
            'purpose_type' => Request::OFFICIAL, 'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => date('Y-m-d 09:00:00', strtotime('+12 day')),
            'return_datetime' => date($ret, strtotime($ret === 'Y-m-d 12:00:00' ? '+12 day' : '+14 day')), 'no_of_passengers' => 1, 'is_urgent' => 0] + $extra));
        assert_same(0, (int)$mk('Y-m-d 12:00:00')['is_outstation'], 'same day is not outstation');
        assert_same(0, (int)$mk('Y-m-d 12:00:00', ['is_outstation' => 1])['is_outstation'], 'manual flag is ignored on same-day trip');
        assert_same(1, (int)$mk('Y-m-d 17:00:00')['is_outstation'], 'return date later than departure date is outstation');
    },
    'FCFS: the first requests submitted hold the available units and later ones get no longer available' => function () use ($rc) {
        if (!defined('UPLOAD_TEST_MODE')) { define('UPLOAD_TEST_MODE', true); }
        $day = date('Y-m-d', strtotime('+40 day'));
        $s = "$day 09:00:00"; $e = "$day 12:00:00";
        $left = $rc->checkAvailability($s, $e)['Lorry'];
        $me = User::findByID(8);
        $f = ['depart_date' => $day, 'depart_time' => '09:00', 'return_date' => $day, 'return_time' => '12:00',
              'vehicle_type' => 'Lorry', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::PERSONAL,
              'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => '1', 'no_of_passengers' => 1, 'distance_km' => 20];
        for ($i = 0; $i < $left; $i++) {
            $res = $rc->submitRequest($me, $f, null);
            assert_true($res['ok'], 'request ' . ($i + 1) . ' succeeds: ' . $res['message']);
        }
        $over = $rc->submitRequest($me, $f, null);
        assert_true(!$over['ok'] && str_contains($over['message'], 'no longer available'), 'request after last unit fails: ' . $over['message']);
    },
];
