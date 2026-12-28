/* =====================================================================
   Sticky Milk — Aplikasi Web Perhitungan HPP
   Logika Antarmuka, CRUD API MySQL, Kalkulasi Otomatis, & Laporan
   ===================================================================== */

(function () {
  'use strict';

  const PAGE_META = {
    dashboard: {
      title: 'Dashboard',
      subtitle: 'Ringkasan biaya produksi, HPP per gelas, dan penjualan Sticky Milk.'
    },
    identitas: {
      title: '1. Identitas Usaha',
      subtitle: 'Profil usaha Sticky Milk serta pengaturan dasar perhitungan HPP.'
    },
    bahan: {
      title: '2. Biaya Bahan Baku',
      subtitle: 'Kelola resep, takaran, dan harga satuan bahan baku per gelas.'
    },
    'tenaga-kerja': {
      title: '3. Biaya Tenaga Kerja Langsung',
      subtitle: 'Catat jumlah pekerja, upah per jam, jam kerja, dan sistem pembayaran.'
    },
    overhead: {
      title: '4. Biaya Overhead Pabrik',
      subtitle: 'Catat biaya bulanan pendukung produksi dan alokasi hariannya.'
    },
    produksi: {
      title: '5. Jumlah Produksi',
      subtitle: 'Catat produksi harian, penjualan, cuaca, dan sisa produksi otomatis.'
    },
    'total-biaya': {
      title: '6. Perhitungan Total Biaya Produksi',
      subtitle: 'Penggabungan otomatis bahan baku, tenaga kerja, dan overhead.'
    },
    'hpp-unit': {
      title: '7. Perhitungan HPP per Unit',
      subtitle: 'HPP per gelas dan perbandingan dengan harga jual serta margin.'
    },
    laporan: {
      title: '8. Laporan Hasil Perhitungan HPP',
      subtitle: 'Pratinjau laporan lengkap, simpan riwayat, cetak, dan unduh PDF.'
    },
    akun: {
      title: '9. Manajemen Akun',
      subtitle: 'Kelola akun pengguna, hak akses, dan password (khusus Admin).'
    },
    backup: {
      title: '10. Backup, Restore & Reset Data',
      subtitle: 'Amankan database, pulihkan dari file backup, atau reset data aplikasi.'
    }
  };

  const state = {
    currentUser: null,
    usersList: [],
    activePage: 'dashboard',
    activePeriode: ['harian', 'mingguan', 'bulanan'].includes(localStorage.getItem('sm_active_periode'))
      ? localStorage.getItem('sm_active_periode')
      : 'harian',
    activeProduksiId: Number(localStorage.getItem('sm_active_produksi_id')) || null,
    bahanVarianFilter: 'Sticky Milk Cokelat',
    summary: null,
    bahanAll: [],
    tenagaKerja: [],
    overhead: [],
    overheadHari: 26,
    produksiList: [],
    riwayatLaporan: [],
    backupCounts: null,
    openAccordions: {},
    viewingSnapshot: null,
    pendingDelete: null,
    modalSubmitHandler: null
  };

  // ======================== HELPERS ========================
  function $(id) {
    return document.getElementById(id);
  }

  function escapeHtml(value) {
    const str = String(value == null ? '' : value);
    return str
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatNumber(value, maxDecimals = 2) {
    const num = Number(value || 0);
    if (!Number.isFinite(num)) return '0';
    return num.toLocaleString('id-ID', {
      minimumFractionDigits: 0,
      maximumFractionDigits: maxDecimals
    });
  }

  function formatRupiah(value, forceDecimals = null) {
    const num = Number(value || 0);
    if (!Number.isFinite(num)) return 'Rp0';
    const isNeg = num < 0;
    const abs = Math.abs(num);

    let decimals = 0;
    if (forceDecimals !== null) {
      decimals = forceDecimals;
    } else {
      const rounded = Math.round(abs * 100) / 100;
      decimals = Math.abs(rounded - Math.round(rounded)) > 0.001 ? 2 : 0;
    }

    const formatted = abs.toLocaleString('id-ID', {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals
    });
    return (isNeg ? '-' : '') + 'Rp' + formatted;
  }

  function formatTanggalId(dateIso) {
    if (!dateIso || !/^\d{4}-\d{2}-\d{2}/.test(String(dateIso))) return String(dateIso || '-');
    const bulan = [
      'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
      'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    const parts = String(dateIso).slice(0, 10).split('-');
    const mIdx = Number(parts[1]) - 1;
    return `${Number(parts[2])} ${bulan[mIdx] || parts[1]} ${parts[0]}`;
  }

  function renderSourceBadge(sumber) {
    if (String(sumber).toLowerCase() === 'wawancara') {
      return '<span class="badge badge-wawancara">Hasil Wawancara</span>';
    }
    return '<span class="badge badge-estimasi">Estimasi</span>';
  }

  function showToast(message, type = 'success') {
    const container = $('toastContainer');
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity 0.25s ease';
      setTimeout(() => el.remove(), 260);
    }, 3400);
  }

  function setDbStatus(online, text) {
    const el = $('dbStatusBadge');
    el.className = `db-status ${online ? 'online' : 'offline'}`;
    el.querySelector('span:last-child').textContent = text;
  }

  async function apiRequest(url, options = {}) {
    const fetchOpts = {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    };
    if (options.body !== undefined) {
      fetchOpts.headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(options.body);
    }

    const res = await fetch(url, fetchOpts);
    let data = null;
    try {
      data = await res.json();
    } catch (e) {
      throw new Error(`Respons server tidak valid (HTTP ${res.status}).`);
    }

    if (res.status === 401 && !options.skipAuthRedirect) {
      showLoginScreen('Sesi login Anda telah berakhir. Silakan login kembali.', 'error');
      const err = new Error((data && data.message) ? data.message : 'Sesi login telah berakhir.');
      err.code = 'UNAUTHORIZED';
      throw err;
    }

    if (!res.ok || !data || data.success === false) {
      const err = new Error((data && data.message) ? data.message : `Permintaan gagal (HTTP ${res.status}).`);
      err.code = data && data.error_code ? data.error_code : null;
      throw err;
    }
    return data;
  }

  function formatDateTimeId(dateTimeStr) {
    if (!dateTimeStr) return 'Belum pernah login';
    const clean = String(dateTimeStr).replace('T', ' ');
    const datePart = clean.slice(0, 10);
    const timePart = clean.slice(11, 16);
    return `${formatTanggalId(datePart)}${timePart ? `, ${timePart}` : ''}`;
  }

  async function copyTextToClipboard(text) {
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(text);
        return true;
      } catch (e) {
        // lanjut fallback
      }
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try {
      ok = document.execCommand('copy');
    } catch (e) {
      ok = false;
    }
    ta.remove();
    return ok;
  }

  function setLoginFeedback(message, type = 'error') {
    const box = $('loginFeedback');
    if (!message) {
      box.classList.add('hidden');
      box.textContent = '';
      box.className = 'login-feedback hidden';
      return;
    }
    box.textContent = message;
    box.className = `login-feedback ${type}`;
  }

  function applyRoleUI() {
    const user = state.currentUser;
    const isAdmin = Boolean(user && user.role === 'admin');
    document.querySelectorAll('[data-admin-only]').forEach((el) => {
      el.classList.toggle('hidden', !isAdmin);
    });
    if ($('restoreLockNote')) $('restoreLockNote').classList.toggle('hidden', isAdmin);
    if ($('resetLockNote')) $('resetLockNote').classList.toggle('hidden', isAdmin);

    if (user) {
      $('sidebarUserName').textContent = user.nama_lengkap || user.username;
      $('sidebarUserAvatar').textContent = String(user.nama_lengkap || user.username || 'U').trim().charAt(0).toUpperCase();
      const roleEl = $('sidebarUserRole');
      roleEl.textContent = isAdmin ? 'Admin' : 'Pengguna';
      roleEl.className = `badge ${isAdmin ? 'badge-admin' : 'badge-pengguna'}`;
    }
  }

  function showLoginScreen(feedbackMsg = '', feedbackType = 'error') {
    state.currentUser = null;
    state.usersList = [];
    $('authSplash').classList.add('hidden');
    $('appShell').classList.add('hidden');
    $('loginScreen').classList.remove('hidden');
    setLoginFeedback(feedbackMsg, feedbackType);
    const submitBtn = $('loginSubmitBtn');
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.querySelector('span').textContent = 'Login';
    }
  }

  function showAppShell(user) {
    state.currentUser = user;
    applyRoleUI();
    $('authSplash').classList.add('hidden');
    $('loginScreen').classList.add('hidden');
    $('appShell').classList.remove('hidden');
  }

  function suggestConversionFactor(satuanPakai, satuanBeli) {
    const p = String(satuanPakai || '').trim().toLowerCase();
    const b = String(satuanBeli || '').trim().toLowerCase();
    if (!p || !b || p === b) return 1;
    if ((p === 'gram' || p === 'gr' || p === 'g') && b === 'kg') return 1000;
    if ((p === 'gram' || p === 'gr' || p === 'g') && b === 'ons') return 100;
    if (p === 'ml' && (b === 'liter' || b === 'l')) return 1000;
    if (p === 'pcs' && b === 'lusin') return 12;
    if (p === 'pcs' && b === 'kodi') return 20;
    if ((p === 'gram' || p === 'g') && b === 'pack') return 1000;
    return 1;
  }

  function todayIso() {
    const d = new Date();
    const off = d.getTimezoneOffset() * 60000;
    return new Date(d.getTime() - off).toISOString().slice(0, 10);
  }

  // ======================== DATA LOADING ========================
  async function loadAllData() {
    try {
      const params = new URLSearchParams();
      params.set('periode', state.activePeriode || 'harian');
      if (state.activeProduksiId) params.set('produksi_id', String(state.activeProduksiId));
      const [dashRes, bahanRes, tkRes, ohRes, prodRes, lapRes, bkpRes] = await Promise.all([
        apiRequest(`api/dashboard.php?${params.toString()}`),
        apiRequest('api/bahan_baku.php'),
        apiRequest('api/tenaga_kerja.php'),
        apiRequest('api/overhead.php'),
        apiRequest('api/produksi.php'),
        apiRequest('api/laporan.php'),
        apiRequest('api/backup.php?action=info')
      ]);

      state.summary = dashRes.data;
      state.bahanAll = bahanRes.data || [];
      state.tenagaKerja = tkRes.data || [];
      state.overhead = ohRes.data || [];
      state.overheadHari = Number(ohRes.hari_operasional_bulan || 26);
      state.produksiList = prodRes.data || [];
      state.riwayatLaporan = lapRes.data || [];
      state.backupCounts = bkpRes.counts || null;

      if (state.summary.produksi_terpilih) {
        state.activeProduksiId = state.summary.produksi_terpilih.id;
        localStorage.setItem('sm_active_produksi_id', String(state.activeProduksiId));
      } else {
        state.activeProduksiId = null;
      }

      // Sinkronkan filter varian bahan baku bila varian saat ini kosong
      const varians = state.summary.varian_list || ['Sticky Milk Cokelat'];
      if (state.bahanVarianFilter !== 'semua' && !varians.includes(state.bahanVarianFilter)) {
        state.bahanVarianFilter = varians[0] || 'Sticky Milk Cokelat';
      }

      $('dbErrorBanner').classList.add('hidden');
      setDbStatus(true, 'MySQL Terhubung');

      renderTopbarSelector();
      renderDashboard();
      renderIdentitas();
      renderBahanBaku();
      renderTenagaKerja();
      renderOverhead();
      renderProduksi();
      renderTotalBiaya();
      renderHppUnit();
      renderLaporan();
      renderBackup();

      if (state.currentUser && state.currentUser.role === 'admin') {
        const usersRes = await apiRequest('api/users.php');
        state.usersList = usersRes.data || [];
        renderAkun();
      } else {
        state.usersList = [];
      }
    } catch (err) {
      if (err && err.code === 'UNAUTHORIZED') return;
      setDbStatus(false, 'MySQL Terputus');
      $('dbErrorMessage').textContent = err.message;
      $('dbErrorBanner').classList.remove('hidden');
      showToast(err.message, 'error');
    }
  }

  // ======================== NAVIGATION ========================
  function navigateTo(page) {
    if (!PAGE_META[page]) page = 'dashboard';
    if (page === 'akun' && (!state.currentUser || state.currentUser.role !== 'admin')) {
      showToast('Akses ditolak. Menu Manajemen Akun hanya untuk Admin.', 'error');
      page = 'dashboard';
    }
    state.activePage = page;
    window.location.hash = page;

    document.querySelectorAll('.nav-item').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.page === page);
    });
    document.querySelectorAll('.page').forEach((sec) => {
      sec.classList.toggle('active', sec.id === `page-${page}`);
    });

    $('pageTitle').textContent = PAGE_META[page].title;
    $('pageSubtitle').textContent = PAGE_META[page].subtitle;

    closeSidebarMobile();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function openSidebarMobile() {
    $('sidebar').classList.add('open');
    $('sidebarBackdrop').classList.add('open');
  }

  function closeSidebarMobile() {
    $('sidebar').classList.remove('open');
    $('sidebarBackdrop').classList.remove('open');
  }

  // ======================== RENDER: TOPBAR ========================
  function renderTopbarSelector() {
    const sel = $('activeProduksiSelect');
    const brandName = state.summary && state.summary.identitas ? state.summary.identitas.nama_usaha : 'Sticky Milk';
    $('sidebarBrandName').textContent = brandName;

    const pSel = $('activePeriodeSelect');
    if (pSel) {
      const hariBulan = state.summary && state.summary.identitas ? Number(state.summary.identitas.hari_operasional_bulan || 26) : 26;
      const hariMinggu = Math.min(6, hariBulan);
      pSel.options[0].textContent = 'Harian (1 hari)';
      pSel.options[1].textContent = `Mingguan (${hariMinggu} hari)`;
      pSel.options[2].textContent = `Bulanan (${hariBulan} hari)`;
      pSel.value = state.activePeriode;
    }

    if (state.produksiList.length === 0) {
      sel.innerHTML = '<option value="">Belum ada produksi</option>';
      return;
    }

    sel.innerHTML = state.produksiList.map((p) => {
      const selected = Number(p.id) === Number(state.activeProduksiId) ? 'selected' : '';
      return `<option value="${p.id}" ${selected}>${escapeHtml(formatTanggalId(p.tanggal))} — ${escapeHtml(p.produk_varian)} (${p.jumlah_produksi} gls)</option>`;
    }).join('');
  }

  // ======================== RENDER: DASHBOARD ========================
  function renderDashboard() {
    if (!state.summary) return;
    const id = state.summary.identitas;
    const p = state.summary.perhitungan;
    const jml = state.summary.jumlah_data || {};

    $('dashLokasiPill').textContent = id.lokasi_usaha || 'Lokasi belum diisi';
    $('dashPemilikPill').textContent = `Pemilik: ${id.nama_pemilik || '-'}`;
    $('dashHeadline').textContent = `Ringkasan HPP ${id.nama_usaha || 'Sticky Milk'} — ${p.produk_varian} (${p.periode_label})`;
    $('dashSummaryText').textContent =
      `Periode ${p.periode_label} (${p.periode_deskripsi}): produksi ${formatNumber(p.jumlah_produksi, 0)} cup, ` +
      `total biaya ${formatRupiah(p.total_biaya_produksi)}, HPP ${formatRupiah(p.hpp_per_unit, 2)} per cup.`;

    // Ringkasan jumlah data
    $('dashCountBahan').textContent = `${formatNumber(jml.bahan_baku || 0, 0)} item`;
    $('dashCountTk').textContent = `${formatNumber(jml.tenaga_kerja || 0, 0)} baris`;
    $('dashCountTkSub').textContent = `${formatNumber(p.jumlah_pekerja_aktif || 0, 0)} pekerja aktif`;
    $('dashCountOh').textContent = `${formatNumber(jml.overhead || 0, 0)} jenis`;
    $('dashCountProd').textContent = `${formatNumber(jml.produksi || 0, 0)} catatan`;
    $('dashCountVarianSub').textContent = `${formatNumber(jml.produk_varian || 0, 0)} varian produk`;

    $('kpiTotalBiaya').textContent = formatRupiah(p.total_biaya_produksi);
    $('kpiTotalBiayaMeta').textContent = `Bahan ${formatRupiah(p.total_biaya_bahan_baku)} + TK ${formatRupiah(p.total_biaya_tenaga_kerja)} + OH ${formatRupiah(p.total_biaya_overhead)}`;

    $('kpiProduksi').textContent = `${formatNumber(p.jumlah_produksi, 0)} gelas`;
    $('kpiProduksiMeta').textContent = `Sisa produksi: ${formatNumber(p.sisa_produksi, 0)} gelas`;

    $('kpiHppUnit').textContent = formatRupiah(p.hpp_per_unit, 2);
    $('kpiHppMeta').textContent = `Harga jual: ${formatRupiah(p.harga_jual_per_unit)} | Selisih: ${formatRupiah(p.selisih_per_unit, 2)}`;

    $('kpiPenjualan').textContent = `${formatNumber(p.jumlah_penjualan, 0)} gelas`;
    $('kpiPenjualanMeta').textContent = `Pendapatan: ${formatRupiah(p.pendapatan_penjualan)}`;

    // Donut SVG komposisi biaya
    const items = [
      { label: 'Bahan Baku', value: p.total_biaya_bahan_baku, pct: p.persen_bahan_baku, color: '#8B5E3C' },
      { label: 'Tenaga Kerja', value: p.total_biaya_tenaga_kerja, pct: p.persen_tenaga_kerja, color: '#C18C5D' },
      { label: 'Overhead Pabrik', value: p.total_biaya_overhead, pct: p.persen_overhead, color: '#4A2E1A' }
    ];

    const r = 62;
    const circ = 2 * Math.PI * r;
    let offset = 0;
    const circles = p.total_biaya_produksi > 0
      ? items.map((it) => {
          const frac = it.value / p.total_biaya_produksi;
          const dash = frac * circ;
          const svgCircle = `<circle cx="85" cy="85" r="${r}" fill="none" stroke="${it.color}" stroke-width="24" stroke-dasharray="${dash} ${circ}" stroke-dashoffset="${-offset}" transform="rotate(-90 85 85)"/>`;
          offset += dash;
          return svgCircle;
        }).join('')
      : `<circle cx="85" cy="85" r="${r}" fill="none" stroke="#E5D4BE" stroke-width="24"/>`;

    $('costDonutChart').innerHTML = `
      <svg viewBox="0 0 170 170" width="170" height="170" aria-label="Diagram proporsi biaya produksi">
        ${circles}
        <text x="85" y="79" text-anchor="middle" font-size="11" fill="#766050" font-weight="600">TOTAL BIAYA</text>
        <text x="85" y="99" text-anchor="middle" font-size="13.5" fill="#4A2E1A" font-weight="800">${escapeHtml(formatRupiah(p.total_biaya_produksi))}</text>
      </svg>
    `;

    $('costBreakdownList').innerHTML = items.map((it) => `
      <div class="breakdown-item">
        <div class="breakdown-top">
          <span class="breakdown-label"><span class="swatch" style="background:${it.color}"></span>${escapeHtml(it.label)}</span>
          <strong>${formatRupiah(it.value)} <span class="muted">(${formatNumber(it.pct, 1)}%)</span></strong>
        </div>
        <div class="progress-track">
          <div class="progress-fill" style="width:${Math.min(100, Math.max(0, it.pct))}%;background:${it.color}"></div>
        </div>
      </div>
    `).join('');

    // Grafik bar produksi vs penjualan
    const trend = state.summary.trend && state.summary.trend.length ? state.summary.trend : [];
    if (trend.length === 0) {
      $('trendBarChart').innerHTML = '<div class="empty-state">Belum ada data produksi untuk ditampilkan.</div>';
    } else {
      const maxVal = Math.max(10, ...trend.map((t) => Number(t.jumlah_produksi)));
      const rowsHtml = trend.map((t) => {
        const prodPct = (Number(t.jumlah_produksi) / maxVal) * 100;
        const jualPct = (Number(t.jumlah_penjualan) / maxVal) * 100;
        return `
          <div class="bar-group">
            <div class="bar-group-head">
              <span>${escapeHtml(formatTanggalId(t.tanggal))} • ${escapeHtml(t.produk_varian)}</span>
              <span>${t.jumlah_penjualan}/${t.jumlah_produksi} gls (sisa ${t.sisa_produksi})</span>
            </div>
            <div class="bar-track" title="Jumlah Produksi: ${t.jumlah_produksi} gelas">
              <div class="bar-fill" style="width:${prodPct}%;background:#C18C5D"></div>
            </div>
            <div class="bar-track" title="Jumlah Penjualan: ${t.jumlah_penjualan} gelas">
              <div class="bar-fill" style="width:${jualPct}%;background:#6B4326"></div>
            </div>
          </div>
        `;
      }).join('');
      $('trendBarChart').innerHTML = `
        <div class="bar-legend">
          <span><span class="swatch" style="background:#C18C5D"></span> Produksi</span>
          <span><span class="swatch" style="background:#6B4326"></span> Penjualan</span>
        </div>
        <div class="bar-rows">${rowsHtml}</div>
      `;
    }

    // Ringkasan Profit & BEP
    const selisihClass = p.selisih_per_unit >= 0 ? 'positive' : 'negative';
    const labaClass = p.laba_kotor_penjualan >= 0 ? 'positive' : 'negative';
    $('dashProfitRows').innerHTML = `
      <div class="stat-row"><span>Harga Jual per Gelas</span><strong>${formatRupiah(p.harga_jual_per_unit)}</strong></div>
      <div class="stat-row"><span>HPP per Gelas</span><strong>${formatRupiah(p.hpp_per_unit, 2)}</strong></div>
      <div class="stat-row ${selisihClass}"><span>Selisih / Margin per Gelas</span><strong>${formatRupiah(p.selisih_per_unit, 2)} (${formatNumber(p.margin_persen, 2)}%)</strong></div>
      <div class="stat-row ${labaClass}"><span>Estimasi Laba dari ${formatNumber(p.jumlah_penjualan, 0)} Gelas Terjual</span><strong>${formatRupiah(p.laba_kotor_penjualan)}</strong></div>
      <div class="stat-row"><span>Titik Impas (BEP) Harian</span><strong>${p.bep_unit > 0 ? `${formatNumber(p.bep_unit, 0)} gelas / hari` : 'Harga jual ≤ biaya bahan'}</strong></div>
    `;
  }

  // ======================== RENDER 1: IDENTITAS USAHA ========================
  function renderIdentitas() {
    if (!state.summary) return;
    const id = state.summary.identitas;
    const initials = String(id.nama_usaha || 'SM').split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
    document.querySelector('.profile-avatar').textContent = initials || 'SM';
    $('profileNamaUsaha').textContent = id.nama_usaha;
    $('profileLokasi').textContent = id.lokasi_usaha;
    $('profileSourceBadge').textContent = id.sumber_data === 'wawancara' ? 'Hasil Wawancara' : 'Estimasi';
    $('profileSourceBadge').className = `badge ${id.sumber_data === 'wawancara' ? 'badge-wawancara' : 'badge-estimasi'}`;

    $('profileDetailsList').innerHTML = `
      <div class="profile-item"><span>Nama Usaha</span><strong>${escapeHtml(id.nama_usaha)}</strong></div>
      <div class="profile-item"><span>Nama Pemilik</span><strong>${escapeHtml(id.nama_pemilik)}</strong></div>
      <div class="profile-item"><span>Tanggal Berdiri</span><strong>${escapeHtml(formatTanggalId(id.tanggal_berdiri))}</strong></div>
      <div class="profile-item"><span>Lokasi Usaha</span><strong>${escapeHtml(id.lokasi_usaha)}</strong></div>
      <div class="profile-item"><span>Jumlah Pekerja di Booth</span><strong>${formatNumber(id.jumlah_pekerja_booth, 0)} orang</strong></div>
      <div class="profile-item"><span>Hari Operasional / Bulan</span><strong>${formatNumber(id.hari_operasional_bulan, 0)} hari <small class="muted">(Est)</small></strong></div>
      <div class="profile-item"><span>Harga Jual Default</span><strong>${formatRupiah(id.harga_jual_default)} <small class="muted">(Est)</small></strong></div>
    `;

    $('idNamaUsaha').value = id.nama_usaha || '';
    $('idNamaPemilik').value = id.nama_pemilik || '';
    $('idTanggalBerdiri').value = id.tanggal_berdiri || '';
    $('idLokasiUsaha').value = id.lokasi_usaha || '';
    $('idJumlahPekerja').value = id.jumlah_pekerja_booth;
    $('idHariOperasional').value = id.hari_operasional_bulan;
    $('idHargaJualDefault').value = Number(id.harga_jual_default);
    $('idSumberData').value = id.sumber_data || 'wawancara';
    $('idCatatan').value = id.catatan || '';
  }

  // ======================== RENDER 2: BAHAN BAKU ========================
  function renderBahanBaku() {
    const varians = [...new Set(state.bahanAll.map((b) => b.produk_varian))];
    if (!varians.includes('Sticky Milk Cokelat')) varians.unshift('Sticky Milk Cokelat');

    const sel = $('bahanVarianFilter');
    sel.innerHTML = varians.map((v) =>
      `<option value="${escapeHtml(v)}" ${state.bahanVarianFilter === v ? 'selected' : ''}>${escapeHtml(v)}</option>`
    ).join('') + `<option value="semua" ${state.bahanVarianFilter === 'semua' ? 'selected' : ''}>Semua Varian</option>`;

    const filtered = state.bahanVarianFilter === 'semua'
      ? state.bahanAll
      : state.bahanAll.filter((b) => b.produk_varian === state.bahanVarianFilter);

    const totalUnit = filtered.reduce((acc, b) => acc + Number(b.biaya_per_gelas || 0), 0);
    const qtyProduksi = state.summary ? Number(state.summary.perhitungan.jumlah_produksi || 0) : 0;

    $('bahanVarianStat').textContent = state.bahanVarianFilter === 'semua' ? 'Semua Varian' : state.bahanVarianFilter;
    $('bahanCountStat').textContent = `${filtered.length} item`;
    $('bahanTotalUnitStat').textContent = formatRupiah(totalUnit);
    $('bahanBatchLabel').textContent = `Total untuk ${formatNumber(qtyProduksi, 0)} Gelas`;
    $('bahanTotalBatchStat').textContent = formatRupiah(totalUnit * qtyProduksi);
    $('bahanTableTotal').textContent = formatRupiah(totalUnit);

    const tbody = $('bahanTableBody');
    if (filtered.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" class="empty-state">Belum ada data bahan baku. Klik tombol <strong>+ Tambah Bahan Baku</strong> untuk menambahkan.</td></tr>';
      return;
    }

    tbody.innerHTML = filtered.map((b, i) => `
      <tr>
        <td>${i + 1}</td>
        <td>
          <strong>${escapeHtml(b.nama_bahan)}</strong>
          ${b.catatan ? `<span class="sub-note">${escapeHtml(b.catatan)}</span>` : ''}
        </td>
        <td>${escapeHtml(b.produk_varian)}</td>
        <td>${formatNumber(b.jumlah_pemakaian, 2)} ${escapeHtml(b.satuan_pakai)}</td>
        <td>
          ${formatRupiah(b.harga_beli)} / ${escapeHtml(b.satuan_beli)}
          ${Number(b.isi_per_satuan_beli) !== 1 ? `<span class="sub-note">1 ${escapeHtml(b.satuan_beli)} = ${formatNumber(b.isi_per_satuan_beli, 2)} ${escapeHtml(b.satuan_pakai)}</span>` : ''}
        </td>
        <td class="text-right"><strong>${formatRupiah(b.biaya_per_gelas)}</strong></td>
        <td>${renderSourceBadge(b.sumber_data)}</td>
        <td class="text-center">
          <div class="row-actions">
            <button type="button" class="btn btn-soft btn-xs" data-edit-bahan="${b.id}">Edit</button>
            <button type="button" class="btn btn-danger btn-xs" data-delete-bahan="${b.id}">Hapus</button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  // ======================== RENDER 3: TENAGA KERJA ========================
  function renderTenagaKerja() {
    const aktifRows = state.tenagaKerja.filter((r) => Number(r.status_aktif) === 1);
    const totalPekerja = aktifRows.reduce((s, r) => s + Number(r.jumlah_pekerja), 0);
    const totalHarian = aktifRows.reduce((s, r) => s + Number(r.total_biaya_harian), 0);
    const sistemUtama = aktifRows.length ? aktifRows[0].sistem_pembayaran : 'Harian';

    $('tkPekerjaStat').textContent = `${totalPekerja} orang`;
    $('tkSistemStat').textContent = sistemUtama;
    $('tkTotalHarianStat').textContent = formatRupiah(totalHarian);
    $('tkTotalBulananStat').textContent = formatRupiah(totalHarian * state.overheadHari);
    $('tkTableTotal').textContent = formatRupiah(totalHarian);

    const tbody = $('tkTableBody');
    if (state.tenagaKerja.length === 0) {
      tbody.innerHTML = '<tr><td colspan="10" class="empty-state">Belum ada data tenaga kerja. Klik <strong>+ Tambah Tenaga Kerja</strong>.</td></tr>';
      return;
    }

    tbody.innerHTML = state.tenagaKerja.map((t, i) => `
      <tr>
        <td>${i + 1}</td>
        <td>
          <strong>${escapeHtml(t.nama_posisi)}</strong>
          ${t.catatan ? `<span class="sub-note">${escapeHtml(t.catatan)}</span>` : ''}
        </td>
        <td class="text-center">${t.jumlah_pekerja} orang</td>
        <td class="text-right">${formatRupiah(t.upah_per_jam)}</td>
        <td class="text-center">${formatNumber(t.jam_kerja_per_hari, 1)} jam</td>
        <td>${escapeHtml(t.sistem_pembayaran)}</td>
        <td class="text-right"><strong>${formatRupiah(t.total_biaya_harian)}</strong></td>
        <td>${Number(t.status_aktif) === 1 ? '<span class="badge badge-aktif">Aktif</span>' : '<span class="badge badge-nonaktif">Nonaktif</span>'}</td>
        <td>${renderSourceBadge(t.sumber_data)}</td>
        <td class="text-center">
          <div class="row-actions">
            <button type="button" class="btn btn-soft btn-xs" data-edit-tk="${t.id}">Edit</button>
            <button type="button" class="btn btn-danger btn-xs" data-delete-tk="${t.id}">Hapus</button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  // ======================== RENDER 4: OVERHEAD PABRIK ========================
  function renderOverhead() {
    const totalBulan = state.overhead.reduce((s, r) => s + Number(r.biaya_per_bulan), 0);
    const hari = Math.max(1, Number(state.overheadHari || 26));
    const totalHari = Math.round(totalBulan / hari);

    $('ohBulananStat').textContent = formatRupiah(totalBulan);
    $('ohHariStat').textContent = `${hari} hari`;
    $('ohHarianStat').textContent = formatRupiah(totalHari);
    $('ohCountStat').textContent = `${state.overhead.length} item`;
    $('inputHariOperasional').value = hari;
    $('ohTableTotalBulan').textContent = formatRupiah(totalBulan);
    $('ohTableTotalHari').textContent = formatRupiah(totalHari);

    const tbody = $('ohTableBody');
    if (state.overhead.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Belum ada biaya overhead pabrik.</td></tr>';
      return;
    }

    tbody.innerHTML = state.overhead.map((o, i) => `
      <tr>
        <td>${i + 1}</td>
        <td><strong>${escapeHtml(o.nama_biaya)}</strong></td>
        <td class="text-right">${formatRupiah(o.biaya_per_bulan)}</td>
        <td class="text-right"><strong>${formatRupiah(o.biaya_per_hari, 2)}</strong></td>
        <td>${renderSourceBadge(o.sumber_data)}</td>
        <td>${escapeHtml(o.catatan || '-')}</td>
        <td class="text-center">
          <div class="row-actions">
            <button type="button" class="btn btn-soft btn-xs" data-edit-oh="${o.id}">Edit</button>
            <button type="button" class="btn btn-danger btn-xs" data-delete-oh="${o.id}">Hapus</button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  // ======================== RENDER 5: PRODUKSI ========================
  function renderProduksi() {
    const sumProd = state.produksiList.reduce((s, r) => s + Number(r.jumlah_produksi), 0);
    const sumJual = state.produksiList.reduce((s, r) => s + Number(r.jumlah_penjualan), 0);
    const sumSisa = state.produksiList.reduce((s, r) => s + Number(r.sisa_produksi), 0);

    $('prodCountStat').textContent = `${state.produksiList.length} catatan`;
    $('prodSumProduksiStat').textContent = `${formatNumber(sumProd, 0)} gelas`;
    $('prodSumPenjualanStat').textContent = `${formatNumber(sumJual, 0)} gelas`;
    $('prodSumSisaStat').textContent = `${formatNumber(sumSisa, 0)} gelas`;

    const tbody = $('produksiTableBody');
    if (state.produksiList.length === 0) {
      tbody.innerHTML = '<tr><td colspan="9" class="empty-state">Belum ada catatan produksi. Klik <strong>+ Tambah Produksi</strong>.</td></tr>';
      return;
    }

    tbody.innerHTML = state.produksiList.map((p) => {
      const isRef = Number(p.id) === Number(state.activeProduksiId);
      return `
        <tr>
          <td>
            <strong>${escapeHtml(formatTanggalId(p.tanggal))}</strong>
            ${isRef ? '<span class="sub-note"><span class="badge badge-active-ref">Acuan Aktif</span></span>' : ''}
          </td>
          <td>
            <strong>${escapeHtml(p.produk_varian)}</strong>
            ${p.catatan ? `<span class="sub-note">${escapeHtml(p.catatan)}</span>` : ''}
          </td>
          <td><span class="badge badge-weather">${escapeHtml(p.kondisi_cuaca)}</span></td>
          <td class="text-right">${formatNumber(p.jumlah_produksi, 0)} gelas</td>
          <td class="text-right">${formatNumber(p.jumlah_penjualan, 0)} gelas</td>
          <td class="text-right"><strong>${formatNumber(p.sisa_produksi, 0)} gelas</strong></td>
          <td class="text-right">${formatRupiah(p.harga_jual_per_gelas)}</td>
          <td>${renderSourceBadge(p.sumber_data)}</td>
          <td class="text-center">
            <div class="row-actions">
              ${isRef ? '' : `<button type="button" class="btn btn-caramel btn-xs" data-select-produksi="${p.id}">Jadikan Acuan</button>`}
              <button type="button" class="btn btn-soft btn-xs" data-edit-produksi="${p.id}">Edit</button>
              <button type="button" class="btn btn-danger btn-xs" data-delete-produksi="${p.id}">Hapus</button>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  // ======================== RENDER 6: TOTAL BIAYA PRODUKSI ========================
  function renderTotalBiaya() {
    if (!state.summary) return;
    const p = state.summary.perhitungan;
    const bahanList = state.summary.bahan_baku || [];
    const tkList = (state.summary.tenaga_kerja || []).filter((t) => Number(t.status_aktif) === 1);

    const bbbUnitTb = p.bbb_per_unit != null ? p.bbb_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_bahan_baku / p.jumlah_produksi : 0);
    const btklUnitTb = p.btkl_per_unit != null ? p.btkl_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_tenaga_kerja / p.jumlah_produksi : 0);
    const bopUnitTb = p.bop_per_unit != null ? p.bop_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_overhead / p.jumlah_produksi : 0);

    $('totalBiayaCards').innerHTML = `
      <div class="calc-box">
        <div class="calc-box-title">1. Biaya Bahan Baku (BBB)</div>
        <div class="calc-box-value">${formatRupiah(p.total_biaya_bahan_baku)}</div>
        <div class="calc-box-formula">${formatRupiah(p.biaya_bahan_baku_per_unit)} × ${formatNumber(p.jumlah_produksi, 0)} gelas</div>
        <div class="calc-box-per-unit">${formatRupiah(bbbUnitTb, 2)} / gelas</div>
      </div>
      <div class="calc-box c2">
        <div class="calc-box-title">2. Biaya Tenaga Kerja (BTKL)</div>
        <div class="calc-box-value">${formatRupiah(p.total_biaya_tenaga_kerja)}</div>
        <div class="calc-box-formula">${tkList.length ? tkList.map((t) => `${t.jumlah_pekerja} org × ${formatRupiah(t.upah_per_jam)} × ${formatNumber(t.jam_kerja_per_hari, 1)} jam`).join(' + ') : '0 pekerja aktif'}</div>
        <div class="calc-box-per-unit">${formatRupiah(btklUnitTb, 2)} / gelas</div>
      </div>
      <div class="calc-box c3">
        <div class="calc-box-title">3. Biaya Overhead Pabrik (BOP)</div>
        <div class="calc-box-value">${formatRupiah(p.total_biaya_overhead)}</div>
        <div class="calc-box-formula">${formatRupiah(p.total_overhead_bulanan)} × ${p.hari_periode || 1}/${p.hari_operasional_bulan} hari</div>
        <div class="calc-box-per-unit">${formatRupiah(bopUnitTb, 2)} / gelas</div>
      </div>
    `;

    $('tbVarianLabel').textContent = p.produk_varian;
    $('tbQtyLabel').textContent = `${formatNumber(p.jumlah_produksi, 0)} gelas`;
    $('tbGrandTotal').textContent = formatRupiah(p.total_biaya_produksi);
    $('tbEquation').textContent =
      `${formatRupiah(p.total_biaya_bahan_baku)} + ${formatRupiah(p.total_biaya_tenaga_kerja)} + ${formatRupiah(p.total_biaya_overhead)} = ${formatRupiah(p.total_biaya_produksi)}`;

    $('tbBahanBody').innerHTML = bahanList.map((b) => `
      <tr>
        <td>${escapeHtml(b.nama_bahan)}</td>
        <td class="text-right">${formatRupiah(b.biaya_per_gelas)}</td>
        <td class="text-right">${formatNumber(p.jumlah_produksi, 0)}</td>
        <td class="text-right"><strong>${formatRupiah(b.total_biaya_batch)}</strong></td>
      </tr>
    `).join('') || '<tr><td colspan="4" class="empty-state">Tidak ada data bahan baku.</td></tr>';

    $('tbBahanPerUnit').textContent = formatRupiah(p.biaya_bahan_baku_per_unit);
    $('tbBahanQty').textContent = formatNumber(p.jumlah_produksi, 0);
    $('tbBahanTotal').textContent = formatRupiah(p.total_biaya_bahan_baku);

    const fixedRows = [
      ...tkList.map((t) => ({
        name: `Tenaga Kerja: ${t.nama_posisi}`,
        ket: `${t.jumlah_pekerja} org × ${formatRupiah(t.upah_per_jam)} × ${formatNumber(t.jam_kerja_per_hari, 1)} jam`,
        val: t.total_biaya_harian
      })),
      {
        name: 'Overhead Pabrik Harian',
        ket: `${formatRupiah(p.total_overhead_bulanan)} ÷ ${p.hari_operasional_bulan} hari`,
        val: p.total_biaya_overhead
      }
    ];
    $('tbFixedBody').innerHTML = fixedRows.map((r) => `
      <tr>
        <td><strong>${escapeHtml(r.name)}</strong></td>
        <td class="text-right muted">${escapeHtml(r.ket)}</td>
        <td class="text-right"><strong>${formatRupiah(r.val)}</strong></td>
      </tr>
    `).join('');
    $('tbFixedTotal').textContent = formatRupiah(p.total_biaya_tenaga_kerja + p.total_biaya_overhead);
  }

  // ======================== RENDER 7: HPP PER UNIT, KARTU VARIAN & UJI BANDING ========================
  function renderProdukCards() {
    if (!state.summary) return;
    const cards = state.summary.produk_cards || [];
    const p = state.summary.perhitungan;
    $('variantPeriodeLabel').textContent = `${p.periode_label} — ${p.periode_deskripsi}`;

    const grid = $('produkCardsGrid');
    if (cards.length === 0) {
      grid.innerHTML = '<div class="empty-state">Belum ada produk/varian. Klik <strong>+ Tambah Produk / Varian</strong> untuk menambahkan.</div>';
      return;
    }

    grid.innerHTML = cards.map((c) => {
      const isOpen = Boolean(state.openAccordions[c.id]);
      const labaCls = c.laba_kotor_per_unit >= 0 ? 'positive' : 'negative';
      const resepBadge = c.resep_khusus
        ? '<span class="badge badge-custom-ok">Resep Khusus Tersedia</span>'
        : `<span class="badge badge-ref-warn">Mengacu Resep ${escapeHtml(c.resep_acuan || 'Utama')}</span>`;

      const bbbRows = (c.rincian.bbb || []).map((b) => `
        <tr>
          <td>${escapeHtml(b.nama_bahan)}</td>
          <td class="text-right">${formatNumber(b.jumlah_pemakaian * c.jumlah_produksi, 2)} ${escapeHtml(b.satuan_pakai)}</td>
          <td class="text-right">${formatRupiah(b.harga_beli)}/${escapeHtml(b.satuan_beli)}</td>
          <td class="text-right"><strong>${formatRupiah(b.total_biaya_periode)}</strong></td>
        </tr>
      `).join('');

      const btklRows = (c.rincian.btkl || []).map((t) => `
        <tr>
          <td>${escapeHtml(t.nama_posisi)} (${t.jumlah_pekerja} org)</td>
          <td class="text-right">${formatRupiah(t.upah_per_jam)}/jam</td>
          <td class="text-right">${formatNumber(t.jam_kerja_periode, 1)} jam</td>
          <td class="text-right"><strong>${formatRupiah(t.total_biaya_periode)}</strong></td>
        </tr>
      `).join('');

      const bopRows = (c.rincian.bop || []).map((o) => `
        <tr>
          <td>${escapeHtml(o.nama_biaya)}</td>
          <td class="text-right">${formatRupiah(o.biaya_per_bulan)}</td>
          <td class="text-center">${escapeHtml(o.periode_asal)}</td>
          <td class="text-right"><strong>${formatRupiah(o.alokasi_periode)}</strong></td>
        </tr>
      `).join('');

      return `
        <article class="variant-card">
          <div class="variant-card-head">
            <div>
              <h4>${escapeHtml(c.nama_produk)}</h4>
              <p>${escapeHtml(c.sumber_produksi)}</p>
              <div class="variant-badges">
                ${renderSourceBadge(c.sumber_data)}
                ${resepBadge}
              </div>
            </div>
          </div>

          <div class="variant-metrics">
            <div class="vm-box">
              <span>Jumlah Produksi (${escapeHtml(p.periode_label)})</span>
              <strong>${formatNumber(c.jumlah_produksi, 0)} cup</strong>
            </div>
            <div class="vm-box">
              <span>Total Biaya Produksi</span>
              <strong>${formatRupiah(c.total_biaya_produksi)}</strong>
            </div>
            <div class="vm-box highlight">
              <span>HPP per Cup</span>
              <strong>${formatRupiah(c.hpp_per_unit, 2)}</strong>
            </div>
            <div class="vm-box">
              <span>Harga Jual per Cup</span>
              <strong>${formatRupiah(c.harga_jual)}</strong>
            </div>
            <div class="vm-box ${labaCls}">
              <span>Laba Kotor per Cup</span>
              <strong>${formatRupiah(c.laba_kotor_per_unit, 2)}</strong>
            </div>
            <div class="vm-box ${labaCls}">
              <span>Persentase Margin Laba</span>
              <strong>${formatNumber(c.margin_persen, 2)}%</strong>
            </div>
          </div>

          <div class="variant-unit-strip">
            <table class="variant-unit-table">
              <thead>
                <tr>
                  <th>Komponen</th>
                  <th class="text-right">Total (${formatNumber(c.jumlah_produksi, 0)} gls)</th>
                  <th class="text-right">Per Gelas</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>BBB (Bahan Baku)</td>
                  <td class="text-right">${formatRupiah(c.total_bbb)}</td>
                  <td class="text-right">${formatRupiah(c.bbb_per_unit, 2)}</td>
                </tr>
                <tr>
                  <td>BTKL (Tenaga Kerja)</td>
                  <td class="text-right">${formatRupiah(c.total_btkl)}</td>
                  <td class="text-right">${formatRupiah(c.btkl_per_unit != null ? c.btkl_per_unit : (c.jumlah_produksi > 0 ? c.total_btkl / c.jumlah_produksi : 0), 2)}</td>
                </tr>
                <tr>
                  <td>BOP (Overhead)</td>
                  <td class="text-right">${formatRupiah(c.total_bop)}</td>
                  <td class="text-right">${formatRupiah(c.bop_per_unit != null ? c.bop_per_unit : (c.jumlah_produksi > 0 ? c.total_bop / c.jumlah_produksi : 0), 2)}</td>
                </tr>
                <tr class="vut-total">
                  <td>Total / HPP per Gelas</td>
                  <td class="text-right">${formatRupiah(c.total_biaya_produksi)}</td>
                  <td class="text-right">${formatRupiah(c.hpp_per_unit, 2)}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="variant-actions">
            <button type="button" class="accordion-toggle" data-toggle-accordion="${c.id}">
              ${isOpen ? '▾ Tutup Rincian Biaya' : '▸ Lihat Rincian Biaya'}
            </button>
            <div class="row-actions">
              <button type="button" class="btn btn-soft btn-xs" data-resep-produk="${escapeHtml(c.nama_produk)}">Resep</button>
              <button type="button" class="btn btn-soft btn-xs" data-edit-produk="${c.id}">Edit</button>
              <button type="button" class="btn btn-danger btn-xs" data-delete-produk="${c.id}">Hapus</button>
            </div>
          </div>

          <div class="variant-detail-body ${isOpen ? '' : 'hidden'}" id="variantDetail-${c.id}">
            ${!c.resep_khusus ? `<div class="admin-lock-note">Resep khusus <strong>${escapeHtml(c.nama_produk)}</strong> belum tersedia, sehingga rincian BBB di bawah sementara mengacu pada <strong>${escapeHtml(c.resep_acuan || 'resep utama')}</strong>. Klik tombol <strong>Resep</strong> untuk menambahkan bahan khusus varian ini.</div>` : ''}

            <details class="acc-section" open>
              <summary><span>A. Biaya Bahan Baku (BBB)</span><span>${formatRupiah(c.total_bbb)} &bull; ${formatRupiah(c.bbb_per_unit, 2)}/gls</span></summary>
              <div class="acc-table-wrap">
                <table class="mini-table">
                  <thead><tr><th>Bahan</th><th class="text-right">Pemakaian</th><th class="text-right">Harga</th><th class="text-right">Total</th></tr></thead>
                  <tbody>${bbbRows || '<tr><td colspan="4" class="empty-state">Belum ada bahan baku</td></tr>'}</tbody>
                  <tfoot><tr class="mini-total"><td colspan="3">Total BBB &nbsp;|&nbsp; Per Gelas: <strong>${formatRupiah(c.bbb_per_unit, 2)}</strong></td><td class="text-right">${formatRupiah(c.total_bbb)}</td></tr></tfoot>
                </table>
              </div>
            </details>

            <details class="acc-section">
              <summary><span>B. Biaya Tenaga Kerja Langsung (BTKL)</span><span>${formatRupiah(c.total_btkl)} &bull; ${formatRupiah(c.btkl_per_unit != null ? c.btkl_per_unit : (c.jumlah_produksi > 0 ? c.total_btkl / c.jumlah_produksi : 0), 2)}/gls</span></summary>
              <div class="acc-table-wrap">
                <table class="mini-table">
                  <thead><tr><th>Tenaga Kerja</th><th class="text-right">Upah</th><th class="text-right">Jam Kerja</th><th class="text-right">Total</th></tr></thead>
                  <tbody>${btklRows || '<tr><td colspan="4" class="empty-state">Belum ada tenaga kerja aktif</td></tr>'}</tbody>
                  <tfoot><tr class="mini-total"><td colspan="3">Total BTKL &nbsp;|&nbsp; Per Gelas: <strong>${formatRupiah(c.btkl_per_unit != null ? c.btkl_per_unit : (c.jumlah_produksi > 0 ? c.total_btkl / c.jumlah_produksi : 0), 2)}</strong></td><td class="text-right">${formatRupiah(c.total_btkl)}</td></tr></tfoot>
                </table>
              </div>
            </details>

            <details class="acc-section">
              <summary><span>C. Biaya Overhead Pabrik (BOP)</span><span>${formatRupiah(c.total_bop)} &bull; ${formatRupiah(c.bop_per_unit != null ? c.bop_per_unit : (c.jumlah_produksi > 0 ? c.total_bop / c.jumlah_produksi : 0), 2)}/gls</span></summary>
              <div class="acc-table-wrap">
                <table class="mini-table">
                  <thead><tr><th>Jenis Biaya</th><th class="text-right">Nominal</th><th class="text-center">Periode</th><th class="text-right">Alokasi</th></tr></thead>
                  <tbody>${bopRows || '<tr><td colspan="4" class="empty-state">Belum ada biaya overhead</td></tr>'}</tbody>
                  <tfoot><tr class="mini-total"><td colspan="3">Total BOP &nbsp;|&nbsp; Per Gelas: <strong>${formatRupiah(c.bop_per_unit != null ? c.bop_per_unit : (c.jumlah_produksi > 0 ? c.total_bop / c.jumlah_produksi : 0), 2)}</strong></td><td class="text-right">${formatRupiah(c.total_bop)}</td></tr></tfoot>
                </table>
              </div>
            </details>
          </div>
        </article>
      `;
    }).join('');
  }

  function renderUjiBanding() {
    if (!state.summary || !state.summary.uji_banding) return;
    const ub = state.summary.uji_banding;
    const p = state.summary.perhitungan;

    $('ujiBandingSubtitle').textContent =
      `Produk: ${p.produk_varian} • Periode: ${ub.periode} (${p.periode_deskripsi}) • Jumlah Produksi: ${formatNumber(ub.jumlah_produksi, 0)} cup.`;

    const badge = $('ujiBandingOverallBadge');
    badge.textContent = ub.semua_sesuai ? 'SESUAI (Selisih Rp0)' : 'TIDAK SESUAI';
    badge.className = `badge ${ub.semua_sesuai ? 'badge-wawancara' : 'badge-nonaktif'}`;

    $('ujiBandingTableBody').innerHTML = (ub.rows || []).map((r) => {
      const isUnit = r.komponen.includes('per Gelas') || r.komponen.includes('per Unit');
      const dec = isUnit ? 2 : null;
      return `
        <tr>
          <td><strong>${escapeHtml(r.komponen)}</strong></td>
          <td class="text-right">${formatRupiah(r.manual, dec)}</td>
          <td class="text-right">${formatRupiah(r.aplikasi, dec)}</td>
          <td class="text-right">${formatRupiah(r.selisih, 2)}</td>
          <td class="text-center">
            <span class="badge ${r.sesuai ? 'badge-wawancara' : 'badge-nonaktif'}">${r.sesuai ? 'Sesuai' : 'Tidak Sesuai'}</span>
          </td>
        </tr>
      `;
    }).join('');

    const verdict = $('ujiBandingVerdict');
    verdict.className = `verdict-banner ${ub.semua_sesuai ? 'ok' : 'warn'}`;
    verdict.textContent = ub.semua_sesuai
      ? 'Kesimpulan: Perhitungan aplikasi SESUAI dengan perhitungan manual (selisih Rp0 pada seluruh komponen BBB, BTKL, BOP, Total Biaya Produksi, dan HPP per Unit).'
      : 'Peringatan: Ditemukan selisih antara perhitungan aplikasi dan manual. Silakan periksa kembali data input.';

    const lk = ub.langkah || {};
    $('ujiBandingSteps').innerHTML = `
      <div class="step-group">
        <strong>1. Biaya Bahan Baku (BBB) per Cup &amp; Total</strong>
        <ul>${(lk.bbb || []).map((s) => `<li>${escapeHtml(s)}</li>`).join('')}</ul>
        <div style="margin-top:4px;"><strong>Total BBB:</strong> ${escapeHtml(lk.bbb_formula || '')}</div>
      </div>
      <div class="step-group">
        <strong>2. Biaya Tenaga Kerja Langsung (BTKL)</strong>
        <ul>${(lk.btkl || []).map((s) => `<li>${escapeHtml(s)}</li>`).join('')}</ul>
        <div style="margin-top:4px;"><strong>BTKL per gelas:</strong> ${escapeHtml(lk.btkl_unit_formula || '')}</div>
      </div>
      <div class="step-group">
        <strong>3. Biaya Overhead Pabrik (BOP)</strong>
        <div>${escapeHtml(lk.bop_formula || '')}</div>
      </div>
      <div class="step-group">
        <strong>4. Total Biaya Produksi &amp; HPP per Unit</strong>
        <div>Total = ${escapeHtml(lk.total_formula || '')}</div>
        <div>HPP = ${escapeHtml(lk.hpp_formula || '')}</div>
      </div>
    `;
  }

  function renderHppUnit() {
    if (!state.summary) return;
    const p = state.summary.perhitungan;

    const bbbUnit = p.bbb_per_unit != null ? p.bbb_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_bahan_baku / p.jumlah_produksi : 0);
    const btklUnit = p.btkl_per_unit != null ? p.btkl_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_tenaga_kerja / p.jumlah_produksi : 0);
    const bopUnit = p.bop_per_unit != null ? p.bop_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_overhead / p.jumlah_produksi : 0);

    $('hppContextText').textContent = `Produk: ${p.produk_varian} | Periode: ${p.periode_label} (${p.periode_deskripsi}) | Produksi: ${formatNumber(p.jumlah_produksi, 0)} gelas`;
    $('hppPerUnitBig').textContent = `${formatRupiah(p.hpp_per_unit, 2)} / gelas`;
    if ($('hppUnitChips')) {
      $('hppUnitChips').innerHTML = `
        <div class="unit-chip">
          <span>BBB / Gelas</span>
          <strong>${formatRupiah(bbbUnit, 2)}</strong>
          <small>${formatRupiah(p.total_biaya_bahan_baku)} ÷ ${formatNumber(p.jumlah_produksi, 0)}</small>
        </div>
        <div class="unit-chip">
          <span>BTKL / Gelas</span>
          <strong>${formatRupiah(btklUnit, 2)}</strong>
          <small>${formatRupiah(p.total_biaya_tenaga_kerja)} ÷ ${formatNumber(p.jumlah_produksi, 0)}</small>
        </div>
        <div class="unit-chip">
          <span>BOP / Gelas</span>
          <strong>${formatRupiah(bopUnit, 2)}</strong>
          <small>${formatRupiah(p.total_biaya_overhead)} ÷ ${formatNumber(p.jumlah_produksi, 0)}</small>
        </div>
      `;
    }
    $('hppEquationBox').textContent =
      `HPP = ${formatRupiah(bbbUnit, 2)} + ${formatRupiah(btklUnit, 2)} + ${formatRupiah(bopUnit, 2)} = ${formatRupiah(p.hpp_per_unit, 2)} / gelas`;
    $('inputHargaJual').value = Number(p.harga_jual_per_unit);

    const maxPrice = Math.max(1, p.harga_jual_per_unit, p.hpp_per_unit);
    const hppPct = (p.hpp_per_unit / maxPrice) * 100;
    const jualPct = (p.harga_jual_per_unit / maxPrice) * 100;

    $('hppCompareBars').innerHTML = `
      <div class="bar-group">
        <div class="bar-group-head"><span>HPP per Gelas</span><strong>${formatRupiah(p.hpp_per_unit, 2)}</strong></div>
        <div class="bar-track" style="height:16px;"><div class="bar-fill" style="width:${hppPct}%;background:#C18C5D"></div></div>
      </div>
      <div class="bar-group">
        <div class="bar-group-head"><span>Harga Jual per Gelas</span><strong>${formatRupiah(p.harga_jual_per_unit)}</strong></div>
        <div class="bar-track" style="height:16px;"><div class="bar-fill" style="width:${jualPct}%;background:#6B4326"></div></div>
      </div>
    `;

    const selCls = p.selisih_per_unit >= 0 ? 'positive' : 'negative';
    const labaCls = p.laba_kotor_penjualan >= 0 ? 'positive' : 'negative';
    $('hppAnalysisRows').innerHTML = `
      <div class="stat-row ${selCls}"><span>Laba Kotor / Selisih (Harga Jual − HPP)</span><strong>${formatRupiah(p.selisih_per_unit, 2)} / cup</strong></div>
      <div class="stat-row"><span>Margin Laba = (Laba Kotor ÷ Harga Jual) × 100%</span><strong>${formatNumber(p.margin_persen, 2)}%</strong></div>
      <div class="stat-row"><span>Persentase Markup (dari HPP)</span><strong>${formatNumber(p.markup_persen, 2)}%</strong></div>
      <div class="stat-row"><span>Pendapatan Penjualan (${formatNumber(p.jumlah_penjualan, 0)} cup)</span><strong>${formatRupiah(p.pendapatan_penjualan)}</strong></div>
      <div class="stat-row ${labaCls}"><span>Laba Kotor dari Penjualan (${escapeHtml(p.periode_label)})</span><strong>${formatRupiah(p.laba_kotor_penjualan)}</strong></div>
      <div class="stat-row"><span>Potensi Laba Jika Terjual Semua (${formatNumber(p.jumlah_produksi, 0)} cup)</span><strong>${formatRupiah(p.potensi_laba_penuh)}</strong></div>
      <div class="stat-row"><span>Titik Impas (BEP) ${escapeHtml(p.periode_label)}</span><strong>${p.bep_unit > 0 ? `${formatNumber(p.bep_unit, 0)} cup` : 'Harga jual belum menutup biaya bahan'}</strong></div>
    `;

    // Kartu Produk/Varian & Uji Banding
    renderProdukCards();
    renderUjiBanding();

    // Sinkronkan slider simulasi dengan nilai aktual
    const simProd = $('simProduksiRange');
    const simHarga = $('simHargaRange');
    if (simProd && simHarga) {
      simProd.max = Math.max(400, p.jumlah_produksi * 2);
      simProd.value = Math.min(Number(simProd.max), Math.max(20, p.jumlah_produksi || 150));
      simHarga.value = Math.min(25000, Math.max(5000, p.harga_jual_per_unit || 10000));
      updateSimulation();
    }
  }

  function updateSimulation() {
    if (!state.summary) return;
    const p = state.summary.perhitungan;
    const simQty = Number($('simProduksiRange').value || 150);
    const simHarga = Number($('simHargaRange').value || 10000);

    $('simProduksiVal').textContent = `${formatNumber(simQty, 0)} gelas`;
    $('simHargaVal').textContent = formatRupiah(simHarga);

    const simTotal = (p.biaya_bahan_baku_per_unit * simQty) + p.total_biaya_tenaga_kerja + p.total_biaya_overhead;
    const simHpp = simQty > 0 ? simTotal / simQty : 0;
    const simSelisih = simHarga - simHpp;
    const simMargin = simHarga > 0 ? (simSelisih / simHarga) * 100 : 0;

    $('simResultsBox').innerHTML = `
      <div class="sim-res-item"><span>Estimasi Total Biaya</span><strong>${formatRupiah(simTotal)}</strong></div>
      <div class="sim-res-item"><span>Simulasi HPP / Gelas</span><strong>${formatRupiah(simHpp, 2)}</strong></div>
      <div class="sim-res-item"><span>Selisih per Gelas</span><strong>${formatRupiah(simSelisih, 2)}</strong></div>
      <div class="sim-res-item"><span>Margin Kotor</span><strong>${formatNumber(simMargin, 2)}%</strong></div>
    `;
  }

  // ======================== RENDER 8: LAPORAN HPP ========================
  function renderLaporan() {
    if (!state.summary) return;
    const src = state.viewingSnapshot ? state.viewingSnapshot.snapshot : state.summary;
    const kodeLabel = state.viewingSnapshot ? state.viewingSnapshot.kode_laporan : 'LIVE (Terkini)';
    const id = src.identitas;
    const p = src.perhitungan;
    const bahanList = src.bahan_baku || [];
    const tkList = (src.tenaga_kerja || []).filter((t) => Number(t.status_aktif) === 1);
    const ohList = src.overhead || [];

    const periodeCustom = $('laporanPeriodeInput').value.trim();
    const periodeLabel = state.viewingSnapshot
      ? state.viewingSnapshot.periode_label
      : (periodeCustom || `${p.periode_label || 'Harian'} (${p.periode_deskripsi || '1 hari operasional'}) — ${formatTanggalId(p.tanggal)}`);
    const produkCardsLap = src.produk_cards || [];

    $('printableReport').innerHTML = `
      <div class="report-header">
        <div>
          <h2>LAPORAN PERHITUNGAN HPP</h2>
          <p>${escapeHtml(id.nama_usaha)} — ${escapeHtml(p.produk_varian)}</p>
          <p>Periode: <strong>${escapeHtml(periodeLabel)}</strong></p>
        </div>
        <div class="report-header-right">
          <div>Kode: <strong>${escapeHtml(kodeLabel)}</strong></div>
          <div>Dicetak: ${escapeHtml(formatTanggalId(todayIso()))}</div>
          ${state.viewingSnapshot ? '<div style="margin-top:6px;"><button type="button" class="btn btn-light btn-xs no-print" id="backToLiveReportBtn">Kembali ke Data Terkini</button></div>' : ''}
        </div>
      </div>

      <div class="report-body">
        <div class="report-meta-grid">
          <div class="report-box">
            <h4>Identitas Usaha <span class="badge badge-wawancara">Wawancara</span></h4>
            <div class="report-kv"><span>Nama Usaha</span><strong>${escapeHtml(id.nama_usaha)}</strong></div>
            <div class="report-kv"><span>Nama Pemilik</span><strong>${escapeHtml(id.nama_pemilik)}</strong></div>
            <div class="report-kv"><span>Tanggal Berdiri</span><strong>${escapeHtml(formatTanggalId(id.tanggal_berdiri))}</strong></div>
            <div class="report-kv"><span>Lokasi Usaha</span><strong>${escapeHtml(id.lokasi_usaha)}</strong></div>
            <div class="report-kv"><span>Jumlah Pekerja di Booth</span><strong>${formatNumber(id.jumlah_pekerja_booth, 0)} orang</strong></div>
          </div>

          <div class="report-box">
            <h4>Ringkasan Produksi & Penjualan</h4>
            <div class="report-kv"><span>Nama Produk / Varian</span><strong>${escapeHtml(p.produk_varian)}</strong></div>
            <div class="report-kv"><span>Tanggal Data</span><strong>${escapeHtml(formatTanggalId(p.tanggal))} (${escapeHtml(p.kondisi_cuaca)})</strong></div>
            <div class="report-kv"><span>Jumlah Produksi</span><strong>${formatNumber(p.jumlah_produksi, 0)} gelas</strong></div>
            <div class="report-kv"><span>Jumlah Penjualan</span><strong>${formatNumber(p.jumlah_penjualan, 0)} gelas</strong></div>
            <div class="report-kv"><span>Sisa Produksi</span><strong>${formatNumber(p.sisa_produksi, 0)} gelas</strong></div>
          </div>
        </div>

        <div class="report-kpi-row">
          <div class="report-kpi">
            <span>Total Biaya Produksi</span>
            <strong>${formatRupiah(p.total_biaya_produksi)}</strong>
          </div>
          <div class="report-kpi primary">
            <span>HPP per Gelas</span>
            <strong>${formatRupiah(p.hpp_per_unit, 2)}</strong>
          </div>
          <div class="report-kpi">
            <span>Harga Jual per Gelas</span>
            <strong>${formatRupiah(p.harga_jual_per_unit)}</strong>
          </div>
          <div class="report-kpi">
            <span>Selisih (Harga Jual − HPP)</span>
            <strong>${formatRupiah(p.selisih_per_unit, 2)}</strong>
          </div>
        </div>

        <div>
          <div class="report-section-title">A. Rincian Biaya Bahan Baku (${escapeHtml(p.produk_varian)})</div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Nama Bahan</th>
                  <th>Pemakaian</th>
                  <th>Harga Satuan</th>
                  <th class="text-right">Biaya / Gelas</th>
                  <th class="text-right">Total (${formatNumber(p.jumlah_produksi, 0)} gls)</th>
                  <th>Sumber</th>
                </tr>
              </thead>
              <tbody>
                ${bahanList.map((b, i) => `
                  <tr>
                    <td>${i + 1}</td>
                    <td>${escapeHtml(b.nama_bahan)}</td>
                    <td>${formatNumber(b.jumlah_pemakaian, 2)} ${escapeHtml(b.satuan_pakai)}</td>
                    <td>${formatRupiah(b.harga_beli)} / ${escapeHtml(b.satuan_beli)}</td>
                    <td class="text-right">${formatRupiah(b.biaya_per_gelas)}</td>
                    <td class="text-right">${formatRupiah(b.biaya_per_gelas * p.jumlah_produksi)}</td>
                    <td>${renderSourceBadge(b.sumber_data)}</td>
                  </tr>
                `).join('')}
              </tbody>
              <tfoot>
                <tr class="table-total">
                  <td colspan="4">Total Biaya Bahan Baku</td>
                  <td class="text-right">${formatRupiah(p.biaya_bahan_baku_per_unit)}</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_bahan_baku)}</td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <div>
          <div class="report-section-title">B. Biaya Tenaga Kerja Langsung (${escapeHtml(p.periode_label || 'Harian')})</div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Posisi</th>
                  <th class="text-center">Pekerja</th>
                  <th class="text-right">Upah / Jam</th>
                  <th class="text-center">Jam (${escapeHtml(p.periode_label || 'Harian')})</th>
                  <th>Sistem Bayar</th>
                  <th class="text-right">Total (${escapeHtml(p.periode_label || 'Harian')})</th>
                  <th>Sumber</th>
                </tr>
              </thead>
              <tbody>
                ${tkList.map((t) => `
                  <tr>
                    <td>${escapeHtml(t.nama_posisi)}</td>
                    <td class="text-center">${t.jumlah_pekerja} orang</td>
                    <td class="text-right">${formatRupiah(t.upah_per_jam)}</td>
                    <td class="text-center">${formatNumber((t.jam_kerja_per_hari || 0) * (p.hari_periode || 1), 1)} jam</td>
                    <td>${escapeHtml(t.sistem_pembayaran)}</td>
                    <td class="text-right">${formatRupiah(t.total_biaya_periode != null ? t.total_biaya_periode : t.total_biaya_harian)}</td>
                    <td>${renderSourceBadge(t.sumber_data)}</td>
                  </tr>
                `).join('')}
              </tbody>
              <tfoot>
                <tr class="table-total">
                  <td colspan="5">Total Biaya Tenaga Kerja Langsung</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_tenaga_kerja)}</td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <div>
          <div class="report-section-title">C. Biaya Overhead Pabrik (Alokasi ${escapeHtml(p.periode_label || 'Harian')} — ${p.hari_periode || 1}/${p.hari_operasional_bulan} hari)</div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Jenis Biaya</th>
                  <th class="text-right">Biaya / Bulan</th>
                  <th class="text-right">Alokasi ${escapeHtml(p.periode_label || 'Harian')}</th>
                  <th>Sumber</th>
                </tr>
              </thead>
              <tbody>
                ${ohList.map((o, i) => `
                  <tr>
                    <td>${i + 1}</td>
                    <td>${escapeHtml(o.nama_biaya)}</td>
                    <td class="text-right">${formatRupiah(o.biaya_per_bulan)}</td>
                    <td class="text-right">${formatRupiah(o.biaya_periode != null ? o.biaya_periode : o.biaya_per_hari, 2)}</td>
                    <td>${renderSourceBadge(o.sumber_data)}</td>
                  </tr>
                `).join('')}
              </tbody>
              <tfoot>
                <tr class="table-total">
                  <td colspan="2">Total Biaya Overhead Pabrik (Dibulatkan ke Rupiah)</td>
                  <td class="text-right">${formatRupiah(p.total_overhead_bulanan)}</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_overhead)}</td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <div>
          <div class="report-section-title">D. Rekapitulasi Total Biaya Produksi &amp; Biaya per Gelas (Pembagi: ${formatNumber(p.jumlah_produksi, 0)} gelas produksi)</div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Komponen Biaya</th>
                  <th class="text-right">Total Biaya Produksi</th>
                  <th class="text-right">Biaya per Gelas</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Biaya Bahan Baku (BBB)</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_bahan_baku)}</td>
                  <td class="text-right"><strong>${formatRupiah(p.bbb_per_unit != null ? p.bbb_per_unit : p.biaya_bahan_baku_per_unit, 2)}</strong></td>
                </tr>
                <tr>
                  <td>Biaya Tenaga Kerja Langsung (BTKL)</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_tenaga_kerja)}</td>
                  <td class="text-right"><strong>${formatRupiah(p.btkl_per_unit != null ? p.btkl_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_tenaga_kerja / p.jumlah_produksi : 0), 2)}</strong></td>
                </tr>
                <tr>
                  <td>Biaya Overhead Pabrik (BOP — alokasi ${p.hari_periode || 1}/${p.hari_operasional_bulan} hari)</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_overhead)}</td>
                  <td class="text-right"><strong>${formatRupiah(p.bop_per_unit != null ? p.bop_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_overhead / p.jumlah_produksi : 0), 2)}</strong></td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="table-total">
                  <td>Total Biaya Produksi &amp; HPP per Gelas</td>
                  <td class="text-right">${formatRupiah(p.total_biaya_produksi)}</td>
                  <td class="text-right">${formatRupiah(p.hpp_per_unit, 2)}</td>
                </tr>
                <tr>
                  <td>Harga Jual per Gelas</td>
                  <td class="text-right muted">-</td>
                  <td class="text-right"><strong>${formatRupiah(p.harga_jual_per_unit)}</strong></td>
                </tr>
                <tr class="table-total">
                  <td>Laba Kotor per Gelas (Margin ${formatNumber(p.margin_persen, 2)}%)</td>
                  <td class="text-right muted">-</td>
                  <td class="text-right">${formatRupiah(p.selisih_per_unit, 2)}</td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div class="sub-note" style="margin-top:6px;">
            Rumus HPP/gelas: ${formatRupiah(p.bbb_per_unit != null ? p.bbb_per_unit : p.biaya_bahan_baku_per_unit, 2)} + ${formatRupiah(p.btkl_per_unit != null ? p.btkl_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_tenaga_kerja / p.jumlah_produksi : 0), 2)} + ${formatRupiah(p.bop_per_unit != null ? p.bop_per_unit : (p.jumlah_produksi > 0 ? p.total_biaya_overhead / p.jumlah_produksi : 0), 2)} = <strong>${formatRupiah(p.hpp_per_unit, 2)} / gelas</strong>
          </div>
        </div>

        ${produkCardsLap.length > 0 ? `
          <div>
            <div class="report-section-title">E. Ringkasan HPP Setiap Produk / Varian (${escapeHtml(p.periode_label || 'Harian')})</div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Produk / Varian</th>
                    <th class="text-right">Produksi</th>
                    <th class="text-right">BBB / Gls</th>
                    <th class="text-right">BTKL / Gls</th>
                    <th class="text-right">BOP / Gls</th>
                    <th class="text-right">HPP / Gls</th>
                    <th class="text-right">Total Biaya</th>
                    <th class="text-right">Harga Jual</th>
                    <th class="text-right">Laba / Gls</th>
                  </tr>
                </thead>
                <tbody>
                  ${produkCardsLap.map((c) => `
                    <tr>
                      <td>
                        <strong>${escapeHtml(c.nama_produk)}</strong>
                        ${c.resep_khusus ? '' : `<span class="sub-note">Mengacu resep ${escapeHtml(c.resep_acuan || 'utama')}</span>`}
                      </td>
                      <td class="text-right">${formatNumber(c.jumlah_produksi, 0)} gls</td>
                      <td class="text-right">${formatRupiah(c.bbb_per_unit, 2)}</td>
                      <td class="text-right">${formatRupiah(c.btkl_per_unit != null ? c.btkl_per_unit : (c.jumlah_produksi > 0 ? c.total_btkl / c.jumlah_produksi : 0), 2)}</td>
                      <td class="text-right">${formatRupiah(c.bop_per_unit != null ? c.bop_per_unit : (c.jumlah_produksi > 0 ? c.total_bop / c.jumlah_produksi : 0), 2)}</td>
                      <td class="text-right"><strong>${formatRupiah(c.hpp_per_unit, 2)}</strong></td>
                      <td class="text-right">${formatRupiah(c.total_biaya_produksi)}</td>
                      <td class="text-right">${formatRupiah(c.harga_jual)}</td>
                      <td class="text-right">${formatRupiah(c.laba_kotor_per_unit, 2)}</td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </div>
        ` : ''}

        <div class="report-footer">
          <div>
            <strong>Keterangan Sumber Data:</strong><br>
            • <strong>Hasil Wawancara</strong>: Identitas usaha, jumlah pekerja di booth (2 orang), dan varian paling laris.<br>
            • <strong>Estimasi</strong>: Angka perhitungan sementara yang dapat diubah sesuai kondisi aktual usaha.<br>
            • Es batu dan kemasan sudah dihitung di Biaya Bahan Baku (tidak dihitung ulang di Overhead).
          </div>
          <div class="text-right" style="min-width:180px;">
            Pemilik Usaha,<br><br><br>
            <strong>${escapeHtml(id.nama_pemilik)}</strong><br>
            ${escapeHtml(id.nama_usaha)}
          </div>
        </div>
      </div>
    `;

    const backBtn = $('backToLiveReportBtn');
    if (backBtn) {
      backBtn.addEventListener('click', () => {
        state.viewingSnapshot = null;
        renderLaporan();
      });
    }

    // Riwayat laporan
    const rBody = $('riwayatLaporanBody');
    if (state.riwayatLaporan.length === 0) {
      rBody.innerHTML = '<tr><td colspan="8" class="empty-state">Belum ada riwayat laporan tersimpan. Klik <strong>Simpan Riwayat</strong> di atas untuk mengarsipkan perhitungan saat ini.</td></tr>';
      return;
    }

    rBody.innerHTML = state.riwayatLaporan.map((l) => `
      <tr>
        <td><strong>${escapeHtml(l.kode_laporan)}</strong></td>
        <td>${escapeHtml(l.periode_label)}</td>
        <td>${escapeHtml(l.produk_varian)}</td>
        <td class="text-right">${formatNumber(l.jumlah_produksi, 0)} gls</td>
        <td class="text-right">${formatRupiah(l.total_biaya_produksi)}</td>
        <td class="text-right"><strong>${formatRupiah(l.hpp_per_unit, 2)}</strong></td>
        <td class="text-right">${formatRupiah(l.selisih_per_unit, 2)}</td>
        <td class="text-center">
          <div class="row-actions">
            <button type="button" class="btn btn-soft btn-xs" data-view-laporan="${l.id}">Lihat</button>
            <a class="btn btn-primary btn-xs" href="api/laporan_pdf.php?laporan_id=${l.id}">PDF</a>
            <button type="button" class="btn btn-danger btn-xs" data-delete-laporan="${l.id}">Hapus</button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  // ======================== RENDER 10: BACKUP, RESTORE & RESET ========================
  function renderBackup() {
    const grid = $('backupCountsGrid');
    if (!grid) return;
    const c = state.backupCounts || {};
    const labels = [
      ['identitas_usaha', 'Identitas Usaha'],
      ['produk_varian', 'Produk / Varian'],
      ['bahan_baku', 'Bahan Baku'],
      ['tenaga_kerja', 'Tenaga Kerja'],
      ['overhead_pabrik', 'Overhead Pabrik'],
      ['produksi', 'Catatan Produksi'],
      ['laporan_hpp', 'Riwayat Laporan'],
      ['users', 'Akun Login (Aman)']
    ];
    grid.innerHTML = labels.map(([k, lbl]) => `
      <div class="bkp-count-box">
        <span>${escapeHtml(lbl)}</span>
        <strong>${formatNumber(c[k] || 0, 0)} baris</strong>
      </div>
    `).join('');
  }

  function openProdukModal(item = null) {
    const isEdit = Boolean(item);
    const varianResep = [...new Set(state.bahanAll.map((b) => b.produk_varian))];
    openModal({
      title: isEdit ? 'Edit Produk / Varian' : 'Tambah Produk / Varian Baru',
      submitText: isEdit ? 'Perbarui Produk' : 'Simpan Produk',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mPrdNama">Nama Produk / Varian *</label>
            <input type="text" id="mPrdNama" value="${escapeHtml(item ? item.nama_produk : '')}" required placeholder="Contoh: Sticky Milk Strawberry">
          </div>
          <div class="form-group">
            <label for="mPrdTarget">Target Produksi Harian (cup) *</label>
            <input type="number" id="mPrdTarget" min="1" step="1" value="${item ? item.target_produksi_harian : 60}" required>
          </div>
          <div class="form-group">
            <label for="mPrdHarga">Harga Jual per Cup (Rp) *</label>
            <input type="number" id="mPrdHarga" min="1" step="100" value="${item ? item.harga_jual : 10000}" required>
          </div>
          <div class="form-group">
            <label for="mPrdAcuan">Resep Acuan (Jika Resep Khusus Belum Ada)</label>
            <select id="mPrdAcuan">
              <option value="">(Tidak ada — saya akan isi resep khusus)</option>
              ${varianResep.map((v) => `<option value="${escapeHtml(v)}" ${(item && item.resep_acuan === v) ? 'selected' : ''}>Mengacu: ${escapeHtml(v)}</option>`).join('')}
            </select>
          </div>
          ${!isEdit ? `
            <div class="form-group">
              <label for="mPrdSalin">Salin Resep untuk Diedit?</label>
              <select id="mPrdSalin">
                <option value="">Jangan salin (gunakan acuan)</option>
                ${varianResep.map((v) => `<option value="${escapeHtml(v)}">Salin dari: ${escapeHtml(v)}</option>`).join('')}
              </select>
            </div>
          ` : ''}
          <div class="form-group">
            <label for="mPrdSumber">Sumber Data</label>
            <select id="mPrdSumber">
              <option value="estimasi" ${(!item || item.sumber_data === 'estimasi') ? 'selected' : ''}>Estimasi</option>
              <option value="wawancara" ${(item && item.sumber_data === 'wawancara') ? 'selected' : ''}>Hasil Wawancara</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="mPrdDesc">Deskripsi / Catatan</label>
            <input type="text" id="mPrdDesc" value="${escapeHtml(item ? (item.deskripsi || '') : '')}" placeholder="Opsional: keterangan varian minuman">
          </div>
        </div>
      `,
      onSubmit: async () => {
        const payload = {
          nama_produk: $('mPrdNama').value.trim(),
          target_produksi_harian: $('mPrdTarget').value,
          harga_jual: $('mPrdHarga').value,
          resep_acuan: $('mPrdAcuan').value,
          sumber_data: $('mPrdSumber').value,
          deskripsi: $('mPrdDesc').value.trim(),
          status_aktif: 1
        };
        if (!isEdit && $('mPrdSalin')) {
          payload.salin_resep_dari = $('mPrdSalin').value;
        }
        if (!payload.nama_produk) return showModalError('Nama produk / varian wajib diisi.');
        if (Number(payload.target_produksi_harian) < 1) return showModalError('Target produksi minimal 1 cup.');
        if (Number(payload.harga_jual) < 1) return showModalError('Harga jual harus lebih besar dari 0.');

        if (isEdit) {
          payload.id = item.id;
          const res = await apiRequest('api/produk.php', { method: 'PUT', body: payload });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/produk.php', { method: 'POST', body: payload });
          showToast(res.message);
        }
        closeModal();
        await loadAllData();
      }
    });
  }

  function openResetModal(mode) {
    const isSeed = mode === 'seed';
    openModal({
      title: isSeed ? 'Konfirmasi Reset ke Data Awal' : 'Konfirmasi Kosongkan Seluruh Data',
      submitText: isSeed ? 'Ya, Reset ke Data Awal' : 'Ya, Kosongkan Data',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <p style="font-size:13.6px;line-height:1.55;">
              ${isSeed
                ? 'Tindakan ini akan menghapus perubahan data saat ini dan mengembalikan database ke <strong>data awal contoh Sticky Milk</strong>. Akun login pengguna tetap aman.'
                : 'Tindakan ini akan <strong>mengosongkan seluruh data</strong> identitas usaha, produk, bahan baku, tenaga kerja, overhead, produksi, dan riwayat laporan. Akun login pengguna tetap aman.'}
            </p>
            <p style="font-size:12.8px;color:#A52A22;margin-top:8px;font-weight:600;">
              Saran: Unduh file Backup terlebih dahulu sebelum melanjutkan.
            </p>
          </div>
          <div class="form-group full">
            <label for="mResetConfirmText">Ketik <code>RESET</code> untuk mengonfirmasi *</label>
            <input type="text" id="mResetConfirmText" placeholder="RESET" autocomplete="off" required>
          </div>
        </div>
      `,
      onSubmit: async () => {
        const text = $('mResetConfirmText').value.trim().toUpperCase();
        if (text !== 'RESET') {
          return showModalError('Anda harus mengetik kata RESET dengan benar.');
        }
        const res = await apiRequest('api/backup.php?action=reset', {
          method: 'POST',
          body: { mode, konfirmasi: 'RESET' }
        });
        showToast(res.message);
        state.activeProduksiId = null;
        state.viewingSnapshot = null;
        localStorage.removeItem('sm_active_produksi_id');
        closeModal();
        await loadAllData();
      }
    });
  }

  // ======================== MODAL SYSTEM ========================
  function openModal({ title, bodyHtml, submitText = 'Simpan Data', onSubmit, onMount }) {
    $('modalTitle').textContent = title;
    $('modalBody').innerHTML = bodyHtml;
    $('modalSubmitBtn').textContent = submitText;
    $('modalError').classList.add('hidden');
    $('modalError').textContent = '';
    $('modalPreview').classList.add('hidden');
    $('modalPreview').innerHTML = '';
    state.modalSubmitHandler = onSubmit;
    $('crudModal').classList.remove('hidden');
    if (typeof onMount === 'function') onMount();
  }

  function closeModal() {
    $('crudModal').classList.add('hidden');
    state.modalSubmitHandler = null;
  }

  function showModalError(msg) {
    const el = $('modalError');
    el.textContent = msg;
    el.classList.remove('hidden');
  }

  function openConfirm(message, onConfirm) {
    $('confirmMessage').textContent = message;
    state.pendingDelete = onConfirm;
    $('confirmModal').classList.remove('hidden');
  }

  function closeConfirm() {
    $('confirmModal').classList.add('hidden');
    state.pendingDelete = null;
  }

  // ======================== RENDER 9: MANAJEMEN AKUN ========================
  function renderAkun() {
    const list = state.usersList || [];
    const total = list.length;
    const adminAktif = list.filter((u) => u.role === 'admin' && Number(u.status_aktif) === 1).length;
    const userAktif = list.filter((u) => u.role === 'pengguna' && Number(u.status_aktif) === 1).length;

    $('akunTotalStat').textContent = `${total} akun`;
    $('akunAdminStat').textContent = `${adminAktif} akun`;
    $('akunUserStat').textContent = `${userAktif} akun`;

    const tbody = $('akunTableBody');
    if (list.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Belum ada akun terdaftar.</td></tr>';
      return;
    }

    const currentId = state.currentUser ? Number(state.currentUser.id) : 0;
    tbody.innerHTML = list.map((u, i) => {
      const isSelf = Number(u.id) === currentId;
      const roleBadge = u.role === 'admin'
        ? '<span class="badge badge-admin">Admin</span>'
        : '<span class="badge badge-pengguna">Pengguna</span>';
      const statusBadge = Number(u.status_aktif) === 1
        ? '<span class="badge badge-aktif">Aktif</span>'
        : '<span class="badge badge-nonaktif">Nonaktif</span>';

      return `
        <tr>
          <td>${i + 1}</td>
          <td>
            <strong>${escapeHtml(u.nama_lengkap)}</strong>
            ${isSelf ? '<span class="sub-note"><span class="badge badge-active-ref">Akun Anda</span></span>' : ''}
          </td>
          <td><code>${escapeHtml(u.username)}</code></td>
          <td>${roleBadge}</td>
          <td>${statusBadge}</td>
          <td>${escapeHtml(formatDateTimeId(u.last_login))}</td>
          <td class="text-center">
            <div class="row-actions">
              <button type="button" class="btn btn-soft btn-xs" data-edit-akun="${u.id}">Edit</button>
              <button type="button" class="btn btn-caramel btn-xs" data-pass-akun="${u.id}">Password</button>
              ${isSelf ? '' : `<button type="button" class="btn btn-danger btn-xs" data-delete-akun="${u.id}">Hapus</button>`}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  function openAddAkunModal() {
    openModal({
      title: 'Tambah Akun Pengguna Baru',
      submitText: 'Simpan Akun',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mAkunNama">Nama Pengguna *</label>
            <input type="text" id="mAkunNama" required maxlength="100" placeholder="Contoh: Siti Rahmah">
          </div>
          <div class="form-group">
            <label for="mAkunUsername">Username *</label>
            <input type="text" id="mAkunUsername" required maxlength="50" placeholder="Contoh: siti.rahmah">
            <small class="help-text">3–50 karakter (huruf, angka, titik, _, -). Harus unik.</small>
          </div>
          <div class="form-group">
            <label for="mAkunRole">Hak Akses</label>
            <select id="mAkunRole">
              <option value="pengguna">Pengguna (Operasional HPP)</option>
              <option value="admin">Admin (Akses Penuh)</option>
            </select>
          </div>
          <div class="form-group">
            <label for="mAkunPass">Password *</label>
            <input type="password" id="mAkunPass" required minlength="6" placeholder="Minimal 6 karakter">
          </div>
          <div class="form-group">
            <label for="mAkunPassConfirm">Konfirmasi Password *</label>
            <input type="password" id="mAkunPassConfirm" required minlength="6" placeholder="Ulangi password">
          </div>
          <div class="form-group">
            <label for="mAkunStatus">Status Akun</label>
            <select id="mAkunStatus">
              <option value="1" selected>Aktif</option>
              <option value="0">Nonaktif</option>
            </select>
          </div>
        </div>
      `,
      onSubmit: async () => {
        const payload = {
          nama_lengkap: $('mAkunNama').value.trim(),
          username: $('mAkunUsername').value.trim(),
          password: $('mAkunPass').value,
          konfirmasi_password: $('mAkunPassConfirm').value,
          role: $('mAkunRole').value,
          status_aktif: Number($('mAkunStatus').value)
        };

        if (!payload.nama_lengkap || !payload.username) {
          return showModalError('Nama pengguna dan username wajib diisi.');
        }
        if (payload.password.length < 6) {
          return showModalError('Password minimal 6 karakter.');
        }
        if (payload.password !== payload.konfirmasi_password) {
          return showModalError('Password dan konfirmasi password tidak sama.');
        }

        const res = await apiRequest('api/users.php', { method: 'POST', body: payload });
        showToast(res.message);
        closeModal();
        await loadAllData();
      }
    });
  }

  function openEditAkunModal(item) {
    const isSelf = state.currentUser && Number(item.id) === Number(state.currentUser.id);
    openModal({
      title: `Edit Akun — ${item.username}`,
      submitText: 'Perbarui Akun',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mAkunEditNama">Nama Pengguna *</label>
            <input type="text" id="mAkunEditNama" required maxlength="100" value="${escapeHtml(item.nama_lengkap)}">
          </div>
          <div class="form-group">
            <label for="mAkunEditUsername">Username *</label>
            <input type="text" id="mAkunEditUsername" required maxlength="50" value="${escapeHtml(item.username)}">
          </div>
          <div class="form-group">
            <label for="mAkunEditRole">Hak Akses</label>
            <select id="mAkunEditRole" ${isSelf ? 'disabled' : ''}>
              <option value="pengguna" ${item.role === 'pengguna' ? 'selected' : ''}>Pengguna (Operasional HPP)</option>
              <option value="admin" ${item.role === 'admin' ? 'selected' : ''}>Admin (Akses Penuh)</option>
            </select>
            ${isSelf ? '<small class="help-text">Tidak dapat menurunkan hak akses akun sendiri.</small>' : ''}
          </div>
          <div class="form-group">
            <label for="mAkunEditStatus">Status Akun</label>
            <select id="mAkunEditStatus" ${isSelf ? 'disabled' : ''}>
              <option value="1" ${Number(item.status_aktif) === 1 ? 'selected' : ''}>Aktif</option>
              <option value="0" ${Number(item.status_aktif) === 0 ? 'selected' : ''}>Nonaktif</option>
            </select>
          </div>
        </div>
      `,
      onSubmit: async () => {
        const payload = {
          id: item.id,
          nama_lengkap: $('mAkunEditNama').value.trim(),
          username: $('mAkunEditUsername').value.trim(),
          role: isSelf ? item.role : $('mAkunEditRole').value,
          status_aktif: isSelf ? 1 : Number($('mAkunEditStatus').value)
        };

        if (!payload.nama_lengkap || !payload.username) {
          return showModalError('Nama pengguna dan username wajib diisi.');
        }

        const res = await apiRequest('api/users.php', { method: 'PUT', body: payload });
        showToast(res.message);
        if (isSelf && res.data) {
          state.currentUser = Object.assign({}, state.currentUser, res.data);
          applyRoleUI();
        }
        closeModal();
        await loadAllData();
      }
    });
  }

  function openPasswordAkunModal(item) {
    openModal({
      title: `Ubah Password — ${item.username}`,
      submitText: 'Simpan Password Baru',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mAkunNewPass">Password Baru *</label>
            <input type="password" id="mAkunNewPass" required minlength="6" placeholder="Minimal 6 karakter">
          </div>
          <div class="form-group full">
            <label for="mAkunNewPassConfirm">Konfirmasi Password Baru *</label>
            <input type="password" id="mAkunNewPassConfirm" required minlength="6" placeholder="Ulangi password baru">
          </div>
        </div>
      `,
      onSubmit: async () => {
        const password = $('mAkunNewPass').value;
        const konfirmasi = $('mAkunNewPassConfirm').value;
        if (password.length < 6) {
          return showModalError('Password baru minimal 6 karakter.');
        }
        if (password !== konfirmasi) {
          return showModalError('Password baru dan konfirmasi password tidak sama.');
        }

        const res = await apiRequest('api/users.php', {
          method: 'PUT',
          body: {
            id: item.id,
            mode: 'change_password',
            password,
            konfirmasi_password: konfirmasi
          }
        });
        showToast(res.message);
        closeModal();
      }
    });
  }

  async function handleLogout() {
    try {
      const res = await apiRequest('api/auth.php?action=logout', {
        method: 'POST',
        skipAuthRedirect: true
      });
      showToast(res.message || 'Berhasil logout.');
    } catch (err) {
      // tetap keluarkan di sisi UI
    }
    state.viewingSnapshot = null;
    $('loginForm').reset();
    showLoginScreen('', 'success');
  }

  // ======================== MODAL: BAHAN BAKU ========================
  function openBahanModal(item = null) {
    const isEdit = Boolean(item);
    const defaultVarian = item ? item.produk_varian : (state.bahanVarianFilter !== 'semua' ? state.bahanVarianFilter : 'Sticky Milk Cokelat');

    openModal({
      title: isEdit ? 'Edit Bahan Baku' : 'Tambah Bahan Baku Baru',
      submitText: isEdit ? 'Perbarui Bahan' : 'Simpan Bahan',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group">
            <label for="mBahanVarian">Varian Produk *</label>
            <input type="text" id="mBahanVarian" list="varianDatalist" value="${escapeHtml(defaultVarian)}" required placeholder="Sticky Milk Cokelat">
            <datalist id="varianDatalist">
              ${((state.summary && state.summary.varian_list) || ['Sticky Milk Cokelat']).map((v) => `<option value="${escapeHtml(v)}">`).join('')}
            </datalist>
          </div>
          <div class="form-group">
            <label for="mBahanNama">Nama Bahan Baku *</label>
            <input type="text" id="mBahanNama" value="${escapeHtml(item ? item.nama_bahan : '')}" required placeholder="Contoh: Susu krimer">
          </div>
          <div class="form-group">
            <label for="mBahanQty">Jumlah Pemakaian / Gelas *</label>
            <input type="number" id="mBahanQty" min="0.01" step="any" value="${item ? item.jumlah_pemakaian : ''}" required placeholder="Contoh: 30">
          </div>
          <div class="form-group">
            <label for="mBahanSatuanPakai">Satuan Pemakaian *</label>
            <input type="text" id="mBahanSatuanPakai" list="satuanPakaiList" value="${escapeHtml(item ? item.satuan_pakai : 'gram')}" required>
            <datalist id="satuanPakaiList">
              <option value="gram"><option value="ml"><option value="porsi"><option value="set"><option value="pcs"><option value="sdm">
            </datalist>
          </div>
          <div class="form-group">
            <label for="mBahanHarga">Harga Satuan Beli (Rp) *</label>
            <input type="number" id="mBahanHarga" min="0" step="any" value="${item ? item.harga_beli : ''}" required placeholder="Contoh: 30000">
          </div>
          <div class="form-group">
            <label for="mBahanSatuanBeli">Satuan Beli *</label>
            <input type="text" id="mBahanSatuanBeli" list="satuanBeliList" value="${escapeHtml(item ? item.satuan_beli : 'kg')}" required>
            <datalist id="satuanBeliList">
              <option value="kg"><option value="liter"><option value="porsi"><option value="set"><option value="pcs"><option value="pack"><option value="ons"><option value="lusin">
            </datalist>
          </div>
          <div class="form-group">
            <label for="mBahanIsi">Isi per Satuan Beli *</label>
            <input type="number" id="mBahanIsi" min="0.01" step="any" value="${item ? item.isi_per_satuan_beli : 1000}" required>
            <small class="help-text">Misal 1 kg = 1000 gram, 1 liter = 1000 ml, 1 porsi = 1.</small>
          </div>
          <div class="form-group">
            <label for="mBahanSumber">Sumber Data</label>
            <select id="mBahanSumber">
              <option value="estimasi" ${(!item || item.sumber_data === 'estimasi') ? 'selected' : ''}>Estimasi</option>
              <option value="wawancara" ${(item && item.sumber_data === 'wawancara') ? 'selected' : ''}>Hasil Wawancara</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="mBahanCatatan">Catatan</label>
            <input type="text" id="mBahanCatatan" value="${escapeHtml(item ? (item.catatan || '') : '')}" placeholder="Opsional: keterangan merek / supplier">
          </div>
        </div>
      `,
      onMount: () => {
        const preview = $('modalPreview');
        preview.classList.remove('hidden');

        const updateCalc = () => {
          const qty = Number($('mBahanQty').value || 0);
          const harga = Number($('mBahanHarga').value || 0);
          const isi = Number($('mBahanIsi').value || 0);
          const biaya = isi > 0 ? (qty / isi) * harga : 0;
          preview.innerHTML = `<span>Estimasi Biaya Pemakaian per Gelas</span><strong>${formatRupiah(biaya)}</strong>`;
        };

        const autoIsi = () => {
          const f = suggestConversionFactor($('mBahanSatuanPakai').value, $('mBahanSatuanBeli').value);
          $('mBahanIsi').value = f;
          updateCalc();
        };

        $('mBahanSatuanPakai').addEventListener('change', autoIsi);
        $('mBahanSatuanBeli').addEventListener('change', autoIsi);
        ['mBahanQty', 'mBahanHarga', 'mBahanIsi'].forEach((id) => {
          $(id).addEventListener('input', updateCalc);
        });
        updateCalc();
      },
      onSubmit: async () => {
        const payload = {
          produk_varian: $('mBahanVarian').value.trim(),
          nama_bahan: $('mBahanNama').value.trim(),
          jumlah_pemakaian: $('mBahanQty').value,
          satuan_pakai: $('mBahanSatuanPakai').value.trim(),
          harga_beli: $('mBahanHarga').value,
          satuan_beli: $('mBahanSatuanBeli').value.trim(),
          isi_per_satuan_beli: $('mBahanIsi').value,
          sumber_data: $('mBahanSumber').value,
          catatan: $('mBahanCatatan').value.trim()
        };

        if (!payload.produk_varian || !payload.nama_bahan || !payload.satuan_pakai || !payload.satuan_beli) {
          return showModalError('Varian, nama bahan, satuan pakai, dan satuan beli wajib diisi.');
        }
        if (Number(payload.jumlah_pemakaian) <= 0 || Number(payload.isi_per_satuan_beli) <= 0) {
          return showModalError('Jumlah pemakaian dan isi per satuan beli harus lebih besar dari 0.');
        }
        if (payload.harga_beli === '' || Number(payload.harga_beli) < 0) {
          return showModalError('Harga satuan beli tidak boleh kosong atau negatif.');
        }

        if (isEdit) {
          payload.id = item.id;
          const res = await apiRequest('api/bahan_baku.php', { method: 'PUT', body: payload });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/bahan_baku.php', { method: 'POST', body: payload });
          showToast(res.message);
        }
        closeModal();
        state.bahanVarianFilter = payload.produk_varian;
        await loadAllData();
      }
    });
  }

  // ======================== MODAL: TENAGA KERJA ========================
  function openTkModal(item = null) {
    const isEdit = Boolean(item);
    openModal({
      title: isEdit ? 'Edit Data Tenaga Kerja' : 'Tambah Data Tenaga Kerja',
      submitText: isEdit ? 'Perbarui Data' : 'Simpan Data',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mTkPosisi">Nama Posisi / Kelompok Pekerja *</label>
            <input type="text" id="mTkPosisi" value="${escapeHtml(item ? item.nama_posisi : '')}" required placeholder="Contoh: Pekerja Booth / Shift Sore">
          </div>
          <div class="form-group">
            <label for="mTkJumlah">Jumlah Pekerja (orang) *</label>
            <input type="number" id="mTkJumlah" min="1" step="1" value="${item ? item.jumlah_pekerja : 1}" required>
          </div>
          <div class="form-group">
            <label for="mTkUpah">Upah per Jam (Rp) *</label>
            <input type="number" id="mTkUpah" min="0" step="100" value="${item ? item.upah_per_jam : 5000}" required>
          </div>
          <div class="form-group">
            <label for="mTkJam">Jam Kerja per Hari *</label>
            <input type="number" id="mTkJam" min="0.5" max="24" step="0.5" value="${item ? item.jam_kerja_per_hari : 8}" required>
          </div>
          <div class="form-group">
            <label for="mTkSistem">Sistem Pembayaran</label>
            <select id="mTkSistem">
              <option value="Harian" ${(!item || item.sistem_pembayaran === 'Harian') ? 'selected' : ''}>Harian</option>
              <option value="Mingguan" ${(item && item.sistem_pembayaran === 'Mingguan') ? 'selected' : ''}>Mingguan</option>
              <option value="Bulanan" ${(item && item.sistem_pembayaran === 'Bulanan') ? 'selected' : ''}>Bulanan</option>
            </select>
          </div>
          <div class="form-group">
            <label for="mTkStatus">Status</label>
            <select id="mTkStatus">
              <option value="1" ${(!item || Number(item.status_aktif) === 1) ? 'selected' : ''}>Aktif</option>
              <option value="0" ${(item && Number(item.status_aktif) === 0) ? 'selected' : ''}>Nonaktif</option>
            </select>
          </div>
          <div class="form-group">
            <label for="mTkSumber">Sumber Data</label>
            <select id="mTkSumber">
              <option value="estimasi" ${(!item || item.sumber_data === 'estimasi') ? 'selected' : ''}>Estimasi</option>
              <option value="wawancara" ${(item && item.sumber_data === 'wawancara') ? 'selected' : ''}>Hasil Wawancara</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="mTkCatatan">Catatan</label>
            <input type="text" id="mTkCatatan" value="${escapeHtml(item ? (item.catatan || '') : '')}" placeholder="Opsional: keterangan shift atau sumber data">
          </div>
        </div>
      `,
      onMount: () => {
        const preview = $('modalPreview');
        preview.classList.remove('hidden');
        const update = () => {
          const total = Number($('mTkJumlah').value || 0) * Number($('mTkUpah').value || 0) * Number($('mTkJam').value || 0);
          preview.innerHTML = `<span>Total Biaya Tenaga Kerja per Hari</span><strong>${formatRupiah(total)}</strong>`;
        };
        ['mTkJumlah', 'mTkUpah', 'mTkJam'].forEach((id) => $(id).addEventListener('input', update));
        update();
      },
      onSubmit: async () => {
        const payload = {
          nama_posisi: $('mTkPosisi').value.trim(),
          jumlah_pekerja: $('mTkJumlah').value,
          upah_per_jam: $('mTkUpah').value,
          jam_kerja_per_hari: $('mTkJam').value,
          sistem_pembayaran: $('mTkSistem').value,
          status_aktif: Number($('mTkStatus').value),
          sumber_data: $('mTkSumber').value,
          catatan: $('mTkCatatan').value.trim()
        };

        if (!payload.nama_posisi) return showModalError('Nama posisi / kelompok pekerja wajib diisi.');
        if (Number(payload.jumlah_pekerja) < 1) return showModalError('Jumlah pekerja minimal 1 orang.');
        if (payload.upah_per_jam === '' || Number(payload.upah_per_jam) < 0) return showModalError('Upah per jam tidak boleh negatif.');
        if (Number(payload.jam_kerja_per_hari) <= 0 || Number(payload.jam_kerja_per_hari) > 24) return showModalError('Jam kerja per hari harus antara 0,5 hingga 24 jam.');

        if (isEdit) {
          payload.id = item.id;
          const res = await apiRequest('api/tenaga_kerja.php', { method: 'PUT', body: payload });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/tenaga_kerja.php', { method: 'POST', body: payload });
          showToast(res.message);
        }
        closeModal();
        await loadAllData();
      }
    });
  }

  // ======================== MODAL: OVERHEAD ========================
  function openOhModal(item = null) {
    const isEdit = Boolean(item);
    openModal({
      title: isEdit ? 'Edit Biaya Overhead Pabrik' : 'Tambah Biaya Overhead Pabrik',
      submitText: isEdit ? 'Perbarui Overhead' : 'Simpan Overhead',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group full">
            <label for="mOhNama">Jenis Biaya Overhead *</label>
            <input type="text" id="mOhNama" value="${escapeHtml(item ? item.nama_biaya : '')}" required placeholder="Contoh: Kebersihan, WiFi, Sewa tempat">
            <small class="help-text">Jangan masukkan es batu atau kemasan (gelas & sedotan) karena sudah ada di Bahan Baku.</small>
          </div>
          <div class="form-group">
            <label for="mOhBulan">Biaya per Bulan (Rp) *</label>
            <input type="number" id="mOhBulan" min="0" step="1000" value="${item ? item.biaya_per_bulan : ''}" required placeholder="Contoh: 300000">
          </div>
          <div class="form-group">
            <label for="mOhSumber">Sumber Data</label>
            <select id="mOhSumber">
              <option value="estimasi" ${(!item || item.sumber_data === 'estimasi') ? 'selected' : ''}>Estimasi</option>
              <option value="wawancara" ${(item && item.sumber_data === 'wawancara') ? 'selected' : ''}>Hasil Wawancara</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="mOhCatatan">Catatan</label>
            <input type="text" id="mOhCatatan" value="${escapeHtml(item ? (item.catatan || '') : '')}" placeholder="Opsional: keterangan estimasi biaya">
          </div>
        </div>
      `,
      onMount: () => {
        const preview = $('modalPreview');
        preview.classList.remove('hidden');
        const update = () => {
          const bulanan = Number($('mOhBulan').value || 0);
          const harian = state.overheadHari > 0 ? bulanan / state.overheadHari : 0;
          preview.innerHTML = `<span>Alokasi Harian (÷ ${state.overheadHari} hari)</span><strong>${formatRupiah(harian, 2)} / hari</strong>`;
        };
        $('mOhBulan').addEventListener('input', update);
        update();
      },
      onSubmit: async () => {
        const payload = {
          nama_biaya: $('mOhNama').value.trim(),
          biaya_per_bulan: $('mOhBulan').value,
          sumber_data: $('mOhSumber').value,
          catatan: $('mOhCatatan').value.trim()
        };

        if (!payload.nama_biaya) return showModalError('Jenis biaya overhead wajib diisi.');
        if (payload.biaya_per_bulan === '' || Number(payload.biaya_per_bulan) < 0) return showModalError('Biaya per bulan tidak boleh kosong atau negatif.');

        if (isEdit) {
          payload.id = item.id;
          const res = await apiRequest('api/overhead.php', { method: 'PUT', body: payload });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/overhead.php', { method: 'POST', body: payload });
          showToast(res.message);
        }
        closeModal();
        await loadAllData();
      }
    });
  }

  // ======================== MODAL: PRODUKSI ========================
  function openProduksiModal(item = null) {
    const isEdit = Boolean(item);
    const defaultHarga = state.summary ? Number(state.summary.identitas.harga_jual_default || 10000) : 10000;
    openModal({
      title: isEdit ? 'Edit Data Produksi & Penjualan' : 'Tambah Data Produksi Baru',
      submitText: isEdit ? 'Perbarui Produksi' : 'Simpan Produksi',
      bodyHtml: `
        <div class="form-grid">
          <div class="form-group">
            <label for="mProdTanggal">Tanggal Produksi *</label>
            <input type="date" id="mProdTanggal" value="${escapeHtml(item ? item.tanggal : todayIso())}" required>
          </div>
          <div class="form-group">
            <label for="mProdVarian">Nama Varian Minuman *</label>
            <input type="text" id="mProdVarian" list="prodVarianList" value="${escapeHtml(item ? item.produk_varian : 'Sticky Milk Cokelat')}" required>
            <datalist id="prodVarianList">
              ${((state.summary && state.summary.varian_list) || ['Sticky Milk Cokelat']).map((v) => `<option value="${escapeHtml(v)}">`).join('')}
            </datalist>
          </div>
          <div class="form-group">
            <label for="mProdQty">Jumlah Produksi (gelas) *</label>
            <input type="number" id="mProdQty" min="1" step="1" value="${item ? item.jumlah_produksi : 150}" required>
          </div>
          <div class="form-group">
            <label for="mProdJual">Jumlah Penjualan (gelas) *</label>
            <input type="number" id="mProdJual" min="0" step="1" value="${item ? item.jumlah_penjualan : 100}" required>
          </div>
          <div class="form-group">
            <label for="mProdCuaca">Kondisi Cuaca</label>
            <select id="mProdCuaca">
              ${['Cerah', 'Panas Terik', 'Berawan', 'Hujan'].map((c) => `<option value="${c}" ${((item ? item.kondisi_cuaca : 'Cerah') === c) ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
          </div>
          <div class="form-group">
            <label for="mProdHarga">Harga Jual per Gelas (Rp) *</label>
            <input type="number" id="mProdHarga" min="1" step="100" value="${item ? item.harga_jual_per_gelas : defaultHarga}" required>
          </div>
          <div class="form-group">
            <label for="mProdSumber">Sumber Data</label>
            <select id="mProdSumber">
              <option value="estimasi" ${(!item || item.sumber_data === 'estimasi') ? 'selected' : ''}>Estimasi</option>
              <option value="wawancara" ${(item && item.sumber_data === 'wawancara') ? 'selected' : ''}>Hasil Wawancara</option>
            </select>
          </div>
          <div class="form-group">
            <label for="mProdCatatan">Catatan</label>
            <input type="text" id="mProdCatatan" value="${escapeHtml(item ? (item.catatan || '') : '')}" placeholder="Misal: ramai sore / turun hujan">
          </div>
        </div>
      `,
      onMount: () => {
        const preview = $('modalPreview');
        preview.classList.remove('hidden');
        const update = () => {
          const prod = Number($('mProdQty').value || 0);
          const jual = Number($('mProdJual').value || 0);
          const sisa = prod - jual;
          if (sisa < 0) {
            preview.innerHTML = '<span style="color:#A52A22;font-weight:700;">Penjualan melebihi jumlah produksi!</span><strong style="color:#A52A22;">Periksa angka</strong>';
          } else {
            preview.innerHTML = '<span>Sisa Produksi Otomatis (Produksi − Penjualan)</span><strong>' + formatNumber(sisa, 0) + ' gelas</strong>';
          }
        };
        $('mProdQty').addEventListener('input', update);
        $('mProdJual').addEventListener('input', update);
        update();
      },
      onSubmit: async () => {
        const payload = {
          tanggal: $('mProdTanggal').value,
          produk_varian: $('mProdVarian').value.trim(),
          jumlah_produksi: $('mProdQty').value,
          jumlah_penjualan: $('mProdJual').value,
          kondisi_cuaca: $('mProdCuaca').value,
          harga_jual_per_gelas: $('mProdHarga').value,
          sumber_data: $('mProdSumber').value,
          catatan: $('mProdCatatan').value.trim()
        };

        if (!payload.tanggal || !payload.produk_varian) return showModalError('Tanggal dan nama varian minuman wajib diisi.');
        if (Number(payload.jumlah_produksi) <= 0) return showModalError('Jumlah produksi harus lebih besar dari 0.');
        if (Number(payload.jumlah_penjualan) < 0) return showModalError('Jumlah penjualan tidak boleh negatif.');
        if (Number(payload.jumlah_penjualan) > Number(payload.jumlah_produksi)) {
          return showModalError('Jumlah penjualan tidak boleh lebih besar dari jumlah produksi.');
        }
        if (Number(payload.harga_jual_per_gelas) <= 0) return showModalError('Harga jual per gelas harus lebih besar dari 0.');

        if (isEdit) {
          payload.id = item.id;
          const res = await apiRequest('api/produksi.php', { method: 'PUT', body: payload });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/produksi.php', { method: 'POST', body: payload });
          if (res.data && res.data.id) {
            state.activeProduksiId = Number(res.data.id);
            localStorage.setItem('sm_active_produksi_id', String(state.activeProduksiId));
          }
          showToast(res.message);
        }
        closeModal();
        await loadAllData();
      }
    });
  }

  // ======================== EVENT BINDING ========================
  function bindEvents() {
    // Login form & toggle password & tombol salin akun demo
    $('toggleLoginPasswordBtn').addEventListener('click', () => {
      const input = $('loginPassword');
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      $('eyeOpenIcon').classList.toggle('hidden', isHidden);
      $('eyeClosedIcon').classList.toggle('hidden', !isHidden);
      $('toggleLoginPasswordBtn').setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
    });

    document.querySelectorAll('.copy-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const target = $(btn.dataset.copyTarget);
        const label = btn.dataset.copyLabel || 'Teks';
        if (!target) return;
        const ok = await copyTextToClipboard(target.textContent.trim());
        if (ok) {
          const orig = btn.textContent;
          btn.textContent = 'Tersalin!';
          btn.classList.add('copied');
          showToast(`${label} berhasil disalin.`);
          setTimeout(() => {
            btn.textContent = orig;
            btn.classList.remove('copied');
          }, 1600);
        } else {
          showToast(`Gagal menyalin ${label}.`, 'error');
        }
      });
    });

    $('loginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const username = $('loginUsername').value.trim();
      const password = $('loginPassword').value;
      if (!username || !password) {
        return setLoginFeedback('Username dan password wajib diisi.', 'error');
      }

      const btn = $('loginSubmitBtn');
      btn.disabled = true;
      btn.querySelector('span').textContent = 'Memproses...';
      setLoginFeedback('');

      try {
        const res = await apiRequest('api/auth.php?action=login', {
          method: 'POST',
          skipAuthRedirect: true,
          body: { username, password }
        });
        setLoginFeedback(res.message || 'Login berhasil!', 'success');
        showToast(res.message || 'Login berhasil!');

        setTimeout(async () => {
          showAppShell(res.user);
          const initialHash = (window.location.hash || '').replace('#', '');
          navigateTo(PAGE_META[initialHash] ? initialHash : 'dashboard');
          await loadAllData();
          $('loginPassword').value = '';
        }, 420);
      } catch (err) {
        setLoginFeedback(err.message, 'error');
        btn.disabled = false;
        btn.querySelector('span').textContent = 'Login';
      }
    });

    $('sidebarLogoutBtn').addEventListener('click', handleLogout);
    $('topbarLogoutBtn').addEventListener('click', handleLogout);
    $('addAkunBtn').addEventListener('click', openAddAkunModal);

    // Sidebar nav
    document.querySelectorAll('.nav-item').forEach((btn) => {
      btn.addEventListener('click', () => navigateTo(btn.dataset.page));
    });
    document.querySelectorAll('[data-go]').forEach((btn) => {
      btn.addEventListener('click', () => navigateTo(btn.dataset.go));
    });

    $('menuToggleBtn').addEventListener('click', openSidebarMobile);
    $('sidebarCloseBtn').addEventListener('click', closeSidebarMobile);
    $('sidebarBackdrop').addEventListener('click', closeSidebarMobile);

    $('refreshBtn').addEventListener('click', loadAllData);
    $('retryDbBtn').addEventListener('click', loadAllData);

    $('activePeriodeSelect').addEventListener('change', async (e) => {
      state.activePeriode = ['harian', 'mingguan', 'bulanan'].includes(e.target.value) ? e.target.value : 'harian';
      state.viewingSnapshot = null;
      localStorage.setItem('sm_active_periode', state.activePeriode);
      await loadAllData();
      showToast(`Periode perhitungan diubah ke ${state.activePeriode.toUpperCase()}.`);
    });

    $('activeProduksiSelect').addEventListener('change', async (e) => {
      state.activeProduksiId = Number(e.target.value) || null;
      state.viewingSnapshot = null;
      if (state.activeProduksiId) {
        localStorage.setItem('sm_active_produksi_id', String(state.activeProduksiId));
      }
      await loadAllData();
    });

    // Identitas Usaha Submit
    $('identitasForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const payload = {
        nama_usaha: $('idNamaUsaha').value.trim(),
        nama_pemilik: $('idNamaPemilik').value.trim(),
        tanggal_berdiri: $('idTanggalBerdiri').value,
        lokasi_usaha: $('idLokasiUsaha').value.trim(),
        jumlah_pekerja_booth: $('idJumlahPekerja').value,
        hari_operasional_bulan: $('idHariOperasional').value,
        harga_jual_default: $('idHargaJualDefault').value,
        sumber_data: $('idSumberData').value,
        catatan: $('idCatatan').value.trim()
      };

      if (!payload.nama_usaha || !payload.nama_pemilik || !payload.tanggal_berdiri || !payload.lokasi_usaha) {
        return showToast('Semua kolom identitas wajib diisi.', 'error');
      }
      if (Number(payload.jumlah_pekerja_booth) < 1) {
        return showToast('Jumlah pekerja booth minimal 1 orang.', 'error');
      }
      if (Number(payload.hari_operasional_bulan) < 1 || Number(payload.hari_operasional_bulan) > 31) {
        return showToast('Hari operasional per bulan harus antara 1 sampai 31.', 'error');
      }
      if (Number(payload.harga_jual_default) <= 0) {
        return showToast('Harga jual default harus lebih besar dari 0.', 'error');
      }

      try {
        const res = await apiRequest('api/identitas.php', { method: 'PUT', body: payload });
        showToast(res.message);
        await loadAllData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    // Filter Bahan Baku & Tombol Tambah
    $('bahanVarianFilter').addEventListener('change', (e) => {
      state.bahanVarianFilter = e.target.value;
      renderBahanBaku();
    });
    $('addBahanBtn').addEventListener('click', () => openBahanModal(null));
    $('addTkBtn').addEventListener('click', () => openTkModal(null));
    $('addOhBtn').addEventListener('click', () => openOhModal(null));
    $('addProduksiBtn').addEventListener('click', () => openProduksiModal(null));
    $('addProdukBtn').addEventListener('click', () => openProdukModal(null));

    // Backup, Restore & Reset
    $('downloadBackupBtn').addEventListener('click', () => {
      window.location.href = 'api/backup.php?action=download';
      showToast('Mengunduh file backup database (.json)...');
    });

    $('restoreForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fileInput = $('restoreFileInput');
      if (!fileInput.files || fileInput.files.length === 0) {
        return showToast('Pilih file backup (.json) terlebih dahulu.', 'error');
      }
      const file = fileInput.files[0];
      openConfirm(`Restore database dari file "${file.name}"? Data operasional saat ini akan diganti dengan isi backup.`, async () => {
        const fd = new FormData();
        fd.append('backup_file', file);
        const res = await fetch('api/backup.php?action=restore', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
          throw new Error(data.message || 'Gagal melakukan restore database.');
        }
        showToast(data.message);
        fileInput.value = '';
        state.activeProduksiId = null;
        state.viewingSnapshot = null;
        localStorage.removeItem('sm_active_produksi_id');
        await loadAllData();
      });
    });

    $('resetSeedBtn').addEventListener('click', () => openResetModal('seed'));
    $('resetEmptyBtn').addEventListener('click', () => openResetModal('kosong'));

    // Form Hari Operasional di halaman Overhead
    $('hariOperasionalForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const hari = Number($('inputHariOperasional').value);
      if (!Number.isFinite(hari) || hari < 1 || hari > 31) {
        return showToast('Hari operasional per bulan harus antara 1 sampai 31 hari.', 'error');
      }
      try {
        const res = await apiRequest('api/identitas.php', {
          method: 'PUT',
          body: { mode: 'pengaturan_cepat', hari_operasional_bulan: hari }
        });
        showToast(res.message);
        await loadAllData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    // Form Harga Jual di halaman HPP per Unit
    $('hargaJualForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const harga = Number($('inputHargaJual').value);
      if (!Number.isFinite(harga) || harga <= 0) {
        return showToast('Harga jual per gelas harus lebih besar dari 0.', 'error');
      }
      try {
        if (state.activeProduksiId) {
          const res = await apiRequest('api/produksi.php', {
            method: 'PUT',
            body: { mode: 'harga_jual', id: state.activeProduksiId, harga_jual_per_gelas: harga }
          });
          showToast(res.message);
        } else {
          const res = await apiRequest('api/identitas.php', {
            method: 'PUT',
            body: { mode: 'pengaturan_cepat', harga_jual_default: harga }
          });
          showToast(res.message);
        }
        await loadAllData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    // Slider simulasi
    $('simProduksiRange').addEventListener('input', updateSimulation);
    $('simHargaRange').addEventListener('input', updateSimulation);

    // Laporan actions
    $('laporanPeriodeInput').addEventListener('input', () => {
      if (!state.viewingSnapshot) renderLaporan();
    });

    $('saveLaporanBtn').addEventListener('click', async () => {
      try {
        const res = await apiRequest('api/laporan.php', {
          method: 'POST',
          body: {
            produksi_id: state.activeProduksiId,
            periode: state.activePeriode,
            periode_label: $('laporanPeriodeInput').value.trim()
          }
        });
        showToast(res.message);
        await loadAllData();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    $('printLaporanBtn').addEventListener('click', () => {
      window.print();
    });

    $('downloadPdfBtn').addEventListener('click', () => {
      if (state.viewingSnapshot) {
        window.location.href = `api/laporan_pdf.php?laporan_id=${state.viewingSnapshot.id}`;
      } else {
        const params = new URLSearchParams();
        if (state.activeProduksiId) params.set('produksi_id', String(state.activeProduksiId));
        params.set('periode_mode', state.activePeriode || 'harian');
        const periode = $('laporanPeriodeInput').value.trim();
        if (periode) params.set('periode', periode);
        window.location.href = `api/laporan_pdf.php?${params.toString()}`;
      }
      showToast('Mengunduh laporan dalam format PDF...');
    });

    // Delegasi tombol Edit / Hapus pada tabel
    document.addEventListener('click', async (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;

      if (btn.dataset.editBahan) {
        const item = state.bahanAll.find((x) => Number(x.id) === Number(btn.dataset.editBahan));
        if (item) openBahanModal(item);
      } else if (btn.dataset.deleteBahan) {
        const item = state.bahanAll.find((x) => Number(x.id) === Number(btn.dataset.deleteBahan));
        if (item) {
          openConfirm(`Hapus bahan baku "${item.nama_bahan}"?`, async () => {
            const res = await apiRequest(`api/bahan_baku.php?id=${item.id}`, { method: 'DELETE' });
            showToast(res.message);
            await loadAllData();
          });
        }
      } else if (btn.dataset.editTk) {
        const item = state.tenagaKerja.find((x) => Number(x.id) === Number(btn.dataset.editTk));
        if (item) openTkModal(item);
      } else if (btn.dataset.deleteTk) {
        const item = state.tenagaKerja.find((x) => Number(x.id) === Number(btn.dataset.deleteTk));
        if (item) {
          openConfirm(`Hapus data tenaga kerja "${item.nama_posisi}"?`, async () => {
            const res = await apiRequest(`api/tenaga_kerja.php?id=${item.id}`, { method: 'DELETE' });
            showToast(res.message);
            await loadAllData();
          });
        }
      } else if (btn.dataset.editOh) {
        const item = state.overhead.find((x) => Number(x.id) === Number(btn.dataset.editOh));
        if (item) openOhModal(item);
      } else if (btn.dataset.deleteOh) {
        const item = state.overhead.find((x) => Number(x.id) === Number(btn.dataset.deleteOh));
        if (item) {
          openConfirm(`Hapus biaya overhead "${item.nama_biaya}"?`, async () => {
            const res = await apiRequest(`api/overhead.php?id=${item.id}`, { method: 'DELETE' });
            showToast(res.message);
            await loadAllData();
          });
        }
      } else if (btn.dataset.selectProduksi) {
        state.activeProduksiId = Number(btn.dataset.selectProduksi);
        state.viewingSnapshot = null;
        localStorage.setItem('sm_active_produksi_id', String(state.activeProduksiId));
        await loadAllData();
        showToast('Acuan perhitungan produksi berhasil diganti.');
      } else if (btn.dataset.editProduksi) {
        const item = state.produksiList.find((x) => Number(x.id) === Number(btn.dataset.editProduksi));
        if (item) openProduksiModal(item);
      } else if (btn.dataset.deleteProduksi) {
        const item = state.produksiList.find((x) => Number(x.id) === Number(btn.dataset.deleteProduksi));
        if (item) {
          openConfirm(`Hapus catatan produksi ${formatTanggalId(item.tanggal)} (${item.produk_varian})?`, async () => {
            const res = await apiRequest(`api/produksi.php?id=${item.id}`, { method: 'DELETE' });
            if (Number(state.activeProduksiId) === Number(item.id)) {
              state.activeProduksiId = null;
              localStorage.removeItem('sm_active_produksi_id');
            }
            showToast(res.message);
            await loadAllData();
          });
        }
      } else if (btn.dataset.viewLaporan) {
        try {
          const res = await apiRequest(`api/laporan.php?id=${btn.dataset.viewLaporan}`);
          state.viewingSnapshot = res.data;
          renderLaporan();
          window.scrollTo({ top: 0, behavior: 'smooth' });
          showToast(`Menampilkan arsip ${res.data.kode_laporan}.`);
        } catch (err) {
          showToast(err.message, 'error');
        }
      } else if (btn.dataset.deleteLaporan) {
        openConfirm('Hapus riwayat laporan HPP ini?', async () => {
          const res = await apiRequest(`api/laporan.php?id=${btn.dataset.deleteLaporan}`, { method: 'DELETE' });
          if (state.viewingSnapshot && Number(state.viewingSnapshot.id) === Number(btn.dataset.deleteLaporan)) {
            state.viewingSnapshot = null;
          }
          showToast(res.message);
          await loadAllData();
        });
      } else if (btn.dataset.editAkun) {
        const item = state.usersList.find((x) => Number(x.id) === Number(btn.dataset.editAkun));
        if (item) openEditAkunModal(item);
      } else if (btn.dataset.passAkun) {
        const item = state.usersList.find((x) => Number(x.id) === Number(btn.dataset.passAkun));
        if (item) openPasswordAkunModal(item);
      } else if (btn.dataset.deleteAkun) {
        const item = state.usersList.find((x) => Number(x.id) === Number(btn.dataset.deleteAkun));
        if (item) {
          openConfirm(`Hapus akun "${item.username}" (${item.nama_lengkap})?`, async () => {
            const res = await apiRequest(`api/users.php?id=${item.id}`, { method: 'DELETE' });
            showToast(res.message);
            await loadAllData();
          });
        }
      } else if (btn.dataset.toggleAccordion) {
        const id = btn.dataset.toggleAccordion;
        const willOpen = !state.openAccordions[id];
        state.openAccordions[id] = willOpen;
        const body = $(`variantDetail-${id}`);
        if (body) body.classList.toggle('hidden', !willOpen);
        btn.textContent = willOpen ? '▾ Tutup Rincian Biaya' : '▸ Lihat Rincian Biaya';
      } else if (btn.dataset.resepProduk) {
        state.bahanVarianFilter = btn.dataset.resepProduk;
        navigateTo('bahan');
        renderBahanBaku();
      } else if (btn.dataset.editProduk) {
        const list = (state.summary && state.summary.produk_master) || [];
        const item = list.find((x) => Number(x.id) === Number(btn.dataset.editProduk));
        if (item) openProdukModal(item);
      } else if (btn.dataset.deleteProduk) {
        const list = (state.summary && state.summary.produk_master) || [];
        const item = list.find((x) => Number(x.id) === Number(btn.dataset.deleteProduk));
        if (item) {
          openConfirm(`Hapus produk/varian "${item.nama_produk}"?`, async () => {
            const res = await apiRequest(`api/produk.php?id=${item.id}`, { method: 'DELETE' });
            showToast(res.message);
            await loadAllData();
          });
        }
      }
    });

    // Modal handlers
    document.querySelectorAll('[data-close-modal]').forEach((el) => el.addEventListener('click', closeModal));
    document.querySelectorAll('[data-close-confirm]').forEach((el) => el.addEventListener('click', closeConfirm));

    $('modalForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!state.modalSubmitHandler) return;
      $('modalError').classList.add('hidden');
      try {
        await state.modalSubmitHandler();
      } catch (err) {
        showModalError(err.message);
      }
    });

    $('confirmDeleteBtn').addEventListener('click', async () => {
      if (!state.pendingDelete) return closeConfirm();
      try {
        await state.pendingDelete();
      } catch (err) {
        showToast(err.message, 'error');
      } finally {
        closeConfirm();
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeModal();
        closeConfirm();
        closeSidebarMobile();
      }
    });
  }

  // ======================== INIT ========================
  async function init() {
    bindEvents();
    try {
      const authRes = await apiRequest('api/auth.php?action=me', { skipAuthRedirect: true });
      if (authRes && authRes.authenticated && authRes.user) {
        showAppShell(authRes.user);
        const initialHash = (window.location.hash || '').replace('#', '');
        navigateTo(PAGE_META[initialHash] ? initialHash : 'dashboard');
        await loadAllData();
      } else {
        showLoginScreen();
      }
    } catch (err) {
      showLoginScreen(err.message || 'Gagal memeriksa sesi server. Pastikan MySQL berjalan.', 'error');
    }
  }

  document.addEventListener('DOMContentLoaded', init);
})();
