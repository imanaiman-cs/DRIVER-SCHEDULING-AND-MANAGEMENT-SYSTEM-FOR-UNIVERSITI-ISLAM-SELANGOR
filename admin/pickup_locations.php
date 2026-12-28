<?php
// ============================================================
// admin/pickup_locations.php  -  View Layer: UC034 Manage Pickup Location (Administrative Assistant and Head of Admin)
//   UC034A Add, UC034B View, UC034C Update, UC034D Deactivate (a location is never deleted)
// ============================================================
$current_page = 'pickup_locations.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$me = currentUser();
$vc = new VehicleController();
$editId = (int)($_GET['edit'] ?? 0);
$errors = []; $formError = null;
$form = ['name' => ''];

$q = trim((string)($_GET['q'] ?? ''));
$status = in_array($_GET['status'] ?? '', [PickupLocation::ACTIVE, PickupLocation::INACTIVE], true) ? $_GET['status'] : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$buildUrl = fn(array $overrides = []) => ($qs = http_build_query(array_filter(array_merge(['status' => $status, 'q' => $q], $overrides), fn($v) => $v !== '' && $v !== null))) !== '' ? 'pickup_locations.php?' . $qs : 'pickup_locations.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $id = (int)($_POST['pickup_location_id'] ?? 0);
    $returnUrl = $buildUrl(['page' => $page > 1 ? $page : '']);
    if ($act === 'deactivate' || $act === 'activate') { redirectWithResult($vc->deactivateLocation($me, $id, $act === 'activate'), $returnUrl); }
    $res = $act === 'update' ? $vc->updateLocation($me, $id, (string)($_POST['name'] ?? '')) : $vc->addLocation($me, (string)($_POST['name'] ?? ''));
    if ($res['ok']) { redirectWithResult($res, $act === 'update' ? $returnUrl : 'pickup_locations.php'); }
    $errors = $res['errors'] ?? []; $formError = $res['message']; $form['name'] = (string)($_POST['name'] ?? '');
    $editId = $act === 'update' ? $id : 0;
} elseif ($editId && ($e = $vc->getLocation($editId))) {
    $form['name'] = $e['name'];
} else { $editId = 0; }

$allRows = $vc->listLocations();
$byQuery = $q === '' ? $allRows : array_values(array_filter($allRows, fn($r) => stripos((string)$r['name'], $q) !== false));
$statusCounts = array_count_values(array_column($byQuery, 'status'));
$filtered = $status === '' ? $byQuery : array_values(array_filter($byQuery, fn($r) => $r['status'] === $status));
$perPage = 15;
$pg = paginate(count($filtered), $page, $perPage);
$rows = array_slice($filtered, ($pg['current_page'] - 1) * $perPage, $perPage);
$hasFilter = ($q !== '' || $status !== '');

adminPageStart('Pickup Location');
pageHeader(
    'Pickup Location',
    'location-dot',
    'The places a driver picks passengers up. They are offered in a new vehicle request. A location is never deleted: deactivate it.',
    '<button type="button" class="btn btn-primary" id="openAddLocModal"><i class="fas fa-plus"></i>Add Pickup Location</button>'
);
if ($formError && !$errors) { echo '<div class="alert alert-soft alert-error mb-5"><i class="fas fa-circle-exclamation"></i><span>' . h($formError) . '</span></div>'; }
?>
<?php if ($allRows): ?>
<div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
    <nav class="curated-chips" aria-label="Filter by status">
        <a class="curated-chip <?= $status === '' ? 'is-active' : '' ?>" href="<?= h($buildUrl(['status' => '', 'page' => ''])) ?>">All <span class="curated-chip-count"><?= count($byQuery) ?></span></a>
        <a class="curated-chip <?= $status === PickupLocation::ACTIVE ? 'is-active' : '' ?>" href="<?= h($buildUrl(['status' => PickupLocation::ACTIVE, 'page' => ''])) ?>">Active <span class="curated-chip-count"><?= (int)($statusCounts[PickupLocation::ACTIVE] ?? 0) ?></span></a>
        <a class="curated-chip <?= $status === PickupLocation::INACTIVE ? 'is-active' : '' ?>" href="<?= h($buildUrl(['status' => PickupLocation::INACTIVE, 'page' => ''])) ?>">Inactive <span class="curated-chip-count"><?= (int)($statusCounts[PickupLocation::INACTIVE] ?? 0) ?></span></a>
    </nav>
    <form method="get" class="flex flex-wrap items-center gap-2 shrink-0">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= h($status) ?>"><?php endif; ?>
        <label class="input input-sm flex w-64 max-w-full items-center gap-2 rounded-full">
            <i class="fas fa-magnifying-glass text-xs text-base-content/70" aria-hidden="true"></i>
            <input type="search" id="q" name="q" class="grow" value="<?= h($q) ?>" placeholder="Search location..." aria-label="Search location">
        </label>
        <button class="btn btn-sm btn-primary" type="submit">Search</button>
        <?php if ($hasFilter): ?><a class="btn btn-sm btn-ghost" href="pickup_locations.php">Reset</a><?php endif; ?>
    </form>
</div>
<?php endif; ?>

<?php if (!$allRows): ?>
<div class="card border border-base-300 bg-base-100 p-8 text-center text-sm text-base-content/60">No pickup location yet. Add the first one above.</div>
<?php elseif (!$rows): ?>
<div class="card border border-base-300 bg-base-100 p-8 text-center text-sm text-base-content/60">
    No matching pickup location found. <a class="link link-primary ms-1" href="pickup_locations.php">Reset filter</a>
</div>
<?php else: ?>
<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto">
<table class="table">
    <thead><tr><th>Name</th><th>Status</th><th class="text-end">Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $id = (int)$r['pickup_location_id']; $on = $r['status'] === PickupLocation::ACTIVE; ?>
        <tr>
            <td class="font-medium"><?= h($r['name']) ?></td>
            <td><span class="badge badge-sm <?= $on ? 'badge-success' : 'badge-ghost' ?>"><?= h($r['status']) ?></span></td>
            <td class="text-end whitespace-nowrap"><div class="flex flex-wrap justify-end gap-1.5">
                <a class="btn btn-sm btn-outline" href="pickup_locations.php?edit=<?= $id ?>" data-edit-loc="<?= $id ?>" data-edit-name="<?= h($r['name']) ?>"><i class="fas fa-pen"></i>Update</a>
                <form method="post" class="inline"><input type="hidden" name="pickup_location_id" value="<?= $id ?>">
                    <?php if ($on): ?><input type="hidden" name="action" value="deactivate">
                    <button class="btn btn-sm btn-outline btn-error" type="submit" data-confirm="Deactivate <?= h($r['name']) ?>? It will no longer be offered in new requests."><i class="fas fa-ban"></i>Deactivate</button>
                    <?php else: ?><input type="hidden" name="action" value="activate"><button class="btn btn-sm btn-outline btn-success" type="submit"><i class="fas fa-rotate-left"></i>Activate</button><?php endif; ?>
                </form>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>
<?= pagerHtml($pg, fn($i) => $buildUrl(['page' => $i > 1 ? $i : ''])) ?>
<?php endif; ?>

<?php $locModalOpen = ($editId > 0 || $formError !== null); ?>
<div class="ad-backdrop<?= $locModalOpen ? ' is-open' : '' ?>" id="locBackdrop" aria-hidden="<?= $locModalOpen ? 'false' : 'true' ?>"></div>
<aside class="ad-drawer ad-drawer-sm<?= $locModalOpen ? ' is-open' : '' ?>" id="locModal" role="dialog" aria-modal="true" aria-label="<?= $editId ? 'Update Pickup Location' : 'Add Pickup Location' ?>" <?= $locModalOpen ? '' : 'inert ' ?>aria-hidden="<?= $locModalOpen ? 'false' : 'true' ?>">
    <div class="flex items-center justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <h2 class="text-lg font-extrabold" id="locModalHeading">
            <i class="fas fa-<?= $editId ? 'pen' : 'plus' ?> me-2 text-primary" id="locModalIcon" aria-hidden="true"></i>
            <span id="locModalTitle"><?= $editId ? 'Update Pickup Location' : 'Add Pickup Location' ?></span>
        </h2>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-loc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" class="flex min-h-0 flex-1 flex-col overflow-hidden" id="locForm" novalidate>
        <input type="hidden" name="action" id="locAction" value="<?= $editId ? 'update' : 'add' ?>">
        <input type="hidden" name="pickup_location_id" id="locId" value="<?= $editId ?>">
        <div class="space-y-4 overflow-y-auto p-5">
            <?php if ($formError): ?>
            <div class="alert alert-soft alert-error text-sm" id="locErrBanner"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div>
            <?php endif; ?>
            <div>
                <label class="mb-1 block text-sm font-medium" for="name">Name</label>
                <input class="input w-full<?= errClass($errors, 'name') ?>" id="name" name="name" maxlength="150" required value="<?= h($form['name']) ?>" placeholder="e.g. Dewan Al-Azhar / Main Lobby">
                <?= fieldError($errors, 'name') ?>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <button type="button" class="btn btn-ghost" data-loc-close>Cancel</button>
            <button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i><span id="locSubmitLabel"><?= $editId ? 'Save' : 'Add' ?></span></button>
        </div>
    </form>
</aside>

<script>
(function () {
    var bd = document.getElementById('locBackdrop');
    var modal = document.getElementById('locModal');
    var openBtn = document.getElementById('openAddLocModal');
    var icon = document.getElementById('locModalIcon');
    var title = document.getElementById('locModalTitle');
    var action = document.getElementById('locAction');
    var idInput = document.getElementById('locId');
    var nameInput = document.getElementById('name');
    var submitLbl = document.getElementById('locSubmitLabel');
    var tr = window.uisT || function (s) { return s; };

    function openModal(mode, id, name) {
        var isEdit = mode === 'edit';
        icon.className = 'fas fa-' + (isEdit ? 'pen' : 'plus') + ' me-2 text-primary';
        title.textContent = tr(isEdit ? 'Update Pickup Location' : 'Add Pickup Location');
        action.value = isEdit ? 'update' : 'add';
        idInput.value = isEdit ? String(id) : '0';
        nameInput.value = isEdit ? name : '';
        nameInput.classList.remove('input-error');
        var err = document.getElementById('locErrBanner');
        if (err) { err.remove(); }
        submitLbl.textContent = tr(isEdit ? 'Save' : 'Add');
        bd.classList.add('is-open');
        modal.classList.add('is-open');
        bd.setAttribute('aria-hidden', 'false');
        modal.setAttribute('aria-hidden', 'false'); modal.inert = false;
        document.body.style.overflow = 'hidden';
        setTimeout(function () { nameInput.focus(); if (isEdit) { nameInput.select(); } }, 40);
    }

    function closeModal() {
        bd.classList.remove('is-open');
        modal.classList.remove('is-open');
        bd.setAttribute('aria-hidden', 'true');
        modal.setAttribute('aria-hidden', 'true'); modal.inert = true;
        document.body.style.overflow = '';
    }

    if (openBtn) { openBtn.addEventListener('click', function () { openModal('add', 0, ''); }); }
    document.querySelectorAll('[data-edit-loc]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
            e.preventDefault();
            openModal('edit', a.dataset.editLoc, a.dataset.editName || '');
        });
    });
    if (bd) { bd.addEventListener('click', closeModal); }
    document.querySelectorAll('[data-loc-close]').forEach(function (el) { el.addEventListener('click', closeModal); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) { closeModal(); }
    });
})();
</script>
<?php adminPageEnd(); ?>
