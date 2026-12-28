/* =========================================================
   main.js: interaksi laman personal m1 (vanilla JS, tanpa library)
   ========================================================= */
(function () {
    'use strict';

    var root = document.documentElement;
    var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };

    /* ---------- 1. Mode gelap / terang ---------- */
    var THEME_KEY = 'df-theme';
    var themeBtn = document.getElementById('themeToggle');
    var metaTheme = document.querySelector('meta[name="theme-color"]');
    var mqDark = window.matchMedia('(prefers-color-scheme: dark)');

    function savedTheme() {
        try { return window.localStorage.getItem(THEME_KEY); } catch (e) { return null; }
    }

    function applyTheme(theme) {
        var label = theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap';
        root.setAttribute('data-theme', theme);
        themeBtn.setAttribute('aria-label', label);
        themeBtn.setAttribute('title', label);
        metaTheme.setAttribute('content', theme === 'dark' ? '#111715' : '#FFFFFF');
    }

    applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

    themeBtn.addEventListener('click', function () {
        var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        try { window.localStorage.setItem(THEME_KEY, next); } catch (e) { /* abaikan */ }
    });

    // Ikuti tema sistem selama pengunjung belum memilih sendiri.
    mqDark.addEventListener('change', function (e) {
        if (!savedTheme()) { applyTheme(e.matches ? 'dark' : 'light'); }
    });

    /* ---------- 2. Menu di layar kecil ---------- */
    var navToggle = document.querySelector('.nav-toggle');
    var nav = document.getElementById('navMenu');

    function setNav(open) {
        nav.classList.toggle('is-open', open);
        navToggle.setAttribute('aria-expanded', String(open));
        navToggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    }

    navToggle.addEventListener('click', function () {
        setNav(navToggle.getAttribute('aria-expanded') !== 'true');
    });
    nav.addEventListener('click', function (e) {
        if (e.target.closest('a')) { setNav(false); }
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.site-header')) { setNav(false); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && nav.classList.contains('is-open')) {
            setNav(false);
            navToggle.focus();
        }
    });

    /* ---------- 3. Menu aktif dan garis waktu saat digulir ---------- */
    if ('IntersectionObserver' in window) {
        var links = nav.querySelectorAll('a[href^="#"]');
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                each(links, function (a) {
                    if (a.getAttribute('href') !== '#' + entry.target.id) { return; }
                    if (entry.isIntersecting) { a.setAttribute('aria-current', 'true'); }
                    else { a.removeAttribute('aria-current'); }
                });
            });
        }, { rootMargin: '-45% 0px -54% 0px' });
        each(links, function (a) { spy.observe(document.querySelector(a.getAttribute('href'))); });

        // Batang garis waktu digambar sekali saat pertama terlihat.
        var gantt = document.getElementById('gantt');
        gantt.classList.add('will-draw');
        new IntersectionObserver(function (entries, obs) {
            if (entries[0].isIntersecting) {
                gantt.classList.add('is-drawn');
                obs.disconnect();
            }
        }, { threshold: 0.2 }).observe(gantt);
    }

    /* ---------- 4. Filter proyek ---------- */
    var filterBtns = document.querySelectorAll('.filter-btn');
    var projects = document.querySelectorAll('.project');
    var countEl = document.getElementById('projectCount');

    each(filterBtns, function (btn) {
        btn.addEventListener('click', function () {
            var filter = btn.getAttribute('data-filter');
            var shown = 0;
            each(filterBtns, function (b) { b.setAttribute('aria-pressed', String(b === btn)); });
            each(projects, function (p) {
                var match = filter === 'semua' || p.getAttribute('data-cat').split(' ').indexOf(filter) !== -1;
                p.hidden = !match;
                if (match) { shown++; }
            });
            countEl.textContent = 'Menampilkan ' + shown + ' proyek';
        });
    });

    /* ---------- 5. Jendela detail proyek ---------- */
    var modal = document.getElementById('projectModal');
    var modalImg = document.getElementById('modalImg');
    var modalTitle = document.getElementById('modalTitle');
    var modalBody = document.getElementById('modalBody');

    each(document.querySelectorAll('.project-open'), function (btn) {
        btn.addEventListener('click', function () {
            var project = btn.closest('.project');
            var img = project.querySelector('img');
            modalImg.src = img.src;
            modalImg.alt = img.alt;
            modalTitle.textContent = btn.textContent;
            modalBody.textContent = '';
            modalBody.appendChild(project.querySelector('template').content.cloneNode(true));
            modal.showModal();
            modal.scrollTop = 0;
            document.body.classList.add('modal-open');
        });
    });
    modal.querySelector('.modal-close').addEventListener('click', function () { modal.close(); });
    modal.addEventListener('click', function (e) { if (e.target === modal) { modal.close(); } });
    modal.addEventListener('close', function () { document.body.classList.remove('modal-open'); });

    /* ---------- 6. Formulir kontak: validasi, lalu buka aplikasi email ---------- */
    var TUJUAN = 'daffandrifaiz@student.telkomuniversity.ac.id';
    var form = document.getElementById('contactForm');
    var statusEl = document.getElementById('formStatus');
    var countPesan = document.getElementById('pesanCount');

    var validators = {
        nama: function (v) {
            if (!v) { return 'Isi nama Anda.'; }
            return v.length < 3 ? 'Nama minimal 3 karakter.' : '';
        },
        email: function (v) {
            if (!v) { return 'Isi alamat email Anda.'; }
            return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? '' : 'Format email belum benar, contoh: nama@contoh.com';
        },
        pesan: function (v) {
            if (!v) { return 'Isi pesan Anda.'; }
            return v.length < 10 ? 'Pesan minimal 10 karakter, sekarang ' + v.length + '.' : '';
        }
    };
    var names = Object.keys(validators);

    function validate(name) {
        var input = form.elements[name];
        var message = validators[name](input.value.trim());
        input.setAttribute('aria-invalid', String(!!message));
        input.closest('.field').classList.toggle('has-error', !!message);
        document.getElementById(name + 'Error').textContent = message;
        return !message;
    }

    names.forEach(function (name) {
        var input = form.elements[name];
        input.addEventListener('blur', function () { if (input.value.trim()) { validate(name); } });
        input.addEventListener('input', function () {
            if (input.getAttribute('aria-invalid') === 'true') { validate(name); }
        });
    });
    form.elements.pesan.addEventListener('input', function () {
        countPesan.textContent = this.value.length + '/500';
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var invalid = names.filter(function (name) { return !validate(name); });
        if (invalid.length) {
            statusEl.className = 'form-status is-error';
            statusEl.textContent = 'Periksa lagi isian yang ditandai.';
            form.elements[invalid[0]].focus();
            return;
        }
        var nama = form.elements.nama.value.trim();
        var isi = form.elements.pesan.value.trim() + '\n\n' + nama + '\n' + form.elements.email.value.trim();
        window.location.href = 'mailto:' + TUJUAN +
            '?subject=' + encodeURIComponent('Pesan dari ' + nama) +
            '&body=' + encodeURIComponent(isi);
        statusEl.className = 'form-status';
        statusEl.textContent = 'Pesan disiapkan di aplikasi email Anda, tinggal dikirim dari sana. Kalau tidak terbuka, tulis langsung ke ' + TUJUAN + '.';
    });
})();
