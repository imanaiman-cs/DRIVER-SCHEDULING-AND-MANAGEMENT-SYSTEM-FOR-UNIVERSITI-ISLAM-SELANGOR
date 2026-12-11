<?php
// ============================================================
// admin/edit_user.php  -  View Layer: UserManagementUI (SDD_CLASS_102) displayAccountForm() - UC001C Update Staff and Driver Account
// The department and role (Staff / Head of Department) of a staff account; the department, licence classes,
// licence expiry date and start date of service of a driver. One Head of Department per department.
// The user is informed by email. Name, phone, address and password are changed by the user (UC016).
// Supports ?modal=1 for rendering inside the shared .ad-drawer popup.
// ============================================================
$current_page = 'edit_user.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$isModal = !empty($_GET['modal']) || !empty($_POST['_modal']);
$returnTo = ($_GET['return'] ?? $_POST['_return'] ?? '') === 'view' ? 'view' : 'list';
$ac = new AccountController();
$u = $ac->getProfile((int)($_GET['id'] ?? $_POST['user_id'] ?? 0));
if (!$u) {
    if ($isModal) {
        echo '<div class="p-6 text-sm text-error">No record is found. <button type="button" class="btn btn-xs ms-2" data-modal-close>Close</button></div>';
        exit();
    }
    setFlash('danger', 'No record is found.'); header('Location: users.php'); exit();
}
$errors = []; $formError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = $ac->updateAccount((int)$u['user_id'], $_POST);
    if ($res['ok']) {
        if ($isModal) {
            setFlash('success', $res['message']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => $returnTo === 'view' ? 'view_user.php?id=' . (int)$u['user_id'] : 'users.php']);
            exit();
        }
        redirectWithResult($res, 'view_user.php?id=' . $u['user_id']);
    }
    $errors = $res['errors'] ?? [];
    $formError = $res['message'];
}
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST + $u : $u;
$departments = $ac->listDepartments();

$renderFields = function () use ($u, $src, $departments, $errors, $formError): void {
?>
    <?php if ($formError): ?>
    <div class="col-span-12"><div class="alert alert-soft alert-error text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div></div>
    <?php endif; ?>
    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
    <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="department_id">Department</label>
        <select class="select w-full<?= errClass($errors, 'department_id', 'select') ?>" id="department_id" name="department_id" required>
            <?php foreach ($departments as $d): ?><option value="<?= (int)$d['department_id'] ?>" <?= (int)$src['department_id'] === (int)$d['department_id'] ? 'selected' : '' ?>><?= h($d['department_name']) ?></option><?php endforeach; ?>
        </select><?= fieldError($errors, 'department_id') ?></div>
    <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="role">Role</label>
        <?php if (in_array($u['role'], [User::STAFF, User::HOD], true)): ?>
        <select class="select w-full<?= errClass($errors, 'role', 'select') ?>" id="role" name="role">
            <option value="<?= h(User::STAFF) ?>" <?= $src['role'] === User::STAFF ? 'selected' : '' ?>>Staff</option>
            <option value="<?= h(User::HOD) ?>" <?= $src['role'] === User::HOD ? 'selected' : '' ?>>Head of Department</option>
        </select><?= fieldError($errors, 'role') ?>
        <?php else: ?><input class="input w-full" value="<?= h($u['role']) ?>" disabled><?php endif; ?></div>
    <?php if ($u['role'] === User::DRIVER): ?><?= driverFieldsHtml($src, $errors) ?><?php endif; ?>
<?php
};

if ($isModal) {
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <h2 class="text-lg font-extrabold truncate"><i class="fas fa-user-pen me-2 text-primary" aria-hidden="true"></i>Edit <?= h($u['name']) ?></h2>
            <div class="mt-0.5 text-xs text-base-content/65"><?= h($u['staff_id'] . ' · ' . $u['email']) ?></div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" action="edit_user.php?id=<?= (int)$u['user_id'] ?>&modal=1&return=<?= h($returnTo) ?>" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-modal-form novalidate>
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
    exit();
}

adminPageStart('Edit User');
pageHeader('Edit ' . $u['name'], 'user-pen', $u['staff_id'] . ' · ' . $u['email'], '<a class="btn btn-ghost" href="view_user.php?id=' . (int)$u['user_id'] . '"><i class="fas fa-arrow-left"></i>Back</a>');
cardStart();
?>
<form method="post" class="grid grid-cols-12 gap-4" novalidate>
    <?php $renderFields(); ?>
    <div class="col-span-12 flex justify-end gap-2"><a class="btn btn-ghost" href="view_user.php?id=<?= (int)$u['user_id'] ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
</form>
<?php cardEnd(); adminPageEnd(); ?>
