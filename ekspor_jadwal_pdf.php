<?php
// Ekspor PDF jadwal warna-warni seperti tampilan FET.
// Khusus admin: jadwal semua guru (satu halaman per guru) dan
// jadwal semua kelas (satu halaman per kelas).
// Data membaca jadwal mengajar aktif, termasuk kolom mapel bila ada.
require('../../config.php');
require_once(__DIR__ . '/jadwal_acuan_lib.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/pdflib.php');

require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$jenis = optional_param('jenis', '', PARAM_ALPHA);
$semesterpilihan = optional_param('semester', 'Genap', PARAM_ALPHA);
$tahunajaran = optional_param('tahunajaran', '', PARAM_TEXT);
if ($semesterpilihan !== 'Ganjil' && $semesterpilihan !== 'Genap') {
    $semesterpilihan = 'Genap';
}
if (!preg_match('/^\d{4}\/\d{4}$/', $tahunajaran)) {
    // Bawaan dari Pengaturan plugin: Identitas Sekolah > Tahun Ajaran.
    $tahunajaran = trim((string) get_config('local_jurnalmengajar', 'tahun_ajaran'));
    if (!preg_match('/^\d{4}\/\d{4}$/', $tahunajaran)) {
        $tahun = (int) date('Y');
        $tahunajaran = ((int) date('n') >= 7)
            ? $tahun . '/' . ($tahun + 1)
            : ($tahun - 1) . '/' . $tahun;
    }
}
// Nama sekolah dari Pengaturan plugin: Identitas Sekolah > Nama Sekolah.
$namasekolah = trim((string) get_config('local_jurnalmengajar', 'nama_sekolah'));
if ($namasekolah === '') {
    $namasekolah = 'SMA NEGERI 2 KANDANGAN';
}

$PAGE->set_context($context);
$PAGE->set_url('/local/jurnalmengajar/ekspor_jadwal_pdf.php');
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Ekspor PDF Jadwal');
$PAGE->set_heading('Ekspor PDF Jadwal');

$jadwal = jurnalmengajar_get_jadwal_acuan();
$haris = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
$jammax = 11;

// Jam yang memang tidak dipakai pelajaran sama sekali (tanda -x-).
$jamlibur = [
    'Senin' => [1],              // Upacara.
    'Jumat' => [1, 2, 7, 8, 9, 10, 11],
];

// Palet warna kotak, dipilih tetap berdasarkan kelas/mapel.
$palet = [
    '#8ecae6', '#ffd166', '#7fe83a', '#ff4fc3', '#cdb4db', '#ffd6a5',
    '#a2d2ff', '#caffbf', '#fdffb6', '#ffc6ff', '#9b7ede', '#ffadad',
    '#95d5b2', '#ff9f1c', '#f28482', '#84a98c', '#e9c46a', '#3fd0c9',
    '#d9ed92', '#7bdcc3', '#7fc8e8', '#c3a6e8', '#f7a8c4', '#e07a5f',
];

function ekspor_jadwal_warna($kunci, $palet) {
    $hex = (isset($kunci[0]) && $kunci[0] === '#')
        ? $kunci
        : $palet[abs(crc32($kunci)) % count($palet)];
    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));
    // Teks sel selalu hitam; paletnya terang semua.
    return [$hex, '#000000'];
}

// Gambar satu halaman jadwal langsung dengan koordinat,
// supaya teks kotak gabungan benar-benar di tengah-tengah.
// $isi: [hari][jam] => ['teks' => baris-baris dipisah <br>, 'kunciwarna' => string]
function ekspor_jadwal_gambar($pdf, $judul, $subjudul, $isi, $haris, $jammax, $jamlibur, $palet) {
    $kiri = 10;
    $lebarjam = 25;
    $lebarkolom = (297 - 20 - $lebarjam) / 5;
    $tinggibaris = 11;

    // Judul empat baris di tengah.
    $baris = explode('|', $subjudul);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', 'B', 15);
    $pdf->Cell(0, 7, $judul, 0, 1, 'C');
    foreach ($baris as $i => $b) {
        if ($i === 0) {
            $pdf->SetFont('helvetica', 'B', 13);
            $pdf->Cell(0, 6, $b, 0, 1, 'C');
        } else if ($i === 1) {
            $pdf->SetFont('helvetica', 'B', 16);
            $pdf->Cell(0, 7, $b, 0, 1, 'C');
        } else {
            $pdf->SetFont('helvetica', '', 11);
            $pdf->Cell(0, 6, $b, 0, 1, 'C');
        }
    }
    $pdf->Ln(3);
    $atas = $pdf->GetY();

    // Kepala kolom hari.
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetXY($kiri, $atas);
    $pdf->Cell($lebarjam, $tinggibaris, '', 1, 0, 'C');
    foreach ($haris as $hari) {
        $pdf->Cell($lebarkolom, $tinggibaris, $hari, 1, 0, 'C');
    }

    // Label Jam 1..11.
    for ($jam = 1; $jam <= $jammax; $jam++) {
        $pdf->SetXY($kiri, $atas + $jam * $tinggibaris);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell($lebarjam, $tinggibaris, 'Jam ' . $jam, 1, 0, 'L');
    }

    // Kotak isi per hari, jam berurutan dengan isi sama digabung.
    foreach ($haris as $idx => $hari) {
        $x = $kiri + $lebarjam + $idx * $lebarkolom;
        $jam = 1;
        while ($jam <= $jammax) {
            $teks = $isi[$hari][$jam]['teks'] ?? null;
            $panjang = 1;
            if ($teks !== null) {
                while ($jam + $panjang <= $jammax
                        && ($isi[$hari][$jam + $panjang]['teks'] ?? null) === $teks) {
                    $panjang++;
                }
            }
            $y = $atas + $jam * $tinggibaris;
            $tinggi = $panjang * $tinggibaris;

            if ($teks !== null) {
                [$bg, $fg] = ekspor_jadwal_warna($isi[$hari][$jam]['kunciwarna'], $palet);
                $pdf->SetFillColor(
                    hexdec(substr($bg, 1, 2)),
                    hexdec(substr($bg, 3, 2)),
                    hexdec(substr($bg, 5, 2))
                );
                $pdf->Rect($x, $y, $lebarkolom, $tinggi, 'DF');
                $pdf->SetTextColor(
                    hexdec(substr($fg, 1, 2)),
                    hexdec(substr($fg, 3, 2)),
                    hexdec(substr($fg, 5, 2))
                );
                // Teks polos beberapa baris, baris pertama bold.
                $baristeks = preg_split('/<br>|<hr>/', $teks);
                $baristeks = array_map(function ($b) {
                    return html_entity_decode(strip_tags($b), ENT_QUOTES, 'UTF-8');
                }, $baristeks);
                $pdf->SetFont('helvetica', '', 10);
                $tinggiteks = 0;
                foreach ($baristeks as $b) {
                    $tinggiteks += max(4.5, $pdf->getStringHeight($lebarkolom - 2, $b));
                }
                $yteks = $y + max(0, ($tinggi - $tinggiteks) / 2);
                foreach ($baristeks as $i => $b) {
                    $pdf->SetFont('helvetica', 'B', 10);
                    $h = max(4.5, $pdf->getStringHeight($lebarkolom - 2, $b));
                    $pdf->SetXY($x + 1, $yteks);
                    $pdf->MultiCell($lebarkolom - 2, $h, $b, 0, 'C');
                    $yteks += $h;
                }
            } else {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect($x, $y, $lebarkolom, $tinggi, 'DF');
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFont('helvetica', 'B', 10);
                $tanda = in_array($jam, $jamlibur[$hari] ?? []) ? '-x-' : '---';
                $pdf->SetXY($x, $y + ($tinggi - 5) / 2);
                $pdf->Cell($lebarkolom, 5, $tanda, 0, 0, 'C');
            }
            $jam += $panjang;
        }
    }
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetXY($kiri, $atas + ($jammax + 1) * $tinggibaris + 2);
}

if ($jenis !== 'guru' && $jenis !== 'kelas') {
    // Halaman pilihan, khusus admin.
    echo $OUTPUT->header();

    $tanpamapel = 0;
    foreach ($jadwal as $j) {
        if (trim($j['mapel'] ?? '') === '') {
            $tanpamapel++;
        }
    }

    echo '<p>Ekspor jadwal mengajar yang sedang aktif menjadi PDF warna-warni'
        . ' seperti tampilan FET, satu halaman per guru atau per kelas.</p>';

    if ($tanpamapel > 0) {
        echo $OUTPUT->notification(
            'Ada ' . $tanpamapel . ' jam pelajaran yang mapelnya kosong. '
            . 'Import ulang CSV acuan yang ada kolom mapelnya supaya nama mapel ikut tampil.',
            'notifywarning'
        );
    }

    // Judul semester dipilih di sini, bukan dari tanggal ekspor,
    // karena jadwal semester berikutnya sering diekspor lebih awal.
    echo '<div class="card" style="max-width:640px;">';
    echo '<div class="card-body">';
    echo '<form method="get">';
    echo '<div class="form-row">';
    echo '<div class="form-group col-md-6">';
    echo '<label for="semester">Semester</label>';
    echo html_writer::select(
        ['Ganjil' => 'Ganjil', 'Genap' => 'Genap'],
        'semester',
        $semesterpilihan,
        null,
        ['class' => 'form-control', 'id' => 'semester']
    );
    echo '</div>';
    echo '<div class="form-group col-md-6">';
    echo '<label for="tahunajaran">Tahun Ajaran</label>';
    echo html_writer::empty_tag('input', [
        'type' => 'text',
        'name' => 'tahunajaran',
        'id' => 'tahunajaran',
        'value' => $tahunajaran,
        'class' => 'form-control',
    ]);
    echo '<small class="form-text text-muted">Diambil dari Pengaturan plugin, '
        . 'bisa diubah di sini bila perlu.</small>';
    echo '</div>';
    echo '</div>';
    echo '<div class="mt-2">';
    echo '<button type="submit" name="jenis" value="guru" class="btn btn-primary mr-2">'
        . 'Ekspor PDF Jadwal Semua Guru</button>';
    echo '<button type="submit" name="jenis" value="kelas" class="btn btn-success">'
        . 'Ekspor PDF Jadwal Semua Kelas</button>';
    echo '</div>';
    echo '</form>';
    echo '</div>';
    echo '</div>';

    echo $OUTPUT->footer();
    exit;
}

// Jenis kelamin guru untuk sapaan Bpk/Ibu, dari field profil gender.
$jeniskelamin = [];
if ($jenis === 'guru') {
    $sqljk = "SELECT u.id, jk.data AS jk
              FROM {user} u
              LEFT JOIN {user_info_data} jk
                   ON jk.userid = u.id
                  AND jk.fieldid = (
                      SELECT id FROM {user_info_field} WHERE shortname = 'gender'
                  )";
    foreach ($DB->get_records_sql($sqljk) as $r) {
        $jeniskelamin[$r->id] = strtolower(trim((string) $r->jk));
    }
}
function ekspor_jadwal_sapaan($jk) {
    if ($jk === 'p' || $jk === 'f' || strpos($jk, 'perempuan') !== false) {
        return 'Ibu ';
    }
    if ($jk === 'l' || $jk === 'm' || strpos($jk, 'laki') !== false) {
        return 'Bapak ';
    }
    return '';
}

// Warna unik: satu kelas satu warna (PDF guru), satu mapel satu
// warna (PDF kelas). Palet 24 warna, kelas ada 21 dan mapel 22,
// jadi tidak ada warna yang dipakai dua kelas/mapel berbeda.
$daftarkelas = [];
$daftarmapel = [];
foreach ($jadwal as $j) {
    $daftarkelas[$j['kelas']] = true;
    if (trim($j['mapel'] ?? '') !== '') {
        $daftarmapel[trim($j['mapel'])] = true;
    }
}
$daftarkelas = array_keys($daftarkelas);
usort($daftarkelas, function ($a, $b) {
    $tingkat = ['X' => 1, 'XI' => 2, 'XII' => 3];
    $pa = explode('-', $a);
    $pb = explode('-', $b);
    $ta = $tingkat[$pa[0]] ?? 9;
    $tb = $tingkat[$pb[0]] ?? 9;
    return $ta !== $tb ? $ta <=> $tb : strcasecmp($a, $b);
});
$daftarmapel = array_keys($daftarmapel);
sort($daftarmapel, SORT_STRING | SORT_FLAG_CASE);
$warnakelas = [];
foreach ($daftarkelas as $i => $kelas) {
    $warnakelas[$kelas] = $palet[$i % count($palet)];
}
$warnamapel = [];
foreach ($daftarmapel as $i => $mapel) {
    $warnamapel[$mapel] = $palet[$i % count($palet)];
}

// Kelompokkan data.
$kelompok = [];   // kunci => ['nama' => ..., 'isi' => [hari][jam] => [...]]
foreach ($jadwal as $j) {
    $hari = $j['hari'];
    $jam = (int) $j['jamke'];
    if (!in_array($hari, $haris) || $jam < 1 || $jam > $jammax) {
        continue;
    }
    $mapel = trim($j['mapel'] ?? '');

    if ($jenis === 'guru') {
        $kunci = $j['userid'];
        $nama = ekspor_jadwal_sapaan($jeniskelamin[$j['userid']] ?? '') . $j['lastname'];
        $teks = '<b>' . s($j['kelas']) . '</b>'
            . ($mapel !== '' ? '<br>' . s($mapel) : '');
        $kunciwarna = $warnakelas[$j['kelas']] ?? $j['kelas'];
    } else {
        $kunci = $j['kelas'];
        $nama = $j['kelas'];
        $teks = ($mapel !== '' ? '<b>' . s($mapel) . '</b><br>' : '')
            . s($j['lastname']);
        $kunciwarna = $mapel !== '' ? ($warnamapel[$mapel] ?? $mapel) : $j['lastname'];
    }

    if (!isset($kelompok[$kunci])) {
        // Kunci urut tanpa sapaan Bapak/Ibu, supaya urutan abjad
        // mengikuti nama gurunya, bukan sapaannya.
        $kunciurut = $jenis === 'guru' ? $j['lastname'] : $nama;
        $kelompok[$kunci] = ['nama' => $nama, 'kunciurut' => $kunciurut, 'isi' => []];
    }

    if (isset($kelompok[$kunci]['isi'][$hari][$jam])) {
        // Dua pelajaran sejajar, misalnya Agama Islam dan Kristen
        // di kelas yang sama pada jam yang sama: tampilkan keduanya.
        $lama = $kelompok[$kunci]['isi'][$hari][$jam]['teks'];
        if (strpos($lama, $teks) === false) {
            $kelompok[$kunci]['isi'][$hari][$jam]['teks'] = $lama . '<hr>' . $teks;
        }
    } else {
        $kelompok[$kunci]['isi'][$hari][$jam] = [
            'teks' => $teks,
            'kunciwarna' => $kunciwarna,
        ];
    }
}

uasort($kelompok, function ($a, $b) {
    return strcasecmp($a['kunciurut'], $b['kunciurut']);
});

// Kelas pdf dari pdflib Moodle, sama seperti kartu_ujian.php.
$pdf = new pdf('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('SMAN 2 Kandangan');
$pdf->SetTitle($jenis === 'guru' ? 'Jadwal Semua Guru' : 'Jadwal Semua Kelas');
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

foreach ($kelompok as $g) {
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 10);
    // Keterangan semester dari pilihan di halaman ekspor.
    $semester = 'Semester ' . $semesterpilihan . ' Tahun Ajaran ' . $tahunajaran;
    $judulhalaman = $jenis === 'guru' ? 'Jadwal Mengajar' : 'Jadwal Pelajaran Kelas';

    ekspor_jadwal_gambar(
        $pdf,
        mb_strtoupper($namasekolah, 'UTF-8'),
        $judulhalaman . '|'
            . ($jenis === 'guru' ? mb_strtoupper($g['nama'], 'UTF-8') : $g['nama'])
            . '|' . $semester,
        $g['isi'],
        $haris,
        $jammax,
        $jamlibur,
        $palet
    );

    // Total jam mengajar di bawah tabel sebelah kiri (PDF guru),
    // keterangan waktu ekspor sebelah kanan, satu baris yang sama.
    if ($jenis === 'guru') {
        $totaljam = 0;
        foreach ($g['isi'] as $perhari) {
            $totaljam += count($perhari);
        }
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(0, 0, 0);
        $y = $pdf->GetY();
        $pdf->SetXY(10, $y);
        $pdf->Cell(80, 6, 'Total Jam Mengajar: ' . $totaljam . ' JP', 0, 0, 'L');
        $pdf->SetXY(10, $y);
    }

    // Keterangan waktu ekspor di bawah tabel, tiap halaman.
    $bulanindo = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $diekspor = 'Diekspor tanggal: ' . date('j') . ' ' . $bulanindo[(int) date('n')]
        . ' ' . date('Y') . ' pukul ' . date('H.i') . ' WITA';
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(108, 117, 125);
    $pdf->Cell(0, 6, $diekspor, 0, 1, 'R');
    $pdf->SetTextColor(0, 0, 0);
}

$namafile = ($jenis === 'guru' ? 'jadwal-semua-guru-' : 'jadwal-semua-kelas-')
    . date('Ymd_Hi') . '.pdf';
$pdf->Output($namafile, 'D');
