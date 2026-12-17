(function () {
  'use strict';
  var U = window.UI, el = U.el;
  var state = null, offset = 0;
  function $(id) { return document.getElementById(id); }
  function nowMs() { return Date.now() + offset; }
  function minsText(m) { return m >= 60 ? Math.floor(m / 60) + ' jam ' + (m % 60) + ' menit' : m + ' menit'; }

  function load() {
    return App.api('GET', '/api/today').then(function (d) {
      state = d; offset = new Date(d.now).getTime() - Date.now(); draw();
    }).catch(function () {});
  }
  function draw() { drawHome(); drawAbsen(); }

  // ---- Beranda
  function drawHome() {
    var ring = $('b-ring'); if (!ring || !state) return;
    var s = state.schedule, a = state.attendance, act = $('b-act'), chip = $('b-chip');
    if (!s) {
      $('b-shift').textContent = 'Libur'; $('b-hours').textContent = 'Tidak ada shift hari ini';
      chip.textContent = 'Selamat beristirahat'; ring.style.setProperty('--p', 0);
      act.textContent = 'Lihat jadwal'; act.dataset.go = 'jadwal'; return;
    }
    var st = new Date(s.start_at).getTime(), en = new Date(s.end_at).getTime(), n = nowMs();
    $('b-shift').textContent = s.name; $('b-hours').textContent = s.start + ' – ' + s.end;
    ring.style.setProperty('--p', Math.max(0, Math.min(100, (n - st) / (en - st) * 100)));
    act.dataset.go = 'absensi'; act.textContent = 'Check-in';
    if (state.state === 'masuk') { chip.textContent = 'Check-in ' + a.check_in + (a.late_minutes ? ' · terlambat ' + a.late_minutes + ' menit' : ' · tepat waktu'); act.textContent = 'Check-out'; }
    else if (state.state === 'selesai') { chip.textContent = 'Selesai · pulang ' + a.check_out; act.textContent = 'Lihat absensi'; }
    else if (state.state === 'tercatat') { chip.textContent = 'Tercatat: ' + U.statusLabel(state.status); act.textContent = 'Lihat absensi'; }
    else if (state.state === 'lewat') { chip.textContent = 'Shift selesai tanpa check-in'; act.textContent = 'Lihat absensi'; }
    else if (state.state === 'belum_buka') { chip.textContent = 'Check-in dibuka ' + s.opens; }
    else if (n < st) { chip.textContent = 'Mulai dalam ' + minsText(Math.ceil((st - n) / 60000)); }
    else { chip.textContent = 'Shift berjalan, segera check-in'; }
  }
  function loadStats() {
    if (!$('st-hadir')) return;
    App.api('GET', '/api/attendance/mine').then(function (d) {
      $('st-hadir').textContent = d.summary.hadir; $('st-telat').textContent = d.summary.terlambat;
    }).catch(function () {});
  }

  // ---- Absensi
  function drawAbsen() {
    var host = $('absen'); if (!host || !state) return;
    var flash = host.querySelector('.msg'), keep = flash ? { t: flash.textContent, e: flash.classList.contains('err') } : null;
    host.textContent = '';
    var s = state.schedule, a = state.attendance, stt = state.state;
    host.appendChild(el('div', { class: 'stack', style: 'gap:14px' }));
    var box = host.firstChild;
    var m = U.msg(box, keep ? keep.t : '', keep ? keep.e : false);
    box.appendChild(U.card([U.rowLR('Shift', s ? s.name : 'Libur'), U.rowLR('Jam', s ? s.start + ' – ' + s.end : '–')]));
    var label = { siap: 'Check-in', masuk: 'Check-out', selesai: 'Selesai', libur: 'Libur', belum_buka: 'Check-in', lewat: 'Ditutup', tercatat: U.statusLabel(state.status) }[stt];
    var btn = el('button', { type: 'button', text: label, disabled: !(stt === 'siap' || stt === 'masuk') });
    btn.addEventListener('click', function () {
      btn.disabled = true;
      var isIn = stt === 'siap';
      App.api('POST', isIn ? '/api/attendance/check-in' : '/api/attendance/check-out', {}).then(function (r) {
        load().then(function () {
          U.msg($('absen').firstChild, isIn ? 'Check-in berhasil pukul ' + r.check_in + (r.late_minutes ? ' (terlambat ' + r.late_minutes + ' menit).' : ' (tepat waktu).') : 'Check-out berhasil pukul ' + r.check_out + '. Terima kasih!', false);
        }); loadStats();
      }).catch(function (e) { btn.disabled = false; U.msg(box, e.message, true); });
    });
    box.appendChild(el('div', { class: 'halo' }, [btn]));
    if (stt === 'belum_buka') box.appendChild(el('p', { class: 'mu', style: 'text-align:center', text: 'Check-in dibuka pukul ' + s.opens + '.' }));
    var note = stt === 'libur' ? 'Tidak ada shift untukmu hari ini.' : 'Terlambat jika check-in melewati jam mulai shift.';
    box.appendChild(U.card([U.rowLR('Status', U.chip(state.status === 'terjadwal' ? 'belum' : state.status)), el('span', { class: 'mu', text: note })]));
    var rows = [U.rowLR('Check-in', a && a.check_in ? a.check_in : '--:--'), U.rowLR('Check-out', a && a.check_out ? a.check_out : '--:--')];
    if (a && a.late_minutes) rows.push(U.rowLR('Terlambat', a.late_minutes + ' menit'));
    box.appendChild(U.card([el('b', { text: 'Riwayat hari ini' })].concat(rows)));
    void m;
  }

  // ---- Jadwal
  var week = 0;
  function loadJadwal() {
    var host = $('jadwal'); if (!host) return;
    var today = state ? state.date : U.ymd(new Date());
    var from = U.addDays(today, week * 7);
    App.api('GET', '/api/schedule/mine?from=' + from + '&to=' + U.addDays(from, 6)).then(function (d) {
      host.textContent = '';
      var box = el('div', { class: 'stack', style: 'gap:14px' });
      var prev = el('button', { class: 'btn b2', type: 'button', text: '‹', 'aria-label': 'Minggu sebelumnya' });
      var next = el('button', { class: 'btn b2', type: 'button', text: '›', 'aria-label': 'Minggu berikutnya' });
      prev.addEventListener('click', function () { week--; loadJadwal(); });
      next.addEventListener('click', function () { week++; loadJadwal(); });
      box.appendChild(el('div', { class: 'row' }, [prev, el('b', { text: U.range(d.from, d.to) }), next]));
      d.days.forEach(function (x) {
        var t = U.dayLabel(x.date) + (x.date === today ? ' (hari ini)' : '');
        box.appendChild(el('div', { class: 'card', style: 'padding:14px' }, [
          el('div', { class: 'row' }, [el('b', { text: t }), U.chip(x.shift ? 'terjadwal' : 'libur')]),
          el('p', { class: 'mu', style: 'margin-top:4px', text: x.shift ? x.shift.name + ' · ' + x.shift.start + ' – ' + x.shift.end : 'Libur' })]));
      });
      var go = el('button', { class: 'btn', type: 'button', text: 'Ajukan tukar shift' }); go.dataset.go = 'tukar-shift';
      box.appendChild(go); host.appendChild(box);
    }).catch(function (e) { host.textContent = e.message; });
  }

  // ---- Rekap
  var month = null;
  function loadRekap() {
    var host = $('rekap'); if (!host) return;
    month = month || U.ymd(new Date()).slice(0, 7);
    App.api('GET', '/api/attendance/mine?month=' + month).then(function (d) {
      host.textContent = '';
      var box = el('div', { class: 'stack', style: 'gap:14px' });
      var inp = el('input', { class: 'in', type: 'month', value: month, name: 'month' });
      inp.addEventListener('change', function () { if (inp.value) { month = inp.value; loadRekap(); } });
      box.appendChild(el('label', { class: 'fld' }, ['Periode', inp]));
      var tile = function (n, l) { return el('div', { class: 'card', style: 'padding:14px' }, [el('b', { text: String(n), style: 'font-size:24px' }), el('p', { class: 'mu', text: l })]); };
      var s = d.summary;
      box.appendChild(el('div', { class: 'grid2' }, [tile(s.hadir, 'Tepat waktu'), tile(s.terlambat, 'Terlambat'), tile(s.cuti_sakit, 'Cuti / sakit'), tile(s.unpaid, 'Unpaid leave'), tile(s.tidak_hadir, 'Tidak hadir')]));
      var list = el('div', { class: 'card' }, [el('div', { class: 'row', style: 'margin-bottom:6px' }, [el('b', { text: 'Riwayat', style: 'font-size:16px' })])]);
      if (!d.days.length) list.appendChild(el('p', { class: 'mu', text: 'Belum ada catatan pada bulan ini.' }));
      d.days.forEach(function (x) {
        var sub = [x.shift, x.check_in ? 'masuk ' + x.check_in : null, x.check_out ? 'pulang ' + x.check_out : null, x.late_minutes ? 'telat ' + x.late_minutes + ' mnt' : null].filter(Boolean).join(' · ');
        list.appendChild(el('div', { class: 'li' }, [el('span', {}, [U.dayLabel(x.date), el('br'), el('span', { class: 'mu', text: sub })]), U.chip(x.status)]));
      });
      box.appendChild(list); host.appendChild(box);
    }).catch(function (e) { host.textContent = e.message; });
  }

  // muat saat layar dibuka
  function onView() {
    var id = location.hash.slice(1);
    if (id === 'jadwal') loadJadwal(); else if (id === 'rekap') loadRekap(); else if (id === 'absensi' || id === 'beranda' || id === '') load();
  }
  window.addEventListener('hashchange', onView);
  App.ready.then(function () { return load(); }).then(function () { loadStats(); loadJadwal(); loadRekap(); });
  setInterval(function () { if (!document.hidden) load(); }, 30000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });
})();
