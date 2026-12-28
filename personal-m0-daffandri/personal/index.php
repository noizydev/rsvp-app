<?php
require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/app/lib/server.php';

$esc = static fn ($teks): string => htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');

/* ---------------------------------------------------------------------------
   Data perjalanan (sumber: CV). Dipakai dua kali: grafik garis waktu dan rincian.
   'selesai' => null berarti masih berjalan sampai bulan ini.
   --------------------------------------------------------------------------- */
$perjalanan = [
    'wibusoft' => [
        'kelompok' => 'Pengalaman',
        'nama'     => 'Wibusoft.com',
        'peran'    => 'Founder',
        'tempat'   => '',
        'mulai'    => '2021-08',
        'selesai'  => null,
        'isi'      => 'Layanan chatbot WhatsApp untuk pemilik komunitas, aktif 24 jam. Penggunanya komunitas gamer, penggemar teknologi, penggemar anime, dan komunitas informal lain.',
        'angka'    => [
            ['130 ribu+', 'pengguna terdaftar'],
            ['500+', 'grup aktif'],
            ['34 ribu+', 'klik dari Google Search dalam 12 bulan'],
            ['40%', 'kenaikan pendapatan dalam 2 tahun terakhir'],
        ],
    ],
    'gobot' => [
        'kelompok' => 'Pengalaman',
        'nama'     => 'PT Gobot Teknologi Indonesia',
        'peran'    => 'Founder',
        'tempat'   => '',
        'mulai'    => '2022-07',
        'selesai'  => null,
        'isi'      => 'Gobot.ID adalah platform layanan pelanggan berbasis AI untuk bisnis. Saya merintisnya sebagai produk SaaS B2B dan memimpin karyawan serta freelancer yang mengembangkannya.',
    ],
    'asisten' => [
        'kelompok' => 'Pengalaman',
        'nama'     => 'Laboratorium Informatika, Telkom University',
        'peran'    => 'Asisten Praktikum Sistem Operasi',
        'tempat'   => 'Bandung',
        'mulai'    => '2026-09',
        'selesai'  => null,
        'isi'      => 'Mendampingi mahasiswa selama sesi praktikum mata kuliah Sistem Operasi.',
    ],
    'telkom' => [
        'kelompok' => 'Pendidikan',
        'nama'     => 'Telkom University',
        'peran'    => 'S1 Informatika',
        'tempat'   => 'Bandung',
        'mulai'    => '2024-08',
        'selesai'  => null,
        'isi'      => 'Fokus pada DevOps dan Cloud.',
    ],
    'aiesec' => [
        'kelompok' => 'Organisasi',
        'nama'     => 'AIESEC in Bandung',
        'peran'    => 'Team Member Business Development, Strategic Commercial Growth I',
        'tempat'   => 'Bandung',
        'mulai'    => '2025-01',
        'selesai'  => '2026-02',
        'isi'      => '',
    ],
    'gdg' => [
        'kelompok' => 'Organisasi',
        'nama'     => 'Google Developer Group on Campus',
        'peran'    => 'Anggota divisi Machine Learning',
        'tempat'   => 'Bandung',
        'mulai'    => '2024-12',
        'selesai'  => '2025-12',
        'isi'      => '',
    ],
];

/* Hitung posisi batang garis waktu: Januari 2021 di kiri, bulan ini di kanan. */
$keBulan = static function (string $ym): int {
    [$tahun, $bulan] = array_map('intval', explode('-', $ym));
    return ($tahun - 2021) * 12 + $bulan - 1;
};
$bulanIni   = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m');
$totalBulan = $keBulan($bulanIni) + 1;
$persen     = static fn (int $bulan): string => number_format($bulan / $totalBulan * 100, 3, '.', '') . '%';

$namaBulan  = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$fmtBulan   = static function (?string $ym) use ($namaBulan): string {
    if ($ym === null) {
        return 'sekarang';
    }
    [$tahun, $bulan] = array_map('intval', explode('-', $ym));
    return $namaBulan[$bulan] . ' ' . $tahun;
};
$periode    = static fn (array $p): string => $fmtBulan($p['mulai']) . ' – ' . $fmtBulan($p['selesai']);

$tahunSumbu = [];
for ($thn = 2021; ($thn - 2021) * 12 < $totalBulan * 0.95; $thn++) {
    $tahunSumbu[$thn] = $persen(($thn - 2021) * 12);
}

$urutMulai = $perjalanan;
uasort($urutMulai, static fn (array $x, array $y): int => strcmp($x['mulai'], $y['mulai']));

$perKelompok = [];
foreach ($perjalanan as $kunci => $p) {
    $perKelompok[$p['kelompok']][$kunci] = $p;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc(MEMBER_NAMA) ?> (<?= $esc(MEMBER_NIM) ?>), DevOps dan Cloud</title>
    <meta name="description" content="Laman personal <?= $esc(MEMBER_NAMA) ?>, mahasiswa Informatika Telkom University dengan fokus DevOps dan Cloud, pendiri Wibusoft dan Gobot.ID.">
    <meta name="theme-color" content="#FFFFFF">
    <link rel="icon" href="<?= ASET_URL ?>/img/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= ASET_URL ?>/css/style.css">
    <script>
        // Pasang tema sebelum halaman digambar agar tidak berkedip.
        (function () {
            var d = document.documentElement, t = null;
            d.classList.add('js');
            try { t = localStorage.getItem('df-theme'); } catch (e) { /* localStorage tidak tersedia */ }
            if (t !== 'dark' && t !== 'light') {
                t = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            d.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body>
<a class="skip-link" href="#main">Lewati ke konten utama</a>
<?php include __DIR__ . '/app/partials/served_by.php'; ?>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="#profil">Daffandri Faiz</a>

        <nav class="site-nav" id="navMenu" aria-label="Navigasi utama">
            <ul>
                <li><a href="#perjalanan">Perjalanan</a></li>
                <li><a href="#keahlian">Keahlian</a></li>
                <li><a href="#portofolio">Proyek</a></li>
                <li><a href="#rsvp">Acara</a></li>
                <li><a href="#kontak">Kontak</a></li>
                <li><a class="nav-app" href="<?= APP_URL ?>">Aplikasi RSVP</a></li>
            </ul>
        </nav>

        <div class="header-actions">
            <button class="icon-btn" id="themeToggle" type="button" aria-label="Ganti ke mode gelap" title="Ganti ke mode gelap">
                <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M20 14.2A8.2 8.2 0 0 1 9.8 4a8.2 8.2 0 1 0 10.2 10.2Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.5 1.5M17.2 17.2l1.5 1.5M5.3 18.7l1.5-1.5M17.2 6.8l1.5-1.5"/></g></svg>
            </button>
            <button class="icon-btn nav-toggle" type="button" aria-expanded="false" aria-controls="navMenu" aria-label="Buka menu">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path class="line-1" d="M4 8h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path class="line-2" d="M4 16h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </div>
    </div>
</header>

<main id="main">

    <!-- ===================== PROFIL ===================== -->
    <section class="hero" id="profil" aria-labelledby="hero-title">
        <div class="container hero-grid">
            <div class="hero-text">
                <h1 id="hero-title"><?= $esc(MEMBER_NAMA) ?></h1>
                <p class="hero-lead">Mahasiswa Informatika Telkom University dengan fokus DevOps dan Cloud.</p>
                <p class="hero-body">
                    Saya mendirikan dua produk chatbot, salah satunya layanan 24 jam dengan lebih dari
                    130 ribu pengguna terdaftar. Saya juga asisten praktikum Sistem Operasi. Minat saya
                    ada di infrastruktur cloud, otomasi deployment, dan keandalan layanan.
                </p>
                <div class="btn-row">
                    <a class="btn btn-primary" href="#portofolio">Lihat proyek</a>
                    <a class="btn btn-secondary" href="#kontak">Hubungi saya</a>
                </div>
                <dl class="hero-facts">
                    <div><dt>NIM</dt><dd><?= $esc(MEMBER_NIM) ?></dd></div>
                    <div><dt>Program studi</dt><dd>S1 Informatika</dd></div>
                    <div><dt>Lokasi</dt><dd>Bandung</dd></div>
                </dl>
            </div>
            <img class="hero-photo" src="<?= ASET_URL ?>/img/daffandri.jpg" width="900" height="1200" alt="Foto <?= $esc(MEMBER_NAMA) ?>, berkacamata, mengenakan jas hitam dan kemeja putih">
        </div>
    </section>

    <!-- ===================== PERJALANAN ===================== -->
    <section class="section" id="perjalanan" aria-labelledby="perjalanan-title">
        <div class="container">
            <div class="section-head">
                <h2 id="perjalanan-title">Perjalanan</h2>
                <p>Dua usaha saya sudah berjalan sebelum kuliah dimulai, lalu berlanjut bersama studi, organisasi, dan praktikum.</p>
            </div>

            <figure class="gantt" id="gantt" aria-label="Garis waktu kegiatan dari 2021 sampai sekarang">
                <div class="gantt-axis" aria-hidden="true">
<?php foreach ($tahunSumbu as $thn => $kiri): ?>
                    <span style="left:<?= $kiri ?>"><?= $thn ?></span>
<?php endforeach; ?>
                </div>
                <ol class="gantt-rows">
<?php foreach ($urutMulai as $kunci => $p):
    $awal  = $keBulan($p['mulai']);
    $akhir = $keBulan($p['selesai'] ?? $bulanIni) + 1;
?>
                    <li>
                        <a class="gantt-row" href="#p-<?= $kunci ?>">
                            <span class="gantt-label"><?= $esc($p['nama']) ?><span class="gantt-date"><?= $esc($periode($p)) ?></span></span>
                            <span class="gantt-track" aria-hidden="true">
<?php foreach ($tahunSumbu as $kiri): ?>
                                <i style="left:<?= $kiri ?>"></i>
<?php endforeach; ?>
                                <span class="gantt-bar<?= $p['selesai'] === null ? '' : ' is-done' ?>" style="left:<?= $persen($awal) ?>;width:<?= $persen($akhir - $awal) ?>"></span>
                            </span>
                        </a>
                    </li>
<?php endforeach; ?>
                </ol>
                <figcaption class="gantt-legend">
                    <span><i class="key"></i>Masih berjalan</span>
                    <span><i class="key is-done"></i>Selesai</span>
                </figcaption>
            </figure>

<?php foreach ($perKelompok as $judulKelompok => $isiKelompok): ?>
            <div class="group">
                <h3 class="group-title"><?= $esc($judulKelompok) ?></h3>
                <div class="group-body">
<?php foreach ($isiKelompok as $kunci => $p): ?>
                    <article class="entry" id="p-<?= $kunci ?>">
                        <div class="entry-head">
                            <h4><?= $esc($p['nama']) ?></h4>
                            <span class="entry-date"><?= $esc($periode($p)) ?></span>
                        </div>
                        <p class="entry-role"><?= $esc($p['tempat'] === '' ? $p['peran'] : $p['peran'] . ', ' . $p['tempat']) ?></p>
<?php if ($p['isi'] !== ''): ?>
                        <p><?= $esc($p['isi']) ?></p>
<?php endif; ?>
<?php if (!empty($p['angka'])): ?>
                        <dl class="figures">
<?php foreach ($p['angka'] as [$nilai, $ket]): ?>
                            <div><dt><?= $esc($ket) ?></dt><dd><?= $esc($nilai) ?></dd></div>
<?php endforeach; ?>
                        </dl>
<?php endif; ?>
                    </article>
<?php endforeach; ?>
                </div>
            </div>
<?php endforeach; ?>
        </div>
    </section>

    <!-- ===================== KEAHLIAN ===================== -->
    <section class="section section-alt" id="keahlian" aria-labelledby="keahlian-title">
        <div class="container">
            <div class="section-head">
                <h2 id="keahlian-title">Keahlian</h2>
                <p>Setiap keahlian saya tulis bersama tempat saya memakainya.</p>
            </div>

            <div class="skills">
                <div>
                    <h3>Teknis</h3>
                    <dl class="skill-list">
                        <div><dt>Virtualisasi KVM</dt><dd>Membagi server dedicated Wibusoft menjadi beberapa mesin virtual</dd></div>
                        <div><dt>Pemantauan Netdata</dt><dd>Mengawasi server yang menjalankan bot 24 jam</dd></div>
                        <div><dt>Sistem operasi</dt><dd>Mendampingi praktikum di Laboratorium Informatika</dd></div>
                        <div><dt>PHP, MySQL, Apache</dt><dd>Aplikasi RSVP kelompok dan laman ini</dd></div>
                        <div><dt>Git dan GitHub</dt><dd>Repo bersama lima anggota kelompok</dd></div>
                        <div><dt>Machine learning</dt><dd>Divisi ML di Google Developer Group on Campus</dd></div>
                    </dl>
                </div>
                <div>
                    <h3>Nonteknis</h3>
                    <dl class="skill-list">
                        <div><dt>Memimpin tim</dt><dd>Karyawan dan freelancer yang mengembangkan Gobot.ID</dd></div>
                        <div><dt>Strategi penjualan</dt><dd>Merombak penjualan Wibusoft hingga pendapatan naik 40%</dd></div>
                        <div><dt>Pengembangan bisnis</dt><dd>Fokus B2B di Gobot.ID dan tim Business Development AIESEC</dd></div>
                        <div><dt>Merintis produk</dt><dd>Dua produk chatbot, dari ide sampai dipakai pelanggan</dd></div>
                        <div><dt>Mendampingi belajar</dt><dd>Membantu mahasiswa memahami materi praktikum</dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================== PROYEK ===================== -->
    <section class="section" id="portofolio" aria-labelledby="portofolio-title">
        <div class="container">
            <div class="section-head">
                <h2 id="portofolio-title">Proyek</h2>
                <p>Produk yang saya dirikan, server di belakangnya, dan aplikasi kelompok kuliah.</p>
            </div>

            <div class="filter-bar" role="group" aria-label="Filter kategori proyek">
                <button class="filter-btn" type="button" data-filter="semua" aria-pressed="true">Semua</button>
                <button class="filter-btn" type="button" data-filter="produk" aria-pressed="false">Produk</button>
                <button class="filter-btn" type="button" data-filter="infrastruktur" aria-pressed="false">Infrastruktur</button>
                <button class="filter-btn" type="button" data-filter="kuliah" aria-pressed="false">Kuliah</button>
            </div>
            <p class="visually-hidden" id="projectCount" aria-live="polite"></p>

            <div class="projects">
                <article class="project" data-cat="produk">
                    <img src="<?= ASET_URL ?>/img/proyek-wibusoft.jpg" width="1280" height="674" loading="lazy" alt="Halaman depan wibusoft.com dengan judul Bot WhatsApp tanpa coding, siap pakai dalam semenit">
                    <h3><button class="project-open" type="button" aria-haspopup="dialog">Wibusoft</button></h3>
                    <p>Chatbot WhatsApp untuk komunitas, aktif 24 jam, dengan 130 ribu+ pengguna terdaftar dan 500+ grup aktif.</p>
                    <span class="project-more" aria-hidden="true">Lihat detail</span>
                    <template>
                        <p>Banyak komunitas ingin punya bot WhatsApp yang selalu aktif tanpa menulis kode atau mengurus server sendiri. Wibusoft saya dirikan pada Agustus 2021 untuk kebutuhan itu.</p>
                        <p><strong>Peran saya:</strong> founder. Saya memegang sisi bisnis dan menyiapkan server, sedangkan kode aplikasi ditulis oleh developer di tim saya.</p>
                        <p><strong>Hasil:</strong> 34 ribu+ klik dari 81 ribu+ tayangan Google Search dalam 12 bulan. Pendapatan naik 40% (Rp200 juta per tahun) dalam 2 tahun terakhir setelah strategi penjualan saya rombak.</p>
                        <p><a href="https://wibusoft.com" target="_blank" rel="noopener noreferrer">Buka wibusoft.com</a></p>
                    </template>
                </article>

                <article class="project" data-cat="produk">
                    <img src="<?= ASET_URL ?>/img/proyek-gobot.jpg" width="1280" height="674" loading="lazy" alt="Halaman depan gobot.id dengan judul AI Support Customer Service">
                    <h3><button class="project-open" type="button" aria-haspopup="dialog">Gobot.ID</button></h3>
                    <p>Platform layanan pelanggan berbasis AI untuk bisnis, ditawarkan sebagai SaaS.</p>
                    <span class="project-more" aria-hidden="true">Lihat detail</span>
                    <template>
                        <p>Gobot.ID adalah produk PT Gobot Teknologi Indonesia yang saya dirikan pada Juli 2022. Sistem ini membantu bisnis melayani pelanggan dengan AI.</p>
                        <p><strong>Peran saya:</strong> founder. Saya merintis produk ini sebagai SaaS dengan fokus B2B, lalu memimpin karyawan dan freelancer yang mengembangkannya.</p>
                        <p><a href="https://gobot.id" target="_blank" rel="noopener noreferrer">Buka gobot.id</a></p>
                    </template>
                </article>

                <article class="project" data-cat="infrastruktur">
                    <img src="<?= ASET_URL ?>/img/proyek-server.svg" width="1280" height="674" loading="lazy" alt="Diagram server dedicated yang dibagi KVM menjadi tiga mesin virtual dan dipantau Netdata">
                    <h3><button class="project-open" type="button" aria-haspopup="dialog">Server untuk layanan 24 jam</button></h3>
                    <p>Penyiapan server Wibusoft: satu server dedicated dibagi dengan KVM dan dipantau dengan Netdata.</p>
                    <span class="project-more" aria-hidden="true">Lihat detail</span>
                    <template>
                        <p>Bot Wibusoft berjalan sepanjang hari, jadi servernya perlu susunan yang jelas dan pemantauan terus-menerus.</p>
                        <p><strong>Yang saya kerjakan:</strong> mulai dari satu server dedicated, membuat mesin virtual KVM di atasnya, lalu memakai Netdata untuk memantau server.</p>
                        <p><strong>Catatan:</strong> diagram ini disederhanakan. Jumlah mesin virtual hanya contoh, dan rincian internal tidak dipublikasikan.</p>
                    </template>
                </article>

                <article class="project" data-cat="infrastruktur kuliah">
                    <img src="<?= ASET_URL ?>/img/proyek-rsvp.jpg" width="1280" height="674" loading="lazy" alt="Halaman aplikasi RSVP berisi daftar acara, kolom pencarian, dan sisa kuota">
                    <h3><button class="project-open" type="button" aria-haspopup="dialog">Aplikasi RSVP kelompok</button></h3>
                    <p>Pendaftaran acara dengan PHP dan MySQL yang disiapkan untuk lima server di balik load balancer.</p>
                    <span class="project-more" aria-hidden="true">Lihat detail</span>
                    <template>
                        <p>Proyek mata kuliah Komputasi Awan dan Terdistribusi. Lima anggota menjalankan kode yang sama di server masing-masing. Setiap pendaftaran mencatat server penerimanya, dan transaksi database menjaga agar kuota tidak terlampaui.</p>
                        <p><strong>Bagian saya (ketua kelompok, route m0):</strong> banner server yang melayani, ringkasan acara untuk personal page, dan tampilan aplikasi.</p>
                        <p><a href="<?= APP_URL ?>">Buka aplikasi</a> atau <a href="https://github.com/noizydev/rsvp-app" target="_blank" rel="noopener noreferrer">lihat kodenya di GitHub</a></p>
                    </template>
                </article>
            </div>
        </div>
    </section>

    <!-- ===================== ACARA KELOMPOK (RSVP) ===================== -->
    <section class="section section-alt" id="rsvp" aria-labelledby="rsvp-title">
        <div class="container">
            <div class="section-head">
                <h2 id="rsvp-title">Acara kelompok</h2>
                <p>Acara terdekat dari aplikasi RSVP kelompok kami. Sisa kuota diambil langsung dari database.</p>
            </div>
            <?php include __DIR__ . '/app/partials/ringkasan.php'; ?>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= APP_URL ?>">Buka aplikasi RSVP</a>
            </div>
        </div>
    </section>

    <!-- ===================== KONTAK ===================== -->
    <section class="contact" id="kontak" aria-labelledby="kontak-title">
        <div class="container contact-grid">
            <div>
                <h2 id="kontak-title">Kontak</h2>
                <p class="contact-lead">Terbuka untuk diskusi soal infrastruktur cloud, chatbot, dan kerja sama produk.</p>
                <ul class="contact-links">
                    <li><span>Email</span><a href="mailto:daffandrifaiz@student.telkomuniversity.ac.id">daffandrifaiz@student.<wbr>telkomuniversity.ac.id</a></li>
                    <li><span>LinkedIn</span><a href="https://www.linkedin.com/in/daffandri/" target="_blank" rel="noopener noreferrer">linkedin.com/in/daffandri</a></li>
                    <li><span>GitHub</span><a href="https://github.com/noizydev" target="_blank" rel="noopener noreferrer">github.com/noizydev</a></li>
                </ul>
            </div>

            <form class="contact-form" id="contactForm" action="mailto:daffandrifaiz@student.telkomuniversity.ac.id" method="post" enctype="text/plain" novalidate>
                <div class="field">
                    <label for="nama">Nama</label>
                    <input type="text" id="nama" name="nama" autocomplete="name" required minlength="3" aria-describedby="namaError">
                    <p class="error" id="namaError"></p>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" autocomplete="email" required aria-describedby="emailError">
                    <p class="error" id="emailError"></p>
                </div>
                <div class="field">
                    <label for="pesan">Pesan</label>
                    <textarea id="pesan" name="pesan" rows="5" required minlength="10" maxlength="500" aria-describedby="pesanError pesanCount"></textarea>
                    <div class="field-foot">
                        <p class="error" id="pesanError"></p>
                        <span class="char-count" id="pesanCount">0/500</span>
                    </div>
                </div>
                <button class="btn btn-primary" type="submit">Tulis di aplikasi email</button>
                <p class="form-status" id="formStatus" role="status" aria-live="polite"></p>
            </form>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <p><?= $esc(MEMBER_NAMA) ?>, NIM <?= $esc(MEMBER_NIM) ?></p>
        <p>Tugas Komputasi Awan dan Terdistribusi, <?= $esc(substr($bulanIni, 0, 4)) ?></p>
    </div>
</footer>

<dialog class="modal" id="projectModal" aria-labelledby="modalTitle">
    <div class="modal-box">
        <button class="icon-btn modal-close" type="button" aria-label="Tutup detail proyek">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </button>
        <img id="modalImg" src="<?= ASET_URL ?>/img/proyek-wibusoft.jpg" width="1280" height="674" alt="">
        <div class="modal-content">
            <h3 id="modalTitle">Detail proyek</h3>
            <div class="modal-body" id="modalBody"></div>
        </div>
    </div>
</dialog>

<script src="<?= ASET_URL ?>/js/main.js" defer></script>
</body>
</html>
