/* ==================================================================
 * Frontdesk — main.js
 * Vanilla JavaScript, no jQuery. One function per feature, each with
 * guard clauses so it only runs on pages that have its markup.
 * Bootstrap's bundle (offcanvas, dropdowns) is loaded before this file.
 * ================================================================== */
(function () {
  'use strict';

  var DAY = 864e5;
  var DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var ICON = {
    check: '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>',
    wrench: '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>'
  };

  /* ---------- small helpers ---------- */
  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function money(n) { return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function moneyShort(n) { return n >= 1000 ? '$' + Math.round(n / 1000) + 'k' : '$' + n; }
  function isoToDate(iso) { return new Date(iso + 'T00:00:00Z'); }
  function fmtDate(d) { return DOW[d.getUTCDay()] + ' ' + d.getUTCDate() + ' ' + MON[d.getUTCMonth()]; }
  function nowTime() { var d = new Date(); return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); }
  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') node.className = attrs[k];
      else if (k === 'text') node.textContent = attrs[k];
      else if (k === 'html') node.innerHTML = attrs[k];
      else node.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return node;
  }
  function svgEl(tag, attrs) {
    var node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
    return node;
  }

  /* ----------------------------------------------------------------
   * Light / dark theme. The inline script in <head> sets the starting
   * theme before paint; this wires the toggle and remembers the choice.
   * ---------------------------------------------------------------- */
  function initTheme() {
    var root = document.documentElement;
    var toggles = $$('[data-theme-toggle]');
    if (!toggles.length) return;
    var meta = $('meta[name="theme-color"]');
    function apply(theme) {
      root.setAttribute('data-theme', theme);
      root.setAttribute('data-bs-theme', theme);
      toggles.forEach(function (b) { b.setAttribute('aria-pressed', String(theme === 'dark')); });
      if (meta) meta.setAttribute('content', theme === 'dark' ? '#0e0d0c' : '#1b1a17');
    }
    apply(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
    toggles.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        apply(next);
        try { localStorage.setItem('frontdesk-theme', next); } catch (e) { /* storage unavailable */ }
      });
    });
  }

  /* ----------------------------------------------------------------
   * Property selector in the topbar.
   * ---------------------------------------------------------------- */
  function initPropertySwitch() {
    var menu = $('.property-menu');
    var btn = $('.property-btn');
    if (!menu || !btn) return;
    menu.addEventListener('click', function (e) {
      var item = e.target.closest('[data-property]');
      if (!item) return;
      $$('[data-property]', menu).forEach(function (i) {
        i.classList.toggle('is-selected', i === item);
        if (i === item) i.setAttribute('aria-current', 'true'); else i.removeAttribute('aria-current');
      });
      $$('[data-property-name]').forEach(function (n) { n.textContent = item.getAttribute('data-property'); });
      $$('[data-property-meta]').forEach(function (n) { n.textContent = item.getAttribute('data-meta'); });
      btn.setAttribute('aria-label', 'Property: ' + item.getAttribute('data-property') + '. Switch property');
    });
  }

  /* ----------------------------------------------------------------
   * Notifications: "mark all read".
   * ---------------------------------------------------------------- */
  function initNotifications() {
    var clear = $('[data-notif-clear]');
    if (!clear) return;
    clear.addEventListener('click', function () {
      $$('.notif-list li').forEach(function (li) { li.classList.remove('is-unread'); });
      var dot = $('[data-notif-dot]');
      if (dot) dot.classList.add('is-read');
      var btn = $('.notif-btn');
      if (btn) btn.setAttribute('aria-label', 'Notifications, none unread');
      clear.disabled = true;
    });
  }

  /* ----------------------------------------------------------------
   * Press "/" anywhere to jump to the topbar search.
   * ---------------------------------------------------------------- */
  function initSearchShortcut() {
    var input = $('#topbar-q');
    if (!input) return;
    var q = new URLSearchParams(window.location.search).get('q');
    if (q) input.value = q;
    document.addEventListener('keydown', function (e) {
      if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
      var t = e.target;
      if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
      if (!input.offsetParent) return;
      e.preventDefault();
      input.focus();
      input.select();
    });
  }

  /* ----------------------------------------------------------------
   * KPI sparklines from data-spark="1,2,3".
   * ---------------------------------------------------------------- */
  function initSparklines() {
    $$('svg[data-spark]').forEach(function (svg) {
      var v = svg.getAttribute('data-spark').split(',').map(Number);
      if (v.length < 2) return;
      var w = 120, h = 32, pad = 3;
      var min = Math.min.apply(null, v), max = Math.max.apply(null, v), span = max - min || 1;
      var pts = v.map(function (n, i) {
        return (i * w / (v.length - 1)).toFixed(2) + ',' + (pad + (h - pad * 2) * (1 - (n - min) / span)).toFixed(2);
      });
      var line = 'M' + pts.join('L');
      svg.appendChild(svgEl('path', { d: line + 'L' + w + ',' + h + 'L0,' + h + 'Z', class: 'spark-area' }));
      svg.appendChild(svgEl('path', { d: line, class: 'spark-line' }));
    });
  }

  /* ----------------------------------------------------------------
   * Revenue by week: stacked columns drawn from the data table, so the
   * table is the single source of truth. Hover or arrow keys for detail.
   * ---------------------------------------------------------------- */
  function initRevenueChart() {
    var host = $('[data-revenue-chart]');
    if (!host) return;
    var table = document.getElementById(host.getAttribute('data-source'));
    if (!table || !table.tBodies[0]) return;
    var heads = Array.prototype.slice.call(table.tHead.rows[0].cells, 1, 4).map(function (th) { return th.textContent.trim(); });
    var rows = Array.prototype.map.call(table.tBodies[0].rows, function (tr) {
      return {
        label: tr.cells[0].textContent.trim(),
        values: [1, 2, 3].map(function (i) { return Number(tr.cells[i].textContent.replace(/[^0-9.]/g, '')); })
      };
    });
    if (!rows.length) return;

    var tip = el('div', { class: 'chart-tip', hidden: '' });
    var focusIndex = 0;

    function roundTop(x, y, w, h, r) {
      r = Math.min(r, h, w / 2);
      return 'M' + x + ',' + (y + h) + 'V' + (y + r) + 'Q' + x + ',' + y + ' ' + (x + r) + ',' + y +
        'H' + (x + w - r) + 'Q' + (x + w) + ',' + y + ' ' + (x + w) + ',' + (y + r) + 'V' + (y + h) + 'Z';
    }

    function showTip(i, g) {
      var r = rows[i];
      var total = r.values.reduce(function (a, b) { return a + b; }, 0);
      tip.replaceChildren();
      tip.appendChild(el('p', { class: 'chart-tip-title', text: 'Week of ' + r.label }));
      r.values.slice().reverse().forEach(function (val, ri) {
        var idx = 2 - ri;
        var row = el('div', { class: 'chart-tip-row' }, [el('i', { style: 'background:var(--series-' + (idx + 1) + ')' }), el('span', { text: heads[idx] }), el('strong', { text: '$' + val.toLocaleString('en-US') })]);
        tip.appendChild(row);
      });
      tip.appendChild(el('div', { class: 'chart-tip-row chart-tip-total' }, [el('i'), el('span', { text: 'Total' }), el('strong', { text: '$' + total.toLocaleString('en-US') })]));
      var box = g.getBBox ? g.querySelector('.bar-stack').getBBox() : { x: 0, y: 0, width: 0 };
      var left = box.x + box.width / 2;
      var hostW = host.clientWidth;
      left = Math.max(100, Math.min(hostW - 100, left));
      tip.style.left = left + 'px';
      tip.style.top = Math.max(box.y - 10, 90) + 'px';
      tip.hidden = false;
      $$('.bar-col', host).forEach(function (c, ci) { c.classList.toggle('is-hover', ci === i); });
    }
    function hideTip() {
      tip.hidden = true;
      $$('.bar-col', host).forEach(function (c) { c.classList.remove('is-hover'); });
    }

    function render() {
      var W = host.clientWidth, H = host.clientHeight;
      if (!W || !H) return;
      var m = { t: 10, r: 6, b: 28, l: 46 };
      var pw = W - m.l - m.r, ph = H - m.t - m.b;
      var maxTotal = Math.max.apply(null, rows.map(function (r) { return r.values[0] + r.values[1] + r.values[2]; }));
      var step = 25000, top = Math.ceil(maxTotal / step) * step;
      var band = pw / rows.length;
      var bw = Math.min(24, band * 0.56);
      var y = function (v) { return m.t + ph - (v / top) * ph; };

      var svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'group', 'aria-label': 'Revenue by week, stacked by outlet. Use the arrow keys to move between weeks.' });
      for (var t = 0; t <= top; t += step) {
        svg.appendChild(svgEl('line', { x1: m.l, x2: W - m.r, y1: y(t), y2: y(t), class: 'grid-line' }));
        var lab = svgEl('text', { x: m.l - 10, y: y(t) + 4, 'text-anchor': 'end', class: 'axis-text' });
        lab.textContent = moneyShort(t);
        svg.appendChild(lab);
      }
      var every = band < 46 ? 2 : 1;
      rows.forEach(function (r, i) {
        var cx = m.l + band * i + band / 2;
        var total = r.values[0] + r.values[1] + r.values[2];
        var g = svgEl('g', {
          class: 'bar-col', tabindex: i === focusIndex ? '0' : '-1', role: 'img',
          'aria-label': 'Week of ' + r.label + ': ' + heads.map(function (h, hi) { return h + ' $' + r.values[hi].toLocaleString('en-US'); }).join(', ') + ', total $' + total.toLocaleString('en-US')
        });
        g.appendChild(svgEl('rect', { x: m.l + band * i + 1, y: m.t, width: band - 2, height: ph, rx: 6, class: 'bar-bg' }));
        var stack = svgEl('g', { class: 'bar-stack' });
        var acc = 0;
        r.values.forEach(function (v, si) {
          var y0 = y(acc), y1 = y(acc + v);
          var gap = si === 0 ? 0 : 2;
          var h = Math.max(0, y0 - y1 - gap);
          var isTop = si === r.values.length - 1;
          if (isTop) stack.appendChild(svgEl('path', { d: roundTop(cx - bw / 2, y1, bw, h, 4), class: 's' + (si + 1) }));
          else stack.appendChild(svgEl('rect', { x: cx - bw / 2, y: y1, width: bw, height: h, class: 's' + (si + 1) }));
          acc += v;
        });
        g.appendChild(stack);
        g.appendChild(svgEl('rect', { x: m.l + band * i, y: m.t, width: band, height: ph, class: 'bar-hit' }));
        if ((rows.length - 1 - i) % every === 0) {
          var tx = svgEl('text', { x: cx, y: H - 8, 'text-anchor': 'middle', class: 'axis-text' });
          tx.textContent = r.label;
          g.appendChild(tx);
        }
        g.addEventListener('pointerenter', function () { showTip(i, g); });
        g.addEventListener('pointerleave', hideTip);
        g.addEventListener('focus', function () { focusIndex = i; showTip(i, g); });
        g.addEventListener('blur', hideTip);
        g.addEventListener('keydown', function (e) {
          var next = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? rows.length - 1 : null;
          if (next === null) { if (e.key === 'Escape') hideTip(); return; }
          e.preventDefault();
          next = Math.max(0, Math.min(rows.length - 1, next));
          var cols = $$('.bar-col', svg);
          cols[i].setAttribute('tabindex', '-1');
          cols[next].setAttribute('tabindex', '0');
          cols[next].focus();
        });
        svg.appendChild(g);
      });
      var hadFocus = host.contains(document.activeElement);
      host.replaceChildren(svg, tip);
      tip.hidden = true;
      if (hadFocus) { var f = $$('.bar-col', svg)[focusIndex]; if (f) f.focus(); }
    }

    render();
    if ('ResizeObserver' in window) {
      var last = host.clientWidth;
      new ResizeObserver(function () { if (host.clientWidth !== last) { last = host.clientWidth; render(); } }).observe(host);
    }
  }

  /* ----------------------------------------------------------------
   * Today's arrivals: filter and one-click check-in.
   * ---------------------------------------------------------------- */
  function initArrivals() {
    var list = $('[data-arrivals]');
    if (!list) return;
    var buttons = $$('[data-arr-filter]');
    var empty = $('[data-arr-empty]');
    var filter = 'all';

    function apply() {
      var shown = 0;
      $$('.arrival', list).forEach(function (li) {
        var ok = filter === 'all' || (filter === 'vip' ? li.hasAttribute('data-vip') : li.getAttribute('data-state') === filter);
        li.hidden = !ok;
        if (ok) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    }
    function recount() {
      var all = $$('.arrival', list).length;
      var inNow = $$('.arrival[data-state="in"]', list).length;
      $$('[data-arr-in], [data-kpi-in]').forEach(function (n) { n.textContent = inNow; });
      var meter = $('[data-kpi-in-meter]');
      if (meter) {
        meter.firstElementChild.style.width = (inNow / all * 100).toFixed(1) + '%';
        meter.setAttribute('aria-label', inNow + ' of ' + all + ' arrivals checked in');
      }
    }

    buttons.forEach(function (b) {
      b.addEventListener('click', function () {
        filter = b.getAttribute('data-arr-filter');
        buttons.forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
        apply();
      });
    });

    list.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-checkin]');
      if (!btn || btn.disabled) return;
      var li = btn.closest('.arrival');
      var time = nowTime();
      li.setAttribute('data-state', 'in');
      var eta = $('.arrival-eta small', li);
      if (eta) eta.textContent = 'Arrived';
      var etaVal = $('.arrival-eta strong', li);
      if (etaVal) etaVal.textContent = time;
      var cell = $('[data-arrival-state]', li);
      cell.innerHTML = '<span class="state is-in" tabindex="-1">' + ICON.check + 'Checked in ' + time + '</span>';
      cell.firstChild.focus();
      recount();
      apply();
    });
    recount();
  }

  /* ----------------------------------------------------------------
   * Reservations table: search, filters, sorting, CSV export.
   * ---------------------------------------------------------------- */
  function initReservations() {
    var table = $('[data-res-table]');
    var form = $('[data-res-filters]');
    if (!table || !form) return;
    var tbody = table.tBodies[0];
    var count = $('[data-res-count]');
    var empty = $('[data-res-empty]');
    var sortKey = 'arrival', sortDir = 1;

    function rows() { return Array.prototype.slice.call(tbody.rows); }
    function apply() {
      var q = form.elements.q.value.trim().toLowerCase();
      var status = form.elements.status.value;
      var source = form.elements.source.value;
      var from = form.elements.from.value;
      var to = form.elements.to.value;
      var shown = 0, all = rows();
      all.forEach(function (tr) {
        var d = tr.dataset;
        var ok = (!q || tr.textContent.toLowerCase().indexOf(q) > -1) &&
          (!status || d.status === status) && (!source || d.source === source) &&
          (!from || d.arrival >= from) && (!to || d.arrival <= to);
        tr.hidden = !ok;
        if (ok) shown++;
      });
      if (count) count.textContent = 'Showing ' + shown + ' of ' + all.length + ' bookings';
      if (empty) empty.hidden = shown > 0;
    }
    function sort() {
      var sorted = rows().sort(function (a, b) {
        var x = a.dataset[sortKey], y = b.dataset[sortKey];
        if (sortKey === 'total') { x = Number(x); y = Number(y); }
        return (x > y ? 1 : x < y ? -1 : 0) * sortDir;
      });
      sorted.forEach(function (tr) { tbody.appendChild(tr); });
    }

    form.addEventListener('input', apply);
    form.addEventListener('change', apply);
    form.addEventListener('submit', function (e) { e.preventDefault(); apply(); });
    form.addEventListener('reset', function () { window.setTimeout(apply, 0); });
    var reset = $('[data-res-reset]');
    if (reset) reset.addEventListener('click', function () { form.reset(); form.elements.q.focus(); });

    $$('[data-sort]', table).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var key = btn.getAttribute('data-sort');
        sortDir = key === sortKey ? -sortDir : 1;
        sortKey = key;
        $$('th[aria-sort]', table).forEach(function (th) { th.setAttribute('aria-sort', 'none'); });
        btn.closest('th').setAttribute('aria-sort', sortDir === 1 ? 'ascending' : 'descending');
        sort();
      });
    });

    var q = new URLSearchParams(window.location.search).get('q');
    if (q) form.elements.q.value = q;
    apply();

    document.addEventListener('frontdesk:booking-added', apply);

    var exportBtn = $('[data-export-csv]');
    if (exportBtn) {
      exportBtn.addEventListener('click', function () {
        var head = ['Guest', 'Email', 'Confirmation', 'Room', 'Room type', 'Stay', 'Nights and guests', 'Source', 'Status', 'Total'];
        var lines = [head];
        rows().filter(function (tr) { return !tr.hidden; }).forEach(function (tr) {
          var c = tr.cells;
          var txt = function (node) { return node ? node.textContent.replace(/\s+/g, ' ').trim() : ''; };
          lines.push([
            txt($('strong', c[0])), tr.dataset.email || '', txt($('small', c[0])),
            txt($('strong', c[1])) || 'Unassigned', txt($('small', c[1])),
            txt($('.stay', c[2])).replace(/\s*→\s*(to\s*)?/, ' to '), txt($('small', c[2])),
            txt(c[3]), txt(c[4]), txt(c[5])
          ]);
        });
        var csv = lines.map(function (l) { return l.map(function (v) { return '"' + String(v).replace(/"/g, '""') + '"'; }).join(','); }).join('\r\n');
        var url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        var a = el('a', { href: url, download: 'harlow-reservations.csv' });
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      });
    }
  }

  /* ----------------------------------------------------------------
   * New booking: live price, validation, then add the row to the table.
   * ---------------------------------------------------------------- */
  function initBookingForm() {
    var form = $('[data-booking-form]');
    if (!form) return;
    var TAX = 0.1749;
    var f = form.elements;
    var success = $('[data-booking-success]');
    var out = function (name) { return $('[data-price-' + name + ']'); };
    var newRow = null;

    function nightsBetween(a, d) { return a && d ? Math.round((Date.parse(d) - Date.parse(a)) / DAY) : 0; }
    function quote() {
      var nights = Math.max(0, nightsBetween(f.arrival.value, f.departure.value));
      var opt = f.type.selectedOptions[0];
      var base = Number(opt.getAttribute('data-rate'));
      var typeName = opt.textContent.split('·')[0].trim();
      var plan = form.querySelector('input[name="plan"]:checked');
      var adj = plan.getAttribute('data-adj');
      var rate = adj.slice(-1) === '%' ? base * (1 + parseFloat(adj) / 100) : base + parseFloat(adj);
      rate = Math.round(rate * 100) / 100;
      var roomTotal = rate * nights;
      var tax = Math.round(roomTotal * TAX * 100) / 100;
      var extras = $$('input[name="extra"]:checked', form).reduce(function (s, x) {
        return s + Number(x.getAttribute('data-price')) * (x.getAttribute('data-per') === 'night' ? nights : 1);
      }, 0);
      return { nights: nights, rate: rate, roomTotal: roomTotal, tax: tax, extras: extras, total: roomTotal + tax + extras, typeName: typeName, planName: plan.parentElement.querySelector('strong').textContent, planCode: plan.value };
    }
    function paint() {
      var q = quote();
      out('room').textContent = q.typeName + ' · ' + q.planName;
      out('dates').textContent = q.nights > 0
        ? fmtDate(isoToDate(f.arrival.value)) + ' → ' + fmtDate(isoToDate(f.departure.value)) + ' · ' + q.nights + (q.nights === 1 ? ' night' : ' nights')
        : 'Choose a departure after the arrival date';
      out('rate-label').textContent = q.nights + (q.nights === 1 ? ' night' : ' nights') + ' × ' + money(q.rate);
      out('room-total').textContent = money(q.roomTotal);
      out('tax').textContent = money(q.tax);
      out('extras').textContent = money(q.extras);
      out('total').textContent = money(q.total);
      out('deposit').textContent = q.planCode === 'ADV'
        ? 'Advance purchase: ' + money(q.total) + ' is charged today.'
        : 'Deposit today: first night with tax, ' + money(q.nights ? q.rate * (1 + TAX) : 0) + '.';
    }
    function setError(field, msg) {
      field.classList.toggle('is-invalid', !!msg);
      field.setAttribute('aria-invalid', msg ? 'true' : 'false');
      var holder = document.getElementById(field.id + '-err');
      if (holder) holder.textContent = msg || '';
    }
    function validate() {
      var errors = [];
      var check = function (field, msg) { setError(field, msg); if (msg) errors.push(field); };
      var min = f.arrival.getAttribute('min');
      check(f.arrival, !f.arrival.value ? 'Choose an arrival date.' : (min && f.arrival.value < min ? 'Arrival can’t be before the business date.' : ''));
      var n = nightsBetween(f.arrival.value, f.departure.value);
      check(f.departure, !f.departure.value ? 'Choose a departure date.' : n < 1 ? 'Departure must be after arrival.' : n > 30 ? 'Stays over 30 nights go through the long-stay desk.' : '');
      var max = Number(f.type.selectedOptions[0].getAttribute('data-max'));
      var guests = Number(f.adults.value || 0) + Number(f.children.value || 0);
      check(f.type, guests > max ? 'A ' + f.type.selectedOptions[0].textContent.split('·')[0].trim() + ' sleeps up to ' + max + ' guests.' : '');
      check(f.first, f.first.value.trim() ? '' : 'Enter the guest’s first name.');
      check(f.last, f.last.value.trim() ? '' : 'Enter the guest’s last name.');
      check(f.email, !f.email.value.trim() ? 'Enter an email for the confirmation.' : (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.value.trim()) ? '' : 'That email doesn’t look right.'));
      return errors;
    }
    function addRow(id, q) {
      var table = $('[data-res-table]');
      if (!table) return null;
      var first = f.first.value.trim(), last = f.last.value.trim(), email = f.email.value.trim();
      var a = isoToDate(f.arrival.value), d = isoToDate(f.departure.value);
      var initials = (first[0] + last[0]).toUpperCase();
      var guestsText = f.adults.value + (Number(f.adults.value) === 1 ? ' adult' : ' adults') + (Number(f.children.value) ? ', ' + f.children.value + (Number(f.children.value) === 1 ? ' child' : ' children') : '');
      var tr = el('tr', { 'data-status': 'confirmed', 'data-source': f.source.value, 'data-arrival': f.arrival.value, 'data-total': q.total.toFixed(2), 'data-name': last + ' ' + first, 'data-email': email, class: 'is-new' }, [
        el('td', { 'data-label': 'Guest' }, [el('span', { class: 'cell-guest' }, [el('span', { class: 'avatar avatar-sm', 'aria-hidden': 'true', text: initials }), el('span', {}, [el('strong', { text: first + ' ' + last }), el('small', { class: 'mono', text: id })])])]),
        el('td', { 'data-label': 'Room' }, [el('span', { class: 'muted', text: 'Unassigned' }), el('small', { class: 'd-block', text: q.typeName })]),
        el('td', { 'data-label': 'Stay' }, [el('span', { class: 'stay', text: fmtDate(a) + ' → ' + fmtDate(d) }), el('small', { class: 'd-block', text: q.nights + (q.nights === 1 ? ' night' : ' nights') + ' · ' + guestsText })]),
        el('td', { 'data-label': 'Source', text: f.source.value }),
        el('td', { 'data-label': 'Status' }, [el('span', { class: 'badge-state is-confirmed', text: 'Confirmed' })]),
        el('td', { 'data-label': 'Total', class: 'num', text: money(q.total) })
      ]);
      table.tBodies[0].insertBefore(tr, table.tBodies[0].firstChild);
      document.dispatchEvent(new CustomEvent('frontdesk:booking-added'));
      return tr;
    }

    f.arrival.addEventListener('change', function () {
      if (!f.arrival.value) return;
      var next = new Date(Date.parse(f.arrival.value) + DAY).toISOString().slice(0, 10);
      f.departure.min = next;
      if (f.departure.value && f.departure.value <= f.arrival.value) f.departure.value = next;
    });
    form.addEventListener('input', function (e) {
      if (e.target.classList && e.target.classList.contains('is-invalid')) setError(e.target, '');
      if (e.target === f.adults || e.target === f.children) setError(f.type, '');
      paint();
    });
    form.addEventListener('change', paint);
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var errors = validate();
      if (errors.length) { errors[0].focus(); return; }
      var q = quote();
      var id = 'HLW-' + (41900 + Math.floor(Math.random() * 99));
      newRow = addRow(id, q);
      $('[data-success-id]', success).textContent = id;
      $('[data-success-text]', success).textContent = f.first.value.trim() + ' ' + f.last.value.trim() + ' · ' + q.typeName + ' · ' +
        fmtDate(isoToDate(f.arrival.value)) + ' → ' + fmtDate(isoToDate(f.departure.value)) + ' · ' + money(q.total) +
        '. It lives on this page only; connect the form to your booking system to save it.';
      form.hidden = true;
      success.hidden = false;
      success.focus();
    });
    var again = $('[data-booking-again]');
    if (again) again.addEventListener('click', function () {
      form.reset();
      $$('.is-invalid', form).forEach(function (x) { setError(x, ''); });
      success.hidden = true;
      form.hidden = false;
      paint();
      f.first.focus();
    });
    var view = $('[data-success-view]');
    if (view) view.addEventListener('click', function (e) {
      if (!newRow) return;
      e.preventDefault();
      newRow.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    });
    paint();
  }

  /* ----------------------------------------------------------------
   * Tape chart: rooms × 14 nights, bookings drawn as bars from the JSON
   * in #tape-data. A bar opens the booking in a <dialog>.
   * ---------------------------------------------------------------- */
  function initTapeChart() {
    var tape = $('[data-tape]');
    var dataEl = document.getElementById('tape-data');
    if (!tape || !dataEl) return;
    var data = JSON.parse(dataEl.textContent);
    var base = Date.parse(data.businessDate + 'T00:00:00Z');
    var DAYS = 14, MIN_OFF = -7, MAX_OFF = 14;
    var offset = 0;
    var floorSel = $('[data-tape-floor]'), typeSel = $('[data-tape-type]');
    var label = $('[data-tape-label]');
    var prev = $('[data-tape-prev]'), next = $('[data-tape-next]'), today = $('[data-tape-today]');
    var dialog = document.getElementById('booking-dialog');
    var STATUS = { in: 'In house', arr: 'Arriving today', conf: 'Confirmed', tent: 'Tentative', out: 'Departed' };
    var BADGE = { in: 'is-checked-in', arr: 'is-confirmed', conf: 'is-confirmed', tent: 'is-tentative', out: 'is-checked-out' };

    var rooms = data.rooms.map(function (r) { return { no: r[0], type: r[1], floor: Math.floor(r[0] / 100) }; });
    var bookings = data.bookings.map(function (b) {
      return { id: b[0], room: b[1], start: b[2], end: b[3], first: b[4], last: b[5], status: b[6], adults: b[7], children: b[8], rate: b[9], source: b[10], notes: b[11] };
    });
    var byId = {};
    bookings.forEach(function (b) { byId[b.id] = b; });
    var blocks = data.blocks.map(function (b) { return { room: b[0], start: b[1], end: b[2], reason: b[3] }; });
    var dayDate = function (d) { return new Date(base + d * DAY); };

    function render() {
      var floor = floorSel ? floorSel.value : '', type = typeSel ? typeSel.value : '';
      var visible = rooms.filter(function (r) { return (!floor || String(r.floor) === floor) && (!type || r.type === type); });
      var set = {};
      visible.forEach(function (r) { set[r.no] = true; });
      var frag = document.createDocumentFragment();

      var bg = el('div', { class: 'tape-bg', 'aria-hidden': 'true' });
      var head = el('div', { class: 'tape-head' }, [el('div', { class: 'tape-stub', text: 'Room' })]);
      var headCells = el('div', { class: 'tape-cells' });
      var occ = el('div', { class: 'tape-occ' }, [el('div', { class: 'tape-stub', text: 'Sold' })]);
      var occCells = el('div', { class: 'tape-cells' });
      for (var i = 0; i < DAYS; i++) {
        var d = offset + i, date = dayDate(d), dow = date.getUTCDay();
        var weekend = dow === 5 || dow === 6;
        bg.appendChild(el('span', { class: (weekend ? 'is-weekend' : '') + (d === 0 ? ' is-today' : '') }));
        var cell = el('div', { class: 'tape-day' + (d === 0 ? ' is-today' : '') }, [el('small', { text: DOW[dow] }), el('strong', { text: String(date.getUTCDate()) })]);
        if (date.getUTCDate() === 1 || i === 0) cell.appendChild(el('span', { class: 'tape-month', text: MON[date.getUTCMonth()] }));
        headCells.appendChild(cell);
        var sold = bookings.filter(function (b) { return set[b.room] && b.start <= d && b.end > d; }).length;
        var pct = visible.length ? Math.round(sold / visible.length * 100) : 0;
        occCells.appendChild(el('div', { class: 'tape-occ-cell', title: sold + ' of ' + visible.length + ' rooms sold' }, [
          el('span', { text: pct + '%' }),
          el('span', { class: 'meter', 'aria-hidden': 'true' }, [el('span', { style: 'width:' + pct + '%' })])
        ]));
      }
      head.appendChild(headCells);
      occ.appendChild(occCells);
      frag.appendChild(bg);
      frag.appendChild(head);
      frag.appendChild(occ);

      var place = function (s, e) {
        var a = s - offset + 0.5, b = e - offset + 0.5;
        var l = Math.max(a, 0), r = Math.min(b, DAYS);
        if (r - l < 0.2) return null;
        return { left: l / DAYS * 100, width: (r - l) / DAYS * 100, days: r - l, cutL: a < 0, cutR: b > DAYS };
      };

      var lastFloor = null;
      visible.forEach(function (room) {
        if (room.floor !== lastFloor) {
          lastFloor = room.floor;
          var n = visible.filter(function (r) { return r.floor === room.floor; }).length;
          frag.appendChild(el('div', { class: 'tape-floor' }, [el('div', { class: 'tape-stub', text: 'Floor ' + room.floor + ' · ' + n + ' rooms' }), el('div')]));
        }
        var track = el('div', { class: 'tape-track' });
        bookings.forEach(function (b) {
          if (b.room !== room.no || b.start >= offset + DAYS || b.end < offset) return;
          var p = place(b.start, b.end);
          if (!p) return;
          var name = b.first + ' ' + b.last;
          var bar = el('button', {
            type: 'button', class: 'tape-bar is-' + b.status + (p.cutL ? ' cut-l' : '') + (p.cutR ? ' cut-r' : '') + (p.days < 0.8 ? ' is-tiny' : ''),
            style: 'left:calc(' + p.left.toFixed(3) + '% + 2px);width:calc(' + p.width.toFixed(3) + '% - 4px)',
            'data-id': b.id, title: name,
            'aria-label': name + ', room ' + room.no + ', ' + fmtDate(dayDate(b.start)) + ' to ' + fmtDate(dayDate(b.end)) + ', ' + STATUS[b.status]
          }, [el('span', { text: p.days < 0.8 ? '' : p.days < 1.6 ? b.last : b.first.charAt(0) + '. ' + b.last })]);
          track.appendChild(bar);
        });
        blocks.forEach(function (k) {
          if (k.room !== room.no || k.start >= offset + DAYS || k.end < offset) return;
          var p = place(k.start, k.end);
          if (!p) return;
          track.appendChild(el('span', {
            class: 'tape-bar is-ooo' + (p.cutL ? ' cut-l' : '') + (p.cutR ? ' cut-r' : ''), role: 'img',
            style: 'left:calc(' + p.left.toFixed(3) + '% + 2px);width:calc(' + p.width.toFixed(3) + '% - 4px)',
            'aria-label': 'Room ' + room.no + ' out of order until ' + fmtDate(dayDate(k.end)) + ': ' + k.reason, title: k.reason
          }, [el('span', { html: ICON.wrench }), el('span', { text: 'Out of order' })]));
        });
        frag.appendChild(el('div', { class: 'tape-row' }, [
          el('div', { class: 'tape-stub' }, [el('strong', { text: String(room.no) }), el('small', { text: data.types[room.type] })]),
          track
        ]));
      });
      if (!visible.length) frag.appendChild(el('p', { class: 'tape-empty', text: 'No rooms match these filters.' }));
      tape.replaceChildren(frag);

      if (label) label.textContent = fmtDate(dayDate(offset)) + ' – ' + fmtDate(dayDate(offset + DAYS - 1));
      if (prev) prev.disabled = offset <= MIN_OFF;
      if (next) next.disabled = offset >= MAX_OFF;
    }

    function move(delta) { offset = Math.max(MIN_OFF, Math.min(MAX_OFF, offset + delta)); render(); }
    if (prev) prev.addEventListener('click', function () { move(-7); if (prev.disabled) next.focus(); });
    if (next) next.addEventListener('click', function () { move(7); if (next.disabled) prev.focus(); });
    if (today) today.addEventListener('click', function () { offset = 0; render(); });
    if (floorSel) floorSel.addEventListener('change', render);
    if (typeSel) typeSel.addEventListener('change', render);

    /* booking dialog */
    var opener = null, current = null;
    function fill(b) {
      var set = function (key, val) { var n = $('[data-bd-' + key + ']', dialog); if (n) n.textContent = val; };
      var room = rooms.filter(function (r) { return r.no === b.room; })[0];
      set('avatar', (b.first.charAt(0) + b.last.charAt(0)).toUpperCase());
      set('conf', b.id);
      set('name', b.first + ' ' + b.last);
      var st = $('[data-bd-status]', dialog);
      st.replaceChildren(el('span', { class: 'badge-state ' + BADGE[b.status], text: STATUS[b.status] }));
      set('room', b.room + ' · ' + data.types[room.type]);
      set('guests', b.adults + (b.adults === 1 ? ' adult' : ' adults') + (b.children ? ', ' + b.children + (b.children === 1 ? ' child' : ' children') : ''));
      set('in', fmtDate(dayDate(b.start)) + ' · from 15:00');
      set('out', fmtDate(dayDate(b.end)) + ' · by 12:00');
      set('rate', money(b.rate));
      set('total', money(b.rate * (b.end - b.start)));
      set('source', b.source);
      set('nights', String(b.end - b.start));
      set('notes', b.notes || '');
      set('done', '');
      var action = $('[data-bd-action]', dialog);
      action.hidden = !(b.status === 'arr' || b.status === 'tent');
      action.textContent = b.status === 'arr' ? 'Check in' : 'Confirm booking';
    }
    tape.addEventListener('click', function (e) {
      var bar = e.target.closest('button.tape-bar');
      if (!bar || !dialog) return;
      current = byId[bar.getAttribute('data-id')];
      if (!current) return;
      opener = bar;
      fill(current);
      if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
    });
    if (dialog) {
      var close = function () { if (typeof dialog.close === 'function') dialog.close(); else dialog.removeAttribute('open'); };
      $$('[data-bd-close]', dialog).forEach(function (b) { b.addEventListener('click', close); });
      dialog.addEventListener('click', function (e) { if (e.target === dialog) close(); });
      dialog.addEventListener('close', function () {
        if (opener && document.body.contains(opener)) opener.focus();
        else if (current) { var again = tape.querySelector('[data-id="' + current.id + '"]'); if (again) again.focus(); }
      });
      var action = $('[data-bd-action]', dialog);
      action.addEventListener('click', function () {
        if (!current) return;
        var msg = current.status === 'arr' ? 'Checked in at ' + nowTime() + '.' : 'Booking confirmed.';
        current.status = current.status === 'arr' ? 'in' : 'conf';
        render();
        fill(current);
        $('[data-bd-done]', dialog).textContent = msg;
        opener = null;
        $('[data-bd-close]', dialog).focus();
      });
    }
    render();
  }

  /* ----------------------------------------------------------------
   * Room board: status filters, clean/dirty switch, housekeeper select.
   * ---------------------------------------------------------------- */
  function initRoomBoard() {
    var cards = $$('.room-card');
    if (!cards.length) return;
    var tiles = $$('[data-room-filter]');
    var find = $('[data-room-find]');
    var who = $('[data-room-attendant]');
    var count = $('[data-room-count]');
    var empty = $('[data-room-empty]');
    var filter = 'all';
    var announce = function (msg) { if (count) count.textContent = msg; };

    function recount() {
      var c = { occupied: 0, clean: 0, dirty: 0, ooo: 0 }, occClean = 0;
      cards.forEach(function (card) {
        c[card.dataset.cat]++;
        if (card.dataset.cat === 'occupied' && card.dataset.hk === 'clean') occClean++;
      });
      Object.keys(c).forEach(function (k) { var n = $('[data-count="' + k + '"]'); if (n) n.textContent = c[k]; });
      var split = $('[data-occ-split]');
      if (split) split.textContent = occClean + ' clean · ' + (c.occupied - occClean) + ' to service';
      $$('.floor').forEach(function (floor) {
        var fc = { occupied: 0, clean: 0, dirty: 0, ooo: 0 };
        $$('.room-card', floor).forEach(function (card) { fc[card.dataset.cat]++; });
        var stats = $('[data-floor-stats]', floor);
        if (stats) stats.textContent = fc.occupied + ' occupied · ' + fc.clean + ' clean · ' + fc.dirty + ' dirty' + (fc.ooo ? ' · ' + fc.ooo + ' out of order' : '');
      });
    }
    function apply(silent) {
      var q = find ? find.value.trim() : '';
      var att = who ? who.value : '';
      var shown = 0;
      cards.forEach(function (card) {
        var ok = (filter === 'all' || card.dataset.cat === filter) &&
          (!q || card.dataset.room.indexOf(q) === 0) &&
          (!att || $('[data-hk-assign]', card).value === att);
        card.hidden = !ok;
        if (ok) shown++;
      });
      $$('.floor').forEach(function (floor) { floor.hidden = !$$('.room-card:not([hidden])', floor).length; });
      if (empty) empty.hidden = shown > 0;
      if (!silent) announce('Showing ' + shown + (shown === 1 ? ' room' : ' rooms'));
    }

    tiles.forEach(function (t) {
      t.addEventListener('click', function () {
        filter = t.getAttribute('data-room-filter');
        tiles.forEach(function (x) { x.setAttribute('aria-pressed', String(x === t)); });
        apply();
      });
    });
    if (find) find.addEventListener('input', function () { apply(); });
    if (who) who.addEventListener('change', function () { apply(); });
    var reset = $('[data-room-reset]');
    if (reset) reset.addEventListener('click', function () {
      filter = 'all';
      tiles.forEach(function (x) { x.setAttribute('aria-pressed', String(x.getAttribute('data-room-filter') === 'all')); });
      if (find) find.value = '';
      if (who) who.value = '';
      apply();
    });

    document.addEventListener('click', function (e) {
      var sw = e.target.closest('[data-hk-toggle]');
      if (!sw || sw.disabled) return;
      var card = sw.closest('.room-card');
      var clean = sw.getAttribute('aria-checked') !== 'true';
      sw.setAttribute('aria-checked', String(clean));
      $('[data-hk-text]', sw).textContent = clean ? 'Clean' : 'Dirty';
      card.dataset.hk = clean ? 'clean' : 'dirty';
      if (card.dataset.occ === 'vacant') {
        card.classList.remove('is-' + card.dataset.cat);
        card.dataset.cat = card.dataset.hk;
        card.classList.add('is-' + card.dataset.cat);
      }
      card.classList.remove('is-flash');
      void card.offsetWidth;
      card.classList.add('is-flash');
      recount();
      apply(true);
      announce('Room ' + card.dataset.room + ' marked ' + card.dataset.hk);
    });
    document.addEventListener('change', function (e) {
      var sel = e.target.closest('[data-hk-assign]');
      if (!sel) return;
      var card = sel.closest('.room-card');
      announce('Room ' + card.dataset.room + (sel.value ? ' assigned to ' + sel.selectedOptions[0].textContent : ' unassigned'));
      if (who && who.value) apply(true);
    });
    recount();
  }

  /* ----------------------------------------------------------------
   * Guest profiles: list/detail with search and filters.
   * ---------------------------------------------------------------- */
  function initGuests() {
    var list = $('[data-guest-list]');
    if (!list) return;
    var items = $$('.guest-item', list);
    var profiles = $$('.guest-profile');
    var search = $('[data-guest-search]');
    var filters = $$('[data-guest-filter]');
    var empty = $('[data-guest-empty]');
    var filter = '';

    function show(id, move) {
      items.forEach(function (a) {
        var on = a.getAttribute('data-guest') === id;
        a.classList.toggle('is-active', on);
        if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      });
      profiles.forEach(function (p) { p.classList.toggle('is-active', p.id === 'guest-' + id); });
      if (move) {
        var p = document.getElementById('guest-' + id);
        if (window.matchMedia('(max-width: 991.98px)').matches) p.scrollIntoView({ block: 'start' });
        p.focus({ preventScroll: true });
      }
    }
    function apply() {
      var q = search ? search.value.trim().toLowerCase() : '';
      var shown = 0;
      items.forEach(function (a) {
        var ok = (!q || a.getAttribute('data-name').indexOf(q) > -1) && (!filter || a.getAttribute('data-filter').split(' ').indexOf(filter) > -1);
        a.parentElement.hidden = !ok;
        if (ok) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    }

    items.forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var id = a.getAttribute('data-guest');
        show(id, true);
        if (window.history && history.replaceState) history.replaceState(null, '', '#guest-' + id);
      });
    });
    if (search) search.addEventListener('input', apply);
    filters.forEach(function (b) {
      b.addEventListener('click', function () {
        filter = b.getAttribute('data-guest-filter');
        filters.forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
        apply();
      });
    });
    function fromHash() {
      var id = window.location.hash.replace('#guest-', '');
      return items.some(function (a) { return a.getAttribute('data-guest') === id; }) ? id : null;
    }
    window.addEventListener('hashchange', function () { var id = fromHash(); if (id) show(id, true); });
    show(fromHash() || items[0].getAttribute('data-guest'), false);
  }

  /* ----------------------------------------------------------------
   * Housekeeping: tick tasks, live progress by shift, floor and attendant.
   * ---------------------------------------------------------------- */
  function initHousekeeping() {
    var tasks = $$('.task');
    if (!tasks.length) return;
    var who = $('[data-hk-who]');
    var hide = $('[data-hk-hide]');
    var count = $('[data-hk-count]');
    var ring = $('[data-hk-ring]');
    var pct = function (d, n) { return n ? Math.round(d / n * 100) : 0; };
    var minutes = function (li) { var m = /(\d+) min/.exec($('.task-what small', li).textContent); return m ? Number(m[1]) : 0; };

    function update() {
      var done = tasks.filter(function (t) { return $('.task-check', t).checked; });
      tasks.forEach(function (t) { t.classList.toggle('is-done', $('.task-check', t).checked); });
      var p = pct(done.length, tasks.length);
      if (ring) {
        ring.style.setProperty('--p', p);
        ring.setAttribute('aria-valuenow', done.length);
        ring.setAttribute('aria-valuetext', done.length + ' of ' + tasks.length + ' tasks done');
        $('[data-hk-pct]', ring).textContent = p + '%';
        $('[data-hk-done]', ring).textContent = done.length;
      }
      $$('[data-kind-row]').forEach(function (row) {
        var kind = row.getAttribute('data-kind-row');
        var all = tasks.filter(function (t) { return t.dataset.kind === kind; });
        var d = all.filter(function (t) { return t.classList.contains('is-done'); }).length;
        $('[data-kind-done]', row).textContent = d;
        $('.meter > span', row).style.width = pct(d, all.length) + '%';
      });
      $$('[data-team]').forEach(function (row) {
        var id = row.getAttribute('data-team');
        var all = tasks.filter(function (t) { return t.dataset.attendant === id; });
        var open = all.filter(function (t) { return !t.classList.contains('is-done'); });
        $('[data-team-done]', row).textContent = all.length - open.length;
        $('[data-team-left]', row).textContent = open.reduce(function (s, t) { return s + minutes(t); }, 0);
        $('.meter > span', row).style.width = pct(all.length - open.length, all.length) + '%';
      });
      $$('[data-hk-floor]').forEach(function (floor) {
        var all = $$('.task', floor);
        var d = all.filter(function (t) { return t.classList.contains('is-done'); }).length;
        $('[data-floor-done]', floor).textContent = d;
        var meter = $('[data-floor-meter]', floor);
        meter.setAttribute('aria-valuenow', d);
        meter.firstElementChild.style.width = pct(d, all.length) + '%';
      });
      if (count) count.textContent = (tasks.length - done.length) + (tasks.length - done.length === 1 ? ' task open' : ' tasks open');
      apply();
    }
    function apply() {
      var id = who ? who.value : '';
      var hideDone = hide ? hide.checked : false;
      tasks.forEach(function (t) { t.hidden = (id && t.dataset.attendant !== id) || (hideDone && t.classList.contains('is-done')); });
      $$('[data-hk-floor]').forEach(function (floor) {
        var note = $('[data-floor-empty]', floor);
        if (note) note.hidden = !!$$('.task:not([hidden])', floor).length;
      });
      $$('[data-team]').forEach(function (row) { row.classList.toggle('is-dim', !!id && row.getAttribute('data-team') !== id); });
    }

    document.addEventListener('change', function (e) {
      if (e.target.classList && e.target.classList.contains('task-check')) update();
    });
    if (who) who.addEventListener('change', apply);
    if (hide) hide.addEventListener('change', apply);
    var print = $('[data-print]');
    if (print) print.addEventListener('click', function () { window.print(); });
    update();
  }

  /* ----------------------------------------------------------------
   * Sign-in: validation, show/hide password, password reset panel.
   * ---------------------------------------------------------------- */
  function initLogin() {
    var form = $('[data-login-form]');
    if (!form) return;
    var email = form.elements.email, pass = form.elements.password;
    var validEmail = function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()); };
    function setError(field, msg) {
      field.classList.toggle('is-invalid', !!msg);
      field.setAttribute('aria-invalid', msg ? 'true' : 'false');
      var holder = document.getElementById(field.id + '-err');
      if (holder) holder.textContent = msg || '';
    }
    form.addEventListener('input', function (e) { if (e.target.classList.contains('is-invalid')) setError(e.target, ''); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var eMsg = !email.value.trim() ? 'Enter your staff email.' : validEmail(email.value) ? '' : 'That email doesn’t look right.';
      var pMsg = !pass.value ? 'Enter your password.' : pass.value.length < 8 ? 'Passwords are at least 8 characters.' : '';
      setError(email, eMsg);
      setError(pass, pMsg);
      if (eMsg) { email.focus(); return; }
      if (pMsg) { pass.focus(); return; }
      var ok = $('[data-login-success]');
      form.hidden = true;
      var panel = $('[data-reset-panel]');
      if (panel) panel.hidden = true;
      ok.hidden = false;
      ok.focus();
      window.setTimeout(function () { window.location.href = 'index.html'; }, 1200);
    });

    var toggle = $('[data-pass-toggle]');
    if (toggle) toggle.addEventListener('click', function () {
      var show = pass.type === 'password';
      pass.type = show ? 'text' : 'password';
      toggle.setAttribute('aria-pressed', String(show));
      toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });

    var resetToggle = $('[data-reset-toggle]');
    var panel = $('[data-reset-panel]');
    if (resetToggle && panel) {
      resetToggle.addEventListener('click', function () {
        var open = panel.hidden;
        panel.hidden = !open;
        resetToggle.setAttribute('aria-expanded', String(open));
        if (open) { var r = $('#reset-email'); if (!r.value && email.value) r.value = email.value; r.focus(); }
      });
      var resetForm = $('[data-reset-form]');
      resetForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var r = $('#reset-email');
        var msg = validEmail(r.value) ? '' : 'Enter the email you sign in with.';
        setError(r, msg);
        $('[data-reset-done]').hidden = !!msg;
        if (msg) r.focus();
      });
    }
  }

  function init() {
    initTheme();
    initPropertySwitch();
    initNotifications();
    initSearchShortcut();
    initSparklines();
    initRevenueChart();
    initArrivals();
    initReservations();
    initBookingForm();
    initTapeChart();
    initRoomBoard();
    initGuests();
    initHousekeeping();
    initLogin();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
