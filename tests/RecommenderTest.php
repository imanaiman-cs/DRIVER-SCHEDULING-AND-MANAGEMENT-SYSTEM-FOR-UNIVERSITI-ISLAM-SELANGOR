<?php
// UC009 Recommend Driver - RecommendationService (SDD_CLASS_208): 50% tasks this month, 30% weekend tasks, 20% experience.
$rs = new RecommendationService();
$max = ['tasks' => 4, 'weekend' => 2, 'years' => 10];
$at = fn(int $days, string $from, string $to) => [date("Y-m-d $from:00", strtotime("+$days day")), date("Y-m-d $to:00", strtotime("+$days day"))];
$ids = fn(array $rec) => array_map('intval', array_column($rec['ranked'], 'driver_id'));
// Driver 11 (A) on welfare duty Monday, driver 12 (B) on welfare duty Tuesday, three days from now
$wfSetup = function () {
    $mon = date('Y-m-d', strtotime('+3 day')); $tue = date('Y-m-d', strtotime($mon . ' +1 day')); $wed = date('Y-m-d', strtotime($mon . ' +2 day'));
    Task::create(['task_source' => Task::WELFARE, 'vehicle_id' => 1, 'driver_id' => 11, 'start_datetime' => "$mon 00:00:00", 'end_datetime' => "$tue 00:00:00", 'status' => Task::APPROVED]);
    Task::create(['task_source' => Task::WELFARE, 'vehicle_id' => 2, 'driver_id' => 12, 'start_datetime' => "$tue 00:00:00", 'end_datetime' => "$wed 00:00:00", 'status' => Task::APPROVED]);
    return [11, 12, $mon, $tue, $wed];
};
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
        assert_same(5, count(FilterRule::findActive()), 'still five rules: expiry is part of has_required_licence (R02)');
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
        Database::execute("UPDATE driver_licence SET licence_expiry = '2000-01-01' WHERE driver_id = 22 AND licence_class = 'D'");
        assert_same([], $ids($rs->recommendDrivers('D', $s, $e, ['management' => true])), 'an expired licence still removes them');
        assert_same([22], $ids($rs->recommendDrivers('PSV', $s, $e, ['management' => true])), 'PSV class still valid when only D expired');
    },
    'Stage 1: an overlapping task removes the driver (start1 < end2 AND start2 < end1); touching trips do not overlap' => function () use ($rs, $at, $ids) {
        [$s, $e] = $at(4, '09:00', '11:00');
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 11, 'start_datetime' => $s, 'end_datetime' => $e, 'status' => Task::APPROVED]);
        [$s2, $e2] = $at(4, '10:00', '12:00');
        assert_true(!in_array(11, $ids($rs->recommendDrivers('D', $s2, $e2)), true), 'overlap');
        [$s3, $e3] = $at(4, '11:00', '12:00');
        assert_true(in_array(11, $ids($rs->recommendDrivers('D', $s3, $e3)), true), 'a trip that starts when the other ends is free');
    },
    'Stage 1: an approved unavailability (schedule change) on the start date removes the driver' => function () use ($rs, $at, $ids) {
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
    'rule engine: rules come from filter_rule in sequence_no order; the first TRUE rule removes the driver and is logged' => function () use ($rs, $at) {
        $engine = new RuleEngine();
        assert_same(['R01_ACTIVE', 'R02_LICENCE', 'R03_MANAGEMENT', 'R04_UNAVAILABLE', 'R05_OVERLAP'], array_column($engine->loadRules(), 'rule_code'));
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 14, 'start_datetime' => $at(3, '09:00', '11:00')[0], 'end_datetime' => $at(3, '09:00', '11:00')[1], 'status' => Task::APPROVED]);
        Database::execute("INSERT INTO schedule_change (driver_id, start_date, end_date, reason, status) VALUES (15, ?, ?, 'x', 'Approved')", [date('Y-m-d', strtotime('+3 day')), date('Y-m-d', strtotime('+3 day'))]);
        [$s, $e] = $at(3, '10:00', '12:00');
        $ctx = ['licence' => 'D', 'start' => $s, 'end' => $e, 'except_task' => [], 'except_request' => 0];
        $res = $engine->filter(Driver::findAll(), $ctx);
        $removed = array_map(fn($r) => $r['rule_code'], $res['removed']);
        assert_same('R05_OVERLAP', $removed[14] ?? null, 'overlap');
        assert_same('R04_UNAVAILABLE', $removed[15] ?? null, 'unavailability');
        assert_same('R03_MANAGEMENT', $removed[22] ?? null, 'Management driver');
        assert_same(count($removed), count($engine->getLog()), 'every removal is logged');
        assert_same(['driver_id', 'rule_code', 'time', 'trip'], (function ($l) { $k = array_keys($l[0]); sort($k); return $k; })($engine->getLog()), 'log entry');
        assert_same(14, $engine->getLog()[array_search(14, array_column($engine->getLog(), 'driver_id'))]['driver_id']);
    },
    'rule engine: facts of FactBuilder' => function () use ($at) {
        $fb = new FactBuilder();
        $d = Driver::findByID(13);
        [$s, $e] = $at(3, '09:00', '10:00');
        $ctx = ['licence' => 'D', 'start' => $s, 'end' => $e];
        $f = $fb->build($d, $ctx);
        assert_same(FactBuilder::FACTS, array_keys($f));
        assert_same('Active', $f['driver.status']); assert_same('Carpool', $f['driver.driver_category']);
        assert_same(true, $f['has_required_licence']); assert_same(false, $f['has_approved_unavailability']); assert_same(false, $f['has_overlap']);
        assert_same(false, $fb->fact('has_required_licence', $d, ['licence' => 'XYZ'] + $ctx));
        $exp = substr($e, 0, 10);
        $prevDay = date('Y-m-d', strtotime($exp) - 86400);
        assert_same(true, $fb->fact('has_required_licence', ['licence_expiries' => "D:$exp,GDL:$prevDay"] + $d, $ctx), 'D expiry on the trip end date is still valid');
        assert_same(false, $fb->fact('has_required_licence', ['licence_expiries' => "D:$prevDay,GDL:$exp"] + $d, $ctx), 'D expired the day before the trip end even though GDL is valid');
        assert_same(true, $fb->fact('has_required_licence', ['licence_expiries' => "D:$prevDay,GDL:$exp"] + $d, ['licence' => 'GDL'] + $ctx), 'GDL is valid on the trip end date');
        assert_throws(fn() => $fb->fact('driver.shoe_size', $d, $ctx), 'unknown fact');
    },
    'rule engine: operators =, !=, <, <=, >, >=, IN, NOT IN; unknown operator or fact is rejected' => function () {
        $e = new RuleEngine();
        assert_true($e->compare('Active', '=', 'Active') && !$e->compare('Active', '!=', 'Active'));
        assert_true($e->compare(3, '<', '5') && $e->compare(5, '<=', '5') && $e->compare(6, '>', '5') && $e->compare(5, '>=', '5') && !$e->compare(5, '>', '5'));
        assert_true($e->compare('Management', 'IN', 'Carpool, Management') && !$e->compare('Management', 'NOT IN', 'Carpool,Management') && $e->compare('Other', 'NOT IN', 'Carpool,Management'));
        assert_true($e->compare(false, '=', 'false') && $e->compare(true, '=', 'true') && !$e->compare(true, '=', 'false'));
        assert_throws(fn() => $e->compare('a', 'LIKE', 'a'), 'operator LIKE');
        Database::execute("INSERT INTO filter_rule (rule_code, rule_name, fact, operator, value, sequence_no) VALUES ('BAD1', 'x', 'driver.salary', '=', '1', 9)");
        assert_throws(fn() => $e->loadRules(), 'unknown fact in a rule');
        Database::execute("UPDATE filter_rule SET fact = 'driver.status', operator = 'LIKE' WHERE rule_code = 'BAD1'");
        assert_throws(fn() => $e->loadRules(), 'unknown operator in a rule');
    },
    'rule engine: changing the data changes the result (is_active, value, sequence_no) without code' => function () use ($rs, $at) {
        $engine = new RuleEngine();
        Task::create(['task_source' => Task::INTERNAL, 'task_type' => 'Workshop', 'vehicle_id' => 1, 'driver_id' => 14, 'start_datetime' => $at(3, '09:00', '11:00')[0], 'end_datetime' => $at(3, '09:00', '11:00')[1], 'status' => Task::APPROVED]);
        [$s, $e] = $at(3, '10:00', '12:00');
        $ctx = ['licence' => 'D', 'start' => $s, 'end' => $e, 'except_task' => [], 'except_request' => 0];
        $d14 = Driver::findByID(14);
        assert_same('R05_OVERLAP', $engine->firstRemovingRule($d14, $ctx)['rule_code']);
        Database::execute("UPDATE filter_rule SET is_active = 0 WHERE rule_code = 'R05_OVERLAP'");
        assert_true($engine->firstRemovingRule($d14, $ctx) === null, 'rule switched off');
        Database::execute("UPDATE filter_rule SET value = 'Carpool' WHERE rule_code = 'R03_MANAGEMENT'");
        assert_same('R03_MANAGEMENT', $engine->firstRemovingRule($d14, $ctx)['rule_code'], 'a new value now removes Carpool drivers');
        Database::execute("UPDATE filter_rule SET is_active = 1, sequence_no = 0 WHERE rule_code = 'R05_OVERLAP'");
        assert_same('R05_OVERLAP', $engine->firstRemovingRule($d14, $ctx)['rule_code'], 'sequence_no decides which rule removes first');
    },

    // ---- Welfare duty warnings (Driver A on duty Monday, Driver B on duty Tuesday; a duty runs 12:00 am to 12:00 am)
    'welfare warnings: Tuesday 8 am, A just finished, B on welfare duty' => function () use ($rs, $wfSetup) {
        [$A, $B, $mon, $tue, $wed] = $wfSetup();
        $by = array_column($rs->recommendDrivers('D', "$tue 08:00:00", "$tue 10:00:00")['ranked'], null, 'driver_id');
        assert_same(['JUST_FINISHED_WELFARE_DUTY'], array_column($by[$A]['warnings'], 'code'));
        assert_same('Just finished welfare duty at 12:00 am, 8 hours before this task', $by[$A]['warnings'][0]['text']);
        assert_same(['ON_WELFARE_DUTY'], array_column($by[$B]['warnings'], 'code'));
        assert_same('On welfare duty on ' . date('d M Y', strtotime($tue)), $by[$B]['warnings'][0]['text']);
    },
    'welfare warnings: Monday 10 pm to Tuesday 1 am, both on welfare duty and both stay in the list' => function () use ($rs, $wfSetup) {
        [$A, $B, $mon, $tue, $wed] = $wfSetup();
        $by = array_column($rs->recommendDrivers('D', "$mon 22:00:00", "$tue 01:00:00")['ranked'], null, 'driver_id');
        assert_true(isset($by[$A], $by[$B]), 'a warning never removes the driver');
        assert_same(['ON_WELFARE_DUTY'], array_column($by[$A]['warnings'], 'code'));
        assert_same(['ON_WELFARE_DUTY'], array_column($by[$B]['warnings'], 'code'));
    },
    'welfare warnings: Wednesday 8 am, A no warning, B just finished' => function () use ($rs, $wfSetup) {
        [$A, $B, $mon, $tue, $wed] = $wfSetup();
        $by = array_column($rs->recommendDrivers('D', "$wed 08:00:00", "$wed 10:00:00")['ranked'], null, 'driver_id');
        assert_same([], $by[$A]['warnings']);
        assert_same(['JUST_FINISHED_WELFARE_DUTY'], array_column($by[$B]['warnings'], 'code'));
    },
    'welfare warnings: both show when both are true, the score does not change, a replaced driver is not warned' => function () use ($rs, $wfSetup) {
        [$A, $B, $mon, $tue, $wed] = $wfSetup();
        Task::create(['task_source' => Task::WELFARE, 'vehicle_id' => 1, 'driver_id' => $A, 'start_datetime' => "$tue 00:00:00", 'end_datetime' => "$wed 00:00:00", 'status' => Task::APPROVED]);
        $with = array_column($rs->recommendDrivers('D', "$tue 08:00:00", "$tue 10:00:00")['ranked'], null, 'driver_id');
        assert_same(['ON_WELFARE_DUTY', 'JUST_FINISHED_WELFARE_DUTY'], array_column($with[$A]['warnings'], 'code'));
        Database::execute("UPDATE filter_rule SET is_active = 0 WHERE type = 'warning'");
        $without = array_column($rs->recommendDrivers('D', "$tue 08:00:00", "$tue 10:00:00")['ranked'], null, 'driver_id');
        assert_same($without[$A]['score'], $with[$A]['score'], 'the 50/30/20 score is the same with and without warnings');
        assert_same([], $without[$A]['warnings']);
        Database::execute("UPDATE filter_rule SET is_active = 1 WHERE type = 'warning'");
        Database::execute("UPDATE task SET driver_id = ? WHERE task_source = 'Welfare Duty' AND driver_id = ?", [16, $B]);   // replacement: B is no longer the driver on duty
        $after = array_column($rs->recommendDrivers('D', "$wed 08:00:00", "$wed 10:00:00")['ranked'], null, 'driver_id');
        assert_same([], $after[$B]['warnings'], 'the replaced driver has no warning');
    },
];
