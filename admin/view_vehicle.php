<?php
// ============================================================
// admin/view_vehicle.php  -  View Layer: VehicleUI (SDD_CLASS_103) - UC002B vehicle details, current mileage, current fuel level and upcoming bookings.
// Each upcoming booking can be moved to another vehicle (needed before Under Maintenance or Deactivate).
// ============================================================
$current_page = 'view_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::AA]);

$id = (int)($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$vc = new VehicleController();
$v = $vc->getVehicle($id);
if (!$v) { setFlash('danger', 'No record is found.'); header('Location: vehicles.php'); exit(); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'move') {
    redirectWithResult($vc->moveBooking((string)($_POST['kind'] ?? ''), (int)($_POST['booking_id'] ?? 0), (int)($_POST['new_vehicle'] ?? 0), $id), 'view_vehicle.php?id=' . $id . '#bookings');
}
$bookings = $vc->upcomingBookings($id);
$reports = $vc->latestReports($id);
$actions = '<a class="btn btn-ghost" href="vehicles.php"><i class="fas fa-arrow-left"></i>Back</a>';
if ($v['status'] !== Vehicle::INACTIVE) { $actions .= '<a class="btn btn-outline" href="edit_vehicle.php?id=' . $id . '" data-form-modal="edit_vehicle.php?id=' . $id . '&modal=1&return=view"><i class="fas fa-pen"></i>Edit</a>'; }
adminPageStart('Vehicle');
pageHeader($v['plate_no'] . ' ' . $v['brand'] . ' ' . $v['model'], 'bus', $v['type'] . ' · ' . $v['status'], $actions);
?>
<div class="grid grid-cols-12 gap-5">
<div class="col-span-12 flex flex-col lg:col-span-5">
<?php cardStart('Vehicle details', 'circle-info', '!mb-0 flex-1'); ?>
<?php $vehPhotoUrl = vehiclePhotoUrl($v['photo'] ?? null, $v['type']); $vehName = trim($v['brand'] . ' ' . $v['model']); ?>
<button type="button" data-image-preview="<?= h($vehPhotoUrl) ?>" data-image-plate="<?= h($v['plate_no']) ?>" data-image-title="<?= h($vehName) ?>" data-image-sub="<?= h($v['type']) ?>" aria-label="View photo of <?= h($vehName . ' (' . $v['plate_no'] . ')') ?>" class="group relative mb-4 block aspect-[3/2] w-full cursor-zoom-in overflow-hidden rounded-xl bg-base-200 p-0 text-start ring-1 ring-base-content/10">
    <img class="h-full w-full object-cover object-center transition duration-300 group-hover:scale-105" src="<?= h($vehPhotoUrl) ?>" alt="<?= h($vehName . ' (' . $v['plate_no'] . ')') ?>">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/20 via-transparent to-black/10"></div>
    <span class="absolute top-2.5 right-2.5 shadow-sm"><?= vehicleStatusBadge($v['status']) ?></span>
    <span class="img-zoom-hint" aria-hidden="true"><i class="fas fa-magnifying-glass-plus"></i></span>
</button>
<dl>
    <?= dlRow('Plate number', plate($v['plate_no'])) ?>
    <?= dlRow('Vehicle type', h($v['type'])) ?>
    <?= dlRow('Brand / model', h($v['brand'] . ' ' . $v['model'])) ?>
    <?= dlRow('Fuel type', h($v['fuel_type'])) ?>
    <?= dlRow('Seating capacity', (string)(int)$v['capacity']) ?>
    <?= dlRow('Required licence class', h(Driver::LICENCE_CLASSES[$v['licence_required']] ?? $v['licence_required'])) ?>
    <?= dlRow('Current mileage', '<strong>' . number_format((int)$v['current_mileage']) . ' km</strong>') ?>
    <?= dlRow('Current fuel level', '<strong>' . h($v['fuel_level']) . '</strong>') ?>
    <?= dlRow('Status', vehicleStatusBadge($v['status'])) ?>
</dl>
<?php cardEnd(); ?>
</div>
<div class="col-span-12 flex flex-col gap-5 lg:col-span-7" id="bookings">
<?php cardStart('Upcoming bookings (' . count($bookings) . ')', 'calendar-check', '!mb-0'); ?>
<?php if (!$bookings): ?><p class="text-sm text-base-content/60">No upcoming booking.</p><?php endif; ?>
<?php foreach ($bookings as $b): $alts = $vc->alternatives($b, $v); ?>
<div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-200 py-2.5 text-sm last:border-0">
    <div><a class="font-medium link-hover" href="<?= h(SITE_URL . '/' . $b['link']) ?>"><?= h($b['label']) ?></a><div class="text-xs text-base-content/60"><?= h(fmtPeriod($b['start'], $b['end'])) ?></div></div>
    <?php if ($v['status'] !== Vehicle::INACTIVE && $b['kind'] !== 'shortage'): ?>
    <form method="post" class="flex items-center gap-1"><input type="hidden" name="action" value="move"><input type="hidden" name="vehicle_id" value="<?= $id ?>">
        <input type="hidden" name="kind" value="<?= h($b['kind']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
        <label class="sr-only" for="nv<?= h($b['kind'] . $b['id']) ?>">Another vehicle</label>
        <select class="select select-xs w-44" id="nv<?= h($b['kind'] . $b['id']) ?>" name="new_vehicle" required><option value=""><?= $alts ? 'Assign another vehicle' : 'No vehicle free' ?></option>
            <?php foreach ($alts as $a): ?><option value="<?= (int)$a['vehicle_id'] ?>"><?= h($a['plate_no'] . ' ' . $a['brand'] . ' ' . $a['model']) ?></option><?php endforeach; ?></select>
        <button class="btn btn-xs btn-primary" type="submit" <?= $alts ? '' : 'disabled' ?>>Move</button></form>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php cardEnd(); ?>
<?php cardStart('Latest task reports', 'clipboard-check', '!mb-0 flex-1'); ?>
<?php if (!$reports): ?><p class="text-sm text-base-content/60">No report yet.</p><?php endif; ?>
<?php foreach ($reports as $rp): ?>
<div class="border-b border-base-200 py-2 text-sm last:border-0"><span class="font-medium"><?= h(fmtDT($rp['actual_return'])) ?></span> &middot; <?= h($rp['driver_name']) ?> &middot; <?= h(taskTypeLabel($rp)) ?>
    <div class="text-xs text-base-content/65">End mileage <?= number_format((int)$rp['end_mileage']) ?> km, fuel <?= h($rp['fuel_level']) ?>
    <?php if ($rp['vehicle_condition'] === 'Problem'): ?> <span class="badge badge-error badge-xs">Problem: <?= h($rp['problem_type']) ?></span> <?= h($rp['problem_desc']) ?><?php endif; ?></div></div>
<?php endforeach; ?>
<?php cardEnd(); ?>
</div>
</div>
<?php adminPageEnd(); ?>
