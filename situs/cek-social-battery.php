<?php
/**
 * Kuis "Cek Social Battery" bareng Ceri. Semua dihitung di browser, tidak ada
 * jawaban yang dikirim ke server. Hasilnya bisa diunduh jadi gambar story 9:16
 * bertuliskan temanceritaa.com/ceri, supaya setiap share membawa orang baru.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/ceri.php';

$pdo = temancerita_db();
$dasar = rtrim(APP_URL, '/');
$tanyaJawab = [
    ['tanya' => 'Apa itu social battery?', 'jawab' => 'Istilah santai untuk energi yang kamu punya buat berinteraksi dengan orang lain. Setelah banyak ngobrol atau ketemu orang, energi itu bisa terkuras dan perlu diisi lagi dengan waktu sendiri.'],
    ['tanya' => 'Apakah social battery cepat habis berarti saya introvert?', 'jawab' => 'Belum tentu. Siapa pun bisa kehabisan energi sosial, tergantung kondisi tidur, stres, dan seberapa padat harimu. Kuis ini hanya untuk refleksi ringan, bukan tes kepribadian atau diagnosis.'],
    ['tanya' => 'Bagaimana cara mengisi ulang social battery?', 'jawab' => 'Umumnya dengan waktu tenang tanpa tuntutan: tidur cukup, jeda dari notifikasi, melakukan hal yang kamu suka sendirian, atau ngobrol santai dengan satu orang yang bikin nyaman.'],
];
$page_title = 'Cek Social Battery Kamu: Kuis 1 Menit bareng Ceri | TemanCerita';
$page_description = 'Social battery kamu tinggal berapa persen? Jawab 8 pertanyaan singkat bareng Ceri, dapatkan saran ngecas yang pas, dan share hasilnya ke story.';
$page_og_image = $dasar . ceri_aset('/assets/img/ceri/og-social-battery.jpg');
$page_og_alt = 'Kuis cek social battery bareng Ceri';
$page_jsonld = seo_artikel('Cek Social Battery Kamu: Kuis 1 Menit bareng Ceri', 'cek-social-battery.php', $page_description, 'Cek Social Battery', $tanyaJawab, '2026-09-30');

require_once __DIR__ . '/includes/header.php';
echo ceri_gaya();
?>
<style>
.kuis{background:#152348;border:1px solid #2B3D69;border-radius:22px;padding:22px 20px;margin-top:22px}
.kuis-bar{height:8px;background:#131E40;border-radius:8px;overflow:hidden;margin-bottom:18px}
.kuis-bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#9DB8FF,#F4C86A);transition:width .3s}
.kuis-no{font-size:13px;color:#EAF0FF;font-weight:700;letter-spacing:.5px}
.kuis h2{font-size:21px;line-height:1.4;margin:6px 0 16px;color:#fff}
.kuis-pil{display:grid;gap:10px}
.kuis-pil button{font-family:inherit;text-align:left;background:#131E40;color:#fff;border:1.5px solid #2B3D69;border-radius:14px;padding:14px 16px;font-size:15.5px;cursor:pointer;line-height:1.4;transition:border-color .15s,background .15s,transform .1s}
.kuis-pil button:hover{border-color:#739ADE;background:#132040}
.kuis-pil button:active{transform:scale(.99)}
.hasil{text-align:center}
.hasil .persen{font-family:'DM Serif Display',serif;font-size:74px;line-height:1;margin:6px 0;color:#F4C86A}
.hasil h2{font-size:24px;margin:4px 0 10px;color:#fff}
.hasil p{color:#DCE7FA;font-size:15.5px;line-height:1.7;margin:0 auto 14px;max-width:520px}
.baterai{width:220px;height:92px;margin:14px auto 6px;border:6px solid #fff;border-radius:18px;position:relative;padding:8px}
.baterai:after{content:"";position:absolute;right:-18px;top:24px;width:10px;height:32px;background:#fff;border-radius:0 6px 6px 0}
.baterai i{display:block;height:100%;border-radius:8px;background:#9DB8FF;transition:width .8s}
.hasil-aksi{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin:18px 0 6px}
.hasil-aksi a,.hasil-aksi button{font-family:inherit;border:0;cursor:pointer;background:#fff;color:#090E1F;font-weight:700;font-size:14.5px;padding:12px 18px;border-radius:99px;text-decoration:none}
.hasil-aksi .gelap{background:#0E1730;color:#fff;border:1px solid #739BDE}
.seo-teks{margin-top:34px}
.seo-teks h2{font-size:20px;color:#fff;margin:26px 0 10px}
.seo-teks p{color:#EAF0FF;font-size:15px;line-height:1.8;margin:0 0 12px}
.seo-teks a{color:#C8DCFF}
</style>
<main class="container">
<div class="ceri-wrap">
  <nav class="remah" style="font-size:13px;color:#EAF0FF;margin-bottom:6px"><a href="/" style="color:#C8DCFF;text-decoration:none">Beranda</a> &rsaquo; <a href="/ceri" style="color:#C8DCFF;text-decoration:none">Ruang Ceri</a> &rsaquo; Cek Social Battery</nav>
  <div class="ceri-kepala">
    <?= ceri_img('mengantuk', 150, '', 'Ceri mengantuk', false) ?>
    <h1>social battery kamu<br><em>tinggal berapa persen?</em></h1>
    <p>8 pertanyaan, sekitar 1 menit. jawab jujur ya, nggak ada yang salah. semua dihitung di HP kamu, nggak ada jawaban yang disimpan.</p>
  </div>

  <section class="kuis" id="kuis" aria-live="polite">
    <div class="kuis-bar"><i id="kuisBar"></i></div>
    <div id="kuisIsi"></div>
  </section>

  <div class="seo-teks">
    <h2>Tentang social battery</h2>
    <p>Social battery adalah cara santai buat menggambarkan energi yang kamu punya untuk berinteraksi. Habis nongkrong, rapat seharian, atau balas chat tanpa henti, energinya bisa turun, dan yang dibutuhkan biasanya bukan tidur panjang, tapi waktu tenang tanpa tuntutan. Penjelasan lengkapnya ada di <a href="social-battery-habis.php">social battery habis: artinya dan cara ngecas lagi</a>.</p>
    <?php foreach ($tanyaJawab as $tj): ?>
    <h2><?= e($tj['tanya']) ?></h2>
    <p><?= e($tj['jawab']) ?></p>
    <?php endforeach; ?>
    <p style="font-size:13px;color:#EAF0FF">Kuis ini untuk refleksi ringan, bukan alat diagnosis. Kalau kamu merasa lelah berkepanjangan atau sedih hampir setiap hari, bicarakan dengan tenaga profesional.</p>
  </div>
  <p class="ceri-kecil"><a href="/ceri">← kembali ke Ruang Ceri</a></p>
</div>
</main>
<script>
(function(){
var T=[
 ['habis ketemu banyak orang, kamu biasanya...',['masih pengen lanjut main','lumayan capek, tapi oke','pengen langsung rebahan diem','butuh sehari penuh buat pulih']],
 ['notif grup chat 99+ pas kamu buka hp:',['langsung baca semua','skim yang penting aja','mute dulu, nanti aja','pura-pura nggak liat seminggu']],
 ['ada yang ngajak ketemu mendadak malam ini:',['gas!','oke, asal deket','mikir alasan dulu','"aduh aku udah tidur" (padahal belum)']],
 ['telepon masuk dari orang yang kamu kenal:',['angkat','angkat, sambil ngumpulin nyawa','biarin, nanti chat aja','hp langsung ditelungkupin']],
 ['hari ini kamu udah ngobrol sama banyak orang?',['sedikit, masih pengen ngobrol','cukup','banyak, tenggorokan capek','kebanyakan, pengen jadi batu']],
 ['weekend ideal kamu:',['acara rame bareng temen','nongkrong berdua','di kamar, nonton, sendirian','tidur. titik.']],
 ['pas ditanya "kamu kenapa?" kamu jawab:',['cerita panjang','cerita dikit','"nggak papa kok"','nggak dijawab, cuma senyum']],
 ['sekarang, badan dan kepala kamu rasanya:',['segar','agak berat','ngantuk tapi kepala rame','kayak hp 1% yang lagi update']]
];
var H=[
 {min:75,pose:'senang',judul:'masih penuh!',warna:'#9DB8FF',isi:'energi sosialmu lagi bagus. pakai buat hal kecil yang berarti: tanya kabar satu temen yang belakangan diem.'},
 {min:45,pose:'mendengarkan',judul:'setengah, masih aman',warna:'#9DB8FF',isi:'kamu masih bisa, tapi jangan dipaksa full. sisain malam ini buat hal yang bikin tenang. nggak semua ajakan harus di-iya-in.'},
 {min:20,pose:'mengantuk',judul:'kamu lagi lowbat',warna:'#F4C86A',isi:'matiin notif sejam, minum air, rebahan tanpa scroll. ngecas itu bukan males, itu perawatan.'},
 {min:0,pose:'kaget',judul:'social battery kritis!',warna:'#FF7E9C',isi:'hari ini cukup. bilang "aku butuh istirahat dulu" itu boleh banget. kalau kepalanya masih rame, cerita aja. nggak harus rapi.'}
];
var i=0,skor=0,isi=document.getElementById('kuisIsi'),bar=document.getElementById('kuisBar');
function ev(n){try{navigator.sendBeacon('ceri-api.php?aksi=ev&e='+n);}catch(e){}}
function esc(s){return s.replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function tampil(){
  bar.style.width=(i/T.length*100)+'%';
  if(i>=T.length){return hasil();}
  var q=T[i],h='<div class="kuis-no">pertanyaan '+(i+1)+' dari '+T.length+'</div><h2>'+esc(q[0])+'</h2><div class="kuis-pil">';
  q[1].forEach(function(p,k){h+='<button type="button" data-k="'+k+'">'+esc(p)+'</button>';});
  isi.innerHTML=h+'</div>';
  isi.querySelectorAll('button').forEach(function(b){b.addEventListener('click',function(){if(i===0)ev('kuis_mulai');skor+=+b.getAttribute('data-k');i++;tampil();});});
}
var pct,hs;
function hasil(){
  pct=Math.max(1,Math.round(100-skor/24*100));
  hs=H.find(function(x){return pct>=x.min;});
  ev('kuis_selesai');
  isi.innerHTML='<div class="hasil"><img src="/assets/img/ceri/ceri-'+hs.pose+'.webp" width="130" height="117" alt="Ceri" style="height:auto">'
   +'<div class="baterai"><i id="batIsi" style="width:0;background:'+hs.warna+'"></i></div>'
   +'<div class="persen">'+pct+'%</div><h2>'+esc(hs.judul)+'</h2><p>'+esc(hs.isi)+'</p>'
   +'<div class="hasil-aksi"><button type="button" id="unduh">Simpan buat story</button><button type="button" class="gelap" id="ulang">Ulang kuis</button></div>'
   +'<div class="hasil-aksi"><a class="gelap" href="kotak-curhat.php?src=kuis">Curhat anonim ke Ceri</a><a class="gelap" href="/?src=kuis#talents">Cari teman ngobrol</a></div></div>';
  setTimeout(function(){var b=document.getElementById('batIsi');if(b)b.style.width=pct+'%';},60);
  document.getElementById('ulang').onclick=function(){i=0;skor=0;tampil();};
  document.getElementById('unduh').onclick=gambar;
  document.getElementById('kuis').scrollIntoView({behavior:'smooth',block:'start'});
}
function gambar(){
  var c=document.createElement('canvas');c.width=1080;c.height=1920;var g=c.getContext('2d');
  var gr=g.createLinearGradient(0,0,0,1920);gr.addColorStop(0,'#090E1E');gr.addColorStop(.6,'#0D152E');gr.addColorStop(1,'#111E3C');g.fillStyle=gr;g.fillRect(0,0,1080,1920);
  g.fillStyle='#fff';for(var s=0;s<90;s++){g.globalAlpha=.2+Math.random()*.6;g.beginPath();g.arc(Math.random()*1080,Math.random()*1300,1.5+Math.random()*2.5,0,7);g.fill();}g.globalAlpha=1;
  g.textAlign='center';g.fillStyle='#9DB8FF';g.font='700 40px "DM Sans", sans-serif';g.fillText('social battery aku hari ini',540,250);
  var bx=290,by=330,bw=460,bh=190;g.lineWidth=16;g.strokeStyle='#fff';rr(g,bx,by,bw,bh,40);g.stroke();g.fillStyle='#fff';rr(g,bx+bw+8,by+60,26,70,10);g.fill();
  g.fillStyle=hs.warna;rr(g,bx+22,by+22,Math.max(20,(bw-44)*pct/100),bh-44,22);g.fill();
  g.fillStyle='#F4C86A';g.font='400 210px "DM Serif Display", serif';g.fillText(pct+'%',540,800);
  g.fillStyle='#fff';g.font='700 64px "DM Sans", sans-serif';g.fillText(hs.judul,540,920);
  g.fillStyle='#C7D7F5';g.font='500 40px "DM Sans", sans-serif';baris(g,hs.isi,540,1010,860,56);
  var im=new Image();im.onload=function(){var w=460,h=w*im.height/im.width;g.drawImage(im,540-w/2,1720-h-40,w,h);akhir();};im.onerror=akhir;im.src='/assets/img/ceri/ceri-'+hs.pose+'.webp';
  function akhir(){
    g.fillStyle='#fff';rr(g,190,1760,700,96,48);g.fill();g.fillStyle='#090E1F';g.font='700 40px "DM Sans", sans-serif';g.fillText('cek punyamu: temanceritaa.com/ceri',540,1822);
    c.toBlob(function(b){var f=new File([b],'social-battery-ceri.png',{type:'image/png'});
      if(navigator.canShare&&navigator.canShare({files:[f]})){navigator.share({files:[f],title:'social battery aku hari ini'}).then(function(){ev('kuis_share');}).catch(function(){unduh(b);});}
      else unduh(b);},'image/png');
  }
}
function unduh(b){var a=document.createElement('a');a.href=URL.createObjectURL(b);a.download='social-battery-ceri.png';document.body.appendChild(a);a.click();a.remove();ev('kuis_unduh');}
function rr(g,x,y,w,h,r){g.beginPath();g.moveTo(x+r,y);g.arcTo(x+w,y,x+w,y+h,r);g.arcTo(x+w,y+h,x,y+h,r);g.arcTo(x,y+h,x,y,r);g.arcTo(x,y,x+w,y,r);g.closePath();}
function baris(g,t,x,y,max,lh){var k=t.split(' '),l='';k.forEach(function(w){var u=l?l+' '+w:w;if(g.measureText(u).width>max){g.fillText(l,x,y);y+=lh;l=w;}else l=u;});if(l)g.fillText(l,x,y);}
tampil();
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
