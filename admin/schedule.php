<?php
// ============================================================
// admin/schedule.php  -  View Layer: ScheduleUI (SDD_CLASS_109) displayCalendar() - UC010 View Driver Schedule (replaces the monthly driver schedule spreadsheet)
//   Week (default): every driver for the current week - request tasks, internal tasks and welfare duty with the vehicle
//   Day: hourly timeline (08:00 - 00:00 by default, with a toggle to reveal 00:00 - 08:00 early hours)
//   A1 Month: the whole month      Filter by date, driver or vehicle      Select a task -> task details
//   Needs replacement: approved tasks whose driver has an approved schedule change or is inactive (UC008)
// ============================================================
$current_page = 'schedule.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$view = in_array($_GET['view'] ?? '', ['day', 'month', 'replace'], true) ? $_GET['view'] : 'week';
$date = isValidDate((string)($_GET['date'] ?? '')) ? $_GET['date'] : date('Y-m-d');
$fDriver = (int)($_GET['driver_id'] ?? 0);
$fVehicle = (int)($_GET['vehicle_id'] ?? 0);
if ($view === 'month') {
    $from = date('Y-m-01', strtotime($date));
    $to = date('Y-m-d', strtotime("$from +1 month"));
} elseif ($view === 'day') {
    $from = $date;
    $to = date('Y-m-d', strtotime("$date +1 day"));
} else {
    $from = weekMonday($date);
    $to = date('Y-m-d', strtotime("$from +7 days"));
}

$report = new ReportController();
$tasks = $report->getSchedule($from, $to, ['driver_id' => $fDriver, 'vehicle_id' => $fVehicle]);
$replace = (new AssignmentController())->listWaiting('Replacement');
$drivers = $report->driverList();
$vehicles = (new VehicleController())->listVehicles();
$qs = fn(array $o = []) => '?' . http_build_query(array_filter(array_merge(['view' => $view, 'date' => $date, 'driver_id' => $fDriver ?: '', 'vehicle_id' => $fVehicle ?: ''], $o), fn($x) => $x !== '' && $x !== null));
$colour = fn(array $t) => match ($t['task_source']) {
    'Welfare Duty' => 'border-s-warning bg-warning/10',
    'Internal'     => 'border-s-info bg-info/10',
    default        => 'border-s-primary bg-primary/10',
};
$pillColour = fn(array $t) => match ($t['task_source']) {
    'Welfare Duty' => 'bg-warning/20 text-base-content',
    'Internal'     => 'bg-info/20 text-base-content',
    default        => 'bg-primary/15 text-primary',
};
$initials = function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) { $out .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $out ?: '?';
};
$timeRange = function (array $t): string {
    if ($t['task_source'] === Task::WELFARE) { return '24 h'; }
    $s = date('H:i', strtotime($t['start_datetime']));
    $e = !empty($t['end_datetime']) ? date('H:i', strtotime($t['end_datetime'])) : '';
    return ($e && $e !== $s) ? "$s – $e" : $s;
};
$chip = function (array $t) use ($colour, $pillColour, $timeRange) {
    $pending = $t['status'] === 'Driver Assigned' || $t['status'] === 'Waiting for Driver';
    $dest = (string)($t['destination'] ?? $t['description'] ?? '');
    return '<a href="task.php?id=' . (int)$t['task_id'] . '" class="mb-2 last:mb-0 block rounded-lg border border-base-300 border-s-4 p-2 text-xs leading-snug transition hover:shadow-sm ' . $colour($t) . ($pending ? ' border-dashed opacity-85' : '') . '" title="' . h(taskTypeLabel($t) . ' (' . $timeRange($t) . ')' . ($dest ? ' · ' . $dest : '')) . '">'
         . '<div class="flex flex-wrap items-center justify-between gap-1">'
         . '<span class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-semibold tabular-nums ' . $pillColour($t) . '"><i class="far fa-clock text-[10px]" aria-hidden="true"></i>' . h($timeRange($t)) . '</span>'
         . ($pending ? '<span class="badge badge-xs badge-warning badge-soft">Pending</span>' : '')
         . '</div>'
         . '<div class="mt-1.5 font-semibold text-base-content">' . h(taskTypeLabel($t)) . '</div>'
         . ($dest !== '' ? '<div class="mt-0.5 line-clamp-2 text-[11px] text-base-content/70">' . h(mb_strimwidth($dest, 0, 56, '…')) . '</div>' : '')
         . (!empty($t['plate_no']) ? '<div class="mt-1.5"><span class="inline-block rounded border border-base-300 bg-base-100 px-1.5 py-0.5 font-mono text-[11px] font-medium">' . h($t['plate_no']) . '</span></div>' : '')
         . '</a>';
};

adminPageStart('Driver Schedule');
pageHeader('Driver Schedule', 'calendar-days', 'Request tasks, internal tasks and welfare duty of every driver, with the vehicle of each task.');
echo tabsNav(['week' => 'Week', 'day' => 'Day', 'month' => 'Month', 'replace' => 'Needs replacement'], $view, fn($k) => $qs(['view' => $k]), ['replace' => count($replace)]);

if ($view === 'replace'):
?>
<p class="mb-3 text-sm text-base-content/65">The driver of these approved tasks has an approved schedule change on that date, asked to be removed, or is no longer active. Replace the driver; the Head of Admin approves the replacement.</p>
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Date and time</th><th>Task</th><th>Vehicle</th><th>Driver</th><th>Why</th><th></th></tr></thead><tbody>
<?php foreach ($replace as $t): ?>
<tr><?= taskRowCells($t) ?><td><?= h($t['driver_name']) ?></td><td class="text-sm"><?= $t['driver_status'] !== 'Active' ? 'The driver account is inactive.' : 'Schedule change: ' . h($t['change_reason']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-primary" href="replace_driver.php?task=<?= (int)$t['task_id'] ?>">Replace Driver</a></td></tr>
<?php endforeach; ?>
<?php if (!$replace): ?><?= emptyRow(6, 'No task needs a new driver.') ?><?php endif; ?>
</tbody></table></div></div>
<?php else:
    $prevStep = $view === 'month' ? "$from -1 month" : ($view === 'day' ? "$date -1 day" : "$from -7 days");
    $nextStep = $view === 'month' ? "$from +1 month" : ($view === 'day' ? "$date +1 day" : "$from +7 days");
?>
<form method="get" class="mb-4 flex flex-wrap items-end gap-2">
    <input type="hidden" name="view" value="<?= h($view) ?>">
    <a class="btn btn-sm btn-outline" href="<?= h($qs(['date' => date('Y-m-d', strtotime($prevStep))])) ?>" aria-label="Previous"><i class="fas fa-chevron-left"></i></a>
    <div><label class="mb-1 block text-xs font-medium" for="date">Date</label><input type="date" class="input input-sm" id="date" name="date" value="<?= h($date) ?>"></div>
    <a class="btn btn-sm btn-outline" href="<?= h($qs(['date' => date('Y-m-d', strtotime($nextStep))])) ?>" aria-label="Next"><i class="fas fa-chevron-right"></i></a>
    <div><label class="mb-1 block text-xs font-medium" for="driver_id">Driver</label><select class="select select-sm" id="driver_id" name="driver_id"><option value="">All drivers</option>
        <?php foreach ($drivers as $d): ?><option value="<?= (int)$d['driver_id'] ?>" <?= $fDriver === (int)$d['driver_id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="mb-1 block text-xs font-medium" for="vehicle_id">Vehicle</label><select class="select select-sm" id="vehicle_id" name="vehicle_id"><option value="">All vehicles</option>
        <?php foreach ($vehicles as $v): ?><option value="<?= (int)$v['vehicle_id'] ?>" <?= $fVehicle === (int)$v['vehicle_id'] ? 'selected' : '' ?>><?= h($v['plate_no'] . ' (' . $v['type'] . ')') ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-filter"></i>Filter</button><a class="btn btn-sm btn-ghost" href="?view=<?= h($view) ?>">Today</a>
</form>
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm font-semibold">
        <?= $view === 'day' ? h(date('l, d M Y', strtotime($date))) : h(date('d M Y', strtotime($from))) . ' - ' . h(date('d M Y', strtotime("$to -1 day"))) ?>
        <span class="ms-3 text-xs font-normal"><span class="me-1 inline-block size-2.5 rounded-sm bg-primary"></span>Request task <span class="ms-2 me-1 inline-block size-2.5 rounded-sm bg-info"></span>Internal task <span class="ms-2 me-1 inline-block size-2.5 rounded-sm bg-warning"></span>Welfare duty &middot; dashed = waiting for approval</span>
    </p>
    <?php if ($view === 'day'):
        $earlyCount = 0;
        $dayStartTs = strtotime("$date 00:00:00");
        $eightAmTs  = strtotime("$date 08:00:00");
        foreach ($tasks as $t) {
            if ($t['task_source'] === Task::WELFARE) { continue; }
            $ts = strtotime($t['start_datetime']);
            $te = !empty($t['end_datetime']) ? strtotime($t['end_datetime']) : $ts;
            if ($ts < $eightAmTs && $te > $dayStartTs) { $earlyCount++; }
        }
    ?>
    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-base-300 bg-base-100 px-3 py-1.5 text-xs font-medium shadow-xs">
        <input type="checkbox" class="toggle toggle-xs toggle-primary" id="earlyHoursToggle">
        <span>Show 12:00 AM – 08:00 AM</span>
        <?php if ($earlyCount > 0): ?><span class="badge badge-xs badge-warning"><?= $earlyCount ?></span><?php endif; ?>
    </label>
    <?php endif; ?>
</div>

<?php if (!$tasks): ?><div class="dash-empty"><i class="fas fa-inbox"></i>No record is found.</div><?php endif; ?>

<?php if ($tasks && $view === 'week'):
    $byDriver = [];
    foreach ($tasks as $t) { $byDriver[$t['driver_id'] ? (int)$t['driver_id'] : 0][substr($t['start_datetime'], 0, 10)][] = $t; }
    $names = array_column($drivers, 'name', 'driver_id');
    uksort($byDriver, fn($a, $b) => strcmp($names[$a] ?? 'zzz', $names[$b] ?? 'zzz'));
?>
<div class="card border border-base-300 bg-base-100 shadow-sm"><div class="overflow-x-auto"><table class="table table-sm table-fixed min-w-[1040px]">
<thead><tr><th class="w-48">Driver</th><?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("$from +$i day")); $isToday = $d === date('Y-m-d'); ?>
    <th class="<?= $isToday ? 'bg-primary/10' : '' ?>">
        <a class="flex items-center justify-between gap-1 hover:text-primary" href="<?= h($qs(['view' => 'day', 'date' => $d])) ?>" title="View hourly timeline">
            <span><?= h(date('D d M', strtotime($d))) ?></span>
            <?php if ($isToday): ?><span class="badge badge-xs badge-primary">Today</span><?php endif; ?>
        </a>
    </th>
<?php endfor; ?></tr></thead><tbody>
<?php foreach ($byDriver as $did => $days):
    $totalDriverTasks = array_sum(array_map('count', $days));
    $dName = $did ? ($names[$did] ?? '-') : 'Waiting for driver';
?>
<tr class="align-top">
    <td class="py-3">
        <?php if ($did): ?>
        <div class="flex items-start gap-2.5">
            <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/15 text-[11px] font-bold text-primary"><?= h($initials($dName)) ?></span>
            <div class="min-w-0">
                <div class="font-semibold leading-snug"><?= h($dName) ?></div>
                <div class="mt-0.5 text-[11px] text-base-content/60"><?= $totalDriverTasks ?> task(s)</div>
            </div>
        </div>
        <?php else: ?>
        <span class="font-semibold text-warning">Waiting for driver</span>
        <?php endif; ?>
    </td>
<?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("$from +$i day")); ?>
    <td class="border-s border-base-200 p-2 <?= $d === date('Y-m-d') ? 'bg-primary/5' : '' ?>"><?php foreach ($days[$d] ?? [] as $t) { echo $chip($t); } ?></td>
<?php endfor; ?>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>

<?php elseif ($tasks && $view === 'day'):
    $byDriver = [];
    foreach ($tasks as $t) { $byDriver[$t['driver_id'] ? (int)$t['driver_id'] : 0][] = $t; }
    $names = array_column($drivers, 'name', 'driver_id');
    uksort($byDriver, fn($a, $b) => strcmp($names[$a] ?? 'zzz', $names[$b] ?? 'zzz'));
    $dayStart = strtotime("$date 00:00:00");
    $dayEnd   = strtotime("$date 23:59:59");
    $timelineItems = [];
    foreach ($byDriver as $did => $list) {
        $dName = $did ? ($names[$did] ?? '-') : 'Waiting for driver';
        $bars = [];
        foreach ($list as $t) {
            $is24h = $t['task_source'] === Task::WELFARE;
            $ts = $is24h ? $dayStart : max($dayStart, strtotime($t['start_datetime']));
            $te = $is24h ? $dayEnd + 1 : min($dayEnd + 1, !empty($t['end_datetime']) ? strtotime($t['end_datetime']) : $ts + 3600);
            if ($te <= $ts) { $te = min($dayEnd + 1, $ts + 1800); }
            $bars[] = [
                'id'     => (int)$t['task_id'],
                'startM' => (int)floor(($ts - $dayStart) / 60),
                'endM'   => (int)ceil(($te - $dayStart) / 60),
                'is24h'  => $is24h,
                'time'   => $timeRange($t),
                'label'  => taskTypeLabel($t),
                'plate'  => (string)($t['plate_no'] ?? ''),
                'dest'   => (string)($t['destination'] ?? $t['description'] ?? ''),
                'source' => (string)$t['task_source'],
                'pending'=> ($t['status'] === 'Driver Assigned' || $t['status'] === 'Waiting for Driver'),
            ];
        }
        $timelineItems[] = ['did' => $did, 'name' => $dName, 'initials' => $did ? $initials($dName) : '?', 'bars' => $bars];
    }
?>
<div class="card border border-base-300 bg-base-100 shadow-sm">
    <div class="overflow-x-auto p-4">
        <div class="min-w-[820px]">
            <div id="tlHeader" class="mb-2 grid grid-cols-[190px_1fr] items-center gap-3 border-b border-base-300 pb-2 text-xs font-semibold text-base-content/65"></div>
            <div id="tlBody" class="divide-y divide-base-200"></div>
        </div>
    </div>
</div>
<script>
(function () {
    var rows = <?= json_encode($timelineItems, JSON_UNESCAPED_UNICODE) ?>;
    var toggle = document.getElementById('earlyHoursToggle');
    var hdr = document.getElementById('tlHeader');
    var body = document.getElementById('tlBody');
    var t = window.uisT || function (s) { return s; };

    function barCls(src, pending) {
        var base = src === 'Welfare Duty' ? 'border-s-warning bg-warning/15' : (src === 'Internal' ? 'border-s-info bg-info/15' : 'border-s-primary bg-primary/15');
        return 'absolute top-1.5 bottom-1.5 flex flex-col justify-center overflow-hidden rounded-lg border border-base-300 border-s-4 px-2 py-1 text-xs transition hover:shadow-sm ' + base + (pending ? ' border-dashed opacity-85' : '');
    }

    function render() {
        var showEarly = toggle && toggle.checked;
        var startH = showEarly ? 0 : 8;
        var endH = 24;
        var startMin = startH * 60;
        var totalMin = (endH - startH) * 60;

        var ticks = '';
        for (var h = startH; h <= endH; h += 2) {
            var pct = ((h - startH) / (endH - startH)) * 100;
            var label = (h === 24 ? '00:00' : String(h).padStart(2, '0') + ':00');
            var align = h === startH ? 'translate-x-0' : (h === endH ? '-translate-x-full' : '-translate-x-1/2');
            ticks += '<span class="absolute ' + align + ' tabular-nums" style="left:' + pct + '%">' + label + '</span>';
        }
        hdr.innerHTML = '<div>' + t('Driver') + '</div><div class="relative h-5">' + ticks + '</div>';

        body.innerHTML = '';
        rows.forEach(function (r) {
            var tr = document.createElement('div');
            tr.className = 'grid grid-cols-[190px_1fr] items-center gap-3 py-2.5';

            var leftCol = document.createElement('div');
            leftCol.className = 'flex items-center gap-2 min-w-0';
            var av = document.createElement('span');
            av.className = 'inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ' + (r.did ? 'bg-primary/15 text-primary' : 'bg-warning/20 text-warning');
            av.textContent = r.initials;
            var nm = document.createElement('span');
            nm.className = 'truncate text-xs font-semibold' + (r.did ? '' : ' text-warning');
            nm.textContent = r.did ? r.name : t('Waiting for driver');
            leftCol.appendChild(av); leftCol.appendChild(nm);

            var track = document.createElement('div');
            track.className = 'relative h-14 rounded-lg bg-base-200/50 overflow-hidden';

            if (showEarly) {
                var earlyShade = document.createElement('div');
                earlyShade.className = 'absolute inset-y-0 left-0 bg-base-300/35 border-e border-dashed border-base-300';
                earlyShade.style.width = ((8 / 24) * 100) + '%';
                track.appendChild(earlyShade);
            }

            for (var h = startH; h <= endH; h += 2) {
                var line = document.createElement('div');
                line.className = 'absolute inset-y-0 border-s border-base-300/50';
                line.style.left = (((h - startH) / (endH - startH)) * 100) + '%';
                track.appendChild(line);
            }

            var shown = 0;
            r.bars.forEach(function (b) {
                var sM = Math.max(startMin, b.startM);
                var eM = Math.min(endH * 60, b.endM);
                if (eM <= sM) { return; }
                shown++;
                var a = document.createElement('a');
                a.href = 'task.php?id=' + b.id;
                a.className = barCls(b.source, b.pending);
                a.style.left = (((sM - startMin) / totalMin) * 100) + '%';
                a.style.width = Math.max(5, ((eM - sM) / totalMin) * 100) + '%';
                a.title = b.label + ' (' + b.time + ')' + (b.plate ? ' · ' + b.plate : '') + (b.dest ? ' · ' + b.dest : '');

                var row1 = document.createElement('div');
                row1.className = 'flex items-center gap-1.5 truncate font-semibold';
                row1.textContent = b.time + ' · ' + b.label;
                var row2 = document.createElement('div');
                row2.className = 'truncate text-[11px] text-base-content/70';
                row2.textContent = [b.plate, b.dest].filter(Boolean).join(' · ');
                a.appendChild(row1);
                if (row2.textContent) { a.appendChild(row2); }
                track.appendChild(a);
            });

            if (shown === 0) {
                var emptyMsg = document.createElement('span');
                emptyMsg.className = 'flex h-full items-center px-3 text-xs text-base-content/50';
                emptyMsg.textContent = t('No task in this time range');
                track.appendChild(emptyMsg);
            }

            tr.appendChild(leftCol);
            tr.appendChild(track);
            body.appendChild(tr);
        });
    }

    if (toggle) { toggle.addEventListener('change', render); }
    render();
})();
</script>

<?php elseif ($tasks): ?>
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Date and time</th><th>Task</th><th>Vehicle</th><th>Driver</th><th>Destination</th><th>Status</th></tr></thead><tbody>
<?php $last = ''; foreach ($tasks as $t): $d = substr($t['start_datetime'], 0, 10); if ($d !== $last): $last = $d; ?>
<tr class="bg-base-200"><td colspan="6" class="font-semibold"><?= h(date('l, d M Y', strtotime($d))) ?></td></tr><?php endif; ?>
<tr class="cursor-pointer hover:bg-base-200/60" onclick="location.href='task.php?id=<?= (int)$t['task_id'] ?>'"><?= taskRowCells($t) ?><td><?= h($t['driver_name'] ?? '-') ?></td><td><?= h($t['destination'] ?? $t['description'] ?? '') ?></td><td><?= taskStatusBadge($t['status']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>
<?php adminPageEnd(); ?>
