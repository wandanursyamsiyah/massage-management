(function () {
  'use strict';
  var box = document.getElementById('therapists');
  if (!box) return;
  var items = [];

  function el(tag, attrs, kids) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k]; else n.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { n.appendChild(c); });
    return n;
  }
  function fmtDate(s) {
    if (!s) return '–';
    var p = s.split('-');
    return p[2] + '/' + p[1] + '/' + p[0];
  }

  function render() {
    box.textContent = '';
    var head = el('tr', {}, ['Nama', 'Username', 'No. HP', 'Bergabung', 'Status', 'Aksi'].map(function (h) { return el('th', { text: h }); }));
    var body = el('tbody');
    if (!items.length) {
      body.appendChild(el('tr', {}, [el('td', { colspan: '6', text: 'Belum ada terapis. Pilih "Tambah terapis" untuk membuat akun pertama.' })]));
    }
    items.forEach(function (t) {
      var actions = el('td');
      var edit = el('button', { class: 'btn s b2', type: 'button', text: 'Ubah' });
      edit.addEventListener('click', function () { openForm(t); });
      var tog = el('button', { class: 'btn s b2', type: 'button', text: t.active ? 'Nonaktifkan' : 'Aktifkan' });
      tog.addEventListener('click', function () {
        if (t.active && !confirm('Nonaktifkan ' + t.name + '? Akunnya tidak bisa masuk lagi.')) return;
        App.api('PUT', '/api/therapists/' + t.id, { name: t.name, phone: t.phone || '', joined_on: t.joined_on || '', active: !t.active })
          .then(load).catch(function (e) { alert(e.message); });
      });
      actions.appendChild(edit); actions.appendChild(document.createTextNode(' ')); actions.appendChild(tog);
      body.appendChild(el('tr', {}, [
        el('td', { text: t.name + ' (' + t.code + ')' }), el('td', { text: t.username }), el('td', { text: t.phone || '–' }),
        el('td', { text: fmtDate(t.joined_on) }),
        el('td', {}, [el('span', { class: 'chip' + (t.active ? '' : ' n'), text: t.active ? 'Aktif' : 'Nonaktif' })]), actions
      ]));
    });
    var card = el('div', { class: 'card tcard', style: 'padding:8px 8px' }, [el('table', { class: 'tb' }, [el('thead', {}, [head]), body])]);
    box.appendChild(card);
  }

  function field(label, name, type, value, extra) {
    var input = el('input', Object.assign({ class: 'in', name: name, type: type }, extra || {}));
    input.value = value || '';
    return el('label', { class: 'fld' }, [document.createTextNode(label), input]);
  }

  function openForm(t) {
    var editing = !!t;
    var dlg = el('dialog', { 'aria-labelledby': 'tf-title' });
    var err = el('div', { class: 'err', role: 'alert', hidden: '' });
    var form = el('form', { method: 'dialog', style: 'display:flex;flex-direction:column;gap:14px' }, [
      el('h2', { id: 'tf-title', text: editing ? 'Ubah terapis' : 'Tambah terapis', style: 'font-size:20px' }), err,
      field('Nama', 'name', 'text', editing ? t.name : '', { required: '', maxlength: '80' }),
      field('Username', 'username', 'text', editing ? t.username : '', editing ? { disabled: '' } : { required: '', maxlength: '32', autocapitalize: 'none', autocomplete: 'off' }),
      field(editing ? 'Password baru (kosongkan bila tidak diganti)' : 'Password (min. 8 karakter)', 'password', 'password', '', Object.assign({ autocomplete: 'new-password', minlength: '8' }, editing ? {} : { required: '' })),
      field('No. HP', 'phone', 'tel', editing ? t.phone : '', { maxlength: '20' }),
      field('Tanggal bergabung', 'joined_on', 'date', editing ? t.joined_on : '')
    ]);
    var save = el('button', { class: 'btn', type: 'submit', text: 'Simpan' });
    var cancel = el('button', { class: 'btn b2', type: 'button', text: 'Batal' });
    cancel.addEventListener('click', function () { dlg.close(); });
    form.appendChild(el('div', { style: 'display:flex;gap:8px;justify-content:flex-end' }, [cancel, save]));
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      err.hidden = true; save.disabled = true;
      var d = { name: form.name.value.trim(), phone: form.phone.value.trim(), joined_on: form.joined_on.value, password: form.password.value };
      if (!editing) d.username = form.username.value.trim();
      var req = editing ? App.api('PUT', '/api/therapists/' + t.id, d) : App.api('POST', '/api/therapists', d);
      req.then(function () { dlg.close(); return load(); })
        .catch(function (x) { err.textContent = x.message; err.hidden = false; })
        .then(function () { save.disabled = false; });
    });
    dlg.appendChild(form);
    dlg.addEventListener('close', function () { dlg.remove(); });
    document.body.appendChild(dlg);
    dlg.showModal();
  }

  function load() {
    return App.api('GET', '/api/therapists').then(function (d) { items = d.items; render(); })
      .catch(function (e) { box.textContent = ''; box.appendChild(el('div', { class: 'err', text: e.message })); });
  }

  var add = document.getElementById('add-therapist');
  if (add) add.addEventListener('click', function () { openForm(null); });
  App.ready.then(load);
})();
