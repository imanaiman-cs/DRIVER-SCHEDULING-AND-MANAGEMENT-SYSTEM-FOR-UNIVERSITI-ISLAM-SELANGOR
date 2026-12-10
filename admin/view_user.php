<?php
// ============================================================
// admin/view_user.php  -  View Layer: UserManagementUI (SDD_CLASS_102) - UC001B account details (driver: licence class, expiry, start date of service),
// with Edit and Deactivate (UC001D). When a deactivation is refused, the tasks to replace are listed.
// ============================================================
$current_page = 'view_user.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$ac = new AccountController();
$u = $ac->getProfile((int)($_GET['id'] ?? 0));
if (!$u) { setFlash('danger', 'No record is found.'); header('Location: users.php'); exit(); }
$uid = (int)$u['user_id'];
$blockers = $u['status'] === User::ACTIVE ? $ac->deactivateBlockers($u) : [];
$isDriver = $u['role'] === User::DRIVER;

$initials = '';
foreach (preg_split('/\s+/', trim((string)$u['name'])) as $part) {
    if ($part !== '' && !in_array(strtolower($part), ['bin', 'binti', 'bt', 'b.'], true)) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) { break; }
    }
}
if ($initials === '') { $initials = 'U'; }

$roleTone = match ($u['role']) {
    User::HOA => 'badge-secondary',
    User::AA => 'badge-primary',
    User::HOD => 'badge-info',
    User::DRIVER => 'badge-accent',
    default => 'badge-neutral',
};
$memberSince = !empty($u['created_at']) ? date('M Y', strtotime($u['created_at'])) : '-';
$avatarUrl = userPhotoUrl($u['photo'] ?? null, $u['staff_id'] ?? null);

$driverTasks = [];
$monthCounts = ['request' => 0, 'internal' => 0, 'welfare' => 0, 'weekend' => 0, 'tasks' => 0, 'hours' => 0];
$userRequests = [];

if ($isDriver) {
    $driverTasks = Task::findByDriver($uid, null, null, Task::BUSY, 'DESC');
    $monthCounts = (new DriverTaskController())->monthCounts($uid);
    $completedCount = count(array_filter($driverTasks, fn($t) => $t['status'] === Task::COMPLETED));
    $upcomingCount = count(array_filter($driverTasks, fn($t) => $t['status'] !== Task::COMPLETED && strtotime($t['end_datetime']) > time()));
    $heroStats = [
        ['icon' => 'circle-check', 'label' => 'Tasks completed', 'value' => (string)$completedCount, 'tone' => 'text-success'],
        ['icon' => 'calendar-day', 'label' => 'Upcoming tasks', 'value' => (string)$upcomingCount, 'tone' => 'text-primary'],
        ['icon' => 'chart-simple', 'label' => 'This month', 'value' => (string)(int)$monthCounts['tasks'], 'tone' => 'text-base-content'],
        ['icon' => 'award', 'label' => 'Experience', 'value' => Driver::getYearsOfExperience($u) . ' yrs', 'tone' => 'text-secondary'],
    ];
} else {
    $userRequests = Request::findByRequester($uid)['rows'] ?? [];
    $totalReq = count($userRequests);
    $approvedReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::APPROVED, Request::COMPLETED], true)));
    $pendingReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED], true)));
    $heroStats = [
        ['icon' => 'clipboard-list', 'label' => 'Total requests', 'value' => (string)$totalReq, 'tone' => 'text-base-content'],
        ['icon' => 'circle-check', 'label' => 'Approved', 'value' => (string)$approvedReq, 'tone' => 'text-success'],
        ['icon' => 'hourglass-half', 'label' => 'In progress', 'value' => (string)$pendingReq, 'tone' => 'text-primary'],
    ];
}

$actions = '<a class="btn btn-ghost" href="users.php"><i class="fas fa-arrow-left"></i>Back</a>';
adminPageStart('User Account');
pageHeader('User Account', 'user', $u['role'] . ' · ' . $u['department_name'], $actions);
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
                <div class="relative -mt-12 h-24 w-24 shrink-0 sm:-mt-14 sm:h-28 sm:w-28">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= h($avatarUrl) ?>" alt="<?= h($u['name']) ?>" class="h-full w-full rounded-2xl border-4 border-base-100 bg-base-200 object-cover object-center shadow-md">
                    <?php else: ?>
                        <div class="flex h-full w-full items-center justify-center rounded-2xl border-4 border-base-100 bg-primary text-3xl font-extrabold tracking-tight text-primary-content shadow-md">
                            <?= h($initials) ?>
                        </div>
                    <?php endif; ?>
                    <span class="absolute right-1 bottom-1 block size-3.5 rounded-full border-2 border-base-100 <?= $u['status'] === User::ACTIVE ? 'bg-success' : 'bg-base-content/40' ?>" title="<?= h($u['status']) ?>"></span>
                </div>

                <div class="min-w-0 sm:pb-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-extrabold leading-tight tracking-tight sm:text-2xl"><?= h($u['name']) ?></h2>
                        <?= userStatusBadge($u['status']) ?>
                        <?php if ($u['pending_role']): ?><span class="badge badge-warning badge-sm">asks: Head of Department</span><?php endif; ?>
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-base-content/70">
                        <span class="badge <?= $roleTone ?> badge-sm font-semibold"><?= h($u['role']) ?></span>
                        <span><i class="fas fa-building me-1 text-primary/80" aria-hidden="true"></i><?= h($u['department_name'] ?? '-') ?></span>
                        <span class="font-mono"><i class="fas fa-id-badge me-1 text-primary/80" aria-hidden="true"></i><?= h($u['staff_id']) ?></span>
                        <span><i class="fas fa-calendar me-1 text-primary/80" aria-hidden="true"></i>Member since <?= h($memberSince) ?></span>
                    </div>
                </div>
            </div>

            <!-- Single Clean Action Group -->
            <div class="flex flex-wrap items-center gap-2 sm:pb-1">
                <a class="btn btn-primary btn-sm" href="edit_user.php?id=<?= $uid ?>"><i class="fas fa-pen"></i>Edit</a>
                <?php if ($uid !== (int)$_SESSION['user_id']): ?>
                    <form method="post" action="users.php" class="inline">
                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                        <?php if ($u['status'] === User::ACTIVE): ?>
                            <button class="btn btn-outline btn-error btn-sm" name="action" value="deactivate" type="submit" data-confirm="<?= h($u['name']) ?> will no longer be able to log in. All records remain in the system." data-confirm-title="Deactivate this account?" data-confirm-button="Confirm" data-confirm-tone="danger"><i class="fas fa-user-slash"></i>Deactivate</button>
                        <?php else: ?>
                            <button class="btn btn-outline btn-success btn-sm" name="action" value="activate" type="submit"><i class="fas fa-user-check"></i>Activate</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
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

<?php if ($blockers): ?>
    <div class="alert alert-soft alert-warning mb-5 block">
        <div class="font-semibold"><i class="fas fa-triangle-exclamation me-1"></i>Before deactivating</div>
        <p class="text-sm"><?= h($blockers['message']) ?></p>
        <?php if ($blockers['tasks']): ?>
            <ul class="mt-2 text-sm">
                <?php foreach ($blockers['tasks'] as $t): ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 border-t border-base-300 py-1.5">
                        <span><?= h(taskTypeLabel($t)) ?>, <?= h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) ?> <?= plate($t['plate_no']) ?> <?= taskStatusBadge($t['status']) ?></span>
                        <?php if ($t['status'] === Task::APPROVED): ?>
                            <a class="btn btn-xs btn-primary" href="replace_driver.php?task=<?= (int)$t['task_id'] ?>">Replace Driver</a>
                        <?php else: ?>
                            <span class="text-xs text-base-content/60">Waiting for the Head of Admin</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Account Details Grid Card -->
<section class="card mb-5 border border-base-300 bg-base-100">
    <div class="card-body p-5 sm:p-6">
        <div class="mb-4 border-b border-base-200 pb-3">
            <h3 class="text-base font-bold">Account details</h3>
        </div>

        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-id-card text-primary/80" aria-hidden="true"></i>Staff ID
                </div>
                <div class="mt-1 font-mono text-sm font-semibold"><?= h($u['staff_id']) ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-envelope text-primary/80" aria-hidden="true"></i>UIS email
                </div>
                <div class="mt-1 truncate text-sm font-semibold">
                    <a class="link link-hover" href="mailto:<?= h($u['email']) ?>"><?= h($u['email']) ?></a>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-phone text-primary/80" aria-hidden="true"></i>Phone number
                </div>
                <div class="mt-1 text-sm font-semibold tabular-nums">
                    <?php if (!empty($u['phone_no'])): ?>
                        <a class="link link-hover" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $u['phone_no'])) ?>"><?= h($u['phone_no']) ?></a>
                    <?php else: ?>
                        <span class="text-base-content/50">-</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-building text-primary/80" aria-hidden="true"></i>Department
                </div>
                <div class="mt-1 text-sm font-semibold"><?= h($u['department_name'] ?? '-') ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-user-tag text-primary/80" aria-hidden="true"></i>Role
                </div>
                <div class="mt-1 text-sm font-semibold">
                    <?= h($u['role']) ?>
                    <?php if ($u['pending_role']): ?>
                        <div class="mt-1"><span class="badge badge-warning badge-xs">asks: Head of Department</span></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-calendar-check text-primary/80" aria-hidden="true"></i>Account created
                </div>
                <div class="mt-1 text-sm font-semibold"><?= h(fmtDT($u['created_at'])) ?></div>
            </div>

            <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5 sm:col-span-2 lg:col-span-3">
                <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                    <i class="fas fa-location-dot text-primary/80" aria-hidden="true"></i>Address
                </div>
                <div class="mt-1 text-sm font-semibold"><?= nl2br(h($u['address'] ?: '-')) ?></div>
            </div>
        </div>

        <?php if ($isDriver):
            $licList = array_filter(array_map('trim', explode(',', (string)$u['licence_classes'])));
            $licExpired = !empty($u['licence_expiry']) && $u['licence_expiry'] < date('Y-m-d');
            $licSoon = !$licExpired && !empty($u['licence_expiry']) && $u['licence_expiry'] <= date('Y-m-d', strtotime('+30 days'));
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
                            <span><?= h(fmtD($u['licence_expiry'])) ?></span>
                            <?php if ($licExpired): ?><span class="badge badge-error badge-xs">expired</span>
                            <?php elseif ($licSoon): ?><span class="badge badge-warning badge-xs">expiring soon</span><?php endif; ?>
                        </div>
                    </div>
                    <div class="rounded-xl border border-base-300/75 bg-base-200/25 p-3.5">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-base-content/55">
                            <i class="fas fa-briefcase text-primary/80" aria-hidden="true"></i>Start date of service
                        </div>
                        <div class="mt-1 text-sm font-semibold">
                            <?= h(fmtD($u['start_date'])) ?>
                            <span class="text-xs font-normal text-base-content/60">(<?= h(Driver::getYearsOfExperience($u)) ?> years)</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Activity / Workload Card -->
<?php if ($isDriver):
    $recentTasks = array_slice($driverTasks, 0, 8);
    $driverTab = ($_GET['tab'] ?? '') === 'tasks' ? 'tasks' : 'month';
?>
    <section class="card border border-base-300 bg-base-100" id="driver-tabs">
        <div class="card-body p-5 sm:p-6">
            <nav class="tabs tabs-border mb-4 border-b border-base-200" aria-label="Driver activity">
                <a class="tab gap-1.5 font-medium <?= $driverTab === 'month' ? 'tab-active' : '' ?>" href="view_user.php?id=<?= $uid ?>&tab=month#driver-tabs"<?= $driverTab === 'month' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-chart-simple text-xs" aria-hidden="true"></i>This month
                </a>
                <a class="tab gap-1.5 font-medium <?= $driverTab === 'tasks' ? 'tab-active' : '' ?>" href="view_user.php?id=<?= $uid ?>&tab=tasks#driver-tabs"<?= $driverTab === 'tasks' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-clock-rotate-left text-xs" aria-hidden="true"></i>Recent tasks
                    <span class="badge badge-ghost badge-xs"><?= count($driverTasks) ?></span>
                </a>
            </nav>

            <?php if ($driverTab === 'month'): ?>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3.5">
                        <div class="text-xs text-base-content/60">Request tasks</div>
                        <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['request'] ?></div>
                    </div>
                    <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3.5">
                        <div class="text-xs text-base-content/60">Internal tasks</div>
                        <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['internal'] ?></div>
                    </div>
                    <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3.5">
                        <div class="text-xs text-base-content/60">Welfare duties</div>
                        <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['welfare'] ?></div>
                    </div>
                    <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3.5">
                        <div class="text-xs text-base-content/60">Weekend tasks</div>
                        <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['weekend'] ?></div>
                    </div>
                </div>
                <a class="btn btn-sm btn-outline mt-4" href="schedule.php?driver_id=<?= $uid ?>"><i class="fas fa-calendar-days"></i>Open the schedule</a>
            <?php else: ?>
                <?php if (!$recentTasks): ?>
                    <div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">No tasks assigned yet.</div>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($recentTasks as $t):
                            $tIcon = $t['task_source'] === Task::WELFARE ? 'shield-heart' : ($t['task_source'] === Task::INTERNAL ? 'wrench' : 'route');
                            $tSub = $t['task_source'] === Task::REQUEST ? ($t['destination'] ?: '-') : ($t['description'] ?: taskTypeLabel($t));
                        ?>
                            <a href="task.php?id=<?= (int)$t['task_id'] ?>" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-base-300/75 bg-base-200/35 px-3.5 py-2.5 text-sm transition hover:border-primary/40 hover:bg-base-200/60">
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
                        <a class="btn btn-ghost btn-xs" href="schedule.php?driver_id=<?= $uid ?>">Open the schedule <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
<?php else:
    $recentReq = array_slice($userRequests, 0, 8);
?>
    <section class="card border border-base-300 bg-base-100">
        <div class="card-body p-5 sm:p-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-base-200 pb-3">
                <h3 class="text-base font-bold">Vehicle requests <span class="font-normal text-base-content/55">(<?= $totalReq ?>)</span></h3>
                <a class="btn btn-ghost btn-xs" href="vehicle_requests.php?q=<?= rawurlencode($u['name']) ?>">View all <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <?php if (!$recentReq): ?>
                <div class="rounded-xl border border-dashed border-base-300 py-8 text-center text-sm text-base-content/60">No requests submitted yet.</div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($recentReq as $rq):
                        $vIcon = match ($rq['vehicle_type']) { 'Bus' => 'bus', 'Lorry' => 'truck', 'Van' => 'van-shuttle', default => 'car-side' };
                    ?>
                        <a href="../staff/request.php?id=<?= (int)$rq['request_id'] ?>" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-base-300/75 bg-base-200/35 px-3.5 py-2.5 text-sm transition hover:border-primary/40 hover:bg-base-200/60">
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
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<?php adminPageEnd(); ?>
