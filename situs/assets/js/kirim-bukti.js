/* Kirim bukti bayar (8 Des 2026).
   Foto dari kamera HP bisa 5-10 MB dan lama terkirim lewat data seluler.
   Sebelum dikirim, gambar di atas ~900 KB dikecilkan dulu (sisi terpanjang
   1600 px, JPEG 85%), cukup jelas untuk membaca nominal dan jam. Tombolnya
   berubah jadi "Mengirim..." supaya tidak ditekan berkali-kali. */
(function () {
  function kecilkan(file) {
    return new Promise(function (res, rej) {
      var url = URL.createObjectURL(file);
      var im = new Image();
      im.onload = function () {
        var w = im.naturalWidth, h = im.naturalHeight, s = Math.min(1, 1600 / Math.max(w, h));
        var c = document.createElement('canvas');
        c.width = Math.round(w * s); c.height = Math.round(h * s);
        c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) {
          if (!b) { rej(); return; }
          res(new File([b], (file.name || 'bukti').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.85);
      };
      im.onerror = function () { URL.revokeObjectURL(url); rej(); };
      im.src = url;
    });
  }
  document.querySelectorAll('form.qr-unggah').forEach(function (f) {
    var inp = f.querySelector('input[type=file]');
    var btn = f.querySelector('button[type=submit]');
    var sedang = false;
    function kirim() { HTMLFormElement.prototype.submit.call(f); }
    f.addEventListener('submit', function (e) {
      if (sedang) { e.preventDefault(); return; }
      var file = inp && inp.files && inp.files[0];
      if (!file) { return; }
      sedang = true;
      if (btn) { btn.disabled = true; btn.setAttribute('data-asli', btn.textContent); btn.textContent = 'Mengirim…'; }
      if (file.size <= 900 * 1024 || !/^image\/(jpeg|png|webp)$/.test(file.type) || typeof DataTransfer === 'undefined') { return; }
      e.preventDefault();
      kecilkan(file).then(function (baru) {
        if (baru.size < file.size) {
          try { var dt = new DataTransfer(); dt.items.add(baru); inp.files = dt.files; } catch (x) {}
        }
        kirim();
      }, kirim);
    });
    window.addEventListener('pageshow', function () {
      sedang = false;
      if (btn && btn.disabled) { btn.disabled = false; btn.textContent = btn.getAttribute('data-asli') || btn.textContent; }
    });
  });
})();
