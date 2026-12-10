<?php
// ============================================================
// admin/pickup_locations.php  -  View Layer: UC034 Manage Pickup Location (Administrative Assistant only)
//   UC034A Add, UC034B View, UC034C Update, UC034D Deactivate (a location is never deleted)
// ============================================================
$current_page = 'pickup_locations.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::AA]);

$me = currentUser();
$pc = new PickupLocationController();
$editId = (int)($_GET['edit'] ?? 0);
$errors = []; $formError = null;
$form = ['name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $id = (int)($_POST['pickup_location_id'] ?? 0);
    if ($act === 'deactivate' || $act === 'activate') { redirectWithResult($pc->setActive($me, $id, $act === 'activate'), 'pickup_locations.php'); }
    $res = $act === 'update' ? $pc->updateLocation($me, $id, (string)($_POST['name'] ?? '')) : $pc->addLocation($me, (string)($_POST['name'] ?? ''));
    if ($res['ok']) { redirectWithResult($res, 'pickup_locations.php'); }
    $errors = $res['errors'] ?? []; $formError = $res['message']; $form['name'] = (string)($_POST['name'] ?? '');
    $editId = $act === 'update' ? $id : 0;
} elseif ($editId && ($e = PickupLocation::findByID($editId))) {
    $form['name'] = $e['name'];
} else { $editId = 0; }

$rows = $pc->listLocations();
adminPageStart('Pickup Location');
pageHeader('Pickup Location', 'location-dot', 'The places a driver picks passengers up. They are offered in a new vehicle request. A location is never deleted: deactivate it.');
if ($formError && !$errors) { echo '<div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>' . h($formError) . '</span></div>'; }
cardStart($editId ? 'Update Pickup Location' : 'Add Pickup Location', $editId ? 'pen' : 'plus');
?>
<form method="post" class="flex flex-wrap items-end gap-3" novalidate>
    <input type="hidden" name="action" value="<?= $editId ? 'update' : 'add' ?>">
    <?php if ($editId): ?><input type="hidden" name="pickup_location_id" value="<?= $editId ?>"><?php endif; ?>
    <div class="min-w-64 flex-1"><label class="mb-1 block text-sm font-medium" for="name">Name</label>
        <input class="input w-full<?= errClass($errors, 'name') ?>" id="name" name="name" maxlength="150" required value="<?= h($form['name']) ?>"><?= fieldError($errors, 'name') ?></div>
    <button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i><?= $editId ? 'Save' : 'Add' ?></button>
    <?php if ($editId): ?><a class="btn btn-ghost" href="pickup_locations.php">Cancel</a><?php endif; ?>
</form>
<?php cardEnd(); ?>
<div class="mt-5"></div>
<?php if (!$rows): ?>
<div class="card border border-base-300 bg-base-100 p-8 text-center text-sm text-base-content/60">No pickup location yet. Add the first one above.</div>
<?php else: ?>
<div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
<table class="table">
    <thead><tr><th>Name</th><th>Status</th><th class="text-end">Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $id = (int)$r['pickup_location_id']; $on = $r['status'] === PickupLocation::ACTIVE; ?>
        <tr>
            <td class="font-medium"><?= h($r['name']) ?></td>
            <td><span class="badge badge-sm <?= $on ? 'badge-success' : 'badge-ghost' ?>"><?= h($r['status']) ?></span></td>
            <td class="text-end"><div class="flex justify-end gap-1">
                <a class="btn btn-xs btn-outline" href="pickup_locations.php?edit=<?= $id ?>"><i class="fas fa-pen"></i>Update</a>
                <form method="post" class="inline"><input type="hidden" name="pickup_location_id" value="<?= $id ?>">
                    <?php if ($on): ?><input type="hidden" name="action" value="deactivate">
                    <button class="btn btn-xs btn-outline btn-error" type="submit" data-confirm="Deactivate <?= h($r['name']) ?>? It will no longer be offered in new requests."><i class="fas fa-ban"></i>Deactivate</button>
                    <?php else: ?><input type="hidden" name="action" value="activate"><button class="btn btn-xs btn-outline btn-success" type="submit"><i class="fas fa-rotate-left"></i>Activate</button><?php endif; ?>
                </form>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif;
adminPageEnd();
