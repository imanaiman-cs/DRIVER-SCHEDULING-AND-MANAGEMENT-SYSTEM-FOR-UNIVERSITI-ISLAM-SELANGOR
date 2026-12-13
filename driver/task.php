<?php
// ============================================================
// driver/task.php  -  View Layer: DriverTaskUI (SDD_CLASS_108) displayTaskDetails(), displayReportForm() - one task
//   UC023 step 2   date, time, vehicle, destination with full address, waiting location, purpose, officer name and phone
//   UC022 A1       Request Change: ask to be removed from the task (reason; the Head of Admin decides)
//   UC024A         Create Report after the departure time (actual times, end mileage, fuel level, condition, problem)
//   UC024B / C     View Report / Update Report
// ============================================================
$current_page = 'task.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::DRIVER]);

$did = (int)$_SESSION['user_id'];
$dt = new DriverTaskController();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$t = $id ? $dt->getTaskDetails($did, $id) : null;
if (!$t) {
    setFlash('danger', 'That task was not found.');
    header('Location: tasks.php');
    exit();
}
$report = $dt->getReport($id);
$errors = [];
$formError = null;
$editing = isset($_GET['edit']) && $report && $dt->canUpdateReport($report);
$creating = isset($_GET['report']) && !$report;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'request_change') {
        redirectWithResult($dt->requestScheduleChange($did, ['task_id' => $id, 'reason' => (string)($_POST['reason'] ?? '')]), 'task.php?id=' . $id);
    }
    if ($act === 'report') {
        $res = $report ? $dt->updateReport($did, (int)$report['report_id'], $_POST, $_FILES['photo'] ?? null) : $dt->submitReport($did, $id, $_POST, $_FILES['photo'] ?? null);
        if ($res['ok']) { redirectWithResult($res, 'task.php?id=' . $id); }
        $errors = $res['errors'] ?? [];
        $formError = $res['message'];
        $report ? $editing = true : $creating = true;
    }
}

$pendingChange = $dt->pendingChangeForTask($did, $id);
$point = $dt->getDestinationPoint($t);   // saved pin of the destination (request tasks), or null

/** Google Maps and Waze buttons: to the pin when there is one, otherwise a search for the place text. */
function navButtons(?array $pt, string $query, bool $small = false): string
{
    if ($pt) {
        $ll = sprintf('%.6F,%.6F', $pt['lat'], $pt['lng']);
        $g = 'https://www.google.com/maps/dir/?api=1&destination=' . $ll;
        $w = 'https://waze.com/ul?ll=' . $ll . '&navigate=yes';
    } else {
        $g = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($query);
        $w = 'https://waze.com/ul?q=' . rawurlencode($query) . '&navigate=yes';
    }
    $cls = $small ? 'btn btn-xs' : 'btn btn-sm sm:btn-md';
    return '<a class="' . $cls . ' nav-btn nav-btn-google" href="' . h($g) . '" target="_blank" rel="noopener"><i class="fas fa-map-location-dot" aria-hidden="true"></i>Google Maps</a>'
         . '<a class="' . $cls . ' nav-btn nav-btn-waze" href="' . h($w) . '" target="_blank" rel="noopener"><i class="fas fa-location-arrow" aria-hidden="true"></i>Waze</a>';
}
function telLink(?string $phone): string
{
    if (!$phone) { return ''; }
    return '<a class="btn btn-xs btn-soft btn-success ms-1 align-middle" href="tel:' . h(preg_replace('/[^0-9+]/', '', $phone)) . '"><i class="fas fa-phone" aria-hidden="true"></i>' . h($phone) . '</a>';
}
$canChange = in_array($t['status'], [Task::APPROVED, Task::DRIVER_ASSIGNED], true) && strtotime($t['start_datetime']) > time() && !$pendingChange;
$canReport = $dt->canCreateReport($t, $did);
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($report ? [
    'actual_depart' => date('Y-m-d\TH:i', strtotime($report['actual_depart'])), 'actual_return' => date('Y-m-d\TH:i', strtotime($report['actual_return'])),
    'end_mileage' => $report['end_mileage'], 'fuel_level' => $report['fuel_level'], 'vehicle_condition' => $report['vehicle_condition'],
    'problem_type' => $report['problem_type'], 'problem_desc' => $report['problem_desc'], 'can_be_used' => (string)$report['can_be_used'],
] : ['actual_depart' => date('Y-m-d\TH:i', strtotime($t['start_datetime'])), 'actual_return' => date('Y-m-d\TH:i', min(time(), strtotime($t['end_datetime']))), 'vehicle_condition' => 'Good']);
$v = fn($k) => h($src[$k] ?? '');

$actions = '<a class="btn btn-ghost" href="tasks.php"><i class="fas fa-arrow-left"></i>Back</a>';
if ($canReport && !$creating) { $actions .= '<a class="btn btn-primary" href="task.php?id=' . $id . '&report=1#report"><i class="fas fa-clipboard-check"></i>Create Report</a>'; }
if ($canChange) {
    $actions .= '<form method="post"><input type="hidden" name="action" value="request_change"><button class="btn btn-outline btn-warning" type="submit" data-reason="Tell the Head of Admin why you cannot do this task. If it is approved, the Vehicle Section assigns another driver." data-reason-title="Request Change" data-reason-button="Submit"><i class="fas fa-calendar-xmark"></i>Request Change</button></form>';
}
adminPageStart('Task');
pageHeader(taskTypeLabel($t), 'route', fmtPeriod($t['start_datetime'], $t['end_datetime']), $actions);
if ($pendingChange) { echo '<div class="alert alert-soft alert-warning mb-5"><i class="fas fa-hourglass-half"></i><span>You asked to be removed from this task. Waiting for the Head of Admin.</span></div>'; }
if ($formError) { echo '<div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>' . h($formError) . '</span></div>'; }
?>
<?php $hasMap = $t['task_source'] === Task::REQUEST;   // details and map side by side, the same height on large screens ?>
<div class="grid grid-cols-12 gap-5">
<div class="col-span-12 flex flex-col lg:col-span-6">
<?php cardStart('Task details', 'circle-info', '!mb-0 flex-1'); ?>
<?php
$vehLabel = trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? ''));
if (!empty($t['vehicle_id'])) {
    $vehPhoto = vehiclePhotoUrl($t['vehicle_photo'] ?? null, $t['vehicle_type'] ?? 'Car');
    $vehHtml = '<div class="flex flex-wrap items-center gap-3">'
             . '<button type="button" data-image-preview="' . h($vehPhoto) . '" data-image-plate="' . h($t['plate_no'] ?? '') . '" data-image-title="' . h($vehLabel) . '" data-image-sub="' . h($t['vehicle_type'] ?? '') . '" aria-label="View photo of ' . h($vehLabel . ' (' . ($t['plate_no'] ?? '') . ')') . '" class="group relative block h-16 w-24 shrink-0 cursor-zoom-in overflow-hidden rounded-lg bg-base-200 p-0 text-start ring-1 ring-base-content/10">'
             . '<img src="' . h($vehPhoto) . '" alt="' . h($vehLabel . ' (' . ($t['plate_no'] ?? '') . ')') . '" class="h-full w-full object-cover object-center transition duration-200 group-hover:scale-105">'
             . '<div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/15 via-transparent to-black/10"></div>'
             . '<span class="img-zoom-hint" aria-hidden="true"><i class="fas fa-magnifying-glass-plus"></i></span>'
             . '</button>'
             . '<div class="min-w-0">' . plate($t['plate_no'])
             . '<div class="mt-1 text-sm font-medium">' . h($vehLabel) . '</div>'
             . (!empty($t['vehicle_type']) ? '<div class="text-xs text-base-content/60">' . h($t['vehicle_type']) . '</div>' : '')
             . '</div></div>';
} else {
    $vehHtml = plate($t['plate_no']) . ' ' . h($vehLabel);
}
?>
<dl>
    <?= dlRow('Status', taskStatusBadge($t['status'])) ?>
    <?= dlRow('Date and time', h(fmtPeriod($t['start_datetime'], $t['end_datetime']))) ?>
    <?= dlRow('Task', h(taskTypeLabel($t))) ?>
    <?= dlRow('Vehicle', $vehHtml) ?>
    <?php if ($t['task_source'] === Task::REQUEST): ?>
        <?= dlRow('Destination', '<strong>' . h($t['destination']) . '</strong><div class="text-sm">' . nl2br(h($t['address'])) . '</div>') ?>
        <?= dlRow('Pickup location', h($t['pickup_location_name'] ?? '')) ?>
        <?= dlRow('Purpose', h($t['purpose'])) ?>
        <?= dlRow('Passengers', h($t['no_of_passengers'])) ?>
        <?= dlRow('Officer', h($t['officer_name']) . telLink($t['officer_phone'])) ?>
    <?php elseif ($t['task_source'] === Task::WELFARE): ?>
        <?= dlRow('Duty', '24-hour welfare standby') ?>
    <?php else: ?>
        <?= dlRow('Purpose / Description', h($t['description'] ?: '-')) ?>
        <?php if (!empty($t['locations'])):
            $locHtml = '<ul class="space-y-2">';
            foreach (preg_split('/\R/u', (string)$t['locations']) as $line) {
                $line = trim($line);
                if ($line === '') { continue; }
                $place = trim(preg_replace('/^\s*(\d+\s*[.)]|[-*\x{2022}])\s*/u', '', $line));
                $locHtml .= '<li><div>' . h($line) . '</div>' . ($place !== '' ? '<div class="mt-1 flex flex-wrap gap-1.5">' . navButtons(null, $place, true) . '</div>' : '') . '</li>';
            }
            echo dlRow('Locations', $locHtml . '</ul>');
        endif; ?>
        <?php if (!empty($t['waiting_point'])): ?><?= dlRow('Pickup location', h($t['waiting_point'])) ?><?php endif; ?>
        <?php if (!empty($t['internal_officer_name']) || !empty($t['internal_officer_phone'])): ?><?= dlRow('Officer', h($t['internal_officer_name'] ?? '-') . telLink($t['internal_officer_phone'] ?? null)) ?><?php endif; ?>
    <?php endif; ?>
</dl>
<?php cardEnd(); ?>
</div>
<?php if ($hasMap): ?>
<div class="col-span-12 flex flex-col lg:col-span-6">
<?php cardStart('Destination on the map', 'location-dot', '!mb-0 flex-1'); ?>
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin="">
    <script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
    <div id="taskMap" class="relative z-0 grid h-64 w-full place-items-center overflow-hidden rounded-xl border border-base-300 bg-base-200 md:h-80 lg:h-auto lg:min-h-80 lg:flex-1"
         data-lat="<?= $point ? h(sprintf('%.6F', $point['lat'])) : '' ?>" data-lng="<?= $point ? h(sprintf('%.6F', $point['lng'])) : '' ?>"
         data-name="<?= h($t['destination']) ?>" data-address="<?= h($t['address']) ?>"
         role="img" aria-label="Map of <?= h($t['destination']) ?>">
        <span class="flex items-center gap-2 text-sm text-base-content/60" id="taskMapStatus"><span class="loading loading-spinner loading-sm text-primary"></span><span>Finding the place on the map…</span></span>
    </div>
    <div class="mt-3 flex flex-wrap gap-2"><?= navButtons($point, $t['destination'] . ', ' . $t['address']) ?></div>
    <p class="mt-2 text-xs text-base-content/60">
        <span id="taskMapNote"><?= $point ? 'The pin is the exact place chosen by the requester.' : 'Approximate location, found from the destination and address. Check it before you go.' ?></span>
        <span>Vector map &copy; OpenFreeMap &middot; &copy; OpenStreetMap</span></p>
    <script>
    (function () {
        var el = document.getElementById('taskMap'), status = document.getElementById('taskMapStatus');
        if (!el) { return; }
        var t = window.uisT || function (s) { return s; };
        function fail(msg) {
            el.classList.remove('h-64', 'md:h-80', 'lg:min-h-80', 'lg:flex-1'); el.classList.add('h-auto', 'py-6');
            status.innerHTML = '<i class="fas fa-map-location-dot text-base-content/40"></i><span></span>';
            status.lastChild.textContent = msg;
        }
        function style() { return document.documentElement.getAttribute('data-theme') === 'uis' ? 'https://tiles.openfreemap.org/styles/dark' : 'https://tiles.openfreemap.org/styles/bright'; }
        function show(lat, lng) {
            if (!window.maplibregl) { fail(t('The map could not be loaded. Use the Google Maps or Waze button.')); return; }
            status.remove();
            var map = new maplibregl.Map({ container: el, style: style(), center: [lng, lat], zoom: 15, attributionControl: false, cooperativeGestures: true });
            map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
            var pin = document.createElement('div'); pin.className = 'task-map-pin';
            var label = document.createElement('div'); label.className = 'text-xs font-semibold'; label.textContent = el.dataset.name;
            new maplibregl.Marker({ element: pin }).setLngLat([lng, lat]).setPopup(new maplibregl.Popup({ offset: 16, closeButton: false }).setDOMContent(label)).addTo(map).togglePopup();
            new MutationObserver(function () { map.setStyle(style()); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        }
        var lat = parseFloat(el.dataset.lat), lng = parseFloat(el.dataset.lng);
        if (isFinite(lat) && isFinite(lng)) { show(lat, lng); return; }

        // No saved pin (older request): look the place up by its name, then by the address
        var api = '../api/destination_suggestions.php';
        function get(url) { return fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
        function resolve(it) {
            if (it.lat != null && it.lon != null) { return Promise.resolve(it); }
            if (!it.magicKey) { return Promise.resolve(null); }
            return get(api + '?magicKey=' + encodeURIComponent(it.magicKey) + '&text=' + encodeURIComponent(it.rawText || it.address || it.name))
                .then(function (d) { return d && d.ok && d.lat != null ? d : null; });
        }
        var queries = [el.dataset.name, el.dataset.address, el.dataset.name + ', ' + el.dataset.address].filter(function (q) { return q && q.trim().length >= 3; });
        (function next(i) {
            if (i >= queries.length) { fail(t('This place could not be found on the map. Use the Google Maps or Waze button.')); return; }
            get(api + '?q=' + encodeURIComponent(queries[i].slice(0, 200)))
                .then(function (d) { return d && d.ok && d.items && d.items.length ? resolve(d.items[0]) : null; })
                .then(function (res) { if (res) { show(parseFloat(res.lat), parseFloat(res.lon)); } else { next(i + 1); } })
                .catch(function () { next(i + 1); });
        })(0);
    })();
    </script>
<?php cardEnd(); ?>
</div>
<?php endif; ?>
<div class="col-span-12 flex flex-col<?= $hasMap ? '' : ' lg:col-span-6' ?>" id="report">
<?php if ($creating || $editing): ?>
    <?php cardStart($editing ? 'Update Report' : 'Create Report', 'clipboard-check', $hasMap ? '!mb-0' : '!mb-0 flex-1'); ?>
    <form method="post" enctype="multipart/form-data" class="grid grid-cols-2 gap-4" novalidate>
        <input type="hidden" name="action" value="report"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="col-span-2 text-sm text-base-content/65">Current mileage of <?= plate($t['plate_no']) ?>: <strong><?= number_format((int)$t['current_mileage']) ?> km</strong></div>
        <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="actual_depart">Actual departure time</label>
            <input type="datetime-local" class="input w-full<?= errClass($errors, 'actual_depart') ?>" id="actual_depart" name="actual_depart" value="<?= $v('actual_depart') ?>" required><?= fieldError($errors, 'actual_depart') ?></div>
        <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="actual_return">Actual return time</label>
            <input type="datetime-local" class="input w-full<?= errClass($errors, 'actual_return') ?>" id="actual_return" name="actual_return" value="<?= $v('actual_return') ?>" required><?= fieldError($errors, 'actual_return') ?></div>
        <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="end_mileage">End mileage (km)</label>
            <input type="number" class="input w-full<?= errClass($errors, 'end_mileage') ?>" id="end_mileage" name="end_mileage" min="0" value="<?= $v('end_mileage') ?>" required><?= fieldError($errors, 'end_mileage') ?></div>
        <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="fuel_level">Fuel level</label>
            <select class="select w-full<?= errClass($errors, 'fuel_level', 'select') ?>" id="fuel_level" name="fuel_level" required><option value="">Select</option>
                <?php foreach (Vehicle::FUEL_LEVELS as $f): ?><option value="<?= h($f) ?>" <?= ($src['fuel_level'] ?? '') === $f ? 'selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'fuel_level') ?></div>
        <fieldset class="col-span-2"><legend class="mb-1 text-sm font-medium">Vehicle condition</legend>
            <label class="me-5 inline-flex items-center gap-2"><input type="radio" class="radio radio-sm" name="vehicle_condition" value="Good" <?= ($src['vehicle_condition'] ?? '') === 'Good' ? 'checked' : '' ?>>Good</label>
            <label class="inline-flex items-center gap-2"><input type="radio" class="radio radio-sm radio-error" name="vehicle_condition" value="Problem" <?= ($src['vehicle_condition'] ?? '') === 'Problem' ? 'checked' : '' ?>>Problem</label>
            <?= fieldError($errors, 'vehicle_condition') ?></fieldset>
        <div class="col-span-2 hidden grid-cols-2 gap-4 rounded-lg border border-error/30 bg-error/5 p-3" id="problemBox">
            <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="problem_type">Problem type</label>
                <select class="select w-full<?= errClass($errors, 'problem_type', 'select') ?>" id="problem_type" name="problem_type"><option value="">Select</option>
                    <?php foreach (TaskReport::PROBLEM_TYPES as $pt): ?><option value="<?= h($pt) ?>" <?= ($src['problem_type'] ?? '') === $pt ? 'selected' : '' ?>><?= h($pt) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'problem_type') ?></div>
            <div class="col-span-2 sm:col-span-1"><label class="mb-1 block text-sm font-medium" for="photo">Photo</label>
                <input type="file" class="file-input w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" data-max-mb="5" accept="image/jpeg,image/png,image/webp"><?= fieldError($errors, 'photo') ?></div>
            <div class="col-span-2"><label class="mb-1 block text-sm font-medium" for="problem_desc">Description</label>
                <textarea class="textarea w-full<?= errClass($errors, 'problem_desc', 'textarea') ?>" id="problem_desc" name="problem_desc" rows="2" maxlength="500"><?= $v('problem_desc') ?></textarea><?= fieldError($errors, 'problem_desc') ?></div>
            <fieldset class="col-span-2"><legend class="mb-1 text-sm font-medium">Can the vehicle still be used?</legend>
                <label class="me-5 inline-flex items-center gap-2"><input type="radio" class="radio radio-sm" name="can_be_used" value="1" <?= ($src['can_be_used'] ?? '') === '1' ? 'checked' : '' ?>>Yes</label>
                <label class="inline-flex items-center gap-2"><input type="radio" class="radio radio-sm" name="can_be_used" value="0" <?= ($src['can_be_used'] ?? '') === '0' ? 'checked' : '' ?>>No (the vehicle is set Under Maintenance)</label>
                <?= fieldError($errors, 'can_be_used') ?></fieldset>
        </div>
        <div class="col-span-2 flex justify-end gap-2"><a class="btn btn-ghost" href="task.php?id=<?= $id ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i><?= $editing ? 'Save' : 'Submit' ?></button></div>
    </form>
    <script>
    (function () {
        var box = document.getElementById('problemBox');
        function sync() { var p = document.querySelector('input[name="vehicle_condition"]:checked'); box.classList.toggle('hidden', !p || p.value !== 'Problem'); box.classList.toggle('grid', !!p && p.value === 'Problem'); }
        document.querySelectorAll('input[name="vehicle_condition"]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    })();
    </script>
    <?php cardEnd(); ?>
<?php elseif ($report): ?>
    <?php cardStart('Task Report', 'clipboard-check', $hasMap ? '!mb-0' : '!mb-0 flex-1'); ?>
    <dl>
        <?= dlRow('Actual departure', h(fmtDT($report['actual_depart']))) ?>
        <?= dlRow('Actual return', h(fmtDT($report['actual_return']))) ?>
        <?= dlRow('End mileage', '<strong>' . number_format((int)$report['end_mileage']) . ' km</strong>') ?>
        <?= dlRow('Fuel level', h($report['fuel_level'])) ?>
        <?= dlRow('Vehicle condition', $report['vehicle_condition'] === 'Good' ? '<span class="badge badge-success">Good</span>' : '<span class="badge badge-error">Problem: ' . h($report['problem_type']) . '</span><div class="mt-1 text-sm">' . h($report['problem_desc']) . '</div><div class="text-xs">' . ($report['can_be_used'] ? 'Can still be used' : 'Cannot be used') . '</div>') ?>
        <?php if ($report['photo']): ?><?= dlRow('Photo', '<a href="' . h(SITE_URL . '/' . $report['photo']) . '" target="_blank" rel="noopener"><img class="max-h-40 rounded" src="' . h(SITE_URL . '/' . $report['photo']) . '" alt="Photo of the problem"></a>') ?><?php endif; ?>
    </dl>
    <?= reportHistoryHtml($dt->getReportHistory((int)$report['report_id'])) ?>
    <?php if ($dt->canUpdateReport($report)): ?><a class="btn btn-sm btn-outline mt-3" href="task.php?id=<?= $id ?>&edit=1#report"><i class="fas fa-pen"></i>Edit</a>
    <?php else: ?><p class="mt-3 text-xs text-base-content/60">A report can only be corrected on the day it was submitted.</p><?php endif; ?>
    <?php cardEnd(); ?>
<?php elseif ($t['status'] === Task::APPROVED): ?>
    <div class="alert alert-soft alert-info"><i class="fas fa-circle-info"></i><span><?= strtotime($t['start_datetime']) > time() ? 'You can create the report after the departure time.' : 'Create the report after the trip.' ?></span></div>
<?php endif; ?>
</div>
</div>
<?php adminPageEnd(); ?>
