/* MaxFit — SPA: router, exercises, order (server API), order tracking */
(function () {
  'use strict';
  var M = window.MAXFIT;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var DRAFT_KEY = 'maxfit_order_draft_v2';

  function fmt(n) { return Number(n).toLocaleString('en-US') + ' ج.م'; }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  /* Arabic-Indic digits -> ASCII, digits only, strip +20 / 0020 */
  function normPhone(p) {
    p = String(p || '').replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; })
      .replace(/[۰-۹]/g, function (d) { return d.charCodeAt(0) - 1776; }).replace(/\D+/g, '');
    if (p.indexOf('0020') === 0) p = p.slice(4);
    else if (p.indexOf('20') === 0 && p.length === 12) p = p.slice(2);
    return p;
  }
  function validPhone(p) { return /^01[0125]\d{8}$/.test(p); }
  function api(path, body) {
    var opt = { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (body) {
      opt.method = 'POST';
      opt.headers['Content-Type'] = 'application/json';
      opt.body = JSON.stringify(body);
    }
    // Abort slow requests so the UI can show a retry instead of hanging forever.
    if (window.AbortController) {
      var ctrl = new AbortController();
      opt.signal = ctrl.signal;
      var timer = setTimeout(function () { ctrl.abort(); }, 12000);
      var done = function () { clearTimeout(timer); };
      return fetch('api/' + path, opt).then(function (r) {
        done();
        return r.json().catch(function () { return { ok: false, error: 'server' }; });
      }, function (err) {
        done();
        throw err;
      });
    }
    return fetch('api/' + path, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'server' }; });
    });
  }
  function busy(btn, on) { btn.disabled = on; btn.classList.toggle('loading', on); }

  /* ---------- router ---------- */
  var VIEWS = { home: 'view-home', exercises: 'view-exercises', order: 'view-order', track: 'view-track' };
  function route() {
    var hash = (location.hash || '#/').replace('#/', '').split('?')[0] || '';
    if (hash === 'admin') { location.replace('#/'); return; }
    var key = VIEWS[hash] ? hash : 'home';
    Object.keys(VIEWS).forEach(function (k) { $('#' + VIEWS[k]).hidden = (k !== key); });
    $$('.site-nav a').forEach(function (a) { a.classList.toggle('active', a.getAttribute('data-nav') === key); });
    $('#siteNav').classList.remove('open');
    if (typeof closeExModal === 'function') closeExModal();
    if (key === 'exercises') renderExercises();
    if (key === 'order') openOrder();
    if (key === 'track') openTrack();
    jumpTop();
  }
  /* Jump instantly: with CSS smooth scrolling, a long page + a short page
     would animate for a second over empty space and look like a blank screen.
     Multiple passes because mobile browsers restore scroll after view swap. */
  function jumpTop() {
    var html = document.documentElement;
    var prev = html.style.scrollBehavior;
    html.style.scrollBehavior = 'auto';
    window.scrollTo(0, 0);
    html.scrollTop = 0;
    document.body.scrollTop = 0;
    html.style.scrollBehavior = prev || '';
    [0, 60, 150].forEach(function (ms) {
      setTimeout(function () {
        if (window.scrollY !== 0) {
          html.style.scrollBehavior = 'auto';
          window.scrollTo(0, 0);
          html.style.scrollBehavior = prev || '';
        }
      }, ms);
    });
  }
  window.addEventListener('hashchange', route);

  /* ---------- exercises ---------- */
  var exState = { cat: 'all', piece: 'all', level: 'all', q: '' };
  var exVisibleList = [];
  var exModalList = [];
  var exModalIdx = 0;

  function normAr(s) {
    return String(s || '').toLowerCase()
      .replace(/[\u064B-\u065F\u0670]/g, '')
      .replace(/[أإآ]/g, 'ا')
      .replace(/ة/g, 'ه')
      .replace(/ى/g, 'ي')
      .trim();
  }
  function byExId(n) {
    for (var i = 0; i < M.EXERCISES.length; i++) {
      if (M.EXERCISES[i].n === +n) return M.EXERCISES[i];
    }
    return null;
  }
  function exCardHtml(e, compact) {
    var lvlTag = e.levelLabel
      ? '<span class="tag tag-lvl lvl-' + e.level + '">' + esc(e.levelLabel) + '</span>'
      : '';
    return '<article class="card ex-card" tabindex="0" role="button" data-ex="' + e.n + '" aria-label="' + esc(e.name) + '">' +
      '<div class="ex-img">' +
        '<span class="ex-num" dir="ltr">#' + esc(e.code) + '</span>' +
        '<span class="ex-piece' + (e.piece === 'حزام' ? ' is-belt' : '') + '">' + esc(e.piece) + '</span>' +
        '<img src="' + esc(e.image) + '" alt="' + esc(e.name) + '" loading="lazy">' +
      '</div>' +
      '<div class="ex-body">' +
        '<h3>' + esc(e.name) + '</h3>' +
        (e.en && !compact ? '<div class="ex-en" dir="ltr">' + esc(e.en) + '</div>' : '') +
        (compact ? '' : '<p>' + esc(e.desc) + '</p>') +
        '<div class="tags">' +
          '<span class="tag tag-muscle">' + esc(e.muscle || e.catLabel) + '</span>' +
          '<span class="tag">' + esc(e.piece) + '</span>' +
          lvlTag +
        '</div>' +
      '</div>' +
    '</article>';
  }

  function matchExercise(e) {
    if (exState.cat !== 'all' && e.cat !== exState.cat) return false;
    if (exState.piece !== 'all' && e.piece !== exState.piece) return false;
    if (exState.level !== 'all' && String(e.level) !== exState.level) return false;
    if (exState.q) {
      var nq = normAr(exState.q).replace(/^#/, '');
      var hay = normAr(e.name + ' ' + e.en + ' ' + e.desc + ' ' + e.muscle + ' ' + e.catLabel + ' ' + e.piece + ' ' + e.levelLabel + ' ' + e.n + ' ' + e.code);
      if (hay.indexOf(nq) === -1) return false;
    }
    return true;
  }

  function resetExFilters() {
    exState = { cat: 'all', piece: 'all', level: 'all', q: '' };
    var inp = $('#exSearch');
    if (inp) inp.value = '';
    if ($('#exSearchClear')) $('#exSearchClear').hidden = true;
    $$('#exFilters .chip').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-cat') === 'all'); });
    $$('#exPieceFilters .sub-chip').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-piece') === 'all'); });
    $$('#exLevelFilters .sub-chip').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-level') === 'all'); });
    paintExercises();
  }

  function renderExercises() {
    var box = $('#exFilters');
    if (!box.dataset.built) {
      var counts = { all: M.EXERCISES.length };
      M.EXERCISES.forEach(function (e) { counts[e.cat] = (counts[e.cat] || 0) + 1; });
      box.innerHTML = M.CATEGORIES.map(function (c) {
        var cnt = counts[c.id] || 0;
        return '<button type="button" class="chip' + (c.id === exState.cat ? ' on' : '') + '" data-cat="' + esc(c.id) + '" role="tab" aria-selected="' + (c.id === exState.cat ? 'true' : 'false') + '">' +
          '<span>' + esc(c.label) + '</span><span class="chip-n">' + cnt + '</span></button>';
      }).join('');
      box.dataset.built = '1';

      box.addEventListener('click', function (ev) {
        var b = ev.target.closest('.chip');
        if (!b) return;
        exState.cat = b.getAttribute('data-cat');
        $$('.chip', box).forEach(function (x) {
          var on = x === b;
          x.classList.toggle('on', on);
          x.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        paintExercises();
      });

      $('#exPieceFilters').addEventListener('click', function (ev) {
        var b = ev.target.closest('.sub-chip');
        if (!b) return;
        exState.piece = b.getAttribute('data-piece');
        $$('#exPieceFilters .sub-chip').forEach(function (x) { x.classList.toggle('on', x === b); });
        paintExercises();
      });

      $('#exLevelFilters').addEventListener('click', function (ev) {
        var b = ev.target.closest('.sub-chip');
        if (!b) return;
        exState.level = b.getAttribute('data-level');
        $$('#exLevelFilters .sub-chip').forEach(function (x) { x.classList.toggle('on', x === b); });
        paintExercises();
      });

      var searchInp = $('#exSearch');
      var searchClear = $('#exSearchClear');
      searchInp.addEventListener('input', function () {
        exState.q = this.value.trim();
        searchClear.hidden = !exState.q;
        paintExercises();
      });
      searchClear.addEventListener('click', function () {
        searchInp.value = '';
        exState.q = '';
        searchClear.hidden = true;
        searchInp.focus();
        paintExercises();
      });
      $('#exReset').addEventListener('click', resetExFilters);
      $('#exEmptyReset').addEventListener('click', resetExFilters);
    }
    paintExercises();
  }

  function paintExercises() {
    var list = M.EXERCISES.filter(matchExercise);
    var isFiltered = exState.cat !== 'all' || exState.piece !== 'all' || exState.level !== 'all' || !!exState.q;
    $('#exCount').textContent = 'عرض ' + list.length + ' من أصل ' + M.EXERCISES.length + ' تمريناً';
    $('#exReset').hidden = !isFiltered;

    var container = $('#exContainer');
    var empty = $('#exEmpty');
    if (!list.length) {
      container.innerHTML = '';
      empty.hidden = false;
      exVisibleList = [];
      return;
    }
    empty.hidden = true;

    var catsToRender = exState.cat === 'all'
      ? M.CATEGORIES.filter(function (c) { return c.id !== 'all'; })
      : M.CATEGORIES.filter(function (c) { return c.id === exState.cat; });

    var orderedVisible = [];
    var html = catsToRender.map(function (c) {
      var items = list.filter(function (e) { return e.cat === c.id; });
      if (!items.length) return '';
      items.forEach(function (it) { orderedVisible.push(it); });
      return '<section class="ex-section" data-section="' + esc(c.id) + '">' +
        '<div class="ex-sec-head">' +
          '<div><h2>' + esc(c.label) + '</h2><p>' + esc(c.desc || '') + '</p></div>' +
          '<span class="ex-sec-count">' + items.length + ' ' + (items.length === 1 ? 'تمرين' : items.length <= 10 ? 'تمارين' : 'تمريناً') + '</span>' +
        '</div>' +
        '<div class="grid ex-grid">' + items.map(function (it) { return exCardHtml(it, false); }).join('') + '</div>' +
      '</section>';
    }).join('');

    exVisibleList = orderedVisible;
    container.innerHTML = html;
  }

  function openExModal(exId, sourceList) {
    var dlg = $('#exModal');
    if (!dlg) return;
    exModalList = (sourceList && sourceList.length) ? sourceList : M.EXERCISES;
    var idx = -1;
    for (var i = 0; i < exModalList.length; i++) {
      if (exModalList[i].n === +exId) { idx = i; break; }
    }
    if (idx === -1) {
      exModalList = M.EXERCISES;
      for (var j = 0; j < exModalList.length; j++) {
        if (exModalList[j].n === +exId) { idx = j; break; }
      }
    }
    if (idx === -1) return;
    exModalIdx = idx;
    paintExModal();
    if (typeof dlg.showModal === 'function') {
      if (!dlg.open) dlg.showModal();
    } else {
      dlg.setAttribute('open', '');
    }
  }

  function paintExModal() {
    var e = exModalList[exModalIdx];
    if (!e) return;
    $('#exModalNum').textContent = '#' + e.code;
    var img = $('#exModalImg');
    img.src = e.image;
    img.alt = e.name;
    $('#exModalCat').textContent = e.catLabel;
    $('#exModalTitle').textContent = e.name;
    var enEl = $('#exModalEn');
    enEl.textContent = e.en || '';
    enEl.hidden = !e.en;
    $('#exModalDesc').textContent = e.desc;
    var specsHtml =
      '<div class="ex-spec"><span>العضلة المستهدفة</span><b>' + esc(e.muscle || e.catLabel) + '</b></div>' +
      '<div class="ex-spec"><span>الأداة المستخدمة</span><b>' + esc(e.piece) + '</b></div>' +
      '<div class="ex-spec"><span>المستوى</span><b>' + esc(e.levelLabel || 'جميع المستويات') + '</b></div>';
    $('#exModalSpecs').innerHTML = specsHtml;
    $('#exModalPrev').disabled = exModalList.length <= 1;
    $('#exModalNext').disabled = exModalList.length <= 1;
  }

  function closeExModal() {
    var dlg = $('#exModal');
    if (!dlg) return;
    if (typeof dlg.close === 'function' && dlg.open) dlg.close();
    else dlg.removeAttribute('open');
  }

  function bindExInteractions() {
    document.addEventListener('click', function (ev) {
      var card = ev.target.closest('.ex-card[data-ex]');
      if (!card) return;
      var inHome = !!card.closest('#homeExercises');
      openExModal(card.getAttribute('data-ex'), inHome ? M.EXERCISES : exVisibleList);
    });
    document.addEventListener('keydown', function (ev) {
      var card = ev.target.closest && ev.target.closest('.ex-card[data-ex]');
      if (card && (ev.key === 'Enter' || ev.key === ' ')) {
        ev.preventDefault();
        var inHome = !!card.closest('#homeExercises');
        openExModal(card.getAttribute('data-ex'), inHome ? M.EXERCISES : exVisibleList);
      }
    });
    var dlg = $('#exModal');
    if (dlg) {
      $('#exModalClose').addEventListener('click', closeExModal);
      $('#exModalOrder').addEventListener('click', closeExModal);
      $('#exModalPrev').addEventListener('click', function () {
        if (!exModalList.length) return;
        exModalIdx = (exModalIdx - 1 + exModalList.length) % exModalList.length;
        paintExModal();
      });
      $('#exModalNext').addEventListener('click', function () {
        if (!exModalList.length) return;
        exModalIdx = (exModalIdx + 1) % exModalList.length;
        paintExModal();
      });
      dlg.addEventListener('click', function (ev) {
        if (ev.target === dlg) closeExModal();
      });
      dlg.addEventListener('keydown', function (ev) {
        if (ev.key === 'ArrowLeft') { ev.preventDefault(); $('#exModalNext').click(); }
        if (ev.key === 'ArrowRight') { ev.preventDefault(); $('#exModalPrev').click(); }
      });
    }
  }

  function renderHomeExercises() {
    var picks = [7, 42, 41, 11].map(byExId).filter(Boolean);
    if (!picks.length) picks = M.EXERCISES.slice(0, 4);
    $('#homeExercises').innerHTML = picks.map(function (e) { return exCardHtml(e, true); }).join('');
  }

  /* ---------- order ---------- */
  var cfg = (window.MAXFIT_SERVER_CFG && window.MAXFIT_SERVER_CFG.governorates && window.MAXFIT_SERVER_CFG.governorates.length) ? window.MAXFIT_SERVER_CFG : null;
  var cfgPromise = null;   // in-flight config request
  var coupon = null;       // { code, discount, label }
  var clientToken = null;  // idempotency key for this submit attempt

  function newToken() {
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }
  function govById(id) { return cfg ? cfg.governorates.filter(function (g) { return g.id === +id; })[0] || null : null; }

  function loadConfig(silent) {
    if (!silent) $('#orderLoadErr').hidden = true;
    cfgPromise = api('config.php').then(function (d) {
      if (!d || !d.ok) throw new Error('cfg');
      return d;
    }).then(function (d) {
      cfg = d;
      cfgPromise = null;
      buildGov();
      $('#fQty').max = cfg.max_qty;
      $('#couponBox').hidden = !cfg.has_coupons;
      if (!cfg.orders_open) {
        $('#orderClosed').innerHTML = '<p>' + esc(cfg.closed_message || 'استقبال الطلبات متوقف مؤقتاً.') + '</p>';
        $('#orderClosed').hidden = false;
        $('#orderLayout').hidden = true;
      } else { $('#orderClosed').hidden = true; $('#orderLayout').hidden = false; }
      restoreDraft();
      updateTotals();
    }).catch(function () {
      cfgPromise = null;
      if (silent) return; // page-embedded config is already active; keep the form usable
      $('#orderLoadErr').hidden = false;
      $('#orderLayout').hidden = true;
    });
    return cfgPromise;
  }

  function buildGov() {
    var sel = $('#fGov');
    var cur = sel.value;
    sel.innerHTML = '<option value="">اختر المحافظة</option>' + cfg.governorates.map(function (g) {
      return '<option value="' + g.id + '">' + esc(g.name) + ' — شحن ' + g.ship + ' ج.م</option>';
    }).join('');
    if (cur && govById(cur)) sel.value = cur;
    var g = govById(sel.value);
    $('#govNote').textContent = g && g.note ? g.note : '';
  }
  function currentShip() {
    var g = govById($('#fGov').value);
    return g ? g.ship : null;
  }
  function qty() { return Math.max(1, Math.min(cfg ? cfg.max_qty : 10, parseInt($('#fQty').value, 10) || 1)); }

  function updateTotals() {
    if (!cfg) return;
    var q = qty(), ship = currentShip(), sub = cfg.price * q;
    var disc = coupon ? Math.min(coupon.discount, sub) : 0;
    var total = sub - disc + (ship || 0);
    $('#sumPrice').textContent = fmt(cfg.price);
    $('#sumQty').textContent = q;
    $('#sumShip').textContent = ship === null ? 'اختر المحافظة' : fmt(ship);
    $('#sumDiscRow').hidden = !disc;
    $('#sumDisc').textContent = disc ? '− ' + fmt(disc) : '';
    $('#sumTotal').textContent = fmt(total) + (ship === null ? ' + الشحن' : '');
    $('#btnTotal').textContent = fmt(total);
    $('#qtyHint').textContent = q > 1 ? q + ' أجهزة × ' + fmt(cfg.price) : '';
    $$('.qty-btn').forEach(function (b) {
      var d = +b.getAttribute('data-qty');
      b.disabled = (d < 0 && q <= 1) || (d > 0 && q >= cfg.max_qty);
    });
  }

  /* draft: keep what the customer typed during the current browser session */
  var DRAFT_FIELDS = ['name', 'phone', 'phone2', 'governorate_id', 'address', 'notes', 'quantity'];
  function saveDraft() {
    try {
      var el = $('#orderForm').elements, d = {};
      DRAFT_FIELDS.forEach(function (k) { if (el[k]) d[k] = el[k].value; });
      sessionStorage.setItem(DRAFT_KEY, JSON.stringify(d));
    } catch (e) { /* storage may be blocked */ }
  }
  function restoreDraft() {
    var d;
    try { d = JSON.parse(sessionStorage.getItem(DRAFT_KEY) || 'null'); } catch (e) { d = null; }
    if (!d) return;
    var el = $('#orderForm').elements;
    ['name', 'phone', 'phone2', 'address', 'notes'].forEach(function (k) { if (d[k] && !el[k].value) el[k].value = d[k]; });
    if (d.quantity) el.quantity.value = Math.max(1, Math.min(cfg.max_qty, +d.quantity || 1));
    if (d.governorate_id && govById(d.governorate_id)) { el.governorate_id.value = d.governorate_id; buildGov(); }
  }
  function clearDraft() {
    try { sessionStorage.removeItem(DRAFT_KEY); } catch (e) {}
    try { localStorage.removeItem(DRAFT_KEY); } catch (e) {}
  }

  function setErr(name, msg) {
    var el = $('[data-err="' + name + '"]');
    if (el) el.textContent = msg || '';
    var input = $('#orderForm [name="' + (name === 'governorate' ? 'governorate_id' : name) + '"]');
    if (input) { input.classList.toggle('invalid', !!msg); input.setAttribute('aria-invalid', msg ? 'true' : 'false'); }
  }
  function clearErrs() {
    ['name', 'phone', 'phone2', 'governorate', 'address', 'quantity', 'coupon'].forEach(function (k) { setErr(k, ''); });
    $('#formAlert').hidden = true;
  }
  function showAlert(msg) { var a = $('#formAlert'); a.textContent = msg; a.hidden = false; }

  function collect() {
    var el = $('#orderForm').elements;
    return {
      name: el.name.value.trim().replace(/\s+/g, ' '),
      phone: normPhone(el.phone.value),
      phone2: normPhone(el.phone2.value),
      governorate_id: +el.governorate_id.value || 0,
      address: el.address.value.trim(),
      notes: el.notes.value.trim(),
      quantity: qty(),
      coupon: coupon ? coupon.code : '',
      website: el.website.value,
      form_token: cfg.form_token,
      client_token: clientToken
    };
  }
  function validate(d) {
    var errs = {};
    if (d.name.length < 3) errs.name = 'اكتب اسمك بالكامل';
    if (!validPhone(d.phone)) errs.phone = 'رقم موبايل مصري غير صحيح (01xxxxxxxxx)';
    if (d.phone2 && (!validPhone(d.phone2) || d.phone2 === d.phone)) errs.phone2 = 'الرقم التاني غير صحيح أو نفس الرقم الأول';
    var g = govById(d.governorate_id);
    if (!g) errs.governorate = 'اختر المحافظة';
    if (d.address.length < 10) errs.address = 'العنوان قصير — اكتب الحي والشارع ورقم العمارة';
    return errs;
  }
  function showErrs(errs) {
    var first = null;
    Object.keys(errs).forEach(function (k) {
      setErr(k, errs[k]);
      if (!first) first = $('#orderForm [name="' + (k === 'governorate' ? 'governorate_id' : k) + '"]');
    });
    if (first) { first.focus({ preventScroll: true }); first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  }

  function applyCoupon() {
    var code = $('#fCoupon').value.trim();
    setErr('coupon', ''); $('#couponOk').textContent = '';
    if (!code) { coupon = null; updateTotals(); return; }
    var b = $('#couponApply'); busy(b, true);
    api('coupon.php', { code: code, qty: qty() }).then(function (d) {
      busy(b, false);
      if (d.ok) { coupon = d; $('#couponOk').textContent = '✓ ' + d.label + ' — وفّرت ' + fmt(d.discount); }
      else { coupon = null; setErr('coupon', d.error || 'الكود غير صحيح'); }
      updateTotals();
    }, function () { busy(b, false); setErr('coupon', 'مقدرناش نتأكد من الكود. جرب تاني.'); });
  }

  function submitOrder(e) {
    e.preventDefault();
    if (!cfg) { showAlert('لسه بنجهز بيانات الطلب. استنى ثانية وجرب تاني.'); loadConfig(); return; }
    clearErrs();
    if (!clientToken) clientToken = newToken();
    var d = collect();
    var errs = validate(d);
    if (Object.keys(errs).length) { showErrs(errs); return; }
    var btn = $('#submitBtn'); busy(btn, true);
    var send = function (attempt) {
      api('order.php', d).then(function (r) {
        busy(btn, false);
        if (r.ok) return showSuccess(r, d);
        if (r.errors) { showErrs(r.errors); if (r.errors.coupon) { coupon = null; updateTotals(); } return; }
        if (r.reload) { loadConfig(); }
        showAlert(r.error && r.error.length > 8 ? r.error : 'حصلت مشكلة وإحنا بنسجل الطلب. جرب تاني بعد دقيقة.');
      }, function () {
        // Network drop or timeout: retry once automatically. clientToken makes it safe —
        // if the first attempt did reach the server, the retry returns the same order.
        if (attempt === 0) return setTimeout(function () { send(1); }, 1200);
        busy(btn, false);
        showAlert('النت ضعيف والطلب لسه ما اتأكدش. دوس «تأكيد الطلب» تاني — مش هيتسجل مرتين.');
      });
    };
    send(0);
  }

  function firePixels(r, d) {
    var gov = govById(d.governorate_id);
    var payload = {
      value: r.total, currency: 'EGP', num_items: d.quantity,
      order_id: r.code, phone: d.phone, name: d.name, governorate: gov ? gov.name : ''
    };
    try { if (window.fbq) { window.fbq('track', 'Purchase', { value: payload.value, currency: 'EGP', num_items: payload.num_items }); window.fbq('track', 'Lead', payload); } } catch (e) {}
    try { if (window.ttq && window.ttq.track) window.ttq.track('CompletePayment', { value: payload.value, currency: 'EGP' }); } catch (e) {}
    try { if (window.snaptr) window.snaptr('track', 'PURCHASE', { price: payload.value, currency: 'EGP', transaction_id: r.code }); } catch (e) {}
    try { if (window.gtag) window.gtag('event', 'purchase', { transaction_id: r.code, value: payload.value, currency: 'EGP' }); } catch (e) {}
  }

  function showSuccess(r, d) {
    clearDraft();
    clientToken = null;
    $('#orderLayout').hidden = true;
    $('#okId').textContent = r.code;
    $('#okTotal').textContent = fmt(r.total);
    $('#okPhone').textContent = d.phone;
    $('#okDup').hidden = !(r.duplicate || r.repeat);
    $('#okTrack').href = '#/track?code=' + encodeURIComponent(r.code);
    try { sessionStorage.setItem('maxfit_last_order', JSON.stringify({ code: r.code, phone: d.phone })); } catch (e) {}
    if (cfg.whatsapp) {
      $('#okWa').href = 'https://wa.me/' + (cfg.whatsapp.indexOf('20') === 0 ? cfg.whatsapp : '2' + cfg.whatsapp) +
        '?text=' + encodeURIComponent('أهلاً، عملت طلب من الموقع رقم ' + r.code);
      $('#okWa').hidden = false;
    }
    var s = $('#orderSuccess'); s.hidden = false;
    s.focus({ preventScroll: true });
    // Jump to the confirmation instantly — smooth scroll over the just-collapsed
    // order layout reads as a blank/hung page.
    var html = document.documentElement;
    var prev = html.style.scrollBehavior;
    html.style.scrollBehavior = 'auto';
    s.scrollIntoView({ block: 'start' });
    window.scrollBy(0, -90); // clear the sticky header
    html.style.scrollBehavior = prev || '';
    firePixels(r, d);
  }

  function openOrder() {
    if (!$('#orderSuccess').hidden) return; // keep success screen until they navigate away and back
    if (cfg) return updateTotals();
    // Prefetch may still be in flight — wait for it instead of firing a second request.
    if (cfgPromise) cfgPromise.then(updateTotals, function () {}); else loadConfig();
  }

  function bindOrder() {
    var form = $('#orderForm');
    $('#fGov').addEventListener('change', function () { buildGov(); setErr('governorate', ''); updateTotals(); saveDraft(); });
    $$('.qty-btn').forEach(function (b) {
      b.addEventListener('click', function () {
        $('#fQty').value = Math.max(1, Math.min(cfg ? cfg.max_qty : 10, qty() + +b.getAttribute('data-qty')));
        if (coupon) applyCoupon(); else updateTotals();
        saveDraft();
      });
    });
    form.addEventListener('input', function (e) {
      if (e.target.name && e.target.name !== 'coupon') { setErr(e.target.name, ''); saveDraft(); }
    });
    // Live phone feedback once the user leaves the field.
    ['phone', 'phone2'].forEach(function (k) {
      form.elements[k].addEventListener('blur', function () {
        var v = normPhone(this.value);
        if (v && v !== this.value) this.value = v;
        if (v && !validPhone(v)) setErr(k, 'رقم موبايل مصري غير صحيح (01xxxxxxxxx)');
      });
    });
    $('#couponToggle').addEventListener('click', function () { $('#couponRow').hidden = false; this.hidden = true; $('#fCoupon').focus(); });
    $('#couponApply').addEventListener('click', applyCoupon);
    $('#fCoupon').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); } });
    $('#orderRetry').addEventListener('click', loadConfig);
    $('#copyCode').addEventListener('click', function () {
      var b = this;
      if (navigator.clipboard) navigator.clipboard.writeText($('#okId').textContent).then(function () { b.textContent = 'اتنسخ ✓'; });
    });
    form.addEventListener('submit', submitOrder);
    // Leaving the order page resets the success screen for next time.
    window.addEventListener('hashchange', function () {
      if (location.hash.indexOf('#/order') !== 0 && !$('#orderSuccess').hidden) {
        $('#orderSuccess').hidden = true;
        form.reset(); coupon = null; $('#couponOk').textContent = '';
        $('#couponRow').hidden = true; $('#couponToggle').hidden = false;
        cfg = null; // refresh token/prices next time
      }
    });
  }

  /* ---------- tracking ---------- */
  function openTrack() {
    var m = location.hash.match(/[?&]code=([^&]+)/);
    var last = null;
    try { last = JSON.parse(sessionStorage.getItem('maxfit_last_order') || 'null'); } catch (e) {}
    if (m) $('#tCode').value = decodeURIComponent(m[1]);
    if (last && (!m || last.code === $('#tCode').value)) { $('#tCode').value = last.code; $('#tPhone').value = last.phone; }
  }
  var TRACK_FLOW = ['new', 'confirmed', 'shipped', 'delivered'];
  function renderTrack(d) {
    var idx = TRACK_FLOW.indexOf(d.status === 'no_answer' ? 'new' : d.status);
    var stopped = d.status === 'cancelled' || d.status === 'returned';
    var labels = { new: 'استلمنا الطلب', confirmed: 'تم التأكيد', shipped: 'مع شركة الشحن', delivered: 'تم التسليم' };
    var steps = TRACK_FLOW.map(function (s, i) {
      var cls = stopped ? '' : (i < idx ? 'done' : i === idx ? 'now' : '');
      return '<li class="' + cls + '"><span></span>' + labels[s] + '</li>';
    }).join('');
    var html = '<div class="tr-head"><div><span class="muted">طلب</span> <b dir="ltr">' + esc(d.code) + '</b></div>' +
      '<span class="tr-status st-' + esc(d.status) + '">' + esc(d.status_label) + '</span></div>' +
      '<p class="tr-msg">' + esc(d.first_name) + '، ' + esc(d.message) + '</p>' +
      (stopped ? '' : '<ol class="tr-steps">' + steps + '</ol>') +
      '<div class="tr-grid"><div><span>تاريخ الطلب</span><b>' + esc(d.created_at) + '</b></div>' +
      '<div><span>المحافظة</span><b>' + esc(d.governorate) + '</b></div>' +
      '<div><span>الكمية</span><b>' + d.quantity + '</b></div>' +
      '<div><span>المطلوب عند الاستلام</span><b>' + fmt(d.total) + '</b></div>' +
      (d.courier ? '<div><span>شركة الشحن</span><b>' + esc(d.courier) + '</b></div>' : '') +
      (d.tracking_no ? '<div><span>رقم البوليصة</span><b dir="ltr">' + esc(d.tracking_no) + '</b></div>' : '') +
      '</div>';
    var box = $('#trackResult'); box.innerHTML = html; box.hidden = false;
  }
  function bindTrack() {
    $('#trackForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var code = $('#tCode').value.replace(/\s+/g, '').toUpperCase();
      var phone = normPhone($('#tPhone').value);
      $('#trackErr').textContent = ''; $('#trackResult').hidden = true;
      if (!code || !validPhone(phone)) { $('#trackErr').textContent = 'اكتب رقم الطلب ورقم الموبايل صح.'; return; }
      var b = $('#trackForm button'); busy(b, true);
      api('track.php', { code: code, phone: phone }).then(function (d) {
        busy(b, false);
        if (d.ok) renderTrack(d); else $('#trackErr').textContent = d.error || 'حصلت مشكلة. جرب تاني.';
      }, function () { busy(b, false); $('#trackErr').textContent = 'مقدرناش نوصل للسيرفر. اتأكد من النت.'; });
    });
  }

  /* ---------- boot ---------- */
  function init() {
    // Price/shipping are already in the page; refresh quietly for closed state, coupons and a fresh token.
    if (cfg) { buildGov(); $('#couponBox').hidden = !cfg.has_coupons; restoreDraft(); updateTotals(); }
    loadConfig(true);
    $('#year').textContent = new Date().getFullYear();
    renderHomeExercises();
    bindExInteractions();
    bindOrder();
    bindTrack();
    var nav = $('#siteNav'), tog = $('#navToggle');
    tog.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      tog.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (ev) {
      if (nav.classList.contains('open') && !ev.target.closest('.site-header')) {
        nav.classList.remove('open');
        tog.setAttribute('aria-expanded', 'false');
      }
    });
    // Clear legacy browser storage keys.
    try { localStorage.removeItem('maxfit_orders_v1'); localStorage.removeItem(DRAFT_KEY); sessionStorage.removeItem('maxfit_admin_ok'); } catch (e) {}
    route();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
