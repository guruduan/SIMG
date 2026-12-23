<?php
// Daftar Murid per Kelas — ekspor PDF.
//
// Membaca data yang SUDAH tersimpan saat Generate Kartu di kartu_ujian.php
// (tabel local_jurnalmengajar_asesmen + local_jurnalmengajar_asesmen_peserta),
// bukan generate ulang — jadi ruang dan sesi tiap murid sama persis dengan
// kartu yang sudah dicetak, termasuk pada mode random. Satu murid muncul
// satu kali (dedup per userid). Kolom: No, Nama Murid, Ruang,
// Sesi Hari Pertama (= sesi awal di kartu).
//
// Dibuat 26 Nov 2026; revisi akses 28 Nov 2026: wali kelas boleh membuka
// (dulu hanya admin) — langsung terbuka kelasnya dari mapping wali kelas
// (lib.php jurnalmengajar_get_wali_kelas(), tahun ajaran berjalan),
// dan hanya boleh melihat kelasnya sendiri.
// Pasang ke:
//   /var/www/html/moodle/local/jurnalmengajar/daftar_murid_kelas.php

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

$context = context_system::instance();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/daftar_murid_kelas.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Daftar Murid per Kelas');
$PAGE->set_heading('Daftar Murid per Kelas');

global $DB, $CFG;

// ---------- Akses: admin atau wali kelas (pola biodata_murid.php) ----------
// Dulu halaman ini hanya untuk admin (moodle/site:config). Sejak 28 Nov 2026
// wali kelas juga boleh membuka, tapi hanya kelasnya sendiri: dibuka tanpa
// ?kelas=, langsung terbuka kelas yang diwalikannya.
$isadmin = is_siteadmin() || has_capability('moodle/site:config', $context);

// Tahun ajaran berjalan + mapping wali kelas (pola biodata_murid.php /
// murid_kelas.php): config 'wali_kelas_mapping', format BARU per tahun
// ajaran {"2026/2027": {cohortid: userid}} dengan fallback format LAMA.
// Dipakai fungsi lib.php jurnalmengajar_get_wali_kelas() supaya tidak ada
// dua versi logika; blok di bawah ini hanya cadangan kalau lib.php di
// server belum punya fungsi itu.
$tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
    $tahunajaran_berjalan = $tahunajaran_config;
} else {
    $bulan_ini = (int)date('n');
    $tahun_mulai = ($bulan_ini >= 7) ? (int)date('Y') : (int)date('Y') - 1;
    $tahunajaran_berjalan = $tahun_mulai . '/' . ($tahun_mulai + 1);
}
$mapping_walikelas = json_decode(get_config('local_jurnalmengajar', 'wali_kelas_mapping'), true);
if (!is_array($mapping_walikelas)) {
    $mapping_walikelas = [];
}
$cari_walikelas = function($cohortid) use ($mapping_walikelas, $tahunajaran_berjalan) {
    if (function_exists('jurnalmengajar_get_wali_kelas')) {
        return (int)jurnalmengajar_get_wali_kelas((int)$cohortid, $tahunajaran_berjalan);
    }
    if (isset($mapping_walikelas[$tahunajaran_berjalan][$cohortid])) {
        return (int)$mapping_walikelas[$tahunajaran_berjalan][$cohortid];
    }
    if (isset($mapping_walikelas[$cohortid])) { // Fallback format lama.
        return (int)$mapping_walikelas[$cohortid];
    }
    return 0;
};

// Kelas-kelas yang user ini walinya (untuk default + pembatasan).
// Sengaja di-loop per cohort lewat $cari_walikelas (yang di dalamnya
// memakai lib.php jurnalmengajar_get_wali_kelas()), bukan lewat
// jurnalmengajar_get_kelas_wali() yang hanya mengembalikan satu kelas.
$kelas_saya = [];
foreach ($DB->get_records('cohort', null, 'name ASC', 'id,name') as $c) {
    if ($cari_walikelas((int)$c->id) === (int)$USER->id) {
        $kelas_saya[(int)$c->id] = $c->name;
    }
}

if (!$isadmin && empty($kelas_saya)) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya wali kelas dan admin yang boleh membuka halaman ini.');
}

function get_logo_plugin_path() {
    global $CFG;

    require_once($CFG->libdir . '/filelib.php');

    $context = context_system::instance();
    $fs = get_file_storage();

    $files = $fs->get_area_files(
        $context->id,
        'local_jurnalmengajar',
        'logo',
        0,
        'itemid, filepath, filename',
        false
    );

    foreach ($files as $file) {
        if ($file->get_filename() !== '.') {
            $tempfile = $CFG->tempdir . '/logo_jurnal_' . time() . '_' . rand(1000, 9999) . '.png';
            $file->copy_content_to($tempfile);
            return $tempfile;
        }
    }

    return '';
}

function format_tanggal_indonesia(string $ymd): string {
    if (empty($ymd)) {
        return '';
    }
    $parts = explode('-', $ymd);
    if (count($parts) !== 3) {
        return $ymd;
    }
    [$y, $m, $d] = $parts;
    $bulan = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
        '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
        '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];
    $nm = $bulan[$m] ?? $m;
    return ltrim($d, '0') . ' ' . $nm . ' ' . $y;
}

function build_tanggal_range(string $mulai, string $sampai): string {
    if (!$mulai) {
        return '';
    }
    if (!$sampai) {
        return format_tanggal_indonesia($mulai);
    }
    if ($mulai === $sampai) {
        return format_tanggal_indonesia($mulai);
    }
    return format_tanggal_indonesia($mulai) . ' s.d. ' . format_tanggal_indonesia($sampai);
}

// ===== daftar ujian yang sudah pernah di-generate =====
// MIN(id) sebagai kolom pertama supaya kunci array unik: satu nama ujian
// bisa di-generate beberapa kali dengan tanggal mulai berbeda.
$ujian_list = $DB->get_records_sql("
    SELECT MIN(id) AS id, namaasesmen, tanggal
      FROM {local_jurnalmengajar_asesmen}
  GROUP BY namaasesmen, tanggal
  ORDER BY tanggal DESC, namaasesmen ASC
");

$nama_sekolah = get_config('local_jurnalmengajar', 'nama_sekolah') ?: 'SMA NEGERI 2 KANDANGAN';
$tahun_ajaran = get_config('local_jurnalmengajar', 'tahun_ajaran') ?: '2026/2027';
$logo_path = get_logo_plugin_path();

// ===== parameter filter =====
// Nilai ujian dikodekan "nama|tanggal_mulai" (tanggal = unix timestamp).
$ujiankey = optional_param('ujian', '', PARAM_TEXT);
$kelas_filter = optional_param('kelas', 0, PARAM_INT);
$action = optional_param('action', 'tampil', PARAM_ALPHA);

if ($ujiankey === '' && !empty($ujian_list)) {
    $first = reset($ujian_list);
    $ujiankey = $first->namaasesmen . '|' . $first->tanggal;
}

$nama_ujian = '';
$tanggal_mulai = 0;
if ($ujiankey !== '') {
    $parts = explode('|', $ujiankey, 2);
    $nama_ujian = $parts[0];
    $tanggal_mulai = isset($parts[1]) ? (int)$parts[1] : 0;
}

// ===== ambil asesmen ujian terpilih (untuk ruang + sesi tiap murid) =====
$asesmen_by_id = [];
$rentang_ujian = '';
$kelas_list = [];
$sections = [];
if ($nama_ujian !== '' && $tanggal_mulai > 0) {
    $asesmen_list = array_values($DB->get_records_sql("
        SELECT id, sesi, ruang
          FROM {local_jurnalmengajar_asesmen}
         WHERE namaasesmen = :nama
           AND tanggal = :tanggal
    ", ['nama' => $nama_ujian, 'tanggal' => $tanggal_mulai]));
    foreach ($asesmen_list as $a) {
        $asesmen_by_id[(int)$a->id] = $a;
    }
    $asesmen_ids = array_keys($asesmen_by_id);

    // Rentang tanggal ujian dari jadwal (min..max), fallback tanggal mulai.
    $rentang_ujian = format_tanggal_indonesia(date('Y-m-d', $tanggal_mulai));
    if (!empty($asesmen_ids)) {
        list($insql, $inparams) = $DB->get_in_or_equal($asesmen_ids, SQL_PARAMS_NAMED);
        $range = $DB->get_record_sql("
            SELECT MIN(tanggal) AS mint, MAX(tanggal) AS maxt
              FROM {local_jurnalmengajar_asesmen_jadwal}
             WHERE asesmenid $insql
        ", $inparams);
        if ($range && !empty($range->mint) && !empty($range->maxt)) {
            $rentang_ujian = build_tanggal_range(
                date('Y-m-d', (int)$range->mint),
                date('Y-m-d', (int)$range->maxt)
            );
        }

        // Kelas-kelas yang punya peserta pada ujian ini.
        $kelas_list = array_values($DB->get_records_sql("
            SELECT DISTINCT c.id, c.name
              FROM {cohort} c
              JOIN {local_jurnalmengajar_asesmen_peserta} p ON p.kelasid = c.id
             WHERE p.asesmenid $insql
          ORDER BY c.name ASC
        ", $inparams));
        usort($kelas_list, function ($a, $b) {
            return strnatcmp((string)$a->name, (string)$b->name);
        });

        // Wali kelas (bukan admin): hanya boleh melihat kelasnya sendiri.
        // Dropdown kelas ikut dipangkas, dan kalau dibuka tanpa ?kelas=
        // langsung terbuka kelas yang diwalikannya.
        if (!$isadmin) {
            $kelas_list = array_values(array_filter($kelas_list, function ($k) use ($kelas_saya) {
                return isset($kelas_saya[(int)$k->id]);
            }));
            if (empty($kelas_list)) {
                echo $OUTPUT->header();
                echo $OUTPUT->notification('Kelas yang Anda walikan tidak ada dalam ujian ini.', 'notifyproblem');
                echo $OUTPUT->footer();
                exit;
            }
            if ($kelas_filter === 0) {
                $kelas_filter = (int)$kelas_list[0]->id;
            } elseif (!isset($kelas_saya[$kelas_filter])) {
                $cohort = $DB->get_record('cohort', ['id' => $kelas_filter], 'name', IGNORE_MISSING);
                $namakelas = $cohort ? $cohort->name : ('id ' . $kelas_filter);
                throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya wali kelas ' . $namakelas . ' dan admin yang boleh membuka daftar ini.');
            }
        }

        // Semua peserta ujian ini, diurutkan menurut nama.
        $rows = $DB->get_records_sql("
            SELECT p.id, p.userid, p.kelasid, p.asesmenid, u.lastname, c.name AS kelas
              FROM {local_jurnalmengajar_asesmen_peserta} p
              JOIN {user} u ON u.id = p.userid
         LEFT JOIN {cohort} c ON c.id = p.kelasid
             WHERE p.asesmenid $insql
          ORDER BY u.lastname ASC, p.id ASC
        ", $inparams);

        // Kelompokkan per kelas; satu murid satu baris (dedup per userid).
        $seen = [];
        $grouped = [];
        foreach ($rows as $row) {
            $uid = (int)$row->userid;
            if (isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $asesmen = $asesmen_by_id[(int)$row->asesmenid] ?? null;
            if (!$asesmen) {
                continue;
            }
            $kid = (int)$row->kelasid;
            if ($kelas_filter > 0 && $kid !== $kelas_filter) {
                continue;
            }
            if (!$isadmin && !isset($kelas_saya[$kid])) {
                continue; // Wali kelas hanya boleh melihat kelasnya sendiri.
            }
            if (!isset($grouped[$kid])) {
                $grouped[$kid] = [
                    'kelas' => ($row->kelas !== null && $row->kelas !== '') ? $row->kelas : '(Tanpa Kelas)',
                    'rows' => [],
                ];
            }
            $grouped[$kid]['rows'][] = [
                'nama' => $row->lastname,
                'ruang' => $asesmen->ruang,
                'sesi' => (int)$asesmen->sesi,
            ];
        }
        $sections = array_values($grouped);
        usort($sections, function ($a, $b) {
            return strnatcmp((string)$a['kelas'], (string)$b['kelas']);
        });
    }
}

// ================= ACTION: EKSPOR PDF =================
if ($action === 'pdf') {
    if (empty($sections)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Tidak ada data untuk diekspor. Pilih ujian dan kelas terlebih dahulu.', 'notifyproblem');
        echo $OUTPUT->footer();
        exit;
    }

    require_once($CFG->libdir . '/pdflib.php');
    $pdf = new pdf(PDF_PAGE_ORIENTATION, 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor(fullname($USER));
    $pdf->SetTitle('Daftar Peserta Asesmen Sumatif Akhir Semester Ganjil T.A ' . $tahun_ajaran);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);

    $leftMargin = 12;
    $rightMargin = 12;
    $topMargin = 12;
    $bottomMargin = 12;
    $pdf->SetMargins($leftMargin, $topMargin, $rightMargin);
    $pdf->SetAutoPageBreak(false);

    $pageWidthTotal = 210;
    $printableW = $pageWidthTotal - $leftMargin - $rightMargin; // 186 mm
    $colNoW = 12;
    $colRuangW = 40;
    $colSesiW = 40;
    $colNamaW = $printableW - $colNoW - $colRuangW - $colSesiW; // 94 mm

    $rowh = 7; // tinggi baris normal; mengecil otomatis bila satu daftar hampir muat 1 halaman
    $tableHeaderH = 8;
    $headerH = 26;
    $usableH = 297 - $topMargin - $bottomMargin;
    // Tinggi yang tersedia untuk baris murid di satu halaman (di bawah kepala
    // tabel, di atas nomor halaman): 285 - (12 + 26 + 2 + 8) = 237 mm.
    $rowsAvailH = 285 - ($topMargin + $headerH + 2 + $tableHeaderH);

    $pageno = 0;

    // Ukuran logo dihitung sekali saja (dipakai untuk menentukan area teks).
    $logoW = 0;
    $logoH = 0;
    if (!empty($logo_path) && is_file($logo_path)) {
        $imginfo = @getimagesize($logo_path);
        if ($imginfo && $imginfo[1] > 0) {
            $ratio = $imginfo[0] / $imginfo[1];
            $logoW = 22;
            $logoH = $logoW / $ratio;
            if ($logoH > 18) {
                $logoH = 18;
                $logoW = $logoH * $ratio;
            }
        }
    }

    // Header tiap halaman daftar: logo di kiri, rata tengah vertikal terhadap
    // blok 3 baris judul; judul rata tengah di area selebar sisa halaman di
    // kanan logo, bukan selebar halaman penuh (pola yang sama dengan
    // daftar_murid_ruang.php).
    $judul_pdf = 'DAFTAR PESERTA ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran;
    $cetak_header = function ($section, $lanjutan) use ($pdf, $logo_path, $logoW, $logoH, $judul_pdf, $nama_sekolah, $rentang_ujian, $topMargin, $leftMargin, $printableW, $headerH) {
        $jumlah = count($section['rows']);

        $headerTop = $topMargin;
        if ($logoW > 0 && $logoH > 0) {
            $pdf->Image($logo_path, $leftMargin, $headerTop + ($headerH - $logoH) / 2, $logoW, $logoH, '', '', 'T', false, 300);
            $textX = $leftMargin + $logoW + 4;
            $textW = $printableW - $logoW - 4;
        } else {
            $textX = $leftMargin;
            $textW = $printableW;
        }

        // Baris 1: judul, huruf mengecil sendiri sampai muat di area teks.
        $fontJudul = 13.5;
        $pdf->SetFont('helvetica', 'B', $fontJudul);
        while ($fontJudul > 10.5 && $pdf->GetStringWidth($judul_pdf, 'helvetica', 'B', $fontJudul) > $textW) {
            $fontJudul -= 0.5;
            $pdf->SetFont('helvetica', 'B', $fontJudul);
        }
        $y = $headerTop + ($headerH - 18) / 2;
        $pdf->SetXY($textX, $y);
        $pdf->Cell($textW, 6.5, $judul_pdf, 0, 1, 'C');
        // Baris 2: sekolah + rentang tanggal.
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY($textX, $y + 6.5);
        $pdf->Cell($textW, 5.5, $nama_sekolah . ' - ' . $rentang_ujian, 0, 1, 'C');
        // Baris 3: kelas | jumlah murid.
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($textX, $y + 12);
        $subtitle = 'Kelas: ' . $section['kelas'] . '  |  Jumlah Murid: ' . $jumlah;
        if ($lanjutan) {
            $subtitle .= '  (lanjutan)';
        }
        $pdf->Cell($textW, 6, $subtitle, 0, 1, 'C');
        $pdf->SetY($headerTop + $headerH + 2);
    };

    $cetak_kepala_tabel = function () use ($pdf, $colNoW, $colNamaW, $colRuangW, $colSesiW, $tableHeaderH, $leftMargin) {
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetX($leftMargin);
        $pdf->Cell($colNoW, $tableHeaderH, 'No', 1, 0, 'C');
        $pdf->Cell($colNamaW, $tableHeaderH, 'Nama Murid', 1, 0, 'C');
        $pdf->Cell($colRuangW, $tableHeaderH, 'Ruang', 1, 0, 'C');
        $pdf->Cell($colSesiW, $tableHeaderH, 'Sesi Hari Pertama', 1, 0, 'C');
        $pdf->Ln();
    };

    $cetak_nomor_halaman = function () use ($pdf, &$pageno) {
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY(0, 285);
        $pdf->Cell(0, 5, 'Halaman ' . $pageno, 0, 0, 'C');
    };

    foreach ($sections as $section) {
        $rows = $section['rows'];
        $total = count($rows);
        // Satu kelas diusahakan muat 1 halaman: tinggi baris mengecil
        // mengikuti jumlah murid (35 murid -> 6,5 mm; 40 murid -> 5,5 mm),
        // minimal 5,5 mm supaya tetap terbaca. Kalau tetap tidak muat,
        // baru dipotong ke halaman berikut dengan tinggi baris normal.
        $rowh_sec = $rowh;
        $rows_per_page_sec = (int)floor($rowsAvailH / $rowh_sec);
        if ($total > 0) {
            $fit = floor(($rowsAvailH / $total) * 2) / 2;
            if ($fit >= 5.5 && $fit < $rowh_sec) {
                $rowh_sec = $fit;
                $rows_per_page_sec = $total;
            }
        }
        if ($rows_per_page_sec < 5) {
            $rows_per_page_sec = 5;
        }
        $fontRow_sec = $rowh_sec >= 7 ? 10 : ($rowh_sec >= 6 ? 9 : 8);
        $pages = empty($rows) ? [[]] : array_chunk($rows, $rows_per_page_sec);
        foreach ($pages as $pageidx => $pagerows) {
            $pdf->AddPage('P');
            $pageno++;
            $cetak_header($section, $pageidx > 0);
            $cetak_kepala_tabel();
            $pdf->SetFont('helvetica', '', $fontRow_sec);
            $no = ($pageidx * $rows_per_page_sec) + 1;
            if (empty($pagerows)) {
                $pdf->SetX($leftMargin);
                $pdf->Cell($printableW, $rowh_sec, 'Tidak ada murid pada kelas ini.', 1, 0, 'C');
                $pdf->Ln();
            } else {
                foreach ($pagerows as $r) {
                    $pdf->SetX($leftMargin);
                    $pdf->Cell($colNoW, $rowh_sec, (string)$no, 1, 0, 'C');
                    $pdf->Cell($colNamaW, $rowh_sec, format_string($r['nama']), 1, 0, 'L');
                    $pdf->Cell($colRuangW, $rowh_sec, format_string($r['ruang']), 1, 0, 'C');
                    $pdf->Cell($colSesiW, $rowh_sec, (string)$r['sesi'], 1, 0, 'C');
                    $pdf->Ln();
                    $no++;
                }
            }
            $cetak_nomor_halaman();
        }
    }

    $pdf->Output('daftar_murid_kelas_' . userdate(time(), '%Y%m%d_%H%M') . '.pdf', 'I');
    exit;
}

// ================= TAMPILAN HTML =================
echo $OUTPUT->header();
echo html_writer::tag('h3', 'Daftar Murid per Kelas');
echo html_writer::tag('p', 'Daftar ini dibaca dari hasil Generate Kartu terakhir (ruang dan sesi hari pertama sama seperti di kartu). '
    . 'Tidak ada generate ulang, jadi pembagiannya tidak berubah.');

if (empty($ujian_list)) {
    echo $OUTPUT->notification(
        'Belum ada data asesmen. Generate kartu ujian dulu di '
        . html_writer::link(new moodle_url('/local/jurnalmengajar/kartu_ujian.php'), 'kartu_ujian.php')
        . '.',
        'notifyproblem'
    );
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url]);
echo html_writer::start_tag('div', ['style' => 'margin-bottom:10px;']);

echo html_writer::label('Ujian: ', 'ujian');
echo html_writer::start_tag('select', ['name' => 'ujian', 'id' => 'ujian']);
foreach ($ujian_list as $u) {
    $key = $u->namaasesmen . '|' . $u->tanggal;
    $label = $u->namaasesmen . ' — ' . format_tanggal_indonesia(date('Y-m-d', (int)$u->tanggal));
    echo html_writer::tag('option', s($label), [
        'value' => $key,
        'selected' => ($key === $ujiankey ? 'selected' : null),
    ]);
}
echo html_writer::end_tag('select');
echo ' ';

echo html_writer::label('Kelas: ', 'kelas');
echo html_writer::start_tag('select', ['name' => 'kelas', 'id' => 'kelas']);
if ($isadmin) {
    echo html_writer::tag('option', 'Semua kelas', ['value' => 0, 'selected' => ($kelas_filter === 0 ? 'selected' : null)]);
}
foreach ($kelas_list as $k) {
    echo html_writer::tag('option', s($k->name), [
        'value' => $k->id,
        'selected' => ($kelas_filter === (int)$k->id ? 'selected' : null),
    ]);
}
echo html_writer::end_tag('select');
echo ' ';

echo html_writer::tag('button', 'Tampilkan', ['type' => 'submit', 'class' => 'btn btn-primary']);
echo ' ';
echo html_writer::tag('button', 'Ekspor PDF', [
    'type' => 'submit', 'name' => 'action', 'value' => 'pdf',
    'class' => 'btn btn-secondary', 'formtarget' => '_blank',
]);
echo html_writer::end_tag('div');
echo html_writer::end_tag('form');

if (empty($sections)) {
    echo $OUTPUT->notification('Tidak ada data untuk pilihan ini.', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('h4', 'DAFTAR PESERTA ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . s($tahun_ajaran));
echo html_writer::tag('p', s($nama_sekolah) . ' - ' . s($rentang_ujian));
foreach ($sections as $section) {
    echo html_writer::tag('h4', 'Kelas: ' . s($section['kelas']) . ' &nbsp;|&nbsp; Jumlah Murid: ' . count($section['rows']));
    echo html_writer::start_tag('table', ['class' => 'table table-bordered table-striped', 'style' => 'max-width:760px;']);
    echo html_writer::start_tag('tr');
    echo html_writer::tag('th', 'No', ['style' => 'width:50px;']);
    echo html_writer::tag('th', 'Nama Murid');
    echo html_writer::tag('th', 'Ruang', ['style' => 'width:130px; text-align:center;']);
    echo html_writer::tag('th', 'Sesi Hari Pertama', ['style' => 'width:130px;']);
    echo html_writer::end_tag('tr');
    $no = 1;
    foreach ($section['rows'] as $r) {
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', (string)$no);
        echo html_writer::tag('td', s($r['nama']));
        echo html_writer::tag('td', s($r['ruang']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', (string)$r['sesi']);
        echo html_writer::end_tag('tr');
        $no++;
    }
    if (empty($section['rows'])) {
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', 'Tidak ada murid pada kelas ini.', ['colspan' => 4]);
        echo html_writer::end_tag('tr');
    }
    echo html_writer::end_tag('table');
}

echo $OUTPUT->footer();
