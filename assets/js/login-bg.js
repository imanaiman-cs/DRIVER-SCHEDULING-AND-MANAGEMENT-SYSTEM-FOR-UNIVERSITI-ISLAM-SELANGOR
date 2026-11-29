/* ============================================================
   assets/js/login-bg.js  –  Interactive route-network, spotlight & fleet vehicles
   Used by login.php and includes/auth_layout.php (register.php, forgot_password.php).
   ============================================================ */
(function () {
    'use strict';

    var spot = document.getElementById('loginSpotlight');
    var canvas = document.getElementById('loginNet');
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var mouse = { x: -9999, y: -9999, active: false };
    var ripples = [];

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
            if (e.target.closest('a, button, input, select, textarea, label, form')) { return; }
            ripples.push({ x: e.clientX, y: e.clientY, r: 6, alpha: 0.65 });
        });
    }

    if (!canvas || !canvas.getContext) { return; }
    var ctx = canvas.getContext('2d');
    var w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
    var nodes = [], fleet = [], kinds = ['car', 'van', 'bus', 'lorry'];

    function palette() {
        var dark = document.documentElement.getAttribute('data-theme') === 'uis';
        return dark
            ? { node: '16, 185, 129', gold: '212, 160, 23', line: '52, 211, 153', nodeA: 0.7, lineA: 0.2, vehA: 0.32 }
            : { node: '11, 93, 59',   gold: '184, 134, 11', line: '11, 93, 59',   nodeA: 0.45, lineA: 0.14, vehA: 0.24 };
    }

    function drawVehicle(v, pal, boost) {
        var alpha = Math.min(0.85, pal.vehA + boost * 0.48);
        var col = v.gold ? pal.gold : pal.node;
        ctx.save();
        ctx.translate(v.x, v.y);
        if (v.dir < 0) { ctx.scale(-1, 1); }

        var grad = ctx.createLinearGradient(-90, 0, 10, 0);
        grad.addColorStop(0, 'rgba(' + col + ',0)');
        grad.addColorStop(1, 'rgba(' + col + ',' + (alpha * 0.7).toFixed(3) + ')');
        ctx.strokeStyle = grad;
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(-90, 7);
        ctx.lineTo(-14, 7);
        ctx.stroke();

        var beam = ctx.createLinearGradient(18, 2, 58, 2);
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
        var target = Math.min(64, Math.max(24, Math.floor((w * h) / 24000)));
        while (nodes.length < target) {
            nodes.push({
                x: Math.random() * w, y: Math.random() * h,
                vx: (Math.random() - 0.5) * 0.42, vy: (Math.random() - 0.5) * 0.42,
                r: 1.5 + Math.random() * 1.8, gold: Math.random() < 0.22
            });
        }
        if (nodes.length > target) { nodes.length = target; }

        var lanes = [0.14, 0.28, 0.72, 0.86, 0.48, 0.60];
        while (fleet.length < 6) {
            var idx = fleet.length;
            fleet.push({
                x: Math.random() * w, yFrac: lanes[idx % lanes.length], y: lanes[idx % lanes.length] * h,
                dir: idx % 2 === 0 ? 1 : -1, speed: 0.45 + Math.random() * 0.45,
                kind: kinds[idx % kinds.length], gold: idx % 3 === 1
            });
        }
        fleet.forEach(function (v) { v.y = v.yFrac * h; });
    }

    function draw() {
        ctx.clearRect(0, 0, w, h);
        var pal = palette(), linkDist = 140, mouseDist = 185;

        ctx.save();
        ctx.setLineDash([6, 10]);
        ctx.strokeStyle = 'rgba(' + pal.line + ',' + (pal.lineA * 0.45).toFixed(3) + ')';
        ctx.lineWidth = 1;
        fleet.forEach(function (v) {
            ctx.beginPath(); ctx.moveTo(0, v.y + 7); ctx.lineTo(w, v.y + 7); ctx.stroke();
        });
        ctx.restore();

        for (var i = 0; i < nodes.length; i++) {
            var n = nodes[i];
            if (!reduced) {
                n.x += n.vx; n.y += n.vy;
                if (n.x < 0 || n.x > w) { n.vx *= -1; n.x = Math.max(0, Math.min(w, n.x)); }
                if (n.y < 0 || n.y > h) { n.vy *= -1; n.y = Math.max(0, Math.min(h, n.y)); }
            }
            for (var j = i + 1; j < nodes.length; j++) {
                var m = nodes[j], dist = Math.hypot(n.x - m.x, n.y - m.y);
                if (dist < linkDist) {
                    ctx.strokeStyle = 'rgba(' + pal.line + ',' + ((1 - dist / linkDist) * pal.lineA).toFixed(3) + ')';
                    ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(n.x, n.y); ctx.lineTo(m.x, m.y); ctx.stroke();
                }
            }
            if (mouse.active) {
                var mdx = mouse.x - n.x, mdy = mouse.y - n.y, mdist = Math.hypot(mdx, mdy);
                if (mdist < mouseDist) {
                    var strength = 1 - mdist / mouseDist;
                    ctx.strokeStyle = 'rgba(' + (n.gold ? pal.gold : pal.node) + ',' + (strength * 0.5).toFixed(3) + ')';
                    ctx.lineWidth = 1.2;
                    ctx.beginPath(); ctx.moveTo(n.x, n.y); ctx.lineTo(mouse.x, mouse.y); ctx.stroke();
                    if (!reduced && mdist > 28) { n.x += mdx * 0.004 * strength; n.y += mdy * 0.004 * strength; }
                }
            }
            ctx.fillStyle = 'rgba(' + (n.gold ? pal.gold : pal.node) + ',' + pal.nodeA + ')';
            ctx.beginPath(); ctx.arc(n.x, n.y, n.r, 0, Math.PI * 2); ctx.fill();
        }

        fleet.forEach(function (v) {
            var md = mouse.active ? Math.hypot(mouse.x - v.x, mouse.y - v.y) : 9999;
            var boost = md < 160 ? (1 - md / 160) : 0;
            if (!reduced) {
                v.x += v.dir * (v.speed + boost * 1.4);
                if (v.dir > 0 && v.x > w + 70) { v.x = -70; }
                if (v.dir < 0 && v.x < -70) { v.x = w + 70; }
            }
            drawVehicle(v, pal, boost);
        });

        for (var k = ripples.length - 1; k >= 0; k--) {
            var rp = ripples[k];
            rp.r += 4.5; rp.alpha *= 0.94;
            ctx.strokeStyle = 'rgba(' + pal.node + ',' + rp.alpha.toFixed(3) + ')';
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2); ctx.stroke();
            if (rp.alpha < 0.03) { ripples.splice(k, 1); }
        }

        if (!reduced) { requestAnimationFrame(draw); }
    }

    resize();
    window.addEventListener('resize', resize);
    draw();
})();
