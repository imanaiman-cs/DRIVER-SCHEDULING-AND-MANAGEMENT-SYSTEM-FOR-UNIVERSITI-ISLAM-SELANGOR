/* ============================================================
   UIS Driver Scheduling & Management System
   assets/js/ui.js  –  Shared dialogs (DaisyUI <dialog class="modal">)

   Replaces the browser's native confirm()/alert()/prompt() boxes.

   JavaScript:
     UIS.confirm({ title, text, confirmText, cancelText, tone })   -> Promise<boolean>
     UIS.alert(message, { title, tone, buttonText })                -> Promise<void>
     UIS.askReason({ title, text, label, placeholder, confirmText, cancelText, tone, minLength })
                                                                    -> Promise<string|null>
     tone: 'primary' (green) | 'danger' (red) | 'warning' (amber)

   Markup (no JavaScript needed):
     <a href="logout.php"
        data-confirm="You will need to sign in again."
        data-confirm-title="Log out?"
        data-confirm-button="Log Out"
        data-confirm-tone="danger">Log out</a>
     Also works on <button type="submit"> inside a form.
   ============================================================ */
(function () {
    'use strict';

    var BUTTON = { primary: 'btn-primary', danger: 'btn-error', warning: 'btn-warning' };

    function tr(s) {
        return (typeof window.uisT === 'function' && typeof s === 'string' && s) ? window.uisT(s) : s;
    }

    function toneOf(value) {
        return BUTTON[value] ? value : 'primary';
    }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text) { e.textContent = text; }
        return e;
    }

    var supported = typeof window.HTMLDialogElement === 'function';

    /**
     * One dialog for every case. o: { title, text, confirmText, cancelText (null = no cancel), tone, input: { label, placeholder, minLength } }
     * Resolves to true/false, or to the typed text / null when o.input is set.
     */
    function openDialog(o) {
        return new Promise(function (resolve) {
            var dialog = el('dialog', 'modal');
            var box = el('div', 'modal-box max-w-md');
            var titleId = 'uisDialog' + Date.now();
            var h = el('h3', 'text-lg font-medium', tr(o.title));
            h.id = titleId;
            dialog.setAttribute('aria-labelledby', titleId);
            box.appendChild(h);
            if (o.text) { box.appendChild(el('p', 'mt-2 text-sm text-base-content/70', tr(o.text))); }

            var field = null, error = null;
            if (o.input) {
                var label = el('label', 'mt-4 mb-1 block text-sm font-medium', tr(o.input.label));
                field = el('textarea', 'textarea w-full');
                field.id = titleId + 'Input';
                label.setAttribute('for', field.id);
                field.rows = 3;
                field.maxLength = 500;
                field.placeholder = tr(o.input.placeholder || '');
                error = el('p', 'mt-1 hidden text-xs text-error');
                box.appendChild(label); box.appendChild(field); box.appendChild(error);
            }

            var actions = el('div', 'modal-action');
            var cancel = null;
            if (o.cancelText !== null) {
                cancel = el('button', 'btn btn-ghost', tr(o.cancelText));
                cancel.type = 'button';
                actions.appendChild(cancel);
            }
            var ok = el('button', 'btn ' + BUTTON[o.tone], tr(o.confirmText));
            ok.type = 'button';
            actions.appendChild(ok);
            box.appendChild(actions);
            dialog.appendChild(box);

            // Clicking outside the box closes it, like Cancel
            var backdrop = el('form', 'modal-backdrop');
            backdrop.method = 'dialog';
            var closeBtn = el('button', '', tr('Close'));
            backdrop.appendChild(closeBtn);
            dialog.appendChild(backdrop);

            var result = o.input ? null : false;
            function finish(value) { result = value; dialog.close(); }
            ok.addEventListener('click', function () {
                if (!o.input) { finish(true); return; }
                var v = field.value.trim();
                if (v.length < (o.input.minLength || 0)) {
                    error.textContent = o.input.minLength > 1 ? tr('Please write the reason (at least ' + o.input.minLength + ' characters).') : tr('Please write the reason.');
                    error.classList.remove('hidden');
                    field.classList.add('textarea-error');
                    field.focus();
                    return;
                }
                finish(v);
            });
            if (cancel) { cancel.addEventListener('click', function () { dialog.close(); }); }
            dialog.addEventListener('close', function () {
                dialog.remove();
                resolve(o.cancelText === null && !o.input ? undefined : result);
            });

            document.body.appendChild(dialog);
            dialog.showModal();
            (field || (o.tone === 'danger' && cancel) || ok).focus();
        });
    }

    function confirmDialog(options) {
        var o = Object.assign({ title: 'Are you sure?', text: '', confirmText: 'Yes, continue', cancelText: 'Cancel', tone: 'primary' }, options || {});
        o.tone = toneOf(o.tone);
        if (!supported) { return Promise.resolve(window.confirm(tr(o.title) + (o.text ? '\n\n' + tr(o.text) : ''))); }
        return openDialog(o);
    }

    function alertDialog(message, options) {
        var o = Object.assign({ title: 'Notice', tone: 'primary', buttonText: 'OK' }, options || {});
        if (!supported) { window.alert(tr(message)); return Promise.resolve(); }
        return openDialog({ title: o.title, text: message, confirmText: o.buttonText, cancelText: null, tone: toneOf(o.tone) });
    }

    // Asks for a written reason (cancel / reject need one). Resolves to the text, or null if dismissed.
    function askReason(options) {
        var o = Object.assign({ title: 'Reason required', text: '', label: 'Reason', placeholder: 'Write the reason here', confirmText: 'Continue', cancelText: 'Back', tone: 'danger', minLength: 3 }, options || {});
        o.tone = toneOf(o.tone);
        if (!supported) {
            var typed = window.prompt(tr(o.title) + (o.text ? '\n' + tr(o.text) : '') + '\n' + tr(o.label));
            return Promise.resolve(typed && typed.trim().length >= o.minLength ? typed.trim() : null);
        }
        return openDialog({ title: o.title, text: o.text, confirmText: o.confirmText, cancelText: o.cancelText, tone: o.tone,
                            input: { label: o.label, placeholder: o.placeholder, minLength: o.minLength } });
    }

    window.UIS = window.UIS || {};
    window.UIS.askReason = askReason;
    window.UIS.confirm = confirmDialog;
    window.UIS.alert   = alertDialog;

    // ── Declarative confirmation: [data-confirm] ────────────────
    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target.closest('[data-confirm]') : null;
        if (!target || target.getAttribute('data-confirm-passed') === '1') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        confirmDialog({
            title:       target.getAttribute('data-confirm-title')  || 'Are you sure?',
            text:        target.getAttribute('data-confirm')        || '',
            confirmText: target.getAttribute('data-confirm-button') || 'Yes, continue',
            cancelText:  target.getAttribute('data-confirm-cancel') || 'Cancel',
            tone:        target.getAttribute('data-confirm-tone')   || 'primary'
        }).then(function (confirmed) {
            if (!confirmed) {
                return;
            }
            if (target.tagName === 'A' && target.href) {
                if (target.target === '_blank') {
                    window.open(target.href, '_blank', 'noopener');
                } else {
                    window.location.href = target.href;
                }
            } else if (target.form && (target.type === 'submit' || target.tagName === 'BUTTON')) {
                if (typeof target.form.requestSubmit === 'function') {
                    target.form.requestSubmit(target);
                } else {
                    target.form.submit();
                }
            } else {
                target.setAttribute('data-confirm-passed', '1');
                target.click();
                target.removeAttribute('data-confirm-passed');
            }
        });
    }, true);
})();


/* ============================================================
   Global usability behaviours (HCI)
   - Visibility of status : submit buttons show "Please wait…" and
                            block double submission
   - Error recovery       : first invalid field / error is focused
   - Efficiency           : press "/" to jump to the page's search box
   - Error prevention     : warn before leaving a half-filled form
   - Accessibility        : skip link target, aria-current on the
                            active menu item
   ============================================================ */
(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    // ── Accessibility landmarks ─────────────────────────────────
    ready(function () {
        var main = document.querySelector('main');
        if (main) {
            if (!main.id) { main.id = 'mainContent'; }
            main.setAttribute('tabindex', '-1');
            var skip = document.querySelector('.skip-link');
            if (skip && main.id !== 'mainContent') { skip.setAttribute('href', '#' + main.id); }
        }
    });

    // ── Scrollable regions (wide tables, the vehicle board) can be reached and scrolled with the keyboard ──
    function labelScrollers() {
        document.querySelectorAll('main .overflow-x-auto').forEach(function (box) {
            var scrolls = box.scrollWidth > box.clientWidth + 1;
            if (box.closest('nav, [role]') && box.getAttribute('role') !== 'region') { return; }   // tab bars and other widgets keep their own role
            if (scrolls && !box.hasAttribute('tabindex')) {
                var card = box.closest('section, .card, .dash-card, .e-card');
                var heading = card ? card.querySelector('h1, h2, h3') : null;
                box.setAttribute('tabindex', '0');
                box.setAttribute('role', 'region');
                box.setAttribute('aria-label', (heading ? heading.textContent.trim() : 'Table') + ' (scrolls sideways)');
            } else if (!scrolls && box.getAttribute('role') === 'region') {
                box.removeAttribute('tabindex'); box.removeAttribute('role'); box.removeAttribute('aria-label');
            }
        });
    }
    ready(labelScrollers);
    window.addEventListener('resize', function () { clearTimeout(labelScrollers.t); labelScrollers.t = setTimeout(labelScrollers, 200); });

    // ── Inline errors are announced with their field ─────────────
    ready(function () {
        var n = 0;
        document.querySelectorAll('.input-error, .select-error, .textarea-error, .file-input-error').forEach(function (field) {
            var err = field.nextElementSibling;
            if (!err || !err.classList.contains('text-error')) { return; }
            if (!err.id) { err.id = 'fieldError' + (++n); }
            field.setAttribute('aria-invalid', 'true');
            var by = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            if (by.indexOf(err.id) === -1) { by.unshift(err.id); field.setAttribute('aria-describedby', by.join(' ')); }
        });
    });

    // ── Error recovery: focus the first problem on page load ────
    ready(function () {
        var invalid = document.querySelector('.input-error, .select-error, .textarea-error');
        if (invalid) {
            invalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (typeof invalid.focus === 'function') { invalid.focus({ preventScroll: true }); }
            return;
        }
        var alertBox = document.querySelector('.alert-error');
        if (alertBox) {
            alertBox.setAttribute('tabindex', '-1');
            alertBox.scrollIntoView({ block: 'center', behavior: 'smooth' });
            alertBox.focus({ preventScroll: true });
        }
    });

    // ── Feedback without clutter: success notices fade away ─────
    ready(function () {
        document.querySelectorAll('main > .alert-success').forEach(function (box) {
            setTimeout(function () { box.remove(); }, 7000);
        });
    });

    // ── Visibility of status: block double submit, show progress ─
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM' || form.hasAttribute('data-no-loading')) { return; }
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }

        if (form.getAttribute('data-submitting') === '1') {
            event.preventDefault();               // second click while the first is still processing
            return;
        }
        if (event.defaultPrevented) { return; }   // handled by AJAX / failed validation

        form.setAttribute('data-submitting', '1');
        form.dirty = false;

        var btn = event.submitter || form.querySelector('[type="submit"]');
        if (!btn || btn.tagName !== 'BUTTON') { return; }

        // Disabling after the event keeps the button's own name/value in the request.
        setTimeout(function () {
            btn.setAttribute('data-original-html', btn.innerHTML);
            btn.style.minWidth = btn.offsetWidth + 'px';
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            var tr = typeof window.uisT === 'function' ? window.uisT : function (s) { return s; };
            btn.innerHTML = '<span class="loading loading-spinner loading-sm" aria-hidden="true"></span>' +
                            tr(btn.getAttribute('data-loading-text') || 'Please wait…');
        }, 0);
    });

    // Back/forward cache: restore buttons when the page is shown again
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-submitting="1"]').forEach(function (f) {
            f.removeAttribute('data-submitting');
        });
        document.querySelectorAll('button[data-original-html]').forEach(function (b) {
            b.innerHTML = b.getAttribute('data-original-html');
            b.removeAttribute('data-original-html');
            b.removeAttribute('aria-busy');
            b.disabled = false;
        });
    });

    // ── Efficiency: "/" focuses the search box ──────────────────
    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) { return; }
        var t = event.target, tag = t && t.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (t && t.isContentEditable)) { return; }
        var box = null;
        document.querySelectorAll('input[type="search"], input[placeholder*="earch"], input[placeholder*="ari"]')
            .forEach(function (el) { if (!box && el.offsetParent !== null) { box = el; } });
        if (box) { event.preventDefault(); box.focus(); box.select(); }
    });

    // ── Error prevention: warn before losing typed data ─────────
    ready(function () {
        document.querySelectorAll('form').forEach(function (form) {
            if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }
            if (form.hasAttribute('data-no-unsaved')) { return; }
            var fields = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea');
            if (fields.length < 4) { return; }            // short forms (chat, status) are not worth a prompt
            form.addEventListener('input',  function () { form.dirty = true; });
            form.addEventListener('change', function () { form.dirty = true; });
        });
    });
    function hasUnsavedForm() {
        var dirty = false;
        document.querySelectorAll('form').forEach(function (f) { if (f.dirty) { dirty = true; } });
        return dirty;
    }

    // In-site navigation (sidebar, breadcrumbs, Cancel…) gets the styled dialog.
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0) { return; }
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
        var link = event.target.closest ? event.target.closest('a[href]') : null;
        if (!link || link.hasAttribute('data-confirm') || link.hasAttribute('download')) { return; }
        var href = link.getAttribute('href') || '';
        if (href === '' || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return; }
        if (link.target && link.target !== '_self') { return; }
        if (!hasUnsavedForm()) { return; }

        event.preventDefault();
        event.stopPropagation();
        window.UIS.confirm({
            title: 'Leave this page?',
            text: 'You have unsaved changes. If you leave now, the information you entered will be lost.',
            confirmText: 'Leave page',
            cancelText: 'Stay on page',
            tone: 'warning'
        }).then(function (ok) {
            if (!ok) { return; }
            document.querySelectorAll('form').forEach(function (f) { f.dirty = false; });
            window.location.href = link.href;
        });
    }, true);

    // Reload via keyboard (F5, Ctrl/Cmd+R) is also routed through the styled dialog.
    document.addEventListener('keydown', function (event) {
        var key = (event.key || '').toLowerCase();
        var isReload = key === 'f5' || ((event.ctrlKey || event.metaKey) && key === 'r');
        if (!isReload || event.altKey || !hasUnsavedForm()) { return; }
        event.preventDefault();
        var hard = event.shiftKey || event.ctrlKey && key === 'f5';
        window.UIS.confirm({
            title: 'Reload this page?',
            text: 'You have unsaved changes. If you reload now, the information you entered will be lost.',
            confirmText: 'Reload page',
            cancelText: 'Stay on page',
            tone: 'warning'
        }).then(function (ok) {
            if (!ok) { return; }
            document.querySelectorAll('form').forEach(function (f) { f.dirty = false; });
            window.location.reload(hard);
        });
    });

    // Fallback for closing the tab, refreshing or typing a URL: the browser
    // draws this dialog itself, so its look cannot be changed from the page.
    window.addEventListener('beforeunload', function (event) {
        if (hasUnsavedForm()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();


/* ============================================================
   [data-reason] on a submit button: ask for the reason (reject, cancel, return) before the form is sent.
     data-reason="text shown in the dialog"  data-reason-title  data-reason-button
   The reason goes into the form's field name="reason" (created when missing).

   form[data-outside-check]: when a selected driver is outside the recommendation (option data-outside="1"),
   show a warning with the driver's task count this month and ask for a confirmation (SRS UC003/UC005/UC007/UC008 A2).
   ============================================================ */
(function () {
    'use strict';
    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('[data-reason]') : null;
        if (!btn || !btn.form || btn.getAttribute('data-reason-passed') === '1') { return; }
        event.preventDefault();
        event.stopPropagation();
        window.UIS.askReason({
            title: btn.getAttribute('data-reason-title') || 'Reason required',
            text: btn.getAttribute('data-reason') || '',
            label: 'Reason',
            confirmText: btn.getAttribute('data-reason-button') || 'Confirm',
            minLength: 1
        }).then(function (reason) {
            if (reason === null || reason === undefined || String(reason).trim() === '') { return; }
            var form = btn.form, field = form.querySelector('[name="reason"]');
            if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = 'reason'; form.appendChild(field); }
            field.value = String(reason).trim();
            if (btn.name) {
                var hidden = form.querySelector('input[type="hidden"][data-from-button]');
                if (!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.setAttribute('data-from-button', '1'); form.appendChild(hidden); }
                hidden.name = btn.name; hidden.value = btn.value;
            }
            form.setAttribute('data-outside-ok', '1');
            form.dirty = false; form.submit();
        });
    }, true);

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.matches || !form.matches('form[data-outside-check]') || form.getAttribute('data-outside-ok') === '1') { return; }
        if (window.UIS && typeof window.UIS.validateFormFiles === 'function' && !window.UIS.validateFormFiles(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        var outside = [], warned = [];
        Array.prototype.filter.call(form.elements, function (e) { return e.tagName === 'SELECT' && !e.disabled; }).forEach(function (s) {
            var o = s.options[s.selectedIndex];
            if (o && o.getAttribute('data-outside') === '1') {
                outside.push(o.getAttribute('data-name') + ' (' + o.getAttribute('data-tasks') + ' task(s) this month)');
            }
            if (o && o.getAttribute('data-warning')) {
                warned.push(o.getAttribute('data-name') + ': ' + o.getAttribute('data-warning').split('\n').join('; '));
            }
        });
        if (!outside.length && !warned.length) { return; }
        event.preventDefault();
        event.stopImmediatePropagation();
        var submitter = event.submitter;
        var msg = [];
        if (outside.length) { msg.push('You selected a driver who is not in the recommended list: ' + outside.join(', ') + '.'); }
        if (warned.length) { msg.push('Warning: ' + warned.join(' | ') + '.'); }
        window.UIS.confirm({
            title: warned.length ? 'Driver with a warning' : 'Driver outside the recommendation',
            text: msg.join(' ') + ' Do you want to continue?',
            confirmText: 'Confirm', tone: 'warning'
        }).then(function (ok) {
            if (!ok) { return; }
            form.setAttribute('data-outside-ok', '1');
            if (submitter && submitter.name) {
                var h = document.createElement('input'); h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value; form.appendChild(h);
            }
            form.dirty = false; form.submit();
        });
    }, true);
})();


/* ============================================================
   Shared Form Modal ([data-form-modal="url?modal=1"]):
   Opens add/edit PHP forms inside the sleek centered .ad-drawer popup
   (matching admin/internal_tasks.php), submits via fetch (with CSRF + file
   upload support), re-renders validation errors in place, or redirects on save.
   Optional attribute: data-form-modal-size="sm" for compact modals.
   ============================================================ */
(function () {
    'use strict';
    var bd = null, dr = null;

    function tr(s) {
        return (typeof window.uisT === 'function' && typeof s === 'string' && s) ? window.uisT(s) : s;
    }

    function ensureShell() {
        if (bd && dr) { return; }
        bd = document.createElement('div');
        bd.className = 'ad-backdrop';
        bd.id = 'uisFormBackdrop';
        bd.setAttribute('aria-hidden', 'true');
        dr = document.createElement('aside');
        dr.className = 'ad-drawer';
        dr.id = 'uisFormModal';
        dr.setAttribute('role', 'dialog');
        dr.setAttribute('aria-modal', 'true');
        dr.setAttribute('aria-hidden', 'true');
        dr.inert = true;
        document.body.appendChild(bd);
        document.body.appendChild(dr);
        bd.addEventListener('click', close);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && dr && dr.classList.contains('is-open')) { close(); }
        });
    }

    function close() {
        if (!bd || !dr) { return; }
        bd.classList.remove('is-open');
        dr.classList.remove('is-open');
        bd.setAttribute('aria-hidden', 'true');
        dr.setAttribute('aria-hidden', 'true');
        dr.inert = true;
        document.body.style.overflow = '';
    }

    function hydrate(html) {
        dr.innerHTML = html;
        dr.querySelectorAll('script').forEach(function (old) {
            var s = document.createElement('script');
            s.textContent = old.textContent;
            old.replaceWith(s);
        });
        dr.querySelectorAll('[data-modal-close], [data-drawer-close]').forEach(function (el) {
            el.addEventListener('click', function (e) { e.preventDefault(); close(); });
        });
        dr.querySelectorAll('form[data-modal-form]').forEach(bindForm);
        var first = dr.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
        if (first) { setTimeout(function () { try { first.focus(); } catch (e) {} }, 40); }
    }

    function bindForm(form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
            var origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="loading loading-spinner loading-xs"></span> ' + tr('Saving...');
            }
            var fd = new FormData(form);
            if (window.UIS_CSRF && !fd.has('csrf_token')) { fd.append('csrf_token', window.UIS_CSRF); }
            var actionUrl = form.getAttribute('action') || window.location.href;
            fetch(actionUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            }).then(function (res) {
                var ct = res.headers.get('content-type') || '';
                if (ct.indexOf('application/json') !== -1) {
                    return res.json().then(function (data) { return { json: data }; });
                }
                return res.text().then(function (text) { return { html: text }; });
            }).then(function (out) {
                if (out.json && out.json.ok) {
                    form.dirty = false;
                    close();
                    window.location.href = out.json.redirect || window.location.href;
                    return;
                }
                if (out.json && out.json.message) {
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origHtml; }
                    window.UIS.alert(out.json.message, { title: tr('Error'), tone: 'danger' });
                    return;
                }
                if (out.html) {
                    hydrate(out.html);
                    return;
                }
                if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origHtml; }
            }).catch(function () {
                if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origHtml; }
                window.UIS.alert(tr('Unable to save changes. Please try again.'), { title: tr('Error'), tone: 'danger' });
            });
        });
    }

    function open(url, size) {
        ensureShell();
        dr.classList.toggle('ad-drawer-sm', size === 'sm');
        bd.classList.add('is-open');
        dr.classList.add('is-open');
        bd.setAttribute('aria-hidden', 'false');
        dr.setAttribute('aria-hidden', 'false');
        dr.inert = false;
        document.body.style.overflow = 'hidden';
        dr.innerHTML = '<div class="flex items-center justify-center gap-2.5 p-10 text-sm text-base-content/65"><span class="loading loading-spinner loading-md text-primary"></span><span>' + tr('Loading...') + '</span></div>';
        fetch(url, {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (res) {
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            return res.text();
        }).then(hydrate).catch(function () {
            dr.innerHTML = '<div class="p-6 text-sm text-error">' + tr('Unable to load form.') + ' <button type="button" class="btn btn-xs ms-2" data-modal-close>' + tr('Close') + '</button></div>';
            dr.querySelectorAll('[data-modal-close]').forEach(function (el) { el.addEventListener('click', close); });
        });
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('[data-form-modal]') : null;
        if (!trigger || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
        e.preventDefault();
        open(trigger.getAttribute('data-form-modal'), trigger.getAttribute('data-form-modal-size') || '');
    });

    window.UIS = window.UIS || {};
    window.UIS.openFormModal = open;
    window.UIS.closeFormModal = close;
})();


/* ============================================================
   Shared Image Lightbox Popup ([data-image-preview="url"]):
   Clicking a vehicle thumbnail opens a full-size preview inside the
   sleek centered .ad-drawer modal instead of leaving the page.
   Optional attributes: data-image-plate, data-image-title, data-image-sub
   ============================================================ */
(function () {
    'use strict';
    var bd = null, dr = null;

    function tr(s) {
        return (typeof window.uisT === 'function' && typeof s === 'string' && s) ? window.uisT(s) : s;
    }

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function ensureShell() {
        if (bd && dr) { return; }
        bd = document.createElement('div');
        bd.className = 'ad-backdrop';
        bd.id = 'uisImgBackdrop';
        bd.setAttribute('aria-hidden', 'true');
        dr = document.createElement('aside');
        dr.className = 'ad-drawer ad-drawer-img';
        dr.id = 'uisImgModal';
        dr.setAttribute('role', 'dialog');
        dr.setAttribute('aria-modal', 'true');
        dr.setAttribute('aria-hidden', 'true');
        dr.inert = true;
        document.body.appendChild(bd);
        document.body.appendChild(dr);
        bd.addEventListener('click', close);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && dr && dr.classList.contains('is-open')) { close(); }
        });
    }

    function close() {
        if (!bd || !dr) { return; }
        bd.classList.remove('is-open');
        dr.classList.remove('is-open');
        bd.setAttribute('aria-hidden', 'true');
        dr.setAttribute('aria-hidden', 'true');
        dr.inert = true;
        document.body.style.overflow = '';
    }

    function open(opts) {
        if (!opts || !opts.src) { return; }
        ensureShell();
        var plateHtml = opts.plate ? '<span class="plate">' + esc(opts.plate) + '</span>' : '';
        var titleText = opts.title || tr('Vehicle photo');
        var subHtml = opts.sub ? '<span class="text-xs text-base-content/60">&middot; ' + esc(opts.sub) + '</span>' : '';
        dr.setAttribute('aria-label', titleText);
        dr.innerHTML = '<div class="flex items-center justify-between gap-3 border-b border-base-300 bg-base-200/70 px-5 py-3.5 shrink-0">'
            + '<div class="flex min-w-0 flex-wrap items-center gap-2">'
            + plateHtml
            + '<h2 class="truncate text-base font-bold">' + esc(titleText) + '</h2>'
            + subHtml
            + '</div>'
            + '<button type="button" class="btn btn-ghost btn-sm btn-circle" data-img-close aria-label="' + esc(tr('Close')) + '"><i class="fas fa-xmark" aria-hidden="true"></i></button>'
            + '</div>'
            + '<div class="flex items-center justify-center bg-base-200/60 p-4 sm:p-5">'
            + '<img src="' + esc(opts.src) + '" alt="' + esc(titleText) + '" class="max-h-[72vh] w-auto max-w-full rounded-xl object-contain shadow-sm">'
            + '</div>';
        dr.querySelectorAll('[data-img-close]').forEach(function (el) {
            el.addEventListener('click', close);
        });
        bd.classList.add('is-open');
        dr.classList.add('is-open');
        bd.setAttribute('aria-hidden', 'false');
        dr.setAttribute('aria-hidden', 'false');
        dr.inert = false;
        document.body.style.overflow = 'hidden';
        var closeBtn = dr.querySelector('[data-img-close]');
        if (closeBtn) { setTimeout(function () { try { closeBtn.focus(); } catch (e) {} }, 40); }
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('[data-image-preview]') : null;
        if (!trigger || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
        e.preventDefault();
        open({
            src: trigger.getAttribute('data-image-preview'),
            plate: trigger.getAttribute('data-image-plate') || '',
            title: trigger.getAttribute('data-image-title') || '',
            sub: trigger.getAttribute('data-image-sub') || ''
        });
    });

    window.UIS = window.UIS || {};
    window.UIS.openImagePreview = open;
    window.UIS.closeImagePreview = close;
})();


/* ============================================================
   Global Client-Side File Upload Validator:
   Checks file size (data-max-mb, default 5 MB) and allowed file types
   (from the input's accept attribute) on change and before submit,
   showing the error right under the file box so the user never loses
   the rest of the form or hits a 413 post_max_size dead-end page.
   ============================================================ */
(function () {
    'use strict';

    function tr(s) {
        return (typeof window.uisT === 'function' && typeof s === 'string' && s) ? window.uisT(s) : s;
    }

    function isActiveInput(input) {
        return !!(input && !input.disabled && input.offsetParent !== null);
    }

    function clearError(input) {
        input.classList.remove('file-input-error');
        input.removeAttribute('aria-invalid');
        var next = input.nextElementSibling;
        if (next && next.hasAttribute('data-file-error')) {
            next.remove();
        }
    }

    function showError(input, message) {
        clearError(input);
        input.classList.add('file-input-error');
        input.setAttribute('aria-invalid', 'true');
        var el = document.createElement('div');
        el.className = 'mt-1 text-xs text-error';
        el.setAttribute('data-file-error', '1');
        el.setAttribute('role', 'alert');
        el.textContent = message;
        input.insertAdjacentElement('afterend', el);
    }

    function matchesAccept(file, acceptAttr) {
        if (!acceptAttr || !acceptAttr.trim()) { return true; }
        var tokens = acceptAttr.split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean);
        if (!tokens.length) { return true; }
        var name = (file.name || '').toLowerCase();
        var dot = name.lastIndexOf('.');
        var ext = dot >= 0 ? name.slice(dot) : '';
        var mime = (file.type || '').toLowerCase();
        var mimeToExts = {
            'application/pdf': ['.pdf'],
            'image/jpeg': ['.jpg', '.jpeg'],
            'image/png': ['.png'],
            'image/webp': ['.webp']
        };
        for (var i = 0; i < tokens.length; i++) {
            var tok = tokens[i];
            if (tok.charAt(0) === '.') {
                if (ext && ext === tok) { return true; }
            } else if (tok.slice(-2) === '/*') {
                var prefix = tok.slice(0, -1);
                if (mime && mime.indexOf(prefix) === 0) { return true; }
            } else {
                if (mime && mime === tok) { return true; }
                if (ext && mimeToExts[tok] && mimeToExts[tok].indexOf(ext) !== -1) { return true; }
            }
        }
        return false;
    }

    function validateInput(input) {
        if (!isActiveInput(input)) {
            clearError(input);
            return true;
        }
        if (!input.files || !input.files.length) {
            clearError(input);
            return true;
        }
        var maxMb = parseFloat(input.getAttribute('data-max-mb') || '5');
        if (!isFinite(maxMb) || maxMb <= 0) { maxMb = 5; }
        var maxBytes = maxMb * 1048576;
        var accept = input.getAttribute('accept') || '';

        for (var i = 0; i < input.files.length; i++) {
            var file = input.files[i];
            if (file.size === 0) {
                showError(input, tr('The file is empty.'));
                return false;
            }
            if (file.size > maxBytes) {
                var mb = (file.size / 1048576).toFixed(1);
                var maxStr = String(maxMb).replace(/\.0$/, '');
                showError(input, tr('The file is too large (' + mb + ' MB). Maximum size is ' + maxStr + ' MB.'));
                return false;
            }
            if (!matchesAccept(file, accept)) {
                var allowPdf = accept.toLowerCase().indexOf('pdf') !== -1;
                showError(input, tr(allowPdf ? 'Only PDF, JPG or PNG files are allowed.' : 'Only JPG, PNG or WebP images are allowed.'));
                return false;
            }
        }
        clearError(input);
        return true;
    }

    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!input || input.tagName !== 'INPUT' || input.type !== 'file') { return; }
        // Remove any stale server-rendered error message right below this input when the user picks a new file
        var next = input.nextElementSibling;
        if (next && !next.hasAttribute('data-file-error') && next.classList.contains('text-error')) {
            next.remove();
        }
        validateInput(input);
    }, true);

    function validateFormFiles(form) {
        var inputs = form.querySelectorAll('input[type="file"]');
        var firstInvalid = null;
        for (var i = 0; i < inputs.length; i++) {
            if (!validateInput(inputs[i]) && !firstInvalid) {
                firstInvalid = inputs[i];
            }
        }
        if (firstInvalid) {
            try { firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
            try { firstInvalid.focus(); } catch (e) {}
            return false;
        }
        return true;
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') { return; }
        if (!validateFormFiles(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    window.UIS = window.UIS || {};
    window.UIS.validateFormFiles = validateFormFiles;
})();

/* Phone lists: each table row becomes a card. The header text of each column is copied to
   data-label on its cells, and app.css shows it in front of the value on small screens. */
(function () {
    'use strict';
    function label() {
        var tables = document.querySelectorAll('.overflow-x-auto > table.table:not(.table-sm):not(.table-zebra):not([data-no-stack]), table[data-stack]');
        Array.prototype.forEach.call(tables, function (t) {
            var heads = t.querySelectorAll('thead th');
            if (!heads.length) { return; }
            var names = Array.prototype.map.call(heads, function (th) { return th.textContent.replace(/\s+/g, ' ').trim(); });
            Array.prototype.forEach.call(t.querySelectorAll('tbody tr'), function (tr) {
                var col = 0;
                Array.prototype.forEach.call(tr.children, function (td) {
                    if (td.tagName !== 'TD') { return; }
                    if (td.colSpan > 1) { tr.classList.add('stack-skip'); col += td.colSpan; return; }
                    if (col > 0 && names[col]) {
                        td.setAttribute('data-label', names[col]);
                        if (!td.querySelector(':scope > .cell-v')) {   // one box for the value, so text and icons stay together
                            var v = document.createElement('div'); v.className = 'cell-v';
                            while (td.firstChild) { v.appendChild(td.firstChild); }
                            td.appendChild(v);
                        }
                    }
                    col++;
                });
            });
            t.classList.add('stack-m');
        });
    }
    if (document.readyState === 'complete') { label(); } else { window.addEventListener('load', label); }
})();
