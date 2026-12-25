<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);

$id = required_param('id', PARAM_INT);
$n = optional_param('n', 0, PARAM_INT);
$jurnal = $DB->get_record('local_jurnalwalikelas', ['id' => $id], '*', MUST_EXIST);
if ((int)$jurnal->userid !== (int)$USER->id
        && !has_capability('moodle/site:config', $context)) {
    $PAGE->set_context($context);
    $PAGE->set_url(new moodle_url('/local/jurnalmengajar/foto_walikelas.php', ['id' => $id]));
    $PAGE->set_title('Foto Bukti');
    $PAGE->set_heading('Foto Bukti');
    echo $OUTPUT->header();
    echo html_writer::div('🔒 Foto bukti hanya untuk wali kelas pemilik jurnal.', 'alert alert-warning');
    echo html_writer::link(new moodle_url('/my/'), '⬅ Kembali ke Dashboard',
        ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

// Unggah foto bukti lewat halaman ini, formulir multipart tersendiri.
$pesan = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && optional_param('action', '', PARAM_TEXT) === 'hapus') {
    require_sesskey();
    $fotodir = $CFG->dataroot . '/foto_walikelas';
    $fotos = glob($fotodir . '/' . $id . '_*.jpg') ?: [];
    sort($fotos);
    $hapusn = required_param('hapusn', PARAM_INT);
    if (isset($fotos[$hapusn - 1])) {
        unlink($fotos[$hapusn - 1]);
        $pesan = 'Foto ' . $hapusn . ' dihapus.';
        // Rapikan nomor berkas yang tersisa.
        $sisa = glob($fotodir . '/' . $id . '_*.jpg') ?: [];
        sort($sisa);
        foreach ($sisa as $i => $f) {
            $baru = $fotodir . '/' . $id . '_' . ($i + 1) . '.jpg';
            if ($f !== $baru) {
                rename($f, $baru);
            }
        }
    }
} else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $fotodir = $CFG->dataroot . '/foto_walikelas';
    if (!is_dir($fotodir)) {
        mkdir($fotodir, 0770, true);
    }
    $n = count(glob($fotodir . '/' . $id . '_*.jpg') ?: []);
    $tersimpan = 0;
    foreach ((array)($_FILES['foto_bukti']['tmp_name'] ?? []) as $tmp) {
        if ($n >= 3 || empty($tmp) || !is_uploaded_file($tmp)) {
            continue;
        }
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            continue;
        }
        $img = $info[2] === IMAGETYPE_JPEG
            ? @imagecreatefromjpeg($tmp) : @imagecreatefrompng($tmp);
        if (!$img) {
            continue;
        }
        if ($info[0] > 1280) {
            $img = imagescale($img, 1280);
        }
        $n++;
        $tersimpan++;
        imagejpeg($img, $fotodir . '/' . $id . '_' . $n . '.jpg', 80);
        imagedestroy($img);
    }
    $pesan = $tersimpan
        ? $tersimpan . ' foto berhasil disimpan.'
        : 'Tidak ada foto yang tersimpan. Periksa berkasnya JPG/PNG dan belum mencapai 3 foto.';
}

$fotos = glob($CFG->dataroot . '/foto_walikelas/' . $id . '_*.jpg') ?: [];
sort($fotos);

if ($n >= 1 && isset($fotos[$n - 1])) {
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($fotos[$n - 1]));
    readfile($fotos[$n - 1]);
    exit;
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/foto_walikelas.php', ['id' => $id]));
$PAGE->set_title('Foto Bukti Jurnal Wali Kelas');
$PAGE->set_heading('Foto Bukti Jurnal Wali Kelas');
echo $OUTPUT->header();
$muridnama = !empty($jurnal->muridid)
    ? ($DB->get_field('user', 'lastname', ['id' => $jurnal->muridid]) ?: '-') : '-';
$isi = $jurnal->jenis === 'pembinaan' ? $jurnal->topik : $jurnal->uraian;
echo html_writer::tag('p', s(tanggal_indo($jurnal->timecreated)) . ' · '
    . s(get_nama_kelas((int)$jurnal->kelas)) . ' · ' . s(format_nama_siswa($muridnama))
    . ' · ' . s($isi));
if ($pesan !== '') {
    echo html_writer::div(s($pesan), 'alert alert-success');
}
echo '<form method="post" enctype="multipart/form-data" class="mb-3">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '" />';
echo '<input type="file" name="foto_bukti[]" accept="image/jpeg,image/png" multiple /> ';
echo '<button type="submit" class="btn btn-primary btn-sm">Unggah Foto</button>';
echo '<div class="small text-muted">Maksimal total 3 foto JPG/PNG per jurnal, dikompres otomatis. '
    . 'Sudah ada ' . count($fotos) . ' foto.</div></form>';
if (!$fotos) {
    echo html_writer::div('Tidak ada foto bukti.', 'alert alert-info');
}
foreach ($fotos as $i => $f) {
    $url = new moodle_url('/local/jurnalmengajar/foto_walikelas.php', ['id' => $id, 'n' => $i + 1]);
    echo html_writer::empty_tag('img', ['src' => $url, 'style' => 'max-width:100%;margin-bottom:6px;']);
    echo '<form method="post" style="margin-bottom:16px;" '
        . 'onsubmit="return confirm(\'Hapus foto ini?\');">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '" />';
    echo '<input type="hidden" name="action" value="hapus" />';
    echo '<input type="hidden" name="hapusn" value="' . ($i + 1) . '" />';
    echo '<button type="submit" class="btn btn-danger btn-sm">🗑️ Hapus Foto ' . ($i + 1) . '</button></form>';
}
echo $OUTPUT->footer();
