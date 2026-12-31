<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Format tanggal Indonesia
 */
function tanggal_indo($timestamp = null, $mode = 'full') {
    $timestamp = $timestamp ?: time();

    $hari = [
        'Minggu', 'Senin', 'Selasa', 'Rabu',
        'Kamis', 'Jumat', 'Sabtu'
    ];

    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];

    $hariIndex = (int) date('w', $timestamp);
    $tgl       = date('d', $timestamp);
    $bulanIdx  = (int) date('m', $timestamp);
    $tahun     = date('Y', $timestamp);

    if ($mode == 'judul') {
        return $hari[$hariIndex] . ' ' . $tgl . ' ' . $bulan[$bulanIdx] . ' ' . $tahun;
    }

    if ($mode == 'bulan') {
        return $bulan[$bulanIdx] . ' ' . $tahun;
    }

    if ($mode == 'tanggal') {
        return $tgl . ' ' . $bulan[$bulanIdx] . ' ' . $tahun;
    }

    if ($mode == 'hari') {
        return $hari[$hariIndex];
    }

    if ($mode == 'jam') {
        return date('H:i', $timestamp);
    }

    if ($mode == 'tglbulan') {
        return $tgl . ' ' . $bulan[$bulanIdx];
    }

    return $hari[$hariIndex] . ', ' .
           $tgl . ' ' .
           $bulan[$bulanIdx] . ' ' .
           $tahun .
           ' Pukul ' . date('H:i', $timestamp);
}

// nama murid
function format_nama_siswa($nama) {
    return ucwords(strtolower(trim($nama)));
}

/**
 * Ambil nama kelas dari ID cohort
 */
function get_nama_kelas($id) {
    global $DB;
    return ($DB->get_field('cohort', 'name', ['id' => $id]) ?: "Kelas #$id");
}

// fungsi hari sekolah
function jurnalmengajar_get_hari_sekolah() {
    $hari = get_config('local_jurnalmengajar', 'harisekolah');

    if (empty($hari)) {
        $hari = 'Senin,Selasa,Rabu,Kamis,Jumat';
    }

    $hari_array = explode(',', $hari);

    $result = [];
    foreach ($hari_array as $h) {
        $h = trim($h);
        $result[$h] = $h;
    }

    return $result;
}

//Fungsi urutan hari
function jurnalmengajar_get_urutan_hari() {
    $hari = get_config('local_jurnalmengajar', 'harisekolah');

    if (empty($hari)) {
        $hari = 'Senin,Selasa,Rabu,Kamis,Jumat';
    }

    $hari_array = explode(',', $hari);

    $urut = [];
    $no = 1;

    foreach ($hari_array as $h) {
        $urut[trim($h)] = $no;
        $no++;
    }

    return $urut;
}

//Fungsi hari ini
function jurnalmengajar_get_hari_ini() {
    $map = [
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
        'Sunday' => 'Minggu'
    ];

    $hari = date('l');
    return $map[$hari] ?? '';
}

// Konversi timestamp → nama hari Indonesia
function jurnalmengajar_get_hari_by_timestamp($timestamp) {

    $map = [
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
        'Sunday' => 'Minggu'
    ];

    $hari = date('l', $timestamp);

    return $map[$hari] ?? '';
}

/**
 * Cek tanggal libur
 */
function jurnalmengajar_cek_libur($tanggal) {
    $tanggallibur = get_config('local_jurnalmengajar', 'tanggallibur');

    if (empty($tanggallibur)) return false;

    $lines = preg_split('/\r\n|\r|\n/', $tanggallibur);

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line == '') continue;

        if (stripos($line, 's/d') !== false) {
            list($start, $end) = explode('s/d', $line);
            $start = trim($start);
            $end   = trim($end);

            if (strtotime($tanggal) >= strtotime($start) && strtotime($tanggal) <= strtotime($end)) {
                return true;
            }
        } else {
            if ($tanggal == $line) {
                return true;
            }
        }
    }

    return false;
}

// cek asesmen
function jurnalmengajar_is_tanggal_asesmen($tanggal = null) {
    if (!$tanggal) {
        $tanggal = date('Y-m-d');
    }

    $config = get_config('local_jurnalmengajar');
    $data = trim($config->tanggalasesmen ?? '');

    if (empty($data)) {
        return false;
    }

    $lines = explode("\n", $data);

    foreach ($lines as $line) {
        $line = trim($line);
        if (preg_match('/(\d{4}-\d{2}-\d{2})\s+s\/d\s+(\d{4}-\d{2}-\d{2})/', $line, $m)) {
            $mulai = strtotime($m[1]);
            $selesai = strtotime($m[2]);
            $cek = strtotime($tanggal);

            if ($cek >= $mulai && $cek <= $selesai) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Cek apakah KBM ditiadakan untuk kelas tertentu.
 */
function jurnalmengajar_is_kbm_ditiadakan($kelas, $tanggal = null) {

    if (empty($tanggal)) {
        $tanggal = date('Y-m-d');
    }

    $config = get_config('local_jurnalmengajar', 'kbm_ditiadakan_kelas');

    if (empty($config)) {
        return false;
    }

    if (!preg_match('/^(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)/i', trim($kelas), $m)) {
        return false;
    }

    $jenjang = strtoupper($m[1]);
    $lines = preg_split('/\r\n|\r|\n/', $config);

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (!str_contains($line, '|')) continue;

        list($kelasconfig, $tanggalconfig) = explode('|', $line, 2);

        if (strtoupper(trim($kelasconfig)) !== $jenjang) continue;

        $tanggalconfig = trim($tanggalconfig);

        if (stripos($tanggalconfig, 's/d') !== false) {
            list($awal, $akhir) = explode('s/d', $tanggalconfig);
            $awal  = trim($awal);
            $akhir = trim($akhir);

            if (strtotime($tanggal) >= strtotime($awal) && strtotime($tanggal) <= strtotime($akhir)) {
                return true;
            }
        } else {
            if ($tanggal === $tanggalconfig) {
                return true;
            }
        }
    }

    return false;
}

/**
 * CEK JAM TIDAK BELAJAR (KEGIATAN SPESIFIK)
 * Membaca data kegiatan dari tabel agar dihitung sebagai libur / pengurang JP.
 */
function jurnalmengajar_is_jam_kegiatan($tanggal_timestamp, $kelas, $jamke) {
    global $DB;
    static $cache = [];
    static $cohortmap = null;

    if ($cohortmap === null) {
        $cohortmap = [];
        $cohorts = $DB->get_records('cohort', null, '', 'id,name');
        foreach ($cohorts as $c) {
            $cohortmap[$c->id] = $c->name;
        }
    }

    if (!isset($cache[$tanggal_timestamp])) {
        $kegiatan = $DB->get_records('local_jurnalmengajar_kegiatan', ['tanggal' => $tanggal_timestamp]);
        $global_jam = [];
        $kelas_jam = [];

        if ($kegiatan) {
            foreach ($kegiatan as $keg) {
                $jam_batal = array_filter(array_map('trim', explode(',', $keg->jamke)));
                
                if (empty($keg->kelas)) {
                    $global_jam = array_merge($global_jam, $jam_batal);
                } else {
                    $namakelas = isset($cohortmap[$keg->kelas]) ? $cohortmap[$keg->kelas] : $keg->kelas;
                    
                    if (!isset($kelas_jam[$namakelas])) {
                        $kelas_jam[$namakelas] = [];
                    }
                    $kelas_jam[$namakelas] = array_merge($kelas_jam[$namakelas], $jam_batal);
                    
                    // Simpan juga versi ID-nya sebagai fallback
                    if (!isset($kelas_jam[$keg->kelas])) {
                        $kelas_jam[$keg->kelas] = [];
                    }
                    $kelas_jam[$keg->kelas] = array_merge($kelas_jam[$keg->kelas], $jam_batal);
                }
            }
        }
        $cache[$tanggal_timestamp] = [
            'global' => array_unique($global_jam),
            'kelas' => $kelas_jam
        ];
    }

    $jam_string = (string)$jamke;
    
    // Cek kegiatan global
    if (in_array($jam_string, $cache[$tanggal_timestamp]['global'])) {
        return true;
    }

    // Cek kegiatan per kelas
    if (isset($cache[$tanggal_timestamp]['kelas'][$kelas]) && in_array($jam_string, $cache[$tanggal_timestamp]['kelas'][$kelas])) {
        return true;
    }

    return false;
}

/**
 * Ambil cutoff berdasarkan kode kelas
 */
function jurnalmengajar_get_cutoff_by_kelas($kelas_target, $timestamp = null) {
    $config = get_config('local_jurnalmengajar', 'cutoff_kelas');
    if (empty($config)) return null;

    if ($timestamp === null) {
        $timestamp = time();
    }

    $tahun = date('Y', $timestamp);
    $lines = preg_split('/\r\n|\r|\n/', $config);

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line == '') continue;

        if (!preg_match('/^([A-Z0-9]+)\|(\d{4}-\d{2}-\d{2})$/', $line, $m)) {
            continue;
        }

        $kelas = strtoupper($m[1]);
        $tanggal = $m[2];

        if ($kelas === strtoupper($kelas_target) && strpos($tanggal, $tahun . '-') === 0) {
            return strtotime($tanggal);
        }
    }

    return null;
}

// Hitung pengurang target karena libur, asesmen, dan kegiatan spesifik
function jurnalmengajar_get_pengurang_target_libur($userid, $tanggal_awal, $tanggal_akhir) {
    require_once(__DIR__.'/jadwal_acuan_lib.php');

    $pengurang = 0;
    $tanggallibur = get_config('local_jurnalmengajar', 'tanggallibur');
    $tanggalasesmen = get_config('local_jurnalmengajar', 'tanggalasesmen');
    $kbmditiadakan = get_config('local_jurnalmengajar', 'kbm_ditiadakan_kelas');

    $jadwal = jurnalmengajar_get_jadwal_acuan();

    if (!empty($tanggallibur)) {
        $lines = preg_split('/\r\n|\r|\n/', $tanggallibur);
    } else {
        $lines = [];
    }

    // 1. PENGURANG LIBUR UMUM (Konfigurasi)
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line == '') continue;

        $daftar_tanggal = [];

        if (stripos($line, 's/d') !== false) {
            list($start, $end) = explode('s/d', $line);
            $start_ts = strtotime(trim($start));
            $end_ts   = strtotime(trim($end));

            if (!$start_ts || !$end_ts) continue;

            for ($t = $start_ts; $t <= $end_ts; $t += 86400) {
                $daftar_tanggal[] = $t;
            }
        } else {
            $timestamp = strtotime($line);
            if (!$timestamp) continue;
            $daftar_tanggal[] = $timestamp;
        }

        foreach ($daftar_tanggal as $timestamp) {
            if ($timestamp < $tanggal_awal || $timestamp > $tanggal_akhir) continue;

            $hari = jurnalmengajar_get_hari_by_timestamp($timestamp);

            foreach ($jadwal as $j) {
                if ($j['userid'] != $userid) continue;
                if ($j['hari'] != $hari) continue;

                $kelas = isset($j['kelas']) ? trim($j['kelas']) : '';
                $kelas_level = null;

                if (preg_match('/\b(VI|IX|XII)\b/i', $kelas, $match)) {
                    $kelas_level = strtoupper($match[1]);
                }

                $cutoff = null;
                if ($kelas_level) {
                    $cutoff = jurnalmengajar_get_cutoff_by_kelas($kelas_level, $timestamp);
                }

                if (!empty($cutoff) && $timestamp >= $cutoff) continue;
                
                if (jurnalmengajar_is_kbm_ditiadakan($kelas, date('Y-m-d', $timestamp))) continue;

                $pengurang++;
            }
        }
    }

    // 2. PENGURANG ASESMEN
    for ($t = strtotime(date('Y-m-d', $tanggal_awal)); $t <= strtotime(date('Y-m-d', $tanggal_akhir)); $t += 86400) {
        $tanggal = date('Y-m-d', $t);

        if (!jurnalmengajar_is_tanggal_asesmen($tanggal)) continue;

        $hari = jurnalmengajar_get_hari_by_timestamp($t);

        foreach ($jadwal as $j) {
            if ($j['userid'] != $userid) continue;
            if ($j['hari'] != $hari) continue;

            $kelas = isset($j['kelas']) ? trim($j['kelas']) : '';
            $kelas_level = null;

            if (preg_match('/\b(VI|IX|XII)\b/i', $kelas, $match)) {
                $kelas_level = strtoupper($match[1]);
            }

            $cutoff = null;
            if ($kelas_level) {
                $cutoff = jurnalmengajar_get_cutoff_by_kelas($kelas_level, $t);
            }

            if (!empty($cutoff) && $t >= $cutoff) continue;
            if (jurnalmengajar_is_kbm_ditiadakan($kelas, $tanggal)) continue;

            $pengurang++;
        }
    }
    
    // 3. PENGURANG KEGIATAN SPESIFIK (JAM TIDAK BELAJAR)
    for ($t = strtotime(date('Y-m-d', $tanggal_awal)); $t <= strtotime(date('Y-m-d', $tanggal_akhir)); $t += 86400) {
        $tanggal = date('Y-m-d', $t);

        // Jangan hitung ganda jika hari ini sudah libur atau asesmen
        if (jurnalmengajar_cek_libur($tanggal) || jurnalmengajar_is_tanggal_asesmen($tanggal)) {
            continue;
        }

        $hari = jurnalmengajar_get_hari_by_timestamp($t);

        foreach ($jadwal as $j) {
            if ($j['userid'] != $userid) continue;
            if ($j['hari'] != $hari) continue;

            $kelas = isset($j['kelas']) ? trim($j['kelas']) : '';
            $jamke = isset($j['jamke']) ? trim($j['jamke']) : null;
            $kelas_level = null;

            if (preg_match('/\b(VI|IX|XII)\b/i', $kelas, $match)) {
                $kelas_level = strtoupper($match[1]);
            }

            $cutoff = null;
            if ($kelas_level) {
                $cutoff = jurnalmengajar_get_cutoff_by_kelas($kelas_level, $t);
            }
            if (!empty($cutoff) && $t >= $cutoff) continue;

            // Jangan hitung ganda dengan KBM ditiadakan
            if (jurnalmengajar_is_kbm_ditiadakan($kelas, $tanggal)) {
                continue;
            }

            // Jika jam ini masuk di data kegiatan, tambahkan sebagai pengurang
            if ($jamke !== null && jurnalmengajar_is_jam_kegiatan($t, $kelas, $jamke)) {
                $pengurang++;
            }
        }
    }

    return $pengurang;
}

// ===============================
// Fungsi ambil beban mengajar guru harian
// ===============================
function jurnalmengajar_get_beban_jam_guru_by_date($timestamp) {
    require_once(__DIR__.'/jadwal_acuan_lib.php');

    $jadwal = jurnalmengajar_get_jadwal_acuan();
    $beban = [];

    if (empty($timestamp) || !is_numeric($timestamp)) {
        $timestamp = time();
    }

    $maphari = [
        'Senin' => 0, 'Selasa' => 1, 'Rabu' => 2,
        'Kamis' => 3, 'Jumat' => 4, 'Sabtu' => 5, 'Minggu' => 6,
    ];

    foreach ($jadwal as $j) {
        if (empty($j['userid'])) continue;

        $userid = $j['userid'];
        $kelas  = isset($j['kelas']) ? trim($j['kelas']) : '';

        $kelas_level = null;
        if (preg_match('/\b(VI|IX|XII)\b/i', $kelas, $match)) {
            $kelas_level = strtoupper($match[1]);
        }

        $offset = $maphari[$j['hari']] ?? 0;
        $timestampjadwal = strtotime("+$offset day", $timestamp);

$cutoff = null;
        if ($kelas_level) {
            $cutoff = jurnalmengajar_get_cutoff_by_kelas($kelas_level, $timestampjadwal);
            if (!empty($cutoff) && $timestampjadwal >= $cutoff) continue;
        }

        // --- TAMBAHAN PERBAIKAN BUG: Cek Tanggal Libur & Asesmen ---
        $tanggal_format_jadwal = date('Y-m-d', $timestampjadwal);
        if (jurnalmengajar_cek_libur($tanggal_format_jadwal)) {
            continue;
        }
        if (jurnalmengajar_is_tanggal_asesmen($tanggal_format_jadwal)) {
            continue;
        }
        // -----------------------------------------------------------

        if (jurnalmengajar_is_kbm_ditiadakan($kelas, $tanggal_format_jadwal)) {
            continue;
        }
        
        // 🔍 FILTER JAM TIDAK BELAJAR KEGIATAN SPESIFIK
        $jamke = isset($j['jamke']) ? trim($j['jamke']) : null;
        if ($jamke !== null && jurnalmengajar_is_jam_kegiatan($timestampjadwal, $kelas, $jamke)) {
            continue;
        }

        if (!isset($beban[$userid])) {
            $beban[$userid] = 0;
        }
        $beban[$userid]++;
    }

    return $beban;
}

/**
 * Hitung beban mengajar guru selama 1 bulan.
 */
function jurnalmengajar_get_beban_jam_guru_bulan($bulan, $tahun) {
    require_once(__DIR__ . '/jadwal_acuan_lib.php');

    $jadwal = jurnalmengajar_get_jadwal_acuan();
    $beban = [];
    list($awal, $akhir) = jurnalmengajar_get_range_bulan($bulan, $tahun);
    $cutoff_cache = [];

    for ($ts = $awal; $ts <= $akhir; $ts += 86400) {
        $tanggal = date('Y-m-d', $ts);
        $hari = jurnalmengajar_get_hari_by_timestamp($ts);

        if (!array_key_exists($hari, jurnalmengajar_get_hari_sekolah())) continue;
        if (jurnalmengajar_cek_libur($tanggal)) continue;
        if (jurnalmengajar_is_tanggal_asesmen($tanggal)) continue;

        foreach ($jadwal as $j) {
            if ($j['hari'] != $hari) continue;

            $userid = $j['userid'];
            if (empty($userid)) continue;

            $kelas = trim($j['kelas'] ?? '');
            $kelas_level = null;

            if (preg_match('/\b(VI|IX|XII)\b/i', $kelas, $m)) {
                $kelas_level = strtoupper($m[1]);
            }

            if ($kelas_level) {
                if (!isset($cutoff_cache[$kelas_level])) {
                    $cutoff_cache[$kelas_level] = jurnalmengajar_get_cutoff_by_kelas($kelas_level, $ts);
                }
                $cutoff = $cutoff_cache[$kelas_level];
                if (!empty($cutoff) && $ts >= $cutoff) continue;
            }

            if (jurnalmengajar_is_kbm_ditiadakan($kelas, $tanggal)) {
                continue;
            }

            // 🔍 FILTER JAM TIDAK BELAJAR KEGIATAN SPESIFIK
            $jamke = isset($j['jamke']) ? trim($j['jamke']) : null;
            if ($jamke !== null && jurnalmengajar_is_jam_kegiatan($ts, $kelas, $jamke)) {
                continue;
            }

            if (!isset($beban[$userid])) {
                $beban[$userid] = 0;
            }
            $beban[$userid]++;
        }
    }

    return $beban;
}

// ======================================
// Load snapshot beban mengajar semester
// ======================================
function jurnalmengajar_load_beban_snapshot($tahunajaran, $semester) {
    if (empty($tahunajaran) || empty($semester)) return [];
    $tahunajaran_file = str_replace('/', '_', trim($tahunajaran));
    $semester_file = strtolower(trim($semester));
    $filepath = __DIR__ . '/data/beban/beban_' . $tahunajaran_file . '_' . $semester_file . '.json';
    
    if (!file_exists($filepath)) return [];
    
    $json = file_get_contents($filepath);
    if ($json === false) return [];
    
    $data = json_decode($json, true);
    if (!is_array($data)) return [];
    
    return $data;
}

// ======================================
// Generate snapshot beban semester
// ======================================
function jurnalmengajar_generate_beban_snapshot($tahunajaran, $semester) {
    global $CFG;

    $beban = jurnalmengajar_get_beban_jam_guru_by_date(time());
    if (empty($beban)) return false;

    $tahunajaran_file = str_replace('/', '_', trim($tahunajaran));
    $semester_file = strtolower(trim($semester));
    $folder = __DIR__ . '/data/beban';

    if (!file_exists($folder)) mkdir($folder, 0755, true);

    $filepath = $folder . '/beban_' . $tahunajaran_file . '_' . $semester_file . '.json';
    $json = json_encode($beban, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
    $result = file_put_contents($filepath, $json);
    if ($result === false) return false;
    
    return true;
}

// ======================================
// Deteksi tahun ajaran dari timestamp
// ======================================
function jurnalmengajar_get_tahunajaran_by_timestamp($timestamp = null) {
    if (empty($timestamp)) $timestamp = time();

    $bulan = (int)date('n', $timestamp);
    $tahun = (int)date('Y', $timestamp);

    if ($bulan >= 7) return $tahun . '/' . ($tahun + 1);
    
    return ($tahun - 1) . '/' . $tahun;
}

// ======================================
// Ambil awal semester dari jurnal pertama
// ======================================
function jurnalmengajar_get_awal_semester_dari_jurnal($tahunajaran, $semester) {
    global $DB;
    $tahun = explode('/', $tahunajaran);

    if ($semester == 'Ganjil') {
        $start = strtotime($tahun[0] . '-07-01 00:00:00');
        $end   = strtotime($tahun[0] . '-12-31 23:59:59');
    } else {
        $start = strtotime($tahun[1] . '-01-01 00:00:00');
        $end   = strtotime($tahun[1] . '-06-30 23:59:59');
    }

    $sql = "SELECT MIN(timecreated) FROM {local_jurnalmengajar} WHERE timecreated BETWEEN ? AND ?";
    $first = $DB->get_field_sql($sql, [$start, $end]);

    return $first ?: $start;
}

// ======================================
// Hitung total minggu semester
// ======================================
function jurnalmengajar_get_total_minggu_semester($tahunajaran, $semester) {
    global $DB;

    $awal = jurnalmengajar_get_awal_semester_dari_jurnal($tahunajaran, $semester);
    $tahun = explode('/', $tahunajaran);

    if ($semester == 'Ganjil') {
        $start = strtotime($tahun[0] . '-07-01 00:00:00');
        $end   = strtotime($tahun[0] . '-12-31 23:59:59');
    } else {
        $start = strtotime($tahun[1] . '-01-01 00:00:00');
        $end   = strtotime($tahun[1] . '-06-30 23:59:59');
    }

    $sql = "SELECT MAX(timecreated) FROM {local_jurnalmengajar} WHERE timecreated BETWEEN ? AND ?";
    $terakhir = $DB->get_field_sql($sql, [$start, $end]);

    if (empty($terakhir)) return 1;

    $selisih_hari = floor(($terakhir - $awal) / 86400);
    $totalminggu = floor($selisih_hari / 7) + 1;

    if ($totalminggu < 1) $totalminggu = 1;

    return $totalminggu;
}

// ===============================
// Ambil semua kelas (cohort)
// ===============================
function jurnalmengajar_get_all_kelas() {
    global $DB;
    $sql = "SELECT name FROM {cohort} ORDER BY name ASC";
    $records = $DB->get_records_sql($sql);

    $kelas = [];
    foreach ($records as $r) {
        $kelas[$r->name] = $r->name;
    }
    return $kelas;
}

// ===============================
// Ambil siswa dari kelas (cohort)
// ===============================
function jurnalmengajar_get_siswa_by_kelas($kelas) {
    global $DB;
    return $DB->get_records_sql("
        SELECT u.id, u.firstname, u.lastname
        FROM {user} u
        JOIN {cohort_members} cm ON cm.userid = u.id
        JOIN {cohort} c ON c.id = cm.cohortid
        WHERE c.name = ?
        ORDER BY u.lastname
    ", [$kelas]);
}

function jurnalmengajar_get_stempel_path() {
    global $CFG;
    $context = context_system::instance();
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'local_jurnalmengajar', 'stempel', 0, 'itemid, filepath, filename', false);

    foreach ($files as $file) {
        $tempfile = $CFG->tempdir . '/' . $file->get_filename();
        $file->copy_content_to($tempfile);
        return $tempfile;
    }
    return '';
}

// ===============================
// Ambil NIS user dari profile field
// ===============================
function jurnalmengajar_get_nis_user($userid) {
    global $DB;
    return $DB->get_field_sql("
        SELECT d.data
        FROM {user_info_data} d
        JOIN {user_info_field} f ON f.id = d.fieldid
        WHERE f.shortname = 'nis' AND d.userid = ?
    ", [$userid]);
}

// ===============================
// Ambil range timestamp 1 bulan
// ===============================
function jurnalmengajar_get_range_bulan($bulan, $tahun) {
    if (empty($bulan) || empty($tahun)) return [null, null];
    
    $bulan = str_pad($bulan, 2, '0', STR_PAD_LEFT);
    $awal  = strtotime("$tahun-$bulan-01 00:00:00");
    $akhir = strtotime(date("Y-m-t", $awal) . ' 23:59:59');

    return [$awal, $akhir];
}

function jurnalmengajar_get_range($tanggal = null, $bulan = null, $tahun = null) {
    if (!empty($tanggal) && strtotime($tanggal)) {
        return [strtotime("$tanggal 00:00:00"), strtotime("$tanggal 23:59:59")];
    }
    if (!empty($bulan) && !empty($tahun)) {
        return jurnalmengajar_get_range_bulan($bulan, $tahun);
    }
    return [null, null];
}

// =================================
// Ambil ttd tandatangan kepsek
// =================================
function jurnalmengajar_get_ttd_path() {
    global $CFG;
    $context = context_system::instance();
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'local_jurnalmengajar', 'ttd', 0, 'itemid, filepath, filename', false);

    if ($files) {
        $file = reset($files);
        $temp = $CFG->tempdir . '/' . $file->get_filename();
        $file->copy_content_to($temp);
        return $temp;
    }
    return '';
}

// fungsi ambil kelas dari mapping wali kelas
// Format BARU (per tahun ajaran, sejak 2026-11-13):
//   { "2026/2027": { cohortid: userid }, "2025/2026": { ... } }
// Format LAMA { cohortid: userid } tetap didukung.
// Tanpa $tahunajaran, yang dicari adalah kelas yang diwalikan
// guru ini pada tahun ajaran BERJALAN — guru yang hanya wali
// kelas tahun lalu (bukan tahun ini) bukan wali kelas lagi.
function jurnalmengajar_get_kelas_wali($userid, $tahunajaran = null) {
    $json = get_config('local_jurnalmengajar', 'wali_kelas_mapping');
    $mapping = json_decode($json, true);

    if (!is_array($mapping)) return 0;

    if (empty($tahunajaran)) {
        $tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
        if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
            $tahunajaran = $tahunajaran_config;
        } else {
            $tahunajaran = jurnalmengajar_get_tahunajaran_by_timestamp();
        }
    }

    // Cek apakah mapping masih format lama (nilainya userid, bukan array)
    $is_flat = true;
    foreach ($mapping as $nilai) {
        if (is_array($nilai)) {
            $is_flat = false;
            break;
        }
    }

    if ($is_flat) {
        foreach ($mapping as $cohortid => $waliid) {
            if ((int)$waliid === (int)$userid) return (int)$cohortid;
        }
        return 0;
    }

    // Format baru: cari hanya di tahun ajaran yang diminta
    if (isset($mapping[$tahunajaran]) && is_array($mapping[$tahunajaran])) {
        foreach ($mapping[$tahunajaran] as $cohortid => $waliid) {
            if ((int)$waliid === (int)$userid) return (int)$cohortid;
        }
    }
    return 0;
}

// fungsi ambil wali kelas dari sebuah kelas (kebalikan
// jurnalmengajar_get_kelas_wali): mengembalikan userid wali
// kelas untuk $cohortid pada $tahunajaran (default: tahun
// ajaran berjalan), atau 0 kalau tidak ada. Paham format
// BARU per tahun ajaran dan format LAMA.
function jurnalmengajar_get_wali_kelas($cohortid, $tahunajaran = null) {
    $json = get_config('local_jurnalmengajar', 'wali_kelas_mapping');
    $mapping = json_decode($json, true);

    if (!is_array($mapping)) return 0;

    if (empty($tahunajaran)) {
        $tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
        if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
            $tahunajaran = $tahunajaran_config;
        } else {
            $tahunajaran = jurnalmengajar_get_tahunajaran_by_timestamp();
        }
    }

    // Format baru: cari di sub-mapping tahun ajaran yang diminta
    if (isset($mapping[$tahunajaran]) && is_array($mapping[$tahunajaran])) {
        return (int)($mapping[$tahunajaran][(int)$cohortid] ?? 0);
    }

    // Format lama {cohortid: userid} — hanya kalau seluruh mapping datar
    foreach ($mapping as $nilai) {
        if (is_array($nilai)) return 0;
    }
    return (int)($mapping[(int)$cohortid] ?? 0);
}

// fungsi wali kelas
function is_wali_kelas($userid, $tahunajaran = null) {
    $kelas = jurnalmengajar_get_kelas_wali($userid, $tahunajaran);
    return !empty($kelas);
}

/// fungsi plugin file
function local_jurnalmengajar_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_SYSTEM) return false;
    if (!in_array($filearea, ['logo', 'banner'])) return false;

    $fs = get_file_storage();
    $filename = array_pop($args);
    $file = $fs->get_file($context->id, 'local_jurnalmengajar', $filearea, 0, '/', $filename);

    if (!$file || $file->is_directory()) send_file_not_found();

    send_stored_file($file, 0, 0, false, $options);
}

/**
 * Daftar jenis pembinaan murid.
 */
function get_jenis_pembinaan_options() {
    return [
        'Kedisiplinan'     => 'Kedisiplinan',
        'Sikap & Karakter' => 'Sikap & Karakter',
        'Akademik'         => 'Akademik',
        'Kerapian'         => 'Kerapian',
        'Lainnya'          => 'Lainnya'
    ];
}

// MAPPING GURU BK
function is_guru_bk($userid) {
    $json = get_config('local_jurnalmengajar', 'guru_bk_mapping');
    $mapping = json_decode($json, true);

    if (!is_array($mapping)) return false;

    $mapping = array_map('intval', $mapping);
    return in_array((int)$userid, $mapping, true);
}

/**
 * Ambil status guru tidak hadir.
 */
function jurnalmengajar_get_status_takhadir($userid, $tanggal = null) {
    global $DB;
    if (empty($tanggal)) $tanggal = date('Y-m-d');

    $timestamp = strtotime($tanggal . ' 12:00:00');
    $sql = "
        SELECT status
        FROM {local_jurnalmengajar_kehadiran}
        WHERE userid = :userid
          AND tanggalmulai <= :tsmulai
          AND tanggalselesai >= :tsselesai
        ORDER BY id DESC
    ";

    return $DB->get_field_sql($sql, [
        'userid'    => $userid,
        'tsmulai'   => $timestamp,
        'tsselesai' => $timestamp
    ]) ?: false;
}

/**
 * Cek apakah murid termasuk Kristen.
 */
function jurnalmengajar_is_kristen(int $userid): bool {
    global $DB;
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        $records = $DB->get_records('local_jurnalmengajar_kristen');
        foreach ($records as $record) {
            $cache[$record->userid] = true;
        }
    }
    return isset($cache[$userid]);
}

/**
 * Cek apakah murid merupakan peserta mapel.
 */
function jurnalmengajar_is_peserta_mapel(int $userid, string $mapel): bool {
    $iskristen = jurnalmengajar_is_kristen($userid);
    $mapel = core_text::strtolower(trim($mapel));
    $mapel = preg_replace('/\s+/', ' ', $mapel);

    static $mapelislam = ['pendidikan agama islam dan budi pekerti', 'pendidikan al quran'];
    static $mapelkristen = ['pendidikan agama kristen dan budi pekerti', 'pendalaman alkitab'];

    if (in_array($mapel, $mapelkristen, true)) return $iskristen;
    if (in_array($mapel, $mapelislam, true)) return !$iskristen;

    return true;
}

/**
 * Filter daftar peserta sesuai mapel.
 */
function jurnalmengajar_filter_peserta_mapel(array $users, string $mapel): array {
    foreach ($users as $key => $user) {
        if (is_object($user)) {
            if (isset($user->id)) $userid = (int)$user->id;
            else if (isset($user->userid)) $userid = (int)$user->userid;
            else { unset($users[$key]); continue; }
        } else if (is_numeric($user)) {
            $userid = (int)$user;
        } else {
            unset($users[$key]);
            continue;
        }

        if (!jurnalmengajar_is_peserta_mapel($userid, $mapel)) {
            unset($users[$key]);
        }
    }
    return $users;
}

/**
 * ==========================================================
 * LOG AKSES HALAMAN JURNAL MENGAJAR
 * ==========================================================
 *
 * Mencatat:
 * - waktu
 * - userid
 * - nama user
 * - file PHP
 * - IP
 * - URL
 *
 * File log:
 * $CFG->dataroot/logs/jurnalmengajar_access.log
 */
function jurnalmengajar_log_page_access($nama_file = null) {
    global $CFG, $USER;

    // Hanya user yang sudah login.
    if (!isloggedin() || empty($USER->id)) {
        return;
    }

    // Nama file PHP yang sedang dibuka.
    if (empty($nama_file)) {
        $nama_file = basename($_SERVER['SCRIPT_FILENAME'] ?? 'unknown');
    }

    // Folder log Moodle.
    $logdir = $CFG->dataroot . '/logs';

    // Buat folder jika belum ada.
    if (!is_dir($logdir)) {
        if (!mkdir($logdir, 0755, true) && !is_dir($logdir)) {
            return;
        }
    }

    $logfile = $logdir . '/jurnalmengajar_access.log';

    // Nama user.
    $namaguru = trim(
        ($USER->firstname ?? '') . ' ' .
        ($USER->lastname ?? '')
    );

    if ($namaguru === '') {
        $namaguru = 'User ID ' . $USER->id;
    }

    // IP.
    $ip = getremoteaddr();

    // URL.
    $url = $_SERVER['REQUEST_URI'] ?? '';

    // User agent/browser.
    $useragent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    // Bersihkan karakter pemisah agar log tetap satu baris.
    $namaguru = str_replace(
        ['|', "\r", "\n"],
        ['/', '', ''],
        $namaguru
    );

    $nama_file = str_replace(
        ['|', "\r", "\n"],
        ['/', '', ''],
        $nama_file
    );

    $ip = str_replace(
        ['|', "\r", "\n"],
        ['/', '', ''],
        $ip
    );

    $url = str_replace(
        ['|', "\r", "\n"],
        ['/', '', ''],
        $url
    );

    $useragent = str_replace(
        ['|', "\r", "\n"],
        ['/', '', ''],
        $useragent
    );

    // Susun baris log.
    $log = sprintf(
        "%s | userid=%d | guru=%s | file=%s | ip=%s | url=%s | useragent=%s%s",
        date('Y-m-d H:i:s'),
        (int)$USER->id,
        $namaguru,
        $nama_file,
        $ip,
        $url,
        $useragent,
        PHP_EOL
    );

    // Tulis log dengan LOCK agar aman jika beberapa guru
    // membuka halaman bersamaan.
    file_put_contents(
        $logfile,
        $log,
        FILE_APPEND | LOCK_EX
    );
}

/**
 * Peta ketidakhadiran satu jurnal: [userid => alasan resmi].
 *
 * Membaca absenid (berbasis ID) lebih dulu. Bila kosong (data lama),
 * jatuh ke absen (berbasis nama) dan mencocokkan nama persis ke anggota
 * cohort kelas jurnal itu; nama yang tidak ketemu dilewati, tidak ditebak.
 * Alasan diseragamkan ke Sakit, Ijin, Alpa, Dispensasi.
 */
function jurnalmengajar_absen_map($jurnal): array {
    global $DB;

    $seragam = function($alasan) {
        $a = strtolower(trim((string)$alasan));
        $map = [
            'sakit' => 'Sakit', 'skt' => 'Sakit',
            'ijin' => 'Ijin', 'izin' => 'Ijin',
            'alpa' => 'Alpa', 'alpha' => 'Alpa', 'absen' => 'Alpa',
            'dispensasi' => 'Dispensasi', 'dispen' => 'Dispensasi', 'disp' => 'Dispensasi',
        ];
        return $map[$a] ?? null;
    };

    $hasil = [];

    $absenid = json_decode((string)($jurnal->absenid ?? ''), true);
    if (is_array($absenid) && !empty($absenid)) {
        foreach ($absenid as $userid => $alasan) {
            $resmi = $seragam($alasan);
            if ((int)$userid > 0 && $resmi !== null) {
                $hasil[(int)$userid] = $resmi;
            }
        }
        return $hasil;
    }

    $absen = json_decode((string)($jurnal->absen ?? ''), true);
    if (!is_array($absen) || empty($absen) || empty($jurnal->kelas)) {
        return $hasil;
    }

    $anggota = $DB->get_records_sql(
        "SELECT u.id, u.lastname
           FROM {cohort_members} cm
           JOIN {user} u ON u.id = cm.userid
          WHERE cm.cohortid = :cohortid",
        ['cohortid' => (int)$jurnal->kelas]
    );
    $byname = [];
    foreach ($anggota as $u) {
        $byname[mb_strtolower(trim($u->lastname), 'UTF-8')] = (int)$u->id;
    }
    foreach ($absen as $nama => $alasan) {
        $resmi = $seragam($alasan);
        $userid = $byname[mb_strtolower(trim((string)$nama), 'UTF-8')] ?? 0;
        if ($userid > 0 && $resmi !== null) {
            $hasil[$userid] = $resmi;
        }
    }
    return $hasil;
}

/**
 * Teks ketidakhadiran satu jurnal untuk tampilan: "Nama (Alasan), ...".
 * Nama diambil dari lastname murid berdasarkan ID hasil absen_map.
 */
function jurnalmengajar_absen_text($jurnal): string {
    global $DB;
    $map = jurnalmengajar_absen_map($jurnal);
    if (empty($map)) {
        return '';
    }
    $users = $DB->get_records_list('user', 'id', array_keys($map), '', 'id, lastname');
    $parts = [];
    foreach ($map as $userid => $alasan) {
        $nama = $users[$userid]->lastname ?? ('#' . $userid);
        $parts[] = "$nama ($alasan)";
    }
    return implode(', ', $parts);
}

/**
 * Bangun JSON absen berbasis nama dari absenid yang sudah divalidasi.
 * Nama diambil dari lastname murid di database, bukan kiriman klien.
 */
function jurnalmengajar_absen_nama_json(string $absenidjson): string {
    global $DB;
    $map = json_decode($absenidjson, true);
    if (!is_array($map) || empty($map)) {
        return '{}';
    }
    $users = $DB->get_records_list('user', 'id', array_keys($map), '', 'id, lastname');
    $hasil = [];
    foreach ($map as $userid => $alasan) {
        if (isset($users[$userid])) {
            $hasil[$users[$userid]->lastname] = $alasan;
        }
    }
    return json_encode($hasil);
}

/**
 * Netralkan formula injection pada semua sel spreadsheet sebelum disimpan.
 * Sel teks berawalan =, +, -, @, tab, atau CR diberi tanda kutip di depan
 * agar Excel membacanya sebagai teks, bukan rumus.
 */
function jurnalmengajar_netralkan_formula($spreadsheet): void {
    foreach ($spreadsheet->getAllSheets() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $nilai = $cell->getValue();
                if (is_string($nilai) && $nilai !== ''
                        && in_array($nilai[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $cell->setValue("'" . $nilai);
                }
            }
        }
    }
}

/** Netralkan satu baris CSV dari formula injection. */
function jurnalmengajar_netralkan_baris_csv(array $row): array {
    return array_map(function($nilai) {
        if (is_string($nilai) && $nilai !== ''
                && in_array($nilai[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $nilai;
        }
        return $nilai;
    }, $row);
}

/**
 * Validasi isian jurnal, dipakai tambah dan edit.
 * Jam 1-11 urut tanpa kembar, kelas cohort ada, mapel resmi,
 * murid tidak hadir dan pembinaan anggota kelas itu,
 * alasan dan jenis pembinaan dari daftar resmi.
 */
function jurnalmengajar_validasi_jurnal($data): void {
    global $DB;
    if (!preg_match('/^\d+(,\d+)*$/', $data->jamke)) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Isian "Jam Pelajaran Ke" hanya boleh angka dan koma, contoh: 2,3');
    }
    $daftarjam = array_map('intval', explode(',', $data->jamke));
    foreach ($daftarjam as $satu) {
        if ($satu < 1 || $satu > 11) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'Jam Pelajaran Ke harus antara 1 sampai 11.');
        }
    }
    $daftarjam = array_values(array_unique($daftarjam));
    sort($daftarjam);
    $data->jamke = implode(',', $daftarjam);

    if (empty($data->kelas)
            || !$DB->record_exists('cohort', ['id' => (int)$data->kelas])) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Kelas tidak valid.');
    }
    $daftar = get_config('local_jurnalmengajar', 'mapel_list');
    $mapelvalid = $daftar
        ? array_map('trim', explode(',', $daftar))
        : ['Fisika', 'Matematika', 'Bahasa Indonesia'];
    if (!in_array($data->matapelajaran, $mapelvalid, true)) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Mata pelajaran tidak ada di daftar mapel.');
    }

    $anggotakelas = $DB->get_fieldset_sql(
        'SELECT userid FROM {cohort_members} WHERE cohortid = ?',
        [(int)$data->kelas]);
    $anggotakelas = array_map('intval', $anggotakelas);
    $absenidarr = json_decode($data->absenid ?? '{}', true);
    if (!is_array($absenidarr)) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Data murid tidak hadir tidak valid.');
    }
    foreach ($absenidarr as $muridid => $alasan) {
        if (!in_array((int)$muridid, $anggotakelas, true)
                || !in_array($alasan, ['ijin', 'sakit', 'alpa', 'dispensasi'], true)) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'Data murid tidak hadir tidak valid untuk kelas ini.');
        }
    }
    $pembinaanarr = json_decode($data->pembinaanjson ?? '[]', true);
    if (!is_array($pembinaanarr)) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Data pembinaan tidak valid.');
    }
    foreach ($pembinaanarr as $p) {
        if (empty($p['muridid'])
                || !in_array((int)$p['muridid'], $anggotakelas, true)
                || !isset(get_jenis_pembinaan_options()[$p['jenis'] ?? ''])) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'Data pembinaan tidak valid untuk kelas ini.');
        }
    }
}

function jurnalmengajar_bk_nav(string $aktif = ''): string {
    $context = context_system::instance();
    $menu = [
        'layananbk.php' => '📝 Isi Layanan BK',
        'pembinaan.php' => '🎯 Isi Pembinaan',
        'riwayat_pembinaan.php' => '📜 Riwayat Pembinaan',
    ];
    if (has_capability('moodle/site:config', $context)) {
        $menu['riwayat_layananbk.php'] = '🗂️ Riwayat Layanan BK';
    }
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#0d47a1,#1976d2);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#0d47a1;font-weight:700;'
            : 'background:rgba(255,255,255,.14);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_walikelas_nav(string $aktif = ''): string {
    $menu = [
        'wali_kelas.php' => '🪖 Daftar Kelas',
        'jurnal_walikelas.php' => '📝 Isi Jurnal',
        'rekap_jurnal_walikelas.php' => '📋 Rekap Jurnal',
        'export_jurnalwalikelas_form.php' => '📥 Ekspor Jurnal',
        'absensi_harian.php' => '🗓️ Absensi Harian',
        'absensi_bulanan.php' => '📅 Absensi Bulanan',
        'catatan_walikelas.php' => '✍️ Catatan Rapor',
        'ranking_walikelas.php' => '🏆 Ranking Kelas',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#0a1347,#1a237e);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#0a1347;font-weight:700;'
            : 'background:rgba(255,255,255,.14);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_piket_nav(string $aktif = ''): string {
    $menu = [
        'izin_murid.php' => '📝 Isi Surat Izin',
        'rekap_surat_izin.php' => '📋 Rekap Surat Izin',
        'cetak_surat_izin_form.php' => '🖨️ Cetak Banyak Surat',
        'izin_id.php' => '🆔 Lihat ID Surat Izin',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#1b5e20,#2e7d32);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#1b5e20;font-weight:700;'
            : 'background:rgba(255,255,255,.14);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_penilaian_nav(string $aktif = ''): string {
    $menu = [
        'nilaiharian.php' => '📝 Isi Nilai Harian',
        'rekapnilai.php' => '📋 Rekap Nilai Harian',
        'jadwal_pengawas_view.php' => '🪖 Jadwal Pengawas',
        'berita_acara.php' => '🔤 Isi Berita Acara',
        'riwayat_berita_acara.php' => '📜 Riwayat Berita Acara',
        'peserta_tidak_hadir_asesmen.php' => '👥 Tidak Hadir Asesmen',
        'perkembangan_nilai.php' => '📈 Perkembangan Nilai Rapor',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#bf360c,#eb7734);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#bf360c;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_guruwali_nav(string $aktif = ''): string {
    $menu = [
        'jurnalguruwali.php' => '📝 Isi Jurnal Guru Wali',
        'exportguruwali_form.php' => '📤 Ekspor Jurnal',
        'guruwali_view.php' => '👨‍🎓 Murid Binaan',
        'rekap_kehadiran_muridwali.php' => '👥 Rekap Kehadiran',
        'rekap_tidakhadir_muridwali.php' => '🚫 Rekap Tidak Hadir',
        'riwayat_terbaru_muridbinaan.php' => '🆕 Riwayat Terbaru',
        'jadwal_asesmen_muridwali.php' => '🗓️ Jadwal Asesmen',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#4a148c,#7b1fa2);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#4a148c;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_presensi_nav(string $aktif = ''): string {
    $menu = [
        'daftar_tidak_hadir_hari_ini.php' => '🔴 Tidak Hadir Hari Ini',
        'rekap_kehadiran.php' => '👣 Rekap Kehadiran',
        'rekap_tidakhadir.php' => '👥 Rekap Tidak Hadir',
        'riwayat_individu.php' => '🧑‍🧒 Riwayat Individu',
        'riwayat_terbaru.php' => '🆕 Riwayat Terbaru',
        'riwayat_nonaktif.php' => '👋 Riwayat Berhenti',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#2e7d32,#43a047);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#2e7d32;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

function jurnalmengajar_aktivitas_nav(string $aktif = ''): string {
    $menu = [
        'index.php' => '📝 Isi Jurnal',
        'jadwal_view.php' => '📋 Jadwal Guru',
        'riwayat_jurnal.php' => '📜 Riwayat Jurnal',
        'export_form.php' => '📤 Ekspor Jurnal',
        'today.php' => '🟢 Mengajar Hari Ini',
        'jadwal_guru_hari.php' => '🗓️ Jadwal Saya Hari Ini',
        'jam_pelajaran_view.php' => '⏱️ Alokasi Waktu',
        'jadwal_kelas.php' => '🏫 Jadwal Perkelas',
        'jadwal_perhari.php' => '📅 Jadwal Perhari',
        'rekap_perminggu.php' => '👨‍🎓 Rekap Pekanan Guru',
        'rekap_perbulan.php' => '📆 Rekap Bulanan Guru',
        'rekap_kelas_perminggu.php' => '🏫 Rekap Pekanan Kelas',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#01579b,#0288d1);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#01579b;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

/**
 * Periode semester untuk halaman rekap.
 *
 * Pilihan dari parameter ?semester= : berjalan (default, mengikuti
 * setting tanggalawalminggu s.d. hari ini), ganjil (1 Jul s.d. 31 Des
 * tahun pertama tahun_ajaran), genap (1 Jan s.d. 30 Jun tahun kedua,
 * tidak melewati hari ini). Nilai tak dikenal dianggap berjalan.
 *
 * @return array [dari_timestamp, sampai_timestamp, label, semester]
 */
function jurnalmengajar_periode_semester(): array {
    $semester = optional_param('semester', 'berjalan', PARAM_ALPHA);
    if (!in_array($semester, ['berjalan', 'ganjil', 'genap'], true)) {
        $semester = 'berjalan';
    }
    $hariini = strtotime(date('Y-m-d') . ' 23:59:59');

    if ($semester === 'berjalan') {
        $tanggalawal = get_config('local_jurnalmengajar', 'tanggalawalminggu');
        $dari = $tanggalawal ? strtotime($tanggalawal . ' 00:00:00')
            : strtotime(date('Y-m-d') . ' 00:00:00');
        return [$dari, $hariini, 'Semester Berjalan', $semester];
    }

    $tahunajaran = (string)get_config('local_jurnalmengajar', 'tahun_ajaran');
    if (preg_match('/^(\d{4})\/(\d{4})$/', trim($tahunajaran), $m)) {
        $tahun1 = (int)$m[1];
        $tahun2 = (int)$m[2];
    } else {
        $tahun1 = ((int)date('n') >= 7) ? (int)date('Y') : (int)date('Y') - 1;
        $tahun2 = $tahun1 + 1;
        $tahunajaran = $tahun1 . '/' . $tahun2;
    }

    if ($semester === 'ganjil') {
        $dari = strtotime($tahun1 . '-07-01 00:00:00');
        if ($hariini < $dari) {
            // Semester belum mulai: kembali ke berjalan.
            $tanggalawal = get_config('local_jurnalmengajar', 'tanggalawalminggu');
            return [$tanggalawal ? strtotime($tanggalawal . ' 00:00:00') : $hariini,
                $hariini, 'Semester Berjalan', 'berjalan'];
        }
        return [$dari, strtotime($tahun1 . '-12-31 23:59:59'),
            'Semester Ganjil ' . $tahunajaran, $semester];
    }
    $dari = strtotime($tahun2 . '-01-01 00:00:00');
    if ($hariini < $dari) {
        // Semester genap belum mulai: kembali ke berjalan.
        $tanggalawal = get_config('local_jurnalmengajar', 'tanggalawalminggu');
        return [$tanggalawal ? strtotime($tanggalawal . ' 00:00:00') : $hariini,
            $hariini, 'Semester Berjalan', 'berjalan'];
    }
    return [$dari,
        min(strtotime($tahun2 . '-06-30 23:59:59'), $hariini),
        'Semester Genap ' . $tahunajaran, $semester];
}

/**
 * Tiga tombol kapsul pilihan semester (Berjalan/Ganjil/Genap) ke
 * halaman yang sama. Parameter URL lain yang sedang aktif dipertahankan,
 * kecuali semester, sesskey, dan dari/sampai (rentang tanggal mengikuti
 * pilihan semester). Tombol aktif kuning emas seperti menu kapsul lain.
 */
function jurnalmengajar_tombol_semester(string $semesteraktif): string {
    global $PAGE;
    $pertahankan = [];
    foreach ($_GET as $kunci => $nilai) {
        if (in_array($kunci, ['semester', 'sesskey', 'dari', 'sampai'], true)) {
            continue;
        }
        if (is_scalar($nilai)) {
            $pertahankan[$kunci] = $nilai;
        }
    }
    $pilihan = [
        'berjalan' => '▶️ Berjalan',
        'ganjil' => '🍂 Ganjil',
        'genap' => '🌱 Genap',
    ];
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;'
        . 'margin-bottom:16px;">'
        . '<span style="font-weight:700;">Semester:</span>';
    // Semester yang belum mulai tombolnya nonaktif (tidak bisa diklik).
    $tahunajaran = (string)get_config('local_jurnalmengajar', 'tahun_ajaran');
    if (preg_match('/^(\d{4})\/(\d{4})$/', trim($tahunajaran), $m)) {
        $tahun1 = (int)$m[1];
        $tahun2 = (int)$m[2];
    } else {
        $tahun1 = ((int)date('n') >= 7) ? (int)date('Y') : (int)date('Y') - 1;
        $tahun2 = $tahun1 + 1;
    }
    $mulai = [
        'berjalan' => 0,
        'ganjil' => strtotime($tahun1 . '-07-01 00:00:00'),
        'genap' => strtotime($tahun2 . '-01-01 00:00:00'),
    ];
    foreach ($pilihan as $nilai => $label) {
        if (time() < $mulai[$nilai]) {
            $html .= html_writer::tag('span', $label,
                ['style' => 'background:#e9ecef;color:#868e96;cursor:not-allowed;'
                    . 'padding:8px 14px;border-radius:999px;font-size:14px;'
                    . 'line-height:1.2;white-space:nowrap;',
                 'title' => 'Semester belum mulai']);
            continue;
        }
        $url = clone $PAGE->url;
        $url->remove_params(['semester', 'sesskey', 'dari', 'sampai']);
        $url->params($pertahankan);
        $url->param('semester', $nilai);
        $gaya = $nilai === $semesteraktif
            ? 'background:#facc15;color:#01579b;font-weight:700;'
            : 'background:#e3f2fd;color:#01579b;';
        $html .= html_writer::link($url, $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;'
                . 'text-decoration:none;font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}


/**
 * Boleh membuka Buku Induk Siswa: admin (site:config) atau pemegang
 * capability local/jurnalmengajar:bukuinduk (mis. role TU).
 * Capability baru baru terdaftar sesudah upgrade plugin/SQL registrasi,
 * jadi keberadaannya dicek dulu agar halaman tidak error sebelumnya.
 */
function jurnalmengajar_boleh_buku_induk(): bool {
    global $DB, $USER;
    if (empty($USER->id)) {
        return false;
    }
    $context = context_system::instance();
    if (has_capability('moodle/site:config', $context)) {
        return true;
    }
    if (!$DB->record_exists('capabilities',
            ['name' => 'local/jurnalmengajar:bukuinduk'])) {
        return false;
    }
    return has_capability('local/jurnalmengajar:bukuinduk', $context);
}

/** Pilihan kegiatan tracer alumni (kode => label). */
function jurnalmengajar_alumni_kegiatan(): array {
    return [
        'kuliah' => 'Melanjutkan studi / kuliah',
        'bekerja' => 'Bekerja',
        'wirausaha' => 'Wirausaha',
        'belum' => 'Belum bekerja / mencari kerja',
        'lainnya' => 'Lainnya',
    ];
}

/** Pilihan jalur masuk kuliah tracer alumni (kode => label). */
function jurnalmengajar_alumni_jalur(): array {
    return [
        'snbp' => 'SNBP',
        'snbt' => 'SNBT',
        'mandiri' => 'Mandiri',
        'kedinasan' => 'Kedinasan',
        'lainnya' => 'Lainnya',
    ];
}

/**
 * Menu kapsul kelompok Alumni. Rekap dan Buku Induk tampil untuk admin
 * dan pemegang capability bukuinduk (TU); penandaan alumni di halaman
 * rekap tetap hanya admin.
 * direktori publik, isian tracer untuk alumni yang login.
 */
function jurnalmengajar_alumni_nav(string $aktif = ''): string {
    global $USER;
    $menu = [
        'alumni_tracer.php' => '🎓 Isi Tracer Alumni',
        'alumni_direktori.php' => '🌐 Direktori Alumni',
    ];
    if (jurnalmengajar_boleh_buku_induk()) {
        $menu['alumni_rekap.php'] = '📋 Rekap Tracer Alumni';
    }
    if (jurnalmengajar_boleh_buku_induk()) {
        $menu['buku_induk.php'] = '📕 Buku Induk Siswa';
    }
    // Salin Akun Alumni memuat password ujian, khusus admin saja,
    // TU tidak ikut.
    if (!empty($USER->id)
            && has_capability('moodle/site:config', context_system::instance())) {
        $menu['akun_alumni.php'] = '🔑 Akun Alumni';
    }
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#004d40,#00897b);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#004d40;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}

/**
 * Boleh menangani aduan Sekolah Aman: admin (site:config) atau pemegang
 * capability local/jurnalmengajar:sekolahaman (tim BSAN, diberi manual).
 * Capability baru baru terdaftar sesudah upgrade plugin/SQL registrasi,
 * jadi keberadaannya dicek dulu agar halaman tidak error sebelumnya.
 */
function jurnalmengajar_boleh_sekolah_aman(): bool {
    global $DB, $USER;
    if (empty($USER->id)) {
        return false;
    }
    $context = context_system::instance();
    if (has_capability('moodle/site:config', $context)) {
        return true;
    }
    if (!$DB->record_exists('capabilities',
            ['name' => 'local/jurnalmengajar:sekolahaman'])) {
        return false;
    }
    return has_capability('local/jurnalmengajar:sekolahaman', $context);
}

/** Pilihan jenis kejadian aduan Sekolah Aman (kode => label). */
function jurnalmengajar_aman_kategori(): array {
    return [
        'perundungan' => 'Perundungan',
        'kekerasan_fisik' => 'Kekerasan fisik',
        'kekerasan_seksual' => 'Kekerasan seksual',
        'diskriminasi' => 'Diskriminasi',
        'pemerasan' => 'Pemerasan',
        'lainnya' => 'Lainnya',
    ];
}

/** Pilihan status penanganan aduan Sekolah Aman (kode => label). */
function jurnalmengajar_aman_status(): array {
    return [
        'baru' => 'Baru',
        'ditelaah' => 'Ditelaah',
        'ditangani' => 'Ditangani',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
    ];
}

/**
 * Menu kapsul kelompok Sekolah Aman. Lapor Aduan untuk semua yang
 * login; Penanganan Aduan hanya admin/pemegang capability sekolahaman.
 */
function jurnalmengajar_aman_nav(string $aktif = ''): string {
    $menu = [
        'aman_lapor.php' => '🛡️ Lapor Aduan',
    ];
    if (jurnalmengajar_boleh_sekolah_aman()) {
        $menu['aman_kasus.php'] = '📂 Penanganan Aduan';
    }
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#7f1d1d,#b91c1c);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#7f1d1d;font-weight:700;'
            : 'background:rgba(255,255,255,.16);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}
