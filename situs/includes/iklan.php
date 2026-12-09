<?php
/**
 * Iklan berbayar TemanCerita (4 Okt 2026, diperluas 22 Nov 2026).
 *
 * Dipanggil dari includes/header.php tepat setelah `echo pixel_kepala();`:
 *   iklan_kepala();
 *
 * Pixel dasarnya sudah diurus includes/meta-pixel.php (ID di config.php: META_PIXEL_ID).
 * Berkas ini hanya menambah:
 * 1. Penanda pengunjung iklan: ?src=ads_* atau endorse_* (cookie 1 hari). Untuk mereka
 *    menu Rental Offline disembunyikan, supaya halaman tujuan iklan sesuai kebijakan
 *    iklan Meta & TikTok. Pengunjung organik tidak berubah.
 * 2. (22 Nov) Untuk pengunjung iklan yang sama, layanan Pacar Virtual dan Test
 *    Kesetiaan ikut disembunyikan: di tab layanan, pintasan hero, chip kartu talent,
 *    dan pilihan di jendela pesan. Alasannya sama dengan nomor 1.
 * 3. (22 Nov) Mode sleep call: kalau tautan iklannya ?src=ads_sc_* atau
 *    ?layanan=sleep_call, daftar talent langsung tersaring ke Sleep Call, dan jendela
 *    pesan langsung memilih Sleep Call dengan durasi awal 2 jam. Pengunjung tetap
 *    boleh mengganti keduanya; ini cuma titik awal, bukan kunci.
 * 4. Event khusus ke Meta dari penghitung Ceri: KuisSelesai, KuisShare, KlikTalent.
 *    Hanya di halaman yang diizinkan pixel_boleh(). curhat_kirim tidak pernah dikirim.
 * Semua fungsi gagal dengan diam: kalau ada masalah, halaman tetap tampil normal.
 *
 * Mematikan semua ini kapan saja: hapus satu baris pemanggil di includes/header.php.
 */

/** Pengunjung yang datang dari iklan atau endorse (src=ads_* / endorse_*), atau sudah ditandai. */
function iklan_pengunjung(): bool
{
    $src = strtolower((string) ($_GET['src'] ?? ($_GET['utm_source'] ?? '')));
    if (preg_match('/^(ads|endorse)[_-]/', $src)) { return true; }
    return ((string) ($_COOKIE['tc_iklan'] ?? '')) === '1';
}

/** Pengunjung iklan sleep call (src=ads_sc_* atau layanan=sleep_call), atau sudah ditandai. */
function iklan_fokus_sleep_call(): bool
{
    $src = strtolower((string) ($_GET['src'] ?? ($_GET['utm_source'] ?? '')));
    $lay = strtolower(str_replace('-', '_', (string) ($_GET['layanan'] ?? '')));
    if ($lay === 'sleep_call' || preg_match('/^ads[_-]sc([_-]|$)/', $src)) { return true; }
    return ((string) ($_COOKIE['tc_iklan_lay'] ?? '')) === 'sleep_call';
}

/** Cetak kebutuhan iklan di dalam <head>. */
function iklan_kepala(): void
{
    try {
        $fokusSC = iklan_fokus_sleep_call();
        if (iklan_pengunjung() || $fokusSC) {
            echo "\n<style>a[href*=\"rental-offline\"],a[href*=\"rental-pacar\"]{display:none!important}"
                . "#omLayanan .om-pill:has(input[value=\"pacar_virtual\"]),#omLayanan .om-pill:has(input[value=\"test_kesetiaan\"]),"
                . "[data-service=\"pacar_virtual\"],[data-service=\"test_kesetiaan\"],"
                . "[data-layanan-cepat=\"pacar_virtual\"],[data-layanan-cepat=\"test_kesetiaan\"]{display:none!important}</style>\n";
            echo "<script>try{document.cookie='tc_iklan=1;max-age=86400;path=/;samesite=lax;secure'}catch(e){}</script>\n";
            echo <<<'HTML'
<script>
(function(){
  var sembunyi=['Pacar Virtual','Test Kesetiaan','Rental Pacar'];
  function rapikan(){
    try{
      document.querySelectorAll('.t-chip').forEach(function(c){
        if(sembunyi.indexOf((c.textContent||'').trim())>-1){c.style.display='none';}
      });
    }catch(e){}
  }
  if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',rapikan);}else{rapikan();}
})();
</script>
HTML;
        }
        if ($fokusSC) {
            echo "<script>try{document.cookie='tc_iklan_lay=sleep_call;max-age=86400;path=/;samesite=lax;secure'}catch(e){}</script>\n";
            echo <<<'HTML'
<script>
(function(){
  /* Saring daftar ke Sleep Call sekali saat halaman siap. */
  function saring(){
    try{
      var tab=document.querySelector('#serviceTabs [data-service="sleep_call"]');
      if(tab && !tab.classList.contains('active')){tab.click();}
    }catch(e){}
  }
  if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',saring);}else{saring();}

  /* Jendela pesan: pilih Sleep Call dan durasi awal 2 jam setiap kali dibuka.
     Dijalankan dua kali karena jendelanya menyusun ulang pilihan durasi setelah
     layanan berganti. Kalau talentnya tidak punya Sleep Call, tidak ada yang diubah. */
  function pilihSC(){
    try{
      var r=document.querySelector('#omLayanan input[value="sleep_call"]');
      if(!r){return;}
      if(!r.checked){var l=r.closest('label'); if(l){l.click();}else{r.click();}}
    }catch(e){}
  }
  function pilihDurasi(){
    try{
      var r=document.querySelector('#omLayanan input[value="sleep_call"]');
      var d=document.getElementById('omDuration');
      if(!r||!r.checked||!d){return;}
      var ada=[].some.call(d.options,function(o){return o.value==='120';});
      if(ada && parseInt(d.value||'0',10)<120){d.value='120';d.dispatchEvent(new Event('change',{bubbles:true}));}
    }catch(e){}
  }
  document.addEventListener('click',function(e){
    var t=e.target&&e.target.closest?e.target.closest('.btn-chat'):null;
    if(!t){return;}
    setTimeout(pilihSC,120);
    setTimeout(function(){pilihSC();pilihDurasi();},450);
  },true);
})();
</script>
HTML;
        }
        if (!function_exists('pixel_boleh') || !pixel_boleh()) { return; }
        echo <<<'HTML'
<script>
(function(){var peta={kuis_selesai:'KuisSelesai',kuis_share:'KuisShare',kuis_unduh:'KuisShare',klik_talent:'KlikTalent'};
try{var asli=navigator.sendBeacon&&navigator.sendBeacon.bind(navigator);if(!asli)return;
navigator.sendBeacon=function(u,d){try{var s=String(u),m=/[?&]e=([a-z_]+)/.exec(s);if(s.indexOf('aksi=ev')>-1&&m&&peta[m[1]]&&window.fbq){fbq('trackCustom',peta[m[1]]);}}catch(x){}return asli(u
,d);};}catch(x){}})();
</script>

HTML;
    } catch (Throwable $e) {
        // diam: iklan tidak boleh mengganggu halaman
    }
}
