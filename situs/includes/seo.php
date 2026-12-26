<?php
/**
 * TemanCerita - Data dan penanda SEO.
 *
 * Berkas ini menyimpan satu sumber kebenaran untuk pertanyaan yang sering
 * ditanya, lalu memakainya untuk dua hal sekaligus: menggambar daftar FAQ di
 * halaman depan, dan menulis penanda structured data yang dibaca Google.
 * Karena keduanya berasal dari array yang sama, teks yang terlihat pengunjung
 * dijamin selalu sama dengan yang dibaca Google. Itu syarat wajib Google;
 * kalau berbeda, penandanya justru dianggap pelanggaran.
 */

/** Pertanyaan yang sering ditanya, dipakai di halaman depan dan di JSON-LD. */
const TC_FAQ = [
    ['tanya' => 'Ini layanan apa, sih?', 'jawab' => 'Layanan menemani. Kamu memesan waktu seorang talent untuk ngobrol lewat chat atau panggilan suara, atau untuk menemanimu sampai tertidur. Yang dibayar adalah waktunya, bukan hal lain.'],
    ['tanya' => 'Berapa biayanya?', 'jawab' => 'Setiap talent menentukan tarifnya sendiri, mulai dari Rp20.000 per jam. Tarif itu tertulis di kartu profil masing-masing, jadi kamu tahu harganya sebelum memesan. Tidak ada daftar harga terpusat, karena angkanya memang berbeda-beda per orang.'],
    ['tanya' => 'Data saya aman tidak?', 'jawab' => 'Nomor WhatsApp kamu hanya diberikan ke talent yang kamu pesan, sesudah pembayaran dikonfirmasi, supaya dia bisa menghubungimu. Kami tidak menjual datamu ke siapa pun. Akun juga diverifikasi lewat kode yang dikirim ke email, jadi tidak sembarang orang bisa memakai identitasmu.'],
    ['tanya' => 'Bagaimana cara memesan?', 'jawab' => 'Daftar dulu sebagai customer, verifikasi email lewat kode yang kami kirim, lalu pilih talent yang kamu suka dan tekan tombol Ngobrol Sekarang. Kamu akan diarahkan ke WhatsApp untuk mulai sesinya.'],
    ['tanya' => 'Rental pacar offline itu bagaimana?', 'jawab' => 'Talent menemanimu secara langsung di tempat umum, misalnya kondangan, acara keluarga, atau reuni. Minimal dua jam. Hanya talent yang identitasnya sudah dicocokkan dengan KTP yang boleh menerima order ini, dan pertemuan di tempat pribadi tidak diizinkan.'],
    ['tanya' => 'Kalau talentnya tidak cocok bagaimana?', 'jawab' => 'Kamu bebas mencoba talent lain di sesi berikutnya. Kalau ada talent yang berperilaku di luar aturan, laporkan ke customer service kami dan akan kami tindak.'],
    ['tanya' => 'Saya mau jadi talent, syaratnya apa?', 'jawab' => 'Minimal berusia 18 tahun, punya nomor WhatsApp aktif, dan bersedia mengikuti wawancara singkat lewat panggilan suara. Setelah lolos, profil kamu tayang di halaman utama dan kamu bisa mulai menerima order.'],
    ['tanya' => 'Kapan saya dibayar sebagai talent?', 'jawab' => 'Pembayaran mengikuti sesi yang sudah kamu tandai selesai di dashboard. Rincian jadwal pencairan dijelaskan tim kami saat kamu diterima.'],
];

/**
 * Alamat kanonis halaman yang sedang dibuka, tanpa parameter query.
 * Gunanya memberi tahu Google alamat resmi sebuah halaman, supaya
 * temanceritaa.com/?utm=ig dan temanceritaa.com/ tidak dihitung dua halaman.
 */
function seo_kanonis(): string
{
    $jalur = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($jalur === '/index.php') {
        $jalur = '/';
    }
    return rtrim(APP_URL, '/') . $jalur;
}

/** Bungkus sebuah array jadi tag script JSON-LD yang siap ditempel di halaman. */
function seo_tag_jsonld(array $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return '<script type="application/ld+json">' . $json . '</script>';
}

/** Identitas usaha. Dipakai Google untuk panel merek dan logo di hasil pencarian. */
function seo_organisasi(): array
{
    return [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        '@id' => rtrim(APP_URL, '/') . '/#organisasi',
        'name' => 'TemanCerita',
        'url' => rtrim(APP_URL, '/') . '/',
        'logo' => rtrim(APP_URL, '/') . '/assets/img/favicon-512.png',
        'image' => rtrim(APP_URL, '/') . '/assets/img/favicon-512.png',
        'description' => 'Layanan teman ngobrol, sleep call, dan teman curhat online di Indonesia. Talent diverifikasi, tarif jelas sejak awal.',
        'sameAs' => [IG_URL, 'https://www.tiktok.com/@temanceritaa.com'],
        'areaServed' => ['@type' => 'Country', 'name' => 'Indonesia'],
        'contactPoint' => [
            '@type' => 'ContactPoint',
            'contactType' => 'customer service',
            'telephone' => '+' . CS_WHATSAPP,
            'availableLanguage' => ['id'],
        ],
    ];
}

/** Penanda situs secara keseluruhan. */
function seo_situs(): array
{
    return [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        '@id' => rtrim(APP_URL, '/') . '/#situs',
        'name' => 'TemanCerita',
        'url' => rtrim(APP_URL, '/') . '/',
        'inLanguage' => 'id-ID',
        'publisher' => ['@id' => rtrim(APP_URL, '/') . '/#organisasi'],
    ];
}

/**
 * Daftar layanan beserta tarif termurah. Memberi Google gambaran apa yang
 * dijual situs ini, tanpa mengarang angka: semua diambil dari tarif minimum
 * yang benar-benar berlaku.
 */
function seo_layanan(): array
{
    // TC_LAYANAN ada di includes/services.php. Halaman yang tidak memuatnya
    // tetap bisa memanggil fungsi ini, cukup dilewati bagian katalognya.
    if (!defined('TC_LAYANAN')) {
        return [];
    }
    $daftar = [];
    foreach (TC_LAYANAN as $kode => $l) {
        $daftar[] = [
            '@type' => 'Offer',
            'itemOffered' => ['@type' => 'Service', 'name' => $l['label'], 'description' => $l['ket']],
            'priceCurrency' => 'IDR',
            'priceSpecification' => [
                '@type' => 'PriceSpecification',
                'minPrice' => MIN_RATE_PER_HOUR,
                'priceCurrency' => 'IDR',
            ],
        ];
    }
    return [
        '@context' => 'https://schema.org',
        '@type' => 'Service',
        'name' => 'Teman ngobrol, sleep call, dan teman curhat online',
        'serviceType' => 'Layanan menemani daring',
        'provider' => ['@id' => rtrim(APP_URL, '/') . '/#organisasi'],
        'areaServed' => ['@type' => 'Country', 'name' => 'Indonesia'],
        'hasOfferCatalog' => [
            '@type' => 'OfferCatalog',
            'name' => 'Layanan TemanCerita',
            'itemListElement' => $daftar,
        ],
    ];
}

/** Pertanyaan yang sering ditanya dalam bentuk yang dimengerti Google. */
function seo_faq(): array
{
    $butir = [];
    foreach (TC_FAQ as $f) {
        $butir[] = [
            '@type' => 'Question',
            'name' => $f['tanya'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['jawab']],
        ];
    }
    return [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => $butir,
    ];
}

/** Remah roti, supaya Google menampilkan jalur halaman di bawah judul. */
function seo_remah(array $jalur): array
{
    $butir = [];
    $n = 1;
    foreach ($jalur as $nama => $url) {
        $butir[] = ['@type' => 'ListItem', 'position' => $n++, 'name' => $nama, 'item' => $url];
    }
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $butir];
}

/**
 * Semua penanda untuk satu halaman artikel sekaligus: remah roti, Article,
 * dan FAQPage. Dipanggil satu kali di bagian atas halaman artikel, supaya
 * tidak ada kode penanda yang ditulis berulang di tiap berkas.
 *
 * @param array $tanyaJawab daftar ['tanya' => ..., 'jawab' => ...]
 */
function seo_artikel(string $judul, string $slug, string $deskripsi, string $namaRemah, array $tanyaJawab = [], string $tanggal = '2026-09-14', string $diubah = ''): array
{
    $dasar = rtrim(APP_URL, '/');
    $alamat = $dasar . '/' . ltrim($slug, '/');

    $hasil = [
        seo_remah(['Beranda' => $dasar . '/', $namaRemah => $alamat]),
        [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $judul,
            'description' => $deskripsi,
            'inLanguage' => 'id-ID',
            'datePublished' => $tanggal,
            'dateModified' => $diubah !== '' ? $diubah : $tanggal,
            'author' => ['@type' => 'Organization', 'name' => 'TemanCerita'],
            'publisher' => ['@id' => $dasar . '/#organisasi'],
            'mainEntityOfPage' => $alamat,
            'image' => $dasar . '/assets/img/favicon-512.png',
        ],
    ];

    if ($tanyaJawab) {
        $hasil[] = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(static function (array $f): array {
                return [
                    '@type' => 'Question',
                    'name' => $f['tanya'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['jawab']],
                ];
            }, $tanyaJawab),
        ];
    }

    return $hasil;
}
