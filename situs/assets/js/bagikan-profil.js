/**
 * Bagikan profil talent ke Instagram, X, TikTok, dan aplikasi lain.
 *
 * Instagram dan TikTok tidak punya alamat khusus untuk membagikan tautan dari
 * web, jadi yang disiapkan di sini: gambar Story 1080x1920 yang dibuat
 * langsung di browser dari foto talent (tidak ada yang diunggah ke server),
 * tautan per platform yang tersalin otomatis, dan tombol bagikan bawaan HP
 * yang bisa mengirim gambarnya langsung ke aplikasi.
 *
 * Tiap platform memakai tautan dengan penanda UTM sendiri, supaya di GA4
 * kelihatan platform mana yang benar-benar mendatangkan pengunjung.
 */
(function () {
    var akar = document.getElementById('bagiProfil');
    if (!akar) return;

    var data;
    try { data = JSON.parse(akar.getAttribute('data-bagi') || '{}'); } catch (e) { return; }
    var pesan = document.getElementById('bagiPesan');
    var pratinjau = document.getElementById('bagiPratinjau');
    var gambarCache = null;

    function kabari(teks) {
        if (!pesan) return;
        pesan.textContent = teks;
        pesan.hidden = false;
    }

    function salin(teks) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(teks).then(function () { return true; }, function () { return salinLama(teks); });
        }
        return Promise.resolve(salinLama(teks));
    }
    function salinLama(teks) {
        var t = document.createElement('textarea');
        t.value = teks; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(t);
        return ok;
    }

    function muatGambar(src) {
        return new Promise(function (jadi, gagal) {
            var img = new Image();
            img.onload = function () { jadi(img); };
            img.onerror = gagal;
            img.src = src;
        });
    }

    function kotakBulat(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function teksRenggang(ctx, teks, xTengah, y, jarak) {
        var lebar = 0, i;
        for (i = 0; i < teks.length; i++) { lebar += ctx.measureText(teks[i]).width + (i < teks.length - 1 ? jarak : 0); }
        var x = xTengah - lebar / 2;
        ctx.textAlign = 'left';
        for (i = 0; i < teks.length; i++) { ctx.fillText(teks[i], x, y); x += ctx.measureText(teks[i]).width + jarak; }
        ctx.textAlign = 'center';
    }

    function pangkas(ctx, teks, maks) {
        if (ctx.measureText(teks).width <= maks) return teks;
        while (teks.length > 1 && ctx.measureText(teks + '…').width > maks) { teks = teks.slice(0, -1); }
        return teks + '…';
    }

    /* Gambar Story: 1080x1920. Bagian bawah 260 piksel dibiarkan lega karena
       di Instagram dan TikTok area itu tertutup tombol dan kolom balasan. */
    function buatGambar() {
        if (gambarCache) return Promise.resolve(gambarCache);
        var W = 1080, H = 1920;
        var kanvas = document.createElement('canvas');
        kanvas.width = W; kanvas.height = H;
        var ctx = kanvas.getContext('2d');

        var huruf = [
            '400 96px "DM Serif Display"', '700 40px "DM Sans"', '500 36px "DM Sans"'
        ];
        var siapHuruf = document.fonts && document.fonts.load
            ? Promise.all(huruf.map(function (h) { return document.fonts.load(h).catch(function () {}); }))
            : Promise.resolve();

        return siapHuruf.then(function () {
            return data.foto ? muatGambar(data.foto).catch(function () { return null; }) : null;
        }).then(function (foto) {
            var latar = ctx.createLinearGradient(0, 0, 0, H);
            latar.addColorStop(0, '#16357A');
            latar.addColorStop(0.55, '#0F2D8A');
            latar.addColorStop(1, '#0A1F5F');
            ctx.fillStyle = latar;
            ctx.fillRect(0, 0, W, H);

            ctx.strokeStyle = 'rgba(157,184,255,0.07)';
            ctx.lineWidth = 2;
            for (var gx = 90; gx < W; gx += 90) { ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, H); ctx.stroke(); }
            for (var gy = 90; gy < H; gy += 90) { ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(W, gy); ctx.stroke(); }

            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';

            ctx.fillStyle = '#4A7FD8';
            kotakBulat(ctx, W / 2 - 38, 110, 76, 76, 20); ctx.fill();
            ctx.fillStyle = '#FFFFFF';
            ctx.font = '700 40px "DM Sans", sans-serif';
            ctx.fillText('tc', W / 2, 162);
            ctx.fillStyle = '#C7D7F5';
            ctx.font = '500 30px "DM Sans", sans-serif';
            teksRenggang(ctx, 'TEMANCERITA', W / 2, 250, 14);

            var fx = 150, fy = 300, fw = 780, fh = 975;
            ctx.save();
            ctx.shadowColor = 'rgba(3,12,42,0.6)'; ctx.shadowBlur = 60; ctx.shadowOffsetY = 30;
            ctx.fillStyle = '#12306F';
            kotakBulat(ctx, fx, fy, fw, fh, 44); ctx.fill();
            ctx.restore();
            ctx.save();
            kotakBulat(ctx, fx, fy, fw, fh, 44); ctx.clip();
            if (foto) {
                var skala = Math.max(fw / foto.width, fh / foto.height);
                var dw = foto.width * skala, dh = foto.height * skala;
                ctx.drawImage(foto, fx + (fw - dw) / 2, fy + (fh - dh) / 2, dw, dh);
            } else {
                ctx.fillStyle = '#FFFFFF';
                ctx.font = '400 220px "DM Serif Display", serif';
                ctx.fillText(data.inisial || 'TC', W / 2, fy + fh / 2 + 80);
            }
            var bayang = ctx.createLinearGradient(0, fy + fh * 0.6, 0, fy + fh);
            bayang.addColorStop(0, 'rgba(10,31,95,0)');
            bayang.addColorStop(1, 'rgba(10,31,95,0.85)');
            ctx.fillStyle = bayang;
            ctx.fillRect(fx, fy, fw, fh);
            ctx.restore();
            ctx.strokeStyle = 'rgba(191,210,255,0.35)'; ctx.lineWidth = 3;
            kotakBulat(ctx, fx, fy, fw, fh, 44); ctx.stroke();

            ctx.fillStyle = '#FFFFFF';
            ctx.font = '400 96px "DM Serif Display", serif';
            ctx.fillText(pangkas(ctx, data.nama + ', ' + data.umur, fw - 60), W / 2, fy + fh - 60);

            ctx.fillStyle = '#E3ECFF';
            ctx.font = '500 38px "DM Sans", sans-serif';
            ctx.fillText(pangkas(ctx, data.layanan, 900), W / 2, 1370);
            ctx.fillStyle = '#9DB8FF';
            ctx.font = '700 40px "DM Sans", sans-serif';
            ctx.fillText(data.tarif, W / 2, 1430);

            ctx.fillStyle = '#FFFFFF';
            kotakBulat(ctx, 190, 1500, 700, 110, 55); ctx.fill();
            ctx.fillStyle = '#0F2D8A';
            ctx.font = '700 40px "DM Sans", sans-serif';
            ctx.fillText('Ngobrol bareng aku', W / 2, 1569);

            ctx.fillStyle = '#C7D7F5';
            ctx.font = '500 32px "DM Sans", sans-serif';
            ctx.fillText(pangkas(ctx, data.alamat, 960), W / 2, 1668);

            return new Promise(function (jadi, gagal) {
                kanvas.toBlob(function (blob) {
                    if (!blob) { gagal(new Error('kanvas kosong')); return; }
                    gambarCache = { blob: blob, url: URL.createObjectURL(blob) };
                    /* Pratinjau memakai data URL, bukan blob URL: aturan CSP situs
                       (img-src 'self' data: https:) tidak mengizinkan gambar blob:. */
                    if (pratinjau) { pratinjau.src = kanvas.toDataURL('image/jpeg', 0.85); pratinjau.hidden = false; }
                    jadi(gambarCache);
                }, 'image/png');
            });
        });
    }

    function unduh(g) {
        var a = document.createElement('a');
        a.href = g.url;
        a.download = 'temancerita-' + data.slug + '-story.png';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    /* Di HP yang mendukung, gambar dikirim langsung lewat lembar bagikan
       bawaan, jadi Instagram dan TikTok muncul sebagai pilihan. Di laptop,
       gambarnya diunduh. */
    function kirimGambar(sumber) {
        var teks = data.teks[sumber] || data.teks.lainnya;
        return buatGambar().then(function (g) {
            var berkas = null;
            try { berkas = new File([g.blob], 'temancerita-' + data.slug + '.png', { type: 'image/png' }); } catch (e) { berkas = null; }
            if (berkas && navigator.canShare && navigator.canShare({ files: [berkas] })) {
                return salin(data.url[sumber]).then(function () {
                    return navigator.share({ files: [berkas], text: teks }).then(function () { return 'bagi'; }, function () { return 'batal'; });
                });
            }
            unduh(g);
            return salin(data.url[sumber]).then(function () { return 'unduh'; });
        });
    }

    akar.addEventListener('click', function (e) {
        var tombol = e.target.closest('[data-bagi-ke]');
        if (!tombol) return;
        var ke = tombol.getAttribute('data-bagi-ke');

        if (ke === 'salin') {
            salin(data.url.bio).then(function (ok) {
                kabari(ok ? 'Tautan profil tersalin. Tempel di bio Instagram, X, atau TikTok-mu.' : 'Tautan tidak bisa disalin otomatis, salin manual dari kotak di atas.');
            });
            return;
        }
        if (ke === 'x') {
            window.open('https://twitter.com/intent/tweet?text=' + encodeURIComponent(data.teks.x_pendek) + '&url=' + encodeURIComponent(data.url.x), '_blank', 'noopener');
            kabari('Jendela X terbuka dengan teks dan tautan profilmu. Tinggal tekan Post.');
            return;
        }
        if (ke === 'instagram' || ke === 'tiktok') {
            tombol.disabled = true;
            kirimGambar(ke).then(function (hasil) {
                if (ke === 'instagram') {
                    kabari(hasil === 'unduh'
                        ? 'Gambar Story sudah terunduh dan tautanmu tersalin. Unggah gambarnya ke Instagram Story, lalu tambahkan stiker Tautan dan tempel.'
                        : 'Tautanmu sudah tersalin. Di Instagram Story, tambahkan stiker Tautan dan tempel supaya orang bisa langsung membuka profilmu.');
                } else {
                    kabari(hasil === 'unduh'
                        ? 'Gambar sudah terunduh dan tautanmu tersalin. Unggah ke TikTok sebagai foto, lalu pasang tautannya di bio (Edit profil, lalu Situs web).'
                        : 'Tautanmu sudah tersalin. Pasang di bio TikTok (Edit profil, lalu Situs web) supaya orang bisa membuka profilmu.');
                }
            }).catch(function () {
                kabari('Gambar belum bisa dibuat di browser ini. Coba lagi, atau pakai tombol Salin tautan.');
            }).then(function () { tombol.disabled = false; });
            return;
        }
        if (ke === 'lainnya') {
            if (navigator.share) {
                navigator.share({ title: data.judul, text: data.teks.lainnya, url: data.url.lainnya }).catch(function () {});
            } else {
                salin(data.url.lainnya).then(function () { kabari('Tautan profil tersalin.'); });
            }
        }
    });

    if (!navigator.share) {
        var lain = akar.querySelector('[data-bagi-ke="lainnya"]');
        if (lain) lain.hidden = true;
    }
})();
