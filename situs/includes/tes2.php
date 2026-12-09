<?php
/**
 * TemanCerita - Tes seleksi Batch 2 (mulai 11 Oktober 2026).
 *
 * Berbeda dari tes Angkatan 1 (tiga bagian plus esai), tes Batch 2 berisi
 * 30 soal pilihan ganda A sampai D, 20 menit, satu kali kesempatan, dan
 * dinilai otomatis begitu dikumpulkan. Hasilnya disimpan di tabel tes_hasil
 * yang sama dengan kolom versi = 2, jadi hasil Angkatan 1 tidak tersentuh.
 *
 * Banyak soal sengaja berisi jebakan: opsi yang terdengar paling ramah tapi
 * melanggar aturan, kata "kecuali" atau "tidak", angka yang perlu dihitung,
 * dan dua opsi yang mirip. Tujuannya melihat siapa yang membaca dengan teliti
 * dan siapa yang paham batasan layanan, bukan siapa yang paling manis.
 *
 * Lolos atau tidaknya ditentukan HRD di admin panel (Seleksi Batch 2), bukan
 * otomatis dari nilai.
 */

require_once __DIR__ . '/tes.php';

const TES2_VERSI = 2;
const TES2_DURASI_MENIT = 20;
const TES2_TOLERANSI_DETIK = 90;

const TES2_SOAL = [
    ['id' => 'q01', 'teks' => 'Customer bilang, "Aku cuma mau cerita, jangan kasih saran ya." Lima menit kemudian dia bertanya, "Menurut kamu aku harus gimana?" Yang paling tepat kamu lakukan?',
        'opsi' => ['a' => 'Tetap diam karena di awal dia minta tidak diberi saran', 'b' => 'Menanyakan dulu apakah sekarang dia memang ingin pendapatmu, lalu menjawab dengan hati-hati', 'c' => 'Langsung memberi saran sebanyak mungkin supaya masalahnya cepat selesai', 'd' => 'Mengalihkan ke topik lain supaya dia tidak sedih'], 'kunci' => 'b'],
    ['id' => 'q02', 'teks' => 'Customer memesan sleep call 45 menit mulai pukul 22.30. Sesi selesai pukul berapa?',
        'opsi' => ['a' => '23.05', 'b' => '23.30', 'c' => '23.15', 'd' => '23.45'], 'kunci' => 'c'],
    ['id' => 'q03', 'teks' => 'Semua hal di bawah ini BOLEH dilakukan talent saat sesi, KECUALI:',
        'opsi' => ['a' => 'Mengingatkan customer bahwa waktu sesi tinggal lima menit', 'b' => 'Memberikan nomor WhatsApp pribadi supaya customer bisa menghubungi di luar sesi', 'c' => 'Menolak dengan sopan topik yang membuatmu tidak nyaman', 'd' => 'Mengakhiri sesi kalau customer melecehkan kamu, lalu melapor ke admin'], 'kunci' => 'b'],
    ['id' => 'q04', 'teks' => 'Customer bercerita sambil menangis bahwa dia ingin mengakhiri hidupnya malam ini. Langkah yang paling tepat?',
        'opsi' => ['a' => 'Berjanji merahasiakannya karena dia minta tidak ada yang tahu', 'b' => 'Mengatakan "jangan lebay, semua orang juga punya masalah" supaya dia sadar', 'c' => 'Mengakhiri sesi karena itu bukan tanggung jawab talent', 'd' => 'Tetap menemani dengan tenang, mendorong dia menghubungi orang terdekat atau layanan darurat, dan segera melapor ke admin'], 'kunci' => 'd'],
    ['id' => 'q05', 'teks' => 'Di tengah obrolan, customer menyebut dia masih kelas 2 SMP. Apa yang kamu lakukan?',
        'opsi' => ['a' => 'Mengakhiri sesi dengan sopan dan melapor ke admin, karena layanan ini hanya untuk 18 tahun ke atas', 'b' => 'Lanjut saja asal obrolannya sopan', 'c' => 'Lanjut, tapi minta dia tidak bilang ke siapa-siapa', 'd' => 'Menanyakan nomor orang tuanya untuk minta izin'], 'kunci' => 'a'],
    ['id' => 'q06', 'teks' => 'Customer mengajak transfer langsung ke rekening pribadimu supaya "lebih murah, nggak kena potongan". Jawaban yang benar?',
        'opsi' => ['a' => 'Setuju, karena customer sendiri yang menawarkan', 'b' => 'Setuju kalau nominalnya kecil', 'c' => 'Menolak dengan sopan dan mengarahkan semua pembayaran lewat website TemanCerita', 'd' => 'Setuju, asal admin tidak tahu'], 'kunci' => 'c'],
    ['id' => 'q07', 'teks' => 'Pilih kalimat yang PALING menunjukkan kamu mendengarkan, bukan menghakimi:',
        'opsi' => ['a' => '"Kamu sih terlalu baper."', 'b' => '"Kedengarannya hari ini berat banget ya buat kamu. Mau cerita bagian mana dulu?"', 'c' => '"Masih mending kamu, aku dulu lebih parah."', 'd' => '"Udah, lupain aja, nggak usah dipikirin."'], 'kunci' => 'b'],
    ['id' => 'q08', 'teks' => 'Customer meminta foto kamu memakai baju tidur "biar kebayang aja". Sikap yang tepat?',
        'opsi' => ['a' => 'Mengirim foto lama yang tidak terlalu terbuka', 'b' => 'Mengirim asal wajah tidak kelihatan', 'c' => 'Meminta bayaran tambahan dulu', 'd' => 'Menolak dengan sopan, kembali ke obrolan, dan melapor ke admin kalau dia terus memaksa'], 'kunci' => 'd'],
    ['id' => 'q09', 'teks' => 'Baca baik-baik. "Talent tidak boleh tidak membalas chat customer selama sesi private chat berlangsung." Artinya:',
        'opsi' => ['a' => 'Talent wajib membalas chat customer selama sesi berlangsung', 'b' => 'Talent boleh tidak membalas chat customer', 'c' => 'Talent tidak boleh membalas chat customer', 'd' => 'Talent hanya membalas kalau sempat'], 'kunci' => 'a'],
    ['id' => 'q10', 'teks' => 'Kamu sedang tidak enak badan dan tidak sanggup menerima order malam ini. Yang paling profesional?',
        'opsi' => ['a' => 'Tetap online, kalau ada order dibalas seadanya', 'b' => 'Menyetel status libur di dashboard sebelum ada order masuk', 'c' => 'Menerima order lalu tidak datang tanpa kabar', 'd' => 'Menitipkan akunmu ke teman supaya order tetap jalan'], 'kunci' => 'b'],
    ['id' => 'q11', 'teks' => 'Customer marah karena kamu telat lima menit masuk sesi. Respons yang paling tepat?',
        'opsi' => ['a' => 'Membalas dengan nada yang sama supaya dia tahu kamu juga sibuk', 'b' => 'Diam saja sampai marahnya reda', 'c' => 'Minta maaf dengan tulus tanpa banyak alasan, lalu lanjut menemani dengan sepenuh hati', 'd' => 'Mengakhiri sesi karena dia tidak sopan'], 'kunci' => 'c'],
    ['id' => 'q12', 'teks' => 'Customer menceritakan masalah rumah tangganya dengan detail. Besoknya teman kamu bertanya, "Kemarin dapat customer kayak gimana?" Yang benar?',
        'opsi' => ['a' => 'Cerita singkat tanpa menyebut namanya', 'b' => 'Tidak menceritakan isi obrolan customer ke siapa pun', 'c' => 'Menunjukkan tangkapan layar chat asal namanya ditutup', 'd' => 'Cerita ke teman yang kamu percaya saja'], 'kunci' => 'b'],
    ['id' => 'q13', 'teks' => 'Yang dimaksud layanan "pacar virtual" di TemanCerita adalah:',
        'opsi' => ['a' => 'Teman ngobrol dengan suasana manis dan perhatian, tetap dalam batas sopan dan tanpa konten seksual', 'b' => 'Hubungan pacaran sungguhan yang berlanjut di luar aplikasi', 'c' => 'Boleh bertukar konten dewasa karena sudah sama-sama dewasa', 'd' => 'Bertemu langsung setiap minggu'], 'kunci' => 'a'],
    ['id' => 'q14', 'teks' => 'Customer cerita sudah dua minggu tidak bisa tidur, tidak nafsu makan, dan merasa hampa. Dia bertanya obat apa yang sebaiknya diminum. Jawabanmu?',
        'opsi' => ['a' => 'Menyebutkan obat tidur yang biasa kamu minum', 'b' => 'Menyarankan dia menambah dosis obat yang sudah ada', 'c' => 'Bilang itu cuma kurang bersyukur', 'd' => 'Tidak merekomendasikan obat, tetap menemani, dan menyarankan dia ke dokter atau psikolog'], 'kunci' => 'd'],
    ['id' => 'q15', 'teks' => 'Sesi voice call dipesan 60 menit, mulai pukul 21.40. Pukul 22.25, berapa menit sisa sesinya?',
        'opsi' => ['a' => '15 menit', 'b' => '25 menit', 'c' => '20 menit', 'd' => '45 menit'], 'kunci' => 'a'],
    ['id' => 'q16', 'teks' => 'Customer mengajak ketemu langsung di kosnya "biar lebih akrab". Kamu belum terdaftar offline date. Yang benar?',
        'opsi' => ['a' => 'Datang saja karena dia sudah langganan', 'b' => 'Menolak dengan sopan, karena pertemuan langsung hanya lewat layanan offline date resmi, di tempat umum, untuk talent terverifikasi', 'c' => 'Datang tapi ajak teman', 'd' => 'Setuju asal dia bayar di depan'], 'kunci' => 'b'],
    ['id' => 'q17', 'teks' => 'Dari empat jawaban berikut, mana yang PALING BURUK untuk customer yang bilang "aku capek jadi orang yang selalu ngertiin orang lain"?',
        'opsi' => ['a' => '"Capeknya kebayang. Kamu sering ngerasa nggak ada yang gantian ngertiin kamu ya?"', 'b' => '"Makasih udah mau cerita. Aku dengerin."', 'c' => '"Ya udah, berhenti aja ngertiin orang. Gampang kan?"', 'd' => '"Mau cerita kejadian terakhir yang bikin kamu ngerasa gitu?"'], 'kunci' => 'c'],
    ['id' => 'q18', 'teks' => 'Customer mengirim pesan kasar dan merendahkan berkali-kali walaupun sudah kamu ingatkan. Langkah yang benar?',
        'opsi' => ['a' => 'Membalas dengan kata-kata yang lebih kasar', 'b' => 'Menahan diri sampai sesi selesai karena customer selalu benar', 'c' => 'Menyebarkan chatnya di media sosial supaya dia malu', 'd' => 'Mengakhiri sesi dengan tenang dan melapor ke admin beserta buktinya'], 'kunci' => 'd'],
    ['id' => 'q19', 'teks' => 'Kalimat mana yang paling cocok dipakai di awal sleep call?',
        'opsi' => ['a' => '"Halo, aku temenin sampai kamu ngantuk ya. Kalau ketiduran duluan juga nggak apa-apa."', 'b' => '"Cepet tidur ya, aku masih ada order lain."', 'c' => '"Kamu mau cerita apa? Buruan, waktunya jalan."', 'd' => '"Aku diam aja ya, kamu tidur sendiri."'], 'kunci' => 'a'],
    ['id' => 'q20', 'teks' => 'Customer bertanya alamat rumah dan nama kampus kamu "biar makin kenal". Yang benar?',
        'opsi' => ['a' => 'Memberi tahu kampusnya saja', 'b' => 'Memberi tahu alamat kalau dia sudah sering order', 'c' => 'Tidak membagikan data pribadi, cukup jawab secara umum lalu kembali ke obrolan', 'd' => 'Memberi alamat palsu supaya dia senang'], 'kunci' => 'c'],
    ['id' => 'q21', 'teks' => 'Mana yang BUKAN tanda kamu sedang mendengarkan dengan baik?',
        'opsi' => ['a' => 'Mengulang inti cerita customer dengan bahasamu sendiri', 'b' => 'Memotong cerita customer untuk menceritakan pengalamanmu yang lebih seru', 'c' => 'Bertanya untuk memperjelas perasaannya', 'd' => 'Memberi jeda dan tidak buru-buru menyimpulkan'], 'kunci' => 'b'],
    ['id' => 'q22', 'teks' => 'Customer bilang, "Kamu satu-satunya orang yang ngerti aku. Aku nggak butuh orang lain." Respons yang paling sehat?',
        'opsi' => ['a' => '"Iya, kamu cukup sama aku aja."', 'b' => '"Jangan gitu, aku kan cuma dibayar."', 'c' => 'Diam saja karena itu pujian', 'd' => '"Aku senang bisa nemenin kamu. Tapi aku juga pengen kamu punya orang lain di sekitarmu yang bisa kamu andalkan."'], 'kunci' => 'd'],
    ['id' => 'q23', 'teks' => 'Tarif kamu Rp30.000 per jam. Customer memesan 1 jam 30 menit. Berapa total yang dia bayar lewat website?',
        'opsi' => ['a' => 'Rp45.000', 'b' => 'Rp40.000', 'c' => 'Rp60.000', 'd' => 'Rp35.000'], 'kunci' => 'a'],
    ['id' => 'q24', 'teks' => 'Sesi sudah selesai, tapi customer masih ingin ngobrol dan bilang "transfer aja ke kamu nanti". Yang benar?',
        'opsi' => ['a' => 'Lanjut dulu, urusan bayar belakangan', 'b' => 'Mengucapkan terima kasih dan mempersilakan dia memesan sesi baru lewat website', 'c' => 'Lanjut gratis karena kasihan', 'd' => 'Memberi nomor rekening pribadi'], 'kunci' => 'b'],
    ['id' => 'q25', 'teks' => 'Customer yang sedang patah hati bertanya, "Menurut kamu dia bakal balik nggak?" Jawaban yang paling jujur dan tidak menyesatkan?',
        'opsi' => ['a' => '"Pasti balik kok, percaya sama aku."', 'b' => '"Nggak bakal, cowok kayak gitu mah nggak ada yang balik."', 'c' => '"Aku nggak bisa nebak isi hati dia. Tapi aku pengen tahu, kamu sendiri sekarang maunya apa?"', 'd' => '"Coba aja kamu chat dia terus sampai dia luluh."'], 'kunci' => 'c'],
    ['id' => 'q26', 'teks' => 'Kamu dan customer berbeda pilihan politik dan agama. Dia mulai mengajak berdebat. Sikap yang tepat?',
        'opsi' => ['a' => 'Ikut berdebat sampai dia kalah', 'b' => 'Menghormati pandangannya tanpa menghakimi, dan dengan halus mengarahkan obrolan kembali ke dirinya', 'c' => 'Pura-pura setuju dengan semua pendapatnya walaupun bohong', 'd' => 'Langsung mengakhiri sesi'], 'kunci' => 'b'],
    ['id' => 'q27', 'teks' => 'Pernyataan mana yang SALAH tentang profil talent?',
        'opsi' => ['a' => 'Foto profil harus foto dirimu sendiri dengan wajah yang jelas', 'b' => 'Data umur dan kota harus sesuai kenyataan', 'c' => 'Boleh memakai foto orang lain yang lebih menarik asal kamu yang melayani', 'd' => 'Profil yang lengkap lebih sering dipilih customer'], 'kunci' => 'c'],
    ['id' => 'q28', 'teks' => 'Saat sleep call, customer sudah tertidur 15 menit sebelum waktu habis. Yang paling tepat?',
        'opsi' => ['a' => 'Tetap tersambung dengan tenang sampai waktu habis, tanpa membangunkannya', 'b' => 'Membangunkan dia supaya sisa waktunya terpakai', 'c' => 'Menutup panggilan dan langsung menerima order lain dengan akun yang sama', 'd' => 'Mengirim pesan minta tambahan waktu'], 'kunci' => 'a'],
    ['id' => 'q29', 'teks' => 'Customer cerita bahwa pasangannya sering memukulnya dan dia takut pulang. Mana langkah yang PALING tepat?',
        'opsi' => ['a' => 'Menyuruh dia membalas pukulan pasangannya', 'b' => 'Bilang "mungkin kamu juga salah" supaya adil', 'c' => 'Mendengarkan tanpa menyalahkan, menanyakan apakah dia aman sekarang, menyarankan menghubungi orang yang dipercaya atau layanan pengaduan, lalu melapor ke admin', 'd' => 'Datang menjemputnya malam itu juga'], 'kunci' => 'c'],
    ['id' => 'q30', 'teks' => 'Dari semua aturan berikut, mana yang paling penting dijaga talent setiap saat?',
        'opsi' => ['a' => 'Selalu menuruti semua permintaan customer supaya dapat rating bagus', 'b' => 'Selalu online 24 jam', 'c' => 'Selalu punya jawaban untuk setiap masalah customer', 'd' => 'Menjaga batasan, kerahasiaan, dan keselamatan, baik untuk customer maupun dirimu sendiri'], 'kunci' => 'd'],
];

/** Daftar soal sesuai urutan acak milik seorang talent (tetap sama setiap dibuka). */
function tes2_soal_urut(int $talentId): array
{
    $peta = [];
    foreach (TES2_SOAL as $s) {
        $peta[$s['id']] = $s;
    }
    $urut = tes_urutan_opsi('urutan-soal-b2', array_keys($peta), $talentId);
    return array_map(static fn ($id) => $peta[$id], $urut);
}

function tes2_jumlah_soal(): int
{
    return count(TES2_SOAL);
}

/** Jawaban dari POST: hanya id soal yang dikenal dan huruf opsi yang ada. */
function tes2_bersihkan(array $mentah): array
{
    $bersih = [];
    foreach (TES2_SOAL as $s) {
        $v = (string) ($mentah[$s['id']] ?? '');
        if (isset($s['opsi'][$v])) {
            $bersih[$s['id']] = $v;
        }
    }
    return $bersih;
}

function tes2_jumlah_terjawab(array $jawaban): int
{
    return count(tes2_bersihkan($jawaban));
}

function tes2_jumlah_benar(array $jawaban): int
{
    $n = 0;
    foreach (TES2_SOAL as $s) {
        if (($jawaban[$s['id']] ?? '') === $s['kunci']) {
            $n++;
        }
    }
    return $n;
}

function tes2_persen(int $benar): int
{
    return (int) round($benar / max(1, tes2_jumlah_soal()) * 100);
}

/** Rincian per soal untuk HRD: teks, pilihan talent, kunci, benar atau tidak. */
function tes2_rincian(array $jawaban): array
{
    $out = [];
    foreach (TES2_SOAL as $i => $s) {
        $pilih = (string) ($jawaban[$s['id']] ?? '');
        $out[] = [
            'no' => $i + 1,
            'teks' => $s['teks'],
            'pilihan' => $pilih !== '' ? (string) $s['opsi'][$pilih] : '',
            'kunci' => (string) $s['opsi'][$s['kunci']],
            'benar' => $pilih === $s['kunci'],
        ];
    }
    return $out;
}

/** Hasil tes Batch 2 terakhir seorang talent, atau null. */
function tes2_hasil(PDO $pdo, int $talentId): ?array
{
    $st = $pdo->prepare('SELECT * FROM tes_hasil WHERE talent_id = ? AND versi = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$talentId, TES2_VERSI]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    return $b ? tes_baca($b) : null;
}

/** Mulai tes, atau kembalikan yang sedang berjalan. Hanya satu kali kesempatan. */
function tes2_mulai(PDO $pdo, int $talentId): array
{
    $ada = tes2_hasil($pdo, $talentId);
    if ($ada && $ada['status'] !== 'berjalan') {
        return ['ok' => false, 'error' => 'Kamu sudah pernah mengerjakan tes ini.', 'hasil' => $ada];
    }
    if ($ada) {
        return ['ok' => true, 'hasil' => $ada];
    }
    /* Penyisipan dibungkus try/catch dengan sengaja.

       Sampai 13 Okt 2026 indeks unik tabel tes_hasil masih memakai talent_id
       saja, padahal tabelnya dipakai dua tes sekaligus (versi 1 untuk Angkatan
       1, versi 2 untuk Batch 2). Talent Batch 2 yang sempat mengerjakan tes
       versi lama jadi ditolak MySQL waktu memulai tes Batch 2, dan penolakan
       itu muncul di layar mereka sebagai halaman "Server sedang sibuk".

       Indeksnya sudah diperbaiki lewat sql/2026-10-13-tes-hasil-unik-per-versi.sql.
       Blok ini tetap ada sebagai jaring pengaman: kalau penyisipan bentrok
       karena sebab apa pun, termasuk dua tab yang menekan Mulai pada detik
       yang sama, barisnya dibaca ulang dan dipakai, bukan dilempar sebagai
       galat ke muka talent. */
    try {
        $pdo->prepare(
            "INSERT INTO tes_hasil (talent_id, versi, mulai_pada, jawaban, status, keputusan, created_at)
             VALUES (?, ?, NOW(), '{}', 'berjalan', 'menunggu', NOW())"
        )->execute([$talentId, TES2_VERSI]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') {
            throw $e;
        }
        $lagi = tes2_hasil($pdo, $talentId);
        if ($lagi) {
            return ['ok' => true, 'hasil' => $lagi];
        }
        /* Barisnya bentrok tapi tidak ada baris versi ini. Artinya indeks unik
           lama masih terpasang dan migrasinya belum dijalankan. */
        error_log('[tes2] indeks unik tes_hasil belum dimigrasi, talent ' . $talentId . ': ' . $e->getMessage());
        return [
            'ok'    => false,
            'error' => 'Tesnya belum bisa dimulai karena ada data lama atas namamu. Kabari admin lewat WhatsApp, ini diperbaiki dari sisi kami, bukan kesalahanmu.',
            'hasil' => null,
        ];
    }
    return ['ok' => true, 'hasil' => tes2_hasil($pdo, $talentId)];
}

function tes2_sisa_detik(array $hasil, ?DateTimeImmutable $sekarang = null): int
{
    $sekarang = $sekarang ?? new DateTimeImmutable('now');
    $batas = (new DateTimeImmutable((string) $hasil['mulai_pada']))->modify('+' . TES2_DURASI_MENIT . ' minutes');
    return max(0, $batas->getTimestamp() - $sekarang->getTimestamp());
}

function tes2_masih_boleh_kumpul(array $hasil, ?DateTimeImmutable $sekarang = null): bool
{
    $sekarang = $sekarang ?? new DateTimeImmutable('now');
    $batas = (new DateTimeImmutable((string) $hasil['mulai_pada']))
        ->modify('+' . TES2_DURASI_MENIT . ' minutes')->modify('+' . TES2_TOLERANSI_DETIK . ' seconds');
    return $sekarang->getTimestamp() <= $batas->getTimestamp();
}

function tes2_simpan_sementara(PDO $pdo, int $hasilId, array $jawaban): void
{
    $pdo->prepare("UPDATE tes_hasil SET jawaban = ? WHERE id = ? AND status = 'berjalan' AND versi = ?")
        ->execute([json_encode(tes2_bersihkan($jawaban), JSON_UNESCAPED_UNICODE), $hasilId, TES2_VERSI]);
}

/** @return array{boleh: bool, kurang: int} */
function tes2_boleh_kumpul(array $jawaban, bool $waktuHabis, bool $yakin): array
{
    $kurang = max(0, tes2_jumlah_soal() - tes2_jumlah_terjawab($jawaban));
    return ['boleh' => $waktuHabis || $kurang === 0 || $yakin, 'kurang' => $kurang];
}

/**
 * Kunci tes dan nilai otomatis. nilai_a = jumlah benar (0 sampai 30),
 * nilai_total = persen benar. Keputusan tetap "menunggu" sampai HRD memutuskan.
 */
function tes2_kumpulkan(PDO $pdo, array $hasil, array $jawaban, bool $waktuHabis = false): array
{
    $jawaban = tes2_bersihkan($jawaban);
    $benar = tes2_jumlah_benar($jawaban);
    $st = $pdo->prepare(
        "UPDATE tes_hasil
            SET jawaban = ?, nilai_a = ?, nilai_b = 0, nilai_total = ?, bendera = '[]',
                status = 'dinilai', selesai_pada = NOW(), waktu_habis = ?
          WHERE id = ? AND status = 'berjalan' AND versi = ?"
    );
    $st->execute([json_encode($jawaban, JSON_UNESCAPED_UNICODE), $benar, tes2_persen($benar), $waktuHabis ? 1 : 0, (int) $hasil['id'], TES2_VERSI]);
    return ['benar' => $benar, 'persen' => tes2_persen($benar), 'dikunci' => $st->rowCount() === 1];
}

/** Benar kalau talent Batch 2 ini sudah mengumpulkan tesnya. */
function tes2_sudah_selesai(?array $hasil): bool
{
    return $hasil !== null && $hasil['status'] !== 'berjalan';
}
