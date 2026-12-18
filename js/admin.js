// js/admin.js — Menghubungkan admin.html ke API backend (massagem_massage)
(function () {
  function fmtRp(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  }

  function fmtTime(dt) {
    if (!dt) return '';
    return String(dt).slice(11, 16);
  }

  async function apiGet(url) {
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  }

  async function loadDashboard() {
    try {
      const d = await apiGet('/api/admin/dashboard');
      const dash = document.getElementById('v-dashboard');
      if (!dash) return;

      // Isi 4 kartu ringkasan
      const cards = dash.querySelectorAll('.card b[style*="28px"]');
      if (cards[0]) cards[0].textContent = d.booking_today;
      if (cards[1]) cards[1].textContent = d.walkin_today;
      if (cards[2]) cards[2].textContent = d.tx_today;
      if (cards[3]) {
        const chip = cards[3].querySelector('.chip');
        if (chip) chip.textContent = d.period_status === 'terbuka' ? 'Terbuka' : 'Terkunci';
      }

      // Isi daftar Booking terdekat & Transaksi dicetak
      const boxes = dash.querySelectorAll('div[style*="1.15fr"] .card');
      if (boxes[0]) {
        boxes[0].querySelectorAll('.li').forEach((el) => el.remove());
        if (!d.upcoming || !d.upcoming.length) {
          boxes[0].insertAdjacentHTML('beforeend', '<div class="li"><span class="mu">Belum ada booking terjadwal.</span></div>');
        } else {
          d.upcoming.forEach((b) => {
            const label = b.type === 'walkin' ? 'Walk-in' : 'Booking';
            const cls = b.type === 'walkin' ? 'chip b' : 'chip';
            boxes[0].insertAdjacentHTML(
              'beforeend',
              `<div class="li"><span>${fmtTime(b.start_at)} · ${b.customer_name} (${b.treatment_name})</span><span class="${cls}">${label}</span></div>`
            );
          });
        }
      }

      if (boxes[1]) {
        boxes[1].querySelectorAll('.li').forEach((el) => el.remove());
        if (!d.recent_tx || !d.recent_tx.length) {
          boxes[1].insertAdjacentHTML('beforeend', '<div class="li"><span class="mu">Belum ada transaksi dicetak.</span></div>');
        } else {
          d.recent_tx.forEach((tx) => {
            boxes[1].insertAdjacentHTML(
              'beforeend',
              `<div class="li"><span><span>${tx.customer_name} · ${tx.therapist_name}<br><span class="mu">${tx.treatment_name} · Komisi ${fmtRp(tx.commission_amount)}</span></span></span><span class="chip">Tercatat otomatis</span></div>`
            );
          });
        }
      }
    } catch (e) {
      console.error('Gagal memuat dashboard:', e);
    }
  }

  async function loadTreatments() {
    try {
      const data = await apiGet('/api/treatments');
      const tbody = document.querySelector('#v-master-treatment tbody');
      if (!tbody) return;
      tbody.innerHTML = '';
      if (!data.items || !data.items.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="mu">Belum ada data treatment.</td></tr>';
        return;
      }
      data.items.forEach((t) => {
        const komisi = Math.round(Number(t.price) * 0.15);
        tbody.insertAdjacentHTML(
          'beforeend',
          `<tr><td>${t.name}</td><td>${t.duration_min} menit</td><td>${fmtRp(t.price)}</td><td>${fmtRp(komisi)}</td><td><span class="chip">Aktif</span></td><td><button class="btn s b2" type="button">Ubah</button></td></tr>`
        );
      });
    } catch (e) {
      console.error('Gagal memuat treatment:', e);
    }
  }

  async function loadCustomers() {
    try {
      const data = await apiGet('/api/customers');
      const tbody = document.querySelector('#v-master-pelanggan tbody');
      if (!tbody) return;
      tbody.innerHTML = '';
      if (!data.items || !data.items.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="mu">Belum ada data pelanggan.</td></tr>';
        return;
      }
      data.items.forEach((c) => {
        tbody.insertAdjacentHTML(
          'beforeend',
          `<tr><td>${c.name}</td><td>${c.phone || '-'}</td><td>-</td><td>-</td><td><button class="btn s b2" type="button">Riwayat</button></td></tr>`
        );
      });
    } catch (e) {
      console.error('Gagal memuat pelanggan:', e);
    }
  }

  function showView(viewId) {
    const target = document.getElementById('v-' + viewId);
    if (!target) return;

    // Sembunyikan semua section, lalu tampilkan yang dipilih
    document.querySelectorAll('main .view').forEach((sec) => {
      sec.hidden = true;
    });
    target.hidden = false;

    // Tandai menu sidebar yang aktif
    document.querySelectorAll('aside nav a').forEach((a) => {
      const covers = (a.getAttribute('data-covers') || '').split(' ');
      if (covers.includes(viewId) || a.getAttribute('href') === '#' + viewId) {
        a.classList.add('on');
      } else {
        a.classList.remove('on');
      }
    });

    // Muat ulang data jika membuka halaman terkait
    if (viewId === 'dashboard') loadDashboard();
    if (viewId === 'master-treatment') loadTreatments();
    if (viewId === 'master-pelanggan') loadCustomers();
  }

  // Tangani klik menu sidebar (<a href="#...">) & tombol data-go="..."
  // Pakai true (capture phase) + stopPropagation agar tidak dibajak js/app.js
  document.addEventListener('click', (e) => {
    const link = e.target.closest('aside nav a[href^="#"]');
    if (link) {
      e.preventDefault();
      e.stopPropagation();
      const id = link.getAttribute('href').slice(1);
      history.replaceState(null, '', '#' + id);
      showView(id);
      return;
    }

    const btn = e.target.closest('[data-go]');
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      const id = btn.getAttribute('data-go');
      history.replaceState(null, '', '#' + id);
      showView(id);
    }
  }, true);

  window.addEventListener('hashchange', () => {
    const id = window.location.hash.replace('#', '') || 'dashboard';
    showView(id);
  });

  document.addEventListener('DOMContentLoaded', () => {
    loadDashboard();
    loadTreatments();
    loadCustomers();
    const initial = window.location.hash.replace('#', '') || 'dashboard';
    showView(initial);
  });
})();
