<?php
// Sekolah Aman: lapor aduan rahasia — local/jurnalmengajar.
// Semua yang login boleh melapor. Identitas pelapor dirahasiakan dari
// murid lain; bila anonim dicentang, nama pelapor tidak ditampilkan
// ke petugas penanganan (termasuk admin) di halaman aman_kasus.php.
// Pelapor hanya melihat perubahan status aduannya sendiri, catatan
// internal petugas tidak ditampilkan di sini.
// Tabel dibuat lewat tambah-tabel-sekolah-aman.sql di Debian.
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/lib_notifikasi.php'); // notifikasi WA tim BSAN
require_login();

global $CFG, $DB, $USER, $PAGE, $OUTPUT;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/aman_lapor.php'));
$PAGE->set_pagelayout('base');
$PAGE->set_title('Sekolah Aman — Lapor Aduan');
$PAGE->set_heading('Sekolah Aman — Lapor Aduan');

$kategoriopsi = jurnalmengajar_aman_kategori();
$statusopsi = jurnalmengajar_aman_status();

echo $OUTPUT->header();
echo jurnalmengajar_aman_nav('aman_lapor.php');

$namasekolah = get_config('local_jurnalmengajar', 'nama_sekolah')
    ?: 'SMAN 2 Kandangan';

echo '<div class="alert alert-info">'
    . 'Laporan Anda masuk ke tim Sekolah Aman ' . s($namasekolah)
    . '. Identitas Anda '
    . 'dirahasiakan dari murid lain. Bila Anda mencentang '
    . '<strong>Sembunyikan identitas saya dari petugas</strong>, nama Anda '
    . 'juga tidak ditampilkan kepada petugas penanganan, petugas hanya '
    . 'melihat isi laporan Anda. Anda tetap bisa memantau status aduan '
    . 'Anda sendiri di bagian <strong>Aduan saya</strong> di bawah.'
    . '</div>';

// ---------- Detail aduan sendiri ----------
$detailid = optional_param('id', 0, PARAM_INT);
if ($detailid > 0) {
    $kasus = $DB->get_record('local_jurnalmengajar_aman_kasus',
        ['id' => $detailid, 'pelaporid' => $USER->id]);
    if (!$kasus) {
        echo $OUTPUT->notification('Aduan tidak ditemukan.', 'notifywarning');
        echo $OUTPUT->footer();
        exit;
    }
    echo '<h3>Aduan ' . s($kasus->kode) . '</h3>';
    echo '<div class="table-responsive"><table class="table table-sm">';
    echo '<tr><th style="width:220px;">Jenis kejadian</th><td>'
        . s($kategoriopsi[$kasus->kategori] ?? $kasus->kategori) . '</td></tr>';
    echo '<tr><th>Tanggal kejadian</th><td>'
        . s(userdate($kasus->tanggalkejadian, '%d %B %Y')) . '</td></tr>';
    echo '<tr><th>Lokasi</th><td>' . s($kasus->lokasi) . '</td></tr>';
    echo '<tr><th>Kronologi</th><td>' . nl2br(s($kasus->kronologi)) . '</td></tr>';
    echo '<tr><th>Identitas</th><td>'
        . (!empty($kasus->anonim)
            ? 'Disembunyikan dari petugas (anonim)'
            : 'Terlihat oleh petugas penanganan')
        . '</td></tr>';
    echo '<tr><th>Status</th><td><strong>'
        . s($statusopsi[$kasus->status] ?? $kasus->status) . '</strong>'
        . (!empty($kasus->rujukpokja) ? ' — dirujuk ke Pokja kabupaten/kota' : '')
        . '</td></tr>';
    echo '<tr><th>Dilaporkan</th><td>'
        . s(userdate($kasus->timecreated, '%d %B %Y %H:%M')) . '</td></tr>';
    echo '</table></div>';

    // Riwayat untuk pelapor: perubahan status saja, catatan internal
    // petugas tidak ditampilkan.
    $riwayat = $DB->get_records_select('local_jurnalmengajar_aman_catatan',
        'kasusid = ? AND statusbaru <> ?', [$kasus->id, ''],
        'timecreated ASC, id ASC');
    if ($riwayat) {
        echo '<h4>Riwayat status</h4><ul>';
        foreach ($riwayat as $r) {
            echo '<li>' . s(userdate($r->timecreated, '%d %B %Y %H:%M'))
                . ' — status menjadi <strong>'
                . s($statusopsi[$r->statusbaru] ?? $r->statusbaru)
                . '</strong></li>';
        }
        echo '</ul>';
    }
    echo html_writer::link(
        new moodle_url('/local/jurnalmengajar/aman_lapor.php'),
        '← Kembali ke formulir dan Aduan saya',
        ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

// ---------- Simpan laporan baru ----------
$errors = [];
$sukses = '';
$isian = ['kategori' => '', 'tanggal' => date('Y-m-d'), 'lokasi' => '',
    'kronologi' => '', 'anonim' => 0];

if (data_submitted() && optional_param('kirim', 0, PARAM_INT)) {
    require_sesskey();
    $isian['kategori'] = optional_param('kategori', '', PARAM_TEXT);
    $isian['tanggal'] = trim(optional_param('tanggal', '', PARAM_TEXT));
    $isian['lokasi'] = trim(optional_param('lokasi', '', PARAM_TEXT));
    $isian['kronologi'] = trim(optional_param('kronologi', '', PARAM_TEXT));
    $isian['anonim'] = optional_param('anonim', 0, PARAM_INT) ? 1 : 0;

    if (!isset($kategoriopsi[$isian['kategori']])) {
        $errors[] = 'Jenis kejadian wajib dipilih.';
    }
    $tanggalkejadian = strtotime($isian['tanggal'] . ' 00:00:00');
    if ($isian['tanggal'] === '' || $tanggalkejadian === false) {
        $errors[] = 'Tanggal kejadian wajib diisi.';
    } else if ($tanggalkejadian > strtotime(date('Y-m-d') . ' 23:59:59')) {
        $errors[] = 'Tanggal kejadian tidak boleh di masa depan.';
    }
    if ($isian['lokasi'] === '') {
        $errors[] = 'Lokasi wajib diisi.';
    }
    if (core_text::strlen($isian['lokasi']) > 255) {
        $errors[] = 'Lokasi terlalu panjang (maks 255 karakter).';
    }
    if ($isian['kronologi'] === '') {
        $errors[] = 'Kronologi kejadian wajib diisi.';
    }

    if (empty($errors)) {
        $now = time();
        $tahun = (int)date('Y', $now);
        // Kode kasus SFT-<tahun>-<nomor urut 3 digit> per tahun.
        $nomor = $DB->count_records_select('local_jurnalmengajar_aman_kasus',
            'kode LIKE ?', ['SFT-' . $tahun . '-%']) + 1;
        do {
            $kode = 'SFT-' . $tahun . '-' . str_pad((string)$nomor, 3, '0', STR_PAD_LEFT);
            $nomor++;
        } while ($DB->record_exists('local_jurnalmengajar_aman_kasus',
            ['kode' => $kode]));

        $kasus = new stdClass();
        $kasus->kode = $kode;
        $kasus->pelaporid = $USER->id;
        $kasus->anonim = $isian['anonim'];
        $kasus->kategori = $isian['kategori'];
        $kasus->tanggalkejadian = $tanggalkejadian;
        $kasus->lokasi = $isian['lokasi'];
        $kasus->kronologi = $isian['kronologi'];
        $kasus->status = 'baru';
        $kasus->rujukpokja = 0;
        $kasus->timecreated = $now;
        $kasus->timemodified = $now;
        $kasusid = $DB->insert_record('local_jurnalmengajar_aman_kasus', $kasus);

        // Jejak awal riwayat status (userid 0 = sistem, bukan nama pelapor).
        $jejak = new stdClass();
        $jejak->kasusid = $kasusid;
        $jejak->userid = 0;
        $jejak->catatan = '';
        $jejak->statusbaru = 'baru';
        $jejak->timecreated = $now;
        $DB->insert_record('local_jurnalmengajar_aman_catatan', $jejak);

        // Notifikasi WA ke tim BSAN + site admin, tetap terkirim walau
        // libur/malam (abaikanlibur). Isi pesan hanya kode kasus, jenis
        // kejadian, tanggal kejadian, dan tautan penanganan; nama
        // pelapor, username, lokasi, dan kronologi tidak ikut terkirim.
        // Kegagalan WA tidak menggagalkan laporan yang sudah tersimpan.
        try {
            $penerimaids = [];
            if ($DB->record_exists('capabilities',
                    ['name' => 'local/jurnalmengajar:sekolahaman'])) {
                $tim = get_users_by_capability(
                    context_system::instance(),
                    'local/jurnalmengajar:sekolahaman',
                    'u.id');
                foreach ($tim as $anggota) {
                    $penerimaids[(int)$anggota->id] = true;
                }
            }
            foreach (get_admins() as $admin) {
                $penerimaids[(int)$admin->id] = true;
            }
            $nomortim = [];
            foreach (array_keys($penerimaids) as $penerimaid) {
                $nowa = get_user_nowa($penerimaid);
                if (!empty($nowa)) {
                    $nomortim[] = $nowa;
                }
            }
            $nomortim = array_values(array_unique($nomortim));
            if (!empty($nomortim)) {
                $pesanwa = "🛡️ Laporan Sekolah Aman baru\n"
                    . 'Kode kasus: ' . $kode . "\n"
                    . 'Jenis kejadian: '
                    . ($kategoriopsi[$isian['kategori']] ?? $isian['kategori'])
                    . "\n"
                    . 'Tanggal kejadian: '
                    . userdate($tanggalkejadian, '%d %B %Y') . "\n"
                    . 'Buka penanganan: ' . $CFG->wwwroot
                    . '/local/jurnalmengajar/aman_kasus.php';
                jurnalmengajar_kirim_wa($nomortim, $pesanwa, true);
            }
        } catch (Throwable $e) {
            // Laporan sudah tersimpan; notifikasi gagal tidak ditampilkan
            // ke pelapor dan tidak dicatat isinya.
            debugging('Notifikasi WA Sekolah Aman gagal: '
                . $e->getMessage(), DEBUG_DEVELOPER);
        }

        $sukses = $kode;
        $isian = ['kategori' => '', 'tanggal' => date('Y-m-d'), 'lokasi' => '',
            'kronologi' => '', 'anonim' => 0];
    }
}

if ($sukses !== '') {
    echo $OUTPUT->notification(
        'Terima kasih, laporan Anda sudah diterima dengan kode kasus '
        . s($sukses) . '. Pantau statusnya di bagian Aduan saya di bawah.',
        'notifysuccess');
}
foreach ($errors as $error) {
    echo $OUTPUT->notification(s($error), 'notifyproblem');
}

// ---------- Formulir laporan ----------
echo '<h3>Buat laporan</h3>';
echo '<form method="post" action="'
    . (new moodle_url('/local/jurnalmengajar/aman_lapor.php'))->out(false) . '">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="kirim" value="1">';

echo '<div class="form-group"><label for="kategori"><strong>Jenis kejadian *</strong></label>';
echo '<select class="form-control" id="kategori" name="kategori" required>';
echo '<option value="">— pilih —</option>';
foreach ($kategoriopsi as $kode => $label) {
    $sel = $isian['kategori'] === $kode ? ' selected' : '';
    echo '<option value="' . s($kode) . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select></div>';

echo '<div class="form-group"><label for="tanggal"><strong>Tanggal kejadian *</strong></label>'
    . '<input type="date" class="form-control" id="tanggal" name="tanggal" '
    . 'max="' . s(date('Y-m-d')) . '" value="' . s($isian['tanggal']) . '" required></div>';

echo '<div class="form-group"><label for="lokasi"><strong>Lokasi *</strong></label>'
    . '<input type="text" class="form-control" id="lokasi" name="lokasi" '
    . 'maxlength="255" value="' . s($isian['lokasi']) . '" required></div>';

echo '<div class="form-group"><label for="kronologi"><strong>Kronologi kejadian *</strong></label>'
    . '<textarea class="form-control" id="kronologi" name="kronologi" rows="6" required>'
    . s($isian['kronologi']) . '</textarea></div>';

echo '<div class="form-check mb-3"><input type="checkbox" class="form-check-input" '
    . 'id="anonim" name="anonim" value="1"'
    . (!empty($isian['anonim']) ? ' checked' : '')
    . '><label class="form-check-label" for="anonim">'
    . 'Sembunyikan identitas saya dari petugas '
    . '(tim hanya melihat kronologi tanpa nama saya)</label></div>';

echo '<button type="submit" class="btn btn-primary">Kirim Laporan</button>';
echo '</form>';

// ---------- Aduan saya ----------
$aduan = $DB->get_records('local_jurnalmengajar_aman_kasus',
    ['pelaporid' => $USER->id], 'timecreated DESC, id DESC');
echo '<h3 class="mt-4">Aduan saya</h3>';
if (!$aduan) {
    echo '<p>Anda belum pernah membuat laporan.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-sm table-striped">';
    echo '<thead><tr><th>Kode</th><th>Tanggal lapor</th><th>Jenis kejadian</th>'
        . '<th>Status</th></tr></thead><tbody>';
    foreach ($aduan as $a) {
        $url = new moodle_url('/local/jurnalmengajar/aman_lapor.php',
            ['id' => $a->id]);
        echo '<tr><td>' . html_writer::link($url, s($a->kode)) . '</td><td>'
            . s(userdate($a->timecreated, '%d %B %Y')) . '</td><td>'
            . s($kategoriopsi[$a->kategori] ?? $a->kategori) . '</td><td>'
            . s($statusopsi[$a->status] ?? $a->status) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

echo $OUTPUT->footer();
