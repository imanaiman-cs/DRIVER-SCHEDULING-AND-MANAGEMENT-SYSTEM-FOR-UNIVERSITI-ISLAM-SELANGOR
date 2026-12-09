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
        ['icon' => 'award', 'label' => 'Experience', 'value' => Driver::getYearsOfExperience($u) . ' yrs', 'tone' => 'text-secondary'],
    ];
} else {
    $userRequests = Request::findByRequester($uid);
    $totalReq = count($userRequests);
    $approvedReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::APPROVED, Request::COMPLETED], true)));
    $pendingReq = count(array_filter($userRequests, fn($r) => in_array($r['status'], [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED], true)));
    $sidebarStats = [
        ['icon' => 'clipboard-list', 'label' => 'Total requests', 'value' => (string)$totalReq, 'tone' => 'text-base-content'],
        ['icon' => 'circle-check', 'label' => 'Approved', 'value' => (string)$approvedReq, 'tone' => 'text-success'],
        ['icon' => 'hourglass-half', 'label' => 'In progress', 'value' => (string)$pendingReq, 'tone' => 'text-primary'],
    ];
}

$actions = '<a class="btn btn-ghost" href="users.php"><i class="fas fa-arrow-left"></i>Back</a><a class="btn btn-outline" href="edit_user.php?id=' . $uid . '"><i class="fas fa-pen"></i>Edit</a>';
if ($uid !== (int)$_SESSION['user_id']) {
    $actions .= '<form method="post" action="users.php"><input type="hidden" name="user_id" value="' . $uid . '">'
        . ($u['status'] === User::ACTIVE
            ? '<button class="btn btn-outline btn-error" name="action" value="deactivate" type="submit" data-confirm="' . h($u['name']) . ' will no longer be able to log in. All records remain in the system." data-confirm-title="Deactivate this account?" data-confirm-button="Confirm" data-confirm-tone="danger"><i class="fas fa-user-slash"></i>Deactivate</button>'
            : '<button class="btn btn-outline btn-success" name="action" value="activate" type="submit"><i class="fas fa-user-check"></i>Activate</button>') . '</form>';
}
adminPageStart('User Account');
pageHeader('User Account', 'user', $u['role'] . ' · ' . $u['department_name'], $actions);
?>

<div class="grid grid-cols-12 items-start gap-5">
    <!-- Left Identity & Contact Sidebar -->
    <div class="col-span-12 lg:col-span-4">
        <div class="card border border-base-300 bg-base-100">
            <div class="card-body gap-4 p-5">
                <div class="flex items-start justify-between gap-2 border-s-4 border-primary ps-3">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-extrabold leading-tight"><?= h($u['name']) ?></h2>
                        <div class="mt-1 flex items-center gap-1.5 text-xs <?= $u['status'] === User::ACTIVE ? 'text-success' : 'text-base-content/60' ?>">
                            <span class="inline-block size-2 rounded-full <?= $u['status'] === User::ACTIVE ? 'bg-success' : 'bg-base-content/40' ?>"></span>
                            <span class="font-medium"><?= h($u['status']) ?></span>
                        </div>
                    </div>
                    <span class="font-mono text-xs text-base-content/55">#<?= h($u['staff_id']) ?></span>
                </div>

                <!-- Large Square Portrait -->
                <div class="mx-auto w-full max-w-52">
                    <?php if (!empty($u['photo'])): ?>
                        <div class="relative aspect-square w-full overflow-hidden rounded-2xl bg-base-200 ring-2 ring-primary/25">
                            <img src="<?= h(SITE_URL . '/' . $u['photo']) ?>" alt="<?= h($u['name']) ?>" class="h-full w-full object-cover object-top">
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
                        <span class="badge <?= $roleTone ?> font-semibold"><?= h($u['role']) ?></span>
                        <?php if ($u['pending_role']): ?><span class="badge badge-warning badge-sm">asks: Head of Department</span><?php endif; ?>
                    </div>
                    <div class="mt-2 text-xs font-medium text-base-content/80"><?= h($u['department_name'] ?? '-') ?></div>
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

                <!-- Quick Contact Buttons -->
                <div class="flex flex-col gap-2">
                    <a class="btn btn-primary btn-sm w-full" href="mailto:<?= h($u['email']) ?>"><i class="fas fa-envelope"></i>Send Email</a>
                    <?php if (!empty($u['phone_no'])): ?>
                        <a class="btn btn-outline btn-sm w-full" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $u['phone_no'])) ?>"><i class="fas fa-phone"></i><?= h($u['phone_no']) ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Main Workspace -->
    <div class="col-span-12 space-y-5 lg:col-span-8">
        <?php if ($blockers): ?>
            <div class="alert alert-soft alert-warning block">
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

        <!-- User Info Card -->
        <section class="card border border-base-300 bg-base-100">
            <div class="card-body p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-base-200 pb-3">
                    <h3 class="text-base font-bold">User info</h3>
                    <a class="btn btn-primary btn-sm" href="edit_user.php?id=<?= $uid ?>"><i class="fas fa-pen"></i>Edit</a>
                </div>
                <div class="grid grid-cols-1 gap-6 md:grid-cols-12">
                    <div class="md:col-span-7">
                        <dl>
                            <?= dlRow('Staff ID', '<span class="font-mono font-medium">' . h($u['staff_id']) . '</span>') ?>
                            <?= dlRow('Name', '<span class="font-medium">' . h($u['name']) . '</span>') ?>
                            <?= dlRow('Department', h($u['department_name'] ?? '-')) ?>
                            <?= dlRow('Role', h($u['role']) . ($u['pending_role'] ? ' <span class="badge badge-warning badge-xs ms-1">asks: Head of Department</span>' : '')) ?>
                            <?= dlRow('Address', nl2br(h($u['address'] ?: '-'))) ?>
                        </dl>
                    </div>
                    <div class="space-y-2.5 md:col-span-5 md:border-s md:border-base-200 md:ps-5">
                        <div class="text-xs font-semibold uppercase tracking-wide text-base-content/50">Contact &amp; account</div>
                        <a href="mailto:<?= h($u['email']) ?>" class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs transition hover:border-primary/40">
                            <i class="fas fa-envelope w-4 text-center text-primary" aria-hidden="true"></i>
                            <span class="min-w-0 truncate font-medium"><?= h($u['email']) ?></span>
                        </a>
                        <?php if (!empty($u['phone_no'])): ?>
                            <a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $u['phone_no'])) ?>" class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs transition hover:border-primary/40">
                                <i class="fas fa-phone w-4 text-center text-primary" aria-hidden="true"></i>
                                <span class="font-medium tabular-nums"><?= h($u['phone_no']) ?></span>
                            </a>
                        <?php endif; ?>
                        <div class="flex items-center gap-2.5 rounded-lg border border-base-300/70 bg-base-200/35 px-3 py-2 text-xs">
                            <i class="fas fa-calendar-check w-4 text-center text-primary" aria-hidden="true"></i>
                            <span class="text-base-content/70">Created <strong class="text-base-content"><?= h(fmtDT($u['created_at'])) ?></strong></span>
                        </div>

                        <?php if ($isDriver):
                            $licList = array_filter(array_map('trim', explode(',', (string)$u['licence_classes'])));
                            $licExpired = !empty($u['licence_expiry']) && $u['licence_expiry'] < date('Y-m-d');
                            $licSoon = !$licExpired && !empty($u['licence_expiry']) && $u['licence_expiry'] <= date('Y-m-d', strtotime('+30 days'));
                        ?>
                            <div class="pt-2 text-xs font-semibold uppercase tracking-wide text-base-content/50">Driver credentials</div>
                            <div class="space-y-2 rounded-lg border border-base-300/70 bg-base-200/35 p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-base-content/65">Licence class</span>
                                    <span class="flex flex-wrap gap-1">
                                        <?php foreach ($licList as $lc): ?><span class="badge badge-primary badge-soft badge-xs font-mono font-bold"><?= h($lc) ?></span><?php endforeach; ?>
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-base-content/65">Licence expiry</span>
                                    <span class="font-medium">
                                        <?= h(fmtD($u['licence_expiry'])) ?>
                                        <?php if ($licExpired): ?><span class="badge badge-error badge-xs ms-1">expired</span>
                                        <?php elseif ($licSoon): ?><span class="badge badge-warning badge-xs ms-1">expiring soon</span><?php endif; ?>
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-base-content/65">Start date of service</span>
                                    <span class="font-medium"><?= h(fmtD($u['start_date'])) ?> (<?= h(Driver::getYearsOfExperience($u)) ?> yrs)</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bottom Activity / Workload Card -->
        <?php if ($isDriver):
            $recentTasks = array_slice($driverTasks, 0, 8);
        ?>
            <section class="card border border-base-300 bg-base-100">
                <div class="card-body p-5">
                    <div role="tablist" class="tabs tabs-border mb-4 border-b border-base-200">
                        <button type="button" role="tab" class="tab tab-active gap-1.5 font-medium" data-tab-btn="month">
                            <i class="fas fa-chart-simple text-xs" aria-hidden="true"></i>This month
                        </button>
                        <button type="button" role="tab" class="tab gap-1.5 font-medium" data-tab-btn="tasks">
                            <i class="fas fa-clock-rotate-left text-xs" aria-hidden="true"></i>Recent tasks
                            <span class="badge badge-ghost badge-xs"><?= count($driverTasks) ?></span>
                        </button>
                    </div>

                    <div data-tab-panel="month">
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3">
                                <div class="text-xs text-base-content/60">Request tasks</div>
                                <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['request'] ?></div>
                            </div>
                            <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3">
                                <div class="text-xs text-base-content/60">Internal tasks</div>
                                <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['internal'] ?></div>
                            </div>
                            <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3">
                                <div class="text-xs text-base-content/60">Welfare duties</div>
                                <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['welfare'] ?></div>
                            </div>
                            <div class="rounded-xl border border-base-300/70 bg-base-200/45 p-3">
                                <div class="text-xs text-base-content/60">Weekend tasks</div>
                                <div class="mt-1 text-xl font-extrabold tabular-nums"><?= (int)$monthCounts['weekend'] ?></div>
                            </div>
                        </div>
                        <a class="btn btn-sm btn-outline mt-4" href="schedule.php?driver_id=<?= $uid ?>"><i class="fas fa-calendar-days"></i>Open the schedule</a>
                    </div>

                    <div data-tab-panel="tasks" class="hidden">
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
                    </div>
                </div>
            </section>
            <script>
            (function () {
                document.querySelectorAll('[data-tab-btn]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        var name = b.dataset.tabBtn;
                        document.querySelectorAll('[data-tab-btn]').forEach(function (x) { x.classList.toggle('tab-active', x.dataset.tabBtn === name); });
                        document.querySelectorAll('[data-tab-panel]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.tabPanel !== name); });
                    });
                });
            })();
            </script>
        <?php else:
            $recentReq = array_slice($userRequests, 0, 8);
        ?>
            <section class="card border border-base-300 bg-base-100">
                <div class="card-body p-5">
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
    </div>
</div>
<?php adminPageEnd(); ?>
