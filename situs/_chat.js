/* =========================================================================
   TEMANCERITA - WIDGET CHAT "KIRANA"
   Rule based. Tanpa library. Satu file.
   Yang perlu diedit: blok CONFIG dan KB di bawah.
   ========================================================================= */
(function () {
  'use strict';

  /* Terjemahan Inggris dari assets/js/bahasa.js, hanya ada di situs versi EN.
     Di versi Indonesia fungsi ini mengembalikan teksnya apa adanya. */
  var T = function (s) { return (typeof window.tcT === 'function' && document.documentElement.lang === 'en') ? window.tcT(s) : s; };

  /* ======================= 1. CONFIG ======================= */
  var CONFIG = {
    nama: 'Kirana',
    avatar: 'K',
    avatarUrl: '',

    biru: '#0F2D8A',
    biruTua: '#0a2068',
    aksen: '#6B95FF',
    aksenTua: '#4B7BEF',
    lembut: '#eef7f5',

    // Nomor CS, diambil dari tombol WhatsApp yang sudah ada di situs
    whatsapp: '6287798344147',

    // Sembunyikan tombol WhatsApp melayang bawaan situs selama widget aktif.
    // Kosongkan ('') kalau mau tombol WA-nya tetap tampil.
    sembunyikanTombol: '.wa-float',

    // Webhook n8n untuk log percakapan. Kosongkan ('') kalau belum siap.
    webhook: '',

    // Setelah berapa topik dijawab, tombol "Hubungi CS" mulai ditawarkan.
    sesiSebelumCS: 3,

    sapaJeda: 1100,
    bukaSendiri: false,
    bukaSendiriSetelah: 25000
  };

  /* ======================= 2. ISI JAWABAN =======================
     say  : array. Tiap item jadi satu balon chat.
            Teks biasa, atau salah satu blok ini:
              { cards:   [{ t, now, d, tag }] }
              { bullets: ['baris', 'baris'] }
              { steps:   [{ t, d }] }
     quick: tombol balasan cepat
              go   : 'namaTopik'   pindah topik
              act  : 'wa'          buka WhatsApp CS
                     'talent'      tutup chat, geser ke daftar talent
                     'harga'       tutup chat, geser ke bagian layanan

     Aturan menulis, supaya terasa manusia:
     - satu balon satu gagasan, pendek
     - maksimal 3 sampai 4 balon per topik
     - emoji secukupnya, jangan tiap balon
     - tombol WhatsApp hanya di topik yang memang tidak bisa dijawab di sini
  ================================================================== */
  var KB = {
    start: {
      say: [
        'Halo, aku Kirana 👋',
        'Di sini tempatnya cerita. Mau yang ringan atau yang berat, terserah kamu.',
        'Ada yang mau ditanya dulu? Atau kalau mau langsung ngobrol sama admin, tinggal klik tombol paling bawah.'
      ],
      quick: [
        { t: 'Ini layanan apa', go: 'layanan' },
        { t: 'Tarifnya berapa', go: 'tarif' },
        { t: 'Cara pesannya', go: 'pesan' },
        { t: 'Aman nggak', go: 'aman' },
        { t: 'Mau jadi talent', go: 'jaditalent' },
        /* Pintu ke manusia dibuka dari layar pertama, bukan setelah beberapa
           topik dijawab dulu. Orang yang datang dengan pertanyaan mendesak
           tidak mau menebak-nebak dulu lewat tombol; kalau jalan keluarnya
           tidak kelihatan, dia menutup widgetnya dan pergi. */
        { t: 'Chat langsung sama admin', act: 'wa' }
      ]
    },

    layanan: {
      say: [
        'Intinya kamu pesan waktu seseorang buat dengerin kamu cerita.',
        'Bisa lewat chat, bisa voice call. Soal kerjaan, kuliah, hubungan, atau lagi nggak punya topik sama sekali juga nggak apa-apa.',
        'Ada beberapa cara, tinggal pilih yang paling pas:',
        {
          cards: [
            { t: 'Teman Ngobrol', now: 'dari 30 menit', d: 'Cerita lewat chat atau voice call. Bebas topiknya.' },
            { t: 'Sleep Call', now: 'bisa sampai pagi', d: 'Ditemani sampai tertidur. Obrolan pelan, atau diam-diam saja sambil sambungan tetap nyambung.' },
            { t: 'Rental Pacar Offline', now: 'minimal 2 jam', d: 'Ditemani datang ke kondangan, acara keluarga, atau reuni. Hanya di tempat umum.' }
          ]
        },
        'Yang kamu bayar itu waktunya. Bukan yang lain.'
      ],
      quick: [
        { t: 'Tarifnya berapa', go: 'tarif' },
        { t: 'Sleep call itu apa', go: 'sleepcall' },
        { t: 'Lihat talentnya', act: 'talent' }
      ]
    },

    tarif: {
      say: [
        'Tiap talent nentuin tarifnya sendiri, mulai dari Rp20.000 per jam.',
        'Angkanya ketulis di kartu profil masing-masing, jadi kamu udah tahu harganya sebelum pesan.',
        'Nggak ada biaya tersembunyi.'
      ],
      quick: [
        { t: 'Lihat talentnya', act: 'talent' },
        { t: 'Cara pesannya', go: 'pesan' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    pesan: {
      say: [
        'Gampang kok, empat langkah:',
        {
          steps: [
            { t: 'Daftar dulu', d: 'Sebagai customer, pakai email yang aktif.' },
            { t: 'Verifikasi email', d: 'Kodenya kami kirim ke emailmu.' },
            { t: 'Pilih talent', d: 'Ada filter minat, gender, dan jenis layanan biar makin nyambung.' },
            { t: 'Tekan Ngobrol Sekarang', d: 'Kamu langsung diarahkan ke WhatsApp buat mulai sesinya.' }
          ]
        },
        'Setelah itu tinggal ngobrol 🎉'
      ],
      quick: [
        { t: 'Lihat talentnya', act: 'talent' },
        { t: 'Data aku aman?', go: 'aman' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    aman: {
      say: [
        'Nomor WhatsApp-mu cuma dikasih ke talent yang kamu pesan, itu pun sesudah pembayaranmu dikonfirmasi, biar dia bisa hubungi kamu. Datamu nggak kami jual ke siapa pun.',
        'Akun juga diverifikasi lewat kode yang dikirim ke email, jadi nggak sembarang orang bisa pakai identitasmu.',
        'Talentnya pun nggak langsung tayang. Semua diwawancara dulu sebelum profilnya muncul.'
      ],
      quick: [
        { t: 'Aturan mainnya apa', go: 'aturan' },
        { t: 'Cara pesannya', go: 'pesan' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    aturan: {
      say: [
        'Ini kami tulis terbuka biar nggak ada yang salah paham.',
        'Yang boleh:',
        { bullets: ['Cerita apa saja, seberat apa pun', 'Ngobrol santai, main tebak-tebakan, bahas hobi', 'Ditemani sampai tertidur', 'Minta talent yang cocok sama minatmu', 'Booking ulang talent yang sama'] },
        'Yang nggak boleh:',
        { bullets: ['Obrolan atau permintaan berbau seksual', 'Minta nomor pribadi talent di luar aplikasi', 'Transaksi di luar TemanCerita', 'Memaksa ketemu di tempat pribadi', 'Merekam sesi tanpa izin'] }
      ],
      quick: [
        { t: 'Kalau ada yang langgar', go: 'lapor' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    lapor: {
      say: [
        'Laporkan ke kami, dan itu kami tindak.',
        'Kamu juga bebas coba talent lain di sesi berikutnya, nggak ada kewajiban balik ke orang yang sama.'
      ],
      quick: [
        { t: 'Lapor sekarang', act: 'wa' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    sleepcall: {
      say: [
        'Sleep call itu salah satu cara ditemani, bukan satu-satunya.',
        'Bedanya, kamu ditemani sampai tertidur. Bisa ngobrol pelan, bisa juga diam-diam aja sambil sambungannya tetap nyambung.',
        'Talent yang buka layanan ini biasanya terbiasa jaga malam, jadi nggak masalah kalau kamu baru bisa tidur jam tiga pagi.',
        'Kalau kamu cuma pengen cerita tanpa harus sampai ketiduran, ambil Teman Ngobrol aja.'
      ],
      quick: [
        { t: 'Cari yang lagi online', act: 'talent' },
        { t: 'Tarifnya berapa', go: 'tarif' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    offline: {
      say: [
        'Talentnya menemani langsung di tempat umum. Kondangan, acara keluarga, reuni.',
        'Minimal dua jam, dan cuma talent yang KTP-nya sudah terverifikasi yang boleh terima order ini.',
        'Ketemu di tempat pribadi nggak diizinkan. Ini bukan aturan yang bisa dinego.'
      ],
      quick: [
        { t: 'Lihat talent offline', act: 'talent' },
        { t: 'Tanya lebih lanjut', act: 'wa' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    cocok: {
      say: [
        'Nggak apa-apa, itu wajar banget.',
        'Kamu bebas coba talent lain di sesi berikutnya. Nggak ada yang mengikat.',
        'Kalau mau, pakai filter minat dulu biar obrolannya lebih nyambung dari awal.'
      ],
      quick: [
        { t: 'Cari talent lain', act: 'talent' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    jaditalent: {
      say: [
        'Pendaftaran talent lagi ditutup sementara, ya.',
        'Rencananya dibuka lagi 1 Desember.',
        'Syaratnya biar kamu bisa siap-siap dulu:',
        { bullets: ['Minimal 18 tahun', 'Punya nomor WhatsApp aktif', 'Siap ikut wawancara singkat lewat panggilan suara'] }
      ],
      quick: [
        { t: 'Bayarannya gimana', go: 'bayarantalent' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    bayarantalent: {
      say: [
        'Pembayaran ngikut sesi yang udah kamu tandai selesai di dashboard.',
        'Rincian jadwal pencairannya dijelasin tim kami pas kamu diterima nanti.'
      ],
      quick: [
        { t: 'Balik ke awal', go: 'start' }
      ]
    },

    // ---- pesan yang berat ----
    berat: {
      say: [
        'Makasih udah mau cerita ke aku.',
        'Tapi buat yang kayak gini kamu pantas didengar orang beneran, bukan lewat kotak chat kecil ini.',
        'Mau aku carikan teman ngobrol yang lagi online, atau aku sambungkan ke tim kami dulu?'
      ],
      quick: [
        { t: 'Cari teman ngobrol', act: 'talent' },
        { t: 'Sambungkan ke tim', act: 'wa' },
        { t: 'Nanti aja dulu', go: 'tutup' }
      ]
    },

    // ---- kalau yang ditulis mengarah ke bahaya diri ----
    // Hapus blok ini kalau memang tidak diinginkan, tapi sebaiknya dipertahankan.
    krisis: {
      tanpaCS: true,
      say: [
        'Aku baca yang kamu tulis, dan aku nggak mau lewat begitu aja.',
        'Aku nggak bisa nemenin kamu di situasi ini, dan chat ini bukan layanan darurat.',
        'Kalau kamu lagi kepikiran buat nyakitin diri sendiri, tolong hubungi <b>119 ekstensi 8</b> (gratis), atau buka <a href="https://healing119.id" target="_blank" rel="noopener">healing119.id</a>. Di sana ada orang yang memang dilatih buat ini.',
        'Kalau ada orang terdekat yang bisa kamu hubungi sekarang, hubungi dia juga ya.'
      ],
      quick: [
        { t: 'Oke, makasih', go: 'tutup' }
      ]
    },

    tutup: {
      say: [
        'Oke. Aku di sini kalau nanti mau ngobrol lagi 💙'
      ],
      quick: [{ t: 'Balik ke awal', go: 'start' }]
    },

    nyerah: {
      say: [
        'Hmm, yang ini di luar yang aku tahu.',
        'Daripada aku ngasih jawaban yang salah, mending langsung ke tim kami aja ya.'
      ],
      quick: [
        { t: 'Chat tim TemanCerita', act: 'wa' },
        { t: 'Balik ke awal', go: 'start' }
      ]
    }
  };

  /* ======================= 3. KATA KUNCI =======================
     Urutan penting. Yang paling sensitif ditaruh paling atas.
  ================================================================== */
  var RULES = [
    { k: ['bunuh diri', 'mengakhiri hidup', 'akhiri hidup', 'ngakhirin hidup', 'pengen mati', 'pgn mati', 'ingin mati', 'mau mati', 'gak mau hidup', 'nggak mau hidup', 'nyakitin diri', 'menyakiti diri', 'lukain diri', 'self harm', 'gantung diri', 'overdosis'], go: 'krisis' },

    { k: ['depresi', 'putus asa', 'hampa', 'kosong banget', 'capek hidup', 'lelah hidup', 'nggak ada yang peduli', 'gak ada yang peduli', 'sendirian banget', 'kesepian banget', 'nangis terus', 'sakit hati banget', 'ditinggal', 'cerai', 'meninggal', 'kehilangan'], go: 'berat' },

    { k: ['halo', 'hai', 'hallo', 'hi ', 'assalam', 'permisi', 'pagi', 'siang', 'sore', 'malam'], go: 'start' },
    { k: ['curhat', 'cerita', 'didengerin', 'butuh teman', 'teman ngobrol', 'ngobrol', 'temenin', 'nemenin'], go: 'layanan' },
    { k: ['sleep call', 'sleepcall', 'teman tidur', 'susah tidur', 'insomnia', 'nemenin tidur', 'sampai tidur'], go: 'sleepcall' },
    { k: ['offline', 'rental pacar', 'kondangan', 'acara keluarga', 'reuni', 'ketemu langsung', 'nikahan'], go: 'offline' },
    { k: ['tarif', 'harga', 'biaya', 'berapaan', 'berapa duit', 'bayar berapa', 'price', 'murah'], go: 'tarif' },
    { k: ['cara pesan', 'gimana pesan', 'cara order', 'booking', 'daftar customer', 'cara mulai', 'gimana caranya'], go: 'pesan' },
    { k: ['aman', 'privasi', 'data', 'nomor bocor', 'penipuan', 'scam', 'terpercaya'], go: 'aman' },
    { k: ['aturan', 'boleh', 'tidak boleh', 'nggak boleh', 'batasan', 'rules', 'plus', 'nakal', 'dewasa'], go: 'aturan' },
    { k: ['lapor', 'komplain', 'talent aneh', 'nggak sopan', 'gak sopan', 'melanggar'], go: 'lapor' },
    { k: ['jadi talent', 'daftar talent', 'lowongan', 'kerja', 'gabung', 'rekrut', 'melamar'], go: 'jaditalent' },
    { k: ['gaji', 'bayaran', 'penghasilan', 'komisi', 'dibayar kapan', 'pencairan'], go: 'bayarantalent' },
    { k: ['nggak cocok', 'gak cocok', 'tidak cocok', 'ganti talent', 'bosen', 'garing'], go: 'cocok' },
    { k: ['layanan', 'jasa apa', 'ini apa', 'gimana sih', 'maksudnya'], go: 'layanan' },
    { k: ['talent', 'orangnya', 'siapa aja', 'yang online', 'cewek', 'cowok', 'lihat profil'], act: 'talent' },
    { k: ['cs', 'admin', 'manusia', 'orang beneran', 'wa', 'whatsapp', 'hubungi'], act: 'wa' },
    { k: ['makasih', 'terima kasih', 'thanks', 'oke sip', 'siap', 'noted'], go: 'tutup' }
  ];

  /* Kata kunci bahasa Inggris, untuk pengunjung situs versi EN. Digabung ke
     aturan yang sama sehingga urutannya tetap: yang paling sensitif dulu.
     Kata pendek diberi spasi supaya "ok" tidak ikut cocok dengan "book". */
  var RULES_EN = {
    krisis: ['suicide', 'suicidal', 'kill myself', 'end my life', 'want to die', 'wanna die', 'hurt myself', 'self-harm', 'self harm', 'overdose', 'no reason to live'],
    berat: ['depressed', 'depression', 'hopeless', 'empty inside', 'so lonely', 'very lonely', 'nobody cares', 'no one cares', 'heartbroken', 'broke up', 'divorce', 'passed away', 'grieving', 'keep crying'],
    start: [' hello', ' hey ', 'good morning', 'good evening', 'good afternoon'],
    layanan: [' vent', 'talk to someone', 'someone to talk', 'listen to me', 'lonely', 'what is this', 'what do you do', 'what service'],
    sleepcall: ['sleep call', "can't sleep", 'cant sleep', 'fall asleep', 'insomnia'],
    offline: ['rent a date', 'wedding', 'family event', 'reunion', 'meet in person', 'in person'],
    tarif: ['price', ' rate', ' rates', 'cost', 'how much', ' fee', 'cheap', 'expensive'],
    pesan: ['how to book', 'how do i book', 'booking', ' book ', ' order', 'sign up', 'register', 'how does it work', 'get started'],
    aman: [' safe', 'privacy', 'private', ' scam', ' trust', 'secure'],
    aturan: [' rules', 'allowed', 'boundaries', 'sexual', ' adult', 'nsfw'],
    lapor: ['report', 'complain', ' rude', 'harass'],
    jaditalent: ['become a talent', 'be a talent', ' join ', ' apply', ' job ', 'hiring', 'work with you'],
    bayarantalent: ['salary', 'payout', 'get paid', ' earn', 'commission'],
    cocok: ['not a match', 'not a good fit', 'change talent', 'another talent', 'boring'],
    talent: [' talents', 'who is online', 'who\'s online', ' profile', ' girl', ' guy'],
    wa: [' human', 'real person', 'contact', 'customer service', 'support'],
    tutup: ['thank you', 'thanks', ' thx ', ' ok ', ' okay ', ' noted ']
  };
  RULES.forEach(function (r) {
    var kunci = r.go || r.act;
    if (RULES_EN[kunci]) { r.k = r.k.concat(RULES_EN[kunci]); }
  });

  /* ======================= 4. ENGINE ======================= */
  var SID = (function () {
    try {
      var s = sessionStorage.getItem('tc_sid');
      if (!s) { s = 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 7); sessionStorage.setItem('tc_sid', s); }
      return s;
    } catch (e) { return 'c' + Date.now().toString(36); }
  })();

  var riwayat = [];
  var root, panel, body, quickWrap, inputEl, bubbleBtn, badgeEl, statusEl;
  var buka = false, sibuk = false, meleset = 0, terakhirDari = null, sesi = 0;

  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function polos(h) { return String(h).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim(); }
  function jam() {
    var d = new Date();
    return ('0' + d.getHours()).slice(-2) + (document.documentElement.lang === 'en' ? ':' : '.') + ('0' + d.getMinutes()).slice(-2);
  }

  // Jeda ketik yang meniru orang: ikut panjang kalimat, plus variasi acak,
  // dan sesekali berhenti agak lama seperti orang yang mikir dulu.
  function jedaKetik(teks) {
    var n = polos(teks).length;
    var d = 380 + n * 19;
    d *= (0.78 + Math.random() * 0.5);
    if (Math.random() < 0.18) d += 350 + Math.random() * 450;
    return Math.max(520, Math.min(2400, Math.round(d)));
  }
  function jedaAntar() { return Math.round(150 + Math.random() * 260); }

  function log(tipe, isi) {
    if (!CONFIG.webhook) return;
    var data = {
      sessionId: SID, type: tipe, site: location.hostname,
      page: location.pathname, ts: new Date().toISOString(),
      ref: document.referrer || '', payload: isi || {},
      transcript: riwayat.slice(-40)
    };
    try {
      fetch(CONFIG.webhook, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data), keepalive: true, mode: 'cors'
      }).catch(function () { });
    } catch (e) { }
  }

  function css() {
    var B = CONFIG.biru, BT = CONFIG.biruTua, T = CONFIG.aksen, TT = CONFIG.aksenTua, L = CONFIG.lembut;
    var s = document.createElement('style');
    s.id = 'tc-style';
    var aturan = [
      // specificity nol, supaya semua aturan di bawah tetap menang
      ':where(#tc,#tc *){box-sizing:border-box;margin:0;padding:0;max-width:100%}',
      '#tc{position:fixed;right:20px;bottom:20px;z-index:2147483000;font-family:"DM Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;line-height:1.5}',
      '#tc,#tc *{cursor:default}',
      '#tc button,#tc a,#tc select{cursor:pointer}',
      '#tc input,#tc textarea,#tc .tc-msg{cursor:text}',
      '#tc .tc-msg a{cursor:pointer}',

      '#tc-btn{width:58px;height:58px;border-radius:50%;border:1px solid rgba(15,45,138,.10);background:#FFFFFF;color:' + B + ';box-shadow:0 8px 22px -6px rgba(2,7,24,.55),0 20px 46px -22px rgba(2,7,24,.85);display:flex;align-items:center;justify-content:center;transition:transform .2s cubic-bezier(.2,.9,.3,1.2);position:relative}',
      '#tc-btn:hover{transform:scale(1.07)}',
      '#tc-btn:active{transform:scale(.95)}',
      '#tc-btn svg{width:26px;height:26px;fill:#1E4BD0}',
      '#tc-badge{position:absolute;top:0;right:0;width:14px;height:14px;border-radius:50%;background:' + T + ';display:none;border:2.5px solid #fff}',

      '#tc-panel{position:absolute;right:0;bottom:74px;width:386px;max-width:calc(100vw - 32px);height:min(608px,calc(100vh - 130px));background:#fff;border-radius:20px;box-shadow:0 24px 64px rgba(10,25,70,.34),0 2px 8px rgba(10,25,70,.14);display:none;flex-direction:column;overflow:hidden;transform-origin:bottom right}',
      '#tc-panel.on{display:flex;animation:tcIn .28s cubic-bezier(.2,.9,.3,1.1)}',
      '@keyframes tcIn{from{opacity:0;transform:translateY(16px) scale(.96)}to{opacity:1;transform:none}}',

      '#tc-head{background:linear-gradient(135deg,' + B + ' 0%,#1a3fb0 100%);color:#fff;padding:15px 16px;display:flex;align-items:center;gap:11px;flex:0 0 auto}',
      '#tc-av{width:40px;height:40px;border-radius:50%;background:' + T + ';color:' + BT + ';display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;overflow:hidden;flex:0 0 40px;position:relative}',
      '#tc-av img{width:100%;height:100%;object-fit:cover;border-radius:50%}',
      '#tc-av::after{content:"";position:absolute;right:-1px;bottom:-1px;width:11px;height:11px;border-radius:50%;background:#7FB0FF;border:2.5px solid ' + B + '}',
      '#tc-head h4{font-size:15px;font-weight:600;line-height:1.25;letter-spacing:-.01em}',
      '#tc-head p{font-size:11.5px;opacity:.88;margin-top:2px;font-weight:450;line-height:1.3;min-height:15px}',
      '#tc-close{margin-left:auto;background:rgba(255,255,255,.15);border:0;color:#fff;width:29px;height:29px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;line-height:1;transition:background .15s;flex-shrink:0}',
      '#tc-close:hover{background:rgba(255,255,255,.28)}',

      '#tc-body{flex:1 1 auto;min-height:0;overflow-y:auto;overflow-x:hidden;padding:16px 16px 8px;background:#fafbfd;display:flex;flex-direction:column;scroll-behavior:smooth;overscroll-behavior:contain;-webkit-overflow-scrolling:touch}',
      '#tc-body::-webkit-scrollbar{width:4px}',
      '#tc-body::-webkit-scrollbar-thumb{background:#d4d9e6;border-radius:2px}',

      '.tc-row{display:flex;gap:8px;align-items:flex-end;margin-top:11px;flex:0 0 auto;animation:tcUp .28s cubic-bezier(.2,.9,.3,1.05)}',
      '.tc-row.lanjut{margin-top:3px}',
      '@keyframes tcUp{from{opacity:0;transform:translateY(9px)}to{opacity:1;transform:none}}',
      '.tc-row.aku{flex-direction:row-reverse}',
      '.tc-mini{width:27px;height:27px;border-radius:50%;background:' + T + ';color:' + BT + ';font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex:0 0 27px;overflow:hidden}',
      '.tc-mini img{width:100%;height:100%;object-fit:cover;border-radius:50%}',
      '.tc-row.lanjut .tc-mini{visibility:hidden}',

      '.tc-msg{max-width:calc(100% - 42px);padding:10px 14px;border-radius:18px;border-bottom-left-radius:6px;font-size:14px;line-height:1.55;color:#141a2e;background:#fff;box-shadow:0 1px 2px rgba(10,25,70,.09);min-width:0;word-break:break-word;overflow-wrap:anywhere}',
      '.tc-row.aku .tc-msg{background:' + B + ';color:#fff;border-bottom-left-radius:18px;border-bottom-right-radius:6px;box-shadow:0 2px 8px rgba(15,45,138,.26)}',
      '.tc-msg a{color:' + BT + ';font-weight:600;text-decoration:underline;text-underline-offset:2px}',
      '.tc-row.aku .tc-msg a{color:#fff}',
      '.tc-msg b{font-weight:640}',

      '.tc-jam{font-size:10px;color:#9aa2b8;margin:4px 0 0 43px;flex:0 0 auto;letter-spacing:.02em}',
      '.tc-jam.aku{margin:4px 43px 0 0;text-align:right}',

      '.tc-msg.kaya{width:calc(100% - 42px);max-width:calc(100% - 42px);padding:0;background:transparent;box-shadow:none;border-radius:0}',
      '.tc-kartu{background:#fff;border:1px solid #e7eaf3;border-radius:14px;padding:12px 14px;margin-bottom:8px}',
      '.tc-kartu:last-child{margin-bottom:0}',
      '.tc-kartu.utama{border-color:' + T + ';box-shadow:0 0 0 2.5px ' + L + '}',
      '.tc-tag{display:inline-block;margin-bottom:7px;background:' + T + ';color:' + BT + ';font-size:9.5px;font-weight:700;padding:3px 8px;border-radius:7px;letter-spacing:.04em;text-transform:uppercase;line-height:1.4}',
      '.tc-kartu-atas{display:flex;align-items:baseline;justify-content:space-between;gap:10px}',
      '.tc-kartu-t{font-size:13.5px;font-weight:650;color:#141a2e;min-width:0}',
      '.tc-kartu-h{font-size:12px;font-weight:650;color:' + TT + ';white-space:nowrap;flex-shrink:0}',
      '.tc-kartu-d{font-size:12.5px;color:#666f88;margin-top:5px;line-height:1.5}',

      '.tc-list{background:#fff;border:1px solid #e7eaf3;border-radius:14px;padding:12px 14px;display:flex;flex-direction:column;gap:8px}',
      '.tc-li{display:grid;grid-template-columns:15px minmax(0,1fr);gap:9px;font-size:13px;line-height:1.5;color:#2c3348}',
      '.tc-li svg{width:13px;height:13px;fill:' + TT + ';margin-top:4px}',

      '.tc-steps{background:#fff;border:1px solid #e7eaf3;border-radius:14px;padding:13px 14px;display:flex;flex-direction:column;gap:12px}',
      '.tc-step{display:grid;grid-template-columns:22px minmax(0,1fr);gap:11px;align-items:start}',
      '.tc-step-n{width:22px;height:22px;border-radius:8px;background:' + L + ';color:' + TT + ';font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;margin-top:1px}',
      '.tc-step-t{font-size:13px;font-weight:650;color:#141a2e;line-height:1.3}',
      '.tc-step-d{font-size:12.5px;color:#666f88;line-height:1.5;margin-top:2px}',

      '.tc-typing{display:flex;gap:4px;padding:14px 15px;width:auto}',
      '.tc-typing i{width:6.5px;height:6.5px;border-radius:50%;background:#b6bdd0;animation:tcBl 1.25s infinite}',
      '.tc-typing i:nth-child(2){animation-delay:.18s}.tc-typing i:nth-child(3){animation-delay:.36s}',
      '@keyframes tcBl{0%,62%,100%{opacity:.32;transform:translateY(0)}31%{opacity:1;transform:translateY(-3.5px)}}',

      '#tc-quick{padding:11px 16px 12px;background:#fafbfd;display:flex;flex-wrap:wrap;gap:6px;flex:0 0 auto;border-top:1px solid #eef0f6;max-height:120px;overflow-y:auto}',
      '#tc-quick:empty{display:none}',
      '.tc-q{background:#fff;border:1px solid #d3dcf2;color:' + B + ';padding:8px 13px;border-radius:20px;font-size:12.5px;font-weight:550;line-height:1.25;font-family:inherit;transition:.15s;white-space:nowrap;flex-shrink:0}',
      '.tc-q:hover{background:' + B + ';border-color:' + B + ';color:#fff}',
      '.tc-q:active{transform:scale(.97)}',
      '.tc-q.wa{border-color:#4B7BEF;color:#1B3FA8}',
      '.tc-q.wa:hover{background:#4B7BEF;border-color:#4B7BEF;color:#fff}',

      '#tc-foot{border-top:1px solid #eef0f6;padding:10px 12px;display:flex;gap:8px;background:#fff;flex:0 0 auto;align-items:center}',
      '#tc-in{flex:1 1 auto;min-width:0;border:0;outline:0;font-size:14px;padding:11px 15px;background:#f2f4f9;border-radius:22px;color:#141a2e;font-family:inherit}',
      '#tc-in::placeholder{color:#9aa2b8}',
      '#tc-send{width:39px;height:39px;border-radius:50%;border:0;background:' + B + ';display:flex;align-items:center;justify-content:center;flex:0 0 39px;transition:.15s}',
      '#tc-send:hover{background:' + BT + '}',
      '#tc-send svg{width:16px;height:16px;fill:#fff}',

      '@media(max-width:480px){',
      '#tc{right:14px;bottom:14px}',
      '#tc-panel{position:fixed;inset:0;width:100%;max-width:100%;height:100%;border-radius:0}',
      '#tc-panel.on{animation:none}',
      '#tc-btn{width:54px;height:54px}',
      '.tc-msg{font-size:14.5px}',
      '.tc-q{font-size:13px}',
      '}',
      '@media(prefers-reduced-motion:reduce){#tc *{animation:none!important;transition:none!important}#tc-body{scroll-behavior:auto}}'
    ];
    if (CONFIG.sembunyikanTombol) {
      aturan.push(CONFIG.sembunyikanTombol + '{display:none!important}');
    }
    s.textContent = aturan.join('');
    document.head.appendChild(s);
  }

  function ava(kelas) {
    return CONFIG.avatarUrl
      ? '<div class="' + kelas + '"><img src="' + CONFIG.avatarUrl + '" alt=""></div>'
      : '<div class="' + kelas + '">' + CONFIG.avatar + '</div>';
  }

  var CEK = '<svg viewBox="0 0 24 24"><path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z"/></svg>';

  function blok(b) {
    if (b.cards) {
      return b.cards.map(function (c) {
        return '<div class="tc-kartu' + (c.tag ? ' utama' : '') + '">' +
          (c.tag ? '<span class="tc-tag">' + esc(T(c.tag)) + '</span>' : '') +
          '<div class="tc-kartu-atas"><span class="tc-kartu-t">' + esc(T(c.t)) + '</span>' +
          (c.now ? '<span class="tc-kartu-h">' + esc(T(c.now)) + '</span>' : '') + '</div>' +
          (c.d ? '<div class="tc-kartu-d">' + esc(T(c.d)) + '</div>' : '') + '</div>';
      }).join('');
    }
    if (b.bullets) {
      return '<div class="tc-list">' + b.bullets.map(function (t) {
        return '<div class="tc-li">' + CEK + '<span>' + esc(T(t)) + '</span></div>';
      }).join('') + '</div>';
    }
    if (b.steps) {
      return '<div class="tc-steps">' + b.steps.map(function (s, i) {
        return '<div class="tc-step"><span class="tc-step-n">' + (i + 1) + '</span>' +
          '<div><div class="tc-step-t">' + esc(T(s.t)) + '</div>' +
          (s.d ? '<div class="tc-step-d">' + esc(T(s.d)) + '</div>' : '') + '</div></div>';
      }).join('') + '</div>';
    }
    return '';
  }

  function bangun() {
    root = document.createElement('div');
    root.id = 'tc';
    root.innerHTML =
      '<div id="tc-panel" role="dialog" aria-label="Chat TemanCerita">' +
      '<div id="tc-head"><div id="tc-av">' +
      (CONFIG.avatarUrl ? '<img src="' + CONFIG.avatarUrl + '" alt="">' : CONFIG.avatar) + '</div>' +
      '<div style="min-width:0"><h4>' + CONFIG.nama + '</h4><p id="tc-status">Online</p></div>' +
      '<button id="tc-close" type="button" aria-label="Tutup chat">&times;</button></div>' +
      '<div id="tc-body" aria-live="polite"></div>' +
      '<div id="tc-quick"></div>' +
      '<div id="tc-foot">' +
      '<input id="tc-in" placeholder="Tulis pesan..." autocomplete="off" aria-label="Tulis pesan">' +
      '<button id="tc-send" type="button" aria-label="Kirim"><svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg></button>' +
      '</div></div>' +
      '<button id="tc-btn" type="button" aria-label="Buka chat">' +
      '<svg viewBox="0 0 24 24"><path d="M20 2H4a2 2 0 00-2 2v18l4-4h14a2 2 0 002-2V4a2 2 0 00-2-2zM7 9h10v2H7V9zm6 5H7v-2h6v2zm4-6H7V6h10v2z"/></svg>' +
      '<span id="tc-badge"></span></button>';
    document.body.appendChild(root);

    panel = root.querySelector('#tc-panel');
    body = root.querySelector('#tc-body');
    quickWrap = root.querySelector('#tc-quick');
    inputEl = root.querySelector('#tc-in');
    bubbleBtn = root.querySelector('#tc-btn');
    badgeEl = root.querySelector('#tc-badge');
    statusEl = root.querySelector('#tc-status');
    statusEl.textContent = 'Online';

    bubbleBtn.onclick = toggle;
    root.querySelector('#tc-close').onclick = toggle;
    root.querySelector('#tc-send').onclick = kirim;
    inputEl.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); kirim(); } };
  }

  function toggle() {
    buka = !buka;
    panel.classList.toggle('on', buka);
    badgeEl.style.display = 'none';
    if (buka) {
      if (!body.children.length) { log('open'); setTimeout(function () { ke('start'); }, CONFIG.sapaJeda); }
      if (window.innerWidth > 480) setTimeout(function () { inputEl.focus(); }, 300);
    }
  }

  function turun() {
    requestAnimationFrame(function () { body.scrollTop = body.scrollHeight; });
  }

  function taruh(dari, html, kaya) {
    var row = document.createElement('div');
    var lanjut = (terakhirDari === dari);
    row.className = 'tc-row' + (dari === 'aku' ? ' aku' : '') + (lanjut ? ' lanjut' : '');
    // pesan yang diketik pengunjung tidak ikut diterjemahkan bahasa.js
    if (dari === 'aku') { row.setAttribute('data-bahasa', 'asli'); }
    row.innerHTML = (dari === 'aku' ? '' : ava('tc-mini')) +
      '<div class="tc-msg' + (kaya ? ' kaya' : '') + '">' + html + '</div>';
    body.appendChild(row);

    var lama = body.querySelector('.tc-jam');
    while (lama) { lama.remove(); lama = body.querySelector('.tc-jam'); }
    var cap = document.createElement('div');
    cap.className = 'tc-jam' + (dari === 'aku' ? ' aku' : '');
    cap.textContent = jam();
    body.appendChild(cap);

    terakhirDari = dari;
    turun();
    riwayat.push({ from: dari, text: polos(html), t: Date.now() });
  }

  function ketik(on) {
    var lama = body.querySelector('.tc-t-row');
    if (lama) lama.remove();
    statusEl.textContent = on ? T('sedang mengetik...') : 'Online';
    if (!on) return;
    var r = document.createElement('div');
    r.className = 'tc-row tc-t-row' + (terakhirDari === 'bot' ? ' lanjut' : '');
    r.innerHTML = ava('tc-mini') + '<div class="tc-msg tc-typing"><i></i><i></i><i></i></div>';
    body.appendChild(r);
    turun();
  }

  function tombol(list) {
    quickWrap.innerHTML = '';
    (list || []).forEach(function (q) {
      var b = document.createElement('button');
      b.className = 'tc-q' + (q.act === 'wa' ? ' wa' : '');
      b.type = 'button';
      b.textContent = T(q.t);
      b.onclick = function () {
        taruh('aku', esc(T(q.t)));
        quickWrap.innerHTML = '';
        log('click', { label: q.t, target: q.go || q.act });
        if (q.act === 'wa' && riwayat.length) { riwayat[riwayat.length - 1].pemicuWa = true; }
        if (q.act) aksi(q.act); else ke(q.go);
      };
      quickWrap.appendChild(b);
    });
    setTimeout(turun, 40);
  }

  function ke(id) {
    var n = KB[id] || KB.nyerah;
    var antre = n.say.slice();
    sibuk = true; tombol([]);
    (function lanjut() {
      if (!antre.length) {
        ketik(false);
        sesi++;
        var q = (n.quick || []).slice();
        // Tombol CS baru ditawarkan setelah Kirana menjawab beberapa topik.
        // Node yang sudah punya tombol WhatsApp sendiri dilewat, biar tidak dobel.
        var bolehCS = !n.tanpaCS && !q.some(function (x) { return x.act === 'wa'; });
        if (bolehCS && sesi >= CONFIG.sesiSebelumCS) q.push({ t: 'Belum terjawab? Hubungi CS', act: 'wa' });
        if (bolehCS && sesi === CONFIG.sesiSebelumCS) {
          // sekali saja, biar tombol hijaunya tidak muncul tiba-tiba tanpa penjelasan
          ketik(true);
          setTimeout(function () {
            ketik(false);
            taruh('bot', T('Oh iya, kalau ada yang belum kejawab dari aku, langsung hubungi tim kami aja ya.'));
            sibuk = false; tombol(q);
          }, 950);
        } else {
          sibuk = false; tombol(q);
        }
        return;
      }
      var item = antre.shift();
      var kaya = (typeof item === 'object');
      var html = kaya ? blok(item) : T(item);
      ketik(true);
      setTimeout(function () {
        ketik(false);
        taruh('bot', html, kaya);
        setTimeout(lanjut, jedaAntar());
      }, kaya ? 780 + Math.random() * 420 : jedaKetik(html));
    })();
  }

  function aksi(a) {
    if (a === 'wa') keWa();
    else if (a === 'talent') keBagian('#talents', 'Aku bukain daftar talentnya ya.');
    else if (a === 'harga') keBagian('#layanan', 'Aku bukain bagian layanannya ya.');
  }

  function keBagian(sel, pesan) {
    var el = document.querySelector(sel);
    sibuk = true; ketik(true);
    setTimeout(function () {
      ketik(false);
      taruh('bot', T(pesan));
      sibuk = false;
      tombol([{ t: 'Balik ke awal', go: 'start' }]);
      setTimeout(function () {
        if (buka) toggle();
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        else location.hash = sel;
      }, 700);
    }, 650);
  }

  function keWa() {
    /* Pesan atau tombol yang memicu sambungan ke admin tidak ikut jadi konteks. */
    var terakhir = riwayat.filter(function (x) { return x.from === 'aku' && !x.pemicuWa; }).slice(-3)
      .map(function (x) { return x.text; }).join(' / ');
    var pesan = T('Halo TemanCerita, aku dari website.') + (terakhir ? ' ' + T('Tadi aku tanya soal: ' + terakhir + (/[.!?\u2026]$/.test(terakhir) ? '' : '.')) : '') + ' ' + T('Boleh dibantu?');
    var url = 'https://wa.me/' + CONFIG.whatsapp + '?text=' + encodeURIComponent(pesan);
    log('handoff_wa', { konteks: terakhir });
    sibuk = true; ketik(true);
    setTimeout(function () {
      ketik(false);
      taruh('bot', T('Oke, aku sambungin ke tim kami. Kalau tabnya nggak kebuka,') + ' <a href="' + url + '" target="_blank" rel="noopener">' + T('klik di sini') + '</a>.');
      window.open(url, '_blank');
      sibuk = false;
      tombol([{ t: 'Balik ke awal', go: 'start' }]);
    }, 720);
  }

  function cocokkan(txt) {
    var t = ' ' + txt.toLowerCase() + ' ';
    for (var i = 0; i < RULES.length; i++) {
      for (var j = 0; j < RULES[i].k.length; j++) {
        if (t.indexOf(RULES[i].k[j]) > -1) return RULES[i];
      }
    }
    return null;
  }

  function kirim() {
    var v = inputEl.value.trim();
    if (!v || sibuk) return;
    inputEl.value = '';
    taruh('aku', esc(v));
    quickWrap.innerHTML = '';
    var r = cocokkan(v);
    log('msg', { text: v, matched: r ? (r.go || r.act) : null });
    if (r) { meleset = 0; if (r.act === 'wa' && riwayat.length) { riwayat[riwayat.length - 1].pemicuWa = true; } if (r.act) aksi(r.act); else ke(r.go); }
    else {
      meleset++;
      if (meleset >= 2) { meleset = 0; ke('nyerah'); }
      else {
        sibuk = true; ketik(true);
        setTimeout(function () {
          ketik(false);
          taruh('bot', T('Aduh, aku belum nangkep maksudnya.'));
          setTimeout(function () {
            taruh('bot', T('Coba pilih salah satu di bawah, atau tulis ulang pakai kata yang lebih spesifik ya.'));
            sibuk = false;
            tombol(KB.start.quick);
          }, 700);
        }, 900);
      }
    }
  }

  function mulai() {
    if (document.getElementById('tc')) return;
    css(); bangun();
    setTimeout(function () { badgeEl.style.display = 'block'; }, 4500);
    if (CONFIG.bukaSendiri) setTimeout(function () { if (!buka) toggle(); }, CONFIG.bukaSendiriSetelah);
    window.TemanCeritaChat = { buka: function () { if (!buka) toggle(); }, config: CONFIG, kb: KB };
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai);
  else mulai();
})();
