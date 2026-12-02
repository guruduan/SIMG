<?php
// Daftar Murid per Ruang per Sesi (sesi awal, tetap seperti di kartu).
//
// Membaca data yang SUDAH tersimpan saat Generate Kartu di kartu_ujian.php
// (tabel local_jurnalmengajar_asesmen + local_jurnalmengajar_asesmen_peserta),
// bukan generate ulang — jadi pembagiannya sama persis dengan kartu yang
// sudah dicetak, termasuk pada mode random. Satu asesmen = satu pasangan
// (sesi awal, ruang); murid di dalamnya diurutkan menurut nomor meja.
//
// Dibuat 26 Nov 2026; revisi header PDF 26 Nov 2026 (logo rata tengah
// vertikal, judul rata tengah di area kanan logo, judul 3 baris ASAS Ganjil);
// revisi 26 Nov 2026: dua sesi berdampingan per ruang per halaman
// (kiri-kanan), kolom No Meja | Nama Murid | Kelas.
// Pasang ke:
//   /var/www/html/moodle/local/jurnalmengajar/daftar_murid_ruang.php

require(__DIR__ . '/../../config.php');
require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/daftar_murid_ruang.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Daftar Murid per Ruang per Sesi');
$PAGE->set_heading('Daftar Murid per Ruang per Sesi');

global $DB, $CFG;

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
$ruang_filter = optional_param('ruang', '', PARAM_TEXT);
$sesi_filter = optional_param('sesi', 0, PARAM_INT);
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

// ===== ambil asesmen (= pasangan sesi awal + ruang) untuk ujian terpilih =====
$asesmen_list = [];
$sections = [];
$rentang_ujian = '';
if ($nama_ujian !== '' && $tanggal_mulai > 0) {
    $asesmen_list = array_values($DB->get_records_sql("
        SELECT *
          FROM {local_jurnalmengajar_asesmen}
         WHERE namaasesmen = :nama
           AND tanggal = :tanggal
      ORDER BY sesi ASC, ruang ASC
    ", ['nama' => $nama_ujian, 'tanggal' => $tanggal_mulai]));

    // Urutkan ruang secara natural ("Ruang 2" sebelum "Ruang 10").
    usort($asesmen_list, function ($a, $b) {
        if ((int)$a->sesi !== (int)$b->sesi) {
            return (int)$a->sesi - (int)$b->sesi;
        }
        return strnatcmp((string)$a->ruang, (string)$b->ruang);
    });

    // Rentang tanggal ujian dari jadwal (min..max), fallback tanggal mulai.
    $rentang_ujian = format_tanggal_indonesia(date('Y-m-d', $tanggal_mulai));
    $asesmen_ids = array_map(function ($a) {
        return (int)$a->id;
    }, $asesmen_list);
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
    }

    foreach ($asesmen_list as $asesmen) {
        if ($ruang_filter !== '' && (string)$asesmen->ruang !== $ruang_filter) {
            continue;
        }
        if ($sesi_filter > 0 && (int)$asesmen->sesi !== $sesi_filter) {
            continue;
        }
        // Dedup per murid (pola yang sama dengan berita_acara.php).
        $peserta = $DB->get_records_sql("
            SELECT p.*, u.lastname, c.name AS kelas
              FROM (
                    SELECT userid, asesmenid, MIN(id) AS minid
                      FROM {local_jurnalmengajar_asesmen_peserta}
                  GROUP BY userid, asesmenid
                   ) d
              JOIN {local_jurnalmengajar_asesmen_peserta} p ON p.id = d.minid
              JOIN {user} u ON u.id = p.userid
         LEFT JOIN {cohort} c ON c.id = p.kelasid
             WHERE p.asesmenid = :asesmenid
          ORDER BY p.nomeja ASC, u.lastname ASC
        ", ['asesmenid' => $asesmen->id]);
        $sections[] = [
            'asesmen' => $asesmen,
            'peserta' => array_values($peserta),
        ];
    }
}

// Daftar pilihan filter ruang / sesi (dari ujian terpilih, sebelum filter).
$pilihan_ruang = [];
$pilihan_sesi = [];
foreach ($asesmen_list as $a) {
    if (!in_array((string)$a->ruang, $pilihan_ruang, true)) {
        $pilihan_ruang[] = (string)$a->ruang;
    }
    if (!in_array((int)$a->sesi, $pilihan_sesi, true)) {
        $pilihan_sesi[] = (int)$a->sesi;
    }
}
usort($pilihan_ruang, 'strnatcmp');
sort($pilihan_sesi, SORT_NUMERIC);

// ================= ACTION: EKSPOR PDF =================
if ($action === 'pdf') {
    if (empty($sections)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Tidak ada data untuk diekspor. Pilih ujian, ruang, dan sesi terlebih dahulu.', 'notifyproblem');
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

    $rowh = 7; // tinggi baris normal; mengecil otomatis bila satu halaman hampir penuh
    $tableHeaderH = 8;
    $subHeaderH = 7; // baris "Sesi Hari Pertama: N (M murid)" di atas tiap tabel
    $headerH = 26;
    $usableH = 297 - $topMargin - $bottomMargin;
    // Tinggi yang tersedia untuk baris murid di satu halaman (di bawah kepala
    // tabel, di atas nomor halaman): 285 - (12 + 26 + 2 + 7 + 8) = 230 mm.
    $rowsAvailH = 285 - ($topMargin + $headerH + 2 + $subHeaderH + $tableHeaderH);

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

    // Header tiap halaman daftar (revisi 26 Nov 2026):
    // - Logo di kiri, rata tengah vertikal terhadap blok 3 baris judul.
    // - Ketiga baris judul rata tengah di area selebar sisa halaman di
    //   kanan logo, BUKAN selebar halaman penuh — sebelumnya judul yang
    //   panjang (Cell lebar 0) menabrak area logo dan tidak sejajar.
    // - Judul baris 1 memakai wording tetap ASAS Ganjil (Edho, 26 Nov 2026).
    $judul_pdf = 'DAFTAR PESERTA ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran;
    $cetak_header = function ($ruang) use ($pdf, $logo_path, $logoW, $logoH, $judul_pdf, $nama_sekolah, $rentang_ujian, $topMargin, $leftMargin, $printableW, $headerH) {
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
        // Baris 3: ruang (sesi ditulis di sub-judul tiap tabel).
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($textX, $y + 12);
        $pdf->Cell($textW, 6, 'Ruang: ' . $ruang, 0, 1, 'C');
        $pdf->SetY($headerTop + $headerH + 2);
    };

    // Gambar satu tabel sesi (kolom: No Meja | Nama Murid | Kelas) di posisi
    // $x dengan lebar $tableW. Lebar kolom menyesuaikan: tabel selebar penuh
    // (satu sesi di halaman) lebih lega daripada tabel setengah halaman.
    $render_tabel_sesi = function ($section, $x, $tableW, $rowh_t, $fontRow_t) use ($pdf, $tableHeaderH, $subHeaderH) {
        $rows = $section['peserta'];
        $asesmen = $section['asesmen'];
        if ($tableW > 150) {
            $colMejaW = 14;
            $colKelasW = 52;
        } else {
            $colMejaW = 12;
            $colKelasW = 25;
        }
        $colNamaW = $tableW - $colMejaW - $colKelasW;

        // Sub-judul tabel.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY($x, $pdf->GetY());
        $pdf->Cell($tableW, $subHeaderH, 'Sesi Hari Pertama: ' . $asesmen->sesi . '  (' . count($rows) . ' murid)', 0, 1, 'C');
        // Kepala tabel.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetX($x);
        $pdf->Cell($colMejaW, $tableHeaderH, 'Meja', 1, 0, 'C');
        $pdf->Cell($colNamaW, $tableHeaderH, 'Nama Murid', 1, 0, 'C');
        $pdf->Cell($colKelasW, $tableHeaderH, 'Kelas', 1, 0, 'C');
        $pdf->Ln();
        // Baris murid (urut nomor meja; nomor meja = nomor urut).
        $pdf->SetFont('helvetica', '', $fontRow_t);
        if (empty($rows)) {
            $pdf->SetX($x);
            $pdf->Cell($tableW, $rowh_t, 'Tidak ada murid pada sesi ini.', 1, 0, 'C');
            $pdf->Ln();
        } else {
            foreach ($rows as $p) {
                $pdf->SetX($x);
                $pdf->Cell($colMejaW, $rowh_t, (string)$p->nomeja, 1, 0, 'C');
                $pdf->Cell($colNamaW, $rowh_t, format_string($p->lastname), 1, 0, 'L');
                $pdf->Cell($colKelasW, $rowh_t, format_string($p->kelas ?? ''), 1, 0, 'C');
                $pdf->Ln();
            }
        }
    };

    $cetak_nomor_halaman = function () use ($pdf, &$pageno) {
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY(0, 285);
        $pdf->Cell(0, 5, 'Halaman ' . $pageno, 0, 0, 'C');
    };

    // Kelompokkan daftar per ruang, lalu pasangkan sesinya dua-dua dalam
    // satu halaman: sesi ganjil di kiri, sesi genap di kanan (26 Nov 2026).
    // Satu ruang 7 sesi jadi 4 halaman, bukan 7 halaman.
    $by_ruang = [];
    foreach ($sections as $sec) {
        $by_ruang[(string)$sec['asesmen']->ruang][] = $sec;
    }
    uksort($by_ruang, 'strnatcmp');

    foreach ($by_ruang as $ruang => $secs) {
        usort($secs, function ($a, $b) {
            return (int)$a['asesmen']->sesi - (int)$b['asesmen']->sesi;
        });
        $pairs = array_chunk($secs, 2);
        foreach ($pairs as $pair) {
            // Tinggi baris mengikuti tabel yang paling panjang di halaman ini
            // (35 murid -> 6,5 mm; 40 murid -> 5,5 mm), minimal 5 mm.
            $maxRows = 0;
            foreach ($pair as $ps) {
                $maxRows = max($maxRows, count($ps['peserta']));
            }
            $rowh_pg = $rowh;
            if ($maxRows > 0) {
                $fit = floor(($rowsAvailH / $maxRows) * 2) / 2;
                if ($fit >= 5 && $fit < $rowh_pg) {
                    $rowh_pg = $fit;
                }
            }
            $fontRow_pg = $rowh_pg >= 7 ? 10 : ($rowh_pg >= 6 ? 9 : 8);

            $pdf->AddPage('P');
            $pageno++;
            $cetak_header($ruang);
            $tableTopY = $topMargin + $headerH + 2;
            if (count($pair) === 1) {
                // Sesi ganjil terakhir (atau filter satu sesi): satu tabel
                // selebar halaman.
                $pdf->SetY($tableTopY);
                $render_tabel_sesi($pair[0], $leftMargin, $printableW, $rowh_pg, $fontRow_pg);
            } else {
                $gap = 6;
                $tableW = ($printableW - $gap) / 2; // 90 mm
                $pdf->SetY($tableTopY);
                $render_tabel_sesi($pair[0], $leftMargin, $tableW, $rowh_pg, $fontRow_pg);
                $pdf->SetY($tableTopY);
                $render_tabel_sesi($pair[1], $leftMargin + $tableW + $gap, $tableW, $rowh_pg, $fontRow_pg);
            }
            $cetak_nomor_halaman();
        }
    }

    $pdf->Output('daftar_murid_ruang_' . userdate(time(), '%Y%m%d_%H%M') . '.pdf', 'I');
    exit;
}

// ================= TAMPILAN HTML =================
echo $OUTPUT->header();
echo html_writer::tag('h3', 'Daftar Murid per Ruang per Sesi');
echo html_writer::tag('p', 'Daftar ini dibaca dari hasil Generate Kartu terakhir (sesi awal, sama seperti di kartu). '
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

echo html_writer::label('Ruang: ', 'ruang');
echo html_writer::start_tag('select', ['name' => 'ruang', 'id' => 'ruang']);
echo html_writer::tag('option', 'Semua ruang', ['value' => '', 'selected' => ($ruang_filter === '' ? 'selected' : null)]);
foreach ($pilihan_ruang as $r) {
    echo html_writer::tag('option', s($r), [
        'value' => $r,
        'selected' => ($ruang_filter === $r ? 'selected' : null),
    ]);
}
echo html_writer::end_tag('select');
echo ' ';

echo html_writer::label('Sesi: ', 'sesi');
echo html_writer::start_tag('select', ['name' => 'sesi', 'id' => 'sesi']);
echo html_writer::tag('option', 'Semua sesi', ['value' => 0, 'selected' => ($sesi_filter === 0 ? 'selected' : null)]);
foreach ($pilihan_sesi as $s) {
    echo html_writer::tag('option', 'Sesi ' . $s, [
        'value' => $s,
        'selected' => ($sesi_filter === $s ? 'selected' : null),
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
// Pratinjau mengikuti PDF: dua sesi berdampingan per ruang.
$by_ruang_html = [];
foreach ($sections as $sec) {
    $by_ruang_html[(string)$sec['asesmen']->ruang][] = $sec;
}
uksort($by_ruang_html, 'strnatcmp');
foreach ($by_ruang_html as $ruang => $secs) {
    usort($secs, function ($a, $b) {
        return (int)$a['asesmen']->sesi - (int)$b['asesmen']->sesi;
    });
    echo html_writer::tag('h4', 'Ruang: ' . s($ruang));
    foreach (array_chunk($secs, 2) as $pair) {
        echo html_writer::start_tag('div', ['style' => 'display:flex; gap:16px; margin-bottom:16px;']);
        foreach ($pair as $section) {
            $asesmen = $section['asesmen'];
            $peserta = $section['peserta'];
            echo html_writer::start_tag('div', ['style' => 'flex:1;']);
            echo html_writer::tag('h5', 'Sesi Hari Pertama: ' . (int)$asesmen->sesi . ' &nbsp;|&nbsp; Jumlah Murid: ' . count($peserta));
            echo html_writer::start_tag('table', ['class' => 'table table-bordered table-striped', 'style' => 'width:100%;']);
            echo html_writer::start_tag('tr');
            echo html_writer::tag('th', 'Meja', ['style' => 'width:70px; text-align:center;']);
            echo html_writer::tag('th', 'Nama Murid');
            echo html_writer::tag('th', 'Kelas', ['style' => 'width:80px; text-align:center;']);
            echo html_writer::end_tag('tr');
            foreach ($peserta as $p) {
                echo html_writer::start_tag('tr');
                echo html_writer::tag('td', (string)$p->nomeja, ['style' => 'text-align:center;']);
                echo html_writer::tag('td', s($p->lastname));
                echo html_writer::tag('td', s($p->kelas ?? ''), ['style' => 'text-align:center;']);
                echo html_writer::end_tag('tr');
            }
            if (empty($peserta)) {
                echo html_writer::start_tag('tr');
                echo html_writer::tag('td', 'Tidak ada murid pada sesi ini.', ['colspan' => 3]);
                echo html_writer::end_tag('tr');
            }
            echo html_writer::end_tag('table');
            echo html_writer::end_tag('div');
        }
        echo html_writer::end_tag('div');
    }
}

echo $OUTPUT->footer();
