/* Rating dan ulasan di jendela foto talent (beranda).
 *
 * Jendela foto memanggil window.tcUlasan(tombol) setiap kali dibuka. Ringkasan
 * (bintang, rata-rata, jumlah) dibaca dari atribut tombol yang ditulis server,
 * jadi muncul seketika tanpa menunggu jaringan. Daftar ulasannya baru diambil
 * dari /ulasan.php saat ringkasan diklik, supaya beranda tidak memuat ulasan
 * 150-an talent yang belum tentu dibuka.
 *
 * Semua isi dari server ditulis lewat textContent, tidak pernah sebagai HTML:
 * komentar ditulis customer, dan apa pun yang ditulis orang tidak boleh bisa
 * menyisipkan kode ke halaman.
 */
(function () {
  'use strict';

  var wadah = document.getElementById('fotoUlasan');
  if (!wadah) { return; }

  var simpanan = {};   // hasil yang sudah diambil, per "id:halaman"
  var putaran = 0;     // naik tiap jendela dibuka; jawaban lama untuk talent lain diabaikan

  function el(tag, kelas, teks) {
    var e = document.createElement(tag);
    if (kelas) { e.className = kelas; }
    if (teks !== undefined && teks !== null) { e.textContent = String(teks); }
    return e;
  }

  function koma(n) { return (Math.round(n * 10) / 10).toFixed(1).replace('.', ','); }

  /* Lima bintang dengan isi sebagian, misalnya 4,5 terisi 90 persen. */
  function bintang(nilai, kelasTambahan) {
    var luar = el('span', 'u-bintang' + (kelasTambahan ? ' ' + kelasTambahan : ''), '★★★★★');
    luar.setAttribute('aria-hidden', 'true');
    var isi = el('span', 'u-bintang-isi', '★★★★★');
    isi.style.width = (Math.max(0, Math.min(5, nilai)) / 5 * 100) + '%';
    luar.appendChild(isi);
    return luar;
  }

  window.tcUlasan = function (tombol) {
    putaran++;
    wadah.textContent = '';

    var id = tombol.getAttribute('data-id') || '';
    var rata = parseFloat(tombol.getAttribute('data-rating') || '0') || 0;
    var jumlah = parseInt(tombol.getAttribute('data-ulasan') || '0', 10) || 0;
    if (!/^\d+$/.test(id)) { wadah.hidden = true; return; }
    wadah.hidden = false;

    if (jumlah < 1) {
      var kosong = el('p', 'u-kosong');
      kosong.appendChild(bintang(0, 'u-bintang-redup'));
      kosong.appendChild(el('span', '', 'Belum ada ulasan'));
      wadah.appendChild(kosong);
      return;
    }

    var ringkas = el('button', 'u-ringkas');
    ringkas.type = 'button';
    ringkas.setAttribute('aria-expanded', 'false');
    ringkas.setAttribute('aria-controls', 'fotoUlasanDaftar');
    ringkas.setAttribute('aria-label', 'Rating ' + koma(rata) + ' dari 5, ' + jumlah + ' ulasan. Lihat ulasan');
    ringkas.appendChild(bintang(rata));
    ringkas.appendChild(el('strong', 'u-angka', koma(rata)));
    ringkas.appendChild(el('span', 'u-jumlah', jumlah + ' ulasan'));
    ringkas.appendChild(el('span', 'u-lihat', 'Lihat ulasan'));

    var daftar = el('div', 'u-daftar');
    daftar.id = 'fotoUlasanDaftar';
    daftar.hidden = true;

    wadah.appendChild(ringkas);
    wadah.appendChild(daftar);

    var milik = putaran;
    var sudahDimuat = false;
    ringkas.addEventListener('click', function () {
      var buka = daftar.hidden;
      daftar.hidden = !buka;
      ringkas.setAttribute('aria-expanded', buka ? 'true' : 'false');
      ringkas.classList.toggle('terbuka', buka);
      ringkas.lastChild.textContent = buka ? 'Tutup ulasan' : 'Lihat ulasan';
      if (buka && !sudahDimuat) {
        sudahDimuat = true;
        muat(id, 1, daftar, milik);
      }
    });
  };

  function ambil(id, hal) {
    var kunci = id + ':' + hal;
    if (simpanan[kunci]) { return Promise.resolve(simpanan[kunci]); }
    return fetch('/ulasan.php?id=' + encodeURIComponent(id) + '&hal=' + hal, {
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin'
    }).then(function (r) {
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    }).then(function (d) {
      if (!d || d.ok !== true || !Array.isArray(d.ulasan)) { throw new Error('format'); }
      simpanan[kunci] = d;
      return d;
    });
  }

  function muat(id, hal, daftar, milik) {
    var status = el('p', 'u-status', 'Memuat ulasan…');
    daftar.appendChild(status);
    ambil(id, hal).then(function (d) {
      if (milik !== putaran) { return; }
      status.remove();
      if (hal === 1) { daftar.appendChild(sebaran(d)); }
      tampilkan(d, daftar, id, milik);
    }).catch(function () {
      if (milik !== putaran) { return; }
      status.textContent = 'Ulasan belum bisa dimuat. ';
      var coba = el('button', 'u-coba', 'Coba lagi');
      coba.type = 'button';
      coba.addEventListener('click', function () { status.remove(); muat(id, hal, daftar, milik); });
      status.appendChild(coba);
    });
  }

  /* Batang 5 sampai 1 bintang, seperti di toko aplikasi. */
  function sebaran(d) {
    var kotak = el('div', 'u-sebaran');
    for (var b = 5; b >= 1; b--) {
      var n = (d.sebaran && d.sebaran[b]) ? d.sebaran[b] : 0;
      var baris = el('div', 'u-sebaran-baris');
      baris.appendChild(el('span', 'u-sebaran-label', b + '★'));
      var jalur = el('span', 'u-sebaran-jalur');
      var isi = el('span', 'u-sebaran-isi');
      isi.style.width = (d.jumlah > 0 ? n / d.jumlah * 100 : 0) + '%';
      jalur.appendChild(isi);
      baris.appendChild(jalur);
      baris.appendChild(el('span', 'u-sebaran-n', n));
      kotak.appendChild(baris);
    }
    return kotak;
  }

  function tampilkan(d, daftar, id, milik) {
    var ul = daftar.querySelector('.u-list');
    if (!ul) { ul = el('ul', 'u-list'); daftar.appendChild(ul); }
    d.ulasan.forEach(function (u) {
      var li = el('li', 'u-item');
      var kepala = el('div', 'u-kepala');
      var namaEl = el('span', 'u-nama', u.nama);
        namaEl.setAttribute('data-bahasa', 'asli'); // tulisan orang, tidak diterjemahkan
        kepala.appendChild(namaEl);
      kepala.appendChild(bintang(u.bintang, 'u-bintang-kecil'));
      kepala.appendChild(el('span', 'u-tanggal', u.tanggal));
      li.appendChild(kepala);
      if (u.komentar) {
            var komentarEl = el('p', 'u-komentar', u.komentar);
            komentarEl.setAttribute('data-bahasa', 'asli');
            li.appendChild(komentarEl);
        }
      ul.appendChild(li);
    });
    if (d.lagi) {
      var lagi = el('button', 'u-lagi', 'Lihat lebih banyak');
      lagi.type = 'button';
      lagi.addEventListener('click', function () { lagi.remove(); muat(id, d.hal + 1, daftar, milik); });
      daftar.appendChild(lagi);
    }
  }
})();
