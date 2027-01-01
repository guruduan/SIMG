<?php
// Direktori Alumni publik — local/jurnalmengajar
// Tanpa login. Hanya alumni yang memilih tampil_publik pada isian
// tracer terbarunya. Nomor WhatsApp dan email TIDAK ditampilkan.
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

global $DB, $PAGE, $OUTPUT;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/alumni_direktori.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Direktori Alumni');
$PAGE->set_heading('Direktori Alumni');

$cari = trim(optional_param('cari', '', PARAM_TEXT));
$tahun = optional_param('tahun', 0, PARAM_INT);
$kegiatan = optional_param('kegiatan', '', PARAM_ALPHA);
$kegiatanopsi = jurnalmengajar_alumni_kegiatan();
if ($kegiatan !== '' && !isset($kegiatanopsi[$kegiatan])) {
    $kegiatan = '';
}

// Isian tracer terbaru per alumni yang bersedia tampil publik.
$sql = "SELECT t.id, t.userid, t.tahun_isi, t.kegiatan, t.tempat,
               t.jabatan_prodi, t.kota, a.tahun_lulus, u.lastname
          FROM {local_jurnalmengajar_tracer} t
          JOIN {local_jurnalmengajar_alumni} a ON a.userid = t.userid
          JOIN {user} u ON u.id = t.userid AND u.deleted = 0
         WHERE t.tampil_publik = 1
           AND t.tahun_isi = (SELECT MAX(t2.tahun_isi)
                                 FROM {local_jurnalmengajar_tracer} t2
                                WHERE t2.userid = t.userid)";
$params = [];
if ($tahun > 0) {
    $sql .= ' AND a.tahun_lulus = ?';
    $params[] = $tahun;
}
if ($kegiatan !== '') {
    $sql .= ' AND t.kegiatan = ?';
    $params[] = $kegiatan;
}
if ($cari !== '') {
    $like = '%' . $DB->sql_like_escape($cari) . '%';
    $sql .= ' AND (' . $DB->sql_like('u.lastname', '?', false)
        . ' OR ' . $DB->sql_like('t.tempat', '?', false) . ')';
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY a.tahun_lulus DESC, u.lastname ASC';
$rows = $DB->get_records_sql($sql, $params);

$tahunlist = $DB->get_fieldset_sql(
    'SELECT DISTINCT tahun_lulus FROM {local_jurnalmengajar_alumni}
      ORDER BY tahun_lulus DESC');

echo $OUTPUT->header();
echo jurnalmengajar_alumni_nav('alumni_direktori.php');

echo '<p>Alumni SMAN 2 Kandangan yang bersedia kabar terbarunya ditampilkan.</p>';

// Card persentase kegiatan dari seluruh alumni yang mengisi tracer.
$statsql = "SELECT t.kegiatan, COUNT(*) AS jumlah
              FROM {local_jurnalmengajar_tracer} t
              JOIN {local_jurnalmengajar_alumni} a ON a.userid = t.userid
             WHERE t.tahun_isi = (SELECT MAX(t2.tahun_isi)
                                     FROM {local_jurnalmengajar_tracer} t2
                                    WHERE t2.userid = t.userid)
          GROUP BY t.kegiatan";
$stat = $DB->get_records_sql($statsql);
$totalisi = 0;
foreach ($stat as $r) {
    $totalisi += (int)$r->jumlah;
}
if ($totalisi > 0) {
    echo '<div class="row mb-2">';
    foreach ($kegiatanopsi as $kode => $label) {
        $jumlah = isset($stat[$kode]) ? (int)$stat[$kode]->jumlah : 0;
        $persen = round($jumlah * 100 / $totalisi, 1);
        echo '<div class="col-md-3 col-6 mb-3"><div class="card h-100 text-center">'
            . '<div class="card-body"><div style="font-size:2rem;font-weight:bold">'
            . $persen . '%</div><div>' . s($label) . '</div>'
            . '</div></div></div>';
    }
    echo '</div>';
}

echo '<form method="get" class="form-inline mb-3" action="'
    . (new moodle_url('/local/jurnalmengajar/alumni_direktori.php'))->out(false) . '">';
echo '<input type="text" class="form-control mr-2 mb-2" name="cari" '
    . 'placeholder="Cari nama atau tempat" value="' . s($cari) . '">';
echo '<select class="form-control mr-2 mb-2" name="tahun">'
    . '<option value="0">Semua tahun lulus</option>';
foreach ($tahunlist as $t) {
    echo '<option value="' . (int)$t . '"' . ($tahun === (int)$t ? ' selected' : '')
        . '>' . (int)$t . '</option>';
}
echo '</select>';
echo '<select class="form-control mr-2 mb-2" name="kegiatan">'
    . '<option value="">Semua kegiatan</option>';
foreach ($kegiatanopsi as $kode => $label) {
    echo '<option value="' . s($kode) . '"' . ($kegiatan === $kode ? ' selected' : '')
        . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary mb-2">Tampilkan</button>';
echo '</form>';

if (!$rows) {
    echo $OUTPUT->notification(
        'Belum ada alumni yang tampil dengan pilihan ini.', 'notifyinfo');
} else {
    echo '<div class="row">';
    foreach ($rows as $r) {
        echo '<div class="col-md-4 mb-3"><div class="card h-100"><div class="card-body">';
        echo '<h5 class="card-title mb-1">' . s($r->lastname) . '</h5>';
        echo '<p class="text-muted mb-2">Lulus ' . (int)$r->tahun_lulus . '</p>';
        echo '<p class="mb-1"><strong>'
            . s($kegiatanopsi[$r->kegiatan] ?? $r->kegiatan) . '</strong></p>';
        if ($r->tempat !== '') {
            echo '<p class="mb-1">' . s($r->tempat) . '</p>';
        }
        if ($r->jabatan_prodi !== '') {
            echo '<p class="mb-1">' . s($r->jabatan_prodi) . '</p>';
        }
        if ($r->kota !== '') {
            echo '<p class="mb-0">' . s($r->kota) . '</p>';
        }
        echo '</div></div></div>';
    }
    echo '</div>';
}

echo $OUTPUT->footer();
