/*
 * Terjemahan Inggris untuk teks yang dibuat JavaScript setelah halaman
 * terbuka: jendela foto talent, jendela pesan, halaman bernomor, saringan,
 * ulasan, dan widget chat.
 *
 * HTML dari server sudah diterjemahkan oleh includes/bahasa.php. Berkas ini
 * hanya dimuat di mode Inggris, bersama kamusnya (bahasa-kamus.php), dan
 * memakai aturan yang sama persis dengan versi PHP:
 *   - kalimat dicari utuh di kamus teks,
 *   - teks berangka dicari di kamus angka (angka diganti #),
 *   - teks bernama dicari lewat pola, {t1} berarti kelompoknya ikut diterjemahkan,
 *   - angka ribuan 20.000 ditulis 20,000.
 *
 * Kode lain boleh memanggil window.tcT('teks') untuk kalimat yang tidak
 * masuk ke halaman, misalnya pesan WhatsApp yang sudah terisi.
 */
(function () {
  'use strict';

  var K = window.TC_KAMUS;
  if (!K || document.documentElement.lang !== 'en') { return; }

  var T = K.t || {};
  var A = K.a || {};
  var P = [];
  (K.p || []).forEach(function (p) {
    try { P.push([new RegExp(p[0], (p[1] || '').replace(/[^imsu]/g, '') + (p[1] && p[1].indexOf('u') >= 0 ? '' : 'u')), p[2]]); } catch (e) { /* pola rusak dilewati */ }
  });
  var ada = Object.prototype.hasOwnProperty;
  var HURUF = /\p{L}/u;
  /* Alamat email, akun @, dan tautan sama di dua bahasa. */
  var IDENTITAS = /^(?:[\w.+-]+@[\w-]+(?:\.[\w-]+)+|@[\w.]+|(?:https?:\/\/|www\.)\S+)$/u;

  function normal(s) {
    return String(s).replace(/[\s ]+/g, ' ').trim();
  }

  function isiAngka(templat, angka) {
    var i = 0;
    var terakhir = null;
    return templat.replace(/#(\d)?|\[([^\]|]*)\|([^\]]*)\]/g, function (m, idx, satu, banyak) {
      if (m.charAt(0) === '#') {
        var n = idx ? parseInt(idx, 10) - 1 : i++;
        terakhir = angka[n] || '';
        return terakhir;
      }
      var nilai = parseFloat(String(terakhir).replace(/\./g, '').replace(',', '.'));
      return nilai === 1 ? satu : banyak;
    });
  }

  function cariAngka(s) {
    if (!/\d/.test(s)) { return null; }
    var angka = [];
    var templat = s.replace(/\d+(?:[.,]\d+)*/g, function (m) { angka.push(m); return '#'; });
    return ada.call(A, templat) ? isiAngka(A[templat], angka) : null;
  }

  function cariPola(s) {
    for (var i = 0; i < P.length; i++) {
      var m = P[i][0].exec(s);
      if (!m) { continue; }
      return P[i][1].replace(/\{([tl]?)(\d)\}/g, function (x, t, n) {
        var g = m[parseInt(n, 10)] || '';
        if (t === 't') { var r = inti(g); return r === null ? g : r; }
        if (t === 'l') { return g.split(', ').map(function (b) { var q = inti(b); return q === null ? b : q; }).join(', '); }
        return g;
      });
    }
    return null;
  }

  var HARI = { Sen: 'Mon', Sel: 'Tue', Rab: 'Wed', Kam: 'Thu', Jum: 'Fri', Sab: 'Sat', Min: 'Sun' };
  var H = '(?:Sen|Sel|Rab|Kam|Jum|Sab|Min)';
  var GRUP = H + '(?:-' + H + ')? \\d{2}\\.\\d{2}-\\d{2}\\.\\d{2}';
  var JADWAL = new RegExp('^' + GRUP + '(?:, ' + GRUP + ')*$');

  /* Jadwal aktif talent: "Sen-Jum 19.00-23.00" jadi "Mon-Fri 19:00-23:00". */
  function jadwal(s) {
    if (!JADWAL.test(s)) { return null; }
    return s.replace(/\b(Sen|Sel|Rab|Kam|Jum|Sab|Min)\b/g, function (m, h) { return HARI[h]; })
      .replace(/(\d{2})\.(\d{2})/g, '$1:$2');
  }

  function inti(teks) {
    var s = normal(teks);
    if (!s || !HURUF.test(s)) { return null; }
    if (ada.call(T, s)) { return T[s]; }
    if (IDENTITAS.test(s)) { return s; }
    var jd = jadwal(s);
    if (jd !== null) { return jd; }
    if (RE_TANGGAL.test(s)) {
      return s.replace(/\b(Mei|Agu|Okt|Des|Januari|Februari|Maret|Juni|Juli|Agustus|Oktober|Desember)\b/g, function (m, b) { return BULAN[b] || BULAN_SINGKAT[b] || b; });
    }
    var a = cariAngka(s);
    if (a !== null) { return a; }
    return cariPola(s);
  }

  var BULAN = { Januari: 'January', Februari: 'February', Maret: 'March', April: 'April', Mei: 'May', Juni: 'June', Juli: 'July', Agustus: 'August', September: 'September', Oktober: 'October', November: 'November', Desember: 'December', Agu: 'Aug', Okt: 'Oct', Des: 'Dec' };
  var BULAN_SINGKAT = { Mei: 'May', Agu: 'Aug', Okt: 'Oct', Des: 'Dec' };
  var NAMA_BULAN = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember|Agu|Okt|Des';
  var RE_TGL = new RegExp('(\\d{1,2}) (' + NAMA_BULAN + ')\\b', 'g');
  var RE_BLN_THN = new RegExp('\\b(' + NAMA_BULAN + ') (\\d{4})\\b', 'g');
  var RE_TANGGAL = /^(?:\d{1,2} )?(?:Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agu|Sep|Okt|Nov|Des|Januari|Februari|Maret|April|Juni|Juli|Agustus|September|Oktober|November|Desember)(?: \d{4})?(?: \d{1,2}[:.]\d{2})?$/;

  function rapikanBulan(s) {
    if (!/(Januari|Februari|Maret|Mei|Juni|Juli|Agustus|Oktober|Desember|Agu|Okt|Des)/.test(s)) { return s; }
    return s.replace(RE_TGL, function (m, d, b) { return d + ' ' + BULAN[b]; })
      .replace(RE_BLN_THN, function (m, b, y) { return BULAN[b] + ' ' + y; });
  }

  function rapikanAngka(s) {
    if (!/\d/.test(s)) { return s; }
    if (s.indexOf('.') >= 0 && /\d\.\d{3}/.test(s)) {
      s = s.replace(/(^|[^\d.,])(\d{1,3}(?:\.\d{3})+)(?![\d]|[.,]\d)/g, function (m, awal, n) {
        return awal + n.replace(/\./g, ',');
      });
    }
    if (s.indexOf(',') >= 0) {
      s = s.replace(/(^|[^\d.,])(\d{1,2}),(\d)(?!\d)/g, '$1$2.$3');
    }
    return rapikanBulan(s);
  }

  function tr(teks) {
    var s = String(teks);
    var r = inti(s);
    return rapikanAngka(r === null ? s : r);
  }
  window.tcT = tr;

  /* Per baris, untuk pesan WhatsApp yang panjang. */
  window.tcTBaris = function (teks) {
    return String(teks).split(/\r\n|\n|\r/).map(function (b) {
      if (!b.trim()) { return b; }
      var m = b.match(/^(\s*)([\s\S]*?)(\s*)$/);
      return m[1] + tr(m[2]) + m[3];
    }).join('\n');
  };

  var LEWATI = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, PRE: 1, CODE: 1, NOSCRIPT: 1 };

  /* Elemen berisi tulisan orang (pesan yang diketik pengunjung di chat,
     isi ulasan) ditandai data-bahasa="asli" dan tidak disentuh. */
  function bolehDisentuh(el) {
    if (!el || el.nodeType !== 1) { return true; }
    if (LEWATI[el.tagName]) { return false; }
    return !(el.closest && el.closest('[translate="no"],[data-bahasa="asli"],svg'));
  }

  /* Bio dan hobi talent yang diisikan jendela foto dari data-bio/data-hobi
     juga tulisan orang. Dikenali dari nilai atribut itu sendiri, termasuk
     yang dipotong dengan "…". Yang tampil langsung di halaman (bio di
     profil, ulasan di beranda) dititipkan server di #tc-isi-asli. */
  var ASLI = null;
  function isiAsli() {
    if (ASLI) { return ASLI; }
    ASLI = [];
    var titipan = document.getElementById('tc-isi-asli');
    if (titipan) {
      try { JSON.parse(titipan.textContent).forEach(function (b) { ASLI.push(normal(b)); }); } catch (e) { /* abaikan */ }
    }
    var el = document.querySelectorAll('[data-bio],[data-hobi]');
    for (var i = 0; i < el.length; i++) {
      ['data-bio', 'data-hobi'].forEach(function (a) {
        var v = el[i].getAttribute(a);
        if (!v) { return; }
        [v].concat(v.split(/\r\n|\n|\r/)).forEach(function (b) {
          b = normal(b);
          if (b.length >= 12 && b.indexOf(' ') > 0) { ASLI.push(b); }
        });
      });
    }
    return ASLI;
  }
  function milikOrang(s) {
    var t = normal(s).replace(/\s*(…|\.\.\.)$/, '');
    if (t.length < 12 || t.indexOf(' ') < 0) { return false; }
    var d = isiAsli();
    for (var i = 0; i < d.length; i++) {
      if (d[i] === t || (t.length >= 20 && d[i].indexOf(t) === 0)) { return true; }
    }
    return false;
  }

  function simpulTeks(n) {
    var v = n.nodeValue;
    if (!v || !/\S/.test(v)) { return; }
    if (!bolehDisentuh(n.parentNode)) { return; }
    if (milikOrang(v)) { return; }
    var m = v.match(/^(\s*)([\s\S]*?)(\s*)$/);
    var r = inti(m[2]);
    var baru = rapikanAngka(r === null ? v : m[1] + r + m[3]);
    if (baru !== v) { n.nodeValue = baru; }
  }

  var ATRIBUT = ['placeholder', 'title', 'aria-label', 'alt'];

  function atributWa(el) {
    var href = el.getAttribute('href');
    if (!href || !/^https?:\/\/(wa\.me|api\.whatsapp\.com)\//i.test(href) || href.indexOf('text=') < 0) { return; }
    var baru = href.replace(/([?&]text=)([^&#]*)/, function (m, a, pesan) {
      var polos;
      try { polos = decodeURIComponent(pesan.replace(/\+/g, ' ')); } catch (e) { return m; }
      return a + encodeURIComponent(window.tcTBaris(polos));
    });
    if (baru !== href) { el.setAttribute('href', baru); }
  }

  function elemen(el) {
    if (!bolehDisentuh(el)) { return; }
    for (var i = 0; i < ATRIBUT.length; i++) {
      var nilai = el.getAttribute(ATRIBUT[i]);
      if (nilai && HURUF.test(nilai)) {
        var baru = tr(nilai);
        if (baru !== nilai) { el.setAttribute(ATRIBUT[i], baru); }
      }
    }
    if (el.tagName === 'INPUT' && /^(submit|button|reset)$/i.test(el.type) && el.value) {
      var v = tr(el.value);
      if (v !== el.value) { el.value = v; }
    }
    if (el.tagName === 'A') { atributWa(el); }
  }

  function jalan(akar) {
    if (!akar) { return; }
    if (akar.nodeType === 3) { simpulTeks(akar); return; }
    if (akar.nodeType !== 1 || !bolehDisentuh(akar)) { return; }
    elemen(akar);
    var semua = akar.querySelectorAll('[placeholder],[title],[aria-label],[alt],input[type=submit],input[type=button],a[href*="text="]');
    for (var i = 0; i < semua.length; i++) { elemen(semua[i]); }
    var w = document.createTreeWalker(akar, NodeFilter.SHOW_TEXT, null);
    var n;
    var daftar = [];
    while ((n = w.nextNode())) { daftar.push(n); }
    for (var j = 0; j < daftar.length; j++) { simpulTeks(daftar[j]); }
  }

  /* Satu putaran untuk isi yang sudah dibuat skrip sebelum berkas ini jalan,
     lalu pengamat untuk semua yang dibuat sesudahnya. */
  jalan(document.body);
  if (document.title) {
    var judul = tr(document.title);
    if (judul !== document.title) { document.title = judul; }
  }

  new MutationObserver(function (daftar) {
    for (var i = 0; i < daftar.length; i++) {
      var m = daftar[i];
      if (m.type === 'childList') {
        for (var j = 0; j < m.addedNodes.length; j++) { jalan(m.addedNodes[j]); }
      } else if (m.type === 'characterData') {
        simpulTeks(m.target);
      } else if (m.type === 'attributes') {
        elemen(m.target);
      }
    }
  }).observe(document.documentElement, {
    subtree: true,
    childList: true,
    characterData: true,
    attributes: true,
    attributeFilter: ATRIBUT.concat(['href', 'value'])
  });

  ['alert', 'confirm', 'prompt'].forEach(function (nama) {
    var asli = window[nama];
    if (typeof asli !== 'function') { return; }
    window[nama] = function () {
      var arg = Array.prototype.slice.call(arguments);
      if (typeof arg[0] === 'string') { arg[0] = tr(arg[0]); }
      return asli.apply(window, arg);
    };
  });
})();
