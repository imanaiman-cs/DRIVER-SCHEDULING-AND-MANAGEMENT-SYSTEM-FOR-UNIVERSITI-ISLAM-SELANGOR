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

$isAA = in_array(currentUser()['role'] ?? '', [User::AA, User::HOA], true);
$view = in_array($_GET['view'] ?? '', ['day', 'month', 'replace'], true) ? $_GET['view'] : 'week';
if ($view === 'replace' && !$isAA) { requireAdmin(); }
$date = isValidDate((string)($_GET['date'] ?? '')) ? $_GET['date'] : date('Y-m-d');
$fDriver = (int)($_GET['driver_id'] ?? 0);
$fVehicle = (int)($_GET['vehicle_id'] ?? 0);
$fType = trim((string)($_GET['vehicle_type'] ?? ''));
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
$tasks = $report->getSchedule($from, $to, ['driver_id' => $fDriver, 'vehicle_id' => $fVehicle, 'vehicle_type' => $fType]);
$replace = $isAA ? (new AssignmentController())->listWaiting('Replacement') : [];
$drivers = $report->driverList();
$vehicles = (new VehicleController())->listVehicles();
$vehicleTypes = array_values(array_unique(array_filter(array_column($vehicles, 'type'))));
sort($vehicleTypes);
$driverNames = array_column($drivers, 'name', 'driver_id');
$qs = fn(array $o = []) => '?' . http_build_query(array_filter(array_merge(['view' => $view, 'date' => $date, 'driver_id' => $fDriver ?: '', 'vehicle_id' => $fVehicle ?: '', 'vehicle_type' => $fType], $o), fn($x) => $x !== '' && $x !== null));

$isPending = fn(array $t) => $t['status'] === 'Driver Assigned' || $t['status'] === 'Waiting for Driver';
$timeRange = function (array $t): string {
    if ($t['task_source'] === Task::WELFARE) { return '24 h'; }
    $s = date('H:i', strtotime($t['start_datetime']));
    $e = !empty($t['end_datetime']) ? date('H:i', strtotime($t['end_datetime'])) : '';
    return ($e && $e !== $s) ? "$s – $e" : $s;
};

adminPageStart('Driver Schedule');
pageHeader('Driver Schedule', 'calendar-days', 'Request tasks, internal tasks and welfare duty by date and time. Hover any task for driver and trip details.');
$tabs = ['week' => 'Week', 'day' => 'Day', 'month' => 'Month'] + ($isAA ? ['replace' => 'Needs replacement'] : []);
echo tabsNav($tabs, $view, fn($k) => $qs(['view' => $k]), $isAA ? ['replace' => count($replace)] : []);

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
    <div><label class="mb-1 block text-xs font-medium" for="vehicle_type">Vehicle type</label><select class="select select-sm" id="vehicle_type" name="vehicle_type"><option value="">All types</option>
        <?php foreach ($vehicleTypes as $vt): ?><option value="<?= h($vt) ?>" <?= $fType === $vt ? 'selected' : '' ?>><?= h($vt) ?></option><?php endforeach; ?></select></div>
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
        <span class="inline-flex items-center gap-1.5 text-xs text-base-content/60 ms-1"><span class="inline-block h-3 w-3 rounded border border-dashed border-base-content/30 bg-base-content/10"></span>OT (17:00–08:00 &amp; weekend)</span>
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
                'who'     => $type === 'req' ? (string)($t['requester_name'] ?? '') : '',
                'vtype'   => (string)($t['vehicle_type'] ?? ''),
                'trip'    => $type === 'req' ? strtolower((string)($t['trip_type'] ?? '')) : '',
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
            'isToday'   => $d === $todayStr,
            'isWeekend' => in_array((int)date('N', strtotime($d)), [6, 7], true),
            'dayUrl'    => $qs(['view' => 'day', 'date' => $d]),
            'bars'      => $bars,
        ];
    }
?>
<div class="sch-board">
    <div class="sch-scroll">
        <div class="sch-cal" id="schCal" style="<?= $view === 'day' ? 'min-width:520px' : '' ?>">
            <div class="sch-cal-head" id="schCalHead">
                <div class="sch-corner">
                    <button type="button" class="sch-early-btn" id="earlyToggle" aria-pressed="false" title="Toggle 00:00 – 08:00">
                        <i class="fas fa-chevron-up text-[9px]" id="earlyIcon"></i>
                        <span>00–08</span>
                        <?php if ($earlyCount > 0): ?><span class="badge badge-xs badge-warning"><?= $earlyCount ?></span><?php endif; ?>
                    </button>
                </div>
                <?php foreach ($rows as $r): ?>
                <a href="<?= h($r['dayUrl']) ?>" class="sch-day-head<?= $r['isToday'] ? ' is-today' : '' ?><?= $r['isWeekend'] ? ' is-weekend' : '' ?>" title="View this day">
                    <span class="sch-day-num"><?= h($r['day']) ?></span>
                    <span class="flex flex-col leading-tight">
                        <span class="sch-day-dow"><?= h($r['dow']) ?></span>
                        <span class="sch-day-mon"><?= h($r['mon']) ?></span>
                    </span>
                    <?php if ($r['isToday']): ?><span class="sch-today-pill">Today</span><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
            <div class="sch-allday" id="schAllday"></div>
            <div class="sch-cal-body" id="schCalBody"></div>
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
        <div class="sch-pop-row" id="popWhoRow"><i class="fas fa-user-tag"></i><span id="popWho"></span></div>
        <div class="sch-pop-row"><i class="fas fa-user"></i><span id="popDriver"></span></div>
        <div class="sch-pop-row" id="popPlateRow"><i class="fas fa-car-side"></i><span class="plate" id="popPlate"></span></div>
        <div class="sch-pop-row" id="popDestRow"><i class="fas fa-location-dot"></i><span id="popDest"></span></div>
    </div>
</div>

<script>
(function () {
    var days = <?= json_encode($rows, JSON_UNESCAPED_UNICODE) ?>;
    var showEarly = false;
    var activeTypes = { req: true, int: true, wel: true };

    var colsCss = '72px repeat(' + days.length + ', minmax(0, 1fr))';
    var headEl = document.getElementById('schCalHead');
    var alldayEl = document.getElementById('schAllday');
    var bodyEl = document.getElementById('schCalBody');
    var earlyBtn = document.getElementById('earlyToggle');
    var earlyIcon = document.getElementById('earlyIcon');
    var pop = document.getElementById('schPop');
    var t = window.uisT || function (s) { return s; };

    headEl.style.gridTemplateColumns = colsCss;
    alldayEl.style.gridTemplateColumns = colsCss;
    bodyEl.style.gridTemplateColumns = colsCss;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined) { e.textContent = text; }
        return e;
    }

    function showPop(ev, anchor, clientX) {
        var colMap = { req: 'var(--sch-req)', int: 'var(--sch-int)', wel: 'var(--sch-wel)' };
        var typeName = { req: t('Request task'), int: t('Internal task'), wel: t('Welfare duty') };
        var badge = document.getElementById('popBadge');
        badge.style.setProperty('--tc', colMap[ev.type] || colMap.req);
        badge.textContent = typeName[ev.type] || '';

        var st = document.getElementById('popStatus');
        st.textContent = t(ev.status || (ev.pending ? 'Pending' : 'Approved'));
        st.className = 'badge badge-xs ' + (ev.pending ? 'badge-warning' : 'badge-success badge-soft');

        document.getElementById('popTitle').textContent = t(ev.label);
        document.getElementById('popTime').textContent = t(ev.time);
        document.getElementById('popDriver').textContent = t(ev.driver);

        var plateRow = document.getElementById('popPlateRow');
        var whoRow = document.getElementById('popWhoRow');
        if (ev.who) { whoRow.style.display = ''; document.getElementById('popWho').textContent = t('Requested by') + ': ' + ev.who; }
        else { whoRow.style.display = 'none'; }
        if (ev.plate) { plateRow.style.display = ''; document.getElementById('popPlate').textContent = ev.plate + (ev.vtype ? ' · ' + ev.vtype : ''); }
        else { plateRow.style.display = 'none'; }

        var destRow = document.getElementById('popDestRow');
        if (ev.dest) { destRow.style.display = ''; document.getElementById('popDest').textContent = ev.dest; }
        else { destRow.style.display = 'none'; }

        var r = anchor.getBoundingClientRect();
        var calR = document.getElementById('schCal').getBoundingClientRect();
        pop.classList.add('is-open');
        var pw = pop.offsetWidth || 280;
        var ph = pop.offsetHeight || 150;
        var x = typeof clientX === 'number' ? clientX : (r.left + r.width / 2);
        var left = Math.min(window.innerWidth - pw - 12, Math.max(Math.max(12, calR.left), x - pw / 2));
        var top = r.bottom + 8 + ph > window.innerHeight ? Math.max(12, r.top - ph - 8) : r.bottom + 8;
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
    }
    function movePop(clientX, anchor) {
        if (!pop.classList.contains('is-open')) { return; }
        var calR = document.getElementById('schCal').getBoundingClientRect();
        var pw = pop.offsetWidth || 280;
        var left = Math.min(window.innerWidth - pw - 12, Math.max(Math.max(12, calR.left), clientX - pw / 2));
        pop.style.left = left + 'px';
    }
    function hidePop() { pop.classList.remove('is-open'); }

    function attachPop(node, ev) {
        node.addEventListener('mouseenter', function (e) { showPop(ev, node, e.clientX); });
        node.addEventListener('mousemove', function (e) { movePop(e.clientX, node); });
        node.addEventListener('focus', function () { showPop(ev, node); });
        node.addEventListener('mouseleave', hidePop);
        node.addEventListener('blur', hidePop);
    }

    // Two letters from a name for very narrow cards: "Siti Aishah binti Mohd Yusof" -> "SA" (bin, binti, a/l and a/p are skipped)
    function initials(name) {
        var w = name.split(/\s+/).filter(function (x) { return x && !/^(bin|binti|bt|b\.|a\/l|a\/p|al|ap)$/i.test(x); });
        return ((w[0] || '').charAt(0) + (w[1] || '').charAt(0)).toUpperCase();
    }

    // Place overlapping timed events side-by-side in sub-columns
    function layoutEvents(bars, startMin, endMin) {
        var list = bars.filter(function (b) {
            return !b.is24h && activeTypes[b.type] && Math.min(endMin, b.endM) > Math.max(startMin, b.startM);
        }).map(function (b) {
            return Object.assign({ _s: Math.max(startMin, b.startM), _e: Math.min(endMin, b.endM) }, b);
        }).sort(function (a, b) { return a._s - b._s || a._e - b._e; });

        var cols = [];
        list.forEach(function (ev) {
            var placed = -1;
            for (var c = 0; c < cols.length; c++) {
                if (cols[c][cols[c].length - 1]._e <= ev._s) {
                    cols[c].push(ev);
                    placed = c;
                    break;
                }
            }
            if (placed === -1) {
                cols.push([ev]);
                placed = cols.length - 1;
            }
            ev._col = placed;
        });
        var nCols = Math.max(1, cols.length);
        list.forEach(function (ev) { ev._nCols = nCols; });
        return list;
    }

    function render() {
        var startH = showEarly ? 0 : 8;
        var endH = 24;
        var startMin = startH * 60;
        var endMin = endH * 60;
        var totalMin = endMin - startMin;
        var pxPerHour = 40;
        var bodyHeight = (endH - startH) * pxPerHour;

        earlyBtn.setAttribute('aria-pressed', showEarly ? 'true' : 'false');
        earlyIcon.className = 'fas text-[9px] ' + (showEarly ? 'fa-chevron-down' : 'fa-chevron-up');

        // 24h Welfare row
        var hasAllday = activeTypes.wel && days.some(function (d) { return d.bars.some(function (b) { return b.is24h; }); });
        alldayEl.innerHTML = '';
        alldayEl.style.display = hasAllday ? 'grid' : 'none';
        if (hasAllday) {
            alldayEl.appendChild(el('div', 'sch-allday-lbl', t('24h')));
            days.forEach(function (d) {
                var cell = el('div', 'sch-allday-cell' + (d.isToday ? ' is-today' : ''));
                d.bars.filter(function (b) { return b.is24h && activeTypes[b.type]; }).forEach(function (b) {
                    var a = el('a', 'sch-ev is-allday is-' + b.type + (b.pending ? ' is-pending' : ''));
                    a.href = 'task.php?id=' + b.id;
                    a.appendChild(el('span', 'sch-ev-title', t(b.label)));
                    if (b.plate) { a.appendChild(el('span', 'plate', b.plate)); }
                    attachPop(a, b);
                    cell.appendChild(a);
                });
                alldayEl.appendChild(cell);
            });
        }

        // Left Hours column + Day columns
        bodyEl.innerHTML = '';
        var hoursCol = el('div', 'sch-hours');
        hoursCol.style.height = bodyHeight + 'px';
        for (var h = startH; h <= endH; h += 2) {
            var pct = ((h - startH) / (endH - startH)) * 100;
            var label = h === 24 ? '00:00' : String(h).padStart(2, '0') + ':00';
            var cls = 'sch-hour-lbl' + (h === startH ? ' is-first' : (h === endH ? ' is-last' : ''));
            var lbl = el('span', cls, label);
            lbl.style.top = pct + '%';
            hoursCol.appendChild(lbl);
        }
        bodyEl.appendChild(hoursCol);

        days.forEach(function (d) {
            var col = el('div', 'sch-day-col' + (d.isToday ? ' is-today' : '') + (d.isWeekend ? ' is-weekend' : ''));
            col.style.height = bodyHeight + 'px';

            var lines = el('div', 'sch-hlines');
            if (showEarly && !d.isWeekend) {
                var band = el('div', 'sch-early-band');
                band.style.height = ((8 / 24) * 100) + '%';
                lines.appendChild(band);
            }
            if (!d.isWeekend) {
                var otBand = el('div', 'sch-ot-band');
                otBand.style.top = (((17 - startH) / (endH - startH)) * 100) + '%';
                lines.appendChild(otBand);
            }
            for (var h = startH + 1; h < endH; h++) {
                var ln = el('div', 'sch-hline');
                ln.style.top = (((h - startH) / (endH - startH)) * 100) + '%';
                lines.appendChild(ln);
            }
            col.appendChild(lines);

            layoutEvents(d.bars, startMin, endMin).forEach(function (ev) {
                var a = el('a', 'sch-ev is-' + ev.type + (ev.pending ? ' is-pending' : ''));
                a.href = 'task.php?id=' + ev.id;
                var topPct = ((ev._s - startMin) / totalMin) * 100;
                var hPct = Math.max(4.5, ((ev._e - ev._s) / totalMin) * 100);
                var wPct = 100 / ev._nCols;
                a.style.top = topPct + '%';
                a.style.height = hPct + '%';
                a.style.left = 'calc(' + (ev._col * wPct) + '% + 3px)';
                a.style.width = 'calc(' + wPct + '% - 6px)';

                var topRow = el('div', 'sch-ev-top');
                topRow.appendChild(el('span', 'sch-ev-time', t(ev.time)));
                if (ev.plate) { topRow.appendChild(el('span', 'plate', ev.plate)); }
                a.appendChild(topRow);
                // A request task is titled with the staff who applied; other tasks keep their type label.
                var title = el('div', 'sch-ev-title');
                if (ev.who) {
                    title.appendChild(el('span', 'sch-ev-name', ev.who));
                    title.appendChild(el('span', 'sch-ev-ini', initials(ev.who)));
                    a.setAttribute('aria-label', ev.who + ', ' + ev.time);
                } else { title.textContent = t(ev.label); }
                a.appendChild(title);
                if (ev.who) {
                    var arrow = ev.trip === 'return' ? '\u25BC ' : (ev.trip === 'outbound' ? '\u25B2 ' : '');
                    var tripTxt = ev.trip === 'return' ? t('Return') : (ev.trip === 'outbound' ? t('Outbound') : '');
                    var sub = (arrow + tripTxt + (ev.vtype ? (tripTxt ? ' \u00B7 ' : '') + ev.vtype : '')).trim();
                    if (sub) { a.appendChild(el('div', 'sch-ev-sub', sub)); }
                }

                attachPop(a, ev);
                col.appendChild(a);
            });

            bodyEl.appendChild(col);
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
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Date and time</th><th>Task</th><th>Vehicle</th><th>Driver</th><th>Requested by</th><th>Destination</th><th>Status</th></tr></thead><tbody>
<?php $last = ''; foreach ($tasks as $t): $d = substr($t['start_datetime'], 0, 10); if ($d !== $last): $last = $d; ?>
<tr class="bg-base-200"><td colspan="7" class="font-semibold"><?= h(date('l, d M Y', strtotime($d))) ?></td></tr><?php endif; ?>
<tr class="cursor-pointer hover:bg-base-200/60" onclick="location.href='task.php?id=<?= (int)$t['task_id'] ?>'"><?= taskRowCells($t) ?><td><?= h($t['driver_name'] ?? '-') ?></td><td><?= h($t['requester_name'] ?? '-') ?></td><td><?= h($t['destination'] ?? $t['description'] ?? '') ?></td><td><?= taskStatusBadge($t['status']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php adminPageEnd(); ?>
