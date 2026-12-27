<?php
// ============================================================
// includes/dashboard_roles.php  -  View Layer: the main component of each role's dashboard
//   AA / HOA  dashTimeline() (drivers by the hour), dashFleet() (one tile per vehicle)
//   HOA       dashPipeline() (where every request is)
//   HOD       dashDecision() (the request that lapses first), dashWeek()
//   Staff     dashTicket()   (the next trip and its approval steps)
//   Driver    dashNextTask() (the next task), dashWeek()
// ============================================================
require_once __DIR__ . '/dashboard_ui.php';

/** Where a task goes, in a few words: the destination, the internal task type or "Welfare duty". */
function dashTaskName(array $t): string
{
    if ($t['task_source'] === Task::REQUEST) { return (string)($t['destination'] ?: 'Request task'); }
    return taskTypeLabel($t);
}

/** Bar colour of a task: no driver yet, welfare duty, internal task or request task. */
function dashTaskTone(array $t): string
{
    if (empty($t['driver_id']) || $t['status'] === Task::WAITING) { return 'is-open'; }
    return [Task::WELFARE => 'is-welfare', Task::INTERNAL => 'is-internal'][$t['task_source']] ?? 'is-trip';
}

/** Puts tasks that overlap on separate lines. Returns [[task, line], ...] and the number of lines. */
function dashLanes(array $tasks): array
{
    $ends = []; $out = [];
    foreach ($tasks as $t) {
        $s = strtotime($t['start_datetime']); $line = 0;
        while (isset($ends[$line]) && $ends[$line] > $s) { $line++; }
        $ends[$line] = strtotime($t['end_datetime']);
        $out[] = [$t, $line];
    }
    return [$out, max(1, count($ends))];
}

/** The tasks of one day by the hour: one row per driver, with the tasks that have no driver on top. $drivers: active drivers. */
function dashTimeline(array $tasks, array $drivers, string $day): string
{
    $d0 = strtotime($day . ' 00:00:00'); $isToday = $day === date('Y-m-d');
    $from = 7; $to = 19;
    foreach ($tasks as $t) {                                   // welfare duty lasts all day, so it does not stretch the hours
        if ($t['task_source'] === Task::WELFARE) { continue; }
        $from = min($from, max(0, (int)floor((strtotime($t['start_datetime']) - $d0) / 3600)));
        $to = max($to, min(24, (int)ceil((strtotime($t['end_datetime']) - $d0) / 3600)));
    }
    $hours = $to - $from;
    $pos = fn(int $ts) => max(0, min(100, 100 * (($ts - $d0) / 3600 - $from) / $hours));
    $open = []; $rows = [];
    foreach ($tasks as $t) {
        if (dashTaskTone($t) === 'is-open') { $open[] = $t; } else { $rows[(int)$t['driver_id']][] = $t; }
    }
    $now = $isToday && time() >= $d0 + $from * 3600 && time() <= $d0 + $to * 3600 ? '<i class="rd-now" style="left:' . round($pos(time()), 2) . '%"></i>' : '';
    $row = function (string $name, array $list, string $cls = '') use ($pos, $now): string {
        [$placed, $lines] = dashLanes($list);
        $n = count($list);
        $h = '<div class="rd-name ' . $cls . '"><strong>' . h($name) . '</strong><small>' . $n . ($n === 1 ? ' task' : ' tasks') . '</small></div><div class="rd-track" style="height:' . ($lines * 42 + 10) . 'px">' . $now;
        foreach ($placed as [$t, $line]) {
            $l = $pos(strtotime($t['start_datetime'])); $w = max(3, $pos(strtotime($t['end_datetime'])) - $l);
            $time = $t['task_source'] === Task::WELFARE ? '24 h' : date('g:i a', strtotime($t['start_datetime'])) . ' - ' . date('g:i a', strtotime($t['end_datetime']));
            $h .= '<a data-grow class="rd-bar ' . dashTaskTone($t) . '" href="task.php?id=' . (int)$t['task_id'] . '" style="left:' . round(min($l, 97), 2) . '%;width:' . round($w, 2) . '%;top:' . ($line * 42 + 7) . 'px" title="'
                . h($time . ', ' . dashTaskName($t) . ($t['plate_no'] ? ', ' . $t['plate_no'] : '')) . '"><span>' . h(dashTaskName($t)) . '</span></a>';
        }
        return $h . '</div>';
    };
    $h = '<section class="dash-card rd-timeline"><h2><span><i class="fas fa-calendar-day"></i>Drivers by the hour</span><span class="rd-days">';
    foreach ([date('Y-m-d') => 'Today', date('Y-m-d', strtotime('+1 day')) => 'Tomorrow'] as $k => $label) {
        $h .= '<a href="?day=' . strtolower($label) . '"' . ($k === $day ? ' aria-current="true"' : '') . '>' . $label . '</a>';
    }
    $h .= '<a class="rd-all" href="schedule.php">Driver Schedule</a></span></h2>';
    if (!$tasks) { $h .= dashEmpty($isToday ? 'No task today.' : 'No task tomorrow.', 'mug-hot'); }
    else {
        $h .= '<div class="rd-scroll" tabindex="0" role="region" aria-label="Drivers by the hour"><div class="rd-grid" style="--rd-hours:' . $hours . '"><div class="rd-name"></div><div class="rd-hours">';
        for ($i = $from; $i < $to; $i++) { $h .= '<span>' . date('g a', $d0 + $i * 3600) . '</span>'; }
        $h .= '</div>';
        if ($open) { $h .= $row('No driver yet', $open, 'is-open'); }
        $names = array_column($drivers, 'name', 'driver_id');
        foreach ($rows as $id => $list) { $h .= $row(dashShortName($names[$id] ?? (string)$list[0]['driver_name']), $list); }
        $h .= '</div></div>';
        // on a narrow screen the hours scroll: start at the current time instead of 7 am
        $h .= '<script>(function(){var s=document.currentScript.previousElementSibling,n=s.querySelector(".rd-now");if(n){s.scrollLeft=n.offsetLeft-60;}})();</script>';
    }
    $free = array_filter($drivers, fn($d) => !isset($rows[(int)$d['driver_id']]));
    if ($free) {
        $h .= '<p class="rd-free"><strong>No task (' . count($free) . ')</strong> ';
        foreach ($free as $d) { $h .= '<span>' . h(dashShortName($d['name'])) . '</span> '; }
        $h .= '</p>';
    }
    return $h . '</section>';
}

/** One tile per vehicle: on a task now, free, under maintenance. Inactive vehicles are left out. */
function dashFleet(array $vehicles, array $todayTasks, string $classes): string
{
    $busy = [];
    foreach ($todayTasks as $t) {
        if ($t['vehicle_id'] && $t['task_source'] !== Task::WELFARE && $t['status'] === Task::APPROVED && strtotime($t['start_datetime']) <= time() && strtotime($t['end_datetime']) > time()) { $busy[(int)$t['vehicle_id']] = true; }
    }
    $icon = ['Car' => 'car-side', 'MPV' => 'van-shuttle', 'Van' => 'van-shuttle', 'Bus' => 'bus', 'Lorry' => 'truck'];
    $n = ['out' => 0, 'free' => 0, 'fix' => 0]; $tiles = '';
    usort($vehicles, fn($a, $b) => [array_search($a['type'], Vehicle::TYPES, true), $a['plate_no']] <=> [array_search($b['type'], Vehicle::TYPES, true), $b['plate_no']]);
    foreach ($vehicles as $v) {
        if ($v['status'] === Vehicle::INACTIVE) { continue; }
        $k = $v['status'] !== 'Active' ? 'fix' : (isset($busy[(int)$v['vehicle_id']]) ? 'out' : 'free');
        $n[$k]++;
        $tiles .= '<a class="rd-veh is-' . $k . '" href="view_vehicle.php?id=' . (int)$v['vehicle_id'] . '" title="' . h($v['plate_no'] . ', ' . $v['type']) . '" aria-label="' . h($v['plate_no'] . ', ' . $v['type']) . '"><i class="fas fa-' . ($icon[$v['type']] ?? 'car-side') . '"></i></a>';
    }
    return '<section class="dash-card ' . h($classes) . '"><h2><span><i class="fas fa-bus"></i>Fleet</span><a href="vehicles.php">Vehicle</a></h2><div class="rd-fleet">' . $tiles . '</div>'
         . '<ul class="rd-key"><li><i class="is-out"></i><span>On a task now</span> <b>' . $n['out'] . '</b></li><li><i class="is-free"></i><span>Free now</span> <b>' . $n['free'] . '</b></li><li><i class="is-fix"></i><span>Under Maintenance</span> <b>' . $n['fix'] . '</b></li></ul></section>';
}

/** Where every open request is, from RequestController::pipeline(). The column of the Head of Admin stands out. */
function dashPipeline(array $p): string
{
    $cols = [
        'head'     => ['Waiting for a head', 'vehicle_requests.php?status=Pending'],
        'driver'   => ['Waiting for driver assignment', 'assign_driver.php'],
        'hoa'      => ['Waiting for you', 'approvals.php'],
        'approved' => ['Approved, not yet departed', 'vehicle_requests.php?status=Approved'],
    ];
    $h = '<section class="dash-card"><h2><span><i class="fas fa-route"></i>Where every request is now</span><a href="vehicle_requests.php">All Request</a></h2><div class="rd-pipe">';
    foreach ($cols as $k => [$label, $href]) {
        $n = count($p[$k]);
        $h .= '<div class="rd-stage' . ($k === 'hoa' && $n ? ' is-mine' : '') . '"><b>' . $n . '</b><h3>' . $label . '</h3>';
        foreach (array_slice($p[$k], 0, 3) as $r) {
            $h .= '<a class="rd-slip" href="../staff/request.php?id=' . (int)$r['request_id'] . '"><strong>' . h($r['destination']) . '</strong>' . urgentBadge($r) . '<small>' . h(fmtDT($r['depart_datetime'])) . '</small>'
                . ($k === 'hoa' ? '<small>' . h($r['requester_name']) . '</small><small>' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . '</small><span class="btn btn-sm btn-primary mt-2">Review</span>' : '') . '</a>';
        }
        if (!$n) { $h .= '<p class="rd-none">No request here.</p>'; }
        if ($n > 3) { $h .= '<a class="rd-more" href="' . $href . '">+ ' . ($n - 3) . ' more</a>'; }
        $h .= '</div>';
    }
    return $h . '</div></section>';
}

/** Hours left before a request lapses. */
function dashHoursLeft(array $r): int
{
    return max(0, (int)floor((min(strtotime($r['date_submitted']) + (int)setting('LAPSE_HOURS') * 3600, strtotime($r['depart_datetime'])) - time()) / 3600));
}

/** Label and value pairs that fill the width of a card: [[label, value HTML], ...]. Empty values are left out. */
function dashFacts(array $facts): string
{
    $h = '';
    foreach ($facts as [$label, $value]) { if (trim(strip_tags($value)) !== '') { $h .= '<div><dt>' . h($label) . '</dt><dd>' . $value . '</dd></div>'; } }
    return $h === '' ? '' : '<dl class="rd-facts">' . $h . '</dl>';
}

/** The request that lapses first, large, with the decision buttons. $r: a request waiting for this head. */
function dashDecision(array $r, int $total, bool $wide = false): string
{
    $id = (int)$r['request_id']; $left = dashHoursLeft($r); $lapse = max(1, (int)setting('LAPSE_HOURS'));
    $c = 2 * M_PI * 57; $on = $c * min(1, $left / $lapse);
    return '<section class="dash-card rd-decide col-span-12' . ($wide ? '' : ' xl:col-span-8') . '"><h2><span><i class="fas fa-stamp"></i>Decide this first</span><small class="text-base-content/65">Waiting for my approval (' . $total . ')</small></h2>'
         . '<div class="rd-decide-body"><div class="rd-dial' . ($left <= 12 ? ' is-late' : '') . '"><svg viewBox="0 0 132 132" aria-hidden="true"><circle cx="66" cy="66" r="57"/><circle class="on" cx="66" cy="66" r="57" stroke-dasharray="' . round($on, 1) . ' ' . round($c, 1) . '"/></svg>'
         . '<div><b>' . $left . ' h</b><span>until it lapses</span></div></div>'
         . '<div class="min-w-0 grow"><h3>' . h($r['destination']) . urgentBadge($r) . '</h3>'
         . dashFacts([
               ['Requester', h($r['requester_name'])],
               ['Purpose', h($r['purpose'])],
               ['Period', h(fmtPeriod($r['depart_datetime'], $r['return_datetime']))],
               ['Vehicle', '<span>' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . '</span>'],
               ['Passengers', (string)(int)$r['no_of_passengers']],
               ['Pickup location', h($r['pickup_location_name'] ?? '')],
               ['Supporting letter', $r['document_path'] ? '<a class="link link-primary" target="_blank" rel="noopener" href="' . h(SITE_URL . '/ajax/get_document.php?id=' . $id) . '">Open the letter</a>' : 'None'],
               ['Submitted', h(fmtDT($r['date_submitted']))],
           ]) . '</div></div>'
         . '<form method="post" action="approvals.php" class="rd-actions"><input type="hidden" name="request_id" value="' . $id . '">'
         . '<button class="btn btn-primary" name="action" value="approve" type="submit"><i class="fas fa-check"></i>Approve</button>'
         . '<button class="btn btn-outline btn-error" name="action" value="reject" type="submit" data-reason="Give the reason for rejecting this request. The requester will be notified." data-reason-title="Reject request #' . $id . '?" data-reason-button="Reject"><i class="fas fa-xmark"></i>Reject</button>'
         . '<a class="btn btn-ghost" href="../staff/request.php?id=' . $id . '">Full details</a></form></section>';
}

/** Today and the next six days. $events: ['2026-12-28' => [[tone, text, href], ...]]. */
function dashWeek(string $title, array $events, string $link, string $linkText, string $note = ''): string
{
    $h = '<section class="dash-card mb-6"><h2><span><i class="fas fa-calendar-week"></i>' . h($title) . '</span><a href="' . h($link) . '">' . h($linkText) . '</a></h2><ol class="rd-week">';
    for ($i = 0; $i < 7; $i++) {
        $ts = strtotime("today +$i days"); $list = $events[date('Y-m-d', $ts)] ?? [];
        $h .= '<li class="' . ($i === 0 ? 'is-today' : '') . ($list ? '' : ' is-empty') . '"><div><span>' . date('D', $ts) . '</span><b>' . date('j', $ts) . '</b></div><div class="rd-events">';
        foreach (array_slice($list, 0, 3) as [$tone, $text, $href]) { $h .= '<a class="rd-event ' . $tone . '" href="' . h($href) . '" title="' . h($text) . '"><span>' . h($text) . '</span></a>'; }
        if (count($list) > 3) { $h .= '<a class="rd-more" href="' . h($link) . '">+ ' . (count($list) - 3) . ' more</a>'; }
        $h .= ($list ? '' : '<span class="rd-nil">No trip</span>') . '</div></li>';
    }
    return $h . '</ol>' . ($note !== '' ? '<p class="mt-3 text-xs text-base-content/70">' . h($note) . '</p>' : '') . '</section>';
}

/** Adds an event to every day (of the next seven) between two times. */
function dashWeekAdd(array &$events, string $start, string $end, array $event): void
{
    $last = strtotime($end) - 1;
    for ($i = 0; $i < 7; $i++) {
        $d = strtotime("today +$i days");
        if (strtotime($start) < $d + 86400 && $last >= $d) { $events[date('Y-m-d', $d)][] = $event; }
    }
}

/** The steps of a request as short bars: done, now, to come. */
function dashMiniSteps(array $r): string
{
    [$steps, $at] = dashStepList($r);
    $h = '<span class="rd-mini" aria-hidden="true">';
    foreach ($steps as $i => $_) { $h .= '<i class="' . ($i <= $at ? 'done' : ($i === $at + 1 ? 'now' : '')) . '"></i>'; }
    return $h . '</span>';
}

/** The next trip of the user as a ticket: the date, the destination, the car and every approval step with its date. */
function dashTicket(array $r): string
{
    $s = strtotime($r['depart_datetime']);
    [$steps, $at] = dashStepList($r);
    $when = [Request::PENDING => $r['date_submitted']];
    foreach ($r['history'] as $x) { if ($x['old_status'] !== $x['new_status']) { $when[$x['new_status']] = $x['changed_at']; } }
    $names = [Request::PENDING => 'Submitted', Request::APPROVED_BY_HOD => 'Approved by HoD', Request::DRIVER_ASSIGNED => 'Driver Assigned', Request::APPROVED => 'Approved'];
    $car = [];
    if ($r['status'] === Request::APPROVED) {
        foreach ($r['tasks'] as $t) { if ($t['plate_no'] || $t['vendor_plate_no']) { $car[$t['plate_no'] ?: $t['vendor_plate_no']] = $t['driver_name'] ?: $t['vendor_driver_name']; } }
    }
    $h = '<a class="rd-ticket mb-6" href="' . SITE_URL . '/staff/request.php?id=' . (int)$r['request_id'] . '"><div class="rd-stub"><span>' . date('l', $s) . '</span><b>' . date('j', $s) . '</b><span>' . date('F Y', $s) . '</span><strong>' . date('g:i a', $s) . '</strong></div>'
       . '<div class="rd-ticket-body"><div class="rd-ticket-top"><div class="min-w-0"><small>' . ($r['status'] === Request::APPROVED ? 'My next trip' : 'My next trip, not approved yet') . '</small><h2>' . h($r['destination']) . '</h2><p>' . h(fmtPeriod($r['depart_datetime'], $r['return_datetime'])) . '</p>';
    $h .= '</div><div class="rd-plates">';
    foreach (array_slice(array_keys($car), 0, 4) as $p) { $h .= plate((string)$p); }
    $h .= '</div></div>' . dashFacts([
        ['Vehicle', '<span>' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . '</span>'],
        ['Driver', count($car) === 1 ? h((string)reset($car)) : ''],
        ['Pickup location', h($r['pickup_location_name'] ?? '')],
        ['Passengers', (string)(int)$r['no_of_passengers']],
        ['Purpose', h($r['purpose'])],
    ]) . '<ol class="rd-steps">';
    foreach ($steps as $i => $k) {
        $h .= '<li class="' . ($i <= $at ? 'done' : ($i === $at + 1 ? 'now' : '')) . '"><strong>' . $names[$k] . '</strong><small>' . ($i <= $at && isset($when[$k]) ? h(date('d M Y', strtotime($when[$k]))) : ($i === $at + 1 ? 'Waiting' : '')) . '</small></li>';
    }
    return $h . '</ol></div></a>';
}

/** The next task of a driver, large: when, from where to where, which vehicle. */
function dashNextTask(array $t): string
{
    $s = strtotime($t['start_datetime']); $mins = intdiv($s - time(), 60); $welfare = $t['task_source'] === Task::WELFARE;
    $in = $mins <= 0 ? 'In progress now' : ($mins < 60 ? 'In ' . $mins . ' min' : ($mins < 2880 ? 'In ' . intdiv($mins, 60) . ' h ' . ($mins % 60) . ' min' : 'In ' . (int)((strtotime(date('Y-m-d', $s)) - strtotime('today')) / 86400) . ' days'));
    $stops = [];
    if ($t['task_source'] === Task::REQUEST) {
        $stops = [[(string)$t['pickup_location_name'], 'Pickup location'], [(string)$t['destination'], 'Destination']];
        if ($t['trip_type'] === 'Return') { $stops = [[(string)$t['destination'], 'Pickup location'], [(string)$t['pickup_location_name'], 'Destination']]; }
    } elseif (!$welfare) {
        $stops = [[(string)$t['waiting_point'], 'Waiting point'], [(string)$t['locations'], 'Location']];
    }
    $h = '<section class="dash-card rd-next col-span-12 xl:col-span-7"><h2><span><i class="fas fa-route"></i>My next task</span>' . plate($t['plate_no']) . '</h2>'
       . '<div class="rd-next-body"><div><p class="rd-in">' . $in . '</p><p class="rd-time">' . ($welfare ? '24 h' : date('g:i a', $s)) . '</p><p class="rd-date">' . h(date('l, j F Y', $s)) . '</p><p class="rd-kind">' . h(taskTypeLabel($t)) . '</p>';
    $h .= '<a class="btn btn-primary mt-4" href="task.php?id=' . (int)$t['task_id'] . '">View task</a></div><div class="rd-next-side">';
    $stops = array_filter($stops, fn($x) => trim($x[0]) !== '');
    if ($stops) {
        $h .= '<ol class="rd-route">';
        foreach ($stops as [$name, $label]) { $h .= '<li><small>' . $label . '</small><strong>' . h($name) . '</strong></li>'; }
        $h .= '</ol>';
    }
    $own = $t['task_source'] === Task::REQUEST;
    $officer = $own ? (string)$t['officer_name'] : (string)$t['internal_officer_name'];
    $phone = $own ? (string)$t['officer_phone'] : (string)$t['internal_officer_phone'];
    $h .= dashFacts([
        ['Purpose', h($own ? (string)$t['purpose'] : (string)$t['description'])],
        ['Passengers', $t['no_of_passengers'] ? (string)(int)$t['no_of_passengers'] : ''],
        ['Officer', h($officer) . ($phone !== '' ? '<a class="link link-primary block" href="tel:' . h((string)preg_replace('/[^0-9+]/', '', $phone)) . '">' . h($phone) . '</a>' : '')],
        ['Ends', h(fmtDT($t['end_datetime']))],
    ]);
    return $h . '</div></div></section>';
}
