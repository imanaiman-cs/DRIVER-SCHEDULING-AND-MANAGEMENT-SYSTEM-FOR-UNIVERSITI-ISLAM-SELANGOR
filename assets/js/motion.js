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
     - KPI numbers         count up from 0 (.dash-kpi-value), 700 ms
     - table rows          fade in down the list (first 12 rows in view)
     - score bars          fill from empty (Recommend Driver)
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

        // ----- Safety net: whatever happens, after 2 s everything is visible and the numbers are real ---
        setTimeout(function () {
            touched.forEach(function (el) { if (el && el.style) { ['opacity', 'transform', 'translate', 'scale'].forEach(function (p) { el.style[p] = ''; }); } });
            numbers.forEach(function (pair) { pair[0].nodeValue = pair[1]; });
        }, 2000);
    });

    window.UIS = window.UIS || {};
    window.UIS.motion = { rise: rise };
})();
