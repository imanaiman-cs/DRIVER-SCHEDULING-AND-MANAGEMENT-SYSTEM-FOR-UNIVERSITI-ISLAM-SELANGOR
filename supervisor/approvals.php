<?php
// ============================================================
// supervisor/approvals.php  -  View Layer: ApprovalUI (SDD_CLASS_105) displayPendingList() and RequestUI
// displayRequestList() - Department Request (UC017 A1, UC025)
//   Waiting for my approval: requests the head must approve, Urgent first (decision on the request page)
//   All department requests: the department's requests, and the own requests of the heads that report to it
// ============================================================
$current_page = 'approvals.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::HOD]);

$me = currentUser();
$rc = new RequestController();
$ap = new ApprovalController();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = (int)($_POST['request_id'] ?? 0);
    $act = (string)($_POST['action'] ?? '');
    $reason = (string)($_POST['reason'] ?? '');
    $res = match ($act) {
        'approve' => $ap->decideRequest($me, $rid, 'Approve'),
        'reject'  => $ap->decideRequest($me, $rid, 'Reject', $reason),
        default   => wfFail('Unknown action.'),
    };
    redirectWithResult($res, 'approvals.php');
}

if (!empty($_GET['drawer']) && ($reviewId = (int)($_GET['review'] ?? 0))) {
    $r = $rc->getRequestDetails($reviewId);
    if (!$r || !$rc->isWaitingForHead($r, (int)$me['user_id'])) {
        echo '<div class="p-6 text-sm text-error">This request is no longer waiting for your approval. <button type="button" class="btn btn-xs ms-2" data-drawer-close>Close</button></div>';
        exit();
    }
    $lapse = (int)setting('LAPSE_HOURS');
    $left = max(0, (int)floor((min(strtotime($r['date_submitted']) + $lapse * 3600, strtotime($r['depart_datetime'])) - time()) / 3600));
    ?>
    <div class="flex items-start justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-4 shrink-0">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-extrabold">Request #<?= $reviewId ?></h2>
                <?= urgentBadge($r) ?>
                <span class="badge badge-sm badge-warning badge-soft">Lapses in <?= $left ?> h</span>
            </div>
            <div class="mt-1 text-xs text-base-content/75">
                <strong><?= h($r['requester_name']) ?></strong> (<?= h($r['department_name']) ?>) &middot; <?= h(fmtPeriod($r['depart_datetime'], $r['return_datetime'])) ?>
            </div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm btn-circle" data-drawer-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post" class="flex min-h-0 flex-1 flex-col overflow-hidden">
        <input type="hidden" name="request_id" value="<?= $reviewId ?>">
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" style="max-height: calc(90vh - 9.5rem);">
            <dl>
                <?= dlRow('Vehicle', h($r['vehicle_type'] . ' x ' . $r['quantity'] . ' · ' . $r['driver_option'])) ?>
                <?= dlRow('Destination', '<strong>' . h($r['destination']) . '</strong>' . (!empty($r['address']) ? '<div class="text-xs text-base-content/65">' . nl2br(h($r['address'])) . '</div>' : '')) ?>
                <?= dlRow('Pickup location', h($r['pickup_location_name'] ?? '')) ?>
                <?= dlRow('Purpose', h($r['purpose']) . ' <span class="badge badge-xs badge-ghost">' . h($r['purpose_type']) . '</span>') ?>
                <?= dlRow('Passengers', (string)(int)$r['no_of_passengers']) ?>
                <?php if (!empty($r['document_path'])): ?>
                <?= dlRow('Supporting letter', '<a class="link link-primary" target="_blank" rel="noopener" href="' . h(SITE_URL . '/ajax/get_document.php?id=' . (int)$r['request_id']) . '"><i class="fas fa-file-arrow-down me-1"></i>Open document</a>') ?>
                <?php endif; ?>
            </dl>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-base-300 bg-base-100 px-5 py-3 shrink-0">
            <a class="btn btn-ghost btn-sm" href="../staff/request.php?id=<?= $reviewId ?>">Full details</a>
            <div class="flex items-center gap-2">
                <button class="btn btn-outline btn-error" name="action" value="reject" type="submit" data-reason="Give the reason for rejecting this request. The requester will be notified." data-reason-title="Reject request #<?= $reviewId ?>?" data-reason-button="Reject"><i class="fas fa-xmark"></i>Reject</button>
                <button class="btn btn-success" name="action" value="approve" type="submit"><i class="fas fa-check"></i>Approve</button>
            </div>
        </div>
    </form>
    <?php
    exit();
}

$tab = ($_GET['tab'] ?? 'pending') === 'all' ? 'all' : 'pending';
$waiting = $rc->listWaitingForHead($me);
$lapse = (int)setting('LAPSE_HOURS');

adminPageStart('Department Request');
pageHeader('Department Request', 'stamp', 'Requests from your department. Approve or reject the requests waiting for you within ' . $lapse . ' hours, or they lapse.');
echo tabsNav(['pending' => 'Waiting for my approval', 'all' => 'All department requests'], $tab, fn($k) => '?tab=' . $k, ['pending' => count($waiting)]);
if ($tab === 'pending') {
    ?>
    <div class="card border border-base-300 bg-base-100"><div class="overflow-x-auto"><table class="table [&_tbody_tr:hover]:bg-base-200/60">
    <thead><tr><th>Request</th><th>Requester</th><th>Period</th><th>Vehicle</th><th>Destination</th><th>Lapses</th><th class="text-end">Action</th></tr></thead><tbody>
    <?php foreach ($waiting as $r): $rid = (int)$r['request_id'];
        $left = max(0, (int)floor((min(strtotime($r['date_submitted']) + $lapse * 3600, strtotime($r['depart_datetime'])) - time()) / 3600)); ?>
    <tr>
        <td class="whitespace-nowrap font-bold">#<?= $rid ?> <?= urgentBadge($r) ?></td>
        <td><?= h($r['requester_name']) ?><div class="text-xs text-base-content/60"><?= h($r['purpose_type']) ?></div></td>
        <td class="whitespace-nowrap text-sm"><?= h(fmtPeriod($r['depart_datetime'], $r['return_datetime'])) ?></td>
        <td class="whitespace-nowrap text-sm"><?= h($r['vehicle_type'] . ' x ' . $r['quantity']) ?><div class="text-xs text-base-content/60"><?= h($r['driver_option']) ?></div></td>
        <td><?= h($r['destination']) ?></td>
        <td class="whitespace-nowrap text-xs font-semibold text-warning"><?= $left ?> h</td>
        <td class="text-end whitespace-nowrap">
            <a class="btn btn-sm btn-primary" href="../staff/request.php?id=<?= $rid ?>" data-review-modal="<?= $rid ?>"><i class="fas fa-stamp"></i>Review</a>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$waiting): ?><?= emptyRow(7, 'No request is waiting for your approval.') ?><?php endif; ?>
    </tbody></table></div></div>
    <?php
} else {
    $vals = requestListFilter();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $list = $rc->listRequests($me, 'department', $vals + ['limit' => 15, 'offset' => ($page - 1) * 15]);
    $pg = paginate($list['total'], $page, 15);
    echo requestFilterForm($vals, ['tab' => 'all'], true);
    echo requestListTable($list['rows'], true, $rc);
    echo pagerHtml($pg, fn($i) => '?' . http_build_query(array_filter($vals + ['tab' => 'all', 'page' => $i])));
}
?>
<div class="ad-backdrop" id="adBackdrop" aria-hidden="true"></div>
<aside class="ad-drawer" id="adDrawer" role="dialog" aria-modal="true" aria-label="Review Request" aria-hidden="true"></aside>
<script>
(function () {
    var bd = document.getElementById('adBackdrop');
    var dr = document.getElementById('adDrawer');
    function closeDrawer() {
        bd.classList.remove('is-open');
        dr.classList.remove('is-open');
        dr.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    var t = window.uisT || function (s) { return s; };
    async function loadDrawer(url) {
        bd.classList.add('is-open');
        dr.classList.add('is-open');
        dr.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        dr.innerHTML = '<div class="flex flex-1 items-center justify-center gap-2 text-sm text-base-content/65"><span class="loading loading-spinner loading-md text-primary"></span><span>' + t('Loading...') + '</span></div>';
        try {
            var res = await fetch(url, { cache: 'no-store' });
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            dr.innerHTML = await res.text();
            dr.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
        } catch (err) {
            dr.innerHTML = '<div class="p-6 text-sm text-error">' + t('Unable to load request details.') + ' <button type="button" class="btn btn-xs ms-2" data-drawer-close>' + t('Close') + '</button></div>';
            dr.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
        }
    }
    document.querySelectorAll('[data-review-modal]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
            e.preventDefault();
            loadDrawer('approvals.php?review=' + encodeURIComponent(a.dataset.reviewModal) + '&drawer=1');
        });
    });
    bd.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && dr.classList.contains('is-open')) { closeDrawer(); } });
})();
</script>
<?php adminPageEnd(); ?>
