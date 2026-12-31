<?php
// Biodata Murid — local/jurnalmengajar
// Kelas X-C (36 murid), Tahun Ajaran 2026/2027.
// Murid login Moodle lalu isi sendiri; wali kelas lihat rekap + ekspor CSV.
// TIDAK perlu upgrade plugin: tabel mdl_local_jurnalmengajar_biodata
// dibuat sekali lewat SQL (buat-tabel-biodata.sql, database moodle2).
// File ini hanya memakai $DB ke tabel itu.
//
// Cara pakai:
//   Murid : buka /local/jurnalmengajar/biodata_murid.php  -> isi form sendiri
//   Wali  : buka /local/jurnalmengajar/biodata_murid.php?mode=rekap&cohortid=ID
//           (cohortid = id cohort kelas itu; kalau dikosongkan, dipakai
//           kelas pertama yang walinya adalah user yang login)
//   Ekspor: ...?mode=rekap&cohortid=ID&export=csv
//
// Aturan akses:
//   - Form isi: semua user login, hanya datanya sendiri (userid = $USER->id).
//   - Rekap/lihat/ekspor: hanya admin atau wali kelas dari cohort itu
//     (dari config wali_kelas_mapping, tahun berjalan, fallback format lama).
//     Guru lain TIDAK bisa membuka rekap kelas orang lain, karena isinya
//     NIK dan No KK.
// Nama murid ditampilkan pakai lastname saja, JANGAN fullname()
// (fullname() memicu debugging warning karena query hanya ambil
// firstname/lastname — terbukti 24 Nov 2026 di mapping_kristen.php).
// Nama Ibu Kandung sengaja TIDAK ditanyakan: tidak ada di 29 kolom target
// dan tidak ada kolomnya di tabel, jadi kalau ditanya datanya akan hilang.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $DB, $USER, $PAGE, $OUTPUT, $CFG;

$context = context_system::instance();
$PAGE->set_context($context);

// ---------- Daftar pilihan (teks untuk murid, kode yang disimpan) ----------
// Kode sesuai Formulir Peserta Didik Dapodik 2025. Cek ulang di Dapodik
// sekolah sebelum entri massal bila ada perubahan referensi.
$opsi_jenis_tinggal = [
    1 => 'Bersama orang tua',
    2 => 'Wali',
    3 => 'Kos',
    4 => 'Asrama',
    5 => 'Panti Asuhan',
    9 => 'Lainnya',
];
$opsi_transportasi = [
    1 => 'Jalan kaki',
    2 => 'Kendaraan pribadi',
    3 => 'Kendaraan Umum / Angkot',
    4 => 'Jemputan sekolah',
    5 => 'Kereta api',
    6 => 'Ojek',
    7 => 'Andong / Bendi / Sado / Dokar / Delman / Becak',
    8 => 'Perahu penyeberangan / Rakit / Getek',
    99 => 'Lainnya',
];
$opsi_jenjang = [
    1 => 'Tidak sekolah',
    2 => 'Putus SD',
    3 => 'SD Sederajat',
    4 => 'SMP Sederajat',
    5 => 'SMA Sederajat',
    6 => 'D1',
    7 => 'D2',
    8 => 'D3',
    9 => 'D4 / S1',
    10 => 'S2',
    11 => 'S3',
];
$opsi_pekerjaan = [
    1 => 'Tidak bekerja',
    2 => 'Nelayan',
    3 => 'Petani',
    4 => 'Peternak',
    5 => 'PNS / TNI / POLRI',
    6 => 'Karyawan Swasta',
    7 => 'Pedagang Kecil',
    8 => 'Pedagang Besar',
    9 => 'Wiraswasta',
    10 => 'Wirausaha',
    11 => 'Buruh',
    12 => 'Pensiunan',
    13 => 'Sudah Meninggal',
    99 => 'Lainnya',
];
$opsi_penghasilan = [
    1 => '< Rp 500.000',
    2 => 'Rp 500.000 - Rp 999.999',
    3 => 'Rp 1.000.000 - Rp 1.999.999',
    4 => 'Rp 2.000.000 - Rp 4.999.999',
    5 => 'Rp 5.000.000 - Rp 20.000.000',
    6 => '> Rp 20.000.000',
    7 => 'Tidak Berpenghasilan',
];

// ---------- Tahun ajaran berjalan + mapping wali kelas (pola murid_kelas.php) ----------
$tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
    $tahunajaran_berjalan = $tahunajaran_config;
} else {
    $bulan_ini = (int)date('n');
    $tahun_mulai = ($bulan_ini >= 7) ? (int)date('Y') : (int)date('Y') - 1;
    $tahunajaran_berjalan = $tahun_mulai . '/' . ($tahun_mulai + 1);
}
// Mapping wali kelas: config 'wali_kelas_mapping' di local/jurnalmengajar,
// format BARU per tahun ajaran {"2026/2027": {cohortid: userid}} dengan
// fallback format LAMA {cohortid: userid} — persis seperti di lib.php.
// Dipakai fungsi lib.php jurnalmengajar_get_wali_kelas() /
// jurnalmengajar_get_kelas_wali() supaya tidak ada dua versi logika;
// blok di bawah ini hanya cadangan kalau lib.php di server belum punya
// fungsi itu.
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
$nama_user = function($userid) use ($DB) {
    $u = $DB->get_record('user', ['id' => $userid], 'firstname,lastname');
    if (!$u) {
        return '-';
    }
    return !empty($u->lastname) ? trim($u->lastname) : trim($u->firstname);
};

// Kelas-kelas yang user ini walinya (untuk default rekap).
// Sengaja di-loop per cohort lewat $cari_walikelas (yang di dalamnya
// memakai lib.php jurnalmengajar_get_wali_kelas()), bukan lewat
// jurnalmengajar_get_kelas_wali() yang hanya mengembalikan satu kelas.
$kelas_saya = [];
foreach ($DB->get_records('cohort', null, 'name ASC', 'id,name') as $c) {
    if ($cari_walikelas((int)$c->id) === (int)$USER->id) {
        $kelas_saya[(int)$c->id] = $c->name;
    }
}
// Apakah user ini murid (anggota cohort)? Guru/admin biasanya bukan,
// jadi form isi di bawah akan memberi peringatan untuk mereka.
$is_murid_cohort = $DB->record_exists('cohort_members', ['userid' => $USER->id]);

$mode = optional_param('mode', '', PARAM_ALPHA);
$cohortid = optional_param('cohortid', 0, PARAM_INT);
$isadmin = is_siteadmin();

// ---------- MODE REKAP / LIHAT / EKSPOR (wali kelas + admin saja) ----------
if ($mode === 'rekap' || $mode === 'lihat') {
    if (!$cohortid) {
        if (!empty($kelas_saya)) {
            $cohortid = (int)array_key_first($kelas_saya);
        } else {
            // Admin tanpa kelas: pakai X-C bila ada.
            $cohortid = (int)$DB->get_field('cohort', 'id', ['name' => 'X-C']);
        }
    }
    $cohort = $DB->get_record('cohort', ['id' => $cohortid], '*', MUST_EXIST);
    $id_wali = $cari_walikelas($cohortid);
    if (!$isadmin && $id_wali !== (int)$USER->id) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya wali kelas ' . $cohort->name . ' (' . s($nama_user($id_wali)) . ') dan admin yang boleh membuka rekap biodata ini.');
    }

    // Daftar murid kelas itu + status isi (LEFT JOIN biodata).
    $murid = $DB->get_records_sql(
        "SELECT u.id, u.lastname, u.firstname, u.email AS email_moodle,
                b.id AS biodata_id, b.nisn, b.nomor_telepon_seluler, b.timemodified
           FROM {cohort_members} cm
           JOIN {user} u ON u.id = cm.userid
      LEFT JOIN {local_jurnalmengajar_biodata} b ON b.userid = u.id
          WHERE cm.cohortid = ?
       ORDER BY u.lastname ASC",
        [$cohortid]
    );

    // ----- Ekspor: XLSX (utama, kolom A-AC = 29 kolom) + CSV (cadangan) -----
    // Pola XLSX sama seperti rekap_kehadiran_export.php di plugin ini:
    // PhpSpreadsheet dari Moodle core ($CFG->libdir/phpspreadsheet).
    $export = optional_param('export', '', PARAM_ALPHA);
    if ($export === 'xlsx' || $export === 'csv' || $export === 'xlsxkode' || $export === 'xlsxall' || $export === 'csvall') {
        $kode_saja = ($export === 'xlsxkode'); // 29 Nov 2026: ekspor kode saja untuk entri Dapodik.
        $semua_data = ($export === 'xlsxall' || $export === 'csvall'); // 2 Des 2026: ekspor semua data, admin saja.
        if ($semua_data && !$isadmin) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'Hanya admin yang boleh mengekspor semua data.');
        }
        require_sesskey();
        $kolom = ['no','peserta_didik_id','nama','nisn','no_kk','reg_akta_lahir','alamat_jalan','rt','rw','nama_dusun','kode_wilayah','kode_pos','lintang_dan_bujur','jenis_tinggal_id','alat_transportasi_id','nomor_telepon_rumah','nomor_telepon_seluler','email','nama_ayah','nik_ayah','tahun_lahir_ayah','jenjang_pendidikan_ayah','pekerjaan_id_ayah','penghasilan_id_ayah','nik_ibu','tahun_lahir_ibu','jenjang_pendidikan_ibu','pekerjaan_id_ibu','penghasilan_id_ibu','tempat_lahir','tanggal_lahir','jenis_kelamin','agama','anak_ke','nama_ibu','nama_wali','pekerjaan_wali','alamat_wali','sekolah_asal','diterima_kelas','tanggal_diterima'];
        // $kolom ada 29 = kolom A sampai AC di Excel. Jangan tambah/hapus
        // tanpa mengubah template-data-murid-XC.xlsx juga.
        if ($semua_data) {
            // Ekspor semua data: tambah kolom kelas sesudah nomor, jadi 30
            // kolom A–AD. Kolom ini yang membuat urutan kelas lalu nama
            // terlihat di hasil ekspor.
            array_splice($kolom, 1, 0, ['kelas']);
        }
        // Kolom kode (29 Nov 2026): ekspor "kode — label", mis. jenis_tinggal
        // jadi "1 — Bersama orang tua", bukan hanya "1". Label diambil dari
        // array $opsi_* yang sama dengan yang dipakai form, supaya isi
        // ekspor selalu cocok dengan pilihan murid. Berlaku untuk XLSX dan
        // CSV (keduanya memakai $rows yang sama).
        $label_kode = [
            'jenis_tinggal_id' => $opsi_jenis_tinggal,
            'alat_transportasi_id' => $opsi_transportasi,
            'jenjang_pendidikan_ayah' => $opsi_jenjang,
            'jenjang_pendidikan_ibu' => $opsi_jenjang,
            'pekerjaan_id_ayah' => $opsi_pekerjaan,
            'pekerjaan_id_ibu' => $opsi_pekerjaan,
            'penghasilan_id_ayah' => $opsi_penghasilan,
            'penghasilan_id_ibu' => $opsi_penghasilan,
        ];
        $rows = [];
        $no = 1;
        if ($semua_data) {
            // Semua baris biodata yang sudah isi, urut kelas lalu nama.
            // Kelas diambil dari cohort yang namanya pola kelas (X-A s.d.
            // XII-G) — grup seperti KRISTEN bukan kelas dan tidak boleh
            // jadi isi kolom kelas. Murid di dua kelas sekaligus pakai
            // nama kelas yang pertama (MIN). Kolom pertama b.id unik,
            // sesuai aturan get_records_sql.
            $semua = $DB->get_records_sql(
                "SELECT b.*, u.lastname, u.firstname,
                        (SELECT MIN(c2.name) FROM {cohort_members} cm2 JOIN {cohort} c2 ON c2.id = cm2.cohortid
                          WHERE cm2.userid = b.userid AND c2.name REGEXP '^(X|XI|XII)-[A-Z]$') AS kelas
                   FROM {local_jurnalmengajar_biodata} b
                   JOIN {user} u ON u.id = b.userid
               ORDER BY kelas ASC, u.lastname ASC"
            );
            foreach ($semua as $m) {
                $row = [$no++, $m->kelas !== null && $m->kelas !== '' ? $m->kelas : '-'];
                foreach (array_slice($kolom, 2) as $k) {
                    if ($k === 'nama') {
                        $row[] = !empty($m->nama) ? $m->nama : (!empty($m->lastname) ? $m->lastname : $m->firstname);
                    } elseif (!$kode_saja && isset($label_kode[$k]) && isset($m->$k) && (string)$m->$k !== '' && isset($label_kode[$k][(int)$m->$k])) {
                        $row[] = (string)$m->$k . ' — ' . $label_kode[$k][(int)$m->$k];
                    } else {
                        $row[] = isset($m->$k) ? (string)$m->$k : '';
                    }
                }
                $rows[] = $row;
            }
        } else {
            foreach ($murid as $m) {
                $b = $m->biodata_id ? $DB->get_record('local_jurnalmengajar_biodata', ['userid' => $m->id]) : false;
                $row = [$no++];
                foreach (array_slice($kolom, 1) as $k) {
                    if ($k === 'nama') {
                        $row[] = $b ? $b->nama : (!empty($m->lastname) ? $m->lastname : $m->firstname);
                    } elseif (!$kode_saja && isset($label_kode[$k]) && $b && isset($b->$k) && (string)$b->$k !== '' && isset($label_kode[$k][(int)$b->$k])) {
                        $row[] = (string)$b->$k . ' — ' . $label_kode[$k][(int)$b->$k];
                    } else {
                        $row[] = $b && isset($b->$k) ? (string)$b->$k : '';
                    }
                }
                $rows[] = $row;
            }
        }
        if ($semua_data) {
            $namafile = 'biodata-semua-' . date('Ymd');
        } else {
            $namafile = 'biodata-' . preg_replace('/[^A-Za-z0-9_-]/', '', $cohort->name) . '-' . date('Ymd');
        }
        if ($kode_saja) {
            $namafile .= '-kode';
        }
        if ($export === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $namafile . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $kolom, ';');
            foreach ($rows as $r) {
                fputcsv($out, $r, ';');
            }
            fclose($out);
            exit;
        }
        // XLSX.
        $autoload = $CFG->libdir . '/phpspreadsheet/vendor/autoload.php';
        if (!file_exists($autoload)) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'PhpSpreadsheet tidak ditemukan di server ini, pakai ekspor CSV.');
        }
        require_once($autoload);
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($semua_data ? 'Biodata Semua' : 'Biodata ' . $cohort->name);
        // Header baris 1: A1:AC1.
        $colletter = function($idx) {
            // 0 -> A, 25 -> Z, 26 -> AA, 27 -> AB, 28 -> AC.
            $s = '';
            $idx++;
            while ($idx > 0) {
                $mod = ($idx - 1) % 26;
                $s = chr(65 + $mod) . $s;
                $idx = (int)(($idx - $mod - 1) / 26);
            }
            return $s;
        };
        foreach ($kolom as $i => $h) {
            $cell = $colletter($i) . '1';
            $sheet->setCellValue($cell, $h);
            $sheet->getStyle($cell)->getFont()->setBold(true);
            $sheet->getStyle($cell)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('D9E2F3');
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }
        // Kolom yang harus tetap teks (angka depan 0 / 16 digit jangan hilang).
        $kolom_teks = ['nisn','no_kk','nik_ayah','nik_ibu','nomor_telepon_rumah','nomor_telepon_seluler','kode_pos','kode_wilayah','reg_akta_lahir','peserta_didik_id'];
        $lebar = ['no'=>5,'peserta_didik_id'=>16,'nama'=>24,'nisn'=>12,'no_kk'=>18,'reg_akta_lahir'=>18,'alamat_jalan'=>28,'rt'=>6,'rw'=>6,'nama_dusun'=>16,'kode_wilayah'=>13,'kode_pos'=>9,'lintang_dan_bujur'=>20,'jenis_tinggal_id'=>24,'alat_transportasi_id'=>50,'nomor_telepon_rumah'=>16,'nomor_telepon_seluler'=>16,'email'=>24,'nama_ayah'=>22,'nik_ayah'=>18,'tahun_lahir_ayah'=>11,'jenjang_pendidikan_ayah'=>18,'pekerjaan_id_ayah'=>24,'penghasilan_id_ayah'=>34,'nik_ibu'=>18,'tahun_lahir_ibu'=>11,'jenjang_pendidikan_ibu'=>18,'pekerjaan_id_ibu'=>24,'penghasilan_id_ibu'=>34,'tempat_lahir'=>18,'tanggal_lahir'=>14,'jenis_kelamin'=>14,'agama'=>14,'anak_ke'=>9,'nama_ibu'=>22,'nama_wali'=>22,'pekerjaan_wali'=>22,'alamat_wali'=>28,'sekolah_asal'=>26,'diterima_kelas'=>14,'tanggal_diterima'=>16];
        if ($kode_saja) {
            // Kolom kode isinya hanya angka (1-2 digit), jadi tidak perlu lebar.
            $lebar['jenis_tinggal_id'] = 8; $lebar['alat_transportasi_id'] = 8;
            $lebar['jenjang_pendidikan_ayah'] = 8; $lebar['jenjang_pendidikan_ibu'] = 8;
            $lebar['pekerjaan_id_ayah'] = 8; $lebar['pekerjaan_id_ibu'] = 8;
            $lebar['penghasilan_id_ayah'] = 8; $lebar['penghasilan_id_ibu'] = 8;
        }
        if ($semua_data) {
            $lebar['kelas'] = 8;
        }
        foreach ($kolom as $i => $h) {
            $sheet->getColumnDimension($colletter($i))->setWidth($lebar[$h] ?? 14);
            if (in_array($h, $kolom_teks, true)) {
                $sheet->getStyle($colletter($i) . '2:' . $colletter($i) . (count($rows) + 1))->getNumberFormat()->setFormatCode('@');
            }
        }
        $baris = 2;
        foreach ($rows as $r) {
            foreach ($r as $i => $v) {
                $cell = $colletter($i) . $baris;
                if (in_array($kolom[$i], $kolom_teks, true)) {
                    $sheet->setCellValueExplicit($cell, (string)$v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $v === '' ? null : $v);
                }
            }
            $baris++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $colletter(count($kolom) - 1) . max(1, count($rows) + 1));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $namafile . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    // ----- Wali edit peserta_didik_id + kode_wilayah satu murid -----
    if ($mode === 'lihat') {
        $lihatid = required_param('userid', PARAM_INT);
        // Wali kelas hanya boleh melihat murid anggota cohort-nya sendiri
        // (audit 23 Des 2026); admin bebas.
        if (!$isadmin && !$DB->record_exists('cohort_members', ['cohortid' => $cohortid, 'userid' => $lihatid])) {
            throw new moodle_exception('generalexceptionmessage', 'error', '', 'Murid itu bukan anggota kelas ' . s($cohort->name) . ', biodatanya tidak boleh dibuka dari sini.');
        }
        $rec = $DB->get_record('local_jurnalmengajar_biodata', ['userid' => $lihatid]);
        $muriduser = $DB->get_record('user', ['id' => $lihatid], '*', MUST_EXIST);
        // BUG yang diperbaiki 27 Nov 2026: dulu pakai PARAM_ALPHA untuk
        // nilai "1" — PARAM_ALPHA hanya mengizinkan huruf, angka "1"
        // dibuang jadi "" sehingga simpan operator TIDAK PERNAH jalan.
        // Sekarang pakai PARAM_INT.
        if (optional_param('simpan_operator', 0, PARAM_INT) && confirm_sesskey()) {
            if (!$rec) {
                $rec = new stdClass();
                $rec->userid = $lihatid;
                $rec->nama = !empty($muriduser->lastname) ? $muriduser->lastname : $muriduser->firstname;
                $rec->timecreated = time();
                $rec->timemodified = time();
                $rec->modifiedby = $USER->id; // Siapa yang menyimpan (29 Nov 2026).
                $rec->id = $DB->insert_record('local_jurnalmengajar_biodata', $rec);
            }
            $rec->peserta_didik_id = trim(optional_param('peserta_didik_id', '', PARAM_TEXT));
            $rec->kode_wilayah = trim(optional_param('kode_wilayah', '', PARAM_TEXT));
            $rec->timemodified = time();
            $rec->modifiedby = $USER->id; // Siapa yang menyimpan (29 Nov 2026).
            $DB->update_record('local_jurnalmengajar_biodata', $rec);
            redirect(new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'lihat', 'cohortid' => $cohortid, 'userid' => $lihatid]), 'Disimpan.', 1);
        }
        $PAGE->set_url(new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'lihat', 'cohortid' => $cohortid, 'userid' => $lihatid]));
        $PAGE->set_pagelayout('standard');
        $PAGE->set_title('Biodata ' . $nama_user($lihatid));
        $PAGE->set_heading('Biodata Murid');
        echo $OUTPUT->header();
        echo $OUTPUT->heading('Biodata: ' . s($nama_user($lihatid)) . ' — Kelas ' . s($cohort->name), 3);
        if (!$rec) {
            echo html_writer::div('Murid ini belum mengisi biodata.', 'alert alert-warning');
        } else {
            $label = [
                'nama' => 'Nama', 'nisn' => 'NISN', 'no_kk' => 'No KK',
                'reg_akta_lahir' => 'No Reg Akta Lahir', 'alamat_jalan' => 'Alamat Jalan',
                'rt' => 'RT', 'rw' => 'RW', 'nama_dusun' => 'Nama Dusun',
                'kode_wilayah' => 'Kode Wilayah', 'kode_pos' => 'Kode Pos',
                'lintang_dan_bujur' => 'Lintang dan Bujur',
                'jenis_tinggal_id' => 'Jenis Tinggal', 'alat_transportasi_id' => 'Alat Transportasi',
                'nomor_telepon_rumah' => 'No Telepon Rumah', 'nomor_telepon_seluler' => 'No HP',
                'email' => 'Email', 'nama_ayah' => 'Nama Ayah', 'nik_ayah' => 'NIK Ayah',
                'tahun_lahir_ayah' => 'Tahun Lahir Ayah', 'jenjang_pendidikan_ayah' => 'Pendidikan Ayah',
                'pekerjaan_id_ayah' => 'Pekerjaan Ayah', 'penghasilan_id_ayah' => 'Penghasilan Ayah',
                'nik_ibu' => 'NIK Ibu', 'tahun_lahir_ibu' => 'Tahun Lahir Ibu',
                'jenjang_pendidikan_ibu' => 'Pendidikan Ibu', 'pekerjaan_id_ibu' => 'Pekerjaan Ibu',
                'penghasilan_id_ibu' => 'Penghasilan Ibu',
                'tempat_lahir' => 'Tempat Lahir', 'tanggal_lahir' => 'Tanggal Lahir',
                'jenis_kelamin' => 'Jenis Kelamin', 'agama' => 'Agama', 'anak_ke' => 'Anak Ke',
                'nama_ibu' => 'Nama Ibu Kandung', 'nama_wali' => 'Nama Wali',
                'pekerjaan_wali' => 'Pekerjaan Wali', 'alamat_wali' => 'Alamat Wali',
                'sekolah_asal' => 'Sekolah Asal', 'diterima_kelas' => 'Diterima di Kelas',
                'tanggal_diterima' => 'Tanggal Diterima',
                'nik_murid' => 'NIK Murid', 'kewarganegaraan' => 'Kewarganegaraan',
                'jumlah_saudara' => 'Jumlah Saudara Kandung', 'prestasi' => 'Prestasi',
                'nomor_ijazah' => 'Nomor Ijazah', 'nomor_skhun' => 'Nomor SKHUN',
                'telepon_orangtua' => 'Nomor Telepon Orang Tua',
                'alamat_orangtua' => 'Alamat Orang Tua',
                'saudara_tiri' => 'Jumlah Saudara Tiri',
                'saudara_angkat' => 'Jumlah Saudara Angkat',
                'status_yatim' => 'Anak Yatim / Yatim Piatu',
                'bahasa_rumah' => 'Bahasa Sehari-hari di Rumah',
                'tinggal_dengan' => 'Tinggal Dengan',
                'jarak_rumah_sekolah' => 'Jarak Tempat Tinggal ke Sekolah',
                'golongan_darah' => 'Golongan Darah',
                'penyakit_pernah' => 'Penyakit yang Pernah Diderita',
                'kelainan_jasmani' => 'Kelainan Jasmani',
                'tinggi_badan' => 'Tinggi Badan (cm)',
                'berat_badan' => 'Berat Badan (kg)',
                'tanggal_sttb_asal' => 'Tanggal STTB Sekolah Asal',
                'nomor_sttb_asal' => 'Nomor STTB Sekolah Asal',
                'lama_belajar_asal' => 'Lama Belajar di Sekolah Asal',
                'pindahan_dari' => 'Pindahan dari Sekolah',
                'alasan_pindah' => 'Alasan Pindah',
                'diterima_tingkat' => 'Diterima di Tingkat',
                'diterima_kelompok' => 'Diterima di Kelompok',
                'diterima_jurusan' => 'Diterima di Jurusan',
                'tempat_lahir_ayah' => 'Tempat Lahir Ayah',
                'tanggal_lahir_ayah' => 'Tanggal Lahir Ayah',
                'agama_ayah' => 'Agama Ayah',
                'kewarganegaraan_ayah' => 'Kewarganegaraan Ayah',
                'alamat_ayah' => 'Alamat Rumah Ayah',
                'telepon_ayah' => 'Nomor Telepon Ayah',
                'status_hidup_ayah' => 'Ayah Masih Hidup / Meninggal Tahun',
                'tempat_lahir_ibu' => 'Tempat Lahir Ibu',
                'tanggal_lahir_ibu' => 'Tanggal Lahir Ibu',
                'agama_ibu' => 'Agama Ibu',
                'kewarganegaraan_ibu' => 'Kewarganegaraan Ibu',
                'alamat_ibu' => 'Alamat Rumah Ibu',
                'telepon_ibu' => 'Nomor Telepon Ibu',
                'status_hidup_ibu' => 'Ibu Masih Hidup / Meninggal Tahun',
                'tempat_lahir_wali' => 'Tempat Lahir Wali',
                'tanggal_lahir_wali' => 'Tanggal Lahir Wali',
                'agama_wali' => 'Agama Wali',
                'kewarganegaraan_wali' => 'Kewarganegaraan Wali',
                'pendidikan_wali' => 'Pendidikan Wali',
                'penghasilan_wali' => 'Penghasilan Wali per Bulan',
                'telepon_wali' => 'Nomor Telepon Wali',
                'kegemaran_kesenian' => 'Kegemaran Kesenian',
                'kegemaran_olahraga' => 'Kegemaran Olahraga',
                'kegemaran_organisasi' => 'Kegemaran Kemasyarakatan / Organisasi',
                'kegemaran_lain' => 'Kegemaran Lain-lain',
                'beasiswa' => 'Menerima Beasiswa',
                'tamat_belajar' => 'Akhir Pendidikan / Tamat Belajar',
                'nomor_sttb' => 'Nomor STTB',
                'prestasi_kelas_x' => 'Prestasi Kelas X',
                'prestasi_kelas_xi' => 'Prestasi Kelas XI',
                'prestasi_kelas_xii' => 'Prestasi Kelas XII',
                'ekstra_x_ganjil' => 'Ekstrakurikuler Kelas X Semester Ganjil',
                'ekstra_x_genap' => 'Ekstrakurikuler Kelas X Semester Genap',
                'ekstra_xi_ganjil' => 'Ekstrakurikuler Kelas XI Semester Ganjil',
                'ekstra_xi_genap' => 'Ekstrakurikuler Kelas XI Semester Genap',
                'ekstra_xii_ganjil' => 'Ekstrakurikuler Kelas XII Semester Ganjil',
                'ekstra_xii_genap' => 'Ekstrakurikuler Kelas XII Semester Genap',
            ];
            $t = new html_table();
            $t->attributes['class'] = 'table table-bordered table-striped';
            $t->head = ['Kolom', 'Isi'];
            foreach ($label as $k => $l) {
                $v = isset($rec->$k) ? (string)$rec->$k : '';
                if ($k === 'jenis_tinggal_id' && isset($opsi_jenis_tinggal[(int)$v])) {
                    $v .= ' — ' . $opsi_jenis_tinggal[(int)$v];
                }
                if ($k === 'alat_transportasi_id' && isset($opsi_transportasi[(int)$v])) {
                    $v .= ' — ' . $opsi_transportasi[(int)$v];
                }
                if (($k === 'jenjang_pendidikan_ayah' || $k === 'jenjang_pendidikan_ibu') && isset($opsi_jenjang[(int)$v])) {
                    $v .= ' — ' . $opsi_jenjang[(int)$v];
                }
                if (($k === 'pekerjaan_id_ayah' || $k === 'pekerjaan_id_ibu') && isset($opsi_pekerjaan[(int)$v])) {
                    $v .= ' — ' . $opsi_pekerjaan[(int)$v];
                }
                if (($k === 'penghasilan_id_ayah' || $k === 'penghasilan_id_ibu') && isset($opsi_penghasilan[(int)$v])) {
                    $v .= ' — ' . $opsi_penghasilan[(int)$v];
                }
                $t->data[] = [s($l), s($v === '' ? '-' : $v)];
            }
            echo html_writer::table($t);
        }
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'lihat', 'cohortid' => $cohortid, 'userid' => $lihatid])]);
        echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
        echo '<input type="hidden" name="simpan_operator" value="1">';
        echo '<div class="card mb-3"><div class="card-header"><strong>Diisi wali kelas / operator</strong> (murid tidak ditanya dua kolom ini)</div><div class="card-body">';
        echo '<div class="mb-2"><label class="form-label">peserta_didik_id</label><input class="form-control" type="text" name="peserta_didik_id" value="' . s($rec ? (string)$rec->peserta_didik_id : '') . '"></div>';
        echo '<div class="mb-2"><label class="form-label">kode_wilayah</label><input class="form-control" type="text" name="kode_wilayah" value="' . s($rec ? (string)$rec->kode_wilayah : '') . '"></div>';
        echo '<button class="btn btn-primary" type="submit">Simpan Dua Kolom Ini</button>';
        echo '</div></div></form>';
        echo html_writer::link(new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid]), '← Kembali ke Rekap', ['class' => 'btn btn-secondary']);
        // ----- Keterangan simpan terakhir di footer (29 Nov 2026) -----
        // Waktu dari timemodified, penyimpan dari kolom modifiedby yang
        // diisi di kedua jalur simpan (murid + operator). Data lama yang
        // modifiedby-nya masih kosong tampil sebagai "tidak tercatat".
        // userdate() memakai zona waktu akun yang melihat (WITA untuk Edho).
        if ($rec) {
            // Tanggal Indonesia (29 Nov 2026): nama hari/bulan ditulis manual
            // supaya tidak ikut bahasa Moodle (yang Inggris, mis. "Friday").
            // userdate() tetap dipakai untuk zona waktu akun yang melihat (WITA).
            $hari_id = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            $bulan_id = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
            $waktu_simpan = $hari_id[(int)userdate($rec->timemodified, '%w')] . ', ' . userdate($rec->timemodified, '%d') . ' ' . $bulan_id[(int)userdate($rec->timemodified, '%m')] . ' ' . userdate($rec->timemodified, '%Y %H:%M');
            if (!empty($rec->modifiedby)) {
                $nama_penyimpan = $nama_user($rec->modifiedby);
                if ((int)$rec->modifiedby === (int)$lihatid) {
                    $peran_penyimpan = 'murid yang bersangkutan';
                } elseif ((int)$rec->modifiedby === (int)$id_wali) {
                    $peran_penyimpan = 'wali kelas';
                } elseif (is_siteadmin($rec->modifiedby)) {
                    $peran_penyimpan = 'admin';
                } else {
                    $peran_penyimpan = 'operator';
                }
                $ket_simpan = 'Terakhir disimpan: <strong>' . s($waktu_simpan) . '</strong> oleh <strong>' . s($nama_penyimpan) . '</strong> (' . s($peran_penyimpan) . ').';
            } else {
                $ket_simpan = 'Terakhir disimpan: <strong>' . s($waktu_simpan) . '</strong> oleh penyimpan yang tidak tercatat (data disimpan sebelum pelacakan ini ditambahkan).';
            }
            echo html_writer::tag('p', $ket_simpan, ['class' => 'text-muted small mt-3']);
        }
        echo $OUTPUT->footer();
        exit;
    }

    // ----- Tampilan rekap -----
    $PAGE->set_url(new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid]));
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title('Rekap Biodata ' . $cohort->name);
    $PAGE->set_heading('Rekap Biodata Murid');
    echo $OUTPUT->header();
    echo $OUTPUT->heading('Rekap Biodata — Kelas ' . s($cohort->name) . ' (' . s($tahunajaran_berjalan) . ')', 3);
    echo html_writer::tag('p', 'Wali Kelas: <strong>' . s($nama_user($id_wali)) . '</strong> &nbsp;|&nbsp; Jumlah murid: <strong>' . count($murid) . '</strong>', ['class' => 'alert alert-info']);
    $sudah = 0;
    foreach ($murid as $m) {
        if (!empty($m->biodata_id)) {
            $sudah++;
        }
    }
    echo html_writer::tag('p', 'Sudah isi: <strong>' . $sudah . '</strong> &nbsp;|&nbsp; Belum isi: <strong>' . (count($murid) - $sudah) . '</strong>', ['class' => 'alert alert-secondary']);
    // Pilih kelas (hanya kelas yang walinya user ini, atau semua kalau admin).
    if ($isadmin || count($kelas_saya) > 1) {
        echo html_writer::start_tag('form', ['method' => 'get', 'action' => new moodle_url('/local/jurnalmengajar/biodata_murid.php'), 'class' => 'mb-3']);
        echo '<input type="hidden" name="mode" value="rekap">';
        $pilihan = $isadmin ? $DB->get_records_menu('cohort', null, 'name ASC', 'id, name') : $kelas_saya;
        echo html_writer::select($pilihan, 'cohortid', $cohortid, false, ['class' => 'form-control d-inline-block w-auto', 'onchange' => 'this.form.submit()']);
        echo html_writer::end_tag('form');
    }
    $exporturl = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid, 'export' => 'xlsx', 'sesskey' => sesskey()]);
    echo html_writer::link($exporturl, '⬇ Ekspor XLSX (kolom A–AC, 29 kolom)', ['class' => 'btn btn-success mb-3']);
    $exportkode = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid, 'export' => 'xlsxkode', 'sesskey' => sesskey()]);
    echo ' ' . html_writer::link($exportkode, 'Ekspor XLSX (kode saja)', ['class' => 'btn btn-outline-success mb-3']);
    $exportcsv = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid, 'export' => 'csv', 'sesskey' => sesskey()]);
    echo ' ' . html_writer::link($exportcsv, 'Ekspor CSV', ['class' => 'btn btn-outline-success mb-3']);
    if ($isadmin) {
        // Ekspor semua data (2 Des 2026): semua baris biodata yang sudah
        // isi, urut kelas lalu nama. Hanya admin yang melihat tombol ini.
        $exportall = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid, 'export' => 'xlsxall', 'sesskey' => sesskey()]);
        echo ' ' . html_writer::link($exportall, '⬇ Ekspor Semua Data (Admin)', ['class' => 'btn btn-warning mb-3']);
        $exportallcsv = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap', 'cohortid' => $cohortid, 'export' => 'csvall', 'sesskey' => sesskey()]);
        echo ' ' . html_writer::link($exportallcsv, 'Ekspor Semua Data (CSV)', ['class' => 'btn btn-outline-warning mb-3']);
    }
    // ----- Tombol salin daftar belum isi (28 Nov 2026) -----
    // Daftar nama diambil dari $murid yang sama dengan tabel di bawah
    // (sudah urut nama, hanya yang biodata_id-nya kosong).
    // Teks WA dibangun di server supaya yang tersalin selalu sesuai
    // jumlah terbaru, bukan dari isi tabel yang tampil di layar.
    $belum_nama = [];
    foreach ($murid as $m) {
        if (empty($m->biodata_id)) {
            $belum_nama[] = !empty($m->lastname) ? $m->lastname : $m->firstname;
        }
    }
    $jumlah_belum = count($belum_nama);
    $teks_wa_belum = "Assalamu'alaikum anak-anak " . $cohort->name . ",\n\nMohon segera mengisi biodata di link yang diberikan. Siapkan KK, Akta Kelahiran, dan KTP Ayah/Ibu dulu sebelum isi.\n\nYang belum mengisi (" . $jumlah_belum . " murid):\n";
    foreach ($belum_nama as $i => $nm) {
        $teks_wa_belum .= ($i + 1) . ". " . $nm . "\n";
    }
    $teks_wa_belum .= "\nIsi di sini:\n" . $CFG->wwwroot . "/local/jurnalmengajar/biodata_murid.php\nLogin menggunakan username dan password di kartu peserta ulangan/ASAS yg dibagikan.\n\nTerima kasih.";
    echo ' <button type="button" id="tombol-salin-belum-isi" class="btn btn-primary mb-3"' . ($jumlah_belum === 0 ? ' disabled' : '') . '>📋 Salin Daftar Belum Isi (' . $jumlah_belum . ' murid)</button>';
    echo ' <span id="status-salin-belum-isi" class="ms-2"></span>';
    echo '<textarea id="teks-belum-isi" readonly style="position:absolute;left:-9999px;top:0;width:1px;height:1px;">' . s($teks_wa_belum) . '</textarea>';
    echo '<script>document.getElementById("tombol-salin-belum-isi").addEventListener("click", function() { var area = document.getElementById("teks-belum-isi"); var status = document.getElementById("status-salin-belum-isi"); var teks = area.value; function ok() { status.textContent = "Tersalin. Tempel di grup WA."; } function gagal() { status.textContent = "Gagal menyalin otomatis. Tampilkan dan salin manual."; area.style.position = "static"; area.style.left = "auto"; area.style.width = "100%"; area.style.height = "220px"; } if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(teks).then(ok, function() { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } }); } else { area.focus(); area.select(); try { document.execCommand("copy") ? ok() : gagal(); } catch (e) { gagal(); } } });</script>';
    $t = new html_table();
    $t->attributes['class'] = 'table table-bordered table-striped table-hover';
    $t->head = ['No', 'Nama Murid', 'NISN', 'No HP', 'Status', ''];
    $no = 1;
    foreach ($murid as $m) {
        $nama = !empty($m->lastname) ? $m->lastname : $m->firstname;
        $status = !empty($m->biodata_id)
            ? '<span class="badge bg-success">Sudah isi</span>'
            : '<span class="badge bg-warning text-dark">Belum isi</span>';
        $lihat = html_writer::link(
            new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'lihat', 'cohortid' => $cohortid, 'userid' => $m->id]),
            'Lihat', ['class' => 'btn btn-sm btn-primary']
        );
        $t->data[] = [$no++, s($nama), s($m->nisn ?: '-'), s($m->nomor_telepon_seluler ?: '-'), $status, $lihat];
    }
    echo html_writer::start_div('table-responsive');
    echo html_writer::table($t);
    echo html_writer::end_div();
    echo html_writer::tag('p', 'Bagikan ke murid cukup link ini: <code>' . s(new moodle_url('/local/jurnalmengajar/biodata_murid.php')) . '</code> — murid login lalu isi datanya sendiri.', ['class' => 'alert alert-light']);
    echo $OUTPUT->footer();
    exit;
}

// ---------- MODE FORM MURID (default) ----------
// Kelas murid ini (untuk judul saja).
$kelas_murid = $DB->get_records_sql(
    "SELECT c.name FROM {cohort_members} cm JOIN {cohort} c ON c.id = cm.cohortid WHERE cm.userid = ? ORDER BY c.name ASC",
    [$USER->id]
);
$nama_kelas = '';
foreach ($kelas_murid as $k) {
    $nama_kelas = $k->name;
    break;
}

$rec = $DB->get_record('local_jurnalmengajar_biodata', ['userid' => $USER->id]);
$errors = [];
$saved = optional_param('saved', 0, PARAM_INT);

// BUG UTAMA, diperbaiki 27 Nov 2026: dulu baris ini pakai
// optional_param('simpan', '', PARAM_ALPHA) untuk nilai "1".
// PARAM_ALPHA hanya mengizinkan huruf a-z, jadi angka "1" dibuang
// menjadi "" dan kondisi !== '' TIDAK PERNAH benar — tombol Simpan
// Biodata ditekan berkali-kali pun blok simpan tidak pernah jalan,
// tidak ada pesan sukses, tidak ada pesan error, tabel tetap 0 baris.
// Itulah yang terjadi pada murid yang mengaku sudah mengisi.
// Sekarang pakai PARAM_INT.
if (optional_param('simpan', 0, PARAM_INT)) {
    // PERBAIKAN 27 Nov 2026: dulu kalau sesskey habis (halaman dibuka
    // terlalu lama sambil menyiapkan data), simpan diam-diam gagal tanpa
    // pesan apa pun — murid mengira sudah tersimpan padahal tabel tetap 0.
    // Sekarang kegagalan sesskey ditampilkan sebagai error, dan isian
    // yang sudah diketik tetap tampil di form (tidak hilang).
    $sesskey_ok = confirm_sesskey();
    if (!$sesskey_ok) {
        $errors[] = 'Sesi login sudah habis (halaman dibuka terlalu lama). Data belum tersimpan. Muat ulang halaman ini, lalu isi dan simpan lagi — sebaiknya siapkan dulu semua data dari KK sebelum membuka form.';
    }
    $in = new stdClass();
    $in->nama = trim(optional_param('nama', '', PARAM_TEXT));
    $in->nisn = preg_replace('/\D/', '', optional_param('nisn', '', PARAM_TEXT));
    $in->no_kk = preg_replace('/\D/', '', optional_param('no_kk', '', PARAM_TEXT));
    $in->reg_akta_lahir = trim(optional_param('reg_akta_lahir', '', PARAM_TEXT));
    $in->alamat_jalan = trim(optional_param('alamat_jalan', '', PARAM_TEXT));
    $in->rt = preg_replace('/\D/', '', optional_param('rt', '', PARAM_TEXT));
    $in->rw = preg_replace('/\D/', '', optional_param('rw', '', PARAM_TEXT));
    $in->nama_dusun = trim(optional_param('nama_dusun', '', PARAM_TEXT));
    $in->kode_pos = preg_replace('/\D/', '', optional_param('kode_pos', '', PARAM_TEXT));
    $in->lintang_dan_bujur = trim(optional_param('lintang_dan_bujur', '', PARAM_TEXT));
    $in->jenis_tinggal_id = optional_param('jenis_tinggal_id', 0, PARAM_INT);
    $in->alat_transportasi_id = optional_param('alat_transportasi_id', 0, PARAM_INT);
    $in->nomor_telepon_rumah = preg_replace('/[\s\-]/', '', optional_param('nomor_telepon_rumah', '', PARAM_TEXT));
    $in->nomor_telepon_seluler = preg_replace('/[\s\-]/', '', optional_param('nomor_telepon_seluler', '', PARAM_TEXT));
    $in->email = trim(optional_param('email', '', PARAM_TEXT));
    $in->nama_ayah = trim(optional_param('nama_ayah', '', PARAM_TEXT));
    $in->nik_ayah = preg_replace('/\D/', '', optional_param('nik_ayah', '', PARAM_TEXT));
    $in->tahun_lahir_ayah = optional_param('tahun_lahir_ayah', 0, PARAM_INT);
    $in->jenjang_pendidikan_ayah = optional_param('jenjang_pendidikan_ayah', 0, PARAM_INT);
    $in->pekerjaan_id_ayah = optional_param('pekerjaan_id_ayah', 0, PARAM_INT);
    $in->penghasilan_id_ayah = optional_param('penghasilan_id_ayah', 0, PARAM_INT);
    $in->nik_ibu = preg_replace('/\D/', '', optional_param('nik_ibu', '', PARAM_TEXT));
    $in->tahun_lahir_ibu = optional_param('tahun_lahir_ibu', 0, PARAM_INT);
    $in->jenjang_pendidikan_ibu = optional_param('jenjang_pendidikan_ibu', 0, PARAM_INT);
    $in->pekerjaan_id_ibu = optional_param('pekerjaan_id_ibu', 0, PARAM_INT);
    $in->penghasilan_id_ibu = optional_param('penghasilan_id_ibu', 0, PARAM_INT);
    // Tambahan identitas rapor (23 Des 2026).
    $in->tempat_lahir = trim(optional_param('tempat_lahir', '', PARAM_TEXT));
    $in->tanggal_lahir = trim(optional_param('tanggal_lahir', '', PARAM_TEXT));
    $in->jenis_kelamin = trim(optional_param('jenis_kelamin', '', PARAM_TEXT));
    $in->agama = trim(optional_param('agama', '', PARAM_TEXT));
    $in->anak_ke = optional_param('anak_ke', 0, PARAM_INT);
    $in->nama_ibu = trim(optional_param('nama_ibu', '', PARAM_TEXT));
    $in->nama_wali = trim(optional_param('nama_wali', '', PARAM_TEXT));
    $in->pekerjaan_wali = trim(optional_param('pekerjaan_wali', '', PARAM_TEXT));
    $in->alamat_wali = trim(optional_param('alamat_wali', '', PARAM_TEXT));
    $in->sekolah_asal = trim(optional_param('sekolah_asal', '', PARAM_TEXT));
    $in->diterima_kelas = trim(optional_param('diterima_kelas', '', PARAM_TEXT));
    $in->tanggal_diterima = trim(optional_param('tanggal_diterima', '', PARAM_TEXT));
    // Tambahan Buku Induk (31 Des 2026).
    $in->nik_murid = preg_replace('/\D/', '', optional_param('nik_murid', '', PARAM_TEXT));
    $in->kewarganegaraan = trim(optional_param('kewarganegaraan', '', PARAM_TEXT));
    $in->jumlah_saudara = optional_param('jumlah_saudara', -1, PARAM_INT);
    $in->prestasi = trim(optional_param('prestasi', '', PARAM_TEXT));
    $in->nomor_ijazah = trim(optional_param('nomor_ijazah', '', PARAM_TEXT));
    $in->nomor_skhun = trim(optional_param('nomor_skhun', '', PARAM_TEXT));
    $in->telepon_orangtua = preg_replace('/[\s\-]/', '', optional_param('telepon_orangtua', '', PARAM_TEXT));
    $in->alamat_orangtua = trim(optional_param('alamat_orangtua', '', PARAM_TEXT));
    // Tambahan lembar Buku Induk resmi A-K (31 Des 2026). Kosong untuk
    // murid sekarang; terisi mulai SPMB murid baru. Semua opsional.
    $in->saudara_tiri = optional_param('saudara_tiri', -1, PARAM_INT);
    $in->saudara_angkat = optional_param('saudara_angkat', -1, PARAM_INT);
    $in->status_yatim = trim(optional_param('status_yatim', '', PARAM_TEXT));
    $in->bahasa_rumah = trim(optional_param('bahasa_rumah', '', PARAM_TEXT));
    $in->tinggal_dengan = trim(optional_param('tinggal_dengan', '', PARAM_TEXT));
    $in->jarak_rumah_sekolah = trim(optional_param('jarak_rumah_sekolah', '', PARAM_TEXT));
    $in->golongan_darah = trim(optional_param('golongan_darah', '', PARAM_TEXT));
    $in->penyakit_pernah = trim(optional_param('penyakit_pernah', '', PARAM_TEXT));
    $in->kelainan_jasmani = trim(optional_param('kelainan_jasmani', '', PARAM_TEXT));
    $in->tinggi_badan = optional_param('tinggi_badan', -1, PARAM_INT);
    $in->berat_badan = optional_param('berat_badan', -1, PARAM_INT);
    $in->tanggal_sttb_asal = trim(optional_param('tanggal_sttb_asal', '', PARAM_TEXT));
    $in->nomor_sttb_asal = trim(optional_param('nomor_sttb_asal', '', PARAM_TEXT));
    $in->lama_belajar_asal = trim(optional_param('lama_belajar_asal', '', PARAM_TEXT));
    $in->pindahan_dari = trim(optional_param('pindahan_dari', '', PARAM_TEXT));
    $in->alasan_pindah = trim(optional_param('alasan_pindah', '', PARAM_TEXT));
    $in->diterima_tingkat = trim(optional_param('diterima_tingkat', '', PARAM_TEXT));
    $in->diterima_kelompok = trim(optional_param('diterima_kelompok', '', PARAM_TEXT));
    $in->diterima_jurusan = trim(optional_param('diterima_jurusan', '', PARAM_TEXT));
    $in->tempat_lahir_ayah = trim(optional_param('tempat_lahir_ayah', '', PARAM_TEXT));
    $in->tanggal_lahir_ayah = trim(optional_param('tanggal_lahir_ayah', '', PARAM_TEXT));
    $in->agama_ayah = trim(optional_param('agama_ayah', '', PARAM_TEXT));
    $in->kewarganegaraan_ayah = trim(optional_param('kewarganegaraan_ayah', '', PARAM_TEXT));
    $in->alamat_ayah = trim(optional_param('alamat_ayah', '', PARAM_TEXT));
    $in->telepon_ayah = preg_replace('/[\s\-]/', '', optional_param('telepon_ayah', '', PARAM_TEXT));
    $in->status_hidup_ayah = trim(optional_param('status_hidup_ayah', '', PARAM_TEXT));
    $in->tempat_lahir_ibu = trim(optional_param('tempat_lahir_ibu', '', PARAM_TEXT));
    $in->tanggal_lahir_ibu = trim(optional_param('tanggal_lahir_ibu', '', PARAM_TEXT));
    $in->agama_ibu = trim(optional_param('agama_ibu', '', PARAM_TEXT));
    $in->kewarganegaraan_ibu = trim(optional_param('kewarganegaraan_ibu', '', PARAM_TEXT));
    $in->alamat_ibu = trim(optional_param('alamat_ibu', '', PARAM_TEXT));
    $in->telepon_ibu = preg_replace('/[\s\-]/', '', optional_param('telepon_ibu', '', PARAM_TEXT));
    $in->status_hidup_ibu = trim(optional_param('status_hidup_ibu', '', PARAM_TEXT));
    $in->tempat_lahir_wali = trim(optional_param('tempat_lahir_wali', '', PARAM_TEXT));
    $in->tanggal_lahir_wali = trim(optional_param('tanggal_lahir_wali', '', PARAM_TEXT));
    $in->agama_wali = trim(optional_param('agama_wali', '', PARAM_TEXT));
    $in->kewarganegaraan_wali = trim(optional_param('kewarganegaraan_wali', '', PARAM_TEXT));
    $in->pendidikan_wali = trim(optional_param('pendidikan_wali', '', PARAM_TEXT));
    $in->penghasilan_wali = trim(optional_param('penghasilan_wali', '', PARAM_TEXT));
    $in->telepon_wali = preg_replace('/[\s\-]/', '', optional_param('telepon_wali', '', PARAM_TEXT));
    $in->kegemaran_kesenian = trim(optional_param('kegemaran_kesenian', '', PARAM_TEXT));
    $in->kegemaran_olahraga = trim(optional_param('kegemaran_olahraga', '', PARAM_TEXT));
    $in->kegemaran_organisasi = trim(optional_param('kegemaran_organisasi', '', PARAM_TEXT));
    $in->kegemaran_lain = trim(optional_param('kegemaran_lain', '', PARAM_TEXT));
    $in->beasiswa = trim(optional_param('beasiswa', '', PARAM_TEXT));
    $in->tamat_belajar = trim(optional_param('tamat_belajar', '', PARAM_TEXT));
    $in->nomor_sttb = trim(optional_param('nomor_sttb', '', PARAM_TEXT));
    $in->prestasi_kelas_x = trim(optional_param('prestasi_kelas_x', '', PARAM_TEXT));
    $in->prestasi_kelas_xi = trim(optional_param('prestasi_kelas_xi', '', PARAM_TEXT));
    $in->prestasi_kelas_xii = trim(optional_param('prestasi_kelas_xii', '', PARAM_TEXT));
    $in->ekstra_x_ganjil = trim(optional_param('ekstra_x_ganjil', '', PARAM_TEXT));
    $in->ekstra_x_genap = trim(optional_param('ekstra_x_genap', '', PARAM_TEXT));
    $in->ekstra_xi_ganjil = trim(optional_param('ekstra_xi_ganjil', '', PARAM_TEXT));
    $in->ekstra_xi_genap = trim(optional_param('ekstra_xi_genap', '', PARAM_TEXT));
    $in->ekstra_xii_ganjil = trim(optional_param('ekstra_xii_ganjil', '', PARAM_TEXT));
    $in->ekstra_xii_genap = trim(optional_param('ekstra_xii_genap', '', PARAM_TEXT));
    // peserta_didik_id & kode_wilayah TIDAK diambil dari form murid.

    // Validasi.
    if ($in->nama === '') {
        $errors[] = 'Nama wajib diisi sesuai KK / Akta.';
    }
    if ($in->nisn !== '' && !preg_match('/^\d{10}$/', $in->nisn)) {
        $errors[] = 'NISN harus 10 angka.';
    }
    if ($in->no_kk !== '' && !preg_match('/^\d{16}$/', $in->no_kk)) {
        $errors[] = 'No KK harus 16 angka.';
    }
    if ($in->nik_ayah !== '' && !preg_match('/^\d{16}$/', $in->nik_ayah)) {
        $errors[] = 'NIK Ayah harus 16 angka.';
    }
    if ($in->nik_ibu !== '' && !preg_match('/^\d{16}$/', $in->nik_ibu)) {
        $errors[] = 'NIK Ibu harus 16 angka.';
    }
    if ($in->nik_murid !== '' && !preg_match('/^\d{16}$/', $in->nik_murid)) {
        $errors[] = 'NIK Murid harus 16 angka.';
    }
    if (!in_array($in->kewarganegaraan, ['', 'Indonesia', 'Asing'], true)) {
        $in->kewarganegaraan = '';
    }
    if ($in->jumlah_saudara < -1 || $in->jumlah_saudara > 30) {
        $errors[] = 'Jumlah Saudara Kandung harus angka 0 sampai 30.';
    }
    if ($in->telepon_orangtua !== '' && !preg_match('/^08\d{8,11}$/', $in->telepon_orangtua)) {
        $errors[] = 'Nomor Telepon Orang Tua harus diawali 08, contoh 081234567890.';
    }
    foreach (['saudara_tiri' => 'Jumlah Saudara Tiri', 'saudara_angkat' => 'Jumlah Saudara Angkat'] as $k => $l) {
        if ($in->$k < -1 || $in->$k > 30) {
            $errors[] = $l . ' harus angka 0 sampai 30.';
        }
    }
    if ($in->tinggi_badan < -1 || $in->tinggi_badan > 250) {
        $errors[] = 'Tinggi Badan harus angka cm, contoh 163.';
    }
    if ($in->berat_badan < -1 || $in->berat_badan > 300) {
        $errors[] = 'Berat Badan harus angka kg, contoh 52.';
    }
    if (!in_array($in->status_yatim, ['', 'Tidak', 'Yatim', 'Piatu', 'Yatim Piatu'], true)) {
        $in->status_yatim = '';
    }
    if (!in_array($in->golongan_darah, ['', 'A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
        $in->golongan_darah = '';
    }
    foreach (['telepon_ayah' => 'Nomor Telepon Ayah', 'telepon_ibu' => 'Nomor Telepon Ibu', 'telepon_wali' => 'Nomor Telepon Wali'] as $k => $l) {
        if ($in->$k !== '' && !preg_match('/^08\d{8,11}$/', $in->$k)) {
            $errors[] = $l . ' harus diawali 08, contoh 081234567890.';
        }
    }
    if ($in->kode_pos !== '' && !preg_match('/^\d{5}$/', $in->kode_pos)) {
        $errors[] = 'Kode Pos harus 5 angka.';
    }
    if ($in->lintang_dan_bujur !== '' && !preg_match('/^-?\d+\.\d+\s*,\s*-?\d+\.\d+$/', $in->lintang_dan_bujur)) {
        $errors[] = 'Lintang dan Bujur formatnya: -2.987654, 115.123456 (lintang dulu, lalu bujur, pakai titik).';
    }
    if ($in->nomor_telepon_seluler !== '' && !preg_match('/^08\d{8,11}$/', $in->nomor_telepon_seluler)) {
        $errors[] = 'No HP harus diawali 08, contoh 081234567890.';
    }
    foreach (['tanggal_lahir' => 'Tanggal Lahir', 'tanggal_diterima' => 'Tanggal Diterima',
            'tanggal_sttb_asal' => 'Tanggal STTB Sekolah Asal',
            'tanggal_lahir_ayah' => 'Tanggal Lahir Ayah', 'tanggal_lahir_ibu' => 'Tanggal Lahir Ibu',
            'tanggal_lahir_wali' => 'Tanggal Lahir Wali'] as $k => $l) {
        if ($in->$k !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $in->$k)) {
            $errors[] = $l . ' formatnya tanggal, contoh 2010-05-17.';
        }
    }
    if (!in_array($in->jenis_kelamin, ['', 'Laki-laki', 'Perempuan'], true)) {
        $in->jenis_kelamin = '';
    }
    if (!in_array($in->agama, ['', 'Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Lainnya'], true)) {
        $in->agama = '';
    }
    if ($in->email !== '' && !validate_email($in->email)) {
        $errors[] = 'Email tidak valid.';
    }
    foreach (['tahun_lahir_ayah' => 'Tahun Lahir Ayah', 'tahun_lahir_ibu' => 'Tahun Lahir Ibu'] as $k => $l) {
        if (!empty($in->$k) && ($in->$k < 1940 || $in->$k > 2010)) {
            $errors[] = $l . ' harus 4 angka, contoh 1985.';
        }
    }
    if (!empty($in->pekerjaan_id_ayah) && $in->pekerjaan_id_ayah == 13) {
        $in->penghasilan_id_ayah = 0; // Ayah sudah meninggal: penghasilan dikosongkan.
    }
    if (!empty($in->pekerjaan_id_ibu) && $in->pekerjaan_id_ibu == 13) {
        $in->penghasilan_id_ibu = 0;
    }

    if (empty($errors) && $sesskey_ok) {
        if ($in->jumlah_saudara < 0) {
            $in->jumlah_saudara = null; // Kosong di form = belum diisi.
        }
        foreach (['saudara_tiri', 'saudara_angkat', 'tinggi_badan', 'berat_badan'] as $k) {
            if ($in->$k < 0) {
                $in->$k = null; // Kosong di form = belum diisi.
            }
        }
        $in->userid = $USER->id;
        $in->timemodified = time();
        // Siapa yang menyimpan (29 Nov 2026): dicatat untuk footer mode lihat.
        $in->modifiedby = $USER->id;
        if ($rec) {
            $in->id = $rec->id;
            $in->peserta_didik_id = $rec->peserta_didik_id; // Jangan timpa isian operator.
            $in->kode_wilayah = $rec->kode_wilayah;
            $in->timecreated = $rec->timecreated;
            $DB->update_record('local_jurnalmengajar_biodata', $in);
        } else {
            $in->peserta_didik_id = null;
            $in->kode_wilayah = null;
            $in->timecreated = time();
            $DB->insert_record('local_jurnalmengajar_biodata', $in);
        }
        redirect(new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['saved' => 1]), 'Biodata tersimpan.', 1);
    }
    // Kalau ada error, tampilkan lagi form dengan isian tadi.
    $rec = $in;
}

if (!$rec) {
    $rec = new stdClass();
    $rec->nama = !empty($USER->lastname) ? $USER->lastname : $USER->firstname;
    // Email sengaja DIKOSONGKAN (27 Nov 2026, permintaan Edho):
    // dulu terisi otomatis dari email akun Moodle ($USER->email).
    // Sekarang murid harus mengetik sendiri email aktifnya.
    // Kalau murid sudah pernah simpan, email tersimpannya tetap tampil
    // saat dia membuka lagi untuk edit — yang kosong hanya untuk
    // murid yang baru pertama kali isi.
    $rec->email = '';
}

$val = function($k) use ($rec) {
    return isset($rec->$k) ? s((string)$rec->$k) : '';
};
$sel = function($opsi, $k) use ($rec) {
    $cur = isset($rec->$k) ? (int)$rec->$k : 0;
    $html = '<option value="">— Pilih —</option>';
    foreach ($opsi as $kode => $label) {
        $html .= '<option value="' . $kode . '"' . ($cur === (int)$kode ? ' selected' : '') . '>' . s($label) . '</option>';
    }
    return $html;
};
$field = function($label, $name, $type = 'text', $help = '', $required = false, $extra = '') use ($val) {
    $html = '<div class="mb-3"><label class="form-label"><strong>' . s($label) . '</strong>' . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>';
    $html .= '<input class="form-control" type="' . $type . '" name="' . $name . '" value="' . $val($name) . '" ' . ($required ? 'required' : '') . ' ' . $extra . '>';
    if ($help !== '') {
        $html .= '<div class="form-text">' . s($help) . '</div>';
    }
    return $html . '</div>';
};
$section = function($judul) {
    return '<div class="card mb-3"><div class="card-header bg-primary text-white"><strong>' . s($judul) . '</strong></div><div class="card-body">';
};
$endsection = '</div></div>';

$PAGE->set_url(new moodle_url('/local/jurnalmengajar/biodata_murid.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Biodata Murid');
$PAGE->set_heading('Biodata Murid');
echo $OUTPUT->header();
echo $OUTPUT->heading('Biodata Murid' . ($nama_kelas !== '' ? ' — Kelas ' . s($nama_kelas) : ''), 3);
echo html_writer::tag('p', 'Isi sesuai KK, Akta Kelahiran, dan KTP Ayah/Ibu. Data ini hanya dilihat wali kelas dan admin, bukan murid lain. Kalau ayah/ibu sudah meninggal, Pekerjaan pilih "Sudah Meninggal" dan Penghasilan dikosongkan.', ['class' => 'alert alert-info']);
if (!$is_murid_cohort) {
    // Kamu di screenshot membuka sebagai Guru Noor Ridhwan — itu sebabnya
    // Nama Lengkap terisi namamu. Form ini untuk murid; kalau guru/admin
    // menekan Simpan di sini, datanya tercatat atas nama akun guru itu
    // dan TIDAK muncul di rekap kelas mana pun.
    echo html_writer::div('Kamu login sebagai guru/admin, bukan sebagai murid (akunmu tidak terdaftar di cohort murid mana pun). Form ini untuk murid — jangan tekan Simpan di sini untuk mengisi data murid. Untuk melihat dan mengekspor data murid, pakai tombol "Buka Rekap Wali Kelas" di bawah.', 'alert alert-warning');
}
if ($saved) {
    echo html_writer::div('Biodata tersimpan. Terima kasih — kamu masih bisa mengubahnya lagi di halaman ini kalau ada yang salah ketik.', 'alert alert-success');
}
if (!empty($errors)) {
    echo html_writer::div('<strong>Periksa lagi:</strong><br>• ' . implode('<br>• ', array_map('s', $errors)), 'alert alert-danger');
}
if ($isadmin || !empty($kelas_saya)) {
    $rekapurl = new moodle_url('/local/jurnalmengajar/biodata_murid.php', ['mode' => 'rekap']);
    echo html_writer::link($rekapurl, 'Buka Rekap Wali Kelas →', ['class' => 'btn btn-outline-primary mb-3']);
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => new moodle_url('/local/jurnalmengajar/biodata_murid.php')]);
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="simpan" value="1">';

echo $section('1. Identitas Murid');
echo $field('Nama Lengkap (sesuai KK / Akta)', 'nama', 'text', 'Tanpa gelar.', true);
echo $field('NISN', 'nisn', 'text', '10 angka. Lihat di rapor / ijazah SMP.', false, 'inputmode="numeric" maxlength="10"');
echo $field('No KK (Nomor Kartu Keluarga)', 'no_kk', 'text', '16 angka, lihat di Kartu Keluarga.', false, 'inputmode="numeric" maxlength="16"');
echo $field('No Registrasi Akta Lahir', 'reg_akta_lahir', 'text', 'Lihat di Akta Kelahiran.', false);
echo $field('Tempat Lahir', 'tempat_lahir', 'text', 'Sesuai Akta Kelahiran, contoh Kandangan.', false);
echo $field('Tanggal Lahir', 'tanggal_lahir', 'date', 'Sesuai Akta Kelahiran.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Jenis Kelamin</strong></label><select class="form-control" name="jenis_kelamin"><option value="">— Pilih —</option>' . '<option value="Laki-laki"' . ($val('jenis_kelamin') === 'Laki-laki' ? ' selected' : '') . '>Laki-laki</option>' . '<option value="Perempuan"' . ($val('jenis_kelamin') === 'Perempuan' ? ' selected' : '') . '>Perempuan</option></select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Agama</strong></label><select class="form-control" name="agama"><option value="">— Pilih —</option>';
foreach (['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Lainnya'] as $ag) {
    echo '<option value="' . $ag . '"' . ($val('agama') === $ag ? ' selected' : '') . '>' . $ag . '</option>';
}
echo '</select></div>';
echo $field('Anak Ke', 'anak_ke', 'text', 'Angka saja, contoh anak pertama isi 1.', false, 'inputmode="numeric" maxlength="2"');
echo $field('NIK Murid', 'nik_murid', 'text', '16 angka, lihat di KK. Kosongkan bila belum punya.', false, 'inputmode="numeric" maxlength="16"');
echo '<div class="mb-3"><label class="form-label"><strong>Kewarganegaraan</strong></label><select class="form-control" name="kewarganegaraan"><option value="">— Pilih —</option>' . '<option value="Indonesia"' . ($val('kewarganegaraan') === 'Indonesia' ? ' selected' : '') . '>Indonesia</option>' . '<option value="Asing"' . ($val('kewarganegaraan') === 'Asing' ? ' selected' : '') . '>Asing</option></select></div>';
echo $field('Jumlah Saudara Kandung', 'jumlah_saudara', 'text', 'Angka saja, tidak termasuk diri sendiri. Anak tunggal isi 0.', false, 'inputmode="numeric" maxlength="2"');
echo $field('Jumlah Saudara Tiri', 'saudara_tiri', 'text', 'Angka saja. Boleh dikosongkan.', false, 'inputmode="numeric" maxlength="2"');
echo $field('Jumlah Saudara Angkat', 'saudara_angkat', 'text', 'Angka saja. Boleh dikosongkan.', false, 'inputmode="numeric" maxlength="2"');
echo '<div class="mb-3"><label class="form-label"><strong>Anak Yatim / Yatim Piatu</strong></label><select class="form-control" name="status_yatim"><option value="">— Pilih —</option>';
foreach (['Tidak', 'Yatim', 'Piatu', 'Yatim Piatu'] as $sy) {
    echo '<option value="' . $sy . '"' . ($val('status_yatim') === $sy ? ' selected' : '') . '>' . $sy . '</option>';
}
echo '</select></div>';
echo $field('Bahasa Sehari-hari di Rumah', 'bahasa_rumah', 'text', 'Contoh Banjar atau Indonesia. Boleh dikosongkan.', false);
echo $endsection;

echo $section('2. Alamat Tempat Tinggal');
echo '<div class="mb-3"><label class="form-label"><strong>Alamat Jalan</strong></label><textarea class="form-control" name="alamat_jalan" rows="2">' . $val('alamat_jalan') . '</textarea><div class="form-text">Nama jalan / gang / kompleks / nomor rumah.</div></div>';
echo '<div class="row"><div class="col-6">' . $field('RT', 'rt', 'text', 'Angka saja.', false, 'inputmode="numeric" maxlength="3"') . '</div><div class="col-6">' . $field('RW', 'rw', 'text', 'Angka saja.', false, 'inputmode="numeric" maxlength="3"') . '</div></div>';
echo $field('Nama Dusun', 'nama_dusun', 'text', 'Nama dusun / kampung / lingkungan tempat tinggal.', false);
echo $field('Kode Pos', 'kode_pos', 'text', '5 angka.', false, 'inputmode="numeric" maxlength="5"');
echo $field('Lintang dan Bujur', 'lintang_dan_bujur', 'text', 'Buka Google Maps, tekan lama titik rumah sampai pin merah muncul, salin angkanya. Contoh: -2.987654, 115.123456', false);
echo '<div class="mb-3"><label class="form-label"><strong>Jenis Tinggal</strong></label><select class="form-control" name="jenis_tinggal_id">' . $sel($opsi_jenis_tinggal, 'jenis_tinggal_id') . '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Alat Transportasi ke Sekolah</strong></label><select class="form-control" name="alat_transportasi_id">' . $sel($opsi_transportasi, 'alat_transportasi_id') . '</select><div class="form-text">Yang paling sering dipakai berangkat ke sekolah.</div></div>';
echo $field('Tinggal Dengan', 'tinggal_dengan', 'text', 'Contoh bersama orang tua, saudara, asrama, atau kost. Boleh dikosongkan.', false);
echo $field('Jarak Tempat Tinggal ke Sekolah', 'jarak_rumah_sekolah', 'text', 'Contoh 2 km. Boleh dikosongkan.', false);
echo $endsection;

echo $section('3. Kontak');
echo $field('Nomor Telepon Rumah', 'nomor_telepon_rumah', 'text', 'Boleh dikosongkan bila tidak ada.', false, 'inputmode="tel"');
echo $field('Nomor Telepon Seluler (HP Murid)', 'nomor_telepon_seluler', 'text', 'HP murid sendiri. Contoh: 081234567890', false, 'inputmode="tel"');
echo $field('Nomor Telepon Orang Tua', 'telepon_orangtua', 'text', 'HP ayah/ibu yang bisa dihubungi sekolah. Contoh: 081234567890', false, 'inputmode="tel"');
echo '<div class="mb-3"><label class="form-label"><strong>Alamat Orang Tua</strong></label><textarea class="form-control" name="alamat_orangtua" rows="2">' . $val('alamat_orangtua') . '</textarea><div class="form-text">Kosongkan bila sama dengan alamat tempat tinggal murid di atas.</div></div>';
echo $field('Email', 'email', 'email', 'Email aktif murid.', false);
echo $endsection;

echo $section('4. Data Ayah Kandung');
echo $field('Nama Ayah Kandung', 'nama_ayah', 'text', 'Tanpa gelar (tanpa H., Alm., Dr., dsb).', false);
echo $field('NIK Ayah', 'nik_ayah', 'text', '16 angka, lihat di KTP / KK.', false, 'inputmode="numeric" maxlength="16"');
echo $field('Tahun Lahir Ayah', 'tahun_lahir_ayah', 'text', '4 angka saja, contoh 1985.', false, 'inputmode="numeric" maxlength="4"');
echo '<div class="mb-3"><label class="form-label"><strong>Jenjang Pendidikan Terakhir Ayah</strong></label><select class="form-control" name="jenjang_pendidikan_ayah">' . $sel($opsi_jenjang, 'jenjang_pendidikan_ayah') . '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Pekerjaan Ayah</strong></label><select class="form-control" name="pekerjaan_id_ayah">' . $sel($opsi_pekerjaan, 'pekerjaan_id_ayah') . '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Penghasilan Ayah per Bulan</strong></label><select class="form-control" name="penghasilan_id_ayah">' . $sel($opsi_penghasilan, 'penghasilan_id_ayah') . '</select><div class="form-text">Kosongkan / pilih Tidak Berpenghasilan bila ayah sudah meninggal.</div></div>';
echo $field('Tempat Lahir Ayah', 'tempat_lahir_ayah', 'text', 'Boleh dikosongkan.', false);
echo $field('Tanggal Lahir Ayah', 'tanggal_lahir_ayah', 'date', 'Boleh dikosongkan.', false);
echo $field('Agama Ayah', 'agama_ayah', 'text', 'Boleh dikosongkan.', false);
echo $field('Kewarganegaraan Ayah', 'kewarganegaraan_ayah', 'text', 'Contoh Indonesia. Boleh dikosongkan.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Alamat Rumah Ayah</strong></label><textarea class="form-control" name="alamat_ayah" rows="2">' . $val('alamat_ayah') . '</textarea></div>';
echo $field('Nomor Telepon Ayah', 'telepon_ayah', 'text', 'Contoh 081234567890. Boleh dikosongkan.', false, 'inputmode="tel"');
echo $field('Ayah Masih Hidup / Meninggal Tahun', 'status_hidup_ayah', 'text', 'Contoh masih hidup, atau meninggal 2020. Boleh dikosongkan.', false);
echo $endsection;

echo $section('5. Data Ibu Kandung');
echo $field('Nama Ibu Kandung', 'nama_ibu', 'text', 'Tanpa gelar (tanpa Hj., Alm., Dr., dsb).', false);
echo $field('NIK Ibu', 'nik_ibu', 'text', '16 angka, lihat di KTP / KK.', false, 'inputmode="numeric" maxlength="16"');
echo $field('Tahun Lahir Ibu', 'tahun_lahir_ibu', 'text', '4 angka saja, contoh 1988.', false, 'inputmode="numeric" maxlength="4"');
echo '<div class="mb-3"><label class="form-label"><strong>Jenjang Pendidikan Terakhir Ibu</strong></label><select class="form-control" name="jenjang_pendidikan_ibu">' . $sel($opsi_jenjang, 'jenjang_pendidikan_ibu') . '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Pekerjaan Ibu</strong></label><select class="form-control" name="pekerjaan_id_ibu">' . $sel($opsi_pekerjaan, 'pekerjaan_id_ibu') . '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Penghasilan Ibu per Bulan</strong></label><select class="form-control" name="penghasilan_id_ibu">' . $sel($opsi_penghasilan, 'penghasilan_id_ibu') . '</select><div class="form-text">Kosongkan / pilih Tidak Berpenghasilan bila ibu sudah meninggal.</div></div>';
echo $field('Tempat Lahir Ibu', 'tempat_lahir_ibu', 'text', 'Boleh dikosongkan.', false);
echo $field('Tanggal Lahir Ibu', 'tanggal_lahir_ibu', 'date', 'Boleh dikosongkan.', false);
echo $field('Agama Ibu', 'agama_ibu', 'text', 'Boleh dikosongkan.', false);
echo $field('Kewarganegaraan Ibu', 'kewarganegaraan_ibu', 'text', 'Contoh Indonesia. Boleh dikosongkan.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Alamat Rumah Ibu</strong></label><textarea class="form-control" name="alamat_ibu" rows="2">' . $val('alamat_ibu') . '</textarea></div>';
echo $field('Nomor Telepon Ibu', 'telepon_ibu', 'text', 'Contoh 081234567890. Boleh dikosongkan.', false, 'inputmode="tel"');
echo $field('Ibu Masih Hidup / Meninggal Tahun', 'status_hidup_ibu', 'text', 'Contoh masih hidup, atau meninggal 2020. Boleh dikosongkan.', false);
echo $endsection;

echo $section('6. Wali dan Sekolah Asal');
echo $field('Nama Wali', 'nama_wali', 'text', 'Kosongkan bila tinggal bersama ayah/ibu dan tidak ada wali.', false);
echo $field('Pekerjaan Wali', 'pekerjaan_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Alamat Wali</strong></label><textarea class="form-control" name="alamat_wali" rows="2">' . $val('alamat_wali') . '</textarea><div class="form-text">Kosongkan bila tidak ada wali.</div></div>';
echo $field('Sekolah Asal', 'sekolah_asal', 'text', 'Nama SMP/MTs asal, contoh SMPN 1 Kandangan.', false);
echo $field('Diterima di Kelas', 'diterima_kelas', 'text', 'Kelas saat pertama diterima di sekolah ini, contoh X.', false);
echo $field('Tanggal Diterima', 'tanggal_diterima', 'date', 'Tanggal pertama diterima di sekolah ini.', false);
echo $field('Tempat Lahir Wali', 'tempat_lahir_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo $field('Tanggal Lahir Wali', 'tanggal_lahir_wali', 'date', 'Kosongkan bila tidak ada wali.', false);
echo $field('Agama Wali', 'agama_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo $field('Kewarganegaraan Wali', 'kewarganegaraan_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo $field('Pendidikan Wali', 'pendidikan_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo $field('Penghasilan Wali per Bulan', 'penghasilan_wali', 'text', 'Kosongkan bila tidak ada wali.', false);
echo $field('Nomor Telepon Wali', 'telepon_wali', 'text', 'Contoh 081234567890. Kosongkan bila tidak ada wali.', false, 'inputmode="tel"');
echo $field('Tanggal STTB Sekolah Asal', 'tanggal_sttb_asal', 'date', 'Boleh dikosongkan.', false);
echo $field('Nomor STTB Sekolah Asal', 'nomor_sttb_asal', 'text', 'Boleh dikosongkan.', false);
echo $field('Lama Belajar di Sekolah Asal', 'lama_belajar_asal', 'text', 'Contoh 3 tahun. Boleh dikosongkan.', false);
echo $field('Pindahan dari Sekolah', 'pindahan_dari', 'text', 'Hanya untuk murid pindahan. Boleh dikosongkan.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Alasan Pindah</strong></label><textarea class="form-control" name="alasan_pindah" rows="2">' . $val('alasan_pindah') . '</textarea></div>';
echo $field('Diterima di Tingkat', 'diterima_tingkat', 'text', 'Contoh X. Boleh dikosongkan.', false);
echo $field('Diterima di Kelompok', 'diterima_kelompok', 'text', 'Boleh dikosongkan.', false);
echo $field('Diterima di Jurusan', 'diterima_jurusan', 'text', 'Boleh dikosongkan.', false);
echo $endsection;

echo $section('7. Prestasi dan Kelulusan');
echo '<div class="mb-3"><label class="form-label"><strong>Prestasi</strong></label><textarea class="form-control" name="prestasi" rows="3">' . $val('prestasi') . '</textarea><div class="form-text">Prestasi akademik dan nonakademik, satu baris satu prestasi. Kosongkan bila belum ada.</div></div>';
echo $field('Nomor Ijazah', 'nomor_ijazah', 'text', 'Diisi sesudah lulus. Kosongkan bila belum lulus.', false);
echo $field('Nomor SKHUN', 'nomor_skhun', 'text', 'Diisi sesudah lulus. Kosongkan bila belum lulus.', false);
echo '<div class="mb-3"><label class="form-label"><strong>Menerima Beasiswa</strong></label><textarea class="form-control" name="beasiswa" rows="2">' . $val('beasiswa') . '</textarea><div class="form-text">Tahun dan tingkat beasiswa, satu baris satu beasiswa. Kosongkan bila belum ada.</div></div>';
echo $field('Akhir Pendidikan / Tamat Belajar', 'tamat_belajar', 'text', 'Diisi sesudah lulus. Kosongkan bila belum lulus.', false);
echo $field('Nomor STTB', 'nomor_sttb', 'text', 'Diisi sesudah lulus. Kosongkan bila belum lulus.', false);
foreach (['prestasi_kelas_x' => 'Prestasi Kelas X', 'prestasi_kelas_xi' => 'Prestasi Kelas XI', 'prestasi_kelas_xii' => 'Prestasi Kelas XII'] as $k => $l) {
    echo '<div class="mb-3"><label class="form-label"><strong>' . $l . '</strong></label><textarea class="form-control" name="' . $k . '" rows="2">' . $val($k) . '</textarea><div class="form-text">Prestasi yang diraih serta nilai dan keterangan semester ganjil/genap. Kosongkan bila belum ada.</div></div>';
}
foreach (['ekstra_x_ganjil' => 'Ekstrakurikuler Kelas X Semester Ganjil', 'ekstra_x_genap' => 'Ekstrakurikuler Kelas X Semester Genap', 'ekstra_xi_ganjil' => 'Ekstrakurikuler Kelas XI Semester Ganjil', 'ekstra_xi_genap' => 'Ekstrakurikuler Kelas XI Semester Genap', 'ekstra_xii_ganjil' => 'Ekstrakurikuler Kelas XII Semester Ganjil', 'ekstra_xii_genap' => 'Ekstrakurikuler Kelas XII Semester Genap'] as $k => $l) {
    echo '<div class="mb-3"><label class="form-label"><strong>' . $l . '</strong></label><textarea class="form-control" name="' . $k . '" rows="2">' . $val($k) . '</textarea><div class="form-text">Nama ekstrakurikuler, nilai, dan keterangan. Kosongkan bila belum ada.</div></div>';
}
echo $endsection;

echo $section('8. Kesehatan dan Kegemaran');
echo '<div class="mb-3"><label class="form-label"><strong>Golongan Darah</strong></label><select class="form-control" name="golongan_darah"><option value="">— Pilih —</option>';
foreach (['A', 'B', 'AB', 'O', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $gd) {
    echo '<option value="' . $gd . '"' . ($val('golongan_darah') === $gd ? ' selected' : '') . '>' . $gd . '</option>';
}
echo '</select></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Penyakit yang Pernah Diderita</strong></label><textarea class="form-control" name="penyakit_pernah" rows="2">' . $val('penyakit_pernah') . '</textarea><div class="form-text">Termasuk TBC, cacar, malaria, dan lain-lain. Kosongkan bila tidak ada.</div></div>';
echo '<div class="mb-3"><label class="form-label"><strong>Kelainan Jasmani</strong></label><textarea class="form-control" name="kelainan_jasmani" rows="2">' . $val('kelainan_jasmani') . '</textarea><div class="form-text">Kosongkan bila tidak ada.</div></div>';
echo $field('Tinggi Badan (cm)', 'tinggi_badan', 'text', 'Angka saja, contoh 163. Boleh dikosongkan.', false, 'inputmode="numeric" maxlength="3"');
echo $field('Berat Badan (kg)', 'berat_badan', 'text', 'Angka saja, contoh 52. Boleh dikosongkan.', false, 'inputmode="numeric" maxlength="3"');
echo $field('Kegemaran Kesenian', 'kegemaran_kesenian', 'text', 'Boleh dikosongkan.', false);
echo $field('Kegemaran Olahraga', 'kegemaran_olahraga', 'text', 'Boleh dikosongkan.', false);
echo $field('Kegemaran Kemasyarakatan / Organisasi', 'kegemaran_organisasi', 'text', 'Boleh dikosongkan.', false);
echo $field('Kegemaran Lain-lain', 'kegemaran_lain', 'text', 'Boleh dikosongkan.', false);
echo $endsection;

echo html_writer::tag('p', 'Dua kolom ini tidak diisi murid, diisi wali kelas / operator dari Dapodik: <code>peserta_didik_id</code> dan <code>kode_wilayah</code>.', ['class' => 'alert alert-light']);
echo '<button class="btn btn-primary btn-lg w-100" type="submit">Simpan Biodata</button>';
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
