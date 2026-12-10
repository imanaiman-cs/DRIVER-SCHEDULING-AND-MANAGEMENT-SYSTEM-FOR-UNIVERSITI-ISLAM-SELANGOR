<?php
// UC009 Recommend Driver - RecommendationService (SDD_CLASS_208): 50% tasks this month, 30% weekend tasks, 20% experience.
$rs = new RecommendationService();
$max = ['tasks' => 4, 'weekend' => 2, 'years' => 10];
$at = fn(int $days, string $from, string $to) => [date("Y-m-d $from:00", strtotime("+$days day")), date("Y-m-d $to:00", strtotime("+$days day"))];
$ids = fn(array $rec) => array_map('intval', array_column($rec['ranked'], 'driver_id'));
return [
    'fewer tasks rank higher' => function () use ($rs, $max) {
        assert_true($rs->calculateScore(['tasks' => 1, 'weekend' => 0, 'years' => 5], $max) > $rs->calculateScore(['tasks' => 4, 'weekend' => 0, 'years' => 5], $max));
    },
    'fewer weekend tasks rank higher' => function () use ($rs, $max) {
        assert_true($rs->calculateScore(['tasks' => 2, 'weekend' => 0, 'years' => 5], $max) > $rs->calculateScore(['tasks' => 2, 'weekend' => 2, 'years' => 5], $max));
    },
    'more experience ranks higher' => function () use ($rs, $max) {
        assert_true($rs->calculateScore(['tasks' => 2, 'weekend' => 1, 'years' => 10], $max) > $rs->calculateScore(['tasks' => 2, 'weekend' => 1, 'years' => 2], $max));
    },
    'weights add up: best possible driver scores 1, worst 0' => function () use ($rs, $max) {
        assert_near(1.0, $rs->calculateScore(['tasks' => 0, 'weekend' => 0, 'years' => 10], $max));
        assert_near(0.0, $rs->calculateScore(['tasks' => 4, 'weekend' => 2, 'years' => 0], $max));
        assert_near(0.5, $rs->calculateScore(['tasks' => 0, 'weekend' => 2, 'years' => 0], $max), 0.001, 'tasks weigh 50%');
    },
    'ranked by score, the best RECOMMEND_TOP are recommended' => function () use ($rs, $at) {
        [$s, $e] = $at(3, '09:00', '10:00');
        $rec = $rs->recommendDrivers('D', $s, $e);
        $scores = array_column($rec['ranked'], 'score');
        $sorted = $scores; rsort($sorted);
        assert_same($sorted, $scores, 'sorted by score');
        assert_same((int)setting('RECOMMEND_TOP'), count(array_filter(array_column($rec['ranked'], 'recommended'))));
        assert_same(range(1, count($scores)), array_column($rec['ranked'], 'rank'));
    },
    'licence class per vehicle type' => function () {
        assert_same('D', licenceForVehicleType('Car')); assert_same('D', licenceForVehicleType('MPV')); assert_same('D', licenceForVehicleType('Van'));
        assert_same('PSV', licenceForVehicleType('Bus')); assert_same('GDL', licenceForVehicleType('Lorry'));
    },
    'an expired licence is not recommended' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(3, '09:00', '10:00');
        $rec = $rs->recommendDrivers('D', $s, $e);
        assert_true(!in_array(18, $ids($rec), true), 'drv008 (expired licence) must not be ranked');
        assert_true(in_array(18, array_map('intval', array_column($rec['excluded'], 'driver_id')), true));
    },
    'inactive drivers are left out' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(3, '09:00', '10:00');
        assert_true(!in_array(21, $ids($rs->recommendDrivers('D', $s, $e)), true), 'drv011 is inactive');
    },
    'drivers without the licence class are left out' => function () use ($rs, $at) {
        [$s, $e] = $at(3, '09:00', '10:00');
        foreach ($rs->recommendDrivers('PSV', $s, $e)['ranked'] as $c) {
            assert_true(Driver::hasLicence(User::findByID((int)$c['driver_id']), 'PSV'), $c['name'] . ' has PSV');
        }
    },
    'an approved schedule change removes the driver' => function () use ($rs, $ids) {
        $day = date('Y-m-d', strtotime('+20 day'));
        Database::execute("INSERT INTO schedule_change (driver_id, start_date, end_date, reason, status) VALUES (11, ?, ?, 'test', 'Approved')", [$day, $day]);
        assert_true(!in_array(11, $ids($rs->recommendDrivers('D', "$day 09:00:00", "$day 10:00:00")), true));
    },
    'a driver with an overlapping task is removed, a touching one is not' => function () use ($rs, $ids) {
        $day = date('Y-m-d', strtotime('+21 day'));
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 12, 'start_datetime' => "$day 09:00:00", 'end_datetime' => "$day 10:00:00", 'status' => Task::APPROVED]);
        assert_true(!in_array(12, $ids($rs->recommendDrivers('D', "$day 09:30:00", "$day 10:30:00")), true));
        assert_true(in_array(12, $ids($rs->recommendDrivers('D', "$day 10:00:00", "$day 11:00:00")), true));
    },
    'the driver being replaced is not offered' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(3, '09:00', '10:00');
        assert_true(!in_array(11, $ids($rs->recommendDrivers('D', $s, $e, ['exclude_driver' => 11])), true));
    },
    'Stage 1: a Management driver is removed and never recommended' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(3, '09:00', '10:00');
        $rec = $rs->recommendDrivers('D', $s, $e);
        assert_true(!in_array(22, $ids($rec), true), 'drv012 is a Management driver');
        $why = array_column($rec['excluded'], 'reason', 'driver_id');
        assert_true(isset($why[22]) && str_contains($why[22], 'Management'), 'listed as removed with the rule');
    },
    'Select Management Driver lists only Management drivers, with the same rules' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(3, '09:00', '10:00');
        assert_same([22], $ids($rs->recommendDrivers('D', $s, $e, ['management' => true])));
        assert_true($rs->driverUnavailableReason(22, 'D', $s, $e, [], 0, true) === null);
        assert_true($rs->driverUnavailableReason(22, 'D', $s, $e) !== null, 'refused unless Select Management Driver is used');
        Database::execute("UPDATE driver SET licence_expiry = '2000-01-01' WHERE driver_id = 22");
        assert_same([], $ids($rs->recommendDrivers('D', $s, $e, ['management' => true])), 'an expired licence still removes them');
    },
    'Stage 1: an overlapping task removes the driver (start1 < end2 AND start2 < end1); touching trips do not overlap' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(4, '09:00', '11:00');
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 11, 'start_datetime' => $s, 'end_datetime' => $e, 'status' => Task::APPROVED]);
        [$s2, $e2] = $at(4, '10:00', '12:00');
        assert_true(!in_array(11, $ids($rs->recommendDrivers('D', $s2, $e2)), true), 'overlap');
        [$s3, $e3] = $at(4, '11:00', '12:00');
        assert_true(in_array(11, $ids($rs->recommendDrivers('D', $s3, $e3)), true), 'a trip that starts when the other ends is free');
    },
    'Stage 1: an approved leave on the start date removes the driver' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(5, '09:00', '10:00');
        Database::execute("INSERT INTO schedule_change (driver_id, start_date, end_date, reason, status) VALUES (12, ?, ?, 'x', 'Approved')", [substr($s, 0, 10), substr($s, 0, 10)]);
        assert_true(!in_array(12, $ids($rs->recommendDrivers('D', $s, $e)), true));
    },
    'recently returned and welfare duty are flags: the driver stays in the list' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(6, '09:00', '10:00');
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 13, 'start_datetime' => date('Y-m-d 04:00:00', strtotime($s)), 'end_datetime' => date('Y-m-d 06:00:00', strtotime($s)), 'status' => Task::APPROVED]);
        $by = array_column($rs->recommendDrivers('D', $s, $e)['ranked'], null, 'driver_id');
        assert_true(isset($by[13]) && $by[13]['recently_returned'] === true, 'flagged');
        assert_true(isset($by[14]) && $by[14]['recently_returned'] === false, 'others are not');
        assert_true(array_key_exists('on_welfare', $by[13]));
    },
    'experience counts from the join date' => function () {
        assert_near(5.0, Driver::getYearsOfExperience(['join_date' => date('Y-m-d', strtotime('-5 years'))]), 0.1);
    },
    'Stage 1 in MySQL gives the same drivers as the rule-by-rule check (every vehicle class, normal and Management)' => function () use ($rs, $at) {
        $engine = new RuleEngine();
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 14, 'start_datetime' => $at(3, '09:00', '11:00')[0], 'end_datetime' => $at(3, '09:00', '11:00')[1], 'status' => Task::APPROVED]);
        Database::execute("INSERT INTO schedule_change (driver_id, start_date, end_date, reason, status) VALUES (15, ?, ?, 'x', 'Approved')", [date('Y-m-d', strtotime('+3 day')), date('Y-m-d', strtotime('+3 day'))]);
        [$s, $e] = $at(3, '10:00', '12:00');
        foreach (['D', 'GDL', 'PSV'] as $lic) {
            foreach ([false, true] as $mgmt) {
                $sql = array_map('intval', array_column($engine->eligibleDrivers($lic, $s, $e, ['management' => $mgmt]), 'driver_id'));
                $php = [];
                foreach (Driver::findActive() as $d) { if (Driver::isManagement($d) === $mgmt && $rs->unavailableReason($d, $lic, $s, $e, [], 0, $mgmt) === null) { $php[] = (int)$d['driver_id']; } }
                sort($sql); sort($php);
                assert_same($php, $sql, "licence $lic, management " . ($mgmt ? 'yes' : 'no'));
            }
        }
        assert_true(!in_array(14, array_column($engine->eligibleDrivers('D', $s, $e), 'driver_id')), 'overlap removed in SQL');
        assert_true(!in_array(15, array_column($engine->eligibleDrivers('D', $s, $e), 'driver_id')), 'leave removed in SQL');
    },
    'rules are read from MySQL: an Inactive rule is not applied, the order decides the reason' => function () use ($rs, $at) {
        $engine = new RuleEngine();
        assert_same(6, count(RecommendationRule::findActive()), 'six seeded rules');
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 14, 'start_datetime' => $at(3, '09:00', '11:00')[0], 'end_datetime' => $at(3, '09:00', '11:00')[1], 'status' => Task::APPROVED]);
        [$s, $e] = $at(3, '10:00', '12:00');
        assert_true(!in_array(14, array_column($engine->eligibleDrivers('D', $s, $e), 'driver_id')), 'removed by NO_OVERLAP');
        assert_same('NO_OVERLAP', $engine->firstFailedRule(14, 'D', $s, $e)['rule_code'], 'the rule that removed it');
        Database::execute("UPDATE recommendation_rule SET status = 'Inactive' WHERE rule_code = 'NO_OVERLAP'");
        assert_true(in_array(14, array_column($engine->eligibleDrivers('D', $s, $e), 'driver_id')), 'rule switched off, driver passes');
        assert_true($engine->firstFailedRule(14, 'D', $s, $e) === null, 'no failed rule');
        Database::execute("UPDATE recommendation_rule SET status = 'Inactive' WHERE rule_code = 'MANAGEMENT'");
        assert_true(in_array(22, array_column($engine->eligibleDrivers('D', $s, $e), 'driver_id')), 'Management driver passes when its rule is off');
    },
];
