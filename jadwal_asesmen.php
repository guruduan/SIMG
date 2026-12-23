<?php
// Jadwal Asesmen per Kelas — tampilkan jadwal sesi tiap murid untuk satu
// hari ujian, dan salin jadwal hari itu untuk dikirim ke WA (murid/orangtua).
//
// Membaca data yang SUDAH tersimpan saat Generate Kartu di kartu_ujian.php
// (tabel local_jurnalmengajar_asesmen + local_jurnalmengajar_asesmen_peserta
// + local_jurnalmengajar_asesmen_jadwal), bukan generate ulang — jadi ruang
// dan sesi tiap murid sama persis dengan kartu yang sudah dicetak, termasuk
// pada mode random dan rotasi sesi harian (sesiaktual).
//
// Kolom: No, Nama Murid, Ruang ASAS, Sesi, Waktu ASAS.
//
// Mata pelajaran hari itu (revisi 29 Nov 2026) tampil di bawah judul
// (HTML, PDF, PNG) dan di teks WA — dibaca dari kuis CBT (group override
// per sesi), jadi tanpa hardcode nama mapel di file ini.
//
// Waktu ASAS dihitung dari jam mulai 07:45 (aturan ASAS Ganjil 2026/2027,
// sama dengan setup CBT yang terverifikasi 22 Nov 2026):
//   - Senin–Kamis : 70 menit/sesi (S1 07:45-08:55 … S7 14:45-15:55).
//   - Jumat       : 30 menit/sesi (S1 07:45-08:15 … S7 10:45-11:15).
//   - Hari gelombang (hari terakhir, khusus kelas X): 35 menit/gelombang
//     (G1 07:45-08:20, G2 08:20-08:55, G3 08:55-09:30); label kolomnya
//     tetap "Sesi" (revisi 4 Des 2026, Edho), bukan "Gelombang".
// Hari gelombang dikenali dari data: sesi aktual tertinggi hari itu <= 3
// padahal ujian punya lebih dari 3 sesi. Murid yang tidak punya jadwal
// hari itu (mis. kelas XI/XII di hari terakhir) dicantumkan terpisah.
//
// Aturan akses (pola biodata_murid.php / daftar_murid_kelas.php):
// admin atau wali kelas saja; wali kelas langsung terbuka kelasnya dari
// mapping wali kelas (lib.php jurnalmengajar_get_wali_kelas(), tahun
// ajaran berjalan) dan hanya boleh melihat kelasnya sendiri. Tidak ada
// pilihan "Semua kelas": satu halaman = satu kelas, supaya teks WA-nya
// jelas untuk satu grup kelas.
//
// Dibuat 28 Nov 2026; revisi 28 Nov 2026: teks WA menyapa orang tua/wali
// murid juga, jam di teks WA ditulis "mulai pukul 07:45 sampai 08:55",
// ditambah Ekspor PDF (A4 portrait, header ASAS 3 baris) untuk kelas
// dan hari yang dipilih, dan ditambah Ekspor Gambar (PNG 1080 px, digambar
// di browser lewat canvas — tanpa pustaka gambar di server). Revisi
// 28 Nov 2026: tidak ada dropdown ujian — selalu tampil ujian terakhir;
// nama ujiannya tetap tertulis di bawah judul. Revisi 28 Nov 2026: gambar
// PNG dibuat sama formatnya dengan PDF (logo, judul hitam, kepala tabel
// putih). Revisi 28 Nov 2026: gambar PNG berukuran A4 (1080x1527 px)
// dengan baris selang-seling putih-abu; tinggi baris menyesuaikan jumlah
// murid supaya tetap muat satu halaman A4. Revisi 28 Nov 2026: PDF juga
// dibuat selang-seling putih-abu. Revisi 29 Nov 2026: mata pelajaran hari
// itu ditampilkan (dari kuis CBT). Revisi 29 Nov 2026 (ke-2): mata
// pelajaran dibaca dulu dari jadwal_mapel.json (import PDF jadwal ASAS
// lewat jadwal_pengawas.php) supaya tepat per kelas; kuis CBT hanya
// fallback kalau JSON belum diimport. Revisi 4 Des 2026: label sesi hari
// gelombang tetap "Sesi" (bukan "Gelombang"); durasi 35 menit tidak berubah.
// Pasang ke:
//   /var/www/html/moodle/local/jurnalmengajar/jadwal_asesmen.php

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/jadwal_asesmen.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Jadwal Asesmen per Kelas');
$PAGE->set_heading('Jadwal Asesmen per Kelas');

global $DB, $CFG;

// ---------- Akses: admin atau wali kelas (pola biodata_murid.php) ----------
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
$kelas_filter = optional_param('kelas', 0, PARAM_INT);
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
$kelas_list = [];
$jadwal_rows = [];
$tanpa_jadwal = [];
$nama_kelas = '';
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
    }
}

// Wali kelas (bukan admin): hanya boleh melihat kelasnya sendiri.
if (!$isadmin) {
    $kelas_list = array_values(array_filter($kelas_list, function ($k) use ($kelas_saya) {
        return isset($kelas_saya[(int)$k->id]);
    }));
    if (empty($kelas_list)) {
        echo $OUTPUT->notification('Kelas yang Anda walikan tidak ada dalam ujian ini.', 'notifyproblem');
        echo $OUTPUT->footer();
        exit;
    }
    if ($kelas_filter > 0 && !isset($kelas_saya[$kelas_filter])) {
        $cohort = $DB->get_record('cohort', ['id' => $kelas_filter], 'name', IGNORE_MISSING);
        $namakelas = $cohort ? $cohort->name : ('id ' . $kelas_filter);
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya wali kelas ' . $namakelas . ' dan admin yang boleh membuka jadwal ini.');
    }
}

if (empty($kelas_list)) {
    echo $OUTPUT->notification('Belum ada peserta pada ujian ini.', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}

// Default kelas: kelas yang diwalikan user ini kalau ada — berlaku juga
// untuk admin yang merangkap wali kelas (mis. Edho wali X-C, 28 Nov 2026),
// bukan kelas pertama dalam daftar. Kalau user bukan wali kelas,
// baru dipakai kelas pertama dalam daftar.
if ($kelas_filter === 0) {
    $ids_daftar = [];
    foreach ($kelas_list as $k) {
        $ids_daftar[(int)$k->id] = true;
    }
    $default = 0;
    foreach ($kelas_saya as $cid => $cname) {
        if (isset($ids_daftar[(int)$cid])) {
            $default = (int)$cid;
            break;
        }
    }
    if ($default === 0 && !empty($kelas_list)) {
        $default = (int)$kelas_list[0]->id;
    }
    $kelas_filter = $default;
}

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

// Nama kelas terpilih.
foreach ($kelas_list as $k) {
    if ((int)$k->id === $kelas_filter) {
        $nama_kelas = $k->name;
        break;
    }
}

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

// Murid kelas terpilih pada ujian ini, diurutkan menurut nama;
// satu murid satu baris (dedup per userid).
if (!empty($asesmen_ids)) {
    list($insql, $inparams) = $DB->get_in_or_equal($asesmen_ids, SQL_PARAMS_NAMED);
    $rows = $DB->get_records_sql("
        SELECT p.id, p.userid, p.kelasid, p.asesmenid, u.lastname, c.name AS kelas
          FROM {local_jurnalmengajar_asesmen_peserta} p
          JOIN {user} u ON u.id = p.userid
     LEFT JOIN {cohort} c ON c.id = p.kelasid
         WHERE p.asesmenid $insql
      ORDER BY u.lastname ASC, p.id ASC
    ", $inparams);

    $seen = [];
    foreach ($rows as $row) {
        $uid = (int)$row->userid;
        if (isset($seen[$uid])) {
            continue;
        }
        $seen[$uid] = true;
        if ((int)$row->kelasid !== $kelas_filter) {
            continue;
        }
        if (!$isadmin && !isset($kelas_saya[(int)$row->kelasid])) {
            continue; // Wali kelas hanya boleh melihat kelasnya sendiri.
        }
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
            'ruang' => $asesmen->ruang,
            'sesi' => $s_aktual,
            'label_sesi' => 'Sesi ' . $s_aktual, // Revisi 4 Des 2026 (Edho): kolom tetap "Sesi", bukan "Gelombang", termasuk hari gelombang 10 Des; durasi 35 menit tetap dari $is_gelombang di atas.
            'waktu' => waktu_sesi($s_aktual, $durasi),
            'waktu_wa' => waktu_sesi_wa($s_aktual, $durasi),
        ];
    }
}

// Mata pelajaran hari itu (revisi 29 Nov 2026): dibaca dari kuis CBT
// lewat mapel_hari_asesmen(). Dipakai di bawah ini oleh PDF, teks WA,
// ekspor PNG, dan tampilan HTML. Kosong kalau tidak ada kuis hari itu
// (mis. hari susulan yang tidak di-setup di CBT) — halaman tetap jalan
// seperti sebelumnya, hanya tanpa baris mata pelajaran.
$mapel_hari = (!empty($jadwal_rows) && $nama_kelas !== '' && $hari > 0)
    ? mapel_hari_asesmen($nama_kelas, $hari)
    : [];

// ================= ACTION: EKSPOR PDF =================
// Harus sebelum $OUTPUT->header() di bawah: begitu HTML terkirim, PDF
// tidak bisa lagi dikirim sebagai berkas.
if ($action === 'pdf') {
    if (empty($jadwal_rows)) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification('Tidak ada jadwal untuk diekspor. Pilih ujian, kelas, dan hari terlebih dahulu.', 'notifyproblem');
        echo $OUTPUT->footer();
        exit;
    }

    require_once($CFG->libdir . '/pdflib.php');
    $pdf = new pdf(PDF_PAGE_ORIENTATION, 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor(fullname($USER));
    $pdf->SetTitle('Jadwal ASAS Kelas ' . $nama_kelas . ' - ' . $label_hari);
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
    $colNamaW = 78;
    $colRuangW = 28;
    $colSesiW = 30;
    $colWaktuW = $printableW - $colNoW - $colNamaW - $colRuangW - $colSesiW; // 38 mm

    $rowh = 7; // tinggi baris normal; mengecil otomatis bila satu kelas hampir muat 1 halaman
    $tableHeaderH = 8;
    $headerH = 26;
    if (!empty($mapel_hari)) {
        $headerH = 32; // Baris ke-4 header: mata pelajaran hari itu.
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
    // kanan logo. Baris 1 judul ASAS, baris 2 sekolah + hari, baris 3 kelas.
    $judul_pdf = 'JADWAL ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran;
    $cetak_header = function () use ($pdf, $logo_path, $logoW, $logoH, $judul_pdf, $nama_sekolah, $label_hari, $nama_kelas, $jadwal_rows, $mapel_hari, $topMargin, $leftMargin, $printableW, $headerH) {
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
        // Blok judul 3 baris (18 mm) atau 4 baris kalau ada mata pelajaran.
        $tinggi_blok = empty($mapel_hari) ? 18 : 24;
        $y = $headerTop + ($headerH - $tinggi_blok) / 2;
        $pdf->SetXY($textX, $y);
        $pdf->Cell($textW, 6.5, $judul_pdf, 0, 1, 'C');
        // Baris 2: sekolah + hari.
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY($textX, $y + 6.5);
        $pdf->Cell($textW, 5.5, $nama_sekolah . ' - ' . $label_hari, 0, 1, 'C');
        // Baris 3: kelas | jumlah murid.
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($textX, $y + 12);
        $pdf->Cell($textW, 6, 'Kelas: ' . $nama_kelas . '  |  Jumlah Murid: ' . count($jadwal_rows), 0, 1, 'C');
        // Baris 4: mata pelajaran hari itu (hanya kalau ada).
        if (!empty($mapel_hari)) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->SetXY($textX, $y + 18);
            $pdf->Cell($textW, 6, 'Mata pelajaran: ' . implode(', ', $mapel_hari), 0, 1, 'C');
        }
        $pdf->SetY($headerTop + $headerH + 2);
    };

    $cetak_nomor_halaman = function () use ($pdf, &$pageno) {
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetXY(0, 285);
        $pdf->Cell(0, 5, 'Halaman ' . $pageno, 0, 0, 'C');
    };

    // Satu kelas diusahakan muat 1 halaman: tinggi baris mengecil mengikuti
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

    $pdf->Output('jadwal_asesmen_' . $nama_kelas . '_' . userdate($hari, '%Y%m%d') . '.pdf', 'I');
    exit;
}

// ===== TAMPILAN HTML =====
echo $OUTPUT->header();
echo html_writer::tag('h3', 'Jadwal Asesmen per Kelas');
echo html_writer::tag('p', 'Jadwal sesi tiap murid di kelas untuk satu hari asesmen. Pilih kelas dan hari, lalu salin jadwalnya untuk dikirim ke grup WA atau ekspor ke PDF atau gambar (file PNG).');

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

echo html_writer::label('Kelas: ', 'kelas');
echo html_writer::start_tag('select', ['name' => 'kelas', 'id' => 'kelas']);
foreach ($kelas_list as $k) {
    echo html_writer::tag('option', s($k->name), [
        'value' => (int)$k->id,
        'selected' => ((int)$k->id === $kelas_filter ? 'selected' : null),
    ]);
}
echo html_writer::end_tag('select');
echo ' ';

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
    $teks_wa = "Assalamu'alaikum Bapak/Ibu orang tua/wali murid dan anak-anak " . $nama_kelas . ",\nBerikut jadwal ASAS hari " . $label_hari . ":\n";
    if (!empty($mapel_hari)) {
        $teks_wa .= "Mata pelajaran: " . implode(', ', $mapel_hari) . ".\n";
    }
    $teks_wa .= "\n";
    foreach ($jadwal_rows as $i => $jr) {
        $teks_wa .= ($i + 1) . '. ' . $jr['nama'] . ' — Ruang ' . $jr['ruang'] . ', ' . $jr['label_sesi'] . ' (' . $jr['waktu_wa'] . ")\n";
    }
    if (!empty($tanpa_jadwal)) {
        $teks_wa .= "\nTidak ada jadwal hari ini (" . count($tanpa_jadwal) . " murid): " . implode(', ', $tanpa_jadwal) . "\n";
    }
    $teks_wa .= "\nMohon hadir sesuai jadwal. Terima kasih.";
} else {
    $teks_wa = "Assalamu'alaikum Bapak/Ibu orang tua/wali murid dan anak-anak " . $nama_kelas . ",\nHari " . $label_hari . " tidak ada jadwal ASAS untuk kelas " . $nama_kelas . " (tidak ada ujian untuk kelas ini pada hari itu).\n\nTerima kasih.";
}

// Data untuk ekspor gambar (PNG) di bawah: digambar di browser (canvas),
// jadi tidak butuh pustaka gambar di server.
$gambar_rows = [];
$no_g = 1;
foreach ($jadwal_rows as $jr) {
    $gambar_rows[] = [(string)$no_g, $jr['nama'], $jr['ruang'], $jr['label_sesi'], $jr['waktu']];
    $no_g++;
}
$gambar_data = [
    'judul' => 'JADWAL ASESMEN SUMATIF AKHIR SEMESTER GANJIL T.A ' . $tahun_ajaran,
    'baris2' => $nama_sekolah . ' - ' . $label_hari,
    'baris3' => 'Kelas: ' . $nama_kelas . '  |  Jumlah Murid: ' . count($jadwal_rows),
    'mapel' => !empty($mapel_hari) ? ('Mata pelajaran: ' . implode(', ', $mapel_hari)) : '',
    'kolom' => ['No', 'Nama Murid', 'Ruang ASAS', 'Sesi', 'Waktu ASAS'],
    'rows' => $gambar_rows,
    'catatan' => !empty($tanpa_jadwal) ? ('Tidak ada jadwal hari ini (' . count($tanpa_jadwal) . ' murid): ' . implode(', ', $tanpa_jadwal) . '.') : '',
    'logourl' => get_logo_plugin_url(),
    'namafile' => 'jadwal_asesmen_' . $nama_kelas . '_' . date('Ymd', $hari) . '.png',
];

echo html_writer::tag('h4', 'Jadwal ASAS — Kelas ' . s($nama_kelas));
echo html_writer::tag('p', s($nama_ujian) . ' · ' . s($label_hari) . ' · ' . s($nama_sekolah));
if (!empty($mapel_hari)) {
    echo html_writer::tag('p', 'Mata pelajaran: ' . s(implode(', ', $mapel_hari)), ['style' => 'font-weight:bold;']);
}
echo ' <button type="button" id="tombol-salin-jadwal" class="btn btn-primary mb-3">📋 Salin Jadwal (' . count($jadwal_rows) . ' murid)</button>';
echo ' <span id="status-salin-jadwal" style="margin-left:8px;"></span>';
echo ' <button type="button" id="tombol-gambar-jadwal" class="btn btn-secondary mb-3"' . (empty($jadwal_rows) ? ' disabled' : '') . '>🖼️ Ekspor Gambar (PNG)</button>';
echo '<textarea id="teks-jadwal" readonly style="position:absolute;left:-9999px;top:0;width:1px;height:1px;">' . s($teks_wa) . '</textarea>';
echo '<script>document.getElementById("tombol-salin-jadwal").addEventListener("click", function() { var area = document.getElementById("teks-jadwal"); var status = document.getElementById("status-salin-jadwal"); var teks = area.value; function ok() { status.textContent = "Tersalin. Tempel di grup WA."; } function gagal() { status.textContent = "Gagal menyalin otomatis. Tampilkan dan salin manual."; area.style.position = "static"; area.style.left = "auto"; area.style.width = "100%"; area.style.height = "220px"; } if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(teks).then(ok, function() { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } }); } else { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } } });</script>';
echo '<script>var DATA_GAMBAR_JADWAL = ' . json_encode($gambar_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '; document.getElementById("tombol-gambar-jadwal").addEventListener("click", function() { var d = DATA_GAMBAR_JADWAL; if (d.logourl) { var logoImg = new Image(); logoImg.onload = function() { gambar_jadwal(d, logoImg); }; logoImg.onerror = function() { gambar_jadwal(d, null); }; logoImg.src = d.logourl; } else { gambar_jadwal(d, null); } }); function gambar_jadwal(d, logoImg) { var W = 1080, pad = 40, inner = W - pad * 2; var colW = [60, 400, 140, 170, 230]; var headH = 50; var canvas = document.createElement("canvas"); var ctx = canvas.getContext("2d"); var logoW = 0, logoH = 0; if (logoImg) { logoH = 90; logoW = Math.round(logoH * logoImg.width / logoImg.height); if (logoW > 160) { logoW = 160; logoH = Math.round(logoW * logoImg.height / logoImg.width); } } var textX = logoW > 0 ? pad + logoW + 16 : pad; var textW = W - pad - textX; var titleSize = 34; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; while (titleSize > 22 && ctx.measureText(d.judul).width > textW) { titleSize -= 2; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; } var titleH = titleSize + 14, line2H = 32, line3H = 32, line4H = d.mapel ? 32 : 0; var yTop = pad; var tableTop = yTop + titleH + line2H + line3H + line4H + 16; var noteLines = []; if (d.catatan) { ctx.font = "20px Arial, sans-serif"; var words = d.catatan.split(" "); var line = ""; for (var i = 0; i < words.length; i++) { var test = line ? line + " " + words[i] : words[i]; if (ctx.measureText(test).width > inner && line) { noteLines.push(line); line = words[i]; } else { line = test; } } if (line) { noteLines.push(line); } } var H_A4 = 1527; var noteH = noteLines.length ? 16 + noteLines.length * 28 : 0; var availRows = H_A4 - tableTop - headH - noteH - pad; var rowH = Math.floor(availRows / d.rows.length); if (rowH > 56) { rowH = 56; } if (rowH < 26) { rowH = 26; } var fontRow = rowH >= 44 ? 22 : (rowH >= 36 ? 20 : 18); var tableH = headH + d.rows.length * rowH; var H = Math.max(H_A4, tableTop + tableH + noteH + pad); canvas.width = W; canvas.height = H; ctx.fillStyle = "#ffffff"; ctx.fillRect(0, 0, W, H); ctx.fillStyle = "#000000"; ctx.textAlign = "center"; ctx.textBaseline = "middle"; if (logoImg) { ctx.drawImage(logoImg, pad, yTop + (titleH + line2H + line3H + line4H - logoH) / 2, logoW, logoH); } var y = yTop + titleH / 2; ctx.font = "bold " + titleSize + "px Arial, sans-serif"; ctx.fillText(d.judul, textX + textW / 2, y); y += titleH / 2 + line2H / 2; ctx.font = "24px Arial, sans-serif"; ctx.fillText(d.baris2, textX + textW / 2, y); y += line2H / 2 + line3H / 2; ctx.font = "bold 24px Arial, sans-serif"; ctx.fillText(d.baris3, textX + textW / 2, y); if (d.mapel) { y += line3H / 2 + line4H / 2; ctx.font = "24px Arial, sans-serif"; ctx.fillText(d.mapel, textX + textW / 2, y); } var x = pad, ty = tableTop; ctx.font = "bold 22px Arial, sans-serif"; var cx = pad; for (var c = 0; c < 5; c++) { var align = "center"; var tx = cx + colW[c] / 2; ctx.textAlign = align; ctx.fillText(d.kolom[c], tx, ty + headH / 2); cx += colW[c]; } ty += headH; for (var r = 0; r < d.rows.length; r++) { if (r % 2 === 1) { ctx.fillStyle = "#f2f2f2"; ctx.fillRect(pad, ty, inner, rowH); } ctx.font = fontRow + "px Arial, sans-serif"; ctx.fillStyle = "#000000"; cx = pad; for (var c2 = 0; c2 < 5; c2++) { var teks = d.rows[r][c2]; if (c2 === 1) { var maxw = colW[c2] - 24; while (teks.length > 1 && ctx.measureText(teks).width > maxw) { teks = teks.slice(0, -1); } if (teks.length < d.rows[r][c2].length) { teks = teks.slice(0, -1) + "…"; } ctx.textAlign = "left"; ctx.fillText(teks, cx + 12, ty + rowH / 2); } else { ctx.textAlign = "center"; ctx.fillText(teks, cx + colW[c2] / 2, ty + rowH / 2); } cx += colW[c2]; } ctx.strokeStyle = "#bfbfbf"; ctx.lineWidth = 1; ctx.strokeRect(pad + 0.5, ty + 0.5, inner - 1, rowH - 1); ty += rowH; } ctx.strokeStyle = "#bfbfbf"; ctx.lineWidth = 1; ctx.strokeRect(pad + 0.5, tableTop + 0.5, inner - 1, headH - 1); var vx = pad; for (var c3 = 0; c3 < 4; c3++) { vx += colW[c3]; ctx.beginPath(); ctx.moveTo(vx + 0.5, tableTop); ctx.lineTo(vx + 0.5, ty); ctx.stroke(); } if (noteLines.length) { ctx.font = "20px Arial, sans-serif"; ctx.fillStyle = "#333333"; ctx.textAlign = "left"; var ny = ty + 16 + 14; for (var n = 0; n < noteLines.length; n++) { ctx.fillText(noteLines[n], pad, ny); ny += 28; } } canvas.toBlob(function(blob) { if (!blob) { return; } var a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = d.namafile; document.body.appendChild(a); a.click(); setTimeout(function() { URL.revokeObjectURL(a.href); a.remove(); }, 1000); }, "image/png"); }</script>';

if (!empty($jadwal_rows)) {
    echo html_writer::start_tag('table', ['class' => 'table table-bordered table-striped', 'style' => 'max-width:760px;']);
    echo html_writer::start_tag('tr');
    echo html_writer::tag('th', 'No', ['style' => 'width:50px; text-align:center;']);
    echo html_writer::tag('th', 'Nama Murid');
    echo html_writer::tag('th', 'Ruang ASAS', ['style' => 'width:110px; text-align:center;']);
    echo html_writer::tag('th', 'Sesi', ['style' => 'width:120px; text-align:center;']);
    echo html_writer::tag('th', 'Waktu ASAS', ['style' => 'width:130px; text-align:center;']);
    echo html_writer::end_tag('tr');
    $no = 1;
    foreach ($jadwal_rows as $jr) {
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', (string)$no, ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['nama']));
        echo html_writer::tag('td', s($jr['ruang']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['label_sesi']), ['style' => 'text-align:center;']);
        echo html_writer::tag('td', s($jr['waktu']), ['style' => 'text-align:center;']);
        echo html_writer::end_tag('tr');
        $no++;
    }
    echo html_writer::end_tag('table');
} else {
    echo $OUTPUT->notification('Tidak ada jadwal ASAS untuk kelas ' . s($nama_kelas) . ' pada ' . s($label_hari) . '.', 'notifyproblem');
}

if (!empty($tanpa_jadwal)) {
    echo html_writer::tag('p', 'Tidak ada jadwal hari ini (' . count($tanpa_jadwal) . ' murid): ' . s(implode(', ', $tanpa_jadwal)) . '.');
}

echo $OUTPUT->footer();
