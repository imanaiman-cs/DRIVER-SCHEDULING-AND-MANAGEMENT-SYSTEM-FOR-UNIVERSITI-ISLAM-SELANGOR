<?php
// ============================================================
// includes/ui.php  -  View Layer (SDD_PKG_100): the HTML pieces shared by the pages
//   labels and badges, page header, form fields, pager, tabs, request details (UC017), status history, driver pickers (UC009)
// ============================================================
require_once __DIR__ . '/admin_page.php';

/** The page title row: Back link (if any) on the left above the title, and forward/action buttons on the right. */
function pageHeader(string $title, string $icon, string $sub = '', string $actions = ''): void
{
    $back = '';
    if ($actions !== '') {
        $actions = (string)preg_replace_callback(
            '/<a\b[^>]*>.*?fa-arrow-left.*?<\/a>/is',
            function (array $m) use (&$back) {
                if ($back === '') { $back = $m[0]; return ''; }
                return $m[0];
            },
            $actions
        );
        $actions = trim($actions);
    }
    echo ($back !== '' ? '<div class="mb-2 -ms-2">' . $back . '</div>' : '')
       . '<div class="page-band mb-5 flex flex-wrap items-end justify-between gap-3"><div><h1 class="text-2xl font-extrabold tracking-tight"><i class="fas fa-' . h($icon) . ' me-2 text-[0.8em] text-primary" aria-hidden="true"></i>'
       . h($title) . '</h1>' . ($sub !== '' ? '<p class="mt-1 text-sm text-base-content/65">' . h($sub) . '</p>' : '') . '</div>'
       . ($actions !== '' ? '<div class="flex flex-wrap gap-2">' . $actions . '</div>' : '') . '</div>';
}

/** The error text under a field. */
function fieldError(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="mt-1 text-xs text-error">' . h($errors[$key]) . '</div>' : '';
}

/** class 'input-error' etc. when the field has an error. */
function errClass(array $errors, string $key, string $kind = 'input'): string
{
    return isset($errors[$key]) ? " $kind-error" : '';
}

/** Tabs as links: [key => label]; $counts optional [key => n]. */
function tabsNav(array $tabs, string $current, callable $url, array $counts = []): string
{
    $h = '<nav class="tabs tabs-border mb-5 flex-nowrap overflow-x-auto" aria-label="Views">';
    foreach ($tabs as $k => $label) {
        $on = $k === $current;
        $h .= '<a class="tab gap-2 whitespace-nowrap' . ($on ? ' tab-active' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' href="' . h($url($k)) . '">' . h($label)
            . (isset($counts[$k]) && $counts[$k] > 0 ? ' <span class="badge badge-sm badge-ghost">' . (int)$counts[$k] . '</span>' : '') . '</a>';
    }
    return $h . '</nav>';
}

/** Page links for paginate(). $url(page) builds the address. */
function pagerHtml(array $pg, callable $url): string
{
    $n = (int)$pg['total_pages']; $at = (int)$pg['current_page'];
    if ($n <= 1) { return ''; }
    $step = fn(int $to, string $text, string $icon, bool $after) => $to < 1 || $to > $n ? ''
        : '<a class="btn btn-sm" rel="' . ($after ? 'next' : 'prev') . '" href="' . h($url($to)) . '">' . ($after ? '' : '<i class="fas fa-' . $icon . '" aria-hidden="true"></i>') . '<span>' . $text . '</span>' . ($after ? '<i class="fas fa-' . $icon . '" aria-hidden="true"></i>' : '') . '</a>';
    $h = '<nav class="pager" aria-label="Pages"><span class="pager-at">Showing ' . ($pg['offset'] + 1) . ' to ' . min($pg['offset'] + $pg['rows_per_page'], $pg['total_rows']) . ' of ' . $pg['total_rows'] . '</span><div class="pager-go">' . $step($at - 1, 'Previous', 'chevron-left', false);
    $last = 0;
    foreach (array_unique([1, $at - 1, $at, $at + 1, $n]) as $i) {      // first, last and the pages beside this one
        if ($i < 1 || $i > $n || $i <= $last) { continue; }
        if ($i > $last + 1) { $h .= '<span class="pager-gap" aria-hidden="true">&hellip;</span>'; }
        $h .= '<a class="btn btn-sm pager-n' . ($i === $at ? ' btn-primary" aria-current="page' : '') . '" href="' . h($url($i)) . '" aria-label="Page ' . $i . '">' . $i . '</a>';
        $last = $i;
    }
    return $h . $step($at + 1, 'Next', 'chevron-right', true) . '</div></nav>';
}

/** "No record is found." row / box. */
function emptyRow(int $cols, string $text = 'No record is found.'): string
{
    return '<tr><td colspan="' . $cols . '" class="py-8 text-center text-base-content/60"><i class="fas fa-inbox me-1.5" aria-hidden="true"></i>' . h($text) . '</td></tr>';
}

/** A label/value row in a details list. */
function dlRow(string $label, string $valueHtml): string
{
    return '<div class="grid grid-cols-3 gap-3 border-b border-base-200 py-2 text-sm last:border-0"><dt class="text-base-content/65">' . h($label) . '</dt><dd class="col-span-2 break-words">' . $valueHtml . '</dd></div>';
}

/** A card with a title. */
function cardStart(string $title = '', string $icon = '', string $extra = ''): void
{
    echo '<section class="card mb-5 border border-base-300 bg-base-100 ' . h($extra) . '"><div class="card-body">';
    if ($title !== '') { echo '<h2 class="mb-2 flex items-center gap-2 text-base font-bold">' . ($icon ? '<i class="fas fa-' . h($icon) . ' text-primary" aria-hidden="true"></i>' : '') . h($title) . '</h2>'; }
}

function cardEnd(): void
{
    echo '</div></section>';
}

// ---------------------------------------------------------------- labels and badges

function badge(string $text, string $cls): string
{
    return '<span class="badge ' . $cls . ' whitespace-nowrap">' . h($text) . '</span>';
}

function requestStatusBadge(string $s): string
{
    return badge($s, ['Pending' => 'badge-warning', 'Approved by HoD' => 'badge-info', 'Driver Assigned' => 'badge-primary badge-outline', 'Approved' => 'badge-success',
                      'Rejected' => 'badge-error', 'Completed' => 'badge-neutral'][$s] ?? 'border-0 bg-slate-500 text-white');
}

function taskStatusBadge(string $s): string
{
    return badge($s, ['Waiting for Driver' => 'badge-warning', 'Driver Assigned' => 'badge-primary badge-outline', 'Approved' => 'badge-success', 'Rejected' => 'badge-error',
                      'Completed' => 'badge-neutral'][$s] ?? 'border-0 bg-slate-500 text-white');
}

function vehicleStatusBadge(string $s): string
{
    return badge($s, ['Active' => 'badge-success', 'Under Maintenance' => 'badge-warning'][$s] ?? 'border-0 bg-slate-500 text-white');
}

function userStatusBadge(string $s): string
{
    return badge($s, $s === 'Active' ? 'badge-success' : 'border-0 bg-slate-500 text-white');
}

function decisionBadge(string $s): string
{
    return badge($s, ['Pending' => 'badge-warning', 'Approved' => 'badge-success', 'Rejected' => 'badge-error'][$s] ?? 'badge-ghost');
}

/** "Request task (Outbound)", "Workshop", "Welfare duty" */
function taskTypeLabel(array $t): string
{
    if ($t['task_source'] === 'Request') { return !empty($t['vendor_name']) ? 'Vendor bus (' . strtolower((string)$t['trip_type']) . ')' : 'Request task (' . strtolower((string)$t['trip_type']) . ')'; }
    if ($t['task_source'] === 'Welfare Duty') { return 'Welfare duty'; }
    return (string)$t['task_type'];
}

/** A registration number set like a number plate. */
function plate(?string $plateNo): string
{
    $p = trim((string)$plateNo);
    return $p === '' ? '' : '<span class="plate">' . h($p) . '</span>';
}

/** The status history (UC017 3.1): status, reason, who, date and time. */
function historyHtml(array $rows): string
{
    if (!$rows) { return '<p class="text-sm text-base-content/60">No history yet.</p>'; }
    $h = '<ol class="relative ms-2 border-s border-base-300">';
    foreach ($rows as $r) {
        $who = $r['changed_by'] ? h($r['changed_by_name'] ?? 'User') . ' <span class="text-base-content/60">(' . h($r['changed_by_role']) . ')</span>' : '<span class="text-base-content/60">System</span>';
        $title = $r['old_status'] === $r['new_status'] ? 'Note' : ($r['old_status'] ? 'Status changed' : 'Submitted');
        $h .= '<li class="mb-4 ms-4"><span class="absolute -start-1.5 mt-1.5 size-3 rounded-full border-2 border-base-100 bg-primary"></span>'
            . '<div class="text-sm font-semibold">' . h($title) . ' ' . ($r['old_status'] !== $r['new_status'] ? requestStatusBadge($r['new_status']) : '') . '</div>'
            . '<div class="text-xs text-base-content/65">' . h(date('d M Y, g:i a', strtotime($r['changed_at']))) . ' &middot; ' . $who . '</div>'
            . ($r['remark'] ? '<div class="mt-1 rounded-md bg-base-200 px-2.5 py-1.5 text-sm">' . h($r['remark']) . '</div>' : '') . '</li>';
    }
    return $h . '</ol>';
}

/** Whole hours before a waiting request lapses: LAPSE_HOURS after submission, or the departure time if that comes first. */
function lapseHoursLeft(array $r): int
{
    return max(0, (int)floor((min(strtotime($r['date_submitted']) + (int)setting('LAPSE_HOURS') * 3600, strtotime($r['depart_datetime'])) - time()) / 3600));
}

/** The last 24 hours are shown as late, everywhere the time left is shown. */
function lapsesSoon(int $hours): bool
{
    return $hours < 24;
}

function lapseBadge(array $r): string
{
    $left = lapseHoursLeft($r);
    return '<span class="badge badge-sm whitespace-nowrap ' . (lapsesSoon($left) ? 'badge-soft badge-warning' : 'badge-ghost') . '" title="Time left before this request lapses">' . ($left < 1 ? 'Under 1 h left' : $left . ' h left') . '</span>';
}

function urgentBadge(array $r): string
{
    return !empty($r['is_urgent']) ? '<span class="badge badge-error badge-sm ms-1"><i class="fas fa-bolt me-1" aria-hidden="true"></i>Urgent</span>' : '';
}

/**
 * The details of a request (UC017 step 3): details, supporting letter, vehicles and drivers, reasons and status history.
 * $r comes from RequestController::getRequestDetails(). The requester sees the drivers once the request is Approved.
 */
function requestDetailsHtml(array $r, array $me, RequestController $rc): string
{
    $id = (int)$r['request_id'];
    $staffView = !in_array($me['role'], ['Administrative Assistant', 'Head of Admin'], true);
    $h = '<div class="grid grid-cols-12 gap-5"><div class="col-span-12 flex flex-col gap-5 lg:col-span-7">';
    $h .= '<section class="card border border-base-300 bg-base-100' . ($r['driver_option'] === 'Pay and Claim' ? ' flex-1' : '') . '"><div class="card-body"><h2 class="mb-1 text-base font-bold">Request details</h2><dl>';
    $h .= dlRow('Status', requestStatusBadge($r['status']) . urgentBadge($r) . (($w = $rc->waitingText($r)) ? '<div class="mt-1 text-xs text-base-content/65">' . h($w) . '</div>' : ''));
    $h .= dlRow('Requester', h($r['requester_name']) . ' <span class="text-base-content/60">(' . h($r['requester_staff_id']) . ')</span><div class="text-xs text-base-content/65">' . h($r['department_name']) . ' &middot; ' . h($r['requester_phone']) . '</div>');
    $h .= dlRow('Departure', h(fmtDT($r['depart_datetime'])));
    $h .= dlRow('Return', h(fmtDT($r['return_datetime'])));
    $h .= dlRow('Vehicle', h($r['vehicle_type']) . ' &times; ' . (int)$r['quantity'] . ' &middot; ' . h($r['driver_option']));
    $h .= dlRow('Purpose type', h($r['purpose_type']));
    $h .= dlRow('Purpose', nl2br(h($r['purpose'])));
    $h .= dlRow('Destination', '<strong>' . h($r['destination']) . '</strong><div class="text-sm">' . nl2br(h($r['address'])) . '</div>');
    $h .= dlRow('Pickup location', h($r['pickup_location_name'] ?? ''));
    $h .= dlRow('Passengers', (string)(int)$r['no_of_passengers']);
    if ($r['purpose_type'] === 'Personal') {
        $h .= dlRow('Round-trip distance', h(number_format((float)$r['distance_km'], 1)) . ' km');
        $h .= dlRow('Charge', '<strong>' . h(money((float)$r['charge'])) . '</strong> <span class="text-xs text-base-content/60">(RM ' . number_format($rc->getChargePerKm(), 2) . ' per km)</span>');
    } else {
        $ap = $rc->approverOf($r);
        $h .= dlRow('Approver', h($r['hod_name'] ?? ($ap['name'] ?? '-')) . ($r['hod_approved_date'] ? ' <span class="text-xs text-base-content/60">approved ' . h(fmtDT($r['hod_approved_date'])) . '</span>' : ''));
    }
    if ($r['hoa_name'] && $r['hoa_approved_date']) { $h .= dlRow('Head of Admin', h($r['hoa_name']) . ' <span class="text-xs text-base-content/60">approved ' . h(fmtDT($r['hoa_approved_date'])) . '</span>'); }
    $h .= dlRow('Submitted', h(fmtDT($r['date_submitted'])));
    if (!empty($r['document_type'])) { $h .= dlRow('Document type', h($r['document_type'])); }
    if (!empty($r['is_outstation'])) { $h .= dlRow('Outstation', 'Yes'); }
    $h .= dlRow('Supporting letter', $r['document_path'] ? '<a class="link link-primary" target="_blank" rel="noopener" href="' . h(SITE_URL . '/ajax/get_document.php?id=' . $id) . '"><i class="fas fa-paperclip me-1"></i>Open the letter</a>' : '<span class="text-base-content/60">None</span>');
    if ($r['reject_reason']) { $h .= dlRow('Reason for rejection', '<span class="text-error">' . h($r['reject_reason']) . '</span> <span class="text-xs text-base-content/60">' . h(fmtDT($r['rejected_date'])) . '</span>'); }
    if ($r['cancel_reason']) { $h .= dlRow('Reason for cancellation', h($r['cancel_reason']) . ' <span class="text-xs text-base-content/60">' . h(($r['cancelled_by_name'] ?? '') . ', ' . fmtDT($r['cancelled_date'])) . '</span>'); }
    $h .= '</dl></div></section>';

    if ($r['driver_option'] !== 'Pay and Claim') {
        $show = !$staffView || in_array($r['status'], ['Approved', 'Completed'], true);
        $uisVehicles = [];
        $vendorUnits = [];
        foreach ($r['tasks'] as $t) {
            if (!empty($t['vehicle_id'])) {
                $k = (int)$t['vehicle_id'];
                if (!isset($uisVehicles[$k])) { $uisVehicles[$k] = ['info' => $t, 'Outbound' => null, 'Return' => null]; }
                $uisVehicles[$k][$t['trip_type']] = $t;
            } elseif (!empty($t['vendor_bus_id']) || !empty($t['vendor_name'])) {
                $k = (string)($t['description'] ?: ('vb_' . $t['vendor_bus_id'] . '_' . $t['vendor_plate_no']));
                if (!isset($vendorUnits[$k])) { $vendorUnits[$k] = $t; }
            }
        }
        $isActive = in_array($r['status'], Request::ACTIVE_STATUSES, true);
        $released = !$isActive && $r['status'] !== Request::COMPLETED ? ' <span class="badge badge-ghost badge-xs">released</span>' : '';
        $hasAssignedCard = $show && !empty($uisVehicles);
        $h .= '<section class="card flex-1 border border-base-300 bg-base-100"><div class="card-body"><h2 class="mb-2 text-base font-bold">Vehicles and drivers</h2>';
        if ($hasAssignedCard) {
            $ac = !$staffView ? new AssignmentController() : null;
            $cell = function (?array $t) use ($show, $staffView, $ac) {
                if (!$t) { return '<span class="text-base-content/70">-</span>'; }
                if (!$show) { return '<span class="text-base-content/60">Shown after approval</span>'; }
                if (!empty($t['vendor_name'])) { return '<span>' . h($t['vendor_name']) . ' (vendor driver)</span>'; }
                $pendingRep = !$staffView && !empty($t['task_id']) ? DriverReplacement::findPendingByTask((int)$t['task_id']) : null;
                $canRep = !$staffView && $ac && $ac->canReplace($t);
                if ($t['status'] === Task::WAITING) {
                    $out = '<div class="flex flex-wrap items-center gap-1.5">' . taskStatusBadge(Task::WAITING) . '</div>'
                         . '<div class="mt-0.5 text-[11px] text-base-content/65">' . (!empty($t['driver_name']) ? 'Previous: ' . h($t['driver_name']) . ' &middot; ' : '') . h(date('d M, g:i a', strtotime($t['start_datetime']))) . '</div>';
                } else {
                    $out = '<div class="font-medium text-base-content">' . h($t['driver_name']) . '</div>'
                         . '<div class="text-[11px] text-base-content/65">' . h($t['driver_phone']) . ' &middot; ' . h(date('d M, g:i a', strtotime($t['start_datetime']))) . '</div>';
                }
                if ($pendingRep) {
                    $out .= '<div class="mt-1"><span class="badge badge-info badge-soft badge-xs">Replacement pending</span></div>';
                } elseif ($canRep) {
                    $out .= '<div class="mt-1.5"><a class="btn btn-xs ' . ($t['status'] === Task::WAITING ? 'btn-primary' : 'btn-outline') . '" href="' . h(SITE_URL . '/admin/replace_driver.php?task=' . (int)$t['task_id']) . '"><i class="fas fa-user-pen"></i>Replace Driver</a></div>';
                }
                return $out;
            };
            $h .= '<div class="space-y-2.5">';
            foreach ($uisVehicles as $vid => $entry) {
                $info = $entry['info'];
                $photoUrl = vehiclePhotoUrl($info['vehicle_photo'] ?? null, $info['vehicle_type'] ?? $r['vehicle_type']);
                $vehTitle = trim(($info['brand'] ?? '') . ' ' . ($info['model'] ?? ''));
                $vehType = (string)($info['vehicle_type'] ?? $r['vehicle_type']);
                $canViewVehicle = !$staffView;
                $plateEl = $canViewVehicle
                    ? '<a href="' . h(SITE_URL . '/admin/view_vehicle.php?id=' . (int)$vid) . '" class="hover:opacity-80" title="View vehicle details">' . plate($info['plate_no']) . '</a>'
                    : plate($info['plate_no']);
                $h .= '<div class="flex flex-col gap-3 rounded-xl border border-base-300/80 bg-base-200/35 p-3 sm:flex-row sm:items-center">'
                    . '<button type="button" data-image-preview="' . h($photoUrl) . '" data-image-plate="' . h($info['plate_no']) . '" data-image-title="' . h($vehTitle) . '" data-image-sub="' . h($vehType) . '" aria-label="View photo of ' . h($vehTitle . ' (' . $info['plate_no'] . ')') . '" class="group relative block h-20 w-30 shrink-0 cursor-zoom-in overflow-hidden rounded-lg bg-base-200 p-0 text-start ring-1 ring-base-content/10">'
                    . '<img src="' . h($photoUrl) . '" alt="' . h($vehTitle . ' (' . $info['plate_no'] . ')') . '" class="h-full w-full object-cover object-center transition duration-200 group-hover:scale-105">'
                    . '<div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/15 via-transparent to-black/10"></div>'
                    . '<span class="img-zoom-hint" aria-hidden="true"><i class="fas fa-magnifying-glass-plus"></i></span>'
                    . '</button>'
                    . '<div class="min-w-0 flex-1 space-y-2">'
                    . '<div class="flex flex-wrap items-center gap-2">'
                    . $plateEl
                    . '<span class="text-sm font-semibold">' . h($vehTitle) . '</span>'
                    . '<span class="text-xs text-base-content/60">&middot; ' . h($vehType) . '</span>'
                    . $released . '</div>';
                if ($r['driver_option'] === 'Self Drive') {
                    $h .= '<div class="text-xs text-base-content/65">Self Drive</div>';
                } else {
                    $h .= '<div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">'
                        . '<div class="rounded-lg bg-base-100/80 px-2.5 py-1.5 ring-1 ring-base-300/70"><div class="text-[11px] text-base-content/70">Outbound driver</div><div class="mt-0.5">' . $cell($entry['Outbound']) . '</div></div>'
                        . '<div class="rounded-lg bg-base-100/80 px-2.5 py-1.5 ring-1 ring-base-300/70"><div class="text-[11px] text-base-content/70">Return driver</div><div class="mt-0.5">' . $cell($entry['Return']) . '</div></div>'
                        . '</div>';
                }
                $h .= '</div></div>';
            }
            foreach ($vendorUnits as $vt) {
                $h .= '<div class="flex flex-col gap-3 rounded-xl border border-base-300/80 bg-base-200/35 p-3 sm:flex-row sm:items-center">'
                    . '<div class="grid h-20 w-30 shrink-0 place-items-center rounded-lg bg-base-200 text-warning/80 ring-1 ring-base-content/10"><i class="fas fa-bus text-2xl" aria-hidden="true"></i></div>'
                    . '<div class="min-w-0 flex-1 space-y-1">'
                    . '<div class="flex flex-wrap items-center gap-2"><span class="badge badge-warning badge-sm">Vendor bus</span>'
                    . plate($vt['vendor_plate_no']) . '<span class="text-sm font-semibold">' . h($vt['vendor_name']) . '</span>'
                    . $released . '</div>'
                    . '<div class="text-xs text-base-content/65">The vendor provides the driver.</div>'
                    . '</div></div>';
            }
            $h .= '</div>';
            if (!$staffView) { $h .= '<p class="mt-2 text-xs text-base-content/60">Period (with buffer) ' . h(fmtPeriod($r['depart_datetime'], $rc->reservationEnd($r['return_datetime']))) . '.</p>'; }
        } else {
            $h .= '<div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Requested unit</th><th>Outbound driver</th><th>Return driver</th></tr></thead><tbody>';
            $cell = function (?array $t) use ($show) {
                if (!$t) { return '<span class="text-base-content/70">-</span>'; }
                if (!$show) { return '<span class="text-base-content/60">Shown after approval</span>'; }
                if (!empty($t['vendor_name'])) { return '<span class="text-xs">' . h($t['vendor_name']) . ' (vendor driver)</span>'; }
                return h($t['driver_name']) . '<div class="text-xs text-base-content/65">' . h($t['driver_phone']) . ' &middot; ' . h(date('d M, g:i a', strtotime($t['start_datetime']))) . '</div>';
            };
            if ($uisVehicles || $vendorUnits) {
                foreach ($uisVehicles as $entry) {
                    $info = $entry['info'];
                    $veh = h($info['vehicle_type'] ?? $r['vehicle_type']) . ' ' . plate($info['plate_no']) . ' <span class="text-xs text-base-content/65">' . h(($info['brand'] ?? '') . ' ' . ($info['model'] ?? '')) . '</span>' . $released;
                    $h .= '<tr><td>' . $veh . '</td><td>' . $cell($entry['Outbound']) . '</td><td>' . $cell($entry['Return']) . '</td></tr>';
                }
                foreach ($vendorUnits as $vt) {
                    $veh = '<span class="badge badge-warning badge-sm">Vendor bus</span> ' . plate($vt['vendor_plate_no']) . ' <span class="text-xs">' . h($vt['vendor_name']) . '</span>' . $released;
                    $h .= '<tr><td>' . $veh . '</td><td colspan="2" class="text-xs text-base-content/65">The vendor provides the driver.</td></tr>';
                }
            } else {
                $qty = max(1, (int)$r['quantity']);
                $vNeed = (int)($r['vendor_needed'] ?? 0);
                $uisCount = max(0, $qty - $vNeed);
                for ($i = 1; $i <= $qty; $i++) {
                    if ($isActive && $r['vehicle_type'] === 'Bus' && $i > $uisCount) {
                        $veh = '<span class="badge badge-warning badge-sm">Vendor bus</span> <span class="text-xs text-base-content/60">Vendor Bus Needed</span>';
                        $h .= '<tr><td>' . $veh . '</td><td colspan="2" class="text-xs text-base-content/65">The vendor provides the driver.</td></tr>';
                    } else {
                        $note = $r['driver_option'] === 'Self Drive' ? '(Self Drive)' : '(vehicle not chosen yet)';
                        $h .= '<tr><td>' . h($r['vehicle_type']) . ' <span class="text-xs text-base-content/60">' . $note . '</span>' . $released . '</td><td>-</td><td>-</td></tr>';
                    }
                }
            }
            $h .= '</tbody></table></div>';
            if (!$staffView) { $h .= '<p class="mt-1 text-xs text-base-content/60">Period (with buffer) ' . h(fmtPeriod($r['depart_datetime'], $rc->reservationEnd($r['return_datetime']))) . '.</p>'; }
        }
        $h .= '</div></section>';
    }
    $h .= '</div><div class="col-span-12 flex flex-col lg:col-span-5"><section class="card flex-1 border border-base-300 bg-base-100"><div class="card-body"><h2 class="mb-3 text-base font-bold">Status history</h2>' . historyHtml($r['history']) . '</div></section></div></div>';
    return $h;
}

/** Request rows for the lists (UC017): ID, vehicle type, departure, destination, status. */
function requestListTable(array $rows, bool $showRequester, RequestController $rc, string $empty = 'No record is found.'): string
{
    $h = '<div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table [&_tbody_tr:hover]:bg-base-200/60"><thead><tr><th>Request</th>'
       . ($showRequester ? '<th>Requester</th>' : '') . '<th>Vehicle</th><th>Departure</th><th>Destination</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td class="whitespace-nowrap font-semibold">#' . (int)$r['request_id'] . urgentBadge($r) . '</td>'
            . ($showRequester ? '<td class="min-w-44">' . h($r['requester_name']) . '<div class="text-xs text-base-content/60">' . h($r['department_name']) . '</div></td>' : '')
            . '<td class="whitespace-nowrap">' . h($r['vehicle_type']) . ((int)$r['quantity'] > 1 ? ' &times; ' . (int)$r['quantity'] : '') . '<div class="text-xs text-base-content/60">' . h($r['driver_option']) . ($r['purpose_type'] === 'Personal' ? ', Personal' : '') . '</div></td>'
            . '<td class="whitespace-nowrap">' . h(date('D, d M Y', strtotime($r['depart_datetime']))) . '<div class="text-xs text-base-content/60">' . h(date('g:i a', strtotime($r['depart_datetime']))) . '</div></td>'
            . '<td class="min-w-40">' . h($r['destination']) . '</td><td>' . requestStatusBadge($r['status']) . (($w = $rc->waitingText($r)) ? '<div class="mt-0.5 text-xs text-base-content/60">' . h($w) . '</div>' : '') . '</td>'
            . '<td class="text-end"><a class="btn btn-sm btn-outline" href="' . SITE_URL . '/staff/request.php?id=' . (int)$r['request_id'] . '">View</a></td></tr>';
    }
    if (!$rows) { $h .= emptyRow($showRequester ? 7 : 6, $empty); }
    return $h . '</tbody></table></div></div>';
}

/** The filter of request lists from the address: status, from, to, q. */
function requestListFilter(): array
{
    return ['status' => in_array($_GET['status'] ?? '', Request::STATUSES, true) ? $_GET['status'] : '',
            'from' => isValidDate((string)($_GET['from'] ?? '')) ? $_GET['from'] : '', 'to' => isValidDate((string)($_GET['to'] ?? '')) ? $_GET['to'] : '',
            'q' => trim((string)($_GET['q'] ?? ''))];
}

/** The filter form of request lists. $keep = extra GET values to keep (e.g. tab). */
function requestFilterForm(array $vals, array $keep = [], bool $search = false): string
{
    $h = '<form method="get" class="mb-4 flex flex-wrap items-end gap-2">';
    foreach ($keep as $k => $v) { $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">'; }
    if ($search) { $h .= '<div class="w-full sm:w-auto"><label class="mb-1 block text-xs font-medium" for="f_q">Search</label><input type="search" class="input input-sm w-full sm:w-48" id="f_q" name="q" value="' . h($vals['q']) . '" placeholder="ID, destination, name"></div>'; }
    $h .= '<div class="w-full sm:w-auto"><label class="mb-1 block text-xs font-medium" for="f_status">Status</label><select class="select select-sm w-full sm:w-52" id="f_status" name="status"><option value="">All statuses</option>';
    foreach (Request::STATUSES as $s) { $h .= '<option value="' . h($s) . '"' . ($vals['status'] === $s ? ' selected' : '') . '>' . h($s) . '</option>'; }
    $h .= '</select></div><div class="w-full sm:w-auto"><label class="mb-1 block text-xs font-medium" for="f_from">Departure from</label><input type="date" class="input input-sm w-full sm:w-auto" id="f_from" name="from" value="' . h($vals['from']) . '"></div>'
        . '<div class="w-full sm:w-auto"><label class="mb-1 block text-xs font-medium" for="f_to">to</label><input type="date" class="input input-sm w-full sm:w-auto" id="f_to" name="to" value="' . h($vals['to']) . '"></div>'
        . '<button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-filter"></i>Filter</button><a class="btn btn-sm btn-ghost" href="?' . h(http_build_query($keep)) . '">Reset</a></form>';
    return $h;
}

/** Date, task and vehicle cells of a task row. */
function taskRowCells(array $t): string
{
    $sameDay = substr($t['start_datetime'], 0, 10) === substr($t['end_datetime'], 0, 10);
    return '<td class="whitespace-nowrap">' . h(date('D, d M Y', strtotime($t['start_datetime']))) . '<div class="text-xs text-base-content/60">' . h(date('g:i a', strtotime($t['start_datetime'])) . ' - ' . date(($sameDay ? '' : 'd M ') . 'g:i a', strtotime($t['end_datetime']))) . '</div></td>'
         . '<td>' . h(taskTypeLabel($t)) . (!empty($t['request_id']) ? ' <a class="link text-xs" href="' . SITE_URL . '/staff/request.php?id=' . (int)$t['request_id'] . '">#' . (int)$t['request_id'] . '</a>' : '') . '</td>'
         . '<td class="whitespace-nowrap">' . (!empty($t['plate_no']) ? plate($t['plate_no']) : (!empty($t['vendor_plate_no']) ? plate($t['vendor_plate_no']) : '-')) . '</td>';
}

// ---------------------------------------------------------------- UC009 pickers

/**
 * <option>s for a driver picker: recommended drivers first, then the others ("outside the recommendation": the page asks
 * for a confirmation with the task count, UC003 A2). Drivers who fail the filters are not offered.
 */
/** The two flags of UC009 (the driver stays in the list): on welfare duty, recently returned. */
function driverFlagsHtml(array $c): string
{
    $h = '';
    foreach ($c['warnings'] ?? [] as $w) {
        $h .= ' <span class="badge badge-warning badge-xs" title="' . h($w['text']) . '"><i class="fas fa-triangle-exclamation"></i>' . h($w['text']) . '</span>';
    }
    return $h
         . (!empty($c['recently_returned']) ? ' <span class="badge badge-info badge-soft badge-xs" title="Finished a task or leave shortly before this trip">Recently returned</span>' : '');
}

/** The warnings of a driver as text beside the name in a picker: " [On welfare duty on 25 Dec 2026]". */
function driverWarningText(array $c): string
{
    return implode('', array_map(fn($w) => ' [' . $w['text'] . ']', $c['warnings'] ?? []));
}

/** data-warning on an <option>: the warnings, one per line; the page asks for a confirmation before saving the driver. */
function driverWarningAttr(array $c): string
{
    return empty($c['warnings']) ? '' : ' data-warning="' . h(implode("\n", array_column($c['warnings'], 'text'))) . '"';
}

/** The Management drivers (Select Management Driver) as an option group. */
function managementOptionsHtml(array $rec): string
{
    if (empty($rec['ranked'])) { return ''; }
    $h = '<optgroup label="Management drivers">';
    foreach ($rec['ranked'] as $c) {
        $h .= '<option value="' . (int)$c['driver_id'] . '" data-name="' . h($c['name']) . '" data-outside="0" data-management="1"' . driverWarningAttr($c) . '>' . h($c['name'] . ' - Management, ' . $c['years'] . ' yrs' . (!empty($c['recently_returned']) ? ' (recently returned)' : '') . driverWarningText($c)) . '</option>';
    }
    return $h . '</optgroup>';
}

function driverOptionsHtml(array $rec, int $selected = 0): string
{
    $h = '<option value="">Select a driver</option>';
    foreach (['Recommended' => array_filter($rec['ranked'], fn($c) => $c['recommended']), 'Outside the recommendation' => array_filter($rec['ranked'], fn($c) => !$c['recommended'])] as $label => $list) {
        if (!$list) { continue; }
        $h .= '<optgroup label="' . h($label) . '">';
        foreach ($list as $c) {
            $txt = '#' . $c['rank'] . ' ' . $c['name'] . ' - ' . $c['tasks'] . ' tasks, ' . $c['weekend'] . ' weekend, ' . $c['years'] . ' yrs' . driverWarningText($c);
            $h .= '<option value="' . (int)$c['driver_id'] . '"' . driverWarningAttr($c) . ' data-tasks="' . (int)$c['tasks'] . '" data-name="' . h($c['name']) . '" data-outside="' . ($c['recommended'] ? '0' : '1') . '"'
                . ((int)$c['driver_id'] === $selected ? ' selected' : '') . '>' . h($txt) . '</option>';
        }
        $h .= '</optgroup>';
    }
    return $h;
}

/** Visual score progress bar (0–100%) for driver recommendation cards and tables. */
function driverScoreBarHtml(float $score, bool $recommended = true): string
{
    $pct = max(0, min(100, (int)round($score * 100)));
    $bar = $recommended ? 'bg-primary' : ($pct >= 50 ? 'bg-warning' : 'bg-base-content/35');
    return '<div class="h-1.5 w-full overflow-hidden rounded-full bg-base-300/70"><div class="h-full rounded-full ' . $bar . '" style="width:' . $pct . '%"></div></div>';
}

/** The ranked table shown next to a picker (UC009 1.5). Pass $clickable=true to allow clicking rows to pick #driver_id. */
function recommendationTableHtml(array $rec, bool $clickable = false): string
{
    if (!$rec['ranked']) { return '<div class="alert alert-soft alert-warning text-sm"><i class="fas fa-triangle-exclamation"></i><span>No suitable driver is available for this period.</span></div>'; }
    $h = '<div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>#</th><th>Driver</th><th class="text-end">Tasks this month</th><th class="text-end">Weekend</th><th class="text-end">Experience</th><th class="w-36">Score</th>' . ($clickable ? '<th></th>' : '') . '</tr></thead><tbody>';
    foreach ($rec['ranked'] as $c) {
        $did = (int)$c['driver_id'];
        $pct = max(0, min(100, (int)round($c['score'] * 100)));
        $h .= '<tr class="' . ($c['recommended'] ? 'bg-success/5' : '') . '"><td>' . (int)$c['rank'] . '</td><td>' . h($c['name'])
            . ($c['recommended'] ? ' <span class="badge badge-success badge-xs">Recommended</span>' : '') . driverFlagsHtml($c)
            . '<div class="text-xs text-base-content/60">' . (int)$c['request'] . ' request, ' . (int)$c['internal'] . ' internal, ' . (int)$c['welfare'] . ' welfare</div></td>'
            . '<td class="text-end tabular-nums">' . (int)$c['tasks'] . '</td><td class="text-end tabular-nums">' . (int)$c['weekend'] . '</td><td class="text-end tabular-nums">' . h($c['years']) . ' yrs</td>'
            . '<td><div class="flex items-center gap-2"><div class="flex-1">' . driverScoreBarHtml((float)$c['score'], !empty($c['recommended'])) . '</div><span class="w-9 text-end text-xs font-bold tabular-nums">' . $pct . '%</span></div></td>'
            . ($clickable ? '<td class="text-end"><button type="button" class="btn btn-xs btn-outline btn-primary" data-pick-driver="' . $did . '">Select</button></td>' : '')
            . '</tr>';
    }
    $h .= '</tbody></table></div>';
    if ($rec['excluded']) {
        $h .= '<details class="mt-2 text-xs text-base-content/70"><summary class="cursor-pointer">' . count($rec['excluded']) . ' driver(s) not available</summary><ul class="ms-4 mt-1 list-disc">';
        foreach ($rec['excluded'] as $x) { $h .= '<li>' . h($x['name']) . ': ' . h($x['reason']) . '</li>'; }
        $h .= '</ul></details>';
    }
    return $h;
}

/** The licence classes with per-class expiry dates, join date and driver category fields (UC001A, UC001C). */
function driverFieldsHtml(array $v, array $errors): string
{
    $sel = array_filter(array_map('trim', is_array($v['licence_classes'] ?? null) ? $v['licence_classes'] : explode(',', (string)($v['licence_classes'] ?? ''))));
    $expMap = is_array($v['licence_expiry'] ?? null) ? $v['licence_expiry'] : Driver::licenceMap($v);
    $h = '<fieldset class="col-span-12"><legend class="mb-2 text-sm font-medium">Licence classes &amp; expiry dates</legend>'
       . '<div class="grid grid-cols-1 gap-3 md:grid-cols-3">';
    foreach (Driver::LICENCE_CLASSES as $k => $label) {
        $checked = in_array($k, $sel, true);
        $expVal = (string)($expMap[$k] ?? '');
        $errKey = 'licence_expiry_' . $k;
        $h .= '<div class="rounded-xl border border-base-300 bg-base-200/35 p-3">'
            . '<label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="checkbox checkbox-sm" name="licence_classes[]" value="' . $k . '" data-lic-cb="' . $k . '"' . ($checked ? ' checked' : '') . '>' . h($label) . '</label>'
            . '<div class="mt-2"><label class="mb-1 block text-xs text-base-content/70" for="licence_expiry_' . $k . '">Expiry date (' . $k . ')</label>'
            . '<input type="date" class="input input-sm w-full' . errClass($errors, $errKey) . '" id="licence_expiry_' . $k . '" name="licence_expiry[' . $k . ']" value="' . h($expVal) . '"' . ($checked ? ' required' : ' disabled') . '>'
            . fieldError($errors, $errKey) . '</div></div>';
    }
    $h .= '</div>' . fieldError($errors, 'licence_classes') . '</fieldset>'
        . '<div class="col-span-6 md:col-span-4"><label class="mb-1 block text-sm font-medium" for="join_date">Join date</label><input type="date" class="input w-full' . errClass($errors, 'join_date') . '" id="join_date" name="join_date" max="' . date('Y-m-d') . '" value="' . h($v['join_date'] ?? '') . '" required>' . fieldError($errors, 'join_date') . '<div class="mt-1 text-xs text-base-content/60">The date the driver joined UIS. Used for the experience in Recommend Driver.</div></div>';
    $cat = (string)($v['driver_category'] ?? Driver::CARPOOL);
    $h .= '<div class="col-span-6 md:col-span-4"><label class="mb-1 block text-sm font-medium" for="driver_category">Driver category</label><select class="select w-full' . errClass($errors, 'driver_category', 'select') . '" id="driver_category" name="driver_category" required>';
    foreach (Driver::CATEGORIES as $c) { $h .= '<option value="' . $c . '"' . ($cat === $c ? ' selected' : '') . '>' . $c . '</option>'; }
    $h .= '</select>' . fieldError($errors, 'driver_category') . '<div class="mt-1 text-xs text-base-content/60">Management drivers are chosen through Select Management Driver and are not in the normal recommendation.</div></div>'
        . '<script>(function(){document.querySelectorAll("[data-lic-cb]").forEach(function(cb){var inp=document.getElementById("licence_expiry_"+cb.dataset.licCb);function sync(){if(!inp)return;inp.disabled=!cb.checked;inp.required=cb.checked;}cb.addEventListener("change",sync);sync();});})();</script>';
    return $h;
}


/** The edit history of a task report (TaskReportChange rows), as a small timeline. Empty string when it was never edited. */
function reportHistoryHtml(array $history): string
{
    if (!$history) { return ''; }
    $labels = ['actual_depart' => 'Actual departure', 'actual_return' => 'Actual return', 'end_mileage' => 'End mileage', 'fuel_level' => 'Fuel level',
               'vehicle_condition' => 'Vehicle condition', 'problem_type' => 'Problem type', 'problem_desc' => 'Description', 'can_be_used' => 'Can be used', 'photo' => 'Photo'];
    $fmt = function (string $f, $v): string {
        if ($v === null) { return '<span class="text-base-content/70">-</span>'; }
        return match ($f) {
            'actual_depart', 'actual_return' => h(fmtDT((string)$v)),
            'end_mileage' => number_format((int)$v) . ' km',
            'can_be_used' => $v ? 'Yes' : 'No',
            'photo' => 'Photo',
            default => h((string)$v),
        };
    };
    $out = '<details class="mt-4 rounded-lg border border-base-300 bg-base-200/40 p-3 text-sm"><summary class="cursor-pointer font-semibold"><i class="fas fa-clock-rotate-left me-1 text-primary" aria-hidden="true"></i>Edit history (' . count($history) . ')</summary><ol class="mt-3 space-y-3">';
    foreach (array_reverse($history) as $c) {
        $out .= '<li class="border-s-2 border-primary/40 ps-3"><div class="text-xs text-base-content/65">' . h(fmtDT($c['changed_at'])) . ' &middot; ' . h($c['changed_by_name'] ?? '-') . '</div><ul class="mt-1 space-y-0.5">';
        foreach ($c['changes'] as $f => [$a, $b]) {
            $out .= '<li><span class="text-base-content/65">' . h($labels[$f] ?? $f) . ':</span> <span class="line-through decoration-error/60">' . $fmt($f, $a) . '</span> &rarr; <strong>' . $fmt($f, $b) . '</strong></li>';
        }
        $out .= '</ul></li>';
    }
    return $out . '</ol></details>';
}

/** Branded UIS emerald-gold-crimson profile cover banner with Islamic geometric star lattice (profile.php & admin/view_user.php). */
function uisProfileBannerHtml(): string
{
    $crest = h(SITE_URL . '/assets/images/uis-favicon.png');
    return <<<HTML
<div class="relative flex h-28 items-start overflow-hidden border-b border-secondary/35 bg-gradient-to-r from-[#05331f] via-[#0b5d3b] to-[#064027] sm:h-30 sm:items-center" data-no-translate>
    <!-- Soft emerald & gold light blooms -->
    <div class="pointer-events-none absolute -top-12 left-1/4 h-36 w-64 rounded-full bg-[#34d399]/18 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-14 left-1/2 h-32 w-72 -translate-x-1/2 rounded-full bg-[#10b981]/25 blur-3xl"></div>
    <div class="pointer-events-none absolute inset-0 opacity-[0.11]" style="background-image:radial-gradient(#a7f3d0 1px,transparent 1px);background-size:18px 18px;"></div>

    <!-- Top-left Selangor/UIS gold & crimson curved ribbon -->
    <svg class="pointer-events-none absolute top-0 left-0 h-20 w-36 sm:h-24 sm:w-44" viewBox="0 0 220 120" fill="none" preserveAspectRatio="none" aria-hidden="true">
        <defs>
            <linearGradient id="uisRibGoldTL" x1="0" y1="0" x2="180" y2="60" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#fde047"/>
                <stop offset="55%" stop-color="#eab308"/>
                <stop offset="100%" stop-color="#ca8a04"/>
            </linearGradient>
            <linearGradient id="uisRibRedTL" x1="0" y1="0" x2="140" y2="95" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#ef4444"/>
                <stop offset="100%" stop-color="#991b1b"/>
            </linearGradient>
        </defs>
        <path d="M0 0 H155 C112 24 62 56 0 92 Z" fill="url(#uisRibRedTL)" opacity="0.92"/>
        <path d="M0 0 H190 C138 14 78 40 0 74 Z" fill="url(#uisRibGoldTL)"/>
        <path d="M0 0 H125 C84 18 42 40 0 64 Z" fill="#064027"/>
    </svg>

    <!-- Bottom-right Selangor/UIS gold & crimson curved ribbon -->
    <svg class="pointer-events-none absolute right-0 bottom-0 h-20 w-40 sm:h-24 sm:w-48" viewBox="0 0 240 120" fill="none" preserveAspectRatio="none" aria-hidden="true">
        <defs>
            <linearGradient id="uisRibGoldBR" x1="40" y1="120" x2="240" y2="40" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#fde047"/>
                <stop offset="60%" stop-color="#eab308"/>
                <stop offset="100%" stop-color="#b45309"/>
            </linearGradient>
            <linearGradient id="uisRibRedBR" x1="70" y1="120" x2="240" y2="20" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#dc2626"/>
                <stop offset="100%" stop-color="#7f1d1d"/>
            </linearGradient>
        </defs>
        <path d="M240 120 H42 C108 102 174 72 240 24 Z" fill="url(#uisRibGoldBR)"/>
        <path d="M240 120 H88 C144 96 196 64 240 18 Z" fill="url(#uisRibRedBR)" opacity="0.95"/>
    </svg>

    <!-- Right-side Islamic geometric 8-pointed star lattice watermark -->
    <svg class="pointer-events-none absolute top-1/2 right-0 h-44 w-44 -translate-y-1/2 opacity-20 sm:h-52 sm:w-52" viewBox="0 0 220 220" fill="none" aria-hidden="true">
        <g stroke="#6ee7b7" stroke-width="2.2" stroke-linejoin="round">
            <rect x="65" y="65" width="90" height="90"/>
            <rect x="65" y="65" width="90" height="90" transform="rotate(45 110 110)"/>
            <rect x="82" y="82" width="56" height="56"/>
            <rect x="82" y="82" width="56" height="56" transform="rotate(45 110 110)"/>
            <polygon points="110,16 132,48 172,48 172,88 204,110 172,132 172,172 132,172 110,204 88,172 48,172 48,132 16,110 48,88 48,48 88,48"/>
            <circle cx="110" cy="110" r="16"/>
            <line x1="110" y1="16" x2="110" y2="65"/>
            <line x1="110" y1="155" x2="110" y2="204"/>
            <line x1="16" y1="110" x2="65" y2="110"/>
            <line x1="155" y1="110" x2="204" y2="110"/>
            <line x1="48" y1="48" x2="78" y2="78"/>
            <line x1="172" y1="48" x2="142" y2="78"/>
            <line x1="48" y1="172" x2="78" y2="142"/>
            <line x1="172" y1="172" x2="142" y2="142"/>
        </g>
    </svg>

    <!-- Brand Identity (offset clear of the overlapping bottom-left profile avatar) -->
    <div class="relative z-10 flex w-full items-center gap-3 px-5 pt-3 sm:gap-4 sm:ps-38 sm:pe-10 sm:pt-0">
        <img src="{$crest}" alt="Universiti Islam Selangor" class="h-10 w-10 shrink-0 object-contain drop-shadow-[0_4px_10px_rgba(0,0,0,0.38)] sm:h-13 sm:w-13">
        <span class="h-9 w-[2px] shrink-0 rounded-full bg-gradient-to-b from-[#fde047] via-[#eab308] to-[#a16207] sm:h-11" aria-hidden="true"></span>
        <div class="min-w-0">
            <div class="text-sm font-bold leading-snug tracking-tight text-white drop-shadow-xs sm:text-lg lg:text-xl">UIS Driver Scheduling and Management System</div>
            <div class="mt-0.5 flex items-center gap-2">
                <span class="h-[2px] w-5 shrink-0 rounded-full bg-gradient-to-r from-[#fde047] to-[#ca8a04] sm:w-7" aria-hidden="true"></span>
                <span class="text-[10px] font-medium tracking-[0.14em] text-emerald-50/90 uppercase sm:text-[11px]">For Universiti Islam Selangor</span>
            </div>
            <div class="mt-1.5 hidden h-px w-full max-w-md bg-gradient-to-r from-emerald-300/60 via-emerald-200/40 to-transparent sm:block"></div>
        </div>
    </div>
</div>
HTML;
}
