(function () {
  'use strict';
  var form = document.getElementById('f');
  var err = document.getElementById('err');
  var btn = document.getElementById('go');
  var pw = document.getElementById('password');
  document.getElementById('toggle').addEventListener('click', function (e) {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    e.target.textContent = show ? 'Sembunyikan' : 'Tampilkan';
    e.target.setAttribute('aria-pressed', String(show));
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    err.hidden = true;
    btn.disabled = true;
    btn.textContent = 'Memeriksa…';
    fetch('/api/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username: form.username.value.trim(), password: pw.value })
    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok) { location.replace(x.d.redirect); return; }
        err.textContent = x.d.error || 'Tidak bisa masuk. Coba lagi.';
        err.hidden = false;
        pw.value = '';
        pw.focus();
      })
      .catch(function () { err.textContent = 'Server tidak bisa dihubungi. Periksa koneksi lalu coba lagi.'; err.hidden = false; })
      .finally(function () { btn.disabled = false; btn.textContent = 'Masuk'; });
  });
})();
