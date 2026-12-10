<?php
// ============================================================
// profile.php  -  View Layer: AccountUI (SDD_CLASS_101) displayProfile()
//   UC016 Manage Profile (every role) through AccountController
//   UC016A View Profile    staff ID, name, UIS email, phone, address, department, role (+ licence and start date for a driver)
//   UC016B Update Profile  name, phone number, address and profile picture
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
$changingPw = isset($_GET['password']);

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
        $changingPw = true;
    }
}

$me = (new AccountController())->getProfile($uid);
if (!$me) { header('Location: logout.php'); exit(); }
$val = fn($k) => h($_POST[$k] ?? $me[$k] ?? '');

$initials = '';
foreach (preg_split('/\s+/', trim((string)$me['name'])) as $part) {
    if ($part !== '' && !in_array(strtolower($part), ['bin', 'binti', 'bt', 'b.'], true)) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) { break; }
    }
}
if ($initials === '') { $initials = 'U'; }

$roleTone = match ($me['role']) {
    User::HOA => 'badge-secondary',
    User::AA => 'badge-primary',
    User::HOD => 'badge-info',
    User::DRIVER => 'badge-accent',
    default => 'badge-neutral',
};
$isDriver = $me['role'] === User::DRIVER;
$memberSince = !empty($me['created_at']) ? date('M Y', strtotime($me['created_at'])) : '-';
$avatarUrl = userPhotoUrl($me['photo'] ?? null, $me['staff_id'] ?? null);

if ($isDriver) {
    $driverTasks = Task::findByDriver($uid, null, null, Task::BUSY, 'DESC');
    $monthCounts = (new DriverTaskController())->monthCounts($uid);
    $completedCount = count(array_filter($driverTasks, fn($t) => $t['status'] === Task::COMPLETED));
    $upcomingCount = count(array_filter($driverTasks, fn($t) => $t['status'] !== Task::COMPLETED && strtotime($t['end_datetime']) > time()));
    $heroStats = [
        ['icon' => 'circle-check', 'label' => 'Tasks completed', 'value' => (string)$completedCount, 'tone' => 'text-success'],
        ['icon' => 'calendar-day', 'label' => 'Upcoming tasks', 'value' => (string)$upcomingCount, 'tone' => 'text-primary'],
        ['icon' => 'chart-simple', 'label' => 'This month', 'value' => (string)(int)$monthCounts['tasks'], 'tone' => 'text-base-content'],
        ['icon' => 'award', 'label' => 'Experience', 'value' => Driver::getYearsOfExperience($me) . ' yrs', 'tone' => 'text-secondary'],
    ];
} else {
    $userRequests = Request::findByRequester($uid)['rows'] ?? [];
    $totalReq = count($userRequests);
    $approvedReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::APPROVED, Request::COMPLETED], true)));
    $inProgressReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED], true)));
    $heroStats = [
        ['icon' => 'clipboard-list', 'label' => 'Total requests', 'value' => (string)$totalReq, 'tone' => 'text-base-content'],
        ['icon' => 'circle-check', 'label' => 'Approved', 'value' => (string)$approvedReq, 'tone' => 'text-success'],
        ['icon' => 'hourglass-half', 'label' => 'In progress', 'value' => (string)$inProgressReq, 'tone' => 'text-primary'],
    ];
}

adminPageStart('My Profile');
pageHeader('My Profile', 'user', 'Manage your account details and password.');
?>

<!-- Cover Banner Hero Card -->
<section class="card mb-5 overflow-hidden border border-base-300 bg-base-100">
    <!-- UIS Emerald Cover Banner -->
    <div class="relative h-28 overflow-hidden border-b border-secondary/30 bg-gradient-to-r from-[#073b25] via-[#0b5d3b] to-[#12794e] sm:h-32">
        <div class="pointer-events-none absolute -top-12 -right-12 h-48 w-48 rounded-full bg-white/8 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-16 left-1/3 h-44 w-44 rounded-full bg-[#d4a017]/15 blur-2xl"></div>
        <div class="pointer-events-none absolute inset-0 opacity-[0.07]" style="background-image:radial-gradient(#ffffff 1px,transparent 1px);background-size:18px 18px;"></div>
    </div>

    <!-- Identity Row -->
    <div class="px-5 pb-5 sm:px-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:gap-5">
                <!-- Overlapping Avatar -->
                <div class="relative -mt-12 h-24 w-24 shrink-0 sm:-mt-14 sm:h-28 sm:w-28">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= h($avatarUrl) ?>" alt="<?= h($me['name']) ?>" class="h-full w-full rounded-2xl border-4 border-base-100 bg-base-200 object-cover object-center shadow-md">
                    <?php else: ?>
                        <div class="flex h-full w-full items-center justify-center rounded-2xl border-4 border-base-100 bg-primary text-3xl font-extrabold tracking-tight text-primary-content shadow-md">
                            <?= h($initials) ?>
                        </div>
                    <?php endif; ?>
                    <span class="absolute right-1 bottom-1 block size-3.5 rounded-full border-2 border-base-100 <?= $me['status'] === User::ACTIVE ? 'bg-success' : 'bg-base-content/40' ?>" title="<?= h($me['status']) ?>"></span>
                </div>

                <!-- Name, Role & Meta -->
                <div class="min-w-0 sm:pb-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-extrabold leading-tight tracking-tight sm:text-2xl"><?= h($me['name']) ?></h2>
                        <?= userStatusBadge($me['status']) ?>
                        <?php if ($me['pending_role']): ?><span class="badge badge-warning badge-sm">Head of Department pending</span><?php endif; ?>
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-base-content/70">
                        <span class="badge <?= $roleTone ?> badge-sm font-semibold"><?= h($me['role']) ?></span>
                        <span><i class="fas fa-building me-1 text-primary/80" aria-hidden="true"></i><?= h($me['department_name'] ?? '-') ?></span>
                        <span class="font-mono"><i class="fas fa-id-badge me-1 text-primary/80" aria-hidden="true"></i><?= h($me['staff_id']) ?></span>
                        <span><i class="fas fa-calendar me-1 text-primary/80" aria-hidden="true"></i>Member since <?= h($memberSince) ?></span>
                    </div>
                </div>
            </div>

            <!-- Single Clean Action Group -->
            <div class="flex flex-wrap items-center gap-2 sm:pb-1">
                <a class="btn btn-primary btn-sm" href="profile.php?edit=1" data-open-modal="editProfileModal"><i class="fas fa-pen"></i>Edit Profile</a>
                <a class="btn btn-outline btn-sm" href="profile.php?password=1#password" data-open-modal="changePasswordModal"><i class="fas fa-key"></i>Change Password</a>
            </div>
        </div>
    </div>

    <!-- Horizontal Summary Stats Strip -->
    <div class="grid grid-cols-1 divide-y divide-base-200 border-t border-base-200 bg-base-200/30 sm:divide-x sm:divide-y-0 <?= $isDriver ? 'sm:grid-cols-2 lg:grid-cols-4' : 'sm:grid-cols-3' ?>">
        <?php foreach ($heroStats as $st): ?>
            <div class="flex items-center gap-3 px-5 py-3.5 sm:px-6">
                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/12 text-primary">
                    <i class="fas fa-<?= h($st['icon']) ?> text-sm" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-xs text-base-content/60"><?= h($st['label']) ?></div>
                    <div class="text-lg font-extrabold leading-tight tabular-nums <?= $st['tone'] ?>"><?= h($st['value']) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- Account Details Grid Card -->
<section class="card border border-base-300 bg-base-100">
    <div class="card-body p-5 sm:p-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-base-200 pb-3">
            <div>
                <h3 class="text-base font-bold">Account details</h3>
                <p class="text-xs text-base-content/60">Staff ID, UIS email, department and role are managed by the Vehicle Section.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-id-card text-primary/80" aria-hidden="true"></i>Staff ID
                </div>
                <div class="mt-1 font-mono text-sm font-semibold"><?= h($me['staff_id']) ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-envelope text-primary/80" aria-hidden="true"></i>UIS email
                </div>
                <div class="mt-1 truncate text-sm font-semibold">
                    <a class="link link-hover" href="mailto:<?= h($me['email']) ?>"><?= h($me['email']) ?></a>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-phone text-primary/80" aria-hidden="true"></i>Phone number
                </div>
                <div class="mt-1 text-sm font-semibold tabular-nums">
                    <?php if (!empty($me['phone_no'])): ?>
                        <a class="link link-hover" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $me['phone_no'])) ?>"><?= h($me['phone_no']) ?></a>
                    <?php else: ?>
                        <span class="text-base-content/50">-</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-building text-primary/80" aria-hidden="true"></i>Department
                </div>
                <div class="mt-1 text-sm font-semibold"><?= h($me['department_name'] ?? '-') ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-user-tag text-primary/80" aria-hidden="true"></i>Role
                </div>
                <div class="mt-1 text-sm font-semibold">
                    <?= h($me['role']) ?>
                    <?php if ($me['pending_role']): ?>
                        <div class="mt-1"><span class="badge badge-warning badge-xs">Head of Department role waiting for confirmation</span></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-calendar-check text-primary/80" aria-hidden="true"></i>Joined
                </div>
                <div class="mt-1 text-sm font-semibold"><?= h(fmtD($me['created_at'] ?? null)) ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5 sm:col-span-2 lg:col-span-3">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-location-dot text-primary/80" aria-hidden="true"></i>Address
                </div>
                <div class="mt-1 text-sm font-semibold"><?= nl2br(h($me['address'] ?: '-')) ?></div>
            </div>
        </div>

        <?php if ($isDriver):
            $licList = array_filter(array_map('trim', explode(',', (string)$me['licence_classes'])));
            $licExpired = !empty($me['licence_expiry']) && $me['licence_expiry'] < date('Y-m-d');
            $licSoon = !$licExpired && !empty($me['licence_expiry']) && $me['licence_expiry'] <= date('Y-m-d', strtotime('+30 days'));
        ?>
            <div class="mt-5 border-t border-base-200 pt-5">
                <h4 class="mb-3 text-xs font-semibold uppercase tracking-wide text-base-content/55">Driver credentials</h4>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                    <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                            <i class="fas fa-id-badge text-primary/80" aria-hidden="true"></i>Licence class
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <?php foreach ($licList as $lc): ?>
                                <span class="badge badge-primary badge-soft badge-sm font-mono font-bold"><?= h($lc) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                            <i class="fas fa-calendar-xmark text-primary/80" aria-hidden="true"></i>Licence expiry date
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-sm font-semibold">
                            <span><?= h(fmtD($me['licence_expiry'])) ?></span>
                            <?php if ($licExpired): ?><span class="badge badge-error badge-xs">expired</span>
                            <?php elseif ($licSoon): ?><span class="badge badge-warning badge-xs">expiring soon</span><?php endif; ?>
                        </div>
                    </div>
                    <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                            <i class="fas fa-briefcase text-primary/80" aria-hidden="true"></i>Start date of service
                        </div>
                        <div class="mt-1 text-sm font-semibold">
                            <?= h(fmtD($me['start_date'])) ?>
                            <span class="text-xs font-normal text-base-content/60">(<?= h(Driver::getYearsOfExperience($me)) ?> years)</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Edit Profile Modal -->
<dialog id="editProfileModal" class="modal">
    <div class="modal-box max-w-xl border border-base-300 bg-base-100 p-0">
        <div class="flex items-center justify-between border-b border-base-200 px-5 py-4">
            <div>
                <h3 class="text-base font-bold"><i class="fas fa-pen me-1.5 text-primary" aria-hidden="true"></i>Edit Profile</h3>
                <p class="text-xs text-base-content/60">Update your profile picture, name, phone number or address.</p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs btn-circle" data-close-modal="editProfileModal" aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="post" action="profile.php" enctype="multipart/form-data" class="grid grid-cols-2 gap-4 p-5" novalidate>
            <input type="hidden" name="action" value="profile">
            <div class="col-span-2 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
                <img id="photoPreview" src="<?= $avatarUrl ? h($avatarUrl) : '' ?>" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover object-center ring-1 ring-base-300 <?= !$avatarUrl ? 'hidden' : '' ?>">
                <div class="min-w-0 flex-1">
                    <label class="mb-1 block text-sm font-medium" for="photo">Profile picture <span class="text-xs font-normal text-base-content/55">(optional)</span></label>
                    <input type="file" class="file-input file-input-sm w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                    <?= fieldError($errors, 'photo') ?>
                    <div class="mt-1 text-xs text-base-content/60">JPG, PNG or WebP, max 2 MB. Auto-cropped to 1:1 square.</div>
                </div>
            </div>
            <div class="col-span-2 sm:col-span-1">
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
            <div class="col-span-2 flex justify-end gap-2 border-t border-base-200 pt-3">
                <button type="button" class="btn btn-ghost btn-sm" data-close-modal="editProfileModal">Cancel</button>
                <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-floppy-disk"></i>Save</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<!-- Change Password Modal -->
<dialog id="changePasswordModal" class="modal">
    <div class="modal-box max-w-md border border-base-300 bg-base-100 p-0">
        <div class="flex items-center justify-between border-b border-base-200 px-5 py-4">
            <div>
                <h3 class="text-base font-bold"><i class="fas fa-key me-1.5 text-primary" aria-hidden="true"></i>Change Password</h3>
                <p class="text-xs text-base-content/60"><?= $isDriver ? 'You may change the default password you received by email.' : 'At least 8 characters with letters and numbers.' ?></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs btn-circle" data-close-modal="changePasswordModal" aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="post" action="profile.php" class="flex flex-col gap-3 p-5" novalidate>
            <input type="hidden" name="action" value="password">
            <div>
                <label class="mb-1 block text-sm font-medium" for="current_password">Current password</label>
                <div class="relative">
                    <input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'current_password') ?>" id="current_password" name="current_password" required autocomplete="current-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="current_password" aria-label="Show password"><i class="fas fa-eye"></i></button>
                </div>
                <?= fieldError($pwErrors, 'current_password') ?>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="new_password">New password</label>
                <div class="relative">
                    <input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'new_password') ?>" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="new_password" aria-label="Show password"><i class="fas fa-eye"></i></button>
                </div>
                <?= fieldError($pwErrors, 'new_password') ?>
                <div class="mt-1 text-xs text-base-content/60">At least 8 characters with letters and numbers.</div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="confirm_password">Confirm password</label>
                <div class="relative">
                    <input type="password" class="input w-full pe-10<?= errClass($pwErrors, 'confirm_password') ?>" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-1/2 right-2 -translate-y-1/2" data-pw-toggle="confirm_password" aria-label="Show password"><i class="fas fa-eye"></i></button>
                </div>
                <?= fieldError($pwErrors, 'confirm_password') ?>
            </div>
            <div class="mt-1 flex justify-end gap-2 border-t border-base-200 pt-3">
                <button type="button" class="btn btn-ghost btn-sm" data-close-modal="changePasswordModal">Cancel</button>
                <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-key"></i>Save</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script>
(function () {
    function openModal(id) {
        var dlg = document.getElementById(id);
        if (dlg && typeof dlg.showModal === 'function' && !dlg.open) { dlg.showModal(); }
    }
    function closeModal(id) {
        var dlg = document.getElementById(id);
        if (dlg && dlg.open) { dlg.close(); }
    }
    document.querySelectorAll('[data-open-modal]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            openModal(el.dataset.openModal);
        });
    });
    document.querySelectorAll('[data-close-modal]').forEach(function (el) {
        el.addEventListener('click', function () { closeModal(el.dataset.closeModal); });
    });
    var photoInput = document.getElementById('photo');
    if (photoInput) {
        photoInput.addEventListener('change', function () {
            var f = this.files && this.files[0], img = document.getElementById('photoPreview');
            if (f && img) { img.src = URL.createObjectURL(f); img.classList.remove('hidden'); }
        });
    }
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var inp = document.getElementById(btn.dataset.pwToggle);
            if (!inp) { return; }
            var show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            btn.querySelector('i').className = 'fas fa-' + (show ? 'eye-slash' : 'eye');
        });
    });
    <?php if ($editing): ?>
    openModal('editProfileModal');
    <?php elseif ($changingPw): ?>
    openModal('changePasswordModal');
    <?php else: ?>
    if (window.location.hash === '#password') { openModal('changePasswordModal'); }
    <?php endif; ?>
    window.addEventListener('hashchange', function () {
        if (window.location.hash === '#password') { openModal('changePasswordModal'); }
    });
})();
</script>
<?php adminPageEnd(); ?>
