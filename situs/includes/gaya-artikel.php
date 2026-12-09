<?php
/**
 * Tampilan bersama untuk semua halaman artikel. Dipanggil setelah header,
 * supaya lima halaman artikel tidak menyalin blok gaya yang sama lima kali.
 */
?>
<style>
.artikel{max-width:760px;margin:0 auto;padding:40px 0 70px;}
.artikel .remah{font-size:13px;color:#EAF0FF;margin-bottom:18px;}
.artikel .remah a{color:#C8DCFF;text-decoration:none;}
.artikel .remah a:hover{text-decoration:underline;}
.artikel h1{font-size:33px;line-height:1.25;color:#FFF;margin:0 0 14px;}
.artikel .intro{font-size:17px;line-height:1.75;color:#D8E4FA;margin-bottom:28px;}
.artikel h2{font-size:22px;color:#FFF;margin:34px 0 12px;line-height:1.35;}
.artikel h3{font-size:17px;color:#CFE0FF;margin:24px 0 8px;}
.artikel p{font-size:15.5px;line-height:1.85;color:#EAF0FF;margin:0 0 14px;}
.artikel a{color:#C8DCFF;}
.artikel ul,.artikel ol{margin:0 0 16px;padding-left:20px;}
.artikel li{font-size:15.5px;line-height:1.85;color:#EAF0FF;margin-bottom:8px;}
.kotak-catatan{background:rgba(245,165,36,.1);border:1px solid rgba(245,165,36,.4);border-radius:14px;padding:18px 20px;margin:26px 0;}
.kotak-catatan p{color:#FFD990;margin:0;font-size:15px;}
.kotak-tarif{background:#101B35;border:1px solid var(--border);border-radius:14px;padding:20px 22px;margin:22px 0;}
.kotak-tarif p{margin:0 0 8px;}
.kotak-tarif p:last-child{margin:0;}
.artikel .tanya{background:#101B35;border:1px solid var(--border);border-radius:12px;padding:16px 18px;margin-bottom:10px;}
.artikel .tanya h3{margin:0 0 6px;color:#FFF;font-size:16px;}
.artikel .tanya p{margin:0;}
.ajakan{background:linear-gradient(135deg,#12203F,#0E1830);border:1px solid var(--border);border-radius:18px;padding:26px 28px;margin-top:38px;text-align:center;}
.ajakan h2{margin:0 0 8px;}
.ajakan p{margin:0 auto 18px;max-width:520px;}
.baca-lagi{border-top:1px solid var(--border);margin-top:34px;padding-top:22px;}
.baca-lagi h2{margin-top:0;font-size:19px;}
.baca-lagi ul{list-style:none;padding:0;margin:0;}
.baca-lagi li{margin-bottom:8px;}
@media(max-width:640px){.artikel h1{font-size:27px;}}
</style>
