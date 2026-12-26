// Small 3D touches for the dashboards, built with Three.js (only the parts used are bundled).
// Build:  npx esbuild assets/js/src/scene3d.js --bundle --minify --format=iife --outfile=assets/js/vendor/uis-3d.js
// 1) [data-donut3d]  a thick ring split by status, tilted, that you can nudge with the pointer.
// 2) [data-band3d]   slow floating eight-point stars behind the green header band.
// Nothing runs with "reduce motion" or without WebGL: the plain SVG chart / flat band stay as they are.
import {
    WebGLRenderer, Scene, PerspectiveCamera, AmbientLight, DirectionalLight, Group, Mesh, MeshStandardMaterial, MeshBasicMaterial,
    Shape, Path, ExtrudeGeometry, Color, Vector3
} from 'three';

(function () {
    'use strict';
    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (calm) { return; }
    var gl = (function () { try { var c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')); } catch (e) { return false; } })();
    if (!gl) { return; }

    var live = [];                                   // every running scene: { renderer, tick(t), el }
    function ease(x) { return 1 - Math.pow(1 - x, 3); }
    function cssColor(name) {     // a theme colour such as 'primary', read from the CSS variable so light and dark both work
        var p = document.createElement('span'); p.style.color = 'var(--color-' + name + ')'; document.body.appendChild(p);
        var c = getComputedStyle(p).color; document.body.removeChild(p); return new Color(c);
    }
    function size(el) { var r = el.getBoundingClientRect(); return [Math.max(1, Math.round(r.width)), Math.max(1, Math.round(r.height))]; }
    function makeRenderer(canvas) {
        var r = new WebGLRenderer({ canvas: canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
        r.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        return r;
    }

    // ---------------------------------------------------------------- 1) the donut
    function arcSegment(r0, r1, a0, a1) {
        var s = new Shape();
        s.absarc(0, 0, r1, a0, a1, false);
        s.lineTo(Math.cos(a1) * r0, Math.sin(a1) * r0);
        s.absarc(0, 0, r0, a1, a0, true);
        s.closePath();
        return s;
    }
    function donut(box) {
        var data = JSON.parse(box.getAttribute('data-donut3d'));
        var total = data.reduce(function (n, d) { return n + d.value; }, 0);
        var canvas = document.createElement('canvas');
        canvas.className = 'donut3d-canvas'; canvas.setAttribute('aria-hidden', 'true');
        box.appendChild(canvas);
        var renderer = makeRenderer(canvas), scene = new Scene(), camera = new PerspectiveCamera(32, 1, 0.1, 50);
        camera.position.set(0, 0, 9.8);
        scene.add(new AmbientLight(0xffffff, 1.15));
        var sun = new DirectionalLight(0xffffff, 2.2); sun.position.set(-3, 5, 7); scene.add(sun);
        var group = new Group(); scene.add(group);
        var parts = [], a = 0, gap = total > 0 && data.filter(function (d) { return d.value > 0; }).length > 1 ? 0.07 : 0;
        data.forEach(function (d) {
            if (d.value <= 0) { return; }
            var span = Math.PI * 2 * d.value / total;
            var geo = new ExtrudeGeometry(arcSegment(1.55, 2.4, a + gap / 2, a + span - gap / 2), { depth: 0.6, bevelEnabled: true, bevelSize: 0.05, bevelThickness: 0.05, bevelSegments: 3, curveSegments: 40 });
            geo.translate(0, 0, -0.27);
            var m = new Mesh(geo, new MeshStandardMaterial({ color: cssColor(d.tone), roughness: 0.45, metalness: 0.05 }));
            m.userData.tone = d.tone; m.scale.setScalar(0.001);
            group.add(m); parts.push(m); a += span;
        });
        var tilt = { x: -0.5, y: 0 }, want = { x: -0.5, y: 0 }, start = null;
        box.addEventListener('pointermove', function (e) {
            var r = box.getBoundingClientRect();
            want.x = -0.5 + ((e.clientY - r.top) / r.height - 0.5) * 0.7; want.y = ((e.clientX - r.left) / r.width - 0.5) * 0.9;
        });
        box.addEventListener('pointerleave', function () { want.x = -0.5; want.y = 0; });
        function fit() { var s = size(box); renderer.setSize(s[0], s[1], false); camera.aspect = s[0] / s[1]; camera.updateProjectionMatrix(); }
        fit(); if (window.ResizeObserver) { new ResizeObserver(fit).observe(box); }
        document.addEventListener('uis-theme', function () { parts.forEach(function (m) { m.material.color = cssColor(m.userData.tone); }); });
        box.classList.add('is-3d');
        live.push({ el: box, tick: function (t) {
            if (start === null) { start = t; }
            var k = (t - start) / 1000;
            parts.forEach(function (m, i) { m.scale.setScalar(Math.max(0.001, ease(Math.min(1, Math.max(0, (k - 0.1 - i * 0.14) / 0.7))))); });
            tilt.x += (want.x - tilt.x) * 0.08; tilt.y += (want.y - tilt.y) * 0.08;
            group.rotation.x = tilt.x; group.rotation.z = Math.sin(k * 0.5) * 0.12 + tilt.y * 0.6; group.rotation.y = tilt.y * 0.5;
            renderer.render(scene, camera);
        } });
    }

    // ---------------------------------------------------------------- 2) the header band
    function star(size, depth) {
        var s = new Shape(), pts = 16, ro = size, ri = size * 0.72;
        for (var i = 0; i < pts; i++) { var ang = i / pts * Math.PI * 2, r = i % 2 ? ri : ro; var x = Math.cos(ang) * r, y = Math.sin(ang) * r; i ? s.lineTo(x, y) : s.moveTo(x, y); }
        s.closePath();
        var hole = new Path(), q = size * 0.38; for (var j = 0; j < 8; j++) { var an = j / 8 * Math.PI * 2; var px = Math.cos(an) * q, py = Math.sin(an) * q; j ? hole.lineTo(px, py) : hole.moveTo(px, py); } hole.closePath();
        s.holes.push(hole);
        return new ExtrudeGeometry(s, { depth: depth, bevelEnabled: true, bevelSize: size * 0.03, bevelThickness: size * 0.03, bevelSegments: 2 });
    }
    function band(box) {
        var canvas = document.createElement('canvas'); canvas.className = 'band3d-canvas'; canvas.setAttribute('aria-hidden', 'true');
        box.insertBefore(canvas, box.firstChild);
        var renderer = makeRenderer(canvas), scene = new Scene(), camera = new PerspectiveCamera(30, 1, 0.1, 60);
        camera.position.set(0, 0, 14);
        scene.add(new AmbientLight(0xffffff, 2.6));
        var sun = new DirectionalLight(0xfff1c2, 1.6); sun.position.set(-4, 6, 8); scene.add(sun);
        var specs = [[0.58, 2.1, -0.05, 0xf1d98a, 0.6], [0.76, 1.3, 0.22, 0xffffff, 0.38], [0.92, 2.7, -0.28, 0xf1d98a, 0.45], [0.3, 1.5, 0.12, 0xffffff, 0.22]];
        var stars = specs.map(function (sp, i) {
            var m = new Mesh(star(1, 0.35), new MeshStandardMaterial({ color: sp[3], emissive: sp[3], emissiveIntensity: 0.55, roughness: 0.5, metalness: 0.1, transparent: true, opacity: sp[4] }));
            m.scale.setScalar(sp[1]); m.userData = { fx: sp[0], fy: sp[2], sp: 0.18 + i * 0.07, ph: i * 1.7, s: sp[1] };
            scene.add(m); return m;
        });
        var mx = 0, my = 0, w = 1, h = 1, start = null;
        window.addEventListener('pointermove', function (e) { mx = (e.clientX / window.innerWidth - 0.5); my = (e.clientY / window.innerHeight - 0.5); }, { passive: true });
        function fit() {
            var s = size(box); w = s[0]; h = s[1]; renderer.setSize(w, h, false); camera.aspect = w / h; camera.updateProjectionMatrix();
        }
        fit(); if (window.ResizeObserver) { new ResizeObserver(fit).observe(box); }
        live.push({ el: box, tick: function (t) {
            if (start === null) { start = t; }
            var k = (t - start) / 1000, fade = ease(Math.min(1, k / 1.2));
            var halfH = Math.tan(15 * Math.PI / 180) * 14, halfW = halfH * camera.aspect;
            stars.forEach(function (m, i) {
                m.position.set((m.userData.fx - 0.5) * 2 * halfW * 0.98 + mx * 0.6 * (i + 1) * 0.3, m.userData.fy * halfH + Math.sin(k * m.userData.sp * 2 + m.userData.ph) * 0.25 - my * 0.3, -1 - i * 0.4);
                m.rotation.z = k * m.userData.sp * 0.5 + m.userData.ph; m.rotation.x = Math.sin(k * 0.3 + i) * 0.5 + my * 0.5; m.rotation.y = Math.cos(k * 0.25 + i) * 0.6 + mx * 0.7;
                m.material.opacity = specs[i][4] * fade;
            });
            renderer.render(scene, camera);
        } });
    }

    function init() {
        [].forEach.call(document.querySelectorAll('[data-donut3d]'), function (el) { try { donut(el); } catch (e) { console.error('donut3d', e.message) } });
        [].forEach.call(document.querySelectorAll('[data-band3d]'), function (el) { try { band(el); } catch (e) { console.error('band3d', e.message) } });
        if (!live.length) { return; }
        var running = true;
        document.addEventListener('visibilitychange', function () { running = !document.hidden; if (running) { requestAnimationFrame(loop); } });
        function loop(t) {
            if (!running) { return; }
            var vh = window.innerHeight;
            live.forEach(function (s) { var r = s.el.getBoundingClientRect(); if (r.bottom > 0 && r.top < vh) { s.tick(t); } });   // only what is on screen
            requestAnimationFrame(loop);
        }
        requestAnimationFrame(loop);
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
