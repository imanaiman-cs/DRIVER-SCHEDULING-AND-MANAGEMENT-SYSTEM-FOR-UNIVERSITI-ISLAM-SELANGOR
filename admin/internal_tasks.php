<?php
// ============================================================
// admin/internal_tasks.php  -  View Layer: InternalTaskUI (SDD_CLASS_107) + AssignmentUI (SDD_CLASS_106)
//   UC004 Manage Internal Task + UC005 Assign Internal Task (includes UC009)
//   Add Task: task type (Workshop, Refuelling, Test Drive), date, start, end, description, vehicle
//             -> Waiting for Driver; the vehicle is reserved for that period
//   View: filter by date, task type or status     Edit (not completed)     Delete (not completed)
//   Assign Driver: recommended drivers -> Driver Assigned -> the Head of Admin approves (UC026)
// Internal tasks are counted in each driver's task count.
// ============================================================
$current_page = 'internal_tasks.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$me = currentUser();
$isAA = true;
$tc = new TaskController();
$ac = new AssignmentController();
$editId = (int)($_GET['edit'] ?? 0);
$assignId = (int)($_GET['assign'] ?? 0);
$errors = []; $formError = null;
$form = ['task_type' => 'Workshop', 'task_date' => date('Y-m-d', strtotime('+1 day')), 'start_time' => '09:00', 'end_time' => '10:00', 'description' => '', 'locations' => '', 'waiting_point' => '', 'internal_officer_name' => '', 'internal_officer_phone' => '', 'vehicle_id' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $id = (int)($_POST['task_id'] ?? 0);
    if ($act === 'delete') { redirectWithResult($tc->deleteInternalTask($id), 'internal_tasks.php'); }
    if ($act === 'assign') {
        if (!$isAA) { requireAdmin(); }
        $res = $ac->assignInternalTask($me, $id, (int)($_POST['driver_id'] ?? 0));
        redirectWithResult($res, $res['ok'] ? 'internal_tasks.php' : 'internal_tasks.php?assign=' . $id);
    }
    if ($act === 'save') {
        $res = $id ? $tc->updateInternalTask($id, $_POST) : $tc->addInternalTask($me, $_POST);
        if ($res['ok']) { redirectWithResult($res, 'internal_tasks.php'); }
        $errors = $res['errors'] ?? []; $formError = $res['message'];
        $form = array_merge($form, array_intersect_key($_POST, $form));
        $editId = $id;
    }
}

$renderAssignCards = function (array $rec): string {
    $ranked = $rec['ranked'] ?? [];
    if (!$ranked) {
        return '<div class="alert alert-soft alert-warning text-sm"><i class="fas fa-triangle-exclamation"></i><span>No suitable driver is available for this period.</span></div>';
    }
    $top3 = array_slice($ranked, 0, 3);
    $rest = array_slice($ranked, 3);
    $h = '<div class="ad-grid">';
    foreach ($top3 as $c) {
        $did = (int)$c['driver_id'];
        $pct = number_format($c['score'] * 100, 0) . '%';
        $h .= '<button type="button" class="ad-card" data-pick-driver="' . $did . '">'
            . '<div class="flex items-center justify-between gap-2">'
            . '<span class="text-xs font-bold text-base-content/60">#' . (int)$c['rank'] . ($c['recommended'] ? ' · Recommended' : '') . '</span>'
            . '<span class="ad-score">' . $pct . '</span>'
            . '</div>'
            . '<div class="mt-1.5 font-bold leading-snug">' . h($c['name']) . '</div>'
            . (driverFlagsHtml($c) !== '' ? '<div class="mt-1">' . driverFlagsHtml($c) . '</div>' : '')
            . '<div class="mt-2">' . driverScoreBarHtml((float)$c['score'], !empty($c['recommended'])) . '</div>'
            . '<div class="mt-2 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-base-content/65">'
            . '<span>' . (int)$c['tasks'] . ' tasks/mo</span>'
            . '<span>' . (int)$c['weekend'] . ' wknd</span>'
            . '<span>' . h($c['years']) . ' yrs</span>'
            . '</div>'
            . '</button>';
    }
    $h .= '</div>';
    if ($rest) {
        $h .= '<details class="mt-3"><summary class="cursor-pointer text-xs font-semibold text-primary">Show all drivers (' . count($rest) . ' more)</summary>'
            . '<div class="mt-2 overflow-x-auto"><table class="table table-sm"><thead><tr><th>#</th><th>Driver</th><th class="text-end">Tasks</th><th class="text-end">Wknd</th><th class="text-end">Exp</th><th class="text-end">Score</th><th></th></tr></thead><tbody>';
        foreach ($rest as $c) {
            $did = (int)$c['driver_id'];
            $h .= '<tr><td>' . (int)$c['rank'] . '</td><td>' . h($c['name'])
                . driverFlagsHtml($c)
                . '<div class="text-xs text-base-content/60">' . (int)$c['request'] . ' req, ' . (int)$c['internal'] . ' int, ' . (int)$c['welfare'] . ' wel</div></td>'
                . '<td class="text-end">' . (int)$c['tasks'] . '</td><td class="text-end">' . (int)$c['weekend'] . '</td><td class="text-end">' . h($c['years']) . ' yrs</td>'
                . '<td class="w-32"><div class="flex items-center gap-2"><div class="flex-1">' . driverScoreBarHtml((float)$c['score'], !empty($c['recommended'])) . '</div><span class="w-8 text-end text-xs font-semibold tabular-nums">' . number_format($c['score'] * 100, 0) . '%</span></div></td>'
                . '<td class="text-end"><button type="button" class="btn btn-xs btn-outline btn-primary" data-pick-driver="' . $did . '">Select</button></td></tr>';
        }
        $h .= '</tbody></table></div></details>';
    }
    if (!empty($rec['excluded'])) {
        $h .= '<details class="mt-2 text-xs text-base-content/70"><summary class="cursor-pointer">' . count($rec['excluded']) . ' driver(s) not available</summary><ul class="ms-4 mt-1 list-disc">';
        foreach ($rec['excluded'] as $x) { $h .= '<li>' . h($x['name']) . ': ' . h($x['reason']) . '</li>'; }
        $h .= '</ul></details>';
    }
    return $h;
};

if (!empty($_GET['drawer']) && $assignId) {
    $at = $tc->getTask($assignId);
    if (!$at || $at['task_source'] !== Task::INTERNAL || !in_array($at['status'], [Task::WAITING, Task::REJECTED], true)) {
        echo '<div class="p-6 text-sm text-error">This task is not waiting for driver assignment. <button type="button" class="btn btn-xs ms-2" data-drawer-close>Close</button></div>';
        exit();
    }
    $rec = (new RecommendationService())->recommendDrivers($at['licence_required'], $at['start_datetime'], $at['end_datetime'], ['except_task' => [$assignId]]);
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-extrabold">Assign Driver</h2>
                <span class="badge badge-sm badge-ghost"><?= h($at['task_type']) ?></span>
                <span class="badge badge-sm badge-outline"><?= h($at['plate_no']) ?></span>
            </div>
            <div class="mt-1 text-xs text-base-content/75"><?= h(fmtPeriod($at['start_datetime'], $at['end_datetime'])) ?></div>
            <div class="mt-0.5 text-xs text-base-content/65 truncate"><?= h($at['description']) ?></div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-drawer-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-outside-check>
        <input type="hidden" name="action" value="assign">
        <input type="hidden" name="task_id" value="<?= $assignId ?>">
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" style="max-height: calc(90vh - 10rem);">
            <?php if ($at['reject_reason']): ?>
            <div class="alert alert-soft alert-warning text-sm"><i class="fas fa-rotate-left"></i><span>Returned by the Head of Admin: <?= h($at['reject_reason']) ?></span></div>
            <?php endif; ?>
            <div>
                <label class="mb-1 block text-sm font-medium" for="driver_id">Driver</label>
                <select class="select w-full" id="driver_id" name="driver_id" required><?= driverOptionsHtml($rec) ?></select>
            </div>
            <div>
                <div class="mb-2 flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-base-content/65"><i class="fas fa-ranking-star me-1 text-primary"></i>Recommended drivers (licence <?= h($at['licence_required']) ?>)</span>
                </div>
                <?= $renderAssignCards($rec) ?>
                <p class="mt-3 text-xs text-base-content/60">Click any driver card to select immediately.</p>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <button type="button" class="btn btn-ghost" data-drawer-close>Cancel</button>
            <button class="btn btn-primary" type="submit" <?= $rec['ranked'] ? '' : 'disabled' ?>><i class="fas fa-paper-plane"></i>Submit</button>
        </div>
    </form>
    <script>
    (function () {
        var sel = document.getElementById('driver_id');
        if (!sel) { return; }
        function syncCards() {
            document.querySelectorAll('#adDrawer [data-pick-driver]').forEach(function (btn) {
                btn.classList.toggle('is-selected', btn.dataset.pickDriver === sel.value);
            });
        }
        document.querySelectorAll('#adDrawer [data-pick-driver]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                sel.value = btn.dataset.pickDriver;
                sel.dispatchEvent(new Event('change', { bubbles: true }));
                syncCards();
            });
        });
        sel.addEventListener('change', syncCards);
        syncCards();
    })();
    </script>
    <?php
    exit();
}

if ($editId && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $et = $tc->getTask($editId);
    if (!$et || $et['task_source'] !== Task::INTERNAL || in_array($et['status'], [Task::COMPLETED, Task::CANCELLED], true)) { setFlash('warning', 'This task can no longer be updated.'); header('Location: internal_tasks.php'); exit(); }
    $form = ['task_type' => $et['task_type'], 'task_date' => substr($et['start_datetime'], 0, 10), 'start_time' => substr($et['start_datetime'], 11, 5), 'end_time' => substr($et['end_datetime'], 11, 5), 'description' => $et['description'], 'locations' => (string)($et['locations'] ?? ''), 'waiting_point' => (string)($et['waiting_point'] ?? ''), 'internal_officer_name' => (string)($et['internal_officer_name'] ?? ''), 'internal_officer_phone' => (string)($et['internal_officer_phone'] ?? ''), 'vehicle_id' => $et['vehicle_id']];
}
$vehicles = (new VehicleController())->listVehicles(['status' => Vehicle::ACTIVE]);
$places = $tc->getPlaceSuggestions();
$fDate = isValidDate((string)($_GET['date'] ?? '')) ? $_GET['date'] : '';
$fType = in_array($_GET['type'] ?? '', Task::INTERNAL_TYPES, true) ? $_GET['type'] : '';
$statuses = [Task::WAITING, Task::DRIVER_ASSIGNED, Task::APPROVED, Task::REJECTED, Task::COMPLETED, Task::CANCELLED];
$fStatus = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$tasks = $tc->listInternalTasks(['date' => $fDate, 'task_type' => $fType, 'status' => $fStatus]);

adminPageStart('Internal Task');
pageHeader(
    'Internal Task',
    'wrench',
    'Workshop runs, refuelling and test drives. They are counted in the driver\'s task count.',
    '<button type="button" class="btn btn-primary" id="openAddTaskModal"><i class="fas fa-plus"></i>Add Task</button>'
);
if ($formError) { echo '<div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>' . h($formError) . '</span></div>'; }

if ($isAA && $assignId && ($at = $tc->getTask($assignId)) && $at['task_source'] === Task::INTERNAL && in_array($at['status'], [Task::WAITING, Task::REJECTED], true)):
    $rec = (new RecommendationService())->recommendDrivers($at['licence_required'], $at['start_datetime'], $at['end_datetime'], ['except_task' => [$assignId]]);
    cardStart('Assign Driver: ' . $at['task_type'] . ', ' . fmtPeriod($at['start_datetime'], $at['end_datetime']) . ', ' . $at['plate_no'], 'user-plus', 'border-primary');
    if ($at['reject_reason']) { echo '<div class="alert alert-soft alert-warning mb-3 text-sm"><i class="fas fa-rotate-left"></i><span>Returned by the Head of Admin: ' . h($at['reject_reason']) . '</span></div>'; }
    ?>
    <p class="mb-3 text-sm"><?= h($at['description']) ?></p>
    <form method="post" class="mb-4 flex flex-wrap items-end gap-2" data-outside-check>
        <input type="hidden" name="action" value="assign"><input type="hidden" name="task_id" value="<?= $assignId ?>">
        <div><label class="mb-1 block text-sm font-medium" for="driver_id">Driver</label><select class="select w-96 max-w-full" id="driver_id" name="driver_id" required><?= driverOptionsHtml($rec) ?></select></div>
        <button class="btn btn-primary" type="submit" <?= $rec['ranked'] ? '' : 'disabled' ?>><i class="fas fa-paper-plane"></i>Submit</button><a class="btn btn-ghost" href="internal_tasks.php">Cancel</a>
    </form>
    <?= $renderAssignCards($rec) ?>
    <?php cardEnd();
endif;
?>

<form method="get" class="mb-4 flex flex-wrap items-end gap-2">
    <div><label class="mb-1 block text-xs font-medium" for="f_date">Date</label><input type="date" class="input input-sm" id="f_date" name="date" value="<?= h($fDate) ?>"></div>
    <div><label class="mb-1 block text-xs font-medium" for="f_type">Task type</label><select class="select select-sm" id="f_type" name="type"><option value="">All types</option><?php foreach (Task::INTERNAL_TYPES as $k): ?><option value="<?= h($k) ?>" <?= $fType === $k ? 'selected' : '' ?>><?= h($k) ?></option><?php endforeach; ?></select></div>
    <div><label class="mb-1 block text-xs font-medium" for="f_status">Status</label><select class="select select-sm" id="f_status" name="status"><option value="">All statuses</option><?php foreach ($statuses as $s): ?><option value="<?= h($s) ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-filter"></i>Filter</button><a class="btn btn-sm btn-ghost" href="internal_tasks.php">Reset</a>
</form>
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table [&_tbody_tr:hover]:bg-base-200/60">
<thead><tr><th>Date and time</th><th>Task type</th><th>Vehicle</th><th>Driver</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
<?php foreach ($tasks as $t): $tid = (int)$t['task_id']; $open = !in_array($t['status'], [Task::COMPLETED, Task::CANCELLED], true); ?>
<tr>
    <?= taskRowCells($t) ?>
    <td><?= h($t['driver_name'] ?? '-') ?></td>
    <td><?= taskStatusBadge($t['status']) ?><?php if ($t['status'] === Task::REJECTED && $t['reject_reason']): ?><div class="text-xs text-error">Returned: <?= h($t['reject_reason']) ?></div><?php endif; ?><div class="max-w-56 truncate text-xs text-base-content/60" title="<?= h($t['description']) ?>"><?= h($t['description']) ?></div></td>
    <td class="text-end whitespace-nowrap">
        <a class="btn btn-sm btn-ghost" href="task.php?id=<?= $tid ?>">View</a>
        <?php if ($isAA && $t['status'] === Task::WAITING && !empty($t['driver_id']) && strtotime($t['start_datetime']) > time()): ?><a class="btn btn-sm btn-primary" href="replace_driver.php?task=<?= $tid ?>"><i class="fas fa-user-pen"></i>Replace Driver</a>
        <?php elseif ($isAA && in_array($t['status'], [Task::WAITING, Task::REJECTED], true) && strtotime($t['start_datetime']) > time()): ?><a class="btn btn-sm btn-primary" href="?assign=<?= $tid ?>" data-assign-modal="<?= $tid ?>"><i class="fas fa-user-plus"></i>Assign Driver</a><?php endif; ?>
        <?php if ($open): ?><a class="btn btn-sm btn-outline" href="?edit=<?= $tid ?>" aria-label="Edit"><i class="fas fa-pen"></i></a>
        <form method="post" class="inline"><input type="hidden" name="action" value="delete"><input type="hidden" name="task_id" value="<?= $tid ?>">
            <button class="btn btn-sm btn-outline btn-error" type="submit" aria-label="Delete" data-confirm="<?= h($t['task_type'] . ', ' . fmtPeriod($t['start_datetime'], $t['end_datetime'])) ?>. The vehicle is freed<?= $t['driver_id'] ? ' and the driver is notified' : '' ?>." data-confirm-title="Delete this task?" data-confirm-button="Confirm" data-confirm-tone="danger"><i class="fas fa-trash"></i></button></form><?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$tasks): ?><?= emptyRow(6) ?><?php endif; ?>
</tbody></table></div></div>

<?php $taskModalOpen = ($editId > 0 || $formError !== null); ?>
<div class="ad-backdrop<?= $taskModalOpen ? ' is-open' : '' ?>" id="taskBackdrop" aria-hidden="<?= $taskModalOpen ? 'false' : 'true' ?>"></div>
<aside class="ad-drawer<?= $taskModalOpen ? ' is-open' : '' ?>" id="taskModal" role="dialog" aria-modal="true" aria-label="<?= $editId ? 'Edit task' : 'Add Task' ?>" <?= $taskModalOpen ? '' : 'inert ' ?>aria-hidden="<?= $taskModalOpen ? 'false' : 'true' ?>">
    <div class="flex items-center justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <h2 class="text-lg font-extrabold"><i class="fas fa-<?= $editId ? 'pen' : 'plus' ?> me-2 text-primary"></i><?= $editId ? 'Edit task' : 'Add Task' ?></h2>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-task-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" class="flex min-h-0 flex-1 flex-col overflow-hidden" id="taskForm" novalidate>
        <input type="hidden" name="action" value="save"><input type="hidden" name="task_id" value="<?= $editId ?>">
        <div class="grid min-h-0 flex-1 grid-cols-12 gap-4 overflow-y-auto p-5 content-start" style="max-height: calc(90vh - 9.5rem);">
            <?php if ($formError): ?>
            <div class="col-span-12"><div class="alert alert-soft alert-error text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div></div>
            <?php endif; ?>
            <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="task_type">Task type</label>
                <select class="select w-full<?= errClass($errors, 'task_type', 'select') ?>" id="task_type" name="task_type"><?php foreach (Task::INTERNAL_TYPES as $k): ?><option value="<?= h($k) ?>" <?= $form['task_type'] === $k ? 'selected' : '' ?>><?= h($k) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'task_type') ?></div>
            <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="task_date">Date</label>
                <input type="date" class="input w-full<?= errClass($errors, 'task_date') ?>" id="task_date" name="task_date" min="<?= date('Y-m-d') ?>" value="<?= h($form['task_date']) ?>" required><?= fieldError($errors, 'task_date') ?></div>
            <div class="col-span-6"><label class="mb-1 block text-sm font-medium" for="start_time">Start time</label>
                <input type="time" class="input w-full<?= errClass($errors, 'start_time') ?>" id="start_time" name="start_time" value="<?= h($form['start_time']) ?>" required><?= fieldError($errors, 'start_time') ?></div>
            <div class="col-span-6"><label class="mb-1 block text-sm font-medium" for="end_time">End time</label>
                <input type="time" class="input w-full<?= errClass($errors, 'end_time') ?>" id="end_time" name="end_time" value="<?= h($form['end_time']) ?>" required><?= fieldError($errors, 'end_time') ?></div>
            <div class="col-span-12"><label class="mb-1 block text-sm font-medium" for="vehicle_id">Vehicle</label>
                <select class="select w-full<?= errClass($errors, 'vehicle_id', 'select') ?>" id="vehicle_id" name="vehicle_id" required><option value="">Select the vehicle</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int)$v['vehicle_id'] ?>" <?= (int)$form['vehicle_id'] === (int)$v['vehicle_id'] ? 'selected' : '' ?>><?= h($v['plate_no'] . ' - ' . $v['type'] . ' ' . $v['brand'] . ' ' . $v['model']) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'vehicle_id') ?></div>
            <div class="col-span-12"><label class="mb-1 block text-sm font-medium" for="description">Purpose / Description</label>
                <input class="input w-full<?= errClass($errors, 'description') ?>" id="description" name="description" maxlength="255" required value="<?= h($form['description']) ?>" placeholder="e.g. Hantar & ambil pelajar ke dobi layan diri / Service 20,000 km"><?= fieldError($errors, 'description') ?></div>
            <div class="col-span-12"><label class="mb-1 block text-sm font-medium" for="locations">Locations <span class="text-xs font-normal text-base-content/70">(optional, one per line)</span></label>
                <div class="relative">
                    <textarea class="textarea w-full" id="locations" name="locations" rows="2" placeholder="1. Cleanpro, BSP&#10;2. Smart Laundry, BSP"
                              autocomplete="off" aria-autocomplete="list" aria-controls="locSuggest" aria-expanded="false" aria-describedby="locHint"><?= h($form['locations']) ?></textarea>
                    <ul id="locSuggest" role="listbox" aria-label="Location suggestions" class="absolute inset-x-0 top-full z-30 mt-1 hidden max-h-56 overflow-y-auto rounded-box border border-base-300 bg-base-100 p-1 shadow-lg"></ul>
                </div>
                <?php if ($places['locations']): ?>
                <div class="mt-2 flex flex-wrap items-center gap-1.5" id="locChips">
                    <span class="text-xs text-base-content/60">Often used:</span>
                    <?php foreach (array_slice($places['locations'], 0, 8) as $pl): ?>
                    <button type="button" class="loc-chip" data-place="<?= h($pl) ?>"><i class="fas fa-plus text-[0.6rem]" aria-hidden="true"></i><?= h($pl) ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="mt-1 text-xs text-base-content/70" id="locHint" aria-live="polite"><?= $places['locations'] ? 'Type 2 letters on a line to see places used before.' : 'Places you type are suggested the next time.' ?></div>
            </div>
            <div class="col-span-12"><label class="mb-1 block text-sm font-medium" for="waiting_point">Waiting point <span class="text-xs font-normal text-base-content/70">(optional)</span></label>
                <input class="input w-full" id="waiting_point" name="waiting_point" maxlength="150" value="<?= h($form['waiting_point']) ?>" placeholder="e.g. 1st Cafe" list="waitList" autocomplete="off">
                <datalist id="waitList"><?php foreach ($places['waiting'] as $pl): ?><option value="<?= h($pl) ?>"></option><?php endforeach; ?></datalist></div>
            <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="internal_officer_name">Officer name <span class="text-xs font-normal text-base-content/70">(optional)</span></label>
                <input class="input w-full" id="internal_officer_name" name="internal_officer_name" maxlength="120" value="<?= h($form['internal_officer_name']) ?>" placeholder="e.g. En Aiman &amp; MPP"></div>
            <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="internal_officer_phone">Officer phone <span class="text-xs font-normal text-base-content/70">(optional)</span></label>
                <input class="input w-full" id="internal_officer_phone" name="internal_officer_phone" maxlength="30" value="<?= h($form['internal_officer_phone']) ?>" placeholder="e.g. 012-3456789"></div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <?php if ($editId): ?><a class="btn btn-ghost" href="internal_tasks.php">Cancel</a><?php else: ?><button type="button" class="btn btn-ghost" data-task-close>Cancel</button><?php endif; ?>
            <button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button>
        </div>
    </form>
</aside>

<?php if ($isAA): ?>
<div class="ad-backdrop" id="adBackdrop" aria-hidden="true"></div>
<aside class="ad-drawer" id="adDrawer" role="dialog" aria-modal="true" aria-label="Assign Driver" aria-hidden="true"></aside>
<?php endif; ?>

<script>
/* Locations: suggestions from earlier internal tasks (TaskController::getPlaceSuggestions) */
(function () {
    var places = <?= json_encode($places['locations'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var ta = document.getElementById('locations'), list = document.getElementById('locSuggest'), hint = document.getElementById('locHint');
    if (!ta || !list) { return; }
    var items = [], active = -1;
    var strip = function (t) { return t.replace(/^\s*(\d+\s*[.)]|[-*\u2022])\s*/, '').trim(); };

    function lines() { return ta.value.split('\n'); }
    function usedKeys() { return lines().map(function (l) { return strip(l).toLowerCase(); }).filter(Boolean); }
    function lineAtCaret() {
        var pos = ta.selectionStart, start = ta.value.lastIndexOf('\n', pos - 1) + 1, end = ta.value.indexOf('\n', pos);
        return { start: start, end: end < 0 ? ta.value.length : end };
    }
    function numberFor(start) { return ta.value.slice(0, start).split('\n').filter(function (l) { return strip(l) !== ''; }).length + 1; }
    function changed() { ta.dispatchEvent(new Event('input', { bubbles: true })); refreshChips(); }

    function close() { list.classList.add('hidden'); list.innerHTML = ''; items = []; active = -1; ta.setAttribute('aria-expanded', 'false'); }
    function render() {
        list.innerHTML = '';
        items.forEach(function (p, i) {
            var li = document.createElement('li');
            li.id = 'locOpt' + i; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', i === active ? 'true' : 'false');
            li.className = 'cursor-pointer rounded-field px-3 py-2 text-sm' + (i === active ? ' bg-primary text-primary-content' : ' hover:bg-base-200');
            li.innerHTML = '<i class="fas fa-location-dot me-2 opacity-60" aria-hidden="true"></i>';
            li.appendChild(document.createTextNode(p));
            li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(p); });
            list.appendChild(li);
        });
        list.classList.toggle('hidden', !items.length);
        ta.setAttribute('aria-expanded', items.length ? 'true' : 'false');
        if (active >= 0) { ta.setAttribute('aria-activedescendant', 'locOpt' + active); } else { ta.removeAttribute('aria-activedescendant'); }
    }
    function suggest() {
        var ln = lineAtCaret(), q = strip(ta.value.slice(ln.start, ln.end)).toLowerCase();
        if (q.length < 2) { close(); return; }
        var used = usedKeys();
        items = places.filter(function (p) { var k = p.toLowerCase(); return k.indexOf(q) !== -1 && k !== q && used.indexOf(k) === -1; }).slice(0, 6);
        active = items.length ? 0 : -1;
        render();
    }
    function pick(place) {
        var ln = lineAtCaret(), text = numberFor(ln.start) + '. ' + place;
        ta.value = ta.value.slice(0, ln.start) + text + ta.value.slice(ln.end);
        var caret = ln.start + text.length;
        ta.setSelectionRange(caret, caret);
        ta.focus(); close(); changed();
        hint.textContent = place + ' added.';
    }
    function addLine(place) {
        var v = ta.value.replace(/\s+$/, ''), n = v === '' ? 1 : v.split('\n').filter(function (l) { return strip(l) !== ''; }).length + 1;
        ta.value = (v === '' ? '' : v + '\n') + n + '. ' + place;
        ta.rows = Math.max(2, Math.min(6, ta.value.split('\n').length));
        changed();
        hint.textContent = place + ' added.';
    }
    function refreshChips() {
        var used = usedKeys();
        document.querySelectorAll('#locChips .loc-chip').forEach(function (b) {
            var on = used.indexOf(b.dataset.place.toLowerCase()) !== -1;
            b.disabled = on; b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    ta.addEventListener('input', function (e) { if (e.isTrusted) { suggest(); refreshChips(); } });
    ta.addEventListener('click', suggest);
    ta.addEventListener('blur', function () { setTimeout(close, 120); });
    ta.addEventListener('keydown', function (e) {
        if (!items.length) { return; }
        if (e.key === 'ArrowDown') { e.preventDefault(); active = (active + 1) % items.length; render(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); active = (active - 1 + items.length) % items.length; render(); }
        else if ((e.key === 'Enter' || e.key === 'Tab') && active >= 0) { e.preventDefault(); pick(items[active]); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    });
    document.querySelectorAll('#locChips .loc-chip').forEach(function (b) {
        b.addEventListener('click', function () { addLine(b.dataset.place); });
    });
    refreshChips();
})();

(function () {
    var tbd = document.getElementById('taskBackdrop');
    var tm = document.getElementById('taskModal');
    var openBtn = document.getElementById('openAddTaskModal');

    function openTaskModal() {
        if (!tbd || !tm) { return; }
        tbd.classList.add('is-open');
        tm.classList.add('is-open');
        tm.setAttribute('aria-hidden', 'false'); tm.inert = false;
        document.body.style.overflow = 'hidden';
    }
    function closeTaskModal() {
        if (!tbd || !tm) { return; }
        tbd.classList.remove('is-open');
        tm.classList.remove('is-open');
        tm.setAttribute('aria-hidden', 'true'); tm.inert = true;
        document.body.style.overflow = '';
    }
    if (openBtn) { openBtn.addEventListener('click', openTaskModal); }
    if (tbd) { tbd.addEventListener('click', closeTaskModal); }
    document.querySelectorAll('[data-task-close]').forEach(function (el) { el.addEventListener('click', closeTaskModal); });

    var bd = document.getElementById('adBackdrop');
    var dr = document.getElementById('adDrawer');
    function closeDrawer() {
        if (!bd || !dr) { return; }
        bd.classList.remove('is-open');
        dr.classList.remove('is-open');
        dr.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    var t = window.uisT || function (s) { return s; };
    async function loadDrawer(url) {
        if (!bd || !dr) { return; }
        bd.classList.add('is-open');
        dr.classList.add('is-open');
        dr.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        dr.innerHTML = '<div class="flex flex-1 items-center justify-center gap-2 text-sm text-base-content/65"><span class="loading loading-spinner loading-md text-primary"></span><span>' + t('Loading...') + '</span></div>';
        try {
            var res = await fetch(url, { cache: 'no-store' });
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            dr.innerHTML = await res.text();
            dr.querySelectorAll('script').forEach(function (old) {
                var s = document.createElement('script');
                s.textContent = old.textContent;
                old.replaceWith(s);
            });
            dr.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
        } catch (err) {
            dr.innerHTML = '<div class="p-6 text-sm text-error">' + t('Unable to load assignment form.') + ' <button type="button" class="btn btn-xs ms-2" data-drawer-close>' + t('Close') + '</button></div>';
            dr.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
        }
    }
    document.querySelectorAll('[data-assign-modal]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
            e.preventDefault();
            loadDrawer('internal_tasks.php?assign=' + encodeURIComponent(a.dataset.assignModal) + '&drawer=1');
        });
    });
    if (bd) { bd.addEventListener('click', closeDrawer); }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (dr && dr.classList.contains('is-open')) { closeDrawer(); }
            if (tm && tm.classList.contains('is-open')) { closeTaskModal(); }
        }
    });
})();
</script>
<?php adminPageEnd(); ?>
