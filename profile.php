<?php
// ============================================================
// profile.php  -  View Layer: AccountUI (SDD_CLASS_101) displayProfile()
//   UC016 Manage Profile (every role) through AccountController
//   UC016A View Profile    staff ID, name, UIS email, phone, address, department, role (+ licence and start date for a driver)
//   UC016B Update Profile  name, phone number and address
//   UC016C Change Password current password, new password, confirm
// Users cannot change their own staff ID, UIS email, department or role. A driver's licence details are
// updated by the Administrative Assistant (UC001C).
// ============================================================
$current_page = 'profile.php';
require_once 'config/database.php';
require_once 'includes/ui.php';
requireLogin();

$uid = (int)$_SESSION['user_id'];
$errors = [];
$editing = isset($_GET['edit']);
$pwErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $ac = new AccountController();
    if ($act === 'profile') {
        $res = $ac->updateProfile($uid, $_POST, $_FILES['photo'] ?? null);
        if ($res['ok']) { redirectWithResult($res, 'profile.php'); }
        $errors = $res['errors'] ?? [];
        $editing = true;
    } elseif ($act === 'password') {
        $res = $ac->changePassword($uid, (string)($_POST['current_password'] ?? ''), (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''));
        if ($res['ok']) { redirectWithResult($res, 'profile.php'); }
        $pwErrors = $res['errors'] ?? ['current_password' => $res['message']];
    }
}

$me = (new AccountController())->getProfile($uid);
if (!$me) { header('Location: logout.php'); exit(); }
$val = fn($k) => h($_POST[$k] ?? $me[$k] ?? '');

adminPageStart('My Profile');
pageHeader('My Profile', 'user', 'Your account details. The staff ID, UIS email, department and role are managed by the Vehicle Section.');

$initials = '';
foreach (preg_split('/\s+/', trim((string)$me['name'])) as $part) {
    if ($part !== '' && !in_array(strtolower($part), ['bin', 'binti', 'bt', 'b.'], true)) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) { break; }
    }
}
if ($initials === '') { $initials = 'U'; }
?>
<div class="card mb-5 border border-base-300 bg-base-100">
    <div class="card-body flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <?php if (!empty($me['photo'])): ?>
                <img src="<?= h(SITE_URL . '/' . $me['photo']) ?>" alt="<?= h($me['name']) ?>" class="h-20 w-20 shrink-0 rounded-2xl object-cover object-top ring-2 ring-primary/25">
            <?php else: ?>
                <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl bg-primary/15 text-2xl font-extrabold text-primary">
                    <?= h($initials) ?>
                </div>
            <?php endif; ?>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-xl font-extrabold leading-tight"><?= h($me['name']) ?></h2>
                    <?= userStatusBadge($me['status']) ?>
                    <?php if ($me['pending_role']): ?><span class="badge badge-warning badge-sm">Head of Department pending</span><?php endif; ?>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-base-content/70">
                    <span><i class="fas fa-id-badge me-1 text-primary"></i><span class="font-mono"><?= h($me['staff_id']) ?></span></span>
                    <span><i class="fas fa-building me-1 text-primary"></i><?= h($me['department_name'] ?? '-') ?></span>
                    <span><i class="fas fa-user-tag me-1 text-primary"></i><?= h($me['role']) ?></span>
                </div>
            </div>
        </div>
        <?php if (!$editing): ?>
        <div class="shrink-0">
            <a class="btn btn-primary btn-sm" href="profile.php?edit=1"><i class="fas fa-pen"></i>Edit Profile</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-12 gap-5">
    <div class="col-span-12 lg:col-span-7">
        <?php cardStart($editing ? 'Edit Profile' : 'Account details', $editing ? 'pen' : 'id-card', 'lg:h-full lg:mb-0'); ?>
        <?php if (!$editing): ?>
            <dl>
                <?= dlRow('Staff ID', '<span class="font-mono">' . h($me['staff_id']) . '</span>') ?>
                <?= dlRow('Name', h($me['name'])) ?>
                <?= dlRow('UIS email', '<a class="link link-hover" href="mailto:' . h($me['email']) . '">' . h($me['email']) . '</a>') ?>
                <?= dlRow('Phone number', $me['phone_no'] ? '<a class="link link-hover" href="tel:' . h(preg_replace('/[^0-9+]/', '', $me['phone_no'])) . '">' . h($me['phone_no']) . '</a>' : '-') ?>
                <?= dlRow('Address', nl2br(h($me['address'] ?: '-'))) ?>
                <?= dlRow('Department', h($me['department_name'] ?? '-')) ?>
                <?= dlRow('Role', h($me['role']) . ($me['pending_role'] ? ' <span class="badge badge-warning badge-sm ms-1">Head of Department role waiting for confirmation</span>' : '')) ?>
                <?php if ($me['role'] === User::DRIVER): ?>
                    <?= dlRow('Licence class', h(str_replace(',', ', ', (string)$me['licence_classes']))) ?>
                    <?= dlRow('Licence expiry date', h(fmtD($me['licence_expiry'])) . ($me['licence_expiry'] && $me['licence_expiry'] < date('Y-m-d') ? ' <span class="badge badge-error badge-sm">expired</span>' : '')) ?>
                    <?= dlRow('Start date of service', h(fmtD($me['start_date'])) . ' <span class="text-xs text-base-content/60">(' . h(Driver::getYearsOfExperience($me)) . ' years)</span>') ?>
                <?php endif; ?>
            </dl>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="grid grid-cols-2 gap-4" novalidate>
                <input type="hidden" name="action" value="profile">
                <div class="col-span-2 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
                    <img id="photoPreview" src="<?= !empty($me['photo']) ? h(SITE_URL . '/' . $me['photo']) : '' ?>" alt="" class="h-14 w-14 shrink-0 rounded-xl object-cover object-top ring-1 ring-base-300 <?= empty($me['photo']) ? 'hidden' : '' ?>">
                    <div class="min-w-0 flex-1">
                        <label class="mb-1 block text-sm font-medium" for="photo">Profile picture <span class="text-xs font-normal text-base-content/55">(optional)</span></label>
                        <input type="file" class="file-input file-input-sm w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                        <?= fieldError($errors, 'photo') ?>
                        <div class="mt-1 text-xs text-base-content/60">JPG, PNG or WebP, max 2 MB.</div>
                    </div>
                </div>
                <div class="col-span-2">
                    <label class="mb-1 block text-sm font-medium" for="full_name">Name</label>
                    <input class="input w-full<?= errClass($errors, 'name') ?>" id="full_name" name="name" maxlength="150" required value="<?= $val('name') ?>">
                    <?= fieldError($errors, 'name') ?>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <label class="mb-1 block text-sm font-medium" for="phone">Phone number</label>
                    <input type="tel" class="input w-full<?= errClass($errors, 'phone_no') ?>" id="phone" name="phone_no" maxlength="20" required value="<?= $val('phone_no') ?>">
                    <?= fieldError($errors, 'phone_no') ?>
                </div>
                <div class="col-span-2">
                    <label class="mb-1 block text-sm font-medium" for="address">Address</label>
                    <textarea class="textarea w-full<?= errClass($errors, 'address', 'textarea') ?>" id="address" name="address" rows="2" maxlength="255"><?= $val('address') ?></textarea>
                    <?= fieldError($errors, 'address') ?>
                </div>
                <div class="col-span-2 flex justify-end gap-2 border-t border-base-200 pt-3"><a class="btn btn-ghost" href="profile.php">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i>Save</button></div>
            </form>
            <script>
            document.getElementById('photo').addEventListener('change', function () {
                var f = this.files && this.files[0], img = document.getElementById('photoPreview');
                if (f && img) { img.src = URL.createObjectURL(f); img.classList.remove('hidden'); }
            });
            </script>
        <?php endif; ?>
        <?php cardEnd(); ?>
    </div>
    <div class="col-span-12 lg:col-span-5" id="password">
        <?php cardStart('Change Password', 'key', 'lg:h-full lg:mb-0'); ?>
            <?php if ($me['role'] === User::DRIVER): ?><p class="mb-3 text-sm text-base-content/65">You may change the default password you received by email.</p><?php endif; ?>
            <form method="post" class="flex flex-col gap-3" novalidate>
                <input type="hidden" name="action" value="password">
                <div><label class="mb-1 block text-sm font-medium" for="current_password">Current password</label>
                    <div class="relative"><input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'current_password') ?>" id="current_password" name="current_password" required autocomplete="current-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="current_password" aria-label="Show password"><i class="fas fa-eye"></i></button></div><?= fieldError($pwErrors, 'current_password') ?></div>
                <div><label class="mb-1 block text-sm font-medium" for="new_password">New password</label>
                    <div class="relative"><input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'new_password') ?>" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="new_password" aria-label="Show password"><i class="fas fa-eye"></i></button></div><?= fieldError($pwErrors, 'new_password') ?>
                    <div class="mt-1 text-xs text-base-content/60">At least 8 characters with letters and numbers.</div></div>
                <div><label class="mb-1 block text-sm font-medium" for="confirm_password">Confirm password</label>
                    <div class="relative"><input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'confirm_password') ?>" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="confirm_password" aria-label="Show password"><i class="fas fa-eye"></i></button></div><?= fieldError($pwErrors, 'confirm_password') ?></div>
                <div class="mt-1 flex justify-end"><button class="btn btn-primary" type="submit"><i class="fas fa-key"></i>Save</button></div>
            </form>
            <script>
            document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var inp = document.getElementById(btn.dataset.pwToggle);
                    if (!inp) { return; }
                    var show = inp.type === 'password';
                    inp.type = show ? 'text' : 'password';
                    btn.querySelector('i').className = 'fas fa-' + (show ? 'eye-slash' : 'eye');
                });
            });
            </script>
        <?php cardEnd(); ?>
    </div>
</div>
<?php adminPageEnd(); ?>
