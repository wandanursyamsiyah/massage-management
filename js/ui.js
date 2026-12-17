// Pembantu tampilan bersama (dipakai terapis.js dan supervisor.js).
window.UI = (function () {
  'use strict';
  function el(tag, attrs, kids) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k];
      else if (attrs[k] === false || attrs[k] === null || attrs[k] === undefined) return;
      else n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c !== null && c !== undefined) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return n;
  }
  var STATUS = {
    hadir: ['Hadir', ''], terlambat: ['Terlambat', 'w'], belum: ['Belum check-in', 'n'], libur: ['Libur', 'n'],
    cuti: ['Cuti', 'b'], sakit: ['Sakit', 'b'], unpaid: ['Unpaid leave', 'n'], tidak_hadir: ['Tidak hadir', 'w'], terjadwal: ['Terjadwal', 'b']
  };
  function statusLabel(c) { return (STATUS[c] || [c])[0]; }
  function chip(code, text) {
    var s = STATUS[code] || [code, 'n'];
    return el('span', { class: 'chip' + (s[1] ? ' ' + s[1] : ''), text: text || s[0] });
  }
  var DAY = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  function parse(d) { var p = d.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
  function ymd(x) { return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); }
  function addDays(d, n) { var x = parse(d); x.setDate(x.getDate() + n); return ymd(x); }
  function dayLabel(d) { var x = parse(d); return DAY[x.getDay()] + ', ' + x.getDate() + ' ' + MON[x.getMonth()]; }
  function dayShort(d) { var x = parse(d); return DAY[x.getDay()] + ' ' + x.getDate(); }
  function range(a, b) { var x = parse(a), y = parse(b); return x.getDate() + ' – ' + y.getDate() + ' ' + MON[y.getMonth()] + ' ' + y.getFullYear(); }
  function dmy(d) { var p = d.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }

  function msg(host, text, isErr) {
    var m = host.querySelector(':scope > .msg');
    if (!m) { m = el('div', { class: 'msg', role: 'status' }); host.insertBefore(m, host.firstChild); }
    m.className = 'msg' + (isErr ? ' err' : '');
    m.textContent = text;
    m.hidden = !text;
    return m;
  }
  function table(headers, rows) {
    var thead = el('thead', {}, [el('tr', {}, headers.map(function (h) { return el('th', { text: h }); }))]);
    var tbody = el('tbody');
    rows.forEach(function (r) {
      tbody.appendChild(el('tr', {}, r.map(function (c) { return el('td', {}, [c === null || c === undefined ? '–' : (typeof c === 'object' ? c : String(c))]); })));
    });
    return el('div', { class: 'card tcard', style: 'padding:8px 8px' }, [el('table', { class: 'tb' }, [thead, tbody])]);
  }
  function card(kids) { return el('div', { class: 'card', style: 'display:flex;flex-direction:column;gap:10px' }, kids); }
  function rowLR(a, b) { return el('div', { class: 'row' }, [typeof a === 'string' ? el('span', { text: a }) : a, typeof b === 'string' ? el('b', { text: b, style: 'font-weight:500' }) : b]); }
  function field(label, name, type, value, extra) {
    var opts = extra && extra.options; extra = Object.assign({}, extra || {}); delete extra.options;
    var input = el(type === 'select' ? 'select' : 'input', Object.assign({ class: 'in', name: name }, type === 'select' ? {} : { type: type }, extra));
    if (type === 'select') { (opts || []).forEach(function (o) { input.appendChild(el('option', { value: o[0], text: o[1] })); }); input.value = value || ''; }
    else if (type !== 'file') input.value = value || '';
    return el('label', { class: 'fld' }, [label, input]);
  }
  // dialog formulir: fields = [[label,name,type,value,extra]], onSubmit(values) -> Promise
  function dialog(title, fields, submitText, onSubmit) {
    var dlg = el('dialog', { 'aria-label': title });
    var err = el('div', { class: 'err', role: 'alert', hidden: true });
    var form = el('form', { method: 'dialog', style: 'display:flex;flex-direction:column;gap:14px' }, [el('h2', { text: title, style: 'font-size:20px' }), err]);
    fields.forEach(function (f) { form.appendChild(field(f[0], f[1], f[2], f[3], f[4])); });
    var save = el('button', { class: 'btn', type: 'submit', text: submitText });
    var cancel = el('button', { class: 'btn b2', type: 'button', text: 'Batal' });
    cancel.addEventListener('click', function () { dlg.close(); });
    form.appendChild(el('div', { style: 'display:flex;gap:8px;justify-content:flex-end' }, [cancel, save]));
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      err.hidden = true; save.disabled = true;
      var v = {};
      fields.forEach(function (f) { v[f[1]] = form.elements[f[1]].value; });
      onSubmit(v, form).then(function () { dlg.close(); })
        .catch(function (x) { err.textContent = x.message; err.hidden = false; })
        .then(function () { save.disabled = false; });
    });
    dlg.appendChild(form);
    dlg.addEventListener('close', function () { dlg.remove(); });
    document.body.appendChild(dlg);
    dlg.showModal();
    return dlg;
  }
  var REQ = { menunggu: ['Menunggu', 'w'], menunggu_terapis: ['Menunggu terapis', 'w'], menunggu_supervisor: ['Menunggu supervisor', 'w'], disetujui: ['Disetujui', ''], diterima: ['Diterima', ''], ditolak: ['Ditolak', 'n'], dibatalkan: ['Dibatalkan', 'n'] };
  function reqChip(code) { var s = REQ[code] || [code, 'n']; return el('span', { class: 'chip' + (s[1] ? ' ' + s[1] : ''), text: s[0] }); }
  function dateText(s) { return String(s).replace(/(\d{4})-(\d{2})-(\d{2})/g, '$3/$2/$1'); }
  function left(min) { return min >= 60 ? Math.floor(min / 60) + ' jam ' + (min % 60) + ' menit' : min + ' menit'; }
  function download(name, text) {
    var a = el('a', { href: URL.createObjectURL(new Blob(['\ufeff' + text], { type: 'text/csv;charset=utf-8' })), download: name });
    document.body.appendChild(a); a.click(); a.remove();
  }
  function csv(rows) {
    return rows.map(function (r) { return r.map(function (c) { c = c === null || c === undefined ? '' : String(c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n');
  }
  return { el: el, chip: chip, statusLabel: statusLabel, parse: parse, ymd: ymd, addDays: addDays, dayLabel: dayLabel, dayShort: dayShort, range: range, dmy: dmy, msg: msg, table: table, card: card, rowLR: rowLR, field: field, dialog: dialog, download: download, csv: csv, reqChip: reqChip, dateText: dateText, left: left };
})();
