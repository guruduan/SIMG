<?php
// Halaman salin akun murid — khusus admin.
// Menampilkan per murid: nama, kelas, username, password ujian.
// Password ujian diambil dari userfield 'pwexam' (user_info_data),
// BUKAN dari kolom u.password (itu hash, tidak bisa dipakai login).
// Akses dibatasi ke admin (moodle/site:config), seperti mapping_kristen.php.
// Pencarian live (JavaScript): ketik di kolom cari / ganti kelas,
// hasilnya langsung tersaring tanpa tombol dan tanpa reload halaman.
require_once(__DIR__ . '/../../config.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/akun_murid.php'));
$PAGE->set_title('Salin Akun Murid');
$PAGE->set_heading('Salin Akun Murid');

// Nilai awal filter (boleh dari URL, mis. ?kelas=X-A&cari=agus).
// Filternya sendiri jalan di browser (JS), bukan reload halaman.
$kelasawal = trim(optional_param('kelas', '', PARAM_TEXT));
$cari = trim(optional_param('cari', '', PARAM_TEXT));

echo $OUTPUT->header();
echo $OUTPUT->heading('Salin Akun Murid');
echo html_writer::tag('p',
    'Halaman ini khusus admin. Password di bawah ini adalah password ujian ' .
    '(userfield <code>pwexam</code>), bukan hash password Moodle.',
    ['class' => 'alert alert-info']
);

// ======================
// Daftar kelas (cohort)
// ======================
$cohorts = $DB->get_records_sql("
    SELECT id, name
    FROM {cohort}
    ORDER BY name ASC
");
// Kunci = nama kelas, supaya JS bisa langsung membandingkan
// dengan data-kelas di tiap kartu murid.
$kelasoptions = [];
foreach ($cohorts as $c) {
    $kelasoptions[$c->name] = format_string($c->name);
}

// ======================
// Form filter: kelas + cari (live, tanpa tombol)
// ======================
echo html_writer::start_tag('form', [
    'id' => 'form-filter',
    'method' => 'get',
    'action' => new moodle_url('/local/jurnalmengajar/akun_murid.php'),
    'class' => 'mb-3',
    'onsubmit' => 'return false;',
]);
echo html_writer::start_div('form-row');
echo html_writer::start_div('col-md-4 mb-2');
echo html_writer::select(
    $kelasoptions,
    'kelas',
    $kelasawal,
    ['' => '-- Semua Kelas --'],
    ['id' => 'filter-kelas', 'class' => 'form-control']
);
echo html_writer::end_div();
echo html_writer::start_div('col-md-5 mb-2');
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'id' => 'filter-cari',
    'name' => 'cari',
    'value' => $cari,
    'class' => 'form-control',
    'placeholder' => 'Ketik nama atau username...',
    'autocomplete' => 'off',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-3 mb-2');
echo html_writer::tag('button', 'Reset', [
    'type' => 'button',
    'id' => 'btn-reset',
    'class' => 'btn btn-secondary',
]);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');

// ======================
// Ambil SEMUA murid (filter jalan di browser,
// jadi ketik karakter langsung tersaring tanpa reload)
// ======================
$sql = "
    SELECT
        u.id,
        u.username,
        u.lastname,
        c.name AS namakelas,
        pw.data AS password_ujian
    FROM {cohort_members} cm
    JOIN {user} u
        ON u.id = cm.userid
    JOIN {cohort} c
        ON c.id = cm.cohortid
    LEFT JOIN {user_info_data} pw
        ON pw.userid = u.id
       AND pw.fieldid = (
           SELECT id FROM {user_info_field} WHERE shortname = 'pwexam'
       )
    WHERE u.deleted = 0
    ORDER BY c.name ASC, u.lastname ASC
";
// Urutan nama cohort: X-... < XI-... < XII-... secara alfabetis sudah benar.

$rows = $DB->get_records_sql($sql);

// Hilangkan duplikat kalau satu murid terdaftar di 2 cohort:
// tampilkan sekali saja (cohort pertama yang ketemu).
$murid = [];
foreach ($rows as $r) {
    if (!isset($murid[$r->id])) {
        $murid[$r->id] = $r;
    }
}

if (!$murid) {
    echo $OUTPUT->notification('Tidak ada murid.', 'notifyinfo');
    echo $OUTPUT->footer();
    exit;
}

$total = count($murid);
echo html_writer::tag('p',
    '<strong><span id="jumlah-tampil">' . $total . '</span> murid</strong>' .
    ' <span class="text-muted">dari ' . $total . ' murid</span>',
    ['class' => 'text-muted', 'id' => 'info-jumlah']
);

// Tombol salin semua yang tampil (yang tersaring saja).
echo html_writer::tag('button', 'Salin Semua (' . $total . ' akun)',
    [
        'type' => 'button',
        'id' => 'btn-salin-semua',
        'class' => 'btn btn-success mb-3',
    ]);
echo ' <span id="status-salin-semua" class="text-success"></span>';

// Pesan kalau filter tidak cocok dengan murid mana pun.
echo html_writer::tag('div', 'Tidak ada murid yang cocok.',
    ['id' => 'pesan-kosong', 'class' => 'alert alert-warning', 'style' => 'display:none;']
);

// ======================
// Kartu per murid
// ======================
foreach ($murid as $m) {
    // Nama pakai lastname saja (aturan 24 Nov 2026: jangan fullname()).
    $nama = trim($m->lastname) !== '' ? trim($m->lastname) : trim($m->username);
    $password = (isset($m->password_ujian) && trim($m->password_ujian) !== '')
        ? trim($m->password_ujian)
        : 'BELUM DISET';

    $teks = "Nama: " . $nama . "\n"
          . "Kelas: " . $m->namakelas . "\n"
          . "Username: " . $m->username . "\n"
          . "Password: " . $password;

    $idteks = 'akun-' . $m->id;

    echo html_writer::start_div('card mb-3 kartu-akun', ['data-kelas' => $m->namakelas]);
    echo html_writer::start_div('card-body');
    // Nama murid diklik membuka profil Moodle-nya.
    echo html_writer::tag('h5', html_writer::link(
        new moodle_url('/user/profile.php', ['id' => $m->id]),
        s($nama)
    ), ['class' => 'mb-2']);
    echo html_writer::tag('pre', s($teks), [
        'id' => $idteks,
        'class' => 'akun-teks mb-2',
        'style' => 'background:#f8f9fa;border:1px solid #dee2e6;border-radius:4px;padding:10px 12px;font-size:15px;margin:0;',
    ]);
    echo html_writer::tag('button', 'Salin Akun', [
        'type' => 'button',
        'class' => 'btn btn-primary btn-sm btn-salin',
        'data-target' => $idteks,
    ]);
    echo ' <span class="salin-status text-success ml-2"></span>';
    echo html_writer::end_div();
    echo html_writer::end_div();
}
?>

<script>
(function() {
    function salinTeks(teks, tombol, statusEl) {
        var selesai = function() {
            var labelAsal = tombol.getAttribute('data-label-asal') || tombol.textContent;
            tombol.setAttribute('data-label-asal', labelAsal);
            tombol.textContent = 'Disalin ✓';
            if (statusEl) { statusEl.textContent = ''; }
            setTimeout(function() { tombol.textContent = labelAsal; }, 2000);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(teks).then(selesai).catch(function() {
                salinFallback(teks, selesai);
            });
        } else {
            salinFallback(teks, selesai);
        }
    }
    function salinFallback(teks, selesai) {
        var ta = document.createElement('textarea');
        ta.value = teks;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        selesai();
    }

    // ---------- Pencarian live: ketik langsung tersaring ----------
    var filterKelas = document.getElementById('filter-kelas');
    var filterCari = document.getElementById('filter-cari');
    var jumlahTampil = document.getElementById('jumlah-tampil');
    var pesanKosong = document.getElementById('pesan-kosong');
    var btnSemua = document.getElementById('btn-salin-semua');

    function terapkanFilter() {
        var kelas = filterKelas ? filterKelas.value : '';
        var kata = filterCari ? filterCari.value.trim().toLowerCase() : '';
        var tampil = 0;
        document.querySelectorAll('.kartu-akun').forEach(function(kartu) {
            var cocokKelas = (kelas === '' || kartu.getAttribute('data-kelas') === kelas);
            var teks = kartu.querySelector('.akun-teks').innerText.toLowerCase();
            var cocokCari = (kata === '' || teks.indexOf(kata) !== -1);
            var cocok = cocokKelas && cocokCari;
            kartu.style.display = cocok ? '' : 'none';
            if (cocok) { tampil++; }
        });
        if (jumlahTampil) { jumlahTampil.textContent = tampil; }
        if (pesanKosong) { pesanKosong.style.display = tampil === 0 ? '' : 'none'; }
        if (btnSemua) {
            var label = 'Salin Semua (' + tampil + ' akun)';
            btnSemua.textContent = label;
            btnSemua.setAttribute('data-label-asal', label);
        }
    }

    if (filterKelas) { filterKelas.addEventListener('change', terapkanFilter); }
    if (filterCari) { filterCari.addEventListener('input', terapkanFilter); }

    var btnReset = document.getElementById('btn-reset');
    if (btnReset) {
        btnReset.addEventListener('click', function() {
            if (filterKelas) { filterKelas.value = ''; }
            if (filterCari) { filterCari.value = ''; }
            terapkanFilter();
            if (filterCari) { filterCari.focus(); }
        });
    }

    // Terapkan sekali saat halaman dibuka (untuk ?kelas= / ?cari= dari URL).
    terapkanFilter();

    // ---------- Tombol salin per akun ----------
    document.querySelectorAll('.btn-salin').forEach(function(tombol) {
        tombol.addEventListener('click', function() {
            var el = document.getElementById(tombol.getAttribute('data-target'));
            if (!el) { return; }
            var statusEl = tombol.parentElement.querySelector('.salin-status');
            salinTeks(el.innerText, tombol, statusEl);
        });
    });

    // ---------- Tombol salin semua yang tampil (yang tersaring saja) ----------
    if (btnSemua) {
        btnSemua.addEventListener('click', function() {
            var semua = [];
            document.querySelectorAll('.kartu-akun').forEach(function(kartu) {
                if (kartu.style.display === 'none') { return; }
                var el = kartu.querySelector('.akun-teks');
                if (el) { semua.push(el.innerText); }
            });
            var statusEl = document.getElementById('status-salin-semua');
            salinTeks(semua.join("\n\n"), btnSemua, statusEl);
        });
    }
})();
</script>

<?php
echo $OUTPUT->footer();
