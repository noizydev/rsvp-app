<?php
// lib/bootstrap.php — dimuat oleh setiap halaman/handler aplikasi.
// identity.php berada di luar folder app/ (dibaca oleh server.php).

require_once __DIR__ . '/server.php';

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/helpers.php';
