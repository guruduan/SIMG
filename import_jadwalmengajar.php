<?php
require('../../config.php');
//require_once($_SERVER['DOCUMENT_ROOT'] . '/config.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url('/local/jurnalmengajar/import_jadwalmengajar.php');
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Import Jadwal Mengajar');
$PAGE->set_heading('Import Jadwal Mengajar');

echo $OUTPUT->header();

echo html_writer::link(
    new moodle_url('/local/jurnalmengajar/download_format_acuan.php'),
    'Download Format CSV',
    [
        'class' => 'btn btn-secondary',
        'style' => 'margin-bottom:10px;'
    ]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['csvfile']['tmp_name'])) {
    require_sesskey();

    global $DB;

    $file = $_FILES['csvfile']['tmp_name'];

    if (($handle = fopen($file, 'r')) !== false) {

        // Hapus seluruh jadwal lama
        $DB->delete_records('local_jurnalmengajar_jadwal');

        // Lewati header
        fgetcsv($handle, 1000, ',');

        // Kolom mapel hanya diisi bila sudah ada di database.
        $dbman = $DB->get_manager();
        $adamapel = $dbman->field_exists(
            new xmldb_table('local_jurnalmengajar_jadwal'),
            new xmldb_field('mapel')
        );

        while (($data = fgetcsv($handle, 1000, ',')) !== false) {

            if (count($data) < 5) {
                continue;
            }

            // Bersihkan BOM UTF-8 jika ada
            $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]);

            // Trim semua kolom
            $data = array_map('trim', $data);

            $hari    = $data[0];
            $userid  = $data[1];
            $kelas   = $data[3];
            $jamlist = $data[4];
            // Kolom mapel opsional (kolom ke-6), untuk ekspor PDF jadwal.
            $mapel   = $data[5] ?? '';

            // Lewati baris yang tidak lengkap
            if (
                $hari === '' ||
                $userid === '' ||
                $kelas === '' ||
                $jamlist === ''
            ) {
                continue;
            }

            $jamarray = explode(',', $jamlist);

            foreach ($jamarray as $jam) {

                $jam = (int) trim($jam);

                if ($jam <= 0) {
                    continue;
                }

                $record = new stdClass();
                $record->userid      = (int)$userid;
                $record->hari        = $hari;
                $record->kelas       = $kelas;
                $record->jamke       = $jam;
                // Hanya isi mapel bila kolomnya sudah ada di database.
                if ($adamapel) {
                    $record->mapel = $mapel;
                }
                $record->timecreated = time();

                $DB->insert_record(
                    'local_jurnalmengajar_jadwal',
                    $record
                );
            }
        }

        fclose($handle);

        echo $OUTPUT->notification(
            'Import jadwal berhasil',
            'notifysuccess'
        );
    }
}

echo '<h3>Upload File Jadwal Mengajar (jadwalmengajar.csv)</h3>';

echo '<form method="post" enctype="multipart/form-data">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="file" name="csvfile" accept=".csv" required>';
echo '<br><br>';
echo '<input type="submit" value="Upload CSV" class="btn btn-primary">';
echo '</form>';

echo '<br>';
echo '<b>Format CSV:</b>';

echo '<pre>
hari,userid,lastname,kelas,jamke,mapel
Senin,11,"Ahmad Budi, S.Pd",XI-E,"7,8,9",Kimia
Selasa,11,"Ahmad Budi, S.Pd",XI-G,"10,11",Kimia
Rabu,11,"Ahmad Budi, S.Pd",X-B,"6,7,8",Prakarya dan Kewirausahaan

*kelas sesuai nama kelas
*kolom mapel boleh dikosongkan, tetapi ekspor PDF jadwal jadi tanpa nama mapel
</pre>';

echo $OUTPUT->footer();
