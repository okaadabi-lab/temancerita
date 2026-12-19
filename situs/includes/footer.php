<?php
/** Partial: footer, WA float, closing tags, shared script. */
?>
<?php require_once __DIR__ . '/ikon.php'; ?>
<?php require_once __DIR__ . '/aplikasi.php'; ?>
<?php if (tc_aplikasi()): /* Mode aplikasi: tab bawah menggantikan footer web dan tombol WhatsApp melayang. */ ?>
<?= aplikasi_tab_bawah(isset($pdo) && $pdo instanceof PDO ? $pdo : temancerita_db()) ?>
<?php else: ?>
<footer>
    <div class="container">
        <div class="footer-inner">
            <div class="footer-brand">
                <a class="logo" href="/">
                    <img class="logo-mark" src="<?= aset_ver('/assets/img/logo-mark.svg') ?>" width="34" height="34" alt="" aria-hidden="true" decoding="async">
                    <span class="logo-kata">teman<b>cerita</b></span>
                </a>
                <p>Teman ngobrol dan sleep call online. Talent lewat seleksi, tarif terpasang sejak awal.</p>
<a href="/ceri" class="footer-ceri" style="display:inline-flex;align-items:center;gap:10px;margin:4px 0 12px;color:#DCE7FA;text-decoration:none;font-size:14px;font-weight:600"><img src="/assets/img/ceri/ceri-melambai-kecil.webp" width="52" height="46" alt="Ceri, maskot TemanCerita" loading="lazy" decoding="async" style="height:auto"><span>sapa Ceri di Ruang Ceri &rarr;</span></a>
                <div class="footer-sosial">
                    <a href="<?= e(IG_URL) ?>" target="_blank" rel="noopener me" aria-label="Instagram TemanCerita, @<?= e(IG_HANDLE) ?>">
                        <svg class="tc-ikon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.2c3.2 0 3.6 0 4.9.07 1.17.05 1.8.25 2.23.41.56.22.96.48 1.38.9.42.42.68.82.9 1.38.16.42.36 1.06.41 2.23.06 1.27.07 1.65.07 4.86s0 3.6-.07 4.86c-.05 1.17-.25 1.8-.41 2.23-.22.56-.48.96-.9 1.38-.42.42-.82.68-1.38.9-.42.16-1.06.36-2.23.41-1.27.06-1.65.07-4.86.07s-3.6 0-4.86-.07c-1.17-.05-1.8-.25-2.23-.41-.56-.22-.96-.48-1.38-.9-.42-.42-.68-.82-.9-1.38-.16-.42-.36-1.06-.41-2.23C2.2 15.6 2.2 15.2 2.2 12s0-3.6.07-4.86c.05-1.17.25-1.8.41-2.23.22-.56.48-.96.9-1.38.42-.42.82-.68 1.38-.9.42-.16 1.06-.36 2.23-.41C8.46 2.2 8.84 2.2 12 2.2Zm0 1.8c-3.14 0-3.5 0-4.74.07-.9.04-1.39.19-1.71.32-.43.17-.74.37-1.06.69-.32.32-.52.63-.69 1.06-.13.32-.28.81-.32 1.71C3.4 8.9 3.4 9.26 3.4 12s0 3.1.08 4.15c.4.9.19 1.39.32 1.71.17.43.37.74.69 1.06.32.32.63.52 1.06.69.32.13.81.28 1.71.32 1.05.08 1.4.08 4.74.08s3.7 0 4.74-.08c.9-.04 1.39-.19 1.71-.32.43-.17.74-.37 1.06-.69.32-.32.52-.63.69-1.06.13-.32.28-.81.32-1.71.08-1.05.08-1.4.08-4.15s0-3.1-.08-4.15c-.04-.9-.19-1.39-.32-1.71a2.9 2.9 0 0 0-.69-1.06 2.9 2.9 0 0 0-1.06-.69c-.32-.13-.81-.28-1.71-.32C15.7 4 15.34 4 12 4Zm0 3.15a4.85 4.85 0 1 1 0 9.7 4.85 4.85 0 0 1 0-9.7Zm0 1.8a3.05 3.05 0 1 0 0 6.1 3.05 3.05 0 0 0 0-6.1Zm5.05-3.1a1.13 1.13 0 1 1 0 2.26 1.13 1.13 0 0 1 0-2.26Z"/></svg>
                        <span>@<?= e(IG_HANDLE) ?></span>
                    </a>
<a href="https://www.tiktok.com/@temanceritaa.com" target="_blank" rel="noopener me" aria-label="TikTok TemanCerita, @temanceritaa.com"><svg class="tc-ikon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.6 2h-3.3v13.2a2.9 2.9 0 1 1-2.9-2.9c.3 0 .6 0 .9.1V9a6.3 6.3 0 1 0 5.3 6.2V8.6a7.9 7.9 0 0 0 4.4 1.4V6.7a4.6 4.6 0 0 1-4.4-4.7Z"/></svg><span>@temanceritaa.com</span></a>
                </div>
            </div>
            <div class="footer-links">
                <h4>Menu</h4>
                <ul>
                    <li><a href="/#talents">Temukan Teman</a></li>
                    <li><a href="rental-offline.php">Rental Pacar Offline</a></li>
                    <li><a href="/#aturan">Aturan Main</a></li>
                    <li><a href="/#faq">Tanya Jawab</a></li>
<li><a href="/ceri">Ruang Ceri</a></li>
<li><a href="komik-ceri.php">Komik Ceri</a></li>
<li><a href="artikel.php">Bacaan</a></li>
<li><a href="kotak-curhat.php">Curhat Anonim</a></li>
                    <li><a href="/#lainnya">Jadi Talent</a></li>
                    <li><a href="/masuk">Masuk Talent</a></li>
                    <li><a href="/kebijakan-privasi.php">Kebijakan Privasi</a></li>
                    <li><a href="/syarat-ketentuan.php">Syarat &amp; Ketentuan</a></li>
                    <li><a href="/standar-keselamatan-anak.php">Keselamatan Anak</a></li>
                </ul>
            </div>
            <div class="footer-links">
                <h4>Kontak</h4>
                <ul>
                    <li><a href="https://wa.me/<?= e(CS_WHATSAPP) ?>" target="_blank" rel="noopener">WhatsApp Customer Service</a></li>
                    <li><a href="<?= e(IG_URL) ?>" target="_blank" rel="noopener me">Instagram @<?= e(IG_HANDLE) ?></a></li>
<li><a href="https://www.tiktok.com/@temanceritaa.com" target="_blank" rel="noopener me">TikTok @temanceritaa.com</a></li>
                    <li><a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">&copy; <?= date('Y') ?> TemanCerita &middot; Dibuat di Indonesia</div>
    </div>
</footer>

<a class="wa-float" href="https://wa.me/<?= e(CS_WHATSAPP) ?>?text=Halo%20TemanCerita!%20Saya%20mau%20tanya-tanya%20dulu" target="_blank" title="Chat Customer Service" aria-label="Chat Customer Service lewat WhatsApp" rel="noopener">
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12.04 2c-5.46 0-9.9 4.44-9.9 9.9 0 1.75.46 3.45 1.32 4.95L2 22l5.3-1.38a9.87 9.87 0 0 0 4.74 1.21h.01c5.46 0 9.9-4.44 9.9-9.9 0-2.64-1.03-5.13-2.9-7A9.82 9.82 0 0 0 12.04 2Zm0 1.8c2.16 0 4.2.84 5.73 2.37a8.06 8.06 0 0 1 2.37 5.73c0 4.47-3.63 8.1-8.1 8.1a8.1 8.1 0 0 1-4.13-1.13l-.3-.18-3.07.8.82-3-.19-.31a8.05 8.05 0 0 1-1.23-4.29c0-4.47 3.63-8.1 8.1-8.1Zm-3.1 4.3c-.16 0-.42.06-.64.3-.22.24-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.7 2.6 4.12 3.64.58.25 1.03.4 1.38.51.58.19 1.1.16 1.52.1.46-.07 1.43-.59 1.63-1.15.2-.56.2-1.04.14-1.14-.06-.1-.22-.16-.46-.28-.24-.12-1.43-.7-1.65-.79-.22-.08-.38-.12-.54.12-.16.24-.62.78-.76.94-.14.16-.28.18-.52.06-.24-.12-1.02-.37-1.94-1.2-.72-.64-1.2-1.43-1.34-1.67-.14-.24-.02-.37.1-.49.11-.11.24-.28.36-.42.12-.14.16-.24.24-.4.08-.16.04-.3-.02-.42-.06-.12-.54-1.3-.74-1.78-.19-.47-.39-.4-.54-.41h-.46Z"/></svg>
</a>
<?php endif; ?>

<script src="<?= isset($asset_prefix) ? e($asset_prefix) : '' ?>assets/js/main.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/main.js') ?>"></script>
<?php if (function_exists('pixel_kaki')) { echo pixel_kaki(); } ?>
</body>
</html>
