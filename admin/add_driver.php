<?php
// ============================================================
// admin/add_driver.php  -  View Layer: UserManagementUI (SDD_CLASS_102) displayAccountForm() - UC001A Create Driver Account
// Staff ID, name, UIS email, phone, licence classes, licence expiry date, start date of service -> the account is
// created with the Driver role and a default password, and the login details are sent to the driver's UIS email.
// Supports ?modal=1 for rendering inside the shared .ad-drawer popup from admin/users.php.
// ============================================================
$current_page = 'add_driver.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::AA]);

$isModal = !empty($_GET['modal']) || !empty($_POST['_modal']);
$errors = []; $formError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = (new AccountController())->createDriverAccount($_POST);
    if ($res['ok']) {
        setFlash(!empty($res['email_failed']) ? 'warning' : 'success', $res['message']);
        if ($isModal) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => 'users.php']);
            exit();
        }
        header('Location: view_user.php?id=' . $res['user_id']);
        exit();
    }
    $errors = $res['errors'] ?? [];
    $formError = $res['message'];
}
$v = fn($k) => h($_POST[$k] ?? '');

$renderFields = function () use ($errors, $formError, $v): void {
?>
    <?php if ($formError): ?>
    <div class="col-span-12"><div class="alert alert-soft alert-error text-sm"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div></div>
    <?php endif; ?>
    <div class="col-span-12 sm:col-span-4"><label class="mb-1 block text-sm font-medium" for="staff_no">Staff ID</label>
        <input class="input w-full<?= errClass($errors, 'staff_id') ?>" id="staff_no" name="staff_id" maxlength="20" required value="<?= $v('staff_id') ?>"><?= fieldError($errors, 'staff_id') ?></div>
    <div class="col-span-12 sm:col-span-8"><label class="mb-1 block text-sm font-medium" for="full_name">Name</label>
        <input class="input w-full<?= errClass($errors, 'name') ?>" id="full_name" name="name" maxlength="150" required value="<?= $v('name') ?>"><?= fieldError($errors, 'name') ?></div>
    <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="email">UIS email</label>
        <input type="email" class="input w-full<?= errClass($errors, 'email') ?>" id="email" name="email" maxlength="150" required value="<?= $v('email') ?>" placeholder="name@uis.edu.my"><?= fieldError($errors, 'email') ?></div>
    <div class="col-span-12 sm:col-span-6"><label class="mb-1 block text-sm font-medium" for="phone">Phone number</label>
        <input type="tel" class="input w-full<?= errClass($errors, 'phone_no') ?>" id="phone" name="phone_no" maxlength="20" required value="<?= $v('phone_no') ?>"><?= fieldError($errors, 'phone_no') ?></div>
    <?= driverFieldsHtml($_POST, $errors) ?>
<?php
};

if ($isModal) {
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <h2 class="text-lg font-extrabold"><i class="fas fa-user-plus me-2 text-primary" aria-hidden="true"></i>Create Driver</h2>
            <div class="mt-0.5 text-xs text-base-content/65">Login details are sent to the driver's UIS email.</div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" action="add_driver.php?modal=1" class="flex min-h-0 flex-1 flex-col overflow-hidden" data-modal-form novalidate>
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
    exit();
}

adminPageStart('Create Driver');
pageHeader('Create Driver', 'user-plus', 'Drivers do not register themselves. The login details are sent to the driver\'s UIS email; changing the default password is optional.', '<a class="btn btn-ghost" href="users.php"><i class="fas fa-arrow-left"></i>Back</a>');
cardStart();
?>
<form method="post" class="grid grid-cols-12 gap-4" novalidate>
    <?php $renderFields(); ?>
    <div class="col-span-12 flex justify-end gap-2"><a class="btn btn-ghost" href="users.php">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
</form>
<?php cardEnd(); adminPageEnd(); ?>
