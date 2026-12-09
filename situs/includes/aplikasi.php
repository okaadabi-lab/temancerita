<?php
/**
 * Mode aplikasi Android (8 Des 2026).
 *
 * Aplikasi TemanCerita di Play Store adalah cangkang Android (Capacitor) yang
 * membuka temanceritaa.com. Cangkang itu menambahkan "TemanCeritaApp/<versi>"
 * di akhir user agent. Berkas ini mengenali tanda itu lalu:
 *
 * 1. Menyembunyikan Rental Pacar Offline di seluruh situs. Halaman rental
 *    sendiri mengalihkan ke beranda (lihat aplikasi_tolak_rental()).
 * 2. Mengganti menu atas dan footer web dengan tab bawah ala aplikasi.
 * 3. Menyembunyikan tombol Masuk dengan Google, karena Google menolak login
 *    dari dalam WebView. Masuk dengan email dan sandi tetap jalan.
 *
 * Pengunjung browser biasa tidak melihat perubahan apa pun.
 * Untuk mencoba tampilan aplikasi di browser: buka situs dengan ?app=1
 * (berlaku 1 hari), dan ?app=0 untuk keluar.
 */

if (!function_exists('tc_aplikasi')) {

    /** Dibuka dari aplikasi Android TemanCerita? */
    function tc_aplikasi(): bool
    {
        static $hasil = null;
        if ($hasil !== null) {
            return $hasil;
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (strpos($ua, 'TemanCeritaApp/') !== false) {
            return $hasil = true;
        }
        /* Mode coba di browser. */
        $q = (string) ($_GET['app'] ?? '');
        if ($q === '1' || $q === '0') {
            if (!headers_sent()) {
                setcookie('tc_app', $q, ['expires' => $q === '1' ? time() + 86400 : time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => false, 'samesite' => 'Lax']);
            }
            return $hasil = $q === '1';
        }
        return $hasil = ((string) ($_COOKIE['tc_app'] ?? '')) === '1';
    }

    /** Versi aplikasi dari user agent, misalnya "1.0.0". Kosong kalau bukan aplikasi. */
    function tc_aplikasi_versi(): string
    {
        if (preg_match('~TemanCeritaApp/([0-9][0-9A-Za-z.\-]{0,20})~', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $m)) {
            return $m[1];
        }
        return tc_aplikasi() ? 'pratinjau' : '';
    }

    /** Dipanggil di awal halaman Rental Pacar: dari aplikasi, langsung ke beranda. */
    function aplikasi_tolak_rental(): void
    {
        if (tc_aplikasi()) {
            header('Location: /', true, 302);
            exit;
        }
    }

    /** Tambahan <head> untuk mode aplikasi: CSS aplikasi dan penyembunyi rental. */
    function aplikasi_kepala(string $prefix = ''): string
    {
        if (!tc_aplikasi()) {
            return '';
        }
        $berkas = __DIR__ . '/../assets/css/aplikasi.css';
        $v = (int) @filemtime($berkas);
        return '    <link rel="stylesheet" href="' . htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8') . 'assets/css/aplikasi.css?v=' . $v . '">' . "\n"
            . '    <meta name="theme-color" content="#0E1730">' . "\n"
            . '    <style>a[href*="rental-offline"],a[href*="rental-pacar"],.hero-rental,[data-offline-saja]{display:none!important}'
            . '.profil-tarif-baris:has(a[href*="rental-offline"]){display:none!important}</style>' . "\n"
            . "<script>document.documentElement.classList.add('tc-app');"
            . "(function(){function r(){try{document.querySelectorAll('.t-chip').forEach(function(c){if((c.textContent||'').trim()==='Rental Pacar'){c.style.display='none';}});}catch(e){}}"
            . "if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',r);}else{r();}})();</script>\n"
            . aplikasi_jembatan_js();
    }

    /**
     * Jembatan ke fitur Android (8 Des 2026). WebView Android tidak punya
     * navigator.share, tidak bisa mengunduh tautan blob:/data:, dan menyalin
     * teks kadang gagal. Aplikasi menyediakan objek window.TCApp; kode di bawah
     * memasangnya di tempat fungsi web standar, jadi halaman tidak perlu diubah.
     */
    function aplikasi_jembatan_js(): string
    {
        return <<<'JS'
<script>
(function(){
  var A=window.TCApp; if(!A){return;}
  function keData(blob,cb){var r=new FileReader();r.onload=function(){cb(r.result);};r.readAsDataURL(blob);}
  navigator.share=function(d){
    d=d||{};
    return new Promise(function(res,rej){
      try{
        if(d.files&&d.files.length){var f=d.files[0];keData(f,function(u){A.shareImage(u,f.name||'gambar.png',(d.text||d.title||'')+(d.url?' '+d.url:''));res();});}
        else{A.share(d.title||'',d.text||'',d.url||'');res();}
      }catch(e){rej(e);}
    });
  };
  navigator.canShare=function(){return true;};
  try{
    var tulis=function(t){try{A.copy(String(t));return Promise.resolve();}catch(e){return Promise.reject(e);}};
    if(navigator.clipboard){navigator.clipboard.writeText=tulis;}
    else{Object.defineProperty(navigator,'clipboard',{value:{writeText:tulis}});}
  }catch(e){}
  /* Simpan pasangan blob: -> Blob, karena CSP situs tidak mengizinkan fetch ke blob:. */
  var peta={}, asli=URL.createObjectURL.bind(URL);
  URL.createObjectURL=function(o){var u=asli(o);try{if(o instanceof Blob){peta[u]=o;}}catch(e){}return u;};
  document.addEventListener('click',function(e){
    var a=e.target&&e.target.closest?e.target.closest('a[download]'):null; if(!a){return;}
    var h=a.getAttribute('href')||''; if(h.indexOf('blob:')!==0&&h.indexOf('data:')!==0){return;}
    e.preventDefault();
    var nama=a.getAttribute('download')||'gambar.png';
    if(h.indexOf('data:')===0){A.saveImage(h,nama);return;}
    if(peta[h]){keData(peta[h],function(u){A.saveImage(u,nama);});}
  },true);
})();
</script>
JS;
    }

    /** Halaman yang sedang dibuka, untuk menandai tab aktif. */
    function aplikasi_tab_aktif(): string
    {
        $skrip = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($skrip === 'akun.php' || $skrip === 'dompet.php' || $skrip === 'hapus-akun.php' || $skrip === 'kebijakan-privasi.php') {
            return 'akun';
        }
        if ($skrip === 'dashboard-customer.php' || $skrip === 'pesanan-dibuat.php' || $skrip === 'ulasan.php') {
            return 'pesanan';
        }
        if ($skrip === 'dashboard-talent.php') {
            return 'dashboard';
        }
        if ($skrip === 'ruang-ceri.php' || strpos($uri, '/ceri') === 0 || in_array($skrip, ['komik-ceri.php', 'kotak-curhat.php', 'cek-social-battery.php', 'artikel.php'], true)) {
            return 'ceri';
        }
        if ($skrip === 'status.php') {
            return 'status';
        }
        if ($skrip === 'index.php' && ($uri === '/' || $uri === '/index.php')) {
            return 'beranda';
        }
        return '';
    }

    /** Ikon tab bawah. Garis 24x24, mewarisi warna teks. */
    function aplikasi_ikon(string $nama): string
    {
        $jalur = [
            'beranda'   => '<path d="M4 10.6 12 4l8 6.6V19a1.4 1.4 0 0 1-1.4 1.4H15v-5.6H9v5.6H5.4A1.4 1.4 0 0 1 4 19Z"/>',
            'status'    => '<circle cx="12" cy="12" r="8.4" stroke-dasharray="4.6 2.2"/><circle cx="12" cy="12" r="4.4"/>',
            'ceri'      => '<path d="M12 20.2s-7.6-4.6-7.6-10.2A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.6 10c0 5.6-7.6 10.2-7.6 10.2Z"/>',
            'pesanan'   => '<rect x="5" y="3.6" width="14" height="16.8" rx="2.4"/><path d="M8.6 8.4h6.8M8.6 12h6.8M8.6 15.6h4"/>',
            'dashboard' => '<rect x="4" y="4" width="6.8" height="6.8" rx="1.6"/><rect x="13.2" y="4" width="6.8" height="6.8" rx="1.6"/><rect x="4" y="13.2" width="6.8" height="6.8" rx="1.6"/><rect x="13.2" y="13.2" width="6.8" height="6.8" rx="1.6"/>',
            'akun'      => '<circle cx="12" cy="8.2" r="3.6"/><path d="M4.8 20a7.2 7.2 0 0 1 14.4 0"/>',
        ];
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
            . ($jalur[$nama] ?? '') . '</svg>';
    }

    /** Tab bawah aplikasi. Dicetak oleh includes/footer.php di mode aplikasi. */
    function aplikasi_tab_bawah(PDO $pdo): string
    {
        $customer = function_exists('current_customer') ? current_customer($pdo) : null;
        $talent = function_exists('current_talent') ? current_talent($pdo) : null;
        $aktif = aplikasi_tab_aktif();

        /* 8 Des 2026: tab Cari Teman diganti Status. Pencarian talent sudah ada di Beranda. */
        $tab = [['beranda', '/', 'Beranda'], ['status', '/status.php', 'Status']];
        if ($talent && !$customer) {
            $tab[] = ['dashboard', '/dashboard-talent.php', 'Dashboard'];
            $tab[] = ['ceri', '/ceri', 'Ruang Ceri'];
        } else {
            $tab[] = ['ceri', '/ceri', 'Ruang Ceri'];
            $tab[] = ['pesanan', $customer ? '/dashboard-customer.php#order' : '/masuk.php', 'Pesanan'];
        }
        $tab[] = ['akun', '/akun.php', 'Akun'];

        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $isi = '<nav class="app-tab" aria-label="Navigasi aplikasi">';
        foreach ($tab as [$kode, $url, $label]) {
            $isi .= '<a href="' . $h($url) . '" data-tab="' . $kode . '"' . ($aktif === $kode ? ' class="aktif" aria-current="page"' : '') . '>'
                . '<span class="app-tab-ikon">' . aplikasi_ikon($kode) . '</span><span class="app-tab-label">' . $h($label) . '</span></a>';
        }
        $isi .= '</nav>';
        return $isi;
    }
}
