(function () {
  'use strict';
  var views = Array.prototype.slice.call(document.querySelectorAll('.view'));
  var home = document.body.dataset.home;
  var csrf = '';

  function show() {
    var id = location.hash.slice(1);
    if (!views.some(function (v) { return v.id === 'v-' + id; })) id = home;
    views.forEach(function (v) { v.hidden = v.id !== 'v-' + id; });
    var cur = document.getElementById('v-' + id);
    document.title = cur.dataset.title + ' · Sistem Manajemen Terapis';
    document.querySelectorAll('[data-covers]').forEach(function (a) {
      var on = a.dataset.covers.split(' ').indexOf(id) !== -1;
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    window.scrollTo(0, 0);
  }

  document.addEventListener('click', function (e) {
    var go = e.target.closest('[data-go]');
    if (go) { location.hash = go.dataset.go; return; }
    var tab = e.target.closest('.tabs button');
    if (tab) tab.parentNode.querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', b === tab); });
  });
  window.addEventListener('hashchange', show);
  show();

  function loadMe() {
    return fetch('/api/me', { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) { location.replace('/login'); return null; }
      return r.json();
    }).then(function (me) {
      if (!me) return null;
      csrf = me.csrf;
      document.querySelectorAll('[data-name]').forEach(function (el) { el.textContent = me.name; });
      document.querySelectorAll('[data-user]').forEach(function (el) { el.textContent = me.username; });
      return me;
    });
  }

  function handle(r) {
    return r.json().catch(function () { return {}; }).then(function (d) {
      if (r.status === 401) { location.replace('/login'); }
      if (!r.ok) { var err = new Error(d.error || 'Terjadi kesalahan. Coba lagi.'); err.status = r.status; throw err; }
      return d;
    });
  }
  // App.api(method, url, data) -> Promise(data); galat berisi pesan dari server
  function api(method, url, data) {
    return fetch(url, {
      method: method, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: data === undefined ? undefined : JSON.stringify(data)
    }).then(handle);
  }
  // App.upload(url, FormData) untuk formulir dengan berkas
  function upload(url, fd) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf }, body: fd }).then(handle);
  }
  var ready = loadMe();
  window.App = { ready: ready, api: api, upload: upload };

  document.querySelectorAll('.js-logout').forEach(function (b) {
    b.addEventListener('click', function () {
      ready.then(function () { return api('POST', '/api/logout', {}); })
        .catch(function () {}).then(function () { location.replace('/login'); });
    });
  });
  var today = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  document.querySelectorAll('[data-today]').forEach(function (el) { el.textContent = today; });
  window.addEventListener('pageshow', function (e) { if (e.persisted) loadMe(); });
})();
