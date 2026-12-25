<?php
require('../../config.php');
//require_once($_SERVER['DOCUMENT_ROOT'] . '/config.php');
require_once($CFG->libdir.'/formslib.php');

require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib_notifikasi.php');
require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/jurnalguruwali.php'));
$PAGE->set_title('Jurnal Guru Wali');
$PAGE->set_heading('Jurnal Guru Wali');

global $DB, $USER, $OUTPUT, $PAGE;

// Tangkap parameter edit jika ada
$editid = optional_param('editid', 0, PARAM_INT);

/* ======================= HELPERS ======================= */
function jw_get_murid_options($guruid): array {

    global $DB;

    $sql = "
        SELECT
            u.id,
            u.lastname,
            c.name AS kelas
        FROM {local_jurnalmengajar_guruwali} gw
        JOIN {user} u
             ON u.id = gw.muridid
        LEFT JOIN {cohort_members} cm
             ON cm.userid = u.id
        LEFT JOIN {cohort} c
             ON c.id = cm.cohortid
        WHERE gw.guruid = ?
        ORDER BY
            CASE WHEN c.name IS NULL THEN 1 ELSE 0 END,
            c.name ASC,
            u.lastname ASC
    ";

    $rows = $DB->get_records_sql($sql, [$guruid]);

    $options = [];

    foreach ($rows as $r) {

        $nama = format_nama_siswa($r->lastname);
        $kelas = !empty($r->kelas) ? $r->kelas : 'Belum ada kelas';

        $options[$r->id] = '[' . $kelas . '] ' . $nama;
    }

    return $options;
}

function jw_get_kelas_siswa($userid) {
    global $DB;

    return $DB->get_field_sql("
        SELECT c.name
        FROM {cohort} c
        JOIN {cohort_members} cm ON cm.cohortid = c.id
        WHERE cm.userid = ?
        ORDER BY c.name ASC
        LIMIT 1
    ", [$userid]);
}

/* ======================= FORM ======================= */

class jw_form extends moodleform {
    public function definition() {
        $m = $this->_form;

        // Kirim ID edit lewat form jika sedang mode edit
        $m->addElement('hidden', 'editid', 0);
        $m->setType('editid', PARAM_INT);

        $now = time();
        $m->addElement('static', 'waktu', 'Waktu', tanggal_indo($now));

        // Dapatkan data pilihan murid
        $muridopts = $this->_customdata['murid_options'];

        if (!empty($muridopts)) {
            $m->addElement('html', '<div class="form-group row">');
            $m->addElement('html', '<div class="col-md-3 text-md-right font-weight-bold"><label>Pilih Murid</label></div>');
            $m->addElement('html', '<div class="col-md-9">');
            $m->addElement('html', '<div class="row">');

            // Bagi menjadi 2 kolom seimbang
            $chunks = array_chunk($muridopts, ceil(count($muridopts) / 2), true);
            $no = 1;

            foreach ($chunks as $chunk) {
                $m->addElement('html', '<div class="col-md-6 d-flex flex-column" style="gap: 6px;">');
                foreach ($chunk as $id => $name) {
                    $m->addElement('html', '<div class="custom-control custom-checkbox text-left">');
                    $m->addElement('html', '<input type="checkbox" class="custom-control-input" id="murid_'.$id.'" name="muridids[]" value="'.$id.'">');
                    $m->addElement('html', '<label class="custom-control-label font-weight-normal" for="murid_'.$id.'"><span class="text-muted mr-1">'.$no++.'.</span> '.$name.'</label>');
                    $m->addElement('html', '</div>');
                }
                $m->addElement('html', '</div>'); // Tutup col-md-6
            }

            $m->addElement('html', '</div>'); // Tutup row dalam
            $m->addElement('html', '</div>'); // Tutup col-md-9
            $m->addElement('html', '</div>'); // Tutup form-group row
        } else {
            $m->addElement(
    'static',
    'emptymurid',
    'Pilih Murid',
    '<span class="text-danger">
    Tidak ada data murid binaan.
    Hubungi administrator.
    </span>'
);
        }

// Hapus class CSS manual dan gunakan atribut standar form Moodle
        $m->addElement('text', 'topik', 'Topik/Masalah', ['size' => 80]);
        $m->setType('topik', PARAM_TEXT);
        $m->addRule('topik', 'Topik tidak boleh kosong', 'required', null, 'client');

        $m->addElement('textarea', 'tindaklanjut', 'Tindak Lanjut/Solusi', ['rows' => 3, 'cols' => 80]);
        $m->setType('tindaklanjut', PARAM_TEXT);

        $m->addElement('textarea', 'keterangan', 'Keterangan Tambahan', ['rows' => 3, 'cols' => 80]);
        $m->setType('keterangan', PARAM_TEXT);

        $this->add_action_buttons(true, 'Simpan Data');
    }
}

/* ======================= PROCESS CRUD ======================= */

$murid_options = jw_get_murid_options($USER->id);
$mform = new jw_form(null, ['murid_options' => $murid_options]);

// Set default data jika dalam mode EDIT
if ($editid > 0) {
    $existing = $DB->get_record('local_jurnalguruwali', ['id' => $editid, 'guruid' => $USER->id]);
    if ($existing) {
        $mform->set_data([
            'editid' => $existing->id,
            'topik' => $existing->topik,
            'tindaklanjut' => $existing->tindaklanjut,
            'keterangan' => $existing->keterangan,
        ]);
        // Script inject sederhana untuk otomatis mencentang murid yang sedang diedit
        $PAGE->requires->js_init_code("
            var checkbox = document.getElementById('murid_".$existing->muridid."');
            if(checkbox) checkbox.checked = true;
        ");
    }
}

if ($data = $mform->get_data()) {
    require_sesskey();
    $muridids = optional_param_array('muridids', [], PARAM_INT);

    // Murid yang dicentang wajib murid binaan guru yang login
    // (audit 23 Des 2026); yang bukan binaan dibuang.
    $muridids = array_values(array_intersect($muridids, array_map('intval', array_keys($murid_options))));

    if (empty($muridids)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Pilih minimal satu murid.', 'error');
        $mform->display();
        echo $OUTPUT->footer();
        exit;
    }

    $now = time();

   // Jika bernilai editid > 0, kita perbarui record tunggal saja
if ($data->editid > 0) {

    // Hanya pemilik jurnal yang boleh mengubahnya (audit 23 Des 2026).
    if (!$DB->record_exists('local_jurnalguruwali', ['id' => $data->editid, 'guruid' => $USER->id])) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Jurnal itu bukan milik Anda, tidak bisa diubah.');
    }

    $muridid = reset($muridids); // ambil murid pertama yang dicentang

    $kelas = jw_get_kelas_siswa($muridid);

    $update = new stdClass();
    $update->id = $data->editid;
    $update->userid = $muridid;
    $update->muridid = $muridid;
    $update->kelas = $kelas;
    $update->topik = $data->topik;
    $update->tindaklanjut = $data->tindaklanjut;
    $update->keterangan = $data->keterangan;

    $DB->update_record('local_jurnalguruwali', $update);

    redirect(
        $PAGE->url,
        'Data berhasil diperbarui',
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
} else {

    $notifkelas = [];

    // Mode Insert Baru (Bisa banyak murid sekaligus)
    foreach ($muridids as $muridid) {
            $murid = $DB->get_record('user', ['id' => $muridid], 'lastname');
            $kelas = jw_get_kelas_siswa($muridid);
            
            $record = new stdClass();
            $record->guruid = $USER->id;
            $record->userid = $muridid;
            $record->muridid = $muridid;
            $record->kelas = $kelas;
            $record->topik = $data->topik;
            $record->tindaklanjut = $data->tindaklanjut;
            $record->keterangan = $data->keterangan;
            $record->timecreated = $now;

            $DB->insert_record('local_jurnalguruwali', $record);

            // ===== KIRIM NOTIFIKASI WA =====

if (!isset($notifkelas[$kelas])) {
    $notifkelas[$kelas] = [
        'kelas' => $kelas,
        'murid' => []
    ];
}

$notifkelas[$kelas]['murid'][] = format_nama_siswa($murid->lastname);

} // end foreach

foreach ($notifkelas as $kelasid => $info) {

	    $datawa = [
	    '{waktu}'        => tanggal_indo($now),
	    '{murid}'        => implode(', ', $info['murid']),
	    '{kelas}'        => $info['kelas'],
	    '{topik}'        => $data->topik,
	    '{tindaklanjut}' => $data->tindaklanjut,
	    '{keterangan}'   => $data->keterangan,
	    '{guruwali}'     => $USER->lastname,

	    // dipakai resolver tujuan
	    'kelas'          => $kelasid
	];

	jm_kirim_template_auto(
	    'guruwali',
	    $datawa
	);
}

redirect(
$PAGE->url, 
'Data berhasil disimpan', 
null,
\core\output\notification::NOTIFY_SUCCESS
);
            
} // end else
} // end if get_data
/* ======================= TAMPILAN PAGE ======================= */

echo $OUTPUT->header();
echo jurnalmengajar_guruwali_nav('jurnalguruwali.php');

// CSS khusus halaman ini (tampilan saja, tidak menyentuh fungsi/form/JS)
$jurnal_css = '
.jurnal-hero{background:linear-gradient(135deg,#155e75 0%,#2a9d8f 100%);border-radius:16px;color:#fff;padding:22px 26px;margin-bottom:20px;box-shadow:0 6px 18px rgba(21,94,117,.25);}
.jurnal-hero-title{font-size:1.5rem;font-weight:700;color:#fff;line-height:1.2;}
.jurnal-hero p{margin:6px 0 0;opacity:.92;}
.jurnal-card{border:0;border-radius:16px;box-shadow:0 4px 16px rgba(0,0,0,.08);overflow:hidden;}
.jurnal-card .card-body{padding:26px;}
.jurnal-card-head{background:linear-gradient(135deg,#155e75 0%,#2a9d8f 100%);color:#fff;font-weight:700;border:0;padding:14px 26px;}
.jurnal-card .col-form-label{font-weight:600;}
.jurnal-card .form-control:focus{border-color:#2a9d8f;box-shadow:0 0 0 .2rem rgba(42,157,143,.25);}
.jurnal-card .custom-control{border-radius:10px;padding-top:6px;padding-bottom:6px;}
.jurnal-card .custom-control:hover{background:#f0f7f5;}
.jurnal-card .custom-control-input:checked~.custom-control-label{color:#155e75;font-weight:600;}
.jurnal-section{display:flex;align-items:center;gap:10px;margin:28px 0 14px;}
.jurnal-section h3{margin:0;font-weight:700;}
.jurnal-count{background:#e6f4f1;color:#155e75;border-radius:999px;padding:2px 12px;font-size:.85rem;font-weight:600;}
.jurnal-riwayat{border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.08);}
.jurnal-riwayat thead th{background:#155e75;color:#fff;border:0;font-weight:600;white-space:nowrap;}
.jurnal-riwayat tbody tr:hover{background:#f0f7f5;}
.jurnal-nav .btn{border-radius:999px;padding:8px 20px;}
';
echo html_writer::tag('style', $jurnal_css);

// Banner judul + tanggal hari ini
echo html_writer::start_div('jurnal-hero');
echo html_writer::tag('div', 'Jurnal Guru Wali', ['class' => 'jurnal-hero-title']);
echo html_writer::tag('p', tanggal_indo(time(), 'judul') . ' — Catat pembinaan murid binaanmu hari ini.');
echo html_writer::end_div();

// Tampilkan Form Input/Edit
echo html_writer::start_div('card jurnal-card mb-4');
echo html_writer::div($editid > 0 ? '✏️ Edit Jurnal Guru Wali' : '📝 Input Jurnal Guru Wali', 'card-header jurnal-card-head');
echo html_writer::start_div('card-body');
$mform->display();
echo html_writer::end_div();
echo html_writer::end_div();

// Bagian Tabel Riwayat
$rows = $DB->get_records_sql("
    SELECT j.*, u.lastname
    FROM {local_jurnalguruwali} j
    JOIN {user} u ON u.id=j.muridid
    WHERE j.guruid=?
    ORDER BY j.timecreated DESC
", [$USER->id], 0, 18);

echo html_writer::start_div('jurnal-section');
echo html_writer::tag('h3', '📋 Riwayat Jurnal Terakhir');
echo html_writer::tag('span', count($rows) . ' entri terakhir', ['class' => 'jurnal-count']);
echo html_writer::end_div();

$table = new html_table();
$table->attributes['class'] = 'table table-striped table-hover generaltable mb-0';
$table->head = ['No', 'Waktu', 'Murid', 'Kelas', 'Topik/Masalah', 'Tindak Lanjut/Solusi', 'Keterangan', 'Aksi'];

$no = 1;
foreach ($rows as $r) {
    $editurl = new moodle_url('/local/jurnalmengajar/jurnalguruwali.php', [
        'editid' => $r->id
    ]);

    $aksi = html_writer::link($editurl, '✏️ Edit', ['class' => 'btn btn-sm btn-outline-primary']);
    $jmlfoto = count(glob($CFG->dataroot . '/foto_guruwali/' . $r->id . '_*.jpg') ?: []);
    $aksi .= ' ' . html_writer::link(
        new moodle_url('/local/jurnalmengajar/foto_guruwali.php', ['id' => $r->id]),
        '📷' . ($jmlfoto ? ' ' . $jmlfoto : ''),
        ['class' => 'btn btn-sm btn-outline-secondary']);

    $table->data[] = [
        $no++,
        tanggal_indo($r->timecreated),
        html_writer::tag('strong', s(format_nama_siswa($r->lastname))),
        html_writer::tag('span', s($r->kelas), ['class' => 'badge badge-primary']),
        s($r->topik),
        s($r->tindaklanjut),
        s($r->keterangan),
        $aksi
    ];
}

if (empty($rows)) {
    echo $OUTPUT->notification('📭 Belum ada riwayat jurnal yang diisi.', 'info');
} else {
    echo html_writer::start_div('table-responsive jurnal-riwayat');
    echo html_writer::table($table);
    echo html_writer::end_div();
}

// Tombol Navigasi Bawah (Ekspor dan Kembali)
echo html_writer::start_div('jurnal-nav d-flex justify-content-between align-items-center mt-4');

// Tombol Kembali
echo html_writer::link(
    '#',
    '⬅ Kembali',
    [
        'class' => 'btn btn-outline-secondary',
        'onclick' => 'history.back(); return false;',
        'title' => 'Kembali ke halaman sebelumnya'
    ]
);

// Tombol Ekspor
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => (new moodle_url('/local/jurnalmengajar/exportguruwali_form.php'))->out(false),
    'class'  => 'm-0'
]);
echo html_writer::tag('button', '💾 Ekspor Jurnal per Bulan', [
    'type'  => 'submit',
    'class' => 'btn btn-success font-weight-bold shadow-sm'
], false);
echo html_writer::end_tag('form');

echo html_writer::end_div();

echo $OUTPUT->footer();
