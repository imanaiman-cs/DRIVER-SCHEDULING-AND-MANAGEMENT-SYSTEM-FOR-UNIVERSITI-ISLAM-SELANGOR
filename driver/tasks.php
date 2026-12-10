<?php
// ============================================================
// driver/tasks.php  -  View Layer: DriverTaskUI (SDD_CLASS_108) displayTaskList() - UC023 View Assigned Task
// Upcoming approved tasks; Waiting for report; Past Tasks (completed, UC024B). Request tasks, internal tasks, welfare duty.
// ============================================================
$current_page = 'tasks.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::DRIVER]);

$did = (int)$_SESSION['user_id'];
$dt = new DriverTaskController();
$view = in_array($_GET['view'] ?? '', ['past', 'report'], true) ? $_GET['view'] : 'upcoming';
$rows = $dt->listAssignedTasks($did, $view);
$counts = ['report' => count($dt->listAssignedTasks($did, 'report'))];

adminPageStart('My Task');
pageHeader('My Task', 'route', 'Your approved tasks. Open a task to see the details, ask to be removed from it, or write the report after the trip.');
echo tabsNav(['upcoming' => 'Upcoming', 'report' => 'Waiting for report', 'past' => 'Past Tasks'], $view, fn($k) => '?view=' . $k, $counts);
?>
<?php if (!$rows): ?>
<div class="card border border-base-300 bg-base-100 p-8 text-center text-sm text-base-content/60"><?= h($view === 'upcoming' ? 'No task is assigned.' : 'No record is found.') ?></div>
<?php else: ?>
<div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
<?php foreach ($rows as $t): $tid = (int)$t['task_id']; $isReq = $t['task_source'] === Task::REQUEST; $isInt = $t['task_source'] === Task::INTERNAL; ?>
    <div class="card border border-base-300 bg-base-100 shadow-xs transition hover:border-primary/40">
        <div class="card-body gap-3 p-4">
            <div class="flex items-start justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <?= plate($t['plate_no']) ?>
                    <?= taskStatusBadge($t['status']) ?>
                </div>
                <span class="text-xs font-semibold text-base-content/60"><?= h(taskTypeLabel($t)) ?></span>
            </div>

            <div>
                <div class="text-sm font-bold leading-snug"><?= h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) ?></div>
                <div class="mt-0.5 text-xs text-base-content/65"><?= h(trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? ''))) ?></div>
            </div>

            <div class="space-y-1.5 rounded-lg bg-base-200/60 p-3 text-xs">
                <?php if ($isReq): ?>
                    <div><span class="text-base-content/55">Destination:</span> <strong><?= h($t['destination']) ?></strong></div>
                    <?php if (!empty($t['pickup_location_name'])): ?><div><span class="text-base-content/55">Waiting location:</span> <?= h($t['pickup_location_name']) ?></div><?php endif; ?>
                    <?php if (!empty($t['officer_name'])): ?>
                    <div><span class="text-base-content/55">Officer:</span> <?= h($t['officer_name']) ?>
                        <?php if (!empty($t['officer_phone'])): ?> &middot; <a class="link font-semibold text-primary" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $t['officer_phone'])) ?>"><?= h($t['officer_phone']) ?></a><?php endif; ?>
                    </div>
                    <?php endif; ?>
                <?php elseif ($isInt): ?>
                    <div><span class="text-base-content/55">Purpose / Description:</span> <strong><?= h($t['description'] ?: '-') ?></strong></div>
                    <?php if (!empty($t['locations'])): ?><div><span class="text-base-content/55">Locations:</span> <div class="mt-0.5 whitespace-pre-line text-base-content/85"><?= h($t['locations']) ?></div></div><?php endif; ?>
                    <?php if (!empty($t['waiting_point'])): ?><div><span class="text-base-content/55">Waiting location:</span> <?= h($t['waiting_point']) ?></div><?php endif; ?>
                    <?php if (!empty($t['internal_officer_name']) || !empty($t['internal_officer_phone'])): ?>
                    <div><span class="text-base-content/55">Officer:</span> <?= h($t['internal_officer_name'] ?? '-') ?>
                        <?php if (!empty($t['internal_officer_phone'])): ?> &middot; <a class="link font-semibold text-primary" href="tel:<?= h(preg_replace('/[^0-9+]/', '', $t['internal_officer_phone'])) ?>"><?= h($t['internal_officer_phone']) ?></a><?php endif; ?>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div><span class="text-base-content/55">Duty:</span> <strong>24-hour welfare standby</strong></div>
                <?php endif; ?>
            </div>

            <div class="mt-auto flex justify-end border-t border-base-200 pt-3">
                <a class="btn btn-sm <?= $view === 'report' ? 'btn-primary' : 'btn-outline' ?> w-full sm:w-auto" href="task.php?id=<?= $tid ?>">
                    <i class="fas fa-<?= $view === 'report' ? 'clipboard-check' : 'arrow-right' ?>"></i><?= $view === 'report' ? 'Create Report' : 'View' ?>
                </a>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php adminPageEnd(); ?>
