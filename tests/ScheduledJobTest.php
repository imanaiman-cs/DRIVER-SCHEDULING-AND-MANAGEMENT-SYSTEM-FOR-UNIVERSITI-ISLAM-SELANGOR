<?php
// Hourly job: lapse 48 hours after submission (Pending) or at departure time, completed after the return, reminder + reminder_sent.
$job = new ScheduledJob();
$mk = function (array $o = []) {
    $s = $o['depart'] ?? date('Y-m-d H:i:s', strtotime('+5 day'));
    $rid = Request::create($o + ['requester_id' => 8, 'department_id' => 3, 'vehicle_type' => 'Car', 'quantity' => 1, 'driver_option' => Request::WITH_DRIVER, 'purpose_type' => Request::OFFICIAL,
        'purpose' => 'x', 'destination' => 'x', 'address' => 'x', 'pickup_location_id' => 1, 'depart_datetime' => $s,
        'return_datetime' => $o['return'] ?? date('Y-m-d H:i:s', strtotime($s) + 3 * 3600), 'no_of_passengers' => 2, 'is_urgent' => 0]);
    return $rid;
};
return [
    'a request pending more than 48 hours after submission is Lapsed and its unit is freed automatically' => function () use ($job, $mk) {
        $dep = date('Y-m-d 09:00:00', strtotime('+5 day'));
        $retEnd = date('Y-m-d 13:00:00', strtotime('+5 day'));
        $before = Vehicle::unitsLeft('Car', $dep, $retEnd);
        $old = $mk(['depart' => $dep]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 50 HOUR) WHERE request_id = ?", [$old]);
        assert_same($before - 1, Vehicle::unitsLeft('Car', $dep, $retEnd), 'pending request holds 1 unit');
        $freshTwoDays = $mk(['depart' => date('Y-m-d 08:00:00', strtotime('+2 day'))]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($old)['status']);
        assert_same($before, Vehicle::unitsLeft('Car', $dep, $retEnd), 'lapsed request drops out of unitsLeft');
        assert_same(Request::PENDING, Request::findByID($freshTwoDays)['status'], 'newly submitted request for 2 days later must stay Pending until 48h after submission or departure time');
    },
    'a request already approved does not lapse' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+30 hour'))]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 50 HOUR) WHERE request_id = ?", [$id]);
        Request::updateStatus($id, Request::APPROVED, 7);
        $job->lapseRequests();
        assert_same(Request::APPROVED, Request::findByID($id)['status']);
    },
    'an unapproved request (including Urgent) lapses once its departure time passes' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+10 hour')), 'is_urgent' => 1]);
        $job->lapseRequests();
        assert_same(Request::PENDING, Request::findByID($id)['status']);
        Database::execute("UPDATE request SET depart_datetime = DATE_SUB(NOW(), INTERVAL 1 HOUR), return_datetime = DATE_ADD(NOW(), INTERVAL 2 HOUR) WHERE request_id = ?", [$id]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($id)['status']);
    },
    'Personal requests lapse like the others (48 hours after submission, or at departure time)' => function () use ($job, $mk) {
        $p1 = $mk(['vehicle_type' => 'Lorry', 'purpose_type' => Request::PERSONAL, 'distance_km' => 20, 'charge' => 60, 'depart' => date('Y-m-d H:i:s', strtotime('+5 day'))]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 50 HOUR) WHERE request_id = ?", [$p1]);
        $p2 = $mk(['vehicle_type' => 'Lorry', 'purpose_type' => Request::PERSONAL, 'distance_km' => 20, 'charge' => 60, 'depart' => date('Y-m-d H:i:s', strtotime('-2 hour')), 'return' => date('Y-m-d H:i:s', strtotime('+2 hour'))]);
        $p3 = $mk(['vehicle_type' => 'Lorry', 'purpose_type' => Request::PERSONAL, 'distance_km' => 20, 'charge' => 60, 'depart' => date('Y-m-d H:i:s', strtotime('+5 day'))]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($p1)['status'], 'Personal pending > 48h lapses');
        assert_same(Request::LAPSED, Request::findByID($p2)['status'], 'Personal after departure lapses');
        assert_same(Request::PENDING, Request::findByID($p3)['status'], 'a fresh Personal request stays Pending');
    },
    'a request approved by the head or with a driver assigned also lapses after 48 hours; its tasks are cancelled and the driver is freed' => function () use ($job, $mk) {
        $a = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+5 day'))]);
        $b = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+5 day'))]);
        Request::updateStatus($a, Request::APPROVED_BY_HOD, 7);
        Request::updateStatus($b, Request::DRIVER_ASSIGNED, 7);
        $tid = Task::create(['task_source' => Task::REQUEST, 'request_id' => $b, 'vehicle_id' => 1, 'driver_id' => 11, 'start_datetime' => date('Y-m-d 09:00:00', strtotime('+5 day')), 'end_datetime' => date('Y-m-d 12:00:00', strtotime('+5 day')), 'status' => Task::DRIVER_ASSIGNED]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 50 HOUR) WHERE request_id IN (?, ?)", [$a, $b]);
        $job->lapseRequests();
        assert_same(Request::LAPSED, Request::findByID($a)['status'], 'Approved by HoD > 48h lapses');
        assert_same(Request::LAPSED, Request::findByID($b)['status'], 'Driver Assigned > 48h lapses');
        assert_same(Task::CANCELLED, Task::findByID((int)$tid)['status'], 'the task of the lapsed request is cancelled');
        assert_same(false, Driver::isOnWelfareDuty(11, date('Y-m-d 09:00:00', strtotime('+5 day')), date('Y-m-d 12:00:00', strtotime('+5 day'))) || (bool)Task::findOverlapping(11, date('Y-m-d 09:00:00', strtotime('+5 day')), date('Y-m-d 12:00:00', strtotime('+5 day'))), 'the driver is free again');
        $n = (int)Database::value("SELECT COUNT(*) FROM notification WHERE user_id = 11 AND message LIKE ?", ["%request #$b%lapsed%"]);
        assert_same(1, $n, 'the driver is told');
    },
    'an Approved request never lapses, even after 48 hours' => function () use ($job, $mk) {
        $id = $mk(['depart' => date('Y-m-d H:i:s', strtotime('+5 day'))]);
        Database::execute("UPDATE request SET date_submitted = DATE_SUB(NOW(), INTERVAL 60 HOUR) WHERE request_id = ?", [$id]);
        Request::updateStatus($id, Request::APPROVED, 7);
        $job->lapseRequests();
        assert_same(Request::APPROVED, Request::findByID($id)['status']);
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
