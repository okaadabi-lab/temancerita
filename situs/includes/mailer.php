<?php
/**
 * Pengirim email sederhana lewat SMTP (tanpa library luar).
 * Pengaturan disimpan di tabel app_settings, diisi lewat admin panel.
 */

function app_setting(PDO $pdo, string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach ($pdo->query("SELECT setting_key, setting_value FROM app_settings") as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    $val = $cache[$key] ?? null;
    return ($val === null || $val === '') ? $default : $val;
}

function app_setting_save(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->execute([$key, $value]);
}

/**
 * Dua jalur pengiriman.
 *
 * Jalur "utama" dipakai untuk kode verifikasi dan reset password. Ini yang
 * dipasang ke mailbox Hostinger, jatah kirimnya jauh lebih longgar dan tidak
 * ikut habis kalau undangan massal sedang jalan.
 *
 * Jalur "massal" dipakai untuk kiriman banyak sekaligus seperti undangan grup.
 * Ini yang selama ini memakai Brevo.
 *
 * Kalau salah satu belum diisi, sistem otomatis memakai yang tersedia. Kalau
 * jalur pertama gagal, jalur satunya dicoba sebagai cadangan. Jadi kejadian
 * 13 September, ketika jatah harian habis dan kode reset ikut tertahan, tidak
 * bisa terulang selama masih ada satu jalur yang hidup.
 */
const MAIL_AWALAN_UTAMA = 'smtp_utama_';
const MAIL_AWALAN_MASSAL = 'smtp_';

/** Keperluan yang wajib sampai secepatnya, tidak boleh kalah oleh kiriman massal. */
const MAIL_KEPERLUAN_PENTING = ['verify', 'reset', 'login', 'admin_login', 'uji'];

/**
 * Membaca satu jalur dari app_settings.
 * Mengembalikan null kalau alamat atau sandinya belum diisi.
 *
 * @return array{host: string, port: int, user: string, login: string, pass: string, from: string, awalan: string}|null
 */
function mail_rute(PDO $pdo, string $awalan): ?array
{
    $user = app_setting($pdo, $awalan . 'user');
    $pass = app_setting($pdo, $awalan . 'pass');
    if ($user === null || $pass === null || $user === '' || $pass === '') {
        return null;
    }

    /* Login SMTP bisa berbeda dari alamat pengirim (misalnya Brevo memakai login khusus). */
    $login = (string) app_setting($pdo, $awalan . 'login', '');
    if ($login === '') {
        $login = $user;
    }

    return [
        'host'   => (string) app_setting($pdo, $awalan . 'host', 'smtp.hostinger.com'),
        'port'   => (int) app_setting($pdo, $awalan . 'port', '465'),
        'user'   => $user,
        'login'  => $login,
        'pass'   => $pass,
        'from'   => (string) app_setting($pdo, $awalan . 'from_name', 'TemanCerita'),
        'awalan' => $awalan,
    ];
}

/** Nama jalur untuk ditampilkan di log, supaya jelas email tadi lewat mana. */
function mail_rute_nama(string $awalan): string
{
    return $awalan === MAIL_AWALAN_UTAMA ? 'utama' : 'massal';
}

/**
 * Urutan jalur yang dicoba untuk satu keperluan.
 * Yang penting (kode verifikasi dan reset) mendahulukan jalur utama,
 * kiriman massal mendahulukan jalur massal. Sisanya jadi cadangan.
 *
 * @return list<array>
 */
function mail_rute_urutan(PDO $pdo, string $keperluan): array
{
    $utama = mail_rute($pdo, MAIL_AWALAN_UTAMA);
    $massal = mail_rute($pdo, MAIL_AWALAN_MASSAL);

    $penting = in_array($keperluan, MAIL_KEPERLUAN_PENTING, true);
    $urutan = $penting ? [$utama, $massal] : [$massal, $utama];

    return array_values(array_filter($urutan));
}

function mail_is_configured(PDO $pdo): bool
{
    return mail_rute($pdo, MAIL_AWALAN_UTAMA) !== null || mail_rute($pdo, MAIL_AWALAN_MASSAL) !== null;
}

/** @return array{ok: bool, error: string|null, log: string} */
/**
 * Berapa detik satu percobaan SMTP boleh makan waktu.
 *
 * Ditambahkan 3 Nov 2026. Sebelumnya tetap 30 detik untuk menyambung dan 40
 * detik untuk tiap baca/tulis, dipakai sama rata di cron maupun di permintaan
 * web. Waktu server emailnya mulai menggantung, satu klik "Lolos" di admin
 * bisa menahan PHP lebih dari seratus detik: 30 detik menyambung ditambah
 * tunggu balasan, dikali dua karena ada dua jalur cadangan. PHP keburu kena
 * batas waktu, prosesnya mati di tengah, dan yang dilihat HRD adalah halaman
 * "Server sedang sibuk" padahal keputusannya sudah tersimpan.
 *
 * Di CLI (cron) tidak ada yang menunggu di depan layar, jadi sabar boleh.
 * Di web, manusia sedang menatap tombol: lebih baik cepat menyerah lalu
 * masuk antrean daripada menggantung sampai halamannya mati.
 */
function smtp_batas_detik(): array
{
    return PHP_SAPI === 'cli'
        ? ['sambung' => 30, 'baca' => 40]
        : ['sambung' => 7,  'baca' => 10];
}

function smtp_send_sekali(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody, ?array $rute = null): array
{
    /* Lapisan terakhir untuk situs uji: antrean email dan tombol kirim-tes di
       admin juga lewat sini, jadi tidak ada jalan untuk mengirim sungguhan. */
    if (defined('TC_LINGKUNGAN') && TC_LINGKUNGAN === 'uji') {
        return mail_uji_simpan($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, 'langsung');
    }
    if ($rute === null) {
        $rute = mail_rute($pdo, MAIL_AWALAN_MASSAL) ?? mail_rute($pdo, MAIL_AWALAN_UTAMA);
    }
    if ($rute === null) {
        return ['ok' => false, 'error' => 'Pengaturan SMTP belum diisi di admin panel.', 'log' => ''];
    }

    $host = $rute['host'];
    $port = $rute['port'];
    $user = $rute['user'];
    $login = $rute['login'];
    $pass = $rute['pass'];
    $fromName = $rute['from'];

    $log = '';
    $prefix = $port === 465 ? 'ssl://' : '';
    $batas = smtp_batas_detik();
    $fp = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, $batas['sambung']);
    if (!$fp) {
        return ['ok' => false, 'error' => 'Tidak bisa terhubung ke server email (' . $errno . ' ' . $errstr . ').', 'log' => $log];
    }
    stream_set_timeout($fp, $batas['baca']);

    $read = function () use ($fp, &$log) {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') { break; }
        }
        $log .= '< ' . trim($data) . "\n";
        return $data;
    };
    $write = function (string $cmd, bool $secret = false) use ($fp, &$log) {
        $log .= '> ' . ($secret ? '[disembunyikan]' : trim($cmd)) . "\n";
        fwrite($fp, $cmd . "\r\n");
    };
    $code = function (string $res): int { return (int) substr(trim($res), 0, 3); };

    $res = $read();
    if ($code($res) !== 220) { fclose($fp); return ['ok' => false, 'error' => 'Server email menolak koneksi.', 'log' => $log]; }

    $write('EHLO temanceritaa.com'); $res = $read();
    if ($code($res) !== 250) { fclose($fp); return ['ok' => false, 'error' => 'EHLO ditolak.', 'log' => $log]; }

    if ($port !== 465) {
        $write('STARTTLS'); $res = $read();
        if ($code($res) !== 220 || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp); return ['ok' => false, 'error' => 'Gagal mengaktifkan enkripsi TLS.', 'log' => $log];
        }
        $write('EHLO temanceritaa.com'); $read();
    }

    $write('AUTH LOGIN'); $res = $read();
    if ($code($res) !== 334) { fclose($fp); return ['ok' => false, 'error' => 'Server tidak menerima AUTH LOGIN.', 'log' => $log]; }
    $write(base64_encode($login), true); $res = $read();
    if ($code($res) !== 334) { fclose($fp); return ['ok' => false, 'error' => 'Username email ditolak.', 'log' => $log]; }
    $write(base64_encode($pass), true); $res = $read();
    if ($code($res) !== 235) { fclose($fp); return ['ok' => false, 'error' => 'Login email gagal. Cek alamat dan password email.', 'log' => $log]; }

    $write('MAIL FROM:<' . $user . '>'); $res = $read();
    if ($code($res) !== 250) { fclose($fp); return ['ok' => false, 'error' => 'Alamat pengirim ditolak.', 'log' => $log]; }
    $write('RCPT TO:<' . $toEmail . '>'); $res = $read();
    if (!in_array($code($res), [250, 251], true)) { fclose($fp); return ['ok' => false, 'error' => 'Alamat tujuan ditolak.', 'log' => $log]; }

    $write('DATA'); $res = $read();
    if ($code($res) !== 354) { fclose($fp); return ['ok' => false, 'error' => 'Server menolak isi email.', 'log' => $log]; }

    $boundary = 'tc' . bin2hex(random_bytes(8));
    $headers = [
        'From: ' . mb_encode_mimeheader($fromName, 'UTF-8') . ' <' . $user . '>',
        'To: ' . mb_encode_mimeheader($toName, 'UTF-8') . ' <' . $toEmail . '>',
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8'),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@temanceritaa.com>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body = implode("\r\n", $headers) . "\r\n\r\n"
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($textBody)) . "\r\n"
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($htmlBody)) . "\r\n"
        . '--' . $boundary . "--\r\n";

    $body = preg_replace('/^\./m', '..', $body);
    fwrite($fp, $body . "\r\n.\r\n");
    $log .= "> [isi email]\n";
    $res = $read();
    $ok = $code($res) === 250;

    $write('QUIT'); @fclose($fp);

    return ['ok' => $ok, 'error' => $ok ? null : 'Email gagal dikirim oleh server.', 'log' => $log];
}


/**
 * Pembungkus pengiriman email.
 * Mencoba ulang kalau gagal, lalu mencatat setiap percobaan ke tabel email_log
 * supaya penyebab kegagalan bisa dilihat kapan saja dari admin panel.
 */
/** Khusus situs uji: email disimpan, tidak dikirim. */
function mail_uji_simpan(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody, string $keperluan): array
{
    try {
        $pdo->prepare('INSERT INTO email_uji (tujuan, nama, judul, keperluan, isi_html, isi_teks) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([mb_substr($toEmail, 0, 190), mb_substr($toName, 0, 190), mb_substr($subject, 0, 255), mb_substr($keperluan, 0, 40), $htmlBody, $textBody]);
        return ['ok' => true, 'error' => null, 'log' => 'situs uji: disimpan ke kotak surat uji', 'rute' => 'uji'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Kotak surat uji belum siap: ' . $e->getMessage(), 'log' => ''];
    }
}

/**
 * Kirim satu email. Selama menunggu server SMTP (bisa sampai 20 detik di web),
 * kunci sesi dilepas supaya tab lain milik orang yang sama tidak ikut macet.
 */
function smtp_send(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody, string $keperluan = ''): array
{
    /* Situs uji (uji.temanceritaa.com) tidak pernah mengirim email sungguhan.
       Semuanya disimpan ke tabel email_uji dan bisa dibaca di admin >
       Kotak surat uji. Di website asli konstanta ini tidak ada. */
    if (defined('TC_LINGKUNGAN') && TC_LINGKUNGAN === 'uji') {
        return mail_uji_simpan($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, $keperluan);
    }
    if (function_exists('sesi_tanpa_kunci')) {
        return sesi_tanpa_kunci(static fn () => smtp_send_inti($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, $keperluan));
    }
    return smtp_send_inti($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, $keperluan);
}

function smtp_send_inti(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody, string $keperluan = ''): array
{
    /* Domain cadangan RFC 2606 (.invalid, .test, .example, .localhost) tidak
       pernah punya kotak surat. Dipakai akun uji otomatis; mengirim ke sana
       cuma menghabiskan jatah kirim dan menimbulkan pantulan. */
    $domainTujuan = strtolower((string) substr((string) strrchr($toEmail, '@'), 1));
    if ($domainTujuan !== '' && preg_match('/\.(invalid|test|example|localhost)$/', $domainTujuan)) {
        return ['ok' => false, 'error' => 'Alamat uji, email tidak dikirim.', 'log' => ''];
    }

    $daftarRute = mail_rute_urutan($pdo, $keperluan);
    if (!$daftarRute) {
        $hasil = ['ok' => false, 'error' => 'Pengaturan SMTP belum diisi di admin panel.', 'log' => ''];
        email_log_simpan($pdo, $toEmail, $keperluan, $subject, false, 1, 0, (string) $hasil['error'], '');
        return $hasil;
    }

    $hasil = ['ok' => false, 'error' => null, 'log' => ''];
    $percobaan = 0;

    /* Anggaran waktu untuk SELURUH pengiriman, termasuk jalur cadangan.
       Batas per percobaan saja tidak cukup: dua jalur yang sama-sama
       menggantung tetap bisa menghabiskan jatah waktu PHP. Di web, begitu
       anggaran habis sisanya tidak dicoba lagi, langsung masuk antrean. */
    $mulaiSemua = microtime(true);
    $anggaran = PHP_SAPI === 'cli' ? 120.0 : 20.0;

    foreach ($daftarRute as $rute) {
        if ($percobaan > 0 && (microtime(true) - $mulaiSemua) > $anggaran) {
            $hasil['error'] = 'Server email tidak menjawab tepat waktu.';
            $hasil['log'] = (string) ($hasil['log'] ?? '') . "\n(jalur berikutnya dilewati: anggaran waktu habis)";
            break;
        }
        $percobaan++;
        $mulai = microtime(true);
        $hasil = smtp_send_sekali($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, $rute);
        $lama = (int) round((microtime(true) - $mulai) * 1000);
        $hasil['rute'] = mail_rute_nama($rute['awalan']);

        $catatan = 'jalur ' . $hasil['rute'] . ' (' . $rute['host'] . ")\n" . (string) ($hasil['log'] ?? '');
        email_log_simpan($pdo, $toEmail, $keperluan, $subject, !empty($hasil['ok']), $percobaan, $lama, (string) ($hasil['error'] ?? ''), $catatan, (string) $hasil['rute']);

        if (!empty($hasil['ok'])) {
            break;
        }

        /* Jalur berikutnya baru dicoba kalau kegagalannya memang di sisi pengirim,
           bukan karena alamat tujuannya yang salah. Alamat salah akan gagal juga
           di jalur mana pun, jadi percuma menghabiskan jatah dua kali. */
        if (stripos((string) ($hasil['error'] ?? ''), 'tujuan ditolak') !== false) {
            break;
        }
    }

    if (empty($hasil['ok']) && smtp_layak_diulang((string) ($hasil['log'] ?? ''), (string) ($hasil['error'] ?? ''))) {
        /* 'antre' hanya diakui kalau barisnya benar-benar masuk tabel. Kalau
           tidak, biarkan tetap berstatus gagal supaya pesan di layar jujur. */
        if (email_outbox_tambah($pdo, $toEmail, $toName, $subject, $htmlBody, $textBody, $keperluan, (string) ($hasil['error'] ?? ''))) {
            $hasil['antre'] = true;
            $hasil['error'] = 'Server email sedang membatasi pengiriman. Email kamu masuk antrean dan dikirim otomatis dalam beberapa menit.';
        }
    }

    return $hasil;
}

/**
 * Kegagalan sementara layak dicoba lagi nanti.
 * Kode 4xx dari SMTP berarti "coba lagi", bukan "tolak permanen".
 */
function smtp_layak_diulang(string $log, string $error): bool
{
    $gabung = $log . ' ' . $error;
    if (stripos($gabung, 'belum diisi') !== false) { return false; }
    if (preg_match('/\b5[0-9][0-9]\b/', $log) && !preg_match('/\b4[0-9][0-9]\b/', $log)) { return false; }
    if (preg_match('/\b4[0-9][0-9]\b/', $log)) { return true; }
    if (stripos($gabung, 'ratelimit') !== false) { return true; }
    if (stripos($gabung, 'terhubung') !== false) { return true; }
    if (stripos($gabung, 'timeout') !== false) { return true; }
    if (stripos($gabung, 'tidak menjawab tepat waktu') !== false) { return true; }

    /* Kegagalan yang tidak akan sembuh sendiri: percuma diantrekan, dan lebih
       berbahaya lagi kalau orangnya dijanjikan "terkirim otomatis". Sampai
       3 Nov 2026 baris terakhir fungsi ini adalah return true, jadi sandi SMTP
       yang salah pun dijanjikan akan terkirim; yang terjadi diam-diam dicoba
       tujuh kali lalu menyerah tanpa ada yang tahu. */
    $permanen = ['authentication failed', 'auth failed', 'invalid login', 'username and password',
                 'not accepted', 'relay access denied', 'sender address rejected',
                 'account disabled', 'account suspended', 'tujuan ditolak'];
    foreach ($permanen as $tanda) {
        if (stripos($gabung, $tanda) !== false) { return false; }
    }
    return true;
}

/**
 * Awal jendela kuota harian penyedia email.
 * Brevo menghitung jatah 300 email per hari UTC, yang di Indonesia jatuh
 * pukul 07.00 WIB, bukan tengah malam. Dikembalikan sebagai ekspresi SQL
 * dalam zona waktu koneksi database, jadi aman dibandingkan dengan created_at.
 */
function email_awal_kuota_sql(): string
{
    return "DATE_ADD(DATE(UTC_TIMESTAMP()), INTERVAL TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) SECOND)";
}

/**
 * Memasukkan satu email ke antrean. Mengembalikan true kalau benar-benar
 * masuk.
 *
 * Sampai 3 Nov 2026 fungsi ini void dan menelan galatnya diam-diam, jadi
 * kalau INSERT-nya gagal pemanggilnya tetap memberi tahu orang "email masuk
 * antrean" padahal antreannya kosong. Sekarang kegagalan dilaporkan supaya
 * yang disampaikan ke layar sesuai kenyataan.
 */
function email_outbox_tambah(PDO $pdo, string $tujuan, string $nama, string $judul, string $html, string $teks, string $keperluan, string $error): bool
{
    try {
        /* Kode lama untuk alamat dan keperluan yang sama sudah tidak berlaku,
           jadi antreannya dibatalkan supaya tidak membuang jatah kirim. */
        if ($keperluan !== '') {
            $pdo->prepare("UPDATE email_outbox SET status = 'batal' WHERE tujuan = ? AND keperluan = ? AND status = 'antre'")
                ->execute([$tujuan, $keperluan]);
        }
        $stmt = $pdo->prepare('INSERT INTO email_outbox (tujuan, nama, judul, isi_html, isi_teks, keperluan, status, percobaan, coba_lagi_pada, error_terakhir)
                               VALUES (?, ?, ?, ?, ?, ?, \'antre\', 1, DATE_ADD(NOW(), INTERVAL 3 MINUTE), ?)');
        $stmt->execute([$tujuan, $nama, $judul, $html, $teks, $keperluan, mb_substr($error, 0, 255)]);
        return true;
    } catch (Throwable $e) {
        /* Antrean gagal dibuat. Alur pendaftaran tetap diteruskan, tapi
           kegagalannya dicatat dan dilaporkan supaya tidak hilang diam-diam. */
        error_log('[email_outbox] gagal mengantrekan ke ' . $tujuan . ': ' . $e->getMessage());
        return false;
    }
}

/**
 * Mengirim email yang sedang mengantre.
 * Jeda antar email dijaga supaya tidak memicu pembatasan lagi.
 */
function email_outbox_proses(PDO $pdo, int $maks = 8): array
{
    $ringkas = ['diproses' => 0, 'terkirim' => 0, 'gagal' => 0, 'menyerah' => 0];
    try {
        /* Undangan massal punya dua rem: jatah undangan per hari, dan jatah total
           email per hari milik penyedia (Brevo gratis 300). Kalau salah satu tercapai,
           antrean undangan ditahan sampai besok. Email OTP dan reset password tidak
           pernah ditahan supaya pengguna tidak terhalang. */
        $tahanUndangan = '';
        try {
            /* dibaca langsung dari tabel, bukan lewat cache app_setting, supaya
               perubahan batas langsung berlaku di proses yang sedang berjalan */
            $ambil = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
            $ambil->execute(['undangan_batas_harian']);
            $nilai = $ambil->fetchColumn();
            /* hati-hati: '0' itu falsy di PHP, jadi jangan pakai ?: di sini */
            $batasUndangan = ($nilai === false || $nilai === null || $nilai === '') ? 250 : (int) $nilai;
            $ambil->execute(['email_batas_harian_total']);
            $nilai = $ambil->fetchColumn();
            $batasTotal = ($nilai === false || $nilai === null || $nilai === '') ? 285 : (int) $nilai;
            $undanganHariIni = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'terkirim' AND terkirim_pada >= " . email_awal_kuota_sql())->fetchColumn();
            /* Hanya jalur massal yang memakai jatah harian Brevo. Email lewat jalur
               utama (mailbox Hostinger) punya jatah sendiri, jadi tidak ikut dihitung. */
            $totalHariIni = (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE berhasil = 1 AND rute = 'massal' AND created_at >= " . email_awal_kuota_sql())->fetchColumn();
            $sisaJatah = min($batasUndangan - $undanganHariIni, $batasTotal - $totalHariIni);
            if ($sisaJatah <= 0) {
                $tahanUndangan = " AND keperluan <> 'undangan_wa'";
            } elseif ($sisaJatah < $maks) {
                /* satu putaran tidak boleh melewati sisa jatah, kalau tidak
                   batasnya bisa kelewat sebanyak ukuran putaran */
                $maks = $sisaJatah;
            }
        } catch (Throwable $e) {
            /* kalau hitungan gagal, tahan undangan demi keamanan kuota */
            $tahanUndangan = " AND keperluan <> 'undangan_wa'";
        }
        $stmt = $pdo->prepare("SELECT * FROM email_outbox WHERE status = 'antre' AND coba_lagi_pada <= NOW()" . $tahanUndangan . " ORDER BY (keperluan = 'undangan_wa') ASC, id ASC LIMIT ?");
        $stmt->bindValue(1, $maks, PDO::PARAM_INT);
        $stmt->execute();
        $antrean = $stmt->fetchAll();
    } catch (Throwable $e) {
        return $ringkas;
    }

    $jedaMenit = [0, 3, 10, 25, 60, 120, 240];

    foreach ($antrean as $i => $item) {
        /* Undangan grup: kalau talent ini sudah ditandai diundang lewat WhatsApp
           setelah emailnya diantrekan, jangan dikirim lagi supaya tidak dobel. */
        if ($item['keperluan'] === 'undangan_wa') {
            try {
                $cek = $pdo->prepare('SELECT wa_invited_at FROM talents WHERE email = ? COLLATE utf8mb4_unicode_ci LIMIT 1');
                $cek->execute([$item['tujuan']]);
                $sudahWa = $cek->fetchColumn();
                if ($sudahWa !== false && $sudahWa !== null && $sudahWa !== '') {
                    $pdo->prepare("UPDATE email_outbox SET status = 'batal', error_terakhir = 'dilewati: sudah diundang lewat WhatsApp' WHERE id = ?")
                        ->execute([(int) $item['id']]);
                    $ringkas['dilewati'] = ($ringkas['dilewati'] ?? 0) + 1;
                    continue;
                }
            } catch (Throwable $e) { /* kalau cek gagal, kirim saja seperti biasa */ }
        }
        if ($i > 0) { sleep(4); }
        $ringkas['diproses']++;

        $mulai = microtime(true);
        $hasil = smtp_send_sekali($pdo, $item['tujuan'], $item['nama'], $item['judul'], $item['isi_html'], $item['isi_teks']);
        $lama = (int) round((microtime(true) - $mulai) * 1000);
        $percobaan = (int) $item['percobaan'] + 1;

        email_log_simpan($pdo, $item['tujuan'], $item['keperluan'] . ':antrean', $item['judul'], !empty($hasil['ok']), $percobaan, $lama, (string) ($hasil['error'] ?? ''), (string) ($hasil['log'] ?? ''));

        if (!empty($hasil['ok'])) {
            $pdo->prepare("UPDATE email_outbox SET status = 'terkirim', terkirim_pada = NOW(), percobaan = ?, error_terakhir = '' WHERE id = ?")
                ->execute([$percobaan, (int) $item['id']]);
            $ringkas['terkirim']++;
        } elseif ($percobaan >= 7) {
            $pdo->prepare("UPDATE email_outbox SET status = 'menyerah', percobaan = ?, error_terakhir = ? WHERE id = ?")
                ->execute([$percobaan, mb_substr((string) ($hasil['error'] ?? ''), 0, 255), (int) $item['id']]);
            $ringkas['menyerah']++;
        } else {
            $menit = $jedaMenit[min($percobaan, count($jedaMenit) - 1)];
            $pdo->prepare("UPDATE email_outbox SET percobaan = ?, coba_lagi_pada = DATE_ADD(NOW(), INTERVAL ? MINUTE), error_terakhir = ? WHERE id = ?")
                ->execute([$percobaan, $menit, mb_substr((string) ($hasil['error'] ?? ''), 0, 255), (int) $item['id']]);
            $ringkas['gagal']++;
        }
    }

    return $ringkas;
}

function email_outbox_ringkasan(PDO $pdo): array
{
    try {
        $r = $pdo->query("SELECT
            SUM(status = 'antre') AS antre,
            SUM(status = 'terkirim') AS terkirim,
            SUM(status = 'menyerah') AS menyerah
            FROM email_outbox")->fetch();
        return [
            'antre'    => (int) ($r['antre'] ?? 0),
            'terkirim' => (int) ($r['terkirim'] ?? 0),
            'menyerah' => (int) ($r['menyerah'] ?? 0),
        ];
    } catch (Throwable $e) {
        return ['antre' => 0, 'terkirim' => 0, 'menyerah' => 0];
    }
}

function email_log_simpan(PDO $pdo, string $tujuan, string $keperluan, string $judul, bool $berhasil, int $percobaan, int $lamaMs, string $error, string $percakapan, string $rute = 'massal'): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO email_log (tujuan, keperluan, rute, judul, berhasil, percobaan, lama_ms, pesan_error, percakapan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            mb_substr($tujuan, 0, 190),
            mb_substr($keperluan, 0, 30),
            mb_substr($rute, 0, 10),
            mb_substr($judul, 0, 190),
            $berhasil ? 1 : 0,
            $percobaan,
            $lamaMs,
            mb_substr($error, 0, 255),
            mb_substr($percakapan, 0, 8000),
        ]);
    } catch (Throwable $e) {
        /* pencatatan tidak boleh menggagalkan pengiriman */
    }
}

/** Ringkasan pengiriman untuk admin panel. */
function email_log_ringkasan(PDO $pdo): array
{
    try {
        $r = $pdo->query("SELECT
            SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS total_24j,
            SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND berhasil = 1) AS sukses_24j,
            SUM(created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)) AS total_1j,
            SUM(created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) AND berhasil = 1) AS sukses_1j
            FROM email_log")->fetch();
        return [
            'total_24j'  => (int) ($r['total_24j'] ?? 0),
            'sukses_24j' => (int) ($r['sukses_24j'] ?? 0),
            'total_1j'   => (int) ($r['total_1j'] ?? 0),
            'sukses_1j'  => (int) ($r['sukses_1j'] ?? 0),
        ];
    } catch (Throwable $e) {
        return ['total_24j' => 0, 'sukses_24j' => 0, 'total_1j' => 0, 'sukses_1j' => 0];
    }
}

/**
 * Memproses sedikit antrean setelah halaman selesai dikirim ke pengunjung.
 * Pengunjung tidak menunggu, dan antrean tetap jalan walaupun cron belum dipasang.
 */
function email_outbox_latar(PDO $pdo, int $maks = 2): void
{
    static $sudah = false;
    if ($sudah) { return; }
    $sudah = true;

    try {
        $due = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE status = 'antre' AND coba_lagi_pada <= NOW()")->fetchColumn();
    } catch (Throwable $e) {
        return;
    }
    if ($due < 1) { return; }

    register_shutdown_function(function () use ($pdo, $maks) {
        /* Kunci sesi dilepas dulu. Tanpa ini, pengunjung (atau admin yang
           sedang membuka beranda di tab lain) tertahan sampai antrean email
           selesai, padahal pengiriman satu email bisa belasan detik. */
        if (session_status() === PHP_SESSION_ACTIVE) { @session_write_close(); }
        /* Hostinger memakai LiteSpeed. Di sana fastcgi_finish_request() tidak
           ada; padanannya litespeed_finish_request(). Tanpa salah satunya,
           browser pengunjung ikut menunggu antrean email. */
        if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
        elseif (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); }
        @ignore_user_abort(true);
        @set_time_limit(120);
        try { email_outbox_proses($pdo, $maks); } catch (Throwable $e) { /* diam saja */ }
    });
}
