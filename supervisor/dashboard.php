<?php
// ============================================================
// supervisor/dashboard.php  -  View Layer: Head of Department start page (requests waiting for me, my own requests)
// ============================================================
$current_page = 'dashboard.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
require_once '../includes/dashboard_my.php';
requireRoles([User::HOD]);

$me = currentUser();
$rc = new RequestController();
$pending = $rc->listWaitingForHead($me);
$urgentCnt = count(array_filter($pending, fn($r) => !empty($r['is_urgent'])));
$soon = count(array_filter($pending, fn($r) => lapsesSoon(lapseHoursLeft($r))));
$deptTrend = $rc->monthlyTrend($me, 'department');
$deptMonths = dashMonthTotals($deptTrend);
usort($pending, fn($a, $b) => lapseHoursLeft($a) <=> lapseHoursLeft($b));   // the one that lapses first is decided first
$week = [];
foreach ($rc->listDepartmentWeek($me) as $r) {
    dashWeekAdd($week, $r['depart_datetime'], $r['return_datetime'], [$r['status'] === Request::APPROVED ? 'is-trip' : 'is-open', $r['destination'], '../staff/request.php?id=' . (int)$r['request_id']]);
}
adminPageStart('Dashboard');
echo dashHeader([['New Request', '../staff/request_vehicle.php', 'car-side', false], ['Department Request', 'approvals.php', 'stamp', true]], 'Head of Department · ' . $me['department_name']);
echo '<div class="dash-strip">'
   . dashKpi('Waiting for my approval', count($pending), 'stamp', 'approvals.php', dashPips(count($pending), $soon), dashFootLapse($pending), true)
   . dashKpi('Urgent requests', $urgentCnt, 'bolt', 'approvals.php', dashPips($urgentCnt, $urgentCnt), $urgentCnt ? 'Decide these first' : 'Nothing urgent now', true)
   . dashKpi('Department requests this month', $deptMonths[5], 'building', 'approvals.php?tab=all', dashBars($deptMonths), dashFoot('Last month', (string)$deptMonths[4])) . '</div>';
if ($pending) {
    $rest = array_slice($pending, 1);
    echo '<div class="mb-6 grid grid-cols-12 gap-5">' . dashDecision($pending[0], count($pending), !$rest);
    if ($rest) {
    echo '<section class="dash-card col-span-12 xl:col-span-4"><h2><span><i class="fas fa-list-ol"></i>Next in line</span><a href="approvals.php">Open</a></h2>';
    foreach (array_slice($rest, 0, 4) as $r) {
        echo '<a class="dash-row" href="../staff/request.php?id=' . (int)$r['request_id'] . '"><span><strong>' . h($r['destination']) . '</strong>' . urgentBadge($r)
           . '<span class="block text-xs text-base-content/65">' . h($r['requester_name']) . '</span><span class="block text-xs text-base-content/65">' . h(fmtDT($r['depart_datetime'])) . '</span>'
           . '<span class="block text-xs text-base-content/65">' . h($r['purpose']) . '</span><span class="block text-xs text-base-content/65">' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . '</span></span>'
           . lapseBadge($r) . '</a>';
    }
    echo dashMore(count($rest), 4, 'approvals.php') . '</section>';
    }
    echo '</div>';
} else {
    echo '<section class="dash-card mb-6"><h2><span><i class="fas fa-stamp"></i>Waiting for my approval (0)</span><a href="approvals.php">Open</a></h2>' . dashEmpty('No request is waiting for you.', 'circle-check') . '</section>';
}
echo dashWeek('Department trips this week', $week, 'approvals.php?tab=all', 'All department requests', 'Solid: approved. Dashed: still waiting for approval.');
echo '<div class="mb-6 grid grid-cols-12 gap-5">' . dashRequestsChart($deptTrend, 'Department requests per month', 'col-span-12 xl:col-span-7')
   . dashRequestsDonut($deptTrend, 'How department requests ended', 'col-span-12 xl:col-span-5') . '</div><h2 class="mb-4 text-xl font-bold tracking-tight">My own requests</h2>';
dashMyRequestsSection($me);
adminPageEnd();
