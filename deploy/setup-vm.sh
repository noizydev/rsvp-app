#!/usr/bin/env bash
# setup-vm.sh — menyiapkan SATU VM Ubuntu. Peran dikenali otomatis dari nama VM.
#
#   sudo bash setup-vm.sh                      di VM ketua (jalankan lebih dulu)
#   sudo DB_PASS=... bash setup-vm.sh          di VM anggota
#
# Aman dijalankan berulang: kode diperbarui dari GitHub, data di database tidak dihapus.
# Untuk menyiapkan kelima VM sekaligus, pakai setup-semua.sh.
set -Eeuo pipefail

# ---------------------------------------------------------------- DAFTAR SERVER
# nama VM        route  folder personal page    IP internal
SERVER="
vm-ketua         m0     personal-m0-daffandri   10.184.0.2
vm-anggota-1     m1     personal-m1-hasnat      10.184.0.3
vm-anggota-2     m2     personal-m2-rasyid      10.184.0.4
vm-anggota-3     m3     personal-m3-gathfan     10.184.0.5
vm-anggota-4     m4     personal-m4-faqih       10.184.0.6
"
VM_KETUA=vm-ketua          # load balancer + database + website pemiliknya
DOMAIN="${DOMAIN:-rsvp.botly.id}"
REPO="${REPO:-https://github.com/noizydev/rsvp-app.git}"
CABANG="${CABANG:-main}"
DIR=/var/www/tubes
# -----------------------------------------------------------------------------

info()  { printf '\n[%s] %s\n' "$(hostname -s)" "$*"; }
gagal() { printf '\n[%s] GAGAL: %s\n' "$(hostname -s)" "$*" >&2; exit 1; }
trap 'gagal "baris $LINENO: $BASH_COMMAND"' ERR

adalah_ketua() { [ "$VM" = "$VM_KETUA" ]; }
daftar() { grep -v '^[[:space:]]*$' <<<"$SERVER"; }

kenali_peran() {
    [ "$(id -u)" = 0 ] || gagal "jalankan dengan sudo"
    VM="$(hostname -s)"
    read -r _ ROUTE FOLDER IP < <(daftar | awk -v n="$VM" '$1 == n') || true
    [ -n "${ROUTE:-}" ] || gagal "nama VM '$VM' tidak ada di DAFTAR SERVER"
    hostname -I | tr ' ' '\n' | grep -qxF "$IP" || gagal "IP internal VM ini bukan $IP, perbaiki DAFTAR SERVER"
    IP_KETUA="$(daftar | awk -v n="$VM_KETUA" '$1 == n {print $4}')"
    info "peran: $ROUTE ($FOLDER), IP $IP"
}

pasang_paket() {
    info "memasang paket"
    export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
    local paket=(apache2 php libapache2-mod-php php-mysql php-mbstring git curl)
    if adalah_ketua; then paket+=(mysql-server openssl); fi
    apt-get -qq -o DPkg::Lock::Timeout=300 update
    apt-get -qq -y -o DPkg::Lock::Timeout=300 install "${paket[@]}" >/dev/null
}

ambil_kode() {
    info "mengambil kode dari GitHub ($CABANG)"
    if [ -d "$DIR/.git" ]; then
        git -C "$DIR" fetch -q "$REPO" "$CABANG"
        git -C "$DIR" checkout -q -B "$CABANG" FETCH_HEAD
        git -C "$DIR" reset -q --hard FETCH_HEAD     # config/db.php ada di .gitignore, jadi tetap aman
    else
        git clone -q --branch "$CABANG" "$REPO" "$DIR"
    fi
}

siapkan_database() {
    info "menyiapkan MySQL"
    install -d -m 700 /etc/tubes
    if [ ! -s /etc/tubes/db_pass ]; then
        (umask 077; openssl rand -hex 24 > /etc/tubes/db_pass)
    fi
    DB_PASS="$(cat /etc/tubes/db_pass)"

    printf '[mysqld]\nbind-address = 127.0.0.1,%s\n' "$IP" > /etc/mysql/mysql.conf.d/zz-tubes.cnf
    # Saat VM dinyalakan ulang, tunggu IP internal siap. Tanpa ini MySQL bisa gagal start.
    install -d /etc/systemd/system/mysql.service.d
    printf '[Unit]\nWants=network-online.target\nAfter=network-online.target\n' \
        > /etc/systemd/system/mysql.service.d/tubes.conf
    systemctl daemon-reload
    systemctl enable -q mysql
    systemctl restart mysql

    # Impor hanya sekali: schema.sql menghapus lalu membuat ulang semua tabel.
    if [ "$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='kelompok_db' AND table_name='anggota'")" = 0 ]; then
        info "mengimpor schema.sql"
        mysql < "$DIR/rsvp-app/sql/schema.sql"
    else
        info "database sudah ada, data dibiarkan"
    fi

    local asal="${IP_KETUA%.*}.%"      # hanya dari jaringan internal
    mysql <<SQL
CREATE USER IF NOT EXISTS 'app_rsvp'@'$asal' IDENTIFIED BY '$DB_PASS';
ALTER USER 'app_rsvp'@'$asal' IDENTIFIED BY '$DB_PASS';
GRANT SELECT, INSERT, UPDATE, DELETE ON kelompok_db.* TO 'app_rsvp'@'$asal';
SQL
}

tulis_config_db() {
    info "menulis config/db.php"
    if [ -z "${DB_PASS:-}" ]; then
        # Setup ulang di VM anggota: pakai password yang sudah tersimpan.
        DB_PASS="$(sed -n "s/.*'pass' => '\([^']*\)'.*/\1/p" "$DIR"/personal-m*/personal/config/db.php 2>/dev/null | head -n 1 || true)"
    fi
    [[ "${DB_PASS:-}" =~ ^[A-Za-z0-9_-]{12,}$ ]] || gagal "DB_PASS kosong. Lihat isinya di VM ketua: sudo cat /etc/tubes/db_pass"

    # Folder yang sudah berganti nama di repo tidak dipakai lagi. Hapus supaya password lama tidak tertinggal.
    local f
    for f in "$DIR"/personal-m*; do
        grep -qw -- "$(basename "$f")" <<<"$SERVER" || rm -rf "$f"
    done
    for f in "$DIR"/personal-m*/personal/config; do
        (umask 077; printf "<?php\nreturn ['host' => '%s', 'name' => 'kelompok_db', 'user' => 'app_rsvp', 'pass' => '%s'];\n" \
            "$IP_KETUA" "$DB_PASS" > "$f/db.php")
        chown root:www-data "$f/db.php"
        chmod 640 "$f/db.php"
    done
}

# Website: halaman depan milik pemilik VM. Laman anggota lain tersedia di /m0 sampai /m4.
konfigurasi_website() {
    if adalah_ketua; then
        # Port 80 dipakai load balancer, jadi website ketua hanya bisa diakses dari dalam VM.
        printf 'Listen 127.0.0.1:8080\n<VirtualHost 127.0.0.1:8080>\n'
    else
        printf '<VirtualHost *:80>\n'
    fi
    cat <<CONF
    DocumentRoot $DIR/$FOLDER/personal
    SetEnv SERVER_ROUTE $ROUTE
    SetEnv SERVER_IP $IP

$(daftar | awk -v d="$DIR" '{print "    Alias /" $2 " " d "/" $3 "/personal"; print "    Alias /aset/" $2 " " d "/" $3 "/personal/assets"}')

    <Directory $DIR>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
CONF
}

anggota_balancer() {
    daftar | awk -v k="$VM_KETUA" '{print "    BalancerMember http://" ($1 == k ? "127.0.0.1:8080" : $4) " route=" $2 " retry=5 connectiontimeout=2"}'
}

konfigurasi_balancer() {
    cat <<CONF
# Berkas statis dilayani langsung, tidak ikut giliran. Harus di atas "ProxyPass /".
ProxyPass /favicon.ico !
ProxyPass /aset !
ProxyPass /app/assets !
$(daftar | awk -v d="$DIR" '{print "Alias /aset/" $2 " " d "/" $3 "/personal/assets"}')
Alias /app/assets $DIR/rsvp-app/assets

# Round robin: tiap server mendapat giliran yang sama. Website ketua lewat localhost
# supaya permintaan tidak kembali ke load balancer (looping).
<Proxy balancer://tubes>
$(anggota_balancer)
    ProxySet lbmethod=byrequests
</Proxy>

# Aplikasi: alamat bertanda ?server=m0 dilayani m0, supaya pendaftaran dicatat oleh server yang
# menampilkan form. Tanpa tanda, atau kalau server itu mati, kembali ke round robin. Balancer-nya
# dipisah agar pemakaian aplikasi tidak mengubah urutan giliran personal page.
<Proxy balancer://aplikasi>
$(anggota_balancer)
    ProxySet lbmethod=byrequests stickysession=server stickysessionsep=Off
</Proxy>

ProxyPreserveHost On
ProxyPass        /app balancer://aplikasi/app
ProxyPassReverse /app balancer://aplikasi/app
ProxyPass        / balancer://tubes/
ProxyPassReverse / balancer://tubes/
Header always set X-Served-By "%{BALANCER_WORKER_ROUTE}e"
CONF
}

konfigurasi_lb() {
    cat <<CONF
<VirtualHost *:80>
    ServerName $DOMAIN
    Include /etc/apache2/tubes-balancer.conf
</VirtualHost>

<VirtualHost *:443>
    ServerName $DOMAIN
    SSLEngine on
    SSLCertificateFile    /etc/ssl/tubes/origin.pem
    SSLCertificateKeyFile /etc/ssl/tubes/origin.key
    RequestHeader set X-Forwarded-Proto https
    Include /etc/apache2/tubes-balancer.conf
</VirtualHost>
CONF
}

siapkan_sertifikat() {
    install -d -m 700 /etc/ssl/tubes
    cd /etc/ssl/tubes
    if [ ! -s origin.key ]; then
        (umask 077; openssl genrsa -out origin.key 2048 2>/dev/null)
    fi
    # CSR ini yang ditempel di Cloudflare > Origin Server. Private key tidak pernah keluar dari VM.
    openssl req -new -key origin.key -subj "/CN=$DOMAIN" -addext "subjectAltName=DNS:$DOMAIN" -out origin.csr
    if [ ! -s origin.pem ]; then
        info "sertifikat Cloudflare belum ada, sementara memakai self-signed"
        openssl req -x509 -key origin.key -subj "/CN=$DOMAIN" -addext "subjectAltName=DNS:$DOMAIN" -days 90 -out origin.pem
    fi
    cd - >/dev/null
}

pasang_apache() {
    info "mengatur Apache"
    echo "ServerName $(hostname -s)" > /etc/apache2/conf-available/tubes-nama.conf
    konfigurasi_website > /etc/apache2/sites-available/tubes.conf
    a2enconf -q tubes-nama >/dev/null
    a2ensite -q tubes >/dev/null
    a2dissite -q 000-default >/dev/null 2>&1 || true
    # /server-status hanya boleh dibuka dari localhost, tetapi permintaan lewat balancer
    # terlihat seperti dari localhost. Matikan supaya tidak bocor ke publik.
    a2dismod -q -f status >/dev/null 2>&1 || true

    if adalah_ketua; then
        siapkan_sertifikat
        a2enmod -q proxy proxy_http proxy_balancer lbmethod_byrequests headers ssl >/dev/null
        konfigurasi_balancer > /etc/apache2/tubes-balancer.conf
        konfigurasi_lb > /etc/apache2/sites-available/tubes-lb.conf
        a2ensite -q tubes-lb >/dev/null
        # Setiap proses Apache baru mengulang giliran dari awal, sehingga satu server bisa muncul
        # dua kali berturut-turut. Siapkan cukup proses sejak awal supaya jarang bertambah.
        printf 'StartServers 25\nMinSpareServers 5\nMaxSpareServers 40\n' > /etc/apache2/conf-available/tubes-proses.conf
        a2enconf -q tubes-proses >/dev/null
    fi

    apache2ctl configtest
    systemctl enable -q apache2
    systemctl restart apache2
}

periksa() {
    local url=http://127.0.0.1/ isi
    if adalah_ketua; then url=http://127.0.0.1:8080/; fi
    isi="$(curl -fsS --max-time 20 "$url")"
    grep -qF "IP $IP" <<<"$isi" || gagal "banner tidak menampilkan IP $IP"
    ! grep -qF 'rsvp-error' <<<"$isi" || gagal "website jalan, tetapi database di $IP_KETUA tidak terhubung"
    info "SELESAI: website $ROUTE jalan dan terhubung ke database"
}

utama() {
    kenali_peran
    pasang_paket
    ambil_kode
    if adalah_ketua; then siapkan_database; fi
    tulis_config_db
    pasang_apache
    periksa
}

# Dibungkus fungsi + </dev/null supaya apt tidak menelan isi skrip saat dikirim lewat SSH.
if [ "${HANYA_FUNGSI:-}" != 1 ]; then utama "$@" </dev/null; fi
