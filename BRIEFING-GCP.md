# Briefing Setup Tugas Akhir: RSVP di GCP dengan Load Balancer Apache

Disusun 28 Desember 2026, diperbarui setelah kelima VM dibuat. Pemasangan memakai skrip di [`deploy/`](deploy/README.md).

## 1. Gambaran akhir

```
Browser ──HTTPS──> Cloudflare (rsvp.botly.id) ──HTTPS──> vm-ketua, IP statis 34.101.215.105
                                                          ├─ Load balancer Apache :80/:443
                                                          ├─ Website m0    127.0.0.1:8080
                                                          └─ MySQL         10.184.0.2:3306
                                     IP internal, HTTP :80 │        ▲ semua server memakai
                           ┌──────────────┬────────────────┼────────┴─────┐ database yang sama
                           ▼              ▼                ▼              ▼
                     vm-anggota-1   vm-anggota-2     vm-anggota-3   vm-anggota-4
                     m1 10.184.0.3  m2 10.184.0.4    m3 10.184.0.5  m4 10.184.0.6
```

Setiap refresh menampilkan laman dan IP server berikutnya, lalu kembali ke awal setelah lima server.

**Permisalan:** load balancer adalah petugas antrean di bank. Nasabah (browser) hanya tahu satu pintu masuk, lalu petugas mengarahkan ke teller (server) secara bergiliran. Semua teller memakai buku kas yang sama (database).

| VM | Anggota | Route | IP internal | Tugas |
|---|---|---|---|---|
| `vm-ketua` | Daffandri (ketua) | m0 | 10.184.0.2 | Load balancer, database, website m0 |
| `vm-anggota-1` | Hasnat | m1 | 10.184.0.3 | Website m1 |
| `vm-anggota-2` | Rasyid | m2 | 10.184.0.4 | Website m2 |
| `vm-anggota-3` | Gathfan | m3 | 10.184.0.5 | Website m3 |
| `vm-anggota-4` | Faqih | m4 | 10.184.0.6 | Website m4 |

## 2. Akun GCP

Kelima VM dibuat dalam satu proyek, `tubes-komputasi-awan`, dan satu jaringan (`default`). Semua VM langsung bisa memakai IP internal, jadi **VPC Peering tidak diperlukan**. Peering baru dibutuhkan kalau VM berada di proyek atau jaringan yang berbeda, ibarat membuat pintu penghubung antara dua rumah.

**Biaya dan masa berlaku:**
- Free Trial berisi kredit $300 untuk 90 hari. Pastikan **tanggal presentasi masih di dalam 90 hari** sejak akun dibuat.
- IP eksternal dikenai $0,005/jam, sekitar $3,65 per bulan per VM. IP statis yang menganggur $0,01/jam.
- Pasang budget alert di menu Billing.

## 3. Fase 1: GCP (sudah dikerjakan)

| Bagian | Isi |
|---|---|
| Lokasi | `asia-southeast2-a` (Jakarta) |
| Sistem operasi | Ubuntu 24.04 LTS |
| Ukuran | `vm-ketua` e2-small karena menjalankan tiga peran, `vm-anggota-1` e2-micro |
| IP statis | `ip-lb` = 34.101.215.105, dipakai `vm-ketua` |
| Firewall dari internet | Port 80 dan 443 hanya untuk VM bertag `http-server` dan `https-server`, yaitu `vm-ketua` |
| Firewall antar-VM | Aturan bawaan `default-allow-internal` mengizinkan semua port, termasuk 80 dan 3306 |

IP statis wajib untuk ketua. IP eksternal biasa dilepas saat VM dimatikan, sehingga domain akan menunjuk ke alamat yang salah.

**Batas 72 jam:** VM diatur berhenti sendiri setelah 72 jam menyala, pertama kali sekitar **31 Desember 2026 pukul 19.00 WIB**. Setelah itu nyalakan lagi dari Console (Compute Engine → VM instances → Start). Apache dan MySQL diatur menyala otomatis, IP internal dan IP statis tidak berubah, dan hitungan 72 jam mulai dari awal. **Nyalakan ulang kelima VM pada hari presentasi** supaya tidak berhenti di tengah demo.

## 4. Fase 2: perbaikan kode (sudah dikerjakan)

Aplikasi Tugas 1 dibuat untuk satu server. Di simulasi lima server, ada enam masalah yang muncul. Semuanya sudah diperbaiki di repo:

| # | Masalah | Perbaikan |
|---|---|---|
| 1 | **Tampilan tercampur.** HTML m0 mendapat CSS m1, karena semua laman memakai alamat `assets/…` yang sama | Alamat diberi awalan pemilik (`/aset/m0/…`) lewat `ASET_URL` |
| 2 | **Rotasi macet.** Gambar dan CSS ikut dihitung giliran, sehingga refresh jatuh ke server yang sama terus | Berkas statis dilayani langsung oleh load balancer (bagian 7) |
| 3 | **Form RSVP selalu ditolak.** Token keamanan tersimpan di satu server, sedangkan kiriman form masuk ke server lain | Session disimpan di tabel `sesi` pada database bersama |
| 4 | **Daftar dari laman satu anggota tercatat di server anggota lain.** Membuka form dihitung sebagai giliran berikutnya | Alamat aplikasi diberi tanda `?server=m0` lewat `url_server()`, sehingga pengunjung tetap di server yang sama sampai selesai mendaftar |
| 5 | **IP server belum tampil** | Banner menampilkan route dan IP dari `SERVER_ROUTE` dan `SERVER_IP` |
| 6 | **Acara contoh sudah lewat semua** | Tanggal dihitung dari hari `schema.sql` diimpor: 30 sampai 75 hari ke depan |

Hasil uji di laptop setelah perbaikan, sebelum dipasang di GCP:

| Uji | Hasil |
|---|---|
| 7 kali refresh | m0, m1, m2, m3, m4, m0, m1, semua CSS dan gambar milik laman yang benar |
| 10 pendaftaran, form dan kiriman ditangani server berbeda | 10 dari 10 berhasil, tersebar 2 per server |
| 30 pendaftar bersamaan untuk acara berkuota 5 | Tepat 5 diterima, 25 ditolak karena penuh |
| `config/`, `lib/`, `sql/` dibuka dari browser | Ditolak (403) |
| Dijalankan seperti di XAMPP, tanpa load balancer | Tetap berjalan |

Yang masih perlu dikerjakan:
- **Teks contoh `GANTI`** masih ada di laman m2 (27), m3 (12), dan m4 (10). Laman ini akan terbuka untuk umum, jadi tiap pemilik perlu mengisinya.
- **Gambar baru** di personal page harus ditulis `<?= ASET_URL ?>/img/foto.jpg`, bukan `assets/img/foto.jpg`.
- **`app/` ada di enam tempat.** Setelah mengubah `rsvp-app/`, salin ke kelima folder anggota:

```bash
for d in personal-m*; do cp -r rsvp-app/. "$d/personal/app/"; done
```

## 5. Fase 3: website di setiap VM

Dipasang oleh [`deploy/setup-vm.sh`](deploy/setup-vm.sh). Setiap VM menyimpan isi repo yang sama di `/var/www/tubes`. Yang berbeda hanya laman mana yang dijadikan halaman depan.

Isi `/etc/apache2/sites-available/tubes.conf` di `vm-anggota-1`:

```apache
<VirtualHost *:80>
    DocumentRoot /var/www/tubes/personal-m1-hasnat/personal
    SetEnv SERVER_ROUTE m1
    SetEnv SERVER_IP 10.184.0.3

    Alias /m0 /var/www/tubes/personal-m0-daffandri/personal
    Alias /aset/m0 /var/www/tubes/personal-m0-daffandri/personal/assets
    # ... sampai /m4

    <Directory /var/www/tubes>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

- `AllowOverride All` wajib. Tanpa itu, `.htaccess` yang melindungi `config/` dan `sql/` tidak dibaca Apache.
- Situs bawaan dimatikan (`a2dissite 000-default`) dan situs kita dinyalakan (`a2ensite tubes`).
- **Khusus `vm-ketua`**, website memakai `127.0.0.1:8080` yang hanya bisa diakses dari dalam VM, karena port 80 dipakai load balancer. Kalau balancer diarahkan ke IP-nya sendiri di port 80, permintaan akan berputar terus ke dirinya (looping).

## 6. Fase 4: database di `vm-ketua`

- MySQL hanya mendengarkan di `127.0.0.1` dan IP internal `10.184.0.2`, tidak di internet.
- User `app_rsvp` hanya boleh masuk dari `10.184.0.%`, dengan hak `SELECT, INSERT, UPDATE, DELETE` saja.
- `config/db.php` di kelima server menunjuk ke `10.184.0.2`, termasuk di `vm-ketua` sendiri.
- Password dibuat acak di `vm-ketua` dan bisa dilihat dengan `sudo cat /etc/tubes/db_pass`. Jangan masuk repo atau grup.
- `schema.sql` hanya diimpor sekali. **Impor ulang menghapus semua data.**

## 7. Fase 5: load balancer di `vm-ketua`

Modul Apache: `proxy proxy_http proxy_balancer lbmethod_byrequests headers ssl`.

Inti `/etc/apache2/tubes-balancer.conf` (dipakai bersama oleh port 80 dan 443):

```apache
# Berkas statis: dilayani langsung, tidak ikut giliran. Harus di atas ProxyPass /
ProxyPass /aset !
ProxyPass /app/assets !
Alias /aset/m0 /var/www/tubes/personal-m0-daffandri/personal/assets
# ... sampai /aset/m4

<Proxy balancer://tubes>
    BalancerMember http://127.0.0.1:8080 route=m0 retry=5 connectiontimeout=2
    BalancerMember http://10.184.0.3 route=m1 retry=5 connectiontimeout=2
    BalancerMember http://10.184.0.4 route=m2 retry=5 connectiontimeout=2
    BalancerMember http://10.184.0.5 route=m3 retry=5 connectiontimeout=2
    BalancerMember http://10.184.0.6 route=m4 retry=5 connectiontimeout=2
    ProxySet lbmethod=byrequests
</Proxy>

<Proxy balancer://aplikasi>
    # lima BalancerMember yang sama
    ProxySet lbmethod=byrequests stickysession=server stickysessionsep=Off
</Proxy>

ProxyPreserveHost On
ProxyPass        /app balancer://aplikasi/app
ProxyPassReverse /app balancer://aplikasi/app
ProxyPass        / balancer://tubes/
ProxyPassReverse / balancer://tubes/
Header always set X-Served-By "%{BALANCER_WORKER_ROUTE}e"
```

Bukti rotasi, jalankan di Cloud Shell:

```bash
for i in $(seq 10); do curl -s https://rsvp.botly.id/ | grep -oE 'Server m[0-9] · IP [0-9.]+'; done
```

**Algoritma: round robin** (`lbmethod=byrequests`). Alasannya mudah dijelaskan: permintaannya ringan dan seragam, jadi dibagi rata bergiliran. Urutannya berputar, bukan acak.

**Personal page berputar, pendaftaran menetap.** Setiap refresh `https://rsvp.botly.id` pindah ke server berikutnya. Begitu pengunjung menekan Daftar di laman Daffandri (m0), alamatnya menjadi `/app/…?server=m0` dan ia tetap dilayani m0 sampai selesai. Datanya juga dicatat dengan `route_id` m0. Kalau m0 mati, permintaan otomatis dialihkan ke server lain.

**Permisalan:** petugas antrean mengarahkan nasabah baru ke teller secara bergiliran. Nasabah yang sedang mengisi formulir di teller 1 menyelesaikannya di teller 1, tidak dilempar ke teller 2.

Me-refresh halaman aplikasi yang alamatnya memuat `?server=m0` akan tetap di m0. Untuk menunjukkan rotasi, refresh halaman depan.

## 8. Fase 6: domain dan SSL di Cloudflare (sudah dikerjakan)

| Bagian | Isi |
|---|---|
| DNS | Record `A` `rsvp` → 34.101.215.105, status Proxied |
| Sertifikat | Cloudflare Origin CA khusus `rsvp.botly.id`, berlaku sampai 28 Desember 2027. Private key dibuat di `vm-ketua` dan tidak pernah keluar dari sana |
| Mode SSL | Full (strict), lewat Configuration Rule khusus hostname ini |
| HTTP ke HTTPS | Redirect Rule khusus hostname ini |

Aturan dibuat khusus untuk `rsvp.botly.id`, sehingga subdomain lain di `botly.id` tidak ikut berubah.

Cloudflare tidak menyimpan cache HTML secara bawaan, jadi rotasi tetap jalan. CSS, JS, dan gambar disimpan berdasarkan alamatnya, jadi awalan `/aset/m0/…` sampai `/aset/m4/…` di bagian 4 wajib dipakai. Setelah mengganti CSS atau gambar, jalankan **Purge Cache** di Cloudflare.

`ping rsvp.botly.id` menampilkan IP Cloudflare, bukan IP GCP. Saat demo, buka juga `http://34.101.215.105` untuk menunjukkan IP GCP aslinya.

## 9. Yang masih harus dikerjakan

| Langkah | Siapa |
|---|---|
| Mengisi teks `GANTI` di laman masing-masing | Rasyid, Gathfan, Faqih |
| Memperbarui kelima VM setelah kode digabung ke `main`: `bash rsvp-app/deploy/setup-semua.sh` di Cloud Shell | Daffandri |
| Menyalakan ulang kelima VM pada hari presentasi | Daffandri |
| Latihan demo dan tanya jawab | Semua |

## 10. Skenario demo

1. Buka `https://rsvp.botly.id`, refresh lima kali, tunjukkan nama dan IP server berganti.
2. Tekan Daftar di laman satu anggota dan isi form. Tunjukkan pesan "diterima server …" sama dengan server lamannya. Lalu buka `https://rsvp.botly.id/app/` di tab baru: datanya juga muncul di server lain (satu database).
3. Matikan Apache di satu VM **anggota** (`sudo systemctl stop apache2`), refresh, situs tetap jalan. Nyalakan lagi.
4. Tunjukkan lima VM di GCP Console dan isi `tubes-balancer.conf`.

## 11. Bekal tanya jawab

Semua anggota perlu bisa menjawab ini, karena pertanyaannya acak.

| Pertanyaan | Jawaban resmi |
|---|---|
| Kenapa butuh load balancer? | Mendistribusikan beban ke beberapa server sehingga meningkatkan skalabilitas dan ketersediaan. Jika satu server gagal, permintaan dialihkan ke server lain. |
| Kenapa memakai IP internal? | Lalu lintas tetap di jaringan privat Google: lebih aman, latensinya lebih rendah, dan server anggota tidak perlu terbuka ke internet. |
| Kenapa balancer ke localhost di server ketua? | Port 80 sudah ditempati load balancer. Mengarah ke IP sendiri di port 80 membuat permintaan kembali ke balancer (looping). |
| Kenapa round robin? | Kapasitas server setara dan permintaan seragam. `bybusyness` lebih cocok bila lama proses tiap permintaan sangat berbeda. |
| Kenapa pendaftaran menetap di satu server? | Memakai *sticky session* berbasis parameter URL, agar `route_id` yang tercatat sama dengan server yang menampilkan form. Personal page tetap round robin. |
| Kenapa session disimpan di database, padahal sudah sticky? | Agar server web bersifat stateless. Jika server yang melayani mati di tengah pendaftaran, server lain bisa melanjutkan karena session dan datanya ada di database pusat. |
| Bagaimana kuota tidak jebol saat pendaftaran bersamaan? | Transaksi dengan `SELECT … FOR UPDATE` mengunci baris acara di database pusat, sehingga pengecekan dan penambahan terjadi satu per satu. |
| Apa kelemahan arsitektur ini? | VM ketua adalah *single point of failure*: jika mati, load balancer dan database ikut mati. Solusinya load balancer terkelola dan replikasi database. |
| Ini IaaS, PaaS, atau SaaS? | IaaS. Google menyediakan VM dan jaringan, sedangkan OS, Apache, PHP, dan MySQL kita kelola sendiri. |
| Vertikal atau horizontal? | Penskalaan horizontal: menambah jumlah server, bukan memperbesar satu server. |

## 12. Yang masih harus dipastikan

- [ ] Tanggal presentasi dan rubrik dari Pak Tio.
- [ ] PPT load balancer dari Bang Fikri. Kalau langkahnya berbeda dari briefing ini, ikuti PPT dan sesuaikan.

**Hasil uji di server sebenarnya** (28 Desember 2026, lewat `https://rsvp.botly.id` kecuali disebut lain):

| Uji | Hasil |
|---|---|
| Refresh halaman depan | Daffandri → Hasnat → Rasyid → Gathfan → Faqih → Daffandri, tampilan masing-masing benar |
| 60 permintaan berurutan (dari `vm-ketua`) | Urutan lima server berulang sempurna |
| 50 permintaan serentak (dari `vm-ketua`) | Tepat 10 per server |
| Daftar dari laman kelima anggota | Form, penyimpanan, dan halaman hasil dilayani server yang sama dengan lamannya (5 dari 5) |
| Server m4 mati saat pengunjung sedang mengisi form | Pendaftaran tetap berhasil, dialihkan ke server lain |
| 15 pendaftar serentak untuk acara berkuota 5 | Tepat 5 diterima, 10 ditolak karena penuh |
| Apache `vm-anggota-4` dimatikan | 10 dari 10 permintaan tetap berhasil, sebagian tertunda sekitar 2 detik |
| `config/`, `lib/`, `sql/` dibuka dari browser | Ditolak (403 atau 404) |

**Kalau satu server muncul dua kali berturut-turut:** setiap proses Apache baru di `vm-ketua` mengulang giliran dari awal. Karena itu skrip menyiapkan 25 proses sejak awal (`tubes-proses.conf`). Pengulangan masih mungkin terjadi sesaat setelah server mati atau hidup lagi. Giliran juga dibagi untuk semua pengunjung, jadi saat demo sebaiknya hanya satu orang yang me-refresh.

**Belum diuji:** `vm-ketua` belum pernah di-restart. Apache dan MySQL di sana sudah diatur menyala otomatis, tetapi sebaiknya dibuktikan sebelum hari presentasi. Restart `vm-anggota-1` sudah diuji dan websitenya hidup sendiri.

## Sumber

- [Free Trial GCP](https://docs.cloud.google.com/free/docs/free-cloud-features) · [Kuota Compute Engine](https://docs.cloud.google.com/compute/quotas) · [Harga IP eksternal](https://cloud.google.com/vpc/network-pricing)
- [VPC Peering](https://docs.cloud.google.com/vpc/docs/vpc-peering)
- [Cloudflare Origin CA](https://developers.cloudflare.com/ssl/origin-configuration/origin-ca/) · [Full (strict)](https://developers.cloudflare.com/ssl/origin-configuration/ssl-modes/full-strict/) · [Cache bawaan Cloudflare](https://developers.cloudflare.com/cache/concepts/default-cache-behavior/)
