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
$userRequests = $u['role'] !== User::DRIVER ? Request::findByRequester($uid) : [];
$initials = '';
foreach (preg_split('/\s+/', trim((string)$u['name'])) as $part) {
    if ($part !== '' && !in_array(strtolower($part), ['bin', 'binti', 'bt', 'b.'], true)) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) { break; }
    }
}
if ($initials === '') { $initials = 'U'; }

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

<div class="card mb-5 border border-base-300 bg-base-100">
    <div class="card-body flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <?php if (!empty($u['photo'])): ?>
                <img src="<?= h(SITE_URL . '/' . $u['photo']) ?>" alt="<?= h($u['name']) ?>" class="h-14 w-14 shrink-0 rounded-2xl object-cover object-top border border-base-300">
            <?php else: ?>
                <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-primary/15 text-lg font-extrabold text-primary">
                    <?= h($initials) ?>
                </div>
            <?php endif; ?>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-extrabold leading-tight"><?= h($u['name']) ?></h2>
                    <?= userStatusBadge($u['status']) ?>
                    <?php if ($u['pending_role']): ?><span class="badge badge-warning badge-sm">asks: Head of Department</span><?php endif; ?>
                </div>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-base-content/65">
                    <span><i class="fas fa-id-badge me-1 text-primary"></i><?= h($u['staff_id']) ?></span>
                    <span><i class="fas fa-building me-1 text-primary"></i><?= h($u['department_name']) ?></span>
                    <span><i class="fas fa-user-tag me-1 text-primary"></i><?= h($u['role']) ?></span>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-sm btn-outline" href="mailto:<?= h($u['email']) ?>"><i class="fas fa-envelope"></i><?= h($u['email']) ?></a>
            <?php if (!empty($u['phone_no'])): ?>
            <a class="btn btn-sm btn-outline" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $u['phone_no'])) ?>"><i class="fas fa-phone"></i><?= h($u['phone_no']) ?></a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-cols-12 gap-5">
<div class="col-span-12 lg:col-span-5">
<?php cardStart('Account details', 'id-card'); ?>
<dl>
    <?= dlRow('Staff ID', '<span class="font-mono">' . h($u['staff_id']) . '</span>') ?>
    <?= dlRow('Name', h($u['name'])) ?>
    <?= dlRow('UIS email', '<a class="link link-hover" href="mailto:' . h($u['email']) . '">' . h($u['email']) . '</a>') ?>
    <?= dlRow('Phone number', $u['phone_no'] ? '<a class="link link-hover" href="tel:' . h(preg_replace('/[^0-9+]/', '', $u['phone_no'])) . '">' . h($u['phone_no']) . '</a>' : '-') ?>
    <?= dlRow('Address', h($u['address'] ?: '-')) ?>
    <?= dlRow('Department', h($u['department_name'])) ?>
    <?= dlRow('Role', h($u['role']) . ($u['pending_role'] ? ' <span class="badge badge-warning badge-sm">asks: Head of Department</span>' : '')) ?>
    <?= dlRow('Status', userStatusBadge($u['status'])) ?>
    <?php if ($u['role'] === User::DRIVER): ?>
        <?= dlRow('Licence class', h(str_replace(',', ', ', (string)$u['licence_classes']))) ?>
        <?= dlRow('Licence expiry date', h(fmtD($u['licence_expiry'])) . ($u['licence_expiry'] < date('Y-m-d') ? ' <span class="badge badge-error badge-sm">expired</span>' : '')) ?>
        <?= dlRow('Start date of service', h(fmtD($u['start_date'])) . ' (' . h(Driver::getYearsOfExperience($u)) . ' years)') ?>
    <?php endif; ?>
    <?= dlRow('Account created', h(fmtDT($u['created_at']))) ?>
</dl>
<?php cardEnd(); ?>
</div>

<div class="col-span-12 lg:col-span-7">
<?php if ($blockers): ?>
    <div class="alert alert-soft alert-warning mb-5 block"><div class="font-semibold"><i class="fas fa-triangle-exclamation me-1"></i>Before deactivating</div><p class="text-sm"><?= h($blockers['message']) ?></p>
    <?php if ($blockers['tasks']): ?><ul class="mt-2 text-sm"><?php foreach ($blockers['tasks'] as $t): ?>
        <li class="flex flex-wrap items-center justify-between gap-2 border-t border-base-300 py-1.5"><span><?= h(taskTypeLabel($t)) ?>, <?= h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) ?> <?= plate($t['plate_no']) ?> <?= taskStatusBadge($t['status']) ?></span>
        <?php if ($t['status'] === Task::APPROVED): ?><a class="btn btn-xs btn-primary" href="replace_driver.php?task=<?= (int)$t['task_id'] ?>">Replace Driver</a><?php else: ?><span class="text-xs text-base-content/60">Waiting for the Head of Admin</span><?php endif; ?></li>
    <?php endforeach; ?></ul><?php endif; ?></div>
<?php endif; ?>

<?php if ($u['role'] === User::DRIVER): $c = (new DriverTaskController())->monthCounts((int)$u['user_id']); ?>
<?php cardStart('This month', 'chart-simple'); ?>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Request tasks</div><div class="mt-1 text-xl font-extrabold"><?= (int)$c['request'] ?></div></div>
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Internal tasks</div><div class="mt-1 text-xl font-extrabold"><?= (int)$c['internal'] ?></div></div>
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Welfare duties</div><div class="mt-1 text-xl font-extrabold"><?= (int)$c['welfare'] ?></div></div>
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Weekend tasks</div><div class="mt-1 text-xl font-extrabold"><?= (int)$c['weekend'] ?></div></div>
</div>
<a class="btn btn-sm btn-outline mt-4" href="schedule.php?driver_id=<?= (int)$u['user_id'] ?>"><i class="fas fa-calendar-days"></i>Open the schedule</a>
<?php cardEnd(); ?>
<?php else:
    $totalReq = count($userRequests);
    $confirmedReq = count(array_filter($userRequests, fn($r) => $r['status'] === Request::CONFIRMED));
    $pendingReq = count(array_filter($userRequests, fn($r) => !in_array($r['status'], [Request::CONFIRMED, Request::COMPLETED, Request::CANCELLED, Request::REJECTED, Request::LAPSED], true)));
    $recentReq = array_slice($userRequests, 0, 5);
?>
<?php cardStart('Vehicle requests (' . $totalReq . ')', 'clipboard-list'); ?>
<div class="mb-4 grid grid-cols-3 gap-3">
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Total</div><div class="mt-0.5 text-xl font-extrabold"><?= $totalReq ?></div></div>
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">Confirmed</div><div class="mt-0.5 text-xl font-extrabold text-success"><?= $confirmedReq ?></div></div>
    <div class="rounded-lg bg-base-200/60 p-3"><div class="text-xs text-base-content/60">In progress</div><div class="mt-0.5 text-xl font-extrabold text-primary"><?= $pendingReq ?></div></div>
</div>
<?php if (!$recentReq): ?>
    <p class="py-4 text-center text-sm text-base-content/60">No requests submitted yet.</p>
<?php else: ?>
    <div class="divide-y divide-base-200">
    <?php foreach ($recentReq as $r): ?>
        <a href="../staff/request.php?id=<?= (int)$r['request_id'] ?>" class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm transition hover:bg-base-200/40 rounded px-2 -mx-2">
            <div class="min-w-0">
                <div class="font-semibold">#<?= (int)$r['request_id'] ?> &middot; <?= h($r['destination']) ?></div>
                <div class="text-xs text-base-content/60"><?= h(fmtPeriod($r['depart_datetime'], $r['return_datetime'])) ?> &middot; <?= h($r['vehicle_type'] . ' x ' . $r['quantity']) ?></div>
            </div>
            <?= requestStatusBadge($r['status']) ?>
        </a>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php cardEnd(); ?>
<?php endif; ?>
</div>
</div>
<?php adminPageEnd(); ?>
