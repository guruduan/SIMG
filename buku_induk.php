<?php
// Buku Induk Siswa — local/jurnalmengajar, khusus admin dan
// pemegang capability local/jurnalmengajar:bukuinduk (role TU).
// Satu halaman per murid mengikuti lembar Buku Induk resmi sekolah
// 57 item kelompok A-K, ditambah item khas SiM (NIK, KK, riwayat
// kelas, hasil belajar, pelanggaran, ijazah/SKHUN, tracer).
// Ditarik dari biodata, riwayat kelas, nilai rapor, BK, catatan
// wali kelas, riwayat akademik, penanda alumni, dan tracer.
// Kolom resmi baru kosong untuk murid sekarang; terisi mulai SPMB
// murid baru. Nomor urut resmi belum
// dibuat (menyusul keputusan Pak), tampil "Belum ditetapkan".
// Nama memakai lastname saja, jangan fullname().

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
jurnalmengajar_log_page_access();

global $DB, $USER, $PAGE, $OUTPUT, $CFG;

$context = context_system::instance();
if (!jurnalmengajar_boleh_buku_induk()) {
    throw new moodle_exception('nopermissions', 'error', '',
        'membuka Buku Induk Siswa');
}
$PAGE->set_context($context);
$PAGE->set_pagelayout('base');

$userid = optional_param('userid', 0, PARAM_INT);
$cari = trim(optional_param('cari', '', PARAM_TEXT));
$urut = optional_param('urut', 'nama', PARAM_ALPHA);
$arah = optional_param('arah', 'asc', PARAM_ALPHA) === 'desc' ? 'DESC' : 'ASC';
if (!in_array($urut, ['nama', 'nis', 'nisn', 'kelas'], true)) {
    $urut = 'nama';
}

$nama_user = function($id) use ($DB) {
    $u = $DB->get_record('user', ['id' => $id], 'firstname,lastname');
    if (!$u) {
        return '-';
    }
    return !empty($u->lastname) ? trim($u->lastname) : trim($u->firstname);
};
$tanggal = function($nilai) {
    $nilai = trim((string)$nilai);
    if ($nilai === '') {
        return '-';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $nilai)) {
        return tanggal_indo(strtotime($nilai), 'tanggal');
    }
    return $nilai;
};
$isi = function($nilai) {
    $nilai = trim((string)($nilai ?? ''));
    return $nilai === '' ? '-' : $nilai;
};

// ---------- Daftar murid + alumni ----------
if (!$userid) {
    $PAGE->set_url(new moodle_url('/local/jurnalmengajar/buku_induk.php'));
    $PAGE->set_title('Buku Induk Siswa');
    $PAGE->set_heading('Buku Induk Siswa');
    echo $OUTPUT->header();
    echo jurnalmengajar_alumni_nav('buku_induk.php');
    echo $OUTPUT->heading('Buku Induk Siswa', 3);
    echo html_writer::tag('p',
        'Cari nama, NIS, atau NISN. Daftar memuat murid aktif dan alumni. '
        . 'Klik nama untuk membuka Buku Induk satu murid.',
        ['class' => 'alert alert-info']);
    echo html_writer::start_tag('form', ['method' => 'get',
        'action' => new moodle_url('/local/jurnalmengajar/buku_induk.php'),
        'class' => 'mb-3']);
    echo '<div class="input-group" style="max-width:520px;">'
        . '<input class="form-control" type="text" name="cari" value="' . s($cari)
        . '" placeholder="Nama, NIS, atau NISN">'
        . '<button class="btn btn-primary" type="submit">Cari</button></div>';
    echo html_writer::end_tag('form');

    $params = [];
    $wherecari = '';
    if ($cari !== '') {
        $like = '%' . $DB->sql_like_escape($cari) . '%';
        $wherecari = ' AND (' . $DB->sql_like('u.lastname', ':c1', false)
            . ' OR ' . $DB->sql_like('u.firstname', ':c2', false)
            . ' OR ' . $DB->sql_like('u.username', ':c3', false)
            . ' OR ' . $DB->sql_like('nis.data', ':c4', false)
            . ' OR ' . $DB->sql_like('b.nisn', ':c5', false) . ')';
        $params = ['c1' => $like, 'c2' => $like, 'c3' => $like,
            'c4' => $like, 'c5' => $like];
    }
    $orderby = [
        'nama' => "u.lastname $arah, u.firstname $arah",
        'nis' => "(nis.data IS NULL OR nis.data = '') ASC, CAST(nis.data AS UNSIGNED) $arah, u.lastname ASC",
        'nisn' => "(b.nisn IS NULL OR b.nisn = '') ASC, b.nisn $arah, u.lastname ASC",
        'kelas' => "kelas $arah, u.lastname ASC",
    ][$urut];
    $daftar = $DB->get_records_sql(
        "SELECT u.id, u.lastname, u.firstname, u.username, u.suspended,
                b.nisn, nis.data AS nis,
                a.tahun_lulus, a.kelas_terakhir,
                (SELECT MIN(c2.name) FROM {cohort_members} cm2
                   JOIN {cohort} c2 ON c2.id = cm2.cohortid
                  WHERE cm2.userid = u.id
                    AND c2.name REGEXP '^(X|XI|XII)-[A-Z]$') AS kelas
           FROM {user} u
      LEFT JOIN {local_jurnalmengajar_biodata} b ON b.userid = u.id
      LEFT JOIN {local_jurnalmengajar_alumni} a ON a.userid = u.id
      LEFT JOIN {user_info_field} f ON f.shortname = 'nis'
      LEFT JOIN {user_info_data} nis ON nis.userid = u.id AND nis.fieldid = f.id
          WHERE u.deleted = 0 AND u.id > 2
            AND (a.id IS NOT NULL OR b.id IS NOT NULL OR EXISTS (
                SELECT 1 FROM {cohort_members} cm
                  JOIN {cohort} c ON c.id = cm.cohortid
                 WHERE cm.userid = u.id
                   AND c.name REGEXP '^(X|XI|XII)-[A-Z]$'))
            $wherecari
       ORDER BY $orderby",
        $params, 0, 200);
    if ($cari === '') {
        echo html_writer::tag('p',
            'Menampilkan 200 nama pertama. Pakai pencarian untuk nama lain.',
            ['class' => 'text-muted']);
    }
    $t = new html_table();
    $t->attributes['class'] = 'table table-bordered table-striped table-hover';
    $kepala = function($label, $kunci) use ($cari, $urut, $arah) {
        $panah = $urut === $kunci ? ($arah === 'ASC' ? ' ▲' : ' ▼') : '';
        $arahbaru = ($urut === $kunci && $arah === 'ASC') ? 'desc' : 'asc';
        return html_writer::link(new moodle_url(
            '/local/jurnalmengajar/buku_induk.php',
            ['cari' => $cari, 'urut' => $kunci, 'arah' => $arahbaru]),
            s($label . $panah));
    };
    $t->head = ['No', $kepala('Nama Murid', 'nama'), $kepala('NIS', 'nis'),
        $kepala('NISN', 'nisn'), $kepala('Kelas / Status', 'kelas')];
    $no = 1;
    foreach ($daftar as $m) {
        $nama = !empty($m->lastname) ? $m->lastname : $m->firstname;
        $status = !empty($m->tahun_lulus)
            ? 'Alumni ' . (int)$m->tahun_lulus
                . (!empty($m->kelas_terakhir) ? ' (' . $m->kelas_terakhir . ')' : '')
            : (!empty($m->kelas) ? $m->kelas : '-');
        $t->data[] = [
            $no++,
            html_writer::link(new moodle_url(
                '/local/jurnalmengajar/buku_induk.php', ['userid' => $m->id]),
                s($nama)),
            s($isi($m->nis)), s($isi($m->nisn)), s($status),
        ];
    }
    echo html_writer::start_div('table-responsive');
    echo html_writer::table($t);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

// ---------- Satu murid ----------
$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
$bio = $DB->get_record('local_jurnalmengajar_biodata', ['userid' => $userid]);
$alumni = $DB->get_record('local_jurnalmengajar_alumni', ['userid' => $userid]);
$fieldnis = $DB->get_field('user_info_field', 'id', ['shortname' => 'nis']);
$nis = $fieldnis ? $DB->get_field('user_info_data', 'data',
    ['userid' => $userid, 'fieldid' => $fieldnis]) : '';
$nama = !empty($user->lastname) ? trim($user->lastname) : trim($user->firstname);
$b = function($kolom) use ($bio) {
    return $bio && isset($bio->$kolom) ? $bio->$kolom : '';
};

$opsi_jenjang = [1 => 'Tidak sekolah', 2 => 'Putus SD', 3 => 'SD Sederajat',
    4 => 'SMP Sederajat', 5 => 'SMA Sederajat', 6 => 'D1', 7 => 'D2',
    8 => 'D3', 9 => 'D4 / S1', 10 => 'S2', 11 => 'S3'];
$opsi_pekerjaan = [1 => 'Tidak bekerja', 2 => 'Nelayan', 3 => 'Petani',
    4 => 'Peternak', 5 => 'PNS / TNI / POLRI', 6 => 'Karyawan Swasta',
    7 => 'Pedagang Kecil', 8 => 'Pedagang Besar', 9 => 'Wiraswasta',
    10 => 'Wirausaha', 11 => 'Buruh', 12 => 'Pensiunan',
    13 => 'Sudah Meninggal', 99 => 'Lainnya'];
$opsi_penghasilan = [1 => '< Rp 500.000', 2 => 'Rp 500.000 - Rp 999.999',
    3 => 'Rp 1.000.000 - Rp 1.999.999', 4 => 'Rp 2.000.000 - Rp 4.999.999',
    5 => 'Rp 5.000.000 - Rp 20.000.000', 6 => '> Rp 20.000.000',
    7 => 'Tidak Berpenghasilan'];
$opsi_tinggal = [1 => 'Bersama orang tua', 2 => 'Wali', 3 => 'Kos',
    4 => 'Asrama', 5 => 'Panti Asuhan', 9 => 'Lainnya'];
$labelkode = function($opsi, $kode) {
    $kode = (int)$kode;
    return $kode && isset($opsi[$kode]) ? $opsi[$kode] : '-';
};

$alamat = trim(implode(' ', array_filter([
    trim((string)$b('alamat_jalan')),
    trim((string)$b('rt')) !== '' ? 'RT ' . trim((string)$b('rt')) : '',
    trim((string)$b('rw')) !== '' ? 'RW ' . trim((string)$b('rw')) : '',
    trim((string)$b('nama_dusun')),
    trim((string)$b('kode_pos')),
])));

// Riwayat kelas + wali kelas per tahun ajaran.
$riwayatkelas = [];
foreach ($DB->get_records_sql(
        "SELECT rk.id, rk.cohortid, rk.tahunajaran, c.name AS namakelas
           FROM {local_jurnalmengajar_riwayatkelas} rk
           JOIN {cohort} c ON c.id = rk.cohortid
          WHERE rk.userid = ? ORDER BY rk.tahunajaran ASC", [$userid]) as $r) {
    $waliid = function_exists('jurnalmengajar_get_wali_kelas')
        ? (int)jurnalmengajar_get_wali_kelas((int)$r->cohortid, $r->tahunajaran) : 0;
    $riwayatkelas[] = [$r->tahunajaran, $r->namakelas,
        $waliid ? $nama_user($waliid) : 'Belum ditetapkan'];
}
$kelassekarang = $DB->get_field_sql(
    "SELECT MIN(c.name) FROM {cohort_members} cm
       JOIN {cohort} c ON c.id = cm.cohortid
      WHERE cm.userid = ? AND c.name REGEXP '^(X|XI|XII)-[A-Z]$'", [$userid]);

// Hasil belajar per semester dari nilairapor.
$hasilbelajar = [];
foreach ($DB->get_records_select('local_jurnalmengajar_nilairapor',
        'userid = ?', [$userid],
        'tahunajaran ASC, semester ASC, matapelajaran ASC') as $n) {
    $kunci = $n->tahunajaran . ' — ' . $n->semester . ' (' . $n->kelas . ')';
    $hasilbelajar[$kunci][] = [$n->matapelajaran,
        rtrim(rtrim(number_format((float)$n->nilai, 2, '.', ''), '0'), '.')];
}

// Pelanggaran dan catatan: BK, pembinaan BK, wali kelas, mapel,
// catatan wali kelas per semester.
$catatan = [];
$pesertacocok = function($r) use ($userid, $nama) {
    if (!empty($r->pesertaid)) {
        $ids = json_decode($r->pesertaid, true);
        return is_array($ids) && in_array($userid, array_map('intval', $ids), true);
    }
    if (!empty($r->peserta)) {
        $namas = json_decode($r->peserta, true);
        if (is_array($namas)) {
            foreach ($namas as $nm) {
                if (trim((string)$nm) === $nama) {
                    return true;
                }
            }
        }
    }
    return false;
};
$likepid = $DB->sql_like('pesertaid', ':pid', false);
foreach ($DB->get_records_select('local_jurnallayananbk', $likepid,
        ['pid' => '%' . $userid . '%'], 'timecreated ASC') as $r) {
    if ($pesertacocok($r)) {
        $catatan[] = [$r->timecreated, 'Layanan BK',
            trim(($r->topik ?? '') . ' — ' . ($r->catatan ?? ''), ' —')];
    }
}
foreach ($DB->get_records_select('local_jurnalpembinaan', $likepid,
        ['pid' => '%' . $userid . '%'], 'timecreated ASC') as $r) {
    if ($pesertacocok($r)) {
        $catatan[] = [$r->timecreated, 'Pembinaan BK',
            trim(($r->permasalahan ?? '') . ' — ' . ($r->tindakan ?? ''), ' —')];
    }
}
foreach ($DB->get_records_select('local_jurnalwalikelas',
        "jenis = 'pembinaan' AND muridid = ?", [$userid],
        'timecreated ASC') as $r) {
    $catatan[] = [$r->timecreated, 'Pembinaan Wali Kelas',
        trim(($r->topik ?? '') . ' — ' . ($r->tindaklanjut ?? ''), ' —')];
}
foreach ($DB->get_records_select('local_jurnalmengajar_pembinaanmapel',
        'muridid = ?', [$userid], 'timecreated ASC') as $r) {
    $catatan[] = [$r->timecreated, 'Pembinaan Guru Mapel',
        trim(($r->jenis ?? '') . ' — ' . ($r->catatan ?? ''), ' —')];
}
foreach ($DB->get_records_select('local_jurnalmengajar_catatanwalikelas',
        'userid = ?', [$userid], 'tahunajaran ASC, semester ASC') as $r) {
    if (trim((string)$r->catatan) !== '') {
        $catatan[] = [$r->timemodified,
            'Catatan Wali Kelas ' . $r->tahunajaran . ' ' . $r->semester,
            $r->catatan];
    }
}
usort($catatan, function($x, $y) {
    return $x[0] <=> $y[0];
});

// Status keluar / alumni.
$akademik = $DB->get_records_select('local_jurnalmengajar_riwayatakademik',
    'userid = ?', [$userid], 'tanggal ASC');
$tanggalkeluar = '-';
$alasankeluar = '-';
foreach ($akademik as $r) {
    if (in_array($r->jenis, ['mutasi', 'berhenti', 'lulus'], true)) {
        $tanggalkeluar = tanggal_indo($r->tanggal, 'tanggal');
        $alasankeluar = ucfirst($r->jenis)
            . (trim((string)$r->keterangan) !== '' ? ' — ' . $r->keterangan : '');
    }
}
if ($alumni) {
    $alasankeluar = 'Lulus tahun ' . (int)$alumni->tahun_lulus
        . (!empty($alumni->kelas_terakhir)
            ? ', kelas terakhir ' . $alumni->kelas_terakhir : '');
    if ($tanggalkeluar === '-') {
        $tanggalkeluar = (string)(int)$alumni->tahun_lulus;
    }
}

// Tracer alumni terbaru untuk keterangan setelah selesai pendidikan (J).
$tracer = $DB->get_record_sql(
    "SELECT * FROM {local_jurnalmengajar_tracer}
      WHERE userid = ? ORDER BY tahun_isi DESC", [$userid], IGNORE_MULTIPLE);
$labelkegiatan = ['kuliah' => 'Melanjutkan studi / kuliah',
    'bekerja' => 'Bekerja', 'wirausaha' => 'Wirausaha',
    'belum' => 'Belum bekerja / mencari kerja', 'lainnya' => 'Lainnya'];
$tracerteks = '-';
$melanjutkan = '-';
$bekerja = '-';
if ($tracer) {
    $tracerteks = ($labelkegiatan[$tracer->kegiatan] ?? $tracer->kegiatan)
        . (trim((string)$tracer->tempat) !== '' ? ' — ' . $tracer->tempat : '')
        . (trim((string)$tracer->jabatan_prodi) !== ''
            ? ', ' . $tracer->jabatan_prodi : '')
        . (trim((string)$tracer->kota) !== '' ? ', ' . $tracer->kota : '')
        . ' (tracer ' . (int)$tracer->tahun_isi . ')';
    if ($tracer->kegiatan === 'kuliah') {
        $melanjutkan = $tracerteks;
    }
    if (in_array($tracer->kegiatan, ['bekerja', 'wirausaha'], true)) {
        $bekerja = 'Mulai ' . $isi($tracer->tahun_mulai)
            . '; ' . $isi($tracer->tempat)
            . (trim((string)$tracer->jabatan_prodi) !== ''
                ? ' — ' . $tracer->jabatan_prodi : '');
    }
}
// Ekstrakurikuler yang diikuti sekarang dari data peserta ekstra.
$ekstraikut = [];
if ($DB->get_manager()->table_exists('local_jm_ekstra_peserta')) {
    foreach ($DB->get_records_sql(
            "SELECT p.id, e.namaekstra
               FROM {local_jm_ekstra_peserta} p
               JOIN {local_jm_ekstra} e ON e.id = p.ekstraid
              WHERE p.userid = ? ORDER BY e.namaekstra ASC", [$userid]) as $r) {
        $ekstraikut[] = $r->namaekstra;
    }
}

$riwayatkelasteks = $riwayatkelas
    ? implode('; ', array_map(function($r) {
        return $r[0] . ' kelas ' . $r[1];
    }, $riwayatkelas))
    : ($kelassekarang ? 'Kelas sekarang ' . $kelassekarang : '-');
$walikelasteks = $riwayatkelas
    ? implode('; ', array_map(function($r) {
        return $r[0] . ' ' . $r[2];
    }, $riwayatkelas))
    : '-';
$hasilteks = $hasilbelajar
    ? implode('; ', array_map(function($k) use ($hasilbelajar) {
        $nilai = array_map(function($n) {
            return (float)$n[1];
        }, $hasilbelajar[$k]);
        return $k . ' rata-rata '
            . number_format(array_sum($nilai) / count($nilai), 2, ',', '.');
    }, array_keys($hasilbelajar)))
    : '-';
$catatanteks = $catatan
    ? count($catatan) . ' catatan (rincian di bawah)'
    : 'Tidak ada catatan';

// Urutan mengikuti lembar resmi A-K, lalu tambahan khas SiM.
// Tiap baris: [nomor resmi, label, isi].
$ttl = function($tempat, $tanggalnilai, $tahun = '') use ($tanggal, $isi) {
    $bagian = array_filter([trim((string)$tempat),
        trim((string)$tanggalnilai) !== '' ? $tanggal($tanggalnilai) : '',
        trim((string)$tahun) !== '' ? (string)$tahun : '']);
    return $bagian ? implode(', ', $bagian) : '-';
};
$kelompok = [
    ['A. Keterangan Tentang Diri Siswa', [
        ['1', 'Nama siswa: nama lengkap / nama panggilan',
            $isi($b('nama') !== '' ? $b('nama') : $nama)
            . ' / ' . $isi($user->alternatename ?? '')],
        ['2', 'Jenis kelamin', $isi($b('jenis_kelamin'))],
        ['3', 'Tempat dan tanggal lahir',
            $ttl($b('tempat_lahir'), $b('tanggal_lahir'))],
        ['4', 'Agama', $isi($b('agama'))],
        ['5', 'Kewarganegaraan', $isi($b('kewarganegaraan'))],
        ['6', 'Anak keberapa', $isi($b('anak_ke'))],
        ['7', 'Jumlah saudara kandung', $isi($b('jumlah_saudara'))],
        ['8', 'Jumlah saudara tiri', $isi($b('saudara_tiri'))],
        ['9', 'Jumlah saudara angkat', $isi($b('saudara_angkat'))],
        ['10', 'Anak yatim / yatim piatu', $isi($b('status_yatim'))],
        ['11', 'Bahasa sehari-hari di rumah', $isi($b('bahasa_rumah'))],
    ]],
    ['B. Keterangan Tempat Tinggal', [
        ['12', 'Alamat', $isi($alamat)],
        ['13', 'Nomor telepon', $isi($b('nomor_telepon_seluler'))],
        ['14', 'Tinggal dengan orang tua / saudara / asrama / kost',
            $isi($b('tinggal_dengan') !== '' ? $b('tinggal_dengan')
                : (isset($opsi_tinggal[(int)$b('jenis_tinggal_id')])
                    ? $opsi_tinggal[(int)$b('jenis_tinggal_id')] : ''))],
        ['15', 'Jarak tempat tinggal ke sekolah', $isi($b('jarak_rumah_sekolah'))],
    ]],
    ['C. Keterangan Kesehatan', [
        ['16', 'Golongan darah', $isi($b('golongan_darah'))],
        ['17', 'Penyakit yang pernah diderita (TBC / cacar / malaria / lain-lain)',
            $isi($b('penyakit_pernah'))],
        ['18', 'Kelainan jasmani', $isi($b('kelainan_jasmani'))],
        ['19', 'Tinggi dan berat badan',
            ($b('tinggi_badan') !== '' && $b('tinggi_badan') !== null
                ? $b('tinggi_badan') . ' cm' : '-')
            . ' / ' . ($b('berat_badan') !== '' && $b('berat_badan') !== null
                ? $b('berat_badan') . ' kg' : '-')],
    ]],
    ['D. Keterangan Pendidikan', [
        ['20a', 'Pendidikan sebelumnya: lulus dari', $isi($b('sekolah_asal'))],
        ['20b', 'Tanggal dan nomor STTB',
            $ttl('', $b('tanggal_sttb_asal')) === '-' && $isi($b('nomor_sttb_asal')) === '-'
                ? '-' : $ttl('', $b('tanggal_sttb_asal')) . ' / ' . $isi($b('nomor_sttb_asal'))],
        ['20c', 'Lama belajar', $isi($b('lama_belajar_asal'))],
        ['21a', 'Pindahan: dari sekolah', $isi($b('pindahan_dari'))],
        ['21b', 'Alasan pindah', $isi($b('alasan_pindah'))],
        ['22a', 'Diterima di sekolah ini: di tingkat',
            $isi($b('diterima_tingkat') !== '' ? $b('diterima_tingkat')
                : $b('diterima_kelas'))],
        ['22b', 'Kelompok', $isi($b('diterima_kelompok'))],
        ['22c', 'Jurusan', $isi($b('diterima_jurusan'))],
        ['22d', 'Tanggal diterima', $tanggal($b('tanggal_diterima'))],
    ]],
    ['E. Keterangan Tentang Ayah Kandung', [
        ['23', 'Nama', $isi($b('nama_ayah'))],
        ['24', 'Tempat dan tanggal lahir',
            $ttl($b('tempat_lahir_ayah'), $b('tanggal_lahir_ayah'),
                $b('tanggal_lahir_ayah') === '' ? $b('tahun_lahir_ayah') : '')],
        ['25', 'Agama', $isi($b('agama_ayah'))],
        ['26', 'Kewarganegaraan', $isi($b('kewarganegaraan_ayah'))],
        ['27', 'Pendidikan', $labelkode($opsi_jenjang, $b('jenjang_pendidikan_ayah'))],
        ['28', 'Pekerjaan', $labelkode($opsi_pekerjaan, $b('pekerjaan_id_ayah'))],
        ['29', 'Penghasilan per bulan',
            $labelkode($opsi_penghasilan, $b('penghasilan_id_ayah'))],
        ['30', 'Alamat rumah / nomor telepon',
            $isi($b('alamat_ayah') !== '' ? $b('alamat_ayah') : $b('alamat_orangtua'))
            . ' / ' . $isi($b('telepon_ayah') !== '' ? $b('telepon_ayah')
                : $b('telepon_orangtua'))],
        ['31', 'Masih hidup / meninggal dunia tahun', $isi($b('status_hidup_ayah'))],
    ]],
    ['F. Keterangan Tentang Ibu Kandung', [
        ['32', 'Nama', $isi($b('nama_ibu'))],
        ['33', 'Tempat dan tanggal lahir',
            $ttl($b('tempat_lahir_ibu'), $b('tanggal_lahir_ibu'),
                $b('tanggal_lahir_ibu') === '' ? $b('tahun_lahir_ibu') : '')],
        ['34', 'Agama', $isi($b('agama_ibu'))],
        ['35', 'Kewarganegaraan', $isi($b('kewarganegaraan_ibu'))],
        ['36', 'Pendidikan', $labelkode($opsi_jenjang, $b('jenjang_pendidikan_ibu'))],
        ['37', 'Pekerjaan', $labelkode($opsi_pekerjaan, $b('pekerjaan_id_ibu'))],
        ['38', 'Penghasilan per bulan',
            $labelkode($opsi_penghasilan, $b('penghasilan_id_ibu'))],
        ['39', 'Alamat rumah / nomor telepon',
            $isi($b('alamat_ibu') !== '' ? $b('alamat_ibu') : $b('alamat_orangtua'))
            . ' / ' . $isi($b('telepon_ibu') !== '' ? $b('telepon_ibu')
                : $b('telepon_orangtua'))],
        ['40', 'Masih hidup / meninggal dunia tahun', $isi($b('status_hidup_ibu'))],
    ]],
    ['G. Keterangan Tentang Wali', [
        ['41', 'Nama', $isi($b('nama_wali'))],
        ['42', 'Tempat dan tanggal lahir',
            $ttl($b('tempat_lahir_wali'), $b('tanggal_lahir_wali'))],
        ['43', 'Agama', $isi($b('agama_wali'))],
        ['44', 'Kewarganegaraan', $isi($b('kewarganegaraan_wali'))],
        ['45', 'Pendidikan', $isi($b('pendidikan_wali'))],
        ['46', 'Pekerjaan', $isi($b('pekerjaan_wali'))],
        ['47', 'Penghasilan per bulan', $isi($b('penghasilan_wali'))],
        ['48', 'Alamat rumah / nomor telepon',
            $isi($b('alamat_wali')) . ' / ' . $isi($b('telepon_wali'))],
    ]],
    ['H. Kegemaran Siswa', [
        ['49', 'Kesenian', $isi($b('kegemaran_kesenian'))],
        ['50', 'Olahraga', $isi($b('kegemaran_olahraga'))],
        ['51', 'Kemasyarakatan / organisasi', $isi($b('kegemaran_organisasi'))],
        ['52', 'Lain-lain', $isi($b('kegemaran_lain'))],
    ]],
    ['I. Keterangan Perkembangan Siswa', [
        ['53', 'Menerima beasiswa', $isi($b('beasiswa'))],
        ['54a', 'Meninggalkan sekolah: tanggal', $tanggalkeluar],
        ['54b', 'Alasan', $alasankeluar],
        ['55a', 'Akhir pendidikan: tamat belajar', $isi($b('tamat_belajar'))],
        ['55b', 'Nomor STTB', $isi($b('nomor_sttb'))],
    ]],
    ['J. Keterangan Setelah Selesai Pendidikan', [
        ['56', 'Melanjutkan di', $melanjutkan],
        ['57', 'Bekerja: tanggal mulai / nama perusahaan / penghasilan',
            $bekerja],
    ]],
    ['K. Catatan Prestasi dan Ekstrakurikuler', [
        ['K-X', 'Prestasi kelas X (ganjil/genap)', $isi($b('prestasi_kelas_x'))],
        ['K-XI', 'Prestasi kelas XI (ganjil/genap)', $isi($b('prestasi_kelas_xi'))],
        ['K-XII', 'Prestasi kelas XII (ganjil/genap)', $isi($b('prestasi_kelas_xii'))],
        ['K-E1', 'Ekstrakurikuler kelas X semester ganjil',
            $isi($b('ekstra_x_ganjil'))],
        ['K-E2', 'Ekstrakurikuler kelas X semester genap',
            $isi($b('ekstra_x_genap'))],
        ['K-E3', 'Ekstrakurikuler kelas XI semester ganjil',
            $isi($b('ekstra_xi_ganjil'))],
        ['K-E4', 'Ekstrakurikuler kelas XI semester genap',
            $isi($b('ekstra_xi_genap'))],
        ['K-E5', 'Ekstrakurikuler kelas XII semester ganjil',
            $isi($b('ekstra_xii_ganjil'))],
        ['K-E6', 'Ekstrakurikuler kelas XII semester genap',
            $isi($b('ekstra_xii_genap'))],
        ['K-E7', 'Ekstrakurikuler yang diikuti sekarang (data SiM)',
            $ekstraikut ? implode(', ', $ekstraikut) : '-'],
    ]],
    ['Tambahan SiM', [
        ['-', 'Nomor urut buku induk', 'Belum ditetapkan'],
        ['-', 'Nomor induk siswa (NIS)', $isi($nis)],
        ['-', 'NISN', $isi($b('nisn'))],
        ['-', 'NIK', $isi($b('nik_murid'))],
        ['-', 'Nomor KK', $isi($b('no_kk'))],
        ['-', 'Riwayat kelas tiap tahun ajaran', $riwayatkelasteks],
        ['-', 'Wali kelas tiap tahun ajaran', $walikelasteks],
        ['-', 'Hasil belajar tiap semester', $hasilteks],
        ['-', 'Prestasi (umum)', $isi($b('prestasi'))],
        ['-', 'Pelanggaran dan catatan penting', $catatanteks],
        ['-', 'Nomor ijazah', $isi($b('nomor_ijazah'))],
        ['-', 'Nomor SKHUN', $isi($b('nomor_skhun'))],
        ['-', 'Tracer alumni sesudah lulus', $tracerteks],
        ['-', 'Foto siswa',
            is_readable($CFG->dataroot . '/foto_bukuinduk/' . $userid . '.jpg') ? 'Ada (foto Buku Induk)' : (!empty($user->picture) ? 'Ada (foto profil Moodle)' : 'Belum ada')],
    ]],
];

// ---------- Cetak PDF ----------
if (data_submitted() && optional_param('cetak_pdf', 0, PARAM_INT)) {
    require_sesskey();
    require_once($CFG->libdir . '/pdflib.php');
    $namasekolah = get_config('local_jurnalmengajar', 'nama_sekolah')
        ?: 'SMAN 2 KANDANGAN';
    $tempat = get_config('local_jurnalmengajar', 'tempat_ttd')
        ?: 'Hulu Sungai Selatan';
    $namakepsek = get_config('local_jurnalmengajar', 'nama_kepsek') ?: '';
    $nipkepsek = get_config('local_jurnalmengajar', 'nip_kepsek') ?: '';

    $pdf = new pdf('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('SiM SMAN 2 Kandangan');
    $pdf->SetTitle('Buku Induk ' . $nama);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(15, 12, 15);
    $pdf->SetAutoPageBreak(true, 12);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 7, 'BUKU INDUK SISWA', 0, 1, 'C');
    $pdf->Cell(0, 7, strtoupper($namasekolah), 0, 1, 'C');
    $pdf->Ln(3);
    $baris = function($label, $nilai, $tebal = false) use ($pdf) {
        $pdf->SetFont('helvetica', $tebal ? 'B' : '', 10);
        $tinggi = max(6, $pdf->getNumLines((string)$nilai, 113) * 4.8 + 1.5);
        if ($pdf->GetY() + $tinggi > 282) {
            $pdf->AddPage();
        }
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell(62, $tinggi, $label, 1, 'L', false, 0, $x, $y,
            true, 0, false, true, $tinggi, 'T');
        $pdf->MultiCell(118, $tinggi, (string)$nilai, 1, 'L', false, 0,
            $x + 62, $y, true, 0, false, true, $tinggi, 'T');
        $pdf->SetXY(15, $y + $tinggi);
    };
    foreach ($kelompok as [$judulkelompok, $bariskelompok]) {
        if ($pdf->GetY() + 12 > 282) {
            $pdf->AddPage();
        }
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 7, $judulkelompok, 0, 1);
        foreach ($bariskelompok as [$nomor, $label, $nilai]) {
            $baris($nomor . '. ' . $label, $nilai);
        }
    }
    if ($hasilbelajar) {
        $pdf->Ln(4);
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 7, 'Rincian Hasil Belajar', 0, 1);
        foreach ($hasilbelajar as $semester => $mapel) {
            $baris($semester, implode('; ', array_map(function($n) {
                return $n[0] . ' ' . $n[1];
            }, $mapel)), true);
        }
    }
    if ($catatan) {
        $pdf->Ln(4);
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 7, 'Rincian Pelanggaran dan Catatan', 0, 1);
        foreach ($catatan as [$waktu, $jenis, $teks]) {
            $baris(tanggal_indo($waktu, 'tanggal') . ' — ' . $jenis, $teks);
        }
    }
    if ($pdf->GetY() + 45 > 282) {
        $pdf->AddPage();
    }
    $pdf->Ln(8);
    $pdf->SetFont('helvetica', '', 10);
    $y = $pdf->GetY();
    $pdf->SetXY(120, $y);
    $pdf->Cell(75, 6, $tempat . ', ' . tanggal_indo(time(), 'tanggal'), 0, 1);
    $pdf->SetXY(120, $y + 6);
    $pdf->Cell(75, 6, 'Kepala ' . $namasekolah, 0, 1);
    $pdf->SetXY(120, $y + 30);
    $pdf->Cell(75, 6, $namakepsek, 0, 1);
    $pdf->SetXY(120, $y + 36);
    $pdf->Cell(75, 6, 'NIP ' . $nipkepsek, 0, 1);
    $pdf->Output('buku-induk-' . preg_replace('/[^A-Za-z0-9]+/', '-', $nama)
        . '.pdf', 'D');
    exit;
}

// ---------- Tampilan satu murid ----------
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/buku_induk.php',
    ['userid' => $userid]));
$PAGE->set_title('Buku Induk ' . $nama);
$PAGE->set_heading('Buku Induk Siswa');
echo $OUTPUT->header();
echo jurnalmengajar_alumni_nav('buku_induk.php');
echo $OUTPUT->heading('Buku Induk: ' . s($nama), 3);
if (is_siteadmin()) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/user/profile.php', ['id' => $userid]),
        'Profil Moodle ↗'), 'mb-3');
}
if (is_readable($CFG->dataroot . '/foto_bukuinduk/' . $userid . '.jpg')) {
    echo html_writer::div(html_writer::empty_tag('img', [
        'src' => new moodle_url('/local/jurnalmengajar/foto_bukuinduk.php',
            ['userid' => $userid]),
        'alt' => 'Foto ' . s($nama),
        'style' => 'width:150px;height:auto;border:1px solid #ccc;',
    ]), 'mb-3');
} else if (!empty($user->picture)) {
    $foto = new user_picture($user);
    $foto->size = 100;
    echo html_writer::div($OUTPUT->render($foto), 'mb-3');
} else {
    echo html_writer::div('Foto siswa belum ada.',
        'alert alert-light');
}
if (!$bio) {
    echo html_writer::div('Murid ini belum mengisi biodata, sebagian item kosong.',
        'alert alert-warning');
}
echo html_writer::start_tag('form', ['method' => 'post',
    'action' => new moodle_url('/local/jurnalmengajar/buku_induk.php',
        ['userid' => $userid]), 'class' => 'mb-3']);
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="cetak_pdf" value="1">';
echo '<button class="btn btn-primary" type="submit">🖨️ Cetak PDF</button> ';
echo html_writer::link(new moodle_url('/local/jurnalmengajar/buku_induk.php'),
    '← Kembali ke Daftar', ['class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

foreach ($kelompok as [$judulkelompok, $bariskelompok]) {
    echo $OUTPUT->heading(s($judulkelompok), 4);
    $t = new html_table();
    $t->attributes['class'] = 'table table-bordered table-striped';
    $t->head = ['No', 'Item', 'Isi'];
    foreach ($bariskelompok as [$nomor, $label, $nilai]) {
        $t->data[] = [s($nomor), s($label), nl2br(s($nilai))];
    }
    echo html_writer::start_div('table-responsive');
    echo html_writer::table($t);
    echo html_writer::end_div();
}

if ($hasilbelajar) {
    echo $OUTPUT->heading('Rincian Hasil Belajar', 4);
    foreach ($hasilbelajar as $semester => $mapel) {
        echo html_writer::tag('p', '<strong>' . s($semester) . '</strong>');
        $t = new html_table();
        $t->attributes['class'] = 'table table-bordered table-sm';
        $t->head = ['Mata Pelajaran', 'Nilai'];
        foreach ($mapel as $n) {
            $t->data[] = [s($n[0]), s($n[1])];
        }
        echo html_writer::table($t);
    }
}
if ($catatan) {
    echo $OUTPUT->heading('Rincian Pelanggaran dan Catatan', 4);
    $t = new html_table();
    $t->attributes['class'] = 'table table-bordered table-striped';
    $t->head = ['Tanggal', 'Jenis', 'Catatan'];
    foreach ($catatan as [$waktu, $jenis, $teks]) {
        $t->data[] = [s(tanggal_indo($waktu, 'tanggal')), s($jenis),
            nl2br(s($teks))];
    }
    echo html_writer::start_div('table-responsive');
    echo html_writer::table($t);
    echo html_writer::end_div();
}
echo $OUTPUT->footer();
