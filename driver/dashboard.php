<?php
// ============================================================
// driver/dashboard.php  -  View Layer: Driver start page (next tasks, reports to write, this month, my own requests)
// ============================================================
$current_page = 'dashboard.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
require_once '../includes/dashboard_my.php';
requireRoles([User::DRIVER]);

$me = currentUser();
$did = (int)$me['user_id'];
$dt = new DriverTaskController();
$next = array_slice($dt->listAssignedTasks($did, 'upcoming'), 0, 5);
$reports = $dt->listAssignedTasks($did, 'report');
$toReport = count($reports);
$week = [];
foreach ($dt->listWeek($did) as $t) { dashWeekAdd($week, $t['start_datetime'], $t['end_datetime'], [dashTaskTone($t), dashTaskName($t), 'task.php?id=' . (int)$t['task_id']]); }
$c = $dt->monthCounts($did);
$tr = $dt->monthlyTrend($did);
$taskMonths = dashMonthTotals($tr);
$of = $c['tasks'] ? 'of ' . (int)$c['tasks'] . ((int)$c['tasks'] === 1 ? ' task' : ' tasks') . ' this month' : 'No task this month';
if ($toReport) {
    usort($reports, fn($a, $b) => strcmp($a['end_datetime'], $b['end_datetime']));      // the oldest report first
    $wide = ['n' => $toReport, 'hot' => true, 'label' => 'Reports to write', 'title' => h(dashTaskName($reports[0])), 'meta' => '<span>Oldest</span>: <span>' . h(fmtD($reports[0]['end_datetime'])) . '</span>', 'href' => 'tasks.php?view=report'];
} elseif ($next) {
    $wide = ['ts' => strtotime($next[0]['start_datetime']), 'label' => 'Next task', 'title' => h(dashTaskName($next[0])), 'meta' => dashWhen($next[0]['start_datetime']), 'href' => 'task.php?id=' . (int)$next[0]['task_id']];
} else { $wide = ['label' => 'Next task', 'title' => 'No task is assigned', 'meta' => 'All reports are done', 'href' => 'tasks.php']; }
adminPageStart('Dashboard');
echo dashHeader([['My Task', 'tasks.php', 'route', true], ['Schedule Change', 'schedule_change.php', 'calendar-xmark', false]], 'Driver · ' . date('l, j F Y'),
    $next ? dashSayNext('task', $next[0]['start_datetime']) : 'You have no coming task.', dashOver($wide, [
        ['label' => 'Weekend tasks', 'n' => (int)$c['weekend'], 'note' => $of],
        ['label' => 'Welfare duties', 'n' => (int)$c['welfare'], 'note' => $of],
        ['label' => 'Tasks this month', 'n' => (int)$c['tasks'], 'note' => dashVersus($taskMonths), 'href' => 'tasks.php', 'months' => $taskMonths],
    ]), $toReport > 0);
foreach (Driver::licenceMap($me) as $cls => $exp) {
    if ($exp < date('Y-m-d', strtotime('+30 days'))) {
        echo '<div class="alert alert-soft alert-warning mb-5"><i class="fas fa-id-card"></i><span>Your ' . h($cls) . ' licence ' . ($exp < date('Y-m-d') ? 'expired' : 'expires') . ' on ' . h(fmtD($exp)) . '. Please renew it and inform the Vehicle Section.</span></div>';
    }
}
echo '<div class="mb-6 grid grid-cols-12 gap-5">';
echo $next ? dashNextTask(array_shift($next))
           : '<section class="dash-card col-span-12 xl:col-span-7"><h2><span><i class="fas fa-route"></i>My next task</span></h2>' . dashEmpty('No task is assigned.', 'mug-hot') . '</section>';
echo '<div class="col-span-12 flex flex-col gap-5 xl:col-span-5">';
if ($reports) {
    $t = $reports[0];
    echo '<section class="dash-card rd-due"><h2><span><i class="fas fa-clipboard-check"></i>Reports to write</span><b>' . $toReport . '</b></h2><p><strong>' . h(dashTaskName($t)) . '</strong><br><span class="text-xs">' . h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) . '</span></p>'
       . '<a class="btn btn-primary mt-3" href="task.php?id=' . (int)$t['task_id'] . '">Write report</a></section>';
}
echo '<section class="dash-card grow"><h2><span><i class="fas fa-list-ol"></i>After that</span><a href="tasks.php">See all</a></h2>';
if (!$next) { echo dashEmpty('No other task is assigned.', 'mug-hot'); }
foreach ($next as $t) {
    $sub = $t['task_source'] === Task::REQUEST
        ? ($t['destination'] ?: '')
        : ($t['task_source'] === Task::INTERNAL ? trim((string)$t['description'] . (!empty($t['waiting_point']) ? ' · ' . $t['waiting_point'] : '')) : '24-hour welfare standby');
    echo '<a class="dash-row" href="task.php?id=' . (int)$t['task_id'] . '"><span><strong>' . h(taskTypeLabel($t)) . '</strong>' . ($sub ? ' &rarr; ' . h($sub) : '')
       . '<span class="block text-xs text-base-content/65">' . h(fmtPeriod($t['start_datetime'], $t['end_datetime'])) . '</span>'
       . (!empty($t['plate_no']) ? '<span class="mt-1 block">' . plate($t['plate_no']) . '</span>' : '') . '</span>' . taskStatusBadge($t['status']) . '</a>';
}
echo '</section></div></div>';
echo dashWeek('My week', $week, 'tasks.php', 'My Task');
$taskSeries = [['label' => 'Request task', 'tone' => 'primary', 'data' => $tr['request']], ['label' => 'Internal task', 'tone' => 'info', 'data' => $tr['internal']], ['label' => 'Welfare duty', 'tone' => 'secondary', 'data' => $tr['welfare']]];
$hasTasks = array_sum($tr['request']) + array_sum($tr['internal']) + array_sum($tr['welfare']) > 0;
echo '<div class="mb-6 grid grid-cols-12 gap-5"><section class="dash-card col-span-12 xl:col-span-7"><h2><span><i class="fas fa-chart-line"></i>My tasks per month</span><small class="text-base-content/60">Last 6 months</small></h2>'
   . ($hasTasks ? dashLine($tr['months'], $taskSeries, 'My tasks per month') : dashEmpty('No task in these months yet.', 'chart-line')) . '</section>'
   . '<section class="dash-card col-span-12 xl:col-span-5"><h2><span><i class="fas fa-chart-pie"></i>Kinds of task</span></h2>'
   . ($hasTasks ? dashDonut($tr['months'], $taskSeries, 'tasks') : dashEmpty('No task in these months yet.', 'chart-pie')) . '</section></div>';
echo '<h2 class="mb-4 text-xl font-bold tracking-tight">My own requests</h2>';
[$wide, $cells] = dashMyOver($me);
echo dashOver($wide, $cells, true);
dashMyRequestsSection($me);
adminPageEnd();
