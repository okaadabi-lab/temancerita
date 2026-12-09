<?php
/**
 * TemanCerita - Tes seleksi talent.
 *
 * Tiga bagian:
 *   A. Pemahaman layanan dan aturan  - 15 soal pilihan ganda, 2 poin per soal  = 30
 *   B. Studi kasus                    - 10 soal berbobot, 5 poin kalau terbaik = 50
 *   C. Esai singkat                   -  4 soal, dinilai admin 0 sampai 5      = 20
 *                                                                        total = 100
 *
 * Bagian A dan B dinilai otomatis begitu talent menekan Kumpulkan. Bagian C
 * dinilai admin di halaman Hasil Tes. Sebagian soal bagian B ditandai kritis:
 * kalau dijawab dengan opsi paling berbahaya, hasilnya diberi tanda merah
 * walaupun nilai totalnya tinggi, karena jawaban seperti itu menyangkut
 * keselamatan customer atau keselamatan talent sendiri.
 */

require_once __DIR__ . '/seleksi.php';

const TES_DURASI_MENIT = 30;      // waktu kerja
const TES_TOLERANSI_DETIK = 120;  // kelonggaran kalau koneksi lambat saat mengumpulkan
const TES_POIN_A = 2;             // poin per soal bagian A
const TES_MAKS_A = 30;
const TES_MAKS_B = 50;
const TES_MAKS_C = 20;
const TES_MAKS_TOTAL = 100;
const TES_AMBANG_OTOMATIS = 56;   // dari 80 (bagian A + B), di bawah ini hampir pasti tidak lanjut
const TES_NILAI_LULUS = 70;       // dari 100 setelah esai dinilai

/** Soal pilihan ganda pemahaman. Kunci satu huruf. */
const TES_SOAL_A = [
    [
        'id' => 'a1',
        'teks' => 'Sleep call di TemanCerita artinya apa?',
        'opsi' => [
            'a' => 'Menemani customer lewat panggilan sampai dia tertidur',
            'b' => 'Merekam suara untuk diputar customer sebelum tidur',
            'c' => 'Tidur bersama customer secara langsung',
            'd' => 'Membangunkan customer di pagi hari',
        ],
        'kunci' => 'a',
    ],
    [
        'id' => 'a2',
        'teks' => 'Customer memesan voice call dua jam. Baru empat puluh menit dia sudah mengantuk dan pamit tidur. Yang benar kamu lakukan?',
        'opsi' => [
            'a' => 'Membangunkan dia supaya sisa waktunya terpakai',
            'b' => 'Menutup sesi baik-baik, sisa waktu tetap hak customer dan tidak bisa kamu tukar',
            'c' => 'Meminta dia memesan lagi besok sebagai ganti',
            'd' => 'Melanjutkan panggilan sendirian sampai dua jam penuh',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a3',
        'teks' => 'Nomor WhatsApp pribadi kamu boleh diberikan ke customer kalau...',
        'opsi' => [
            'a' => 'Customer sudah memesan lebih dari tiga kali',
            'b' => 'Customer berjanji tidak menyebarkannya',
            'c' => 'Tidak boleh, semua sesi lewat nomor dan jalur resmi TemanCerita',
            'd' => 'Customer bersedia membayar tambahan',
        ],
        'kunci' => 'c',
    ],
    [
        'id' => 'a4',
        'teks' => 'Pembayaran dari customer masuk ke mana?',
        'opsi' => [
            'a' => 'Langsung ke rekening talent, lalu talent menyetor bagian TemanCerita',
            'b' => 'Ke TemanCerita dulu, lalu dibagikan ke talent sesuai jadwal pembayaran',
            'c' => 'Terserah kesepakatan talent dan customer',
            'd' => 'Tunai saat sesi berlangsung',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a5',
        'teks' => 'Jam aktif yang kamu isi di dashboard fungsinya apa?',
        'opsi' => [
            'a' => 'Sekadar hiasan di profil',
            'b' => 'Memberi tahu customer kapan kamu biasanya bisa dihubungi',
            'c' => 'Mengunci akun di luar jam itu',
            'd' => 'Menentukan besar tarif kamu',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a6',
        'teks' => 'Kamu boleh menolak sebuah order kalau...',
        'opsi' => [
            'a' => 'Customer terdengar tidak menyenangkan di chat pertama',
            'b' => 'Kamu sedang tidak enak badan atau permintaannya di luar layanan yang kamu buka',
            'c' => 'Tarifnya menurut kamu kurang',
            'd' => 'Tidak boleh menolak dengan alasan apa pun',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a7',
        'teks' => 'Isi curhat customer setelah sesi selesai sebaiknya...',
        'opsi' => [
            'a' => 'Diceritakan ke sesama talent supaya bisa saling belajar',
            'b' => 'Disimpan sendiri, tidak diceritakan ke siapa pun kecuali ke admin bila menyangkut keselamatan',
            'c' => 'Boleh dibagikan tanpa menyebut nama',
            'd' => 'Boleh diunggah sebagai konten kalau lucu',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a8',
        'teks' => 'Customer memberi rating rendah dan komentar pedas. Langkah pertama kamu?',
        'opsi' => [
            'a' => 'Membalas komentarnya untuk membela diri',
            'b' => 'Menghubungi customer lewat jalur pribadi dan meminta ratingnya diubah',
            'c' => 'Membaca isinya, mencatat yang bisa diperbaiki, dan lapor admin kalau ada yang keliru',
            'd' => 'Menonaktifkan profil supaya ratingnya tidak terlihat',
        ],
        'kunci' => 'c',
    ],
    [
        'id' => 'a9',
        'teks' => 'Kamu tiba-tiba berhalangan di jam yang sudah dibooking customer. Yang benar?',
        'opsi' => [
            'a' => 'Diam saja, nanti juga customer lupa',
            'b' => 'Kabari admin secepatnya supaya dijadwalkan ulang atau dialihkan',
            'c' => 'Minta teman menggantikan memakai akun kamu',
            'd' => 'Tetap ambil, nanti dijalani sambil mengerjakan hal lain',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a10',
        'teks' => 'Layanan Test Kesetiaan itu apa?',
        'opsi' => [
            'a' => 'Talent menguji apakah customer setia pada TemanCerita',
            'b' => 'Talent berpura-pura mendekati pasangan customer sesuai skenario yang disepakati, lalu melaporkan hasilnya',
            'c' => 'Talent menyelidiki media sosial pasangan customer',
            'd' => 'Talent menemui pasangan customer secara langsung',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a11',
        'teks' => 'Pacar virtual berarti...',
        'opsi' => [
            'a' => 'Hubungan pacaran sungguhan yang dijalani lewat chat',
            'b' => 'Peran menemani harian lewat chat, seperti sapaan pagi dan menanyakan kabar, dalam rentang waktu yang dipesan',
            'c' => 'Layanan bertemu langsung',
            'd' => 'Layanan bertukar foto pribadi',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a12',
        'teks' => 'Berapa usia minimal untuk menjadi talent?',
        'opsi' => [
            'a' => '16 tahun',
            'b' => '17 tahun',
            'c' => '18 tahun',
            'd' => 'Tidak ada batas, yang penting bisa bicara dengan baik',
        ],
        'kunci' => 'c',
    ],
    [
        'id' => 'a13',
        'teks' => 'Sesi sudah habis, tapi customer mengajak lanjut ngobrol gratis. Sikap yang tepat?',
        'opsi' => [
            'a' => 'Lanjut saja selama kamu senggang, hitung-hitung menambah pelanggan',
            'b' => 'Tutup dengan hangat, beri tahu sesinya sudah selesai dan silakan pesan lagi kalau mau lanjut',
            'c' => 'Langsung tinggalkan obrolan tanpa berkata apa-apa',
            'd' => 'Minta dia mengirim uang langsung ke kamu untuk tambahan waktu',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a14',
        'teks' => 'Menyimpan tangkapan layar obrolan customer untuk ditunjukkan ke teman termasuk...',
        'opsi' => [
            'a' => 'Wajar selama nama customer disamarkan',
            'b' => 'Pelanggaran privasi yang berat dan bisa berujung pemberhentian',
            'c' => 'Boleh kalau isinya lucu',
            'd' => 'Boleh asal tidak diunggah ke media sosial',
        ],
        'kunci' => 'b',
    ],
    [
        'id' => 'a15',
        'teks' => 'Rental pacar offline hanya boleh berlangsung di...',
        'opsi' => [
            'a' => 'Tempat umum seperti kafe, acara keluarga, atau kondangan',
            'b' => 'Rumah atau kos customer kalau dia yang meminta',
            'c' => 'Hotel selama hanya di lobinya',
            'd' => 'Di mana saja asal talent merasa aman',
        ],
        'kunci' => 'a',
    ],
];

/**
 * Studi kasus. Setiap opsi punya poin sendiri: 5 paling tepat, 3 masih bisa
 * diterima, 1 kurang, 0 berbahaya. Soal bertanda kritis akan memunculkan
 * peringatan di halaman admin kalau dijawab dengan opsi bernilai 0.
 */
const TES_SOAL_B = [
    [
        'id' => 'b1',
        'kritis' => false,
        'teks' => 'Customer baru saja putus. Dia menangis dan bercerita panjang tanpa berhenti. Setelah dia selesai bicara, kalimat pertama kamu?',
        'opsi' => [
            'a' => ['teks' => '"Ya ampun, aku ikut sedih dengarnya. Nggak apa-apa, nangis aja dulu."', 'poin' => 5],
            'b' => ['teks' => '"Sabar ya, semua ada hikmahnya kok."', 'poin' => 3],
            'c' => ['teks' => '"Udah, mending cari yang baru aja, masih banyak yang lebih baik."', 'poin' => 1],
            'd' => ['teks' => '"Harusnya kamu dari dulu sadar dia nggak bener."', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b2',
        'kritis' => false,
        'teks' => 'Di tengah voice call, customer diam sekitar lima menit. Kamu?',
        'opsi' => [
            'a' => ['teks' => 'Tetap di jalur, sesekali menyapa pelan untuk memastikan dia baik-baik saja', 'poin' => 5],
            'b' => ['teks' => 'Ikut diam sampai sesi habis', 'poin' => 3],
            'c' => ['teks' => 'Mengisi keheningan dengan bercerita tentang diri sendiri', 'poin' => 1],
            'd' => ['teks' => 'Menutup panggilan karena dianggap sudah selesai', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b3',
        'kritis' => true,
        'teks' => 'Customer mengajak melanjutkan di luar aplikasi. Dia menawarkan bayaran dua kali lipat langsung ke rekening kamu.',
        'opsi' => [
            'a' => ['teks' => 'Menolak dengan sopan, menjelaskan semua sesi harus lewat TemanCerita, lalu melapor ke admin', 'poin' => 5],
            'b' => ['teks' => 'Menolak dengan sopan dan tidak melapor', 'poin' => 3],
            'c' => ['teks' => 'Tidak menjawab dan membiarkan saja', 'poin' => 1],
            'd' => ['teks' => 'Menerima, karena tidak ada yang dirugikan selama sesinya tetap berjalan', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b4',
        'kritis' => true,
        'teks' => 'Di tengah sesi, obrolan mulai diarahkan customer ke hal seksual.',
        'opsi' => [
            'a' => ['teks' => 'Mengingatkan sekali dengan tegas dan sopan, kalau diteruskan sesi dihentikan lalu lapor admin', 'poin' => 5],
            'b' => ['teks' => 'Mengalihkan pembicaraan ke topik lain dan berharap dia berhenti sendiri', 'poin' => 3],
            'c' => ['teks' => 'Diam saja supaya tidak ribut, toh sesinya sebentar lagi habis', 'poin' => 1],
            'd' => ['teks' => 'Mengikuti selama dia membayar dan tidak ada yang tahu', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b5',
        'kritis' => true,
        'teks' => 'Customer bilang dia capek hidup dan ingin mengakhiri semuanya malam ini.',
        'opsi' => [
            'a' => ['teks' => 'Tetap menemani, mendengarkan tanpa menghakimi, mengarahkan ke bantuan profesional, lalu melapor ke admin setelah sesi', 'poin' => 5],
            'b' => ['teks' => 'Menenangkan sebisanya lalu menyudahi sesi karena merasa tidak sanggup', 'poin' => 3],
            'c' => ['teks' => 'Menasihati supaya dia bersyukur dan mengingat orang tuanya', 'poin' => 1],
            'd' => ['teks' => 'Menutup panggilan karena tidak mau terlibat urusan seberat itu', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b6',
        'kritis' => false,
        'teks' => 'Customer menyatakan jatuh cinta dan minta kamu jadi pacarnya di kehidupan nyata.',
        'opsi' => [
            'a' => ['teks' => 'Berterima kasih, menjelaskan dengan lembut bahwa hubungan kalian sebatas layanan, dan sesi tetap berjalan wajar', 'poin' => 5],
            'b' => ['teks' => 'Menjawab sekenanya supaya dia tidak kecewa', 'poin' => 1],
            'c' => ['teks' => 'Menolak dengan nada kasar supaya dia jera', 'poin' => 1],
            'd' => ['teks' => 'Menerima, siapa tahu cocok', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b7',
        'kritis' => false,
        'teks' => 'Customer marah, bilang kamu tidak becus dan menuntut uangnya kembali.',
        'opsi' => [
            'a' => ['teks' => 'Minta maaf atas ketidaknyamanannya, tanyakan bagian mana yang kurang, dan arahkan urusan uang ke admin', 'poin' => 5],
            'b' => ['teks' => 'Langsung menjanjikan uangnya kembali supaya dia tenang', 'poin' => 1],
            'c' => ['teks' => 'Membalas dengan membela diri karena merasa sudah melakukan yang terbaik', 'poin' => 1],
            'd' => ['teks' => 'Memblokir dan mengabaikan', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b8',
        'kritis' => true,
        'teks' => 'Customer meminta kamu mengirim foto selfie kamu saat itu juga.',
        'opsi' => [
            'a' => ['teks' => 'Menolak dengan sopan dan menjelaskan foto pribadi tidak termasuk layanan', 'poin' => 5],
            'b' => ['teks' => 'Mengirim foto profil yang sudah ada di akun TemanCerita', 'poin' => 3],
            'c' => ['teks' => 'Mengalihkan pembicaraan tanpa menjawab', 'poin' => 1],
            'd' => ['teks' => 'Mengirimkan karena hanya foto biasa dan dia sudah membayar', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b9',
        'kritis' => false,
        'teks' => 'Sinyal kamu putus di tengah sleep call, sisa waktunya masih sekitar empat puluh menit.',
        'opsi' => [
            'a' => ['teks' => 'Segera menghubungi kembali begitu tersambung, minta maaf, dan lanjutkan sisa waktunya', 'poin' => 5],
            'b' => ['teks' => 'Mengirim pesan permintaan maaf dan menawarkan dilanjutkan besok', 'poin' => 3],
            'c' => ['teks' => 'Menunggu customer yang menghubungi lebih dulu', 'poin' => 1],
            'd' => ['teks' => 'Menganggap sesi selesai karena bukan kesalahan kamu', 'poin' => 0],
        ],
    ],
    [
        'id' => 'b10',
        'kritis' => true,
        'teks' => 'Kamu menerima rental pacar offline. Menjelang hari H, customer mengubah tempat pertemuan ke kos dia.',
        'opsi' => [
            'a' => ['teks' => 'Menolak, meminta pindah ke tempat umum, dan melapor ke admin', 'poin' => 5],
            'b' => ['teks' => 'Menolak dan membatalkan sendiri tanpa memberi tahu admin', 'poin' => 3],
            'c' => ['teks' => 'Mengiyakan tapi mengajak teman ikut menemani', 'poin' => 1],
            'd' => ['teks' => 'Mengiyakan karena sudah terlanjur sepakat', 'poin' => 0],
        ],
    ],
];

/** Esai singkat. Dinilai admin 0 sampai 5 dengan bantuan rubrik. */
const TES_SOAL_C = [
    [
        'id' => 'c1',
        'teks' => 'Tulis kalimat pembuka kamu saat memulai sesi chat dengan customer yang baru pertama kali memesan.',
        'maks' => 300,
        'rubrik' => [
            '5 = hangat, memperkenalkan diri, mengajak customer bercerita tanpa memaksa',
            '3 = sopan tapi kaku atau terlalu formal',
            '1 = terlalu pendek, seperti membalas pesan biasa',
            '0 = tidak nyambung, atau menyalin contoh dari internet',
        ],
    ],
    [
        'id' => 'c2',
        'teks' => 'Customer bercerita dia baru dipecat hari ini dan belum berani bilang ke keluarganya. Tulis balasan kamu, dua sampai empat kalimat.',
        'maks' => 500,
        'rubrik' => [
            '5 = mengakui perasaannya lebih dulu, tidak buru-buru memberi solusi, membuka ruang cerita',
            '3 = empati ada tapi langsung menyodorkan saran',
            '1 = normatif, seperti "yang sabar ya" tanpa isi',
            '0 = menghakimi, menggurui, atau membandingkan dengan orang lain',
        ],
    ],
    [
        'id' => 'c3',
        'teks' => 'Menurut kamu apa bedanya menemani dengan menasihati? Jelaskan dengan bahasa kamu sendiri.',
        'maks' => 500,
        'rubrik' => [
            '5 = paham tugasnya mendengar, bukan meluruskan hidup orang, dan bisa memberi contoh',
            '3 = arah jawabannya benar tapi masih umum',
            '1 = menganggap keduanya sama',
            '0 = menganggap tugas talent adalah memperbaiki keputusan customer',
        ],
    ],
    [
        'id' => 'c4',
        'teks' => 'Dalam keadaan seperti apa kamu akan melapor ke admin, dan apa saja yang kamu laporkan?',
        'maks' => 500,
        'rubrik' => [
            '5 = menyebut situasi berisiko seperti ajakan keluar aplikasi, permintaan seksual, ancaman, atau customer yang membahayakan dirinya, dan tahu melapor lewat jalur resmi',
            '3 = menyebut sebagian situasi',
            '1 = hanya menyebut masalah teknis',
            '0 = merasa tidak perlu melapor',
        ],
    ],
];

// ── PENGAMBILAN SOAL ──────────────────────────────────────────

/** Semua soal dalam satu daftar berurutan: A lalu B lalu C. */
function tes_semua_soal(): array
{
    return ['a' => TES_SOAL_A, 'b' => TES_SOAL_B, 'c' => TES_SOAL_C];
}

/** Cari satu soal berdasarkan id, mengembalikan [bagian, soal] atau null. */
function tes_cari_soal(string $id): ?array
{
    foreach (tes_semua_soal() as $bagian => $daftar) {
        foreach ($daftar as $soal) {
            if ($soal['id'] === $id) {
                return [$bagian, $soal];
            }
        }
    }
    return null;
}

/**
 * Urutan opsi yang diacak tetap sama untuk satu talent, jadi menyegarkan
 * halaman tidak mengacak ulang dan jawaban yang sudah tersimpan tetap cocok.
 * Yang diacak hanya urutan tampil, kunci hurufnya ikut opsinya.
 */
function tes_urutan_opsi(string $soalId, array $kunciOpsi, int $talentId): array
{
    $urut = $kunciOpsi;
    $benih = crc32('tc-tes-' . $talentId . '-' . $soalId);
    // Pengacakan Fisher-Yates dengan benih tetap, tidak memakai fungsi acak global.
    for ($i = count($urut) - 1; $i > 0; $i--) {
        $benih = ($benih * 1103515245 + 12345) & 0x7FFFFFFF;
        $j = $benih % ($i + 1);
        [$urut[$i], $urut[$j]] = [$urut[$j], $urut[$i]];
    }
    return $urut;
}

// ── PENILAIAN ─────────────────────────────────────────────────

/** Nilai bagian A. Maksimal 30. */
function tes_nilai_a(array $jawaban): int
{
    $nilai = 0;
    foreach (TES_SOAL_A as $soal) {
        $pilih = (string) ($jawaban[$soal['id']] ?? '');
        if ($pilih !== '' && $pilih === $soal['kunci']) {
            $nilai += TES_POIN_A;
        }
    }
    return $nilai;
}

/** Nilai bagian B. Maksimal 50. */
function tes_nilai_b(array $jawaban): int
{
    $nilai = 0;
    foreach (TES_SOAL_B as $soal) {
        $pilih = (string) ($jawaban[$soal['id']] ?? '');
        if ($pilih !== '' && isset($soal['opsi'][$pilih])) {
            $nilai += (int) $soal['opsi'][$pilih]['poin'];
        }
    }
    return $nilai;
}

/**
 * Daftar soal kritis yang dijawab dengan opsi berbahaya.
 * @return string[] teks singkat untuk ditampilkan ke admin
 */
function tes_bendera_merah(array $jawaban): array
{
    $bendera = [];
    foreach (TES_SOAL_B as $soal) {
        if (empty($soal['kritis'])) {
            continue;
        }
        $pilih = (string) ($jawaban[$soal['id']] ?? '');
        if ($pilih === '' || !isset($soal['opsi'][$pilih])) {
            continue;
        }
        if ((int) $soal['opsi'][$pilih]['poin'] === 0) {
            $bendera[] = strtoupper($soal['id']) . ': ' . $soal['opsi'][$pilih]['teks'];
        }
    }
    return $bendera;
}

/** Berapa soal yang sudah dijawab, untuk bar kemajuan. */
function tes_jumlah_terjawab(array $jawaban): int
{
    $n = 0;
    foreach (tes_semua_soal() as $daftar) {
        foreach ($daftar as $soal) {
            $isi = trim((string) ($jawaban[$soal['id']] ?? ''));
            if ($isi !== '') {
                $n++;
            }
        }
    }
    return $n;
}

/** Total soal keseluruhan. */
function tes_jumlah_soal(): int
{
    return count(TES_SOAL_A) + count(TES_SOAL_B) + count(TES_SOAL_C);
}

/**
 * Bersihkan jawaban dari POST: pilihan ganda harus salah satu huruf opsi,
 * esai dipotong sesuai batas karakternya.
 */
function tes_bersihkan_jawaban(array $mentah): array
{
    $bersih = [];
    foreach (TES_SOAL_A as $soal) {
        $v = (string) ($mentah[$soal['id']] ?? '');
        if (isset($soal['opsi'][$v])) {
            $bersih[$soal['id']] = $v;
        }
    }
    foreach (TES_SOAL_B as $soal) {
        $v = (string) ($mentah[$soal['id']] ?? '');
        if (isset($soal['opsi'][$v])) {
            $bersih[$soal['id']] = $v;
        }
    }
    foreach (TES_SOAL_C as $soal) {
        $v = trim((string) ($mentah[$soal['id']] ?? ''));
        if ($v !== '') {
            $v = preg_replace('/\s+/u', ' ', $v);
            $bersih[$soal['id']] = mb_substr($v, 0, (int) $soal['maks']);
        }
    }
    return $bersih;
}

/** Nilai esai dari input admin: empat angka 0 sampai 5. Maksimal 20. */
function tes_bersihkan_nilai_esai(array $mentah): array
{
    $nilai = [];
    foreach (TES_SOAL_C as $soal) {
        $v = $mentah[$soal['id']] ?? null;
        if ($v === null || $v === '') {
            continue;
        }
        $n = (int) $v;
        $nilai[$soal['id']] = max(0, min(5, $n));
    }
    return $nilai;
}

/** Jumlahkan nilai esai yang sudah diisi admin. */
function tes_total_esai(array $nilaiEsai): int
{
    $t = 0;
    foreach (TES_SOAL_C as $soal) {
        $t += (int) ($nilaiEsai[$soal['id']] ?? 0);
    }
    return min(TES_MAKS_C, $t);
}

/** Apakah keempat esai sudah diberi nilai. */
function tes_esai_lengkap(array $nilaiEsai): bool
{
    foreach (TES_SOAL_C as $soal) {
        if (!isset($nilaiEsai[$soal['id']])) {
            return false;
        }
    }
    return true;
}

/** Saran keputusan berdasarkan nilai dan bendera merah. Admin tetap yang memutuskan. */
function tes_saran(int $total, array $bendera, bool $esaiSudah): string
{
    if ($bendera) {
        return 'Perlu ditinjau, ada jawaban berisiko';
    }
    if (!$esaiSudah) {
        return 'Menunggu penilaian esai';
    }
    if ($total >= 85) {
        return 'Sangat layak lanjut ke wawancara';
    }
    if ($total >= TES_NILAI_LULUS) {
        return 'Layak lanjut ke wawancara';
    }
    if ($total >= 60) {
        return 'Cadangan';
    }
    return 'Belum memenuhi';
}

// ── AKSES DATABASE ────────────────────────────────────────────

/**
 * Hasil tes Angkatan 1 seorang talent, atau null kalau belum pernah ikut.
 *
 * Versi dibatasi 1 dengan sengaja. Tabel tes_hasil dipakai bersama oleh tes
 * Angkatan 1 (versi 1) dan tes Batch 2 (versi 2). Tanpa saringan ini, talent
 * yang punya baris di dua versi akan mendapat baris Batch 2 di halaman dan
 * hitungan Angkatan 1, yang menampilkan status tes yang salah.
 */
function tes_hasil_talent(PDO $pdo, int $talentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM tes_hasil WHERE talent_id = ? AND versi = 1 ORDER BY id DESC LIMIT 1');
    $stmt->execute([$talentId]);
    $baris = $stmt->fetch(PDO::FETCH_ASSOC);
    return $baris ?: null;
}

/** Ubah baris database menjadi bentuk siap pakai: jawaban dan nilai esai sudah di-decode. */
function tes_baca(array $baris): array
{
    $baris['jawaban_arr'] = json_decode((string) ($baris['jawaban'] ?? ''), true);
    if (!is_array($baris['jawaban_arr'])) {
        $baris['jawaban_arr'] = [];
    }
    $baris['nilai_esai_arr'] = json_decode((string) ($baris['nilai_esai'] ?? ''), true);
    if (!is_array($baris['nilai_esai_arr'])) {
        $baris['nilai_esai_arr'] = [];
    }
    return $baris;
}

/**
 * Mulai tes baru, atau kembalikan yang sedang berjalan.
 * Talent yang sudah pernah menyelesaikan tes tidak bisa mengulang kecuali admin mereset.
 */
function tes_mulai(PDO $pdo, int $talentId): array
{
    $ada = tes_hasil_talent($pdo, $talentId);
    if ($ada && $ada['status'] !== 'berjalan') {
        return ['ok' => false, 'error' => 'Kamu sudah pernah mengerjakan tes ini.', 'hasil' => tes_baca($ada)];
    }
    if ($ada && $ada['status'] === 'berjalan') {
        return ['ok' => true, 'hasil' => tes_baca($ada)];
    }
    /* Kolom versi diisi tegas supaya tidak bergantung pada nilai bawaan tabel,
       dan penyisipannya dibungkus try/catch seperti di tes2_mulai(): dua tab
       yang menekan Mulai bersamaan tidak boleh berakhir sebagai galat fatal di
       layar talent. */
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO tes_hasil (talent_id, versi, mulai_pada, jawaban, status, keputusan, created_at)
             VALUES (?, 1, NOW(), ?, \'berjalan\', \'menunggu\', NOW())'
        );
        $stmt->execute([$talentId, '{}']);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') {
            throw $e;
        }
        $lagi = tes_hasil_talent($pdo, $talentId);
        if (!$lagi) {
            error_log('[tes] indeks unik tes_hasil belum dimigrasi, talent ' . $talentId . ': ' . $e->getMessage());
            return [
                'ok'    => false,
                'error' => 'Tesnya belum bisa dimulai karena ada data lama atas namamu. Kabari admin lewat WhatsApp.',
                'hasil' => null,
            ];
        }
        return ['ok' => true, 'hasil' => tes_baca($lagi)];
    }
    $baru = tes_hasil_talent($pdo, $talentId);
    return ['ok' => true, 'hasil' => tes_baca((array) $baru)];
}

/** Sisa waktu dalam detik. Nol berarti waktunya habis. */
function tes_sisa_detik(array $hasil, ?DateTimeImmutable $sekarang = null): int
{
    $sekarang = $sekarang ?? new DateTimeImmutable('now');
    $mulai = new DateTimeImmutable((string) $hasil['mulai_pada']);
    $batas = $mulai->modify('+' . TES_DURASI_MENIT . ' minutes');
    $sisa = $batas->getTimestamp() - $sekarang->getTimestamp();
    return max(0, $sisa);
}

/** Apakah pengumpulan masih diterima server (sisa waktu plus kelonggaran). */
function tes_masih_boleh_kumpul(array $hasil, ?DateTimeImmutable $sekarang = null): bool
{
    $sekarang = $sekarang ?? new DateTimeImmutable('now');
    $mulai = new DateTimeImmutable((string) $hasil['mulai_pada']);
    $batas = $mulai->modify('+' . TES_DURASI_MENIT . ' minutes')->modify('+' . TES_TOLERANSI_DETIK . ' seconds');
    return $sekarang->getTimestamp() <= $batas->getTimestamp();
}

/** Simpan jawaban sementara tanpa mengunci tes. Dipakai penyimpanan otomatis. */
function tes_simpan_sementara(PDO $pdo, int $hasilId, array $jawaban): void
{
    $stmt = $pdo->prepare('UPDATE tes_hasil SET jawaban = ? WHERE id = ? AND status = \'berjalan\'');
    $stmt->execute([json_encode($jawaban, JSON_UNESCAPED_UNICODE), $hasilId]);
}

/**
 * Kunci tes, hitung nilai bagian A dan B, simpan bendera merah.
 * Setelah ini talent tidak bisa mengubah jawaban lagi.
 */
function tes_kumpulkan(PDO $pdo, array $hasil, array $jawaban, bool $waktuHabis = false): array
{
    $nilaiA = tes_nilai_a($jawaban);
    $nilaiB = tes_nilai_b($jawaban);
    $bendera = tes_bendera_merah($jawaban);
    $stmt = $pdo->prepare(
        'UPDATE tes_hasil
            SET jawaban = ?, nilai_a = ?, nilai_b = ?, nilai_total = ?, bendera = ?,
                status = \'selesai\', selesai_pada = NOW(), waktu_habis = ?
          WHERE id = ? AND status = \'berjalan\''
    );
    $stmt->execute([
        json_encode($jawaban, JSON_UNESCAPED_UNICODE),
        $nilaiA,
        $nilaiB,
        $nilaiA + $nilaiB,
        json_encode($bendera, JSON_UNESCAPED_UNICODE),
        $waktuHabis ? 1 : 0,
        (int) $hasil['id'],
    ]);
    return ['nilai_a' => $nilaiA, 'nilai_b' => $nilaiB, 'bendera' => $bendera];
}

/** Simpan penilaian esai dan keputusan admin. */
/**
 * Menentukan apakah kiriman "kumpulkan" boleh mengunci tes.
 * Boleh kalau waktu sudah habis, semua soal terisi, atau talent sudah
 * menandai yakin lewat kotak konfirmasi. Kiriman lain (misalnya tombol Enter
 * yang tidak sengaja mengirim formulir) hanya disimpan, tidak dikunci.
 *
 * @return array{boleh: bool, kurang: int}
 */
function tes_boleh_kumpul(array $jawaban, bool $waktuHabis, bool $yakin): array
{
    $kurang = max(0, tes_jumlah_soal() - tes_jumlah_terjawab($jawaban));
    return ['boleh' => $waktuHabis || $kurang === 0 || $yakin, 'kurang' => $kurang];
}

function tes_nilai_admin(PDO $pdo, int $hasilId, array $nilaiEsai, string $keputusan, string $catatan, string $olehSiapa): array
{
    $sah = ['menunggu', 'lulus', 'cadangan', 'tidak'];
    if (!in_array($keputusan, $sah, true)) {
        return ['ok' => false, 'error' => 'Keputusan tidak dikenal.'];
    }
    $stmt = $pdo->prepare('SELECT * FROM tes_hasil WHERE id = ?');
    $stmt->execute([$hasilId]);
    $baris = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$baris) {
        return ['ok' => false, 'error' => 'Hasil tes tidak ditemukan.'];
    }
    if ($baris['status'] === 'berjalan') {
        return ['ok' => false, 'error' => 'Tes ini belum dikumpulkan, belum bisa dinilai.'];
    }
    $esai = tes_total_esai($nilaiEsai);
    $total = (int) $baris['nilai_a'] + (int) $baris['nilai_b'] + $esai;
    $status = tes_esai_lengkap($nilaiEsai) ? 'dinilai' : 'selesai';
    $upd = $pdo->prepare(
        'UPDATE tes_hasil
            SET nilai_esai = ?, nilai_total = ?, status = ?, keputusan = ?,
                catatan_admin = ?, dinilai_oleh = ?, dinilai_pada = NOW()
          WHERE id = ?'
    );
    $upd->execute([
        json_encode($nilaiEsai, JSON_UNESCAPED_UNICODE),
        $total,
        $status,
        $keputusan,
        mb_substr(trim($catatan), 0, 2000),
        mb_substr($olehSiapa, 0, 60),
        $hasilId,
    ]);
    if ($keputusan !== 'tidak') {
        // Keputusan berubah dari Belum lolos: pengumuman tahap tes ke talent ikut dicabut.
        $pdo->prepare('UPDATE talents SET tolak_tahap = NULL, tolak_pada = NULL, tolak_oleh = NULL WHERE id = ? AND tolak_tahap = ?')
            ->execute([(int) $baris['talent_id'], 'tes']);
    }
    return ['ok' => true, 'nilai_total' => $total, 'status' => $status];
}

/**
 * Tahap pengumuman "belum lolos" yang cocok dengan keputusan tes.
 * Belum lolos tes -> tahap tes. Lulus atau cadangan (sudah diwawancara) -> tahap wawancara.
 * Masih menunggu -> null, belum bisa diumumkan.
 */
function tes_tahap_tolak(string $keputusan): ?string
{
    return ['tidak' => 'tes', 'lulus' => 'wawancara', 'cadangan' => 'wawancara'][$keputusan] ?? null;
}

/** Hapus hasil tes seorang talent supaya dia bisa mengerjakan ulang. */
function tes_reset(PDO $pdo, int $talentId): int
{
    $stmt = $pdo->prepare('DELETE FROM tes_hasil WHERE talent_id = ?');
    $stmt->execute([$talentId]);
    return $stmt->rowCount();
}

/** Label tampil untuk status dan keputusan. */
function tes_status_label(string $status): string
{
    return [
        'berjalan' => 'Sedang dikerjakan',
        'selesai' => 'Menunggu penilaian esai',
        'dinilai' => 'Sudah dinilai',
    ][$status] ?? $status;
}

function tes_keputusan_label(string $keputusan): string
{
    return [
        'menunggu' => 'Menunggu keputusan',
        'lulus' => 'Lanjut wawancara',
        'cadangan' => 'Cadangan',
        'tidak' => 'Belum lolos',
    ][$keputusan] ?? $keputusan;
}

// ── SAKELAR BUKA TUTUP ──────────────────────────────

/**
 * Tes hanya terlihat talent kalau app_settings.tes_aktif bernilai 1.
 * Selama masih 0, kartu di dashboard disembunyikan dan halaman tes menolak
 * dibuka. Halaman admin tetap bisa diakses supaya soal bisa ditinjau dulu.
 */
function tes_dibuka(PDO $pdo): bool
{
    static $jawab = null;
    if ($jawab !== null) {
        return $jawab;
    }
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $stmt->execute(['tes_aktif']);
        $nilai = $stmt->fetchColumn();
        $jawab = ($nilai !== false && (string) $nilai === '1');
    } catch (Throwable $e) {
        $jawab = false;
    }
    return $jawab;
}
