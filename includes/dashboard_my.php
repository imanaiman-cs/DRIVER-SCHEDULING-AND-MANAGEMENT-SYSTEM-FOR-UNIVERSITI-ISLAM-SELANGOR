<?php
// ============================================================
// includes/dashboard_my.php  -  View Layer: the "My requests" block of the dashboards (through RequestController)
// ============================================================
require_once __DIR__ . '/dashboard_roles.php';

/** The user's next trip that is not over: an approved one first, otherwise the next one in progress. With its history and tasks, or null. */
function dashNextTrip(array $me): ?array
{
    $rc = new RequestController();
    $rows = array_filter($rc->listRequests($me, 'mine')['rows'], fn($r) => in_array($r['status'], Request::ACTIVE_STATUSES, true) && strtotime($r['return_datetime']) > time());
    usort($rows, fn($a, $b) => [$a['status'] !== Request::APPROVED, $a['depart_datetime']] <=> [$b['status'] !== Request::APPROVED, $b['depart_datetime']]);
    return $rows ? $rc->getRequestDetails((int)$rows[0]['request_id']) : null;
}

/** The overview of the user's own requests, as the two arguments of dashOver(). $trip: the next trip, shown when nothing is in progress. */
function dashMyOver(array $me, ?array $trip = null): array
{
    $rc = new RequestController();
    $all = $rc->listRequests($me, 'mine')['rows'];
    $n = array_count_values(array_column($all, 'status'));
    $url = SITE_URL . '/staff/my_requests.php';
    $by = [];                                                   // who the open requests wait for
    foreach ($all as $r) {
        if (!in_array($r['status'], [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED], true)) { continue; }
        $k = $rc->isWaitingForAssignment($r) ? 'the Administrative Assistant' : ($r['status'] === Request::DRIVER_ASSIGNED || $rc->isWaitingForHoa($r) ? 'the Head of Admin' : 'a head');
        $by[$k] = ($by[$k] ?? 0) + 1;
    }
    arsort($by); $lines = [];
    foreach ($by as $who => $x) { $lines[] = '<span>' . $x . ($x === 1 ? ' waits' : ' wait') . ' for ' . $who . '</span>'; }
    $of = $all ? 'of ' . count($all) . (count($all) === 1 ? ' request' : ' requests') : 'No request yet';
    $lost = ($n['Rejected'] ?? 0) + ($n['Lapsed'] ?? 0);
    $wide = $by ? ['n' => array_sum($by), 'label' => 'In progress', 'title' => array_shift($lines), 'meta' => implode(', ', $lines), 'href' => $url]
          : ($trip ? dashOverTrip($trip, SITE_URL . '/staff/request.php?id=' . (int)$trip['request_id'], '', '')
                   : ['n' => 0, 'label' => 'In progress', 'title' => 'Nothing is waiting', 'meta' => 'Your open requests show here', 'href' => $url]);
    return [$wide, [
        ['label' => 'Approved', 'n' => $n['Approved'] ?? 0, 'note' => $of, 'href' => $url . '?status=Approved'],
        ['label' => 'Completed', 'n' => $n['Completed'] ?? 0, 'note' => $of, 'href' => $url . '?status=Completed'],
        ['label' => 'Rejected / Lapsed', 'n' => $lost, 'note' => $of, 'href' => $url . '?status=Rejected'],
    ]];
}

/** The active requests, the past ones and the chart. */
function dashMyRequestsSection(array $me): void
{
    $rc = new RequestController();
    $all = $rc->listRequests($me, 'mine')['rows'];
    $active = array_values(array_filter($all, fn($r) => in_array($r['status'], Request::ACTIVE_STATUSES, true)));
    usort($active, fn($a, $b) => strcmp($a['depart_datetime'], $b['depart_datetime']));
    // the finished requests go under the shorter column, so neither side is left empty
    $past = array_values(array_filter($all, fn($r) => !in_array($r['status'], Request::ACTIVE_STATUSES, true)));
    usort($past, fn($a, $b) => strcmp($b['depart_datetime'], $a['depart_datetime']));
    $pastCard = '';
    if ($past) {
        $pastCard = '<section class="dash-card h-auto grow"><h2><span><i class="fas fa-clock-rotate-left"></i>Past requests</span><a href="' . SITE_URL . '/staff/my_requests.php">See all</a></h2>';
        foreach (array_slice($past, 0, 3) as $r) {
            $pastCard .= '<a class="dash-row" href="' . SITE_URL . '/staff/request.php?id=' . (int)$r['request_id'] . '"><span><strong>#' . (int)$r['request_id'] . '</strong> ' . h($r['destination'])
                . '<span class="block text-xs text-base-content/65">' . h(fmtDT($r['depart_datetime'])) . '</span></span>' . requestStatusBadge($r['status']) . '</a>';
        }
        $pastCard .= '</section>';
    }
    $long = count($active) > 2;
    echo '<div class="grid grid-cols-12 gap-5"><div class="col-span-12 flex flex-col gap-5 xl:col-span-7"><section class="dash-card h-auto' . ($long || !$past ? ' grow' : '') . '"><h2><span><i class="fas fa-list-check"></i>My active requests</span><a href="' . SITE_URL . '/staff/my_requests.php">See all</a></h2>';
    if (!$active) { echo dashEmpty('You have no active request.', 'car-side'); }
    foreach (array_slice($active, 0, 6) as $r) {
        echo '<a class="dash-row" href="' . SITE_URL . '/staff/request.php?id=' . (int)$r['request_id'] . '"><span><strong>#' . (int)$r['request_id'] . '</strong> ' . h($r['destination']) . urgentBadge($r)
           . '<span class="block text-xs text-base-content/65">' . h(fmtPeriod($r['depart_datetime'], $r['return_datetime'])) . ' &middot; ' . h($r['vehicle_type'] . ' x ' . $r['quantity'] . ', ' . $r['driver_option']) . '</span>'
           . dashMiniSteps($r) . (($w = $rc->waitingText($r)) ? '<span class="block text-xs text-base-content/65">' . h($w) . '</span>' : '') . '</span>' . requestStatusBadge($r['status']) . '</a>';
    }
    echo '</section>' . ($long ? '' : $pastCard) . '</div><div class="col-span-12 flex flex-col gap-5 xl:col-span-5">'
       . dashRequestsChart($rc->monthlyTrend($me, 'mine'), 'My requests per month', $long && $past ? 'h-auto' : 'h-auto grow') . ($long ? $pastCard : '') . '</div></div>';
}
