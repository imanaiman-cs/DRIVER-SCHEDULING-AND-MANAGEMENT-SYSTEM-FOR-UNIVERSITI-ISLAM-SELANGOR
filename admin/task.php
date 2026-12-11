<?php
// ============================================================
// admin/task.php  -  View Layer: ScheduleUI (SDD_CLASS_109) displayTaskDetails() - UC010 step 3
// Any task: details, report, replacements, and Replace Driver (UC008).
// ============================================================
$current_page = 'task.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireAdmin();

$isAA = in_array(currentUser()['role'] ?? '', [User::AA, User::HOA], true);
$tc = new TaskController();
$ac = new AssignmentController();
$t = $tc->getTask((int)($_GET['id'] ?? 0));
if (!$t) { setFlash('danger', 'No record is found.'); header('Location: schedule.php'); exit(); }
$id = (int)$t['task_id'];
$report = $tc->getReport($id);
$repls = $tc->getReplacements($id);
$pending = array_values(array_filter($repls, fn($x) => $x['status'] === 'Pending'));
$actions = '<a class="btn btn-ghost" href="schedule.php?date=' . substr($t['start_datetime'], 0, 10) . '"><i class="fas fa-arrow-left"></i>Schedule</a>';
if ($t['request_id']) { $actions .= '<a class="btn btn-outline" href="../staff/request.php?id=' . (int)$t['request_id'] . '">Request #' . (int)$t['request_id'] . '</a>'; }
if ($isAA && $t['task_source'] === Task::WELFARE) { $actions .= '<a class="btn btn-outline" href="welfare.php?week=' . h($t['week_start_date']) . '">Welfare week</a>'; }
if ($isAA && $t['task_source'] === Task::INTERNAL && !$ac->canReplace($t) && in_array($t['status'], [Task::WAITING, Task::REJECTED], true)) { $actions .= '<a class="btn btn-primary" href="internal_tasks.php?assign=' . $id . '">Assign Driver</a>'; }
if ($isAA && $ac->canReplace($t)) { $actions .= '<a class="btn btn-primary" href="replace_driver.php?task=' . $id . '"><i class="fas fa-user-pen"></i>Replace Driver</a>'; }
adminPageStart('Task');
pageHeader(taskTypeLabel($t), 'route', fmtPeriod($t['start_datetime'], $t['end_datetime']), $actions);
if ($pending) { echo '<div class="alert alert-soft alert-info mb-5"><i class="fas fa-hourglass-half"></i><span>Replacement by ' . h($pending[0]['new_driver_name']) . ' is waiting for the Head of Admin.</span></div>'; }
elseif ($t['status'] === Task::WAITING && !empty($t['driver_id'])) { echo '<div class="alert alert-soft alert-warning mb-5"><i class="fas fa-user-pen"></i><span>The previous driver (' . h($t['driver_name']) . ') was excused or deactivated. Please assign a replacement driver.</span></div>'; }
?>
<div class="grid grid-cols-12 gap-5">
<div class="col-span-12 flex flex-col lg:col-span-6">
<?php cardStart('Task details', 'circle-info', '!mb-0 flex-1'); ?>
<?php
if ($t['vendor_name']) {
    $vehHtml = plate($t['vendor_plate_no']) . ' ' . h($t['vendor_name']) . ' (vendor)';
    if (!empty($t['vendor_bus_id'])) {   // the vendor driver and the three copies (grant, permit, driver licence)
        $vb = VendorBus::findByID((int)$t['vendor_bus_id']);
        $vehHtml .= '<div class="mt-1 text-xs text-base-content/70">Driver: ' . h($vb['driver_name']) . ' &middot; IC ' . h($vb['driver_ic']) . ' &middot; ' . h($vb['driver_phone']) . '</div><div class="mt-1 flex flex-wrap gap-2 text-xs">';
        foreach (['grant' => 'Grant', 'permit' => 'Permit', 'licence' => 'Driver licence'] as $k => $label) {
            $vehHtml .= '<a class="link link-primary" target="_blank" rel="noopener" href="../ajax/get_vendor_doc.php?id=' . (int)$vb['vendor_bus_id'] . '&type=' . $k . '"><i class="fas fa-paperclip me-1"></i>' . $label . '</a>';
        }
        $vehHtml .= '</div>';
    }
} elseif (!empty($t['vehicle_id'])) {
    $vehLabel = trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? ''));
    $vehPhoto = vehiclePhotoUrl($t['vehicle_photo'] ?? null, $t['vehicle_type'] ?? 'Car');
    $plateHtml = $isAA ? '<a href="view_vehicle.php?id=' . (int)$t['vehicle_id'] . '" class="hover:text-primary">' . plate($t['plate_no']) . '</a>' : plate($t['plate_no']);
    $vehHtml = '<div class="flex flex-wrap items-center gap-3">'
             . '<button type="button" data-image-preview="' . h($vehPhoto) . '" data-image-plate="' . h($t['plate_no'] ?? '') . '" data-image-title="' . h($vehLabel) . '" data-image-sub="' . h($t['vehicle_type'] ?? '') . '" aria-label="View photo of ' . h($vehLabel . ' (' . ($t['plate_no'] ?? '') . ')') . '" class="group relative block h-16 w-24 shrink-0 cursor-zoom-in overflow-hidden rounded-lg bg-base-200 p-0 text-start ring-1 ring-base-content/10">'
             . '<img src="' . h($vehPhoto) . '" alt="' . h($vehLabel . ' (' . ($t['plate_no'] ?? '') . ')') . '" class="h-full w-full object-cover object-center transition duration-200 group-hover:scale-105">'
             . '<div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/15 via-transparent to-black/10"></div>'
             . '<span class="img-zoom-hint" aria-hidden="true"><i class="fas fa-magnifying-glass-plus"></i></span>'
             . '</button>'
             . '<div class="min-w-0">' . $plateHtml
             . '<div class="mt-1 text-sm font-medium">' . h($vehLabel) . '</div>'
             . (!empty($t['vehicle_type']) ? '<div class="text-xs text-base-content/60">' . h($t['vehicle_type']) . '</div>' : '')
             . '</div></div>';
} else {
    $vehHtml = plate($t['plate_no']) . ' ' . h(trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? '')));
}
?>
<dl>
    <?= dlRow('Status', taskStatusBadge($t['status'])) ?>
    <?= dlRow('Date and time', h(fmtPeriod($t['start_datetime'], $t['end_datetime']))) ?>
    <?= dlRow('Vehicle', $vehHtml) ?>
    <?= dlRow('Driver', $t['status'] === Task::WAITING && !empty($t['driver_id']) ? '<span class="text-warning font-medium">Waiting for replacement</span> <span class="text-xs text-base-content/65">(previous: ' . h($t['driver_name']) . ')</span>' : h($t['driver_name'] ?? '-') . ($t['driver_phone'] ? ' &middot; ' . h($t['driver_phone']) : '')) ?>
    <?php if ($t['task_source'] === Task::REQUEST): ?>
        <?= dlRow('Destination', h($t['destination']) . '<div class="text-xs">' . h($t['address']) . '</div>') ?>
        <?= dlRow('Pickup location', h($t['pickup_location_name'] ?? '')) ?>
        <?= dlRow('Officer', h($t['officer_name']) . ' ' . h($t['officer_phone'] ?? '')) ?>
    <?php else: ?>
        <?= dlRow('Purpose / Description', h($t['description'] ?: '-')) ?>
        <?php if (!empty($t['locations'])): ?><?= dlRow('Locations', nl2br(h($t['locations']))) ?><?php endif; ?>
        <?php if (!empty($t['waiting_point'])): ?><?= dlRow('Pickup location', h($t['waiting_point'])) ?><?php endif; ?>
        <?php if (!empty($t['internal_officer_name']) || !empty($t['internal_officer_phone'])): ?><?= dlRow('Officer', h($t['internal_officer_name'] ?? '-') . (!empty($t['internal_officer_phone']) ? ' &middot; ' . h($t['internal_officer_phone']) : '')) ?><?php endif; ?>
    <?php endif; ?>
    <?php if ($t['reject_reason']): ?><?= dlRow('Returned by the Head of Admin', '<span class="text-warning">' . h($t['reject_reason']) . '</span> <span class="text-xs">' . h(fmtDT($t['rejected_date'])) . '</span>') ?><?php endif; ?>
    <?php if ($t['approved_date'] && $t['status'] !== Task::REJECTED): ?><?= dlRow('Approved', h(fmtDT($t['approved_date']))) ?><?php endif; ?>
</dl>
<?php cardEnd(); ?>
</div>
<div class="col-span-12 flex flex-col gap-5 lg:col-span-6">
<?php cardStart('Task report', 'clipboard-check', $repls ? '!mb-0' : '!mb-0 flex-1'); ?>
<?php if (!$report): ?><p class="text-sm text-base-content/60">No report yet.</p><?php else: ?>
<dl>
    <?= dlRow('Actual times', h(fmtPeriod($report['actual_depart'], $report['actual_return']))) ?>
    <?= dlRow('End mileage', number_format((int)$report['end_mileage']) . ' km') ?>
    <?= dlRow('Fuel level', h($report['fuel_level'])) ?>
    <?= dlRow('Condition', $report['vehicle_condition'] === 'Good' ? '<span class="badge badge-success">Good</span>' : '<span class="badge badge-error">Problem: ' . h($report['problem_type']) . '</span> ' . h($report['problem_desc']) . '<div class="text-xs">' . ($report['can_be_used'] ? 'Can still be used' : 'Cannot be used (set Under Maintenance)') . '</div>') ?>
    <?php if ($report['photo']): ?><?= dlRow('Photo', '<a target="_blank" rel="noopener" href="' . h(SITE_URL . '/' . $report['photo']) . '"><img class="max-h-40 rounded" src="' . h(SITE_URL . '/' . $report['photo']) . '" alt="Photo of the problem"></a>') ?><?php endif; ?>
    <?= dlRow('Submitted', h(fmtDT($report['submitted_date']))) ?>
</dl>
<?= reportHistoryHtml($tc->getReportHistory((int)$report['report_id'])) ?>
<?php endif; cardEnd(); ?>
<?php if ($repls): cardStart('Driver replacements', 'user-pen', '!mb-0 flex-1'); foreach ($repls as $rp): ?>
<div class="border-b border-base-200 py-2 text-sm last:border-0"><?= h($rp['old_driver_name']) ?> &rarr; <strong><?= h($rp['new_driver_name']) ?></strong> <?= decisionBadge($rp['status']) ?>
<div class="text-xs text-base-content/65"><?= h($rp['reason']) ?> &middot; <?= h(fmtDT($rp['date_time'])) ?><?= $rp['approved_by_name'] ? ' &middot; ' . h($rp['approved_by_name']) : '' ?></div></div>
<?php endforeach; cardEnd(); endif; ?>
</div>
</div>
<?php adminPageEnd(); ?>
