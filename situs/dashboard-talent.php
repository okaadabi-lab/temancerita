<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/tarif.php';
require_once __DIR__ . '/includes/tes.php';
require_once __DIR__ . '/includes/identitas.php';
require_once __DIR__ . '/includes/offline.php';
require_once __DIR__ . '/includes/level.php';
require_once __DIR__ . '/includes/saldo.php';
require_once __DIR__ . '/includes/profil.php';
require_once __DIR__ . '/includes/online.php';
require_once __DIR__ . '/includes/galeri.php';

$pdo = temancerita_db();
require_talent_login();
$talent = current_talent($pdo);
if (!$talent) {
    logout_talent();
    redirect('masuk.php');
}

$profileErrors = [];
$passwordErrors = [];
$orderErrors = [];
$serviceErrors = [];
$jadwalErrors = [];
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';

    if ($action === 'unggah_ktp') {
        /* Verifikasi identitas baru terbuka setelah akunnya disetujui. Ini
           diperiksa di server, bukan cuma disembunyikan di tampilan, karena
           kiriman formulir bisa dibuat sendiri dari luar halaman. */
        if ((int) $talent['is_approved'] !== 1) {
            flash_set('error', 'Verifikasi identitas baru bisa diisi setelah akunmu disetujui.');
            redirect('dashboard-talent.php#identitas');
        }
        $u = ktp_simpan_unggahan('ktp', (string) ($talent['ktp_berkas'] ?? ''));
        if ($u['ok']) {
            ktp_ajukan($pdo, (int) $talent['id'], (string) $u['berkas']);
            flash_set('success', 'Foto KTP kamu sudah masuk dan sedang menunggu diperiksa tim kami.');
        } else {
            flash_set('error', $u['error']);
        }
        redirect('dashboard-talent.php#identitas');
    }

    /* Galeri foto, maks 5 termasuk foto utama (15 Des 2026). */
    if (in_array($action, ['galeri_tambah', 'galeri_hapus', 'galeri_utama'], true)) {
        if ($action === 'galeri_tambah') {
            $g = galeri_tambah($pdo, $talent, 'galeri_foto');
            flash_set($g['ok'] ? 'success' : 'error', $g['ok'] ? 'Foto ditambahkan ke profilmu.' : (string) $g['error']);
        } elseif ($action === 'galeri_hapus') {
            galeri_hapus($pdo, (int) $talent['id'], (int) ($_POST['foto_id'] ?? 0));
            flash_set('success', 'Foto dihapus.');
        } else {
            galeri_jadikan_utama($pdo, $talent, (int) ($_POST['foto_id'] ?? 0));
            flash_set('success', 'Foto utama diganti.');
        }
        redirect('dashboard-talent.php#profil');
    }

    if ($action === 'update_profile') {
        $upload = handle_photo_upload('photo', $talent['photo_path']);
        if (!$upload['ok']) {
            $profileErrors[] = $upload['error'];
        } else {
            $result = update_talent_profile($pdo, (int) $talent['id'], $_POST, $upload['path']);
            if ($result['success']) {
                flash_set('success', 'Profil berhasil diperbarui.');
                redirect('dashboard-talent.php#profil');
            }
            $profileErrors = $result['errors'];
        }
    } elseif ($action === 'update_password') {
        $result = update_talent_password(
            $pdo,
            (int) $talent['id'],
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['new_password_confirm'] ?? ''
        );
        if ($result['success']) {
            flash_set('success', 'Password berhasil diubah.');
            redirect('dashboard-talent.php#profil');
        }
        $passwordErrors = $result['errors'];
    } elseif ($action === 'update_services') {
        /* Daftar layanan dan tarifnya disimpan sebagai satu kesatuan. Tarifnya
           diperiksa lebih dulu supaya kalau ada satu angka yang ditolak, daftar
           layanannya pun tidak jadi berubah. Kalau urutannya dibalik, talent
           bisa berakhir dengan layanan yang sudah terbuka tapi tarifnya belum
           tersimpan, dan customer memesan dengan harga yang salah. */
        $pilihan  = services_normalize($_POST['services'] ?? []);
        $ujiTarif = periksa_tarif_layanan($_POST['tarif'] ?? [], $pilihan);
        if ($ujiTarif['errors']) {
            $serviceErrors = $ujiTarif['errors'];
        } else {
            $result = update_talent_services($pdo, (int) $talent['id'], $pilihan);
            if ($result['success']) {
                $hasilTarif = simpan_tarif_layanan($pdo, (int) $talent['id'], $_POST['tarif'] ?? [], $result['services']);
                if ($hasilTarif['success']) {
                    $label = array_map(fn($c) => service_label($c, false), $result['services']);
                    flash_set('success', 'Layanan diperbarui: ' . implode(', ', $label) . '. Customer sekarang hanya bisa memesan layanan ini dari profilmu, dengan tarif yang kamu pasang di sini.');
                    redirect('dashboard-talent.php#layanan');
                }
                $serviceErrors = $hasilTarif['errors'];
            } else {
                $serviceErrors = $result['errors'];
            }
        }
    } elseif ($action === 'update_availability') {
        $result = update_talent_availability($pdo, (int) $talent['id'], $_POST);
        if ($result['success']) {
            flash_set('success', $result['jadwal'] ? 'Jadwal jam aktif disimpan.' : 'Jadwal dikosongkan. Profilmu tampil sebagai "jam fleksibel".');
            redirect('dashboard-talent.php#layanan');
        }
        $jadwalErrors = $result['errors'];
    } elseif (in_array($action, ['offline_daftar', 'update_offline', 'offline_keluar'], true)) {
        /* Offline date. Semua syaratnya, termasuk KTP terverifikasi, diperiksa
           ulang di includes/offline.php dari data terbaru di database, bukan
           dari tampilan. update_offline adalah formulir pengaturan (tarif dan
           jeda) untuk talent yang sudah terdaftar. */
        if ($action === 'offline_daftar') {
            $hasilOff = offline_daftar($pdo, (int) $talent['id'], $_POST['offline_rate_per_hour'] ?? '', $_POST['setuju'] ?? []);
        } elseif ($action === 'offline_keluar') {
            $hasilOff = offline_keluar($pdo, (int) $talent['id']);
        } else {
            $hasilOff = offline_atur($pdo, (int) $talent['id'], isset($_POST['offline_available']), $_POST['offline_rate_per_hour'] ?? '');
        }
        flash_set($hasilOff['ok'] ? 'success' : 'error', $hasilOff['pesan']);
        redirect('dashboard-talent.php#offline');
    } elseif ($action === 'toggle_active' || $action === 'setel_online') {
        /* Tiga pilihan: Online, Otomatis (ikut jam aktif), Offline.
           toggle_active dipertahankan untuk formulir lama yang mungkin
           masih terbuka di tab talent saat berkas ini dipasang. */
        $modeBaru = $action === 'toggle_active'
            ? ($talent['is_active'] ? 'offline' : 'online')
            : (string) ($_POST['mode'] ?? '');
        $hasilMode = online_setel($pdo, $talent, $modeBaru);
        flash_set($hasilMode['ok'] ? 'success' : 'error', $hasilMode['pesan']);
        redirect('dashboard-talent.php');
    } elseif ($action === 'booking_jawab') {
        /* Booking terjadwal (10 Des 2026): terima / tolak dalam 1 jam. */
        require_once __DIR__ . '/includes/booking.php';
        $aksiB = (string) ($_POST['aksi'] ?? '');
        $hb = booking_jawab($pdo, (int) ($_POST['order_id'] ?? 0), (int) $talent['id'], $aksiB, (string) ($_POST['alasan'] ?? ''));
        flash_set($hb['ok'] ? 'success' : 'error', $hb['ok']
            ? ($aksiB === 'terima' ? 'Booking diterima. Customer sudah diberi tahu.' : 'Booking ditolak. Uang customer otomatis kembali ke saldonya, nyawamu tidak berkurang.')
            : (string) $hb['error']);
        redirect('dashboard-talent.php#order');
    } elseif ($action === 'update_order_status') {
        $result = update_order_status(
            $pdo,
            (int) ($_POST['order_id'] ?? 0),
            (int) $talent['id'],
            $_POST['new_status'] ?? ''
        );
        if ($result['success']) {
            if (($_POST['new_status'] ?? '') === 'completed') {
                /* Talent perlu tahu customernya sudah diajak menilai atau
                   belum. Kalau belum, dia bisa mengingatkan sendiri lewat
                   chat, dan itu jauh lebih mungkin berhasil daripada admin
                   yang menyusul belakangan. */
                $aj = $result['ajakan'] ?? null;
                $pesanAj = ' Customer sekarang bisa memberi rating.';
                if (is_array($aj) && !empty($aj['ok'])) {
                    $pesanAj = ' Customer sudah kami emailkan ajakan untuk memberi rating.';
                } elseif (is_array($aj) && ($aj['lewat'] ?? '') === 'tamu') {
                    $pesanAj = ' Customer ini memesan tanpa akun jadi tidak punya email; kalau sempat, ingatkan lewat chat untuk memberi rating ya.';
                } elseif (is_array($aj)) {
                    $pesanAj = ' Emailnya belum berhasil terkirim, jadi kalau sempat ingatkan lewat chat untuk memberi rating ya.';
                }
                flash_set('success', 'Order ditandai selesai.' . $pesanAj);
            } else {
                $ny = $result['nyawa'] ?? null;
                if (is_array($ny) && !empty($ny['ditangguhkan'])) {
                    flash_set('error', 'Order dibatalkan dan nyawamu habis. Akunmu ditangguhkan: profilmu disembunyikan dan kamu belum bisa online sampai admin memulihkannya.');
                } elseif (is_array($ny) && !empty($ny['berkurang'])) {
                    flash_set('error', 'Order dibatalkan. Karena customer sudah membayar, nyawamu berkurang 1. Sisa ' . (int) $ny['nyawa'] . ' dari ' . NYAWA_MAKS . '. Admin akan mengalihkan order ini ke talent lain.');
                } else {
                    flash_set('success', 'Order dibatalkan.');
                }
            }
            redirect('dashboard-talent.php#order');
        }
        $orderErrors = $result['errors'];
    } elseif ($action === 'tarik_saldo') {
        $jumlah = (int) preg_replace('/[^0-9]/', '', (string) ($_POST['jumlah'] ?? '0'));
        $hasil = saldo_ajukan($pdo, $talent, $jumlah);
        if ($hasil['ok']) {
            flash_set('success', 'Pengajuan penarikan ' . format_rupiah($jumlah) . ' terkirim. Admin akan mengonfirmasi dan mentransfernya, biasanya dalam 1x24 jam kerja.');
        } else {
            flash_set('error', (string) $hasil['error']);
        }
        redirect('dashboard-talent.php#saldo');
    } elseif ($action === 'simpan_rekening') {
        $hasil = rekening_simpan(
            $pdo,
            (int) $talent['id'],
            (string) ($_POST['metode'] ?? ''),
            (string) ($_POST['nomor'] ?? ''),
            (string) ($_POST['atas_nama'] ?? ''),
            !empty($_POST['setuju'])
        );
        if ($hasil['ok']) {
            flash_set('success', 'Rekening pencairan tersimpan dan terkunci. Semua penarikan akan dikirim ke rekening ini.');
        } else {
            flash_set('error', (string) $hasil['error']);
        }
        redirect('dashboard-talent.php#saldo');
    } elseif ($action === 'batal_tarik') {
        $ok = saldo_batalkan($pdo, (int) $talent['id'], (int) ($_POST['penarikan_id'] ?? 0));
        flash_set($ok ? 'success' : 'error', $ok ? 'Pengajuan penarikan dibatalkan. Saldonya kembali tersedia.' : 'Pengajuan itu sudah diproses, tidak bisa dibatalkan lagi.');
        redirect('dashboard-talent.php#saldo');
    } elseif ($action === 'orders_seen') {
        // dipanggil lewat fetch() saat tab Order dibuka; tidak perlu redirect
        mark_talent_orders_seen($pdo, (int) $talent['id']);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }
    $talent = current_talent($pdo);
}

/* Mode Otomatis: samakan dulu status tampil dengan jam aktif, supaya yang
   dilihat talent di halaman ini sama dengan yang dilihat customer. */
online_sinkron_otomatis($pdo, true);
$talent = current_talent($pdo) ?: $talent;
$nyawaInfo = nyawa_status($pdo, (int) $talent['id']);
$modeOnline = online_mode($talent);

require_once __DIR__ . '/includes/booking.php';
try {
    booking_periksa_semua($pdo, 10);
} catch (Throwable $e) {
    error_log('[booking] periksa: ' . $e->getMessage());
}
/* Booking yang harus dijawab selalu paling atas (11 Des 2026). */
$orders = booking_urut_talent(get_talent_orders($pdo, (int) $talent['id']));
$bookingJawab = booking_perlu_jawab($pdo, (int) $talent['id']);
/* Order yang belum dibayar sengaja dipisah dari $orders, bukan digabung.
   Semua hitungan penghasilan, level, dan statistik di halaman ini memakai
   $orders, dan order yang belum tentu jadi tidak boleh ikut dihitung. */
$ordersMenunggu = get_talent_orders_menunggu($pdo, (int) $talent['id']);
$ratingStats = get_talent_rating_stats($pdo, (int) $talent['id']);
$stats = get_talent_dashboard_stats($pdo, (int) $talent['id'], $talent['orders_seen_at'] ?? null);
$bulanan = get_talent_monthly($pdo, (int) $talent['id'], 6);
$ulasan = get_talent_reviews($pdo, (int) $talent['id'], 10);
$layananAktif = talent_services($talent);

/* ── Tarif per layanan ────────────────────────────────────────
   $tarifKhusus berisi HANYA layanan yang tarifnya diatur sendiri. Yang tidak
   ada di sini ikut tarif profil, dan itu dipakai sebagai placeholder di form
   supaya talent tetap melihat angka yang berlaku sekarang.
   Kalau penyimpanan tadi gagal, yang tampil kembali adalah angka yang barusan
   diketik, bukan angka lama, supaya tidak perlu mengetik ulang. */
$tarifDasar  = (int) $talent['rate_per_hour'];
$tarifKhusus = tarif_talent($pdo, (int) $talent['id']);
if ($serviceErrors) {
    if (isset($_POST['services'])) {
        $pilihanUlang = services_normalize($_POST['services']);
        if ($pilihanUlang) { $layananAktif = $pilihanUlang; }
    }
    if (isset($_POST['tarif']) && is_array($_POST['tarif'])) {
        foreach ($_POST['tarif'] as $kodeUlang => $nilaiUlang) {
            $kodeUlang = (string) $kodeUlang;
            if (!service_valid($kodeUlang)) { continue; }
            $angkaUlang = preg_replace('/[^0-9]/', '', (string) $nilaiUlang);
            if ($angkaUlang === '' || (int) $angkaUlang === 0) {
                unset($tarifKhusus[$kodeUlang]);
            } else {
                $tarifKhusus[$kodeUlang] = (int) $angkaUlang;
            }
        }
    }
}

/* Data yang dipakai kotak hitungan di bawah tiap kolom tarif. Dikirim sekali
   sebagai JSON, bukan dihitung ulang di JS, supaya batas dan satuan yang
   dipakai di layar sama persis dengan yang dipakai server waktu menyimpan. */
$tarifInfo = [];
foreach (TC_LAYANAN as $kodeLay => $rincianLay) {
    [$batasBawah, $batasAtas] = tarif_batas($kodeLay);
    $tarifInfo[$kodeLay] = [
        'satuan'    => tarif_satuan($kodeLay),
        'menit'     => tarif_satuan_menit($kodeLay),
        'durasi'    => service_durations($kodeLay),
        'warisan'   => tarif_dari_per_jam($tarifDasar, $kodeLay),
        'min'       => $batasBawah,
        'max'       => $batasAtas,
        'pakaiSesi' => tarif_durasi_pakai_sesi($kodeLay),
    ];
}
$jadwal = availability_parse($talent['availability'] ?? null);
$jadwalRingkas = availability_summary($jadwal);
$sedangJamAktif = availability_is_now($jadwal);
$lengkap = talent_profile_completeness($talent);
$seenAt = $talent['orders_seen_at'] ?? null;
$maxPendapatan = max(1, max(array_map(fn($b) => $b['pendapatan'], $bulanan)));
/* Offline date: keadaan pendaftaran, rincian pencabutan kalau ada, dan
   penanda Baru di tab selama bulan pertama setelah pendaftaran dibuka. */
$offStatus = offline_status($talent);
$offCabut = $offStatus['kode'] === 'dicabut' ? offline_info_cabut($pdo, (int) $talent['id']) : null;
$offBaru = !$offStatus['terdaftar'] && !in_array($offStatus['kode'], ['dicabut', 'belum_disetujui'], true) && time() < strtotime('2026-11-01 00:00:00');
$offJudulKunci = [
    'belum_disetujui' => 'Terbuka setelah akunmu disetujui',
    'ktp_belum'       => 'Butuh KTP terverifikasi',
    'ktp_menunggu'    => 'KTP kamu sedang diperiksa',
    'ktp_ditolak'     => 'Verifikasi KTP belum berhasil',
    'dicabut'         => 'Akses rental pacar dinonaktifkan',
][$offStatus['kode']] ?? 'Belum bisa mendaftar';
$disetujui = (int) $talent['is_approved'] === 1;
$levelInfo = $disetujui ? level_talent($pdo, (int) $talent['id']) : null;
$levelAturan = level_aturan($pdo);
$tahunIni = (int) date('Y');
$waLink = app_setting($pdo, 'wa_group_link', '');
$waNama = app_setting($pdo, 'wa_group_name', 'TemanCerita Batch 1');
/* Batch 2 (daftar mulai 5 Okt 2026). Keputusan 6 Nov 2026: link grup hanya
   untuk yang sudah RESMI jadi talent. Talent Batch 2 yang belum disetujui
   tidak boleh melihat link apa pun, termasuk yang sudah lolos tes.
   Langkah grupnya diurus rekrut_langkah_batch2(), yang cuma menampilkan
   keterangan tanpa tombol.

   Jadi $waLink dikosongkan untuk mereka. Sebelumnya di sini diisi link grup
   walaupun kebetulan tidak dipakai di jalur Batch 2; variabel berisi link
   yang tidak boleh dilihat adalah kebocoran yang menunggu terjadi, begitu
   ada orang yang menambah satu baris yang memakainya. */
require_once __DIR__ . '/includes/angkatan.php';
require_once __DIR__ . '/includes/rekrut.php';
$waBatch2 = angkatan_dari_tanggal((string) ($talent['created_at'] ?? '')) === 'baru';
if ($waBatch2) {
    $waLink = '';
    $waNama = rekrut_nama_grup($pdo);
}
$tesBuka = tes_dibuka($pdo);
$tesSaya = tes_hasil_talent($pdo, (int) $talent['id']);
$tesBelumLolos = seleksi_ditolak($talent);
$tesPesan = seleksi_pesan_tolak((string) ($talent['tolak_tahap'] ?? 'tes'));
/* Talent Batch 2 yang sudah dinyatakan lolos tes oleh HRD tapi akunnya belum
   disetujui. Dia bukan "belum disetujui" dalam arti ada yang salah: dia sedang
   di antara tes dan interview. Kalau pesannya tidak dibedakan, dia baca
   "Akunmu belum disetujui" tepat setelah dapat kabar lolos. */
require_once __DIR__ . '/includes/rekrut.php';
$tesLolos = rekrut_boleh_pilih_jadwal($pdo, $talent);
$tesLolosSlot = $tesLolos ? rekrut_slot_talent($pdo, (int) $talent['id']) : null;
$maxBersih = max(1, max(array_map(fn($b) => $b['bersih'], $bulanan)));
$saldo = saldo_talent($pdo, (int) $talent['id']);
$riwayatTarik = saldo_riwayat($pdo, (int) $talent['id'], 20);
$rekening = rekening_talent($pdo, (int) $talent['id']);
$waGantiRekening = 'https://wa.me/' . CS_WHATSAPP . '?text=' . rawurlencode('Halo admin, aku ' . $talent['name'] . ' (ID talent ' . (int) $talent['id'] . ') mau ganti rekening pencairan. Alasannya: ');

/* ── Bagikan profil ────────────────────────────────────────────
   Semua yang dibutuhkan tombol bagikan dikirim sekali sebagai JSON ke
   assets/js/bagikan-profil.js. Tiap platform punya tautan UTM sendiri. */
$profilPublik = talent_profil_publik($pdo, (int) $talent['id']) !== null;
$namaDepanBagi = explode(' ', trim((string) $talent['name']))[0] ?: (string) $talent['name'];
$mulaiBagi = tarif_mulai(tarif_talent($pdo, (int) $talent['id']), (int) $talent['rate_per_hour'], $layananAktif);
$bagi = [
    'nama'    => $namaDepanBagi,
    'umur'    => (int) $talent['age'],
    'slug'    => talent_slug((string) $talent['name']),
    'inisial' => initials((string) $talent['name']),
    'foto'    => $talent['photo_path'] ? '/' . ltrim((string) $talent['photo_path'], '/') : '',
    'layanan' => implode(' · ', array_slice(array_map(static fn ($k) => service_label($k, false), $layananAktif), 0, 3)),
    'tarif'   => 'Tarif ' . ($mulaiBagi['beda'] ? 'mulai ' : '') . $mulaiBagi['teks'],
    'alamat'  => (string) preg_replace('#^https?://#', '', talent_url_profil($talent)),
    'judul'   => $namaDepanBagi . ' di TemanCerita',
    'url'     => [
        'bio'       => talent_url_profil($talent, 'bio'),
        'instagram' => talent_url_profil($talent, 'instagram'),
        'tiktok'    => talent_url_profil($talent, 'tiktok'),
        'x'         => talent_url_profil($talent, 'x'),
        'lainnya'   => talent_url_profil($talent, 'lainnya'),
    ],
    'teks'    => [
        'instagram' => talent_teks_bagikan($talent, 'instagram'),
        'tiktok'    => talent_teks_bagikan($talent, 'tiktok'),
        'lainnya'   => talent_teks_bagikan($talent, 'lainnya'),
        'x_pendek'  => 'Butuh teman ngobrol, curhat, atau sleep call? Ngobrol bareng aku di TemanCerita.',
    ],
];


/* Daftar hal yang masih perlu dilakukan talent, urut dari yang paling penting. */
$langkah = [];
/* Talent yang sudah diterima tidak lagi melihat apa pun soal tes seleksi.
   Prosesnya sudah selesai untuk mereka, dan langkah yang tidak bisa
   dikerjakan lagi cuma bikin dashboard terasa belum beres. */
if ($disetujui) {
    /* Satu sumber untuk link grup. Sebelumnya link grup talent aktif cuma
       ada di konstanta GRUP_TALENT_AKTIF di config.php, jadi ada dua tempat
       yang menyimpan link grup: konstanta itu dan app_settings yang diatur
       dari halaman Blast WhatsApp. Dua tempat berarti suatu saat yang satu
       diganti dan yang lain tidak, lalu sebagian talent diundang ke grup
       yang sudah mati.

       Sekarang yang menang app_settings, dan konstantanya tinggal jadi
       cadangan kalau pengaturannya belum diisi. Jadi mengganti link di
       Blast WhatsApp mengganti link di semua tempat sekaligus: dashboard
       talent aktif, dashboard Batch 2 yang lolos, email undangan interview,
       dan email penerimaan. */
    $grupAktif = trim((string) app_setting($pdo, 'wa_group_link', ''));
    $grupAktifNama = (string) app_setting($pdo, 'wa_group_name', '');
    if ($grupAktif === '' && defined('GRUP_TALENT_AKTIF')) {
        $grupAktif = (string) GRUP_TALENT_AKTIF;
        $grupAktifNama = defined('GRUP_TALENT_AKTIF_NAMA') ? (string) GRUP_TALENT_AKTIF_NAMA : '';
    }
    if ($grupAktif !== '') {
        $langkah[] = [
            'ikon'    => 'chat',
            'judul'   => 'Gabung grup ' . ($grupAktifNama !== '' ? $grupAktifNama : 'talent aktif'),
            'ket'     => 'Tempat semua pengumuman dan koordinasi talent yang sudah aktif. Baca tata tertibnya di deskripsi grup ya.',
            'aksi'    => 'Gabung',
            'url'     => $grupAktif,
            'luar'    => true,
            'selesai' => false,
            /* Hijau supaya jelas beda dari tombol putih yang dipakai di mana-
               mana, termasuk tombol grup pendaftar yang lama. Talent yang
               sudah pernah dikasih link grup perlu langsung tahu ini link
               yang lain, bukan link yang sama dikirim ulang. */
            'hijau'   => true,
            'baru'    => 'Grup baru',
        ];
    }
} else {
    /* Pendaftar Batch 2 punya alur sendiri (includes/rekrut.php): tes 30 soal
       yang selalu terbuka, lalu link grup Batch 2 dan pilih jadwal interview
       setelah HRD menyatakan lolos. */
    if ($waBatch2) {
        require_once __DIR__ . '/includes/rekrut.php';
        foreach (rekrut_langkah_batch2($pdo, $talent) as $lb) {
            $langkah[] = $lb;
        }
    }
    /* Angkatan 1 yang belum disetujui masih melihat grup pendaftar dan
       langkah tesnya, persis seperti sebelumnya. */
    if (!$waBatch2 && $waLink !== '') {
        $langkah[] = ['ikon' => 'chat', 'judul' => 'Gabung grup ' . $waNama, 'ket' => 'Jadwal wawancara dan semua pengumuman dibagikan di sana.', 'aksi' => 'Gabung', 'url' => $waLink, 'luar' => true, 'selesai' => false];
    }
    if (!$waBatch2 && $tesBuka) {
        if (!$tesSaya) {
            $langkah[] = ['ikon' => 'tes', 'judul' => 'Kerjakan tes seleksi', 'ket' => TES_DURASI_MENIT . ' menit, ' . tes_jumlah_soal() . ' soal, satu kali kesempatan. Kerjakan sekali duduk.', 'aksi' => 'Kerjakan', 'url' => 'tes-talent.php', 'luar' => false, 'selesai' => false];
        } elseif ($tesSaya['status'] === 'berjalan') {
            $langkah[] = ['ikon' => 'tes', 'judul' => 'Tes kamu masih berjalan', 'ket' => 'Sisa waktu sekitar ' . max(1, (int) ceil(tes_sisa_detik(tes_baca($tesSaya)) / 60)) . ' menit.', 'aksi' => 'Lanjutkan', 'url' => 'tes-talent.php', 'luar' => false, 'selesai' => false];
        } elseif ($tesBelumLolos) {
            $langkah[] = ['ikon' => 'tes', 'judul' => 'Seleksi sudah diputuskan', 'ket' => 'Hasilnya ada di kotak di atas.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
        } else {
            $langkah[] = ['ikon' => 'tes', 'judul' => 'Tes seleksi sudah dikumpulkan', 'ket' => 'Terkumpul ' . date('j M Y H:i', strtotime((string) $tesSaya['selesai_pada'])) . '. Hasilnya diumumkan lewat grup.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
        }
    }
}
if ($lengkap['persen'] < 100) {
    $langkah[] = ['ikon' => 'profil', 'judul' => 'Lengkapi profil (' . $lengkap['persen'] . '%)', 'ket' => 'Masih kurang: ' . implode(', ', $lengkap['kurang']) . '.', 'aksi' => 'Lengkapi', 'url' => '#profil', 'luar' => false, 'selesai' => false];
} else {
    $langkah[] = ['ikon' => 'profil', 'judul' => 'Profil sudah lengkap', 'ket' => 'Customer lebih sering memilih profil yang lengkap.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
}
/* Offline date dibuka 30 Sep 2026. Talent yang sudah memenuhi syarat diberi
   langkah untuk mendaftar, yang sudah terdaftar melihatnya selesai. Yang KTP-nya
   belum terverifikasi tidak diberi langkah tambahan supaya daftarnya tidak
   terasa menagih; penjelasan lengkapnya ada di tab Rental Pacar. */
if ($offStatus['boleh_daftar']) {
    $langkah[] = ['ikon' => 'bintang', 'judul' => 'Daftar rental pacar', 'baru' => 'Baru', 'ket' => 'Pendaftarannya sudah dibuka dan KTP kamu sudah terverifikasi. Tinggal atur tarif dan setujui aturannya.', 'aksi' => 'Daftar', 'url' => '#offline', 'luar' => false, 'selesai' => false];
} elseif ($offStatus['terdaftar']) {
    $langkah[] = ['ikon' => 'bintang', 'judul' => 'Terdaftar rental pacar', 'ket' => $offStatus['aktif'] ? 'Profilmu tampil di halaman Rental Pacar.' : 'Pesanan offline sedang kamu jeda.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
}
$adaLangkahTerbuka = count(array_filter($langkah, fn($l) => !$l['selesai'])) > 0;


$page_title = 'Dashboard Talent | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>
<style>
/* ── Dasar dashboard ───────────────────────────────────────── */
.dt{--kartu:#FFFFFF;--kartu2:#FFFFFF;--garis:#E3E9F7;--redup:#66728F;--teks2:#45526E;--hijau:#7FB0FF;--kuning:#F5A524;--ungu:#9B7DFF;--merah:#FF6B6B;}
.dt .container{max-width:1120px;}
.dt-atas{background:linear-gradient(180deg,#FFFFFF 0%,#FFFFFF 100%);border-bottom:1px solid var(--garis);padding:44px 0 26px;}
.dt-atas .container{display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;}
.dt-identitas{display:flex;align-items:center;gap:16px;min-width:0;}
.dt-ava{width:74px;height:74px;border-radius:22px;overflow:hidden;flex:0 0 74px;display:flex;align-items:center;justify-content:center;font-family:'DM Serif Display',serif;font-size:26px;color:#0E1A3D;box-shadow:0 8px 24px rgba(23, 43, 99, 0.07);}
.dt-ava img{width:100%;height:100%;object-fit:cover;}
.dt-nama{font-family:'DM Serif Display',serif;font-size:26px;color:#0E1A3D;margin:0 0 6px;line-height:1.1;}
.dt-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center;}
.chip{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;border:1px solid var(--garis);color:var(--teks2);background:rgba(47, 98, 232, 0.036);}
.chip i{width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block;}
.chip svg{width:13px;height:13px;flex:0 0 13px;}
.dt-tombol svg{width:15px;height:15px;}
.chip.hijau{color:#45526E;border-color:rgba(107,149,255,.40);background:rgba(107,149,255,.14);}
.chip.kuning{color:#A66A00;border-color:rgba(245,165,36,.45);background:rgba(245,165,36,.12);}
.chip.redup{color:var(--redup);}
.dt-kanan{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
.dt-online{display:flex;align-items:center;gap:10px;background:var(--kartu);border:1px solid var(--garis);border-radius:999px;padding:6px 8px 6px 14px;}
.dt-mode{display:flex;align-items:center;gap:10px;background:#FFFFFF;border-radius:999px;padding:5px 5px 5px 16px;box-shadow:0 8px 20px -8px rgba(10,30,110,.55);}
.dt-mode-judul{font-size:13px;font-weight:700;color:#0E1A3D;white-space:nowrap;}
.dt-mode-pilih{display:flex;gap:2px;background:#EEF3FF;border-radius:999px;padding:3px;}
.dt-mode-pilih button{font-family:inherit;font-size:12.5px;font-weight:700;color:#45526E;background:transparent;border:0;border-radius:999px;padding:8px 13px;cursor:pointer;white-space:nowrap;transition:background .15s,color .15s;}
.dt-mode-pilih button:hover{color:#2152D0;}
.dt-mode-pilih button.aktif{background:#2152D0;color:#FFFFFF;box-shadow:0 4px 10px -4px rgba(33,82,208,.8);}
.dt-mode-pilih button[value=offline].aktif{background:#66728F;box-shadow:none;}
.dt-mode-pilih button:focus-visible{outline:2px solid #2152D0;outline-offset:2px;}
.dt-tangguh{background:#FFF4E0 !important;border-color:#F0C98A !important;padding:10px 18px !important;}
.dt-tangguh b{color:#8A4B00 !important;}.dt-tangguh small{color:#9A5B00 !important;}
.nyawa-hati{display:inline-flex;gap:2px;vertical-align:-3px;margin-right:5px;}
.nyawa-hati svg.isi{fill:#FF5C7A;}
.nyawa-hati svg.kosong{fill:none;stroke:currentColor;stroke-width:1.8;opacity:.55;}
.kartu-nyawa{margin-bottom:16px;border-left:4px solid #FF5C7A !important;}
.kartu-nyawa.habis{background:#FFF1F3 !important;}
.kartu-nyawa .kn-atas{display:flex;align-items:center;gap:6px;font-size:15.5px;color:#0E1A3D;margin-bottom:6px;}
.kartu-nyawa .nyawa-hati svg{width:20px;height:20px;}
.kartu-nyawa p{margin:0;font-size:13.5px;line-height:1.65;color:#45526E;}
@media(max-width:560px){.dt-mode{width:100%;justify-content:space-between;padding-left:14px;}.dt-mode-pilih button{padding:8px 10px;}}
.dt-online b{font-size:13px;color:#0E1A3D;font-weight:600;}
.dt-online small{display:block;font-size:11px;color:var(--redup);font-weight:400;}
.dt-tombol{display:inline-flex;align-items:center;gap:7px;font-size:13px;font-weight:600;padding:9px 15px;border-radius:999px;border:1px solid var(--garis);color:#0E1A3D;background:transparent;text-decoration:none;cursor:pointer;font-family:inherit;white-space:nowrap;}
.dt-tombol:hover{background:rgba(47, 98, 232, 0.054);}
.dt-tombol.utama{background:#FFF;color:#0F2D8A;border-color:#FFF;}
.dt-tombol.utama:hover{background:#EEF3FF;}
.dt-tombol.kecil{padding:7px 12px;font-size:12.5px;}
/* Hijau khusus untuk link grup yang baru. Isi tombolnya terang dan
   tulisannya gelap, pola yang sama dengan tombol utama, jadi masih satu
   bahasa dengan tampilan dashboard, cuma beda warna. */
.dt-tombol.hijau{background:#FF6F91;color:#06361C;border-color:#FF6F91;}
.dt-tombol.hijau:hover{background:#FF6F91;border-color:#FF6F91;}
.langkah-baru{display:inline-block;margin-left:8px;padding:2px 8px;border-radius:999px;background:rgba(255, 111, 145, 0.16);color:#E0476A;font-size:10px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;vertical-align:2px;}
.dt-body{padding:22px 0 70px;}
.dt-body .alert{margin-bottom:16px;}
/* Kabar lolos tes. Sengaja hijau, bukan merah seperti alert-error, karena ini
   kabar baik. Teksnya terang supaya kontrasnya tetap di atas 4,5:1 di atas
   latar biru gelap dashboard. */
.dt-body .alert-lolos{background:rgba(255, 111, 145, 0.13);border:1px solid rgba(255, 111, 145, 0.4);color:#45526E;line-height:1.6;}
.dt-body .alert-lolos b{color:#E0476A;}

/* ── Kartu umum ────────────────────────────────────────────── */
.kartu{background:var(--kartu);border:1px solid var(--garis);border-radius:18px;padding:20px 22px;}
.kartu h3{font-family:'DM Serif Display',serif;font-size:19px;color:#0E1A3D;margin:0 0 4px;}
.kartu .ket{font-size:13.5px;color:var(--redup);margin:0 0 14px;line-height:1.6;}
.kartu .ket a{color:#2F62E8;}
.grid2{display:grid;gap:16px;grid-template-columns:repeat(2,minmax(0,1fr));}
.grid2 > .lebar{grid-column:1 / -1;}
@media(max-width:820px){.grid2{grid-template-columns:minmax(0,1fr);}}

/* ── Langkah berikutnya ────────────────────────────────────── */
.tes-belum{margin-bottom:16px;padding:22px 24px;border-color:rgba(255,107,107,.45);background:linear-gradient(160deg,rgba(255,107,107,.10),rgba(255,107,107,.03));}
.tes-belum h3{margin:0 0 8px;color:#0E1A3D;font-size:19px;}
.tes-belum p{margin:0 0 8px;color:var(--teks2);font-size:14px;line-height:1.65;}
.tes-belum p:last-child{margin-bottom:0;color:var(--redup);}
.identitas{margin-bottom:16px;padding:20px 22px;}
.identitas-kepala h3{margin:0 0 6px;font-size:16.5px;color:#0E1A3D;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.identitas .ket{margin:0;font-size:13.5px;color:var(--redup);line-height:1.65;}
.identitas-form{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:14px;}
.identitas-berkas input{color:var(--teks2);font-size:13px;max-width:260px;}
.identitas-aturan{margin:12px 0 0;padding-left:18px;color:var(--redup);font-size:13px;line-height:1.8;}
.identitas-privasi{margin:12px 0 0;font-size:12.5px;color:var(--redup);line-height:1.7;}
.identitas-tolak{margin-top:12px;background:rgba(255,107,107,.12);border:1px solid rgba(255,107,107,.45);border-radius:10px;padding:11px 14px;color:#D63A54;font-size:13.5px;line-height:1.6;}
.identitas-kunci{margin-top:14px;display:flex;gap:12px;align-items:flex-start;background:rgba(47, 98, 232, 0.045);border:1px dashed var(--garis);border-radius:12px;padding:14px 16px;}
.identitas-kunci svg{width:22px;height:22px;flex:0 0 22px;color:var(--redup);margin-top:2px;}
.identitas-kunci b{display:block;color:var(--teks2);font-size:14px;margin-bottom:4px;}
.identitas-kunci p{margin:0;color:var(--redup);font-size:13px;line-height:1.65;}
.identitas-tunggu{margin-top:12px;background:rgba(245,165,36,.12);border:1px solid rgba(245,165,36,.45);border-radius:10px;padding:11px 14px;color:#A66A00;font-size:13.5px;}
.off-kepala{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:6px;}
.off-kepala h3{margin:0;}
.off-form .form-group{margin-bottom:14px;}
.off-form input[type=text]{max-width:260px;}
.off-form .form-note{text-align:left;margin-top:6px;}
.off-aturan{border:1px solid var(--garis);border-radius:14px;padding:10px 14px 2px;margin:0 0 16px;min-width:0;}
.off-aturan legend{padding:0 6px;font-size:12.5px;font-weight:700;color:var(--teks2);}
.off-cek{display:flex;gap:10px;align-items:flex-start;margin:0 0 10px;cursor:pointer;font-size:13.5px;line-height:1.55;color:#0E1A3D;}
.off-cek input{width:18px;height:18px;flex:0 0 18px;margin:2px 0 0;accent-color:#8FB6FF;}
.off-sakelar{font-weight:600;color:#0E1A3D;margin-bottom:14px;}
.off-info{margin:0 0 14px;padding:11px 14px;border-radius:12px;background:rgba(143,182,255,.1);border:1px solid rgba(143,182,255,.3);color:#0E1A3D;font-size:13.5px;line-height:1.6;}
.off-info a{color:#2F62E8;}
.off-rincian{margin-top:14px;border-top:1px solid var(--garis);padding-top:12px;font-size:13.5px;color:var(--redup);}
.off-rincian summary{cursor:pointer;color:var(--teks2);font-weight:600;}
.off-rincian ul{margin:10px 0 0;padding-left:18px;line-height:1.7;}
.off-rincian p{margin:10px 0;line-height:1.6;}
.off-kunci{display:flex;gap:12px;align-items:flex-start;background:rgba(47, 98, 232, 0.045);border:1px dashed var(--garis);border-radius:14px;padding:14px 16px;}
.off-kunci svg{width:22px;height:22px;flex:0 0 22px;color:var(--redup);margin-top:2px;}
.off-kunci b{display:block;color:var(--teks2);font-size:14px;margin-bottom:4px;}
.off-kunci p{margin:0;color:var(--redup);font-size:13px;line-height:1.65;}
.off-aksi{margin-top:12px;}
.off-tahap{list-style:none;counter-reset:tahap;margin:16px 0 0;padding:0;display:grid;gap:8px;}
.off-tahap li{counter-increment:tahap;display:flex;align-items:center;gap:10px;font-size:13.5px;color:var(--redup);}
.off-tahap li::before{content:counter(tahap);width:24px;height:24px;flex:0 0 24px;border-radius:50%;display:grid;place-items:center;font-size:12px;font-weight:700;border:1px solid var(--garis);color:var(--teks2);}
.off-tahap li.selesai{color:#45526E;}
.off-tahap li.selesai::before{content:'\2713';background:rgba(107,149,255,.18);border-color:rgba(107,149,255,.5);color:#45526E;}
.off-tahap li.sekarang{color:#0E1A3D;font-weight:600;}
.off-tahap li.sekarang::before{border-color:#8FB6FF;color:#0E1A3D;}
.langkah{margin-bottom:16px;padding:6px 22px;}
.langkah-judul{display:flex;align-items:center;justify-content:space-between;padding:12px 0 6px;}
.langkah-judul h3{margin:0;}
.langkah-judul span{font-size:12.5px;color:var(--redup);}
.langkah-baris{display:flex;align-items:center;gap:14px;padding:13px 0;border-top:1px solid var(--garis);}
.langkah-ikon{width:40px;height:40px;border-radius:12px;flex:0 0 40px;display:flex;align-items:center;justify-content:center;background:rgba(47, 98, 232, 0.054);}
.langkah-ikon svg{width:20px;height:20px;}
.langkah-baris.selesai .langkah-ikon{background:rgba(107,149,255,.14);}
.langkah-baris.mendesak .langkah-ikon{background:rgba(245,165,36,.16);}
.langkah-isi{flex:1;min-width:0;}
.langkah-isi b{display:block;color:#0E1A3D;font-size:14.5px;font-weight:600;margin-bottom:2px;}
.langkah-isi p{margin:0;font-size:13px;color:var(--redup);line-height:1.55;}
.langkah-baris.selesai .langkah-isi b{color:var(--teks2);text-decoration:line-through;text-decoration-color:rgba(14, 26, 61, 0.35);}
@media(max-width:560px){.langkah-baris{flex-wrap:wrap;}.langkah-isi{flex-basis:calc(100% - 54px);}.langkah-baris .dt-tombol{margin-left:54px;}}

/* ── Statistik ─────────────────────────────────────────────── */
.stat{display:grid;gap:12px;grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:16px;}
.stat-kotak{background:var(--kartu);border:1px solid var(--garis);border-radius:16px;padding:16px 18px;min-width:0;}
.stat-kotak small{display:block;font-size:11.5px;letter-spacing:.4px;text-transform:uppercase;color:var(--redup);font-weight:600;margin-bottom:6px;}
.stat-kotak b{display:flex;align-items:baseline;gap:8px;font-size:26px;color:#0E1A3D;line-height:1.1;font-weight:700;}
.stat-kotak b.uang{font-size:20px;}
.stat-kotak span{display:block;font-size:12.5px;color:var(--teks2);margin-top:5px;}
.pil{display:inline-block;background:var(--kuning);color:#3A2600;font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;vertical-align:middle;}
@media(max-width:820px){.stat{grid-template-columns:repeat(2,minmax(0,1fr));}}

.stat-tautan{text-decoration:none;display:block;transition:border-color .15s;}
.stat-tautan:hover{border-color:#8FB6FF;}
.saldo-ringkas{display:grid;gap:10px;grid-template-columns:repeat(3,minmax(0,1fr));margin:6px 0 16px;}
.saldo-ringkas div{background:rgba(47, 98, 232, 0.048);border:1px solid var(--garis);border-radius:12px;padding:12px 14px;}
.saldo-ringkas small{display:block;font-size:11.5px;color:var(--redup);text-transform:uppercase;letter-spacing:.3px;margin-bottom:4px;}
.saldo-ringkas b{display:block;font-size:17px;color:#0E1A3D;}
.saldo-besar{font-size:34px;font-weight:800;color:#0E1A3D;line-height:1;margin:4px 0 2px;}
.saldo-rincian{border:1px solid var(--garis);border-radius:12px;padding:6px 14px;margin:0 0 16px;font-size:13.5px;}
.saldo-rincian div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;}
.saldo-rincian div + div{border-top:1px solid var(--garis);}
.saldo-rincian span{color:var(--redup);}
.saldo-rincian b{color:#0E1A3D;font-weight:600;white-space:nowrap;}
.saldo-rincian .jumlah b{font-weight:800;}
.tarik-status{border:1px solid rgba(245,165,36,.45);background:rgba(245,165,36,.1);border-radius:14px;padding:14px 16px;margin-bottom:14px;}
.tarik-status b{color:#A66A00;display:block;margin-bottom:4px;}
.tarik-status p{margin:0;font-size:13.5px;color:var(--teks2);line-height:1.6;}
/* ── Rekening pencairan ─────────────────────────────────────── */
.rek-kotak{border:1px dashed rgba(143,182,255,.5);background:rgba(143,182,255,.06);border-radius:14px;padding:16px;margin:0 0 16px;}
.rek-kotak.terkunci{border-style:solid;border-color:var(--garis);background:rgba(47, 98, 232, 0.048);}
.rek-kepala{display:flex;align-items:center;gap:12px;margin-bottom:12px;}
.rek-kepala b{display:block;color:#0E1A3D;font-size:14.5px;}
.rek-kepala small{display:block;color:var(--redup);font-size:12px;margin-top:2px;}
.rek-ikon{width:36px;height:36px;flex:0 0 36px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:rgba(143,182,255,.14);color:#45526E;}
.rek-kotak.terkunci .rek-ikon{background:rgba(255,217,144,.14);color:#A66A00;}
.rek-ikon svg{width:18px;height:18px;}
.rek-isi{display:grid;gap:10px;grid-template-columns:1fr 1.4fr 1.4fr;}
.rek-isi div{min-width:0;}
.rek-isi small{display:block;font-size:11.5px;color:var(--redup);text-transform:uppercase;letter-spacing:.3px;margin-bottom:3px;}
.rek-isi b{display:block;color:#0E1A3D;font-size:15px;overflow-wrap:anywhere;}
.rek-nomor{font-variant-numeric:tabular-nums;letter-spacing:.4px;}
.rek-setuju{display:flex;gap:10px;align-items:flex-start;font-size:13px;color:var(--teks2);line-height:1.55;margin:4px 0 14px;cursor:pointer;}
.rek-setuju input{margin-top:3px;width:17px;height:17px;flex:0 0 17px;accent-color:#4A7FD8;}
.rek-tujuan{font-size:13.5px;color:var(--teks2);margin:0 0 12px;padding:10px 12px;border-radius:10px;background:rgba(47, 98, 232, 0.048);border:1px solid var(--garis);}
.rek-tujuan b{color:#0E1A3D;}
.rek-kotak .form-note{text-align:left;}
/* ── Bagikan profil ─────────────────────────────────────────── */
.bagi-tautan{display:flex;gap:8px;margin:4px 0 14px;}
.bagi-tautan input{flex:1;min-width:0;padding:10px 12px;border-radius:10px;border:1px solid var(--garis);background:rgba(47, 98, 232, 0.06) !important;color:#0E1A3D;font-size:13.5px;font-family:inherit;}
.bagi-tombol{display:grid;gap:10px;grid-template-columns:repeat(4,minmax(0,1fr));}
.bagi-btn{display:flex;flex-direction:column;align-items:flex-start;gap:3px;text-align:left;padding:13px 14px;border-radius:14px;border:1px solid var(--garis);background:rgba(47, 98, 232, 0.036);color:#0E1A3D;cursor:pointer;font-family:inherit;transition:border-color .15s,background .15s,transform .15s;}
.bagi-btn:hover{border-color:#8FB6FF;background:rgba(143,182,255,.08);transform:translateY(-1px);}
.bagi-btn:disabled{opacity:.6;cursor:wait;transform:none;}
.bagi-btn b{font-size:14.5px;}
.bagi-btn small{font-size:12px;color:var(--redup);}
.bagi-ig{box-shadow:inset 3px 0 0 #C58BFF;}
.bagi-tt{box-shadow:inset 3px 0 0 #FF6B9A;}
.bagi-x{box-shadow:inset 3px 0 0 #E3ECFF;}
.bagi-lain{box-shadow:inset 3px 0 0 #8FB6FF;}
.bagi-pesan{margin:12px 0 0;padding:10px 12px;border-radius:10px;background:rgba(143,182,255,.1);border:1px solid rgba(143,182,255,.3);color:#0E1A3D;font-size:13.5px;line-height:1.55;}
.bagi-bawah{display:flex;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-top:12px;}
.bagi-pratinjau{width:120px;border-radius:12px;border:1px solid var(--garis);box-shadow:0 10px 24px -12px rgba(23, 43, 99, 0.168);}
.bagi-lihat{font-size:13.5px;color:#2F62E8;text-decoration:none;}
.bagi-lihat:hover{color:#0E1A3D;}
@media(max-width:720px){.bagi-tombol{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:640px){.rek-isi{grid-template-columns:1fr;}}
.riwayat-baris{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid var(--garis);font-size:13.5px;flex-wrap:wrap;}
.riwayat-baris:first-child{border-top:none;}
.riwayat-baris b{color:#0E1A3D;}
.riwayat-baris small{display:block;color:var(--redup);font-size:12px;margin-top:2px;}
.dt select{width:100%;padding:11px 12px;border-radius:10px;border:1px solid #D5DCEA;font-size:14px;font-family:inherit;background:#fff;color:#111827;}
@media(max-width:640px){.saldo-ringkas{grid-template-columns:1fr;}}
/* ── Kartu level ───────────────────────────────────────────── */
.level{margin-bottom:18px;position:relative;overflow:hidden;background:linear-gradient(135deg,#FFFFFF 0%,#FFFFFF 60%,#FFFFFF 100%);}
.level-atas{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;}
.level-label{font-size:11.5px;letter-spacing:.5px;text-transform:uppercase;color:var(--redup);font-weight:600;margin-bottom:6px;}
.level-nama{display:flex;align-items:center;gap:10px;font-family:'DM Serif Display',serif;font-size:28px;color:#0E1A3D;line-height:1;}
.level-nama i{width:14px;height:14px;border-radius:50%;display:inline-block;box-shadow:0 0 0 4px rgba(255,255,255,.08);}
.level-bagi{text-align:right;}
.level-bagi b{display:block;font-size:30px;color:#0E1A3D;font-weight:800;line-height:1;}
.level-bagi b em{font-style:normal;color:var(--redup);font-weight:600;font-size:18px;}
.level-bagi span{font-size:12px;color:var(--redup);}
.level-bar{height:12px;background:rgba(47, 98, 232, 0.06);border-radius:999px;overflow:hidden;margin:18px 0 10px;border:1px solid rgba(30, 60, 140, 0.072);}
.level-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#4A7FD8,#8FB6FF);transition:width .5s;}
.level-baris{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:13.5px;color:var(--teks2);}
.level-baris b{color:#0E1A3D;}
.syarat{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;}
.syarat span{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;padding:5px 11px;border-radius:999px;border:1px solid var(--garis);color:var(--teks2);}
.syarat span.ok{border-color:rgba(107,149,255,.40);color:#45526E;background:rgba(255, 111, 145, 0.1);}
.syarat span.belum{border-color:rgba(245,165,36,.45);color:#A66A00;background:rgba(245,165,36,.1);}
.tangga{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:18px;}
.tangga div{border:1px solid var(--garis);border-radius:12px;padding:10px 12px;background:rgba(47, 98, 232, 0.042);min-width:0;}
.tangga div.aktif{border-color:#8FB6FF;background:rgba(143,182,255,.12);}
.tangga div.lewat{opacity:.75;}
.tangga small{display:block;font-size:11px;color:var(--redup);text-transform:uppercase;letter-spacing:.3px;}
.tangga b{display:block;font-size:17px;color:#0E1A3D;margin:2px 0;}
.tangga span{display:block;font-size:11.5px;color:var(--teks2);}
.level-catatan{font-size:12px;color:var(--redup);margin:14px 0 0;line-height:1.6;}
.level.terkunci .level-nama,.level.terkunci .tangga,.level.terkunci .level-bar{filter:grayscale(.4);opacity:.55;}
.kunci{display:flex;align-items:center;gap:12px;background:rgba(47, 98, 232, 0.06);border:1px dashed rgba(30, 60, 140, 0.14);border-radius:14px;padding:14px 16px;margin-top:16px;}
.kunci svg{width:22px;height:22px;flex:0 0 22px;}
.kunci b{display:block;color:#0E1A3D;font-size:14px;margin-bottom:2px;}
.kunci p{margin:0;font-size:13px;color:var(--teks2);line-height:1.55;}
@media(max-width:640px){.tangga{grid-template-columns:repeat(2,minmax(0,1fr));}.level-bagi{text-align:left;}}

/* ── Tab ───────────────────────────────────────────────────── */
.dt-tab{position:sticky;top:64px;z-index:5;background:linear-gradient(180deg,#FFFFFF 80%,rgba(255, 255, 255, 0));padding:6px 0 12px;margin-bottom:6px;}
.dt-tab-isi{display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;background:var(--kartu);border:1px solid var(--garis);border-radius:999px;padding:5px;}
.dt-tab-isi::-webkit-scrollbar{display:none;}
.dt-tab-isi button{flex:0 0 auto;font-family:inherit;font-size:13.5px;font-weight:600;padding:9px 16px;border-radius:999px;border:none;background:transparent;color:var(--teks2);cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px;}
.dt-tab-isi button.aktif{background:#FFF;color:#0F2D8A;}
.dt-tab-isi button:hover:not(.aktif){background:rgba(47, 98, 232, 0.054);color:#0E1A3D;}
.dt-pane{display:none;}
.dt-pane.aktif{display:block;animation:dtMuncul .18s ease-out;}
@keyframes dtMuncul{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:none}}

/* ── Beranda ───────────────────────────────────────────────── */
.grafik{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;align-items:end;height:150px;margin-top:6px;}
.grafik .batang{display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;gap:6px;}
.grafik .batang i{display:block;width:100%;max-width:46px;background:linear-gradient(180deg,#8FB6FF,#4A7FD8);border-radius:8px 8px 4px 4px;min-height:4px;}
.grafik .batang b{font-size:11px;color:#0E1A3D;font-weight:600;}
.grafik .batang span{font-size:11px;color:var(--redup);}
.pratinjau{border:1px dashed #4A7FD8;border-radius:16px;padding:16px;}
.pratinjau .p-atas{display:flex;gap:12px;align-items:center;}
.pratinjau .p-ava{width:56px;height:56px;border-radius:14px;overflow:hidden;display:flex;align-items:center;justify-content:center;color:#0E1A3D;font-weight:700;flex:0 0 56px;}
.pratinjau .p-ava img{width:100%;height:100%;object-fit:cover;}
.pratinjau h4{margin:0;font-size:16px;color:#0E1A3D;}
.pratinjau small{color:var(--redup);font-size:12.5px;}
.layanan-ringkas{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 4px;}
.layanan-chip{display:inline-flex;align-items:center;gap:6px;background:#EEF3FF;border:1px solid #4A7FD8;color:#0E1A3D;font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;}
.ulasan-item{padding:12px 0;border-top:1px solid var(--garis);}
.ulasan-item:first-of-type{border-top:none;padding-top:0;}
.ulasan-atas{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:3px;}
.ulasan-atas strong{color:#0E1A3D;font-size:14px;}
.ulasan-atas small{color:var(--redup);font-size:12px;}
.ulasan-item p{margin:3px 0 0;font-size:13.5px;color:var(--teks2);line-height:1.6;}
.kosong{font-size:14px;color:var(--redup);margin:0;line-height:1.6;}
details.tips{border:1px solid var(--garis);border-radius:16px;padding:0 20px;background:var(--kartu);}
details.tips summary{cursor:pointer;list-style:none;padding:16px 0;font-weight:600;color:#0E1A3D;font-size:14.5px;display:flex;justify-content:space-between;align-items:center;}
details.tips summary::-webkit-details-marker{display:none;}
details.tips summary::after{content:'+';font-size:20px;color:var(--redup);}
details.tips[open] summary::after{content:'\2212';}
details.tips ul{margin:0 0 16px;padding-left:18px;font-size:13.5px;color:var(--teks2);line-height:1.7;}

/* ── Layanan, jadwal ───────────────────────────────────────── */
.layanan-grid{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(268px,1fr));margin:6px 0 14px;}
/* Satu layanan = satu kotak: centangnya di atas, tarifnya di bawah. Kotaknya
   yang menyala waktu dicentang, bukan labelnya, supaya kolom tarif ikut masuk
   ke dalam bingkai yang menyala. */
.layanan-sel{display:flex;flex-direction:column;background:#FFFFFF;border:1px solid #E3E9F7;border-radius:12px;transition:border-color .15s,background .15s,box-shadow .15s;}
.layanan-sel:hover{border-color:#4A7FD8;}
.layanan-sel.aktif{border-color:#4A7FD8;background:#EEF3FF;box-shadow:0 0 0 3px rgba(74,127,216,.18);}
.layanan-sel .pilih-kartu{background:transparent;border:0;border-radius:12px 12px 0 0;padding:14px 16px 10px;box-shadow:none;}
.layanan-sel .pilih-kartu:hover{background:transparent;}
.layanan-sel .pilih-kartu:has(input:checked){background:transparent;border:0;box-shadow:none;}
.tarif-baris{margin-top:auto;padding:2px 16px 14px;}
.tarif-atur{display:flex;align-items:center;gap:7px;flex-wrap:wrap;}
.tarif-cap{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--redup);}
.tarif-rp,.tarif-per{font-size:13px;font-weight:600;color:var(--teks2);}
.tarif-baris input{width:96px;padding:7px 9px;border-radius:9px;border:1px solid #D5DCEA;font-size:14px;font-family:inherit;text-align:right;}
.tarif-baris input:disabled{opacity:.45;cursor:not-allowed;}
.tarif-hitung{display:block;margin-top:8px;font-size:12px;line-height:1.6;color:var(--redup);min-height:2.6em;}
.layanan-sel:not(.aktif) .tarif-baris{opacity:.55;}
.jadwal-tabel{width:100%;max-width:560px;border-collapse:collapse;margin:10px 0;font-size:14px;}
.jadwal-tabel td{padding:8px 6px;border-bottom:1px solid var(--garis);vertical-align:middle;}
.jadwal-tabel td:first-child{width:130px;}
.jadwal-tabel input[type=time]{width:110px;padding:7px 8px;border-radius:8px;border:1px solid #D5DCEA;font-size:14px;}
.jadwal-tabel label{display:flex;align-items:center;gap:8px;cursor:pointer;color:#0E1A3D;font-weight:600;}
.jadwal-tabel tr.mati td:not(:first-child){opacity:.35;}
.jadwal-cepat{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:6px;}
.jadwal-cepat button{font-size:12px;padding:6px 12px;border-radius:999px;border:1px solid #4A7FD8;background:transparent;color:var(--teks2);cursor:pointer;font-family:inherit;}
.jadwal-cepat button:hover{background:rgba(74,127,216,.18);color:#0E1A3D;}
.jam-status{display:inline-flex;align-items:center;gap:8px;font-size:13px;padding:6px 12px;border-radius:999px;background:rgba(107,149,255,.14);color:#45526E;border:1px solid rgba(107,149,255,.40);margin-bottom:12px;}
.jam-status.luar{background:rgba(245,165,36,.12);color:#A66A00;border-color:rgba(245,165,36,.4);}
@media(max-width:640px){.grafik{height:120px;gap:6px;}.jadwal-tabel input[type=time]{width:96px;}}

/* ── Order ─────────────────────────────────────────────────── */
.order-filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.order-filter button{font-size:12.5px;padding:6px 13px;border-radius:999px;border:1px solid var(--garis);background:transparent;color:var(--teks2);cursor:pointer;font-family:inherit;}
.order-filter button.aktif{background:#4A7FD8;border-color:#4A7FD8;color:#FFF;}
.o-baris{display:flex;justify-content:space-between;gap:14px;padding:14px 0;border-top:1px solid var(--garis);flex-wrap:wrap;}
.o-menunggu{border:1px solid rgba(245,165,36,.45);background:rgba(245,165,36,.08);border-radius:14px;padding:16px 18px;margin-bottom:18px;}
.o-menunggu h4{margin:0 0 6px;font-size:15.5px;color:#A66A00;}
.o-menunggu > p{margin:0 0 12px;font-size:13.5px;line-height:1.65;color:var(--teks2);}
.o-menunggu-baris{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:11px 0;border-top:1px solid rgba(245,165,36,.22);}
.o-menunggu-baris small{color:var(--teks2);}
.o-menunggu-kanan{text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:6px;}
.o-baris:first-child{border-top:none;}
.o-baris.baru{box-shadow:inset 3px 0 0 var(--kuning);padding-left:12px;}
.o-info{flex:1;min-width:220px;}
.o-info strong{display:block;color:#0E1A3D;font-size:14.5px;margin-bottom:4px;}
.o-info .o-meta{font-size:13px;color:var(--teks2);line-height:1.6;}
.o-info .o-meta small{color:var(--redup);}
.o-layanan{display:inline-block;font-size:11.5px;font-weight:600;background:#EEF3FF;border:1px solid #4A7FD8;color:#0E1A3D;padding:2px 9px;border-radius:999px;margin-right:6px;}
.o-uang{text-align:right;min-width:150px;}
.o-uang b{display:block;color:#0E1A3D;font-size:16px;}
.o-uang small{display:block;font-size:12px;color:#45526E;}
.o-aksi{display:flex;gap:8px;align-items:center;flex-wrap:wrap;}
@media(max-width:640px){.o-uang{text-align:left;}}

/* ── Profil ────────────────────────────────────────────────── */
.info-baris{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--garis);font-size:14px;}
.info-baris span:first-child{color:var(--redup);}
.info-baris span:last-child{color:#0E1A3D;text-align:right;word-break:break-all;}
.foto-atur{display:flex;align-items:center;gap:16px;margin-bottom:18px;}
.foto-atur .upload-area{width:96px;height:96px;padding:0;border-radius:22px;overflow:hidden;margin:0;flex:0 0 96px;display:flex;align-items:center;justify-content:center;}
.foto-atur .upload-area img{width:100%;height:100%;object-fit:cover;}
.foto-atur .upload-area p{margin:0;font-size:11px;}
.foto-atur .foto-teks b{display:block;color:#0E1A3D;font-size:14px;margin-bottom:3px;}
.foto-atur .foto-teks p{margin:0;font-size:12.5px;color:var(--redup);line-height:1.5;}
</style>

<?php
/* Ikon garis sederhana, tanpa emoji supaya tampil sama di semua HP. */
function dt_ikon(string $nama): string
{
    $peta = [
        'chat'   => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
        'tes'    => '<path d="M9 5h6M9 3h6v4H9zM6 7h12v14H6zM9 12h6M9 16h4"/>',
        'profil' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'cek'    => '<path d="M5 12l5 5L20 7"/>',
        'kunci'  => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'luar'   => '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>',
        'bintang'=> '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($peta[$nama] ?? '') . '</svg>';
}
?>
<div class="dt">
<header class="dt-atas">
    <div class="container">
        <div class="dt-identitas">
            <div class="dt-ava" style="background:<?= e(avatar_color($talent['email'])) ?>">
                <?php if ($talent['photo_path']): ?><img src="<?= e($talent['photo_path']) ?>" alt="<?= e($talent['name']) ?>"><?php else: ?><?= e(initials($talent['name'])) ?><?php endif; ?>
            </div>
            <div style="min-width:0">
                <h1 class="dt-nama"><?= e($talent['name']) ?></h1>
                <div class="dt-chips">
                    <?php if ($disetujui): ?>
                        <span class="chip hijau"><?= dt_ikon('cek') ?>Disetujui</span>
                        <?php if (ktp_terverifikasi($talent)): ?><span class="chip hijau"><?= dt_ikon('cek') ?>KTP terverifikasi</span><?php endif; ?>
                    <?php else: ?>
                        <span class="chip kuning"><i></i>Menunggu persetujuan</span>
                    <?php endif; ?>
                    <?php if ($nyawaInfo['ditangguhkan']): ?>
                        <span class="chip kuning"><i></i>Ditangguhkan</span>
                    <?php else: ?>
                        <span class="chip <?= $talent['is_active'] ? 'hijau' : 'redup' ?>"><i></i><?= $modeOnline === 'otomatis' ? ($talent['is_active'] ? 'Otomatis, sedang tampil' : 'Otomatis, di luar jam aktif') : ($talent['is_active'] ? 'Online' : 'Offline') ?></span>
                    <?php endif; ?>
                    <span class="chip chip-nyawa" title="Nyawa berkurang 1 tiap kamu membatalkan order yang sudah dibayar"><?= nyawa_html($nyawaInfo['nyawa']) ?><?= (int) $nyawaInfo['nyawa'] ?> nyawa</span>
                    <span class="chip redup"><?= dt_ikon('bintang') ?><?= $ratingStats['count'] > 0 ? number_format($ratingStats['average'], 1, ',', '.') . ' dari ' . (int) $ratingStats['count'] . ' ulasan' : 'Belum ada rating' ?></span>
                    <?php if ($levelInfo): ?>
                        <span class="chip" style="color:#FFF;border-color:<?= e($levelInfo['level']['warna']) ?>"><i style="background:<?= e($levelInfo['level']['warna']) ?>"></i>Level <?= e($levelInfo['level']['nama']) ?> · <?= (int) $levelInfo['talent'] ?>%</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="dt-kanan">
            <?php if ($disetujui && $talent['is_active']): ?>
                <a class="dt-tombol" href="/#talent-<?= (int) $talent['id'] ?>" target="_blank" rel="noopener"><?= dt_ikon('luar') ?>Lihat profilku</a>
            <?php endif; ?>
<?php if ($nyawaInfo['ditangguhkan']): ?>
            <div class="dt-online dt-tangguh"><div><b>Akun ditangguhkan</b><small>Nyawamu habis. Hubungi admin untuk memulihkan.</small></div></div>
            <?php else: ?>
            <form method="post" class="dt-mode" aria-label="Status terima order">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="setel_online">
                <span class="dt-mode-judul">Terima order</span>
                <div class="dt-mode-pilih" role="group">
                    <button type="submit" name="mode" value="online" class="<?= $modeOnline === 'online' ? 'aktif' : '' ?>" title="Profilmu tampil terus sampai kamu matikan">Online</button>
                    <button type="submit" name="mode" value="otomatis" class="<?= $modeOnline === 'otomatis' ? 'aktif' : '' ?>" title="Profilmu tampil hanya di jam aktif yang kamu isi">Otomatis</button>
                    <button type="submit" name="mode" value="offline" class="<?= $modeOnline === 'offline' ? 'aktif' : '' ?>" title="Profilmu disembunyikan">Offline</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="dt-body">
    <div class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><div><?= e($flash['message']) ?></div></div>
        <?php endif; ?>
        <?php if ($bookingJawab): ?>
            <div class="alert alert-error" id="booking-jawab" style="display:block">
                <strong>📅 <?= count($bookingJawab) ?> booking menunggu jawabanmu</strong>
                <?php foreach ($bookingJawab as $bj): ?>
                    <div style="margin-top:10px;padding-top:10px;border-top:1px solid rgba(0,0,0,.08)">
                        <b>#<?= (int) $bj['id'] ?> · <?= e($bj['customer_name']) ?></b> · <?= e(booking_ringkas($bj)) ?>
                        <br><small>Jawab sebelum pukul <b><?= e(booking_jam(strtotime((string) $bj['booking_batas']))) ?></b> (<?= e(date('j M', strtotime((string) $bj['booking_batas']))) ?>). Kalau tidak dijawab, booking batal otomatis dan uang customer kembali ke saldonya.</small>
                        <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
                            <form method="post" style="display:inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="booking_jawab">
                                <input type="hidden" name="order_id" value="<?= (int) $bj['id'] ?>">
                                <input type="hidden" name="aksi" value="terima">
                                <button type="submit" class="dt-tombol kecil utama">Terima</button>
                            </form>
                            <form method="post" style="display:inline" onsubmit="var a=prompt('Tolak booking #<?= (int) $bj['id'] ?>? Uang customer kembali ke saldonya dan nyawamu tidak berkurang.\n\nAlasan (boleh dikosongkan):','');if(a===null)return false;this.alasan.value=a;return true;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="booking_jawab">
                                <input type="hidden" name="order_id" value="<?= (int) $bj['id'] ?>">
                                <input type="hidden" name="aksi" value="tolak">
                                <input type="hidden" name="alasan" value="">
                                <button type="submit" class="dt-tombol kecil">Tolak</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($disetujui && !$nyawaInfo['ditangguhkan'] && $modeOnline === 'offline'): ?>
            <div class="alert alert-error"><div><b>Kamu sedang Offline, profilmu tidak tampil di website.</b> Pilih <b>Online</b> di kanan atas saat siap menerima order, atau <b>Otomatis</b> supaya profilmu tampil sendiri di jam aktifmu.</div></div>
        <?php endif; ?>
        <?php if ($disetujui && ($nyawaInfo['nyawa'] < NYAWA_MAKS || $nyawaInfo['ditangguhkan'])): ?>
            <div class="kartu kartu-nyawa<?= $nyawaInfo['ditangguhkan'] ? ' habis' : '' ?>">
                <div class="kn-atas"><?= nyawa_html($nyawaInfo['nyawa']) ?><b><?= $nyawaInfo['ditangguhkan'] ? 'Nyawamu habis, akun ditangguhkan' : 'Sisa ' . (int) $nyawaInfo['nyawa'] . ' dari ' . NYAWA_MAKS . ' nyawa' ?></b></div>
                <p><?php if ($nyawaInfo['ditangguhkan']): ?>
                    Kamu sudah tiga kali membatalkan order yang sudah dibayar customer. Profilmu disembunyikan dan status online terkunci sampai admin memulihkan akunmu.
                <?php else: ?>
                    Nyawa berkurang 1 setiap kamu membatalkan order yang sudah dibayar customer. Kalau habis, akunmu ditangguhkan.
                    <?php if ($nyawaInfo['pulih_berikut']): ?>Tanpa pembatalan lagi, 1 nyawa kembali pada <?= e(date('j M Y', strtotime((string) $nyawaInfo['pulih_berikut']))) ?>.<?php endif; ?>
                    Kalau sedang tidak bisa menerima order, pilih Offline dulu supaya tidak ada yang memesan.
                <?php endif; ?></p>
            </div>
        <?php endif; ?>

        <?php if ($tesLolos): ?>
            <div class="alert alert-lolos"><div><b>Selamat, kamu lolos tes seleksi.</b>
                <?php if ($tesLolosSlot === null): ?>
                    Langkah berikutnya interview lewat video call WhatsApp. Pilih jadwalmu di langkah bawah, slotnya terbatas.
                <?php elseif ($tesLolosSlot['status'] === 'selesai'): ?>
                    Interviewmu sudah selesai. Keputusan akhir akan muncul di dashboard ini.
                <?php else: ?>
                    Jadwal interviewmu: <?= e(rekrut_label_waktu((string) $tesLolosSlot['mulai'], false)) ?>. Pastikan nomor WhatsApp di profilmu aktif.
                <?php endif; ?>
                Profilmu tampil ke customer setelah interview lolos, jadi sekalian lengkapi langkah di bawah.</div></div>
        <?php elseif (!$disetujui && !$tesBelumLolos): ?>
            <div class="alert alert-error"><div><b>Akunmu belum disetujui.</b> Profilmu belum tampil ke customer. Selesaikan langkah di bawah supaya begitu disetujui kamu langsung siap menerima order.</div></div>
        <?php endif; ?>

        <?php if ($tesBelumLolos): ?>
            <div class="kartu tes-belum" id="hasilTes">
                <h3><?= e($tesPesan['judul']) ?></h3>
                <p><?= e($tesPesan['isi']) ?></p>
                <p><?= e($tesPesan['tutup']) ?></p>
            </div>
        <?php endif; ?>

        <?php if ($langkah): ?>
        <div class="kartu langkah">
            <div class="langkah-judul">
                <h3><?= $adaLangkahTerbuka ? 'Yang perlu kamu lakukan' : 'Semua langkah sudah beres' ?></h3>
                <span><?= count(array_filter($langkah, fn($l) => $l['selesai'])) ?> dari <?= count($langkah) ?> selesai</span>
            </div>
            <?php foreach ($langkah as $l): ?>
                <div class="langkah-baris<?= $l['selesai'] ? ' selesai' : '' ?><?= !empty($l['mendesak']) ? ' mendesak' : '' ?>">
                    <div class="langkah-ikon" style="color:<?= $l['selesai'] ? '#BFD2FF' : (!empty($l['hijau']) ? '#3DDC84' : (!empty($l['mendesak']) ? '#FFD990' : '#8FB6FF')) ?>"><?= dt_ikon($l['selesai'] ? 'cek' : $l['ikon']) ?></div>
                    <div class="langkah-isi"><b><?= e($l['judul']) ?></b><?= !empty($l['baru']) ? '<span class="langkah-baru">' . e($l['baru']) . '</span>' : '' ?><p><?= e($l['ket']) ?></p></div>
                    <?php if ($l['aksi'] !== ''): ?>
                        <?php if (str_starts_with($l['url'], '#')): ?>
                            <a class="dt-tombol kecil utama js-ke-tab" data-pane="<?= e(substr($l['url'], 1)) ?>" href="<?= e($l['url']) ?>"><?= e($l['aksi']) ?></a>
                        <?php else: ?>
                            <a class="dt-tombol kecil <?= !empty($l['hijau']) ? 'hijau' : (!empty($l['mendesak']) ? 'utama' : '') ?>" href="<?= e($l['url']) ?>"<?= $l['luar'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($l['aksi']) ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php
        /* Verifikasi identitas. Sifatnya pilihan: yang belum verifikasi tetap
           tampil di beranda selama sudah disetujui admin. Yang membedakan hanya
           lencana Terverifikasi di kartunya dan bisa tersaring saat customer
           memilih "hanya yang terverifikasi". */
        $ktpS = ktp_status($talent);
        ?>
        <div class="kartu identitas" id="identitas">
            <div class="identitas-kepala">
                <div>
                    <h3>Verifikasi identitas<?php if ($ktpS === KTP_TERVERIFIKASI): ?> <?= ktp_lencana($talent) ?><?php endif; ?></h3>
                    <p class="ket">
                        <?php if ($ktpS === KTP_TERVERIFIKASI): ?>
                            Identitas kamu sudah dicocokkan. Lencana Terverifikasi tampil di kartumu, kamu ikut muncul saat customer menyaring hanya talent terverifikasi, dan kamu bisa mendaftar rental pacar.
                        <?php elseif ($ktpS === KTP_MENUNGGU): ?>
                            Foto KTP kamu sudah masuk dan sedang diperiksa tim kami. Biasanya selesai dalam 1 sampai 2 hari kerja.
                        <?php elseif ($ktpS === KTP_DITOLAK): ?>
                            Pengajuan kemarin belum bisa kami terima. Perbaiki dulu, lalu unggah ulang.
                        <?php elseif (!$disetujui): ?>
                            Fitur ini terbuka setelah akunmu disetujui. Nanti kamu bisa mengunggah KTP untuk mendapat lencana Terverifikasi di kartumu.
                        <?php else: ?>
                            Sifatnya pilihan, tidak wajib. Kamu tetap bisa menerima order tanpa ini. Bedanya, talent terverifikasi punya lencana di kartunya, lebih dipercaya customer, dan bisa mendaftar rental pacar.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <?php if (!$disetujui): ?>
                <div class="identitas-kunci">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="5" y="10.5" width="14" height="9.5" rx="2.2" stroke="currentColor" stroke-width="1.6"/>
                        <path d="M8.2 10.5V7.8a3.8 3.8 0 017.6 0v2.7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                        <circle cx="12" cy="15.2" r="1.25" fill="currentColor"/>
                    </svg>
                    <div>
                        <b>Terbuka setelah akunmu disetujui</b>
                        <p>Selesaikan dulu tes seleksi dan wawancara. Begitu akunmu kami setujui dan profilmu tampil di beranda, kotak unggah KTP muncul di sini sendiri.</p>
                    </div>
                </div>
            <?php elseif ($ktpS === KTP_DITOLAK && !empty($talent['ktp_alasan'])): ?>
                <div class="identitas-tolak"><b>Alasan ditolak:</b> <?= e((string) $talent['ktp_alasan']) ?></div>
            <?php endif; ?>

            <?php if (!$disetujui): ?>
                <?php /* Belum disetujui: tidak ada formulir sama sekali. */ ?>
            <?php elseif ($ktpS === KTP_MENUNGGU): ?>
                <div class="identitas-tunggu">Sedang diperiksa. Kamu akan melihat hasilnya di halaman ini juga.</div>
            <?php elseif ($ktpS !== KTP_TERVERIFIKASI): ?>
                <form method="post" enctype="multipart/form-data" class="identitas-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unggah_ktp">
                    <label class="identitas-berkas">
                        <input type="file" name="ktp" accept="image/jpeg,image/png,image/webp" required>
                    </label>
                    <button type="submit" class="dt-tombol utama">Unggah foto KTP</button>
                </form>
                <ul class="identitas-aturan">
                    <li>Foto KTP asli, bukan fotokopi dan bukan hasil potret dari layar.</li>
                    <li>Keempat sudutnya masuk, tulisannya terbaca, dan tidak buram.</li>
                    <li>Nama di KTP harus sama dengan nama di profilmu.</li>
                    <li>JPG, PNG, atau WEBP, ukuran maksimal 4MB.</li>
                </ul>
                <p class="identitas-privasi">
                    Fotonya disimpan terkunci dan hanya bisa dibuka admin TemanCerita untuk pencocokan.
                    Tidak ditampilkan ke customer, tidak dibagikan ke pihak lain. Kalau kamu ingin fotonya
                    dihapus setelah diperiksa, tinggal minta ke admin.
                </p>
            <?php else: ?>
                <p class="identitas-privasi">
                    <?= !empty($talent['ktp_diperiksa']) ? 'Diverifikasi ' . e(date('j M Y', strtotime((string) $talent['ktp_diperiksa']))) . '.' : 'Sudah diverifikasi.' ?>
                    Kalau datamu berubah, kabari admin supaya bisa diperbarui.
                </p>
            <?php endif; ?>
        </div>

        <div class="stat">
            <div class="stat-kotak">
                <small>Order menunggu</small>
                <b><?= (int) $stats['pending'] ?><?php if ($stats['baru'] > 0): ?><span class="pil js-baru-pill"><?= (int) $stats['baru'] ?> baru</span><?php endif; ?></b>
                <span>Sudah dibayar, siap dilayani</span>
            </div>
            <div class="stat-kotak">
                <small>Sesi selesai</small>
                <b><?= (int) $stats['completed'] ?></b>
                <span><?= e((string) $stats['jam_total']) ?> jam menemani</span>
            </div>
            <a class="stat-kotak stat-tautan js-ke-tab" data-pane="saldo" href="#saldo">
                <small>Saldo tersedia</small>
                <b class="uang"><?= e(format_rupiah($saldo['tersedia'])) ?></b>
                <span><?= $saldo['menunggu'] ? 'Penarikan ' . e(format_rupiah((int) $saldo['menunggu']['jumlah'])) . ' menunggu konfirmasi' : 'Bulan ini kamu dapat ' . e(format_rupiah((int) $stats['bersih_month'])) ?></span>
            </a>
            <div class="stat-kotak">
                <small>Rating</small>
                <b><?= $ratingStats['count'] > 0 ? number_format($ratingStats['average'], 1, ',', '.') : '–' ?></b>
                <span><?= (int) $ratingStats['count'] ?> ulasan customer</span>
            </div>
        </div>

        <!-- ===================== LEVEL BAGI HASIL ===================== -->
        <?php if ($levelInfo): $lv = $levelInfo; ?>
        <div class="kartu level">
            <div class="level-atas">
                <div>
                    <div class="level-label">Level kamu · tahun <?= $tahunIni ?></div>
                    <div class="level-nama"><i style="background:<?= e($lv['level']['warna']) ?>"></i><?= e($lv['level']['nama']) ?></div>
                </div>
                <div class="level-bagi">
                    <b><?= (int) $lv['talent'] ?>% <em>/ <?= (int) $lv['platform'] ?>%</em></b>
                    <span>bagianmu / TemanCerita, dari tiap order</span>
                </div>
            </div>
            <?php if ($lv['berikut']): ?>
                <div class="level-bar"><i style="width:<?= (int) $lv['progres'] ?>%"></i></div>
                <div class="level-baris">
                    <span>Omzet <?= $tahunIni ?>: <b><?= e(format_rupiah($lv['stat']['omzet'])) ?></b> dari <?= (int) $lv['stat']['sesi'] ?> sesi</span>
                    <span>Kurang <b><?= e(format_rupiah($lv['kurang'])) ?></b> lagi ke <?= e($lv['berikut']['nama']) ?> (<?= (int) $lv['berikut']['talent'] ?>%)</span>
                </div>
                <div class="syarat">
                    <?php foreach ($lv['syarat'] as $s): ?>
                        <span class="<?= $s['ok'] ? 'ok' : 'belum' ?>" title="<?= e($s['nilai']) ?>"><?= $s['ok'] ? '✓' : '○' ?> <?= e($s['label']) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="level-bar"><i style="width:100%"></i></div>
                <div class="level-baris"><span>Omzet <?= $tahunIni ?>: <b><?= e(format_rupiah($lv['stat']['omzet'])) ?></b></span><span>Kamu di level tertinggi. Pertahankan rating dan kedisiplinanmu.</span></div>
            <?php endif; ?>
            <div class="tangga">
                <?php foreach ($lv['aturan'] as $i => $a): ?>
                    <div class="<?= $i === $lv['indeks'] ? 'aktif' : ($i < $lv['indeks'] ? 'lewat' : '') ?>">
                        <small><?= e($a['nama']) ?></small>
                        <b><?= (int) $a['talent'] ?>%</b>
                        <span><?= $a['omzet'] > 0 ? 'omzet ' . e(format_rupiah($a['omzet'])) : 'mulai dari sini' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="level-catatan">Omzet dihitung dari harga yang dibayar customer untuk order yang selesai, dan mulai dari nol lagi tiap 1 Januari. Naik level juga butuh rating dan tingkat pembatalan yang terjaga. Persentase yang berlaku dibekukan di tiap order saat order dibuat, jadi riwayat pendapatanmu tidak berubah.</p>
        </div>
        <?php else: ?>
        <div class="kartu level terkunci">
            <div class="level-atas">
                <div>
                    <div class="level-label">Level bagi hasil</div>
                    <div class="level-nama"><i style="background:<?= e($levelAturan[0]['warna']) ?>"></i><?= e($levelAturan[0]['nama']) ?></div>
                </div>
                <div class="level-bagi">
                    <b><?= (int) $levelAturan[0]['talent'] ?>% <em>/ <?= 100 - (int) $levelAturan[0]['talent'] ?>%</em></b>
                    <span>bagianmu / TemanCerita, begitu mulai</span>
                </div>
            </div>
            <div class="tangga">
                <?php foreach ($levelAturan as $i => $a): ?>
                    <div class="<?= $i === 0 ? 'aktif' : '' ?>">
                        <small><?= e($a['nama']) ?></small>
                        <b><?= (int) $a['talent'] ?>%</b>
                        <span><?= $a['omzet'] > 0 ? 'omzet ' . e(format_rupiah($a['omzet'])) : 'mulai dari sini' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="kunci">
                <span style="color:#A66A00"><?= dt_ikon('kunci') ?></span>
                <div><b>Terbuka setelah akunmu disetujui</b><p>Makin besar omzetmu dalam setahun, makin besar bagianmu, sampai <?= (int) end($levelAturan)['talent'] ?>%. Rating dan kedisiplinan ikut menentukan. Hitungannya mulai begitu kamu disetujui dan order pertamamu selesai.</p></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="dt-tab" id="dtTabs">
            <div class="dt-tab-isi">
                <button type="button" class="aktif" data-pane="beranda">Beranda</button>
                <button type="button" data-pane="order">Order<?php if ($stats['baru'] > 0): ?><span class="pil js-baru-pill"><?= (int) $stats['baru'] ?></span><?php endif; ?></button>
                <button type="button" data-pane="saldo">Saldo<?php if ($saldo['menunggu']): ?><span class="pil">1</span><?php endif; ?></button>
                <button type="button" data-pane="layanan">Layanan &amp; Jadwal</button>
                <button type="button" data-pane="profil">Profil &amp; Akun</button>
                <button type="button" data-pane="offline">Rental Pacar<?php if ($offBaru): ?><span class="pil">Baru</span><?php endif; ?></button>
            </div>
        </div>

        <!-- ===================== BERANDA ===================== -->
        <div class="dt-pane aktif" id="pane-beranda">
            <div class="grid2">
                <div class="kartu">
                    <h3>Bagianmu 6 bulan terakhir</h3>
                    <p class="ket">Yang benar-benar jadi milikmu setelah bagi hasil, dari order yang kamu tandai selesai. Angka di atas batang adalah jumlah sesi.</p>
                    <div class="grafik">
                        <?php foreach ($bulanan as $b): $tinggi = $b['bersih'] > 0 ? max(6, (int) round($b['bersih'] / $maxBersih * 100)) : 2; ?>
                            <div class="batang" title="<?= e($b['label']) ?>: <?= e(format_rupiah($b['bersih'])) ?> (omzet <?= e(format_rupiah($b['pendapatan'])) ?>)">
                                <b><?= $b['sesi'] > 0 ? (int) $b['sesi'] : '' ?></b>
                                <i style="height:<?= $tinggi ?>%"></i>
                                <span><?= e($b['label']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="kartu">
                    <h3>Begini profilmu di mata customer</h3>
                    <p class="ket">Ubah layanan dan jam aktif di tab <a href="#layanan" class="js-ke-tab" data-pane="layanan">Layanan &amp; Jadwal</a>.</p>
                    <div class="pratinjau">
                        <div class="p-atas">
                            <div class="p-ava" style="background:<?= e(avatar_color($talent['email'])) ?>">
                                <?php if ($talent['photo_path']): ?><img src="<?= e($talent['photo_path']) ?>" alt=""><?php else: ?><?= e(initials($talent['name'])) ?><?php endif; ?>
                            </div>
                            <div>
                                <h4><?= e($talent['name']) ?>, <?= (int) $talent['age'] ?></h4>
                                <small><?= e($talent['city']) ?> · <?= e(MINAT_LABELS[$talent['minat']] ?? $talent['minat']) ?> · <?= e(format_rate((int) $talent['rate_per_hour'])) ?></small>
                            </div>
                        </div>
                        <div class="layanan-ringkas">
                            <?php foreach ($layananAktif as $c): ?><span class="layanan-chip"><?= e(service_label($c)) ?></span><?php endforeach; ?>
                            <?php if ($offStatus['aktif']): ?><span class="layanan-chip">Rental Pacar</span><?php endif; ?>
                        </div>
                        <p style="font-size:13px;color:var(--redup);margin:8px 0 0">
                            <?= $jadwalRingkas !== '' ? 'Aktif: ' . e($jadwalRingkas) : 'Jam aktif: fleksibel (belum diatur)' ?>
                            <?php if (!empty($talent['availability_note'])): ?><br><?= e($talent['availability_note']) ?><?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="kartu lebar bagi" id="bagiProfil" data-bagi="<?= e((string) json_encode($bagi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                    <h3>Bagikan profilmu</h3>
                    <?php if (!$profilPublik): ?>
                        <p class="ket" style="margin-bottom:0">Profil publikmu aktif setelah akunmu disetujui dan kamu sedang menerima order. Begitu aktif, tautan dan tombol bagikannya muncul di sini.</p>
                    <?php else: ?>
                        <p class="ket">Pasang tautan ini di bio Instagram, X, atau TikTok. Orang yang membukanya langsung melihat fotomu, layanan, dan tarifmu, lalu bisa memesan kamu lewat TemanCerita.</p>
                        <div class="bagi-tautan">
                            <input type="text" readonly value="<?= e(talent_url_profil($talent)) ?>" aria-label="Tautan profilmu" onclick="this.select()">
                            <button type="button" class="dt-tombol kecil utama" data-bagi-ke="salin">Salin tautan</button>
                        </div>
                        <div class="bagi-tombol">
                            <button type="button" class="bagi-btn bagi-ig" data-bagi-ke="instagram"><b>Instagram</b><small>Gambar Story + tautan</small></button>
                            <button type="button" class="bagi-btn bagi-tt" data-bagi-ke="tiktok"><b>TikTok</b><small>Gambar + tautan bio</small></button>
                            <button type="button" class="bagi-btn bagi-x" data-bagi-ke="x"><b>X</b><small>Post siap kirim</small></button>
                            <button type="button" class="bagi-btn bagi-lain" data-bagi-ke="lainnya"><b>Lainnya</b><small>WhatsApp, Telegram, dll</small></button>
                        </div>
                        <p class="bagi-pesan" id="bagiPesan" role="status" hidden></p>
                        <div class="bagi-bawah">
                            <img id="bagiPratinjau" class="bagi-pratinjau" alt="Pratinjau gambar Story" hidden>
                            <a class="bagi-lihat" href="<?= e(talent_url_profil($talent)) ?>" target="_blank" rel="noopener">Lihat profilku seperti yang dilihat orang &rarr;</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="kartu lebar">
                    <h3>Ulasan customer</h3>
                    <?php if (!$ulasan): ?>
                        <p class="kosong">Belum ada ulasan. Setelah order kamu tandai selesai, customer bisa memberi rating dan komentar di sini.</p>
                    <?php else: ?>
                        <?php foreach ($ulasan as $u): ?>
                            <div class="ulasan-item">
                                <div class="ulasan-atas">
                                    <strong><?= e($u['customer_short']) ?> <span class="stars-static" style="margin-left:6px"><?= render_stars((float) $u['rating']) ?></span></strong>
                                    <small><?= e(order_service_label($u, false)) ?> · <?= date('d M Y', strtotime($u['created_at'])) ?></small>
                                </div>
                                <?php if (!empty($u['comment'])): ?><p>"<?= e($u['comment']) ?>"</p><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <details class="tips lebar">
                    <summary>Tips biar makin sering dipesan</summary>
                    <ul>
                        <li>Nyalakan Terima order hanya saat kamu benar-benar bisa merespons. Customer kecewa kalau talent online tapi tidak balas.</li>
                        <li>Pilih layanan yang sanggup kamu jalani. Lebih baik hanya chat tapi konsisten daripada buka semua lalu sering menolak.</li>
                        <li>Isi jam aktif. Customer sleep call biasanya mencari yang jelas aktif malam.</li>
                        <li>Segera tandai order selesai setelah sesi berakhir supaya customer bisa memberi rating, dan omzetmu langsung terhitung.</li>
                        <li>Jangan pernah bertransaksi di luar TemanCerita. Semua pembayaran lewat admin supaya kamu terlindungi, dan pelanggaran menurunkan level.</li>
                    </ul>
                </details>
            </div>
        </div>

        <!-- ===================== ORDER ===================== -->
        <div class="dt-pane" id="pane-order">
            <div class="kartu">
                <h3>Order masuk</h3>
                <p class="ket">Yang tampil di sini hanya order yang pembayarannya sudah dikonfirmasi admin, jadi tiap order di sini sungguhan. Setelah sesi selesai, tandai selesai supaya customer bisa memberi rating. Garis kuning menandai order yang belum kamu lihat.</p>
                <?php if ($orderErrors): ?>
                    <div class="alert alert-error"><div><ul><?php foreach ($orderErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                <?php endif; ?>
                <?php if ($ordersMenunggu): ?>
                    <?php /* Kotak ini menutup lubang yang nyata: dulu order yang
                             belum dibayar tidak terlihat sama sekali, jadi talent
                             merasa tidak pernah dipesan padahal ada yang memesan.
                             Nama dan nomor customer sengaja tidak ditampilkan
                             selama uangnya belum masuk. */ ?>
                    <div class="o-menunggu">
                        <h4><?= count($ordersMenunggu) ?> pesanan masuk, menunggu pembayaran</h4>
                        <p>Ada yang memesanmu dan sedang menyelesaikan pembayaran lewat admin. <b>Jangan mulai sesinya dulu.</b> Begitu pembayarannya dikonfirmasi, ordernya pindah ke daftar di bawah lengkap dengan nama customer, dan saat itu baru kamu mulai.</p>
                        <?php foreach ($ordersMenunggu as $om): $sisaJam = order_sisa_jam($om); ?>
                            <div class="o-menunggu-baris">
                                <div>
                                    <strong>#<?= (int) $om['id'] ?></strong>
                                    <span class="o-layanan"><?= e(order_service_label($om)) ?></span><?= e(durasi_label((int) $om['duration_minutes'], (string) ($om['service_code'] ?? 'chat'))) ?>
                                    <br><small><?= date('d M Y H:i', strtotime((string) $om['created_at'])) ?> · <?= $sisaJam > 0 ? 'batal otomatis ' . $sisaJam . ' jam lagi kalau belum dibayar' : 'sudah lewat batas, menunggu ditutup' ?></small>
                                </div>
                                <div class="o-menunggu-kanan">
                                    <b><?= e(format_rupiah((int) ($om['harga_asli'] ?? $om['total_price']))) ?></b>
                                    <span class="chip kuning">Menunggu pembayaran</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!$orders): ?>
                    <p class="kosong"><?= $ordersMenunggu ? 'Belum ada order yang pembayarannya dikonfirmasi.' : 'Belum ada order masuk. Pastikan Terima order menyala dan profilmu lengkap.' ?></p>
                <?php else: ?>
                    <div class="order-filter" id="orderFilter">
                        <button type="button" class="aktif" data-status="all">Semua (<?= count($orders) ?>)</button>
                        <button type="button" data-status="pending">Menunggu (<?= (int) $stats['pending'] ?>)</button>
                        <button type="button" data-status="completed">Selesai (<?= (int) $stats['completed'] ?>)</button>
                        <button type="button" data-status="cancelled">Dibatalkan (<?= (int) $stats['cancelled'] ?>)</button>
                    </div>
                    <div id="orderList">
                        <?php foreach ($orders as $o):
                            $baru = $o['status'] === 'pending' && ($seenAt === null || strtotime($o['created_at']) > strtotime($seenAt));
                            $persenOrder = isset($o['talent_persen']) && $o['talent_persen'] !== null ? (int) $o['talent_persen'] : (int) $levelAturan[0]['talent']; ?>
                            <div class="o-baris <?= $baru ? 'baru' : '' ?>" data-status="<?= e($o['status']) ?>">
                                <div class="o-info">
                                    <strong>#<?= (int) $o['id'] ?> · <?= e($o['customer_name']) ?><?php if ($baru): ?> <span class="pil js-baru-pill">BARU</span><?php endif; ?></strong>
                                    <div class="o-meta">
                                        <span class="o-layanan"><?= e(order_service_label($o)) ?></span><?= e(durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))) ?>
                                        <br><small><?= date('d M Y H:i', strtotime($o['created_at'])) ?><?php if ($o['status'] === 'completed' && !empty($o['completed_at'])): ?> · selesai <?= date('d M H:i', strtotime($o['completed_at'])) ?><?php endif; ?></small>
                                        <?php if (!empty($o['jadwal_mulai'])): ?>
                                            <br><b>📅 Booking <?= e(booking_ringkas($o)) ?></b> · <?= e(booking_status_label($o)) ?>
                                            <?php if (($o['booking_status'] ?? '') === 'menunggu' && $o['status'] === 'pending'): ?>
                                                <br><small style="color:#B3261E;font-weight:700">Jawab sebelum pukul <?= e(booking_jam(strtotime((string) $o['booking_batas']))) ?>. Kalau tidak dijawab, booking batal otomatis.</small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($o['rating_value'])): ?>
                                            <br><span class="stars-static"><?= render_stars((float) $o['rating_value']) ?></span><?php if (!empty($o['rating_comment'])): ?> <small>"<?= e($o['rating_comment']) ?>"</small><?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="o-uang">
                                    <?php /* Angka besar = yang masuk ke saldo talent, sudah dipotong.
                                             Harga sesi kotor turun jadi keterangan kecil. Sebelum 13 Nov
                                             yang besar justru harga kotor, dan itu yang membuat orang
                                             mengira saldo belum dipotong. */ ?>
                                    <b><?= e(format_rupiah(level_bagian_talent($o, (int) $levelAturan[0]['talent']))) ?></b>
                                    <small>bagianmu <?= $persenOrder ?>% dari <?= e(format_rupiah((int) ($o['harga_asli'] ?? $o['total_price']))) ?></small>
                                    <div class="o-aksi" style="margin-top:8px;justify-content:flex-end">
                                        <?php if ($o['status'] === 'pending' && !empty($o['jadwal_mulai']) && ($o['booking_status'] ?? '') === 'menunggu'): ?>
                                            <form method="post" style="display:inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="booking_jawab">
                                                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                <input type="hidden" name="aksi" value="terima">
                                                <button type="submit" class="dt-tombol kecil utama">Terima booking</button>
                                            </form>
                                            <form method="post" style="display:inline" onsubmit="var a=prompt('Tolak booking #<?= (int) $o['id'] ?>? Uang customer kembali ke saldonya dan nyawamu tidak berkurang.\n\nAlasan (boleh dikosongkan):','');if(a===null)return false;this.alasan.value=a;return true;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="booking_jawab">
                                                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                <input type="hidden" name="aksi" value="tolak">
                                                <input type="hidden" name="alasan" value="">
                                                <button type="submit" class="dt-tombol kecil">Tolak</button>
                                            </form>
                                        <?php elseif ($o['status'] === 'pending'): ?>
                                            <form method="post" style="display:inline" onsubmit="return confirm('Tandai order #<?= (int) $o['id'] ?> selesai? Customer akan bisa memberi rating.')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_order_status">
                                                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                <input type="hidden" name="new_status" value="completed">
                                                <button type="submit" class="dt-tombol kecil utama">Tandai selesai</button>
                                            </form>
                                            <form method="post" style="display:inline" onsubmit="return confirm('Batalkan order #<?= (int) $o['id'] ?>? Customer sudah membayar, jadi kamu kehilangan 1 nyawa (sisa <?= (int) $nyawaInfo['nyawa'] ?> dari <?= NYAWA_MAKS ?>). Kalau nyawa habis, akunmu ditangguhkan. Pembatalan juga dihitung di syarat level.')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_order_status">
                                                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                <input type="hidden" name="new_status" value="cancelled">
                                                <button type="submit" class="dt-tombol kecil">Batalkan</button>
                                            </form>
                                        <?php elseif ($o['status'] === 'completed'): ?>
                                            <span class="chip hijau">Selesai</span>
                                        <?php else: ?>
                                            <span class="chip redup">Dibatalkan</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <p id="orderKosong" class="kosong" style="display:none;padding:12px 0">Tidak ada order dengan status ini.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ===================== SALDO ===================== -->
        <div class="dt-pane" id="pane-saldo">
            <div class="grid2">
                <div class="kartu">
                    <h3>Saldo kamu</h3>
                    <p class="ket">Begitu kamu menandai sesi selesai, bagianmu langsung masuk ke sini, <b>sudah dipotong bagian platform</b> sesuai levelmu. Yang tertulis di bawah adalah yang kamu terima utuh saat menarik, tidak ada potongan lagi. Minimal tarik <?= e(format_rupiah(SALDO_MIN_TARIK)) ?>. Menarik saldo tidak mengurangi omzet, jadi progres levelmu tetap jalan.</p>
                    <div class="level-label">Tersedia untuk ditarik</div>
                    <div class="saldo-besar"><?= e(format_rupiah($saldo['tersedia'])) ?></div>
                    <div class="saldo-ringkas">
                        <div><small>Total bagianmu</small><b><?= e(format_rupiah($saldo['diperoleh'])) ?></b></div>
                        <div><small>Sudah ditarik</small><b><?= e(format_rupiah($saldo['dibayar'])) ?></b></div>
                        <div><small>Menunggu konfirmasi</small><b><?= e(format_rupiah($saldo['ditahan'])) ?></b></div>
                    </div>
                    <?php if ((int) ($saldo['sesi'] ?? 0) > 0): ?>
                        <div class="saldo-rincian">
                            <div><span><?= (int) $saldo['sesi'] ?> sesi selesai, harga sesi</span><b><?= e(format_rupiah((int) $saldo['omzet'])) ?></b></div>
                            <div><span>Bagian platform</span><b>&minus; <?= e(format_rupiah((int) $saldo['potongan'])) ?></b></div>
                            <?php if ((int) ($saldo['tip'] ?? 0) > 0): ?><div><span>Tip dari customer</span><b>+ <?= e(format_rupiah((int) $saldo['tip'])) ?></b></div><?php endif; ?>
                            <div class="jumlah"><span>Bagianmu, masuk saldo</span><b><?= e(format_rupiah((int) $saldo['diperoleh'])) ?></b></div>
                        </div>
                    <?php endif; ?>

                    <div class="rek-kotak<?= $rekening ? ' terkunci' : '' ?>" id="rekening">
                        <?php if ($rekening): ?>
                            <div class="rek-kepala">
                                <span class="rek-ikon"><?= dt_ikon('kunci') ?></span>
                                <div><b>Rekening pencairan</b><small>Terkunci sejak <?= e(date('j M Y', strtotime($rekening['dikunci_pada']))) ?></small></div>
                            </div>
                            <div class="rek-isi">
                                <div><small>Tujuan</small><b><?= e($rekening['metode']) ?></b></div>
                                <div><small>Nomor</small><b class="rek-nomor"><?= e($rekening['nomor']) ?></b></div>
                                <div><small>Atas nama</small><b><?= e($rekening['atas_nama']) ?></b></div>
                            </div>
                            <p class="form-note" style="margin:10px 0 0">Semua penarikan otomatis dikirim ke rekening ini. Rekening tidak bisa kamu ganti sendiri. Kalau memang perlu diganti, <a href="<?= e($waGantiRekening) ?>" target="_blank" rel="noopener">hubungi admin</a>.</p>
                        <?php else: ?>
                            <div class="rek-kepala">
                                <span class="rek-ikon"><?= dt_ikon('kunci') ?></span>
                                <div><b>Simpan rekening pencairan</b><small>Sekali simpan, langsung terkunci</small></div>
                            </div>
                            <p class="form-note" style="margin:0 0 12px">Semua penarikan saldo dikirim ke rekening ini. <strong>Setelah disimpan, rekening terkunci dan tidak bisa kamu ganti sendiri</strong>, jadi cek sekali lagi sebelum menyimpan. Gunanya melindungi saldomu: kalau akunmu sampai dibobol orang, uangnya tetap tidak bisa dibelokkan ke rekening lain.</p>
                            <form method="post" onsubmit="return rekKonfirmasi(this)">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="simpan_rekening">
                                <div class="form-row-2">
                                    <div class="form-group">
                                        <label for="rekMetode">Bank atau e-wallet</label>
                                        <select name="metode" id="rekMetode" required>
                                            <option value="">Pilih salah satu</option>
                                            <?php foreach (saldo_metode() as $mt): ?><option value="<?= e($mt) ?>"><?= e($mt) ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="rekNomor">Nomor rekening atau e-wallet</label>
                                        <input type="text" name="nomor" id="rekNomor" inputmode="numeric" autocomplete="off" pattern="[0-9 .\-]{6,40}" required placeholder="contoh 1234567890">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="rekNama">Nama pemilik rekening</label>
                                    <input type="text" name="atas_nama" id="rekNama" value="<?= e((string) $talent['name']) ?>" required placeholder="sesuai buku tabungan atau akun e-wallet">
                                </div>
                                <label class="rek-setuju"><input type="checkbox" name="setuju" value="1" required> Saya sudah memastikan data ini benar dan paham rekening tidak bisa saya ganti sendiri setelah disimpan.</label>
                                <button type="submit" class="btn btn-primary">Simpan dan kunci rekening</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if ($saldo['menunggu']): $m = $saldo['menunggu']; ?>
                        <div class="tarik-status">
                            <b>Penarikan <?= e(format_rupiah((int) $m['jumlah'])) ?> sedang menunggu konfirmasi admin</b>
                            <p>Ke <?= e($m['metode']) ?> <?= e($m['nomor']) ?> a.n. <?= e($m['atas_nama']) ?>, diajukan <?= e(date('j M Y H:i', strtotime((string) $m['created_at']))) ?>. Begitu admin menandai sudah dibayar, statusnya berubah di sini.</p>
                            <form method="post" style="margin-top:10px" onsubmit="return confirm('Batalkan pengajuan penarikan ini?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="batal_tarik">
                                <input type="hidden" name="penarikan_id" value="<?= (int) $m['id'] ?>">
                                <button type="submit" class="dt-tombol kecil">Batalkan pengajuan</button>
                            </form>
                        </div>
                    <?php elseif (!$disetujui): ?>
                        <div class="kunci" style="margin-top:0">
                            <span style="color:#A66A00"><?= dt_ikon('kunci') ?></span>
                            <div><b>Penarikan terbuka setelah akunmu disetujui</b><p>Saldo mulai terkumpul begitu order pertamamu selesai.</p></div>
                        </div>
                    <?php elseif ($saldo['tersedia'] < SALDO_MIN_TARIK): ?>
                        <p class="kosong">Saldo kamu belum mencapai <?= e(format_rupiah(SALDO_MIN_TARIK)) ?>. Kurang <?= e(format_rupiah(SALDO_MIN_TARIK - $saldo['tersedia'])) ?> lagi.</p>
                    <?php elseif (!$rekening): ?>
                        <p class="kosong">Saldo kamu sudah bisa ditarik. Simpan rekening pencairan di atas dulu, lalu formulir penarikan muncul di sini.</p>
                    <?php else: ?>
                        <form method="post" onsubmit="return confirm('Ajukan penarikan sebesar Rp ' + Number(this.jumlah.value).toLocaleString('id-ID') + ' ke <?= e($rekening['metode'] . ' ' . $rekening['nomor']) ?>?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="tarik_saldo">
                            <div class="form-group">
                                <label>Jumlah (Rp)</label>
                                <input type="number" name="jumlah" min="<?= SALDO_MIN_TARIK ?>" max="<?= (int) $saldo['tersedia'] ?>" step="1000" value="<?= (int) $saldo['tersedia'] ?>" inputmode="numeric" required>
                                <p class="form-note" style="margin-top:6px">Minimal <?= e(format_rupiah(SALDO_MIN_TARIK)) ?>, maksimal <?= e(format_rupiah($saldo['tersedia'])) ?>.</p>
                            </div>
                            <p class="rek-tujuan">Dikirim ke <b><?= e($rekening['metode']) ?> <?= e($rekening['nomor']) ?></b> a.n. <b><?= e($rekening['atas_nama']) ?></b></p>
                            <button type="submit" class="btn btn-primary">Ajukan penarikan</button>
                            <p class="form-note" style="margin-top:10px">Jumlah yang kamu ajukan adalah jumlah yang ditransfer, utuh. Bagian platform sudah diambil waktu tiap sesi selesai. Admin memeriksa lalu mentransfer secara manual, biasanya dalam 1x24 jam kerja.</p>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="kartu">
                    <h3>Riwayat penarikan</h3>
                    <?php if (!$riwayatTarik): ?>
                        <p class="kosong">Belum ada penarikan.</p>
                    <?php else: ?>
                        <?php foreach ($riwayatTarik as $r): ?>
                            <div class="riwayat-baris">
                                <div>
                                    <b><?= e(format_rupiah((int) $r['jumlah'])) ?></b> ke <?= e($r['metode']) ?> <?= e($r['nomor']) ?>
                                    <small><?= e(date('j M Y H:i', strtotime((string) $r['created_at']))) ?><?= !empty($r['catatan_admin']) ? ' · ' . e($r['catatan_admin']) : '' ?></small>
                                </div>
                                <span class="chip <?= $r['status'] === 'dibayar' ? 'hijau' : ($r['status'] === 'menunggu' ? 'kuning' : 'redup') ?>"><?= e(saldo_status_label((string) $r['status'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== LAYANAN & JADWAL ===================== -->
        <div class="dt-pane" id="pane-layanan">
            <div class="grid2">
                <div class="kartu lebar">
                    <h3>Layanan yang kamu buka</h3>
                    <p class="ket">Centang yang sanggup kamu tangani, lalu isi tarif tiap layanan. Kolom tarif yang dibiarkan kosong ikut tarif profilmu, <?= e(format_rate($tarifDasar)) ?>. Perhatikan satuannya, tidak semuanya per jam: reminder dan test kesetiaan dihitung per sesi, pacar virtual per hari. Di bawah tiap kolom ada hitungan harga yang akan dilihat customer.</p>
                    <?php if ($serviceErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($serviceErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post" id="formLayanan">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_services">
                        <div class="layanan-grid">
                            <?php foreach (TC_LAYANAN as $kode => $L): ?>
                                <?php
                                    $dibuka   = in_array($kode, $layananAktif, true);
                                    $nilaiTar = $tarifKhusus[$kode] ?? null;
                                    $info     = $tarifInfo[$kode];
                                ?>
                                <div class="layanan-sel<?= $dibuka ? ' aktif' : '' ?>" data-kode="<?= e($kode) ?>">
                                    <label class="pilih-kartu">
                                        <input type="checkbox" name="services[]" value="<?= e($kode) ?>" <?= $dibuka ? 'checked' : '' ?>>
                                        <span class="pilih-isi">
                                            <span class="pilih-judul"><?= e($L['ikon']) ?> <?= e($L['label']) ?></span>
                                            <span class="pilih-ket"><?= e($L['ket']) ?></span>
                                        </span>
                                    </label>
                                    <div class="tarif-baris">
                                        <div class="tarif-atur">
                                            <label class="tarif-cap" for="tarif-<?= e($kode) ?>">Tarif</label>
                                            <span class="tarif-rp">Rp</span>
                                            <input type="number" id="tarif-<?= e($kode) ?>" name="tarif[<?= e($kode) ?>]"
                                                   value="<?= $nilaiTar !== null ? (int) $nilaiTar : '' ?>"
                                                   placeholder="<?= (int) $info['warisan'] ?>"
                                                   min="<?= (int) $info['min'] ?>" max="<?= (int) $info['max'] ?>" step="1"
                                                   inputmode="numeric" pattern="[0-9]*"
                                                   <?= $dibuka ? '' : 'disabled' ?>
                                                   oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                            <span class="tarif-per">/<?= e($info['satuan']) ?></span>
                                        </div>
                                        <span class="tarif-hitung"></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan layanan &amp; tarif</button>
                    </form>
                    <script>
                        /* Hitungan harga di bawah tiap kolom tarif. Angkanya datang dari
                           server (satuan, durasi, batas, tarif warisan) supaya yang dilihat
                           talent sama persis dengan yang dipakai waktu menyimpan. */
                        (function () {
                            var TC_TARIF = <?= json_encode($tarifInfo, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
                            var form = document.getElementById('formLayanan');
                            if (!form) { return; }

                            function labelDurasi(menit, info) {
                                if (info && info.pakaiSesi && info.menit > 0 && menit % info.menit === 0) {
                                    return (menit / info.menit) + ' sesi';
                                }
                                if (menit >= 1440 && menit % 1440 === 0) { return (menit / 1440) + ' hari'; }
                                if (menit % 60 === 0) { return (menit / 60) + ' jam'; }
                                return menit + ' menit';
                            }
                            function rupiah(angka) {
                                return 'Rp' + Math.round(angka).toLocaleString('id-ID');
                            }

                            function segarkan(sel) {
                                var kode = sel.getAttribute('data-kode');
                                var info = TC_TARIF[kode];
                                var cek = sel.querySelector('input[type="checkbox"]');
                                var isian = sel.querySelector('.tarif-baris input');
                                var hitung = sel.querySelector('.tarif-hitung');
                                if (!info || !cek || !isian || !hitung) { return; }

                                sel.classList.toggle('aktif', cek.checked);
                                isian.disabled = !cek.checked;

                                if (!cek.checked) {
                                    hitung.textContent = 'Belum kamu buka, jadi tidak bisa dipesan.';
                                    return;
                                }

                                var diketik = parseInt(isian.value, 10);
                                var pakai = (diketik > 0) ? diketik : info.warisan;
                                var durasi = info.durasi || [];
                                var bagian = [];

                                if (!(diketik > 0)) {
                                    bagian.push('Ikut tarif profil, ' + rupiah(info.warisan) + '/' + info.satuan + '.');
                                }
                                if (durasi.length) {
                                    var pendek = durasi[0];
                                    var panjang = durasi[durasi.length - 1];
                                    var contoh = labelDurasi(pendek, info) + ' ' + rupiah(pakai * pendek / info.menit);
                                    if (panjang !== pendek) {
                                        contoh += ', ' + labelDurasi(panjang, info) + ' ' + rupiah(pakai * panjang / info.menit);
                                    }
                                    bagian.push('Customer bayar ' + contoh + '.');
                                }
                                hitung.textContent = bagian.join(' ');
                            }

                            var semua = form.querySelectorAll('.layanan-sel');
                            Array.prototype.forEach.call(semua, function (sel) {
                                segarkan(sel);
                                sel.addEventListener('change', function () { segarkan(sel); });
                                sel.addEventListener('input', function () { segarkan(sel); });
                            });
                        })();
                    </script>
                </div>

                <div class="kartu lebar">
                    <h3>Jam aktif</h3>
                    <p class="ket">Kapan biasanya kamu bisa ditemani? Ini tampil di profilmu supaya customer tidak memesan di jam kamu tidur. Jam selesai boleh lewat tengah malam, misalnya 21.00 sampai 02.00.</p>
                    <?php if ($jadwal): ?>
                        <span class="jam-status <?= $sedangJamAktif ? '' : 'luar' ?>"><?= $sedangJamAktif ? '● Sekarang di dalam jam aktifmu' : '○ Sekarang di luar jam aktifmu' ?></span>
                    <?php else: ?>
                        <span class="jam-status luar">○ Belum ada jadwal, profil tampil "jam fleksibel"</span>
                    <?php endif; ?>
                    <?php if ($jadwalErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($jadwalErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post" id="formJadwal">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_availability">
                        <div class="jadwal-cepat">
                            <button type="button" data-cepat="malam">Tiap malam 20.00-02.00</button>
                            <button type="button" data-cepat="kerja">Hari kerja 19.00-23.00</button>
                            <button type="button" data-cepat="akhirpekan">Akhir pekan 10.00-22.00</button>
                            <button type="button" data-cepat="kosong">Kosongkan</button>
                        </div>
                        <table class="jadwal-tabel">
                            <?php foreach (HARI_LABELS as $h => $nama): $ada = isset($jadwal[$h]); ?>
                                <tr class="<?= $ada ? '' : 'mati' ?>" data-hari="<?= $h ?>">
                                    <td><label><input type="checkbox" name="hari_aktif[]" value="<?= $h ?>" <?= $ada ? 'checked' : '' ?>> <?= e($nama) ?></label></td>
                                    <td><input type="time" name="mulai[<?= $h ?>]" value="<?= e($ada ? $jadwal[$h]['mulai'] : '20:00') ?>"></td>
                                    <td style="width:30px;text-align:center;color:var(--redup)">-</td>
                                    <td><input type="time" name="selesai[<?= $h ?>]" value="<?= e($ada ? $jadwal[$h]['selesai'] : '23:00') ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                        <div class="form-group">
                            <label>Catatan singkat (opsional)</label>
                            <input type="text" name="availability_note" maxlength="200" value="<?= e($talent['availability_note'] ?? '') ?>" placeholder="Contoh: Kalau di luar jam ini, chat dulu ya, biasanya tetap bisa">
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan jam aktif</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================== PROFIL & AKUN ===================== -->
        <div class="dt-pane" id="pane-profil">
            <div class="grid2">
                <div class="kartu lebar">
                    <h3>Profil talent</h3>
                    <p class="ket">Ini yang dibaca customer sebelum memesan. Foto yang jelas dan bio yang jujur jauh lebih laku daripada yang dibuat-buat.</p>
                    <?php if ($profileErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($profileErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_profile">
                        <div class="foto-atur">
                            <div class="upload-area" onclick="document.getElementById('dPhotoInput').click()">
                                <input type="file" id="dPhotoInput" name="photo" accept="image/png,image/jpeg,image/webp" data-preview-target="dPhotoPreview" data-text-target="dUploadText">
                                <img id="dPhotoPreview" class="upload-preview" alt="" src="<?= $talent['photo_path'] ? e($talent['photo_path']) : '' ?>" style="<?= $talent['photo_path'] ? 'display:block' : 'display:none' ?>">
                                <div id="dUploadText" style="<?= $talent['photo_path'] ? 'display:none' : '' ?>"><p>Pilih foto</p></div>
                            </div>
                            <div class="foto-teks">
                                <b>Foto profil</b>
                                <p>Klik fotonya untuk mengganti. Wajah terlihat jelas, tanpa filter berlebihan. Maksimal 2 MB, format JPG, PNG, atau WebP.</p>
                            </div>
                        </div>
                        <div class="form-row-2">
                            <div class="form-group"><label>Nama lengkap</label><input type="text" name="name" value="<?= e($talent['name']) ?>" required></div>
                            <div class="form-group"><label>Umur</label><input type="number" name="age" value="<?= e((string) $talent['age']) ?>" min="18" max="60" required></div>
                        </div>
                        <div class="form-row-2">
                            <div class="form-group">
                                <label>Jenis kelamin</label>
                                <select name="gender" required>
                                    <?php foreach (GENDER_LABELS as $val => $label): ?><option value="<?= e($val) ?>" <?= $talent['gender'] === $val ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group"><label>Kota</label><input type="text" name="city" value="<?= e($talent['city']) ?>" required></div>
                        </div>
                        <div class="form-row-2">
                            <div class="form-group"><label>Nomor WhatsApp</label><input type="tel" name="phone" value="<?= e($talent['phone']) ?>" required></div>
                            <div class="form-group">
                                <label>Tarif per jam (Rp)</label>
                                <input type="number" name="rate_per_hour" value="<?= e((string) $talent['rate_per_hour']) ?>" min="20000" step="1" inputmode="numeric" pattern="[0-9]*" required oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                <p class="form-note" style="margin-top:6px">Minimal Rp20.000 per jam, angka saja.</p>
                            </div>
                        </div>
                        <div class="form-row-2">
                            <div class="form-group">
                                <label>Minat utama</label>
                                <select name="minat" required>
                                    <?php foreach (MINAT_LABELS as $val => $label): ?><option value="<?= e($val) ?>" <?= $talent['minat'] === $val ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group"><label>Hobi dan kesukaan</label><input type="text" name="hobbies" value="<?= e($talent['hobbies']) ?>" required></div>
                        </div>
                        <div class="form-group"><label>Ceritakan dirimu</label><textarea name="bio" required rows="4"><?= e($talent['bio']) ?></textarea></div>
                        <button type="submit" class="btn btn-primary">Simpan profil</button>
                    </form>
                </div>

                <?php $galeriTambahan = galeri_tambahan($pdo, (int) $talent['id']); $galeriSisa = galeri_sisa($pdo, $talent); ?>
                <div class="kartu lebar">
                    <h3>Foto lain di profil</h3>
                    <p class="ket">Maksimal <?= GALERI_MAKS ?> foto termasuk foto profil. Customer bisa menggeser foto-foto ini di profilmu. Jangan pasang foto yang memperlihatkan nomor HP, akun media sosial, atau foto orang lain.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:12px;margin:10px 0 14px">
                        <?php foreach ($galeriTambahan as $gf): ?>
                            <div style="width:110px;text-align:center">
                                <img src="<?= e($gf['jalur']) ?>" alt="" style="width:110px;height:138px;object-fit:cover;border-radius:12px;display:block">
                                <form method="post" style="margin-top:6px"><?= csrf_field() ?><input type="hidden" name="action" value="galeri_utama"><input type="hidden" name="foto_id" value="<?= (int) $gf['id'] ?>"><button class="btn btn-sm" style="width:100%">Jadikan utama</button></form>
                                <form method="post" style="margin-top:4px" onsubmit="return confirm('Hapus foto ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="galeri_hapus"><input type="hidden" name="foto_id" value="<?= (int) $gf['id'] ?>"><button class="btn btn-sm" style="width:100%">Hapus</button></form>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$galeriTambahan): ?><p class="ket" style="margin:0">Belum ada foto tambahan.</p><?php endif; ?>
                    </div>
                    <?php if ($galeriSisa > 0): ?>
                        <form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                            <?= csrf_field() ?><input type="hidden" name="action" value="galeri_tambah">
                            <input type="file" name="galeri_foto" accept="image/png,image/jpeg,image/webp" required>
                            <button type="submit" class="btn btn-primary">Tambah foto (sisa <?= $galeriSisa ?>)</button>
                        </form>
                    <?php else: ?>
                        <p class="ket">Sudah <?= GALERI_MAKS ?> foto. Hapus salah satu kalau mau mengganti.</p>
                    <?php endif; ?>
                </div>

                <div class="kartu">
                    <h3>Info akun</h3>
                    <p class="ket">Email dan nomor ini dipakai tim kami untuk menghubungimu.</p>
                    <div class="info-baris"><span>Email</span><span><?= e($talent['email']) ?></span></div>
                    <div class="info-baris"><span>WhatsApp</span><span><?= e($talent['phone']) ?></span></div>
                    <div class="info-baris" style="border-bottom:none"><span>Bergabung</span><span><?= date('d M Y', strtotime($talent['created_at'])) ?></span></div>
                </div>

                <div class="kartu">
                    <h3>Ganti password</h3>
                    <p class="ket">Minimal 8 karakter. Kalau kamu baru dapat sandi sementara dari tim kami, ganti di sini sekarang.</p>
                    <?php if ($passwordErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($passwordErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_password">
                        <div class="form-group"><label>Password saat ini</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                        <div class="form-group"><label>Password baru</label><input type="password" name="new_password" minlength="8" required autocomplete="new-password"></div>
                        <div class="form-group"><label>Ulangi password baru</label><input type="password" name="new_password_confirm" minlength="8" required autocomplete="new-password"></div>
                        <button type="submit" class="btn btn-outline btn-block">Ganti password</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================== OFFLINE DATE ===================== -->
        <div class="dt-pane" id="pane-offline">
            <div class="grid2">
                <div class="kartu off-kartu">
                    <div class="off-kepala">
                        <h3>Rental pacar</h3>
                        <?php if ($offStatus['aktif']): ?>
                            <span class="chip hijau"><i></i>Menerima pesanan</span>
                        <?php elseif ($offStatus['terdaftar']): ?>
                            <span class="chip kuning"><i></i>Dijeda</span>
                        <?php elseif ($offStatus['boleh_daftar']): ?>
                            <span class="chip hijau"><?= dt_ikon('cek') ?>Kamu memenuhi syarat</span>
                        <?php else: ?>
                            <span class="chip redup"><?= dt_ikon('kunci') ?><?= $offStatus['kode'] === 'dicabut' ? 'Dinonaktifkan admin' : 'Belum terbuka' ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="ket">Menemani customer secara langsung, misalnya ke kondangan, acara keluarga, atau sekadar jalan dan makan. Khusus talent yang identitasnya sudah dicocokkan dengan KTP, supaya customer dan kamu sama-sama merasa aman.</p>

                    <?php if ($offStatus['boleh_daftar']): ?>
                        <form method="post" class="off-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="offline_daftar">
                            <div class="form-group">
                                <label for="offTarifDaftar">Tarif offline per jam (Rp)</label>
                                <input type="text" id="offTarifDaftar" name="offline_rate_per_hour" inputmode="numeric" autocomplete="off" value="<?= (int) ($talent['offline_rate_per_hour'] ?? 0) > 0 ? (int) $talent['offline_rate_per_hour'] : '' ?>" placeholder="150000" required>
                                <p class="form-note">Minimal <?= e(format_rupiah(MIN_OFFLINE_RATE_PER_HOUR)) ?> per jam. Durasi pesanan 2, 4, 6, atau 8 jam. Transportasi, makan, dan tiket masuk ditanggung customer di luar tarif ini.</p>
                            </div>
                            <fieldset class="off-aturan">
                                <legend>Setujui aturannya satu per satu</legend>
                                <?php foreach (OFFLINE_ATURAN as $kunciAturan => $teksAturan): ?>
                                    <label class="off-cek">
                                        <input type="checkbox" name="setuju[<?= e($kunciAturan) ?>]" value="1" required>
                                        <span><?= e($teksAturan) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <button type="submit" class="dt-tombol utama">Daftar rental pacar</button>
                        </form>
                    <?php elseif ($offStatus['terdaftar']): ?>
                        <div class="off-info">
                            <?php if ($offStatus['aktif']): ?>
                                Profilmu tampil di <a href="/rental-offline.php#offline-<?= (int) $talent['id'] ?>" target="_blank" rel="noopener">halaman Rental Pacar</a> dengan tarif <b><?= e(format_rupiah((int) $talent['offline_rate_per_hour'])) ?></b> per jam.
                            <?php else: ?>
                                Pesanan offline sedang kamu jeda, jadi profilmu tidak tampil di halaman Rental Pacar. Centang lagi di bawah kalau sudah siap.
                            <?php endif; ?>
                        </div>
                        <form method="post" class="off-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_offline">
                            <label class="off-cek off-sakelar">
                                <input type="checkbox" name="offline_available" value="1"<?= $offStatus['aktif'] ? ' checked' : '' ?>>
                                <span>Terima pesanan offline</span>
                            </label>
                            <div class="form-group">
                                <label for="offTarifAtur">Tarif offline per jam (Rp)</label>
                                <input type="text" id="offTarifAtur" name="offline_rate_per_hour" inputmode="numeric" autocomplete="off" value="<?= (int) ($talent['offline_rate_per_hour'] ?? 0) ?>" required>
                                <p class="form-note">Minimal <?= e(format_rupiah(MIN_OFFLINE_RATE_PER_HOUR)) ?> per jam.</p>
                            </div>
                            <button type="submit" class="dt-tombol utama">Simpan pengaturan</button>
                        </form>
                        <details class="off-rincian">
                            <summary>Aturan yang kamu setujui</summary>
                            <ul>
                                <?php foreach (OFFLINE_ATURAN as $teksAturan): ?><li><?= e($teksAturan) ?></li><?php endforeach; ?>
                            </ul>
                        </details>
                        <details class="off-rincian">
                            <summary>Keluar dari rental pacar</summary>
                            <p>Profilmu hilang dari halaman Rental Pacar. Pesanan yang sudah masuk tetap berjalan, jadi kabari admin kalau ada yang perlu dibatalkan. Kamu bisa mendaftar lagi kapan saja.</p>
                            <form method="post" onsubmit="return confirm('Keluar dari rental pacar?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="offline_keluar">
                                <button type="submit" class="dt-tombol kecil">Ya, keluar</button>
                            </form>
                        </details>
                    <?php else: ?>
                        <div class="off-kunci">
                            <?= dt_ikon('kunci') ?>
                            <div>
                                <b><?= e($offJudulKunci) ?></b>
                                <p><?= e(offline_pesan_tolak($offStatus['kode'], $offCabut['alasan'] ?? null)) ?></p>
                                <?php if (in_array($offStatus['kode'], ['ktp_belum', 'ktp_ditolak'], true)): ?>
                                    <a class="dt-tombol kecil utama off-aksi" href="#identitas">Unggah KTP sekarang</a>
                                <?php elseif ($offStatus['kode'] === 'dicabut'): ?>
                                    <a class="dt-tombol kecil off-aksi" target="_blank" rel="noopener" href="https://wa.me/<?= e(TALENT_WHATSAPP) ?>?text=<?= rawurlencode('Halo admin TemanCerita, saya ' . ($talent['name'] ?? '') . '. Saya mau menanyakan akses rental pacar saya.') ?>">Hubungi admin</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($offStatus['kode'] !== 'dicabut'): ?>
                            <ol class="off-tahap">
                                <li class="<?= $disetujui ? 'selesai' : 'sekarang' ?>">Akun disetujui</li>
                                <li class="<?= ktp_terverifikasi($talent) ? 'selesai' : ($disetujui ? 'sekarang' : '') ?>">KTP terverifikasi<?= ktp_status($talent) === KTP_MENUNGGU ? ', sedang diperiksa' : '' ?></li>
                                <li>Daftar rental pacar di tab ini</li>
                            </ol>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="kartu">
                    <h3>Order offline</h3>
                    <p class="ket">Semua order, termasuk offline, dikelola di tab Order.</p>
                    <?php $adaOffline = false; ?>
                    <?php foreach ($orders as $o): if (($o['service_type'] ?? 'online') !== 'offline') { continue; } $adaOffline = true; ?>
                        <div class="o-baris">
                            <div class="o-info">
                                <strong>#<?= (int) $o['id'] ?> · <?= e($o['customer_name']) ?></strong>
                                <div class="o-meta"><?= e(durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))) ?><br><small><?= date('d M Y H:i', strtotime($o['created_at'])) ?></small></div>
                            </div>
                            <div class="o-uang">
                                <b><?= e(format_rupiah((int) ($o['harga_asli'] ?? $o['total_price']))) ?></b>
                                <span class="chip <?= $o['status'] === 'completed' ? 'hijau' : ($o['status'] === 'pending' ? 'kuning' : 'redup') ?>" style="margin-top:6px"><?= $o['status'] === 'completed' ? 'Selesai' : ($o['status'] === 'pending' ? 'Menunggu' : 'Dibatalkan') ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$adaOffline): ?><p class="kosong">Belum ada order offline.</p><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
</div>

<script>
(function () {
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var bar = document.getElementById('dtTabs');
    var panes = document.querySelectorAll('.dt-pane');
    var seenSent = false;

    function bukaTab(nama, simpanHash) {
        /* Alamat yang menunjuk bagian di luar tab (misalnya #identitas) tetap
           membuka Beranda, tapi halamannya tidak digulir ke deretan tab supaya
           guliran bawaan browser ke bagian itu tidak tertimpa. */
        var adaPane = !!document.getElementById('pane-' + nama);
        if (!adaPane) { nama = 'beranda'; }
        bar.querySelectorAll('button').forEach(function (b) { b.classList.toggle('aktif', b.dataset.pane === nama); });
        panes.forEach(function (p) { p.classList.toggle('aktif', p.id === 'pane-' + nama); });
        if (simpanHash) { history.replaceState(null, '', '#' + nama); }
        var aktif = bar.querySelector('button.aktif');
        if (adaPane && aktif && aktif.scrollIntoView) { aktif.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' }); }
        if (nama === 'order' && !seenSent) {
            seenSent = true;
            var fd = new FormData();
            fd.append('csrf_token', CSRF);
            fd.append('action', 'orders_seen');
            fetch('dashboard-talent.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function () { document.querySelectorAll('.js-baru-pill').forEach(function (el) { el.remove(); }); })
                .catch(function () {});
        }
    }
    bar.addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        bukaTab(btn.dataset.pane, true);
    });
    document.querySelectorAll('.js-ke-tab').forEach(function (a) {
        a.addEventListener('click', function (e) {
            /* Tautan ke bagian di luar tab, misalnya kartu Verifikasi identitas,
               dibiarkan bekerja seperti tautan biasa. */
            if (!document.getElementById('pane-' + a.dataset.pane)) { return; }
            e.preventDefault();
            bukaTab(a.dataset.pane, true);
            window.scrollTo({ top: bar.offsetTop - 70, behavior: 'smooth' });
        });
    });
    bukaTab((location.hash || '#beranda').replace('#', ''), false);
    window.addEventListener('hashchange', function () { bukaTab((location.hash || '#beranda').replace('#', ''), false); });

    var filter = document.getElementById('orderFilter');
    if (filter) {
        filter.addEventListener('click', function (e) {
            var btn = e.target.closest('button');
            if (!btn) return;
            filter.querySelectorAll('button').forEach(function (b) { b.classList.toggle('aktif', b === btn); });
            var st = btn.dataset.status, n = 0;
            document.querySelectorAll('#orderList .o-baris').forEach(function (row) {
                var tampil = st === 'all' || row.dataset.status === st;
                row.style.display = tampil ? '' : 'none';
                if (tampil) n++;
            });
            var kosong = document.getElementById('orderKosong');
            if (kosong) kosong.style.display = n === 0 ? '' : 'none';
        });
    }

    var tabel = document.querySelector('.jadwal-tabel');
    if (tabel) {
        function segarkan() {
            tabel.querySelectorAll('tr').forEach(function (tr) {
                var cb = tr.querySelector('input[type=checkbox]');
                tr.classList.toggle('mati', !cb.checked);
            });
        }
        tabel.addEventListener('change', function (e) { if (e.target.type === 'checkbox') segarkan(); });
        function isi(hariList, mulai, selesai) {
            tabel.querySelectorAll('tr').forEach(function (tr) {
                var h = parseInt(tr.dataset.hari, 10);
                var cb = tr.querySelector('input[type=checkbox]');
                var aktif = hariList.indexOf(h) !== -1;
                cb.checked = aktif;
                if (aktif) {
                    tr.querySelector('input[name^=mulai]').value = mulai;
                    tr.querySelector('input[name^=selesai]').value = selesai;
                }
            });
            segarkan();
        }
        document.querySelectorAll('.jadwal-cepat button').forEach(function (b) {
            b.addEventListener('click', function () {
                var m = b.dataset.cepat;
                if (m === 'malam') isi([1, 2, 3, 4, 5, 6, 7], '20:00', '02:00');
                else if (m === 'kerja') isi([1, 2, 3, 4, 5], '19:00', '23:00');
                else if (m === 'akhirpekan') isi([6, 7], '10:00', '22:00');
                else isi([], '', '');
            });
        });
    }

    var formLayanan = document.getElementById('formLayanan');
    if (formLayanan) {
        formLayanan.addEventListener('submit', function (e) {
            if (!formLayanan.querySelector('input[name="services[]"]:checked')) {
                e.preventDefault();
                alert('Pilih minimal satu layanan yang bisa kamu tangani.');
            }
        });
    }

    var fotoInput = document.getElementById('dPhotoInput');
    if (fotoInput) {
        fotoInput.addEventListener('change', function () {
            var f = fotoInput.files && fotoInput.files[0];
            if (!f) return;
            var img = document.getElementById('dPhotoPreview');
            var teks = document.getElementById('dUploadText');
            img.src = URL.createObjectURL(f);
            img.style.display = 'block';
            if (teks) teks.style.display = 'none';
        });
    }
})();
</script>
<script src="assets/js/bagikan-profil.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/bagikan-profil.js') ?>" defer></script>
<script>
/* Konfirmasi terakhir sebelum rekening dikunci. Isinya ditampilkan apa
   adanya supaya salah ketik ketahuan sebelum terlambat. */
function rekKonfirmasi(f) {
    var nomor = (f.nomor.value || '').replace(/[\s.\-]+/g, '');
    if (!/^[0-9]{6,30}$/.test(nomor)) {
        alert('Nomor rekening atau e-wallet harus angka saja, 6 sampai 30 digit.');
        f.nomor.focus();
        return false;
    }
    return confirm('Simpan dan kunci rekening ini?\n\n' + f.metode.value + '\n' + nomor + '\na.n. ' + f.atas_nama.value.trim() + '\n\nSetelah disimpan, rekening tidak bisa kamu ganti sendiri.');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
