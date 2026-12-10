<?php
// ============================================================
// admin/edit_vehicle.php  -  View Layer: VehicleUI (SDD_CLASS_103) displayVehicleForm() - UC002C Update Vehicle: current fuel level, current mileage and status
// (Active / Under Maintenance). A lower mileage is refused. Under Maintenance with upcoming bookings is refused:
// the bookings are listed on the vehicle page to move each one to another vehicle.
// ============================================================
$current_page = 'edit_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::AA]);

$id = (int)($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$vc = new VehicleController();
$v = $vc->getVehicle($id);
if (!$v || $v['status'] === Vehicle::INACTIVE) { setFlash('warning', 'Only an active vehicle can be updated.'); header('Location: vehicles.php'); exit(); }
$errors = []; $formError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = $vc->updateVehicle($id, $_POST, $_FILES['photo'] ?? null);
    if ($res['ok']) { redirectWithResult($res, 'view_vehicle.php?id=' . $id); }
    if (!empty($res['bookings'])) { redirectWithResult($res, 'view_vehicle.php?id=' . $id . '#bookings'); }
    $errors = $res['errors'] ?? []; $formError = $res['message'];
}
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $v;
adminPageStart('Edit Vehicle');
pageHeader('Edit ' . $v['plate_no'], 'pen', 'Update the current fuel level, current mileage, status or photo.', '<a class="btn btn-ghost" href="view_vehicle.php?id=' . $id . '"><i class="fas fa-arrow-left"></i>Back</a>');
if ($formError) { echo '<div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>' . h($formError) . '</span></div>'; }
cardStart();
?>
<form method="post" enctype="multipart/form-data" class="grid grid-cols-12 gap-4" novalidate>
    <input type="hidden" name="vehicle_id" value="<?= $id ?>">
    <div class="col-span-12 md:col-span-4"><label class="mb-1 block text-sm font-medium" for="current_mileage">Current mileage (km)</label>
        <input type="number" class="input w-full<?= errClass($errors, 'current_mileage') ?>" id="current_mileage" name="current_mileage" min="<?= (int)$v['current_mileage'] ?>" required value="<?= h($src['current_mileage']) ?>"><?= fieldError($errors, 'current_mileage') ?></div>
    <div class="col-span-6 md:col-span-4"><label class="mb-1 block text-sm font-medium" for="fuel_level">Current fuel level</label>
        <select class="select w-full<?= errClass($errors, 'fuel_level', 'select') ?>" id="fuel_level" name="fuel_level"><?php foreach (Vehicle::FUEL_LEVELS as $f): ?><option <?= $src['fuel_level'] === $f ? 'selected' : '' ?>><?= $f ?></option><?php endforeach; ?></select><?= fieldError($errors, 'fuel_level') ?></div>
    <div class="col-span-6 md:col-span-4"><label class="mb-1 block text-sm font-medium" for="status">Status</label>
        <select class="select w-full<?= errClass($errors, 'status', 'select') ?>" id="status" name="status"><option <?= $src['status'] === Vehicle::ACTIVE ? 'selected' : '' ?>>Active</option><option <?= $src['status'] === Vehicle::MAINTENANCE ? 'selected' : '' ?>>Under Maintenance</option></select><?= fieldError($errors, 'status') ?></div>
    <div class="col-span-12 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
        <img id="vehiclePhotoPreview" src="<?= h(vehiclePhotoUrl($v['photo'] ?? null, $v['type'])) ?>" alt="<?= h($v['brand'] . ' ' . $v['model']) ?>" class="h-20 w-30 shrink-0 rounded-lg bg-base-200 ring-1 ring-base-content/10 object-cover object-center">
        <div class="min-w-0 flex-1">
            <label class="mb-1 block text-sm font-medium" for="photo">Vehicle photo <span class="text-xs font-normal text-base-content/55">(optional)</span></label>
            <input type="file" class="file-input file-input-sm w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            <?= fieldError($errors, 'photo') ?>
            <div class="mt-1 text-xs text-base-content/60">JPG, PNG or WebP, max 2 MB.</div>
        </div>
    </div>
    <div class="col-span-12 flex justify-end gap-2"><a class="btn btn-ghost" href="view_vehicle.php?id=<?= $id ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
</form>
<script>
document.getElementById('photo').addEventListener('change', function () {
    var p = document.getElementById('vehiclePhotoPreview'), f = this.files && this.files[0];
    if (f) { p.src = URL.createObjectURL(f); }
});
</script>
<?php cardEnd(); adminPageEnd(); ?>
