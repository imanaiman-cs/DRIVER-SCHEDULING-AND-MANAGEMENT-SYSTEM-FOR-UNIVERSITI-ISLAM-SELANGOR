<?php
// ============================================================
// admin/schedule.php  -  View Layer: ScheduleUI (SDD_CLASS_109) displayCalendar() - UC010 View Driver Schedule
//   Schedule (default): Interactive Date × Time (08:00–00:00) starting today, with in-schedule 00:00–08:00 toggle & hover task popover
//   Day: Single-day focus on the same interactive Date × Time timeline
//   Month: Full month list      Needs replacement: approved tasks needing driver replacement (UC008)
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
    $from = $date;
    $to = date('Y-m-d', strtotime("$date +7 days"));
}

$report = new ReportController();
$tasks = $report->getSchedule($from, $to, ['driver_id' => $fDriver, 'vehicle_id' => $fVehicle]);
$replace = (new AssignmentController())->listWaiting('Replacement');
$drivers = $report->driverList();
$vehicles = (new VehicleController())->listVehicles();
$driverNames = array_column($drivers, 'name', 'driver_id');
$qs = fn(array $o = []) => '?' . http_build_query(array_filter(array_merge(['view' => $view, 'date' => $date, 'driver_id' => $fDriver ?: '', 'vehicle_id' => $fVehicle ?: ''], $o), fn($x) => $x !== '' && $x !== null));

$isPending = fn(array $t) => $t['status'] === 'Driver Assigned' || $t['status'] === 'Waiting for Driver';
$timeRange = function (array $t): string {
    if ($t['task_source'] === Task::WELFARE) { return '24 h'; }
    $s = date('H:i', strtotime($t['start_datetime']));
    $e = !empty($t['end_datetime']) ? date('H:i', strtotime($t['end_datetime'])) : '';
    return ($e && $e !== $s) ? "$s – $e" : $s;
};

adminPageStart('Driver Schedule');
pageHeader('Driver Schedule', 'calendar-days', 'Request tasks, internal tasks and welfare duty by date and time. Hover any task for driver and trip details.');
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
    <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-filter"></i>Filter</button>
    <a class="btn btn-sm btn-ghost" href="?view=<?= h($view) ?>">Today</a>
</form>

<div class="sch">
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm font-semibold">
        <?= $view === 'day' ? h(date('l, d M Y', strtotime($date))) : h(date('d M Y', strtotime($from))) . ' – ' . h(date('d M Y', strtotime("$to -1 day"))) ?>
    </p>
    <?php if ($view !== 'month'): ?>
    <div class="sch-legend" id="typeFilters">
        <button type="button" class="sch-type-btn" data-type="req" aria-pressed="true"><span class="sch-dot" style="background:var(--sch-req)"></span>Request task</button>
        <button type="button" class="sch-type-btn" data-type="int" aria-pressed="true"><span class="sch-dot" style="background:var(--sch-int)"></span>Internal task</button>
        <button type="button" class="sch-type-btn" data-type="wel" aria-pressed="true"><span class="sch-dot" style="background:var(--sch-wel)"></span>Welfare duty</button>
        <span class="text-xs text-base-content/60 ms-1">Dashed = waiting for approval</span>
    </div>
    <?php endif; ?>
</div>

<?php if ($view === 'week' || $view === 'day'):
    $numDays = $view === 'day' ? 1 : 7;
    $byDate = [];
    foreach ($tasks as $t) {
        $d = substr($t['start_datetime'], 0, 10);
        $byDate[$d][] = $t;
    }
    $todayStr = date('Y-m-d');
    $earlyCount = 0;
    $rows = [];
    for ($i = 0; $i < $numDays; $i++) {
        $d = date('Y-m-d', strtotime("$from +$i day"));
        $dayStart = strtotime("$d 00:00:00");
        $dayEnd   = strtotime("$d 23:59:59");
        $eightAm  = strtotime("$d 08:00:00");
        $bars = [];
        foreach ($byDate[$d] ?? [] as $t) {
            $is24h = $t['task_source'] === Task::WELFARE;
            $ts = $is24h ? $dayStart : max($dayStart, strtotime($t['start_datetime']));
            $te = $is24h ? $dayEnd + 1 : min($dayEnd + 1, !empty($t['end_datetime']) ? strtotime($t['end_datetime']) : $ts + 3600);
            if ($te <= $ts) { $te = min($dayEnd + 1, $ts + 1800); }
            if (!$is24h && $ts < $eightAm && $te > $dayStart) { $earlyCount++; }
            $did = (int)($t['driver_id'] ?? 0);
            $dName = $did ? (string)($t['driver_name'] ?? $driverNames[$did] ?? '-') : 'Waiting for driver';
            $type = match ($t['task_source']) { 'Welfare Duty' => 'wel', 'Internal' => 'int', default => 'req' };
            $bars[] = [
                'id'      => (int)$t['task_id'],
                'startM'  => (int)floor(($ts - $dayStart) / 60),
                'endM'    => (int)ceil(($te - $dayStart) / 60),
                'is24h'   => $is24h,
                'time'    => $timeRange($t),
                'label'   => taskTypeLabel($t),
                'driver'  => $dName,
                'plate'   => (string)($t['plate_no'] ?? ''),
                'dest'    => (string)($t['destination'] ?? $t['description'] ?? ''),
                'status'  => (string)($t['status'] ?? ''),
                'type'    => $type,
                'pending' => $isPending($t),
            ];
        }
        $rows[] = [
            'date'    => $d,
            'day'     => date('d', strtotime($d)),
            'dow'     => date('D', strtotime($d)),
            'mon'     => date('M Y', strtotime($d)),
            'isToday' => $d === $todayStr,
            'dayUrl'  => $qs(['view' => 'day', 'date' => $d]),
            'bars'    => $bars,
        ];
    }
?>
<div class="sch-board">
    <div class="sch-scroll">
        <div class="sch-tl" id="schTimeline">
            <div class="sch-head">
                <div class="sch-head-date">
                    <span>Date</span>
                    <button type="button" class="sch-early-btn" id="earlyToggle" aria-pressed="false" title="Toggle 00:00 – 08:00">
                        <i class="fas fa-chevron-left text-[9px]" id="earlyIcon"></i>
                        <span>00–08</span>
                        <?php if ($earlyCount > 0): ?><span class="badge badge-xs badge-warning"><?= $earlyCount ?></span><?php endif; ?>
                    </button>
                </div>
                <div class="sch-axis">
                    <div class="sch-ticks" id="schTicks"></div>
                </div>
            </div>
            <div id="schBody"></div>
        </div>
    </div>
</div>

<!-- Interactive Hover Popover -->
<div class="sch-pop" id="schPop" role="tooltip" aria-hidden="true">
    <div class="sch-pop-head">
        <span class="sch-pop-badge" id="popBadge"></span>
        <span class="badge badge-xs" id="popStatus"></span>
    </div>
    <div class="sch-pop-title" id="popTitle"></div>
    <div class="sch-pop-meta">
        <div class="sch-pop-row"><i class="far fa-clock"></i><span id="popTime"></span></div>
        <div class="sch-pop-row"><i class="fas fa-user"></i><span id="popDriver"></span></div>
        <div class="sch-pop-row" id="popPlateRow"><i class="fas fa-car-side"></i><span class="plate" id="popPlate"></span></div>
        <div class="sch-pop-row" id="popDestRow"><i class="fas fa-location-dot"></i><span id="popDest"></span></div>
    </div>
</div>

<script>
(function () {
    var rows = <?= json_encode($rows, JSON_UNESCAPED_UNICODE) ?>;
    var showEarly = false;
    var activeTypes = { req: true, int: true, wel: true };

    var earlyBtn = document.getElementById('earlyToggle');
    var earlyIcon = document.getElementById('earlyIcon');
    var ticksEl = document.getElementById('schTicks');
    var bodyEl = document.getElementById('schBody');
    var pop = document.getElementById('schPop');
    var t = window.uisT || function (s) { return s; };

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined) { e.textContent = text; }
        return e;
    }

    function showPop(bar, anchor) {
        var colMap = { req: 'var(--sch-req)', int: 'var(--sch-int)', wel: 'var(--sch-wel)' };
        var typeName = { req: t('Request task'), int: t('Internal task'), wel: t('Welfare duty') };
        var badge = document.getElementById('popBadge');
        badge.style.setProperty('--tc', colMap[bar.type] || colMap.req);
        badge.textContent = typeName[bar.type] || '';

        var st = document.getElementById('popStatus');
        st.textContent = t(bar.status || (bar.pending ? 'Pending' : 'Approved'));
        st.className = 'badge badge-xs ' + (bar.pending ? 'badge-warning' : 'badge-success badge-soft');

        document.getElementById('popTitle').textContent = bar.label;
        document.getElementById('popTime').textContent = bar.time;
        document.getElementById('popDriver').textContent = bar.driver;

        var plateRow = document.getElementById('popPlateRow');
        if (bar.plate) { plateRow.style.display = ''; document.getElementById('popPlate').textContent = bar.plate; }
        else { plateRow.style.display = 'none'; }

        var destRow = document.getElementById('popDestRow');
        if (bar.dest) { destRow.style.display = ''; document.getElementById('popDest').textContent = bar.dest; }
        else { destRow.style.display = 'none'; }

        var r = anchor.getBoundingClientRect();
        pop.classList.add('is-open');
        var pw = pop.offsetWidth || 280;
        var ph = pop.offsetHeight || 150;
        var left = Math.min(window.innerWidth - pw - 12, Math.max(12, r.left + r.width / 2 - pw / 2));
        var top = r.bottom + 8 + ph > window.innerHeight ? Math.max(12, r.top - ph - 8) : r.bottom + 8;
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
    }
    function hidePop() { pop.classList.remove('is-open'); }

    function packLanes(bars, startMin, endMin) {
        var visible = bars.filter(function (b) {
            return activeTypes[b.type] && Math.min(endMin, b.endM) > Math.max(startMin, b.startM);
        }).sort(function (a, b) { return a.startM - b.startM || b.endM - a.endM; });

        var lanes = [];
        visible.forEach(function (b) {
            var sM = Math.max(startMin, b.startM);
            var placed = false;
            for (var i = 0; i < lanes.length; i++) {
                var last = lanes[i][lanes[i].length - 1];
                if (last._endM <= sM) {
                    lanes[i].push(Object.assign({ _startM: sM, _endM: Math.min(endMin, b.endM) }, b));
                    placed = true;
                    break;
                }
            }
            if (!placed) {
                lanes.push([Object.assign({ _startM: sM, _endM: Math.min(endMin, b.endM) }, b)]);
            }
        });
        return lanes;
    }

    function render() {
        var startH = showEarly ? 0 : 8;
        var endH = 24;
        var startMin = startH * 60;
        var endMin = endH * 60;
        var totalMin = endMin - startMin;

        earlyBtn.setAttribute('aria-pressed', showEarly ? 'true' : 'false');
        earlyIcon.className = 'fas text-[10px] ' + (showEarly ? 'fa-chevron-right' : 'fa-chevron-left');

        ticksEl.innerHTML = '';
        for (var h = startH; h <= endH; h += 2) {
            var pct = ((h - startH) / (endH - startH)) * 100;
            var label = h === 24 ? '00:00' : String(h).padStart(2, '0') + ':00';
            var tk = el('span', 'sch-tick', label);
            tk.style.left = pct + '%';
            ticksEl.appendChild(tk);
        }

        bodyEl.innerHTML = '';
        rows.forEach(function (r) {
            var rowEl = el('div', 'sch-row' + (r.isToday ? ' is-today' : ''));

            var dateCol = el('a', 'sch-date hover:bg-base-200/50 transition');
            dateCol.href = r.dayUrl;
            dateCol.title = t('View hourly timeline');
            var top = el('div', 'sch-date-top');
            top.appendChild(el('span', 'sch-day-num', r.day));
            var txt = el('span', 'flex flex-col leading-tight');
            txt.appendChild(el('span', 'sch-day-dow', r.dow));
            txt.appendChild(el('span', 'sch-day-mon', r.mon));
            top.appendChild(txt);
            dateCol.appendChild(top);
            if (r.isToday) { dateCol.appendChild(el('span', 'sch-today-pill', t('Today'))); }

            var lanesWrap = el('div', 'sch-lanes');
            var glWrap = el('div', 'sch-gridlines');
            if (showEarly) {
                var shade = el('div', 'sch-early-shade');
                shade.style.width = ((8 / 24) * 100) + '%';
                glWrap.appendChild(shade);
            }
            for (var h = startH; h <= endH; h += 2) {
                var gl = el('div', 'sch-gridline');
                gl.style.left = (((h - startH) / (endH - startH)) * 100) + '%';
                glWrap.appendChild(gl);
            }
            lanesWrap.appendChild(glWrap);

            var lanes = packLanes(r.bars, startMin, endMin);
            if (lanes.length === 0) {
                lanesWrap.appendChild(el('div', 'sch-empty-row', '—'));
            } else {
                lanes.forEach(function (lane) {
                    var laneEl = el('div', 'sch-lane');
                    lane.forEach(function (b) {
                        var a = el('a', 'sch-bar is-' + b.type + (b.pending ? ' is-pending' : ''));
                        a.href = 'task.php?id=' + b.id;
                        a.style.left = (((b._startM - startMin) / totalMin) * 100) + '%';
                        a.style.width = Math.max(5.5, ((b._endM - b._startM) / totalMin) * 100) + '%';
                        a.appendChild(el('span', 'sch-bar-time', b.time));
                        a.appendChild(el('span', 'sch-bar-title', b.label));
                        if (b.plate) { a.appendChild(el('span', 'plate', b.plate)); }

                        a.addEventListener('mouseenter', function () { showPop(b, a); });
                        a.addEventListener('focus', function () { showPop(b, a); });
                        a.addEventListener('mouseleave', hidePop);
                        a.addEventListener('blur', hidePop);
                        laneEl.appendChild(a);
                    });
                    lanesWrap.appendChild(laneEl);
                });
            }

            rowEl.appendChild(dateCol);
            rowEl.appendChild(lanesWrap);
            bodyEl.appendChild(rowEl);
        });
    }

    earlyBtn.addEventListener('click', function () {
        showEarly = !showEarly;
        render();
    });

    document.querySelectorAll('#typeFilters .sch-type-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var tp = btn.dataset.type;
            activeTypes[tp] = !activeTypes[tp];
            btn.classList.toggle('is-off', !activeTypes[tp]);
            btn.setAttribute('aria-pressed', activeTypes[tp] ? 'true' : 'false');
            render();
        });
    });

    render();
})();
</script>

<?php elseif (!$tasks): ?>
<div class="dash-empty"><i class="fas fa-inbox"></i>No record is found.</div>
<?php else: ?>
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Date and time</th><th>Task</th><th>Vehicle</th><th>Driver</th><th>Destination</th><th>Status</th></tr></thead><tbody>
<?php $last = ''; foreach ($tasks as $t): $d = substr($t['start_datetime'], 0, 10); if ($d !== $last): $last = $d; ?>
<tr class="bg-base-200"><td colspan="6" class="font-semibold"><?= h(date('l, d M Y', strtotime($d))) ?></td></tr><?php endif; ?>
<tr class="cursor-pointer hover:bg-base-200/60" onclick="location.href='task.php?id=<?= (int)$t['task_id'] ?>'"><?= taskRowCells($t) ?><td><?= h($t['driver_name'] ?? '-') ?></td><td><?= h($t['destination'] ?? $t['description'] ?? '') ?></td><td><?= taskStatusBadge($t['status']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php adminPageEnd(); ?>
