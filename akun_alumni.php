<?php
// Halaman salin akun alumni di luar cohort — khusus admin.
// Pasangan akun_murid.php (murid cohort aktif): halaman ini hanya untuk
// alumni tertandai tahun lulus 2023-2026 yang akunnya masih aktif dan
// sudah tidak anggota cohort mana pun. User lain tidak ditampilkan.
// Menampilkan per user: nama, username, password ujian.
// Password ujian diambil dari userfield 'pwexam' (user_info_data),
// BUKAN dari kolom u.password (itu hash, tidak bisa dipakai login).
// Bila pwexam kosong, password ditampilkan kosong apa adanya.
// Akses dibatasi ke admin (moodle/site:config), sama akun_murid.php;
// TU tidak ikut, karena ini memuat password akun orang lain.
// Pencarian live (JavaScript): ketik di kolom cari / ganti tahun lulus,
// hasilnya langsung tersaring tanpa tombol dan tanpa reload halaman.
// Nama memakai lastname saja, jangan fullname().
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/akun_alumni.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Salin Akun Alumni');
$PAGE->set_heading('Salin Akun Alumni');

// Nilai awal filter (boleh dari URL, mis. ?tahun=2026&cari=sira).
// Tahun: tahun lulus 2023-2026, kosong untuk semua tahun itu.
// Filternya sendiri jalan di browser (JS).
$tahunawal = trim(optional_param('tahun', '', PARAM_TEXT));
if (!in_array($tahunawal, ['2023', '2024', '2025', '2026'], true)) {
    $tahunawal = '';
}
$cari = trim(optional_param('cari', '', PARAM_TEXT));

echo $OUTPUT->header();
echo $OUTPUT->heading('Salin Akun Alumni');
echo jurnalmengajar_alumni_nav('akun_alumni.php');
echo html_writer::tag('p',
    'Halaman ini khusus admin. Isinya alumni tertandai tahun lulus ' .
    '2023-2026 yang akunnya aktif dan tidak anggota cohort mana pun. ' .
    'Password di bawah ini adalah password ujian ' .
    '(userfield <code>pwexam</code>), bukan hash password Moodle; ' .
    'bila kosong berarti memang belum ada password ujiannya.',
    ['class' => 'alert alert-info']
);

// ======================
// Pilihan tahun lulus dari yang sudah tertandai alumni
// ======================
$tahunoptions = [];
$tahunrows = $DB->get_records_sql("
    SELECT DISTINCT tahun_lulus
    FROM {local_jurnalmengajar_alumni}
    WHERE tahun_lulus BETWEEN 2023 AND 2026
    ORDER BY tahun_lulus DESC
");
foreach ($tahunrows as $t) {
    $tahunoptions[(string)(int)$t->tahun_lulus] = 'Lulus ' . (int)$t->tahun_lulus;
}

// ======================
// Form filter: tahun lulus + cari (live, tanpa tombol)
// ======================
echo html_writer::start_tag('form', [
    'id' => 'form-filter',
    'method' => 'get',
    'action' => new moodle_url('/local/jurnalmengajar/akun_alumni.php'),
    'class' => 'mb-3',
    'onsubmit' => 'return false;',
]);
echo html_writer::start_div('form-row');
echo html_writer::start_div('col-md-4 mb-2');
echo html_writer::select(
    $tahunoptions,
    'tahun',
    $tahunawal,
    ['' => '-- Semua Tahun --'],
    ['id' => 'filter-tahun', 'class' => 'form-control']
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
// Ambil alumni tertandai 2023-2026 yang aktif dan di luar cohort
// (filter jalan di browser, jadi ketik karakter langsung tersaring
// tanpa reload). User tamu (id 1) dikecualikan, bukan akun orang.
// ======================
$sql = "
    SELECT
        u.id,
        u.username,
        u.lastname,
        a.tahun_lulus,
        a.kelas_terakhir,
        pw.data AS password_ujian
    FROM {user} u
    LEFT JOIN {cohort_members} cm
        ON cm.userid = u.id
    JOIN {local_jurnalmengajar_alumni} a
        ON a.userid = u.id
       AND a.tahun_lulus BETWEEN 2023 AND 2026
    LEFT JOIN {user_info_data} pw
        ON pw.userid = u.id
       AND pw.fieldid = (
           SELECT id FROM {user_info_field} WHERE shortname = 'pwexam'
       )
    WHERE u.deleted = 0
      AND u.suspended = 0
      AND u.id > 1
      AND cm.id IS NULL
    ORDER BY a.tahun_lulus DESC,
             u.lastname ASC
";

$rows = $DB->get_records_sql($sql);

if (!$rows) {
    echo $OUTPUT->notification('Tidak ada alumni tertandai tahun lulus 2023-2026 di luar cohort.', 'notifyinfo');
    echo $OUTPUT->footer();
    exit;
}

$total = count($rows);
echo html_writer::tag('p',
    '<strong><span id="jumlah-tampil">' . $total . '</span> akun</strong>' .
    ' <span class="text-muted">dari ' . $total . ' akun alumni 2023-2026</span>',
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

// Pesan kalau filter tidak cocok dengan akun mana pun.
echo html_writer::tag('div', 'Tidak ada akun yang cocok.',
    ['id' => 'pesan-kosong', 'class' => 'alert alert-warning', 'style' => 'display:none;']
);

// ======================
// Kartu per user
// ======================
foreach ($rows as $m) {
    // Nama pakai lastname saja (aturan 24 Nov 2026: jangan fullname()).
    $nama = trim($m->lastname) !== '' ? trim($m->lastname) : trim($m->username);
    // Password kosong ditampilkan kosong, tidak dikarang.
    $password = (isset($m->password_ujian) && trim($m->password_ujian) !== '')
        ? trim($m->password_ujian)
        : '';

    $teks = "Nama: " . $nama . "\n"
          . "Username: " . $m->username . "\n"
          . "Password: " . $password;

    $idteks = 'akun-' . $m->id;
    $datatahun = (string)(int)$m->tahun_lulus;
    $keterangan = 'Lulus ' . (int)$m->tahun_lulus
        . (trim((string)$m->kelas_terakhir) !== ''
            ? ' · ' . trim((string)$m->kelas_terakhir) : '');

    echo html_writer::start_div('card mb-3 kartu-akun', ['data-tahun' => $datatahun]);
    echo html_writer::start_div('card-body');
    // Nama diklik membuka profil Moodle-nya.
    echo html_writer::tag('h5', html_writer::link(
        new moodle_url('/user/profile.php', ['id' => $m->id]),
        s($nama)
    ), ['class' => 'mb-1']);
    echo html_writer::tag('div', s($keterangan),
        ['class' => 'text-muted mb-2', 'style' => 'font-size:13px;']);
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
    var filterTahun = document.getElementById('filter-tahun');
    var filterCari = document.getElementById('filter-cari');
    var jumlahTampil = document.getElementById('jumlah-tampil');
    var pesanKosong = document.getElementById('pesan-kosong');
    var btnSemua = document.getElementById('btn-salin-semua');

    function terapkanFilter() {
        var tahun = filterTahun ? filterTahun.value : '';
        var kata = filterCari ? filterCari.value.trim().toLowerCase() : '';
        var tampil = 0;
        document.querySelectorAll('.kartu-akun').forEach(function(kartu) {
            var cocokTahun = (tahun === '' || kartu.getAttribute('data-tahun') === tahun);
            var teks = kartu.innerText.toLowerCase();
            var cocokCari = (kata === '' || teks.indexOf(kata) !== -1);
            var cocok = cocokTahun && cocokCari;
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

    if (filterTahun) { filterTahun.addEventListener('change', terapkanFilter); }
    if (filterCari) { filterCari.addEventListener('input', terapkanFilter); }

    var btnReset = document.getElementById('btn-reset');
    if (btnReset) {
        btnReset.addEventListener('click', function() {
            if (filterTahun) { filterTahun.value = ''; }
            if (filterCari) { filterCari.value = ''; }
            terapkanFilter();
            if (filterCari) { filterCari.focus(); }
        });
    }

    // Terapkan sekali saat halaman dibuka (untuk ?tahun= / ?cari= dari URL).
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
