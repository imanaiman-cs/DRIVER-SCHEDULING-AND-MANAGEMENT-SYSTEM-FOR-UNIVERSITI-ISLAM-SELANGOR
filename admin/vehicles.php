<?php
// ============================================================
// admin/vehicles.php  -  View Layer: VehicleUI (SDD_CLASS_103) displayVehicleList() - UC002 Manage Vehicle: list (plate number, type, seating capacity, status),
// filter by vehicle type or status, Add Vehicle, View, Edit, Deactivate.
// ============================================================
$current_page = 'vehicles.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$vc = new VehicleController();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'deactivate') {
    $id = (int)($_POST['vehicle_id'] ?? 0);
    $res = $vc->deactivateVehicle($id);
    redirectWithResult($res, $res['ok'] ? 'vehicles.php' : 'view_vehicle.php?id=' . $id);
}
$type = in_array($_GET['type'] ?? '', Vehicle::TYPES, true) ? $_GET['type'] : '';
$status = in_array($_GET['status'] ?? '', [Vehicle::ACTIVE, Vehicle::MAINTENANCE, Vehicle::INACTIVE], true) ? $_GET['status'] : '';
$rows = $vc->listVehicles(['type' => $type, 'status' => $status]);
$allForCounts = $vc->listVehicles(['status' => $status]);
$typeCounts = array_count_values(array_column($allForCounts, 'type'));
$chipUrl = fn(string $t) => ($qs = http_build_query(array_filter(['type' => $t, 'status' => $status]))) !== '' ? 'vehicles.php?' . $qs : 'vehicles.php';
adminPageStart('Vehicle');
pageHeader('Vehicle', 'bus', 'Cars, MPVs, vans, buses and lorries. A vehicle is never deleted: deactivate it.', '<a class="btn btn-primary" href="add_vehicle.php" data-form-modal="add_vehicle.php?modal=1"><i class="fas fa-plus"></i>Add Vehicle</a>');
?>
<div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
    <nav class="curated-chips" aria-label="Filter by vehicle type">
        <a class="curated-chip <?= $type === '' ? 'is-active' : '' ?>" href="<?= h($chipUrl('')) ?>">All <span class="curated-chip-count"><?= count($allForCounts) ?></span></a>
        <?php foreach (Vehicle::TYPES as $t): ?>
        <a class="curated-chip <?= $type === $t ? 'is-active' : '' ?>" href="<?= h($chipUrl($t)) ?>"><?= h($t) ?><?php if (!empty($typeCounts[$t])): ?> <span class="curated-chip-count"><?= (int)$typeCounts[$t] ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" class="flex flex-wrap items-center gap-2 shrink-0">
        <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= h($type) ?>"><?php endif; ?>
        <select class="select select-sm rounded-full" id="status" name="status" aria-label="Status" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <?php foreach ([Vehicle::ACTIVE, Vehicle::MAINTENANCE, Vehicle::INACTIVE] as $s): ?><option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
        </select>
        <?php if ($type !== '' || $status !== ''): ?><a class="btn btn-sm btn-ghost" href="vehicles.php">Reset</a><?php endif; ?>
    </form>
</div>
<?php if (!$rows): ?>
<div class="card border border-base-300 bg-base-100 p-10 text-center text-sm text-base-content/60">No record is found.</div>
<?php else: ?>
<div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
<?php foreach ($rows as $v): $id = (int)$v['vehicle_id']; ?>
    <div class="group curated-frame flex flex-col">
        <a href="view_vehicle.php?id=<?= $id ?>" class="relative block aspect-[16/10] w-full overflow-hidden bg-base-200">
            <img src="<?= h(vehiclePhotoUrl($v['photo'] ?? null, $v['type'])) ?>" alt="<?= h($v['brand'] . ' ' . $v['model'] . ' (' . $v['plate_no'] . ')') ?>" class="h-full w-full object-cover object-center transition duration-500 ease-out group-hover:scale-105">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/45 via-transparent to-black/20"></div>
            <span class="absolute top-3 right-3 shadow-sm"><?= vehicleStatusBadge($v['status']) ?></span>
            <span class="curated-glass-tag absolute bottom-3 left-3"><?= h($v['type']) ?> &middot; <?= (int)$v['capacity'] ?> seats</span>
        </a>
        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <a href="view_vehicle.php?id=<?= $id ?>" class="block truncate py-0.5 font-semibold text-base leading-snug hover:text-primary"><?= h($v['brand'] . ' ' . $v['model']) ?></a>
                    <div class="mt-0.5 text-xs text-base-content/60">
                        Licence <?= h($v['licence_required']) ?><?php if (!empty($v['fuel_type'])): ?> &middot; <?= h($v['fuel_type']) ?><?php endif; ?>
                    </div>
                </div>
                <a href="view_vehicle.php?id=<?= $id ?>" class="shrink-0"><?= plate($v['plate_no']) ?></a>
            </div>

            <div class="grid grid-cols-2 gap-2 rounded-xl bg-base-200/70 p-2.5 text-xs">
                <div>
                    <div class="text-base-content/70">Mileage</div>
                    <div class="mt-0.5 font-semibold tabular-nums"><?= number_format((int)$v['current_mileage']) ?> km</div>
                </div>
                <div>
                    <div class="text-base-content/70">Fuel</div>
                    <div class="mt-0.5 font-semibold"><?= h($v['fuel_level']) ?></div>
                </div>
            </div>

            <div class="mt-auto flex flex-wrap items-center justify-end gap-1.5 border-t border-base-300/70 pt-3">
                <a class="btn btn-sm btn-outline" href="view_vehicle.php?id=<?= $id ?>">View</a>
                <?php if ($v['status'] !== Vehicle::INACTIVE): ?>
                <a class="btn btn-sm btn-outline" href="edit_vehicle.php?id=<?= $id ?>" data-form-modal="edit_vehicle.php?id=<?= $id ?>&modal=1"><i class="fas fa-pen"></i>Edit</a>
                <form method="post" class="inline"><input type="hidden" name="action" value="deactivate"><input type="hidden" name="vehicle_id" value="<?= $id ?>">
                    <button class="btn btn-sm btn-outline btn-error" type="submit" data-confirm="<?= h($v['plate_no']) ?> will no longer be offered for requests. Its records remain." data-confirm-title="Deactivate this vehicle?" data-confirm-button="Confirm" data-confirm-tone="danger"><i class="fas fa-ban"></i>Deactivate</button></form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php adminPageEnd(); ?>
