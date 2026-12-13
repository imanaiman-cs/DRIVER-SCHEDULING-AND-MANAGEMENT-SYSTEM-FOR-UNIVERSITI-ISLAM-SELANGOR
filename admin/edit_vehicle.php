<?php
// ============================================================
// admin/edit_vehicle.php  -  View Layer: VehicleUI (SDD_CLASS_103) displayVehicleForm() - UC002C Update Vehicle: current fuel level, current mileage and status
// (Active / Under Maintenance). A lower mileage is refused. Under Maintenance with upcoming bookings is refused:
// the bookings are listed on the vehicle page to move each one to another vehicle.
// Supports ?modal=1 for rendering inside the shared .ad-drawer popup.
// ============================================================
$current_page = 'edit_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$isModal = !empty($_GET['modal']) || !empty($_POST['_modal']);
$returnTo = ($_GET['return'] ?? $_POST['_return'] ?? '') === 'view' ? 'view' : 'list';
$id = (int)($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$vc = new VehicleController();
$v = $vc->getVehicle($id);
if (!$v || $v['status'] === Vehicle::INACTIVE) {
    if ($isModal) {
        echo '<div class="p-6 text-sm text-warning">Only an active vehicle can be updated. <button type="button" class="btn btn-xs ms-2" data-modal-close>Close</button></div>';
        exit();
    }
    setFlash('warning', 'Only an active vehicle can be updated.'); header('Location: vehicles.php'); exit();
}
$errors = []; $formError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = $vc->updateVehicle($id, $_POST, $_FILES['photo'] ?? null);
    if ($res['ok']) {
        $dest = $returnTo === 'view' ? 'view_vehicle.php?id=' . $id : 'vehicles.php';
        if ($isModal) {
            setFlash('success', $res['message']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => $dest]);
            exit();
        }
        redirectWithResult($res, 'view_vehicle.php?id=' . $id);
    }
    if (!empty($res['bookings'])) {
        if ($isModal) {
            setFlash('warning', $res['message']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => 'view_vehicle.php?id=' . $id . '#bookings']);
            exit();
        }
        redirectWithResult($res, 'view_vehicle.php?id=' . $id . '#bookings');
    }
    $errors = $res['errors'] ?? []; $formError = $res['message'];
}
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $v;

$renderFields = function () use ($id, $v, $src, $errors, $formError): void {
?>
    <?php if ($formError): ?>
    <div class="col-span-12"><div class="alert alert-soft alert-error text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div></div>
    <?php endif; ?>
    <input type="hidden" name="vehicle_id" value="<?= $id ?>">
    <div class="col-span-12 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="current_mileage">Current mileage (km)</label>
        <input type="number" class="input w-full<?= errClass($errors, 'current_mileage') ?>" id="current_mileage" name="current_mileage" min="<?= (int)$v['current_mileage'] ?>" required value="<?= h($src['current_mileage']) ?>"><?= fieldError($errors, 'current_mileage') ?></div>
    <div class="col-span-6 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="fuel_level">Current fuel level</label>
        <select class="select w-full<?= errClass($errors, 'fuel_level', 'select') ?>" id="fuel_level" name="fuel_level"><?php foreach (Vehicle::FUEL_LEVELS as $f): ?><option value="<?= h($f) ?>" <?= $src['fuel_level'] === $f ? 'selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'fuel_level') ?></div>
    <div class="col-span-6 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="status">Status</label>
        <select class="select w-full<?= errClass($errors, 'status', 'select') ?>" id="status" name="status"><option value="<?= h(Vehicle::ACTIVE) ?>" <?= $src['status'] === Vehicle::ACTIVE ? 'selected' : '' ?>>Active</option><option value="<?= h(Vehicle::MAINTENANCE) ?>" <?= $src['status'] === Vehicle::MAINTENANCE ? 'selected' : '' ?>>Under Maintenance</option></select><?= fieldError($errors, 'status') ?></div>
    <div class="col-span-12 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
        <img id="vehiclePhotoPreview" src="<?= h(vehiclePhotoUrl($v['photo'] ?? null, $v['type'])) ?>" alt="<?= h($v['brand'] . ' ' . $v['model']) ?>" class="h-20 w-30 shrink-0 rounded-lg bg-base-200 ring-1 ring-base-content/10 object-cover object-center">
        <div class="min-w-0 flex-1">
            <label class="mb-1 block text-sm font-medium" for="photo">Vehicle photo <span class="text-xs font-normal text-base-content/55">(optional)</span></label>
            <input type="file" class="file-input file-input-sm w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" data-max-mb="2" accept="image/jpeg,image/png,image/webp">
            <?= fieldError($errors, 'photo') ?>
            <div class="mt-1 text-xs text-base-content/60">JPG, PNG or WebP, max 2 MB.</div>
        </div>
    </div>
<?php
};

$renderScript = function (): void {
?>
<script>
(function () {
    var ph = document.getElementById('photo');
    if (ph) {
        ph.addEventListener('change', function () {
            var p = document.getElementById('vehiclePhotoPreview'), f = this.files && this.files[0];
            if (p && f) { p.src = URL.createObjectURL(f); }
        });
    }
})();
</script>
<?php
};

if ($isModal) {
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <h2 class="text-lg font-extrabold"><i class="fas fa-pen me-2 text-primary" aria-hidden="true"></i>Edit <?= h($v['plate_no']) ?></h2>
            <div class="mt-0.5 text-xs text-base-content/65"><?= h($v['brand'] . ' ' . $v['model'] . ' · ' . $v['type']) ?></div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" action="edit_vehicle.php?id=<?= $id ?>&modal=1&return=<?= h($returnTo) ?>" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-modal-form novalidate>
        <input type="hidden" name="_modal" value="1">
        <input type="hidden" name="_return" value="<?= h($returnTo) ?>">
        <div class="grid min-h-0 flex-1 grid-cols-12 gap-4 overflow-y-auto p-5 content-start" style="max-height: calc(90vh - 9.5rem);">
            <?php $renderFields(); ?>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button>
        </div>
    </form>
    <?php
    $renderScript();
    exit();
}

adminPageStart('Edit Vehicle');
pageHeader('Edit ' . $v['plate_no'], 'pen', 'Update the current fuel level, current mileage, status or photo.', '<a class="btn btn-ghost" href="view_vehicle.php?id=' . $id . '"><i class="fas fa-arrow-left"></i>Back</a>');
cardStart();
?>
<form method="post" enctype="multipart/form-data" class="grid grid-cols-12 gap-4" novalidate>
    <?php $renderFields(); ?>
    <div class="col-span-12 flex justify-end gap-2"><a class="btn btn-ghost" href="view_vehicle.php?id=<?= $id ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
</form>
<?php $renderScript(); cardEnd(); adminPageEnd(); ?>
