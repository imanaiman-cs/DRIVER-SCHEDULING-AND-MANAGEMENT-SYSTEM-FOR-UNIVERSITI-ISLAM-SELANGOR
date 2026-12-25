/* =============================================================================
   assets/js/motion.js  –  Interface motion, built on Anime.js (assets/js/vendor/anime.umd.min.js)

   Purely cosmetic and safe to fail: if Anime.js is missing, or the visitor asks
   for reduced motion, nothing here runs and the page looks exactly as before.
   Pop-ups (dialogs, slide-in forms) are never animated here: they keep their own CSS transitions.
   Every animation clears its inline styles at the end, so it never fights CSS hover states.

   What moves (reviewed in the design upgrade; everything else was removed because it only delayed reading):
     - page content        one 160 ms fade
     - score bars          fill from empty (Recommend Driver), 450 ms
     - sign-in / auth      card eases in, 350 ms
   Removed: staggered block rise, sidebar slide-in, KPI count-up, table row fade, elastic crest.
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
        // ----- Page content: one short fade, no stagger and no movement ---------------------
        // (This is a work tool people open many times a day: content must be readable at once.)
        var main = document.getElementById('mainContent');
        if (main && inFlow(main)) {
            animate(main, { opacity: [0, 1], duration: 160, ease: 'outQuad', onComplete: clean(['opacity']) });
        }

        // ----- Score bars (Recommend Driver): the fill shows the score, so it grows once -----
        list('#mainContent .rounded-full.bg-base-300\\/70 > .h-full').forEach(function (bar, i) {
            var w = bar.style.width;
            if (!w) { return; }
            animate(bar, { width: ['0%', w], duration: 450, delay: 100 + i * 30, ease: 'outCubic' });
        });

        // ----- Auth pages (sign in, forgot password, register): the card eases in once -------
        var authCard = document.querySelector('body.login-bg main > div');
        if (authCard) {
            animate(authCard, { opacity: [0, 1], y: [12, 0], duration: 350, ease: 'outCubic', onComplete: clean(['opacity', 'transform', 'translate']) });
        }
    });

    window.UIS = window.UIS || {};
    window.UIS.motion = { rise: rise };
})();
