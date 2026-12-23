<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/generate_snapshot_beban.php'));
$PAGE->set_title('Generate Snapshot Beban Mengajar');
$PAGE->set_heading('Generate Snapshot Beban Mengajar');

// Ambil parameter
$tahunajaran = optional_param(
    'tahunajaran',
    get_config('local_jurnalmengajar', 'tahun_ajaran'),
    PARAM_TEXT
);

$semester = optional_param('semester', '', PARAM_TEXT);
$generate = optional_param('generate', 0, PARAM_INT);

// Auto semester jika kosong
if (empty($semester)) {

    $tanggalstring = get_config('local_jurnalmengajar', 'tanggalawalminggu');

    try {
        $tanggal_awal = new DateTime($tanggalstring);

        $bulan_awal = (int)$tanggal_awal->format('n');

        if ($bulan_awal >= 7) {
            $semester = 'Ganjil';
        } else {
            $semester = 'Genap';
        }

    } catch (Exception $e) {
        $semester = 'Ganjil';
    }
}

// Generate snapshot
$pesan = '';

if ($generate) {

    $result = jurnalmengajar_generate_beban_snapshot(
        $tahunajaran,
        $semester
    );

    if ($result) {

        $tahunajaran_file = str_replace('/', '_', trim($tahunajaran));
        $semester_file = strtolower(trim($semester));

        $filepath = '/local/jurnalmengajar/data/beban/beban_' .
            $tahunajaran_file . '_' .
            $semester_file . '.json';

        $pesan = html_writer::div(
            '✅ Snapshot berhasil dibuat:<br><code>' . $filepath . '</code>',
            'alert alert-success'
        );

    } else {

        $pesan = html_writer::div(
            '❌ Gagal membuat snapshot beban mengajar.',
            'alert alert-danger'
        );
    }
}

var_dump($result);

echo $OUTPUT->header();

echo html_writer::tag(
    'h3',
    'Generate Snapshot Beban Mengajar Semester'
);

if (!empty($pesan)) {
    echo $pesan;
}

// Form

echo '<form method="post">';

echo '<table class="generaltable">';

// Tahun ajaran

echo '<tr>';
echo '<td><b>Tahun Ajaran</b></td>';
echo '<td>';
echo '<input type="text" name="tahunajaran" value="'.s($tahunajaran).'" placeholder="2025/2026">';
echo '</td>';
echo '</tr>';

// Semester

echo '<tr>';
echo '<td><b>Semester</b></td>';
echo '<td>';
echo '<select name="semester">';
echo '<option value="Ganjil" '.($semester=='Ganjil'?'selected':'').'>Ganjil</option>';
echo '<option value="Genap" '.($semester=='Genap'?'selected':'').'>Genap</option>';
echo '</select>';
echo '</td>';
echo '</tr>';

echo '</table>';

echo '<input type="hidden" name="generate" value="1">';

echo '<button type="submit" class="btn btn-primary">💾 Generate Snapshot</button>';

echo '</form>';

// Info file snapshot

echo html_writer::div(
    '<b>Lokasi Snapshot:</b><br>' .
    '/local/jurnalmengajar/data/beban/',
    'mt-4'
);

// Tombol kembali

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/jurnalmengajar/histori_rekap.php'),
        '⬅ Kembali ke Histori Rekap',
        ['class' => 'btn btn-secondary']
    ),
    'mt-3'
);

echo $OUTPUT->footer();
