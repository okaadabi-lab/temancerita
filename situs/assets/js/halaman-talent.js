/* Daftar talent di beranda: tombol "Muat lebih banyak", filter ringkas, dan
 * panel filter dari bawah di HP.
 *
 * 30 Nov 2026: menggantikan halaman bernomor (1-18). Riset Baymard: pengunjung
 * menganggap nomor halaman lambat dan berhenti menjelajah; "Muat lebih banyak"
 * membuat orang melihat lebih banyak talent tanpa kehilangan posisi.
 *
 * Semua kartu tetap ditulis server di HTML (bagus untuk Google dan tetap jalan
 * tanpa JavaScript). Skrip ini hanya menyembunyikan kartu di luar jumlah yang
 * sedang ditampilkan, lewat kelas .hal-lain.
 *
 * Saringan (gender, layanan, umur, minat, terverifikasi) tetap diurus main.js
 * lewat style.display, lalu main.js memanggil window.tcHalaman.saring().
 * Saringan "Online" ditambahkan di sini dan diterapkan di atas hasil main.js.
 *
 * Alamat lama ?hal=3 tetap dihormati (langsung menampilkan 3x isi), dan tautan
 * profil ?talent=12 memastikan kartunya ikut tampil.
 */
(function () {
  'use strict';

  var grid = document.getElementById('talentGrid');
  if (!grid) { return; }
  var kartu = Array.prototype.slice.call(grid.querySelectorAll('.talent-card'));

  /* Jumlah per muatan mengikuti kolom grid supaya baris terakhir penuh:
     5 kolom di laptop = 15, 2 kolom di HP = 12. */
  function hitungPer() {
    var t = window.getComputedStyle(grid).gridTemplateColumns;
    var k = t && t !== 'none' ? t.trim().split(/\s+/).length : 1;
    k = Math.max(1, k);
    return k * (k >= 4 ? 3 : (k === 3 ? 4 : 6));
  }
  var PER = hitungPer();
  var tampil = PER;
  var hanyaOnline = false;
  /* Cari nama talent (30 Nov 2026): customer langganan langsung mengetik
     nama talentnya, tidak perlu menggulir. NFKC membuat nama bergaya
     seperti "𝙣𝙖𝙣𝙖𝙖" tetap ketemu dengan mengetik "nanaa". */
  var cariNama = '';
  function norm(t) { return String(t || '').normalize('NFKC').toLowerCase().replace(/\s+/g, ' ').trim(); }
  function namaKartu(k) {
    if (k.__nama === undefined) {
      var e = k.querySelector('[data-nama]');
      k.__nama = norm(e ? e.getAttribute('data-nama') : k.textContent);
    }
    return k.__nama;
  }
  function lolosTambahan(k) { return !k.classList.contains('tc-offline-sembunyi') && !k.classList.contains('tc-nama-sembunyi'); }

  function online(k) { return !!k.querySelector('.kf-status.on'); }
  function cocok(k) { return k.style.display !== 'none'; }
  function daftarCocok() { return kartu.filter(cocok); }

  /* ---------- Tombol "Muat lebih banyak" ---------- */
  var kaki = document.createElement('div');
  kaki.className = 'hal-pager hal-lagi-wadah';
  kaki.id = 'talentHalaman';
  var info = document.createElement('p');
  info.className = 'hal-info';
  var lagi = document.createElement('button');
  lagi.type = 'button';
  lagi.className = 'hal-lagi';
  kaki.appendChild(info);
  kaki.appendChild(lagi);
  grid.parentNode.insertBefore(kaki, grid.nextSibling);

  function perbaruiJumlah(n) {
    var el = document.getElementById('talentJumlah');
    if (el) { el.textContent = n + ' talent'; }
    var t = document.getElementById('tcSaringTampilkan');
    if (t) { t.textContent = n > 0 ? 'Tampilkan ' + n + ' talent' : 'Tidak ada yang cocok'; }
  }

  function pesanKosong(ada) {
    var lama = grid.querySelector('.talent-empty-online');
    if (lama) { lama.remove(); }
    if (ada) { return; }
    if (grid.querySelector('.talent-empty-dynamic')) { return; }
    var div = document.createElement('div');
    div.className = 'talent-empty talent-empty-online';
    div.textContent = cariNama
      ? 'Tidak ada talent dengan nama itu di saringan ini. Cek ejaannya, atau tekan Semua di filter.'
      : 'Belum ada talent online yang cocok. Coba matikan saringan Online ya.';
    grid.appendChild(div);
  }

  function gambar() {
    /* Saringan Online di atas hasil main.js. Kartu offline diberi tanda
       sendiri supaya bisa dikembalikan tanpa mengganggu style.display. */
    kartu.forEach(function (k) {
      k.classList.toggle('tc-offline-sembunyi', hanyaOnline && cocok(k) && !online(k));
      k.classList.toggle('tc-nama-sembunyi', !!cariNama && cocok(k) && namaKartu(k).indexOf(cariNama) === -1);
    });
    var semua = daftarCocok().filter(lolosTambahan);
    var n = semua.length;
    tampil = Math.max(PER, Math.min(tampil, Math.max(n, PER)));
    kartu.forEach(function (k) { k.classList.remove('hal-lain'); });
    semua.forEach(function (k, i) { if (i >= tampil) { k.classList.add('hal-lain'); } });
    var terlihat = Math.min(tampil, n);
    info.textContent = n ? 'Menampilkan ' + terlihat + ' dari ' + n + ' talent' : '';
    var sisa = n - terlihat;
    lagi.hidden = sisa <= 0;
    lagi.textContent = 'Muat lebih banyak (' + sisa + ' lagi)';
    kaki.hidden = n === 0;
    perbaruiJumlah(n);
    pesanKosong(n > 0 || (!hanyaOnline && !cariNama));
  }

  lagi.addEventListener('click', function () {
    var semua = daftarCocok().filter(lolosTambahan);
    var pertamaBaru = semua[tampil];
    tampil += PER;
    gambar();
    /* Fokus pindah ke kartu pertama yang baru muncul, supaya pengguna
       pembaca layar dan keyboard tidak kehilangan posisi. */
    if (pertamaBaru) {
      var t = pertamaBaru.querySelector('button, a');
      if (t && t.focus) { try { t.focus({ preventScroll: true }); } catch (e) {} }
    }
  });

  var tungguUkur = 0;
  window.addEventListener('resize', function () {
    clearTimeout(tungguUkur);
    tungguUkur = setTimeout(function () {
      var baru = hitungPer();
      if (baru === PER) { return; }
      tampil = Math.ceil(tampil / PER) * baru;
      PER = baru;
      window.tcHalaman.PER_HALAMAN = baru;
      gambar();
    }, 150);
  });

  /* Muatan awal: ?talent=12 memastikan kartunya tampil; ?hal=3 dari tautan lama
     berarti tiga muatan sekaligus. */
  (function awal() {
    var m = /[?&]talent=(\d+)/.exec(window.location.search);
    if (m) {
      var target = document.getElementById('talent-' + m[1]);
      var i = daftarCocok().indexOf(target);
      if (i >= 0) { tampil = (Math.floor(i / PER) + 1) * PER; return; }
    }
    var h = /[?&]hal=(\d+)/.exec(window.location.search);
    if (h) { tampil = Math.max(1, parseInt(h[1], 10)) * PER; }
  })();

  window.tcHalaman = {
    PER_HALAMAN: PER,
    /* Dipanggil main.js setiap saringan berubah: kembali ke muatan pertama. */
    saring: function () { tampil = PER; gambar(); },
    ke: function (n) { tampil = Math.max(1, n) * PER; gambar(); },
    sekarang: function () { return Math.ceil(tampil / PER); },
    setOnline: function (nyala) { hanyaOnline = !!nyala; tampil = PER; gambar(); },
    online: function () { return hanyaOnline; },
    setNama: function (q) { cariNama = norm(q); tampil = PER; gambar(); }
  };

  gambar();

  /* ---------- Chip layanan di kartu: dua chip + "+n" ----------
     Tiga chip di kartu selebar setengah layar HP selalu terpotong
     ("Vide", "Slee"). Chip ketiga dilipat ke angka "+n". */
  kartu.forEach(function (k) {
    var baris = k.querySelector('.kf-chip-baris');
    if (!baris) { return; }
    var chip = baris.querySelectorAll('.t-chip:not(.t-chip-lagi)');
    if (chip.length <= 2) { return; }
    var tambahan = chip.length - 2;
    for (var i = 2; i < chip.length; i++) { chip[i].remove(); }
    var lebih = baris.querySelector('.t-chip-lagi');
    if (lebih) {
      var n = parseInt((lebih.textContent || '').replace(/\D/g, ''), 10) || 0;
      lebih.textContent = '+' + (n + tambahan);
    } else {
      lebih = document.createElement('span');
      lebih.className = 't-chip t-chip-lagi';
      lebih.textContent = '+' + tambahan;
      baris.appendChild(lebih);
    }
  });

  /* ---------- Filter ringkas + panel dari bawah ---------- */
  function siapkanSaring() {
    var panel = document.querySelector('.saring-panel');
    var genderBar = document.getElementById('genderTabs');
    if (!panel || !genderBar) { return; }

    /* Saklar Online di baris Talent (laptop dan panel HP). Kelasnya bukan
       .gender-tab supaya tidak ikut ditangkap penangan gender di main.js. */
    var onlineTab = document.createElement('button');
    onlineTab.type = 'button';
    onlineTab.className = 'verif-tab online-tab';
    onlineTab.setAttribute('aria-pressed', 'false');
    onlineTab.innerHTML = '<span class="tc-titik-hijau" aria-hidden="true"></span>Online';
    genderBar.appendChild(onlineTab);

    function aturOnline(nyala) {
      onlineTab.classList.toggle('active', nyala);
      onlineTab.setAttribute('aria-pressed', nyala ? 'true' : 'false');
      window.tcHalaman.setOnline(nyala);
      sinkron();
    }
    onlineTab.addEventListener('click', function () { aturOnline(!onlineTab.classList.contains('active')); });

    /* Baris cepat di atas daftar (HP). */
    var cepat = document.createElement('div');
    cepat.className = 'tc-cepat';
    cepat.setAttribute('role', 'group');
    cepat.setAttribute('aria-label', 'Saringan cepat');
    cepat.innerHTML =
      '<button type="button" class="tc-c" data-c="semua">Semua</button>' +
      '<button type="button" class="tc-c" data-c="online"><span class="tc-titik-hijau" aria-hidden="true"></span>Online</button>' +
      '<button type="button" class="tc-c" data-c="P">Perempuan</button>' +
      '<button type="button" class="tc-c" data-c="L">Laki-laki</button>' +
      '<button type="button" class="tc-c tc-c-filter" data-c="filter" aria-haspopup="dialog" aria-controls="tcSaringPanel">' +
      '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>Filter<span class="tc-c-angka" hidden></span></button>';
    panel.parentNode.insertBefore(cepat, panel);

    /* Kotak cari nama, di atas semua filter (laptop dan HP). */
    var cari = document.createElement('div');
    cari.className = 'tc-cari-nama';
    cari.setAttribute('role', 'search');
    cari.innerHTML =
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>' +
      '<input type="search" id="tcCariNama" placeholder="Cari nama talent" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" aria-label="Cari nama talent" maxlength="40">' +
      '<button type="button" class="tc-cari-hapus" aria-label="Hapus pencarian" hidden>&times;</button>';
    cepat.parentNode.insertBefore(cari, cepat);
    var cariIn = cari.querySelector('input');
    var cariHapus = cari.querySelector('.tc-cari-hapus');
    var jedaCari = 0;
    function jalankanCari() {
      cariHapus.hidden = cariIn.value === '';
      window.tcHalaman.setNama(cariIn.value);
    }
    cariIn.addEventListener('input', function () { clearTimeout(jedaCari); jedaCari = setTimeout(jalankanCari, 120); });
    cariIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cariIn.blur(); } });
    cariHapus.addEventListener('click', function () { cariIn.value = ''; jalankanCari(); cariIn.focus(); });
    var awalCari = /[?&]cari=([^&#]+)/.exec(window.location.search);
    if (awalCari) {
      try { cariIn.value = decodeURIComponent(awalCari[1].replace(/\+/g, ' ')); } catch (e2) { cariIn.value = ''; }
      jalankanCari();
    }

    /* Panel jadi lembar dari bawah di HP. */
    panel.id = 'tcSaringPanel';
    panel.setAttribute('aria-label', 'Filter talent');
    var kepala = document.createElement('div');
    kepala.className = 'tc-saring-kepala';
    kepala.innerHTML = '<b>Filter</b><button type="button" class="tc-saring-reset">Reset</button><button type="button" class="tc-saring-tutup" aria-label="Tutup filter">&times;</button>';
    panel.insertBefore(kepala, panel.firstChild);
    var bawah = document.createElement('div');
    bawah.className = 'tc-saring-kaki';
    bawah.innerHTML = '<button type="button" class="tc-saring-tampil" id="tcSaringTampilkan"></button>';
    panel.appendChild(bawah);
    var tirai = document.createElement('div');
    tirai.className = 'tc-saring-tirai';
    document.body.appendChild(tirai);

    function buka() {
      document.body.classList.add('tc-saring-buka');
      panel.setAttribute('role', 'dialog');
      panel.setAttribute('aria-modal', 'true');
      var t = panel.querySelector('.tc-saring-tutup');
      if (t) { t.focus(); }
    }
    function tutup() {
      document.body.classList.remove('tc-saring-buka');
      panel.removeAttribute('role');
      panel.removeAttribute('aria-modal');
    }
    kepala.querySelector('.tc-saring-tutup').addEventListener('click', tutup);
    bawah.querySelector('.tc-saring-tampil').addEventListener('click', function () {
      tutup();
      var p = document.getElementById('talents');
      if (p) { p.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
    tirai.addEventListener('click', tutup);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { tutup(); } });

    function klik(sel) { var b = document.querySelector(sel); if (b && !b.classList.contains('active')) { b.click(); } }

    kepala.querySelector('.tc-saring-reset').addEventListener('click', function () {
      klik('#genderTabs .gender-tab[data-gender="all"]');
      klik('#serviceTabs .gender-tab[data-service="all"]');
      klik('#filterBar .filter-btn[data-filter="all"]');
      var v = document.querySelector('#genderTabs .verif-tab[data-verif]');
      if (v && v.classList.contains('active')) { v.click(); }
      var a = document.getElementById('umurMin'), b = document.getElementById('umurMax');
      if (a && b) {
        a.value = a.min; b.value = b.max;
        a.dispatchEvent(new Event('input', { bubbles: true }));
        b.dispatchEvent(new Event('input', { bubbles: true }));
      }
      if (onlineTab.classList.contains('active')) { aturOnline(false); }
    });

    cepat.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.tc-c') : null;
      if (!b) { return; }
      var c = b.getAttribute('data-c');
      if (c === 'filter') { buka(); return; }
      if (c === 'online') { aturOnline(!onlineTab.classList.contains('active')); return; }
      if (c === 'semua') {
        klik('#genderTabs .gender-tab[data-gender="all"]');
        if (onlineTab.classList.contains('active')) { aturOnline(false); }
        sinkron();
        return;
      }
      var tab = document.querySelector('#genderTabs .gender-tab[data-gender="' + c + '"]');
      if (!tab) { return; }
      if (tab.classList.contains('active')) { klik('#genderTabs .gender-tab[data-gender="all"]'); }
      else { tab.click(); }
      sinkron();
    });

    /* Status tombol cepat dan angka di tombol Filter mengikuti panel. */
    function aktif(sel) { var b = document.querySelector(sel); return !!(b && b.classList.contains('active')); }
    function sinkron() {
      var g = document.querySelector('#genderTabs .gender-tab.active');
      var gender = g ? g.getAttribute('data-gender') : 'all';
      var on = onlineTab.classList.contains('active');
      cepat.querySelectorAll('.tc-c').forEach(function (b) {
        var c = b.getAttribute('data-c');
        var nyala = (c === 'online' && on) || (c === gender) || (c === 'semua' && gender === 'all' && !on);
        b.classList.toggle('aktif', nyala);
        if (c !== 'filter') { b.setAttribute('aria-pressed', nyala ? 'true' : 'false'); }
      });
      var n = 0;
      if (!aktif('#serviceTabs .gender-tab[data-service="all"]')) { n++; }
      if (!aktif('#filterBar .filter-btn[data-filter="all"]')) { n++; }
      if (aktif('#genderTabs .verif-tab[data-verif]')) { n++; }
      var ut = document.getElementById('umurTeks');
      if (ut && ut.classList.contains('aktif')) { n++; }
      var angka = cepat.querySelector('.tc-c-angka');
      angka.hidden = n === 0;
      angka.textContent = String(n);
    }
    panel.addEventListener('click', function () { setTimeout(sinkron, 0); });
    panel.addEventListener('input', function () { setTimeout(sinkron, 30); });
    sinkron();
    gambar();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', siapkanSaring);
  } else {
    siapkanSaring();
  }
})();
