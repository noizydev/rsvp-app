#!/usr/bin/env bash
# setup-semua.sh — menyiapkan kelima VM sekaligus. Jalankan ulang untuk memperbarui kode.
#
# Dari Cloud Shell GCP (tidak perlu kunci apa pun):
#   git clone https://github.com/noizydev/rsvp-app.git && bash rsvp-app/deploy/setup-semua.sh
#
# Dari laptop, lewat kunci SSH (VM anggota dicapai melalui VM ketua):
#   SSH_KETUA=user@IP_EKSTERNAL_KETUA SSH_KUNCI=~/.ssh/kunci bash deploy/setup-semua.sh
set -Eeuo pipefail

SKRIP="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/setup-vm.sh"
ZONE="${ZONE:-asia-southeast2-a}"
HANYA_FUNGSI=1 source "$SKRIP"      # memakai DAFTAR SERVER yang sama
trap - ERR
LOG="$(mktemp -d)"

# jalankan <vm> <ip> <perintah>   (stdin diteruskan ke VM)
jalankan() {
    local vm="$1" ip="$2" perintah="$3"
    if [ -z "${SSH_KETUA:-}" ]; then
        gcloud compute ssh "$vm" --zone="$ZONE" --quiet --command="$perintah"
        return
    fi
    local opsi=(-i "$SSH_KUNCI" -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15)
    if [ "$vm" = "$VM_KETUA" ]; then
        ssh "${opsi[@]}" "$SSH_KETUA" "$perintah"
    else
        ssh "${opsi[@]}" -o ProxyCommand="ssh -i '$SSH_KUNCI' -o IdentitiesOnly=yes -o BatchMode=yes -W %h:%p $SSH_KETUA" \
            "${SSH_KETUA%@*}@$ip" "$perintah"
    fi
}

# Password dikirim lewat stdin bersama skrip, jadi tidak muncul di daftar proses atau log.
kirim_setup() {
    local vm="$1" ip="$2" pass="${3:-}"
    { printf 'export DOMAIN=%q REPO=%q CABANG=%q DB_PASS=%q\n' "$DOMAIN" "$REPO" "$CABANG" "$pass"; cat "$SKRIP"; } \
        | jalankan "$vm" "$ip" "sudo bash -s"
}

IP_KETUA="$(daftar | awk -v n="$VM_KETUA" '$1 == n {print $4}')"

echo "== 1/3 VM ketua: database + load balancer"
kirim_setup "$VM_KETUA" "$IP_KETUA"
PASS="$(jalankan "$VM_KETUA" "$IP_KETUA" 'sudo cat /etc/tubes/db_pass' </dev/null | tr -d '\r\n')"

echo; echo "== 2/3 VM anggota, bersamaan (sekitar beberapa menit)"
declare -A PROSES
while read -r vm _ _ ip; do
    kirim_setup "$vm" "$ip" "$PASS" > "$LOG/$vm" 2>&1 &
    PROSES[$vm]=$!
done < <(daftar | awk -v n="$VM_KETUA" '$1 != n')
ada_gagal=0
for vm in "${!PROSES[@]}"; do
    if wait "${PROSES[$vm]}"; then tail -n 1 "$LOG/$vm"; else ada_gagal=1; echo "!! $vm gagal:"; tail -n 25 "$LOG/$vm"; fi
done
[ "$ada_gagal" = 0 ] || { echo "Perbaiki lalu jalankan ulang skrip ini."; exit 1; }

echo; echo "== 3/3 Uji rotasi lewat load balancer"
jumlah="$(daftar | wc -l)"
hasil="$(jalankan "$VM_KETUA" "$IP_KETUA" "for i in \$(seq $((jumlah * 2))); do curl -s http://127.0.0.1/ | grep -oE 'Server m[0-9] · IP [0-9.]+'; done" </dev/null)"
echo "$hasil"
[ "$(sort -u <<<"$hasil" | grep -c .)" = "$jumlah" ] || { echo "!! Belum semua server mendapat giliran."; exit 1; }
echo; echo "SELESAI: $jumlah server bergiliran di belakang load balancer."
