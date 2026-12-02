<?php

require(__DIR__ . '/../../config.php');
require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/kartu_ujian.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Generate Kartu Peserta Ujian / Daftar Hadir');
$PAGE->set_heading('Generate Kartu Peserta Ujian / Daftar Hadir');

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
            $tempfile = $CFG->tempdir . '/logo_jurnal_' . time() . '_' . rand(1000,9999) . '.png';
            $file->copy_content_to($tempfile);
            return $tempfile;
        }
    }

    return '';
}

// ambil semua cohort
$allcohorts = $DB->get_records('cohort', null, 'name ASC');

$action = optional_param('action', '', PARAM_ALPHA);

// ===== pengaturan tersimpan (tombol Simpan) =====
// Disimpan sebagai satu JSON di config plugin 'local_jurnalmengajar'
// (kunci 'kartu_ujian_settings'), mengikuti pola guru_bk_mapping.
$saved_json = get_config('local_jurnalmengajar', 'kartu_ujian_settings');
$saved = json_decode($saved_json ? (string)$saved_json : '', true);
if (!is_array($saved)) {
    $saved = [];
}
$def_nama_ujian = trim((string)($saved['nama_ujian'] ?? '')) !== '' ? $saved['nama_ujian'] : 'ASESMEN AKHIR SEMESTER';
$def_nama_sekolah = trim((string)($saved['nama_sekolah'] ?? '')) !== '' ? $saved['nama_sekolah'] : (get_config('local_jurnalmengajar', 'nama_sekolah') ?: 'SMA NEGERI 2 KANDANGAN');
$def_tahun_ajaran = trim((string)($saved['tahun_ajaran'] ?? '')) !== '' ? $saved['tahun_ajaran'] : (get_config('local_jurnalmengajar', 'tahun_ajaran') ?: '2026/2027');
$def_tanggal_mulai = (string)($saved['tanggal_mulai'] ?? '');
$def_jumlah_hari = max(1, (int)($saved['jumlah_hari'] ?? 1));
$def_jumlah_ruang = max(1, (int)($saved['jumlah_ruang'] ?? 1));
$def_mode_urut = in_array($saved['mode_urut'] ?? '', ['normal', 'selang', 'random'], true) ? $saved['mode_urut'] : 'normal';
$saved_rooms = (isset($saved['rooms']) && is_array($saved['rooms'])) ? array_values($saved['rooms']) : [];
$saved_cohorts = (isset($saved['cohorts']) && is_array($saved['cohorts'])) ? array_map('intval', $saved['cohorts']) : [];
if (!empty($saved_rooms)) {
    $def_jumlah_ruang = max($def_jumlah_ruang, count($saved_rooms));
}

// ===== ACTION: SIMPAN PENGATURAN =====
if ($action === 'simpan' && confirm_sesskey()) {
    $simpan = [];
    $simpan['nama_ujian'] = trim((string)optional_param('nama_ujian', 'ASESMEN AKHIR SEMESTER', PARAM_TEXT));
    if ($simpan['nama_ujian'] === '') {
        $simpan['nama_ujian'] = 'ASESMEN AKHIR SEMESTER';
    }
    $simpan['nama_sekolah'] = trim((string)optional_param('nama_sekolah', 'SMA NEGERI 2 KANDANGAN', PARAM_TEXT));
    $simpan['tahun_ajaran'] = trim((string)optional_param('tahun_ajaran', '2026/2027', PARAM_TEXT));
    $simpan['tanggal_mulai'] = trim((string)optional_param('tanggal_mulai', '', PARAM_RAW_TRIMMED));
    $simpan['jumlah_hari'] = max(1, optional_param('jumlah_hari', 1, PARAM_INT));
    $simpan['jumlah_ruang'] = max(1, optional_param('jumlah_ruang', 1, PARAM_INT));
    $simpan['mode_urut'] = optional_param('mode_urut', 'normal', PARAM_ALPHA);
    if (!in_array($simpan['mode_urut'], ['normal', 'selang', 'random'], true)) {
        $simpan['mode_urut'] = 'normal';
    }
    $simpan['cohorts'] = array_values(array_map('intval', optional_param_array('cohorts', [], PARAM_INT)));
    $simpan['rooms'] = [];
    for ($r = 1; $r <= $simpan['jumlah_ruang']; $r++) {
        $rname = trim((string)optional_param('ruang_'.$r, '', PARAM_RAW_TRIMMED));
        $rkap = optional_param('ruang_'.$r.'_kapasitas', 0, PARAM_INT);
        $rkelompok = optional_param('ruang_'.$r.'_kelompok', 0, PARAM_INT);
        if ($rkelompok < 1) {
            $rkelompok = optional_param('ruang_'.$r.'_berdua', 0, PARAM_INT) ? 2 : 1;
        }
        if ($rname !== '' && $rkap > 0) {
            $simpan['rooms'][] = ['name' => $rname, 'capacity' => $rkap, 'kelompok' => $rkelompok, 'berdua' => ($rkelompok > 1 ? 1 : 0)];
        }
    }
    set_config('kartu_ujian_settings', json_encode($simpan), 'local_jurnalmengajar');
    redirect(
        new moodle_url('/local/jurnalmengajar/kartu_ujian.php'),
        'Pengaturan kartu ujian berhasil disimpan.',
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// ===== pasangan sejenis kelamin di ruang bermeja dua =====
function normalisasi_jeniskelamin($v): string {
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    $u = strtoupper($v);
    if ($u === 'L' || strpos($u, 'LAKI') === 0) {
        return 'L';
    }
    if ($u === 'P' || strpos($u, 'PEREMPUAN') === 0) {
        return 'P';
    }
    return '';
}

// Tingkat (X, XI, XII, ...) dari nama cohort, mis. 'XI-F' -> 'XI'.
function tingkat_dari_cohort($name): string {
    if (preg_match('/\b(I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)\b/i', (string)$name, $m)) {
        return strtoupper($m[1]);
    }
    return '';
}

// Susun satu daftar murid (satu ruang) supaya tiap kelompok meja
// berdekatan (meja 1-5, 6-10, ... untuk kelompok 5; 1-2, 3-4, ...
// untuk kelompok 2) terisi sejenis kelamin: L dulu, lalu P, lalu
// yang gendernya tidak diketahui. Urutan asal di dalam tiap gender
// dipertahankan. Kelompok terakhir tiap gender boleh berisi kurang
// dari $ukuran (sisa) — tetap sejenis kelamin. Satu-satunya
// pengecualian: di batas pergantian gender, satu kelompok fisik bisa
// tercampur (sisa L + awal P) bila jumlah satu gender di ruang itu
// bukan kelipatan $ukuran; itu paling banyak 1 kelompok per ruang.
//
// Kalau $beda_tingkat true (mode 'Selang-seling kelas beda'), murid
// di dalam tiap gender disusun bergiliran antar tingkat (X, XI, XII,
// X, ...) sebelum dipotong per kelompok, supaya satu kelompok berisi
// campuran tingkat, bukan semuanya selevel. Untuk kelompok 2 ini
// sama artinya dengan pasangan beda tingkat (X-XI, XII-X).
function susun_tingkat_bergilir(array $list): array {
    $by_level = [];
    foreach ($list as $stu) {
        $by_level[tingkat_dari_cohort($stu->cohortname ?? '')][] = $stu;
    }
    $levels = array_keys($by_level);
    $idx = array_fill_keys($levels, 0);
    $out = [];
    $remaining = count($list);
    while ($remaining > 0) {
        $moved = false;
        foreach ($levels as $lv) {
            if ($idx[$lv] < count($by_level[$lv])) {
                $out[] = $by_level[$lv][$idx[$lv]++];
                $remaining--;
                $moved = true;
            }
        }
        if (!$moved) {
            break;
        }
    }
    return $out;
}

function reorder_kelompok_sejenis(array $students, int $ukuran = 2, bool $beda_tingkat = false): array {
    if ($ukuran < 2) {
        return $students;
    }
    $groups = ['L' => [], 'P' => [], '' => []];
    foreach ($students as $stu) {
        $g = normalisasi_jeniskelamin($stu->jeniskelamin ?? '');
        $groups[$g][] = $stu;
    }
    $out = [];
    foreach (['L', 'P', ''] as $g) {
        $list = $groups[$g];
        if ($beda_tingkat) {
            $list = susun_tingkat_bergilir($list);
        }
        foreach ($list as $stu) {
            $out[] = $stu;
        }
    }
    return $out;
}

// Nama lama, dipertahankan supaya pemanggil lama tetap jalan.
function reorder_pasangan_sejenis(array $students, bool $beda_tingkat = false): array {
    return reorder_kelompok_sejenis($students, 2, $beda_tingkat);
}

// ===== fungsi build plan (sama) =====
function build_plan($allcohorts, $rooms, $tanggal_mulai, $jumlah_hari, $mode_urut = 'normal') {
    global $DB;
    $students_by_cohort = [];
    $maxcount = 0;
    foreach ($allcohorts as $c) {
        $cid = $c->id;
        $sql = "SELECT u.id,
               u.username,
               u.firstname,
               u.lastname,
               u.idnumber,
               u.password,
               jk.data AS jeniskelamin,
               c.id   AS cohortid,
               c.name AS cohortname
          FROM {cohort_members} cm
          JOIN {user} u ON u.id = cm.userid
          JOIN {cohort} c ON c.id = cm.cohortid
          LEFT JOIN {user_info_data} jk
            ON jk.userid = u.id
           AND jk.fieldid = (
               SELECT id FROM {user_info_field} WHERE shortname = 'gender'
           )
         WHERE c.id = :cid
      ORDER BY u.lastname ASC, u.firstname ASC";
        $stus = $DB->get_records_sql($sql, ['cid' => $cid]);
        $students_by_cohort[$cid] = array_values($stus);
        $cnt = count($stus);
        if ($cnt > $maxcount) $maxcount = $cnt;
    }

  // ===== versi universal lintas jenjang (I–XII) =====
$ordered_students = [];
$seen = [];

// fungsi bantu: ambil level romawi dari nama cohort
if (!function_exists('extract_level')) {
function extract_level($name) {
    if (preg_match('/\b(I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)\b/i', $name, $m)) {
        return strtoupper($m[1]);
    }
    return null;
}
}

// urutan level (penting!)
$level_order = ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'];

// mapping: level → suffix → daftar siswa
$map = [];

$cohortnames_by_id = [];
foreach ($allcohorts as $c) {
    $cohortnames_by_id[$c->id] = $c->name;
}

foreach ($students_by_cohort as $cid => $arr) {
    $cname = $cohortnames_by_id[$cid] ?? '';
    $level = extract_level($cname);

    // ambil suffix (A, B, IPA1, dll)
    $suffix = '';
    if (preg_match('/([A-Z0-9]+)$/i', $cname, $m)) {
        $suffix = strtoupper($m[1]);
    }

    if (!$level) {
        $level = 'OTHER';
    }

    if (!isset($map[$level])) $map[$level] = [];
    if (!isset($map[$level][$suffix])) $map[$level][$suffix] = [];

    $map[$level][$suffix] = array_merge($map[$level][$suffix] ?? [], array_values($arr));
}

// kumpulkan semua suffix unik
$all_suffixes = [];
foreach ($map as $lv => $groups) {
    foreach ($groups as $suf => $arr) {
        if (!in_array($suf, $all_suffixes)) {
            $all_suffixes[] = $suf;
        }
    }
}
sort($all_suffixes);

// cari maxcount global
$maxcount = 0;
foreach ($map as $lv => $groups) {
    foreach ($groups as $arr) {
        $cnt = count($arr);
        if ($cnt > $maxcount) $maxcount = $cnt;
    }
}
if (!function_exists('zigzag_outer_in')) {
function zigzag_outer_in($arr) {
    $result = [];
    $left = 0;
    $right = count($arr) - 1;

    while ($left <= $right) {
        if ($left == $right) {
            $result[] = $arr[$left];
        } else {
            $result[] = $arr[$left];
            $result[] = $arr[$right];
        }
        $left++;
        $right--;
    }
    return $result;
}
}

// interleave: suffix → level → index
if ($mode_urut === 'normal') {

    // MODE NORMAL
    foreach ($level_order as $lv) {
        foreach ($all_suffixes as $suf) {
            if (!empty($map[$lv][$suf])) {
                foreach ($map[$lv][$suf] as $stu) {
                    if (!isset($seen[$stu->id])) {
                        $ordered_students[] = $stu;
                        $seen[$stu->id] = true;
                    }
                }
            }
        }
    }

} elseif ($mode_urut === 'selang') {

    // MODE SELANG (FIXED)
    for ($i = 0; $i < $maxcount; $i++) {
        foreach ($level_order as $lv) {
            foreach ($all_suffixes as $suf) {
                if (!empty($map[$lv][$suf]) && isset($map[$lv][$suf][$i])) {
                    $stu = $map[$lv][$suf][$i];
                    if (!isset($seen[$stu->id])) {
                        $ordered_students[] = $stu;
                        $seen[$stu->id] = true;
                    }
                }
            }
        }
    }

} elseif ($mode_urut === 'random') {

    // 🔥 RANDOM DINAMIS (FIX TOTAL, TANPA HARDCODE)

    $levels_target = array_keys($map);

    $suffix_forward = $all_suffixes;
    $suffix_reverse = array_reverse($all_suffixes);
    $suffix_zigzag  = zigzag_outer_in($all_suffixes);

    // arah tiap level (default forward)
    $direction = [];
    foreach ($levels_target as $lv) {
        if ($lv === 'XI') {
            $direction[$lv] = 'reverse';
        } elseif ($lv === 'XII') {
            $direction[$lv] = 'zigzag';
        } else {
            $direction[$lv] = 'forward';
        }
    }

    // index siswa per kelas
    $index_map = [];
    foreach ($levels_target as $lv) {
        foreach ($all_suffixes as $suf) {
            $index_map[$lv][$suf] = 0;
        }
    }

    // 🔥 LOOP UTAMA (SEMUA SEKALIGUS)
    for ($round = 0; $round < $maxcount; $round++) {

        for ($i = 0; $i < count($all_suffixes); $i++) {

            foreach ($levels_target as $lv) {

                // tentukan suffix sesuai arah
                if ($direction[$lv] === 'reverse') {
                    $suf = $suffix_reverse[$i] ?? null;
                } elseif ($direction[$lv] === 'zigzag') {
                    $suf = $suffix_zigzag[$i] ?? null;
                } else {
                    $suf = $suffix_forward[$i] ?? null;
                }

                if ($suf && !empty($map[$lv][$suf])) {
                    $idx = $index_map[$lv][$suf];

                    if (isset($map[$lv][$suf][$idx])) {
                        $stu_r = $map[$lv][$suf][$idx];
                        if (!isset($seen[$stu_r->id])) {
                            $ordered_students[] = $stu_r;
                            $seen[$stu_r->id] = true;
                        }
                        $index_map[$lv][$suf]++;
                    }
                }
            }

        }
    }
}
// --- selesai penggantian ---

    $total_students = count($ordered_students);
    $total_capacity = 0;
    foreach ($rooms as $r) $total_capacity += $r['capacity'];
    if ($total_capacity < 1) $total_capacity = 1;

    $num_sessions = (int) ceil($total_students / $total_capacity);
    if ($num_sessions < 1) $num_sessions = 1;

    $sessions = [];
    for ($s = 1; $s <= $num_sessions; $s++) $sessions[$s] = [];
    foreach ($ordered_students as $idx => $stu) {
        $sno = (int) floor($idx / $total_capacity) + 1;
        if ($sno > $num_sessions) $sno = $num_sessions;
        $sessions[$sno][] = $stu;
    }

    $seating_by_session = [];
    foreach ($sessions as $sno => $stulist) {
        $fullslots = [];
        foreach ($rooms as $ri => $rinfo) {
            for ($m = 1; $m <= $rinfo['capacity']; $m++) {
                $fullslots[] = ['room' => $rinfo['name'], 'meja' => $m];
            }
        }
        $seating_by_session[$sno] = $fullslots;
    }

    // ===== kelompok meja sejenis kelamin per ruang =====
    // Hanya mengubah urutan murid di dalam tiap ruang (nomor meja);
    // sesi dan ruang tiap murid tidak berubah. Pada mode random
    // ('Selang-seling kelas beda'), isi tiap kelompok dicampur
    // antar tingkat; pada mode lain, sejenis kelamin saja sudah
    // cukup karena urutannya memang per tingkat.
    $beda_tingkat = ($mode_urut === 'random');
    foreach ($sessions as $sno => $stulist) {
        $newlist = [];
        $offset = 0;
        foreach ($rooms as $rinfo) {
            $cap = (int)$rinfo['capacity'];
            $segment = array_slice($stulist, $offset, $cap);
            $kelompok = (int)($rinfo['kelompok'] ?? (!empty($rinfo['berdua']) ? 2 : 1));
            if ($kelompok < 1) {
                $kelompok = 1;
            }
            if ($kelompok > 1) {
                $segment = reorder_kelompok_sejenis($segment, $kelompok, $beda_tingkat);
            }
            $newlist = array_merge($newlist, $segment);
            $offset += $cap;
        }
        if ($offset < count($stulist)) {
            $newlist = array_merge($newlist, array_slice($stulist, $offset));
        }
        $sessions[$sno] = $newlist;
    }

    // exam dates (Mon-Fri)
    $exam_dates = [];
    $d = strtotime($tanggal_mulai);
    // safety: jika strtotime gagal, fallback ke hari ini
    if ($d === false || $d === null) {
        $d = time();
    }
    while (count($exam_dates) < $jumlah_hari) {
        $w = (int) date('N', $d);
        if ($w >= 1 && $w <= 5) $exam_dates[] = date('Y-m-d', $d);
        $d = strtotime('+1 day', $d);
    }

    return (object)[
        'ordered_students' => $ordered_students,
        'sessions' => $sessions,
        'seating_by_session' => $seating_by_session,
        'num_sessions' => $num_sessions,
        'exam_dates' => $exam_dates,
        'total_capacity' => $total_capacity
    ];
}

// ===== ambil input bila generate/attendance =====
if (($action === 'generate' || $action === 'attendance') && confirm_sesskey()) {
    $nama_ujian    = required_param('nama_ujian', PARAM_TEXT);
    $nama_sekolah  = required_param('nama_sekolah', PARAM_TEXT);
    $tahun_ajaran  = required_param('tahun_ajaran', PARAM_TEXT);
    $tanggal_mulai = required_param('tanggal_mulai', PARAM_RAW_TRIMMED);
    $jumlah_hari   = required_param('jumlah_hari', PARAM_INT);
    $jumlah_ruang  = required_param('jumlah_ruang', PARAM_INT);
    $logo_path_input = optional_param('logo_path', '', PARAM_RAW_TRIMMED);
    $resolved_logo_path = get_logo_plugin_path();

$selected_cohorts = optional_param_array('cohorts', [], PARAM_INT);
$mode_urut = optional_param('mode_urut', 'normal', PARAM_ALPHA);

if (empty($selected_cohorts)) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification('Pilih minimal satu kelas.', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}
    $rooms = [];
    for ($r = 1; $r <= $jumlah_ruang; $r++) {
        $rname = optional_param('ruang_'.$r, '', PARAM_RAW_TRIMMED);
        $rkap  = optional_param('ruang_'.$r.'_kapasitas', 0, PARAM_INT);
        $rkelompok = optional_param('ruang_'.$r.'_kelompok', 0, PARAM_INT);
        if ($rkelompok < 1) {
            $rkelompok = optional_param('ruang_'.$r.'_berdua', 0, PARAM_INT) ? 2 : 1;
        }
        if ($rname !== '' && $rkap > 0) $rooms[] = ['name' => $rname, 'capacity' => $rkap, 'kelompok' => $rkelompok, 'berdua' => ($rkelompok > 1 ? 1 : 0)];
    }
    if (empty($rooms)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Isi data ruang terlebih dahulu.', 'notifyproblem');
        echo $OUTPUT->footer();
        exit;
    }
// Ambil hanya cohort yang dipilih
$filtered_cohorts = [];
foreach ($selected_cohorts as $cid) {
    if (isset($allcohorts[$cid])) {
        $filtered_cohorts[$cid] = $allcohorts[$cid];
    }
}
$plan = build_plan($filtered_cohorts, $rooms, $tanggal_mulai, $jumlah_hari, $mode_urut);

// Hari terakhir hanya untuk kelas X (3 gelombang): jumlah gelombang
// hari terakhir dihitung dari murid X saja, bukan dari semua murid.
$x_count = 0;
foreach ($plan->ordered_students as $os) {
    if (tingkat_dari_cohort($os->cohortname ?? '') === 'X') {
        $x_count++;
    }
}
$num_sessions_x = max(1, (int) ceil($x_count / max(1, $plan->total_capacity)));
$last_didx = count($plan->exam_dates) - 1;
$last_day_x_only = count($plan->exam_dates) > 1;
}

// ---------------- ACTION: GENERATE KARTU (fix tombol previously) ----------------
if ($action === 'generate' && confirm_sesskey()) {
    $assignments = [];
    for ($s = 1; $s <= $plan->num_sessions; $s++) {
        $students_in_s = $plan->sessions[$s] ?? [];
        $slots = $plan->seating_by_session[$s] ?? [];
        for ($i = 0; $i < count($students_in_s); $i++) {
            $stu = $students_in_s[$i];
            $slot = $slots[$i] ?? ['room' => $rooms[0]['name'], 'meja' => ($i+1)];
            $assignments[] = [
    		'user'      => $stu,
    		'session'   => $s,
    		'room'      => $slot['room'],
    		'meja'      => $slot['meja'],
    		'kelasid'   => $stu->cohortid,
    		'kelasnama' => $stu->cohortname
	    ];
        }
    }
/*
=====================================================
SIMPAN MASTER ASESMEN & PESERTA
=====================================================
*/
global $DB, $USER;

$asesmenmap = [];

/*
hapus data generate lama dengan nama ujian yang sama
agar tidak dobel saat generate ulang
*/
$oldasesmen = $DB->get_records(
    'local_jurnalmengajar_asesmen',
    [
        'namaasesmen' => $nama_ujian,
        'tanggal' => strtotime($tanggal_mulai)
    ]
);

foreach ($oldasesmen as $old) {

    $DB->delete_records(
        'local_jurnalmengajar_asesmen_jadwal',
        ['asesmenid' => $old->id]
    );

    $DB->delete_records(
        'local_jurnalmengajar_asesmen_detail',
        ['asesmenid' => $old->id]
    );

    $DB->delete_records(
        'local_jurnalmengajar_asesmen_peserta',
        ['asesmenid' => $old->id]
    );

    $DB->delete_records(
        'local_jurnalmengajar_asesmen',
        ['id' => $old->id]
    );
}

/*
buat header asesmen per sesi + ruang
*/
foreach ($assignments as $a) {

    $key = $a['session'] . '|' . $a['room'];

    if (!isset($asesmenmap[$key])) {

        $now = time();

        $rec = new stdClass();

        $rec->namaasesmen = $nama_ujian;

        $rec->tanggal = strtotime($tanggal_mulai);

        // satu ruang bisa campuran banyak kelas
        $rec->kelasid = 0;

        $rec->ruang = $a['room'];

        $rec->sesi = $a['session'];

        // belum ada pengawas saat generate kartu
        $rec->pengawasid = 0;

        $rec->jumlahpeserta = 0;

        $rec->hadir = 0;
        $rec->sakit = 0;
        $rec->izin  = 0;
        $rec->alpa  = 0;

        $rec->catatan = '';

        $rec->gangguan = '';

        $rec->timecreated = $now;

        $rec->timemodified = $now;

        $asesmenid = $DB->insert_record(
            'local_jurnalmengajar_asesmen',
            $rec
        );
        $asesmenmap[$key] = $asesmenid;
    }
}

/*
simpan peserta
*/
foreach ($assignments as $a) {

    $key = $a['session'] . '|' . $a['room'];

    $asesmenid = $asesmenmap[$key];

    $peserta = new stdClass();

    $peserta->asesmenid = $asesmenid;

    $peserta->userid = $a['user']->id;

    $peserta->kelasid = $a['kelasid'];

    $peserta->sesi = $a['session'];

    $peserta->ruang = $a['room'];

    $peserta->nomeja = $a['meja'];

    $peserta->timecreated = time();

    $DB->insert_record(
        'local_jurnalmengajar_asesmen_peserta',
        $peserta
    );
}

/*
update jumlah peserta
*/
foreach ($asesmenmap as $asesmenid) {

    $jumlah = $DB->count_records(
        'local_jurnalmengajar_asesmen_peserta',
        ['asesmenid' => $asesmenid]
    );

    $DB->set_field(
        'local_jurnalmengajar_asesmen',
        'jumlahpeserta',
        $jumlah,
        ['id' => $asesmenid]
    );
}

/*
=====================================================
SIMPAN JADWAL ASESMEN
=====================================================
*/

// JANGAN delete_records jadwal tanpa kondisi di sini: asesmen baru di atas
// memakai id baru sehingga belum punya jadwal; menghapus global akan
// menghilangkan jadwal semua asesmen lama (berita acara/riwayat ikut hilang).
foreach ($assignments as $a) {

    $key = $a['session'] . '|' . $a['room'];

    $asesmenid = $asesmenmap[$key] ?? 0;

    if (!$asesmenid) {
        continue;
    }

    $sno = (int)$a['session'];
    $is_x = tingkat_dari_cohort($a['user']->cohortname ?? '') === 'X';

    foreach ($plan->exam_dates as $didx => $ed) {

        if (empty($ed)) {
            continue;
        }

        // Hari terakhir hanya untuk kelas X: XI/XII tidak dapat jadwal.
        if ($last_day_x_only && $didx === $last_didx && !$is_x) {
            continue;
        }

        $tanggal = strtotime($ed);

        // Hari terakhir kelas X memakai gelombangnya sendiri (1..3).
        if ($last_day_x_only && $didx === $last_didx) {
            $s_on_day =
                ((($sno - 1) + $didx)
                % $num_sessions_x) + 1;
        } else {
            $s_on_day =
                ((($sno - 1) + $didx)
                % $plan->num_sessions) + 1;
        }

        $jadwal = new stdClass();
        $jadwal->asesmenid  = $asesmenid;
        $jadwal->tanggal    = $tanggal;
        $jadwal->sesiaktual = $s_on_day;

        // cegah duplikat
        if (!$DB->record_exists(
            'local_jurnalmengajar_asesmen_jadwal',
            [
                'asesmenid'  => $asesmenid,
                'tanggal'    => $tanggal,
                'sesiaktual' => $s_on_day
            ]
        )) {
            $DB->insert_record(
                'local_jurnalmengajar_asesmen_jadwal',
                $jadwal
            );
        }

        // Gelombang kedua tidak dipakai lagi: satu sesi per hari.
    }
}

    require_once($CFG->libdir . '/pdflib.php');
    $pdf = new pdf(PDF_PAGE_ORIENTATION, 'mm', [330, 215], true, 'UTF-8', false);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor(fullname($USER));
    $pdf->SetTitle('Kartu Peserta Ujian');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(0,0,0);
    $pdf->SetAutoPageBreak(false,0);
    $pdf->AddPage('L');

    $cols = 3; $rows = 3;
    $pagewidth = 330; $pageheight = 215;
    $cardw = $pagewidth / $cols;
    $cardh = $pageheight / $rows;

    $i = 0;
    foreach ($assignments as $assign) {
        if ($i > 0 && $i % 9 == 0) $pdf->AddPage('L');
        $idx = $i % 9;
        $row = floor($idx / $cols);
        $col = $idx % $cols;
        $x = $col * $cardw; $y = $row * $cardh;

        $pdf->SetDrawColor(200,200,200);
        $pdf->Rect($x + 2, $y + 2, $cardw - 4, $cardh - 4);

        $padx = 6; $pady = 5;
        $stu = $assign['user'];
        $roomname = $assign['room'];
        $meja = $assign['meja'];
        $sno = $assign['session'];

// --- tampilkan logo sekolah (jika ada) dan header area -----------------
$logo_abs_path = $resolved_logo_path ?? '';

$logoW = 12; // mm, ubah kalau mau lebih kecil/besar
$logoTopOffset = 6;
$logoLeftOffset = 6;

$headerAreaX = $x;
$headerAreaW = $cardw;
$spaceAfterLogo = 4;

if (!empty($logo_abs_path)) {
    $pdf->Image($logo_abs_path, $x + $logoLeftOffset, $y + $logoTopOffset, $logoW, 0, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
    $used = $logoLeftOffset + $logoW + $spaceAfterLogo;
    if ($used < ($cardw - 10)) {
        $headerAreaX = $x + $used;
        $headerAreaW = $cardw - $used - 4;
    } else {
        $headerAreaX = $x + 6;
        $headerAreaW = $cardw - 12;
    }
}

// Header teks menggunakan headerAreaX/headerAreaW (agar tak overlap logo)
$pdf->SetFont('helvetica','B',11);
$pdf->SetXY($headerAreaX, $y + $pady);
$pdf->Cell($headerAreaW,5,'KARTU PESERTA',0,1,'C');
$pdf->SetFont('helvetica','',10);
$pdf->SetX($headerAreaX); $pdf->Cell($headerAreaW,5,$nama_ujian,0,1,'C');
// Nama sekolah + tahun ajaran dalam satu baris.
$sekolah_tahun = $nama_sekolah . ' - Tahun Ajaran ' . $tahun_ajaran;
$fontSekolah = 10;
while ($fontSekolah > 8 && $pdf->GetStringWidth($sekolah_tahun, 'helvetica', '', $fontSekolah) > $headerAreaW) {
    $fontSekolah--;
}
$pdf->SetFont('helvetica','', $fontSekolah);
$pdf->SetX($headerAreaX); $pdf->Cell($headerAreaW,5,$sekolah_tahun,0,1,'C');

// tanggal ujian juga di headerArea agar tidak tertutup logo
$student_dates = $plan->exam_dates;
// Hari terakhir hanya untuk kelas X (3 gelombang): kartu XI/XII
// tidak menampilkan tanggal terakhir itu.
if ($last_day_x_only && tingkat_dari_cohort($stu->cohortname ?? '') !== 'X') {
    array_pop($student_dates);
}
$student_dates = is_array($student_dates) ? array_values(array_filter($student_dates, function($v){ return !is_null($v) && $v !== ''; })) : [];
if (empty($student_dates) && !empty($plan->exam_dates)) $student_dates = array_values($plan->exam_dates);

$tanggal_ujian_teks = build_tanggal_range($student_dates[0] ?? '', end($student_dates) ?? '');
$pdf->SetFont('helvetica','',10);
$pdf->SetX($headerAreaX); $pdf->Cell($headerAreaW,5,$tanggal_ujian_teks,0,1,'C');
$pdf->Ln(1);

// Posisi kolom Nama/Kelas: gunakan headerAreaX sebagai anchor kiri agar sejajar
$leftX = $x + $padx;
$rightX = $x + ($cardw/2);

        // Nama (bold normal) left, Kelas bold normal right
        $pdf->SetFont('helvetica','B',9);
        $pdf->SetXY($leftX, $pdf->GetY());
        $pdf->Cell(($cardw/2)-$padx, 6, 'Nama : ' . $stu->lastname, 0, 0, 'L');
        $pdf->SetXY($rightX, $pdf->GetY());
        $pdf->Cell(($cardw/2)-$padx, 6, 'Kelas : ' . $stu->cohortname, 0, 1, 'R');
        $pdf->Ln(1);

        $pdf->SetFont('helvetica','',9);
        $pdf->SetX($leftX);
        $pdf->Cell(($cardw/2)-$padx, 4, 'Ruang : ' . $roomname, 0, 0, 'L');
        $pdf->SetX($rightX);
        $pdf->Cell(($cardw/2)-$padx, 4, 'Username : ' . $stu->username, 0, 1, 'L');

        $pdf->SetX($leftX);
        $pdf->Cell(($cardw/2)-$padx, 4, 'Nomor Meja : ' . $meja, 0, 0, 'L');
        $password = get_student_plain_password($stu);

$pdf->SetX($rightX);

// jika belum diset → merah
if ($password === 'BELUM DISET') {
    $pdf->SetTextColor(255, 0, 0);
} else {
    $pdf->SetTextColor(0, 0, 0);
}

$pdf->Cell(($cardw/2)-$padx, 4, 'Password : ' . $password, 0, 1, 'L');

// kembalikan ke hitam
$pdf->SetTextColor(0, 0, 0);

        // sesi table (Hari / Tanggal / Sesi) -- gunakan s_on_day relatif ke sno
        $pdf->Ln(1);
        // gunakan tanggal spesifik per siswa (XI/XII mungkin dipendekkan)
        $numDates = max(1, count($student_dates));
        $labelW = 12; // mm, kolom label kiri (Hari/Tgl/Sesi)
        $cellw = ($cardw - 2*$padx - $labelW) / $numDates;
        if ($numDates <= 6) { $fontDay = 8; $fontSession = 10; }
        elseif ($numDates <= 10) { $fontDay = 7; $fontSession = 9; }
        else { $fontDay = 6; $fontSession = 8; }
        // Hari labels
        $pdf->SetFont('helvetica','B',$fontDay);
        $pdf->SetX($leftX);
        $pdf->Cell($labelW,5,'Hari',1,0,'L');
        foreach ($student_dates as $ed) {
            $wday = null;
            if (!empty($ed)) {
                $ts = strtotime((string)$ed);
		if ($ts !== false) $wday = (int) date('N', $ts);

            }
            $label = '';
            if ($wday !== null) $label = ['','Senin','Selasa','Rabu','Kamis','Jumat'][$wday] ?? '';
            $pdf->Cell($cellw,5,$label,1,0,'C');
        }
        $pdf->Ln(5);
        // Tanggal labels
        $pdf->SetFont('helvetica','',$fontDay);
        $pdf->SetX($leftX);
        $pdf->Cell($labelW,5,'Tgl',1,0,'L');
        foreach ($student_dates as $ed) {
            $lab = '';
            if (!empty($ed)) {
                $dt = date_create_from_format('Y-m-d',$ed);
                $lab = $dt ? intval($dt->format('j')).'/'.$dt->format('n') : '';
            }
            $pdf->Cell($cellw,5,$lab,1,0,'C');
        }
        $pdf->Ln(5);
        // Sesi labels (per tanggal): satu sesi per hari
        $pdf->SetFont('helvetica','B',$fontSession);
        $pdf->SetX($leftX);
        $pdf->Cell($labelW,6,'Sesi',1,0,'L');
        for ($didx = 0; $didx < $numDates; $didx++) {
            if (!isset($student_dates[$didx]) || empty($student_dates[$didx])) {
                $ed = $plan->exam_dates[$didx] ?? null;
            } else {
                $ed = $student_dates[$didx];
            }

           if ($last_day_x_only && $didx === $last_didx) {
               $s_on_day = ((($sno - 1) + $didx) % $num_sessions_x) + 1;
           } else {
               $s_on_day = ((($sno - 1) + $didx) % $plan->num_sessions) + 1;
           }
$txt = (string)$s_on_day;


            $pdf->Cell($cellw,6,$txt,1,0,'C');
        }
        $pdf->Ln(6);

        $i++;
    }

    $pdf->Output('kartu_peserta_ujian_' . userdate(time(), '%Y%m%d_%H%M') . '.pdf', 'I');
    exit;
}

// ---------------- ACTION: attendance (landscape, paginated, one subcol per date) ----------------
if ($action === 'attendance' && confirm_sesskey()) {
    global $CFG;
    require_once($CFG->libdir . '/pdflib.php');

    $seating_by_session = $plan->seating_by_session;
    $num_sessions = $plan->num_sessions;
    $exam_dates = $plan->exam_dates;

    // map user->s0 (initial session)
    $user_session = [];
    foreach ($plan->sessions as $sno => $list) {
        foreach ($list as $stu) $user_session[$stu->id] = $sno;
    }

    // PDF A4 landscape
    $pdf = new pdf(PDF_PAGE_ORIENTATION, 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor(fullname($USER));
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);

    // margins
    $leftMargin = 12; $rightMargin = 12; $topMargin = 12; $bottomMargin = 12;
    $pdf->SetMargins($leftMargin,$topMargin,$rightMargin);
    $pdf->SetAutoPageBreak(false);

    // For each initial session s (1..num_sessions)
    for ($s = 1; $s <= $num_sessions; $s++) {
        $slots = $seating_by_session[$s] ?? [];
        $students_in_s = $plan->sessions[$s] ?? [];
        $sheet_has_x = false;
        foreach ($students_in_s as $ss_stu) {
            if (tingkat_dari_cohort($ss_stu->cohortname ?? '') === 'X') {
                $sheet_has_x = true;
                break;
            }
        }
        // map slot index -> student assigned in session s
        $slot_student = [];
        for ($i = 0; $i < count($slots); $i++) {
            $slot_student[$i] = $students_in_s[$i] ?? null;
        }

        // group slots by room
        $roomnames = array_map(function($r){ return $r['name']; }, $rooms);
        foreach ($roomnames as $rname) {
            // collect rows: only slots that actually have a student (preserve slot order)
            // Slot kosong (kapasitas ruang yang tidak terisi, mis. sesi terakhir
            // yang muridnya tinggal sisa) TIDAK dicetak: kalau ikut dihitung,
            // halaman terakhir lembar itu hanya berisi baris-baris kosong +
            // blok Nama/Tanda Tangan Pengawas, sementara halaman sebelumnya
            // tidak ada blok pengawasnya (26 Nov 2026).
            $all_rows = [];
            foreach ($slots as $idx => $slot) {
                if ($slot['room'] === $rname) {
                    $stu = $slot_student[$idx] ?? null;
                    if ($stu === null) {
                        continue;
                    }
                    $all_rows[] = ['slotindex' => $idx, 'student' => $stu, 'meja' => $slot['meja']];
                }
            }

            // layout calculations (landscape)
            $pageWidthTotal = 297;
            $printableW = $pageWidthTotal - $leftMargin - $rightMargin; // mm

// asumsi: $pdf sudah di-set font yang sama nanti dipakai untuk tabel
// contoh: $pdf->SetFont('helvetica','',10);

$maxNameW = 0; $maxClassW = 0;
foreach ($all_rows as $rr) {
    if (!empty($rr['student'])) {
        $n = trim($rr['student']->lastname);
        $c = trim($rr['student']->cohortname);
        // ukur lebar aktual teks dengan font saat ini
        $wname = $pdf->GetStringWidth($n);
        $wclass = $pdf->GetStringWidth($c);
        if ($wname > $maxNameW) $maxNameW = $wname;
        if ($wclass > $maxClassW) $maxClassW = $wclass;
    }
}

// padding kecil dalam satuan unit PDF
$namePadding = 4; $kelasPadding = 3;
$estNameW = round($maxNameW + $namePadding);
$estKelasW = round($maxClassW + $kelasPadding);

// tetap pakai batas min/max relatif printable area tapi lebih konservatif
$colNoW = round($printableW * 0.06);
$colNamaMin = round($printableW * 0.10); // minimal 10%
$colNamaMax = round($printableW * 0.35); // maksimal 35% (kurangi dari 45%)
$colKelasMin = round($printableW * 0.06);
$colKelasMax = round($printableW * 0.12); // maksimal 12% (lebih kecil)

$colNamaW = min(max($estNameW, $colNamaMin), $colNamaMax);
$colKelasW = min(max($estKelasW, $colKelasMin), $colKelasMax);

// cek jika total melebihi printableW (termasuk kolom lain jika ada)
$totalNeeded = $colNoW + $colNamaW + $colKelasW; // + kolom lain...
if ($totalNeeded > $printableW) {
    $available = $printableW - $colNoW;
    // prioritaskan kelas minimal dulu:
    $colKelasW = min($colKelasW, round($available * 0.12));
    $colNamaW = $available - $colKelasW;
    // pastikan nama tidak di bawah min
    if ($colNamaW < $colNamaMin) {
        // jika tetap overflow, kecilkan font 1pt dan rekalkulasi (sederhana):
        $currentFontSize = 10; // set sesuai
        for ($fs = $currentFontSize - 1; $fs >= 6; $fs--) {
            $pdf->SetFont('helvetica','',$fs);
            // hitung ulang lebar maksimum nama
            $maxNameW = 0;
            foreach ($all_rows as $rr) {
                if (!empty($rr['student'])) {
                    $n = trim($rr['student']->lastname);
                    $w = $pdf->GetStringWidth($n);
                    if ($w > $maxNameW) $maxNameW = $w;
                }
            }
            $estNameW = round($maxNameW + $namePadding);
            $colNamaW = min(max($estNameW, $colNamaMin), $colNamaMax);
            $totalNeeded = $colNoW + $colNamaW + $colKelasW;
            if ($totalNeeded <= $printableW) break;
        }
    }
}
// Satu subkolom per tanggal: gelombang kedua tidak dipakai lagi.
$subcols_count = count($exam_dates);
$date_subcounts = array_fill(0, count($exam_dates), 1);

            // remaining width for subcolumns
            $remainingW = $printableW - ($colNoW + $colNamaW + $colKelasW);
            if ($remainingW < 10) $remainingW = 10;
            $subcolW = floor($remainingW / max(1,$subcols_count));
            // build array of subcol widths per date (one entry per date)
            $subcolWidths = [];
            foreach ($date_subcounts as $sc) {
                for ($k=0;$k<$sc;$k++) $subcolWidths[] = $subcolW;
            }
            // fix leftover pixels to last subcol
            $leftover = $remainingW - ($subcolW * count($subcolWidths));
            if ($leftover > 0 && count($subcolWidths)>0) $subcolWidths[count($subcolWidths)-1] += $leftover;

            // Now compute pagination as before
            $usableH = 210 - $topMargin - $bottomMargin;
            $headerArea = 28; // header includes two header rows + sesi row
            $tableHeaderH = 8;
            $pengawasDoubleH = 12;
            $pengawasSignH = 10;
            $availableForRowsPerPage = $usableH - $headerArea - $tableHeaderH - $pengawasDoubleH - $pengawasSignH - 6;
            $minRowH = 5;
            $rowh = 8;
            $rows_per_page = floor($availableForRowsPerPage / $rowh);
            if ($rows_per_page < 4) {
                $rowh = max($minRowH, floor($availableForRowsPerPage / max(1,6)));
                $rows_per_page = floor($availableForRowsPerPage / $rowh);
            }
            if ($rows_per_page < 1) $rows_per_page = 1;

            if ($rowh >= 12) $fontRow = 11;
            elseif ($rowh >= 9) $fontRow = 10;
            elseif ($rowh >= 7) $fontRow = 9;
            elseif ($rowh >= 6) $fontRow = 8;
            else $fontRow = 7;

            // paginate rows
            $total_rows = count($all_rows);
            $pages = [];
            if ($total_rows === 0) $pages[] = []; else {
                $i = 0;
                while ($i < $total_rows) {
                    $pages[] = array_slice($all_rows, $i, $rows_per_page);
                    $i += $rows_per_page;
                }
            }

            // Render pages. We must print header with date (spanning its subcols) then second header row with subcol labels.
            $pageIndex = 0;
            foreach ($pages as $pageRows) {
                $isLastPage = ($pageIndex === count($pages)-1);
                $pdf->AddPage('L');
                
// ===== HEADER: logo di kiri, Title & Subtitle centered dan sejajar vertically =====
$logoX = $leftMargin;            // mulai dari margin kiri
$logoMaxW = 22;                  // lebar logo maksimal (mm), sesuaikan jika perlu
$logoMaxH = 18;                  // tinggi maksimal (mm)
$headerTop = $topMargin - 2;     // area header top (mm)

// center baseline untuk judul/subtitle (posisi vertikal pusat header)
$centerY = $headerTop + 10;      // sesuaikan +10 jika perlu lebih turun/naik

// jika ada logo, hitung ukuran fisik sesuai aspect ratio, batasi ke max
$logoH = 0;
if (!empty($resolved_logo_path) && is_file($resolved_logo_path)) {
    $imginfo = @getimagesize($resolved_logo_path);
    if ($imginfo) {
        list($pw, $ph) = $imginfo;
        if ($ph > 0) {
            $ratio = $pw / $ph;
            // usaha isi logoMaxW dulu, hitung tinggi berdasarkan ratio
            $tryW = $logoMaxW;
            $tryH = $tryW / $ratio;
            if ($tryH > $logoMaxH) {
                // jika tinggi melebihi max, batasi tinggi dan hitung lebar
                $tryH = $logoMaxH;
                $tryW = $tryH * $ratio;
            }
            $logoW = $tryW;
            $logoH = $tryH;
        } else {
            $logoW = $logoMaxW;
            $logoH = $logoMaxH;
        }
    } else {
        // fallback ukuran bila getimagesize gagal
        $logoW = $logoMaxW;
        $logoH = $logoMaxH;
    }

    // posisikan logo sehingga centerY sejajar vertical tengah logo
    $logoY = $centerY - ($logoH / 2);
    $pdf->Image($resolved_logo_path, $logoX, $logoY, $logoW, $logoH, '', '', 'T', false, 300);
}

// Tetapkan posisi teks agar terpusat (center) secara horizontal,
// dan sejajar secara vertikal relatif ke $centerY.
// Title sedikit di atas center, subtitle sedikit di bawah.

$titleFontSize = 14;
$subtitleFontSize = 10;

// Title (center)
$pdf->SetFont('helvetica','B', $titleFontSize);
$pdf->SetXY(0, $centerY - 6);              // -6 agar garis tengah judul sedikit di atas center
$pdf->Cell(0, 7, 'Daftar Hadir - ' . $nama_ujian, 0, 1, 'C');

// Subtitle (center)
$pdf->SetFont('helvetica','', $subtitleFontSize);
$pdf->SetXY(0, $centerY + 2);              // +2 agar subtitle sedikit di bawah center
$subtitle = $nama_sekolah . ' | Mulai Sesi : ' . $s . ' | Ruang: ' . $rname;
$pdf->Cell(0, 6, $subtitle, 0, 1, 'C');

$pdf->Ln(2); // jarak ke konten tabel
// ===== akhir header baru =====

                // First header row: No | Nama | Kelas | for each date print a cell with width = sum of its subcols
                $pdf->SetFont('helvetica','B', max(8, $fontRow));
                $pdf->Cell($colNoW, $tableHeaderH, 'No', 1, 0, 'C');
                $pdf->Cell($colNamaW, $tableHeaderH, 'Nama', 1, 0, 'C');
                $pdf->Cell($colKelasW, $tableHeaderH, 'Kelas', 1, 0, 'C');

                // iterate dates and compute total width per date by summing next N subcolWidths
                $subidx = 0;
                foreach ($date_subcounts as $di => $sc) {
                    $totalW = 0;
                    for ($k=0;$k<$sc;$k++) { $totalW += $subcolWidths[$subidx + $k]; }
                    // show date label (e.g. Sen 1/12)
                    $ed = $exam_dates[$di] ?? null;
                    $wday = null;
                    if (!empty($ed)) {
                        $ts = @strtotime((string)$ed);
                        if ($ts !== false && $ts !== -1) $wday = (int) date('N', $ts);
                    }
                    $labelDay = '';
                    if ($wday !== null) $labelDay = ['','Sen','Sel','Rab','Kam','Jum'][$wday] ?? '';
                    $dt = ($ed !== null && $ed !== '') ? date_create_from_format('Y-m-d', $ed) : false;
                    $labelDate = $dt ? intval($dt->format('j')) . '/' . $dt->format('n') : '';
                    $headerLabel = trim($labelDay . ' ' . $labelDate);
                    $pdf->Cell($totalW, $tableHeaderH, $headerLabel, 1, 0, 'C');
                    $subidx += $sc;
                }
                $pdf->Ln();

                // Second header row: empty under No | Nama put 'Sesi' | empty under Kelas to align
                $pdf->SetFont('helvetica','B', max(8, $fontRow));
                $pdf->Cell($colNoW, $tableHeaderH, 'Meja', 1, 0, 'C');
                $pdf->Cell($colNamaW, $tableHeaderH, 'Murid', 1, 0, 'C');
                $pdf->Cell($colKelasW, $tableHeaderH, 'Sesi->', 1, 0, 'C');

                // For each date, print its single subcol with the session label.
                $subidx = 0;
                foreach ($date_subcounts as $di => $sc) {
                    if ($last_day_x_only && $di === $last_didx) {
                        $s_on_day = $sheet_has_x ? ((($s - 1) + $di) % $num_sessions_x) + 1 : '-';
                    } else {
                        $s_on_day = ((($s - 1) + $di) % $num_sessions) + 1;
                    }
                    $pdf->Cell($subcolWidths[$subidx], $tableHeaderH, (string)$s_on_day, 1, 0, 'C');
                    $subidx += 1;
                }
                $pdf->Ln();

                // rows on this page
                $pdf->SetFont('helvetica','', $fontRow);
                $no = ($pageIndex * $rows_per_page) + 1;
                foreach ($pageRows as $rrow) {
                    $stu = $rrow['student'];
                    $pdf->Cell($colNoW, $rowh, $rrow['meja'] ?? $no, 1, 0, 'C');
                    $nameText = $stu ? format_string($stu->lastname) : '';
                    $pdf->Cell($colNamaW, $rowh, $nameText, 1, 0, 'L');
                    $kelasText = $stu ? format_string($stu->cohortname) : '';
                    $pdf->Cell($colKelasW, $rowh, $kelasText, 1, 0, 'L');

                    // print empty cells for each subcol (these are the signature cells)
                    // hari terakhir hanya untuk kelas X: murid XI/XII ditandai '-'.
                    $stu_is_x = $stu && tingkat_dari_cohort($stu->cohortname ?? '') === 'X';
                    foreach ($subcolWidths as $swidx => $sw) {
                        $celltxt = ($last_day_x_only && $swidx === $last_didx && !$stu_is_x) ? '-' : '';
                        $pdf->Cell($sw, $rowh, $celltxt, 1, 0, 'C');
                    }
                    $pdf->Ln();
                    $no++;
                }

                // Last page: add pengawas double row + 'Tanda Tangan Pengawas'
                if ($isLastPage) {
                    $ph = max($rowh * 3, 12);
                    $pdf->SetFont('helvetica','B',$fontRow);
                    $pdf->Cell($colNoW, $ph, '', 1, 0, 'C');
                    $pdf->Cell($colNamaW, $ph, 'NAMA PENGAWAS', 1, 0, 'L');
                    $pdf->Cell($colKelasW, $ph, '', 1, 0, 'L');
                    foreach ($subcolWidths as $sw) $pdf->Cell($sw, $ph, '', 1, 0, 'C');
                    $pdf->Ln();

                    $th = max(10, round($rowh * 1.0));
                    $pdf->SetFont('helvetica','', $fontRow);
                    $pdf->Cell($colNoW, $th, '', 1, 0, 'C');
                    $pdf->Cell($colNamaW, $th, 'Tanda Tangan Pengawas', 1, 0, 'L');
                    $pdf->Cell($colKelasW, $th, '', 1, 0, 'L');
                    foreach ($subcolWidths as $sw) $pdf->Cell($sw, $th, '', 1, 0, 'C');
                    $pdf->Ln();
                }

                $pageIndex++;
            } // pages

        } // rooms
    } // sessions

    // output
    $pdf->Output('daftar_hadir_ujian_' . userdate(time(), '%Y%m%d_%H%M') . '.pdf', 'I');
    exit;
}

// ===== FORM =====
echo $OUTPUT->header();
echo html_writer::tag('h3', 'Generate Kartu Peserta Ujian dan Daftar Hadir');

echo html_writer::start_tag('form', [
    'method'=>'post',
    'action'=>$PAGE->url,
    'id'=>'form-kartu-ujian'
]);

echo html_writer::empty_tag('br');

// ================== DATA UJIAN ==================
echo html_writer::tag('h4', 'Data Ujian');

echo html_writer::start_tag('div', ['style'=>'margin-bottom:10px;']);

echo html_writer::label('Nama Ujian', 'nama_ujian');
echo html_writer::empty_tag('input', [
    'type'=>'text',
    'name'=>'nama_ujian',
    'id'=>'nama_ujian',
    'value'=>$def_nama_ujian,
    'size'=>60,
    'required'=>'required'
]);

echo html_writer::empty_tag('br');

echo html_writer::label('Nama Sekolah', 'nama_sekolah');
echo html_writer::empty_tag('input', [
    'type'=>'text',
    'name'=>'nama_sekolah',
    'id'=>'nama_sekolah',
    'value'=>$def_nama_sekolah,
    'size'=>60,
    'required'=>'required'
]);

echo html_writer::empty_tag('br');

echo html_writer::label('Tahun Ajaran', 'tahun_ajaran');
echo html_writer::empty_tag('input', [
    'type'=>'text',
    'name'=>'tahun_ajaran',
    'id'=>'tahun_ajaran',
    'value'=>$def_tahun_ajaran,
    'size'=>20,
    'required'=>'required'
]);

echo html_writer::empty_tag('br');

echo html_writer::label('Tanggal Mulai Ujian', 'tanggal_mulai');
echo html_writer::empty_tag('input', [
    'type'=>'date',
    'name'=>'tanggal_mulai',
    'id'=>'tanggal_mulai',
    'value'=>$def_tanggal_mulai,
    'required'=>'required'
]);

echo html_writer::empty_tag('br');

echo html_writer::label('Jumlah Hari Ujian', 'jumlah_hari');
echo html_writer::empty_tag('input', [
    'type'=>'number',
    'name'=>'jumlah_hari',
    'id'=>'jumlah_hari',
    'value'=>$def_jumlah_hari,
    'min'=>1,
    'required'=>'required'
]);

echo html_writer::empty_tag('br');

echo html_writer::label('Jumlah Ruang', 'jumlah_ruang');
echo html_writer::empty_tag('input', [
    'type'=>'number',
    'name'=>'jumlah_ruang',
    'id'=>'jumlah_ruang',
    'value'=>$def_jumlah_ruang,
    'min'=>1,
    'required'=>'required',
    'oninput'=>'renderRuangInputs()'
]);

echo html_writer::end_tag('div');


// ================== MODE PENGURUTAN ==================
echo html_writer::tag('h4', 'Mode Pengurutan');

echo html_writer::start_tag('div', ['style'=>'margin-bottom:10px;']);

echo html_writer::empty_tag('input', [
    'type' => 'radio',
    'name' => 'mode_urut',
    'value' => 'normal',
    'id' => 'mode_normal',
    'checked' => ($def_mode_urut === 'normal' ? 'checked' : null)
]);
echo html_writer::label(' Normal', 'mode_normal');

echo html_writer::empty_tag('br');

echo html_writer::empty_tag('input', [
    'type' => 'radio',
    'name' => 'mode_urut',
    'value' => 'selang',
    'id' => 'mode_selang',
    'checked' => ($def_mode_urut === 'selang' ? 'checked' : null)
]);
echo html_writer::label(' Selang-seling rombel kelas', 'mode_selang');

echo html_writer::empty_tag('br');

echo html_writer::empty_tag('input', [
    'type' => 'radio',
    'name' => 'mode_urut',
    'value' => 'random',
    'id' => 'mode_random',
    'checked' => ($def_mode_urut === 'random' ? 'checked' : null)
]);
echo html_writer::label(' Selang-seling kelas beda', 'mode_random');

echo html_writer::end_tag('div');


// ================== PILIH KELAS ==================
echo html_writer::tag('h4', 'Pilih Kelas');

// tombol aksi
echo html_writer::start_tag('div', ['style'=>'margin-bottom:6px;']);

echo html_writer::tag('button','✔️ Pilih semua',[
    'type'=>'button',
    'onclick'=>'checkAllCohorts(true)',
    'class'=>'btn btn-success btn-sm'
]);

echo ' ';

echo html_writer::tag('button','❌ Kosongkan',[
    'type'=>'button',
    'onclick'=>"if(confirm('Kosongkan semua pilihan?')) checkAllCohorts(false)",
    'class'=>'btn btn-danger btn-sm'
]);

echo html_writer::end_tag('div');

echo html_writer::empty_tag('br');

// container grid
echo html_writer::start_tag('div', [
    'style' => 'display:grid; grid-template-columns: repeat(4, 1fr); gap:4px; max-width:600px;'
]);

foreach ($allcohorts as $c) {
    echo html_writer::start_tag('div');
    
    echo html_writer::empty_tag('input', [
        'type' => 'checkbox',
        'name' => 'cohorts[]',
        'value' => $c->id,
        'id' => 'cohort_'.$c->id,
        'checked' => in_array((int)$c->id, $saved_cohorts, true) ? 'checked' : null
    ]);
    
    echo html_writer::label($c->name, 'cohort_'.$c->id);

    echo html_writer::end_tag('div');
}

echo html_writer::end_tag('div');

echo html_writer::tag('div','',['id'=>'ruang-container']);

echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'sesskey','value'=>sesskey()]);

// tombol
echo html_writer::tag('button','💾 Simpan Pengaturan',['type'=>'submit','name'=>'action','value'=>'simpan','class'=>'btn btn-success']);
echo ' ';
echo html_writer::tag('button','🖨️ Generate PDF Kartu',['type'=>'submit','name'=>'action','value'=>'generate','class'=>'btn btn-primary','formtarget'=>'_blank']);
echo ' ';
echo html_writer::tag('button','📋 Generate Daftar Hadir',['type'=>'submit','name'=>'action','value'=>'attendance','class'=>'btn btn-secondary','formtarget'=>'_blank']);

echo html_writer::end_tag('form');
?>
<script>
const SAVED_ROOMS = <?php echo json_encode($saved_rooms, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
function renderRuangInputs(){
    const j = parseInt(document.getElementById('jumlah_ruang').value || '0');
    const container = document.getElementById('ruang-container');
    container.innerHTML = '';
    for (let i=1;i<=j;i++){
        const wrap = document.createElement('div');
        wrap.style.marginBottom='6px';
        wrap.innerHTML = `
            <label>Ruang ${i}:</label>
            <input type="text" name="ruang_${i}" required style="min-width:180px;" placeholder="Nama ruang ${i}">
            &nbsp; Jumlah peserta:
            <input type="number" name="ruang_${i}_kapasitas" required min="1" value="30" style="width:80px;">
            &nbsp; Meja sekelompok:
            <input type="number" name="ruang_${i}_kelompok" min="1" max="10" value="1" style="width:60px;">
        `;
        const saved = (Array.isArray(SAVED_ROOMS) && SAVED_ROOMS[i-1]) ? SAVED_ROOMS[i-1] : {};
        const nameInput = wrap.querySelector('input[name="ruang_' + i + '"]');
        const kapInput = wrap.querySelector('input[name="ruang_' + i + '_kapasitas"]');
        if (saved.name) nameInput.value = saved.name;
        if (saved.capacity) kapInput.value = saved.capacity;
        const kelompokInput = wrap.querySelector('input[name="ruang_' + i + '_kelompok"]');
        if (kelompokInput) {
            if (saved.kelompok) kelompokInput.value = saved.kelompok;
            else if (saved.berdua) kelompokInput.value = 2;
        }
        container.appendChild(wrap);
    }
}
function checkAllCohorts(state){
    const checkboxes = document.querySelectorAll('input[name="cohorts[]"]');
    checkboxes.forEach(cb => cb.checked = state);
}
renderRuangInputs();
</script>
<?php
echo $OUTPUT->footer();

// ===== helper functions =====
function get_student_plain_password(stdClass $user): string {
    global $DB;

    $field = $DB->get_record('user_info_field', ['shortname' => 'pwexam'], 'id', IGNORE_MISSING);

    if ($field) {
        $rec = $DB->get_record('user_info_data', [
            'fieldid' => $field->id,
            'userid' => $user->id
        ], 'data', IGNORE_MISSING);

        if ($rec && trim($rec->data) !== '') {
            return trim($rec->data);
        }
    }

    return 'BELUM DISET';
}


function build_tanggal_range(string $mulai, string $sampai): string {
    if (!$mulai) return '';
    if (!$sampai) return format_tanggal_indonesia($mulai);
    if ($mulai === $sampai) return format_tanggal_indonesia($mulai);
    return format_tanggal_indonesia($mulai) . ' s.d. ' . format_tanggal_indonesia($sampai);
}

function format_tanggal_indonesia(string $ymd): string {
    if (empty($ymd)) return '';
    $parts = explode('-', $ymd);
    if (count($parts) !== 3) return $ymd;
    [$y,$m,$d] = $parts;
    $bulan = ['01'=>'Januari','02'=>'Februari','03'=>'Maret','04'=>'April','05'=>'Mei','06'=>'Juni',
              '07'=>'Juli','08'=>'Agustus','09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'];
    $nm = $bulan[$m] ?? $m;
    return ltrim($d,'0') . ' ' . $nm . ' ' . $y;
}
