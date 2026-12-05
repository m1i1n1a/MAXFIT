/* MaxFit admin panel — small progressive enhancements (CSP: no inline scripts). */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  document.addEventListener('click', function (e) {
    var t = e.target;
    var tog = t.closest('[data-toggle]');
    if (tog) { var el = document.getElementById(tog.getAttribute('data-toggle')); if (el) el.classList.toggle('open'); return; }

    var conf = t.closest('[data-confirm]');
    if (conf && !window.confirm(conf.getAttribute('data-confirm'))) { e.preventDefault(); return; }

    var op = t.closest('[data-open]');
    if (op) { var d = document.getElementById(op.getAttribute('data-open')); if (d && d.showModal) d.showModal(); return; }

    var cl = t.closest('[data-close]');
    if (cl) { var dlg = cl.closest('dialog'); if (dlg) dlg.close(); return; }

    var cp = t.closest('[data-copy]');
    if (cp) {
      var txt = cp.getAttribute('data-copy');
      var done = function () { var o = cp.textContent; cp.textContent = 'اتنسخ ✓'; setTimeout(function () { cp.textContent = o; }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(done, function () {});
      return;
    }

    if (t.closest('[data-print]')) { window.print(); return; }

    var row = t.closest('tr.row-link');
    if (row && !t.closest('a,button,input,select,label')) location.href = row.getAttribute('data-href');

    var side = document.getElementById('side');
    if (side && side.classList.contains('open') && !t.closest('#side') && !t.closest('[data-toggle]')) side.classList.remove('open');
  });

  // auto-submit selects (role change)
  $$('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // bulk selection on the orders list
  var bar = document.getElementById('bulkBar');
  if (bar) {
    var boxes = $$('[data-check]');
    var all = document.querySelector('[data-check-all]');
    var sync = function () {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      bar.hidden = n === 0;
      document.getElementById('bulkCount').textContent = n;
      if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    };
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
    var form = document.getElementById('bulkForm');
    form.addEventListener('submit', function (e) {
      var a = form.elements.action.value;
      var n = boxes.filter(function (b) { return b.checked; }).length;
      if (a === 'labels') form.target = '_blank'; else form.target = '';
      if (a.indexOf('status:') === 0 && !window.confirm('تغيّر حالة ' + n + ' طلب؟')) e.preventDefault();
    });
  }

  // prevent double submit
  $$('form').forEach(function (f) {
    f.addEventListener('submit', function () {
      if (f.target === '_blank') return;
      var b = f.querySelector('button[type=submit]');
      if (b) setTimeout(function () { b.disabled = true; }, 0);
    });
  });

  // labels page: open print dialog once
  if (document.body.getAttribute('data-autoprint') === '1') setTimeout(function () { window.print(); }, 500);

  // auto-refresh dashboard / list every 2 min when idle so new orders show up
  if (document.querySelector('.metrics') || (document.getElementById('bulkBar') && !location.search.match(/page=|q=/))) {
    var idle = 0;
    ['mousemove', 'keydown', 'click', 'scroll'].forEach(function (ev) { document.addEventListener(ev, function () { idle = 0; }, { passive: true }); });
    setInterval(function () { idle += 30; if (idle >= 120 && !document.hidden && !document.querySelector('dialog[open]')) location.reload(); }, 30000);
  }
})();
