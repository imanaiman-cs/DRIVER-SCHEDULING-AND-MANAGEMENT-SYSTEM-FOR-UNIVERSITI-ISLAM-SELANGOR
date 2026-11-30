/* ============================================================
   assets/js/login-bg.js  –  Interactive route-network, spotlight & fleet vehicles
   Used by login.php and includes/auth_layout.php (register.php, forgot_password.php).

   Smart behaviour:
   - Time of day (browser clock): day, dusk/dawn and night. Headlights switch on after 17:00
     (same OT boundary as the Driver Schedule) and stars come out at night.
   - Reacts to the form: typing sends a pulse through the network, the password field
     dims the spotlight, submitting sends the fleet off, an error / success notice
     on the page sends a red / gold wave from the card.
   - Hover a vehicle to see its type and plate; click (or tap) empty space to drop
     a destination pin that the nearest nodes route to.
   - Mouse and touch (pointer events). Honours prefers-reduced-motion (one still frame)
     and pauses while the tab is hidden.
   ============================================================ */
(function () {
    'use strict';

    var spot = document.getElementById('loginSpotlight');
    var canvas = document.getElementById('loginNet');
    var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var reduced = !!(motionQuery && motionQuery.matches);
    var pointer = { x: -9999, y: -9999, active: false };
    var waves = [];      // expanding rings: {x, y, r, alpha, speed, col, lit}
    var pins = [];       // destination pins: {x, y, life}
    var rush = 0;        // 0..1 extra fleet speed after typing / submitting
    var departing = false;
    var privacy = 0, privacyTarget = 0;
    var running = false;

    if (!canvas || !canvas.getContext) { return; }
    var ctx = canvas.getContext('2d');
    var w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
    var nodes = [], fleet = [], stars = [];
    var kinds = ['car', 'van', 'bus', 'lorry'];
    var kindLabel = { car: 'Car', van: 'Van', bus: 'Bus', lorry: 'Lorry' };

    /* ---------- Time of day ---------- */
    function dayPhase() {
        var d = new Date(), hr = d.getHours() + d.getMinutes() / 60;
        if (hr >= 8 && hr < 17) { return 'day'; }
        if ((hr >= 17 && hr < 19.5) || (hr >= 6 && hr < 8)) { return 'dusk'; }
        return 'night';
    }
    var phase = dayPhase();
    setInterval(function () { phase = dayPhase(); }, 60000);

    function palette() {
        var dark = document.documentElement.getAttribute('data-theme') === 'uis';
        return dark
            ? { node: '16, 185, 129', gold: '212, 160, 23', line: '52, 211, 153', red: '248, 113, 113', text: '236, 253, 245', nodeA: 0.7, lineA: 0.2, vehA: 0.32 }
            : { node: '11, 93, 59',   gold: '184, 134, 11', line: '11, 93, 59',   red: '220, 38, 38',   text: '7, 48, 31',    nodeA: 0.45, lineA: 0.14, vehA: 0.24 };
    }

    function rgba(c, a) { return 'rgba(' + c + ',' + Math.max(0, Math.min(1, a)).toFixed(3) + ')'; }

    function plate() {
        var L = 'ABCDEFGHJKLMNPQRSTVW';
        return 'B' + L[Math.floor(Math.random() * L.length)] + L[Math.floor(Math.random() * L.length)] + ' ' + (1000 + Math.floor(Math.random() * 9000));
    }

    function cardCenter() {
        var card = document.querySelector('main > div');
        if (!card) { return { x: w / 2, y: h / 2 }; }
        var r = card.getBoundingClientRect();
        return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
    }

    /* ---------- Drawing ---------- */
    function drawSky(pal) {
        if (phase === 'day') {
            var g = ctx.createRadialGradient(w * 0.9, h * 0.08, 0, w * 0.9, h * 0.08, Math.max(w, h) * 0.45);
            g.addColorStop(0, rgba(pal.gold, 0.10));
            g.addColorStop(1, rgba(pal.gold, 0));
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, w, h);
            return;
        }
        if (phase === 'dusk') {
            var d = ctx.createLinearGradient(0, h, 0, h * 0.35);
            d.addColorStop(0, rgba(pal.gold, 0.10));
            d.addColorStop(1, rgba(pal.gold, 0));
            ctx.fillStyle = d;
            ctx.fillRect(0, 0, w, h);
        }
        // night (and the first stars at dusk)
        var t = performance.now() / 1000, starA = phase === 'night' ? 1 : 0.4;
        for (var i = 0; i < stars.length; i++) {
            var s = stars[i];
            var tw = reduced ? 0.7 : 0.5 + 0.5 * Math.sin(t * s.speed + s.seed);
            ctx.fillStyle = rgba(s.gold ? pal.gold : pal.line, tw * 0.55 * starA);
            ctx.beginPath(); ctx.arc(s.x, s.y, s.r, 0, Math.PI * 2); ctx.fill();
        }
        if (phase === 'night') {
            var mx = w * 0.88, my = h * 0.12;
            var m = ctx.createRadialGradient(mx, my, 0, mx, my, 120);
            m.addColorStop(0, rgba(pal.gold, 0.16));
            m.addColorStop(1, rgba(pal.gold, 0));
            ctx.fillStyle = m;
            ctx.fillRect(mx - 120, my - 120, 240, 240);
            ctx.fillStyle = rgba(pal.gold, 0.35);
            ctx.beginPath(); ctx.arc(mx, my, 14, 0, Math.PI * 2); ctx.fill();
        }
    }

    function drawVehicle(v, pal, boost) {
        var alpha = Math.min(0.85, pal.vehA + boost * 0.48);
        var col = v.gold ? pal.gold : pal.node;
        var lights = phase !== 'day';
        ctx.save();
        ctx.translate(v.x, v.y);
        if (v.dir < 0) { ctx.scale(-1, 1); }

        var trail = 90 + rush * 80;
        var grad = ctx.createLinearGradient(-trail, 0, 10, 0);
        grad.addColorStop(0, rgba(col, 0));
        grad.addColorStop(1, rgba(col, alpha * 0.7));
        ctx.strokeStyle = grad;
        ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(-trail, 7); ctx.lineTo(-14, 7); ctx.stroke();

        if (lights) {
            var reach = phase === 'night' ? 78 : 58;
            var beam = ctx.createLinearGradient(18, 2, reach, 2);
            beam.addColorStop(0, rgba(pal.gold, alpha * (phase === 'night' ? 0.95 : 0.65)));
            beam.addColorStop(1, rgba(pal.gold, 0));
            ctx.fillStyle = beam;
            ctx.beginPath(); ctx.moveTo(18, 0); ctx.lineTo(reach, -10); ctx.lineTo(reach, 12); ctx.closePath(); ctx.fill();
            ctx.fillStyle = rgba(pal.red, alpha * 0.9);          // tail light
            ctx.fillRect(-19, -2, 2, 4);
        }

        ctx.fillStyle = rgba(col, alpha);
        ctx.strokeStyle = rgba(pal.line, alpha + 0.2);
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

        ctx.fillStyle = rgba(pal.gold, alpha + 0.25);
        ctx.beginPath();
        ctx.arc(-11, 7, 2.7, 0, Math.PI * 2);
        ctx.arc(11, 7, 2.7, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        // Hover label: type + plate
        if (boost > 0.55) {
            var label = kindLabel[v.kind] + ' · ' + v.plate;
            ctx.save();
            ctx.font = '600 11px "IBM Plex Sans", system-ui, sans-serif';
            var tw = ctx.measureText(label).width, bx = v.x - tw / 2 - 8, by = v.y - 34;
            ctx.globalAlpha = Math.min(1, (boost - 0.55) * 3);
            ctx.fillStyle = rgba(pal.node, 0.9);
            ctx.beginPath(); ctx.roundRect(bx, by, tw + 16, 20, 10); ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.fillText(label, bx + 8, by + 14);
            ctx.restore();
        }
    }

    function drawPin(p, pal) {
        var a = Math.min(1, p.life / 40);
        // route lines to the nearest nodes
        var near = nodes.slice().sort(function (n1, n2) {
            return Math.hypot(n1.x - p.x, n1.y - p.y) - Math.hypot(n2.x - p.x, n2.y - p.y);
        }).slice(0, 3);
        ctx.save();
        ctx.setLineDash([4, 6]);
        ctx.lineDashOffset = -(performance.now() / 40);
        ctx.strokeStyle = rgba(pal.gold, 0.6 * a);
        ctx.lineWidth = 1.5;
        near.forEach(function (n) { ctx.beginPath(); ctx.moveTo(p.x, p.y); ctx.lineTo(n.x, n.y); ctx.stroke(); });
        ctx.restore();
        // pin
        ctx.save();
        ctx.translate(p.x, p.y);
        ctx.fillStyle = rgba(pal.gold, 0.9 * a);
        ctx.beginPath();
        ctx.arc(0, -16, 7, Math.PI, 0);
        ctx.lineTo(0, 0);
        ctx.closePath();
        ctx.fill();
        ctx.fillStyle = rgba('255, 255, 255', a);
        ctx.beginPath(); ctx.arc(0, -16, 2.6, 0, Math.PI * 2); ctx.fill();
        ctx.restore();
    }

    /* ---------- Layout ---------- */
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
                r: 1.5 + Math.random() * 1.8, gold: Math.random() < 0.22, glow: 0
            });
        }
        if (nodes.length > target) { nodes.length = target; }

        stars = [];
        var starCount = Math.min(90, Math.floor((w * h) / 16000));
        for (var s = 0; s < starCount; s++) {
            stars.push({ x: Math.random() * w, y: Math.random() * h * 0.55, r: 0.5 + Math.random() * 1.1,
                         speed: 0.8 + Math.random() * 2, seed: Math.random() * 10, gold: Math.random() < 0.3 });
        }

        var lanes = [0.14, 0.28, 0.72, 0.86, 0.48, 0.60];
        var laneCount = w < 640 ? 4 : 6;              // fewer lanes on phones
        while (fleet.length < 6) {
            var idx = fleet.length;
            fleet.push({
                x: Math.random() * w, yFrac: lanes[idx % lanes.length], y: 0,
                dir: idx % 2 === 0 ? 1 : -1, speed: 0.45 + Math.random() * 0.45,
                kind: kinds[idx % kinds.length], gold: idx % 3 === 1, plate: plate()
            });
        }
        fleet.forEach(function (v, i) { v.y = v.yFrac * h; v.hidden = i >= laneCount; });
    }

    /* ---------- Frame ---------- */
    function draw() {
        ctx.clearRect(0, 0, w, h);
        var pal = palette(), linkDist = 140, pointerDist = 185;

        drawSky(pal);

        // lanes
        ctx.save();
        ctx.setLineDash([6, 10]);
        ctx.lineDashOffset = reduced ? 0 : -(performance.now() / 60) * (1 + rush * 3);
        ctx.strokeStyle = rgba(pal.line, pal.lineA * 0.45);
        ctx.lineWidth = 1;
        fleet.forEach(function (v) {
            if (v.hidden) { return; }
            ctx.beginPath(); ctx.moveTo(0, v.y + 7); ctx.lineTo(w, v.y + 7); ctx.stroke();
        });
        ctx.restore();

        // waves light up the nodes they pass
        for (var k = waves.length - 1; k >= 0; k--) {
            var wv = waves[k];
            if (!reduced) { wv.r += wv.speed; wv.alpha *= 0.955; }
            ctx.strokeStyle = rgba(wv.col, wv.alpha);
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.arc(wv.x, wv.y, wv.r, 0, Math.PI * 2); ctx.stroke();
            if (wv.lit) {
                for (var q = 0; q < nodes.length; q++) {
                    var dq = Math.hypot(nodes[q].x - wv.x, nodes[q].y - wv.y);
                    if (Math.abs(dq - wv.r) < 18) { nodes[q].glow = Math.max(nodes[q].glow, wv.alpha * 1.4); nodes[q].glowCol = wv.col; }
                }
            }
            if (wv.alpha < 0.03 || reduced) { waves.splice(k, 1); }
        }

        for (var i = 0; i < nodes.length; i++) {
            var n = nodes[i];
            if (!reduced) {
                n.x += n.vx * (1 + rush); n.y += n.vy * (1 + rush);
                if (n.x < 0 || n.x > w) { n.vx *= -1; n.x = Math.max(0, Math.min(w, n.x)); }
                if (n.y < 0 || n.y > h) { n.vy *= -1; n.y = Math.max(0, Math.min(h, n.y)); }
            }
            for (var j = i + 1; j < nodes.length; j++) {
                var m = nodes[j], dist = Math.hypot(n.x - m.x, n.y - m.y);
                if (dist < linkDist) {
                    var lit = Math.max(n.glow, m.glow);
                    ctx.strokeStyle = lit > 0.05
                        ? rgba(n.glowCol || pal.gold, (1 - dist / linkDist) * Math.min(0.6, pal.lineA + lit * 0.5))
                        : rgba(pal.line, (1 - dist / linkDist) * pal.lineA);
                    ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(n.x, n.y); ctx.lineTo(m.x, m.y); ctx.stroke();
                }
            }
            if (pointer.active) {
                var mdx = pointer.x - n.x, mdy = pointer.y - n.y, mdist = Math.hypot(mdx, mdy);
                if (mdist < pointerDist) {
                    var strength = (1 - mdist / pointerDist) * (1 - privacy * 0.7);
                    ctx.strokeStyle = rgba(n.gold ? pal.gold : pal.node, strength * 0.5);
                    ctx.lineWidth = 1.2;
                    ctx.beginPath(); ctx.moveTo(n.x, n.y); ctx.lineTo(pointer.x, pointer.y); ctx.stroke();
                    if (!reduced && mdist > 28) { n.x += mdx * 0.004 * strength; n.y += mdy * 0.004 * strength; }
                }
            }
            var radius = n.r + n.glow * 2.5;
            ctx.fillStyle = n.glow > 0.05 ? rgba(n.glowCol || pal.gold, Math.min(1, pal.nodeA + n.glow)) : rgba(n.gold ? pal.gold : pal.node, pal.nodeA);
            ctx.beginPath(); ctx.arc(n.x, n.y, radius, 0, Math.PI * 2); ctx.fill();
            n.glow *= 0.94;
        }

        for (var p = pins.length - 1; p >= 0; p--) {
            drawPin(pins[p], pal);
            if (!reduced) { pins[p].life--; }
            if (pins[p].life <= 0) { pins.splice(p, 1); }
        }

        fleet.forEach(function (v) {
            if (v.hidden) { return; }
            var md = pointer.active ? Math.hypot(pointer.x - v.x, pointer.y - v.y) : 9999;
            var boost = md < 160 ? (1 - md / 160) : 0;
            if (!reduced) {
                var extra = departing ? 9 : rush * 3;
                v.x += v.dir * (v.speed + boost * 1.4 + extra);
                if (v.dir > 0 && v.x > w + 70) { v.x = -70; v.plate = plate(); }
                if (v.dir < 0 && v.x < -70) { v.x = w + 70; v.plate = plate(); }
            }
            drawVehicle(v, pal, boost);
        });

        rush *= 0.97;
        privacy += (privacyTarget - privacy) * 0.08;
        if (spot) { spot.style.opacity = (1 - privacy * 0.75).toFixed(3); }

        if (running && !reduced) { requestAnimationFrame(draw); }
    }

    function start() {
        if (running || reduced) { return; }
        running = true;
        requestAnimationFrame(draw);
    }
    function stop() { running = false; }

    /* ---------- Input ---------- */
    window.addEventListener('pointermove', function (e) {
        pointer.x = e.clientX;
        pointer.y = e.clientY;
        pointer.active = true;
        if (spot) {
            spot.style.setProperty('--mx', e.clientX + 'px');
            spot.style.setProperty('--my', e.clientY + 'px');
        }
    }, { passive: true });
    document.addEventListener('pointerleave', function () { pointer.active = false; });
    window.addEventListener('pointerup', function (e) {
        if (e.pointerType !== 'mouse') { setTimeout(function () { pointer.active = false; }, 600); }
    });

    window.addEventListener('click', function (e) {
        if (e.target.closest('a, button, input, select, textarea, label, form, main > div')) { return; }
        var pal = palette();
        waves.push({ x: e.clientX, y: e.clientY, r: 6, alpha: 0.65, speed: 4.5, col: pal.node, lit: false });
        pins.push({ x: e.clientX, y: e.clientY, life: 200 });
        if (pins.length > 3) { pins.shift(); }
        if (reduced) { draw(); }
    });

    // Typing: a small pulse from the field into the network
    var lastPulse = 0;
    document.addEventListener('input', function (e) {
        if (!e.target.matches('input')) { return; }
        rush = Math.min(1, rush + 0.15);
        var now = performance.now();
        if (now - lastPulse < 180 || reduced) { return; }
        lastPulse = now;
        var r = e.target.getBoundingClientRect();
        waves.push({ x: r.left + r.width / 2, y: r.top + r.height / 2, r: 10, alpha: 0.35, speed: 6, col: palette().node, lit: true });
    });

    // Password field: dim the spotlight (privacy)
    document.addEventListener('focusin', function (e) {
        privacyTarget = e.target.matches('input[type=password]') ? 1 : 0;
        if (reduced && spot) { spot.style.opacity = privacyTarget ? '0.25' : '1'; }
    });
    document.addEventListener('focusout', function () { privacyTarget = 0; if (reduced && spot) { spot.style.opacity = '1'; } });

    // Submit: the fleet departs (only when the page's own check let it through)
    document.addEventListener('submit', function (e) {
        setTimeout(function () {
            if (e.defaultPrevented || reduced) { return; }
            departing = true;
            var c = cardCenter();
            waves.push({ x: c.x, y: c.y, r: 40, alpha: 0.6, speed: 9, col: palette().gold, lit: true });
        }, 0);
    });

    // Notice on the page: red wave for an error, gold for success
    function noticeWave() {
        var pal = palette();
        var col = document.querySelector('main .alert-error') ? pal.red : (document.querySelector('main .alert-success') ? pal.gold : null);
        if (!col) { return; }
        var c = cardCenter();
        waves.push({ x: c.x, y: c.y, r: 60, alpha: 0.55, speed: 5, col: col, lit: true });
        if (col === pal.red) {
            nodes.forEach(function (n) { if (Math.hypot(n.x - c.x, n.y - c.y) < 320) { n.x += (Math.random() - 0.5) * 14; n.y += (Math.random() - 0.5) * 14; } });
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) { stop(); } else { start(); }
    });
    if (motionQuery && motionQuery.addEventListener) {
        motionQuery.addEventListener('change', function (e) {
            reduced = e.matches;
            if (reduced) { stop(); draw(); } else { start(); }
        });
    }
    // Redraw the still frame when the theme changes
    new MutationObserver(function () { if (reduced) { draw(); } })
        .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    resize();
    window.addEventListener('resize', function () { resize(); if (reduced) { draw(); } });
    noticeWave();
    if (reduced) { draw(); } else { start(); }
})();
