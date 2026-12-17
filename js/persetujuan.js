(function () {
  'use strict';
  var U = window.UI, el = U.el, A = function () { return App.api.apply(null, arguments); };
  function $(id) { return document.getElementById(id); }
  var btn = function (t, cls, fn) { var b = el('button', { class: 'btn ' + (cls || ''), type: 'button', text: t }); if (fn) b.addEventListener('click', fn); return b; };
  var tab = 0, data = null, flashMsg = null;

  function reload() { return A('GET', '/api/approvals').then(function (d) { data = d; draw(); dash(); }).catch(function (e) { var h = $('appr'); if (h) U.msg(h, e.message, true); }); }
  function done(text) { flashMsg = text; return reload(); }

  function rejectDialog(title, url, extra) {
    U.dialog(title, [['Catatan untuk terapis (opsional)', 'note', 'text', '', { maxlength: '255' }]], 'Tolak', function (v) {
      return A('POST', url, Object.assign({ note: v.note }, extra)).then(function () { return done('Pengajuan ditolak.'); });
    });
  }
  function approve(url, text) {
    if (!confirm(text)) return;
    A('POST', url, { approve: true }).then(function (r) { return done('Pengajuan disetujui.' + (r && r.skipped ? ' ' + r.skipped + ' hari dilewati karena terapis sudah check-in.' : '')); })
      .catch(function (e) { U.msg($('appr'), e.message, true); });
  }
  var doc = function (href) { return href ? el('a', { class: 'lnk', href: href, target: '_blank', rel: 'noopener', text: 'Lihat surat' }) : '–'; };
  var actions = function (a, b) { return el('span', { style: 'display:flex;gap:6px' }, [a, b]); };

  function draw() {
    var host = $('appr'); if (!host || !data) return;
    host.textContent = '';
    var box = el('div', { class: 'stack', style: 'gap:16px' }); host.appendChild(box);
    if (flashMsg) { box.appendChild(el('div', { class: 'msg', role: 'status', text: flashMsg })); flashMsg = null; }
    var c = data.counts, names = [['Tukar shift', c.swaps], ['Cuti', c.leaves], ['Keterangan absen', c.absences]];
    box.appendChild(el('div', { class: 'tabs' }, names.map(function (n, i) {
      var b = el('button', { type: 'button', class: i === tab ? 'on' : '', text: n[0] + (n[1] ? ' (' + n[1] + ')' : '') }); b.addEventListener('click', function () { tab = i; draw(); }); return b;
    })));
    if (tab === 0) {
      if (!data.swaps.length) box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Tidak ada tukar shift yang menunggu persetujuan.' })]));
      else box.appendChild(U.table(['Pengaju', 'Tukar dengan', 'Shift pengaju', 'Shift tujuan', 'Alasan', 'Aksi'], data.swaps.map(function (x) {
        return [x.requester, x.target + ' (sudah setuju)', U.dayLabel(x.requester_date) + ' · ' + x.requester_shift, U.dayLabel(x.target_date) + ' · ' + x.target_shift, x.reason || '–',
          actions(btn('Setujui', 's b2', function () { approve('/api/swaps/' + x.id + '/decide', 'Setujui tukar shift ' + x.requester + ' ↔ ' + x.target + '? Jadwal akan langsung ditukar.'); }), btn('Tolak', 's b2', function () { rejectDialog('Tolak tukar shift', '/api/swaps/' + x.id + '/decide', { approve: false }); }))];
      })));
      box.appendChild(el('p', { class: 'mu', text: 'Pengajuan tukar shift tampil di sini setelah terapis tujuan menyetujui.' }));
    } else if (tab === 1) {
      if (!data.leaves.length) box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Tidak ada pengajuan cuti yang menunggu.' })]));
      else box.appendChild(U.table(['Terapis', 'Jenis', 'Tanggal', 'Hari', 'Alasan', 'Surat', 'Aksi'], data.leaves.map(function (x) {
        return [x.name, x.type, U.dateText(x.start) + (x.end !== x.start ? ' – ' + U.dateText(x.end) : ''), x.days, x.reason || '–', doc(x.doc),
          actions(btn('Setujui', 's b2', function () { approve('/api/leave/' + x.id + '/decide', 'Setujui ' + x.type + ' ' + x.name + ' (' + x.days + ' hari)? Absensinya akan dicatat sebagai ' + U.statusLabel(x.result) + '.'); }), btn('Tolak', 's b2', function () { rejectDialog('Tolak pengajuan cuti', '/api/leave/' + x.id + '/decide', { approve: false }); }))];
      })));
    } else {
      if (!data.absences.length) box.appendChild(el('div', { class: 'card' }, [el('p', { class: 'mu', text: 'Tidak ada keterangan absen yang menunggu.' })]));
      else box.appendChild(U.table(['Terapis', 'Tanggal', 'Shift', 'Alasan', 'Catatan', 'Surat', 'Aksi'], data.absences.map(function (x) {
        return [x.name, U.dayLabel(x.date), x.shift || '–', x.kind === 'sakit' ? 'Sakit' : 'Lainnya', x.note || '–', doc(x.doc),
          actions(btn('Terima', 's b2', function () {
            U.dialog('Terima keterangan ' + x.name, [['Catat sebagai', 'result', 'select', x.kind === 'sakit' ? 'sakit' : 'cuti', { options: [['sakit', 'Sakit'], ['cuti', 'Cuti'], ['unpaid', 'Unpaid leave']] }], ['Catatan (opsional)', 'note', 'text', '', { maxlength: '255' }]], 'Terima', function (v) {
              return A('POST', '/api/absences/' + x.id + '/decide', { accept: true, result: v.result, note: v.note }).then(function () { return done('Keterangan diterima.'); });
            });
          }), btn('Tolak', 's b2', function () { rejectDialog('Tolak keterangan (dicatat unpaid leave)', '/api/absences/' + x.id + '/decide', { accept: false }); }))];
      })));
    }
  }

  // dashboard: angka & daftar "Perlu tindakan"
  function dash() {
    if (!data || !$('st-pending')) return;
    var c = data.counts, total = c.swaps + c.leaves + c.absences;
    $('st-pending').textContent = total; $('todo-count').textContent = total + ' item';
    var host = $('dash-todo'); host.textContent = '';
    var items = [];
    data.swaps.forEach(function (x) { items.push(['Tukar shift ' + x.requester + ' – ' + x.target, 'Menunggu']); });
    data.leaves.forEach(function (x) { items.push([x.type + ' ' + x.name, x.doc ? 'Verifikasi surat' : 'Menunggu']); });
    data.absences.forEach(function (x) { items.push(['Keterangan absen ' + x.name, x.doc ? 'Verifikasi surat' : 'Menunggu']); });
    if (!items.length) host.appendChild(el('p', { class: 'mu', text: 'Tidak ada yang perlu ditindaklanjuti.' }));
    items.slice(0, 5).forEach(function (it) { host.appendChild(el('div', { class: 'li' }, [el('span', { text: it[0] }), U.chip(it[1] === 'Verifikasi surat' ? 'cuti' : 'tidak_hadir', it[1])])); });
    if (items.length) { var go = btn('Buka persetujuan', 'b2 s'); go.dataset.go = 'persetujuan'; host.appendChild(go); }
  }

  setInterval(function () { if (!document.hidden && !document.querySelector('dialog[open]')) reload(); }, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !document.querySelector('dialog[open]')) reload(); });
  window.addEventListener('hashchange', function () { var h = location.hash; if (h === '#persetujuan' || h === '#dashboard' || h === '') reload(); });
  App.ready.then(reload);
})();
