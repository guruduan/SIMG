<?php
// Catatan Wali Kelas — local/jurnalmengajar
// Draf catatan rapor dibuat otomatis dari data kehadiran (logika sama
// dengan rekap_tidakhadir.php) dan jumlah catatan pembinaan, lalu wali
// kelas mengeditnya di halaman ini sebelum dikirim ke e-Rapor lewat
// bookmarklet (dicocokkan per murid lewat NIS, cadangan nama persis).
//
// Cara pakai:
//   1. Wali kelas buka /local/jurnalmengajar/catatan_walikelas.php
//      (langsung kelas yang diwalikan sesuai mapping wali kelas.
//      Admin pun TIDAK bisa membuka halaman ini kecuali ia wali
//      kelas yang terdaftar di mapping untuk kelas tersebut).
//   2. Periksa dan edit draf catatan tiap murid, lalu klik Simpan.
//   3. Tarik tombol "🔖 Isi Catatan e-Rapor" ke bilah bookmark.
//   4. Buka Input Catatan Walikelas di e-Rapor, pilih kelas yang sama,
//      klik bookmarknya, periksa, lalu klik Simpan Data di e-Rapor.
//
// Tabel penyimpanan: mdl_local_jurnalmengajar_catatanwalikelas
// (buat sekali lewat buat-tabel-catatan-walikelas.sql di database moodle2).
// Upload leger juga menyimpan nilai per mata pelajaran ke
// mdl_local_jurnalmengajar_nilairapor (buat-tabel-nilai-rapor.sql)
// untuk halaman perkembangan_nilai.php; tanpa tabel itu peringkat
// tetap tersimpan, hanya nilai per mata pelajaran yang dilewati.
// Tanpa tabel itu halaman tetap bisa dipakai untuk membuat draf dan
// bookmarklet, hanya tombol Simpan yang tidak berfungsi.
//
// Nama murid ditampilkan pakai lastname saja, JANGAN fullname().

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');

require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:view', $context);

global $DB, $USER, $PAGE, $OUTPUT;

// Hanya wali kelas sesuai mapping — admin tidak dikecualikan.
$my_cohortid = (int)jurnalmengajar_get_kelas_wali($USER->id);

// ---------- Tahun ajaran + semester berjalan ----------
$tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
    $tahunajaran = $tahunajaran_config;
} else {
    $bulan_ini = (int)date('n');
    $tahun_mulai = ($bulan_ini >= 7) ? (int)date('Y') : (int)date('Y') - 1;
    $tahunajaran = $tahun_mulai . '/' . ($tahun_mulai + 1);
}
$semester = ((int)date('n') >= 7) ? 'Ganjil' : 'Genap';
// Pilihan semester dari tombol (default berjalan). Bila Ganjil/Genap dipilih,
// catatan yang ditampilkan/disimpan adalah catatan semester itu.
list($dari, $sampai, $labelsemester, $pilihansemester) = jurnalmengajar_periode_semester();
if ($pilihansemester === 'ganjil') {
    $semester = 'Ganjil';
} else if ($pilihansemester === 'genap') {
    $semester = 'Genap';
}

// ---------- Pilihan kelas ----------
$semua_kelas = [];
foreach ($DB->get_records('cohort', null, 'name ASC', 'id,name') as $c) {
    if (preg_match('/^(X|XI|XII)-[A-Z]$/', $c->name)) {
        $semua_kelas[(int)$c->id] = $c->name;
    }
}

$cohortid = optional_param('cohortid', 0, PARAM_INT);
if (!$my_cohortid) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Halaman ini hanya bisa dibuka oleh wali kelas yang terdaftar pada mapping wali kelas.');
}
if (!$cohortid) {
    $cohortid = $my_cohortid;
}
if (!isset($semua_kelas[$cohortid])) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Kelas tidak ditemukan.');
}
if ((int)jurnalmengajar_get_wali_kelas($cohortid) !== (int)$USER->id) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya wali kelas ' . $semua_kelas[$cohortid] . ' yang boleh membuka halaman ini.');
}
$namakelas = $semua_kelas[$cohortid];

// ---------- Murid kelas ini + NIS ----------
$members = $DB->get_records('cohort_members', ['cohortid' => $cohortid]);
$userids = [];
foreach ($members as $m) {
    $userids[] = (int)$m->userid;
}
$murid = [];
if ($userids) {
    list($insql, $params) = $DB->get_in_or_equal($userids);
    $murid = $DB->get_records_sql("
        SELECT u.id, u.firstname, u.lastname, nis.data AS nis
        FROM {user} u
        LEFT JOIN {user_info_data} nis
               ON nis.userid = u.id
              AND nis.fieldid = (
                    SELECT id FROM {user_info_field} WHERE shortname = 'nis'
                  )
        WHERE u.id $insql
        ORDER BY u.lastname ASC
    ", $params);
}

// ---------- Kehadiran per murid (logika rekap_tidakhadir.php) ----------
// Rentang $dari/$sampai dari pilihan semester di atas.

$kehadiran = [];
foreach ($murid as $uid => $u) {
    $kehadiran[$uid] = ['sakit' => 0, 'ijin' => 0, 'alpa' => 0, 'dispensasi' => 0, 'jumlah' => 0];
}
$jurnals = $DB->get_records_sql("
    SELECT id, timecreated, jamke, matapelajaran, kelas, absen, absenid
    FROM {local_jurnalmengajar}
    WHERE kelas = ? AND timecreated BETWEEN ? AND ?
    ORDER BY timecreated ASC
", [$cohortid, $dari, $sampai]);

$priority = ['hadir' => 0, 'dispensasi' => 1, 'sakit' => 2, 'ijin' => 3, 'alpa' => 4];
$perhari = [];
$semuatanggal = [];
foreach ($jurnals as $jurnal) {
    $tgl = date('Y-m-d', $jurnal->timecreated);
    $semuatanggal[$tgl] = true;
    $jamke = array_filter(array_map('trim', explode(',', (string)($jurnal->jamke ?? ''))));
    $jmljam = count($jamke) ?: 1;
    $lookup = array_map('strtolower', jurnalmengajar_absen_map($jurnal));
    foreach ($murid as $uid => $u) {
        if (!isset($perhari[$uid][$tgl])) {
            $perhari[$uid][$tgl] = ['hadir' => 0, 'sakit' => 0, 'ijin' => 0, 'alpa' => 0, 'dispensasi' => 0];
        }
        if (!jurnalmengajar_is_peserta_mapel($uid, $jurnal->matapelajaran)) {
            continue;
        }
        $status = $lookup[$uid] ?? 'hadir';
        if (!isset($perhari[$uid][$tgl][$status])) {
            $status = 'hadir';
        }
        $perhari[$uid][$tgl][$status] += $jmljam;
    }
}
$alltanggal = array_keys($semuatanggal);
sort($alltanggal);
foreach ($murid as $uid => $u) {
    foreach ($alltanggal as $tgl) {
        if (empty($perhari[$uid][$tgl])) {
            continue;
        }
        $h = $perhari[$uid][$tgl]['hadir'];
        $tot = array_sum($perhari[$uid][$tgl]);
        if ($tot == 0 || $tot - $h == 0 || $h > 0) {
            continue;
        }
        $statushari = 'hadir';
        $maxprio = -1;
        foreach (['dispensasi', 'sakit', 'ijin', 'alpa'] as $st) {
            if (!empty($perhari[$uid][$tgl][$st]) && $priority[$st] > $maxprio) {
                $maxprio = $priority[$st];
                $statushari = $st;
            }
        }
        if ($statushari !== 'hadir') {
            $kehadiran[$uid][$statushari]++;
        }
    }
    $kehadiran[$uid]['jumlah'] = $kehadiran[$uid]['sakit'] + $kehadiran[$uid]['ijin']
        + $kehadiran[$uid]['alpa'] + $kehadiran[$uid]['dispensasi'];
}

// ---------- Jumlah catatan pembinaan (hanya info untuk wali kelas) ----------
$pembinaan = array_fill_keys(array_keys($murid), 0);
if ($userids) {
    list($insql, $params) = $DB->get_in_or_equal($userids);
    foreach (['local_jurnalwalikelas', 'local_jurnalmengajar_pembinaanmapel'] as $tabel) {
        if (!$DB->get_manager()->table_exists($tabel)) {
            continue;
        }
        $where = ($tabel === 'local_jurnalwalikelas') ? "jenis = 'pembinaan' AND " : '';
        $rows = $DB->get_records_sql(
            "SELECT muridid, COUNT(*) AS jml FROM {{$tabel}} WHERE {$where}muridid $insql GROUP BY muridid",
            $params
        );
        foreach ($rows as $r) {
            if (isset($pembinaan[(int)$r->muridid])) {
                $pembinaan[(int)$r->muridid] += (int)$r->jml;
            }
        }
    }
}

// ---------- Upload leger kelas ini (untuk peringkat) ----------
// Wali kelas mengunggah leger kelasnya sendiri (xlsx/xls/csv). Kolom
// yang dicari: Nama, NIS (bila ada), Peringkat (bila ada), dan
// Rata-rata/Jumlah untuk menghitung peringkat bila kolom peringkat
// tidak ada. Hasilnya disimpan di
// <dataroot>/catatan_walikelas/peringkat-<kelas>.csv untuk catatan,
// dan sekalian di <dataroot>/ranking_kelas/ranking-<kelas>.csv
// untuk mengaktifkan tebakan ranking murid (ranking_kelas.php).
$pesanleger = '';
$pesanlegererror = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && optional_param('action', '', PARAM_ALPHA) === 'uploadleger') {
    require_sesskey();
    try {
        if (empty($_FILES['leger']) || !is_uploaded_file($_FILES['leger']['tmp_name'])) {
            throw new Exception('File leger belum dipilih.');
        }
        if ($_FILES['leger']['size'] > 5 * 1024 * 1024) {
            throw new Exception('File leger terlalu besar (maksimal 5 MB).');
        }
        $ext = strtolower(pathinfo($_FILES['leger']['name'], PATHINFO_EXTENSION));
        $rows = [];
        if ($ext === 'csv') {
            $isi = file_get_contents($_FILES['leger']['tmp_name']);
            $delim = (substr_count(strtok($isi, "\n"), ';') >= substr_count(strtok($isi, "\n"), ',')) ? ';' : ',';
            $fh = fopen($_FILES['leger']['tmp_name'], 'r');
            while (($r = fgetcsv($fh, 0, $delim)) !== false) {
                $rows[] = $r;
            }
            fclose($fh);
        } elseif ($ext === 'xlsx' || $ext === 'xls') {
            $autoload = $CFG->libdir . '/phpspreadsheet/vendor/autoload.php';
            if (!file_exists($autoload)) {
                throw new Exception('PhpSpreadsheet tidak ditemukan di server, unggah leger dalam format CSV.');
            }
            require_once($autoload);
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['leger']['tmp_name']);
            // Pakai sheet pertama yang punya baris judul berisi "nama".
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $data = $sheet->toArray(null, true, true, false);
                foreach ($data as $r) {
                    foreach ((array)$r as $cell) {
                        if (stripos((string)$cell, 'nama') !== false) {
                            $rows = $data;
                            break 3;
                        }
                    }
                }
            }
            if (!$rows) {
                $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
            }
        } else {
            throw new Exception('Format file harus .xlsx, .xls, atau .csv.');
        }

        // Cari baris judul dan kolomnya.
        $norm = function($s) {
            return preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
        };
        $headeridx = -1;
        $col = ['nama' => -1, 'nis' => -1, 'nisn' => -1, 'peringkat' => -1, 'rata' => -1,
            'jumlah' => -1, 'ketidakhadiran' => -1];
        foreach ($rows as $i => $r) {
            $cells = array_map($norm, (array)$r);
            $punyanama = false;
            $punyanilai = false;
            foreach ($cells as $c) {
                if (strpos($c, 'nama') !== false) {
                    $punyanama = true;
                }
                if (strpos($c, 'peringkat') !== false || strpos($c, 'rangking') !== false
                        || strpos($c, 'rata') !== false || strpos($c, 'jumlah') !== false
                        || strpos($c, 'matapelajaran') !== false
                        || strpos($c, 'ketidakhadiran') !== false) {
                    $punyanilai = true;
                }
            }
            if ($punyanama && $punyanilai) {
                $headeridx = $i;
                foreach ($cells as $j => $c) {
                    if ($col['nama'] < 0 && strpos($c, 'nama') !== false) {
                        $col['nama'] = $j;
                    } elseif ($col['nis'] < 0 && $c === 'nis') {
                        $col['nis'] = $j;
                    } elseif ($col['nisn'] < 0 && $c === 'nisn') {
                        $col['nisn'] = $j;
                    } elseif ($col['ketidakhadiran'] < 0 && strpos($c, 'ketidakhadiran') !== false) {
                        $col['ketidakhadiran'] = $j;
                    } elseif ($col['peringkat'] < 0
                            && (strpos($c, 'peringkat') !== false || strpos($c, 'rangking') !== false || $c === 'rank')) {
                        $col['peringkat'] = $j;
                    } elseif ($col['rata'] < 0 && strpos($c, 'rata') !== false) {
                        $col['rata'] = $j;
                    } elseif ($col['jumlah'] < 0 && (strpos($c, 'jumlah') !== false || $c === 'total' || $c === 'jlh')) {
                        $col['jumlah'] = $j;
                    }
                }
                break;
            }
        }
        // Leger e-Rapor tidak punya kolom peringkat/rata-rata: nilai
        // tiap mata pelajaran ada di kolom sesudah NIS/NISN sampai
        // sebelum kolom Ketidakhadiran. Rata-ratanya dihitung di sini.
        $colmapel = [];
        if ($headeridx >= 0 && $col['ketidakhadiran'] > 0) {
            $awal = max($col['nama'], $col['nis'], $col['nisn']) + 1;
            for ($j = $awal; $j < $col['ketidakhadiran']; $j++) {
                if ($j === $col['peringkat'] || $j === $col['jumlah'] || $col['rata'] === $j) {
                    continue;
                }
                $colmapel[] = $j;
            }
        }
        if ($headeridx < 0 || $col['nama'] < 0
                || ($col['peringkat'] < 0 && $col['rata'] < 0 && $col['jumlah'] < 0 && !$colmapel)) {
            throw new Exception('Kolom leger tidak dikenali. Unggah leger dari e-Rapor apa adanya, '
                . 'atau file dengan kolom Nama dan Peringkat/Rata-rata nilai.');
        }

        // Judul leger e-Rapor memuat tahun ajaran, semester, dan kelas,
        // misalnya "LEGER NILAI RAPOR SISWA TAHUN PELAJARAN 2026/2027
        // GANJIL" dan "Kelas : X C". Kelasnya dicocokkan dengan kelas
        // wali yang upload supaya tidak salah kelas. Tanpa judul,
        // dipakai tahun ajaran + semester berjalan.
        $legertahun = $tahunajaran;
        $legersemester = $semester;
        $judulatas = '';
        for ($i = 0; $i < min(6, count($rows)); $i++) {
            $judulatas .= ' ' . implode(' ', array_map(function($c) {
                return trim((string)$c);
            }, (array)$rows[$i]));
        }
        if (preg_match('/(\d{4}\/\d{4})\s*(GANJIL|GENAP)/i', $judulatas, $m)) {
            $legertahun = $m[1];
            $legersemester = ucfirst(strtolower($m[2]));
        }
        if (preg_match('/Kelas\s*:?\s*(XII|XI|X)\s*-?\s*([A-Z])\b/i', $judulatas, $m)) {
            $kelasleger = strtoupper($m[1]) . '-' . strtoupper($m[2]);
            if ($kelasleger !== $namakelas) {
                throw new Exception('Leger ini untuk kelas ' . $kelasleger
                    . ', bukan kelas ' . $namakelas . ' yang Bapak/Ibu walikan.');
            }
        }

        // Nama mata pelajaran tiap kolom nilai: singkatan di baris
        // tepat di bawah baris judul kolom (PAIDBP, PP, BI, BI, MU,
        // PJODK, I, MLBD, SBDP, IPA, IPS, ...). BI muncul dua kali:
        // yang pertama Bahasa Indonesia, yang kedua Bahasa Inggris,
        // mengikuti urutan baku leger e-Rapor.
        $mapelkolom = [];
        $barismapel = (array)($rows[$headeridx + 1] ?? []);
        $peta = [
            'PAIDBP' => 'Pendidikan Agama Islam dan Budi Pekerti',
            'PAI' => 'Pendidikan Agama Islam dan Budi Pekerti',
            'PAK' => 'Pendidikan Agama Kristen dan Budi Pekerti',
            'PP' => 'Pendidikan Pancasila',
            'MU' => 'Matematika Umum',
            'MTK' => 'Matematika',
            'PJODK' => 'PJOK',
            'PJOK' => 'PJOK',
            'I' => 'Informatika',
            'INF' => 'Informatika',
            'MLBD' => 'Muatan Lokal Potensi Daerah',
            'ML' => 'Muatan Lokal Potensi Daerah',
            'SBDP' => 'Seni Budaya dan Prakarya',
            'SB' => 'Seni Budaya',
            'IPA' => 'IPA',
            'IPS' => 'IPS',
            'FIS' => 'Fisika',
            'KIM' => 'Kimia',
            'BIO' => 'Biologi',
            'SEJ' => 'Sejarah',
            'SOS' => 'Sosiologi',
            'EKO' => 'Ekonomi',
            'GEO' => 'Geografi',
            'PKWU' => 'Prakarya dan Kewirausahaan',
            'PAKDBP' => 'Pendidikan Agama Kristen dan Budi Pekerti',
            'B' => 'Biologi',
            'F' => 'Fisika',
            'K' => 'Kimia',
            'E' => 'Ekonomi',
            'G' => 'Geografi',
            'S' => 'Sejarah',
            'MTL' => 'Matematika Tingkat Lanjut',
            'PDK' => 'Prakarya dan Kewirausahaan',
            'SDB' => 'Seni Budaya',
        ];
        $hitungbi = 0;
        $hitungs = 0;
        foreach ($colmapel as $j) {
            $singkat = strtoupper(trim((string)($barismapel[$j] ?? '')));
            if ($singkat === 'BI') {
                $hitungbi++;
                $mapelkolom[$j] = ($hitungbi === 1) ? 'Bahasa Indonesia' : 'Bahasa Inggris';
            } elseif ($singkat === 'S') {
                // S pertama Sejarah (wajib), S kedua Sosiologi (pilihan).
                $hitungs++;
                $mapelkolom[$j] = ($hitungs === 1) ? 'Sejarah' : 'Sosiologi';
            } elseif (isset($peta[$singkat])) {
                $mapelkolom[$j] = $peta[$singkat];
            } elseif ($singkat !== '') {
                $mapelkolom[$j] = ucwords(strtolower($singkat));
            }
        }

        $angka = function($v) {
            $v = str_replace(' ', '', trim((string)$v));
            if (strpos($v, ',') !== false) {
                // Format Indonesia: 1.234,56 / 88,09.
                $v = str_replace(',', '.', str_replace('.', '', $v));
            }
            return is_numeric($v) ? (float)$v : null;
        };
        $data = [];
        for ($i = $headeridx + 1; $i < count($rows); $i++) {
            $r = (array)$rows[$i];
            $nama = trim((string)($r[$col['nama']] ?? ''));
            if ($nama === '' || is_numeric($nama)
                    || stripos($nama, 'rata-rata kelas') !== false
                    || stripos($nama, 'jumlah') === 0) {
                continue;
            }
            $nis = ($col['nis'] >= 0) ? preg_replace('/\D/', '', (string)($r[$col['nis']] ?? '')) : '';
            $peringkat = ($col['peringkat'] >= 0) ? (int)($angka($r[$col['peringkat']] ?? '') ?? 0) : 0;
            $skor = null;
            $jumlahnilai = null;
            $ratanilai = null;
            if ($col['rata'] >= 0) {
                $ratanilai = $angka($r[$col['rata']] ?? '');
                $skor = $ratanilai;
            }
            if ($col['jumlah'] >= 0) {
                $jumlahnilai = $angka($r[$col['jumlah']] ?? '');
                if ($skor === null) {
                    $skor = $jumlahnilai;
                }
            }
            $nilaimapel = [];
            if ($colmapel) {
                $nilai = [];
                foreach ($colmapel as $j) {
                    $v = $angka($r[$j] ?? '');
                    if ($v !== null && $v > 0 && $v <= 100) {
                        $nilai[] = $v;
                        if (isset($mapelkolom[$j])) {
                            $nilaimapel[$mapelkolom[$j]] = $v;
                        }
                    }
                }
                if ($skor === null && count($nilai) >= 3) {
                    $jumlahnilai = array_sum($nilai);
                    $ratanilai = $jumlahnilai / count($nilai);
                    $skor = $ratanilai;
                }
            }
            if ($ratanilai === null && $jumlahnilai !== null && !empty($nilaimapel)) {
            $ratanilai = $jumlahnilai / count($nilaimapel);
        }
        if ($peringkat <= 0 && $skor === null) {
                continue;
            }
            $data[] = ['nama' => $nama, 'nis' => $nis, 'peringkat' => $peringkat, 'skor' => $skor,
                'jumlah' => $jumlahnilai, 'rata' => $ratanilai, 'nilaimapel' => $nilaimapel,
                'seri' => max($nilaimapel['Pendidikan Agama Islam dan Budi Pekerti'] ?? 0,
                    $nilaimapel['Pendidikan Agama Kristen dan Budi Pekerti'] ?? 0)
                + ($nilaimapel['Pendidikan Pancasila'] ?? 0)
                + ($nilaimapel['Bahasa Indonesia'] ?? 0)];
        }
        if (count($data) < 5) {
            throw new Exception('Data murid di leger terlalu sedikit (' . count($data)
                . ' baris terbaca). Periksa lagi file legernya.');
        }

        $dariskor = false;
        if (array_filter($data, function($d) { return $d['peringkat'] > 0; }) === []) {
            // Tidak ada kolom peringkat: hitung dari rata-rata/jumlah,
            // nilai sama mendapat peringkat sama.
            $dariskor = true;
            usort($data, function($a, $b) {
                return [($b['jumlah'] ?? $b['skor']), $b['seri']]
                    <=> [($a['jumlah'] ?? $a['skor']), $a['seri']];
            });
            $rank = 0;
            $sebelum = null;
            foreach ($data as $i => $d) {
                if ($sebelum === null
                        || [($d['jumlah'] ?? $d['skor']), $d['seri']] !== $sebelum) {
                    $rank = $i + 1;
                    $sebelum = [($d['jumlah'] ?? $d['skor']), $d['seri']];
                }
                $data[$i]['peringkat'] = $rank;
            }
        }

        $folder = $CFG->dataroot . '/catatan_walikelas';
        if (!is_dir($folder)) {
            mkdir($folder, 0770, true);
        }
        $tujuan = $folder . '/peringkat-' . strtolower($namakelas) . '.csv';
        $fh = fopen($tujuan, 'w');
        fputcsv($fh, ['Nama', 'NIS', 'Peringkat', 'Total'], ';');
        foreach ($data as $d) {
            fputcsv($fh, [$d['nama'], $d['nis'], $d['peringkat'], count($data)], ';');
        }
        fclose($fh);

        // Sekalian aktifkan tebakan ranking murid (ranking_kelas.php):
        // format Nama;NIS;Kelas;Jumlah;Rata-rata;Peringkat;Total Kelas;
        // Keterangan, urut peringkat. Jadwal bukanya diatur di
        // ranking_kelas.php (RK_WAKTU_BUKA).
        $folderranking = $CFG->dataroot . '/ranking_kelas';
        if (!is_dir($folderranking)) {
            mkdir($folderranking, 0770, true);
        }
        $dataranking = $data;
        usort($dataranking, function($a, $b) {
            return [$a['peringkat'], $a['nama']] <=> [$b['peringkat'], $b['nama']];
        });
        $fh = fopen($folderranking . '/ranking-' . strtolower($namakelas) . '.csv', 'w');
        fputcsv($fh, ['Nama', 'NIS', 'Kelas', 'Jumlah', 'Rata-rata', 'Peringkat', 'Total Kelas', 'Keterangan'], ';');
        foreach ($dataranking as $d) {
            fputcsv($fh, [
                $d['nama'],
                $d['nis'],
                $namakelas,
                ($d['jumlah'] === null) ? '' : rtrim(rtrim(number_format($d['jumlah'], 2, ',', ''), '0'), ','),
                ($d['rata'] === null) ? '' : number_format($d['rata'], 2, ',', ''),
                $d['peringkat'],
                count($data),
                '',
            ], ';');
        }
        fclose($fh);

        // Simpan nilai per mata pelajaran untuk perkembangan_nilai.php.
        // Kunci unik nis+tahunajaran+semester+matapelajaran: upload
        // ulang menimpa nilai lama, tidak menggandakan.
        $jmlnilai = 0;
        $tabelnilaiada = $DB->get_manager()->table_exists('local_jurnalmengajar_nilairapor');
        if ($tabelnilaiada) {
            foreach (['B', 'F', 'K', 'E', 'G', 'S', 'Mtl', 'Pdk', 'Sdb', 'Pakdbp'] as $singkatlama) {
                $DB->delete_records('local_jurnalmengajar_nilairapor', [
                    'kelas' => $namakelas,
                    'tahunajaran' => $legertahun,
                    'semester' => $legersemester,
                    'matapelajaran' => $singkatlama,
                ]);
            }
            $useridbynis = [];
            foreach ($murid as $uid => $u) {
                $nisu = trim((string)($u->nis ?? ''));
                if ($nisu !== '') {
                    $useridbynis[$nisu] = (int)$uid;
                }
            }
            $sekarang = time();
            foreach ($data as $d) {
                if (empty($d['nilaimapel'])) {
                    continue;
                }
                $niskey = ($d['nis'] !== '') ? $d['nis']
                    : 'NAMA:' . mb_strtoupper($d['nama'], 'UTF-8');
                foreach ($d['nilaimapel'] as $mapel => $v) {
                    $lama = $DB->get_record('local_jurnalmengajar_nilairapor', [
                        'nis' => $niskey,
                        'tahunajaran' => $legertahun,
                        'semester' => $legersemester,
                        'matapelajaran' => $mapel,
                    ]);
                    $rec = (object)[
                        'nis' => $niskey,
                        'userid' => $useridbynis[$d['nis']] ?? 0,
                        'nama' => $d['nama'],
                        'kelas' => $namakelas,
                        'cohortid' => $cohortid,
                        'tahunajaran' => $legertahun,
                        'semester' => $legersemester,
                        'matapelajaran' => $mapel,
                        'nilai' => $v,
                        'uploadedby' => (int)$USER->id,
                        'timemodified' => $sekarang,
                    ];
                    if ($lama) {
                        $rec->id = $lama->id;
                        $DB->update_record('local_jurnalmengajar_nilairapor', $rec);
                    } else {
                        $rec->timecreated = $sekarang;
                        $DB->insert_record('local_jurnalmengajar_nilairapor', $rec);
                    }
                    $jmlnilai++;
                }
            }
        }

        $pesanleger = 'Leger kelas ' . $namakelas . ' berhasil diunggah: peringkat ' . count($data)
            . ' murid tersimpan'
            . ($dariskor ? ' (peringkat dihitung dari rata-rata/jumlah nilai)' : ' (peringkat dari kolom leger)')
            . '. Kalimat peringkat sekarang aktif untuk kelas ini; klik ↻ Draf ulang semua murid '
            . 'lalu Simpan Catatan untuk memperbarui catatan. Tebakan ranking untuk murid kelas ini '
            . 'juga sudah aktif sesuai jadwal buka di halaman ranking.'
            . ($tabelnilaiada
                ? ' Nilai per mata pelajaran ' . $legersemester . ' ' . $legertahun
                    . ' tersimpan (' . $jmlnilai . ' nilai) untuk halaman Perkembangan Nilai.'
                : ' Nilai per mata pelajaran belum disimpan karena tabel '
                    . 'mdl_local_jurnalmengajar_nilairapor belum dibuat '
                    . '(jalankan buat-tabel-nilai-rapor.sql), lalu upload leger ini lagi.');
    } catch (Exception $e) {
        $pesanleger = 'Upload leger gagal: ' . $e->getMessage();
        $pesanlegererror = true;
    }
}

// ---------- Peringkat kelas (bila file CSV-nya ada) ----------
// Utama: hasil upload leger di halaman ini,
// <dataroot>/catatan_walikelas/peringkat-<kelas>.csv
// (Nama;NIS;Peringkat;Total). Cadangan: file ranking_kelas.php,
// <dataroot>/ranking_kelas/ranking-<kelas>.csv (Nama;NIS;Kelas;
// Jumlah;Rata-rata;Peringkat;Total Kelas;Keterangan).
// Kelas tanpa file peringkat memakai penutup lama.
$peringkatbynis = [];
$peringkatbynama = [];
$fileperingkat = $CFG->dataroot . '/catatan_walikelas/peringkat-' . strtolower($namakelas) . '.csv';
if (!is_readable($fileperingkat)) {
    $fileperingkat = $CFG->dataroot . '/ranking_kelas/ranking-' . strtolower($namakelas) . '.csv';
}
if (is_readable($fileperingkat) && ($fh = fopen($fileperingkat, 'r')) !== false) {
    while (($row = fgetcsv($fh, 0, ';')) !== false) {
        if (count($row) >= 7 && is_numeric(trim((string)$row[5]))) {
            $data = ['peringkat' => (int)$row[5], 'total' => (int)$row[6]];
        } elseif (count($row) >= 4 && is_numeric(trim((string)$row[2]))) {
            $data = ['peringkat' => (int)$row[2], 'total' => (int)$row[3]];
        } else {
            continue; // baris header / tidak lengkap
        }
        $nisrow = trim((string)$row[1]);
        if ($nisrow !== '') {
            $peringkatbynis[$nisrow] = $data;
        }
        $peringkatbynama[mb_strtoupper(trim((string)$row[0]), 'UTF-8')] = $data;
    }
    fclose($fh);
}

// ---------- Pembuat draf catatan ----------
function buat_draf_catatan($uid, $k, $jmlpembinaan, $peringkat = null) {
    // Variasi kalimat pembuka/penutup supaya catatan tidak seragam;
    // pilihan tetap per murid (crc32 userid) agar tidak berubah-ubah.
    $pembuka = [
        'Menunjukkan sikap yang baik dan semangat belajar yang positif selama semester ini.',
        'Mengikuti pembelajaran dengan baik dan menunjukkan perkembangan yang positif.',
        'Bersikap santun dan berusaha mengikuti setiap pembelajaran dengan sungguh-sungguh.',
        'Menunjukkan tanggung jawab yang baik dalam mengikuti kegiatan pembelajaran.',
        'Berpartisipasi dengan baik dalam pembelajaran dan kegiatan di kelas.',
        'Menunjukkan usaha yang baik untuk berkembang selama semester ini.',
    ];
    $penutup = [
        'Pertahankan dan tingkatkan terus prestasi belajarnya.',
        'Semoga semakin rajin dan berprestasi pada semester berikutnya.',
        'Teruslah berusaha dan jangan mudah menyerah dalam belajar.',
        'Diharapkan dapat mempertahankan sikap baik ini pada semester berikutnya.',
        'Semoga menjadi motivasi untuk meraih hasil yang lebih baik lagi.',
        'Tetap semangat dan terus tingkatkan kedisiplinan belajarnya.',
    ];
    $idx = abs(crc32((string)$uid)) % count($pembuka);
    // Total tidak hadir = sakit + izin + tanpa keterangan.
    // Dispensasi TIDAK dihitung, karena itu izin resmi sekolah.
    $total = $k['sakit'] + $k['ijin'] + $k['alpa'];
    // Ambang mengikuti Tata Tertib SMAN 2 Kandangan 2026/2027:
    // alpa akumulasi 3 hari = pelanggaran sedang; akumulasi
    // ketidakhadiran satu tahun ajaran 18 hari (sakit 5, izin 6, alpa 7).
    // Batas total 7 hari per semester: jatah tata tertib 18 hari per
    // tahun ajaran, jadi 7 hari dalam satu semester sudah perlu perhatian.
    $berat = ($k['alpa'] >= 3 || $k['sakit'] > 5 || $k['ijin'] > 6 || $total >= 7);
    // Kasus berat: TANPA pembuka positif, langsung kalimat kehadiran
    // (pembuka seperti "Bersikap santun..." tidak cocok).
    $kalimat = [];
    if (!$berat) {
        $kalimat[] = $pembuka[$idx];
    }

    $rincian = [];
    if ($k['sakit'] > 0) {
        $rincian[] = 'sakit ' . $k['sakit'] . ' hari';
    }
    if ($k['ijin'] > 0) {
        $rincian[] = 'izin ' . $k['ijin'] . ' hari';
    }
    if ($k['alpa'] > 0) {
        $rincian[] = 'tanpa keterangan ' . $k['alpa'] . ' hari';
    }
    if ($k['alpa'] >= 3 && $total >= 7) {
        // Alpa berat DAN total tidak hadirnya juga banyak: rincian
        // totalnya ikut disebut, bukan alpa saja.
        $kalimat[] = 'Perlu meningkatkan kedisiplinan kehadiran, tercatat tidak hadir ' . $total
            . ' hari (' . implode(', ', $rincian) . ').'
            . ' Mohon perhatian dan dukungan orang tua di rumah.';
    } elseif ($k['alpa'] >= 3) {
        $kalimat[] = 'Perlu meningkatkan kedisiplinan kehadiran, tercatat ' . $k['alpa']
            . ' hari tidak hadir tanpa keterangan. Mohon perhatian dan dukungan orang tua di rumah.';
    } elseif ($berat) {
        $kalimat[] = 'Kehadirannya perlu mendapat perhatian, tercatat tidak hadir ' . $total
            . ' hari (' . implode(', ', $rincian) . ').'
            . ' Mohon perhatian dan dukungan orang tua di rumah.';
    } elseif ($k['alpa'] >= 1) {
        if ($total > $k['alpa']) {
            $kalimat[] = 'Kehadiran perlu lebih dijaga, tercatat tidak hadir ' . $total
                . ' hari, termasuk ' . $k['alpa'] . ' hari tanpa keterangan.';
        } else {
            $kalimat[] = 'Kehadiran perlu lebih dijaga, masih terdapat ' . $k['alpa']
                . ' hari tidak hadir tanpa keterangan.';
        }
    } elseif ($k['sakit'] + $k['ijin'] >= 5) {
        $kalimat[] = 'Semoga selalu diberi kesehatan. Ketidakhadiran karena sakit dan izin tercatat '
            . ($k['sakit'] + $k['ijin']) . ' hari, tetap semangat mengejar ketertinggalan pelajaran.';
    } elseif ($k['jumlah'] === 0) {
        $kalimat[] = 'Kehadirannya sangat baik selama semester ini.';
    } else {
        $kalimat[] = 'Kehadirannya tergolong baik selama semester ini.';
    }

    if ($jmlpembinaan > 0) {
        $kalimat[] = 'Perlu terus dibimbing dalam kedisiplinan dan tanggung jawab belajar.';
    }
    $penutupteks = $penutup[$idx];
    if ($berat && ($idx === 0 || $idx === 3)) {
        // Penutup "pertahankan prestasi/sikap baik" juga tidak cocok.
        $penutupteks = 'Tetap semangat dan terus tingkatkan kedisiplinan belajarnya.';
    } elseif (!$berat && $peringkat !== null) {
        // Penutup menurut kelompok peringkat kelas (peringkatnya
        // sendiri tidak ditulis di catatan):
        //   1-10  pertahankan, 11-20 tingkatkan, 21+ belajar lebih giat.
        // Murid berat kehadiran tetap memakai penutup kedisiplinan.
        if ($peringkat <= 10) {
            $penutupteks = 'Pertahankan prestasimu, kuatkan semangat untuk terus berprestasi.';
        } elseif ($peringkat <= 20) {
            $penutupteks = 'Tingkatkan prestasimu dengan belajar lebih giat.';
        } else {
            $penutupteks = 'Belajar lebih giat, tumbuhkan semangat untuk berprestasi.';
        }
    }
    $kalimat[] = $penutupteks;
    return implode(' ', $kalimat);
}

// ---------- Catatan tersimpan ----------
$tabelada = $DB->get_manager()->table_exists('local_jurnalmengajar_catatanwalikelas');
$tersimpan = [];
if ($tabelada) {
    $rows = $DB->get_records('local_jurnalmengajar_catatanwalikelas', [
        'cohortid' => $cohortid,
        'tahunajaran' => $tahunajaran,
        'semester' => $semester,
    ]);
    foreach ($rows as $r) {
        $tersimpan[(int)$r->userid] = $r;
    }
}

// ---------- Simpan ----------
$pesan = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && optional_param('action', '', PARAM_ALPHA) !== 'uploadleger') {
    require_sesskey();
    if (!$tabelada) {
        $pesan = 'Tabel catatan belum dibuat. Jalankan buat-tabel-catatan-walikelas.sql di database moodle2 terlebih dahulu.';
    } else {
        $catatanpost = optional_param_array('catatan', [], PARAM_TEXT);
        $sekarang = time();
        $jmlsimpan = 0;
        foreach ($murid as $uid => $u) {
            if (!array_key_exists($uid, $catatanpost)) {
                continue;
            }
            $teks = trim($catatanpost[$uid]);
            if (isset($tersimpan[$uid])) {
                $rec = $tersimpan[$uid];
                $rec->catatan = $teks;
                $rec->timemodified = $sekarang;
                $rec->modifiedby = $USER->id;
                $DB->update_record('local_jurnalmengajar_catatanwalikelas', $rec);
            } else {
                $DB->insert_record('local_jurnalmengajar_catatanwalikelas', (object)[
                    'cohortid' => $cohortid,
                    'userid' => $uid,
                    'tahunajaran' => $tahunajaran,
                    'semester' => $semester,
                    'catatan' => $teks,
                    'timecreated' => $sekarang,
                    'timemodified' => $sekarang,
                    'modifiedby' => $USER->id,
                ]);
            }
            $jmlsimpan++;
        }
        // Muat ulang supaya status "tersimpan" akurat.
        $tersimpan = [];
        foreach ($DB->get_records('local_jurnalmengajar_catatanwalikelas', [
            'cohortid' => $cohortid, 'tahunajaran' => $tahunajaran, 'semester' => $semester,
        ]) as $r) {
            $tersimpan[(int)$r->userid] = $r;
        }
        $pesan = 'Catatan ' . $jmlsimpan . ' murid kelas ' . $namakelas . ' berhasil disimpan di SIM.';
    }
}

// ---------- Tampilan ----------
$judul = 'Catatan Wali Kelas ' . $namakelas . ' — ' . $semester . ' ' . $tahunajaran;
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/catatan_walikelas.php', ['cohortid' => $cohortid]));
$PAGE->set_title($judul);
$PAGE->set_heading($judul);

echo $OUTPUT->header();
echo jurnalmengajar_walikelas_nav('catatan_walikelas.php');
echo $OUTPUT->heading($judul, 2);
echo jurnalmengajar_tombol_semester($pilihansemester);

if ($pesan) {
    echo $OUTPUT->notification($pesan, $tabelada ? 'notifysuccess' : 'notifyproblem');
}
if (!$tabelada) {
    echo $OUTPUT->notification(
        'Tabel penyimpanan catatan belum dibuat, jadi tombol Simpan belum berfungsi. '
        . 'Draf dan bookmarklet tetap bisa dipakai. Jalankan buat-tabel-catatan-walikelas.sql di database moodle2 untuk mengaktifkan penyimpanan.',
        'notifywarning'
    );
}

echo html_writer::div(
    'Draf di bawah ini dibuat otomatis dari data kehadiran periode '
    . tanggal_indo($dari, 'tanggal') . ' s.d. ' . tanggal_indo($sampai, 'tanggal')
    . ', jumlah catatan pembinaan, dan kelompok peringkat kelas (1–10, 11–20, 21 ke atas; '
    . 'peringkatnya tidak ditulis di catatan). <strong>Periksa dan sesuaikan dengan pengamatan Bapak/Ibu</strong> '
    . 'sebelum dikirim ke e-Rapor. Tanda <strong>⚠️ draf berubah</strong> berarti catatan tersimpan sudah '
    . 'tidak sama dengan draf menurut data/aturan terbaru; klik tombol <strong>↻ Draf ulang</strong> di murid itu '
    . 'untuk mengganti isinya dengan draf terbaru. Sesudah diedit, klik <strong>Simpan Catatan</strong>, lalu tarik tombol '
    . '<strong>🔖 Isi Catatan e-Rapor</strong> ke bilah bookmark dan klik bookmark itu di halaman '
    . 'Input Catatan Walikelas e-Rapor.',
    'alert alert-info'
);

if ($pesanleger) {
    echo $OUTPUT->notification($pesanleger, $pesanlegererror ? 'notifyproblem' : 'notifysuccess');
}

// Upload leger kelas ini untuk mengaktifkan kalimat peringkat.
$jmlperingkat = count($peringkatbynama);
echo html_writer::start_div('card mb-3');
echo html_writer::start_div('card-body py-2');
echo html_writer::start_tag('form', ['method' => 'post', 'enctype' => 'multipart/form-data',
    'class' => 'd-flex flex-wrap align-items-center gap-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cohortid', 'value' => $cohortid]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'uploadleger']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'semester', 'value' => $pilihansemester]);
echo html_writer::tag('strong', '📤 Leger ' . $namakelas);
echo html_writer::empty_tag('input', ['type' => 'file', 'name' => 'leger',
    'accept' => '.xlsx,.xls,.csv', 'class' => 'form-control w-auto']);
echo html_writer::tag('button', 'Upload Leger', ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::tag('small',
    ($jmlperingkat > 0
        ? 'Peringkat kelas ini sudah ada (' . $jmlperingkat . ' murid), kalimat peringkat aktif. '
            . 'Upload lagi untuk memperbarui.'
        : 'Peringkat kelas ini belum ada, penutup catatan masih memakai kalimat umum. '
            . 'Upload leger untuk mengaktifkan kalimat peringkat.')
    . ' Unggah leger dari e-Rapor apa adanya (.xlsx), peringkat dihitung dari rata-rata nilai mata pelajaran. '
            . 'Upload leger sekalian mengaktifkan tebakan ranking untuk murid kelas ini dan menyimpan '
            . 'nilai per mata pelajaran untuk halaman Perkembangan Nilai guru.',
    ['class' => 'text-muted']);
echo html_writer::end_tag('form');
echo html_writer::end_div();
echo html_writer::end_div();

$bookmarklet = html_writer::link('#', '🔖 Isi Catatan e-Rapor ' . $namakelas, [
    'id' => 'bookmarklet-catatan',
    'class' => 'btn btn-warning',
    'title' => 'Tarik tautan ini ke bilah bookmark, buka Input Catatan Walikelas e-Rapor kelas '
        . $namakelas . ', lalu klik bookmarknya',
    'onclick' => "alert('Tarik tautan ini ke bilah bookmark dulu, lalu klik bookmarknya saat halaman Input Catatan Walikelas e-Rapor terbuka.');return false;",
]);

$tombolreset = html_writer::tag('button', '↻ Draf ulang semua murid', [
    'type' => 'button',
    'class' => 'btn btn-outline-danger btn-draf-ulang-semua',
    'title' => 'Ganti isi catatan SEMUA murid dengan draf terbaru. '
        . 'Belum tersimpan sampai klik Simpan Catatan.',
]);

echo html_writer::start_tag('form', ['method' => 'post']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'semester', 'value' => $pilihansemester]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cohortid', 'value' => $cohortid]);
echo html_writer::div(
    html_writer::tag('button', '💾 Simpan Catatan', ['type' => 'submit', 'class' => 'btn btn-success'])
    . ' ' . $tombolreset . ' ' . $bookmarklet,
    'mb-3 d-flex flex-wrap gap-2'
);

echo html_writer::start_div('table-responsive card mb-4');
echo html_writer::start_tag('table', ['class' => 'table table-striped table-hover m-0 table-bordered align-middle']);
echo html_writer::start_tag('thead', ['class' => 'table-dark text-center']);
echo html_writer::start_tag('tr');
echo html_writer::tag('th', 'No');
echo html_writer::tag('th', 'Nama Murid', ['class' => 'text-start']);
echo html_writer::tag('th', 'Catatan Wali Kelas (draf, silakan diedit)', ['class' => 'text-start']);
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');
echo html_writer::start_tag('tbody');

$no = 1;
foreach ($murid as $uid => $u) {
    $nama = ucwords(strtolower(trim($u->lastname)));
    $nis = trim((string)($u->nis ?? ''));
    $k = $kehadiran[$uid];
    $sudahsimpan = isset($tersimpan[$uid]);
    $rank = $peringkatbynis[$nis]
        ?? $peringkatbynama[mb_strtoupper(trim($u->lastname), 'UTF-8')]
        ?? null;
    $drafbaru = buat_draf_catatan($uid, $k, $pembinaan[$uid], $rank['peringkat'] ?? null);
    $teks = $sudahsimpan ? $tersimpan[$uid]->catatan : $drafbaru;
    // Catatan tersimpan sudah tidak sama dengan draf menurut data/aturan
    // terbaru (mis. aturan draf berubah atau kehadiran bertambah).
    $drafberubah = $sudahsimpan && trim((string)$tersimpan[$uid]->catatan) !== trim($drafbaru);

    // Angka yang sudah menyentuh/melewati batas tata tertib diberi
    // warna merah tebal: sakit 5 dan izin 6 adalah batas satu tahun
    // ajaran, alpa 3 adalah ambang pelanggaran sedang.
    $angka = function($label, $nilai, $ambang) {
        if ($nilai >= $ambang) {
            return $label . ' <span class="text-danger fw-bold">' . $nilai . '</span>';
        }
        return $label . ' ' . $nilai;
    };
    $info = 'NIS ' . ($nis !== '' ? s($nis) : '-')
        . '<br><small class="text-muted">' . $angka('Sakit', $k['sakit'], 5)
        . ' · ' . $angka('Ijin', $k['ijin'], 6)
        . ' · ' . $angka('Alpa', $k['alpa'], 3)
        . ' · Dispensasi ' . $k['dispensasi']
        . ($pembinaan[$uid] > 0 ? ' · Pembinaan ' . $pembinaan[$uid] . '×' : '')
        . ($rank ? '<br>Peringkat ' . $rank['peringkat'] . ' dari ' . $rank['total'] : '')
        . '<br>' . ($sudahsimpan ? '✅ Tersimpan' : '📝 Draf otomatis')
        . ($drafberubah ? ' <span class="draf-berubah text-warning fw-bold">⚠️ draf berubah</span>' : '')
        . '</small>';

    echo html_writer::start_tag('tr');
    echo html_writer::tag('td', $no++, ['class' => 'text-center']);
    echo html_writer::tag('td', '<strong>' . s($nama) . '</strong><br>' . $info, ['class' => 'text-nowrap']);
    echo html_writer::tag('td',
        html_writer::tag('textarea', s($teks), [
            'name' => 'catatan[' . $uid . ']',
            'class' => 'form-control catatan-murid',
            'rows' => 3,
            'data-nis' => $nis,
            'data-nama' => trim($u->lastname),
            'oninput' => 'updateBookmarkletCatatan()',
        ])
        . '<div class="d-flex align-items-center gap-2 mt-1">'
        . html_writer::tag('button', '↻ Draf ulang', [
            'type' => 'button',
            'class' => 'btn btn-sm btn-outline-primary btn-draf-ulang',
            'title' => 'Ganti isi kotak ini dengan draf terbaru menurut data kehadiran sekarang. '
                . 'Belum tersimpan sampai klik Simpan Catatan.',
            'data-draf' => $drafbaru,
        ])
        . '<small class="text-muted"><span class="jml-karakter">' . mb_strlen($teks) . '</span> karakter</small>'
        . '</div>'
    );
    echo html_writer::end_tag('tr');
}

echo html_writer::end_tag('tbody');
echo html_writer::end_tag('table');
echo html_writer::end_div();

echo html_writer::div(
    html_writer::tag('button', '💾 Simpan Catatan', ['type' => 'submit', 'class' => 'btn btn-success'])
    . ' ' . $tombolreset . ' ' . $bookmarklet,
    'mb-3 d-flex flex-wrap gap-2'
);
echo html_writer::end_tag('form');

// Bookmarklet dibangun ulang dari isi textarea saat ini, jadi hasil edit
// yang belum disimpan pun ikut terkirim ke e-Rapor.
echo html_writer::script(<<<'JS'
function updateBookmarkletCatatan() {
    var data = [];
    document.querySelectorAll('textarea.catatan-murid').forEach(function(t) {
        data.push([t.getAttribute('data-nis'), t.getAttribute('data-nama'), t.value.trim()]);
        var counter = t.parentElement.querySelector('.jml-karakter');
        if (counter) { counter.textContent = t.value.length; }
    });
    var code = "(function(){"
        + "var data=" + JSON.stringify(data) + ";"
        + "function norm(s){return (s||'').toLowerCase().replace(/\\s+/g,' ').trim();}"
        + "var byNis={},byNama={};"
        + "data.forEach(function(d){if(d[0]){byNis[String(d[0]).trim()]=d;}byNama[norm(d[1])]=d;});"
        + "var filled=0,missing=[];"
        + "var setter=Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype,'value').set;"
        + "document.querySelectorAll('table tbody tr').forEach(function(row){"
        + "var cells=row.querySelectorAll('td');var areas=row.querySelectorAll('textarea');"
        + "if(cells.length<4||areas.length<1){return;}"
        + "var nis=cells[3].textContent.trim();var nama=cells[1].textContent.trim();"
        + "var d=byNis[nis]||byNama[norm(nama)];"
        + "if(!d){missing.push(nama+' ('+nis+')');return;}"
        + "setter.call(areas[0],d[2]);"
        + "areas[0].dispatchEvent(new Event('input',{bubbles:true}));"
        + "areas[0].dispatchEvent(new Event('change',{bubbles:true}));"
        + "filled++;});"
        + "alert('Catatan terisi: '+filled+' murid.'"
        + "+(missing.length?'\\nTidak ketemu di data SIM: '+missing.join(', '):'')"
        + "+'\\nPeriksa dulu, lalu klik Simpan Data di e-Rapor.');"
        + "})();";
    document.querySelectorAll('#bookmarklet-catatan').forEach(function(a) {
        a.href = 'javascript:' + encodeURIComponent(code);
    });
}
document.querySelectorAll('.btn-draf-ulang').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var td = btn.closest('td');
        var area = td ? td.querySelector('textarea.catatan-murid') : null;
        if (!area) { return; }
        var draf = btn.getAttribute('data-draf') || '';
        if (area.value.trim() === draf.trim()) {
            alert('Isi catatan ini sudah sama dengan draf terbaru.');
            return;
        }
        if (!confirm('Ganti isi catatan murid ini dengan draf terbaru?\\n'
            + 'Isi sekarang akan tertimpa di kotak ini, dan baru tersimpan '
            + 'sesudah klik Simpan Catatan.')) {
            return;
        }
        area.value = draf;
        area.dispatchEvent(new Event('input', {bubbles: true}));
        var tr = btn.closest('tr');
        var tanda = tr ? tr.querySelector('.draf-berubah') : null;
        if (tanda) { tanda.style.display = 'none'; }
        updateBookmarkletCatatan();
        area.focus();
    });
});
document.querySelectorAll('.btn-draf-ulang-semua').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var tombol = document.querySelectorAll('.btn-draf-ulang');
        if (!confirm('Ganti isi catatan SEMUA ' + tombol.length + ' murid dengan draf terbaru?\\n'
            + 'Catatan yang sudah diedit manual ikut tertimpa di kotak isian, '
            + 'dan baru tersimpan sesudah klik Simpan Catatan.\\n'
            + 'Kalau ragu, batalkan lalu muat ulang halaman untuk membatalkan perubahan yang belum disimpan.')) {
            return;
        }
        tombol.forEach(function(b) {
            var td = b.closest('td');
            var area = td ? td.querySelector('textarea.catatan-murid') : null;
            if (!area) { return; }
            area.value = b.getAttribute('data-draf') || '';
            var tr = b.closest('tr');
            var tanda = tr ? tr.querySelector('.draf-berubah') : null;
            if (tanda) { tanda.style.display = 'none'; }
        });
        updateBookmarkletCatatan();
        alert('Catatan ' + tombol.length + ' murid sudah diganti draf terbaru.\\n'
            + 'Periksa dulu, lalu klik Simpan Catatan.');
    });
});
updateBookmarkletCatatan();
JS);

echo $OUTPUT->footer();
