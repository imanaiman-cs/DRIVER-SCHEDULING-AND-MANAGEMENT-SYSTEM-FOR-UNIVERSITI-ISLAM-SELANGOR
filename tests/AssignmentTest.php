<?php
// UC003 Assign Request Task: priority list (Urgent first, then FCFS), Select Management Driver, Vendor Bus.
if (!defined('UPLOAD_TEST_MODE')) { define('UPLOAD_TEST_MODE', true); }
$ac = new AssignmentController();
$rc = new RequestController();
$mkReq = function (array $o = []) use ($rc) {
    $s = $o['start'] ?? date('Y-m-d 09:00:00', strtotime('+20 day')); $e = date('Y-m-d 12:00:00', strtotime($s));
    $rid = Request::create($o + ['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
        'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => $s, 'return_datetime' => $e, 'no_of_passengers' => 2, 'is_urgent' => 0]);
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
    'Select Management Driver: AA may assign a Management driver to any request (not tied to top management)' => function () use ($ac, $mkReq) {
        $aa = User::findByID(6);
        $top = $mkReq(['department_id' => 1, 'requester_id' => 1, 'start' => date('Y-m-d 09:00:00', strtotime('+26 day'))]);
        $other = $mkReq(['department_id' => 3, 'requester_id' => 8, 'start' => date('Y-m-d 09:00:00', strtotime('+27 day'))]);
        foreach ([$top, $other] as $rid) {
            $q = Request::findByID($rid); $end = date('Y-m-d H:i:s', strtotime($q['return_datetime']) + 3600);
            $vid = (int)Vehicle::findFree('Car', $q['depart_datetime'], $end, $rid)[0]['vehicle_id'];
            $r = $ac->assignRequestTask($aa, $rid, [1 => ['vehicle_id' => $vid, 'outbound' => 22, 'return' => 22]], 1);
            assert_true($r['ok'], "AA may assign Management driver to request #$rid: " . $r['message']);
        }
        assert_true(!method_exists($ac, 'isTopManagementRequest'), 'isTopManagementRequest removed');
    },
    'Select Management Driver: the Head of Admin can approve what the Assistant assigned (R03 is not applied again)' => function () use ($ac, $mkReq) {
        $aa = User::findByID(6); $hoa = User::findByID(7);
        $rid = $mkReq(['start' => date('Y-m-d 09:00:00', strtotime('+28 day'))]);
        $q = Request::findByID($rid); $end = date('Y-m-d H:i:s', strtotime($q['return_datetime']) + 3600);
        $vid = (int)Vehicle::findFree('Car', $q['depart_datetime'], $end, $rid)[0]['vehicle_id'];
        $r = $ac->assignRequestTask($aa, $rid, [1 => ['vehicle_id' => $vid, 'outbound' => 22, 'return' => 22]], 1);
        assert_true($r['ok'], 'assigned: ' . $r['message']);
        $ids = array_map(fn($t) => (int)$t['task_id'], Task::findByRequest($rid));
        $d = (new ApprovalController())->decideAssignment($hoa, $ids, 'Approve');
        assert_true($d['ok'], 'approved: ' . $d['message']);
    },
    'Vendor Bus: the details and the three copies are saved, and the task has vendor_bus_id with no vehicle or driver' => function () use ($ac, $mkReq, $pdf) {
        $aa = User::findByID(6);
        $rid = $mkReq(['vehicle_type' => 'Bus', 'no_of_passengers' => 30]);
        $plan = [1 => ['use_vendor' => 1, 'vendor_name' => 'Bas Test Sdn Bhd', 'vendor_location' => 'Kajang', 'vendor_phone' => '03-1234 5678', 'plate_no' => 'abc 1234',
                       'driver_name' => 'Pemandu Vendor', 'driver_ic' => '800101-10-1234', 'driver_phone' => '012-3456789']];
        $nest = fn($p) => ['name' => [1 => 'x.pdf'], 'type' => [1 => 'application/pdf'], 'tmp_name' => [1 => $p], 'error' => [1 => UPLOAD_ERR_OK], 'size' => [1 => filesize($p)]];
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
    },
    'a vendor bus task does not block any UIS driver or vehicle' => function () {
        $n = (int)Database::value("SELECT COUNT(*) FROM task WHERE vendor_bus_id IS NOT NULL AND (driver_id IS NOT NULL OR vehicle_id IS NOT NULL)");
        assert_same(0, $n);
    },
];
