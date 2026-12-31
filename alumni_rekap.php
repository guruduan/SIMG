<?php
// Rekap Tracer Alumni — local/jurnalmengajar.
// Admin dan pemegang capability bukuinduk (Pegawai TU) boleh melihat
// rekap dan ekspor XLSX; penandaan/pembatalan alumni hanya admin.
// Tandai alumni dari tiga sumber calon: awalan kelas terakhir di
// lastname, username khas lulusan lama cbt-<angka>, atau cohort
// lulusan yang baru lulus. Rekap per tahun lulus, daftar filter,
// ekspor XLSX termasuk yang belum mengisi.
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $DB, $USER, $PAGE, $OUTPUT, $CFG;

$context = context_system::instance();
$isadmin = has_capability('moodle/site:config', $context);
if (!jurnalmengajar_boleh_buku_induk()) {
    throw new required_capability_exception($context,
        'local/jurnalmengajar:bukuinduk', 'nopermissions', '');
}
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/alumni_rekap.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Rekap Tracer Alumni');
$PAGE->set_heading('Rekap Tracer Alumni');

$kegiatanopsi = jurnalmengajar_alumni_kegiatan();
$jaluopsi = jurnalmengajar_alumni_jalur();
$tahunini = (int)date('Y');
$tahunisi = optional_param('tahun_isi', $tahunini, PARAM_INT);
if ($tahunisi < 2000 || $tahunisi > $tahunini + 1) {
    $tahunisi = $tahunini;
}
$tahunlulus = optional_param('tahun_lulus', 0, PARAM_INT);
$kegiatan = optional_param('kegiatan', '', PARAM_ALPHA);
if ($kegiatan !== '' && !isset($kegiatanopsi[$kegiatan])) {
    $kegiatan = '';
}
$status = optional_param('status', '', PARAM_ALPHA);
if (!in_array($status, ['', 'sudah', 'belum'], true)) {
    $status = '';
}
$cari = trim(optional_param('cari', '', PARAM_TEXT));
$calonkelas = optional_param('calon_kelas', '', PARAM_TEXT);
if ($calonkelas !== '' && !preg_match('/^XII-[A-Z]$/', $calonkelas)) {
    $calonkelas = '';
}
$caloncari = trim(optional_param('calon_cari', '', PARAM_TEXT));
$calonsumber = optional_param('calon_sumber', 'nama', PARAM_ALPHA);
if (!in_array($calonsumber, ['nama', 'cbt', 'cohort'], true)) {
    $calonsumber = 'nama';
}

// ---------- Tandai / batalkan alumni ----------
// Lulusan lama tidak lagi masuk cohort, akunnya masih ada dengan
// lastname berawalan kelas terakhir, mis. "XII-C Nama Murid", dan/atau
// username khas cbt-<angka>, mis. cbt-100 dan cbt-007. Angkatan yang
// baru lulus bisa juga ditandai dari cohort kelas terakhirnya.
if (data_submitted() && optional_param('tandai_nama', 0, PARAM_INT)) {
    // Penandaan alumni hanya admin, TU hanya melihat rekap.
    require_capability('moodle/site:config', $context);
    require_sesskey();
    $tahun = required_param('tahun_lulus_tandai_nama', PARAM_INT);
    if ($tahun < 2000 || $tahun > $tahunini + 1) {
        throw new moodle_exception('generalexceptionmessage', 'error', '',
            'Tahun lulus tidak valid.');
    }
    $sumber = optional_param('calon_sumber', 'nama', PARAM_ALPHA);
    if (!in_array($sumber, ['nama', 'cbt', 'cohort'], true)) {
        $sumber = 'nama';
    }
    $userids = optional_param_array('userids', [], PARAM_INT);
    $now = time();
    $baru = 0;
    foreach (array_unique($userids) as $userid) {
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, lastname, username');
        if (!$user) {
            continue;
        }
        // Kelas terakhir dari awalan lastname bila ada, selain itu kosong
        // (khusus sumber username cbt- yang namanya tanpa awalan XII-).
        $kelasterakhir = '';
        if (preg_match('/^(XII-[A-Z])\s+\S/', $user->lastname, $m)) {
            $kelasterakhir = $m[1];
        }
        // Validasi ulang sesuai sumber calon yang dipilih admin, supaya
        // kiriman yang diubah manual tidak menandai user sembarangan.
        if ($sumber === 'nama' && $kelasterakhir === '') {
            continue;
        }
        if ($sumber === 'cbt'
                && !preg_match('/^cbt-[0-9]+$/', $user->username)) {
            continue;
        }
        if ($sumber === 'cohort') {
            $cohortname = $DB->get_field_sql(
                "SELECT c.name FROM {cohort} c
                   JOIN {cohort_members} cm ON cm.cohortid = c.id
                  WHERE cm.userid = ? AND c.name LIKE 'XII-%'
               ORDER BY c.name ASC", [$userid], IGNORE_MULTIPLE);
            if (!$cohortname) {
                continue;
            }
            $kelasterakhir = $cohortname;
        }
        if ($DB->record_exists('local_jurnalmengajar_alumni',
                ['userid' => $userid])) {
            continue;
        }
        $DB->insert_record('local_jurnalmengajar_alumni', (object)[
            'userid' => $userid,
            'tahun_lulus' => $tahun,
            'kelas_terakhir' => $kelasterakhir,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $baru++;
    }
    redirect(new moodle_url('/local/jurnalmengajar/alumni_rekap.php', [
        'tahun_lulus' => $tahun, 'tahun_isi' => $tahunisi,
        'calon_kelas' => $calonkelas, 'calon_cari' => $caloncari,
        'calon_sumber' => $sumber,
    ]), $baru . ' lulusan ditandai alumni tahun lulus ' . $tahun . '.',
        null, \core\output\notification::NOTIFY_SUCCESS);
}
if (data_submitted() && optional_param('batal', 0, PARAM_INT)) {
    // Pembatalan penanda alumni juga hanya admin.
    require_capability('moodle/site:config', $context);
    require_sesskey();
    $userid = required_param('userid', PARAM_INT);
    // Isian tracer ikut dihapus agar tidak ada data yatim.
    $DB->delete_records('local_jurnalmengajar_tracer', ['userid' => $userid]);
    $DB->delete_records('local_jurnalmengajar_alumni', ['userid' => $userid]);
    redirect(new moodle_url('/local/jurnalmengajar/alumni_rekap.php',
        ['tahun_lulus' => $tahunlulus, 'tahun_isi' => $tahunisi]),
        'Penanda alumni dibatalkan.', null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// ---------- Data daftar + ekspor ----------
$sql = "SELECT a.id AS alumniid, a.userid, a.tahun_lulus, a.kelas_terakhir,
               u.lastname, u.username,
               t.kegiatan, t.tempat, t.jabatan_prodi, t.kota, t.tahun_mulai,
               t.jalur_masuk, t.sesuai_minat, t.nowa, t.email,
               t.tampil_publik, t.catatan, t.timemodified
          FROM {local_jurnalmengajar_alumni} a
          JOIN {user} u ON u.id = a.userid AND u.deleted = 0
     LEFT JOIN {local_jurnalmengajar_tracer} t
            ON t.userid = a.userid AND t.tahun_isi = ?";
$params = [$tahunisi];
if ($tahunlulus > 0) {
    $sql .= ' WHERE a.tahun_lulus = ?';
    $params[] = $tahunlulus;
}
$sql .= ' ORDER BY a.tahun_lulus DESC, a.kelas_terakhir ASC, u.lastname ASC';
$semua = $DB->get_records_sql($sql, $params);

$daftar = [];
foreach ($semua as $r) {
    $sudah = !empty($r->kegiatan);
    if ($status === 'sudah' && !$sudah) {
        continue;
    }
    if ($status === 'belum' && $sudah) {
        continue;
    }
    if ($kegiatan !== '' && $r->kegiatan !== $kegiatan) {
        continue;
    }
    if ($cari !== '' && stripos($r->lastname, $cari) === false
            && stripos((string)$r->tempat, $cari) === false) {
        continue;
    }
    $daftar[] = $r;
}

// ---------- Ekspor XLSX ----------
if (optional_param('export', '', PARAM_ALPHA) === 'xlsx') {
    require_sesskey();
    require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Tracer Alumni');
    $header = ['No', 'Nama', 'Username', 'Tahun Lulus', 'Kelas Terakhir',
        'Status Isian ' . $tahunisi, 'Kegiatan', 'Tempat', 'Jabatan/Prodi',
        'Kota', 'Tahun Mulai', 'Jalur Masuk', 'Sesuai Minat', 'No WhatsApp',
        'Email', 'Tampil Publik', 'Catatan', 'Terakhir Diperbarui'];
    $sheet->fromArray($header, null, 'A1');
    $baris = 2;
    $no = 1;
    foreach ($daftar as $r) {
        $sudah = !empty($r->kegiatan);
        $sheet->fromArray([
            $no++,
            $r->lastname,
            $r->username,
            (int)$r->tahun_lulus,
            $r->kelas_terakhir,
            $sudah ? 'Sudah mengisi' : 'Belum mengisi',
            $sudah ? ($kegiatanopsi[$r->kegiatan] ?? $r->kegiatan) : '',
            $r->tempat ?? '',
            $r->jabatan_prodi ?? '',
            $r->kota ?? '',
            $r->tahun_mulai ? (int)$r->tahun_mulai : '',
            $r->jalur_masuk ? ($jaluopsi[$r->jalur_masuk] ?? $r->jalur_masuk) : '',
            $sudah ? ($r->sesuai_minat ? 'Ya' : 'Tidak') : '',
            $r->nowa ?? '',
            $r->email ?? '',
            $sudah ? ($r->tampil_publik ? 'Ya' : 'Tidak') : '',
            $r->catatan ?? '',
            $r->timemodified ? userdate($r->timemodified, '%d %B %Y %H:%M') : '',
        ], null, 'A' . $baris++);
    }
    foreach (range('A', 'R') as $kolom) {
        $sheet->getColumnDimension($kolom)->setAutoSize(true);
    }
    jurnalmengajar_netralkan_formula($spreadsheet);
    $filename = 'tracer-alumni-' . $tahunisi . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

echo $OUTPUT->header();
echo jurnalmengajar_alumni_nav('alumni_rekap.php');

if ($isadmin) {
// ---------- Form tandai alumni ----------
// Calon alumni dari sumber yang dipilih admin: nama kelas terakhir,
// username cbt-<angka>, atau cohort lulusan.
$prefixlist = [];
foreach ($DB->get_fieldset_sql(
        "SELECT lastname FROM {user}
          WHERE deleted = 0 AND lastname LIKE 'XII-%'") as $ln) {
    if (preg_match('/^(XII-[A-Z])\s+\S/', $ln, $m)) {
        $prefixlist[$m[1]] = true;
    }
}
if ($calonsumber === 'cohort') {
    foreach ($DB->get_fieldset_sql(
            "SELECT name FROM {cohort} WHERE name LIKE 'XII-%'") as $cn) {
        if (preg_match('/^XII-[A-Z]$/', $cn)) {
            $prefixlist[$cn] = true;
        }
    }
}
$prefixlist = array_keys($prefixlist);
sort($prefixlist);

if ($calonsumber === 'cbt') {
    $calonsql = "SELECT u.id AS userid, u.lastname, u.username,
                        '' AS cohortname,
                        a.id AS alumniid, a.tahun_lulus AS alumnitahun
                   FROM {user} u
              LEFT JOIN {local_jurnalmengajar_alumni} a ON a.userid = u.id
                  WHERE u.deleted = 0 AND u.username LIKE 'cbt-%'
               ORDER BY u.username ASC";
    $calon = $DB->get_records_sql($calonsql);
} else if ($calonsumber === 'cohort') {
    $calonsql = "SELECT u.id AS userid, u.lastname, u.username,
                        c.name AS cohortname,
                        a.id AS alumniid, a.tahun_lulus AS alumnitahun
                   FROM {cohort} c
                   JOIN {cohort_members} cm ON cm.cohortid = c.id
                   JOIN {user} u ON u.id = cm.userid AND u.deleted = 0
              LEFT JOIN {local_jurnalmengajar_alumni} a ON a.userid = u.id
                  WHERE c.name LIKE ?
               ORDER BY c.name ASC, u.lastname ASC";
    $calon = $DB->get_records_sql($calonsql,
        [$calonkelas !== '' ? $calonkelas : 'XII-%']);
} else {
    $calonsql = "SELECT u.id AS userid, u.lastname, u.username,
                        '' AS cohortname,
                        a.id AS alumniid, a.tahun_lulus AS alumnitahun
                   FROM {user} u
              LEFT JOIN {local_jurnalmengajar_alumni} a ON a.userid = u.id
                  WHERE u.deleted = 0 AND u.lastname LIKE ?
               ORDER BY u.lastname ASC";
    $calon = $DB->get_records_sql($calonsql,
        [$calonkelas !== '' ? $calonkelas . ' %' : 'XII-%']);
}
$calontampil = [];
foreach ($calon as $r) {
    // Kelas terakhir dari awalan lastname bila ada; sumber cohort memakai
    // nama cohort-nya, sumber username cbt- boleh kosong.
    $r->kelasterakhir = '';
    if (preg_match('/^(XII-[A-Z])\s+\S/', $r->lastname, $m)) {
        $r->kelasterakhir = $m[1];
    }
    if ($calonsumber === 'nama' && $r->kelasterakhir === '') {
        continue;
    }
    if ($calonsumber === 'cbt'
            && !preg_match('/^cbt-[0-9]+$/', $r->username)) {
        continue;
    }
    if ($calonsumber === 'cohort') {
        if (!preg_match('/^XII-[A-Z]$/', (string)$r->cohortname)) {
            continue;
        }
        $r->kelasterakhir = $r->cohortname;
        if ($calonkelas !== '' && $r->kelasterakhir !== $calonkelas) {
            continue;
        }
    }
    if ($calonsumber === 'cbt' && $calonkelas !== ''
            && $r->kelasterakhir !== $calonkelas) {
        continue;
    }
    if ($caloncari !== '' && stripos($r->lastname, $caloncari) === false
            && stripos($r->username, $caloncari) === false) {
        continue;
    }
    // Satu baris per user, mis. bila masuk dua cohort XII sekaligus.
    $calontampil[(int)$r->userid] = $r;
}
$calontampil = array_values($calontampil);

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>Tandai Alumni</h4>';
echo '<p class="text-muted">Pilih sumber calonnya: nama kelas terakhir '
    . '(lastname berawalan XII-A s.d. XII-G), username cbt- '
    . '(cbt-100, cbt-007, dan sejenisnya), atau cohort lulusan yang '
    . 'baru lulus dan masih di cohort-nya. Centang lulusan yang akan '
    . 'ditandai; kelas terakhir diambil dari awalan namanya bila ada.</p>';
echo '<form method="get" class="form-inline mb-3" action="'
    . (new moodle_url('/local/jurnalmengajar/alumni_rekap.php'))->out(false) . '">';
echo '<input type="hidden" name="tahun_isi" value="' . $tahunisi . '">';
echo '<select class="form-control mr-2 mb-2" name="calon_sumber" '
    . 'aria-label="Sumber calon alumni">'
    . '<option value="nama"' . ($calonsumber === 'nama' ? ' selected' : '')
    . '>Nama kelas terakhir</option>'
    . '<option value="cbt"' . ($calonsumber === 'cbt' ? ' selected' : '')
    . '>Username cbt-</option>'
    . '<option value="cohort"'
    . ($calonsumber === 'cohort' ? ' selected' : '')
    . '>Cohort lulusan</option></select>';
echo '<select class="form-control mr-2 mb-2" name="calon_kelas">'
    . '<option value="">Semua kelas terakhir</option>';
foreach ($prefixlist as $prefix) {
    echo '<option value="' . s($prefix) . '"'
        . ($calonkelas === $prefix ? ' selected' : '') . '>'
        . s($prefix) . '</option>';
}
echo '</select>';
echo '<input type="text" class="form-control mr-2 mb-2" name="calon_cari" '
    . 'placeholder="Cari nama atau username" value="' . s($caloncari) . '">';
echo '<button type="submit" class="btn btn-secondary mb-2">Saring Calon</button>';
echo '</form>';

echo '<form method="post" action="'
    . (new moodle_url('/local/jurnalmengajar/alumni_rekap.php'))->out(false) . '">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="tandai_nama" value="1">';
echo '<input type="hidden" name="tahun_isi" value="' . $tahunisi . '">';
echo '<input type="hidden" name="calon_kelas" value="' . s($calonkelas) . '">';
echo '<input type="hidden" name="calon_cari" value="' . s($caloncari) . '">';
echo '<input type="hidden" name="calon_sumber" value="' . s($calonsumber) . '">';
echo '<div class="form-inline mb-2">';
echo '<label class="mr-2" for="tahun_lulus_tandai_nama">Tahun lulus</label>';
echo '<input type="number" id="tahun_lulus_tandai_nama" '
    . 'class="form-control mr-2 mb-2" name="tahun_lulus_tandai_nama" '
    . 'min="2000" max="' . ($tahunini + 1) . '" value="' . $tahunini
    . '" required>';
echo '<button type="submit" class="btn btn-primary mb-2">'
    . 'Tandai yang Dicentang</button>';
echo '<span class="text-muted ml-2">' . count($calontampil)
    . ' calon tampil.</span></div>';
echo '<div class="table-responsive" style="max-height:420px;overflow-y:auto;">'
    . '<table class="table table-sm table-striped">';
echo '<thead><tr><th><input type="checkbox" aria-label="Centang semua" '
    . 'onclick="document.querySelectorAll(\'.calon-check:not(:disabled)\')'
    . '.forEach(function(c){c.checked=this.checked;}.bind(this));"></th>'
    . '<th>Nama</th><th>Username</th><th>Kelas Terakhir</th>'
    . '<th>Status</th></tr></thead><tbody>';
foreach ($calontampil as $r) {
    $sudah = !empty($r->alumniid);
    echo '<tr><td><input type="checkbox" class="calon-check" '
        . 'name="userids[]" value="' . (int)$r->userid . '"'
        . ($sudah ? ' disabled' : '') . '></td><td>'
        // Nama calon diklik membuka profil Moodle-nya.
        . html_writer::link(
            new moodle_url('/user/profile.php', ['id' => (int)$r->userid]),
            s($r->lastname))
        . '</td><td>' . s($r->username) . '</td><td>'
        . s($r->kelasterakhir) . '</td><td>'
        . ($sudah
            ? '<span class="text-success">Sudah ditandai (lulus '
                . (int)$r->alumnitahun . ')</span>'
            : 'Belum ditandai')
        . '</td></tr>';
}
echo '</tbody></table></div>';
echo '</form>';
echo '<p class="text-muted mb-0 mt-2">Yang sudah ditandai tidak bisa '
    . 'dicentang lagi. Penanda per alumni bisa dibatalkan dari daftar '
    . 'di bawah.</p>';
echo '</div></div>';

}

// ---------- Rekap per tahun lulus ----------
$rekap = [];
foreach ($semua as $r) {
    $t = (int)$r->tahun_lulus;
    if (!isset($rekap[$t])) {
        $rekap[$t] = ['total' => 0, 'sudah' => 0, 'kegiatan' => [],
            'tempat' => [], 'jalur' => []];
    }
    $rekap[$t]['total']++;
    if (!empty($r->kegiatan)) {
        $rekap[$t]['sudah']++;
        $rekap[$t]['kegiatan'][$r->kegiatan] =
            ($rekap[$t]['kegiatan'][$r->kegiatan] ?? 0) + 1;
        if (trim((string)$r->tempat) !== '') {
            $kunci = trim($r->tempat);
            $rekap[$t]['tempat'][$kunci] = ($rekap[$t]['tempat'][$kunci] ?? 0) + 1;
        }
        if (!empty($r->jalur_masuk)) {
            $rekap[$t]['jalur'][$r->jalur_masuk] =
                ($rekap[$t]['jalur'][$r->jalur_masuk] ?? 0) + 1;
        }
    }
}
echo '<h4>Rekap per Tahun Lulus (isian ' . $tahunisi . ')</h4>';
if (!$rekap) {
    echo $OUTPUT->notification('Belum ada alumni yang ditandai.', 'notifyinfo');
} else {
    echo '<div class="table-responsive"><table class="table table-sm table-striped">';
    echo '<thead><tr><th>Tahun Lulus</th><th>Total Alumni</th><th>Sudah Mengisi</th>'
        . '<th>Respons</th><th>Per Kegiatan</th><th>Tempat Terbanyak</th>'
        . '<th>Jalur Masuk Terbanyak</th></tr></thead><tbody>';
    foreach ($rekap as $t => $d) {
        $persen = $d['total'] > 0 ? round($d['sudah'] * 100 / $d['total'], 1) : 0;
        $perkegiatan = [];
        foreach ($d['kegiatan'] as $kode => $jumlah) {
            $perkegiatan[] = ($kegiatanopsi[$kode] ?? $kode) . ': ' . $jumlah;
        }
        arsort($d['tempat']);
        arsort($d['jalur']);
        $tempatatas = [];
        foreach (array_slice($d['tempat'], 0, 3, true) as $nama => $jumlah) {
            $tempatatas[] = $nama . ' (' . $jumlah . ')';
        }
        $jaluratas = [];
        foreach (array_slice($d['jalur'], 0, 3, true) as $kode => $jumlah) {
            $jaluratas[] = ($jaluopsi[$kode] ?? $kode) . ' (' . $jumlah . ')';
        }
        echo '<tr><td>' . $t . '</td><td>' . $d['total'] . '</td><td>'
            . $d['sudah'] . '</td><td>' . $persen . '%</td><td>'
            . s(implode('; ', $perkegiatan)) . '</td><td>'
            . s(implode('; ', $tempatatas)) . '</td><td>'
            . s(implode('; ', $jaluratas)) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

// ---------- Filter + daftar ----------
$tahunlist = $DB->get_fieldset_sql(
    'SELECT DISTINCT tahun_lulus FROM {local_jurnalmengajar_alumni}
      ORDER BY tahun_lulus DESC');
echo '<h4 class="mt-4">Daftar Alumni</h4>';
echo '<form method="get" class="form-inline mb-3" action="'
    . (new moodle_url('/local/jurnalmengajar/alumni_rekap.php'))->out(false) . '">';
echo '<label class="mr-2 mb-2" for="tahun_isi">Tracer</label>';
echo '<input type="number" class="form-control mr-2 mb-2" id="tahun_isi" '
    . 'name="tahun_isi" '
    . 'min="2000" max="' . ($tahunini + 1) . '" value="' . $tahunisi
    . '" aria-label="Tahun isian tracer">';
echo '<select class="form-control mr-2 mb-2" name="tahun_lulus">'
    . '<option value="0">Semua tahun lulus</option>';
foreach ($tahunlist as $t) {
    echo '<option value="' . (int)$t . '"'
        . ($tahunlulus === (int)$t ? ' selected' : '') . '>' . (int)$t . '</option>';
}
echo '</select>';
echo '<select class="form-control mr-2 mb-2" name="kegiatan">'
    . '<option value="">Semua kegiatan</option>';
foreach ($kegiatanopsi as $kode => $label) {
    echo '<option value="' . s($kode) . '"'
        . ($kegiatan === $kode ? ' selected' : '') . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<select class="form-control mr-2 mb-2" name="status">'
    . '<option value="">Sudah + belum mengisi</option>'
    . '<option value="sudah"' . ($status === 'sudah' ? ' selected' : '')
    . '>Sudah mengisi</option>'
    . '<option value="belum"' . ($status === 'belum' ? ' selected' : '')
    . '>Belum mengisi</option></select>';
echo '<input type="text" class="form-control mr-2 mb-2" name="cari" '
    . 'placeholder="Cari nama atau tempat" value="' . s($cari) . '">';
echo '<button type="submit" class="btn btn-primary mb-2">Tampilkan</button>';
echo '</form>';

$exporturl = new moodle_url('/local/jurnalmengajar/alumni_rekap.php', [
    'export' => 'xlsx', 'tahun_isi' => $tahunisi, 'tahun_lulus' => $tahunlulus,
    'kegiatan' => $kegiatan, 'status' => $status, 'cari' => $cari,
    'sesskey' => sesskey(),
]);
echo '<p>' . html_writer::link($exporturl, '⬇ Ekspor XLSX daftar ini',
    ['class' => 'btn btn-success']) . ' <span class="text-muted">'
    . count($daftar) . ' alumni tampil.</span></p>';

echo '<div class="table-responsive"><table class="table table-sm table-striped">';
echo '<thead><tr><th>Nama</th><th>Lulus</th>'
    . '<th>Kegiatan ' . $tahunisi . '</th><th>Tempat</th><th>Jabatan/Prodi</th>'
    . '<th>Kota</th><th>WA</th>' . ($isadmin ? '<th>Aksi</th>' : '')
    . '</tr></thead><tbody>';
foreach ($daftar as $r) {
    // Nama alumni diklik membuka profil Moodle-nya.
    echo '<tr><td>' . html_writer::link(
        new moodle_url('/user/profile.php', ['id' => (int)$r->userid]),
        s($r->lastname))
        . '</td><td>' . (int)$r->tahun_lulus
        . '</td><td>'
        . (!empty($r->kegiatan)
            ? s($kegiatanopsi[$r->kegiatan] ?? $r->kegiatan)
            : '<span class="text-danger">Belum mengisi</span>')
        . '</td><td>' . s($r->tempat ?? '') . '</td><td>'
        . s($r->jabatan_prodi ?? '') . '</td><td>' . s($r->kota ?? '')
        . '</td><td>' . s($r->nowa ?? '') . '</td>';
    if (!$isadmin) {
        echo '</tr>';
        continue;
    }
    echo '<td>';
    echo '<form method="post" class="d-inline" action="'
        . (new moodle_url('/local/jurnalmengajar/alumni_rekap.php'))->out(false)
        . '" onsubmit="return confirm(\'Batalkan penanda alumni '
        . s(addslashes($r->lastname)) . '? Isian tracer-nya ikut terhapus.\');">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<input type="hidden" name="batal" value="1">';
    echo '<input type="hidden" name="userid" value="' . (int)$r->userid . '">';
    echo '<input type="hidden" name="tahun_lulus" value="' . $tahunlulus . '">';
    echo '<input type="hidden" name="tahun_isi" value="' . $tahunisi . '">';
    echo '<button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>';
    echo '</form></td></tr>';
}
echo '</tbody></table></div>';

echo $OUTPUT->footer();
