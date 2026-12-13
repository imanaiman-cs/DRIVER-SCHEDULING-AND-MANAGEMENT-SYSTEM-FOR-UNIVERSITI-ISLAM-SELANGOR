<?php
// ============================================================
// admin/add_vehicle.php  -  View Layer: VehicleUI (SDD_CLASS_103) displayVehicleForm() - UC002A Add Vehicle (plate number, type, brand, model, fuel type, seating capacity,
// required licence class, current mileage, current fuel level). The vehicle is added with the Active status.
// Supports ?modal=1 for rendering inside the shared .ad-drawer popup from admin/vehicles.php.
// ============================================================
$current_page = 'add_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$isModal = !empty($_GET['modal']) || !empty($_POST['_modal']);
$errors = []; $formError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = (new VehicleController())->addVehicle($_POST, $_FILES['photo'] ?? null);
    if ($res['ok']) {
        if ($isModal) {
            setFlash('success', $res['message']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => 'vehicles.php']);
            exit();
        }
        redirectWithResult($res, 'view_vehicle.php?id=' . $res['vehicle_id']);
    }
    $errors = $res['errors'] ?? []; $formError = $res['message'];
}
$v = fn($k, $d = '') => h($_POST[$k] ?? $d);
$sel = fn($k, $val) => (($_POST[$k] ?? '') === $val) ? 'selected' : '';

$renderFields = function () use ($errors, $formError, $v, $sel): void {
?>
    <?php if ($formError): ?>
    <div class="col-span-12"><div class="alert alert-soft alert-error text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div></div>
    <?php endif; ?>
    <div class="col-span-6 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="plate_number">Plate number</label>
        <input class="input w-full uppercase<?= errClass($errors, 'plate_no') ?>" id="plate_number" name="plate_no" maxlength="15" required value="<?= $v('plate_no') ?>"><?= fieldError($errors, 'plate_no') ?></div>
    <div class="col-span-6 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="vehicle_type">Vehicle type</label>
        <select class="select w-full<?= errClass($errors, 'type', 'select') ?>" id="vehicle_type" name="type" required><option value="">Select</option>
            <?php foreach (Vehicle::TYPES as $t): ?><option value="<?= h($t) ?>" <?= $sel('type', $t) ?>><?= h($t) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'type') ?></div>
    <div class="col-span-6 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="licence_required">Required licence class</label>
        <select class="select w-full<?= errClass($errors, 'licence_required', 'select') ?>" id="licence_required" name="licence_required" required><option value="">Select</option>
            <?php foreach (Driver::LICENCE_CLASSES as $k => $l): ?><option value="<?= $k ?>" <?= $sel('licence_required', $k) ?>><?= h($l) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'licence_required') ?></div>
    <div class="col-span-6"><label class="mb-1 block text-sm font-medium" for="brand">Brand</label>
        <input class="input w-full<?= errClass($errors, 'brand') ?>" id="brand" name="brand" maxlength="50" required value="<?= $v('brand') ?>"><?= fieldError($errors, 'brand') ?></div>
    <div class="col-span-6"><label class="mb-1 block text-sm font-medium" for="model">Model</label>
        <input class="input w-full<?= errClass($errors, 'model') ?>" id="model" name="model" maxlength="50" required value="<?= $v('model') ?>"><?= fieldError($errors, 'model') ?></div>
    <div class="col-span-6 sm:col-span-3"><label class="mb-1 block text-sm font-medium" for="fuel_type">Fuel type</label>
        <select class="select w-full<?= errClass($errors, 'fuel_type', 'select') ?>" id="fuel_type" name="fuel_type" required><option value="">Select</option>
            <?php foreach (Vehicle::FUEL_TYPES as $f): ?><option value="<?= h($f) ?>" <?= $sel('fuel_type', $f) ?>><?= h($f) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'fuel_type') ?></div>
    <div class="col-span-6 sm:col-span-3"><label class="mb-1 block text-sm font-medium" for="capacity">Seating capacity</label>
        <input type="number" class="input w-full<?= errClass($errors, 'capacity') ?>" id="capacity" name="capacity" min="1" max="100" required value="<?= $v('capacity') ?>"><?= fieldError($errors, 'capacity') ?></div>
    <div class="col-span-6 sm:col-span-3"><label class="mb-1 block text-sm font-medium" for="current_mileage">Current mileage (km)</label>
        <input type="number" class="input w-full<?= errClass($errors, 'current_mileage') ?>" id="current_mileage" name="current_mileage" min="0" required value="<?= $v('current_mileage') ?>"><?= fieldError($errors, 'current_mileage') ?></div>
    <div class="col-span-6 sm:col-span-3"><label class="mb-1 block text-sm font-medium" for="fuel_level">Current fuel level</label>
        <select class="select w-full<?= errClass($errors, 'fuel_level', 'select') ?>" id="fuel_level" name="fuel_level" required><option value="">Select</option>
            <?php foreach (Vehicle::FUEL_LEVELS as $f): ?><option value="<?= h($f) ?>" <?= $sel('fuel_level', $f) ?>><?= h($f) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'fuel_level') ?></div>
    <div class="col-span-12 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
        <img id="vehiclePhotoPreview" src="" alt="" class="hidden h-20 w-30 shrink-0 rounded-lg bg-base-200 ring-1 ring-base-content/10 object-cover object-center">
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
    var vt = document.getElementById('vehicle_type');
    if (vt) {
        vt.addEventListener('change', function () {
            var m = { Car: 'D', MPV: 'D', Van: 'D', Bus: 'PSV', Lorry: 'GDL' }, l = document.getElementById('licence_required');
            if (l && m[this.value]) { l.value = m[this.value]; }
        });
    }
    var ph = document.getElementById('photo');
    if (ph) {
        ph.addEventListener('change', function () {
            var p = document.getElementById('vehiclePhotoPreview'), f = this.files && this.files[0];
            if (!p) { return; }
            if (f) { p.src = URL.createObjectURL(f); p.classList.remove('hidden'); }
            else { p.src = ''; p.classList.add('hidden'); }
        });
    }
})();
</script>
<?php
};

if ($isModal) {
    ?>
    <div class="flex items-center justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <h2 class="text-lg font-extrabold"><i class="fas fa-plus me-2 text-primary" aria-hidden="true"></i>Add Vehicle</h2>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" action="add_vehicle.php?modal=1" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-modal-form novalidate>
        <input type="hidden" name="_modal" value="1">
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

adminPageStart('Add Vehicle');
pageHeader('Add Vehicle', 'plus', 'The required licence class is used to filter drivers in Recommend Driver.', '<a class="btn btn-ghost" href="vehicles.php"><i class="fas fa-arrow-left"></i>Back</a>');
cardStart();
?>
<form method="post" enctype="multipart/form-data" class="grid grid-cols-12 gap-4" novalidate>
    <?php $renderFields(); ?>
    <div class="col-span-12 flex justify-end gap-2"><a class="btn btn-ghost" href="vehicles.php">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
</form>
<?php $renderScript(); cardEnd(); adminPageEnd(); ?>
