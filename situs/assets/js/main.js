// ======================================================
// TemanCerita - shared front-end behaviour
// ======================================================

// Mobile nav toggle
(function () {
    const toggle = document.getElementById('navToggle');
    const menu = document.getElementById('mobileMenu');
    if (!toggle || !menu) return;
    toggle.addEventListener('click', () => {
        toggle.classList.toggle('open');
        menu.classList.toggle('open');
    });
    menu.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
        toggle.classList.remove('open');
        menu.classList.remove('open');
    }));
})();

// Scroll reveal
(function () {
    const els = document.querySelectorAll('.reveal');
    if (!els.length) return;
    const observer = new IntersectionObserver(entries => {
        entries.forEach(en => { if (en.isIntersecting) en.target.classList.add('visible'); });
    }, { threshold: 0.1 });
    els.forEach(el => observer.observe(el));
})();

// Talent filter (server-rendered cards, filtered client-side by data-minat + data-gender)
(function () {
    const bar = document.getElementById('filterBar');
    const genderBar = document.getElementById('genderTabs');
    const serviceBar = document.getElementById('serviceTabs');
    const umurGeser = document.getElementById('umurGeser');
    const grid = document.getElementById('talentGrid');
    if (!grid || (!bar && !genderBar)) return;
    const cards = grid.querySelectorAll('.talent-card');
    let currentMinat = 'all';
    let currentGender = 'all';
    let currentService = 'all';
    let currentVerif = 'all';
    let currentAge = 'all';

    function applyFilters() {
        let visibleCount = 0;
        cards.forEach(card => {
            const minat = (card.dataset.minat || '').split(',');
            const gender = card.dataset.gender || '';
            const offline = card.dataset.offline === '1';
            const verif = card.dataset.verif === '1';
            const minatMatch = currentMinat === 'all' || minat.includes(currentMinat);
            const genderMatch = currentGender === 'all' || gender === currentGender;
            const services = (card.dataset.services || '').split(',');
            const serviceMatch = currentService === 'all' || (currentService === 'offline' ? offline : services.includes(currentService));
            const verifMatch = currentVerif === 'all' || verif;

            /* Umur dibaca dari data kartu, bukan dari tulisan di layar. Tulisan
               di layar bisa berubah bentuknya kapan saja dan penyaringnya ikut
               rusak tanpa ada yang sadar.

               Kartu tanpa umur sengaja tidak muncul waktu ada kelompok umur
               yang dipilih. Menampilkannya berarti orang yang minta 18-21
               dapat kartu yang umurnya tidak diketahui sama sekali. */
            let ageMatch = true;
            if (currentAge !== 'all') {
                const umur = parseInt(card.dataset.umur || '', 10);
                const batas = currentAge.split('-');
                const dari = parseInt(batas[0], 10);
                const sampai = parseInt(batas[1], 10);
                ageMatch = !isNaN(umur) && umur >= dari && umur <= sampai;
            }
            const show = minatMatch && genderMatch && serviceMatch && verifMatch && ageMatch;
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });
        /* Angka di kepala daftar ikut berubah, jadi orang tahu saringannya
           bekerja walau kartunya di luar layar. */
        const jumlah = document.getElementById('talentJumlah');
        if (jumlah) jumlah.textContent = visibleCount + ' talent';
        const emptyMsg = grid.querySelector('.talent-empty-dynamic');
        if (emptyMsg) emptyMsg.remove();
        if (visibleCount === 0) {
            const div = document.createElement('div');
            div.className = 'talent-empty talent-empty-dynamic';
            div.textContent = 'Belum ada talent untuk kategori ini. Coba kategori lain ya!';
            grid.appendChild(div);
        }
        /* Halaman bernomor (halaman-talent.js) kembali ke halaman 1 setiap saringan berubah. */
        if (window.tcHalaman) { window.tcHalaman.saring(); }
    }

    if (bar) {
        bar.addEventListener('click', e => {
            const btn = e.target.closest('.filter-btn');
            if (!btn) return;
            bar.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            currentMinat = btn.dataset.filter;
            applyFilters();
        });
    }

    if (genderBar) {
        /* Saringan terverifikasi tinggal sebaris dengan pilihan gender, tapi
           cara kerjanya beda: ini saklar hidup-mati yang berdiri sendiri, jadi
           bisa digabung dengan gender mana pun. Kelasnya sengaja bukan
           .gender-tab supaya tidak ikut tertangkap penangan di bawahnya. */
        genderBar.addEventListener('click', function (e) {
            const btn = e.target.closest('.verif-tab');
            if (!btn) return;
            const nyala = btn.classList.toggle('active');
            btn.setAttribute('aria-pressed', nyala ? 'true' : 'false');
            currentVerif = nyala ? '1' : 'all';
            applyFilters();
        });

        genderBar.addEventListener('click', e => {
            const btn = e.target.closest('.gender-tab');
            if (!btn) return;
            genderBar.querySelectorAll('.gender-tab').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            currentGender = btn.dataset.gender;
            applyFilters();
        });
    }

    if (serviceBar) {
        serviceBar.addEventListener('click', function (e) {
            const btn = e.target.closest('.gender-tab');
            if (!btn) return;
            serviceBar.querySelectorAll('.gender-tab').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            currentService = btn.dataset.service;
            applyFilters();
        });
    }

    /* Umur digeser, bukan diklik.

       Rentang yang dipecah jadi beberapa tombol selalu salah buat sebagian
       orang: yang mau 19 sampai 23 terpaksa menekan 18-21 lalu kehilangan yang
       22 dan 23. Dengan dua tuas, batasnya ditentukan sendiri. */
    if (umurGeser) {
        const tuasBawah = document.getElementById('umurMin');
        const tuasAtas  = document.getElementById('umurMax');
        const isi       = document.getElementById('umurIsi');
        const teks      = document.getElementById('umurTeks');
        const batasBawah = parseInt(tuasBawah.min, 10);
        const batasAtas  = parseInt(tuasBawah.max, 10);
        const bentang = Math.max(1, batasAtas - batasBawah);

        /* Tuas bawah tidak boleh melewati tuas atas. Kalau dibiarkan,
           rentangnya jadi terbalik dan hasilnya selalu kosong tanpa ada
           petunjuk kenapa. */
        function jepit(yangDigeser) {
            const a = parseInt(tuasBawah.value, 10);
            const b = parseInt(tuasAtas.value, 10);
            if (a > b) {
                if (yangDigeser === tuasBawah) { tuasBawah.value = String(b); }
                else { tuasAtas.value = String(a); }
            }
        }

        function gambar() {
            const a = parseInt(tuasBawah.value, 10);
            const b = parseInt(tuasAtas.value, 10);
            const kiri  = ((a - batasBawah) / bentang) * 100;
            const kanan = ((b - batasBawah) / bentang) * 100;
            isi.style.left = kiri + '%';
            isi.style.width = (kanan - kiri) + '%';
            const penuh = a === batasBawah && b === batasAtas;
            teks.textContent = penuh ? 'Semua umur' : (a + '-' + b + ' tahun');
            /* Lencananya ikut terisi waktu saringannya sedang dipakai, sama
               seperti tombol yang sedang aktif di tiga baris di atasnya. Sekali
               lihat ketahuan baris ini sedang menyaring atau tidak. */
            teks.classList.toggle('aktif', !penuh);
            currentAge = penuh ? 'all' : (a + '-' + b);
        }

        /* Menggambar ulang harus terasa seketika, tapi menyaring 150-an kartu
           di setiap piksel geseran itu pemborosan. Gambarnya langsung,
           saringnya dikumpulkan dulu sebentar.

           Sempat memakai requestAnimationFrame di sini, dan itu salah:
           requestAnimationFrame tidak pernah dipanggil selama tabnya tidak
           tampil, jadi geseran yang dilakukan lalu tabnya ditinggal tidak
           pernah tersaring sama sekali. setTimeout tetap jalan. */
        let antre = 0;
        function saringNanti() {
            if (antre) { return; }
            antre = setTimeout(function () {
                antre = 0;
                applyFilters();
            }, 16);
        }

        [tuasBawah, tuasAtas].forEach(function (tuas) {
            tuas.addEventListener('input', function () {
                jepit(tuas);
                gambar();
                saringNanti();
            });
        });

        gambar();
    }
})();

// Pintasan layanan di hero. Menekan "Sleep Call" sama dengan menekan tombol
// Sleep Call di panel saringan lalu menggulir ke daftar talent. Tidak ada
// logika saring kedua di sini; yang dipakai tombol yang sudah ada.
(function () {
    const pintasan = document.querySelectorAll('[data-layanan-cepat]');
    if (!pintasan.length) return;
    pintasan.forEach(function (chip) {
        chip.addEventListener('click', function () {
            const kode = chip.getAttribute('data-layanan-cepat');
            const tombol = document.querySelector('#serviceTabs [data-service="' + kode + '"]');
            if (tombol) tombol.click();
            const tujuan = document.getElementById('talents');
            if (tujuan) tujuan.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
})();

// Penanda "masih ada yang bisa digeser" di panel saringan.
//
// Bayangan di tepi kanan cuma dinyalakan kalau barisnya memang masih ada
// sisanya. Bayangan yang selalu menyala di baris yang sudah habis bikin orang
// menggeser-geser mencari sesuatu yang tidak ada.
(function () {
    const baris = document.querySelectorAll('.saring-baris');
    if (!baris.length) return;

    function periksa() {
        baris.forEach(function (b) {
            const geser = b.querySelector('.saring-geser');
            if (!geser) return;
            const sisa = geser.scrollWidth - geser.clientWidth - geser.scrollLeft;
            b.classList.toggle('bisa-geser', sisa > 4);
        });
    }

    baris.forEach(function (b) {
        const geser = b.querySelector('.saring-geser');
        if (geser) geser.addEventListener('scroll', periksa, { passive: true });
    });

    // Lebar barisnya berubah waktu layar diputar atau jendela diubah ukurannya,
    // dan yang tadinya kepenuhan bisa jadi muat. Diperiksa ulang, tapi tidak di
    // setiap piksel perubahan.
    let jeda;
    window.addEventListener('resize', function () {
        clearTimeout(jeda);
        jeda = setTimeout(periksa, 150);
    });

    // Huruf yang belum selesai dimuat bikin lebar tombol berubah setelah
    // pemeriksaan pertama, jadi diperiksa lagi begitu hurufnya siap.
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(periksa);
    }

    periksa();
})();

// Generic photo preview for any <input type=file> with data-preview-target
(function () {
    document.querySelectorAll('input[type=file][data-preview-target]').forEach(input => {
        input.addEventListener('change', e => {
            const file = e.target.files[0];
            if (!file) return;
            const previewId = input.dataset.previewTarget;
            const textId = input.dataset.textTarget;
            const img = document.getElementById(previewId);
            const text = textId ? document.getElementById(textId) : null;
            const reader = new FileReader();
            reader.onload = ev => {
                if (img) { img.src = ev.target.result; img.style.display = 'block'; }
                if (text) text.style.display = 'none';
            };
            reader.readAsDataURL(file);
        });
    });
})();

// NOTE: talent chat is now handled via the order modal (openOrderModal / closeOrderModal
// / updateOrderPrice, defined inline in index.php) which creates a real order record
// before handing off to WhatsApp Customer Service. See create-order.php.
