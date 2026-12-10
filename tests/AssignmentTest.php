<?php
// UC003 Assign Request Task: priority list (Urgent first, then FCFS), Select Management Driver, Vendor Bus.
if (!defined('UPLOAD_TEST_MODE')) { define('UPLOAD_TEST_MODE', true); }
$ac = new AssignmentController();
$rc = new RequestController();
$mkReq = function (array $o = []) use ($rc) {
    $s = $o['start'] ?? date('Y-m-d 09:00:00', strtotime('+20 day')); $e = date('Y-m-d 12:00:00', strtotime($s));
    $rid = Request::create($o + ['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
        'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'waiting_location' => 'x', 'depart_datetime' => $s, 'return_datetime' => $e, 'no_of_passengers' => 2, 'is_urgent' => 0]);
    Request::updateStatus($rid, Request::APPROVED_BY_HOD, 3, 'ok');
    return $rid;
};
$pdf = function (): string {
    $f = tempnam(sys_get_temp_dir(), 'dsms'); file_put_contents($f, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    return $f;
};
return [
    'the waiting list puts Urgent first, then the earlier submission (FCFS)' => function () use ($ac, $mkReq) {
        $a = $mkReq(['start' => date('Y-m-d 09:00:00', strtotime('+25 day'))]);
        $b = $mkReq(['start' => date('Y-m-d 09:00:00', strtotime('+22 day'))]);
        $c = $mkReq(['start' => date('Y-m-d 09:00:00', strtotime('+30 day')), 'is_urgent' => 1]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 3 HOUR) WHERE request_id = ?", [$a]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE request_id = ?", [$b]);
        $order = array_values(array_filter(array_map('intval', array_column($ac->listWaiting('Request'), 'request_id')), fn($x) => in_array($x, [$a, $b, $c], true)));
        assert_same([$c, $a, $b], $order, 'urgent first; then submitted first, although it departs later');
    },
    'a Management driver is accepted only for a top management request' => function () use ($ac, $mkReq) {
        $aa = User::findByID(6);
        // department 1 (Office of the Vice-Chancellor) has no parent = top management; department 3 reports to it
        $top = $mkReq(['department_id' => 1, 'requester_id' => 1]);
        $other = $mkReq();
        foreach ([$top => true, $other => false] as $rid => $ok) {
            $q = Request::findByID($rid); $end = date('Y-m-d H:i:s', strtotime($q['return_datetime']) + 3600);
            VehicleReservation::reserve($rid, 'Car', 1, $q['depart_datetime'], $end);
            $resID = (int)VehicleReservation::findByRequest($rid)[0]['reservation_id'];
            $vid = (int)Vehicle::findFree('Car', $q['depart_datetime'], $end, $resID)[0]['vehicle_id'];
            $r = $ac->assignRequestTask($aa, $rid, [$resID => ['vehicle_id' => $vid, 'outbound' => 22, 'return' => 22]], 1);
            assert_same($ok, $r['ok'], $ok ? 'top management may use the Management driver: ' . $r['message'] : 'others may not');
        }
        assert_true((new AssignmentController())->isTopManagementRequest(Request::findByID($top)));
    },
    'Vendor Bus: the details and the three copies are saved, and the task has vendor_bus_id with no vehicle or driver' => function () use ($ac, $mkReq, $pdf) {
        $aa = User::findByID(6);
        $rid = $mkReq(['vehicle_type' => 'Bus', 'no_of_passengers' => 30]);
        $s = Request::findByID($rid)['depart_datetime']; $end = date('Y-m-d H:i:s', strtotime(Request::findByID($rid)['return_datetime']) + 3600);
        VehicleReservation::reserve($rid, 'Bus', 1, $s, $end);
        $resID = (int)VehicleReservation::findByRequest($rid)[0]['reservation_id'];
        $plan = [$resID => ['use_vendor' => 1, 'vendor_name' => 'Bas Test Sdn Bhd', 'vendor_location' => 'Kajang', 'vendor_phone' => '03-1234 5678', 'plate_no' => 'abc 1234',
                            'driver_name' => 'Pemandu Vendor', 'driver_ic' => '800101-10-1234', 'driver_phone' => '012-3456789']];
        $nest = fn($p) => ['name' => [$resID => 'x.pdf'], 'type' => [$resID => 'application/pdf'], 'tmp_name' => [$resID => $p], 'error' => [$resID => UPLOAD_ERR_OK], 'size' => [$resID => filesize($p)]];
        // missing files are refused, nothing is saved
        $res = $ac->assignRequestTask($aa, $rid, $plan, 1, null, []);
        assert_true(!$res['ok'] && str_contains($res['message'], 'Upload'), 'copies are required: ' . $res['message']);
        $f = [$pdf(), $pdf(), $pdf()];
        $res = $ac->assignRequestTask($aa, $rid, $plan, 1, null, ['grant_copy' => $nest($f[0]), 'permit_copy' => $nest($f[1]), 'licence_copy' => $nest($f[2])]);
        assert_true($res['ok'], $res['message']);
        $tasks = Task::findByRequest($rid);
        assert_same(2, count($tasks), 'outbound and return');
        foreach ($tasks as $t) {
            assert_true($t['vendor_bus_id'] !== null && $t['vehicle_id'] === null && $t['driver_id'] === null, 'vendor_bus_id only');
            assert_same('ABC 1234', $t['vendor_plate_no']); assert_same('Bas Test Sdn Bhd', $t['vendor_name']);
        }
        $bus = VendorBus::findByID((int)$tasks[0]['vendor_bus_id']);
        foreach (['grant_copy_path', 'permit_copy_path', 'licence_copy_path'] as $k) { assert_true(is_file(__DIR__ . '/../' . $bus[$k]), "$k stored"); deleteStoredDocument($bus[$k]); }
        assert_same(1, (int)VehicleReservation::findByRequest($rid)[0]['is_vendor']);
    },
    'a vendor bus task does not block any UIS driver or vehicle' => function () {
        $n = (int)Database::value("SELECT COUNT(*) FROM task WHERE vendor_bus_id IS NOT NULL AND (driver_id IS NOT NULL OR vehicle_id IS NOT NULL)");
        assert_same(0, $n);
    },
];
