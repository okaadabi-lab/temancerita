"""Server contoh untuk mencoba aplikasi di simulator iPhone.

Semua nama dan isi di sini rekaan. Tidak ada data pengguna asli dan tidak ada
sambungan ke server TemanCerita. Jalankan: python3 ios/uji/server_contoh.py
"""
import json
import os
import re
import subprocess
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse


def layanan(tarif):
    return [{'kode': k, 'label': l, 'tarif': tarif, 'satuan': 'jam', 'per_jam': tarif, 'sendiri': False} for k, l in (('voice_call', 'Voice Call'), ('sleep_call', 'Sleep Call'))]


def talent(i, nama, kota, hobi, tarif, sesi, ulasan, online, suara):
    return {
        'id': i, 'nama': nama, 'umur': 24, 'gender': 'P', 'kota': kota, 'minat': 'Music', 'foto': None, 'hobi': hobi,
        'tarif_per_jam': tarif, 'tarif_teks': '', 'layanan': ['voice_call', 'sleep_call'], 'tarif_mulai': tarif,
        'tarif_mulai_teks': 'Rp%s/jam' % f'{tarif:,}'.replace(',', '.'), 'tarif_layanan': layanan(tarif), 'terverifikasi': i % 3 != 0,
        'offline': False, 'online': online, 'jadwal_teks': 'Sen-Jum 20.00-02.00',
        'paket': [{'kode': k, 'label': l, 'durasi': [{'menit': m, 'label': f'{m // 60} jam', 'harga': tarif * m // 60} for m in ms]} for k, l, ms in (('voice_call', 'Voice Call', (60, 120)), ('sleep_call', 'Sleep Call', (60, 120, 180, 240)))],
        'order_selesai': sesi, 'rating': 4.9 if ulasan else 0, 'jumlah_rating': ulasan, 'contoh_suara': {'id': i, 'durasi': 18} if suara else None,
    }


TALENT = [
    talent(1, 'Nadira', 'Bandung', 'film lama, kucing, dan drama kantor', 25000, 21, 2, True, True),
    talent(2, 'Rama', 'Yogyakarta', 'musik indie, buku, dan jalan malam', 20000, 14, 5, True, False),
    talent(3, 'Salsa', 'Surabaya', 'masakan rumahan dan cerita keluarga', 20000, 0, 0, False, True),
    talent(4, 'Bagas', 'Semarang', 'bola, game, dan hal random tengah malam', 30000, 6, 1, False, False),
]
AKUN = {'id': 9, 'peran': 'customer', 'nama': 'Akun Contoh', 'email': 'contoh@contoh.id', 'hp': '', 'terverifikasi': True, 'bergabung': '2026-12-01T10:00:00+07:00', 'tampil_kontributor': False}
DOMPET = {
    'saldo': 50000, 'ditahan': 0, 'tersedia': 50000, 'pilihan': [], 'minimal': 20000, 'maksimal': 5000000, 'bonus_min': 100000, 'bonus_persen': 5,
    'qris_aktif': False, 'isi_tersedia': False, 'qris_merchant': '', 'otomatis': False, 'topup': None, 'riwayat': [],
    'apple': {'aktif': True, 'akun': '0f0e0d0c-0b0a-4908-8706-050403020100', 'produk': [{'id': f'saldo_{n}rb', 'saldo': n * 1000} for n in (25, 50, 100, 250, 500)]},
    'mutasi': [{'jumlah': 50000, 'ket': 'Isi saldo lewat App Store', 'waktu': '2026-12-26T20:00:00+07:00'}],
}


class Jawab(BaseHTTPRequestHandler):
    def _kirim(self, data, status=200):
        b = json.dumps({'ok': True, 'data': data} if status == 200 else {'ok': False, 'galat': data}).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def do_GET(self):
        if self.path.startswith('/potret/'):
            nama = re.sub(r'[^a-z0-9-]', '', self.path.rsplit('/', 1)[1])
            r = subprocess.run(['xcrun', 'simctl', 'io', os.environ.get('UDID', 'booted'), 'screenshot', f'/tmp/layar/{nama}.png'], capture_output=True, text=True)
            print('POTRET', nama, r.returncode, flush=True)
            return self._kirim({})
        toko = self.headers.get('X-TC-Toko')
        j = urlparse(self.path).path.removeprefix('/api/')
        print('GET', j, 'toko=%s' % toko, flush=True)
        if j == 'info':
            return self._kirim({'app_minimal': '1.0.0', 'app_terbaru': '', 'google_client': '', 'facebook': True, 'apple': True, 'link_unduh': ''})
        if j == 'talent':
            return self._kirim({'total': len(TALENT), 'batas': 20, 'lewati': 0, 'talent': TALENT})
        if j == 'talent/saringan':
            return self._kirim({'minat': [{'nilai': m, 'jumlah': 3} for m in ('Music', 'Film', 'Traveling', 'Gaming', 'Food')], 'layanan': [{'kode': 'voice_call', 'label': 'Voice Call', 'ikon': ''}, {'kode': 'sleep_call', 'label': 'Sleep Call', 'ikon': ''}], 'gender': []})
        if j.startswith('talent/') and j.split('/')[1].isdigit() and j.count('/') == 1:
            t = TALENT[int(j.split('/')[1]) - 1]
            return self._kirim({'talent': {**t, 'bio': 'Suka dengerin cerita orang sampai larut. Santai aja, nggak perlu mikir mau mulai dari mana.', 'jadwal': {}, 'catatan_jadwal': '', 'tarif_offline': 0, 'offline_terverifikasi': False, 'contoh_suara_daftar': [t['contoh_suara']] if t['contoh_suara'] else [], 'top_kontributor': [], 'galeri': []},
                                'ulasan': [{'nama': 'A***', 'rating': 5, 'komentar': 'Enak diajak ngobrol, nggak menghakimi.', 'waktu': '2026-12-20T22:00:00+07:00'}]})
        if j == 'auth/saya':
            return self._kirim({'peran': 'customer', 'profil': AKUN, 'panel_admin': None})
        if j == 'dompet':
            return self._kirim(DOMPET)
        if j == 'sesi/hitung':
            return self._kirim({'chat': 0, 'pesanan': 0, 'booking': 0})
        return self._kirim({'kode': 'tidak_ada', 'pesan': 'Belum ada di server contoh.'}, 404)

    def do_POST(self):
        n = int(self.headers.get('Content-Length') or 0)
        isi = self.rfile.read(n)
        j = urlparse(self.path).path.removeprefix('/api/')
        print('POST', j, isi[:600].decode(errors='replace') if j == 'aplikasi/galat' else '', flush=True)
        if j == 'auth/masuk':
            return self._kirim({'token': 'contoh', 'peran': 'customer', 'profil': AKUN})
        return self._kirim({})

    def log_message(self, *a):
        pass


if __name__ == '__main__':
    ThreadingHTTPServer(('127.0.0.1', 8099), Jawab).serve_forever()
