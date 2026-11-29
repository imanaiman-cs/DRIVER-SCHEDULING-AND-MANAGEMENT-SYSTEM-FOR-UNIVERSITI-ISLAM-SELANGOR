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
    <canvas class="login-canvas" id="loginNet" aria-hidden="true"></canvas>
    <div class="login-spotlight" id="loginSpotlight" aria-hidden="true"></div>

    <div class="flex justify-end gap-2 px-4 pt-4">
        <?= uisLangSwitch() ?>
        <?= uisThemeSwitch() ?>
    </div>

    <main class="flex flex-1 items-center justify-center px-4 pt-4 pb-10">
        <div class="w-full max-w-md overflow-hidden rounded-lg bg-base-100 shadow-2xl">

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
    </main>

    <footer class="pb-6 text-center text-xs text-base-content/65">
        &copy; <?= date('Y') ?> Universiti Islam Selangor. All rights reserved.
    </footer>

    <script>
    (function () {
        'use strict';

        /* Interactive background: spotlight + route-network constellation + click ripple */
        const spot = document.getElementById('loginSpotlight');
        const canvas = document.getElementById('loginNet');
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const mouse = { x: -9999, y: -9999, active: false };
        const ripples = [];

        if (!reduced) {
            window.addEventListener('mousemove', function (e) {
                mouse.x = e.clientX;
                mouse.y = e.clientY;
                mouse.active = true;
                if (spot) {
                    spot.style.setProperty('--mx', e.clientX + 'px');
                    spot.style.setProperty('--my', e.clientY + 'px');
                }
            }, { passive: true });
            window.addEventListener('mouseleave', function () { mouse.active = false; });
            window.addEventListener('click', function (e) {
                if (e.target.closest('a, button, input, label, form')) { return; }
                ripples.push({ x: e.clientX, y: e.clientY, r: 6, alpha: 0.65 });
            });
        }

        if (canvas && canvas.getContext) {
            const ctx = canvas.getContext('2d');
            let w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
            const nodes = [];
            const fleet = [];
            const kinds = ['car', 'van', 'bus', 'lorry'];

            function palette() {
                const dark = document.documentElement.getAttribute('data-theme') === 'uis';
                return dark
                    ? { node: '16, 185, 129', gold: '212, 160, 23', line: '52, 211, 153', nodeA: 0.7, lineA: 0.2, vehA: 0.32 }
                    : { node: '11, 93, 59',   gold: '184, 134, 11', line: '11, 93, 59',   nodeA: 0.45, lineA: 0.14, vehA: 0.24 };
            }

            function drawVehicle(v, pal, boost) {
                const alpha = Math.min(0.85, pal.vehA + boost * 0.48);
                const col = v.gold ? pal.gold : pal.node;
                ctx.save();
                ctx.translate(v.x, v.y);
                if (v.dir < 0) { ctx.scale(-1, 1); }

                // Glowing route trail behind vehicle
                const grad = ctx.createLinearGradient(-90, 0, 10, 0);
                grad.addColorStop(0, 'rgba(' + col + ',0)');
                grad.addColorStop(1, 'rgba(' + col + ',' + (alpha * 0.7).toFixed(3) + ')');
                ctx.strokeStyle = grad;
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(-90, 7);
                ctx.lineTo(-14, 7);
                ctx.stroke();

                // Headlight beam
                const beam = ctx.createLinearGradient(18, 2, 58, 2);
                beam.addColorStop(0, 'rgba(' + pal.gold + ',' + (alpha * 0.65).toFixed(3) + ')');
                beam.addColorStop(1, 'rgba(' + pal.gold + ',0)');
                ctx.fillStyle = beam;
                ctx.beginPath();
                ctx.moveTo(18, 0);
                ctx.lineTo(58, -8);
                ctx.lineTo(58, 10);
                ctx.closePath();
                ctx.fill();

                ctx.fillStyle = 'rgba(' + col + ',' + alpha.toFixed(3) + ')';
                ctx.strokeStyle = 'rgba(' + pal.line + ',' + Math.min(0.95, alpha + 0.2).toFixed(3) + ')';
                ctx.lineWidth = 1.2;

                // Clean silhouette per vehicle type
                ctx.beginPath();
                if (v.kind === 'bus') {
                    ctx.roundRect(-22, -10, 44, 16, 4);
                } else if (v.kind === 'lorry') {
                    ctx.roundRect(-22, -10, 28, 16, 2);
                    ctx.roundRect(7, -6, 14, 12, 3);
                } else if (v.kind === 'van') {
                    ctx.moveTo(-18, 6); ctx.lineTo(-18, -7); ctx.lineTo(8, -7); ctx.lineTo(17, 0); ctx.lineTo(18, 6); ctx.closePath();
                } else {
                    ctx.moveTo(-17, 6); ctx.lineTo(-15, 0); ctx.lineTo(-8, -6); ctx.lineTo(6, -6); ctx.lineTo(14, 0); ctx.lineTo(18, 2); ctx.lineTo(18, 6); ctx.closePath();
                }
                ctx.fill();
                ctx.stroke();

                // Wheels
                ctx.fillStyle = 'rgba(' + pal.gold + ',' + Math.min(0.9, alpha + 0.25).toFixed(3) + ')';
                ctx.beginPath();
                ctx.arc(-11, 7, 2.7, 0, Math.PI * 2);
                ctx.arc(11, 7, 2.7, 0, Math.PI * 2);
                ctx.fill();

                ctx.restore();
            }

            function resize() {
                w = window.innerWidth;
                h = window.innerHeight;
                canvas.width = Math.floor(w * dpr);
                canvas.height = Math.floor(h * dpr);
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                const target = Math.min(64, Math.max(24, Math.floor((w * h) / 24000)));
                while (nodes.length < target) {
                    nodes.push({
                        x: Math.random() * w,
                        y: Math.random() * h,
                        vx: (Math.random() - 0.5) * 0.42,
                        vy: (Math.random() - 0.5) * 0.42,
                        r: 1.5 + Math.random() * 1.8,
                        gold: Math.random() < 0.22
                    });
                }
                if (nodes.length > target) { nodes.length = target; }

                const lanes = [0.14, 0.28, 0.72, 0.86, 0.48, 0.60];
                while (fleet.length < 6) {
                    const idx = fleet.length;
                    const dir = idx % 2 === 0 ? 1 : -1;
                    fleet.push({
                        x: Math.random() * w,
                        yFrac: lanes[idx % lanes.length],
                        y: lanes[idx % lanes.length] * h,
                        dir: dir,
                        speed: 0.45 + Math.random() * 0.45,
                        kind: kinds[idx % kinds.length],
                        gold: idx % 3 === 1
                    });
                }
                fleet.forEach(function (v) { v.y = v.yFrac * h; });
            }

            function draw() {
                ctx.clearRect(0, 0, w, h);
                const pal = palette();
                const linkDist = 140;
                const mouseDist = 185;

                // Subtle dashed route lanes
                ctx.save();
                ctx.setLineDash([6, 10]);
                ctx.strokeStyle = 'rgba(' + pal.line + ',' + (pal.lineA * 0.45).toFixed(3) + ')';
                ctx.lineWidth = 1;
                fleet.forEach(function (v) {
                    ctx.beginPath();
                    ctx.moveTo(0, v.y + 7);
                    ctx.lineTo(w, v.y + 7);
                    ctx.stroke();
                });
                ctx.restore();

                for (let i = 0; i < nodes.length; i++) {
                    const n = nodes[i];
                    if (!reduced) {
                        n.x += n.vx;
                        n.y += n.vy;
                        if (n.x < 0 || n.x > w) { n.vx *= -1; n.x = Math.max(0, Math.min(w, n.x)); }
                        if (n.y < 0 || n.y > h) { n.vy *= -1; n.y = Math.max(0, Math.min(h, n.y)); }
                    }

                    for (let j = i + 1; j < nodes.length; j++) {
                        const m = nodes[j];
                        const dist = Math.hypot(n.x - m.x, n.y - m.y);
                        if (dist < linkDist) {
                            ctx.strokeStyle = 'rgba(' + pal.line + ',' + ((1 - dist / linkDist) * pal.lineA).toFixed(3) + ')';
                            ctx.lineWidth = 1;
                            ctx.beginPath();
                            ctx.moveTo(n.x, n.y);
                            ctx.lineTo(m.x, m.y);
                            ctx.stroke();
                        }
                    }

                    if (mouse.active) {
                        const mdx = mouse.x - n.x, mdy = mouse.y - n.y;
                        const mdist = Math.hypot(mdx, mdy);
                        if (mdist < mouseDist) {
                            const strength = 1 - mdist / mouseDist;
                            ctx.strokeStyle = 'rgba(' + (n.gold ? pal.gold : pal.node) + ',' + (strength * 0.5).toFixed(3) + ')';
                            ctx.lineWidth = 1.2;
                            ctx.beginPath();
                            ctx.moveTo(n.x, n.y);
                            ctx.lineTo(mouse.x, mouse.y);
                            ctx.stroke();
                            if (!reduced && mdist > 28) {
                                n.x += mdx * 0.004 * strength;
                                n.y += mdy * 0.004 * strength;
                            }
                        }
                    }

                    ctx.fillStyle = 'rgba(' + (n.gold ? pal.gold : pal.node) + ',' + pal.nodeA + ')';
                    ctx.beginPath();
                    ctx.arc(n.x, n.y, n.r, 0, Math.PI * 2);
                    ctx.fill();
                }

                // Moving vehicle silhouettes
                fleet.forEach(function (v) {
                    const md = mouse.active ? Math.hypot(mouse.x - v.x, mouse.y - v.y) : 9999;
                    const boost = md < 160 ? (1 - md / 160) : 0;
                    if (!reduced) {
                        v.x += v.dir * (v.speed + boost * 1.4);
                        if (v.dir > 0 && v.x > w + 70) { v.x = -70; }
                        if (v.dir < 0 && v.x < -70) { v.x = w + 70; }
                    }
                    drawVehicle(v, pal, boost);
                });

                // Click ripples
                for (let k = ripples.length - 1; k >= 0; k--) {
                    const rp = ripples[k];
                    rp.r += 4.5;
                    rp.alpha *= 0.94;
                    ctx.strokeStyle = 'rgba(' + pal.node + ',' + rp.alpha.toFixed(3) + ')';
                    ctx.lineWidth = 1.5;
                    ctx.beginPath();
                    ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2);
                    ctx.stroke();
                    if (rp.alpha < 0.03) { ripples.splice(k, 1); }
                }

                if (!reduced) { requestAnimationFrame(draw); }
            }

            resize();
            window.addEventListener('resize', resize);
            draw();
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
    })();
    </script>
</body>
</html>
