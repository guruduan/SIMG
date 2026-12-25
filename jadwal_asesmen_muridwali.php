<?php
// Jadwal Asesmen Murid Binaan Guru Wali — tampilkan jadwal sesi tiap murid
// binaan satu guru wali untuk satu hari ujian, dan salin jadwal hari itu
// untuk dikirim ke WA (orangtua murid binaan).
//
// Turunan dari jadwal_asesmen.php (28-29 Nov 2026), bedanya hanya sumber
// murid: bukan satu kelas (cohort), melainkan pemetaan guru wali — tabel
// local_jurnalmengajar_guruwali (guruid -> muridid), dikelola lewat
// guruwali_manage.php. Kelas tiap murid diambil dari kartu ujian
// (local_jurnalmengajar_asesmen_peserta.kelasid), bukan dari
// cohort_members, supaya kelasnya sama dengan yang tertera di kartu.
//
// Membaca data yang SUDAH tersimpan saat Generate Kartu di kartu_ujian.php
// (tabel local_jurnalmengajar_asesmen + local_jurnalmengajar_asesmen_peserta
// + local_jurnalmengajar_asesmen_jadwal), bukan generate ulang — jadi ruang
// dan sesi tiap murid sama persis dengan kartu yang sudah dicetak, termasuk
// pada mode random dan rotasi sesi harian (sesiaktual).
//
// Kolom: No, Nama Murid, Kelas, Ruang ASAS, Sesi, Waktu ASAS.
//
// Mata pelajaran hari itu tampil di bawah judul (HTML, PDF, PNG) dan di
// teks WA — dibaca per kelas lewat mapel_hari_asesmen() (jadwal_mapel.json
// dulu, kuis CBT sebagai fallback), lalu kelas-kelas yang mapelnya sama
// digabung jadi satu baris ("FISIKA, SEJARAH — X, XI D-E, XII A-D"),
// jadi murid binaan yang beda kelas dan beda mapel tetap tampil tepat.
//
// Waktu ASAS dihitung dari jam mulai 07:45 (aturan ASAS Ganjil 2026/2027,
// sama dengan setup CBT yang terverifikasi 22 Nov 2026):
//   - Senin–Kamis : 70 menit/sesi (S1 07:45-08:55 … S7 14:45-15:55).
//   - Jumat       : 30 menit/sesi (S1 07:45-08:15 … S7 10:45-11:15).
//   - Hari gelombang (hari terakhir, khusus kelas X): 35 menit/gelombang
//     (G1 07:45-08:20, G2 08:20-08:55, G3 08:55-09:30).
// Hari gelombang dikenali dari data: sesi aktual tertinggi hari itu <= 3
// padahal ujian punya lebih dari 3 sesi. Murid yang tidak punya jadwal
// hari itu (mis. kelas XI/XII di hari terakhir, atau binaan yang tidak
// ada di kartu ujian) dicantumkan terpisah.
//
// Aturan akses: admin atau guru wali saja; guru wali langsung terbuka
// daftar binaannya sendiri dan hanya boleh melihat binaannya sendiri.
// Admin memilih guru wali dari dropdown. Tidak ada pilihan "Semua guru":
// satu halaman = satu guru wali, supaya teks WA-nya jelas.
//
// Dibuat 1 Des 2026 dari jadwal_asesmen.php (823 baris, md5 5f6f98f9...).
// Pasang ke:
//   /var/www/html/moodle/local/jurnalmengajar/jadwal_asesmen_muridwali.php

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/jadwal_asesmen_muridwali.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Jadwal Asesmen Murid Binaan');
$PAGE->set_heading('Jadwal Asesmen Murid Binaan');

global $DB, $CFG;

// ---------- Akses: admin atau guru wali (pola guruwali_view.php) ----------
$isadmin = is_siteadmin() || has_capability('moodle/site:config', $context);

// Daftar guru wali (yang punya >= 1 murid binaan di tabel
// local_jurnalmengajar_guruwali), diurutkan menurut nama.
$guru_list = array_values($DB->get_records_sql("
    SELECT DISTINCT gw.guruid AS id, u.lastname AS nama
      FROM {local_jurnalmengajar_guruwali} gw
      JOIN {user} u ON u.id = gw.guruid
  ORDER BY u.lastname ASC
"));
$guru_ids = [];
foreach ($guru_list as $g) {
    $guru_ids[(int)$g->id] = $g->nama;
}
$is_guruwali = isset($guru_ids[(int)$USER->id]);

if (!$isadmin && !$is_guruwali) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya guru wali dan admin yang boleh membuka halaman ini.');
}

function format_hari_tanggal(int $ts): string {
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $hari[(int)date('w', $ts)] . ', ' . (int)date('j', $ts) . ' '
        . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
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

// Jam sesi ke-N, mulai 07:45, tiap sesi sepanjang $durasi_menit.
// Mis. waktu_sesi(2, 70) = "08:55-10:05".
function waktu_sesi(int $sesi, int $durasi_menit): string {
    $mulai = 7 * 60 + 45 + ($sesi - 1) * $durasi_menit;
    $selesai = $mulai + $durasi_menit;
    return sprintf('%02d:%02d-%02d:%02d',
        intdiv($mulai, 60), $mulai % 60, intdiv($selesai, 60), $selesai % 60);
}

// Versi kalimat untuk teks WA (28 Nov 2026):
// waktu_sesi_wa(2, 70) = "mulai pukul 08:55 sampai 10:05".
function waktu_sesi_wa(int $sesi, int $durasi_menit): string {
    $mulai = 7 * 60 + 45 + ($sesi - 1) * $durasi_menit;
    $selesai = $mulai + $durasi_menit;
    return sprintf('mulai pukul %02d:%02d sampai %02d:%02d',
        intdiv($mulai, 60), $mulai % 60, intdiv($selesai, 60), $selesai % 60);
}

// Mata pelajaran yang diujikan pada satu hari (revisi 29 Nov 2026).
// Sumber pertama: jadwal_mapel.json (diimport dari PDF jadwal ASAS
// lewat jadwal_pengawas.php) — per tanggal+kelas, jadi tepat untuk
// kelas itu, termasuk hari yang kelompoknya beda mapel (mis. 1 Des:
// XI-A MTK LANJUT, XI-D FISIKA). Kalau JSON belum diimport / tidak ada
// entri untuk kelas hari itu, fallback ke kuis CBT: tiap kuis ASAS
// punya group override per sesi, jadi kuis yang override-nya jatuh
// pada hari itu adalah mapel hari itu untuk tingkat tersebut — tapi
// ini gabungan satu tingkat (mis. XI-A 1 Des akan tampil 4 mapel).
// Tingkat diambil dari nama kelas (X / XI / XII); course dicari lewat
// shortname ASAS-2026-{tingkat}, fallback id lama X=6, XI=7, XII=8
// (setup CBT terverifikasi 22 Nov 2026). Mengembalikan daftar nama
// mapel; kosong kalau tidak ada kuis hari itu untuk tingkat tsb.
function mapel_hari_asesmen(string $nama_kelas, int $hari): array {
    global $DB;

    // 1) Jadwal mapel yang diimport (per kelas, paling tepat).
    $jsonfile = __DIR__ . '/jadwal_mapel.json';

    if (file_exists($jsonfile)) {

        $isi = json_decode(file_get_contents($jsonfile), true);

        $tanggal = date('Y-m-d', $hari);

        if (
            is_array($isi)
            && isset($isi[$tanggal][$nama_kelas])
            && is_array($isi[$tanggal][$nama_kelas])
        ) {

            $mapel = array_values(array_filter(array_map(
                'strval',
                $isi[$tanggal][$nama_kelas]
            )));

            if (!empty($mapel)) {
                return $mapel;
            }
        }
    }

    // 2) Fallback: kuis CBT (group override hari itu, per tingkat).
    $tingkat = explode('-', $nama_kelas)[0];
    if (!in_array($tingkat, ['X', 'XI', 'XII'], true)) {
        return [];
    }
    $courseid = (int)$DB->get_field('course', 'id', ['shortname' => 'ASAS-2026-' . $tingkat]);
    if ($courseid === 0) {
        $fallback = ['X' => 6, 'XI' => 7, 'XII' => 8];
        $courseid = $fallback[$tingkat];
    }
    $records = $DB->get_records_sql("
        SELECT MIN(q.id) AS qid, q.name
          FROM {quiz} q
          JOIN {quiz_overrides} qo ON qo.quiz = q.id
         WHERE q.course = :course
           AND qo.timeopen >= :awal
           AND qo.timeopen < :akhir
      GROUP BY q.name
      ORDER BY qid ASC
    ", ['course' => $courseid, 'awal' => $hari, 'akhir' => $hari + 86400]);
    $mapel = [];
    foreach ($records as $r) {
        $mapel[] = (string)$r->name;
    }
    return $mapel;
}

// Rapatkan daftar kelas jadi "X, XI D-E, XII A-D" (dipakai baris mapel).
// Satu tingkat penuh (A-G) ditulis nama tingkatnya saja; satu kelas
// ditulis nama lengkapnya ("X-C"); huruf tunggal ditulis nama lengkap
// ("XI-F"), rentang berurutan dirapatkan ("XI A-C").
function format_daftar_kelas_mapel(array $kelas): string {
    $kelas = array_values(array_unique($kelas));
    if (count($kelas) === 1) {
        return $kelas[0];
    }
    $per_tingkat = [];
    foreach ($kelas as $k) {
        if (preg_match('/^(XII|XI|X)-([A-Z])$/', $k, $m)) {
            $per_tingkat[$m[1]][] = $m[2];
        }
    }
    $bagian = [];
    foreach (['X', 'XI', 'XII'] as $t) {
        if (empty($per_tingkat[$t])) {
            continue;
        }
        $huruf = array_values(array_unique($per_tingkat[$t]));
        sort($huruf);
        if ($huruf === ['A', 'B', 'C', 'D', 'E', 'F', 'G']) {
            $bagian[] = $t;
            continue;
        }
        $tulis = function ($a, $b) use ($t) {
            return ($a === $b) ? ($t . '-' . $a) : ($t . ' ' . $a . '-' . $b);
        };
        $rentang = [];
        $awal = $huruf[0];
        $akhir = $huruf[0];
        for ($i = 1; $i < count($huruf); $i++) {
            if (ord($huruf[$i]) === ord($akhir) + 1) {
                $akhir = $huruf[$i];
            } else {
                $rentang[] = $tulis($awal, $akhir);
                $awal = $akhir = $huruf[$i];
            }
        }
        $rentang[] = $tulis($awal, $akhir);
        $bagian[] = implode(', ', $rentang);
    }
    return implode(', ', $bagian);
}

// Kelompokkan kelas-kelas binaan berdasar pasangan mapelnya yang sama
// pada satu hari, supaya murid binaan yang beda kelas dan beda mapel
// (mis. XI-A MTK LANJUT, XI-F EKONOMI pada 1 Des) tetap tampil tepat.
// Mengembalikan daftar kelompok ['mapel' => [...], 'kelas' => [...]],
// diurutkan berdasar kelas pertamanya (X dulu, lalu XI, XII).
// Kelas yang mapelnya kosong (tidak ada ujian hari itu) dilewati.
function mapel_kelompok_hari(array $nama_kelas_list, int $hari): array {
    $per_mapel = [];
    foreach ($nama_kelas_list as $nama_kelas) {
        $mapel = mapel_hari_asesmen($nama_kelas, $hari);
        if (empty($mapel)) {
            continue;
        }
        $kunci = implode(', ', $mapel);
        $per_mapel[$kunci]['mapel'] = $mapel;
        $per_mapel[$kunci]['kelas'][] = $nama_kelas;
    }
    if (empty($per_mapel)) {
        return [];
    }
    foreach ($per_mapel as &$kelompok) {
        $kelompok['kelas'] = array_values(array_unique($kelompok['kelas']));
        usort($kelompok['kelas'], 'strnatcmp');
    }
    unset($kelompok);
    $daftar = array_values($per_mapel);
    usort($daftar, function ($a, $b) {
        return strnatcmp($a['kelas'][0], $b['kelas'][0]);
    });
    return $daftar;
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

// URL logo yang sama, untuk digambar ke ekspor PNG (canvas memuatnya dari
// origin yang sama, jadi tidak merusak canvas).
function get_logo_plugin_url() {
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
            return $CFG->wwwroot . '/pluginfile.php/' . $context->id
                . '/local_jurnalmengajar/logo/0/' . rawurlencode($file->get_filename());
        }
    }

    return '';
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
// Ujian yang tampil selalu ujian terakhir (28 Nov 2026): tidak ada
// dropdown pilihan ujian.
$ujiankey = '';
if (!empty($ujian_list)) {
    $first = reset($ujian_list);
    $ujiankey = $first->namaasesmen . '|' . $first->tanggal;
}
$guru_filter = optional_param('guru', 0, PARAM_INT);
$hari = optional_param('hari', 0, PARAM_INT);
$action = optional_param('action', 'tampil', PARAM_ALPHA);

$nama_ujian = '';
$tanggal_mulai = 0;
if ($ujiankey !== '') {
    $parts = explode('|', $ujiankey, 2);
    $nama_ujian = $parts[0];
    $tanggal_mulai = isset($parts[1]) ? (int)$parts[1] : 0;
}

// ===== ambil asesmen ujian terpilih (untuk ruang + sesi tiap murid) =====
$asesmen_by_id = [];
$tanggal_list = [];
$jadwal_rows = [];
$tanpa_jadwal = [];
$nama_guru = '';
$label_hari = '';
$is_gelombang = false;
$durasi = 70;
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

    if (!empty($asesmen_ids)) {
        list($insql, $inparams) = $DB->get_in_or_equal($asesmen_ids, SQL_PARAMS_NAMED);

        // Hari-hari ujian (dari tabel jadwal, jadi hanya hari yang memang
        // ada ujiannya — akhir pekan tidak muncul).
        $tanggal_list = array_map('intval', $DB->get_fieldset_sql("
            SELECT DISTINCT tanggal
              FROM {local_jurnalmengajar_asesmen_jadwal}
             WHERE asesmenid $insql
          ORDER BY tanggal ASC
        ", $inparams));

        // (Daftar kelas tidak dipakai di halaman ini: murid diambil
        // dari pemetaan guru wali, kelasnya ikut dari kartu ujian.)
    }
}

// Guru wali (bukan admin): hanya boleh melihat binaannya sendiri.
if (!$isadmin) {
    $guru_filter = (int)$USER->id;
} elseif ($guru_filter > 0 && !isset($guru_ids[$guru_filter])) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Guru wali tersebut tidak ada dalam pemetaan guru wali.');
}

if (empty($guru_list)) {
    echo $OUTPUT->notification('Belum ada pemetaan guru wali. Atur dulu di guruwali_manage.php.', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}

// Default guru: guru yang login kalau dia guru wali — berlaku juga
// untuk admin yang merangkap guru wali, bukan guru pertama dalam daftar.
// Kalau user bukan guru wali, baru dipakai guru pertama dalam daftar.
if ($guru_filter === 0) {
    $guru_filter = $is_guruwali ? (int)$USER->id : (int)$guru_list[0]->id;
}

// Nama guru terpilih.
$nama_guru = $guru_ids[$guru_filter] ?? '';

// Default hari: hari ini kalau hari ini ada ujian, kalau tidak besok
// kalau besok ada ujian, kalau tidak hari pertama. (6 Des 2026, Edho:
// supaya filter langsung membuka hari ini/besok, bukan hari pertama ujian.)
if (!in_array($hari, $tanggal_list, true)) {
    $hari_ini = strtotime(date('Y-m-d'));
    $hari_besok = $hari_ini + 86400;
    if (in_array($hari_ini, $tanggal_list, true)) {
        $hari = $hari_ini;
    } else if (in_array($hari_besok, $tanggal_list, true)) {
        $hari = $hari_besok;
    } else {
        $hari = (int)$tanggal_list[0];
    }
}
$label_hari = format_hari_tanggal($hari);

// Sesi aktual hari itu per asesmen (rotasi harian dari tabel jadwal).
$aktual = [];
if ($hari > 0 && !empty($asesmen_ids)) {
    list($insql2, $inparams2) = $DB->get_in_or_equal($asesmen_ids, SQL_PARAMS_NAMED);
    $inparams2['tanggal'] = $hari;
    $rows_jadwal = $DB->get_records_sql("
        SELECT asesmenid, sesiaktual
          FROM {local_jurnalmengajar_asesmen_jadwal}
         WHERE tanggal = :tanggal AND asesmenid $insql2
    ", $inparams2);
    foreach ($rows_jadwal as $rj) {
        $aktual[(int)$rj->asesmenid] = (int)$rj->sesiaktual;
    }
}

// Hari gelombang (hari terakhir, khusus kelas X): sesi aktual tertinggi
// hari itu <= 3 padahal ujian punya lebih dari 3 sesi.
$num_sessions = 0;
$sesi_awal_values = [];
foreach ($asesmen_by_id as $a) {
    $sesi_awal_values[(int)$a->sesi] = true;
}
$num_sessions = count($sesi_awal_values);
$max_aktual = empty($aktual) ? 0 : max($aktual);
$is_gelombang = ($max_aktual > 0 && $max_aktual <= 3 && $num_sessions > 3);

// Durasi sesi hari itu: gelombang 35 menit, Jumat 30 menit, lainnya 70 menit.
if ($is_gelombang) {
    $durasi = 35;
} elseif ((int)date('w', $hari) === 5) {
    $durasi = 30;
} else {
    $durasi = 70;
}

// Murid binaan guru terpilih pada ujian ini, diurutkan menurut nama;
// satu murid satu baris (dedup per userid). Kelas diambil dari kartu
// ujian (peserta.kelasid), bukan dari cohort_members.
$binaan_ids = [];
if ($guru_filter > 0) {
    $binaan_ids = array_map('intval', $DB->get_fieldset_select(
        'local_jurnalmengajar_guruwali', 'muridid', 'guruid = :guruid',
        ['guruid' => $guru_filter]
    ));
}
if (!empty($binaan_ids) && !empty($asesmen_ids)) {
    list($insql, $inparams) = $DB->get_in_or_equal($asesmen_ids, SQL_PARAMS_NAMED, 'ases');
    list($inusersql, $inuserparams) = $DB->get_in_or_equal($binaan_ids, SQL_PARAMS_NAMED, 'murid');
    $params = $inparams + $inuserparams;
    $rows = $DB->get_records_sql("
        SELECT p.id, p.userid, p.kelasid, p.asesmenid, u.lastname, c.name AS kelas
          FROM {local_jurnalmengajar_asesmen_peserta} p
          JOIN {user} u ON u.id = p.userid
     LEFT JOIN {cohort} c ON c.id = p.kelasid
         WHERE p.asesmenid $insql AND p.userid $inusersql
      ORDER BY u.lastname ASC, p.id ASC
    ", $params);

    $seen = [];
    $peserta_ids = [];
    foreach ($rows as $row) {
        $uid = (int)$row->userid;
        if (isset($seen[$uid])) {
            continue;
        }
        $seen[$uid] = true;
        $peserta_ids[$uid] = true;
        $asesmen = $asesmen_by_id[(int)$row->asesmenid] ?? null;
        if (!$asesmen) {
            continue;
        }
        $s_aktual = $aktual[(int)$row->asesmenid] ?? 0;
        if ($s_aktual === 0) {
            $tanpa_jadwal[] = $row->lastname;
            continue;
        }
        $jadwal_rows[] = [
            'nama' => $row->lastname,
            'kelas' => (string)$row->kelas,
            'ruang' => $asesmen->ruang,
            'sesi' => $s_aktual,
            'label_sesi' => $is_gelombang ? ('Gelombang ' . $s_aktual) : ('Sesi ' . $s_aktual),
            'waktu' => waktu_sesi($s_aktual, $durasi),
            'waktu_wa' => waktu_sesi_wa($s_aktual, $durasi),
        ];
    }

    // Binaan yang tidak ada di kartu ujian ini (tidak punya baris peserta)
    // ikut dicantumkan di "tidak ada jadwal hari ini".
    $hilang = array_diff($binaan_ids, array_keys($peserta_ids));
    if (!empty($hilang)) {
        $nama_hilang = $DB->get_records_list('user', 'id', array_values($hilang), '', 'id, lastname');
        foreach ($nama_hilang as $u) {
            $tanpa_jadwal[] = $u->lastname;
        }
    }
}

// Mata pelajaran hari itu: dibaca per kelas lewat mapel_hari_asesmen(),
// lalu kelas-kelas yang mapelnya sama digabung jadi satu baris
// ("FISIKA, SEJARAH — X, XI D-E, XII A-D"). Dipakai di bawah ini oleh
// PDF, teks WA, ekspor PNG, dan tampilan HTML. Kosong kalau tidak ada
// mapel hari itu — halaman tetap jalan seperti sebelumnya, hanya tanpa
// baris mata pelajaran.
$mapel_kelompok = [];
$mapel_baris = '';
if (!empty($jadwal_rows) && $hari > 0) {
    $kelas_hari = [];
    foreach ($jadwal_rows as $jr) {
        if ($jr['kelas'] !== '') {
            $kelas_hari[] = $jr['kelas'];
        }
    }
    $mapel_kelompok = mapel_kelompok_hari(array_values(array_unique($kelas_hari)), $hari);
    $bagian_mapel = [];
    foreach ($mapel_kelompok as $kelompok) {
        $bagian_mapel[] = implode(', ', $kelompok['mapel'])
            . ' — ' . format_daftar_kelas_mapel($kelompok['kelas']);
    }
    $mapel_baris = implode('; ', $bagian_mapel);
}

// Nama guru untuk nama berkas ekspor (PDF/PNG).
$nama_file_guru = preg_replace('/[^A-Za-z0-9_-]/', '', str_replace(' ', '_', $nama_guru)) ?: 'guru';

// ================= ACTION: EKSPOR PDF =================
// Harus sebelum $OUTPUT->header() di bawah: begitu HTML terkirim, PDF
// tidak bisa lagi dikirim sebagai berkas.
if ($action === 'pdf') {
    if (empty($jadwal_rows)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Tidak ada jadwal untuk diekspor. Pilih guru wali dan hari terlebih dahulu.', 'notifyproblem');
        echo $OUTPUT->footer();
        exit;
    }

    require_once($CFG->libdir . '/pdflib.php');
    $pdf = new pdf(PDF_PAGE_ORIENTATION, 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor(fullname($USER));
    $pdf->SetTitle('Jadwal ASAS Murid Binaan ' . $nama_guru . ' - ' . $label_hari);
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
    $colNoW = 10;
    $colNamaW = 66;
    $colKelasW = 24;
    $colRuangW = 22;
    $colSesiW = 26;
    $colWaktuW = $printableW - $colNoW - $colNamaW - $colKelasW - $colRuangW - $colSesiW; // 38 mm

    $rowh = 7; // tinggi baris normal; mengecil otomatis bila daftar hampir muat 1 halaman
    $tableHeaderH = 8;
    $headerH = 26;
    $mapel_lines = 0;
    if ($mapel_baris !== '') {
        // Baris ke-4 header: mata pelajaran hari itu (bisa membungkus
        // beberapa baris kalau kelompoknya banyak). Hitung dengan lebar
        // teks tersempit (logo 22 mm), supaya tidak meluber.
        $lebar_mapel = $pdf->GetStringWidth('Mata pelajaran: ' . $mapel_baris, 'helvetica', '', 10);
        $mapel_lines = max(1, (int)ceil($lebar_mapel / ($printableW - 26)));
        $headerH = 26 + 6 * $mapel_lines;
    }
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

    // Header tiap halaman (pola daftar_murid_kelas.php): logo di kiri, rata
    // tengah vertikal terhadap blok 3 baris judul; judul rata tengah di area
    // kanan logo. Baris 1 judul ASAS, baris 2 sekolah + hari, baris 3 guru wali.
    $judul_pdf = 'JADWAL ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran;
    $cetak_header = function () use ($pdf, $logo_path, $logoW, $logoH, $judul_pdf, $nama_sekolah, $label_hari, $nama_guru, $jadwal_rows, $mapel_baris, $mapel_lines, $topMargin, $leftMargin, $printableW, $headerH) {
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
        // Blok judul 3 baris (18 mm), ditambah 6 mm per baris mapel.
        $tinggi_blok = 18 + 6 * $mapel_lines;
        $y = $headerTop + ($headerH - $tinggi_blok) / 2;
        $pdf->SetXY($textX, $y);
        $pdf->Cell($textW, 6.5, $judul_pdf, 0, 1, 'C');
        // Baris 2: sekolah + hari.
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY($textX, $y + 6.5);
        $pdf->Cell($textW, 5.5, $nama_sekolah . ' - ' . $label_hari, 0, 1, 'C');
        // Baris 3: guru wali | jumlah murid.
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($textX, $y + 12);
        $pdf->Cell($textW, 6, 'Guru Wali: ' . $nama_guru . '  |  Jumlah Murid: ' . count($jadwal_rows), 0, 1, 'C');
        // Baris 4: mata pelajaran hari itu (hanya kalau ada; bisa
        // membungkus beberapa baris).
        if ($mapel_baris !== '') {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->SetXY($textX, $y + 18);
            $pdf->MultiCell($textW, 6, 'Mata pelajaran: ' . $mapel_baris, 0, 'C');
        }
        $pdf->SetY($headerTop + $headerH + 2);
    };

    $cetak_nomor_halaman = function () use ($pdf, &$pageno) {
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY(0, 285);
        $pdf->Cell(0, 5, 'Halaman ' . $pageno, 0, 0, 'C');
    };

    // Satu daftar diusahakan muat 1 halaman: tinggi baris mengecil mengikuti
    // jumlah murid (35 murid -> 6,5 mm; 40 murid -> 5,5 mm), minimal 5,5 mm.
    $total = count($jadwal_rows);
    $rowh_sec = $rowh;
    $rows_per_page = (int)floor($rowsAvailH / $rowh_sec);
    if ($total > 0) {
        $fit = floor(($rowsAvailH / $total) * 2) / 2;
        if ($fit >= 5.5 && $fit < $rowh_sec) {
            $rowh_sec = $fit;
            $rows_per_page = $total;
        }
    }
    if ($rows_per_page < 5) {
        $rows_per_page = 5;
    }
    $fontRow = $rowh_sec >= 7 ? 10 : ($rowh_sec >= 6 ? 9 : 8);
    $pages = array_chunk($jadwal_rows, $rows_per_page);
    foreach ($pages as $pageidx => $pagerows) {
        $pdf->AddPage('P');
        $pageno++;
        $cetak_header();
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetX($leftMargin);
        $pdf->Cell($colNoW, $tableHeaderH, 'No', 1, 0, 'C');
        $pdf->Cell($colNamaW, $tableHeaderH, 'Nama Murid', 1, 0, 'C');
        $pdf->Cell($colKelasW, $tableHeaderH, 'Kelas', 1, 0, 'C');
        $pdf->Cell($colRuangW, $tableHeaderH, 'Ruang ASAS', 1, 0, 'C');
        $pdf->Cell($colSesiW, $tableHeaderH, 'Sesi', 1, 0, 'C');
        $pdf->Cell($colWaktuW, $tableHeaderH, 'Waktu ASAS', 1, 0, 'C');
        $pdf->Ln();
        $pdf->SetFont('helvetica', '', $fontRow);
        $no = ($pageidx * $rows_per_page) + 1;
        foreach ($pagerows as $jr) {
            // Baris selang-seling putih-abu (28 Nov 2026), mengikuti nomor
            // baris supaya polanya sambung kalau terpotong ke halaman berikut.
            $isi = ($no % 2 === 0);
            if ($isi) {
                $pdf->SetFillColor(242, 242, 242);
            }
            $pdf->SetX($leftMargin);
            $pdf->Cell($colNoW, $rowh_sec, (string)$no, 1, 0, 'C', $isi);
            $pdf->Cell($colNamaW, $rowh_sec, format_string($jr['nama']), 1, 0, 'L', $isi);
            $pdf->Cell($colKelasW, $rowh_sec, format_string($jr['kelas']), 1, 0, 'C', $isi);
            $pdf->Cell($colRuangW, $rowh_sec, format_string($jr['ruang']), 1, 0, 'C', $isi);
            $pdf->Cell($colSesiW, $rowh_sec, format_string($jr['label_sesi']), 1, 0, 'C', $isi);
            $pdf->Cell($colWaktuW, $rowh_sec, format_string($jr['waktu']), 1, 0, 'C', $isi);
            $pdf->Ln();
            $no++;
        }
        // Catatan murid tanpa jadwal hari itu, di halaman terakhir
        // (hanya kalau masih ada ruang di bawah tabel).
        if ($pageidx === count($pages) - 1 && !empty($tanpa_jadwal) && $pdf->GetY() <= 278) {
            $pdf->SetFont('helvetica', '', 9);
            $pdf->SetX($leftMargin);
            $pdf->MultiCell($printableW, 5, 'Tidak ada jadwal hari ini (' . count($tanpa_jadwal) . ' murid): ' . implode(', ', $tanpa_jadwal) . '.', 0, 'L');
        }
        $cetak_nomor_halaman();
    }

    $pdf->Output('jadwal_asesmen_muridwali_' . $nama_file_guru . '_' . userdate($hari, '%Y%m%d') . '.pdf', 'I');
    exit;
}

// ===== TAMPILAN HTML =====
echo $OUTPUT->header();
echo jurnalmengajar_guruwali_nav('jadwal_asesmen_muridwali.php');
echo html_writer::tag('h3', 'Jadwal Asesmen Murid Binaan');
echo html_writer::tag('p', 'Jadwal sesi tiap murid binaan untuk satu hari asesmen. Pilih guru wali dan hari, lalu salin jadwalnya untuk dikirim ke grup WA atau ekspor ke PDF atau gambar (file PNG).');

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

if (empty($tanggal_list)) {
    echo $OUTPUT->notification('Belum ada jadwal untuk ujian ini (tabel jadwal kosong).', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}

// ===== formulir filter =====
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url]);
echo html_writer::start_tag('div', ['style' => 'margin-bottom:10px;']);

if ($isadmin) {
    echo html_writer::label('Guru Wali: ', 'guru');
    echo html_writer::start_tag('select', ['name' => 'guru', 'id' => 'guru']);
    foreach ($guru_list as $g) {
        echo html_writer::tag('option', s($g->nama), [
            'value' => (int)$g->id,
            'selected' => ((int)$g->id === $guru_filter ? 'selected' : null),
        ]);
    }
    echo html_writer::end_tag('select');
    echo ' ';
} else {
    echo html_writer::tag('strong', 'Guru Wali: ' . s($nama_guru) . ' ');
}

echo html_writer::label('Hari: ', 'hari');
echo html_writer::start_tag('select', ['name' => 'hari', 'id' => 'hari']);
foreach ($tanggal_list as $t) {
    echo html_writer::tag('option', s(format_hari_tanggal((int)$t)), [
        'value' => (int)$t,
        'selected' => ((int)$t === $hari ? 'selected' : null),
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

// ===== teks WA hari itu (dibangun di server dari data terbaru) =====
if (!empty($jadwal_rows)) {
    $teks_wa = "Assalamu'alaikum Bapak/Ibu orang tua/wali murid binaan " . $nama_guru . ",\nBerikut jadwal ASAS hari " . $label_hari . ":\n";
    if ($mapel_baris !== '') {
        $teks_wa .= "Mata pelajaran: " . $mapel_baris . ".\n";
    }
    $teks_wa .= "\n";
    foreach ($jadwal_rows as $i => $jr) {
        $teks_wa .= ($i + 1) . '. ' . $jr['nama'] . ' (' . $jr['kelas'] . ') — Ruang ' . $jr['ruang'] . ', ' . $jr['label_sesi'] . ' (' . $jr['waktu_wa'] . ")\n";
    }
    if (!empty($tanpa_jadwal)) {
        $teks_wa .= "\nTidak ada jadwal hari ini (" . count($tanpa_jadwal) . " murid): " . implode(', ', $tanpa_jadwal) . "\n";
    }
    $teks_wa .= "\nMohon hadir sesuai jadwal. Terima kasih.";
} else {
    $teks_wa = "Assalamu'alaikum Bapak/Ibu orang tua/wali murid binaan " . $nama_guru . ",\nHari " . $label_hari . " tidak ada jadwal ASAS untuk murid binaan " . $nama_guru . " (tidak ada ujian pada hari itu).\n\nTerima kasih.";
}

// Data untuk ekspor gambar (PNG) di bawah: digambar di browser (canvas),
// jadi tidak butuh pustaka gambar di server.
$gambar_rows = [];
$no_g = 1;
foreach ($jadwal_rows as $jr) {
    $gambar_rows[] = [(string)$no_g, $jr['nama'], $jr['kelas'], $jr['ruang'], $jr['label_sesi'], $jr['waktu']];
    $no_g++;
}
$gambar_data = [
    'judul' => 'JADWAL ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran,
    'baris2' => $nama_sekolah . ' - ' . $label_hari,
    'baris3' => 'Guru Wali: ' . $nama_guru . '  |  Jumlah Murid: ' . count($jadwal_rows),
    'mapel' => ($mapel_baris !== '') ? ('Mata pelajaran: ' . $mapel_baris) : '',
    'kolom' => ['No', 'Nama Murid', 'Kelas', 'Ruang ASAS', 'Sesi', 'Waktu ASAS'],
    'rows' => $gambar_rows,
    'catatan' => !empty($tanpa_jadwal) ? ('Tidak ada jadwal hari ini (' . count($tanpa_jadwal) . ' murid): ' . implode(', ', $tanpa_jadwal) . '.') : '',
    'logourl' => get_logo_plugin_url(),
    'namafile' => 'jadwal_asesmen_muridwali_' . $nama_file_guru . '_' . date('Ymd', $hari) . '.png',
];

echo html_writer::tag('h4', 'Jadwal ASAS — Murid Binaan ' . s($nama_guru));
echo html_writer::tag('p', s($nama_ujian) . ' · ' . s($label_hari) . ' · ' . s($nama_sekolah));
if ($mapel_baris !== '') {
    echo html_writer::tag('p', 'Mata pelajaran: ' . s($mapel_baris), ['style' => 'font-weight:bold;']);
}
echo ' <button type="button" id="tombol-salin-jadwal" class="btn btn-primary mb-3">📋 Salin Jadwal (' . count($jadwal_rows) . ' murid)</button>';
echo ' <span id="status-salin-jadwal" style="margin-left:8px;"></span>';
echo ' <button type="button" id="tombol-gambar-jadwal" class="btn btn-secondary mb-3"' . (empty($jadwal_rows) ? ' disabled' : '') . '>🖼️ Ekspor Gambar (PNG)</button>';
echo '<textarea id="teks-jadwal" readonly style="position:absolute;left:-9999px;top:0;width:1px;height:1px;">' . s($teks_wa) . '</textarea>';
echo '<script>document.getElementById("tombol-salin-jadwal").addEventListener("click", function() { var area = document.getElementById("teks-jadwal"); var status = document.getElementById("status-salin-jadwal"); var teks = area.value; function ok() { status.textContent = "Tersalin. Tempel di grup WA."; } function gagal() { status.textContent = "Gagal menyalin otomatis. Tampilkan dan salin manual."; area.style.position = "static"; area.style.left = "auto"; area.style.width = "100%"; area.style.height = "220px"; } if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(teks).then(ok, function() { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } }); } else { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } } });</script>';
echo '<script>var DATA_GAMBAR_JADWAL = ' . json_encode($gambar_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '; document.getElementById("tombol-gambar-jadwal").addEventListener("click", function() { var d = DATA_GAMBAR_JADWAL; if (d.logourl) { var logoImg = new Image(); logoImg.onload = function() { gambar_jadwal(d, logoImg); }; logoImg.onerror = function() { gambar_jadwal(d, null); }; logoImg.src = d.logourl; } else { gambar_jadwal(d, null); } }); function gambar_jadwal(d, logoImg) { var W = 1080, pad = 40, inner = W - pad * 2; var colW = [50, 330, 120, 120, 150, 230]; var headH = 50; var canvas = document.createElement("canvas"); var ctx = canvas.getContext("2d"); var logoW = 0, logoH = 0; if (logoImg) { logoH = 90; logoW = Math.round(logoH * logoImg.width / logoImg.height); if (logoW > 160) { logoW = 160; logoH = Math.round(logoW * logoImg.height / logoImg.width); } } var textX = logoW > 0 ? pad + logoW + 16 : pad; var textW = W - pad - textX; var titleSize = 34; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; while (titleSize > 22 && ctx.measureText(d.judul).width > textW) { titleSize -= 2; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; } var mapelLines = []; if (d.mapel) { ctx.font = "24px Arial, sans-serif"; var mwords = d.mapel.split(" "); var mline = ""; for (var mi = 0; mi < mwords.length; mi++) { var mtest = mline ? mline + " " + mwords[mi] : mwords[mi]; if (ctx.measureText(mtest).width > textW && mline) { mapelLines.push(mline); mline = mwords[mi]; } else { mline = mtest; } } if (mline) { mapelLines.push(mline); } } var titleH = titleSize + 14, line2H = 32, line3H = 32, line4H = mapelLines.length * 28; var yTop = pad; var tableTop = yTop + titleH + line2H + line3H + line4H + 16; var noteLines = []; if (d.catatan) { ctx.font = "20px Arial, sans-serif"; var words = d.catatan.split(" "); var line = ""; for (var i = 0; i < words.length; i++) { var test = line ? line + " " + words[i] : words[i]; if (ctx.measureText(test).width > inner && line) { noteLines.push(line); line = words[i]; } else { line = test; } } if (line) { noteLines.push(line); } } var H_A4 = 1527; var noteH = noteLines.length ? 16 + noteLines.length * 28 : 0; var availRows = H_A4 - tableTop - headH - noteH - pad; var rowH = Math.floor(availRows / d.rows.length); if (rowH > 56) { rowH = 56; } if (rowH < 26) { rowH = 26; } var fontRow = rowH >= 44 ? 22 : (rowH >= 36 ? 20 : 18); var tableH = headH + d.rows.length * rowH; var H = Math.max(H_A4, tableTop + tableH + noteH + pad); canvas.width = W; canvas.height = H; ctx.fillStyle = "#ffffff"; ctx.fillRect(0, 0, W, H); ctx.fillStyle = "#000000"; ctx.textAlign = "center"; ctx.textBaseline = "middle"; if (logoImg) { ctx.drawImage(logoImg, pad, yTop + (titleH + line2H + line3H + line4H - logoH) / 2, logoW, logoH); } var y = yTop + titleH / 2; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; ctx.fillText(d.judul, textX + textW / 2, y); y += titleH / 2 + line2H / 2; ctx.font = "24px Arial, sans-serif"; ctx.fillText(d.baris2, textX + textW / 2, y); y += line2H / 2 + line3H / 2; ctx.font = "bold 24px Arial, sans-serif"; ctx.fillText(d.baris3, textX + textW / 2, y); for (var ml = 0; ml < mapelLines.length; ml++) { y += (ml === 0 ? line3H / 2 + 14 : 28); ctx.font = "24px Arial, sans-serif"; ctx.fillText(mapelLines[ml], textX + textW / 2, y); } var x = pad, ty = tableTop; ctx.font = "bold 22px Arial, sans-serif"; var cx = pad; for (var c = 0; c < 6; c++) { var align = "center"; var tx = cx + colW[c] / 2; ctx.textAlign = align; ctx.fillText(d.kolom[c], tx, ty + headH / 2); cx += colW[c]; } ty += headH; for (var r = 0; r < d.rows.length; r++) { if (r % 2 === 1) { ctx.fillStyle = "#f2f2f2"; ctx.fillRect(pad, ty, inner, rowH); } ctx.font = fontRow + "px Arial, sans-serif"; ctx.fillStyle = "#000000"; cx = pad; for (var c2 = 0; c2 < 6; c2++) { var teks = d.rows[r][c2]; if (c2 === 1) { var maxw = colW[c2] - 24; while (teks.length > 1 && ctx.measureText(teks).width > maxw) { teks = teks.slice(0, -1); } if (teks.length < d.rows[r][c2].length) { teks = teks.slice(0, -1) + "…"; } ctx.textAlign = "left"; ctx.fillText(teks, cx + 12, ty + rowH / 2); } else { ctx.textAlign = "center"; ctx.fillText(teks, cx + colW[c2] / 2, ty + rowH / 2); } cx += colW[c2]; } ctx.strokeStyle = "#bfbfbf"; ctx.lineWidth = 1; ctx.strokeRect(pad + 0.5, ty + 0.5, inner - 1, rowH - 1); ty += rowH; } ctx.strokeStyle = "#bfbfbf"; ctx.lineWidth = 1; ctx.strokeRect(pad + 0.5, tableTop + 0.5, inner - 1, headH - 1); var vx = pad; for (var c3 = 0; c3 < 5; c3++) { vx += colW[c3]; ctx.beginPath(); ctx.moveTo(vx + 0.5, tableTop); ctx.lineTo(vx + 0.5, ty); ctx.stroke(); } if (noteLines.length) { ctx.font = "20px Arial, sans-serif"; ctx.fillStyle = "#333333"; ctx.textAlign = "left"; var ny = ty + 16 + 14; for (var n = 0; n < noteLines.length; n++) { ctx.fillText(noteLines[n], pad, ny); ny += 28; } } canvas.toBlob(function(blob) { if (!blob) { return; } var a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = d.namafile; document.body.appendChild(a); a.click(); setTimeout(function() { URL.revokeObjectURL(a.href); a.remove(); }, 1000); }, "image/png"); }</script>';

if (!empty($jadwal_rows)) {
    echo html_writer::start_tag('table', ['class' => 'table table-bordered table-striped', 'style' => 'max-width:760px;']);
    echo html_writer::start_tag('tr');
    echo html_writer::tag('th', 'No', ['style' => 'width:50px; text-align:center;']);
    echo html_writer::tag('th', 'Nama Murid');
    echo html_writer::tag('th', 'Kelas', ['style' => 'width:90px; text-align:center;']);
    echo html_writer::tag('th', 'Ruang ASAS', ['style' => 'width:110px; text-align:center;']);
    echo html_writer::tag('th', 'Sesi', ['style' => 'width:120px; text-align:center;']);
    echo html_writer::tag('th', 'Waktu ASAS', ['style' => 'width:130px; text-align:center;']);
    echo html_writer::end_tag('tr');
    $no = 1;
    foreach ($jadwal_rows as $jr) {
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', (string)$no, ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['nama']));
        echo html_writer::tag('td', s($jr['kelas']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['ruang']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['label_sesi']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['waktu']), ['style' => 'text-align:center;']);
        echo html_writer::end_tag('tr');
        $no++;
    }
    echo html_writer::end_tag('table');
} else {
    echo $OUTPUT->notification('Tidak ada jadwal ASAS untuk murid binaan ' . s($nama_guru) . ' pada ' . s($label_hari) . '.', 'notifyproblem');
}

if (!empty($tanpa_jadwal)) {
    echo html_writer::tag('p', 'Tidak ada jadwal hari ini (' . count($tanpa_jadwal) . ' murid): ' . s(implode(', ', $tanpa_jadwal)) . '.');
}

echo $OUTPUT->footer();
