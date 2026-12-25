<?php
// ============================================================
// admin/welfare.php  -  View Layer: InternalTaskUI (SDD_CLASS_107) displayWelfareWeek() + AssignmentUI (SDD_CLASS_106)
//   UC006 Manage Welfare Duty + UC007 Assign Welfare Duty Task (includes UC009)
// Welfare duty is a 24-hour standby duty (12:00 am to 12:00 am) using a car or van, planned per week.
//   UC006A Create Schedule: a vehicle for each day -> Waiting for Driver; the vehicle is reserved for 24 hours
//   UC006B View by week      UC006C change the vehicle of a day     UC006D delete the duty of a day
//   UC007  a driver for each day (recommended drivers per day) -> Submit -> Driver Assigned -> Head of Admin (UC026)
// Past days cannot be changed or deleted (they are counted in the driver's task count).
// ============================================================
$current_page = 'welfare.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$me = currentUser();
$isAA = true;
$tc = new TaskController();
$monday = weekMonday(isValidDate((string)($_GET['week'] ?? $_POST['week'] ?? '')) ? ($_GET['week'] ?? $_POST['week']) : date('Y-m-d'));
$self = 'welfare.php?week=' . $monday;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isModal = !empty($_POST['_modal']);
    $act = $_POST['action'] ?? '';
    $wk = $tc->getWelfareWeek($monday)['week'];
    $res = match ($act) {
        'create'      => $tc->createWelfareWeek($me, $monday, array_map('intval', (array)($_POST['vehicle'] ?? []))),
        'update'      => $tc->updateWelfareDay($monday, (string)($_POST['date'] ?? ''), (int)($_POST['vehicle_id'] ?? 0)),
        'delete'      => $tc->deleteWelfareDay((int)($_POST['task_id'] ?? 0)),
        'delete_week' => $wk ? $tc->deleteWelfareWeek((int)$wk['duty_id']) : wfFail('No schedule exists for the selected week.'),
        'assign'      => $wk ? (new AssignmentController())->assignWelfareDuty($me, (int)$wk['duty_id'], array_map('intval', (array)($_POST['driver'] ?? []))) : wfFail('No schedule exists for the selected week.'),
        default       => wfFail('Unknown action.'),
    };
    if ($isModal) {
        setFlash($res['ok'] ? 'success' : 'danger', $res['message']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'redirect' => $self]);
        exit();
    }
    redirectWithResult($res, $self);
}

['week' => $week, 'days' => $days] = $tc->getWelfareWeek($monday);

$editModalDay = (string)($_GET['edit_modal'] ?? '');
if ($editModalDay !== '' && isset($days[$editModalDay]) && !$tc->dayPassed($editModalDay)) {
    $et = $days[$editModalDay];
    $vs = $tc->welfareVehicles($editModalDay, $et ? (int)$et['task_id'] : 0);
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <h2 class="text-lg font-extrabold"><i class="fas fa-<?= $et ? 'pen' : 'plus' ?> me-2 text-primary" aria-hidden="true"></i><?= $et ? 'Update Duty Vehicle' : 'Add Duty Vehicle' ?></h2>
            <div class="mt-0.5 text-xs text-base-content/65"><?= h(date('l, d M Y', strtotime($editModalDay))) ?> · 24-hour standby</div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" action="<?= h($self) ?>" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-modal-form novalidate>
        <input type="hidden" name="_modal" value="1">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="week" value="<?= h($monday) ?>">
        <input type="hidden" name="date" value="<?= h($editModalDay) ?>">
        <div class="space-y-4 overflow-y-auto p-5">
            <div>
                <label class="mb-1 block text-sm font-medium" for="wf_vehicle_id">Vehicle</label>
                <select class="select w-full" id="wf_vehicle_id" name="vehicle_id" required>
                    <?php foreach ($vs as $v): ?><option value="<?= (int)$v['vehicle_id'] ?>" <?= $et && (int)$et['vehicle_id'] === (int)$v['vehicle_id'] ? 'selected' : '' ?>><?= h(trim($v['plate_no'] . ' - ' . $v['type'] . ' ' . ($v['brand'] ?? '') . ' ' . ($v['model'] ?? ''))) ?></option><?php endforeach; ?>
                </select>
                <?php if (!$vs): ?><div class="mt-1.5 text-xs text-error">No car or van is available on this day.</div><?php endif; ?>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button class="btn btn-primary" type="submit" <?= $vs ? '' : 'disabled' ?>><i class="fas fa-floppy-disk"></i>Save</button>
        </div>
    </form>
    <?php
    exit();
}
$editDay = (string)($_GET['edit'] ?? '');
$prev = date('Y-m-d', strtotime("$monday -7 days")); $next = date('Y-m-d', strtotime("$monday +7 days"));
$assignable = $isAA ? array_filter($days, fn($t) => $t && (($t['status'] === Task::WAITING && empty($t['driver_id'])) || $t['status'] === Task::REJECTED) && strtotime($t['start_datetime']) > time()) : [];
$rs = new RecommendationService();

adminPageStart('Welfare Duty');
pageHeader('Welfare Duty', 'moon', '24-hour standby duty with a car or van, from 12:00 am each day. Welfare duty is counted in each driver\'s task count, so it rotates among drivers.');
$todayStr = date('Y-m-d');
$initials = function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) { $out .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $out ?: '?';
};
?>
<div class="wf-toolbar">
    <a class="btn btn-sm btn-outline" href="?week=<?= $prev ?>"><i class="fas fa-chevron-left"></i>Previous week</a>
    <form method="get" class="flex items-center gap-1"><label class="sr-only" for="week">Week</label><input type="date" class="input input-sm" id="week" name="week" value="<?= h($monday) ?>"><button class="btn btn-sm">Go</button></form>
    <a class="btn btn-sm btn-outline" href="?week=<?= $next ?>">Next week<i class="fas fa-chevron-right"></i></a>
    <span class="ms-1 font-semibold">Week of <?= h(date('d M Y', strtotime($monday))) ?> – <?= h(date('d M Y', strtotime("$monday +6 days"))) ?></span>
    <?php if ($week): ?><span class="badge <?= ['Approved' => 'badge-success', 'Waiting for Driver' => 'badge-warning', 'Rejected' => 'badge-error'][$week['status']] ?? 'badge-primary badge-outline' ?>"><?= h($week['status']) ?></span>
    <?php if (strtotime($week['week_start_date']) > time()): ?><form method="post" class="ms-auto"><input type="hidden" name="action" value="delete_week"><input type="hidden" name="week" value="<?= h($monday) ?>"><button class="btn btn-sm btn-outline btn-error" type="submit" data-confirm="Every day of this week is deleted and the vehicles are released. The drivers are notified." data-confirm-title="Delete this week?" data-confirm-button="Delete" data-confirm-tone="danger"><i class="fas fa-trash"></i>Delete week</button></form><?php endif; ?>
    <?php endif; ?>
</div>
<?php $rr = array_values(array_filter($days, fn($t) => $t && $t['status'] === Task::REJECTED && $t['reject_reason'])); if ($rr): ?><div class="alert alert-soft alert-warning mb-5"><i class="fas fa-rotate-left"></i><span>Returned by the Head of Admin: <?= h($rr[0]['reject_reason']) ?></span></div><?php endif; ?>

<?php if (!$week): ?>
    <?php if ($monday < weekMonday(date('Y-m-d'))): ?>
        <div class="dash-empty"><i class="fas fa-inbox"></i>No record is found for this week.</div>
    <?php else: cardStart('Create Schedule', 'plus'); ?>
    <p class="mb-3 text-sm text-base-content/65">Select the vehicle (car or van) for each day. The vehicle is reserved for the 24-hour duty.</p>
    <form method="post" novalidate><input type="hidden" name="action" value="create"><input type="hidden" name="week" value="<?= h($monday) ?>">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <?php foreach ($days as $d => $t): $passed = $tc->dayPassed($d); $vs = $passed ? [] : $tc->welfareVehicles($d); ?>
            <div class="rounded-lg border border-base-300 p-3"><label class="mb-1 block text-sm font-semibold" for="v<?= $d ?>"><?= h(date('l, d M', strtotime($d))) ?></label>
            <?php if ($passed): ?><span class="text-xs text-base-content/60">Passed</span><?php else: ?>
                <select class="select select-sm w-full" id="v<?= $d ?>" name="vehicle[<?= $d ?>]" required><option value="">Select the vehicle</option>
                    <?php foreach ($vs as $i => $v): ?><option value="<?= (int)$v['vehicle_id'] ?>" <?= $i === 0 ? 'selected' : '' ?>><?= h($v['plate_no'] . ' ' . $v['type'] . ' ' . $v['model']) ?></option><?php endforeach; ?></select>
                <?php if (!$vs): ?><div class="mt-1 text-xs text-error">No car or van is available.</div><?php endif; ?>
            <?php endif; ?></div>
        <?php endforeach; ?>
        </div>
        <button class="btn btn-primary mt-4" type="submit"><i class="fas fa-floppy-disk"></i>Save</button>
    </form>
    <script>
    // A day left without a vehicle is marked in red on the page itself (the server checks it again)
    (function () {
        var f = document.currentScript.previousElementSibling;
        f.addEventListener('submit', function (e) {
            var first = null;
            f.querySelectorAll('select[required]').forEach(function (s) {
                var box = s.parentNode, msg = box.querySelector('.js-err');
                if (msg) { msg.remove(); }
                s.classList.remove('select-error');
                if (s.value === '') {
                    s.classList.add('select-error'); first = first || s;
                    msg = document.createElement('div'); msg.className = 'js-err mt-1 text-xs text-error'; msg.textContent = 'Select the vehicle.';
                    box.appendChild(msg);
                }
            });
            if (first) { e.preventDefault(); first.focus(); }
        });
    })();
    </script>
    <?php cardEnd(); endif; ?>
<?php else: ?>
<form method="post" data-outside-check novalidate id="assignForm"><input type="hidden" name="action" value="assign"><input type="hidden" name="week" value="<?= h($monday) ?>"></form>
<?php $wfPickerData = []; ?>
<div class="wf-grid">
<?php foreach ($days as $d => $t):
    $passed = $tc->dayPassed($d);
    $isToday = $d === $todayStr;
    $statusCls = !$t ? '' : match ($t['status']) {
        Task::APPROVED => 'is-approved',
        Task::WAITING  => 'is-waiting',
        Task::REJECTED => 'is-rejected',
        default        => 'is-assigned',
    };
?>
    <article class="wf-card <?= $statusCls ?><?= $isToday ? ' is-today' : '' ?><?= $passed ? ' is-passed' : '' ?>">
        <header class="wf-card-head">
            <div>
                <div class="wf-card-day"><?= h(date('l', strtotime($d))) ?></div>
                <div class="wf-card-date">
                    <?= h(date('d M Y', strtotime($d))) ?>
                    <?php if ($isToday): ?><span class="badge badge-primary badge-xs ms-1">Today</span><?php endif; ?>
                    <?php if (isWeekend($d)): ?><span class="badge badge-ghost badge-xs ms-1">weekend</span><?php endif; ?>
                </div>
            </div>
            <div><?= $t ? taskStatusBadge($t['status']) : '<span class="badge badge-ghost badge-sm">No duty</span>' ?></div>
        </header>

        <div class="wf-card-body">
        <?php if ($editDay === $d && !$passed): $vs = $tc->welfareVehicles($d, $t ? (int)$t['task_id'] : 0); ?>
            <form method="post" class="flex flex-col gap-2">
                <input type="hidden" name="action" value="update"><input type="hidden" name="week" value="<?= h($monday) ?>"><input type="hidden" name="date" value="<?= h($d) ?>">
                <div class="wf-meta-lbl">Vehicle</div>
                <select class="select select-sm w-full" name="vehicle_id" required aria-label="Vehicle">
                    <?php foreach ($vs as $v): ?><option value="<?= (int)$v['vehicle_id'] ?>" <?= $t && (int)$t['vehicle_id'] === (int)$v['vehicle_id'] ? 'selected' : '' ?>><?= h($v['plate_no'] . ' ' . $v['type']) ?></option><?php endforeach; ?>
                </select>
                <div class="flex items-center gap-1.5 pt-1">
                    <button class="btn btn-sm btn-primary flex-1" type="submit">Save</button>
                    <a class="btn btn-sm btn-ghost" href="<?= h($self) ?>">Cancel</a>
                </div>
            </form>
        <?php elseif ($t): ?>
            <div>
                <div class="wf-meta-lbl">Vehicle</div>
                <div class="flex items-center gap-2"><?= plate($t['plate_no']) ?> <span class="text-xs text-base-content/65"><?= h($t['vehicle_type']) ?></span></div>
            </div>
            <div>
                <div class="wf-meta-lbl">Driver</div>
                <?php if ($isAA && $t['status'] === Task::WAITING && !empty($t['driver_id']) && !$passed): ?>
                    <div class="text-xs text-base-content/65 mb-1.5">Previous: <?= h($t['driver_name']) ?></div>
                    <a class="btn btn-xs btn-primary w-full" href="replace_driver.php?task=<?= (int)$t['task_id'] ?>"><i class="fas fa-user-pen"></i>Replace Driver</a>
                <?php elseif ($isAA && in_array($t['status'], [Task::WAITING, Task::REJECTED], true) && !$passed):
                    $tid = (int)$t['task_id'];
                    $rec = $rs->recommendDrivers($t['licence_required'], $t['start_datetime'], $t['end_datetime'], ['except_task' => [$tid]]);
                    $selId = (int)$t['driver_id'];
                    $selRow = null;
                    foreach ($rec['ranked'] as $c) { if ((int)$c['driver_id'] === $selId) { $selRow = $c; break; } }
                    $wfPickerData[$tid] = [
                        'dayLabel' => date('l, d M Y', strtotime($d)),
                        'plate' => (string)$t['plate_no'],
                        'type' => (string)$t['vehicle_type'],
                        'ranked' => array_map(fn($c) => [
                            'id' => (int)$c['driver_id'],
                            'rank' => (int)$c['rank'],
                            'name' => (string)$c['name'],
                            'initials' => $initials((string)$c['name']),
                            'tasks' => (int)$c['tasks'],
                            'weekend' => (int)$c['weekend'],
                            'years' => (string)$c['years'],
                            'request' => (int)$c['request'],
                            'internal' => (int)$c['internal'],
                            'welfare' => (int)$c['welfare'],
                            'score' => max(0, min(100, (int)round($c['score'] * 100))),
                            'recommended' => !empty($c['recommended']),
                            'on_welfare' => !empty($c['on_welfare']),
                        ], $rec['ranked']),
                        'excluded' => array_map(fn($x) => ['name' => (string)$x['name'], 'reason' => (string)$x['reason']], $rec['excluded']),
                    ];
                ?>
                    <select class="hidden" id="wfSel<?= $tid ?>" name="driver[<?= $tid ?>]" form="assignForm" aria-label="Driver for <?= h($d) ?>"><?= driverOptionsHtml($rec, $selId) ?></select>
                    <?php if ($rec['ranked']): ?>
                    <button type="button" class="group flex w-full flex-col gap-1.5 rounded-lg border border-base-300 bg-base-200/45 px-2.5 py-2 text-start transition hover:border-primary/60 hover:bg-base-200/80" data-wf-pick="<?= $tid ?>" id="wfBtn<?= $tid ?>">
                        <?php if ($selRow): $selPct = max(0, min(100, (int)round($selRow['score'] * 100))); ?>
                            <div class="flex w-full items-center justify-between gap-2">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="wf-av shrink-0"><?= h($initials((string)$selRow['name'])) ?></span>
                                    <span class="truncate text-xs font-semibold"><?= h($selRow['name']) ?></span>
                                </div>
                                <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums <?= $selRow['recommended'] ? 'bg-primary/15 text-primary' : 'bg-warning/15 text-warning' ?>"><?= $selPct ?>%</span>
                            </div>
                            <?= driverScoreBarHtml((float)$selRow['score'], !empty($selRow['recommended'])) ?>
                            <div class="flex w-full items-center justify-between gap-2 text-[11px] text-base-content/60">
                                <span class="truncate">#<?= (int)$selRow['rank'] ?> <?= $selRow['recommended'] ? 'Recommended' : 'Outside' ?> &middot; <?= (int)$selRow['tasks'] ?> tasks</span>
                                <span class="shrink-0 text-primary">Change <i class="fas fa-chevron-right text-[9px]" aria-hidden="true"></i></span>
                            </div>
                        <?php else: ?>
                            <div class="flex w-full items-center justify-between gap-2 py-0.5">
                                <span class="flex items-center gap-2 text-xs font-medium text-base-content/75">
                                    <i class="fas fa-user-plus text-primary" aria-hidden="true"></i>Choose driver
                                </span>
                                <span class="badge badge-ghost badge-xs"><?= count($rec['ranked']) ?> free</span>
                            </div>
                        <?php endif; ?>
                    </button>
                    <?php else: ?>
                        <div class="mt-1 text-xs text-error">No driver is available on that day.</div>
                    <?php endif; ?>
                <?php else: $dName = (string)($t['driver_name'] ?? '-'); ?>
                    <div class="wf-driver"><span class="wf-av"><?= h($initials($dName)) ?></span><span class="truncate"><?= h($dName) ?></span></div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="wf-empty-day">
                <i class="fas fa-moon text-base opacity-60" aria-hidden="true"></i>
                <span>No duty</span>
            </div>
        <?php endif; ?>
        </div>

        <?php if (!$passed && $editDay !== $d): ?>
        <footer class="wf-card-foot">
            <a class="btn btn-xs btn-outline" href="<?= h($self) ?>&edit=<?= $d ?>" data-form-modal="<?= h($self) ?>&edit_modal=<?= $d ?>" data-form-modal-size="sm"><i class="fas fa-<?= $t ? 'pen' : 'plus' ?>"></i><?= $t ? 'Edit' : 'Add' ?></a>
            <?php if ($t): ?>
            <form method="post" class="inline"><input type="hidden" name="action" value="delete"><input type="hidden" name="week" value="<?= h($monday) ?>"><input type="hidden" name="task_id" value="<?= (int)$t['task_id'] ?>">
                <button class="btn btn-xs btn-outline btn-error" type="submit" aria-label="Delete" data-confirm="The duty on <?= h(date('l, d M', strtotime($d))) ?> is deleted and the vehicle is freed<?= $t['driver_id'] ? '; the driver is notified' : '' ?>." data-confirm-title="Delete this duty?" data-confirm-button="Confirm" data-confirm-tone="danger"><i class="fas fa-trash"></i></button>
            </form>
            <?php endif; ?>
        </footer>
        <?php elseif ($passed): ?>
        <footer class="wf-card-foot text-xs text-base-content/50"><span>Passed</span></footer>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
<?php if ($assignable): ?>
<div class="flex flex-wrap items-center gap-3"><button class="btn btn-primary" type="submit" form="assignForm"><i class="fas fa-paper-plane"></i>Submit to the Head of Admin</button>
<span class="text-sm text-base-content/65">Every day waiting for a driver needs a driver. Drivers are ranked per day by tasks this month, weekend tasks and experience; drivers with an approved schedule change are not offered.</span></div>

<!-- Welfare Driver Recommendation Picker Modal -->
<dialog id="wfDriverModal" class="modal">
    <div class="modal-box flex max-h-[85vh] max-w-2xl flex-col overflow-hidden border border-base-300 bg-base-100 p-0">
        <div class="flex items-start justify-between gap-3 border-b border-base-200 bg-base-200/50 px-5 py-4">
            <div class="min-w-0">
                <h3 class="text-base font-bold"><i class="fas fa-ranking-star me-1.5 text-primary" aria-hidden="true"></i>Choose Driver</h3>
                <div class="mt-0.5 text-xs text-base-content/65" id="wfModalMeta"></div>
            </div>
            <button type="button" class="btn btn-ghost btn-xs btn-circle" id="wfModalClose" aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="border-b border-base-200 px-5 py-3">
            <label class="input input-sm flex w-full items-center gap-2">
                <i class="fas fa-magnifying-glass text-xs text-base-content/50" aria-hidden="true"></i>
                <input type="search" id="wfModalSearch" class="grow" placeholder="Search driver name..." autocomplete="off">
            </label>
        </div>
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" id="wfModalList"></div>
        <div class="flex items-center justify-between gap-2 border-t border-base-200 bg-base-200/30 px-5 py-3 text-xs text-base-content/60">
            <span>Ranked by tasks, weekend duties &amp; experience</span>
            <div class="flex items-center gap-2">
                <button type="button" class="btn btn-ghost btn-xs hidden" id="wfModalClear">Clear</button>
                <button type="button" class="btn btn-outline btn-xs" id="wfModalDone">Close</button>
            </div>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script type="application/json" id="wfPickerData"><?= json_encode($wfPickerData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script>
(function () {
    var dataEl = document.getElementById('wfPickerData');
    var modal = document.getElementById('wfDriverModal');
    if (!dataEl || !modal) { return; }
    var DATA = JSON.parse(dataEl.textContent || '{}');
    var metaEl = document.getElementById('wfModalMeta');
    var listEl = document.getElementById('wfModalList');
    var searchEl = document.getElementById('wfModalSearch');
    var clearBtn = document.getElementById('wfModalClear');
    var activeTid = null;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; });
    }
    function barClass(d) {
        return d.recommended ? 'bg-primary' : (d.score >= 50 ? 'bg-warning' : 'bg-base-content/35');
    }
    function scoreBadgeClass(d) {
        return d.recommended ? 'bg-primary/15 text-primary' : 'bg-warning/15 text-warning';
    }
    function updateTrigger(tid, driver) {
        var btn = document.getElementById('wfBtn' + tid);
        var info = DATA[tid];
        if (!btn || !info) { return; }
        if (!driver) {
            btn.innerHTML = '<div class="flex w-full items-center justify-between gap-2 py-0.5">'
                + '<span class="flex items-center gap-2 text-xs font-medium text-base-content/75"><i class="fas fa-user-plus text-primary" aria-hidden="true"></i>Choose driver</span>'
                + '<span class="badge badge-ghost badge-xs">' + info.ranked.length + ' free</span></div>';
            return;
        }
        btn.innerHTML = '<div class="flex w-full items-center justify-between gap-2">'
            + '<div class="flex min-w-0 items-center gap-2"><span class="wf-av shrink-0">' + esc(driver.initials) + '</span>'
            + '<span class="truncate text-xs font-semibold">' + esc(driver.name) + '</span></div>'
            + '<span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums ' + scoreBadgeClass(driver) + '">' + driver.score + '%</span></div>'
            + '<div class="h-1.5 w-full overflow-hidden rounded-full bg-base-300/70"><div class="h-full rounded-full ' + barClass(driver) + '" style="width:' + driver.score + '%"></div></div>'
            + '<div class="flex w-full items-center justify-between gap-2 text-[11px] text-base-content/60">'
            + '<span class="truncate">#' + driver.rank + ' ' + (driver.recommended ? 'Recommended' : 'Outside') + ' &middot; ' + driver.tasks + ' tasks</span>'
            + '<span class="shrink-0 text-primary">Change <i class="fas fa-chevron-right text-[9px]" aria-hidden="true"></i></span></div>';
    }
    function renderSection(title, items, selectedId, isRec) {
        if (!items.length) { return ''; }
        var html = '<div><div class="mb-2 flex items-center justify-between"><span class="text-xs font-semibold uppercase tracking-wide '
            + (isRec ? 'text-primary' : 'text-base-content/55') + '">' + esc(title) + '</span><span class="text-[11px] text-base-content/50">' + items.length + '</span></div><div class="space-y-2">';
        items.forEach(function (d) {
            var picked = String(d.id) === String(selectedId);
            html += '<button type="button" data-wf-choose="' + d.id + '" class="flex w-full flex-col gap-2 rounded-xl border p-3 text-start transition '
                + (picked ? 'border-primary bg-primary/10 ring-1 ring-primary' : (isRec ? 'border-primary/25 bg-primary/5 hover:border-primary/60' : 'border-base-300/80 bg-base-200/35 hover:border-primary/40')) + '">'
                + '<div class="flex w-full items-center justify-between gap-3">'
                + '<div class="flex min-w-0 items-center gap-2.5">'
                + '<span class="wf-av shrink-0">' + esc(d.initials) + '</span>'
                + '<div class="min-w-0"><div class="flex flex-wrap items-center gap-1.5">'
                + '<span class="font-mono text-xs font-bold text-base-content/55">#' + d.rank + '</span>'
                + '<span class="truncate text-sm font-bold">' + esc(d.name) + '</span>'
                + (picked ? '<span class="badge badge-primary badge-xs">Selected</span>' : '')
                + (d.on_welfare ? '<span class="badge badge-warning badge-xs">Welfare duty</span>' : '')
                + '</div><div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-base-content/65">'
                + '<span>' + d.tasks + ' tasks/mo</span><span>' + d.weekend + ' weekend</span><span>' + esc(d.years) + ' yrs</span></div></div></div>'
                + '<span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-extrabold tabular-nums ' + scoreBadgeClass(d) + '">' + d.score + '%</span></div>'
                + '<div class="h-2 w-full overflow-hidden rounded-full bg-base-300/70"><div class="h-full rounded-full ' + barClass(d) + '" style="width:' + d.score + '%"></div></div>'
                + '</button>';
        });
        return html + '</div></div>';
    }
    function renderList() {
        var info = DATA[activeTid];
        if (!info) { return; }
        var sel = document.getElementById('wfSel' + activeTid);
        var selectedId = sel ? sel.value : '';
        clearBtn.classList.toggle('hidden', !selectedId);
        var q = (searchEl.value || '').trim().toLowerCase();
        var filtered = q ? info.ranked.filter(function (d) { return d.name.toLowerCase().indexOf(q) !== -1; }) : info.ranked;
        var rec = filtered.filter(function (d) { return d.recommended; });
        var out = filtered.filter(function (d) { return !d.recommended; });
        var html = renderSection('Recommended', rec, selectedId, true) + renderSection('Outside the recommendation', out, selectedId, false);
        if (!html) {
            html = '<div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">No matching driver found.</div>';
        }
        if (info.excluded && info.excluded.length) {
            html += '<details class="rounded-xl border border-base-300/70 bg-base-200/30 p-3 text-xs text-base-content/70">'
                + '<summary class="cursor-pointer font-medium">' + info.excluded.length + ' driver(s) not available</summary>'
                + '<ul class="ms-4 mt-2 list-disc space-y-0.5">';
            info.excluded.forEach(function (x) { html += '<li>' + esc(x.name) + ': ' + esc(x.reason) + '</li>'; });
            html += '</ul></details>';
        }
        listEl.innerHTML = html;
    }
    document.querySelectorAll('[data-wf-pick]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeTid = btn.dataset.wfPick;
            var info = DATA[activeTid];
            if (!info) { return; }
            metaEl.textContent = info.dayLabel + ' · ' + info.plate + ' (' + info.type + ')';
            searchEl.value = '';
            renderList();
            modal.showModal();
        });
    });
    searchEl.addEventListener('input', renderList);
    listEl.addEventListener('click', function (e) {
        var row = e.target.closest('[data-wf-choose]');
        if (!row || !activeTid) { return; }
        var did = row.dataset.wfChoose;
        var sel = document.getElementById('wfSel' + activeTid);
        var info = DATA[activeTid];
        var chosen = info.ranked.find(function (d) { return String(d.id) === String(did); }) || null;
        if (sel) { sel.value = did; sel.dispatchEvent(new Event('change', { bubbles: true })); }
        updateTrigger(activeTid, chosen);
        modal.close();
    });
    clearBtn.addEventListener('click', function () {
        if (!activeTid) { return; }
        var sel = document.getElementById('wfSel' + activeTid);
        if (sel) { sel.value = ''; sel.dispatchEvent(new Event('change', { bubbles: true })); }
        updateTrigger(activeTid, null);
        modal.close();
    });
    document.getElementById('wfModalClose').addEventListener('click', function () { modal.close(); });
    document.getElementById('wfModalDone').addEventListener('click', function () { modal.close(); });
})();
</script>
<?php endif; ?>
<?php endif; ?>
<?php adminPageEnd(); ?>
