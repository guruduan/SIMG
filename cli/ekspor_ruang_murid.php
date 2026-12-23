#!/usr/bin/env php
<?php
// =====================================================
// EKSPOR RUANG MURID ASESMEN -> ruang_murid.json
// =====================================================
// Dipakai halaman siswa-tidak-ujian.php di server CBT
// (kolom Ruang). Data ruang murid adanya di database Debian
// (kartu ujian: tabel local_jurnalmengajar_asesmen +
// local_jurnalmengajar_asesmen_peserta), BUKAN di CBT —
// jadi diekspor dulu dari Debian, lalu file JSON-nya dipasang
// di CBT bersebelahan dengan siswa-tidak-ujian.php.
//
// Pasang: scp ke folder cli/ plugin, lalu php -l di Debian.
// Jalankan di Debian (dari folder mana saja):
//   php /var/www/html/moodle/local/jurnalmengajar/cli/ekspor_ruang_murid.php > ruang_murid.json
//   php /var/www/html/moodle/local/jurnalmengajar/cli/ekspor_ruang_murid.php --list
//   php /var/www/html/moodle/local/jurnalmengajar/cli/ekspor_ruang_murid.php --ujian="ASAS|1795968000" > ruang_murid.json
// Lalu pasang di CBT:
//   scp ruang_murid.json root@cbt:/var/www/html/moodle/ruang_murid.json
//   (halaman CBT membaca file itu; kalau file belum ada, kolom
//   Ruang menampilkan "—" dan halaman tetap jalan normal.)
//
// Isi JSON: {"X-A|Salwa Meisyifa": "Ruang 1", ...} — kunci =
// kelas (cohort) + "|" + nama (lastname saja, sama seperti
// yang dipakai halaman CBT). Satu murid satu ruang: kalau
// murid tercatat di lebih dari satu asesmen, dipakai asesmen
// yang paling awal; murid yang ruangnya berbeda-beda di
// beberapa asesmen dilaporkan sebagai anomali di STDERR.
// Info ringkas (ujian yang diekspor, jumlah murid, anomali)
// ditulis ke STDERR, supaya STDOUT murni JSON dan aman
// di-redirect ke file.

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');

function ekspor_info($teks) {
    fwrite(STDERR, $teks . "\n");
}

// ---------- Pilihan ujian ----------
$ujian_param = null;
$list_saja = false;
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--ujian=') === 0) {
        $ujian_param = substr($arg, strlen('--ujian='));
    } else if ($arg === '--list') {
        $list_saja = true;
    }
}

$ujian_list = array_values($DB->get_records_sql("
    SELECT MIN(id) AS id, namaasesmen, tanggal
      FROM {local_jurnalmengajar_asesmen}
  GROUP BY namaasesmen, tanggal
  ORDER BY tanggal DESC, namaasesmen ASC
"));
if (empty($ujian_list)) {
    ekspor_info('Tidak ada data asesmen di tabel local_jurnalmengajar_asesmen.');
    exit(1);
}
if ($list_saja) {
    foreach ($ujian_list as $u) {
        $jml = $DB->count_records_sql("
            SELECT COUNT(DISTINCT p.userid)
              FROM {local_jurnalmengajar_asesmen_peserta} p
              JOIN {local_jurnalmengajar_asesmen} a ON a.id = p.asesmenid
             WHERE a.namaasesmen = :nama AND a.tanggal = :tanggal
        ", ['nama' => $u->namaasesmen, 'tanggal' => $u->tanggal]);
        ekspor_info($u->namaasesmen . '|' . $u->tanggal . ' — ' .
            date('d-m-Y', (int)$u->tanggal) . ' — ' . $jml . ' murid');
    }
    exit(0);
}

$nama_ujian = '';
$tanggal_mulai = 0;
if ($ujian_param !== null && $ujian_param !== '') {
    $parts = explode('|', $ujian_param, 2);
    $nama_ujian = $parts[0];
    $tanggal_mulai = isset($parts[1]) ? (int)$parts[1] : 0;
} else {
    $first = reset($ujian_list);
    $nama_ujian = $first->namaasesmen;
    $tanggal_mulai = (int)$first->tanggal;
}
if ($nama_ujian === '' || $tanggal_mulai <= 0) {
    ekspor_info('Ujian tidak dikenali. Jalankan dengan --list untuk melihat pilihan, mis. --ujian="ASAS|1795968000".');
    exit(1);
}

// ---------- Ambil ruang per murid ----------
// Dedup per (userid, asesmenid) sama seperti daftar_murid_ruang.php.
$rs = $DB->get_recordset_sql("
    SELECT p.userid, u.lastname AS nama, c.name AS kelas,
           a.id AS asesmenid, a.ruang AS ruang
      FROM (
            SELECT userid, asesmenid, MIN(id) AS minid
              FROM {local_jurnalmengajar_asesmen_peserta}
          GROUP BY userid, asesmenid
           ) d
      JOIN {local_jurnalmengajar_asesmen_peserta} p ON p.id = d.minid
      JOIN {local_jurnalmengajar_asesmen} a ON a.id = p.asesmenid
      JOIN {user} u ON u.id = p.userid
 LEFT JOIN {cohort} c ON c.id = p.kelasid
     WHERE a.namaasesmen = :nama
       AND a.tanggal = :tanggal
  ORDER BY a.id ASC, u.lastname ASC
", ['nama' => $nama_ujian, 'tanggal' => $tanggal_mulai]);

$peta = [];      // "kelas|nama" => ruang (asesmen paling awal menang).
$ruang_murid = []; // userid => [ruang => true] (untuk deteksi anomali).
$tanpa_kelas = 0;
foreach ($rs as $r) {
    $uid = (int)$r->userid;
    $kelas = ($r->kelas === null || $r->kelas === '') ? '' : (string)$r->kelas;
    $nama = (string)$r->nama;
    $ruang = (string)$r->ruang;
    if ($kelas === '') {
        $tanpa_kelas++;
    }
    $ruang_murid[$uid][$ruang] = true;
    $kunci = $kelas . '|' . $nama;
    if (!isset($peta[$kunci])) {
        $peta[$kunci] = $ruang; // Asesmen paling awal (ORDER BY a.id ASC).
    }
}
$rs->close();

ksort($peta, SORT_STRING);
echo json_encode($peta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";

$anomali = [];
foreach ($ruang_murid as $uid => $ruangs) {
    if (count($ruangs) > 1) {
        $anomali[] = $uid;
    }
}
ekspor_info('Ujian: ' . $nama_ujian . ' | ' . $tanggal_mulai . ' (' . date('d-m-Y', $tanggal_mulai) . ')');
ekspor_info('Murid diekspor: ' . count($peta));
if ($tanpa_kelas > 0) {
    ekspor_info('PERHATIAN: ' . $tanpa_kelas . ' baris tanpa kelas (cohort kosong) — kuncinya "|Nama", halaman CBT tidak akan menemukan ruangnya.');
}
if (!empty($anomali)) {
    ekspor_info('PERHATIAN: ' . count($anomali) . ' murid tercatat di lebih dari satu ruang (userid: ' .
        implode(', ', $anomali) . ') — dipakai ruang dari asesmen paling awal; periksa kartu murid itu.');
}
