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
$own = in_array($_GET['ownership'] ?? '', ['uis', 'vendor'], true) ? $_GET['ownership'] : '';
$rows = $vc->listVehicles(['type' => $type, 'status' => $status, 'ownership' => $own]);
adminPageStart('Vehicle');
pageHeader('Vehicle', 'bus', 'Cars, MPVs, vans, buses and lorries. A vehicle is never deleted: deactivate it.', '<a class="btn btn-primary" href="add_vehicle.php"><i class="fas fa-plus"></i>Add Vehicle</a>');
?>
<form method="get" class="mb-4 flex flex-wrap items-end gap-2">
    <div><label class="mb-1 block text-xs font-medium" for="type">Vehicle type</label><select class="select select-sm" id="type" name="type"><option value="">All types</option>
        <?php foreach (Vehicle::TYPES as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
    <div><label class="mb-1 block text-xs font-medium" for="status">Status</label><select class="select select-sm" id="status" name="status"><option value="">All statuses</option>
        <?php foreach ([Vehicle::ACTIVE, Vehicle::MAINTENANCE, Vehicle::INACTIVE] as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select></div>
    <div><label class="mb-1 block text-xs font-medium" for="ownership">Ownership</label><select class="select select-sm" id="ownership" name="ownership"><option value="">All</option>
        <option value="uis" <?= $own === 'uis' ? 'selected' : '' ?>>UIS</option><option value="vendor" <?= $own === 'vendor' ? 'selected' : '' ?>>Vendor</option></select></div>
    <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-filter"></i>Filter</button><a class="btn btn-sm btn-ghost" href="vehicles.php">Reset</a>
</form>
<?php if (!$rows): ?>
<div class="card border border-base-300 bg-base-100 p-8 text-center text-sm text-base-content/60">No record is found.</div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
<?php foreach ($rows as $v): $id = (int)$v['vehicle_id']; $isVendor = !empty($v['is_vendor']); ?>
    <div class="group card overflow-hidden border border-base-300 bg-base-100 shadow-xs transition hover:border-primary/40 hover:shadow-sm">
        <div class="p-3 pb-0">
            <a href="view_vehicle.php?id=<?= $id ?>" class="relative block aspect-[3/2] w-full overflow-hidden rounded-lg bg-base-200 ring-1 ring-base-content/10">
                <img src="<?= h(vehiclePhotoUrl($v['photo'] ?? null, $v['type'])) ?>" alt="<?= h($v['brand'] . ' ' . $v['model'] . ' (' . $v['plate_no'] . ')') ?>" class="h-full w-full object-cover object-center transition duration-300 group-hover:scale-105">
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/20 via-transparent to-black/10"></div>
                <span class="absolute top-2.5 right-2.5 shadow-sm"><?= vehicleStatusBadge($v['status']) ?></span>
                <?php if ($isVendor): ?><span class="badge badge-warning badge-soft badge-xs absolute top-2.5 left-2.5 shadow-sm">Vendor</span><?php endif; ?>
            </a>
        </div>
        <div class="card-body gap-3 p-4 pt-3.5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <a href="view_vehicle.php?id=<?= $id ?>" class="text-base font-bold leading-snug hover:text-primary"><?= h($v['brand'] . ' ' . $v['model']) ?></a>
                    <div class="mt-0.5 text-xs text-base-content/65">
                        <?= h($v['type']) ?> &middot; <?= (int)$v['capacity'] ?> seats &middot; Licence <?= h($v['licence_required']) ?>
                        <?php if (!$isVendor && !empty($v['fuel_type'])): ?> &middot; <?= h($v['fuel_type']) ?><?php endif; ?>
                    </div>
                </div>
                <a href="view_vehicle.php?id=<?= $id ?>" class="shrink-0"><?= plate($v['plate_no']) ?></a>
            </div>

            <?php if ($isVendor): ?>
            <div class="rounded-lg bg-base-200/60 px-3 py-2 text-xs text-base-content/75">
                <span class="text-base-content/55">Vendor:</span> <strong><?= h($v['vendor_name'] ?: '-') ?></strong>
            </div>
            <?php else: ?>
            <div class="grid grid-cols-2 gap-2 rounded-lg bg-base-200/60 p-2.5 text-xs">
                <div>
                    <div class="text-base-content/55">Mileage</div>
                    <div class="mt-0.5 font-semibold tabular-nums"><?= number_format((int)$v['current_mileage']) ?> km</div>
                </div>
                <div>
                    <div class="text-base-content/55">Fuel</div>
                    <div class="mt-0.5 font-semibold"><?= h($v['fuel_level']) ?></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="mt-auto flex flex-wrap items-center justify-end gap-1.5 border-t border-base-200 pt-3">
                <a class="btn btn-sm btn-outline" href="view_vehicle.php?id=<?= $id ?>">View</a>
                <?php if ($v['status'] !== Vehicle::INACTIVE): ?>
                <a class="btn btn-sm btn-outline" href="edit_vehicle.php?id=<?= $id ?>"><i class="fas fa-pen"></i>Edit</a>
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
