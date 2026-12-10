<?php
// Hourly job: lapse 2 days before the departure, completed after the return, reminder + reminder_sent.
$job = new ScheduledJob();
$mk = function (array $o = []) {
    $s = $o['depart'] ?? date('Y-m-d H:i:s', strtotime('+5 day'));
    $rid = Request::create($o + ['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
        'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'waiting_location' => 'x', 'depart_datetime' => $s,
        'return_datetime' => $o['return'] ?? date('Y-m-d H:i:s', strtotime($s) + 3 * 3600), 'no_of_passengers' => 2, 'is_urgent' => 0]);
    VehicleReservation::reserve($rid, 'Car', 1, $s, date('Y-m-d H:i:s', strtotime($s) + 4 * 3600));
    return $rid;
};
return [
    'a request not approved 2 days before the departure is Lapsed and its vehicle is released' => function () use ($job, $mk) {
        $near = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+30 hour'))]);
        $far = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+4 day'))]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($near)['status']);
        assert_same('Released', VehicleReservation::findByRequest($near)[0]['status'], 'vehicle released');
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
