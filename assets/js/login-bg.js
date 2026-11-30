/* ============================================================
   assets/js/login-bg.js  –  3D road scene behind the sign-in card
   Used by login.php and includes/auth_layout.php (register.php, forgot_password.php).

   - An eight-lane highway in perspective running to the horizon, street lamps, a ground grid
     and a city skyline with a dome. Traffic keeps left (Malaysia): tail lights go away on the
     left, headlights come towards you on the right.
   - Sky follows the browser clock: day, dusk/dawn (06:00-08:00, 17:00-19:30) and night
     (stars, moon, lit windows). Headlights switch on from 17:00, the OT boundary of the Driver Schedule.
   - The pointer steers the camera (vanishing point and horizon follow it). Hover a vehicle to see
     its type and plate; click or tap the road to put a gold UIS vehicle there.
   - Typing speeds the traffic up, the password field dims the spotlight, submitting sends the
     scene into warp speed, an error / success notice flashes the road edges red / gold.
   - Pointer events (touch works). Honours prefers-reduced-motion (one still frame) and pauses
     while the tab is hidden.
   ============================================================ */
(function () {
    'use strict';

    var canvas = document.getElementById('loginNet');
    var spot = document.getElementById('loginSpotlight');
    if (!canvas || !canvas.getContext) { return; }
    var ctx = canvas.getContext('2d');

    var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var reduced = !!(motionQuery && motionQuery.matches);
    var running = false;

    var w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
    var horizon = 0, vpX = 0, F = 1, RW = 1;          // camera
    var ZNEAR = 1.5, FAR = 70, CAM = 1;
    var steer = { x: 0.5, y: 0.5 }, steerTarget = { x: 0.5, y: 0.5 };
    var pointer = { x: -9999, y: -9999, active: false };

    var travel = 0;              // distance the camera has moved (scrolls dashes, grid, lamps)
    var BASE_SPEED = 0.025;          // calm cruising pace
    var rush = 0;                // 0..1 extra speed from typing
    var warp = 0;                // 0..1 after submit
    var flash = null;            // {col, life}
    var privacy = 0, privacyTarget = 0;

    var vehicles = [], stars = [], skyline = [];
    var kinds = ['car', 'car', 'van', 'bus', 'lorry', 'car', 'van'];
    var kindLabel = { car: 'Car', van: 'Van', bus: 'Bus', lorry: 'Lorry' };
    var dims = { car: [0.62, 0.42], van: [0.64, 0.58], bus: [0.72, 0.82], lorry: [0.70, 0.74] }; // x lane width

    /* ---------- Time of day & colours ---------- */
    function dayPhase() {
        var d = new Date(), hr = d.getHours() + d.getMinutes() / 60;
        if (hr >= 8 && hr < 17) { return 'day'; }
        if ((hr >= 17 && hr < 19.5) || (hr >= 6 && hr < 8)) { return 'dusk'; }
        return 'night';
    }
    var phase = dayPhase();
    setInterval(function () { phase = dayPhase(); }, 60000);

    function isDark() { return document.documentElement.getAttribute('data-theme') === 'uis'; }

    function scene() {
        var dark = isDark(), p = phase;
        var s = {
            green: dark ? '16, 185, 129' : '11, 93, 59',
            mint: '52, 211, 153',
            gold: dark ? '230, 180, 40' : '196, 145, 20',
            red: '239, 68, 68',
            lights: p !== 'day',
            night: p === 'night'
        };
        if (!dark && p === 'day') {
            s.sky = ['#d7ebdf', '#f6f1dc']; s.ground = ['#e4efe8', '#f3f7f4'];
            s.city = 'rgba(11, 93, 59, 0.16)'; s.road = 'rgba(11, 93, 59, 0.10)'; s.grid = 0.16; s.text = false;
        } else if (!dark && p === 'dusk') {
            s.sky = ['#24553f', '#e9b25c']; s.ground = ['#2a4a39', '#16301f'];
            s.city = 'rgba(10, 38, 25, 0.75)'; s.road = 'rgba(0, 0, 0, 0.30)'; s.grid = 0.22; s.text = true;
        } else if (!dark) {
            s.sky = ['#071d14', '#1b5038']; s.ground = ['#0c2419', '#06150e'];
            s.city = 'rgba(3, 14, 9, 0.85)'; s.road = 'rgba(0, 0, 0, 0.35)'; s.grid = 0.22; s.text = true;
        } else if (p === 'day') {
            s.sky = ['#04140d', '#0f4430']; s.ground = ['#0a2219', '#050f0a'];
            s.city = 'rgba(2, 10, 6, 0.85)'; s.road = 'rgba(0, 0, 0, 0.35)'; s.grid = 0.2; s.text = true;
        } else if (p === 'dusk') {
            s.sky = ['#04100b', '#6b4512']; s.ground = ['#0b1d15', '#040c08'];
            s.city = 'rgba(2, 8, 5, 0.9)'; s.road = 'rgba(0, 0, 0, 0.4)'; s.grid = 0.2; s.text = true;
        } else {
            s.sky = ['#020806', '#0b2a1c']; s.ground = ['#06150e', '#020604'];
            s.city = 'rgba(1, 5, 3, 0.95)'; s.road = 'rgba(0, 0, 0, 0.45)'; s.grid = 0.2; s.text = true;
        }
        return s;
    }

    function rgba(c, a) { return 'rgba(' + c + ',' + Math.max(0, Math.min(1, a)).toFixed(3) + ')'; }

    /* ---------- Projection ---------- */
    function P(X, z) { return [vpX + X * F / z, horizon + CAM * F / z]; }
    var LANES = 8, LANE_W = 0.5;
    function laneX(i) { return -RW + LANE_W / 2 + i * LANE_W; }  // lanes 0..7, left to right
    function laneW() { return LANE_W; }

    function plate() {
        var L = 'ABCDEFGHJKLMNPQRSTVW';
        return 'B' + L[Math.floor(Math.random() * L.length)] + L[Math.floor(Math.random() * L.length)] + ' ' + (1000 + Math.floor(Math.random() * 9000));
    }

    function makeVehicle(lane, z, gold) {
        var away = lane < LANES / 2;                    // keep left: left lanes go away, right lanes come towards you
        return {
            lane: lane, z: z, away: away,
            speed: away ? BASE_SPEED * (1.03 + Math.random() * 0.22) : BASE_SPEED * (0.35 + Math.random() * 0.35),
            kind: kinds[Math.floor(Math.random() * kinds.length)],
            gold: gold || Math.random() < 0.25, plate: plate(), born: gold ? 1 : 0
        };
    }

    /* ---------- Layout ---------- */
    function resize() {
        w = window.innerWidth;
        h = window.innerHeight;
        canvas.width = Math.floor(w * dpr);
        canvas.height = Math.floor(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        stars = [];
        var n = Math.min(140, Math.floor((w * h) / 9000));
        for (var i = 0; i < n; i++) {
            stars.push({ x: Math.random(), y: Math.random() * 0.9, r: 0.4 + Math.random() * 1.2,
                         speed: 0.6 + Math.random() * 2, seed: Math.random() * 10, gold: Math.random() < 0.25 });
        }

        // skyline in fractions of the width; one dome with two minarets
        skyline = [];
        var x = -0.1;
        while (x < 1.1) {
            var bw = 0.015 + Math.random() * 0.04;
            skyline.push({ x: x, w: bw, h: 0.018 + Math.random() * 0.075, wins: [] });
            x += bw + Math.random() * 0.006;
        }
        skyline.forEach(function (b) {
            for (var k = 0; k < 6; k++) {
                if (Math.random() < 0.55) { b.wins.push([Math.random(), Math.random() * 0.85 + 0.08]); }
            }
        });

        if (!vehicles.length) {
            for (var v = 0; v < 26; v++) {
                vehicles.push(makeVehicle(v % LANES, ZNEAR + 0.8 + Math.pow(Math.random(), 1.8) * (FAR - 8), false));
            }
        }
        camera();
    }

    function camera() {
        horizon = h * (0.40 + (steer.y - 0.5) * 0.06);
        vpX = w * (0.5 + (steer.x - 0.5) * 0.16);
        F = (h - horizon) * ZNEAR;
        RW = LANES * LANE_W / 2;
    }

    /* ---------- Drawing ---------- */
    function drawSky(s, t) {
        var g = ctx.createLinearGradient(0, 0, 0, horizon);
        g.addColorStop(0, s.sky[0]);
        g.addColorStop(1, s.sky[1]);
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, w, horizon + 1);

        if (phase !== 'day' || isDark()) {
            var starA = s.night ? 1 : 0.45;
            for (var i = 0; i < stars.length; i++) {
                var st = stars[i], sy = st.y * horizon;
                var tw = reduced ? 0.7 : 0.45 + 0.55 * Math.sin(t * st.speed + st.seed);
                ctx.fillStyle = rgba(st.gold ? s.gold : '255, 255, 255', tw * 0.75 * starA * (1 - sy / horizon * 0.6));
                ctx.beginPath(); ctx.arc(st.x * w, sy, st.r, 0, Math.PI * 2); ctx.fill();
            }
        }

        // sun / moon, with a little parallax
        var bx = w * 0.8 - (vpX - w / 2) * 0.15;
        if (phase === 'day' && !isDark()) {
            var sun = ctx.createRadialGradient(bx, horizon * 0.35, 0, bx, horizon * 0.35, horizon * 0.9);
            sun.addColorStop(0, 'rgba(255, 240, 190, 0.9)');
            sun.addColorStop(0.08, 'rgba(255, 226, 150, 0.55)');
            sun.addColorStop(1, 'rgba(255, 226, 150, 0)');
            ctx.fillStyle = sun;
            ctx.fillRect(0, 0, w, horizon);
        } else if (phase === 'dusk') {
            var sy2 = horizon - 10;
            var glow = ctx.createRadialGradient(bx, sy2, 0, bx, sy2, w * 0.45);
            glow.addColorStop(0, rgba('255, 190, 90', 0.75));
            glow.addColorStop(0.1, rgba('240, 150, 60', 0.4));
            glow.addColorStop(1, rgba('240, 150, 60', 0));
            ctx.fillStyle = glow;
            ctx.fillRect(0, 0, w, horizon);
        } else {
            var my = horizon * 0.3;
            var moon = ctx.createRadialGradient(bx, my, 0, bx, my, 110);
            moon.addColorStop(0, rgba('255, 236, 180', 0.28));
            moon.addColorStop(1, rgba('255, 236, 180', 0));
            ctx.fillStyle = moon;
            ctx.fillRect(bx - 110, my - 110, 220, 220);
            ctx.fillStyle = 'rgba(255, 240, 200, 0.92)';
            ctx.beginPath(); ctx.arc(bx, my, 16, 0, Math.PI * 2); ctx.fill();
            ctx.fillStyle = s.sky[0];                       // crescent
            ctx.beginPath(); ctx.arc(bx + 7, my - 4, 14, 0, Math.PI * 2); ctx.fill();
        }
    }

    function drawSkyline(s) {
        var shift = -(vpX - w / 2) * 0.35;
        var base = horizon + 1;
        ctx.fillStyle = s.city;
        skyline.forEach(function (b) {
            var bx = b.x * w + shift, bw = b.w * w, bh = b.h * h;
            ctx.fillRect(bx, base - bh, bw, bh);
        });
        // dome and minarets, near the centre-left
        var cx = w * 0.3 + shift, r = Math.max(26, h * 0.045);
        ctx.beginPath();
        ctx.moveTo(cx - r * 1.2, base);
        ctx.lineTo(cx - r * 1.2, base - r * 0.9);
        ctx.lineTo(cx + r * 1.2, base - r * 0.9);
        ctx.lineTo(cx + r * 1.2, base);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(cx, base - r * 0.9, r, Math.PI, 0);
        ctx.fill();
        ctx.fillRect(cx - 1.5, base - r * 2.25, 3, r * 0.4);
        [-1, 1].forEach(function (side) {
            var mx = cx + side * r * 1.9;
            ctx.fillRect(mx - r * 0.13, base - r * 2.6, r * 0.26, r * 2.6);
            ctx.beginPath();
            ctx.moveTo(mx - r * 0.2, base - r * 2.6); ctx.lineTo(mx, base - r * 3.1); ctx.lineTo(mx + r * 0.2, base - r * 2.6);
            ctx.fill();
        });
        if (s.lights) {
            skyline.forEach(function (b, i) {
                var bx = b.x * w + shift, bw = b.w * w, bh = b.h * h;
                b.wins.forEach(function (wn, k) {
                    if (!s.night && (i + k) % 3) { return; }
                    ctx.fillStyle = rgba(s.gold, 0.55);
                    ctx.fillRect(bx + wn[0] * (bw - 3), base - bh + wn[1] * (bh - 3), 2, 2);
                });
            });
            ctx.fillStyle = rgba(s.gold, 0.8);
            ctx.beginPath(); ctx.arc(cx, base - r * 2.3, 2.2, 0, Math.PI * 2); ctx.fill();
        }
        // horizon haze
        var haze = ctx.createLinearGradient(0, horizon - 30, 0, horizon + 20);
        haze.addColorStop(0, rgba(s.lights ? s.gold : '255, 255, 255', 0));
        haze.addColorStop(0.6, rgba(s.lights ? s.gold : '255, 255, 255', s.lights ? 0.12 : 0.35));
        haze.addColorStop(1, rgba(s.lights ? s.gold : '255, 255, 255', 0));
        ctx.fillStyle = haze;
        ctx.fillRect(0, horizon - 30, w, 50);
    }

    function drawGround(s) {
        var g = ctx.createLinearGradient(0, horizon, 0, h);
        g.addColorStop(0, s.ground[0]);
        g.addColorStop(1, s.ground[1]);
        ctx.fillStyle = g;
        ctx.fillRect(0, horizon, w, h - horizon);

        // grid: lines to the vanishing point and cross lines that scroll
        ctx.lineWidth = 1;
        for (var k = 1; k <= 20; k++) {
            [-1, 1].forEach(function (side) {
                var X = side * RW * (1 + k * 0.3);
                var a = P(X, ZNEAR * 0.6), b = P(X, FAR);
                var gr = ctx.createLinearGradient(0, a[1], 0, b[1]);
                gr.addColorStop(0, rgba(s.green, s.grid));
                gr.addColorStop(1, rgba(s.green, 0));
                ctx.strokeStyle = gr;
                ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.stroke();
            });
        }
        var step = 4, off = travel % step;
        for (var z = step - off + 0.5; z < FAR; z += step) {
            var y = P(0, z)[1];
            ctx.strokeStyle = rgba(s.green, s.grid * (1 - z / FAR));
            ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(w, y); ctx.stroke();
        }
    }

    function drawRoad(s) {
        var a = P(-RW, 0.6), b = P(RW, 0.6), c = P(RW, FAR), d = P(-RW, FAR);
        ctx.fillStyle = s.road;
        ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(c[0], c[1]); ctx.lineTo(d[0], d[1]); ctx.closePath(); ctx.fill();

        // edges (flash red / gold on a notice)
        var edgeCol = flash ? flash.col : s.gold;
        var edgeA = flash ? 0.5 + 0.5 * Math.min(1, flash.life / 30) : (s.lights ? 0.85 : 0.6);
        [-RW, RW].forEach(function (X) {
            var p1 = P(X, 0.6), p2 = P(X, FAR);
            var gr = ctx.createLinearGradient(0, p1[1], 0, p2[1]);
            gr.addColorStop(0, rgba(edgeCol, edgeA));
            gr.addColorStop(1, rgba(edgeCol, 0.05));
            ctx.strokeStyle = gr;
            ctx.lineWidth = 6; ctx.globalAlpha = 0.25;
            ctx.beginPath(); ctx.moveTo(p1[0], p1[1]); ctx.lineTo(p2[0], p2[1]); ctx.stroke();
            ctx.lineWidth = 2; ctx.globalAlpha = 1;
            ctx.beginPath(); ctx.moveTo(p1[0], p1[1]); ctx.lineTo(p2[0], p2[1]); ctx.stroke();
        });

        // centre: double solid gold line
        [-0.03, 0.03].forEach(function (dx) {
            var p1 = P(dx, 0.6), p2 = P(dx, FAR);
            var gr = ctx.createLinearGradient(0, p1[1], 0, p2[1]);
            gr.addColorStop(0, rgba(s.gold, 0.8));
            gr.addColorStop(1, rgba(s.gold, 0.05));
            ctx.strokeStyle = gr;
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.moveTo(p1[0], p1[1]); ctx.lineTo(p2[0], p2[1]); ctx.stroke();
        });

        // lane dashes (scroll towards the viewer)
        var step = 3, len = 1.3, off = travel % step;
        ctx.fillStyle = rgba(s.lights ? '255, 255, 255' : s.green, s.lights ? 0.7 : 0.5);
        [1, 2, 3, 5, 6, 7].forEach(function (li) {
            var X = -RW + li * LANE_W, half = 0.012;
            for (var z = 0.6 + step - off; z < FAR; z += step) {
                var z2 = z + len;
                var q1 = P(X - half, z), q2 = P(X + half, z), q3 = P(X + half, z2), q4 = P(X - half, z2);
                ctx.globalAlpha = 1 - z / FAR;
                ctx.beginPath(); ctx.moveTo(q1[0], q1[1]); ctx.lineTo(q2[0], q2[1]); ctx.lineTo(q3[0], q3[1]); ctx.lineTo(q4[0], q4[1]); ctx.closePath(); ctx.fill();
            }
        });
        ctx.globalAlpha = 1;
    }

    function drawLamps(s) {
        var step = 6, off = travel % step, LH = 1.1;
        var zs = [];
        for (var zz = step - off; zz < FAR; zz += step) { if (zz > 2.4) { zs.push(zz); } }
        zs.reverse().forEach(function (z) {
            [-1, 1].forEach(function (side) {
                var X = side * (RW + 0.25);
                var base = P(X, z), sc = F / z;
                var topY = base[1] - LH * sc;
                var armX = base[0] - side * 0.3 * sc;
                var a = Math.min(1, (FAR - z) / 20);
                ctx.strokeStyle = rgba(s.lights ? '20, 40, 30' : s.green, (s.lights ? 0.9 : 0.35) * a);
                if (!s.lights && isDark()) { ctx.strokeStyle = rgba(s.green, 0.4 * a); }
                ctx.lineWidth = Math.max(1, 0.04 * sc);
                ctx.beginPath(); ctx.moveTo(base[0], base[1]); ctx.lineTo(base[0], topY); ctx.lineTo(armX, topY); ctx.stroke();
                if (s.lights) {
                    var r = Math.max(2, 0.22 * sc);
                    var gl = ctx.createRadialGradient(armX, topY, 0, armX, topY, r * 3);
                    gl.addColorStop(0, rgba(s.gold, 0.55 * a));
                    gl.addColorStop(1, rgba(s.gold, 0));
                    ctx.fillStyle = gl;
                    ctx.fillRect(armX - r * 3, topY - r * 3, r * 6, r * 6);
                    // pool of light on the road
                    var pool = P(X - side * 0.55, z);
                    ctx.fillStyle = rgba(s.gold, 0.07 * a);
                    ctx.beginPath(); ctx.ellipse(pool[0], pool[1], 0.4 * sc, 0.08 * sc, 0, 0, Math.PI * 2); ctx.fill();
                }
                ctx.fillStyle = rgba(s.gold, (s.lights ? 1 : 0.5) * a);
                ctx.beginPath(); ctx.arc(armX, topY, Math.max(1.2, 0.05 * sc), 0, Math.PI * 2); ctx.fill();
            });
        });
    }

    function vehicleRect(v) {
        var lw = laneW(), dm = dims[v.kind];
        var bw = dm[0] * lw, bh = dm[1] * lw;
        var g = P(laneX(v.lane), v.z), sc = F / v.z;
        return { x: g[0] - bw * sc / 2, y: g[1] - bh * sc, w: bw * sc, h: bh * sc, sc: sc, gx: g[0], gy: g[1] };
    }

    function drawVehicle(v, s, hover) {
        var r = vehicleRect(v);
        if (r.y > h || r.x > w + 50 || r.x + r.w < -50) { return; }
        var fade = Math.min(1, (FAR - v.z) / 18) * Math.min(1, v.z / 1.2);
        var col = v.gold ? s.gold : s.green;
        var base = isDark() || s.lights ? 0.85 : 0.75;
        ctx.save();
        ctx.globalAlpha = fade;

        // headlight beams on the road for oncoming traffic
        if (s.lights && !v.away) {
            var b1 = P(laneX(v.lane) - laneW() * 0.3, v.z), b2 = P(laneX(v.lane) + laneW() * 0.3, v.z);
            var bz = Math.max(0.8, v.z - 1.1);
            var b3 = P(laneX(v.lane) + laneW() * 0.45, bz), b4 = P(laneX(v.lane) - laneW() * 0.45, bz);
            var bg = ctx.createLinearGradient(0, b1[1], 0, b3[1]);
            bg.addColorStop(0, rgba('255, 236, 170', 0.22));
            bg.addColorStop(1, rgba('255, 236, 170', 0));
            ctx.fillStyle = bg;
            ctx.beginPath(); ctx.moveTo(b1[0], b1[1]); ctx.lineTo(b2[0], b2[1]); ctx.lineTo(b3[0], b3[1]); ctx.lineTo(b4[0], b4[1]); ctx.closePath(); ctx.fill();
        }

        // shadow
        ctx.fillStyle = 'rgba(0, 0, 0, 0.18)';
        ctx.beginPath(); ctx.ellipse(r.gx, r.gy, r.w * 0.6, r.h * 0.08 + 1, 0, 0, Math.PI * 2); ctx.fill();

        // body
        var rad = Math.min(r.w, r.h) * 0.18;
        ctx.fillStyle = rgba(col, base);
        ctx.beginPath(); ctx.roundRect(r.x, r.y, r.w, r.h * 0.92, rad); ctx.fill();
        if (v.kind === 'lorry') {                      // cargo box above the cab line
            ctx.fillStyle = rgba(col, base * 0.75);
            ctx.fillRect(r.x - r.w * 0.04, r.y, r.w * 1.08, r.h * 0.45);
        }
        // window band
        ctx.fillStyle = s.lights ? 'rgba(255, 236, 170, 0.25)' : 'rgba(255, 255, 255, 0.45)';
        var wy = v.kind === 'lorry' ? r.y + r.h * 0.5 : r.y + r.h * 0.14;
        var wh = v.kind === 'bus' ? r.h * 0.38 : r.h * 0.3;
        ctx.beginPath(); ctx.roundRect(r.x + r.w * 0.1, wy, r.w * 0.8, wh, rad * 0.6); ctx.fill();
        // wheels
        ctx.fillStyle = 'rgba(0, 0, 0, 0.55)';
        ctx.fillRect(r.x + r.w * 0.06, r.y + r.h * 0.86, r.w * 0.16, r.h * 0.14);
        ctx.fillRect(r.x + r.w * 0.78, r.y + r.h * 0.86, r.w * 0.16, r.h * 0.14);

        // lights: tail lights going away, headlights coming towards you
        var ly = r.y + r.h * 0.68, lr = Math.max(1.2, r.w * 0.07);
        var lc = v.away ? s.red : '255, 240, 190';
        var la = v.away ? (s.lights ? 1 : 0.7) : (s.lights ? 1 : 0.5);
        [r.x + r.w * 0.16, r.x + r.w * 0.84].forEach(function (lx) {
            if (s.lights) {
                var gl = ctx.createRadialGradient(lx, ly, 0, lx, ly, lr * 5);
                gl.addColorStop(0, rgba(lc, 0.6));
                gl.addColorStop(1, rgba(lc, 0));
                ctx.fillStyle = gl;
                ctx.fillRect(lx - lr * 5, ly - lr * 5, lr * 10, lr * 10);
            }
            ctx.fillStyle = rgba(lc, la);
            ctx.beginPath(); ctx.arc(lx, ly, lr, 0, Math.PI * 2); ctx.fill();
        });
        // plate
        if (r.w > 26) {
            ctx.fillStyle = 'rgba(0, 0, 0, 0.7)';
            ctx.fillRect(r.gx - r.w * 0.16, r.y + r.h * 0.74, r.w * 0.32, r.h * 0.1);
        }
        // a new (clicked) vehicle shines for a moment
        if (v.born > 0) {
            ctx.strokeStyle = rgba(s.gold, v.born);
            ctx.lineWidth = 2;
            ctx.beginPath(); ctx.roundRect(r.x - 4, r.y - 4, r.w + 8, r.h + 8, rad + 3); ctx.stroke();
        }
        if (hover) {
            ctx.strokeStyle = rgba(s.gold, 0.9);
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.roundRect(r.x - 3, r.y - 3, r.w + 6, r.h + 6, rad + 2); ctx.stroke();
        }
        ctx.restore();
    }

    function drawLabel(v, s) {
        var r = vehicleRect(v);
        var label = kindLabel[v.kind] + ' · ' + v.plate + (v.away ? '  ↑' : '  ↓');
        ctx.save();
        ctx.font = '600 12px "IBM Plex Sans", system-ui, sans-serif';
        var tw = ctx.measureText(label).width, bx = r.gx - tw / 2 - 10, by = r.y - 32;
        ctx.fillStyle = 'rgba(7, 48, 31, 0.92)';
        ctx.beginPath(); ctx.roundRect(bx, by, tw + 20, 24, 12); ctx.fill();
        ctx.strokeStyle = rgba(s.gold, 0.9); ctx.lineWidth = 1;
        ctx.stroke();
        ctx.fillStyle = '#ffffff';
        ctx.fillText(label, bx + 10, by + 16);
        ctx.restore();
    }

    function drawWarp(s) {
        if (warp < 0.05) { return; }
        ctx.save();
        ctx.lineCap = 'round';
        for (var i = 0; i < 70; i++) {
            var ang = (i * 137.5) * Math.PI / 180, len = (0.2 + ((i * 53) % 100) / 100) * warp;
            var r0 = 40 + ((travel * 40 + i * 37) % Math.max(w, h));
            var x0 = vpX + Math.cos(ang) * r0, y0 = horizon + Math.sin(ang) * r0 * 0.6;
            var x1 = vpX + Math.cos(ang) * (r0 + 160 * len), y1 = horizon + Math.sin(ang) * (r0 + 160 * len) * 0.6;
            ctx.strokeStyle = rgba(i % 3 ? s.mint : s.gold, 0.6 * warp);
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.moveTo(x0, y0); ctx.lineTo(x1, y1); ctx.stroke();
        }
        ctx.restore();
    }

    /* ---------- Frame ---------- */
    function hovered() {
        if (!pointer.active) { return null; }
        var best = null;
        vehicles.forEach(function (v) {
            if (v.z < ZNEAR * 0.7 || v.z > FAR - 5) { return; }
            var r = vehicleRect(v);
            if (pointer.x >= r.x - 6 && pointer.x <= r.x + r.w + 6 && pointer.y >= r.y - 6 && pointer.y <= r.y + r.h + 6) {
                if (!best || v.z < best.z) { best = v; }
            }
        });
        return best;
    }

    function update() {
        steer.x += (steerTarget.x - steer.x) * 0.04;
        steer.y += (steerTarget.y - steer.y) * 0.04;
        camera();
        var cam = BASE_SPEED * (1 + rush * 0.8 + warp * 16);
        travel += cam;
        vehicles.forEach(function (v) {
            // relative to the camera: away = own speed minus camera speed, towards = both added
            v.z = v.z + (v.away ? (v.speed * (1 + warp * 6) - cam) : -(v.speed + cam));
            if (v.born > 0) { v.born -= 0.015; }
            if (v.z < 0.55) {                     // passed the camera
                if (v.away) { v.z = 0.6; } else { Object.assign(v, makeVehicle(v.lane, FAR - Math.random() * 5, false)); }
            }
            if (v.z > FAR) {
                Object.assign(v, makeVehicle(v.lane, v.away ? ZNEAR * 0.8 : FAR - 1, false));
                if (v.away) { v.z = 0.6; }
            }
        });
        // keep a little space between vehicles in a lane
        for (var lane = 0; lane < LANES; lane++) {
            var inLane = vehicles.filter(function (v) { return v.lane === lane; }).sort(function (a, b) { return a.z - b.z; });
            for (var i = 1; i < inLane.length; i++) {
                if (inLane[i].z - inLane[i - 1].z < 2.5) { inLane[i].z = inLane[i - 1].z + 2.5; }
            }
        }
        rush *= 0.985;
        if (flash) { flash.life--; if (flash.life <= 0) { flash = null; } }
        privacy += (privacyTarget - privacy) * 0.08;
        if (spot) { spot.style.opacity = (1 - privacy * 0.75).toFixed(3); }
    }

    function draw() {
        var s = scene(), t = performance.now() / 1000;
        ctx.clearRect(0, 0, w, h);
        drawSky(s, t);
        drawSkyline(s);
        drawGround(s);
        drawRoad(s);
        drawLamps(s);
        var hv = hovered();
        vehicles.slice().sort(function (a, b) { return b.z - a.z; }).forEach(function (v) { drawVehicle(v, s, v === hv); });
        drawWarp(s);
        if (hv) { drawLabel(hv, s); }
        document.body.style.cursor = hv ? 'help' : '';
    }

    function frame() {
        if (!running) { return; }
        update();
        draw();
        requestAnimationFrame(frame);
    }
    function start() { if (running || reduced) { return; } running = true; requestAnimationFrame(frame); }
    function stop() { running = false; }

    /* ---------- Input ---------- */
    window.addEventListener('pointermove', function (e) {
        pointer.x = e.clientX; pointer.y = e.clientY; pointer.active = true;
        steerTarget.x = e.clientX / Math.max(1, w);
        steerTarget.y = e.clientY / Math.max(1, h);
        if (spot) {
            spot.style.setProperty('--mx', e.clientX + 'px');
            spot.style.setProperty('--my', e.clientY + 'px');
        }
        if (reduced) { camera(); steer.x = steerTarget.x; steer.y = steerTarget.y; draw(); }
    }, { passive: true });
    document.addEventListener('pointerleave', function () { pointer.active = false; steerTarget.x = 0.5; steerTarget.y = 0.5; });

    // Click / tap on the road: put a gold UIS vehicle there
    window.addEventListener('click', function (e) {
        if (e.target.closest('a, button, input, select, textarea, label, form, main > div')) { return; }
        if (e.clientY <= horizon + 2) { return; }
        var z = CAM * F / (e.clientY - horizon);
        var X = (e.clientX - vpX) * z / F;
        if (Math.abs(X) > RW || z > FAR - 4) { return; }
        z = Math.max(2.2, z);
        var lane = Math.max(0, Math.min(LANES - 1, Math.floor((X + RW) / LANE_W)));
        var v = makeVehicle(lane, z, true);
        vehicles.push(v);
        if (vehicles.length > 34) {
            var idx = vehicles.findIndex(function (o) { return !o.gold && o !== v; });
            vehicles.splice(idx >= 0 ? idx : 0, 1);
        }
        if (reduced) { draw(); }
    });

    document.addEventListener('input', function (e) {
        if (e.target.matches('input')) { rush = Math.min(1, rush + 0.1); }
    });
    document.addEventListener('focusin', function (e) {
        privacyTarget = e.target.matches('input[type=password]') ? 1 : 0;
        if (reduced && spot) { spot.style.opacity = privacyTarget ? '0.25' : '1'; }
    });
    document.addEventListener('focusout', function () { privacyTarget = 0; if (reduced && spot) { spot.style.opacity = '1'; } });
    document.addEventListener('submit', function (e) {
        setTimeout(function () {
            if (e.defaultPrevented || reduced) { return; }
            var go = function () { warp = Math.min(1, warp + 0.05); if (warp < 1 && running) { requestAnimationFrame(go); } };
            go();
        }, 0);
    });

    // Notice on the page: red edges for an error, gold for success
    if (document.querySelector('main .alert-error')) { flash = { col: '239, 68, 68', life: 120 }; }
    else if (document.querySelector('main .alert-success')) { flash = { col: '230, 180, 40', life: 120 }; }

    document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });
    if (motionQuery && motionQuery.addEventListener) {
        motionQuery.addEventListener('change', function (e) {
            reduced = e.matches;
            if (reduced) { stop(); draw(); } else { start(); }
        });
    }
    new MutationObserver(function () { if (reduced) { draw(); } })
        .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    resize();
    window.addEventListener('resize', function () { resize(); if (reduced) { draw(); } });
    if (reduced) { flash = null; draw(); } else { start(); }
})();
