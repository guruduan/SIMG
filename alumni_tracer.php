<?php
// Tracer Alumni — local/jurnalmengajar
// Alumni login mengisi/memperbarui tracer tahun berjalan; isian tahun
// sebelumnya tetap tersimpan (unik userid+tahun_isi) dan ditampilkan.
// Tabel dibuat lewat tambah-tabel-alumni-tracer.sql di Debian.
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
jurnalmengajar_log_page_access();

global $DB, $USER, $PAGE, $OUTPUT;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/alumni_tracer.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Tracer Alumni');
$PAGE->set_heading('Tracer Alumni');

$isadmin = has_capability('moodle/site:config', $context);
$alumni = $DB->get_record('local_jurnalmengajar_alumni', ['userid' => $USER->id]);
$tahunisi = (int)date('Y');
$kegiatanopsi = jurnalmengajar_alumni_kegiatan();
$jaluopsi = jurnalmengajar_alumni_jalur();

echo $OUTPUT->header();
echo jurnalmengajar_alumni_nav('alumni_tracer.php');

if (!$alumni && !$isadmin) {
    echo $OUTPUT->notification(
        'Halaman ini khusus alumni SMAN 2 Kandangan. Akun Anda belum ditandai '
        . 'sebagai alumni; bila Anda sudah lulus, silakan hubungi sekolah agar '
        . 'akun Anda ditandai, lalu buka halaman ini lagi.',
        'notifywarning');
    echo $OUTPUT->footer();
    exit;
}
if (!$alumni && $isadmin) {
    echo $OUTPUT->notification(
        'Anda membuka sebagai admin dan akun Anda bukan alumni, jadi formulir '
        . 'isian tidak ditampilkan. Tandai alumni dan lihat rekap di halaman '
        . 'Rekap Tracer Alumni.',
        'notifyinfo');
    echo $OUTPUT->footer();
    exit;
}

$errors = [];
$sukses = false;
$isian = $DB->get_record('local_jurnalmengajar_tracer',
    ['userid' => $USER->id, 'tahun_isi' => $tahunisi]);

if (data_submitted() && optional_param('simpan', 0, PARAM_INT)) {
    require_sesskey();
    $data = new stdClass();
    $data->userid = $USER->id;
    $data->tahun_isi = $tahunisi;
    $data->kegiatan = optional_param('kegiatan', '', PARAM_ALPHA);
    $data->tempat = trim(optional_param('tempat', '', PARAM_TEXT));
    $data->jabatan_prodi = trim(optional_param('jabatan_prodi', '', PARAM_TEXT));
    $data->kota = trim(optional_param('kota', '', PARAM_TEXT));
    $tahunmulai = optional_param('tahun_mulai', 0, PARAM_INT);
    $data->tahun_mulai = $tahunmulai > 0 ? $tahunmulai : null;
    $data->jalur_masuk = optional_param('jalur_masuk', '', PARAM_ALPHA);
    $data->sesuai_minat = optional_param('sesuai_minat', 0, PARAM_INT) ? 1 : 0;
    $data->nowa = trim(optional_param('nowa', '', PARAM_TEXT));
    $data->email = trim(optional_param('email', '', PARAM_TEXT));
    $data->tampil_publik = optional_param('tampil_publik', 0, PARAM_INT) ? 1 : 0;
    $data->catatan = trim(optional_param('catatan', '', PARAM_TEXT));

    if (!isset($kegiatanopsi[$data->kegiatan])) {
        $errors[] = 'Kegiatan saat ini wajib dipilih.';
    }
    if ($data->kegiatan === 'kuliah') {
        if ($data->jalur_masuk !== '' && !isset($jaluopsi[$data->jalur_masuk])) {
            $errors[] = 'Jalur masuk tidak valid.';
        }
    } else {
        $data->jalur_masuk = '';
    }
    foreach (['tempat' => 150, 'jabatan_prodi' => 150, 'kota' => 100,
            'nowa' => 30, 'email' => 100, 'catatan' => 500] as $field => $maks) {
        if (core_text::strlen($data->$field) > $maks) {
            $errors[] = 'Isian ' . $field . ' terlalu panjang (maks ' . $maks . ' karakter).';
        }
    }
    if ($data->tahun_mulai !== null
            && ($data->tahun_mulai < 1990 || $data->tahun_mulai > $tahunisi + 1)) {
        $errors[] = 'Tahun mulai tidak valid.';
    }
    if ($data->email === '') {
        $errors[] = 'Email wajib diisi.';
    } else if (!validate_email($data->email)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($data->nowa === '') {
        $errors[] = 'Nomor WhatsApp wajib diisi.';
    } else if (!preg_match('/^(\+62|62|0)8[0-9\-\s()]{7,}$/', $data->nowa)) {
        $errors[] = 'Nomor WhatsApp tidak valid. Contoh: 081234567890.';
    }

    if (empty($errors)) {
        $now = time();
        if ($isian) {
            $data->id = $isian->id;
            $data->timemodified = $now;
            $DB->update_record('local_jurnalmengajar_tracer', $data);
        } else {
            $data->timecreated = $now;
            $data->timemodified = $now;
            $DB->insert_record('local_jurnalmengajar_tracer', $data);
        }
        $sukses = true;
        $isian = $DB->get_record('local_jurnalmengajar_tracer',
            ['userid' => $USER->id, 'tahun_isi' => $tahunisi]);
    } else {
        // Tampilkan kembali isian yang baru diketik agar tidak hilang.
        $isian = $data;
    }
}

if ($sukses) {
    echo $OUTPUT->notification(
        'Terima kasih, tracer alumni tahun ' . $tahunisi . ' sudah tersimpan. '
        . 'Anda bisa memperbaruinya kapan saja tahun ini.',
        'notifysuccess');
}
foreach ($errors as $error) {
    echo $OUTPUT->notification(s($error), 'notifyproblem');
}

$v = function($field) use ($isian) {
    return $isian && isset($isian->$field) && $isian->$field !== null
        ? s((string)$isian->$field) : '';
};

echo '<div class="card mb-3"><div class="card-body">';
echo '<h3 class="card-title">Halo, ' . s($USER->lastname) . '</h3>';
echo '<p class="mb-0">Alumni tahun lulus ' . (int)$alumni->tahun_lulus
    . ($alumni->kelas_terakhir !== ''
        ? ', kelas terakhir ' . s($alumni->kelas_terakhir) : '')
    . '. Isi kabar terbaru Anda tahun ' . $tahunisi . ' di bawah ini.</p>';
echo '</div></div>';

echo '<form method="post" action="'
    . (new moodle_url('/local/jurnalmengajar/alumni_tracer.php'))->out(false) . '">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="simpan" value="1">';

echo '<div class="form-group"><label for="kegiatan"><strong>Kegiatan saat ini *</strong></label>';
echo '<select class="form-control" id="kegiatan" name="kegiatan" required>';
echo '<option value="">— pilih —</option>';
foreach ($kegiatanopsi as $kode => $label) {
    $sel = $isian && $isian->kegiatan === $kode ? ' selected' : '';
    echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<small class="form-text text-muted">Bekerja: karyawan atau pegawai di '
    . 'tempat orang. Wirausaha: usaha sendiri, misalnya jualan atau membuka '
    . 'jasa sendiri.</small></div>';

$fieldteks = [
    'tempat' => 'Nama kampus / tempat kerja / nama usaha',
    'jabatan_prodi' => 'Program studi / jabatan / bidang usaha',
    'kota' => 'Kota',
    'nowa' => 'Nomor WhatsApp terbaru',
    'email' => 'Email terbaru',
];
foreach ($fieldteks as $field => $label) {
    echo '<div class="form-group"><label for="' . $field . '"><strong>'
        . s($label) . '</strong></label>'
        . '<input type="text" class="form-control" id="' . $field . '" name="'
        . $field . '" value="' . $v($field) . '"></div>';
}

echo '<div class="form-group"><label for="tahun_mulai"><strong>'
    . 'Tahun mulai kuliah / bekerja / usaha</strong></label>'
    . '<input type="number" class="form-control" id="tahun_mulai" name="tahun_mulai" '
    . 'min="1990" max="' . ($tahunisi + 1) . '" value="' . $v('tahun_mulai') . '"></div>';

echo '<div class="form-group"><label for="jalur_masuk"><strong>'
    . 'Jalur masuk kuliah (bila kuliah)</strong></label>';
echo '<select class="form-control" id="jalur_masuk" name="jalur_masuk">';
echo '<option value="">— pilih —</option>';
foreach ($jaluopsi as $kode => $label) {
    $sel = $isian && $isian->jalur_masuk === $kode ? ' selected' : '';
    echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select></div>';

echo '<div class="form-check mb-2"><input type="checkbox" class="form-check-input" '
    . 'id="sesuai_minat" name="sesuai_minat" value="1"'
    . ($isian && !empty($isian->sesuai_minat) ? ' checked' : '')
    . '><label class="form-check-label" for="sesuai_minat">'
    . 'Kegiatan saat ini sesuai minat / jurusan saya</label></div>';

echo '<div class="form-check mb-2"><input type="checkbox" class="form-check-input" '
    . 'id="tampil_publik" name="tampil_publik" value="1"'
    . ($isian && !empty($isian->tampil_publik) ? ' checked' : '')
    . '><label class="form-check-label" for="tampil_publik">'
    . 'Saya bersedia data ditampilkan di Direktori Alumni publik '
    . '(nomor WhatsApp dan email tidak ditampilkan)</label></div>';

echo '<div class="form-group"><label for="catatan"><strong>Catatan</strong></label>'
    . '<textarea class="form-control" id="catatan" name="catatan" rows="3">'
    . $v('catatan') . '</textarea></div>';

echo '<button type="submit" class="btn btn-primary">Simpan Tracer '
    . $tahunisi . '</button>';
echo '</form>';

$riwayat = $DB->get_records_select('local_jurnalmengajar_tracer',
    'userid = ? AND tahun_isi < ?', [$USER->id, $tahunisi], 'tahun_isi DESC');
if ($riwayat) {
    echo '<h3 class="mt-4">Isian tahun sebelumnya</h3>';
    echo '<div class="table-responsive"><table class="table table-sm table-striped">';
    echo '<thead><tr><th>Tahun</th><th>Kegiatan</th><th>Tempat</th>'
        . '<th>Jabatan/Prodi</th><th>Kota</th></tr></thead><tbody>';
    foreach ($riwayat as $r) {
        echo '<tr><td>' . (int)$r->tahun_isi . '</td><td>'
            . s($kegiatanopsi[$r->kegiatan] ?? $r->kegiatan) . '</td><td>'
            . s($r->tempat) . '</td><td>' . s($r->jabatan_prodi) . '</td><td>'
            . s($r->kota) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

echo $OUTPUT->footer();
