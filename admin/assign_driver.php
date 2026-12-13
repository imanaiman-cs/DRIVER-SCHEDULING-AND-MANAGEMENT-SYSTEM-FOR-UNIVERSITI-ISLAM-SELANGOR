<?php
// ============================================================
// admin/assign_driver.php  -  View Layer: AssignmentUI (SDD_CLASS_106) - UC003 Assign Request Task (includes UC009)
//   displayWaitingList(Request): requests waiting for driver assignment, Urgent requests at the top
//   a request: its details and the units reserved for it; for each unit select the vehicle, then a driver for the
//   outbound and for the return trip from the recommended drivers (A1 Same Driver for Return Trip; A2 a driver
//   outside the recommendation needs a confirmation); displayVendorForm() for vendor buses (A3); distance and charge
//   of a Personal request (A4, A5)
//   submitAssignment() -> AssignmentController::assignRequestTask -> Driver Assigned -> Head of Admin (UC026)
// ============================================================
$current_page = 'assign_driver.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$me = currentUser();
$ac = new AssignmentController();
$rc = new RequestController();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id) {
    $plan = [];
    foreach ((array)($_POST['plan'] ?? []) as $resID => $p) {
        $p = (array)$p;
        if (!empty($_POST['same'][$resID])) { $p['return'] = $p['outbound'] ?? 0; }
        $plan[(int)$resID] = $p;
    }
    $distance = isset($_POST['distance_km']) && $_POST['distance_km'] !== '' ? (float)$_POST['distance_km'] : null;
    $res = $ac->assignRequestTask($me, $id, $plan, (float)($_POST['task_hours'] ?? 1), $distance, $_FILES);
    if ($res['ok']) { redirectWithResult($res, 'assign_driver.php'); }
    if (!empty($_POST['from_drawer'])) {
        $_SESSION['assign_drawer_err'] = $res['message'];
        header('Location: assign_driver.php?open=' . $id . '&hours=' . urlencode((string)($_POST['task_hours'] ?? '')));
    } else {
        setFlash('danger', $res['message']);
        header('Location: assign_driver.php?id=' . $id . '&hours=' . urlencode((string)($_POST['task_hours'] ?? '')));
    }
    exit();
}

if (!$id) {
    $rows = $ac->listWaiting('Request');
    $replace = $ac->listWaiting('Replacement');
    $tab = ($_GET['tab'] ?? '') === 'replace' ? 'replace' : 'request';
    adminPageStart('Assign Request Task');
    pageHeader('Assign Request Task', 'user-plus', 'Requests approved by the head of the department (and Personal lorry requests) waiting for driver assignment, plus tasks needing a replacement driver.');
    echo tabsNav(['request' => 'New assignments', 'replace' => 'Needs replacement'], $tab, fn($k) => $k === 'request' ? 'assign_driver.php' : 'assign_driver.php?tab=replace', ['request' => count($rows), 'replace' => count($replace)]);
    if ($tab === 'replace') {
        echo '<p class="mb-3 text-sm text-base-content/65">The assigned driver has an approved schedule change or is no longer active. Choose a replacement driver; the Head of Admin approves the replacement.</p>';
        echo '<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Date and time</th><th>Task</th><th>Vehicle</th><th>Previous driver</th><th>Why</th><th></th></tr></thead><tbody>';
        foreach ($replace as $t) {
            echo '<tr>' . taskRowCells($t)
               . '<td>' . h($t['driver_name']) . '<div class="mt-0.5">' . taskStatusBadge($t['status']) . '</div></td>'
               . '<td class="text-sm">' . ($t['driver_status'] !== 'Active' ? 'The driver account is inactive.' : 'Schedule change: ' . h($t['change_reason'])) . '</td>'
               . '<td class="text-end"><a class="btn btn-sm btn-primary" href="replace_driver.php?task=' . (int)$t['task_id'] . '"><i class="fas fa-user-pen"></i>Replace Driver</a></td></tr>';
        }
        if (!$replace) { echo emptyRow(6, 'No task needs a new driver.'); }
        echo '</tbody></table></div></div>';
        adminPageEnd();
        exit();
    }
    if ($replace) {
        echo '<div class="alert alert-soft alert-warning mb-4"><i class="fas fa-user-pen"></i><span><strong>' . count($replace) . ' task(s)</strong> need a replacement driver after an approved schedule change or driver deactivation.</span>'
           . '<a class="btn btn-sm btn-warning" href="assign_driver.php?tab=replace">View Needs replacement</a></div>';
    }
    echo '<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Request</th><th>Requester</th><th>Vehicle</th><th>Departure</th><th>Destination</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td class="font-semibold">#' . (int)$r['request_id'] . urgentBadge($r) . '</td>'
           . '<td>' . h($r['requester_name']) . '<div class="text-xs text-base-content/60">' . h($r['department_name']) . '</div></td>'
           . '<td>' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . ($r['purpose_type'] === Request::PERSONAL ? ' <span class="badge badge-sm badge-secondary">Personal</span>' : '') . '</td>'
           . '<td class="whitespace-nowrap">' . h(fmtDT($r['depart_datetime'])) . '</td><td>' . h($r['destination']) . '</td>'
           . '<td class="text-end"><a class="btn btn-sm btn-primary" href="?id=' . (int)$r['request_id'] . '" data-assign-drawer="' . (int)$r['request_id'] . '">' . ($r['driver_option'] === Request::SELF_DRIVE ? 'Confirm charge' : 'Assign') . '</a></td></tr>';
    }
    if (!$rows) { echo emptyRow(6, 'No request is waiting for driver assignment.'); }
    echo '</tbody></table></div></div>';
    ?>
    <div class="ad-backdrop" id="adBackdrop" aria-hidden="true"></div>
    <aside class="ad-drawer" id="adDrawer" role="dialog" aria-modal="true" aria-label="Assign Request Task" aria-hidden="true"></aside>
    <script>
    (function () {
        var bd = document.getElementById('adBackdrop');
        var dr = document.getElementById('adDrawer');
        function closeDrawer() {
            bd.classList.remove('is-open');
            dr.classList.remove('is-open');
            dr.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
        var t = window.uisT || function (s) { return s; };
        async function loadDrawer(url) {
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
                var durForm = dr.querySelector('#drawerHoursForm');
                if (durForm) {
                    durForm.addEventListener('submit', function (e) {
                        e.preventDefault();
                        var qs = new URLSearchParams(new FormData(durForm)).toString();
                        loadDrawer('assign_driver.php?' + qs + '&drawer=1');
                    });
                }
            } catch (err) {
                dr.innerHTML = '<div class="p-6 text-sm text-error">' + t('Unable to load assignment form.') + ' <button type="button" class="btn btn-xs ms-2" data-drawer-close>' + t('Close') + '</button></div>';
                dr.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
            }
        }
        document.querySelectorAll('[data-assign-drawer]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
                e.preventDefault();
                loadDrawer('assign_driver.php?id=' + encodeURIComponent(a.dataset.assignDrawer) + '&drawer=1');
            });
        });
        bd.addEventListener('click', closeDrawer);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && dr.classList.contains('is-open')) { closeDrawer(); } });
        <?php if (!empty($_GET['open'])): ?>
        loadDrawer('assign_driver.php?id=<?= (int)$_GET['open'] ?>&hours=<?= urlencode((string)($_GET['hours'] ?? '')) ?>&drawer=1');
        <?php endif; ?>
    })();
    </script>
    <?php
    adminPageEnd();
    exit();
}

$r = $rc->getRequestDetails($id);
if (!$r || !$rc->isWaitingForAssignment($r)) {
    setFlash('warning', 'That request is not waiting for driver assignment.');
    header('Location: assign_driver.php');
    exit();
}
$hours = max(0.5, min(24, (float)($_GET['hours'] ?? 0) ?: (float)setting('TASK_DURATION_HOURS')));
$win = $ac->taskWindows($r, $hours);
$units = $ac->requestUnits($r);
$freeVehicles = (new VehicleController())->freeForRequest($r);
$personal = $r['purpose_type'] === Request::PERSONAL;
$selfDrive = $r['driver_option'] === Request::SELF_DRIVE;
$licence = licenceForVehicleType($r['vehicle_type']);
$rs = new RecommendationService();
$recOut = $selfDrive ? null : $rs->recommendDrivers($licence, $win['Outbound'][0], $win['Outbound'][1], ['except_request' => $id]);
$recRet = $selfDrive ? null : $rs->recommendDrivers($licence, $win['Return'][0], $win['Return'][1], ['except_request' => $id]);
// Select Management Driver: available to the Administrative Assistant on any request (never in the normal recommendation)
$allowMgmt = !$selfDrive;
$mgmtOut = $allowMgmt ? $rs->recommendDrivers($licence, $win['Outbound'][0], $win['Outbound'][1], ['except_request' => $id, 'management' => true]) : null;
$mgmtRet = $allowMgmt ? $rs->recommendDrivers($licence, $win['Return'][0], $win['Return'][1], ['except_request' => $id, 'management' => true]) : null;
$savedBuses = VendorBus::findAll();
$vendors = Vendor::findAll();
/** The vendor bus details and the three copies of one unit (UC003 Vendor Bus). */
$vendorFields = function (int $rid) use ($savedBuses, $vendors): string {
    $in = fn(string $name, string $label, string $extra = '') => '<div><label class="mb-1 block text-sm font-medium" for="vb' . $name . $rid . '">' . $label . '</label><input class="input w-full" id="vb' . $name . $rid . '" name="plan[' . $rid . '][' . $name . ']" ' . $extra . '></div>';
    $file = fn(string $name, string $label) => '<div><label class="mb-1 block text-sm font-medium" for="vf' . $name . $rid . '">' . $label . '</label><input type="file" class="file-input file-input-sm w-full" id="vf' . $name . $rid . '" name="' . $name . '[' . $rid . ']" data-max-mb="5" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>';
    $h = '<div data-vendor-box="' . $rid . '"><p class="mb-3 text-sm text-base-content/65">The vendor provides the bus and the driver. No UIS vehicle or driver is assigned. PDF, JPG or PNG, up to 5 MB each.</p>';
    if ($savedBuses) {
        $h .= '<div class="mb-3"><label class="mb-1 block text-sm font-medium" for="vbsaved' . $rid . '">Saved vendor bus (optional)</label><select class="select w-full" id="vbsaved' . $rid . '" name="plan[' . $rid . '][vendor_bus_id]" data-vb-saved="' . $rid . '"><option value="">New vendor bus (enter the details below)</option>';
        foreach ($savedBuses as $b) { $h .= '<option value="' . (int)$b['vendor_bus_id'] . '">' . h($b['vendor_name'] . ' · ' . $b['plate_no'] . ' · driver ' . $b['driver_name']) . '</option>'; }
        $h .= '</select></div>';
    }
    $h .= '<div data-vb-new="' . $rid . '"><div class="grid grid-cols-1 gap-3 md:grid-cols-2">'
        . '<div class="md:col-span-2"><label class="mb-1 block text-sm font-medium" for="vbvendor' . $rid . '">Vendor</label><select class="select w-full" id="vbvendor' . $rid . '" name="plan[' . $rid . '][vendor_id]" data-vb-vendor="' . $rid . '"><option value="">New vendor (enter the details below)</option>';
    foreach ($vendors as $v) { $h .= '<option value="' . (int)$v['vendor_id'] . '">' . h($v['name'] . ' (' . $v['location'] . ')') . '</option>'; }
    $h .= '</select></div>'
        . '<div data-vb-newvendor="' . $rid . '" class="contents">' . $in('vendor_name', 'Vendor name', 'maxlength="150" data-vendor-name-for="' . $rid . '"') . $in('vendor_location', 'Vendor location', 'maxlength="150"') . $in('vendor_phone', 'Vendor phone number', 'maxlength="30"') . '</div>'
        . $in('plate_no', 'Bus plate number', 'maxlength="15" style="text-transform:uppercase" data-vendor-plate-for="' . $rid . '"')
        . $in('driver_name', 'Driver name', 'maxlength="120"') . $in('driver_ic', 'Driver IC number', 'maxlength="20"') . $in('driver_phone', 'Driver phone number', 'maxlength="30"')
        . $file('grant_copy', 'Copy of the grant') . $file('permit_copy', 'Copy of the permit') . $file('licence_copy', 'Copy of the driver licence') . '</div></div></div>';
    return $h;
};
$returned = '';
foreach (array_reverse($r['history']) as $hst) { if (str_starts_with((string)$hst['remark'], 'Driver assignment returned')) { $returned = $hst['remark']; break; } }

$isDrawer = !empty($_GET['drawer']);
if (!$isDrawer) {
    adminPageStart('Assign Request Task');
    pageHeader('Assign request #' . $id, 'user-plus', $r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option'] . ' to ' . $r['destination'],
        '<a class="btn btn-ghost" href="assign_driver.php"><i class="fas fa-arrow-left"></i>Back</a><a class="btn btn-outline" href="../staff/request.php?id=' . $id . '">Request details</a>');
    if ($returned && $r['status'] === Request::APPROVED_BY_HOD) { echo '<div class="alert alert-soft alert-warning mb-5"><i class="fas fa-rotate-left"></i><span>' . h($returned) . '</span></div>'; }
}
?>
<?php if ($isDrawer): ?>
<div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-lg font-extrabold">Assign request #<?= $id ?></h2>
            <?= urgentBadge($r) ?>
            <span class="badge badge-sm badge-ghost"><?= h($r['vehicle_type'] . ' x ' . $r['quantity']) ?></span>
        </div>
        <div class="mt-1 text-xs text-base-content/75">
            <strong><?= h($r['requester_name']) ?></strong> (<?= h($r['department_name']) ?>) &middot; <?= h(fmtDT($r['depart_datetime'])) ?> &rarr; <?= h(fmtDT($r['return_datetime'])) ?>
        </div>
        <div class="mt-0.5 text-xs text-base-content/65 truncate"><i class="fas fa-location-dot me-1 text-primary"></i><?= h($r['destination']) ?> &middot; <?= (int)$r['no_of_passengers'] ?> pax</div>
        <?php if (!$selfDrive): ?>
        <form method="get" id="drawerHoursForm" class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
            <input type="hidden" name="id" value="<?= $id ?>">
            <label class="font-medium text-base-content/70" for="hours">Task duration (hours):</label>
            <input type="number" class="input input-xs w-20" id="hours" name="hours" min="0.5" max="24" step="0.5" value="<?= h($hours) ?>">
            <button class="btn btn-xs btn-outline" type="submit">Update</button>
            <span class="text-base-content/60">Out <?= h(fmtPeriod($win['Outbound'][0], $win['Outbound'][1])) ?> · Ret <?= h(fmtPeriod($win['Return'][0], $win['Return'][1])) ?></span>
        </form>
        <?php endif; ?>
    </div>
    <div class="flex items-center gap-1 shrink-0">
        <a class="btn btn-xs btn-outline" href="../staff/request.php?id=<?= $id ?>" title="Full request details">Details</a>
        <button type="button" class="btn btn-sm btn-ghost btn-square" data-drawer-close aria-label="Close">&times;</button>
    </div>
</div>
<?php if ($returned && $r['status'] === Request::APPROVED_BY_HOD): ?><div class="alert alert-soft alert-warning mx-5 mt-4 mb-0 text-xs"><i class="fas fa-rotate-left"></i><span><?= h($returned) ?></span></div><?php endif; ?>
<div class="min-h-0 flex-1 overflow-y-auto p-5" style="max-height: calc(90vh - 11rem);">
<?php if (!empty($_SESSION['assign_drawer_err'])): $dErr = $_SESSION['assign_drawer_err']; unset($_SESSION['assign_drawer_err']); ?>
    <div class="alert alert-soft alert-error mb-4 text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($dErr) ?></span></div>
<?php endif; ?>
<?php else: ?>
<div class="grid grid-cols-12 gap-5 items-start">
<div class="col-span-12 xl:order-2 xl:col-span-4 xl:sticky xl:top-4 space-y-4">
<?php cardStart('Request', 'file-lines'); ?>
<dl>
    <?= dlRow('Requester', h($r['requester_name']) . '<div class="text-xs text-base-content/60">' . h($r['department_name']) . ' &middot; ' . h($r['requester_phone']) . '</div>') ?>
    <?= dlRow('Departure', h(fmtDT($r['depart_datetime'])) . urgentBadge($r)) ?>
    <?= dlRow('Return', h(fmtDT($r['return_datetime']))) ?>
    <?= dlRow('Destination', h($r['destination']) . '<div class="text-xs">' . h($r['address']) . '</div>') ?>
    <?= dlRow('Pickup location', h($r['pickup_location_name'] ?? '')) ?>
    <?= dlRow('Passengers', (string)(int)$r['no_of_passengers']) ?>
    <?= dlRow('Purpose', h($r['purpose_type']) . ': ' . h($r['purpose'])) ?>
</dl>
<?php if (!$selfDrive): ?>
<form method="get" class="mt-4 flex items-end gap-2">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div><label class="mb-1 block text-sm font-medium" for="hours">Task duration (hours)</label><input type="number" class="input input-sm w-28" id="hours" name="hours" min="0.5" max="24" step="0.5" value="<?= h($hours) ?>"></div>
    <button class="btn btn-sm" type="submit">Update</button>
</form>
<p class="mt-2 text-xs text-base-content/60">Outbound task <?= h(fmtPeriod($win['Outbound'][0], $win['Outbound'][1])) ?>; return task <?= h(fmtPeriod($win['Return'][0], $win['Return'][1])) ?>. The driver is free between them. Increase the duration for a long-distance trip.</p>
<?php endif; ?>
<?php cardEnd(); ?>

<?php if ($units || $selfDrive): ?>
<?php cardStart('Assignment summary', 'clipboard-check'); ?>
    <div id="assignSummary" class="space-y-2 text-xs mb-4">
        <?php if ($selfDrive): ?>
            <div class="text-base-content/75">Self Drive: requester drives the lorry.</div>
        <?php else: $sn = 0; foreach ($units as $u): $rid = (int)$u['unit']; $sn++; ?>
            <div class="rounded-lg border border-base-300 bg-base-200/50 p-2.5 space-y-1" data-sum-unit="<?= $rid ?>">
                <div class="font-bold">Unit <?= $sn ?>: <?= h($u['vehicle_type']) ?><?= $u['is_vendor'] ? ' (Vendor)' : '' ?></div>
                <?php if ($u['is_vendor']): ?>
                <div class="text-base-content/70">Vendor: <span data-sum-vname="<?= $rid ?>">—</span> (<span data-sum-vplate="<?= $rid ?>">—</span>)</div>
                <?php else: ?>
                <div class="text-base-content/70">Vehicle: <strong data-sum-veh="<?= $rid ?>">—</strong></div>
                <div class="text-base-content/70">Outbound: <strong data-sum-out="<?= $rid ?>">Not selected</strong></div>
                <div class="text-base-content/70">Return: <strong data-sum-ret="<?= $rid ?>">Not selected</strong></div>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
    <div class="hidden xl:flex gap-2">
        <a class="btn btn-ghost" href="assign_driver.php">Cancel</a>
        <button class="btn btn-primary flex-1" type="submit" form="assignPlanForm"><i class="fas fa-paper-plane"></i>Submit</button>
    </div>
<?php cardEnd(); ?>
<?php endif; ?>
</div>

<div class="col-span-12 xl:order-1 xl:col-span-8">
<?php endif; ?>
<form method="post" action="assign_driver.php" id="assignPlanForm" enctype="multipart/form-data" data-outside-check novalidate>
    <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="task_hours" value="<?= h($hours) ?>"><?php if ($isDrawer): ?><input type="hidden" name="from_drawer" value="1"><?php endif; ?>
    <?php if ($personal): ?>
    <?php cardStart('Distance and charge (Personal)', 'calculator'); ?>
        <div class="flex flex-wrap items-end gap-4">
            <div><label class="mb-1 block text-sm font-medium" for="distance_km">Round-trip distance (km)</label>
                <input type="number" class="input w-40" id="distance_km" name="distance_km" min="1" step="0.1" value="<?= h($r['distance_km']) ?>" required></div>
            <div class="text-sm">Charge: <strong id="charge"><?= h(money((float)$r['charge'])) ?></strong> <span class="text-xs text-base-content/60">(RM <?= number_format($rc->getChargePerKm(), 2) ?>/km)</span></div>
        </div>
        <p class="mt-2 text-xs text-base-content/60">Correct the distance if the requester's figure is not right; the charge is calculated again.</p>
        <script>document.getElementById('distance_km').addEventListener('input', function () { document.getElementById('charge').textContent = 'RM ' + ((parseFloat(this.value) || 0) * <?= json_encode($rc->getChargePerKm()) ?>).toFixed(2); });</script>
    <?php cardEnd(); ?>
    <?php endif; ?>

    <?php if ($selfDrive): ?>
        <div class="alert alert-soft alert-info mb-5"><i class="fas fa-circle-info"></i><span>Self Drive: the requester drives the lorry. No driver is assigned. Confirm the distance and the charge, then Submit to send the request to the Head of Admin.</span></div>
    <?php else: $n = 0; $uisUnits = []; foreach ($units as $u): $rid = (int)$u['unit']; $n++; ?>
        <?php if ($u['is_vendor']): ?>
            <?php cardStart('Unit ' . $n . ': vendor bus', 'bus'); ?>
            <p class="mb-3 text-sm text-base-content/65">Not enough UIS buses were left, so this bus is hired from a vendor.</p>
            <input type="hidden" name="plan[<?= $rid ?>][use_vendor]" value="1">
            <?= $vendorFields($rid) ?>
            <?php cardEnd(); ?>
        <?php else: $uisUnits[] = ['rid' => $rid, 'num' => $n, 'type' => $u['vehicle_type']]; $free = $freeVehicles; ?>
            <?php cardStart('Unit ' . $n . ': ' . $u['vehicle_type'], 'car-side'); ?>
            <?php if ($u['vehicle_type'] === 'Bus'): ?>
            <label class="mb-3 flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="checkbox checkbox-sm" name="plan[<?= $rid ?>][use_vendor]" value="1" data-use-vendor="<?= $rid ?>">Vendor Bus: hire a bus from a vendor instead of a UIS bus</label>
            <div class="hidden rounded-lg border border-base-300 bg-base-200/40 p-3" data-vendor-wrap="<?= $rid ?>"><?= $vendorFields($rid) ?></div>
            <?php endif; ?>
            <div data-uis-wrap="<?= $rid ?>" class="grid grid-cols-12 gap-4">
                <div class="col-span-12">
                    <label class="mb-1 block text-sm font-medium" for="v<?= $rid ?>">Vehicle</label>
                    <select class="select w-full" id="v<?= $rid ?>" name="plan[<?= $rid ?>][vehicle_id]" data-veh-for="<?= $rid ?>" required>
                        <option value="">Select the vehicle</option>
                        <?php foreach ($free as $i => $fv): ?><option value="<?= (int)$fv['vehicle_id'] ?>" <?= ((int)$u['vehicle_id'] === (int)$fv['vehicle_id'] || (!$u['vehicle_id'] && $i === $n - 1)) ? 'selected' : '' ?>><?= h($fv['plate_no'] . ' ' . $fv['brand'] . ' ' . $fv['model'] . ' (' . $fv['capacity'] . ' seats, ' . number_format((int)$fv['current_mileage']) . ' km, fuel ' . $fv['fuel_level'] . ')') ?></option><?php endforeach; ?>
                    </select>
                    <?php if (!$free): ?><div class="mt-1 text-xs text-error">No <?= h($u['vehicle_type']) ?> is free for this period.</div><?php endif; ?>
                </div>
                <div class="col-span-12 md:col-span-6">
                    <label class="mb-1 block text-sm font-medium" for="o<?= $rid ?>">Outbound trip driver</label>
                    <select class="select w-full" id="o<?= $rid ?>" name="plan[<?= $rid ?>][outbound]" data-out-for="<?= $rid ?>" required><?= driverOptionsHtml($recOut) ?><?= $allowMgmt ? managementOptionsHtml($mgmtOut) : '' ?></select>
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox checkbox-sm" name="same[<?= $rid ?>]" value="1" data-same="<?= $rid ?>">Same Driver for Return Trip</label>
                </div>
                <div class="col-span-12 md:col-span-6" data-ret="<?= $rid ?>">
                    <label class="mb-1 block text-sm font-medium" for="r<?= $rid ?>">Return trip driver</label>
                    <select class="select w-full" id="r<?= $rid ?>" name="plan[<?= $rid ?>][return]" data-ret-for="<?= $rid ?>"><?= driverOptionsHtml($recRet) ?><?= $allowMgmt ? managementOptionsHtml($mgmtRet) : '' ?></select>
                </div>
                <?php if ($allowMgmt): ?>
                <div class="col-span-12 rounded-lg border border-dashed border-primary/40 bg-primary/5 p-3">
                    <button type="button" class="btn btn-sm btn-outline btn-primary" data-mgmt-toggle="<?= $rid ?>"><i class="fas fa-user-tie"></i>Select Management Driver</button>
                    <span class="ms-2 text-xs text-base-content/65">Management drivers are not in the normal recommendation. Select one when needed.</span>
                    <div class="mt-3 hidden" data-mgmt-panel="<?= $rid ?>">
                        <?php if (empty($mgmtOut['ranked'])): ?>
                        <div class="text-sm text-warning">No Management driver is available for this period.</div>
                        <?php else: foreach ($mgmtOut['ranked'] as $m): ?>
                        <button type="button" class="btn btn-xs btn-primary me-1 mb-1" data-mgmt-driver="<?= (int)$m['driver_id'] ?>" data-mgmt-rid="<?= $rid ?>"><?= h($m['name']) ?> (<?= h($m['years']) ?> yrs)</button><?= driverFlagsHtml($m) ?>
                        <?php endforeach; endif; ?>
                        <?php foreach (array_merge($mgmtOut['excluded'] ?? []) as $x): ?><div class="text-xs text-base-content/60"><?= h($x['name']) ?>: <?= h($x['reason']) ?></div><?php endforeach; ?>
                        <div class="mt-1 text-xs text-base-content/60">Selecting a driver fills the outbound and the return trip.</div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php cardEnd(); ?>
        <?php endif; ?>
    <?php endforeach; endif; ?>

    <?php if (!$selfDrive && $recOut && !empty($uisUnits)):
        $renderPickPanel = function (string $tripKey, array $rec) {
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
                $h .= '<button type="button" class="ad-card" data-pick-trip="' . $tripKey . '" data-pick-driver="' . $did . '">'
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
                        . '<td class="text-end"><button type="button" class="btn btn-xs btn-outline btn-primary" data-pick-trip="' . $tripKey . '" data-pick-driver="' . $did . '">Select</button></td></tr>';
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
    ?>
    <?php cardStart('Click to assign driver (licence ' . $licence . ')', 'ranking-star'); ?>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div role="tablist" class="tabs tabs-boxed bg-base-200 p-1">
                <button type="button" role="tab" class="tab tab-sm tab-active" data-trip-tab="out">Outbound</button>
                <button type="button" role="tab" class="tab tab-sm" data-trip-tab="ret">Return</button>
            </div>
            <?php if (count($uisUnits) > 1): ?>
            <div class="flex items-center gap-2 text-xs">
                <span class="font-semibold text-base-content/65">Assigning for:</span>
                <select class="select select-xs" id="activeUnitSel">
                    <?php foreach ($uisUnits as $uu): ?><option value="<?= (int)$uu['rid'] ?>">Unit <?= (int)$uu['num'] ?>: <?= h($uu['type']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <input type="hidden" id="activeUnitSel" value="<?= (int)$uisUnits[0]['rid'] ?>">
            <?php endif; ?>
        </div>
        <div id="tripPanelOut"><?= $renderPickPanel('out', $recOut) ?></div>
        <div id="tripPanelRet" class="hidden"><?= $renderPickPanel('ret', $recRet) ?></div>
        <p class="mt-3 text-xs text-base-content/60">Click any driver card to assign immediately. Ranking: tasks this month <?= h(setting('W_TASKS') * 100) ?>%, weekend tasks <?= h(setting('W_WEEKEND') * 100) ?>%, experience <?= h(setting('W_EXPERIENCE') * 100) ?>%.</p>
    <?php cardEnd(); ?>
    <?php endif; ?>

    <?php if (!$units && !$selfDrive): ?><div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>No vehicle is reserved for this request.</span></div><?php endif; ?>
    <?php if (!$isDrawer): ?>
    <div class="flex justify-end gap-2 xl:hidden"><a class="btn btn-ghost" href="assign_driver.php">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i>Submit</button></div>
    <?php endif; ?>
</form>
</div>
<?php if ($isDrawer): ?>
<div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-200/70 px-5 py-3.5 shrink-0">
    <button type="button" class="btn btn-ghost" data-drawer-close>Cancel</button>
    <button class="btn btn-primary" type="submit" form="assignPlanForm"><i class="fas fa-paper-plane"></i>Submit</button>
</div>
<?php else: ?>
</div>
<?php endif; ?>
<script>
(function () {
    var t = window.uisT || function (s) { return s; };
    var activeUnitEl = document.getElementById('activeUnitSel');
    function activeRid() { return activeUnitEl ? activeUnitEl.value : ''; }

    function syncSummary() {
        document.querySelectorAll('[data-sum-unit]').forEach(function (box) {
            var rid = box.dataset.sumUnit;
            var vSel = document.querySelector('[data-veh-for="' + rid + '"]');
            var oSel = document.querySelector('[data-out-for="' + rid + '"]');
            var rSel = document.querySelector('[data-ret-for="' + rid + '"]');
            var same = document.querySelector('[data-same="' + rid + '"]');
            var vSum = box.querySelector('[data-sum-veh="' + rid + '"]');
            var oSum = box.querySelector('[data-sum-out="' + rid + '"]');
            var rSum = box.querySelector('[data-sum-ret="' + rid + '"]');
            if (vSel && vSum) {
                var vo = vSel.options[vSel.selectedIndex];
                vSum.textContent = (vo && vo.value) ? vo.text.split(' (')[0] : '—';
            }
            if (oSel && oSum) {
                var oo = oSel.options[oSel.selectedIndex];
                oSum.textContent = (oo && oo.value) ? oo.text.split(' (')[0] : t('Not selected');
            }
            if (rSum) {
                if (same && same.checked) {
                    rSum.textContent = oSum ? oSum.textContent + ' (' + t('Same') + ')' : t('Same');
                } else if (rSel) {
                    var ro = rSel.options[rSel.selectedIndex];
                    rSum.textContent = (ro && ro.value) ? ro.text.split(' (')[0] : t('Not selected');
                }
            }
            var vn = document.querySelector('[data-vendor-name-for="' + rid + '"]');
            var vp = document.querySelector('[data-vendor-plate-for="' + rid + '"]');
            var svn = box.querySelector('[data-sum-vname="' + rid + '"]');
            var svp = box.querySelector('[data-sum-vplate="' + rid + '"]');
            if (vn && svn) { svn.textContent = vn.value.trim() || '—'; }
            if (vp && svp) { svp.textContent = vp.value.trim().toUpperCase() || '—'; }
        });

        var rid = activeRid();
        var oSel = rid ? document.querySelector('[data-out-for="' + rid + '"]') : null;
        var rSel = rid ? document.querySelector('[data-ret-for="' + rid + '"]') : null;
        document.querySelectorAll('[data-pick-trip]').forEach(function (btn) {
            var isOut = btn.dataset.pickTrip === 'out';
            var sel = isOut ? oSel : rSel;
            btn.classList.toggle('is-picked', !!(sel && sel.value === btn.dataset.pickDriver));
        });
    }

    document.querySelectorAll('[data-same]').forEach(function (cb) {
        function sync() {
            var box = document.querySelector('[data-ret="' + cb.dataset.same + '"]');
            if (box) { box.classList.toggle('opacity-40', cb.checked); box.querySelector('select').disabled = cb.checked; }
            syncSummary();
        }
        cb.addEventListener('change', sync); sync();
    });

    document.querySelectorAll('[data-veh-for], [data-out-for], [data-ret-for]').forEach(function (el) {
        el.addEventListener('change', syncSummary);
    });
    document.querySelectorAll('[data-vendor-name-for], [data-vendor-plate-for]').forEach(function (el) {
        el.addEventListener('input', syncSummary);
    });
    if (activeUnitEl) { activeUnitEl.addEventListener('change', syncSummary); }

    document.querySelectorAll('[data-trip-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            var t = tab.dataset.tripTab;
            document.querySelectorAll('[data-trip-tab]').forEach(function (b) { b.classList.toggle('tab-active', b === tab); });
            document.getElementById('tripPanelOut').classList.toggle('hidden', t !== 'out');
            document.getElementById('tripPanelRet').classList.toggle('hidden', t !== 'ret');
        });
    });

    document.querySelectorAll('[data-pick-trip]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var rid = activeRid();
            if (!rid) { return; }
            var sel = document.querySelector('[data-' + (btn.dataset.pickTrip === 'out' ? 'out' : 'ret') + '-for="' + rid + '"]');
            if (sel) {
                sel.value = btn.dataset.pickDriver;
                sel.dispatchEvent(new Event('change'));
            }
        });
    });

    // Vendor Bus toggle (a UIS bus unit), the saved bus / saved vendor selects, Select Management Driver
    document.querySelectorAll('[data-use-vendor]').forEach(function (cb) {
        function sync() {
            var rid = cb.dataset.useVendor;
            document.querySelector('[data-vendor-wrap="' + rid + '"]').classList.toggle('hidden', !cb.checked);
            document.querySelector('[data-uis-wrap="' + rid + '"]').classList.toggle('hidden', cb.checked);
        }
        cb.addEventListener('change', sync); sync();
    });
    document.querySelectorAll('[data-vb-saved]').forEach(function (sel) {
        function sync() { document.querySelector('[data-vb-new="' + sel.dataset.vbSaved + '"]').classList.toggle('hidden', sel.value !== ''); }
        sel.addEventListener('change', sync); sync();
    });
    document.querySelectorAll('[data-vb-vendor]').forEach(function (sel) {
        function sync() { document.querySelector('[data-vb-newvendor="' + sel.dataset.vbVendor + '"]').classList.toggle('hidden', sel.value !== ''); }
        sel.addEventListener('change', sync); sync();
    });
    document.querySelectorAll('[data-mgmt-toggle]').forEach(function (b) {
        b.addEventListener('click', function () { document.querySelector('[data-mgmt-panel="' + b.dataset.mgmtToggle + '"]').classList.toggle('hidden'); });
    });
    document.querySelectorAll('[data-mgmt-driver]').forEach(function (b) {
        b.addEventListener('click', function () {
            var rid = b.dataset.mgmtRid;
            ['out', 'ret'].forEach(function (k) {
                var sel = document.querySelector('[data-' + k + '-for="' + rid + '"]');
                if (sel) { sel.value = b.dataset.mgmtDriver; sel.dispatchEvent(new Event('change')); }
            });
        });
    });

    syncSummary();
})();
</script>
<?php if (!$isDrawer) { adminPageEnd(); } ?>
