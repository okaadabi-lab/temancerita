<?php
/**
 * Profil publik talent dan tautan untuk dibagikan ke media sosial.
 *
 * Satu tempat untuk membentuk alamat profil, supaya dashboard, halaman
 * profil, dan API aplikasi tidak pernah menghasilkan alamat yang berbeda
 * untuk talent yang sama.
 */

/** "Rachel Anindita" -> "rachel-anindita". Hanya huruf kecil, angka, dan tanda hubung. */
function talent_slug(string $nama): string
{
    $s = strtolower(trim($nama));
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($t) && $t !== '') { $s = strtolower($t); }
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    $s = substr($s, 0, 40);

    return rtrim($s, '-') !== '' ? rtrim($s, '-') : 'talent';
}

/** Jalur profil tanpa domain: /talent/12-rachel-anindita */
function talent_jalur_profil(array $t): string
{
    return '/talent/' . (int) $t['id'] . '-' . talent_slug((string) $t['name']);
}

/**
 * Alamat lengkap profil. Kalau $sumber diisi (instagram, x, tiktok, ...),
 * ditambah penanda UTM supaya kunjungan dari tiap platform terbaca di GA4
 * dan admin tahu platform mana yang benar-benar mendatangkan orang.
 */
function talent_url_profil(array $t, ?string $sumber = null): string
{
    $url = rtrim(APP_URL, '/') . talent_jalur_profil($t);
    if ($sumber === null || $sumber === '') {
        return $url;
    }
    $sumber = preg_replace('/[^a-z0-9_]/', '', strtolower($sumber)) ?: 'lainnya';

    return $url . '?' . http_build_query([
        'utm_source'   => $sumber,
        'utm_medium'   => 'talent_share',
        'utm_campaign' => 'profil_talent',
        'utm_content'  => 't' . (int) $t['id'],
    ]);
}

/** Talent yang boleh punya profil publik: sama dengan yang tampil di beranda. */
function talent_profil_publik(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM talents WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL LIMIT 1');
    $st->execute([$id]);
    $t = $st->fetch(PDO::FETCH_ASSOC);

    return $t ?: null;
}

/** Teks singkat siap tempel untuk caption atau bio, dengan tautan per platform. */
function talent_teks_bagikan(array $t, string $sumber): string
{
    $nama = explode(' ', trim((string) $t['name']))[0] ?: 'aku';

    return 'Butuh teman ngobrol, curhat, atau sleep call? Ngobrol bareng aku, ' . $nama . ', di TemanCerita. '
        . 'Pesan langsung di sini: ' . talent_url_profil($t, $sumber);
}
