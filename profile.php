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

// Real account activity & summary metrics (role-aware)
$recentNotifs = Notification::findByUser($uid, 8);
$unreadNotifs = Notification::countUnread($uid);
$driverTasks = [];
$monthCounts = ['request' => 0, 'internal' => 0, 'welfare' => 0, 'weekend' => 0, 'tasks' => 0, 'hours' => 0];
$userRequests = [];

if ($isDriver) {
    $driverTasks = Task::findByDriver($uid, null, null, Task::BUSY, 'DESC');
    $monthCounts = (new DriverTaskController())->monthCounts($uid);
    $completedCount = count(array_filter($driverTasks, fn($t) => $t['status'] === Task::COMPLETED));
    $upcomingCount = count(array_filter($driverTasks, fn($t) => $t['status'] !== Task::COMPLETED && strtotime($t['end_datetime']) > time()));
    $sidebarStats = [
        ['icon' => 'circle-check', 'label' => 'Tasks completed', 'value' => (string)$completedCount, 'tone' => 'text-success'],
        ['icon' => 'calendar-day', 'label' => 'Upcoming tasks', 'value' => (string)$upcomingCount, 'tone' => 'text-primary'],
        ['icon' => 'chart-simple', 'label' => 'This month', 'value' => (string)(int)$monthCounts['tasks'], 'tone' => 'text-base-content'],
        ['icon' => 'award', 'label' => 'Experience', 'value' => Driver::getYearsOfExperience($me) . ' yrs', 'tone' => 'text-secondary'],
    ];
} else {
    $userRequests = Request::findByRequester($uid);
    $totalReq = count($userRequests);
    $approvedReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::APPROVED, Request::COMPLETED], true)));
    $inProgressReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED], true)));
    $sidebarStats = [
        ['icon' => 'clipboard-list', 'label' => 'Total requests', 'value' => (string)$totalReq, 'tone' => 'text-base-content'],
        ['icon' => 'circle-check', 'label' => 'Approved', 'value' => (string)$approvedReq, 'tone' => 'text-success'],
        ['icon' => 'hourglass-half', 'label' => 'In progress', 'value' => (string)$inProgressReq, 'tone' => 'text-primary'],
        ['icon' => 'bell', 'label' => 'Unread alerts', 'value' => (string)$unreadNotifs, 'tone' => $unreadNotifs ? 'text-warning' : 'text-base-content/70'],
    ];
}

$activeTab = $pwErrors ? 'security' : (in_array($_GET['tab'] ?? '', ['activity', 'notifications', 'security'], true) ? $_GET['tab'] : 'activity');

adminPageStart('My Profile');
pageHeader('My Profile', 'user', 'Your account details, recent activity and password settings.');
?>

<div class="grid grid-cols-12 items-start gap-5">
    <!-- Left Identity & Summary Sidebar -->
    <div class="col-span-12 lg:col-span-4">
        <div class="card border border-base-300 bg-base-100">
            <div class="card-body gap-4 p-5">
                <div class="flex items-start justify-between gap-2 border-s-4 border-primary ps-3">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-extrabold leading-tight"><?= h($me['name']) ?></h2>
                        <div class="mt-1 flex items-center gap-1.5 text-xs <?= $me['status'] === User::ACTIVE ? 'text-success' : 'text-base-content/60' ?>">
                            <span class="inline-block size-2 rounded-full <?= $me['status'] === User::ACTIVE ? 'bg-success' : 'bg-base-content/40' ?>"></span>
                            <span class="font-medium"><?= h($me['status']) ?></span>
                        </div>
                    </div>
                    <span class="font-mono text-xs text-base-content/55">#<?= h($me['staff_id']) ?></span>
                </div>

                <!-- Large Square Portrait -->
                <div class="mx-auto w-full max-w-52">
                    <?php if (!empty($me['photo'])): ?>
                        <div class="relative aspect-square w-full overflow-hidden rounded-2xl bg-base-200 ring-2 ring-primary/25">
                            <img src="<?= h(SITE_URL . '/' . $me['photo']) ?>" alt="<?= h($me['name']) ?>" class="h-full w-full object-cover object-top">
                        </div>
                    <?php else: ?>
                        <div class="flex aspect-square w-full items-center justify-center rounded-2xl bg-primary/12 text-5xl font-extrabold tracking-tight text-primary ring-2 ring-primary/20">
                            <?= h($initials) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Role Badge & Membership -->
                <div class="text-center">
                    <div class="flex flex-wrap items-center justify-center gap-1.5">
                        <span class="badge <?= $roleTone ?> font-semibold"><?= h($me['role']) ?></span>
                        <?php if ($me['pending_role']): ?>
                            <span class="badge badge-warning badge-sm">Head of Department pending</span>
                        <?php endif; ?>
                    </div>
                    <div class="mt-2 text-xs font-medium text-base-content/80"><?= h($me['department_name'] ?? '-') ?></div>
                    <div class="mt-0.5 text-xs text-base-content/55">Member since <?= h($memberSince) ?></div>
                </div>

                <!-- Quick Metrics List -->
                <div class="divide-y divide-base-200 border-y border-base-200 py-1 text-sm">
                    <?php foreach ($sidebarStats as $st): ?>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <span class="flex items-center gap-2 text-xs text-base-content/70">
                                <i class="fas fa-<?= h($st['icon']) ?> w-4 text-center text-primary/80" aria-hidden="true"></i>
                                <?= h($st['label']) ?>
                            </span>
                            <span class="font-bold tabular-nums <?= $st['tone'] ?>"><?= h($st['value']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Quick Actions -->
                <div class="flex flex-col gap-2">
                    <?php if (!$editing): ?>
                        <a class="btn btn-primary btn-sm w-full" href="profile.php?edit=1"><i class="fas fa-pen"></i>Edit Profile</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline btn-sm w-full" data-open-tab="security"><i class="fas fa-key"></i>Change Password</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Main Workspace: User Info + Tabbed Activity / Notifications / Security -->
    <div class="col-span-12 space-y-5 lg:col-span-8">
        <!-- User Info / Inline Edit Card -->
        <section class="card border border-base-300 bg-base-100">
            <div class="card-body p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-base-200 pb-3">
                    <div>
                        <h3 class="text-base font-bold"><?= $editing ? 'Edit Profile' : 'User info' ?></h3>
                        <p class="text-xs text-base-content/60">Staff ID, UIS email, department and role are managed by the Vehicle Section.</p>
                    </div>
                    <?php if (!$editing): ?>
                        <a class="btn btn-primary btn-sm" href="profile.php?edit=1"><i class="fas fa-pen"></i>Edit Profile</a>
                    <?php else: ?>
                        <a class="btn btn-ghost btn-sm" href="profile.php"><i class="fas fa-xmark"></i>Cancel</a>
                    <?php endif; ?>
                </div>

                <?php if (!$editing): ?>
                    <div class="grid grid-cols-1 gap-6 md:grid-cols-12">
                        <div class="md:col-span-7">
                            <dl>
                                <?= dlRow('Staff ID', '<span class="font-mono font-medium">' . h($me['staff_id']) . '</span>') ?>
                                <?= dlRow('Name', '<span class="font-medium">' . h($me['name']) . '</span>') ?>
                                <?= dlRow('Department', h($me['department_name'] ?? '-')) ?>
                                <?= dlRow('Role', h($me['role']) . ($me['pending_role'] ? ' <span class="badge badge-warning badge-xs ms-1">Head of Department role waiting for confirmation</span>' : '')) ?>
                                <?= dlRow('Address', nl2br(h($me['address'] ?: '-'))) ?>
                            </dl>
                        </div>
                        <div class="space-y-2.5 md:col-span-5 md:border-s md:border-base-200 md:ps-5">
                            <div class="text-xs font-semibold uppercase tracking-wide text-base-content/50">Contact &amp; account</div>
                            <a href="mailto:<?= h($me['email']) ?>" class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs transition hover:border-primary/40">
                                <i class="fas fa-envelope w-4 text-center text-primary" aria-hidden="true"></i>
                                <span class="min-w-0 truncate font-medium"><?= h($me['email']) ?></span>
                            </a>
                            <?php if (!empty($me['phone_no'])): ?>
                                <a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $me['phone_no'])) ?>" class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs transition hover:border-primary/40">
                                    <i class="fas fa-phone w-4 text-center text-primary" aria-hidden="true"></i>
                                    <span class="font-medium tabular-nums"><?= h($me['phone_no']) ?></span>
                                </a>
                            <?php endif; ?>
                            <div class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs">
                                <i class="fas fa-calendar-check w-4 text-center text-primary" aria-hidden="true"></i>
                                <span class="text-base-content/70">Joined <strong class="text-base-content"><?= h(fmtD($me['created_at'] ?? null)) ?></strong></span>
                            </div>

                            <?php if ($isDriver):
                                $licList = array_filter(array_map('trim', explode(',', (string)$me['licence_classes'])));
                                $licExpired = !empty($me['licence_expiry']) && $me['licence_expiry'] < date('Y-m-d');
                                $licSoon = !$licExpired && !empty($me['licence_expiry']) && $me['licence_expiry'] <= date('Y-m-d', strtotime('+30 days'));
                            ?>
                                <div class="pt-2 text-xs font-semibold uppercase tracking-wide text-base-content/50">Driver credentials</div>
                                <div class="rounded-lg border border-base-300/70 bg-base-200/35 p-3 text-xs space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-base-content/65">Licence class</span>
                                        <span class="flex flex-wrap gap-1">
                                            <?php foreach ($licList as $lc): ?><span class="badge badge-primary badge-soft badge-xs font-mono font-bold"><?= h($lc) ?></span><?php endforeach; ?>
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-base-content/65">Licence expiry</span>
                                        <span class="font-medium">
                                            <?= h(fmtD($me['licence_expiry'])) ?>
                                            <?php if ($licExpired): ?><span class="badge badge-error badge-xs ms-1">expired</span>
                                            <?php elseif ($licSoon): ?><span class="badge badge-warning badge-xs ms-1">expiring soon</span><?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-base-content/65">Start date of service</span>
                                        <span class="font-medium"><?= h(fmtD($me['start_date'])) ?></span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="post" enctype="multipart/form-data" class="grid grid-cols-2 gap-4" novalidate>
                        <input type="hidden" name="action" value="profile">
                        <div class="col-span-2 flex flex-wrap items-center gap-4 rounded-xl border border-base-300 bg-base-200/40 p-3">
                            <img id="photoPreview" src="<?= !empty($me['photo']) ? h(SITE_URL . '/' . $me['photo']) : '' ?>" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover object-top ring-1 ring-base-300 <?= empty($me['photo']) ? 'hidden' : '' ?>">
                            <div class="min-w-0 flex-1">
                                <label class="mb-1 block text-sm font-medium" for="photo">Profile picture <span class="text-xs font-normal text-base-content/55">(optional)</span></label>
                                <input type="file" class="file-input file-input-sm w-full<?= errClass($errors, 'photo', 'file-input') ?>" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                                <?= fieldError($errors, 'photo') ?>
                                <div class="mt-1 text-xs text-base-content/60">JPG, PNG or WebP, max 2 MB.</div>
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
                            <a class="btn btn-ghost btn-sm" href="profile.php">Cancel</a>
                            <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-floppy-disk"></i>Save</button>
                        </div>
                    </form>
                    <script>
                    document.getElementById('photo').addEventListener('change', function () {
                        var f = this.files && this.files[0], img = document.getElementById('photoPreview');
                        if (f && img) { img.src = URL.createObjectURL(f); img.classList.remove('hidden'); }
                    });
                    </script>
                <?php endif; ?>
            </div>
        </section>

        <!-- Tabbed Activity / Notifications / Security Card -->
        <section class="card border border-base-300 bg-base-100" id="password">
            <div class="card-body p-5">
                <div role="tablist" class="tabs tabs-border mb-4 border-b border-base-200">
                    <button type="button" role="tab" class="tab gap-1.5 font-medium <?= $activeTab === 'activity' ? 'tab-active' : '' ?>" data-tab-btn="activity">
                        <i class="fas fa-clock-rotate-left text-xs" aria-hidden="true"></i>Activity
                    </button>
                    <button type="button" role="tab" class="tab gap-1.5 font-medium <?= $activeTab === 'notifications' ? 'tab-active' : '' ?>" data-tab-btn="notifications">
                        <i class="fas fa-bell text-xs" aria-hidden="true"></i>Notifications
                        <?php if ($unreadNotifs > 0): ?><span class="badge badge-primary badge-xs"><?= (int)$unreadNotifs ?></span><?php endif; ?>
                    </button>
                    <button type="button" role="tab" class="tab gap-1.5 font-medium <?= $activeTab === 'security' ? 'tab-active' : '' ?>" data-tab-btn="security">
                        <i class="fas fa-key text-xs" aria-hidden="true"></i>Change Password
                    </button>
                </div>

                <!-- Tab 1: Activity -->
                <div data-tab-panel="activity" class="<?= $activeTab === 'activity' ? '' : 'hidden' ?>">
                    <?php if ($isDriver):
                        $recentTasks = array_slice($driverTasks, 0, 8);
                    ?>
                        <?php if (!$recentTasks): ?>
                            <div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">No tasks assigned yet.</div>
                        <?php else: ?>
                            <div class="space-y-2">
                                <?php foreach ($recentTasks as $t):
                                    $tIcon = $t['task_source'] === Task::WELFARE ? 'shield-heart' : ($t['task_source'] === Task::INTERNAL ? 'wrench' : 'route');
                                    $tSub = $t['task_source'] === Task::REQUEST ? ($t['destination'] ?: '-') : ($t['description'] ?: taskTypeLabel($t));
                                ?>
                                    <a href="driver/task.php?id=<?= (int)$t['task_id'] ?>" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-base-300/75 bg-base-200/35 px-3.5 py-2.5 text-sm transition hover:border-primary/40 hover:bg-base-200/60">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/12 text-primary"><i class="fas fa-<?= $tIcon ?> text-xs" aria-hidden="true"></i></span>
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5 font-medium">
                                                    <span class="truncate"><?= h(taskTypeLabel($t)) ?></span>
                                                    <?php if (!empty($t['plate_no'])): ?><?= plate($t['plate_no']) ?><?php endif; ?>
                                                    <?= taskStatusBadge($t['status']) ?>
                                                </div>
                                                <div class="mt-0.5 truncate text-xs text-base-content/65"><?= h($tSub) ?></div>
                                            </div>
                                        </div>
                                        <div class="shrink-0 text-right text-xs text-base-content/60 tabular-nums"><?= h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) ?></div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-3 flex justify-end">
                                <a class="btn btn-ghost btn-xs" href="driver/tasks.php">View all tasks <i class="fas fa-arrow-right ms-1"></i></a>
                            </div>
                        <?php endif; ?>
                    <?php else:
                        $recentReq = array_slice($userRequests, 0, 8);
                    ?>
                        <?php if (!$recentReq): ?>
                            <div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">
                                No vehicle requests submitted yet.
                                <div class="mt-3"><a class="btn btn-primary btn-xs" href="staff/request_vehicle.php"><i class="fas fa-plus"></i>New Request</a></div>
                            </div>
                        <?php else: ?>
                            <div class="space-y-2">
                                <?php foreach ($recentReq as $rq):
                                    $vIcon = match ($rq['vehicle_type']) { 'Bus' => 'bus', 'Lorry' => 'truck', 'Van' => 'van-shuttle', default => 'car-side' };
                                ?>
                                    <a href="staff/request.php?id=<?= (int)$rq['request_id'] ?>" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-base-300/75 bg-base-200/35 px-3.5 py-2.5 text-sm transition hover:border-primary/40 hover:bg-base-200/60">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/12 text-primary"><i class="fas fa-<?= $vIcon ?> text-xs" aria-hidden="true"></i></span>
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5 font-medium">
                                                    <span class="font-mono text-xs text-base-content/60">#<?= (int)$rq['request_id'] ?></span>
                                                    <span class="truncate"><?= h($rq['destination']) ?></span>
                                                    <?= requestStatusBadge($rq['status']) ?>
                                                </div>
                                                <div class="mt-0.5 text-xs text-base-content/65"><?= h($rq['vehicle_type']) ?> &times; <?= (int)$rq['quantity'] ?> &middot; <?= h($rq['driver_option']) ?></div>
                                            </div>
                                        </div>
                                        <div class="shrink-0 text-right text-xs text-base-content/60 tabular-nums"><?= h(fmtPeriod($rq['depart_datetime'], $rq['return_datetime'])) ?></div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-3 flex justify-end">
                                <a class="btn btn-ghost btn-xs" href="staff/my_requests.php">View all requests <i class="fas fa-arrow-right ms-1"></i></a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Tab 2: Notifications -->
                <div data-tab-panel="notifications" class="<?= $activeTab === 'notifications' ? '' : 'hidden' ?>">
                    <?php if (!$recentNotifs): ?>
                        <div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">No notifications yet.</div>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($recentNotifs as $nf): $isUnread = empty($nf['is_read']); ?>
                                <a href="notifications.php?open=<?= (int)$nf['notification_id'] ?>" class="flex items-start justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-sm transition hover:border-primary/40 <?= $isUnread ? 'border-primary/35 bg-primary/5' : 'border-base-300/75 bg-base-200/35' ?>">
                                    <div class="flex min-w-0 items-start gap-2.5">
                                        <span class="mt-1.5 inline-block size-2 shrink-0 rounded-full <?= $isUnread ? 'bg-primary' : 'bg-base-content/25' ?>"></span>
                                        <span class="min-w-0 leading-snug <?= $isUnread ? 'font-medium text-base-content' : 'text-base-content/80' ?>"><?= h($nf['message']) ?></span>
                                    </div>
                                    <span class="shrink-0 text-xs text-base-content/55 tabular-nums"><?= h(fmtDT($nf['date_sent'])) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-3 flex justify-end">
                            <a class="btn btn-ghost btn-xs" href="notifications.php">View all notifications <i class="fas fa-arrow-right ms-1"></i></a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Tab 3: Change Password -->
                <div data-tab-panel="security" class="<?= $activeTab === 'security' ? '' : 'hidden' ?>">
                    <?php if ($isDriver): ?><p class="mb-3 text-sm text-base-content/65">You may change the default password you received by email.</p><?php endif; ?>
                    <form method="post" class="grid max-w-lg grid-cols-1 gap-3" novalidate>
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
                        <div class="mt-1 flex justify-end"><button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-key"></i>Save</button></div>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>

<script>
(function () {
    function openTab(name) {
        document.querySelectorAll('[data-tab-btn]').forEach(function (b) {
            b.classList.toggle('tab-active', b.dataset.tabBtn === name);
        });
        document.querySelectorAll('[data-tab-panel]').forEach(function (p) {
            p.classList.toggle('hidden', p.dataset.tabPanel !== name);
        });
    }
    document.querySelectorAll('[data-tab-btn]').forEach(function (b) {
        b.addEventListener('click', function () { openTab(b.dataset.tabBtn); });
    });
    document.querySelectorAll('[data-open-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
            openTab(b.dataset.openTab);
            var card = document.getElementById('password');
            if (card) { card.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        });
    });
    if (window.location.hash === '#password') { openTab('security'); }
    window.addEventListener('hashchange', function () {
        if (window.location.hash === '#password') { openTab('security'); }
    });
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var inp = document.getElementById(btn.dataset.pwToggle);
            if (!inp) { return; }
            var show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            btn.querySelector('i').className = 'fas fa-' + (show ? 'eye-slash' : 'eye');
        });
    });
})();
</script>
<?php adminPageEnd(); ?>
