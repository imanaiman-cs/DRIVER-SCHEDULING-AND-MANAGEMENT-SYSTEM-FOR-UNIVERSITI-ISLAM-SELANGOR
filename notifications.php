<?php
// ============================================================
// notifications.php  -  View Layer: NotificationUI (SDD_CLASS_111) displayNotificationList(), openNotification()
// Unread items first, then read ones (newest first), paginated. Opening one marks it read and goes to
// the request / task it is about (only relative links of this system are followed).
// ============================================================
$current_page = 'notifications_all.php';
require_once 'config/database.php';
require_once 'includes/admin_page.php';
requireLogin();

$uid = (int)$_SESSION['user_id'];
$ns = new NotificationService();
if (isset($_GET['open'])) {                       // openNotification(id): mark it read, then go where it points
    header('Location: ' . $ns->openNotification((int)$_GET['open'], $uid));
    exit();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'read_all') {
        $ns->markAllRead($uid);
        setFlash('success', 'All notifications are marked as read.');
    } elseif ($act === 'delete') {
        $ns->deleteNotification((int)($_POST['id'] ?? 0), $uid)
            ? setFlash('success', 'The notification was removed.')
            : setFlash('warning', 'That notification was not found.');
    } elseif ($act === 'delete_read') {
        $n = $ns->deleteRead($uid);
        setFlash('success', $n ? "$n read notification(s) removed." : 'There are no read notifications to remove.');
    } elseif ($act === 'delete_all') {
        $n = $ns->deleteAll($uid);
        setFlash('success', "$n notification(s) removed.");
    } elseif ($act === 'delete_selected') {
        $n = $ns->deleteMany((array)($_POST['ids'] ?? []), $uid);
        $n ? setFlash('success', "$n notification(s) removed.") : setFlash('warning', 'Select the notifications to remove.');
    }
    $back = max(1, (int)($_POST['page'] ?? 1));
    header('Location: notifications.php' . ($back > 1 ? '?page=' . $back : ''));
    exit();
}
$page = max(1, (int)($_GET['page'] ?? 1));
$list = $ns->listForUser($uid, 20, ($page - 1) * 20);
$total = $list['total'];
$pg = paginate($total, $page, 20);
$rows = $list['rows'];
$unread = $list['unread'];
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

adminPageStart('Notifications');
?>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-medium">Notifications<?php if ($unread): ?> <span class="font-mono text-base font-normal text-base-content/60"><?= $unread ?> new</span><?php endif; ?></h1>
        <?php if ($total): ?>
        <div class="flex flex-wrap items-center gap-2">
        <?php if ($unread): ?>
        <form method="post"><input type="hidden" name="action" value="read_all"><button class="btn btn-sm"><i class="fas fa-check-double text-primary"></i>Mark all as read</button></form>
        <?php endif; ?>
        <details class="dropdown dropdown-end">
            <summary class="btn btn-sm btn-outline btn-error"><i class="fas fa-trash-can"></i>Delete<i class="fas fa-caret-down text-xs"></i></summary>
            <ul class="menu dropdown-content z-30 mt-1 w-64 rounded-box border border-base-300 bg-base-100 p-1 shadow-lg">
                <li class="<?= $total > $unread ? '' : 'menu-disabled' ?>"><form method="post" class="contents"><input type="hidden" name="action" value="delete_read">
                    <button type="submit" <?= $total > $unread ? '' : 'disabled' ?> data-confirm="The notifications you have already read are removed. Unread ones stay." data-confirm-title="Delete read notifications?" data-confirm-button="Delete" data-confirm-tone="danger"><i class="fas fa-envelope-open"></i>Delete read<span class="text-xs text-base-content/55">(keep unread)</span></button></form></li>
                <li><form method="post" class="contents"><input type="hidden" name="action" value="delete_all">
                    <button type="submit" class="text-error" data-confirm="Every notification is removed, including the unread ones. This cannot be undone." data-confirm-title="Delete all notifications?" data-confirm-button="Delete all" data-confirm-tone="danger"><i class="fas fa-trash-can"></i>Delete all&hellip;</button></form></li>
            </ul>
        </details>
        </div>
        <?php endif; ?>
    </div>
    <?php if ($rows): ?>
    <form method="post" id="selForm"><input type="hidden" name="action" value="delete_selected"><input type="hidden" name="page" value="<?= (int)$page ?>"></form>
    <div class="mb-2 flex flex-wrap items-center gap-3 rounded-box border border-base-300 bg-base-100 px-4 py-2 text-sm">
        <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" class="checkbox checkbox-sm checkbox-primary" id="selAll" aria-label="Select all on this page">Select all</label>
        <span class="text-base-content/60" id="selCount" aria-live="polite">0 selected</span>
        <button type="submit" form="selForm" class="btn btn-error btn-sm ms-auto" id="selDelete" disabled
                data-confirm="The selected notifications are removed. This cannot be undone." data-confirm-title="Delete the selected notifications?" data-confirm-button="Delete" data-confirm-tone="danger"><i class="fas fa-trash-can"></i>Delete selected</button>
    </div>
    <?php endif; ?>
    <div class="divide-y divide-base-300 rounded-box border border-base-300">
    <?php foreach ($rows as $n): ?>
        <div class="group flex items-start transition-colors hover:bg-base-200">
        <label class="shrink-0 cursor-pointer py-3 ps-4"><input type="checkbox" class="checkbox checkbox-sm checkbox-primary" name="ids[]" value="<?= (int)$n['notification_id'] ?>" form="selForm" data-sel aria-label="Select this notification"></label>
        <a class="flex min-w-0 grow items-start gap-3 px-3 py-3" href="notifications.php?open=<?= (int)$n['notification_id'] ?>">
            <span class="mt-2 size-2 shrink-0 rounded-full <?= $n['is_read'] ? '' : 'bg-primary' ?>" aria-hidden="true"></span>
            <div class="grow">
                <div class="<?= $n['is_read'] ? 'text-base-content/70' : 'font-medium' ?>"><?= $h($n['message']) ?><?= $n['is_read'] ? '' : '<span class="sr-only"> (new)</span>' ?></div>
                <div class="font-mono text-xs text-base-content/60"><?= $h(date('d M Y, H:i', strtotime($n['date_sent']))) ?></div>
            </div>
        </a>
        <form method="post" class="shrink-0 py-2 pe-2">
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$n['notification_id'] ?>"><input type="hidden" name="page" value="<?= (int)$page ?>">
            <button class="btn btn-ghost btn-sm btn-square text-base-content/50 hover:text-error" type="submit" aria-label="Remove this notification" title="Remove"><i class="fas fa-trash-can" aria-hidden="true"></i></button>
        </form>
        </div>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="dash-empty">No notifications</p><?php endif; ?>
    </div>
    <?php if ($pg['total_pages'] > 1): ?>
    <nav class="join mt-4" aria-label="Pages">
        <?php for ($i = 1; $i <= $pg['total_pages']; $i++): ?><a class="join-item btn btn-sm <?= $i === $pg['current_page'] ? 'btn-active' : '' ?>" href="?page=<?= $i ?>" <?= $i === $pg['current_page'] ? 'aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?>
    </nav>
    <?php endif; ?>
<script>
(function () {
    var all = document.getElementById('selAll'), btn = document.getElementById('selDelete'), out = document.getElementById('selCount');
    if (!all) { return; }
    var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-sel]'));
    var t = window.uisT || function (x) { return x; };
    function sync() {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        out.textContent = n + ' ' + t('selected');
        btn.disabled = n === 0;
        all.checked = n > 0 && n === boxes.length;
        all.indeterminate = n > 0 && n < boxes.length;
    }
    all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    sync();
})();
</script>
<?php adminPageEnd(); ?>
