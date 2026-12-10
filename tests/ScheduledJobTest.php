<?php
// Hourly job: lapse 2 days before the departure, completed after the return, reminder + reminder_sent.
$job = new ScheduledJob();
$mk = function (array $o = []) {
    $s = $o['depart'] ?? date('Y-m-d H:i:s', strtotime('+5 day'));
    $rid = Request::create($o + ['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
        'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => $s,
        'return_datetime' => $o['return'] ?? date('Y-m-d H:i:s', strtotime($s) + 3 * 3600), 'no_of_passengers' => 2, 'is_urgent' => 0]);
    return $rid;
};
return [
    'a request not approved 2 days before the departure is Lapsed and its unit is freed automatically' => function () use ($job, $mk) {
        $dep = date('Y-m-d H:i:s', strtotime('+30 hour'));
        $retEnd = date('Y-m-d H:i:s', strtotime('+34 hour'));
        $before = Vehicle::unitsLeft('Car', $dep, $retEnd);
        $near = $mk(['depart' => $dep]);
        assert_same($before - 1, Vehicle::unitsLeft('Car', $dep, $retEnd), 'pending request holds 1 unit');
        $far = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+4 day'))]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($near)['status']);
        assert_same($before, Vehicle::unitsLeft('Car', $dep, $retEnd), 'lapsed request drops out of unitsLeft');
        assert_same(Request::PENDING, Request::findByID($far)['status'], 'still more than 2 days away');
    },
    'a request already approved does not lapse' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+30 hour'))]);
        Request::updateStatus($id, Request::APPROVED, 7);
        $job->lapseRequests();
        assert_same(Request::APPROVED, Request::findByID($id)['status']);
    },
    'an Urgent request is not lapsed by the 2-day rule, only when the departure time comes' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+10 hour')), 'is_urgent' => 1]);
        $job->lapseRequests();
        assert_same(Request::PENDING, Request::findByID($id)['status']);
        Database::execute("UPDATE request SET depart_datetime = DATE_SUB(NOW(), INTERVAL 1 HOUR), return_datetime = DATE_ADD(NOW(), INTERVAL 2 HOUR) WHERE request_id = ?", [$id]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($id)['status']);
    },
    'Personal requests never lapse (before or after departure)' => function () use ($job, $mk) {
        $p1 = $mk(['vehicle_type' => 'Lorry', 'purpose_type' => Request::PERSONAL, 'distance_km' => 20, 'charge' => 60, 'depart' => date('Y-m-d H:i:s', strtotime('+20 hour'))]);
        $p2 = $mk(['vehicle_type' => 'Lorry', 'purpose_type' => Request::PERSONAL, 'distance_km' => 20, 'charge' => 60, 'depart' => date('Y-m-d H:i:s', strtotime('-2 hour')), 'return' => date('Y-m-d H:i:s', strtotime('+2 hour'))]);
        $job->lapseRequests();
        assert_same(Request::PENDING, Request::findByID($p1)['status'], 'Personal within 2 days does not lapse');
        assert_same(Request::PENDING, Request::findByID($p2)['status'], 'Personal after departure does not lapse');
    },
    'an Approved request is Completed after the return date has passed (with or without a driver)' => function () use ($job, $mk) {
        $past = date('Y-m-d H:i:s', strtotime('-2 day'));
        $a = $mk(['depart' => $past, 'return' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
        $b = $mk(['depart' => $past, 'return' => date('Y-m-d H:i:s', strtotime('-1 day')), 'driver_option' => Request::PAY_AND_CLAIM]);
        $c = $mk();
        foreach ([$a, $b, $c] as $id) { Request::updateStatus($id, Request::APPROVED, 7); }
        $job->completeRequests();
        assert_same(Request::COMPLETED, Request::findByID($a)['status']);
        assert_same(Request::COMPLETED, Request::findByID($b)['status']);
        assert_same(Request::APPROVED, Request::findByID($c)['status'], 'the trip has not happened yet');
    },
    'the reminder sets reminder_sent = 1 once' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+6 day'))]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 30 HOUR) WHERE request_id = ?", [$id]);
        $job->sendReminders();
        assert_same(1, (int)Request::findByID($id)['reminder_sent']);
        $again = $job->sendReminders();
        assert_same(1, (int)Request::findByID($id)['reminder_sent']);
    },
];
