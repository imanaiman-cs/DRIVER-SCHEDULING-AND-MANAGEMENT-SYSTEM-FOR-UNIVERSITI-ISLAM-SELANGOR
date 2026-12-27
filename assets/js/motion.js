/* =============================================================================
   assets/js/motion.js  –  Interface motion, built on Anime.js (assets/js/vendor/anime.umd.min.js)

   Purely cosmetic and safe to fail: if Anime.js is missing, or the visitor asks
   for reduced motion, nothing here runs and the page looks exactly as before.
   Pop-ups (dialogs, slide-in forms) are never animated here: they keep their own CSS transitions.
   Every animation clears its inline styles at the end, so it never fights CSS hover states.

   Rules this file keeps:
     - quick: the whole page is settled in about 0.6 s, and clicks are never blocked (only opacity and position move)
     - only what is on screen moves; blocks below the fold are left alone
     - final numbers are always the real numbers; a safety timer restores everything after 2 s if anything goes wrong

   What moves:
     - page content        blocks rise and fade in, one after another (first 8 blocks in view)
     - sidebar menu        items slide in once after sign-in (not on every click)
     - KPI numbers         whole numbers roll like an odometer (.dash-kpi-value); other numbers count up. Tiles that need attention pop once
     - page title          the words in the green band rise into place
     - table rows          fade in down the list (first 12 rows in view)
     - score bars          fill from empty (Recommend Driver)
     - progress bars and ring charts (data-draw)  draw themselves once
     - after a successful action  the tick draws itself and the status badges pulse once
     - sign-in / auth      card rises in, crest pops in
   ============================================================================= */
(function () {
    'use strict';

    var A = window.anime;
    if (!A || typeof A.animate !== 'function') { return; }
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }

    var animate = A.animate, stagger = A.stagger;

    function list(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    /** Remove the inline styles Anime.js leaves behind so CSS (hover, focus, themes) is in charge again. */
    function clean(props) {
        return function (self) {
            var targets = self && self.targets ? self.targets : [];
            targets.forEach(function (el) { if (el && el.style) { props.forEach(function (p) { el.style[p] = ''; }); } });
        };
    }

    /* Only things that sit in the normal page flow may be animated. Pop-ups that live inside the page
       (the slide-in forms `.ad-drawer`, <dialog>, role=dialog, anything fixed/hidden) are closed until the user opens them;
       animating them would make them flash on screen while the page loads. */
    var OVERLAY = 'dialog, [role="dialog"], .ad-drawer, .modal, [aria-hidden="true"], [hidden]';
    function inFlow(el) {
        if (!el || el.nodeType !== 1 || el.tagName === 'SCRIPT' || el.tagName === 'STYLE') { return false; }
        if (el.matches(OVERLAY) || el.closest(OVERLAY)) { return false; }
        if (el.querySelector('.ad-drawer.is-open, dialog[open]')) { return false; }   // a pop-up already open (e.g. form errors): do not move its parent
        var cs = window.getComputedStyle(el);
        return cs.display !== 'none' && cs.visibility !== 'hidden' && cs.position !== 'fixed' && cs.position !== 'absolute';
    }

    var touched = [], numbers = [];
    function track(targets) { targets.forEach(function (el) { touched.push(el); }); return targets; }

    /** Only blocks that are on screen right now are animated; the rest stay as they are. */
    function onScreen(el) {
        var r = el.getBoundingClientRect();
        return r.bottom > 0 && r.top < (window.innerHeight || document.documentElement.clientHeight);
    }

    function rise(targets, opts) {
        targets = targets.filter(inFlow);
        if (!targets.length) { return; }
        opts = opts || {};
        animate(track(targets), {
            opacity: [0, 1],
            y: [opts.distance || 12, 0],
            duration: opts.duration || 380,
            delay: stagger(opts.step || 40, { start: opts.start || 0 }),
            ease: 'outCubic',
            onComplete: clean(['opacity', 'transform', 'translate'])
        });
    }

    var restores = [];

    /** Odometer: the digits of a whole number roll into place. The real text is put back at the end. */
    function roll(node, from, to, delay, onDone) {
        var parent = node.parentNode, el = parent;
        var finalText = node.nodeValue, txt = String(to), start = String(from).padStart(txt.length, '0').slice(-txt.length);
        var lh = parseFloat(window.getComputedStyle(el).lineHeight) || 40;
        var wrap = document.createElement('span'), sr = document.createElement('span'), stacks = [];
        wrap.setAttribute('aria-hidden', 'true'); wrap.style.cssText = 'display:inline-flex;flex-wrap:nowrap;vertical-align:bottom';
        sr.className = 'sr-only'; sr.textContent = txt;
        for (var i = 0; i < txt.length; i++) {
            var col = document.createElement('span'), st = document.createElement('span');
            col.style.cssText = 'display:block;height:' + lh + 'px;overflow:hidden';
            st.style.cssText = 'display:flex;flex-direction:column';
            for (var d = 0; d < 10; d++) { var cell = document.createElement('span'); cell.textContent = d; cell.style.cssText = 'display:block;height:' + lh + 'px;line-height:' + lh + 'px'; st.appendChild(cell); }
            st.style.transform = 'translateY(' + (-(+start[i]) * lh) + 'px)';
            col.appendChild(st); wrap.appendChild(col); stacks.push(st);
        }
        parent.insertBefore(wrap, node); parent.insertBefore(sr, node); node.nodeValue = '';
        var done = false;
        function restore() { if (done) { return; } done = true; wrap.remove(); sr.remove(); node.nodeValue = finalText; if (onDone) { onDone(); } }
        restores.push(restore);
        stacks.forEach(function (st, i) {
            animate(st, {
                translateY: [-(+start[i]) * lh, -(+txt[i]) * lh], duration: 700 + i * 90, delay: (delay || 0) + i * 40, ease: 'outExpo',
                onComplete: i === stacks.length - 1 ? restore : undefined
            });
        });
        return restore;
    }

    /** Title: the words rise out of a line, one after another. The original text is put back at the end. */
    function revealWords(h) {
        var walker = document.createTreeWalker(h, NodeFilter.SHOW_TEXT), nodes = [], n;
        while ((n = walker.nextNode())) { if (n.nodeValue.trim()) { nodes.push(n); } }
        var inners = [], swaps = [];
        nodes.forEach(function (node) {
            var box = document.createElement('span');
            node.nodeValue.split(/(\s+)/).forEach(function (part) {
                if (!part) { return; }
                if (/^\s+$/.test(part)) { box.appendChild(document.createTextNode(part)); return; }
                var outer = document.createElement('span'), inner = document.createElement('span');
                outer.style.cssText = 'display:inline-block;overflow:hidden;vertical-align:bottom;padding-bottom:.14em;margin-bottom:-.14em';
                inner.style.cssText = 'display:inline-block'; inner.textContent = part;
                outer.appendChild(inner); box.appendChild(outer); inners.push(inner);
            });
            node.parentNode.replaceChild(box, node); swaps.push([box, node]);
        });
        function restore() { swaps.forEach(function (p) { if (p[0].parentNode) { p[0].parentNode.replaceChild(p[1], p[0]); } }); swaps = []; }
        restores.push(restore);
        if (!inners.length) { return; }
        animate(inners, { y: ['105%', '0%'], duration: 600, delay: stagger(70, { start: 120 }), ease: 'outCubic', onComplete: restore });
    }

    /** A tile that needs attention pops once after its number has rolled. */
    function pop(tile, delay) { if (tile) { animate(track([tile]), { scale: [1, 1.04, 1], duration: 520, delay: delay || 0, ease: 'outBack(2)', onComplete: clean(['transform', 'scale']) }); } }

    /** For pages that change a number without reloading: UIS.motion.updateNumber(el, 5) rolls it and pops its tile. */
    function updateNumber(el, to) {
        var node = null;
        for (var c = el.firstChild; c; c = c.nextSibling) { if (c.nodeType === 3 && /^\s*\d{1,6}\s*$/.test(c.nodeValue)) { node = c; break; } }
        var from = node ? parseInt(node.nodeValue, 10) : 0;
        if (!node) { el.textContent = String(to); return; }
        node.nodeValue = String(to);
        if (from === to) { return; }
        roll(node, from, to, 0, function () { pop(el.closest('.dash-kpi'), 0); });
    }

    function ready(fn) {
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', fn); } else { fn(); }
    }

    ready(function () {
        // ----- Auth pages: the next sign-in replays the sidebar entrance ----------------------
        var authCard = document.querySelector('body.login-bg main > div');
        if (authCard) {
            try { sessionStorage.removeItem('uisMotionNav'); } catch (e) {}
            animate(track([authCard]), { opacity: [0, 1], y: [20, 0], scale: [0.98, 1], duration: 520, ease: 'outCubic', onComplete: clean(['opacity', 'transform', 'translate', 'scale']) });
            var crest = authCard.querySelector('span.rounded-full');
            if (crest) { animate(track([crest]), { scale: [0.6, 1], opacity: [0, 1], duration: 560, delay: 160, ease: 'outBack(1.8)', onComplete: clean(['opacity', 'transform', 'scale']) }); }
        }

        // ----- Page content: blocks rise in, one after another -----------------------------------
        var main = document.getElementById('mainContent');
        if (main) {
            rise(Array.prototype.slice.call(main.children).filter(inFlow).filter(onScreen).slice(0, 8), { step: 40, duration: 380 });
        }

        // ----- Page title: the words rise into place ---------------------------------------------------
        var bandTitle = document.querySelector('.page-band h1');
        if (bandTitle && inFlow(bandTitle) && onScreen(bandTitle)) { revealWords(bandTitle); }

        // ----- Sidebar (once after sign-in, so it does not replay on every click) --------------
        var seen = false;
        try { seen = sessionStorage.getItem('uisMotionNav') === '1'; sessionStorage.setItem('uisMotionNav', '1'); } catch (e) {}
        if (!seen) {
            var navItems = list('#appRail ul > li').filter(inFlow).filter(onScreen).slice(0, 16);
            if (navItems.length) {
                animate(track(navItems), { opacity: [0, 1], x: [-12, 0], duration: 380, delay: stagger(24, { start: 80 }), ease: 'outCubic', onComplete: clean(['opacity', 'transform', 'translate']) });
            }
        }

        // ----- KPI count-up: the real number is always put back at the end -------------------------
        list('.dash-kpi-value').filter(inFlow).filter(onScreen).forEach(function (el, i) {
            var node = null;
            for (var n = el.firstChild; n; n = n.nextSibling) { if (n.nodeType === 3 && /\d/.test(n.nodeValue)) { node = n; break; } }
            if (!node) { return; }
            if (/^\s*\d{1,6}\s*$/.test(node.nodeValue)) {            // a whole number: roll the digits like an odometer
                var whole = parseInt(node.nodeValue, 10);
                if (whole > 0) {
                    var tile = el.closest('.dash-kpi'), hot = tile && tile.classList.contains('dash-kpi-hot');
                    roll(node, 0, whole, 120 + i * 50, hot ? function () { pop(tile, 0); } : undefined);
                }
                return;
            }
            var m = node.nodeValue.match(/^(\s*)(\d[\d,]*(?:\.\d+)?)/);
            if (!m) { return; }
            var raw = m[2], target = parseFloat(raw.replace(/,/g, ''));
            if (!isFinite(target) || target === 0 || target > 1e7) { return; }
            var decimals = (raw.split('.')[1] || '').length, rest = node.nodeValue.slice(m[0].length), lead = m[1], finalText = node.nodeValue;
            numbers.push([node, finalText]);
            var state = { v: 0 };
            node.nodeValue = lead + (0).toFixed(decimals) + rest;
            animate(state, {
                v: target, duration: 700, delay: 120 + i * 50, ease: 'outExpo',
                onUpdate: function () { node.nodeValue = lead + state.v.toFixed(decimals) + rest; },
                onComplete: function () { node.nodeValue = finalText; }
            });
        });

        // ----- Driver timeline: the bars grow from their start time ----------------------------------
        var grow = list('[data-grow]').filter(inFlow).filter(onScreen).slice(0, 30);
        if (grow.length) {
            grow.forEach(function (b) { b.style.transformOrigin = 'left center'; });
            animate(track(grow), { scaleX: [0, 1], duration: 460, delay: stagger(30, { start: 160 }), ease: 'outCubic', onComplete: clean(['transform', 'scale', 'transformOrigin']) });
        }

        // ----- Tables: rows fade in down the list ---------------------------------------------------
        var rows = list('#mainContent table tbody tr').filter(inFlow).filter(onScreen).slice(0, 12);
        if (rows.length) {
            animate(track(rows), { opacity: [0, 1], x: [-8, 0], duration: 320, delay: stagger(22, { start: 140 }), ease: 'outQuad', onComplete: clean(['opacity', 'transform', 'translate']) });
        }

        // ----- Score bars (Recommend Driver): the fill shows the score, so it grows once -----------
        list('#mainContent .rounded-full.bg-base-300\\/70 > .h-full').forEach(function (bar, i) {
            var w = bar.style.width;
            if (!w) { return; }
            animate(bar, { width: ['0%', w], duration: 600, delay: 150 + i * 35, ease: 'outCubic', onComplete: function () { bar.style.width = w; } });
        });

        // ----- Progress bars and charts draw themselves (score bars above; any other bar with a set width) ----
        list('#mainContent [role="progressbar"] > *, #mainContent .progress-fill').forEach(function (bar, i) {
            var w = bar.style.width;
            if (!w || !onScreen(bar)) { return; }
            animate(bar, { width: ['0%', w], duration: 600, delay: 150 + i * 35, ease: 'outCubic', onComplete: function () { bar.style.width = w; } });
        });
        // dashboard charts: the line draws itself, its dots and bubble fade in, the ring fills segment by segment
        list('#mainContent svg path[data-draw-path]').forEach(function (p, i) {
            animate(p, { strokeDashoffset: [1, 0], duration: 1100, delay: 150 + i * 150, ease: 'outCubic', onComplete: function () { p.style.strokeDashoffset = ''; } });
        });
        list('#mainContent svg [data-fade]').forEach(function (el, i) {
            animate(el, { opacity: [0, 1], duration: 500, delay: 500 + i * 70, ease: 'outCubic', onComplete: function () { el.style.opacity = ''; } });
        });
        list('#mainContent svg circle[data-seg]').forEach(function (c, i) {
            var seg = parseFloat(c.getAttribute('data-seg')), full = parseFloat(c.getAttribute('data-c'));
            animate(c, { strokeDasharray: ['0 ' + full, seg + ' ' + (full - seg)], duration: 800, delay: 150 + i * 220, ease: 'outCubic', onComplete: function () { c.style.strokeDasharray = ''; } });
        });
        list('#mainContent svg circle[stroke-dasharray][data-draw]').forEach(function (ring, i) {
            var len = parseFloat(ring.getAttribute('stroke-dasharray')), to = parseFloat(ring.getAttribute('stroke-dashoffset') || '0');
            if (!isFinite(len)) { return; }
            animate(ring, { strokeDashoffset: [len, to], duration: 900, delay: 100 + i * 120, ease: 'outCubic', onComplete: function () { ring.setAttribute('stroke-dashoffset', String(to)); } });
        });

        // ----- After an action succeeds: the tick draws itself, and the status badges pulse once -------------
        var ok = document.querySelector('#mainContent .alert-success[role="alert"]');
        if (ok && inFlow(ok)) {
            var icon = ok.querySelector('i.fa-circle-check');
            if (icon) {
                var NS = 'http://www.w3.org/2000/svg', svg = document.createElementNS(NS, 'svg');
                svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('width', '20'); svg.setAttribute('height', '20'); svg.setAttribute('aria-hidden', 'true');
                svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '2.4'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
                svg.style.flex = 'none';
                var ring = document.createElementNS(NS, 'circle'); ring.setAttribute('cx', '12'); ring.setAttribute('cy', '12'); ring.setAttribute('r', '9.5'); ring.setAttribute('stroke-dasharray', '60'); ring.setAttribute('stroke-dashoffset', '60');
                var tick = document.createElementNS(NS, 'path'); tick.setAttribute('d', 'M7.5 12.5l3 3 6-6.5'); tick.setAttribute('stroke-dasharray', '20'); tick.setAttribute('stroke-dashoffset', '20');
                svg.appendChild(ring); svg.appendChild(tick); icon.replaceWith(svg);
                animate(ring, { strokeDashoffset: [60, 0], duration: 450, ease: 'outCubic', onComplete: function () { ring.setAttribute('stroke-dashoffset', '0'); } });
                animate(tick, { strokeDashoffset: [20, 0], duration: 320, delay: 300, ease: 'outCubic', onComplete: function () { tick.setAttribute('stroke-dashoffset', '0'); } });
            }
            var badges = list('#mainContent .badge').filter(function (el) { return !ok.contains(el) && inFlow(el) && onScreen(el); }).slice(0, 4);
            if (badges.length) {
                animate(track(badges), { scale: [1, 1.3, 1], duration: 520, delay: stagger(60, { start: 350 }), ease: 'outBack(2)', onComplete: clean(['transform', 'scale']) });
                var holder = badges[0].closest('tr, .card, .dash-row');
                if (holder) {
                    var light = document.documentElement.getAttribute('data-theme') === 'uis-light';
                    animate(track([holder]), { backgroundColor: [light ? 'rgba(21,128,61,.22)' : 'rgba(52,211,153,.22)', 'rgba(0,0,0,0)'], duration: 1400, delay: 350, ease: 'outQuad', onComplete: clean(['backgroundColor']) });
                }
            }
        }

        // ----- Safety net: whatever happens, after 2 s everything is visible and the numbers are real ---
        setTimeout(function () {
            touched.forEach(function (el) { if (el && el.style) { ['opacity', 'transform', 'translate', 'scale', 'backgroundColor'].forEach(function (p) { el.style[p] = ''; }); } });
            numbers.forEach(function (pair) { pair[0].nodeValue = pair[1]; });
            restores.forEach(function (r) { r(); });
        }, 2000);
    });

    window.UIS = window.UIS || {};
    window.UIS.motion = { rise: rise, updateNumber: updateNumber };
})();
