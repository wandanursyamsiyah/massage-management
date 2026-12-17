(function () {
  'use strict';
  var U = window.UI, el = U.el, A = function () { return App.api.apply(null, arguments); };
  function $(id) { return document.getElementById(id); }
  var btn = function (t, cls, fn) { var b = el('button', { class: 'btn ' + (cls || ''), type: 'button', text: t }); if (fn) b.addEventListener('click', fn); return b; };
  var stack = function () { return el('div', { class: 'stack', style: 'gap:14px' }); };
  var opt = function (v, t) { return el('option', { value: v, text: t }); };
  var field = function (label, node) { return el('label', { class: 'fld' }, [label, node]); };

  // ---------------- Tukar shift (form)
  function swapForm() {
    var host = $('swap-form'); if (!host) return;
    A('GET', '/api/swaps/options').then(function (o) {
      host.textContent = '';
      var box = stack(); host.appendChild(box);
      var mine = el('select', { class: 'in' }, [opt('', 'Pilih shiftmu…')].concat(o.mine.map(function (x) { return opt(x.date, U.dayLabel(x.date) + ' – ' + x.name + ' (' + x.start + '–' + x.end + ')'); })));
      var who = el('select', { class: 'in' }, [opt('', 'Pilih terapis…')].concat(o.therapists.map(function (t) { return opt(t.id, t.name + ' (' + t.code + ')'); })));
      var tgt = el('select', { class: 'in', disabled: true }, [opt('', 'Pilih terapis dulu')]);
      var why = el('input', { class: 'in', type: 'text', maxlength: '255', placeholder: 'Tulis alasan' });
      who.addEventListener('change', function () {
        tgt.textContent = ''; tgt.appendChild(opt('', 'Memuat…')); tgt.disabled = true;
        if (!who.value) { tgt.firstChild.textContent = 'Pilih terapis dulu'; return; }
        A('GET', '/api/swaps/target?therapist_id=' + who.value).then(function (d) {
          tgt.textContent = '';
          tgt.appendChild(opt('', d.shifts.length ? 'Pilih shift tujuan…' : 'Terapis ini belum punya shift mendatang'));
          d.shifts.forEach(function (x) { tgt.appendChild(opt(x.date, U.dayLabel(x.date) + ' – ' + x.name + ' (' + x.start + '–' + x.end + ')')); });
          tgt.disabled = !d.shifts.length;
        });
      });
      if (!o.mine.length) box.appendChild(el('div', { class: 'msg err', text: 'Kamu belum punya shift mendatang (mulai besok) yang bisa ditukar.' }));
      box.appendChild(field('Shift saya', mine)); box.appendChild(field('Tukar dengan terapis', who)); box.appendChild(field('Shift terapis tujuan', tgt)); box.appendChild(field('Alasan', why));
      box.appendChild(U.card([el('b', { text: 'Alur persetujuan' }), U.rowLR('1. Terapis tujuan', U.reqChip('menunggu')), U.rowLR('2. Supervisor/HRD', U.reqChip('menunggu'))]));
      var send = btn('Kirim pengajuan', '', function () {
        if (!mine.value || !who.value || !tgt.value) return U.msg(host, 'Lengkapi shift saya, terapis tujuan, dan shift tujuan.', true);
        send.disabled = true;
        A('POST', '/api/swaps', { requester_date: mine.value, target_id: +who.value, target_date: tgt.value, reason: why.value })
          .then(function () { flash('Pengajuan terkirim. Menunggu persetujuan terapis tujuan, lalu supervisor.', false); location.hash = 'riwayat-pengajuan'; swapForm(); })
          .catch(function (e) { U.msg(host, e.message, true); }).then(function () { send.disabled = false; });
      });
      box.appendChild(send);
    }).catch(function (e) { host.textContent = e.message; });
  }

  // ---------------- Ajukan cuti
  function leaveForm() {
    var host = $('leave-form'); if (!host) return;
    A('GET', '/api/leave/types').then(function (d) {
      host.textContent = '';
      var box = stack(); host.appendChild(box);
      var type = el('select', { class: 'in' }, d.types.map(function (t) { return opt(t.id, t.name); }));
      var s = el('input', { class: 'in', type: 'date' }), e = el('input', { class: 'in', type: 'date' });
      var why = el('input', { class: 'in', type: 'text', maxlength: '255', placeholder: 'Tulis alasan' });
      var doc = el('input', { class: 'in', type: 'file', accept: '.pdf,.jpg,.jpeg,.png' });
      var note = el('div', { class: 'note-box msg' });
      function cur() { return d.types.filter(function (t) { return String(t.id) === type.value; })[0]; }
      function sync() {
        var t = cur(), min;
        if (t.requires_doc) { min = U.addDays(d.today, -7); note.textContent = 'Surat dokter wajib dilampirkan (PDF/JPG/PNG, maks. 2 MB). Bisa diajukan untuk 7 hari terakhir sampai ke depan.'; }
        else if (t.deducts_quota) { min = U.addDays(d.today, t.advance_days); note.textContent = 'Sisa jatah cuti tahunan: ' + d.remaining + ' dari ' + d.quota + ' hari (tahun ini). Diajukan minimal H-' + t.advance_days + '.'; }
        else { min = U.addDays(d.today, t.advance_days); note.textContent = t.name + ' tidak mengurangi jatah cuti tahunan.'; }
        s.min = min; e.min = min;
      }
      type.addEventListener('change', sync); sync();
      s.addEventListener('change', function () { if (!e.value || e.value < s.value) e.value = s.value; e.min = s.value || e.min; });
      box.appendChild(field('Jenis cuti', type)); box.appendChild(field('Tanggal mulai', s)); box.appendChild(field('Tanggal selesai', e));
      box.appendChild(field('Surat dokter (wajib untuk cuti sakit)', doc)); box.appendChild(field('Alasan', why)); box.appendChild(note);
      var send = btn('Kirim pengajuan', '', function () {
        if (!s.value || !e.value) return U.msg(host, 'Isi tanggal mulai dan selesai.', true);
        var fd = new FormData(); fd.append('type_id', type.value); fd.append('start_date', s.value); fd.append('end_date', e.value); fd.append('reason', why.value);
        if (doc.files[0]) fd.append('doc', doc.files[0]);
        send.disabled = true;
        App.upload('/api/leave', fd).then(function () { flash('Pengajuan cuti terkirim. Menunggu persetujuan supervisor.', false); location.hash = 'riwayat-pengajuan'; leaveForm(); stats(); })
          .catch(function (x) { U.msg(host, x.message, true); }).then(function () { send.disabled = false; });
      });
      box.appendChild(send);
    }).catch(function (e) { host.textContent = e.message; });
  }

  // ---------------- Respons tukar shift
  function incoming() {
    var host = $('swap-incoming'); if (!host) return;
    Promise.all([A('GET', '/api/swaps/incoming'), A('GET', '/api/requests/mine')]).then(function (r) {
      host.textContent = '';
      var box = stack(); host.appendChild(box);
      if (!r[0].items.length) box.appendChild(U.card([el('p', { class: 'mu', text: 'Tidak ada ajakan tukar shift yang menunggu responsmu.' })]));
      r[0].items.forEach(function (x) {
        var ok = btn('Setujui', '', function () { respond(x.id, true); }), no = btn('Tolak', 'b2', function () { respond(x.id, false); });
        box.appendChild(U.card([el('b', { text: x.requester + ' mengajak tukar shift' }),
          U.rowLR('Shift ' + x.requester, U.dayLabel(x.requester_date) + ' · ' + x.requester_shift), U.rowLR('Shift kamu', U.dayLabel(x.target_date) + ' · ' + x.target_shift),
          el('span', { class: 'mu', text: x.reason ? 'Alasan: ' + x.reason : 'Tanpa alasan.' }), el('div', { style: 'display:flex;gap:8px' }, [ok, no])]));
        ok.style.flex = no.style.flex = '1';
      });
      var mine = r[1].items.filter(function (x) { return x.type === 'tukar' && x.cancellable && /^Tukar shift dengan/.test(x.title); });
      if (mine.length) {
        var c = U.card([el('b', { text: 'Pengajuan kamu' })]);
        mine.forEach(function (x) { c.appendChild(el('div', { class: 'li' }, [el('span', {}, [x.title, el('br'), el('span', { class: 'mu', text: U.dateText(x.detail) })]), U.reqChip(x.status)])); });
        c.appendChild(el('p', { class: 'mu', text: 'Setelah disetujui terapis tujuan, diteruskan ke supervisor/HRD.' }));
        box.appendChild(c);
      }
    }).catch(function (e) { host.textContent = e.message; });
  }
  function respond(id, accept) {
    if (!accept && !confirm('Tolak ajakan tukar shift ini?')) return;
    A('POST', '/api/swaps/' + id + '/respond', { accept: accept }).then(function () { incoming(); alerts(); })
      .catch(function (e) { U.msg($('swap-incoming'), e.message, true); });
  }

  // ---------------- Keterangan absen
  function absence() {
    var host = $('absence'); if (!host) return;
    A('GET', '/api/absences/open').then(function (d) {
      host.textContent = '';
      var box = stack(); host.appendChild(box);
      if (!d.items.length) box.appendChild(U.card([el('p', { class: 'mu', text: 'Tidak ada absensi yang menunggu keterangan.' })]));
      d.items.forEach(function (x) {
        var fill = btn('Isi keterangan', '', function () { form(x); });
        box.appendChild(U.card([el('div', { class: 'row' }, [el('b', { text: 'Absensi ' + U.dayLabel(x.date) }), U.chip('tidak_hadir', 'Menunggu keterangan')]),
          el('span', { class: 'mu', text: 'Shift ' + x.shift + ' · ' + x.hours + ' · sisa waktu ' + U.left(x.minutes_left) }), fill]));
      });
      box.appendChild(el('p', { class: 'mu', text: 'Bila lewat ' + d.window_hours + ' jam setelah shift berakhir tanpa keterangan, absen otomatis dicatat sebagai unpaid leave.' }));
    }).catch(function (e) { host.textContent = e.message; });
  }
  function form(x) {
    U.dialog('Keterangan ' + U.dayLabel(x.date), [
      ['Alasan', 'kind', 'select', 'sakit', { options: [['sakit', 'Sakit'], ['lainnya', 'Lainnya']] }],
      ['Surat dokter (wajib untuk sakit; PDF/JPG/PNG maks. 2 MB)', 'doc', 'file', '', { accept: '.pdf,.jpg,.jpeg,.png' }],
      ['Catatan', 'note', 'text', '', { maxlength: '255' }]
    ], 'Kirim keterangan', function (v, f) {
      var fd = new FormData(); fd.append('date', x.date); fd.append('kind', v.kind); fd.append('note', v.note);
      if (f.elements.doc.files[0]) fd.append('doc', f.elements.doc.files[0]);
      return App.upload('/api/absences/explain', fd).then(function () { absence(); alerts(); });
    });
  }

  // ---------------- Riwayat pengajuan
  var tab = 0, flashMsg = null;
  function flash(t, e) { flashMsg = [t, e]; }
  function history() {
    var host = $('history'); if (!host) return;
    A('GET', '/api/requests/mine').then(function (d) {
      host.textContent = '';
      var box = stack(); host.appendChild(box);
      if (flashMsg) { box.appendChild(el('div', { class: 'msg' + (flashMsg[1] ? ' err' : ''), text: flashMsg[0], role: 'status' })); flashMsg = null; }
      var names = [['Semua', null], ['Tukar shift', 'tukar'], ['Cuti', 'cuti'], ['Keterangan', 'keterangan']];
      box.appendChild(el('div', { class: 'tabs' }, names.map(function (n, i) {
        var b = el('button', { type: 'button', class: i === tab ? 'on' : '', text: n[0] }); b.addEventListener('click', function () { tab = i; history(); }); return b;
      })));
      var list = d.items.filter(function (x) { return !names[tab][1] || x.type === names[tab][1]; });
      if (!list.length) box.appendChild(U.card([el('p', { class: 'mu', text: 'Belum ada pengajuan.' })]));
      list.forEach(function (x) {
        var c = el('div', { class: 'card', style: 'padding:14px' }, [el('div', { class: 'row' }, [el('b', { text: x.title }), U.reqChip(x.status)]), el('p', { class: 'mu', style: 'margin-top:4px', text: U.dateText(x.detail) })]);
        var acts = el('div', { style: 'display:flex;gap:8px;margin-top:8px;align-items:center' });
        if (x.doc) acts.appendChild(el('a', { class: 'lnk', href: x.doc, target: '_blank', rel: 'noopener', text: 'Lihat surat' }));
        if (x.cancellable) acts.appendChild(btn('Batalkan', 's b2', function () {
          if (!confirm('Batalkan pengajuan ini?')) return;
          A('POST', '/api/' + (x.type === 'cuti' ? 'leave' : 'swaps') + '/' + x.id + '/cancel', {}).then(function () { flash('Pengajuan dibatalkan.', false); history(); stats(); }).catch(function (e) { U.msg(host, e.message, true); });
        }));
        if (acts.childNodes.length) c.appendChild(acts);
        box.appendChild(c);
      });
    }).catch(function (e) { host.textContent = e.message; });
  }

  // ---------------- Beranda: pemberitahuan + sisa cuti
  function stats() {
    var t = $('st-cuti'); if (!t) return;
    A('GET', '/api/leave/types').then(function (d) { t.textContent = d.remaining; }).catch(function () {});
  }
  function alerts() {
    Promise.all([A('GET', '/api/swaps/incoming'), A('GET', '/api/absences/open')]).then(function (r) {
      var nav = document.querySelector('a[href="#respons"]');
      if (nav) nav.textContent = 'Respons tukar shift' + (r[0].items.length ? ' (' + r[0].items.length + ')' : '');
      var host = $('b-alerts'); if (!host) return;
      host.textContent = '';
      if (r[0].items.length) { var b = btn('Lihat', 'b2 s'); b.dataset.go = 'respons'; host.appendChild(el('div', { class: 'msg err', style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:14px' }, [el('span', { text: r[0].items.length + ' ajakan tukar shift menunggu responsmu.' }), b])); }
      if (r[1].items.length) { var c = btn('Isi', 'b2 s'); c.dataset.go = 'ket-absen'; host.appendChild(el('div', { class: 'msg err', style: 'display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:14px' }, [el('span', { text: r[1].items.length + ' absensi menunggu keterangan. Isi sebelum batas waktu.' }), c])); }
    }).catch(function () {});
  }

  function onView() {
    var id = location.hash.slice(1);
    if (id === 'tukar-shift') swapForm(); else if (id === 'cuti') leaveForm(); else if (id === 'respons') incoming();
    else if (id === 'ket-absen') absence(); else if (id === 'riwayat-pengajuan') history(); else if (id === '' || id === 'beranda') { alerts(); stats(); }
  }
  // segarkan layar yang hanya menampilkan data (bukan formulir, agar isian tidak terhapus)
  function refresh() {
    if (document.hidden) return;
    var id = location.hash.slice(1);
    if (id === 'respons') incoming(); else if (id === 'ket-absen') absence(); else if (id === 'riwayat-pengajuan') history(); else if (id === '' || id === 'beranda') { alerts(); stats(); }
  }
  setInterval(refresh, 60000);
  document.addEventListener('visibilitychange', refresh);
  window.addEventListener('hashchange', onView);
  App.ready.then(function () { swapForm(); leaveForm(); incoming(); absence(); history(); alerts(); stats(); });
})();
