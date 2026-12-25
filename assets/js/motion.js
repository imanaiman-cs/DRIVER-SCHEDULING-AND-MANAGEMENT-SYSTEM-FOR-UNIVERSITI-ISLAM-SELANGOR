/* =============================================================================
   assets/js/motion.js  –  Interface motion, built on Anime.js (assets/js/vendor/anime.umd.min.js)

   Purely cosmetic and safe to fail: if Anime.js is missing, or the visitor asks
   for reduced motion, nothing here runs and the page looks exactly as before.
   Pop-ups (dialogs, slide-in forms) are never animated here: they keep their own CSS transitions.
   Every animation clears its inline styles at the end, so it never fights CSS hover states.

   What moves:
     - page content        fades and rises in, one block after another
     - sidebar menu        items slide in on the first page view of a visit
     - KPI numbers         count up from 0 (.dash-kpi-value)
     - table rows          fade in down the list (first 14 rows only)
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

    function rise(targets, opts) {
        targets = targets.filter(inFlow);
        if (!targets.length) { return; }
        opts = opts || {};
        animate(targets, {
            opacity: [0, 1],
            y: [opts.distance || 14, 0],
            duration: opts.duration || 520,
            delay: stagger(opts.step || 55, { start: opts.start || 0 }),
            ease: 'outCubic',
            onComplete: clean(['opacity', 'transform', 'translate'])
        });
    }

    function ready(fn) {
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', fn); } else { fn(); }
    }

    ready(function () {
        // ----- Page content ---------------------------------------------------------------
        var main = document.getElementById('mainContent');
        if (main) {
            rise(Array.prototype.slice.call(main.children).filter(inFlow).slice(0, 12));
        }

        // ----- Sidebar (once per visit, so it does not replay on every click) --------------
        var seen = false;
        try { seen = sessionStorage.getItem('uisMotionNav') === '1'; sessionStorage.setItem('uisMotionNav', '1'); } catch (e) {}
        if (!seen) {
            var navItems = list('#appRail .menu > li').filter(inFlow).slice(0, 16);
            if (navItems.length) {
                animate(navItems, { opacity: [0, 1], x: [-14, 0], duration: 460, delay: stagger(35, { start: 120 }), ease: 'outCubic', onComplete: clean(['opacity', 'transform', 'translate']) });
            }
        }

        // ----- KPI count-up -----------------------------------------------------------------
        list('.dash-kpi-value').forEach(function (el, i) {
            var node = null;
            for (var n = el.firstChild; n; n = n.nextSibling) { if (n.nodeType === 3 && /\d/.test(n.nodeValue)) { node = n; break; } }
            if (!node) { return; }
            var m = node.nodeValue.match(/^(\s*)(\d[\d,]*(?:\.\d+)?)/);
            if (!m) { return; }
            var raw = m[2], target = parseFloat(raw.replace(/,/g, ''));
            if (!isFinite(target) || target === 0 || target > 1e7) { return; }
            var decimals = (raw.split('.')[1] || '').length, rest = node.nodeValue.slice(m[0].length), lead = m[1];
            var state = { v: 0 };
            node.nodeValue = lead + (0).toFixed(decimals) + rest;
            animate(state, {
                v: target, duration: 900, delay: 150 + i * 60, ease: 'outExpo',
                onUpdate: function () { node.nodeValue = lead + state.v.toFixed(decimals) + rest; },
                onComplete: function () { node.nodeValue = lead + raw + rest; }
            });
        });

        // ----- Tables ---------------------------------------------------------------------------
        var rows = list('#mainContent table tbody tr').filter(inFlow).slice(0, 14);
        if (rows.length) {
            animate(rows, { opacity: [0, 1], x: [-10, 0], duration: 420, delay: stagger(28, { start: 250 }), ease: 'outQuad', onComplete: clean(['opacity', 'transform', 'translate']) });
        }

        // ----- Score bars (Recommend Driver) -------------------------------------------------
        list('#mainContent .rounded-full.bg-base-300\\/70 > .h-full').forEach(function (bar, i) {
            var w = bar.style.width;
            if (!w) { return; }
            animate(bar, { width: ['0%', w], duration: 800, delay: 300 + i * 40, ease: 'outCubic' });
        });

        // ----- Auth pages (sign in, forgot password, register) --------------------------------
        var authCard = document.querySelector('body.login-bg main > div');
        if (authCard) {
            animate(authCard, { opacity: [0, 1], y: [24, 0], scale: [0.97, 1], duration: 650, ease: 'outCubic', onComplete: clean(['opacity', 'transform', 'translate', 'scale']) });
            var crest = authCard.querySelector('span.rounded-full');
            if (crest) { animate(crest, { scale: [0.4, 1], opacity: [0, 1], duration: 800, delay: 250, ease: 'outElastic(1, .6)', onComplete: clean(['opacity', 'transform', 'scale']) }); }
        }
    });

    window.UIS = window.UIS || {};
    window.UIS.motion = { rise: rise };
})();
