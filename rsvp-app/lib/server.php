<?php
// lib/server.php — identitas laman (milik siapa) dan identitas server (VM mana yang melayani).
//
// Di balik load balancer keduanya bisa berbeda: semua VM menyimpan laman semua anggota.
//   MEMBER_*      pemilik laman, dari identity.php
//   SERVER_ROUTE  server yang melayani request ini, dari SetEnv di virtual host Apache
//   SERVER_IP     IP server tersebut, dari SetEnv di virtual host Apache
//   ASET_URL      awalan alamat CSS/JS/gambar personal page
//   APP_URL       tautan dari personal page ke aplikasi
// Tanpa SetEnv (XAMPP di laptop) nilainya kembali ke perilaku satu server.

if (!defined('MEMBER_ROUTE') && is_file(__DIR__ . '/../../identity.php')) {
    require_once __DIR__ . '/../../identity.php';
}
defined('MEMBER_ROUTE') || define('MEMBER_ROUTE', 'm0');
defined('MEMBER_NAMA')  || define('MEMBER_NAMA', 'Tanpa Identitas');
defined('MEMBER_NIM')   || define('MEMBER_NIM', '-');

(function (): void {
    $env = static function (string $kunci): string {
        $nilai = $_SERVER[$kunci] ?? getenv($kunci);
        return is_string($nilai) ? trim($nilai) : '';
    };

    $route   = $env('SERVER_ROUTE');
    $diCloud = preg_match('/^m\d$/', $route) === 1;

    define('SERVER_ROUTE', $diCloud ? $route : MEMBER_ROUTE);
    define('SERVER_IP', $env('SERVER_IP') ?: ($env('SERVER_ADDR') ?: '-'));

    // Di balik load balancer, "assets/css/style.css" ambigu: tiap request bisa jatuh ke server
    // berbeda dan mendapat CSS milik anggota lain. Karena itu alamatnya diberi awalan pemilik,
    // misalnya /aset/m1 (lihat Alias di konfigurasi Apache).
    define('ASET_URL', $diCloud ? '/aset/' . MEMBER_ROUTE : 'assets');
    define('DI_BALIK_LB', $diCloud);
})();

// Menandai alamat aplikasi dengan server yang sedang melayani (?server=m0). Load balancer membaca
// tanda ini supaya pengunjung yang mendaftar dari laman m0 tetap dilayani dan dicatat oleh m0.
// Personal page sengaja tidak ditandai, sehingga setiap refresh tetap berpindah server.
function url_server(string $url): string
{
    if (!DI_BALIK_LB) {
        return $url;
    }
    [$alamat, $jangkar] = array_pad(explode('#', $url, 2), 2, null);
    $alamat .= (str_contains($alamat, '?') ? '&' : '?') . 'server=' . SERVER_ROUTE;
    return $jangkar === null ? $alamat : $alamat . '#' . $jangkar;
}

define('APP_URL', url_server('app/'));
