<?php
// ============================================================
// UIS Driver Scheduling and Management System
// includes/sidebar.php
// Universiti Islam Selangor (UIS)
//
// Prerequisites (set before including):
//   $_SESSION['role']      – 'admin' | 'driver'
//   $_SESSION['full_name'] – user's display name
//   $_SESSION['username']  – fallback display name
//   $current_page          – basename of current file, e.g. 'dashboard.php'
// ============================================================

// View Layer (SDD_PKG_100): the menu of each role, the notification bell (NotificationUI, SDD_CLASS_111)
$role         = $_SESSION['role'] ?? '';
$full_name    = $_SESSION['full_name'] ?? 'User';
$current_page = $current_page ?? basename($_SERVER['PHP_SELF']);

$name_parts = array_values(array_filter(explode(' ', trim($full_name)), fn($w) => !in_array(strtolower($w), ['bin', 'binti'], true)));
$initials = strtoupper(substr($name_parts[0] ?? 'U', 0, 1) . substr($name_parts[1] ?? '', 0, 1));
$role_label = $role;
$_is_admin_role = in_array($role, [User::AA, User::HOA], true);
$_role_home = substr(roleHomeUrl($role), strlen(SITE_URL) + 1);

function sidebarActive(string|array $pages, string $current): string
{
    return in_array($current, (array)$pages, true) ? 'active' : '';
}

// ── Counts shown as small badges (through the Domain Layer) ─────────────────
$_badge = ['assign' => 0, 'approvals' => 0, 'head' => 0, 'changes' => 0, 'pending_role' => 0, 'replace' => 0, 'welfare' => 0, 'internal' => 0];
$_app_unread = 0;
$_app_notifs = [];
$_app_read = 0;
$_app_total = 0;
if (isLoggedIn()) {
    try {
        $_me = currentUser();
        $_pending = (new ApprovalController())->countPending($_me);
        $_badge['head'] = $_pending['head'];
        if ($_is_admin_role) {
            $_ac = new AssignmentController();
            $_badge['replace'] = count($_ac->listWaiting('Replacement'));
            $_badge['assign'] = count($_ac->listWaiting('Request')) + $_badge['replace'];
            $_badge['internal'] = count($_ac->listWaiting('Internal'));
            $_badge['pending_role'] = (new AccountController())->listAccounts(['pending' => true])['total'];
        }
        if ($role === User::HOA) {
            $_badge['approvals'] = $_pending['head'] + $_pending['request'] + $_pending['internal'] + $_pending['welfare'] + $_pending['replacement'];
            $_badge['changes'] = $_pending['schedule'];
        }
        $_ns = new NotificationService();
        $_app_unread = $_ns->countUnread((int)$_SESSION['user_id']);
        $_app_list = $_ns->listForUser((int)$_SESSION['user_id'], 5, 0);
        $_app_notifs = $_app_list['rows'];
        $_app_total = (int)$_app_list['total'];
        $_app_read = max(0, $_app_total - (int)$_app_list['unread']);   // read notifications (for "Delete read")
    } catch (Throwable $e) {
        appLog('error', 'sidebar: ' . $e->getMessage());
    }
}

// ── The menu of each role: section => [ [pages that highlight it, url, icon, label, badge key], ... ] ──
$_my_requests = ['Vehicle Requests' => [
    [['request_vehicle.php'], 'staff/request_vehicle.php', 'car-side', 'New Request', null],
    [['my_requests.php', 'request.php', 'approval_letter.php'], 'staff/my_requests.php', 'list-check', 'My Request', null],
]];
if ($_is_admin_role) {
    $_menu = ['Main' => [[['dashboard.php'], 'admin/dashboard.php', 'gauge-high', 'Dashboard', null]]];
    if ($role === User::HOA) {
        $_menu['Approvals'] = [
            [['approvals.php'], 'admin/approvals.php', 'stamp', 'Pending Approval', 'approvals'],
            [['schedule_changes.php'], 'admin/schedule_changes.php', 'calendar-xmark', 'Schedule Change', 'changes'],
        ];
    }
    $_menu['Requests'] = [
        [['vehicle_requests.php'], 'admin/vehicle_requests.php', 'file-signature', 'All Request', null],
        [['assign_driver.php'], 'admin/assign_driver.php', 'user-plus', 'Assign Request Task', 'assign'],
    ];
    $_menu['My Vehicle Requests'] = [
        [['request_vehicle.php'], 'staff/request_vehicle.php', 'car-side', 'New Request', null],
        [['my_requests.php', 'request.php', 'approval_letter.php'], 'staff/my_requests.php', 'list-check', 'My Request', null],
    ];
    $_menu['Schedule'] = [
        [['schedule.php', 'task.php', 'replace_driver.php'], 'admin/schedule.php', 'calendar-days', 'Driver Schedule', 'replace'],
        [['internal_tasks.php'], 'admin/internal_tasks.php', 'wrench', 'Internal Task', 'internal'],
        [['welfare.php'], 'admin/welfare.php', 'moon', 'Welfare Duty', null],
    ];
    $_menu['Manage'] = [
        [['users.php', 'add_driver.php', 'edit_user.php', 'view_user.php'], 'admin/users.php', 'users', 'User Account', 'pending_role'],
        [['vehicles.php', 'add_vehicle.php', 'edit_vehicle.php', 'view_vehicle.php'], 'admin/vehicles.php', 'bus', 'Vehicle', null],
        [['pickup_locations.php'], 'admin/pickup_locations.php', 'location-dot', 'Pickup Location', null],
    ];
    $_menu['Reports'] = [[['reports.php'], 'admin/reports.php', 'chart-column', 'Report', null]];
} elseif ($role === User::HOD) {
    $_menu = ['Main' => [[['dashboard.php'], 'supervisor/dashboard.php', 'gauge-high', 'Dashboard', null]],
              'Approvals' => [[['approvals.php'], 'supervisor/approvals.php', 'stamp', 'Department Request', 'head']]] + $_my_requests;
} elseif ($role === User::DRIVER) {
    $_menu = ['Main' => [[['dashboard.php'], 'driver/dashboard.php', 'gauge-high', 'Dashboard', null]],
              'My Work' => [[['tasks.php', 'task.php'], 'driver/tasks.php', 'route', 'My Task', null],
                            [['schedule_change.php'], 'driver/schedule_change.php', 'calendar-xmark', 'Schedule Change', null]]] + $_my_requests;
} else {
    $_menu = ['Main' => [[['dashboard.php'], 'staff/dashboard.php', 'house', 'Dashboard', null]]] + $_my_requests;
}
?>

<a class="skip-link" href="#mainContent">Skip to main content</a>

<!-- ================================================================
     DaisyUI drawer: the sidebar is always open on large screens and
     slides in from the left on phones (the checkbox below drives it).
     admin_page.php / appLayoutEnd() closes the two divs opened here.
     ================================================================ -->
<div class="drawer lg:drawer-open">
<input id="app-drawer" type="checkbox" class="drawer-toggle" tabindex="-1" aria-hidden="true">

<?php
// The icon of the page we are on (shown in the header next to the page title)
$_page_icon = 'house';
$_page_section = '';
foreach ($_menu as $_sec => $_items) { foreach ($_items as [$_pages, $_url, $_icon]) { if (sidebarActive($_pages, $current_page)) { $_page_icon = $_icon; $_page_section = $_sec; } } }
if ($current_page === 'profile.php') { $_page_icon = 'user'; } elseif ($current_page === 'help.php') { $_page_icon = 'circle-question'; } elseif ($current_page === 'notifications.php') { $_page_icon = 'bell'; }
?>
<aside class="drawer-side z-40" aria-label="Main navigation">
    <label for="app-drawer" class="drawer-overlay" aria-label="Close navigation menu"></label>

    <!-- A full white sidebar with labelled sections (collapsible to icons on large screens); slides in on phones -->
    <nav id="appRail" class="ember-rail flex h-dvh w-64 flex-col pt-4 pb-4">
        <button type="button" class="btn btn-ghost btn-square absolute right-2 top-4 z-10 lg:hidden" id="menuClose" aria-label="Close navigation menu"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        <a href="<?php echo SITE_URL . '/' . $_role_home; ?>" class="mx-3 mb-2 flex shrink-0 items-center gap-3 border-b border-base-200 px-1 pb-4" title="UIS Driver Management">
            <span class="grid size-10 shrink-0 place-items-center"><img src="<?php echo SITE_URL; ?>/assets/images/uis-favicon.png" alt="UIS" class="size-full object-contain"></span>
            <span class="rail-label leading-tight"><span class="block text-[0.95rem] font-bold">DSMS</span><span class="block text-xs text-base-content/65">UIS Vehicle Section</span></span>
        </a>

        <ul class="flex w-full grow flex-col gap-0.5 overflow-x-hidden overflow-y-auto px-3 [scrollbar-width:thin]">
            <?php $_first = true; foreach ($_menu as $_section => $_items): ?>
            <?php if (!$_first): ?><li class="rail-divider my-1.5 h-px w-6 bg-base-300" aria-hidden="true"></li><?php endif; $_first = false; ?>
            <li class="rail-label rail-section"><?php echo htmlspecialchars($_section); ?></li>
                <?php foreach ($_items as [$_pages, $_url, $_icon, $_label, $_bk]): $_on = sidebarActive($_pages, $current_page) !== ''; ?>
            <li class="lg:tooltip lg:tooltip-right" data-tip="<?php echo htmlspecialchars($_label); ?>">
                <a href="<?php echo SITE_URL . '/' . $_url; ?>" class="rail-item <?php echo $_on ? 'is-active' : ''; ?>" <?php echo $_on ? 'aria-current="page"' : ''; ?>>
                    <i class="fas fa-<?php echo $_icon; ?>" aria-hidden="true"></i>
                    <span class="rail-label grow"><?php echo htmlspecialchars($_label); ?></span>
                    <?php if ($_bk !== null && $_badge[$_bk] > 0): ?>
                    <span class="rail-count"><?php echo (int)$_badge[$_bk]; ?></span>
                    <?php endif; ?>
                </a>
            </li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>

        <ul class="mt-2 flex w-full shrink-0 flex-col gap-0.5 border-t border-base-300 px-3 pt-3">
            <li class="lg:tooltip lg:tooltip-right" data-tip="Help &amp; Guide">
                <a href="<?php echo SITE_URL; ?>/help.php" class="rail-item <?php echo $current_page === 'help.php' ? 'is-active' : ''; ?>"><i class="fas fa-circle-question" aria-hidden="true"></i><span class="rail-label grow">Help &amp; Guide</span></a>
            </li>
            <li class="lg:tooltip lg:tooltip-right" data-tip="Log Out">
                <a href="<?php echo SITE_URL; ?>/logout.php" class="rail-item rail-logout"
                   data-confirm="You will need to sign in again to continue." data-confirm-title="Log out?" data-confirm-button="Log Out" data-confirm-tone="danger">
                    <i class="fas fa-right-from-bracket" aria-hidden="true"></i><span class="rail-label grow">Log Out</span></a>
            </li>
        </ul>
    </nav>
</aside>

<div class="drawer-content min-w-0 relative">
<div class="ember-panel relative z-[1] flex min-h-dvh flex-col">

<header class="uis-topbar sticky top-0 z-30 flex flex-wrap items-center gap-3 px-4 py-3 sm:px-6 lg:px-8 no-print">
    <button type="button" class="btn btn-square btn-sm hidden lg:inline-flex" id="railToggle" aria-controls="appRail" aria-expanded="true" aria-label="Collapse sidebar" title="Expand / collapse sidebar">
        <i class="fas fa-angles-right transition-transform" aria-hidden="true"></i>
    </button>
    <button type="button" id="menuOpen" aria-expanded="false" aria-controls="appRail" class="btn btn-square btn-sm lg:hidden" aria-label="Open navigation menu">
        <i class="fas fa-bars" aria-hidden="true"></i>
    </button>

    <nav class="min-w-0 flex-1" aria-label="Breadcrumb">
        <ol class="uis-crumbs">
            <li><a href="<?php echo SITE_URL . '/' . $_role_home; ?>">Home</a></li>
            <?php if ($_page_section !== '' && $_page_section !== 'Main' && $_page_section !== ($page_title ?? '')): ?>
            <li class="sep" aria-hidden="true">/</li><li><?php echo htmlspecialchars($_page_section); ?></li>
            <?php endif; ?>
            <li class="sep" aria-hidden="true">/</li><li class="truncate font-medium text-base-content" aria-current="page"><?php echo htmlspecialchars($page_title ?? ''); ?></li>
        </ol>
        <div class="hidden text-xs text-base-content/65 sm:block"><?php echo date('l, j F Y'); ?></div>
    </nav>

    <button type="button" id="cmdOpenBtn" class="uis-cmd-trigger" aria-label="Quick navigation search (Ctrl+K)" title="Quick jump (Ctrl+K / ⌘K)">
        <i class="fas fa-magnifying-glass text-xs opacity-70" aria-hidden="true"></i>
        <span class="pe-3">Quick jump&hellip;</span>
        <kbd class="uis-cmd-kbd" id="cmdKbdHint">⌘K</kbd>
    </button>

    <?php echo uisLangSwitch('hidden sm:flex'); ?>
    <?php echo uisThemeSwitch(); ?>

    <span id="dhClock" class="hidden rounded-full border border-base-300 bg-base-100 px-3.5 py-1.5 text-xs font-semibold tabular-nums 2xl:inline"></span>

    <!-- Notifications -->
    <div class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="btn btn-square" aria-label="Notifications<?php echo $_app_unread ? ' (' . $_app_unread . ' unread)' : ''; ?>">
            <div class="indicator">
                <i class="fas fa-bell" aria-hidden="true"></i>
                <?php if ($_app_unread > 0): ?>
                <span class="indicator-item size-2.5 rounded-full bg-error ring-2 ring-base-100" aria-hidden="true"></span>
                <?php endif; ?>
            </div>
        </div>
        <div tabindex="0" class="dropdown-content z-50 mt-2 w-96 max-w-[calc(100vw-1.5rem)] rounded-xl border border-base-300 bg-base-100 p-0 shadow-xl" id="bellMenu">
            <div class="rounded-t-xl border-b border-base-200 bg-base-200/35 px-3.5 py-2.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-bold">Notifications<?php if ($_app_unread): ?> <span class="badge badge-xs badge-primary ms-1" id="bellCount"><?php echo $_app_unread; ?> new</span><?php endif; ?></span>
                    <div class="flex items-center gap-1<?php echo $_app_notifs ? '' : ' hidden'; ?>" id="bellActions">
                        <button type="button" class="btn btn-ghost btn-xs<?php echo $_app_unread ? '' : ' hidden'; ?>" id="bellReadAll" title="Mark all notifications as read"><i class="fas fa-check-double text-primary" aria-hidden="true"></i>Mark all read</button>
                        <details class="dropdown dropdown-end" id="bellDeleteMenu">
                            <summary class="btn btn-ghost btn-xs text-error" title="Delete notifications"><i class="fas fa-trash-can" aria-hidden="true"></i><i class="fas fa-caret-down text-[0.65rem]" aria-hidden="true"></i></summary>
                            <ul class="menu dropdown-content z-[60] mt-1 w-56 rounded-box border border-base-300 bg-base-100 p-1 shadow-lg">
                                <li class="<?php echo $_app_read > 0 ? '' : 'menu-disabled'; ?>" id="bellDeleteReadItem"><button type="button" id="bellDeleteRead"><i class="fas fa-envelope-open" aria-hidden="true"></i>Delete read<span class="text-xs text-base-content/55">(keep unread)</span></button></li>
                                <li><button type="button" class="text-error" id="bellDeleteAll"><i class="fas fa-trash-can" aria-hidden="true"></i>Delete all&hellip;</button></li>
                            </ul>
                        </details>
                    </div>
                </div>
            </div>
            <ul class="max-h-96 divide-y divide-base-200 overflow-y-auto" id="bellList">
                <?php foreach ($_app_notifs as $_n): ?>
                <li class="relative transition hover:bg-base-200/60 <?php echo $_n['is_read'] ? '' : 'bg-primary/5'; ?>" data-notif="<?php echo (int)$_n['notification_id']; ?>" data-read="<?php echo $_n['is_read'] ? '1' : '0'; ?>">
                    <button type="button" class="btn btn-ghost btn-xs btn-square absolute top-2 right-2 z-10 text-base-content/40 hover:text-error" data-notif-delete="<?php echo (int)$_n['notification_id']; ?>" aria-label="Remove this notification" title="Remove"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    <a href="<?php echo SITE_URL; ?>/notifications.php?open=<?php echo (int)$_n['notification_id']; ?>" class="flex flex-col gap-1 px-3.5 py-2.5 pe-10 text-start">
                        <span class="line-clamp-2 text-xs leading-relaxed <?php echo $_n['is_read'] ? 'text-base-content/70' : 'font-medium text-base-content'; ?>">
                            <?php if (!$_n['is_read']): ?><span class="me-1.5 inline-block size-2 rounded-full bg-primary align-middle"></span><?php endif; ?>
                            <?php echo htmlspecialchars($_n['message']); ?>
                        </span>
                        <span class="text-[11px] text-base-content/55 tabular-nums"><?php echo date('d M Y, H:i', strtotime($_n['date_sent'])); ?></span>
                    </a>
                </li>
                <?php endforeach; ?>
                <li class="<?php echo $_app_notifs ? 'hidden' : ''; ?>" id="bellEmpty"><div class="flex items-center justify-center gap-2 py-8 text-sm text-base-content/60"><i class="fas fa-check-circle text-success" aria-hidden="true"></i><span>All clear</span></div></li>
            </ul>
            <div class="rounded-b-xl border-t border-base-200 bg-base-200/30 p-2">
                <a class="btn btn-sm btn-ghost btn-block justify-center" href="<?php echo SITE_URL; ?>/notifications.php">
                    <span>See all notifications</span>
                    <?php if ($_app_total > 5): ?><span class="badge badge-ghost badge-xs ms-1 tabular-nums"><?php echo $_app_total; ?></span><?php endif; ?>
                    <i class="fas fa-arrow-right ms-1 text-xs opacity-60" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </div>
    <script>
    /* Bell menu: mark all read, remove one, remove the read ones or all, without leaving the page (ajax/notifications.php) */
    (function () {
        var list = document.getElementById('bellList'), menu = document.getElementById('bellMenu');
        if (!list) { return; }
        var url = '<?php echo SITE_URL; ?>/ajax/notifications.php';
        var t = window.uisT || function (x) { return x; };
        var delMenu = document.getElementById('bellDeleteMenu'), readItem = document.getElementById('bellDeleteReadItem');
        function post(action, extra) {
            var fd = new FormData(); fd.append('action', action);
            Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
            return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
                .then(function (r) { return r.json(); });
        }
        function markRowRead(li) {
            li.dataset.read = '1';
            li.classList.remove('bg-primary/5');
            var txt = li.querySelector('a > span');
            if (txt) { txt.classList.remove('font-medium', 'text-base-content'); txt.classList.add('text-base-content/70'); var dot = txt.querySelector('.rounded-full'); if (dot) { dot.remove(); } }
        }
        function after(d) {
            if (!d || !d.success) { return; }
            var badge = document.getElementById('bellCount'), dot = menu.previousElementSibling.querySelector('.indicator-item');
            if (badge) { if (d.unread > 0) { badge.textContent = d.unread + ' ' + t('new'); } else { badge.remove(); } }
            if (dot && d.unread === 0) { dot.remove(); }
            if (d.unread === 0) { document.getElementById('bellReadAll').classList.add('hidden'); }
            readItem.classList.toggle('menu-disabled', !!d.all_read_removed);
            if (!list.querySelector('li[data-notif]')) {
                document.getElementById('bellEmpty').classList.remove('hidden');
                document.getElementById('bellActions').classList.add('hidden');
            }
            if (delMenu) { delMenu.open = false; }
        }
        list.addEventListener('click', function (e) {
            var b = e.target.closest('[data-notif-delete]');
            if (!b) { return; }
            e.preventDefault(); e.stopPropagation();
            var li = b.closest('li'); li.style.opacity = '.4';
            menu.focus();   // keep the dropdown open while the clicked row disappears
            post('delete', { id: b.dataset.notifDelete })
                .then(function (d) { if (d && d.success) { li.remove(); after(d); } else { li.style.opacity = ''; } })
                .catch(function () { li.style.opacity = ''; });
        });
        document.getElementById('bellReadAll').addEventListener('click', function (e) {
            e.preventDefault(); menu.focus();
            post('read_all').then(function (d) {
                if (!d || !d.success) { return; }
                list.querySelectorAll('li[data-notif]').forEach(markRowRead);
                d.all_read_removed = false;
                after(d);
            });
        });
        document.getElementById('bellDeleteRead').addEventListener('click', function (e) {
            e.preventDefault();
            if (readItem.classList.contains('menu-disabled')) { return; }
            menu.focus();
            post('delete_read').then(function (d) {
                if (!d || !d.success) { return; }
                list.querySelectorAll('li[data-read="1"]').forEach(function (li) { li.remove(); });
                after(d);
            });
        });
        document.getElementById('bellDeleteAll').addEventListener('click', function (e) {
            e.preventDefault();
            if (delMenu) { delMenu.open = false; }
            var ask = window.UIS && window.UIS.confirm ? window.UIS.confirm({ title: t('Delete all notifications?'), text: t('Every notification is removed, including the unread ones. This cannot be undone.'), confirmText: t('Delete all'), tone: 'danger' })
                                                      : Promise.resolve(window.confirm(t('Delete all notifications?')));
            ask.then(function (yes) {
                if (!yes) { return; }
                post('delete_all').then(function (d) {
                    if (!d || !d.success) { return; }
                    list.querySelectorAll('li[data-notif]').forEach(function (li) { li.remove(); });
                    after(d);
                });
            });
        });
    })();
    </script>

    <!-- Account -->
    <div class="dropdown dropdown-end">
        <div tabindex="0" role="button" class="flex cursor-pointer items-center gap-2.5 rounded-full py-1 ps-1 pe-3 transition-colors hover:bg-base-200" aria-label="Account menu">
            <?php $_nav_user = currentUser(); $_nav_photo = userPhotoUrl($_nav_user['photo'] ?? null, $_nav_user['staff_id'] ?? null); ?>
            <?php if ($_nav_photo): ?>
                <img src="<?php echo htmlspecialchars($_nav_photo); ?>" alt="" class="size-10 rounded-full object-cover object-center ring-2 ring-primary/25">
            <?php else: ?>
                <span class="grid size-10 place-items-center rounded-full bg-[#fbf1d6] text-xs font-bold text-[#7a5800]"><?php echo htmlspecialchars($initials); ?></span>
            <?php endif; ?>
            <span class="hidden flex-col md:flex"><span class="uis-user-name max-w-44 truncate"><?php echo htmlspecialchars($full_name); ?></span><span class="uis-user-role"><?php echo htmlspecialchars($role_label); ?></span></span>
            <i class="fas fa-chevron-down hidden text-[0.65rem] text-base-content/60 md:inline" aria-hidden="true"></i>
        </div>
        <ul tabindex="0" class="menu dropdown-content z-50 mt-2 w-64 rounded-2xl border border-base-300 bg-base-100 p-2 shadow-xl">
            <li class="menu-title normal-case">
                <span class="block truncate font-semibold text-base-content"><?php echo htmlspecialchars($full_name); ?></span>
                <span class="block text-xs font-normal"><?php echo htmlspecialchars($role_label); ?></span>
            </li>
            <li class="sm:hidden"><a class="rounded-md" href="<?php echo htmlspecialchars(uisLangUrl(uisLang() === 'ms' ? 'en' : 'ms')); ?>" lang="<?php echo uisLang() === 'ms' ? 'en' : 'ms'; ?>" data-no-translate>
                <i class="fas fa-language w-4" aria-hidden="true"></i><?php echo uisLang() === 'ms' ? 'English' : 'Bahasa Melayu'; ?></a></li>
            <li><a class="rounded-md<?php echo $current_page === 'profile.php' ? ' menu-active' : ''; ?>" href="<?php echo SITE_URL; ?>/profile.php"><i class="fas fa-user w-4" aria-hidden="true"></i>My Profile</a></li>
            <li><a class="rounded-md" href="<?php echo SITE_URL; ?>/profile.php?password=1#password"><i class="fas fa-key w-4" aria-hidden="true"></i>Change Password</a></li>
            <li><a class="rounded-md" href="<?php echo SITE_URL; ?>/help.php"><i class="fas fa-circle-question w-4" aria-hidden="true"></i>Help</a></li>
            <li><a class="rounded-md text-error" href="<?php echo SITE_URL; ?>/logout.php"
                   data-confirm="You will need to sign in again to continue." data-confirm-title="Log out?" data-confirm-button="Log Out" data-confirm-tone="danger">
                <i class="fas fa-right-from-bracket w-4" aria-hidden="true"></i>Log Out</a></li>
        </ul>
    </div>
</header>

<!-- Shared popup dialogs (SweetAlert2 + UIS theme) -->
<script>window.UIS_CSRF = <?php echo json_encode(csrfToken()); ?>;
(function () {
    'use strict';
    var token = window.UIS_CSRF || '';
    if (!token) { return; }

    function sameOrigin(url) {
        try { return new URL(url, window.location.href).origin === window.location.origin; }
        catch (e) { return true; }
    }

    function addToForm(form) {
        if (!form || (form.method || '').toLowerCase() !== 'post') { return; }
        if (form.querySelector('input[name="csrf_token"]')) { return; }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf_token';
        input.value = token;
        form.appendChild(input);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(addToForm);
    });
    document.addEventListener('submit', function (event) { addToForm(event.target); }, true);

    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            var url = typeof input === 'string' ? input : (input && input.url) || '';
            var method = (init.method || (input && input.method) || 'GET').toUpperCase();
            if (method !== 'GET' && method !== 'HEAD' && sameOrigin(url)) {
                var headers = new Headers(init.headers || (input && input.headers) || {});
                if (!headers.has('X-CSRF-Token')) { headers.set('X-CSRF-Token', token); }
                init.headers = headers;
            }
            return nativeFetch.call(this, input, init);
        };
    }

    var nativeOpen = XMLHttpRequest.prototype.open;
    var nativeSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__uisMethod = (method || 'GET').toUpperCase();
        this.__uisUrl = url;
        return nativeOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        if (this.__uisMethod && this.__uisMethod !== 'GET' && sameOrigin(this.__uisUrl)) {
            try { this.setRequestHeader('X-CSRF-Token', token); } catch (e) {}
        }
        return nativeSend.apply(this, arguments);
    };
})();
</script>
<script src="<?php echo SITE_URL; ?>/assets/js/ui.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/ui.js'); ?>"></script>
<script>
/* Keep the session alive while a page is open (PHP deletes idle session files after about 24 minutes) */
setInterval(function () {
    fetch('<?php echo SITE_URL; ?>/ajax/keepalive.php', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
}, 10 * 60 * 1000);
</script>

<script>
/* Sidebar: open (labels, the default) or collapsed (icons) on large screens; remembered in this browser */
(function () {
    var btn = document.getElementById('railToggle'), root = document.documentElement;
    if (!btn) { return; }
    function sync() {
        var open = !root.classList.contains('rail-closed');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Collapse sidebar' : 'Expand sidebar');
    }
    btn.addEventListener('click', function () {
        root.classList.toggle('rail-closed');
        try { localStorage.setItem('uis-rail', root.classList.contains('rail-closed') ? 'closed' : 'open'); } catch (e) {}
        sync();
    });
    sync();
})();

/* Keep focus inside the mobile rail until dismissed. */
(function () {
    const drawer = document.getElementById('app-drawer');
    const opener = document.getElementById('menuOpen');
    const closer = document.getElementById('menuClose');
    const content = document.querySelector('.drawer-content');
    const desktop = matchMedia('(min-width: 1024px)');
    function update() {
        const visible = drawer.checked && !desktop.matches;
        content.inert = visible;
        opener.setAttribute('aria-expanded', String(visible));
        if (visible) closer.focus({preventScroll: true});
        else if (!desktop.matches) opener.focus({preventScroll: true});
    }
    opener.addEventListener('click', () => drawer.click());
    closer.addEventListener('click', () => drawer.click());
    drawer.addEventListener('change', update);
    desktop.addEventListener('change', () => {
        if (drawer.checked) { drawer.checked = false; update(); }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && drawer.checked) drawer.click();
    });
})();

/* Live clock in the top bar */
(function () {
    var el = document.getElementById('dhClock');
    if (!el) { return; }
    function tick() { el.textContent = new Date().toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit' }).toUpperCase(); }
    tick();
    setInterval(tick, 15000);
})();

/* Curated Quick Jump Command Palette (Ctrl+K / ⌘K) */
(function () {
    var btn = document.getElementById('cmdOpenBtn');
    var hint = document.getElementById('cmdKbdHint');
    if (hint && !/Mac|iPhone|iPad/i.test(navigator.platform || '')) { hint.textContent = 'Ctrl K'; }
    var items = <?php
        $_cmd_items = [];
        foreach ($_menu as $_sec => $_list) {
            foreach ($_list as [$_p, $_u, $_ic, $_lb]) {
                $_cmd_items[] = ['label' => $_lb, 'section' => $_sec, 'icon' => $_ic, 'url' => SITE_URL . '/' . $_u];
            }
        }
        $_cmd_items[] = ['label' => 'Notifications', 'section' => 'Account', 'icon' => 'bell', 'url' => SITE_URL . '/notifications.php'];
        $_cmd_items[] = ['label' => 'My Profile', 'section' => 'Account', 'icon' => 'user', 'url' => SITE_URL . '/profile.php'];
        $_cmd_items[] = ['label' => 'Help & Guide', 'section' => 'Support', 'icon' => 'circle-question', 'url' => SITE_URL . '/help.php'];
        echo json_encode($_cmd_items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    ?>;
    var dlg = null, input = null, list = null, idx = 0, filtered = [];
    function ensureDialog() {
        if (dlg) { return dlg; }
        dlg = document.createElement('dialog');
        dlg.className = 'modal';
        dlg.setAttribute('aria-label', 'Quick navigation');
        dlg.innerHTML = '<div class="modal-box uis-cmd-box max-w-lg">'
            + '<div class="flex items-center gap-3 border-b border-base-300 px-5 py-3.5">'
            + '<i class="fas fa-magnifying-glass text-sm text-base-content/50" aria-hidden="true"></i>'
            + '<input type="search" id="cmdSearchInput" class="w-full bg-transparent text-sm outline-none placeholder:text-base-content/45" placeholder="Jump to page or action…" autocomplete="off">'
            + '<kbd class="uis-cmd-kbd">ESC</kbd></div>'
            + '<div id="cmdResults" class="max-h-80 overflow-y-auto p-2.5"></div>'
            + '</div><form method="dialog" class="modal-backdrop"><button>Close</button></form>';
        document.body.appendChild(dlg);
        input = dlg.querySelector('#cmdSearchInput');
        list = dlg.querySelector('#cmdResults');
        input.addEventListener('input', function () { idx = 0; render(input.value); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(filtered.length - 1, idx + 1); highlight(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(0, idx - 1); highlight(); }
            else if (e.key === 'Enter' && filtered[idx]) { e.preventDefault(); go(filtered[idx]); }
        });
        return dlg;
    }
    function go(item) {
        dlg.close();
        if (item.action === 'theme') {
            var t = document.querySelector('[data-theme-toggle]');
            if (t) { t.click(); }
            return;
        }
        window.location.href = item.url;
    }
    function highlight() {
        list.querySelectorAll('.uis-cmd-item').forEach(function (el, i) {
            el.classList.toggle('is-selected', i === idx);
            if (i === idx) { el.scrollIntoView({ block: 'nearest' }); }
        });
    }
    function render(q) {
        var tr = window.uisT || function (s) { return s; };
        var needle = (q || '').trim().toLowerCase();
        var all = items.concat([{ label: 'Switch Light / Dark Mode', section: 'Appearance', icon: 'circle-half-stroke', action: 'theme' }]);
        filtered = all.filter(function (it) {
            if (!needle) { return true; }
            return (it.label + ' ' + tr(it.label) + ' ' + it.section).toLowerCase().indexOf(needle) !== -1;
        });
        list.innerHTML = '';
        if (!filtered.length) {
            list.innerHTML = '<div class="py-8 text-center text-sm text-base-content/55">' + tr('No matching page found.') + '</div>';
            return;
        }
        filtered.forEach(function (it, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'uis-cmd-item' + (i === idx ? ' is-selected' : '');
            var ic = document.createElement('i');
            ic.className = 'fas fa-' + it.icon + ' w-4 text-center opacity-75';
            ic.setAttribute('aria-hidden', 'true');
            var lb = document.createElement('span');
            lb.textContent = tr(it.label);
            var sc = document.createElement('span');
            sc.className = 'cmd-sec';
            sc.textContent = tr(it.section);
            b.appendChild(ic); b.appendChild(lb); b.appendChild(sc);
            b.addEventListener('click', function () { go(it); });
            b.addEventListener('mouseenter', function () { idx = i; highlight(); });
            list.appendChild(b);
        });
    }
    function openCmd() {
        ensureDialog();
        const drawer = document.getElementById('app-drawer');
        if (drawer.checked) drawer.click();
        idx = 0;
        input.value = '';
        render('');
        dlg.showModal();
        setTimeout(function () { input.focus(); }, 20);
    }
    if (btn) { btn.addEventListener('click', openCmd); }
    document.addEventListener('keydown', function (e) {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            if (dlg && dlg.open) { dlg.close(); } else { openCmd(); }
        }
    });
})();
</script>
