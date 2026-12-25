<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');
require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/riwayat_layananbk.php'));
$PAGE->set_title('Riwayat Layanan BK');
$PAGE->set_heading('Riwayat Layanan BK');

echo $OUTPUT->header();
echo jurnalmengajar_bk_nav('riwayat_layananbk.php');
echo $OUTPUT->heading('Riwayat Layanan BK');

// ================= DATA =================
global $DB;

$records = $DB->get_records('local_jurnallayananbk', null, 'timecreated DESC');

if ($records) {

    $table = new html_table();
    $table->head = ['No','Waktu','Kelas','Jenis','Topik','Peserta','Guru BK','Aksi'];

    $no = 1;

    foreach ($records as $r) {

        $kelas = get_nama_kelas($r->kelas);
        $waktu = tanggal_indo($r->timecreated);

        $peserta = json_decode($r->peserta, true);
        $peserta_str = is_array($peserta) ? implode(', ', $peserta) : '-';

        $guru = ($DB->get_field('user','lastname',['id'=>$r->userid]) ?: '-');

        // tombol hapus
        $deleteurl = new moodle_url('/local/jurnalmengajar/delete_layananbk.php', [
            'id' => $r->id,
            'sesskey' => sesskey()
        ]);

        $hapus = html_writer::link(
            $deleteurl,
            '🗑 Hapus',
            [
                'class' => 'btn btn-danger btn-sm',
                'onclick' => "return confirm('Yakin ingin menghapus data ini?')"
            ]
        );

        $jmlfoto = count(glob($CFG->dataroot . '/foto_layananbk/' . $r->id . '_*.jpg') ?: []);
        $fotobtn = html_writer::link(new moodle_url('/local/jurnalmengajar/foto_layananbk.php', ['id' => $r->id]),
            '📷' . ($jmlfoto ? ' ' . $jmlfoto : ''), ['class' => 'btn btn-sm btn-outline-secondary']);
        $table->data[] = [
            $no++,
            $waktu,
            s($kelas),
            s($r->jenislayanan),
            s($r->topik),
            s(shorten_text($peserta_str, 40)),
            s($guru),
            $fotobtn . ' ' . $hapus
        ];
    }

    echo html_writer::table($table);

} else {
    echo $OUTPUT->notification('Belum ada data.', 'notifymessage');
}

echo $OUTPUT->footer();
