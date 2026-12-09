<?php
/**
 * TemanCerita - pencegahan pendaftaran ganda dan daftar blokir seleksi.
 *
 * Dua masalah yang diselesaikan berkas ini.
 *
 * Pertama, satu orang bisa mendaftar berkali-kali. Email sudah dijaga UNIQUE
 * di database, tapi penjagaan itu membandingkan huruf per huruf, sedangkan
 * Gmail menganggap oka@gmail.com, o.k.a@gmail.com, dan oka+1@gmail.com sebagai
 * kotak surat yang sama. Nomor HP tidak dijaga sama sekali.
 *
 * Kedua, orang yang sudah ditolak seleksi bisa mendaftar ulang dengan email
 * baru. Kalau datanya dihapus, dia bebas mendaftar lagi. Kalau datanya
 * disimpan utuh, kita menyimpan daftar orang yang ditolak lengkap dengan
 * email dan nomor HP-nya, dan daftar seperti itu berbahaya kalau bocor.
 *
 * Jalan tengahnya: yang disimpan bukan email dan nomornya, melainkan sidik
 * jarinya. Sidik dibuat dengan HMAC memakai kunci rahasia yang tersimpan di
 * config, bukan di database. Sistem tetap bisa menjawab "orang ini pernah
 * mendaftar atau belum", tapi isi daftarnya tidak bisa dibaca siapa pun,
 * termasuk oleh yang berhasil membobol database.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

const BLOKIR_TINGKAT = ['jeda', 'permanen'];
const BLOKIR_SEBAB = ['tes', 'wawancara', 'red_flag', 'manual'];

/**
 * Menyamakan bentuk email sebelum dibandingkan.
 *
 * Huruf besar dan spasi dibuang. Untuk Gmail, titik di bagian depan dan
 * semua yang mengikuti tanda plus ikut dibuang, karena Gmail memang
 * mengabaikan keduanya saat mengantar surat. Penyedia lain tidak diutak-atik
 * karena aturannya berbeda-beda dan menebak-nebak justru bisa memblokir
 * dua orang yang sebenarnya berbeda.
 */
function daftar_norm_email(string $email): string
{
    $email = strtolower(trim($email));
    $bagian = explode('@', $email);
    if (count($bagian) !== 2 || $bagian[0] === "" || $bagian[1] === "") {
        return $email;
    }

    [$lokal, $domain] = $bagian;
    $lokal = explode('+', $lokal)[0];
    if ($domain === 'googlemail.com') { $domain = 'gmail.com'; }
    if ($domain === 'gmail.com') { $lokal = str_replace('.', '', $lokal); }
    if ($lokal === '') { return $email; }

    return $lokal . '@' . $domain;
}

/** Menyamakan bentuk nomor HP. Mengembalikan kosong kalau nomornya tidak masuk akal. */
function daftar_norm_hp(string $hp): string
{
    return normalize_id_phone($hp) ?? "";
}

/**
 * Sidik jari satu nilai. Searah, tidak bisa dibalik jadi nilai aslinya.
 *
 * Memakai HMAC dan bukan hash biasa. Hash biasa dari nomor HP gampang
 * ditebak: tinggal coba semua kemungkinan nomor Indonesia sampai hasilnya
 * cocok, dan itu selesai dalam hitungan detik. HMAC menambahkan kunci
 * rahasia, jadi menebak-nebak tidak ada gunanya tanpa kuncinya.
 */
function daftar_sidik(string $jenis, string $nilai): string
{
    $nilai = $jenis === 'email' ? daftar_norm_email($nilai) : daftar_norm_hp($nilai);
    if ($nilai === '') { return ''; }

    return hash_hmac('sha256', $jenis . ':' . $nilai, DAFTAR_PEPPER);
}

/**
 * Versi tersamar untuk ditampilkan ke admin.
 *
 * Cukup untuk mencocokkan kalau ada yang komplain lewat WhatsApp, tapi tidak
 * cukup untuk mengumpulkan daftar kontak orang-orang yang pernah ditolak.
 */
function daftar_petunjuk(string $jenis, string $nilai): string
{
    if ($jenis === 'email') {
        $e = daftar_norm_email($nilai);
        $b = explode('@', $e);
        if (count($b) !== 2) { return '***'; }
        $depan = mb_substr($b[0], 0, 2);

        return $depan . str_repeat('*', max(3, mb_strlen($b[0]) - 2)) . '@' . $b[1];
    }

    $h = daftar_norm_hp($nilai);
    if ($h === '') { return '***'; }

    return substr($h, 0, 4) . str_repeat('*', max(3, strlen($h) - 8)) . substr($h, -4);
}
/* ── Daftar blokir ─────────────────────────────────────────────────────── */

/**
 * Memasang blokir untuk satu orang.
 *
 * Email dan nomornya disidik terpisah, jadi orang yang ganti email tapi
 * memakai nomor yang sama tetap ketahuan, begitu juga sebaliknya.
 *
 * $tingkat 'jeda' memakai DAFTAR_JEDA_BULAN, 'permanen' tidak punya batas waktu.
 */
function blokir_pasang(PDO $pdo, string $email, string $hp, string $tingkat, string $sebab, string $oleh, string $catatan = ''): array
{
    if (!in_array($tingkat, BLOKIR_TINGKAT, true)) {
        return ['ok' => false, 'pesan' => 'Tingkat blokir tidak dikenal.'];
    }
    if (!in_array($sebab, BLOKIR_SEBAB, true)) {
        return ['ok' => false, 'pesan' => 'Sebab blokir tidak dikenal.'];
    }

    $sampai = $tingkat === 'jeda'
        ? date('Y-m-d', strtotime('+' . (int) DAFTAR_JEDA_BULAN . ' months'))
        : null;

    $dipasang = 0;
    foreach (['email' => $email, 'hp' => $hp] as $jenis => $nilai) {
        $sidik = daftar_sidik($jenis, $nilai);
        if ($sidik === '') { continue; }

        $stmt = $pdo->prepare(
            'INSERT INTO daftar_blokir (sidik, jenis, tingkat, sebab, sampai, petunjuk, catatan, oleh, dibuat_pada)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                tingkat = VALUES(tingkat),
                sebab = VALUES(sebab),
                sampai = VALUES(sampai),
                catatan = VALUES(catatan),
                oleh = VALUES(oleh),
                dibuat_pada = NOW(),
                dicabut_pada = NULL,
                dicabut_oleh = NULL'
        );
        $stmt->execute([
            $sidik,
            $jenis,
            $tingkat,
            $sebab,
            $sampai,
            daftar_petunjuk($jenis, $nilai),
            mb_substr(trim($catatan), 0, 255),
            mb_substr($oleh, 0, 80),
        ]);
        $dipasang++;
    }

    if ($dipasang === 0) {
        return ['ok' => false, 'pesan' => 'Tidak ada email atau nomor yang bisa disidik.'];
    }

    return ['ok' => true, 'pesan' => 'Blokir dipasang.', 'jumlah' => $dipasang, 'sampai' => $sampai];
}

/**
 * Memeriksa apakah email atau nomor ini sedang diblokir.
 *
 * Blokir jeda yang tanggalnya sudah lewat dianggap tidak berlaku lagi, tanpa
 * perlu ada yang membersihkan. Barisnya sengaja dibiarkan supaya kalau orang
 * yang sama ditolak untuk kedua kalinya, riwayatnya masih ada.
 */
function blokir_cek(PDO $pdo, string $email, string $hp): ?array
{
    $sidik = [];
    foreach (['email' => $email, 'hp' => $hp] as $jenis => $nilai) {
        $s = daftar_sidik($jenis, $nilai);
        if ($s !== '') { $sidik[] = $s; }
    }
    if (!$sidik) { return null; }

    $isi = implode(',', array_fill(0, count($sidik), '?'));
    $stmt = $pdo->prepare(
        "SELECT * FROM daftar_blokir
          WHERE sidik IN ($isi)
            AND dicabut_pada IS NULL
            AND (tingkat = 'permanen' OR (sampai IS NOT NULL AND sampai > CURDATE()))
          ORDER BY FIELD(tingkat, 'permanen', 'jeda'), sampai DESC
          LIMIT 1"
    );
    $stmt->execute($sidik);
    $baris = $stmt->fetch();

    return $baris ?: null;
}

/** Mencabut blokir. Dipakai kalau admin salah menolak atau orangnya naik banding. */
function blokir_cabut(PDO $pdo, int $id, string $oleh): bool
{
    $stmt = $pdo->prepare('UPDATE daftar_blokir SET dicabut_pada = NOW(), dicabut_oleh = ? WHERE id = ? AND dicabut_pada IS NULL');
    $stmt->execute([mb_substr($oleh, 0, 80), $id]);

    return $stmt->rowCount() > 0;
}

/**
 * Mencabut semua blokir yang menempel pada satu email dan nomor sekaligus.
 *
 * Dipakai saat admin menarik pengumuman tidak lolos. Kalau statusnya
 * dibersihkan tapi blokirnya tertinggal, orangnya tetap tidak bisa mendaftar
 * dan tidak ada yang tahu kenapa.
 */
function blokir_cabut_untuk(PDO $pdo, string $email, string $hp, string $oleh): int
{
    $sidik = [];
    foreach (['email' => $email, 'hp' => $hp] as $jenis => $nilai) {
        $x = daftar_sidik($jenis, $nilai);
        if ($x !== '') { $sidik[] = $x; }
    }
    if (!$sidik) { return 0; }

    $isi = implode(',', array_fill(0, count($sidik), '?'));
    $stmt = $pdo->prepare(
        "UPDATE daftar_blokir SET dicabut_pada = NOW(), dicabut_oleh = ?
          WHERE sidik IN ($isi) AND dicabut_pada IS NULL"
    );
    $stmt->execute(array_merge([mb_substr($oleh, 0, 80)], $sidik));

    return $stmt->rowCount();
}

/** Jumlah blokir yang masih berlaku, untuk angka di menu admin. */
function blokir_jumlah_aktif(PDO $pdo): int
{
    return (int) $pdo->query(
        "SELECT COUNT(*) FROM daftar_blokir
          WHERE dicabut_pada IS NULL
            AND (tingkat = 'permanen' OR (sampai IS NOT NULL AND sampai > CURDATE()))"
    )->fetchColumn();
}
/* ── Gerbang pendaftaran ───────────────────────────────────────────────── */

/**
 * Satu pintu pemeriksaan sebelum akun baru dibuat.
 *
 * Aturannya beda antara talent dan customer, dan itu disengaja:
 *
 * Talent ketat. Satu email satu akun, satu nomor satu akun. Kalau tidak,
 * satu orang bisa memenuhi daftar talent dengan beberapa profil, dan seleksi
 * jadi tidak ada artinya.
 *
 * Customer longgar di nomor. Nomor yang sama dipakai satu keluarga itu wajar,
 * dan customer yang ditolak mendaftar sama saja dengan pemasukan yang hilang.
 * Jadi nomornya boleh sama, cukup ditandai supaya admin bisa melihatnya.
 *
 * Blokir seleksi: yang kena jeda hanya dicegah mendaftar sebagai talent,
 * dan tetap boleh jadi customer. Yang kena blokir permanen, yaitu kasus
 * seperti meminta layanan seksual atau memalsukan identitas, dicegah di
 * dua-duanya, karena orang seperti itu juga tidak kita inginkan sebagai
 * customer.
 *
 * @return array{boleh: bool, alasan: string, pesan: string, tandai: bool}
 */
function daftar_boleh(PDO $pdo, string $peran, string $email, string $hp): array
{
    $peran = $peran === 'talent' ? 'talent' : 'customer';
    $tabel = $peran === "talent" ? "talents" : "customers";
    $emailNorm = daftar_norm_email($email);
    $hpNorm = daftar_norm_hp($hp);
    $tandai = false;

    $lolos = static function (bool $tandai): array {
        return ['boleh' => true, 'alasan' => '', 'pesan' => '', 'tandai' => $tandai];
    };
    $tolak = static function (string $alasan, string $pesan): array {
        return ['boleh' => false, 'alasan' => $alasan, 'pesan' => $pesan, 'tandai' => false];
    };

    // 1. Blokir seleksi diperiksa paling dulu, sebelum yang lain.
    $blokir = blokir_cek($pdo, $email, $hp);
    if ($blokir !== null) {
        if ($blokir['tingkat'] === 'permanen') {
            return $tolak('blokir_permanen',
                'Pendaftaran dengan data ini tidak bisa kami proses. Kalau menurutmu ini keliru, hubungi kami lewat WhatsApp customer service.');
        }
        if ($peran === 'talent') {
            $tanggal = tanggal_indo((string) $blokir['sampai']);
            return $tolak('blokir_jeda',
                'Kamu sudah pernah mendaftar dan belum lolos seleksi. Pendaftaran berikutnya baru bisa dibuka lagi mulai ' . $tanggal . '. Sampai saat itu kamu tetap bisa memakai TemanCerita sebagai customer.');
        }
    }

    // 2. Email. Dibandingkan dalam bentuk yang sudah disamakan, jadi
    //    o.k.a@gmail.com dan oka+1@gmail.com terbaca sebagai satu orang.
    $stmt = $pdo->prepare("SELECT id FROM `$tabel` WHERE email_norm = ? OR email = ? LIMIT 1");
    $stmt->execute([$emailNorm, strtolower(trim($email))]);
    if ($stmt->fetch()) {
        return $tolak('email_terdaftar',
            $peran === 'talent'
                ? 'Email ini sudah terdaftar sebagai talent. Silakan masuk pakai akun yang sudah ada.'
                : 'Email ini sudah terdaftar. Silakan masuk.');
    }

    // 3. Nomor HP.
    if ($hpNorm !== '') {
        $stmt = $pdo->prepare("SELECT id FROM `$tabel` WHERE phone = ? LIMIT 1");
        $stmt->execute([$hpNorm]);
        if ($stmt->fetch()) {
            if ($peran === 'talent') {
                return $tolak('hp_terdaftar',
                    'Nomor WhatsApp ini sudah dipakai akun talent lain. Satu nomor hanya untuk satu akun. Kalau ini memang nomormu tapi kamu lupa email atau sandinya, pakai menu Lupa password atau chat customer service.');
            }
            $tandai = true;
        }
    }

    return $lolos($tandai);
}

/** Tanggal dalam bentuk yang enak dibaca orang, misalnya "20 Maret 2027". */
function tanggal_indo(string $tanggal): string
{
    $waktu = strtotime($tanggal);
    if ($waktu === false) { return $tanggal; }

    $bulan = [1 => "Januari", "Februari", "Maret", "April", "Mei", "Juni",
              "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

    return (int) date('j', $waktu) . ' ' . $bulan[(int) date('n', $waktu)] . ' ' . date('Y', $waktu);
}
