<?php
// partials/served_by.php — banner "Anda dilayani oleh laman ..." untuk setiap halaman.
// Dipakai oleh personal page (index.php) dan halaman aplikasi.
// Nama = pemilik laman; server, IP, dan host = VM yang melayani request dari load balancer.

require_once __DIR__ . '/../lib/server.php';
$sbNama  = MEMBER_NAMA;
$sbNim   = MEMBER_NIM;
$sbRoute = SERVER_ROUTE;
$sbIp    = SERVER_IP;
$sbHost  = gethostname() ?: 'localhost';
?>
<style>
  .served-by{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:.35rem .75rem;
    padding:.5rem 1rem;background:#111827;color:#f9fafb;font:500 .875rem/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;
    text-align:center;position:relative;z-index:1000}
  .served-by strong{color:#fbbf24}
  .served-by .served-by-ip{padding:.1rem .6rem;border-radius:99px;background:#fbbf24;color:#111827;font-weight:700}
  .served-by .served-by-meta{opacity:.7;font-size:.8em}
</style>
<div class="served-by" role="status" data-route="<?= htmlspecialchars($sbRoute, ENT_QUOTES, 'UTF-8') ?>">
  <span>Anda dilayani oleh laman <strong><?= htmlspecialchars($sbNama, ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($sbNim, ENT_QUOTES, 'UTF-8') ?>)</span>
  <span class="served-by-ip">Server <?= htmlspecialchars($sbRoute, ENT_QUOTES, 'UTF-8') ?> · IP <?= htmlspecialchars($sbIp, ENT_QUOTES, 'UTF-8') ?></span>
  <span class="served-by-meta">host <?= htmlspecialchars($sbHost, ENT_QUOTES, 'UTF-8') ?></span>
</div>
