# Auto-setup server RSVP di GCP

Skrip ini memasang aplikasi RSVP di lima VM Ubuntu: Apache + PHP di semua VM, ditambah
load balancer dan MySQL di VM ketua.

| VM | IP internal | Laman | Peran |
|---|---|---|---|
| `vm-ketua` | 10.184.0.2 | Daffandri (`m0`) | Load balancer, database, website |
| `vm-anggota-1` | 10.184.0.3 | Hasnat (`m1`) | Website |
| `vm-anggota-2` | 10.184.0.4 | Rasyid (`m2`) | Website |
| `vm-anggota-3` | 10.184.0.5 | Gathfan (`m3`) | Website |
| `vm-anggota-4` | 10.184.0.6 | Faqih (`m4`) | Website |

Alamat publik: `https://rsvp.botly.id`, IP statis `34.101.215.105` (`ip-lb`).

## Menyiapkan atau memperbarui kelima VM sekaligus

Buka **Cloud Shell** (ikon `>_` di kanan atas GCP Console), lalu:

```bash
git clone https://github.com/noizydev/rsvp-app.git
bash rsvp-app/deploy/setup-semua.sh
```

Setelah ada perubahan kode yang digabung ke `main`, jalankan `setup-semua.sh` lagi. Skrip mengambil
kode terbaru di semua VM. **Data pendaftaran tidak terhapus**: `schema.sql` hanya diimpor kalau
database belum ada.

## Menyiapkan satu VM saja

Masuk ke VM lewat tombol **SSH** di GCP Console. Kerjakan `vm-ketua` lebih dulu.

```bash
curl -fsSL https://raw.githubusercontent.com/noizydev/rsvp-app/main/deploy/setup-vm.sh -o setup-vm.sh
sudo bash setup-vm.sh                    # di vm-ketua
sudo cat /etc/tubes/db_pass              # di vm-ketua: lihat password database
sudo DB_PASS=isi_password bash setup-vm.sh    # di VM anggota
```

Password database dibuat acak di `vm-ketua` dan tidak pernah masuk repo. Jangan dibagikan di grup.

## Yang dikerjakan skrip

1. Mengenali peran dari nama VM, lalu mencocokkan IP internalnya dengan `DAFTAR SERVER`.
2. Memasang Apache, PHP, dan Git. Di `vm-ketua` ditambah MySQL.
3. Mengambil kode dari GitHub ke `/var/www/tubes`.
4. Di `vm-ketua`: membuka MySQL hanya untuk IP internal, mengimpor skema, dan membuat user `app_rsvp`
   dengan hak minimum.
5. Menulis `config/db.php` yang hanya bisa dibaca Apache.
6. Memasang virtual host website, dan load balancer round robin di `vm-ketua`.
7. Memeriksa bahwa website menampilkan IP yang benar dan terhubung ke database.

## Mengubah pemilik, IP, atau domain

Ubah `DAFTAR SERVER`, `VM_KETUA`, atau `DOMAIN` di bagian atas `setup-vm.sh`, lalu jalankan `setup-semua.sh`.
Kalau domain berubah, buat sertifikat baru dari `/etc/ssl/tubes/origin.csr` di Cloudflare
(SSL/TLS → Origin Server), simpan ke `/etc/ssl/tubes/origin.pem`, lalu `sudo systemctl reload apache2`.

## Kalau ada masalah

| Gejala | Yang diperiksa |
|---|---|
| Satu server tidak pernah muncul | Di VM itu: `sudo systemctl status apache2` |
| "Database belum siap" | Di `vm-ketua`: `sudo systemctl status mysql`. Dari anggota: `nc -zv 10.184.0.2 3306` |
| Semua mati | VM berhenti karena batas 72 jam. Nyalakan dari Console, layanannya jalan sendiri |
| Log aplikasi | `sudo tail -50 /var/log/apache2/error.log` |
