# RSVP — Aplikasi Pendaftaran Acara

Aplikasi bersama untuk **Tugas 1 Komputasi Awan dan Terdistribusi** (pra-UTS).
Pengunjung melihat daftar acara beserta **sisa kuota**, mendaftar lewat formulir, dan
setiap data yang tersimpan mencatat `route_id` server yang menerimanya.

## Anggota & route

| Route | Nama | NIM | Peran |
|---|---|---|---|
| `m0` | Daffandri Faiz Zhafransyah | 103012400056 | Ketua (koordinasi repo) |
| `m1` | Hasnat Ferdiananda | 103012430038 | Anggota |
| `m2` | Rasyid Ridlo | 103012400042 | Anggota |
| `m3` | Gathfan Fadhilah Ananda Syukur | 103012400298 | Anggota |
| `m4` | Faqih Hanif Abdul Rahman | 103012400405 | Anggota |

## Fitur

- **Baca** — daftar acara (judul, waktu, lokasi, deskripsi) dengan bar & angka sisa kuota.
- **Tulis** — form pendaftaran acara dan form pembuatan acara baru.
- **Pencarian & paginasi** — cari acara berdasarkan judul/lokasi/deskripsi, 6 acara per halaman.
- **Pendaftar terbaru** — 10 pendaftar terakhir (email disamarkan), bisa difilter per acara,
  plus jumlah pendaftaran yang diterima tiap server (`m0`–`m4`).
- **Sisa kuota real-time** — AJAX polling ke `api/kuota.php` tiap 10 detik.
- **Ringkasan untuk personal page** — `partials/ringkasan.php` menampilkan 3 acara terdekat.
- **Anti kuota terlampaui** — pendaftaran memakai transaksi + `SELECT … FOR UPDATE`
  dan constraint `UNIQUE (acara_id, email)` untuk mencegah pendaftaran ganda.

## Keamanan

- Semua query memakai **PDO prepared statement** (`ATTR_EMULATE_PREPARES = false`).
- Semua output melewati **`htmlspecialchars()`** (fungsi `e()` di `lib/helpers.php`).
- **Validasi ganda**: JavaScript (`assets/app.js`) dan PHP (`lib/helpers.php`).
- **Token CSRF** pada setiap form; pola Post/Redirect/Get agar form tidak terkirim ulang.
- **Tanpa kredensial di repo**: koneksi selalu membaca `../config/db.php` (di luar `app/`).

## Struktur

```
app/                       ← salinan folder rsvp-app/ dari repo kelompok
├── index.php              ← halaman aplikasi
├── daftar.php             ← handler POST pendaftaran (transaksi)
├── tambah_acara.php       ← handler POST acara baru
├── api/kuota.php          ← JSON sisa kuota (AJAX)
├── lib/
│   ├── bootstrap.php      ← memuat semua file lib/
│   ├── server.php         ← identitas laman (MEMBER_*) dan server (SERVER_ROUTE, SERVER_IP)
│   ├── session.php        ← session di tabel `sesi`, dipakai bersama semua server
│   ├── db.php             ← koneksi PDO (membaca ../config/db.php)
│   └── helpers.php        ← escaping, CSRF, flash, validasi, format tanggal
├── partials/
│   ├── served_by.php      ← banner "Anda dilayani oleh laman …"
│   └── ringkasan.php      ← ringkasan acara untuk personal page
├── assets/app.css, app.js
└── sql/
    ├── schema.sql         ← skema + data awal (anggota, acara, sesi)
    └── create_user.sql    ← user app_local dengan hak minimum
```

File di luar repo (milik masing-masing laptop, **tidak di-commit**):

```
htdocs/personal/
├── index.php, assets/     ← personal page
├── identity.php           ← MEMBER_ROUTE, MEMBER_NAMA, MEMBER_NIM
└── config/
    ├── .htaccess          ← Require all denied
    └── db.php             ← kredensial database lokal
```

## Berjalan di balik load balancer

Setiap virtual host web menyetel dua variabel. Tanpa keduanya (XAMPP), aplikasi berjalan seperti satu server biasa.

```apache
SetEnv SERVER_ROUTE m1
SetEnv SERVER_IP 10.184.0.3
```

- **Banner** menampilkan route dan IP server yang melayani, terpisah dari nama pemilik laman.
- **`route_id`** pada data tersimpan adalah server yang menerima request, bukan pemilik laman.
- **Pendaftaran tetap di satu server.** Tautan dan form aplikasi memakai `url_server()`, yang menambahkan
  `?server=m0`. Load balancer membacanya (`stickysession=server`), sehingga data dicatat oleh server yang
  menampilkan form. Tautan baru di aplikasi juga harus memakai `url_server()`, dan tautan dari personal page
  ke aplikasi memakai `<?= APP_URL ?>`.
- **Session** disimpan di tabel `sesi`, sehingga form yang ditampilkan satu server bisa diproses server lain.
  Jika tabel itu belum ada, aplikasi kembali memakai file session bawaan PHP (hanya cocok untuk satu server).
- **Aset personal page** selalu ditulis dengan `<?= ASET_URL ?>/…`, bukan `assets/…`, supaya CSS dan gambar
  tidak tertukar dengan milik anggota lain. Contoh: `<img src="<?= ASET_URL ?>/img/foto.jpg">`.

Konfigurasi Apache lengkap ada di `BRIEFING-GCP.md` di root repo.

## Instalasi (XAMPP, Windows)

1. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Clone repo kelompok:
   ```bash
   git clone https://github.com/noizydev/rsvp-app.git
   ```
3. Salin isi `personal-mX-nama/personal/` milik Anda (sudah termasuk `app/`) ke `C:\xampp\htdocs\personal\`.
4. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `app/sql/schema.sql` → **Go**.
   (Peringatan: impor ulang akan menghapus dan membuat ulang tabel.)
5. Tab **SQL** → tempel isi `app/sql/create_user.sql` (ganti password bila perlu) → **Go**.
6. Salin `config/db.example.php` menjadi `config/db.php` dan sesuaikan password.
7. Pastikan `identity.php` berisi route Anda sendiri (`m0`…`m4`).
8. Buka `http://localhost/personal/` dan `http://localhost/personal/app/`.

Memperbarui ke versi terbaru: `git pull` di folder repo, lalu ulangi langkah 3.
Perubahan aplikasi dikerjakan di `rsvp-app/`, lalu disalin ke kelima folder `personal-m*/personal/app/`.

## Alur kerja Git

1. Ketua membuat repo, mengundang anggota sebagai collaborator, dan memproteksi branch `main`.
2. Setiap anggota membuat branch fitur, misalnya `feat/form-pendaftaran`.
3. Commit → push → buka **pull request** ke `main`.
4. Minimal satu anggota lain me-review; ketua melakukan merge.
5. Semua anggota `git pull` ke folder `app/` masing-masing.

## Uji keamanan

Isi kolom **Nama** atau **Instansi** dengan:

- `<script>alert(1)</script>` → tersimpan apa adanya, tampil sebagai teks, tidak ada pop-up.
- `' OR '1'='1` → tersimpan apa adanya, tidak ada error SQL, tidak membocorkan data.

Periksa di phpMyAdmin bahwa baris tersimpan dengan `route_id` server Anda.
