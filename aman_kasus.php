<?php
// Sekolah Aman: penanganan aduan — local/jurnalmengajar.
// Hanya admin dan pemegang capability local/jurnalmengajar:sekolahaman
// (tim BSAN, diberi manual oleh admin). Pelapor anonim tampil
// "(anonim)" untuk semua, termasuk admin.
// Setiap perubahan status, rujukan Pokja, dan catatan internal
// tercatat di tabel catatan; catatan internal tidak tampil ke pelapor.
// Tabel dibuat lewat tambah-tabel-sekolah-aman.sql di Debian.
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $DB, $USER, $PAGE, $OUTPUT;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/aman_kasus.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Sekolah Aman — Penanganan Aduan');
$PAGE->set_heading('Sekolah Aman — Penanganan Aduan');

$kategoriopsi = jurnalmengajar_aman_kategori();
$statusopsi = jurnalmengajar_aman_status();

echo $OUTPUT->header();
echo jurnalmengajar_aman_nav('aman_kasus.php');

if (!jurnalmengajar_boleh_sekolah_aman()) {
    echo $OUTPUT->notification(
        'Halaman ini khusus tim Sekolah Aman yang ditunjuk sekolah. '
        . 'Bila Anda ingin melaporkan kejadian, silakan gunakan halaman '
        . 'Lapor Aduan.',
        'notifywarning');
    echo $OUTPUT->footer();
    exit;
}

// Nama pelapor untuk tampilan petugas: anonim selalu disembunyikan.
$namapelapor = function($kasus) use ($DB) {
    if (!empty($kasus->anonim)) {
        return '(anonim)';
    }
    $u = $DB->get_record('user', ['id' => $kasus->pelaporid],
        'id, lastname, username');
    if (!$u) {
        return '(akun tidak ditemukan)';
    }
    return $u->lastname . ' (' . $u->username . ')';
};

// ---------- Tindakan petugas (POST) ----------
$detailid = optional_param('id', 0, PARAM_INT);

if (data_submitted() && $detailid > 0) {
    require_sesskey();
    $kasus = $DB->get_record('local_jurnalmengajar_aman_kasus',
        ['id' => $detailid], '*', MUST_EXIST);
    $now = time();
    $jejak = new stdClass();
    $jejak->kasusid = $kasus->id;
    $jejak->userid = $USER->id;
    $jejak->catatan = '';
    $jejak->statusbaru = '';
    $jejak->timecreated = $now;

    if (optional_param('ubahstatus', 0, PARAM_INT)) {
        $statusbaru = optional_param('status', '', PARAM_ALPHA);
        if (isset($statusopsi[$statusbaru]) && $statusbaru !== $kasus->status) {
            $kasus->status = $statusbaru;
            $kasus->timemodified = $now;
            $DB->update_record('local_jurnalmengajar_aman_kasus', $kasus);
            $jejak->statusbaru = $statusbaru;
            $DB->insert_record('local_jurnalmengajar_aman_catatan', $jejak);
            echo $OUTPUT->notification(
                'Status kasus ' . s($kasus->kode) . ' diubah menjadi '
                . s($statusopsi[$statusbaru]) . '.', 'notifysuccess');
        }
    } else if (optional_param('rujuk', 0, PARAM_INT)) {
        $rujuk = optional_param('rujukpokja', 0, PARAM_INT) ? 1 : 0;
        if ($rujuk !== (int)$kasus->rujukpokja) {
            $kasus->rujukpokja = $rujuk;
            $kasus->timemodified = $now;
            $DB->update_record('local_jurnalmengajar_aman_kasus', $kasus);
            $jejak->catatan = $rujuk
                ? 'Kasus dirujuk ke Pokja kabupaten/kota.'
                : 'Rujukan ke Pokja kabupaten/kota dibatalkan.';
            $DB->insert_record('local_jurnalmengajar_aman_catatan', $jejak);
            echo $OUTPUT->notification(
                $rujuk
                    ? 'Kasus ' . s($kasus->kode) . ' ditandai dirujuk ke Pokja.'
                    : 'Rujukan Pokja kasus ' . s($kasus->kode) . ' dibatalkan.',
                'notifysuccess');
        }
    } else if (optional_param('tambahcatatan', 0, PARAM_INT)) {
        $catatan = trim(optional_param('catatan', '', PARAM_TEXT));
        if ($catatan !== '') {
            $kasus->timemodified = $now;
            $DB->update_record('local_jurnalmengajar_aman_kasus', $kasus);
            $jejak->catatan = $catatan;
            $DB->insert_record('local_jurnalmengajar_aman_catatan', $jejak);
            echo $OUTPUT->notification('Catatan penanganan tersimpan.',
                'notifysuccess');
        } else {
            echo $OUTPUT->notification('Catatan masih kosong.', 'notifywarning');
        }
    }
}

// ---------- Detail kasus ----------
if ($detailid > 0) {
    $kasus = $DB->get_record('local_jurnalmengajar_aman_kasus',
        ['id' => $detailid]);
    if (!$kasus) {
        echo $OUTPUT->notification('Kasus tidak ditemukan.', 'notifywarning');
        echo $OUTPUT->footer();
        exit;
    }
    echo '<h3>Kasus ' . s($kasus->kode) . '</h3>';
    echo '<div class="table-responsive"><table class="table table-sm">';
    echo '<tr><th style="width:220px;">Jenis kejadian</th><td>'
        . s($kategoriopsi[$kasus->kategori] ?? $kasus->kategori) . '</td></tr>';
    echo '<tr><th>Tanggal kejadian</th><td>'
        . s(userdate($kasus->tanggalkejadian, '%d %B %Y')) . '</td></tr>';
    echo '<tr><th>Lokasi</th><td>' . s($kasus->lokasi) . '</td></tr>';
    echo '<tr><th>Kronologi</th><td>' . nl2br(s($kasus->kronologi)) . '</td></tr>';
    echo '<tr><th>Pelapor</th><td>' . s($namapelapor($kasus)) . '</td></tr>';
    echo '<tr><th>Status</th><td><strong>'
        . s($statusopsi[$kasus->status] ?? $kasus->status) . '</strong></td></tr>';
    echo '<tr><th>Rujuk Pokja</th><td>'
        . (!empty($kasus->rujukpokja) ? 'Ya, dirujuk ke Pokja kabupaten/kota' : 'Tidak')
        . '</td></tr>';
    echo '<tr><th>Dilaporkan</th><td>'
        . s(userdate($kasus->timecreated, '%d %B %Y %H:%M')) . '</td></tr>';
    echo '</table></div>';

    $urlkasus = (new moodle_url('/local/jurnalmengajar/aman_kasus.php',
        ['id' => $kasus->id]))->out(false);

    // Ubah status.
    echo '<form method="post" action="' . $urlkasus . '" class="form-inline mb-3">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<input type="hidden" name="ubahstatus" value="1">';
    echo '<label for="status" class="mr-2"><strong>Ubah status</strong></label>';
    echo '<select class="form-control mr-2" id="status" name="status">';
    foreach ($statusopsi as $kode => $label) {
        $sel = $kasus->status === $kode ? ' selected' : '';
        echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
    }
    echo '</select>';
    echo '<button type="submit" class="btn btn-primary">Simpan Status</button>';
    echo '</form>';

    // Rujuk ke Pokja.
    echo '<form method="post" action="' . $urlkasus . '" class="mb-3">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<input type="hidden" name="rujuk" value="1">';
    echo '<div class="form-check"><input type="checkbox" class="form-check-input" '
        . 'id="rujukpokja" name="rujukpokja" value="1"'
        . (!empty($kasus->rujukpokja) ? ' checked' : '')
        . '><label class="form-check-label" for="rujukpokja">'
        . 'Rujuk ke Pokja kabupaten/kota</label></div>';
    echo '<button type="submit" class="btn btn-secondary mt-2">Simpan Rujukan</button>';
    echo '</form>';

    // Catatan penanganan internal.
    echo '<form method="post" action="' . $urlkasus . '" class="mb-3">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<input type="hidden" name="tambahcatatan" value="1">';
    echo '<div class="form-group"><label for="catatan"><strong>'
        . 'Catatan penanganan (internal, tidak tampil ke pelapor)</strong></label>'
        . '<textarea class="form-control" id="catatan" name="catatan" rows="3"></textarea></div>';
    echo '<button type="submit" class="btn btn-primary">Tambah Catatan</button>';
    echo '</form>';

    // Riwayat catatan + perubahan status.
    $riwayat = $DB->get_records('local_jurnalmengajar_aman_catatan',
        ['kasusid' => $kasus->id], 'timecreated ASC, id ASC');
    echo '<h4>Riwayat penanganan</h4>';
    if (!$riwayat) {
        echo '<p>Belum ada catatan penanganan.</p>';
    } else {
        echo '<div class="table-responsive"><table class="table table-sm table-striped">';
        echo '<thead><tr><th>Waktu</th><th>Petugas</th><th>Keterangan</th></tr></thead><tbody>';
        foreach ($riwayat as $r) {
            if ((int)$r->userid === 0) {
                $petugas = 'Sistem';
            } else if (!empty($kasus->anonim)
                    && (int)$r->userid === (int)$kasus->pelaporid) {
                // Jaga-jaga: jangan pernah menampilkan nama pelapor anonim.
                $petugas = '(anonim)';
            } else {
                $u = $DB->get_record('user', ['id' => $r->userid],
                    'id, lastname');
                $petugas = $u ? $u->lastname : '(akun tidak ditemukan)';
            }
            $keterangan = [];
            if ($r->statusbaru !== '') {
                $keterangan[] = 'Status menjadi '
                    . ($statusopsi[$r->statusbaru] ?? $r->statusbaru);
            }
            if (trim((string)$r->catatan) !== '') {
                $keterangan[] = $r->catatan;
            }
            echo '<tr><td>' . s(userdate($r->timecreated, '%d %B %Y %H:%M'))
                . '</td><td>' . s($petugas) . '</td><td>'
                . nl2br(s(implode("\n", $keterangan))) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    echo html_writer::link(
        new moodle_url('/local/jurnalmengajar/aman_kasus.php'),
        '← Kembali ke daftar kasus', ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

// ---------- Daftar kasus + statistik ----------
$statistik = [];
foreach ($statusopsi as $kode => $label) {
    $statistik[$kode] = $DB->count_records('local_jurnalmengajar_aman_kasus',
        ['status' => $kode]);
}
echo '<div class="card mb-3"><div class="card-body">';
echo '<strong>Statistik kasus:</strong> ';
$bagian = [];
foreach ($statusopsi as $kode => $label) {
    $bagian[] = s($label) . ' ' . (int)$statistik[$kode];
}
echo implode(' · ', $bagian)
    . ' · Total ' . (int)array_sum($statistik);
echo '</div></div>';

$filterstatus = optional_param('status', '', PARAM_ALPHA);
if ($filterstatus !== '' && !isset($statusopsi[$filterstatus])) {
    $filterstatus = '';
}
$filterkategori = optional_param('kategori', '', PARAM_TEXT);
if ($filterkategori !== '' && !isset($kategoriopsi[$filterkategori])) {
    $filterkategori = '';
}
$cari = trim(optional_param('cari', '', PARAM_TEXT));

echo '<form method="get" action="'
    . (new moodle_url('/local/jurnalmengajar/aman_kasus.php'))->out(false)
    . '" class="form-inline mb-3">';
echo '<label for="fstatus" class="mr-2">Status</label>';
echo '<select class="form-control mr-3" id="fstatus" name="status">';
echo '<option value="">Semua status</option>';
foreach ($statusopsi as $kode => $label) {
    $sel = $filterstatus === $kode ? ' selected' : '';
    echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<label for="fkategori" class="mr-2">Jenis kejadian</label>';
echo '<select class="form-control mr-3" id="fkategori" name="kategori">';
echo '<option value="">Semua jenis</option>';
foreach ($kategoriopsi as $kode => $label) {
    $sel = $filterkategori === $kode ? ' selected' : '';
    echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<label for="cari" class="mr-2">Cari kode/lokasi</label>';
echo '<input type="text" class="form-control mr-3" id="cari" name="cari" value="'
    . s($cari) . '">';
echo '<button type="submit" class="btn btn-primary">Tampilkan</button>';
echo '</form>';

$where = [];
$params = [];
if ($filterstatus !== '') {
    $where[] = 'status = ?';
    $params[] = $filterstatus;
}
if ($filterkategori !== '') {
    $where[] = 'kategori = ?';
    $params[] = $filterkategori;
}
if ($cari !== '') {
    $where[] = '(' . $DB->sql_like('kode', '?', false)
        . ' OR ' . $DB->sql_like('lokasi', '?', false) . ')';
    $params[] = '%' . $DB->sql_like_escape($cari) . '%';
    $params[] = '%' . $DB->sql_like_escape($cari) . '%';
}
$kasuslist = $DB->get_records_select('local_jurnalmengajar_aman_kasus',
    $where ? implode(' AND ', $where) : '1=1', $params,
    'timecreated DESC, id DESC');

if (!$kasuslist) {
    echo '<p>Tidak ada kasus yang cocok.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-sm table-striped">';
    echo '<thead><tr><th>Kode</th><th>Tanggal lapor</th><th>Jenis kejadian</th>'
        . '<th>Lokasi</th><th>Pelapor</th><th>Status</th><th>Pokja</th></tr></thead><tbody>';
    foreach ($kasuslist as $k) {
        $url = new moodle_url('/local/jurnalmengajar/aman_kasus.php',
            ['id' => $k->id]);
        echo '<tr><td>' . html_writer::link($url, s($k->kode)) . '</td><td>'
            . s(userdate($k->timecreated, '%d %B %Y')) . '</td><td>'
            . s($kategoriopsi[$k->kategori] ?? $k->kategori) . '</td><td>'
            . s($k->lokasi) . '</td><td>' . s($namapelapor($k)) . '</td><td>'
            . s($statusopsi[$k->status] ?? $k->status) . '</td><td>'
            . (!empty($k->rujukpokja) ? 'Dirujuk' : '-') . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

echo $OUTPUT->footer();
