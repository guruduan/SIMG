<?php
// Ranking Kelas Wali Kelas — local/jurnalmengajar
// Wali kelas memeriksa ranking kelasnya sendiri: No, Nama Murid, NIS,
// Jumlah Nilai, dan Rank, dari data leger yang sudah diupload
// (admin lewat diagnostik ranking_kelas.php, atau wali kelas lewat
// catatan_walikelas.php).
//
// Pasang di: /var/www/html/moodle/local/jurnalmengajar/ranking_walikelas.php
// Buka di: https://sim.sman2kandangan.sch.id/local/jurnalmengajar/ranking_walikelas.php
//
// Akses hanya wali kelas sesuai mapping, sama seperti
// catatan_walikelas.php — admin tidak dikecualikan. Wali kelas hanya
// melihat kelasnya sendiri.
//
// Data dibaca dari <dataroot>/ranking_kelas/ranking-<kelas>.csv
// (Nama;NIS;Kelas;Jumlah;Rata-rata;Peringkat;Total Kelas;Keterangan).

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');

require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:view', $context);

global $DB, $USER, $PAGE, $OUTPUT;

// Hanya wali kelas sesuai mapping — admin tidak dikecualikan.
$my_cohortid = (int)jurnalmengajar_get_kelas_wali($USER->id);
if (!$my_cohortid) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Halaman ini hanya bisa dibuka oleh wali kelas yang terdaftar pada mapping wali kelas.');
}
$cohort = $DB->get_record('cohort', ['id' => $my_cohortid], 'id,name');
if (!$cohort) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Kelas tidak ditemukan.');
}
$namakelas = $cohort->name;

// ---------- Baca data ranking kelas ini ----------
$file = $CFG->dataroot . '/ranking_kelas/ranking-' . strtolower($namakelas) . '.csv';
$data = [];
$waktuunggah = 0;
if (is_readable($file) && ($fh = fopen($file, 'r')) !== false) {
    $waktuunggah = (int)filemtime($file);
    while (($row = fgetcsv($fh, 0, ';')) !== false) {
        if (count($row) < 6 || !is_numeric(trim((string)$row[5]))) {
            continue; // Baris judul / tidak lengkap.
        }
        $data[] = [
            'nama' => trim((string)$row[0]),
            'nis' => trim((string)$row[1]),
            'jumlah' => trim((string)$row[3]),
            'rata' => trim((string)($row[4] ?? '')),
            'rank' => (int)$row[5],
        ];
    }
    fclose($fh);
    usort($data, function($a, $b) {
        return [$a['rank'], $a['nama']] <=> [$b['rank'], $b['nama']];
    });
}

// ---------- Tampilan ----------
$judul = 'Ranking Kelas ' . $namakelas;
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/ranking_walikelas.php'));
$PAGE->set_title($judul);
$PAGE->set_heading($judul);

echo $OUTPUT->header();
echo jurnalmengajar_walikelas_nav('ranking_walikelas.php');
echo html_writer::tag('h3', $judul);
if ($waktuunggah) {
    echo html_writer::tag('p', 'Data leger terakhir diunggah: '
        . date('d-m-Y H:i:s', $waktuunggah) . ' WITA. Jumlah murid: '
        . count($data) . '.');
}

if (!$data) {
    echo html_writer::tag('p', 'Data ranking kelas ' . $namakelas
        . ' belum tersedia. Leger kelas ini belum diupload.');
} else {
    $table = new html_table();
    $table->head = ['No', 'Nama Murid', 'NIS', 'Jumlah Nilai', 'Rata-rata', 'Rank'];
    $table->align = ['center', 'left', 'center', 'center', 'center', 'center'];
    $no = 0;
    foreach ($data as $d) {
        $no++;
        $table->data[] = [
            $no,
            s($d['nama']),
            s($d['nis']),
            s($d['jumlah']),
            s($d['rata']),
            $d['rank'],
        ];
    }
    echo html_writer::table($table);
}

echo html_writer::tag('h4', 'Aturan Rank');
echo html_writer::tag('p', 'Peringkat kelas ditentukan dari jumlah nilai tertinggi. '
    . 'Apabila jumlah nilainya sama, peringkat ditentukan berdasarkan jumlah nilai '
    . 'dari tiga mata pelajaran, yaitu Pendidikan Agama dan Budi Pekerti, '
    . 'Pendidikan Pancasila (PP), dan Bahasa Indonesia (BI). Murid dengan jumlah '
    . 'nilai tertinggi memperoleh peringkat tertinggi. Apabila jumlah nilai '
    . 'ketiganya sama, maka peringkat dinyatakan sama. Khusus murid beragama '
    . 'Kristen, nilai pembanding menggunakan mata pelajaran Pendidikan Agama '
    . 'Kristen dan Budi Pekerti.');

echo $OUTPUT->footer();
