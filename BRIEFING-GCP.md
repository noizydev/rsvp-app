# Briefing Setup Tugas Akhir: RSVP di GCP dengan Load Balancer Apache

Disusun 28 Desember 2026. Urutan pengerjaan: **GCP → kode → server → database → load balancer → domain + SSL → latihan demo**.

## 1. Gambaran akhir

```
Browser ──HTTPS──> Cloudflare (rsvp.domain-anda) ──HTTPS──> VM KETUA (m0) IP statis
                                                             ├─ Load balancer Apache :80/:443
                                                             ├─ Website m0    127.0.0.1:8080
                                                             └─ MySQL         10.10.0.2:3306
                                        IP internal, HTTP :80 │        ▲ semua server memakai
                              ┌──────────────┬────────────────┼────────┴─────┐ database yang sama
                              ▼              ▼                ▼              ▼
                         m1 10.10.1.2   m2 10.10.2.2     m3 10.10.3.2   m4 10.10.4.2
```

Refresh pertama tampil laman m0, berikutnya m1, m2, m3, m4, lalu kembali ke m0.

**Permisalan:** load balancer adalah petugas antrean di bank. Nasabah (browser) hanya tahu satu pintu masuk, lalu petugas mengarahkan ke teller (server) secara bergiliran. Semua teller memakai buku kas yang sama (database).

| Route | Anggota | Nama VM | IP internal | Tugas |
|---|---|---|---|---|
| m0 | Hasnat (ketua, **konfirmasi dulu**) | `m0-hasnat` | 10.10.0.2 | Load balancer, database, website m0 |
| m1 | Daffandri | `m1-daffandri` | 10.10.1.2 | Website m1, domain Cloudflare |
| m2 | Rasyid | `m2-rasyid` | 10.10.2.2 | Website m2 |
| m3 | Gathfan | `m3-gathfan` | 10.10.3.2 | Website m3 |
| m4 | Faqih | `m4-faqih` | 10.10.4.2 | Website m4 |

## 2. Keputusan pertama: akun GCP

| Pilihan | Cara | Kapan dipakai |
|---|---|---|
| **A. Akun masing-masing + VPC Peering** (disarankan) | Tiap orang membuat proyek dan VM sendiri, lalu jaringannya disambungkan ke jaringan ketua | Nilainya lebih tinggi menurut arahan, dan tetap bisa memakai IP internal |
| B. Satu proyek milik ketua | Semua VM di satu jaringan, tanpa peering | Kalau ada yang tidak bisa membuat akun |
| C. Akun masing-masing + IP eksternal | Balancer dan MySQL lewat internet | Cadangan terakhir. Data database lewat internet, jadi perlu TLS |

A dan B boleh dicampur: yang belum punya GCP menumpang di proyek teman, IP internalnya tetap sesuai tabel.

**VPC Peering** ibarat membuat pintu penghubung antara dua rumah. Tanpa pintu itu, dua proyek GCP tidak bisa saling memakai IP internal. Syaratnya:
- Kedua sisi harus sama-sama membuat pintunya.
- Alamatnya tidak boleh bertabrakan. Dua jaringan bawaan (auto mode) **tidak bisa** di-peering karena rentang IP-nya sama. Karena itu kita membuat jaringan sendiri, `tubes-net`, sejak awal.

**Hal yang perlu dicek soal biaya dan masa berlaku:**
- Free Trial berisi kredit $300 untuk 90 hari. Setelah habis, VM dihentikan. Pastikan **tanggal presentasi masih di dalam 90 hari** sejak akun dibuat.
- Kuota akun trial tidak bisa dinaikkan. Kuota IP eksternal dihitung **per region**, dan itu kemungkinan penyebab "mentok di 4 VM". Jadi kalau mentok, pindah **region**; pindah zone saja belum tentu cukup.
- IP eksternal dikenai $0,005/jam, sekitar $3,65 per bulan per VM. IP statis yang menganggur $0,01/jam. Harga VM lihat di perkiraan biaya saat membuat VM.
- Pasang budget alert di menu Billing.

## 3. Fase 1: GCP

Semua perintah dijalankan di **Cloud Shell** (ikon `>_` di kanan atas Console), di proyek masing-masing.

### 3.1 Semua orang: jaringan

Ubah empat baris pertama sesuai tabel di atas.

```bash
N=1
NAMA=daffandri
REGION=asia-southeast2
ZONE=asia-southeast2-a

gcloud services enable compute.googleapis.com iap.googleapis.com
gcloud compute networks create tubes-net --subnet-mode=custom
gcloud compute networks subnets create tubes-sub-m$N \
  --network=tubes-net --region=$REGION --range=10.10.$N.0/24

# SSH hanya lewat IAP (pintu SSH resmi Google), ping hanya dari jaringan kelompok
gcloud compute firewall-rules create izinkan-ssh-iap --network=tubes-net \
  --allow=tcp:22 --source-ranges=35.235.240.0/20
gcloud compute firewall-rules create izinkan-ping --network=tubes-net \
  --allow=icmp --source-ranges=10.10.0.0/16
```

Pilihan B: `networks create` dan semua `firewall-rules create` cukup dijalankan sekali. Setiap anggota tetap punya subnet sendiri. Pemilik proyek juga perlu memberi anggota yang menumpang peran **Compute Instance Admin (v1)**, **Service Account User**, dan **IAP-Secured Tunnel User** di menu IAM.

### 3.2 Anggota m1 sampai m4: VM

```bash
gcloud compute instances create m$N-$NAMA --zone=$ZONE --machine-type=e2-micro \
  --subnet=tubes-sub-m$N --private-network-ip=10.10.$N.2 --tags=backend \
  --image-family=ubuntu-2404-lts-amd64 --image-project=ubuntu-os-cloud

# Port 80 hanya boleh diakses load balancer
gcloud compute firewall-rules create izinkan-lb --network=tubes-net \
  --allow=tcp:80 --source-ranges=10.10.0.2/32 --target-tags=backend
```

### 3.3 Ketua: VM, IP statis, firewall

Memakai `e2-small` karena menjalankan tiga peran sekaligus.

```bash
gcloud compute addresses create ip-lb --region=$REGION
gcloud compute instances create m0-hasnat --zone=$ZONE --machine-type=e2-small \
  --subnet=tubes-sub-m0 --private-network-ip=10.10.0.2 --address=ip-lb --tags=lb \
  --image-family=ubuntu-2404-lts-amd64 --image-project=ubuntu-os-cloud

gcloud compute firewall-rules create izinkan-web --network=tubes-net \
  --allow=tcp:80,tcp:443 --source-ranges=0.0.0.0/0 --target-tags=lb
gcloud compute firewall-rules create izinkan-db --network=tubes-net \
  --allow=tcp:3306 --source-ranges=10.10.0.0/16 --target-tags=lb
```

IP statis wajib untuk ketua. IP eksternal biasa dilepas saat VM dimatikan, sehingga domain akan menunjuk ke alamat yang salah.

### 3.4 Peering (lewati kalau memakai pilihan B)

Tukar **Project ID** lewat grup. Jalankan di dua sisi:

```bash
# Di proyek anggota
gcloud compute networks peerings create ke-ketua --network=tubes-net \
  --peer-project=PROJECT_ID_KETUA --peer-network=tubes-net

# Di proyek ketua, sekali untuk setiap anggota
gcloud compute networks peerings create ke-m1 --network=tubes-net \
  --peer-project=PROJECT_ID_M1 --peer-network=tubes-net
```

Anggota tidak bisa saling terhubung lewat ketua (peering tidak menular). Itu tidak masalah, karena semua lalu lintas memang hanya antara ketua dan anggota.

### 3.5 Fase 1 selesai kalau

- [ ] Lima VM berstatus Running dengan nama pemilik yang jelas
- [ ] `gcloud compute networks peerings list` menunjukkan `ACTIVE` untuk keempat anggota
- [ ] Masuk ke VM berhasil: `gcloud compute ssh m1-daffandri --zone=$ZONE --tunnel-through-iap`
- [ ] Dari VM ketua, `ping -c 3 10.10.1.2` sampai `10.10.4.2` dibalas

## 4. Fase 2: perbaikan kode (sudah dikerjakan)

Aplikasi Tugas 1 dibuat untuk satu server. Di simulasi lima server, ada lima masalah yang muncul. Semuanya sudah diperbaiki di repo:

| # | Masalah | Perbaikan |
|---|---|---|
| 1 | **Tampilan tercampur.** HTML m0 mendapat CSS m1, karena semua laman memakai alamat `assets/…` yang sama | Alamat diberi awalan pemilik (`/m0/assets/…`) lewat `ASET_URL` |
| 2 | **Rotasi macet.** Gambar dan CSS ikut dihitung giliran, sehingga refresh jatuh ke server yang sama terus | Berkas statis dilayani langsung oleh load balancer (bagian 7) |
| 3 | **Form RSVP selalu ditolak.** Token keamanan tersimpan di satu server, sedangkan kiriman form masuk ke server lain | Session disimpan di tabel `sesi` pada database bersama |
| 4 | **IP server belum tampil** | Banner menampilkan route dan IP dari `SERVER_ROUTE` dan `SERVER_IP` |
| 5 | **Acara contoh sudah lewat semua** | Tanggal dihitung dari hari `schema.sql` diimpor: 30 sampai 75 hari ke depan |

Hasil uji setelah perbaikan, lewat load balancer dengan konfigurasi Apache dari briefing ini:

| Uji | Hasil |
|---|---|
| 7 kali refresh | m0, m1, m2, m3, m4, m0, m1, semua CSS dan gambar milik laman yang benar |
| 10 pendaftaran, form dan kiriman ditangani server berbeda | 10 dari 10 berhasil, tersebar 2 per server |
| 30 pendaftar bersamaan untuk acara berkuota 5 | Tepat 5 diterima, 25 ditolak karena penuh |
| `config/`, `lib/`, `sql/` dibuka dari browser | Ditolak (403) |
| Dijalankan seperti di XAMPP, tanpa load balancer | Tetap berjalan |

Yang masih perlu dikerjakan:
- **Teks contoh `GANTI`** masih ada di laman m1 (3 baris), m2 (27), m3 (12), dan m4 (10). Laman ini akan terbuka untuk umum, jadi tiap pemilik perlu mengisinya.
- **Gambar baru** di personal page harus ditulis `<?= ASET_URL ?>/img/foto.jpg`, bukan `assets/img/foto.jpg`.
- **`app/` ada di enam tempat.** Setelah mengubah `rsvp-app/`, salin ke kelima folder anggota:

```bash
for d in personal-m*; do cp -r rsvp-app/. "$d/personal/app/"; done
```

## 5. Fase 3: website di setiap VM

Setiap VM menyimpan isi repo yang sama. Yang berbeda hanya laman mana yang dijadikan halaman depan.

```bash
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php php-mysql php-mbstring git
sudo git clone https://github.com/noizydev/rsvp-app.git /var/www/tubes
```

Buat `/etc/apache2/sites-available/tubes.conf`. Contoh untuk m1; ganti `DocumentRoot`, `SERVER_ROUTE`, dan `SERVER_IP`:

```apache
<VirtualHost *:80>
    DocumentRoot /var/www/tubes/personal-m1-daffandri/personal
    SetEnv SERVER_ROUTE m1
    SetEnv SERVER_IP 10.10.1.2

    Alias /m0 /var/www/tubes/personal-m0-hasnat/personal
    Alias /m1 /var/www/tubes/personal-m1-daffandri/personal
    Alias /m2 /var/www/tubes/personal-m2-rasyid/personal
    Alias /m3 /var/www/tubes/personal-m3-gathfan/personal
    Alias /m4 /var/www/tubes/personal-m4-faqih/personal

    <Directory /var/www/tubes>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

`AllowOverride All` wajib. Tanpa itu, `.htaccess` yang melindungi `config/` dan `sql/` tidak dibaca Apache.

```bash
sudo a2ensite tubes
sudo a2dissite 000-default
sudo apache2ctl configtest && sudo systemctl reload apache2
```

**Khusus ketua**, website m0 dipindah ke port 8080 yang hanya bisa diakses dari dalam VM. Port 80 dipakai load balancer. Kalau balancer diarahkan ke IP-nya sendiri di port 80, permintaan akan berputar terus ke dirinya (looping).

1. Tambahkan `Listen 127.0.0.1:8080` di `/etc/apache2/ports.conf`.
2. Di `tubes.conf`, tulis `<VirtualHost 127.0.0.1:8080>`, `DocumentRoot` milik m0, `SERVER_ROUTE m0`, dan `SERVER_IP 10.10.0.2`.

## 6. Fase 4: database di VM ketua

```bash
sudo apt install -y mysql-server
sudo sed -i 's/^bind-address.*/bind-address = 127.0.0.1,10.10.0.2/' /etc/mysql/mysql.conf.d/mysqld.cnf
sudo systemctl restart mysql
sudo mysql < /var/www/tubes/rsvp-app/sql/schema.sql   # SEKALI saja: impor ulang menghapus semua data
sudo mysql
```

```sql
CREATE USER 'app_rsvp'@'10.10.%' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
GRANT SELECT, INSERT, UPDATE, DELETE ON kelompok_db.* TO 'app_rsvp'@'10.10.%';
```

Di **setiap** VM, buat `config/db.php`. Isinya sama untuk kelima server, termasuk ketua:

```bash
sudo nano /var/www/tubes/personal-m1-daffandri/personal/config/db.php
```

```php
<?php
return ['host' => '10.10.0.2', 'name' => 'kelompok_db', 'user' => 'app_rsvp', 'pass' => 'GANTI_PASSWORD_KUAT'];
```

Lalu salin ke folder anggota lain dan batasi hak bacanya:

```bash
cd /var/www/tubes
for d in personal-m*/personal/config; do
  [ -f $d/db.php ] || sudo cp personal-m1-daffandri/personal/config/db.php $d/db.php
  sudo chown root:www-data $d/db.php; sudo chmod 640 $d/db.php
done
```

Password dibagikan lewat chat pribadi. Jangan masuk repo atau grup.

**Selesai kalau** `nc -zv 10.10.0.2 3306` dari setiap VM berhasil, dan laman tiap server menampilkan daftar acara.

## 7. Fase 5: load balancer di VM ketua

```bash
sudo a2enmod proxy proxy_http proxy_balancer lbmethod_byrequests headers ssl
```

Buat `/etc/apache2/tubes-balancer.conf` (dipakai bersama oleh port 80 dan 443):

```apache
# Berkas statis: dilayani langsung, tidak ikut giliran. Harus di atas ProxyPass /
ProxyPass /m0/assets !
ProxyPass /m1/assets !
ProxyPass /m2/assets !
ProxyPass /m3/assets !
ProxyPass /m4/assets !
ProxyPass /app/assets !
Alias /m0/assets /var/www/tubes/personal-m0-hasnat/personal/assets
Alias /m1/assets /var/www/tubes/personal-m1-daffandri/personal/assets
Alias /m2/assets /var/www/tubes/personal-m2-rasyid/personal/assets
Alias /m3/assets /var/www/tubes/personal-m3-gathfan/personal/assets
Alias /m4/assets /var/www/tubes/personal-m4-faqih/personal/assets
Alias /app/assets /var/www/tubes/rsvp-app/assets

<Proxy balancer://tubes>
    BalancerMember http://127.0.0.1:8080 route=m0 retry=5 connectiontimeout=2
    BalancerMember http://10.10.1.2      route=m1 retry=5 connectiontimeout=2
    BalancerMember http://10.10.2.2      route=m2 retry=5 connectiontimeout=2
    BalancerMember http://10.10.3.2      route=m3 retry=5 connectiontimeout=2
    BalancerMember http://10.10.4.2      route=m4 retry=5 connectiontimeout=2
    ProxySet lbmethod=byrequests
</Proxy>

ProxyPreserveHost On
ProxyPass        / balancer://tubes/
ProxyPassReverse / balancer://tubes/
Header always set X-Served-By "%{BALANCER_WORKER_ROUTE}e"
```

Buat `/etc/apache2/sites-available/tubes-lb.conf`:

```apache
<VirtualHost *:80>
    Include /etc/apache2/tubes-balancer.conf
</VirtualHost>
```

```bash
sudo a2ensite tubes tubes-lb
sudo a2dissite 000-default
sudo apache2ctl configtest && sudo systemctl restart apache2

# Bukti rotasi, jalankan dari mana saja
for i in $(seq 10); do curl -sI http://IP_STATIS_KETUA/ | grep -i x-served-by; done
```

**Algoritma: round robin** (`lbmethod=byrequests`). Alasannya mudah dijelaskan: spesifikasi tiap server mirip dan permintaannya ringan, jadi dibagi rata bergiliran. Urutannya berputar, bukan acak.

**Kalau satu server mati:** di simulasi, satu server saya matikan dan 8 dari 8 permintaan tetap berhasil. Hanya permintaan yang pertama kali mengenai server mati tertunda sekitar 2 detik, sesuai `connectiontimeout=2`. Ini bagus untuk didemokan.

## 8. Fase 6: domain dan SSL di Cloudflare (nilai tambah)

1. **DNS**: tambah record `A`, nama `rsvp`, isi IP statis ketua, status **Proxied** (awan oranye). Pakai subdomain satu tingkat, karena sertifikat gratis Cloudflare hanya mencakup satu tingkat.
2. **SSL/TLS → Origin Server → Create Certificate** untuk `rsvp.domain-anda`. Simpan di VM ketua sebagai `/etc/ssl/tubes/origin.pem` dan `/etc/ssl/tubes/origin.key` (`chmod 600`). Private key hanya ditampilkan sekali.
3. Tambahkan di `tubes-lb.conf`, lalu `configtest` dan `reload`:

```apache
<VirtualHost *:443>
    ServerName rsvp.domain-anda
    SSLEngine on
    SSLCertificateFile    /etc/ssl/tubes/origin.pem
    SSLCertificateKeyFile /etc/ssl/tubes/origin.key
    Include /etc/apache2/tubes-balancer.conf
</VirtualHost>
```

4. Buat **Configuration Rule** khusus hostname `rsvp.domain-anda` dengan SSL **Full (strict)**. Jangan mengubah pengaturan SSL seluruh domain, karena subdomain lain yang belum punya sertifikat valid bisa ikut rusak.
5. Untuk memaksa HTTPS, buat **Redirect Rule** khusus hostname yang sama.

Cloudflare tidak menyimpan cache HTML secara bawaan, jadi rotasi tetap jalan. CSS, JS, dan gambar disimpan berdasarkan alamatnya, jadi awalan `/m0/assets/…` sampai `/m4/assets/…` di bagian 4 wajib dipakai. Tanpa itu, CSS satu anggota bisa terpakai di semua laman. Setelah mengganti CSS atau gambar, jalankan **Purge Cache** di Cloudflare.

Dengan mode Proxied, `ping rsvp.domain-anda` menampilkan IP Cloudflare. Saat demo, buka juga `http://IP_STATIS_KETUA` untuk menunjukkan IP GCP aslinya.

## 9. Pembagian kerja dan urutan

| Langkah | Siapa | Menunggu |
|---|---|---|
| 1. Pastikan ketua, akun GCP, dan tanggal presentasi | Semua | - |
| 2. Jaringan + VM | Masing-masing | 1 |
| 3. Review dan merge perbaikan kode (bagian 4) | Daffandri + satu anggota lain | bisa bersamaan dengan 2 |
| 4. Mengisi teks `GANTI` | Pemilik laman | bisa bersamaan dengan 2 |
| 5. Peering | Ketua + tiap anggota | 2 |
| 6. Website di VM | Masing-masing | 2, 3 |
| 7. Database | Ketua | 5, 6 |
| 8. Load balancer | Ketua | 7 |
| 9. Domain + SSL | Daffandri + ketua | 8 |
| 10. Latihan demo dan tanya jawab | Semua | 9 |

## 10. Skenario demo

1. Buka `https://rsvp.domain-anda`, refresh lima kali, tunjukkan nama dan IP server berganti.
2. Daftar acara di satu server, refresh, tunjukkan datanya muncul di server lain (satu database).
3. Matikan Apache di satu VM (`sudo systemctl stop apache2`), refresh, situs tetap jalan. Nyalakan lagi.
4. Tunjukkan lima VM di GCP Console dan isi `tubes-balancer.conf`.

## 11. Bekal tanya jawab

Semua anggota perlu bisa menjawab ini, karena pertanyaannya acak.

| Pertanyaan | Jawaban resmi |
|---|---|
| Kenapa butuh load balancer? | Mendistribusikan beban ke beberapa server sehingga meningkatkan skalabilitas dan ketersediaan. Jika satu server gagal, permintaan dialihkan ke server lain. |
| Kenapa memakai IP internal? | Lalu lintas tetap di jaringan privat Google: lebih aman, latensinya lebih rendah, dan server anggota tidak perlu terbuka ke internet. |
| Kenapa balancer ke localhost di server ketua? | Port 80 sudah ditempati load balancer. Mengarah ke IP sendiri di port 80 membuat permintaan kembali ke balancer (looping). |
| Kenapa round robin? | Kapasitas server setara dan permintaan seragam. `bybusyness` lebih cocok bila lama proses tiap permintaan sangat berbeda. |
| Kenapa session disimpan di database? | Agar server web bersifat stateless: server mana pun bisa melanjutkan permintaan pengguna. Alternatifnya sticky session, tetapi pengguna jadi terikat ke satu server. |
| Bagaimana kuota tidak jebol saat pendaftaran bersamaan? | Transaksi dengan `SELECT … FOR UPDATE` mengunci baris acara di database pusat, sehingga pengecekan dan penambahan terjadi satu per satu. |
| Apa kelemahan arsitektur ini? | VM ketua adalah *single point of failure*: jika mati, load balancer dan database ikut mati. Solusinya load balancer terkelola dan replikasi database. |
| Ini IaaS, PaaS, atau SaaS? | IaaS. Google menyediakan VM dan jaringan, sedangkan OS, Apache, PHP, dan MySQL kita kelola sendiri. |
| Vertikal atau horizontal? | Penskalaan horizontal: menambah jumlah server, bukan memperbesar satu server. |

## 12. Yang masih harus dipastikan

- [ ] Siapa ketua. Hasnat = m0 masih asumsi dari urutan nama.
- [ ] Siapa saja yang bisa membuat akun GCP sendiri (menentukan pilihan A atau B).
- [ ] Tanggal presentasi dan rubrik dari Pak Tio.
- [ ] PPT load balancer dari Bang Fikri. Kalau langkahnya berbeda dari briefing ini, ikuti PPT dan sesuaikan.
- [ ] Nama subdomain yang dipakai.

**Batas pengujian:** kode dan konfigurasi Apache diuji di laptop dengan lima server dalam satu mesin (Apache XAMPP, MariaDB, Windows). Perintah GCP, instalasi Ubuntu, MySQL 8 di VM ketua, dan SSL Cloudflare **belum** dijalankan.

## Sumber

- [Free Trial GCP](https://docs.cloud.google.com/free/docs/free-cloud-features) · [Kuota Compute Engine](https://docs.cloud.google.com/compute/quotas) · [Harga IP eksternal](https://cloud.google.com/vpc/network-pricing)
- [VPC Peering](https://docs.cloud.google.com/vpc/docs/vpc-peering) · [Membuat peering](https://docs.cloud.google.com/vpc/docs/using-vpc-peering) · [SSH lewat IAP](https://docs.cloud.google.com/iap/docs/using-tcp-forwarding)
- [Cloudflare Origin CA](https://developers.cloudflare.com/ssl/origin-configuration/origin-ca/) · [Full (strict)](https://developers.cloudflare.com/ssl/origin-configuration/ssl-modes/full-strict/) · [Cache bawaan Cloudflare](https://developers.cloudflare.com/cache/concepts/default-cache-behavior/)
