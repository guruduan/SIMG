<?php
// Perkembangan Nilai Murid — local/jurnalmengajar
// Guru melihat nilai rapor murid yang diajarnya antar-semester, dari
// data upload leger wali kelas (catatan_walikelas.php) yang tersimpan
// di mdl_local_jurnalmengajar_nilairapor
// (buat-tabel-nilai-rapor.sql, dijalankan sekali di database moodle2).
//
// Hak akses:
//   - Admin Moodle: semua kelas dan mata pelajaran.
//   - Wali kelas: semua mata pelajaran di kelas yang diwalikan.
//   - Guru mata pelajaran: hanya kelas + mata pelajaran yang pernah
//     dia ajar menurut jurnal mengajar tahun ajaran berjalan
//     (tabel local_jurnalmengajar: userid, kelas=cohortid,
//     matapelajaran). Fisika/Kimia/Biologi kelas X mengarah ke nilai
//     IPA, Sejarah/Sosiologi/Ekonomi/Geografi ke IPS, karena leger
//     kelas X masih gabungan.
//   - Murid tidak bisa membuka halaman ini (capability view guru).
//
// Nama murid ditampilkan apa adanya dari leger.

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');

require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:view', $context);

global $DB, $USER, $PAGE, $OUTPUT;

$judul = 'Perkembangan Nilai Murid';
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/perkembangan_nilai.php'));
$PAGE->set_title($judul);
$PAGE->set_heading($judul);

if (!$DB->get_manager()->table_exists('local_jurnalmengajar_nilairapor')) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading($judul, 2);
    echo $OUTPUT->notification(
        'Tabel nilai rapor belum dibuat. Jalankan buat-tabel-nilai-rapor.sql di database moodle2, '
        . 'lalu wali kelas upload leger di halaman Catatan Wali Kelas.',
        'notifywarning'
    );
    echo $OUTPUT->footer();
    exit;
}

// ---------- Tahun ajaran berjalan ----------
$tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
if (is_string($tahunajaran_config) && preg_match('/^(\d{4})\/\d{4}$/', $tahunajaran_config, $m)) {
    $tahunajaran = $tahunajaran_config;
    $tahunmulai = (int)$m[1];
} else {
    $bulan_ini = (int)date('n');
    $tahunmulai = ($bulan_ini >= 7) ? (int)date('Y') : (int)date('Y') - 1;
    $tahunajaran = $tahunmulai . '/' . ($tahunmulai + 1);
}

// ---------- Pasangan kelas + mata pelajaran yang boleh dilihat ----------
// $boleh['X-C']['IPA'] = true
$boleh = [];
$admin = is_siteadmin();
$kelaswaliid = (int)jurnalmengajar_get_kelas_wali($USER->id);
$kelaswali = '';
if ($kelaswaliid) {
    $kelaswali = (string)$DB->get_field('cohort', 'name', ['id' => $kelaswaliid]);
}

// Semua pasangan yang datanya ada.
$semua = $DB->get_records_sql(
    "SELECT DISTINCT CONCAT(kelas, '|', matapelajaran) AS id, kelas, matapelajaran
       FROM {local_jurnalmengajar_nilairapor}
      ORDER BY kelas ASC, matapelajaran ASC"
);
foreach ($semua as $s) {
    if ($admin || ($kelaswali !== '' && $s->kelas === $kelaswali)) {
        $boleh[$s->kelas][$s->matapelajaran] = true;
    }
}

// Guru mata pelajaran: dari jurnal mengajar tahun ajaran berjalan.
if (!$admin) {
    $dari = strtotime($tahunmulai . '-07-01 00:00:00');
    $jurnals = $DB->get_records_sql(
        "SELECT DISTINCT CONCAT(kelas, '|', matapelajaran) AS id, kelas, matapelajaran
           FROM {local_jurnalmengajar}
          WHERE userid = ? AND timecreated >= ?",
        [(int)$USER->id, $dari]
    );
    // Peta mata pelajaran jurnal -> mata pelajaran leger.
    $petamapel = function($mapel) {
        $k = strtolower(trim((string)$mapel));
        $k = preg_replace('/\s+/', ' ', $k);
        $hasil = [trim((string)$mapel)];
        if (in_array($k, ['fisika', 'kimia', 'biologi'], true)) {
            $hasil[] = 'IPA';
        }
        if (in_array($k, ['sejarah', 'sosiologi', 'ekonomi', 'geografi'], true)) {
            $hasil[] = 'IPS';
        }
        if (strpos($k, 'pendidikan agama islam') === 0) {
            $hasil[] = 'Pendidikan Agama Islam dan Budi Pekerti';
        }
        if (strpos($k, 'pendidikan agama kristen') === 0) {
            $hasil[] = 'Pendidikan Agama Kristen dan Budi Pekerti';
        }
        if ($k === 'matematika') {
            $hasil[] = 'Matematika Umum';
        }
        if ($k === 'matematika lanjut' || $k === 'matematika tingkat lanjut') {
            $hasil[] = 'Matematika Tingkat Lanjut';
        }
        if (strpos($k, 'seni budaya') === 0) {
            $hasil[] = 'Seni Budaya dan Prakarya';
            $hasil[] = 'Seni Budaya';
        }
        if (strpos($k, 'muatan lokal') === 0) {
            $hasil[] = 'Muatan Lokal Potensi Daerah';
        }
        return $hasil;
    };
    foreach ($jurnals as $j) {
        $namakelas = '';
        if (is_numeric($j->kelas)) {
            $namakelas = (string)$DB->get_field('cohort', 'name', ['id' => (int)$j->kelas]);
        } else {
            $namakelas = trim((string)$j->kelas);
        }
        if ($namakelas === '') {
            continue;
        }
        foreach ($petamapel($j->matapelajaran) as $mapelleger) {
            if (isset($semua)) {
                foreach ($semua as $s) {
                    if ($s->kelas === $namakelas && $s->matapelajaran === $mapelleger) {
                        $boleh[$namakelas][$mapelleger] = true;
                    }
                }
            }
        }
    }
}
ksort($boleh);
foreach ($boleh as $k => $v) {
    ksort($boleh[$k]);
}

$kelasdipilih = optional_param('kelas', '', PARAM_TEXT);
$mapeldipilih = optional_param('mapel', '', PARAM_TEXT);
$nisdipilih = optional_param('nis', '', PARAM_TEXT);
$unduh = optional_param('unduh', '', PARAM_ALPHA);

if ($kelasdipilih === '' || !isset($boleh[$kelasdipilih])) {
    $kelasdipilih = $boleh ? array_key_first($boleh) : '';
}
if ($kelasdipilih !== ''
        && ($mapeldipilih === '' || !isset($boleh[$kelasdipilih][$mapeldipilih]))) {
    $mapeldipilih = array_key_first($boleh[$kelasdipilih]);
}

// ---------- Data kelas + mata pelajaran terpilih ----------
$semesterurut = [];
$murid = []; // nis => ['nama'=>, 'nilai'=>[kuncisemester=>nilai]]
if ($kelasdipilih !== '' && $mapeldipilih !== '') {
    $rows = $DB->get_records('local_jurnalmengajar_nilairapor', [
        'kelas' => $kelasdipilih,
        'matapelajaran' => $mapeldipilih,
    ], 'nama ASC');
    foreach ($rows as $r) {
        $kunci = $r->tahunajaran . '|' . $r->semester;
        $semesterurut[$kunci] = $r->semester . ' ' . $r->tahunajaran;
        if (!isset($murid[$r->nis])) {
            $murid[$r->nis] = ['nama' => $r->nama, 'nilai' => []];
        }
        $murid[$r->nis]['nilai'][$kunci] = (float)$r->nilai;
    }
    uksort($semesterurut, function($a, $b) {
        list($ta, $sa) = explode('|', $a);
        list($tb, $sb) = explode('|', $b);
        if ($ta !== $tb) {
            return strcmp($ta, $tb);
        }
        return ($sa === 'Ganjil' ? 0 : 1) <=> ($sb === 'Ganjil' ? 0 : 1);
    });
    // Kolom semester berikutnya ditampilkan kosong dari sekarang,
    // supaya susunan tabel siap sebelum legernya diupload wali kelas.
    if ($semesterurut) {
        $kunciterakhir = array_key_last($semesterurut);
        list($tahunakhir, $semesterakhir) = explode('|', $kunciterakhir);
        if ($semesterakhir === 'Ganjil') {
            $kunciberikut = $tahunakhir . '|Genap';
            $labelberikut = 'Genap ' . $tahunakhir;
        } else {
            list($awaltahun, $akhirtahun) = array_map('intval', explode('/', $tahunakhir));
            $tahunberikut = ($awaltahun + 1) . '/' . ($akhirtahun + 1);
            $kunciberikut = $tahunberikut . '|Ganjil';
            $labelberikut = 'Ganjil ' . $tahunberikut;
        }
        if (!isset($semesterurut[$kunciberikut])) {
            $semesterurut[$kunciberikut] = $labelberikut;
        }
    }
    uasort($murid, function($a, $b) {
        return strcasecmp($a['nama'], $b['nama']);
    });
}
$kuncisemester = array_keys($semesterurut);

// ---------- Unduh CSV ----------
if ($unduh === 'csv' && $murid) {
    $namafile = 'perkembangan-nilai-' . strtolower($kelasdipilih) . '-'
        . preg_replace('/[^a-z0-9]+/', '-', strtolower($mapeldipilih)) . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $namafile . '"');
    $fh = fopen('php://output', 'w');
    fwrite($fh, "\xEF\xBB\xBF");
    $header = ['Nama', 'NIS'];
    foreach ($semesterurut as $label) {
        $header[] = $label;
    }
    $header[] = 'Selisih Terakhir';
    fputcsv($fh, $header, ';');
    foreach ($murid as $nis => $d) {
        $baris = [$d['nama'], $nis];
        $terakhir = null;
        $sebelumnya = null;
        foreach ($kuncisemester as $kunci) {
            if (isset($d['nilai'][$kunci])) {
                $baris[] = number_format($d['nilai'][$kunci], 0, ',', '.');
                $sebelumnya = $terakhir;
                $terakhir = $d['nilai'][$kunci];
            } else {
                $baris[] = '';
            }
        }
        $baris[] = ($terakhir !== null && $sebelumnya !== null)
            ? number_format($terakhir - $sebelumnya, 0, ',', '.') : '';
        fputcsv($fh, $baris, ';');
    }
    fclose($fh);
    exit;
}

echo $OUTPUT->header();
echo jurnalmengajar_penilaian_nav('perkembangan_nilai.php');
echo $OUTPUT->heading($judul, 2);

if (!$boleh) {
    echo $OUTPUT->notification(
        'Belum ada data nilai rapor yang bisa Bapak/Ibu lihat. Data masuk sesudah wali kelas '
        . 'mengupload leger di halaman Catatan Wali Kelas, dan guru mata pelajaran hanya melihat '
        . 'kelas serta mata pelajaran yang diajarnya menurut jurnal mengajar tahun ajaran '
        . $tahunajaran . '.',
        'notifyinfo'
    );
    echo $OUTPUT->footer();
    exit;
}

// ---------- Pilihan kelas + mata pelajaran ----------
echo html_writer::start_tag('form', ['method' => 'get',
    'class' => 'd-flex flex-wrap align-items-center gap-2 mb-3']);
echo html_writer::tag('strong', 'Kelas');
echo html_writer::start_tag('select', ['name' => 'kelas', 'class' => 'form-control w-auto',
    'onchange' => 'this.form.submit()']);
foreach ($boleh as $k => $v) {
    echo html_writer::tag('option', $k, ['value' => $k]
        + ($k === $kelasdipilih ? ['selected' => 'selected'] : []));
}
echo html_writer::end_tag('select');
echo html_writer::tag('strong', 'Mata Pelajaran');
echo html_writer::start_tag('select', ['name' => 'mapel', 'class' => 'form-control w-auto',
    'onchange' => 'this.form.submit()']);
foreach ($boleh[$kelasdipilih] as $mp => $v) {
    echo html_writer::tag('option', $mp, ['value' => $mp]
        + ($mp === $mapeldipilih ? ['selected' => 'selected'] : []));
}
echo html_writer::end_tag('select');
echo html_writer::link(
    new moodle_url('/local/jurnalmengajar/perkembangan_nilai.php', [
        'kelas' => $kelasdipilih, 'mapel' => $mapeldipilih, 'unduh' => 'csv',
    ]),
    '⬇ Unduh CSV',
    ['class' => 'btn btn-outline-secondary']
);
echo html_writer::end_tag('form');

echo html_writer::div(
    'Nilai rapor ' . s($mapeldipilih) . ' kelas ' . s($kelasdipilih)
    . ' antar-semester, dari upload leger wali kelas. Klik nama murid untuk melihat grafiknya.',
    'alert alert-info'
);

// ---------- Tabel perkembangan ----------
echo html_writer::start_div('table-responsive card mb-4');
echo html_writer::start_tag('table', ['class' => 'table table-striped table-hover m-0 table-bordered align-middle']);
echo html_writer::start_tag('thead', ['class' => 'table-dark text-center']);
echo html_writer::start_tag('tr');
echo html_writer::tag('th', 'No');
echo html_writer::tag('th', 'Nama Murid', ['class' => 'text-start']);
foreach ($semesterurut as $label) {
    echo html_writer::tag('th', $label);
}
echo html_writer::tag('th', 'Selisih Terakhir');
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');
echo html_writer::start_tag('tbody');
$no = 1;
$jumlahpersemester = [];
$hitungpersemester = [];
foreach ($murid as $nis => $d) {
    echo html_writer::start_tag('tr');
    echo html_writer::tag('td', $no++, ['class' => 'text-center']);
    $tautan = new moodle_url('/local/jurnalmengajar/perkembangan_nilai.php', [
        'kelas' => $kelasdipilih, 'mapel' => $mapeldipilih, 'nis' => $nis,
    ]);
    echo html_writer::tag('td', html_writer::link($tautan, s($d['nama'])));
    $terakhir = null;
    $sebelumnya = null;
    foreach ($kuncisemester as $kunci) {
        if (isset($d['nilai'][$kunci])) {
            $v = $d['nilai'][$kunci];
            echo html_writer::tag('td', number_format($v, 0, ',', '.'),
                ['class' => 'text-center']);
            $jumlahpersemester[$kunci] = ($jumlahpersemester[$kunci] ?? 0) + $v;
            $hitungpersemester[$kunci] = ($hitungpersemester[$kunci] ?? 0) + 1;
            $sebelumnya = $terakhir;
            $terakhir = $v;
        } else {
            echo html_writer::tag('td', '—', ['class' => 'text-center text-muted']);
        }
    }
    if ($terakhir !== null && $sebelumnya !== null) {
        $selisih = $terakhir - $sebelumnya;
        $kelaswarna = $selisih > 0 ? 'text-success fw-bold'
            : ($selisih < 0 ? 'text-danger fw-bold' : 'text-muted');
        $teks = ($selisih > 0 ? '▲ +' : ($selisih < 0 ? '▼ ' : ''))
            . number_format($selisih, 0, ',', '.');
        echo html_writer::tag('td', $teks, ['class' => 'text-center ' . $kelaswarna]);
    } else {
        echo html_writer::tag('td', '—', ['class' => 'text-center text-muted']);
    }
    echo html_writer::end_tag('tr');
}
// Rata-rata kelas.
echo html_writer::start_tag('tr', ['class' => 'table-secondary fw-bold']);
echo html_writer::tag('td', '', ['class' => 'text-center']);
echo html_writer::tag('td', 'Rata-rata kelas');
foreach ($kuncisemester as $kunci) {
    $rata = !empty($hitungpersemester[$kunci])
        ? $jumlahpersemester[$kunci] / $hitungpersemester[$kunci] : null;
    echo html_writer::tag('td',
        $rata === null ? '—' : number_format($rata, 2, ',', '.'),
        ['class' => 'text-center']);
}
echo html_writer::tag('td', '', ['class' => 'text-center']);
echo html_writer::end_tag('tr');
echo html_writer::end_tag('tbody');
echo html_writer::end_tag('table');
echo html_writer::end_div();

// ---------- Detail satu murid: grafik + (wali/admin) semua mapel ----------
if ($nisdipilih !== '' && isset($murid[$nisdipilih])) {
    $d = $murid[$nisdipilih];
    echo $OUTPUT->heading(s($d['nama']) . ' — ' . s($mapeldipilih), 3);
    $titik = [];
    foreach ($kuncisemester as $kunci) {
        if (isset($d['nilai'][$kunci])) {
            $titik[] = [$semesterurut[$kunci], $d['nilai'][$kunci]];
        }
    }
    if (count($titik) >= 1) {
        // Grafik garis SVG sederhana, skala nilai 0-100.
        $lebar = 640;
        $tinggi = 260;
        $kiri = 44;
        $kanan = 16;
        $atas = 16;
        $bawah = 40;
        $n = count($titik);
        $x = function($i) use ($n, $lebar, $kiri, $kanan) {
            if ($n === 1) {
                return ($kiri + $lebar - $kanan) / 2;
            }
            return $kiri + $i * ($lebar - $kiri - $kanan) / ($n - 1);
        };
        $y = function($v) use ($tinggi, $atas, $bawah) {
            return $atas + (100 - $v) / 100 * ($tinggi - $atas - $bawah);
        };
        $svg = '<svg viewBox="0 0 ' . $lebar . ' ' . $tinggi
            . '" style="max-width:640px;width:100%;height:auto;background:#fff;border:1px solid #d1d5db;border-radius:8px">';
        foreach ([0, 25, 50, 75, 100] as $g) {
            $svg .= '<line x1="' . $kiri . '" y1="' . $y($g) . '" x2="' . ($lebar - $kanan)
                . '" y2="' . $y($g) . '" stroke="#e5e7eb"/>';
            $svg .= '<text x="' . ($kiri - 6) . '" y="' . ($y($g) + 4)
                . '" font-size="11" text-anchor="end" fill="#6b7280">' . $g . '</text>';
        }
        if ($n > 1) {
            $poin = [];
            foreach ($titik as $i => $t) {
                $poin[] = $x($i) . ',' . $y($t[1]);
            }
            $svg .= '<polyline fill="none" stroke="#2563eb" stroke-width="2.5" points="'
                . implode(' ', $poin) . '"/>';
        }
        foreach ($titik as $i => $t) {
            $svg .= '<circle cx="' . $x($i) . '" cy="' . $y($t[1])
                . '" r="4.5" fill="#2563eb"/>';
            $svg .= '<text x="' . $x($i) . '" y="' . ($y($t[1]) - 10)
                . '" font-size="12" font-weight="bold" text-anchor="middle" fill="#1e3a8a">'
                . number_format($t[1], 0, ',', '.') . '</text>';
            $svg .= '<text x="' . $x($i) . '" y="' . ($tinggi - 14)
                . '" font-size="11" text-anchor="middle" fill="#374151">'
                . s($t[0]) . '</text>';
        }
        $svg .= '</svg>';
        echo html_writer::div($svg, 'mb-3');
        if ($n === 1) {
            echo html_writer::div(
                'Baru satu semester data. Grafik perkembangan terlihat sesudah leger semester berikutnya diupload wali kelas.',
                'alert alert-info'
            );
        }
    }

    if ($admin || ($kelaswali !== '' && $kelasdipilih === $kelaswali)) {
        $rows = $DB->get_records('local_jurnalmengajar_nilairapor',
            ['nis' => $nisdipilih], 'matapelajaran ASC');
        $persemester = [];
        $semua_label = [];
        foreach ($rows as $r) {
            $kunci = $r->tahunajaran . '|' . $r->semester;
            $semua_label[$kunci] = $r->semester . ' ' . $r->tahunajaran;
            $persemester[$r->matapelajaran][$kunci] = (float)$r->nilai;
        }
        uksort($semua_label, function($a, $b) {
            list($ta, $sa) = explode('|', $a);
            list($tb, $sb) = explode('|', $b);
            if ($ta !== $tb) {
                return strcmp($ta, $tb);
            }
            return ($sa === 'Ganjil' ? 0 : 1) <=> ($sb === 'Ganjil' ? 0 : 1);
        });
        echo $OUTPUT->heading('Semua mata pelajaran ' . s($d['nama']), 4);
        echo html_writer::start_div('table-responsive card mb-4');
        echo html_writer::start_tag('table', ['class' => 'table table-striped m-0 table-bordered align-middle']);
        echo html_writer::start_tag('thead', ['class' => 'table-dark text-center']);
        echo html_writer::start_tag('tr');
        echo html_writer::tag('th', 'Mata Pelajaran', ['class' => 'text-start']);
        foreach ($semua_label as $label) {
            echo html_writer::tag('th', $label);
        }
        echo html_writer::end_tag('tr');
        echo html_writer::end_tag('thead');
        echo html_writer::start_tag('tbody');
        foreach ($persemester as $mp => $nilai) {
            echo html_writer::start_tag('tr');
            echo html_writer::tag('td', s($mp));
            foreach (array_keys($semua_label) as $kunci) {
                echo html_writer::tag('td',
                    isset($nilai[$kunci]) ? number_format($nilai[$kunci], 0, ',', '.') : '—',
                    ['class' => 'text-center']);
            }
            echo html_writer::end_tag('tr');
        }
        echo html_writer::end_tag('tbody');
        echo html_writer::end_tag('table');
        echo html_writer::end_div();
    }
}

echo $OUTPUT->footer();
