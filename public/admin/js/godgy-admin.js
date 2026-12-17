/* =========================================================================
   GODGY Admin — behaviours (no dependencies)
   - Theme: light / dark / system, remembered per browser, optionally saved
     to the admin's profile via [data-theme-url].
   - Mobile sidebar toggle.
   - Switches: <button class="g-switch" data-url="…" aria-checked="true">
     sends PATCH { enabled } and rolls back on failure.
   - Actions: <button data-action="…url…" data-method="POST"
     data-confirm="Question?" data-reason="Label for required reason"
     data-done="Toast text" data-remove="#row-12"> sends the request.
   - Toasts: GodgyAdmin.toast('Saved') / GodgyAdmin.toast('Failed', true).
   All server texts come from the Blade data-* attributes, so the script
   stays language-neutral.
   ========================================================================= */
(function () {
  'use strict';

  var root = document.documentElement;
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var THEME_KEY = 'godgy-admin-theme';
  var THEMES = ['light', 'dark', 'system'];

  /* ---------------------------------------------------------------- toast */
  function toast(message, isError) {
    var box = document.querySelector('.g-toasts');
    if (!box || !message) return;
    var el = document.createElement('div');
    el.className = 'g-toast' + (isError ? ' is-error' : '');
    el.setAttribute('role', isError ? 'alert' : 'status');
    el.textContent = message;
    box.appendChild(el);
    setTimeout(function () { el.remove(); }, 4200);
  }

  /* ----------------------------------------------------------------- http */
  function send(url, method, body) {
    return fetch(url, {
      method: method || 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Idempotency-Key': (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()) + Math.random()
      },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) {
          var msg = (data && (data.message || (data.error && data.error.message))) || res.statusText;
          var err = new Error(msg); err.status = res.status; err.data = data; throw err;
        }
        return data;
      });
    });
  }

  /* ---------------------------------------------------------------- theme */
  function applyTheme(theme) {
    if (THEMES.indexOf(theme) === -1) theme = 'system';
    root.setAttribute('data-theme', theme);
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute('data-current', theme);
      var label = btn.getAttribute('data-label-' + theme);
      if (label) btn.setAttribute('aria-label', label);
    });
  }
  function setTheme(theme) {
    applyTheme(theme);
    try { localStorage.setItem(THEME_KEY, theme); } catch (e) { /* private mode */ }
    var url = root.getAttribute('data-theme-url');
    if (url) send(url, 'PATCH', { theme: theme }).catch(function () { /* local choice still applies */ });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-theme-toggle]');
    if (!btn) return;
    var cur = root.getAttribute('data-theme') || 'system';
    setTheme(THEMES[(THEMES.indexOf(cur) + 1) % THEMES.length]);
  });
  applyTheme(root.getAttribute('data-theme') || 'system');

  /* -------------------------------------------------------------- sidebar */
  document.addEventListener('click', function (e) {
    var app = document.querySelector('.g-app');
    if (!app) return;
    if (e.target.closest('[data-nav-toggle]')) {
      var open = app.classList.toggle('is-nav-open');
      e.target.closest('[data-nav-toggle]').setAttribute('aria-expanded', String(open));
      return;
    }
    if (app.classList.contains('is-nav-open') && !e.target.closest('.g-sidebar')) {
      app.classList.remove('is-nav-open');
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var app = document.querySelector('.g-app');
      if (app) app.classList.remove('is-nav-open');
    }
  });

  /* ---------------------------------------------------------------- dialog */
  // Resolves with { ok: boolean, reason: string }
  function ask(opts) {
    var dlg = document.getElementById('g-confirm');
    if (!dlg || typeof dlg.showModal !== 'function') {
      var ok = window.confirm(opts.text || '');
      var reason = ok && opts.reasonLabel ? (window.prompt(opts.reasonLabel) || '') : '';
      return Promise.resolve({ ok: ok && (!opts.reasonLabel || reason.trim().length > 0), reason: reason });
    }
    dlg.querySelector('[data-dialog-title]').textContent = opts.title || '';
    dlg.querySelector('[data-dialog-text]').textContent = opts.text || '';
    var field = dlg.querySelector('[data-dialog-reason]');
    var input = field.querySelector('textarea');
    var err = field.querySelector('.g-error');
    field.hidden = !opts.reasonLabel;
    field.querySelector('[data-dialog-reason-label]').textContent = opts.reasonLabel || '';
    input.value = ''; err.hidden = true; input.classList.remove('is-invalid');
    var okBtn = dlg.querySelector('[data-dialog-ok]');
    okBtn.textContent = opts.okLabel || okBtn.getAttribute('data-default');
    okBtn.className = 'g-btn ' + (opts.danger ? 'g-btn--danger' : 'g-btn--primary');

    return new Promise(function (resolve) {
      function done(result) {
        dlg.removeEventListener('close', onClose);
        okBtn.removeEventListener('click', onOk);
        resolve(result);
      }
      function onOk(ev) {
        ev.preventDefault();
        if (opts.reasonLabel && input.value.trim().length < 3) {
          err.hidden = false; input.classList.add('is-invalid'); input.focus();
          return;
        }
        dlg.close('ok');
      }
      function onClose() { done({ ok: dlg.returnValue === 'ok', reason: input.value.trim() }); }
      okBtn.addEventListener('click', onOk);
      dlg.addEventListener('close', onClose);
      dlg.returnValue = '';
      dlg.showModal();
      (opts.reasonLabel ? input : okBtn).focus();
    });
  }

  /* -------------------------------------------------------------- actions */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-action]');
    if (!btn || btn.disabled) return;
    e.preventDefault();

    var needsAsk = btn.hasAttribute('data-confirm') || btn.hasAttribute('data-reason');
    var pre = needsAsk ? ask({
      title: btn.getAttribute('data-confirm-title') || btn.textContent.trim(),
      text: btn.getAttribute('data-confirm') || '',
      reasonLabel: btn.getAttribute('data-reason') || '',
      okLabel: btn.textContent.trim(),
      danger: btn.classList.contains('g-btn--danger') || btn.hasAttribute('data-reason')
    }) : Promise.resolve({ ok: true, reason: '' });

    pre.then(function (answer) {
      if (!answer.ok) return;
      var payload = {};
      if (answer.reason) payload[btn.getAttribute('data-reason-field') || 'reason'] = answer.reason;
      btn.disabled = true; btn.classList.add('is-busy');
      send(btn.getAttribute('data-action'), btn.getAttribute('data-method') || 'POST', payload)
        .then(function (data) {
          toast((data && data.message) || btn.getAttribute('data-done'));
          var target = btn.getAttribute('data-remove');
          if (target) {
            var row = document.querySelector(target);
            if (row) row.remove();
          }
          if (btn.hasAttribute('data-reload')) window.location.reload();
          if (btn.getAttribute('data-redirect')) window.location.href = btn.getAttribute('data-redirect');
        })
        .catch(function (err) {
          toast(err.message || btn.getAttribute('data-failed'), true);
        })
        .finally(function () { btn.disabled = false; btn.classList.remove('is-busy'); });
    });
  });

  /* ------------------------------------------------------------- switches */
  document.addEventListener('click', function (e) {
    var sw = e.target.closest('.g-switch[data-url]');
    if (!sw || sw.disabled) return;
    var was = sw.getAttribute('aria-checked') === 'true';
    var next = !was;

    function commit() {
      sw.setAttribute('aria-checked', String(next));
      sw.disabled = true;
      var state = sw.closest('.g-setting') && sw.closest('.g-setting').querySelector('.g-setting__state');
      function setState(on) {
        if (!state) return;
        state.textContent = on ? state.getAttribute('data-on') : state.getAttribute('data-off');
        state.classList.toggle('is-on', on);
      }
      setState(next);
      send(sw.getAttribute('data-url'), 'PATCH', { enabled: next })
        .then(function (data) { toast((data && data.message) || sw.getAttribute(next ? 'data-done-on' : 'data-done-off')); })
        .catch(function (err) {
          sw.setAttribute('aria-checked', String(was));
          setState(was);
          toast(err.message || sw.getAttribute('data-failed'), true);
        })
        .finally(function () { sw.disabled = false; });
    }

    // Ask before turning something OFF if the Blade view provided a warning.
    var warn = !next && sw.getAttribute('data-confirm-off');
    if (warn) {
      ask({ title: sw.getAttribute('aria-label'), text: warn, okLabel: sw.getAttribute('data-confirm-ok'), danger: true })
        .then(function (a) { if (a.ok) commit(); });
    } else {
      commit();
    }
  });

  /* -------------------------------------------- unsaved changes on forms */
  document.querySelectorAll('form[data-warn-unsaved]').forEach(function (form) {
    var dirty = false;
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (ev) {
      if (dirty) { ev.preventDefault(); ev.returnValue = ''; }
    });
  });

  /* ---------------------------------------------------------- live regions */
  // Parts of a page marked [data-live="key"] are fetched again from the page's own URL every
  // [data-live-every] seconds (20 by default; also when the tab comes back) and swapped in place
  // when they changed: new requests show up without a reload. Skipped while a dialog is open or
  // the admin is working inside the part. A [data-live-count] that grows shows its
  // [data-live-new] toast; [data-live-param] keeps what is on screen in the fetched URL.
  (function () {
    var first = document.querySelector('[data-live]');
    if (!first || !window.fetch || !window.DOMParser) return;
    var every = (parseInt(first.getAttribute('data-live-every'), 10) || 20) * 1000;
    var busy = false;

    function refresh() {
      if (busy || document.hidden || document.querySelector('dialog[open]')) return;
      busy = true;
      // [data-live-param="key=value"] pins what is on screen (the gym being read) while the list moves
      var url = new URL(window.location.href);
      document.querySelectorAll('[data-live-param]').forEach(function (el) {
        var pair = el.getAttribute('data-live-param').split('=');
        if (pair[0] && !url.searchParams.has(pair[0])) url.searchParams.set(pair[0], pair[1] || '');
      });
      fetch(url.toString(), {
        credentials: 'same-origin',
        headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (res) { return res.ok && !res.redirected ? res.text() : Promise.reject(); })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          document.querySelectorAll('[data-live]').forEach(function (el) {
            var next = doc.querySelector('[data-live="' + el.getAttribute('data-live') + '"]');
            if (!next || next.outerHTML === el.outerHTML) return;
            var active = document.activeElement;
            if (active && active !== document.body && el.contains(active)) return;
            var before = parseInt(el.getAttribute('data-live-count'), 10);
            var after = parseInt(next.getAttribute('data-live-count'), 10);
            var node = document.importNode(next, true);
            el.replaceWith(node);
            if (after > before && node.getAttribute('data-live-new')) toast(node.getAttribute('data-live-new'));
          });
        })
        .catch(function () { /* offline or signed out: try again next time */ })
        .finally(function () { busy = false; });
    }

    setInterval(refresh, every);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    window.GodgyAdminRefresh = refresh;
  })();

  /* ------------------------------------------- flash message from server */
  var flash = document.querySelector('[data-flash]');
  if (flash) toast(flash.getAttribute('data-flash'), flash.hasAttribute('data-flash-error'));

  window.GodgyAdmin = { toast: toast, send: send, ask: ask, setTheme: setTheme };
})();
