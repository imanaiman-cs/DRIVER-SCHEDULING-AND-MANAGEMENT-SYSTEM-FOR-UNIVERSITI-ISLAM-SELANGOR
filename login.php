<?php
// View Layer: AccountUI (SDD_CLASS_101) - displayLogin()
require_once 'config/database.php';

$error   = '';
$success = '';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: ' . roleHomeUrl());
    exit();
}

// Handle logged-out message
if (isset($_GET['msg']) && $_GET['msg'] === 'logged_out') {
    $success = 'You have been successfully logged out.';
}
// Notice left by the idle timeout / deactivated account, and success messages of Register / Reset Password
if (!empty($_SESSION['login_notice'])) {
    $error = $_SESSION['login_notice'];
    unset($_SESSION['login_notice']);
}
if (!empty($_SESSION['login_success'])) {
    $success = $_SESSION['login_success'];
    unset($_SESSION['login_success']);
}

// Login (AccountUI -> AccountController::login): staff ID or UIS email + password
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrfToken(), (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your page expired. Please try again.';
    } else {
        $res = (new AccountController())->login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''));
        if ($res['ok']) {
            header('Location: ' . roleHomeUrl($res['user']['role']));
            exit();
        }
        $error = $res['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="uis-light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in | UIS Driver Management</title>
    <link rel="icon" type="image/png" href="assets/images/uis-favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:wght@600&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/app.css?v=<?= @filemtime(__DIR__ . '/assets/css/app.css') ?>" rel="stylesheet">
    <?php uisThemeHead(); ?>
</head>
<body class="uis-page login-bg flex min-h-screen flex-col">
    <div class="login-spotlight" id="loginSpotlight" aria-hidden="true"></div>

    <div class="flex justify-end gap-2 px-4 pt-4">
        <?= uisLangSwitch() ?>
        <?= uisThemeSwitch() ?>
    </div>

    <main class="flex flex-1 items-center justify-center px-4 pt-4 pb-10">
        <div class="flex w-full max-w-4xl flex-col items-center justify-center gap-6 lg:flex-row lg:items-center">
        <div class="w-full max-w-md shrink-0 overflow-hidden rounded-lg bg-base-100 shadow-2xl">

            <div class="relative bg-gradient-to-br from-[#07301f] to-primary px-6 pt-9 pb-7 text-center text-white">
                <span class="mx-auto mb-4 grid size-20 place-items-center rounded-full bg-white shadow-lg ring-4 ring-secondary/60">
                    <img src="assets/images/uis-favicon.png" alt="UIS crest" class="size-14 object-contain">
                </span>
                <h1 class="text-xl font-bold">Universiti Islam Selangor</h1>
                <div class="mx-auto my-3 h-0.5 w-12 rounded-full bg-secondary"></div>
                <p class="text-xs tracking-[0.12em] text-white/75 uppercase">Driver Scheduling &amp; Management System</p>
            </div>

            <div class="px-8 pt-7 pb-6">
                <h2 class="text-lg font-bold text-primary">Welcome Back</h2>
                <p class="mb-5 text-sm text-base-content/60">Sign in to your account to continue</p>

                <?php if (!empty($error)): ?>
                <div class="alert alert-soft alert-error mb-4 text-sm" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                <div class="alert alert-soft alert-success mb-4 text-sm" role="alert">
                    <i class="fas fa-circle-check" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($success) ?></span>
                </div>
                <?php endif; ?>

                <form method="POST" action="login.php" id="loginForm" novalidate autocomplete="off" class="flex flex-col gap-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">

                    <div>
                        <label for="username" class="mb-1.5 block text-xs font-bold tracking-[0.08em] uppercase">Staff ID or UIS email</label>
                        <label class="input input-lg w-full">
                            <i class="fas fa-user text-primary" aria-hidden="true"></i>
                            <input type="text" id="username" name="username" class="grow text-base" placeholder="e.g. stf001"
                                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus autocomplete="username" maxlength="100">
                        </label>
                    </div>

                    <div>
                        <label for="password" class="mb-1.5 block text-xs font-bold tracking-[0.08em] uppercase">Password</label>
                        <label class="input input-lg w-full">
                            <i class="fas fa-lock text-primary" aria-hidden="true"></i>
                            <input type="password" id="password" name="password" class="grow text-base" placeholder="Enter your password"
                                   required autocomplete="current-password" maxlength="255">
                            <button type="button" class="btn btn-ghost btn-xs btn-square" id="togglePassword" aria-label="Show password" title="Show / hide password">
                                <i class="fas fa-eye" id="toggleIcon" aria-hidden="true"></i>
                            </button>
                        </label>
                    </div>

                    <div class="-mt-1 text-end text-sm"><a class="link link-primary" href="forgot_password.php">Forgot Password?</a></div>

                    <button type="submit" class="btn btn-primary btn-lg btn-block mt-1 bg-gradient-to-r from-primary to-[#15804f]" id="loginBtn">
                        <span class="loading loading-spinner loading-sm hidden" id="loginSpinner" aria-hidden="true"></span>
                        <i class="fas fa-right-to-bracket" aria-hidden="true"></i>
                        <span id="loginBtnText">Sign In</span>
                    </button>
                </form>
                <p class="mt-5 text-center text-sm">First Time User? <a class="link link-primary font-semibold" href="register.php">Register Now</a></p>
            </div>

            <div class="border-t border-base-300 bg-base-200 px-6 py-3.5 text-center text-sm text-base-content/70">
                <i class="fas fa-shield-halved me-1 text-primary" aria-hidden="true"></i>Authorised personnel only &mdash; <strong class="text-primary">UIS</strong> Internal System
            </div>
        </div>

        <aside class="w-full max-w-md shrink-0 overflow-hidden rounded-lg border border-base-300 bg-base-100 shadow-2xl lg:w-80" aria-label="Live Fleet Availability">
            <div class="flex items-center justify-between gap-2 border-b border-base-300 bg-base-200/70 px-5 py-3.5">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 text-[11px] font-bold tracking-[0.06em] text-primary uppercase">
                        <span class="inline-block size-2 rounded-full bg-success animate-pulse" aria-hidden="true"></span>
                        <span>Live Fleet Availability</span>
                    </div>
                    <div class="mt-0.5 truncate text-sm font-bold tabular-nums" id="fleetWeekLabel">—</div>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <button type="button" class="btn btn-xs btn-ghost hidden" id="fleetToday" aria-label="Today">Today</button>
                    <button type="button" class="btn btn-xs btn-square btn-outline" id="fleetPrev" aria-label="Previous week"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                    <button type="button" class="btn btn-xs btn-square btn-outline" id="fleetNext" aria-label="Next week"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
                </div>
            </div>

            <div class="p-5" aria-live="polite" id="fleetRegion">
                <div id="fleetLoading" class="flex items-center justify-center gap-2 py-8 text-xs text-base-content/65">
                    <span class="loading loading-spinner loading-sm text-primary" aria-hidden="true"></span>
                    <span>Loading fleet availability...</span>
                </div>

                <div id="fleetError" class="hidden py-6 text-center text-xs">
                    <p class="mb-2.5 text-error"><i class="fas fa-circle-exclamation me-1" aria-hidden="true"></i>Unable to load fleet summary.</p>
                    <button type="button" class="btn btn-xs btn-outline" id="fleetRetry"><i class="fas fa-rotate-right" aria-hidden="true"></i>Retry</button>
                </div>

                <div id="fleetEmpty" class="hidden py-8 text-center text-xs text-base-content/60">
                    <i class="fas fa-bus mb-2 block text-lg opacity-50" aria-hidden="true"></i>
                    <span>No active vehicles in fleet.</span>
                </div>

                <div id="fleetData" class="hidden space-y-3.5">
                    <div class="rounded-lg border border-primary/25 bg-primary/10 px-4 py-3 text-center transition-colors">
                        <div class="text-3xl font-extrabold leading-none tabular-nums text-primary" id="fleetAvailable">0</div>
                        <div class="mt-1 text-xs font-bold uppercase tracking-wider text-base-content/80" id="fleetHeroLabel">Available</div>
                        <div class="mt-2 flex items-center justify-center gap-3 text-[11px] tabular-nums text-base-content/65">
                            <span><strong class="text-base-content" id="fleetTotal">0</strong> <span>active</span></span>
                            <span aria-hidden="true">&middot;</span>
                            <span><strong class="text-warning" id="fleetScheduled">0</strong> <span>Scheduled</span></span>
                        </div>
                    </div>

                    <div id="fleetByType" class="space-y-1"></div>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-base-300 bg-base-200 px-5 py-2.5 text-[11px] text-base-content/60">
                <span>Auto-refreshes every 30s</span>
                <div class="flex items-center gap-2">
                    <span class="tabular-nums" id="fleetUpdated"></span>
                    <button type="button" class="btn btn-ghost btn-xs btn-square" id="fleetRefresh" aria-label="Refresh" title="Refresh"><i class="fas fa-rotate-right text-[10px]" id="fleetRefreshIcon" aria-hidden="true"></i></button>
                </div>
            </div>
        </aside>
        </div>
    </main>

    <footer class="pb-6 text-center text-xs text-base-content/65">
        &copy; <?= date('Y') ?> Universiti Islam Selangor. All rights reserved.
    </footer>

    <script>
    (function () {
        'use strict';

        /* Interactive background spotlight */
        const spot = document.getElementById('loginSpotlight');
        if (spot && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            window.addEventListener('mousemove', function (e) {
                spot.style.setProperty('--mx', e.clientX + 'px');
                spot.style.setProperty('--my', e.clientY + 'px');
            }, { passive: true });
        }

        /* Password show/hide */
        const toggleBtn  = document.getElementById('togglePassword');
        const pwdInput   = document.getElementById('password');
        const toggleIcon = document.getElementById('toggleIcon');
        if (toggleBtn && pwdInput) {
            toggleBtn.addEventListener('click', function () {
                const isHidden = pwdInput.type === 'password';
                pwdInput.type = isHidden ? 'text' : 'password';
                toggleIcon.className = isHidden ? 'fas fa-eye-slash' : 'fas fa-eye';
                toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            });
        }

        /* Submit: check both fields, then show a spinner */
        const loginForm    = document.getElementById('loginForm');
        const loginBtn     = document.getElementById('loginBtn');
        const loginSpinner = document.getElementById('loginSpinner');
        const loginBtnText = document.getElementById('loginBtnText');
        if (loginForm) {
            loginForm.addEventListener('submit', function (e) {
                const username = document.getElementById('username').value.trim();
                const password = document.getElementById('password').value.trim();
                if (!username || !password) {
                    e.preventDefault();
                    (username ? document.getElementById('password') : document.getElementById('username')).focus();
                    return;
                }
                loginBtn.disabled = true;
                loginSpinner.classList.remove('hidden');
                loginBtnText.textContent = 'Signing in…';
            });
        }

        /* Live weekly vehicle availability summary */
        let currentWeek = '';
        let defaultWeek = '';
        let prevWeek = '';
        let nextWeek = '';
        let selectedType = '';
        let lastData = null;
        const t = (s) => (window.uisT ? window.uisT(s) : s);

        const elLoading   = document.getElementById('fleetLoading');
        const elError     = document.getElementById('fleetError');
        const elEmpty     = document.getElementById('fleetEmpty');
        const elData      = document.getElementById('fleetData');
        const elWeekLbl   = document.getElementById('fleetWeekLabel');
        const elAvail     = document.getElementById('fleetAvailable');
        const elHeroLbl   = document.getElementById('fleetHeroLabel');
        const elTotal     = document.getElementById('fleetTotal');
        const elSched     = document.getElementById('fleetScheduled');
        const elByType    = document.getElementById('fleetByType');
        const elUpdated   = document.getElementById('fleetUpdated');
        const btnToday    = document.getElementById('fleetToday');
        const btnPrev     = document.getElementById('fleetPrev');
        const btnNext     = document.getElementById('fleetNext');
        const btnRetry    = document.getElementById('fleetRetry');
        const btnRefresh  = document.getElementById('fleetRefresh');
        const iconRefresh = document.getElementById('fleetRefreshIcon');

        function setState(state) {
            elLoading.classList.toggle('hidden', state !== 'loading');
            elError.classList.toggle('hidden', state !== 'error');
            elEmpty.classList.toggle('hidden', state !== 'empty');
            elData.classList.toggle('hidden', state !== 'data');
        }

        function updateHero(d) {
            const focus = selectedType ? (d.by_type || []).find(function (x) { return x.type === selectedType; }) : null;
            if (focus) {
                elAvail.textContent = focus.available;
                elHeroLbl.textContent = t(focus.type) + ' ' + t('Available');
                elTotal.textContent = focus.total;
                elSched.textContent = focus.scheduled;
            } else {
                elAvail.textContent = d.available_vehicles;
                elHeroLbl.textContent = t('Available');
                elTotal.textContent = d.total_vehicles;
                elSched.textContent = d.scheduled_vehicles;
            }
        }

        function renderSummary(d) {
            lastData = d;
            if (!defaultWeek) { defaultWeek = d.week_monday; }
            currentWeek = d.week_monday;
            prevWeek = d.prev_week;
            nextWeek = d.next_week;
            elWeekLbl.textContent = d.week_label;
            elUpdated.textContent = d.updated_at || '';
            btnToday.classList.toggle('hidden', currentWeek === defaultWeek);

            if (!d.total_vehicles) {
                setState('empty');
                return;
            }

            updateHero(d);

            elByType.innerHTML = '';
            (d.by_type || []).forEach(function (item) {
                const pct = item.total > 0 ? Math.round((item.available / item.total) * 100) : 0;
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'fleet-type-btn space-y-1' + (selectedType === item.type ? ' is-selected' : '');
                row.setAttribute('aria-pressed', selectedType === item.type ? 'true' : 'false');

                const top = document.createElement('div');
                top.className = 'flex items-center justify-between text-xs';
                const nm = document.createElement('span');
                nm.className = 'font-medium';
                nm.textContent = t(item.type);
                const cnt = document.createElement('span');
                cnt.className = 'tabular-nums font-semibold ' + (item.available > 0 ? 'text-primary' : 'text-warning');
                cnt.textContent = item.available + ' / ' + item.total + ' ' + t('left');
                top.appendChild(nm);
                top.appendChild(cnt);

                const bar = document.createElement('div');
                bar.className = 'h-1.5 w-full overflow-hidden rounded-full bg-base-200';
                const fill = document.createElement('div');
                fill.className = 'h-full rounded-full transition-all duration-500 ' + (item.available > 0 ? 'bg-primary' : 'bg-warning');
                fill.style.width = pct + '%';
                bar.appendChild(fill);

                row.appendChild(top);
                row.appendChild(bar);
                row.addEventListener('click', function () {
                    selectedType = selectedType === item.type ? '' : item.type;
                    renderSummary(lastData);
                });
                elByType.appendChild(row);
            });

            setState('data');
        }

        async function loadSummary(week, showSpinner) {
            if (showSpinner) { setState('loading'); }
            iconRefresh.classList.add('fa-spin');
            try {
                const qs = week ? '?week=' + encodeURIComponent(week) : '';
                const res = await fetch('api/weekly_vehicle_summary.php' + qs, { cache: 'no-store' });
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                const data = await res.json();
                if (!data || !data.ok) { throw new Error('Invalid'); }
                renderSummary(data);
            } catch (err) {
                setState('error');
            } finally {
                iconRefresh.classList.remove('fa-spin');
            }
        }

        btnToday.addEventListener('click', function () { loadSummary('', true); });
        btnPrev.addEventListener('click', function () { if (prevWeek) { loadSummary(prevWeek, true); } });
        btnNext.addEventListener('click', function () { if (nextWeek) { loadSummary(nextWeek, true); } });
        btnRetry.addEventListener('click', function () { loadSummary(currentWeek, true); });
        btnRefresh.addEventListener('click', function () { loadSummary(currentWeek, false); });

        loadSummary('', true);
        setInterval(function () { loadSummary(currentWeek, false); }, 30000);
    })();
    </script>
</body>
</html>
