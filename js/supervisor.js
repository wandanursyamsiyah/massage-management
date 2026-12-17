(function () {
  'use strict';
  var U = window.UI, el = U.el, A = function () { return App.api.apply(null, arguments); };
  function $(id) { return document.getElementById(id); }
  var btn = function (text, cls, fn) { var b = el('button', { class: 'btn ' + (cls || ''), type: 'button', text: text }); if (fn) b.addEventListener('click', fn); return b; };

  // ---------------- Dashboard
  function dashboard() {
    if (!$('st-present')) return;
    A('GET', '/api/attendance/monitor').then(function (d) {
      $('st-present').textContent = d.summary.hadir; $('st-late').textContent = d.summary.terlambat; $('st-belum').textContent = d.summary.belum;
      var host = $('dash-att'); host.textContent = '';
      if (!d.rows.length) host.appendChild(el('p', { class: 'mu', text: 'Belum ada terapis aktif.' }));
      d.rows.slice(0, 8).forEach(function (r) {
        host.appendChild(el('div', { class: 'li' }, [el('span', { text: r.name + (r.shift ? ' · ' + r.shift : '') }), U.chip(r.status)]));
      });
      if (d.rows.length > 8) { var more = btn('Lihat semua', 'b2 s'); more.dataset.go = 'monitoring'; host.appendChild(more); }
    }).catch(function () {});
  }

  // ---------------- Monitoring
  function monitoring() {
    var host = $('mon'); if (!host) return;
    var st = { tab: 0, date: null, month: null, shift: '' }, last = null, csvRows = [];
    function load() {
      var url = st.tab === 0 ? '/api/attendance/monitor' + (st.date ? '?date=' + st.date : '') : '/api/attendance/monthly' + (st.month ? '?month=' + st.month : '');
      A('GET', url).then(function (d) { last = d; if (st.tab === 0) st.date = d.date; else st.month = d.month; render(); }).catch(function (e) { U.msg(host, e.message, true); });
    }
    function render() {
      host.textContent = '';
      var box = el('div', { class: 'stack', style: 'gap:16px' });
      var tabs = el('div', { class: 'tabs' }, ['Hari ini', 'Rekap bulanan'].map(function (t, i) {
        var b = el('button', { type: 'button', class: i === st.tab ? 'on' : '', text: t });
        b.addEventListener('click', function () { st.tab = i; last = null; load(); }); return b;
      }));
      box.appendChild(tabs);
      if (!last) { host.appendChild(box); return; }
      if (st.tab === 0) {
        var di = el('input', { class: 'in', type: 'date', value: st.date });
        di.addEventListener('change', function () { if (di.value) { st.date = di.value; load(); } });
        var names = []; last.rows.forEach(function (r) { if (r.shift && names.indexOf(r.shift) < 0) names.push(r.shift); });
        var sf = el('select', { class: 'in' }, [el('option', { value: '', text: 'Semua' })].concat(names.map(function (n) { return el('option', { value: n, text: n }); })));
        sf.value = st.shift; sf.addEventListener('change', function () { st.shift = sf.value; render(); });
        box.appendChild(el('div', { class: 'card' }, [el('div', { class: 'grid2' }, [el('label', { class: 'fld' }, ['Tanggal', di]), el('label', { class: 'fld' }, ['Shift', sf])])]));
        var rows = last.rows.filter(function (r) { return !st.shift || r.shift === st.shift; });
        csvRows = [['Terapis', 'Shift', 'Check-in', 'Check-out', 'Status', 'Terlambat (menit)']].concat(rows.map(function (r) { return [r.name, r.shift || '', r.check_in || '', r.check_out || '', U.statusLabel(r.status), r.late_minutes || 0]; }));
        if (!rows.length) box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Tidak ada data. Tambahkan terapis di Master data dan atur jadwalnya.' })]));
        else box.appendChild(U.table(['Terapis', 'Shift', 'Check-in', 'Check-out', 'Status', 'Terlambat'], rows.map(function (r) {
          return [r.name, r.shift ? r.shift + ' (' + r.hours + ')' : '–', r.check_in || '--:--', r.check_out || '--:--', U.chip(r.status), r.late_minutes ? r.late_minutes + ' menit' : '–'];
        })));
      } else {
        var mi = el('input', { class: 'in', type: 'month', value: st.month });
        mi.addEventListener('change', function () { if (mi.value) { st.month = mi.value; load(); } });
        box.appendChild(el('div', { class: 'card' }, [el('label', { class: 'fld' }, ['Bulan', mi])]));
        csvRows = [['Terapis', 'Tepat waktu', 'Terlambat', 'Cuti/Sakit', 'Unpaid leave', 'Tidak hadir']].concat(last.rows.map(function (r) { return [r.name, r.hadir, r.terlambat, r.cuti_sakit, r.unpaid, r.tidak_hadir]; }));
        box.appendChild(U.table(['Terapis', 'Tepat waktu', 'Terlambat', 'Cuti / sakit', 'Unpaid leave', 'Tidak hadir'], last.rows.map(function (r) { return [r.name, r.hadir, r.terlambat, r.cuti_sakit, r.unpaid, r.tidak_hadir]; })));
      }
      host.appendChild(box);
    }
    var ex = $('export-mon');
    if (ex) ex.addEventListener('click', function () { if (csvRows.length) U.download('absensi-' + (st.tab === 0 ? st.date : st.month) + '.csv', U.csv(csvRows)); });
    window.addEventListener('hashchange', function () { if (location.hash === '#monitoring') load(); });
    render(); load();
  }

  // ---------------- Atur jadwal
  function schedule() {
    var host = $('sched'); if (!host) return;
    var data = null, start = null, flash = null;
    function load(s) {
      A('GET', '/api/schedule' + (s ? '?start=' + s : '')).then(function (d) { data = d; start = d.start; render(); if (flash) { U.msg(host, flash[0], flash[1]); flash = null; } })
        .catch(function (e) { U.msg(host, e.message, true); });
    }
    function selects() { return Array.prototype.slice.call(host.querySelectorAll('select[data-tid]')); }
    function render() {
      host.textContent = '';
      var box = el('div', { class: 'stack', style: 'gap:16px' });
      var prev = btn('‹', 'b2', function () { load(U.addDays(start, -7)); }); prev.setAttribute('aria-label', 'Minggu sebelumnya');
      var next = btn('›', 'b2', function () { load(U.addDays(start, 7)); }); next.setAttribute('aria-label', 'Minggu berikutnya');
      box.appendChild(el('div', { class: 'row' }, [prev, el('b', { text: U.range(data.days[0], data.days[6]) }), next]));
      if (!data.therapists.length) { box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Belum ada terapis aktif. Tambahkan dulu di Master data → Terapis.' })])); host.appendChild(box); return; }
      if (!data.shifts.some(function (s) { return s.active; })) box.appendChild(el('div', { class: 'msg err', text: 'Belum ada shift aktif. Buat dulu di Master data → Shift.' }));
      var rows = data.therapists.map(function (t) {
        var cells = [t.name + ' (' + t.code + ')'];
        data.days.forEach(function (day) {
          var cur = data.cells[t.id + '|' + day] || '';
          var sel = el('select', { class: 'in', 'aria-label': t.name + ' ' + U.dayLabel(day) }, [el('option', { value: '', text: 'Libur' })]);
          data.shifts.forEach(function (s) { if (s.active || String(s.id) === String(cur)) sel.appendChild(el('option', { value: s.id, text: s.name + (s.active ? '' : ' (nonaktif)') })); });
          sel.value = cur; sel.dataset.orig = cur; sel.dataset.tid = t.id; sel.dataset.date = day;
          if (day < data.today) sel.disabled = true;
          cells.push(sel);
        });
        return cells;
      });
      box.appendChild(U.table(['Terapis'].concat(data.days.map(U.dayShort)), rows));
      box.appendChild(el('p', { class: 'mu', text: 'Tanggal yang sudah lewat tidak bisa diubah di sini; gunakan Koreksi absensi.' }));
      host.appendChild(box);
    }
    var save = $('save-week'), copy = $('copy-week');
    if (save) save.addEventListener('click', function () {
      var entries = selects().filter(function (s) { return !s.disabled && s.value !== s.dataset.orig; }).map(function (s) { return { therapist_id: +s.dataset.tid, date: s.dataset.date, shift_id: s.value === '' ? null : +s.value }; });
      if (!entries.length) return U.msg(host, 'Tidak ada perubahan untuk disimpan.', false);
      save.disabled = true;
      A('PUT', '/api/schedule', { entries: entries }).then(function (r) { flash = ['Jadwal tersimpan (' + r.saved + ' perubahan).', false]; load(start); })
        .catch(function (e) { U.msg(host, e.message, true); }).then(function () { save.disabled = false; });
    });
    if (copy) copy.addEventListener('click', function () {
      if (!data) return;
      A('GET', '/api/schedule?start=' + U.addDays(start, -7)).then(function (p) {
        var n = 0;
        selects().forEach(function (s) {
          if (s.disabled) return;
          var v = p.cells[s.dataset.tid + '|' + U.addDays(s.dataset.date, -7)] || '';
          if (!Array.prototype.some.call(s.options, function (o) { return o.value === String(v); })) v = '';
          if (s.value !== String(v)) { s.value = v; n++; }
        });
        U.msg(host, 'Jadwal minggu lalu disalin (' + n + ' sel berubah). Periksa lalu klik "Simpan jadwal".', false);
      }).catch(function (e) { U.msg(host, e.message, true); });
    });
    window.addEventListener('hashchange', function () { if (location.hash === '#jadwal') load(start); });
    load();
  }

  // ---------------- Koreksi absensi
  function corrections() {
    var host = $('corr'); if (!host) return;
    var date = null, data = null;
    function load() {
      A('GET', '/api/attendance/monitor' + (date ? '?date=' + date : '')).then(function (d) { data = d; date = d.date; render(); }).catch(function (e) { U.msg(host, e.message, true); });
    }
    function render() {
      host.textContent = '';
      var box = el('div', { class: 'stack', style: 'gap:16px' });
      var di = el('input', { class: 'in', type: 'date', value: date, max: data.today });
      di.addEventListener('change', function () { if (di.value) { date = di.value; load(); } });
      box.appendChild(el('div', { class: 'card' }, [el('label', { class: 'fld' }, ['Tanggal', di])]));
      var locked = data.lock.locked, future = date > data.today;
      var note = locked ? 'Koreksi untuk tanggal ini sudah ditutup sejak ' + U.dmy(data.lock.lock_on) + ' (5 hari sebelum gajian ' + U.dmy(data.lock.payday) + ').'
        : 'Koreksi dibuka sampai ' + U.dmy(data.lock.lock_on) + ' (5 hari sebelum gajian ' + U.dmy(data.lock.payday) + '). Setiap koreksi tercatat di audit log.';
      box.appendChild(el('div', { class: locked ? 'msg err' : 'msg', text: future ? 'Tanggal yang belum terjadi tidak bisa dikoreksi.' : note }));
      var opts = [['hadir', 'Hadir'], ['terlambat', 'Terlambat'], ['cuti', 'Cuti'], ['sakit', 'Sakit'], ['unpaid', 'Unpaid leave']];
      var rows = data.rows.map(function (r) {
        var sel = el('select', { class: 'in', 'aria-label': 'Status koreksi ' + r.name }, [el('option', { value: '', text: 'Pilih…' })].concat(opts.map(function (o) { return el('option', { value: o[0], text: o[1] }); })));
        var why = el('input', { class: 'in', type: 'text', maxlength: '255', placeholder: 'Alasan koreksi', 'aria-label': 'Alasan koreksi ' + r.name });
        var ok = btn('Simpan', 's b2', function () {
          if (!sel.value) return U.msg(host, 'Pilih status koreksi untuk ' + r.name + '.', true);
          ok.disabled = true;
          A('PUT', '/api/attendance/correct', { therapist_id: r.therapist_id, date: date, status: sel.value, reason: why.value })
            .then(function () { load(); setTimeout(function () { U.msg(host, 'Koreksi untuk ' + r.name + ' tersimpan.', false); }, 400); })
            .catch(function (e) { ok.disabled = false; U.msg(host, e.message, true); });
        });
        if (locked || future) { sel.disabled = true; why.disabled = true; ok.disabled = true; }
        return [r.name, r.shift || '–', U.chip(r.status), sel, why, ok];
      });
      if (!rows.length) box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Belum ada terapis aktif.' })]));
      else box.appendChild(U.table(['Terapis', 'Shift', 'Status sistem', 'Status koreksi', 'Alasan', 'Aksi'], rows));
      host.appendChild(box);
    }
    window.addEventListener('hashchange', function () { if (location.hash === '#koreksi') load(); });
    load();
  }

  // ---------------- Master shift
  function shifts() {
    var host = $('shifts'); if (!host) return;
    var items = [];
    function load() {
      return A('GET', '/api/shifts').then(function (d) { items = d.items; render(); }).catch(function (e) { host.textContent = e.message; });
    }
    function form(s) {
      var editing = !!s;
      U.dialog(editing ? 'Ubah shift' : 'Tambah shift', [
        ['Nama shift', 'name', 'text', editing ? s.name : '', { required: true, maxlength: '40' }],
        ['Jam mulai', 'start_time', 'time', editing ? s.start_time : '', { required: true }],
        ['Jam selesai', 'end_time', 'time', editing ? s.end_time : '', { required: true }]
      ], 'Simpan', function (v) { return (editing ? A('PUT', '/api/shifts/' + s.id, v) : A('POST', '/api/shifts', v)).then(load); });
    }
    function render() {
      host.textContent = '';
      var rows = items.map(function (s) {
        var tog = btn(s.active ? 'Nonaktifkan' : 'Aktifkan', 's b2', function () {
          if (s.active && !confirm('Nonaktifkan shift ' + s.name + '? Shift ini tidak bisa dipilih untuk jadwal baru.')) return;
          A('PUT', '/api/shifts/' + s.id, { active: !s.active }).then(load).catch(function (e) { alert(e.message); });
        });
        return [s.name, s.start_time, s.end_time, el('span', { class: 'chip' + (s.active ? '' : ' n'), text: s.active ? 'Aktif' : 'Nonaktif' }),
          el('span', { style: 'display:flex;gap:6px' }, [btn('Ubah', 's b2', function () { form(s); }), tog])];
      });
      if (!rows.length) host.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Belum ada shift. Pilih "Tambah shift".' })]));
      else host.appendChild(U.table(['Nama shift', 'Jam mulai', 'Jam selesai', 'Status', 'Aksi'], rows));
    }
    var add = $('add-shift'); if (add) add.addEventListener('click', function () { form(null); });
    load();
  }

  App.ready.then(function () { dashboard(); monitoring(); schedule(); corrections(); shifts(); });
  window.addEventListener('hashchange', function () { if (location.hash === '#dashboard' || location.hash === '') dashboard(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && (location.hash === '#dashboard' || location.hash === '')) dashboard(); });
})();
