<?php
defined('MOODLE_INTERNAL') || die();
// ini lib_notifikasi.php
// membutuhkan fungsi umum plugin
require_once(__DIR__ . '/lib.php');

/**
 * Ambil nomor WA user dari profile field nowa
 */
function get_user_nowa($userid) {
    global $DB;

    $sql = "SELECT d.data
              FROM {user_info_data} d
              JOIN {user_info_field} f ON f.id = d.fieldid
             WHERE d.userid = :userid
               AND f.shortname = :shortname";

    $nowa = $DB->get_field_sql($sql, [
        'userid' => $userid,
        'shortname' => 'nowa'
    ]);

    if (empty($nowa)) {
        return null; // jangan debugging
    }

    return preg_replace('/[^0-9]/', '', $nowa);
}
/**
 * Ambil nomor WA guru penginput jurnal
 */
function get_nomor_guru_penginput($userid) {

    if (empty($userid)) {
        return null;
    }

    return get_user_nowa($userid);
}

/**
 * Ambil nomor wali kelas dari mapping
 */
function get_nomor_wali_kelas($kelas) {
    global $DB;

    if (!is_numeric($kelas)) {
        $kelas = $DB->get_field(
            'cohort',
            'id',
            ['name' => $kelas]
        );
    }

    if (empty($kelas)) {
        return null;
    }

    // Mapping wali kelas bersarang per tahun ajaran sejak 13 Nov 2026:
    // {"2026/2027": {cohortid: userid}}. Pakai helper di lib.php yang
    // paham format baru maupun format lama {cohortid: userid}.
    if (function_exists('jurnalmengajar_get_wali_kelas')) {
        $waliid = jurnalmengajar_get_wali_kelas((int)$kelas);
    } else {
        // Fallback kalau lib.php di server masih lama.
        $json = get_config('local_jurnalmengajar', 'wali_kelas_mapping');
        $mapping = json_decode($json, true);
        $waliid = $mapping[$kelas] ?? null;
    }

    if (empty($waliid)) {
        return null;
    }

    return get_user_nowa($waliid);
}

/**
 * Ambil nomor kepala sekolah dari setting plugin
 */
function get_nomor_kepala_sekolah() {
    $nowa = get_config('local_jurnalmengajar', 'nomor_kepsek');

    if (empty($nowa)) {
        return null;
    }

    // bersihkan selain angka
    return preg_replace('/[^0-9]/', '', $nowa);
}

/**
 * Cek boleh kirim WA atau tidak
 */
function jurnalmengajar_boleh_kirim_wa() {

    $hariIndoList = [
        1=>'Senin',2=>'Selasa',3=>'Rabu',
        4=>'Kamis',5=>'Jumat',6=>'Sabtu',7=>'Minggu'
    ];

$hariSekolah = get_config('local_jurnalmengajar', 'harisekolah');

if (empty($hariSekolah)) {
    $hariSekolah = 'Senin,Selasa,Rabu,Kamis,Jumat';
}

$hariSekolah = array_map('trim', explode(',', $hariSekolah));

    if (!in_array($hariIndoList[(int)date('N')], $hariSekolah)) {
        return false;
    }

    if (jurnalmengajar_cek_libur(date('Y-m-d'))) {
        return false;
    }

    return true;
}

/**
 * Kirim WhatsApp via Wablas.
 *
 * $abaikanlibur = true melewati cek hari libur/bukan hari sekolah
 * (khusus aduan Sekolah Aman yang harus sampai walau libur/malam).
 * Pemanggil lama tanpa parameter ketiga perilakunya tidak berubah.
 * Log hanya mencatat jumlah tujuan dan kode HTTP, tidak pernah isi
 * pesan, nomor, atau nama.
 */
function jurnalmengajar_kirim_wa($tujuan, $pesan, $abaikanlibur = false) {
    global $CFG;

    // Pastikan array
    if (!is_array($tujuan)) {
        $tujuan = [$tujuan];
    }

    // Hapus duplikat
    $tujuan = array_unique($tujuan);

    // Siapkan log
    $logdir = $CFG->dataroot . '/logs';
    if (!file_exists($logdir)) {
        mkdir($logdir, 0755, true);
    }

    $logfile = $logdir . '/wa_debug.log';

    // Cek boleh kirim WA (dilewati bila $abaikanlibur, mis. Sekolah Aman)
    if (!$abaikanlibur && !jurnalmengajar_boleh_kirim_wa()) {
        file_put_contents($logfile,
            date('Y-m-d H:i:s') . " | DIBATALKAN: Hari libur / bukan hari sekolah\n",
            FILE_APPEND
        );
        return false;
    }

    // Ambil config Wablas
    $apikey = get_config('local_jurnalmengajar', 'apikey');
    $secret = get_config('local_jurnalmengajar', 'secretkey');
    $wablas_url = get_config('local_jurnalmengajar', 'wablas_url');

    if (empty($apikey) || empty($secret)) {
        file_put_contents($logfile,
            date('Y-m-d H:i:s') . " | ERROR API KEY\n",
            FILE_APPEND
        );
        return false;
    }

    $token = $apikey . '.' . $secret;
file_put_contents($logfile,
    "----------------------------------------\n" .
    date('Y-m-d H:i:s') . " | Mulai kirim notifikasi\n",
    FILE_APPEND
);
file_put_contents($logfile,
    date('Y-m-d H:i:s') . " | Jumlah tujuan: " . count($tujuan) . "\n", // isi pesan tidak dicatat (audit 24 Des 2026)
    FILE_APPEND
);
$berhasilkirim = 0;
$gagalkirim = 0;
foreach ($tujuan as $nomor) {

    if (empty($nomor)) {
        file_put_contents($logfile,
            date('Y-m-d H:i:s') . " | Nomor kosong, dilewati\n",
            FILE_APPEND
        );
        continue;
    }

    file_put_contents($logfile,
        date('Y-m-d H:i:s') . " | Kirim WA\n",
        FILE_APPEND
    );

    $data = [
        'data' => [[
            'phone' => $nomor,
            'message' => $pesan,
            'secret' => false,
            'priority' => false
        ]]
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
    CURLOPT_URL => $wablas_url,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            "Authorization: $token",
            "Content-Type: application/json"
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data)
    ]);

	$response = curl_exec($ch);
	$error = curl_error($ch);
	$httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

	curl_close($ch);

// Respons Wablas harus benar-benar menyatakan berhasil; kegagalan
// curl, HTTP error, atau status false dari API dicatat sebagai gagal,
// bukan ditelan jadi berhasil.
$respdata = json_decode((string)$response, true);
$apisukses = is_array($respdata)
    && (!isset($respdata['status']) || $respdata['status'] === true);
if (empty($error) && $httpcode >= 200 && $httpcode < 300 && $apisukses) {
    $berhasilkirim++;
} else {
    $gagalkirim++;
}
if (!empty($error)) {
    file_put_contents(
        $logfile,
        date('Y-m-d H:i:s') .
        " | CURL ERROR: $error\n",
        FILE_APPEND
    );
}
        file_put_contents($logfile,
        date('Y-m-d H:i:s') . " | HTTP $httpcode\n",
        FILE_APPEND
    );
}

// Berhasil hanya bila ada yang terkirim dan tidak ada yang gagal.
return $berhasilkirim > 0 && $gagalkirim === 0;
} // <-- PENUTUP fungsi jurnalmengajar_kirim_wa()

/**
 * Ambil template notifikasi
 */
function jm_get_template($kode) {

    $map = [
        'jurnal'           => 'template_jurnal',
        'pembinaan_mapel'  => 'template_pembinaan_mapel',
        'nilai_harian'     => 'template_nilai_harian',
        'guruwali'         => 'template_guru_wali',
        'izinmurid'        => 'template_izin_murid',
        'izinguru'         => 'template_izin_guru',
        'pembinaan'        => 'template_pembinaan',
        'layanan_bk'       => 'template_layanan_bk',
        'reminder_jurnal'  => 'template_reminder_jurnal',
        'rekap_reminder'   => 'template_rekap_reminder',
    ];

    $configkey = $map[$kode] ?? ('template_' . $kode);

    $template = get_config(
        'local_jurnalmengajar',
        $configkey
    );

    return $template ?: '';
}

/**
 * Render template dengan placeholder
 */
function jm_render_template($kode, array $data) {

    $template = jm_get_template($kode);

    if (empty($template)) {
        return '';
    }

    // Hanya kunci placeholder {nama} yang boleh diganti. Kunci polos
    // ('kelas', 'userid', 'pesertaid') hanya untuk resolver tujuan —
    // kalau ikut ke strtr(), kata "kelas" di dalam kalimat template
    // (mis. "Wali kelas sebagai laporan") ikut tertimpa id cohort.
    $placeholders = [];
    foreach ($data as $kunci => $nilai) {
        if (is_string($kunci) && strlen($kunci) > 2 && $kunci[0] === '{' && substr($kunci, -1) === '}') {
            $placeholders[$kunci] = $nilai;
        }
    }

    return strtr($template, $placeholders);
}

/**
 * Kirim notifikasi berdasarkan template
 */
function jm_kirim_template(
    $kode,
    $tujuan,
    array $data
) {

    global $CFG;

    $pesan = jm_render_template(
        $kode,
        $data
    );

	if (empty($pesan)) {

	    file_put_contents(
		$CFG->dataroot . '/logs/wa_debug.log',
		date('Y-m-d H:i:s') .
		" | TEMPLATE KOSONG: $kode\n",
		FILE_APPEND
	    );

	    return false;
	}
    return jurnalmengajar_kirim_wa(
        $tujuan,
        $pesan
    );
}

//preview
function jm_preview_template(
    $kode,
    array $data
) {
    return jm_render_template(
        $kode,
        $data
    );
}

/**
 * Ambil daftar tujuan notifikasi dari config
 */
function jm_get_tujuan_notifikasi($kode) {

    $config = get_config(
        'local_jurnalmengajar',
        'tujuan_' . $kode
    );

    if (empty($config)) {
        return [];
    }

    return array_filter(array_map('trim', explode(',', $config)));
}

/**
 * Mengubah tujuan menjadi daftar nomor WA
 */
function jm_get_nomor_tujuan($kode, array $data = []) {
    global $DB; // Ditambahkan untuk membantu query data Wali Kelas
    
    $nomor = [];
    $tujuan = jm_get_tujuan_notifikasi($kode);

    // Ambil nomor WA guru penginput (jika ada) untuk memblokir notifikasi ke diri sendiri
    $nomor_penginput = '';
    if (!empty($data['userid'])) {
        $nomor_penginput = get_user_nowa($data['userid']);
    }

    foreach ($tujuan as $role) {
        switch ($role) {

            case 'kepsek':
                $wa = get_nomor_kepala_sekolah();
                if ($wa) {
                    $nomor[] = $wa;
                }
                break;

            case 'wakasek_kesiswaan':
                $wa = get_nomor_wakasek_kesiswaan();
                if ($wa) {
                    $nomor[] = $wa;
                }
                break;

            case 'wakasek_kurikulum':
                $wa = get_nomor_wakasek_kurikulum();
                if ($wa) {
                    $nomor[] = $wa;
                }
                break;
            
            case 'walikelas':
                if (!empty($data['kelas'])) {
                    // Cek ID Cohort jika data kelas berupa nama
                    $kelas_cek = $data['kelas'];
                    if (!is_numeric($kelas_cek)) {
                        $kelas_cek = $DB->get_field('cohort', 'id', ['name' => $kelas_cek]);
                    }
                    
                    // Ambil wali kelas via helper lib.php (paham mapping
                    // per tahun ajaran maupun format lama).
                    $walikelas_userid = function_exists('jurnalmengajar_get_wali_kelas')
                        ? jurnalmengajar_get_wali_kelas((int)$kelas_cek)
                        : 0;

                    // Jika guru yang menginput Jurnal adalah Wali Kelas tersebut, lewati (jangan kirim)
                    if (!empty($data['userid']) && !empty($walikelas_userid) && (int)$walikelas_userid === (int)$data['userid']) {
                        break;
                    }

                    $wa = get_nomor_wali_kelas($data['kelas']);
                    if ($wa) {
                        $nomor[] = $wa;
                    }
                }
                break;

            case 'guruwali':
                if (!empty($data['pesertaid'])) {
                    $list = get_nomor_guru_wali($data['pesertaid']);

                    if (!empty($list)) {
                        // Hapus nomor guru penginput dari daftar tujuan Guru Wali (jangan kirim ke diri sendiri)
                        if (!empty($nomor_penginput)) {
                            $list = array_diff($list, [$nomor_penginput]);
                        }
                        $nomor = array_merge($nomor, $list);
                    }
                }
                break;

            case 'gurubk':
                $list = get_nomor_guru_bk();
                if (!empty($list)) {
                    // Jangan kirim ke diri sendiri (guru BK penginput).
                    if (!empty($nomor_penginput)) {
                        $list = array_diff($list, [$nomor_penginput]);
                    }
                    $nomor = array_merge($nomor, $list);
                }
                break;

            case 'guru_penginput':
                if (!empty($nomor_penginput)) {
                    $nomor[] = $nomor_penginput;
                }
                break;

            default:
                break;
        }
    }

    return array_unique(array_filter($nomor));
}

/* ===========================
 * BUILD DATA TEMPLATE
 * =========================== */


function jm_build_data_template(
    string $kode,
    stdClass $record
) {
    global $DB;

    switch ($kode) {

        case 'jurnal':

            $user = $DB->get_record(
                'user',
                ['id' => $record->userid],
                'id,firstname,lastname',
                MUST_EXIST
            );

            $namaguru = !empty($user->lastname)
                ? $user->lastname
                : $user->firstname;

            $kelas = get_nama_kelas($record->kelas);

            $absen = '-';

            $absenarr = json_decode(
                $record->absen ?? '{}',
                true
            );

            if (!empty($absenarr)) {

                $formatted = [];
                $no = 1;

                foreach ($absenarr as $nama => $alasan) {

                    $formatted[] =
                        $no++ . ". {$nama}: {$alasan}";
                }

                $absen = implode(
                    "\n",
                    $formatted
                );
            }

            $sekolah = get_config(
                'local_jurnalmengajar',
                'nama_sekolah'
            ) ?: 'Nama Sekolah';

            return [

                '{guru}'       => $namaguru,
                '{kelas}'      => $kelas,
                '{jamke}'      => $record->jamke,
                '{mapel}'      => $record->matapelajaran,
                '{materi}'     => $record->materi,
                '{aktivitas}'  => $record->aktivitas,
                '{absen}'      => $absen,
                '{keterangan}' => $record->keterangan ?? '-',
                '{tanggal}'    => tanggal_indo(
                    $record->timecreated,
                    'judul'
                ),
                '{jam}'        => tanggal_indo(
                    $record->timecreated,
                    'jam'
                ),
                '{sekolah}'    => $sekolah,

                // dipakai resolver tujuan
                'kelas'  => $record->kelas,
                'userid' => $record->userid
            ];

case 'pembinaan_mapel':

    // Ambil jurnal induk
    $jurnal = $DB->get_record(
        'local_jurnalmengajar',
        ['id' => $record->jurnalid],
        '*',
        MUST_EXIST
    );

    // Guru pengajar
    $guru = $DB->get_record(
        'user',
        ['id' => $jurnal->userid],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    // Murid
    $murid = $DB->get_record(
        'user',
        ['id' => $record->muridid],
        'lastname',
        MUST_EXIST
    );

    return [

        '{waktu}'        => tanggal_indo($jurnal->timecreated),
        '{murid}'        => format_nama_siswa($murid->lastname),
        '{kelas}'        => get_nama_kelas($record->kelas),
        '{mapel}'        => $jurnal->matapelajaran,
        '{guru}'         => $namaguru,
        '{jenis}'        => $record->jenis,
        '{catatan}'      => $record->catatan,
        '{tindaklanjut}' => $record->tindaklanjut,

        // dipakai resolver tujuan
        'kelas'          => $record->kelas,
        'pesertaid'      => json_encode([$record->muridid]),
        'userid'         => $jurnal->userid
    ];
    
case 'nilai_harian':

    $guru = $DB->get_record(
        'user',
        ['id' => $record->userid],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    $rows = json_decode($record->nilaijson ?? '');

    $daftarnilai = '';

    if (is_array($rows) || is_object($rows)) {
        foreach ($rows as $r) {

            if (!is_object($r)) {
                continue;
            }

            $daftarnilai .=
                ($r->no ?? '-') . '. ' .
                ($r->name ?? '-') . ' : ' .
                ($r->nilai ?? '-') . "\n";
        }
    }

    return [

        '{guru}'        => $namaguru,
        '{mapel}'       => $record->mapel,
        '{kelas}'       => $record->kelas,              // nama kelas
        '{judul}'       => $record->judul,
        '{tanggal}'     => tanggal_indo(strtotime($record->tanggal), 'judul'),
        '{daftarnilai}' => trim($daftarnilai),

        // dipakai resolver tujuan
        'kelas'         => $record->cohortid,           // ID cohort
        'userid'        => $record->userid
    ];
case 'izinmurid':

    $siswa = $DB->get_record(
        'user',
        ['id' => $record->userid],
        'lastname',
        MUST_EXIST
    );

    $guru = $DB->get_record(
        'user',
        ['id' => $record->guru_pengajar],
        'firstname,lastname',
        MUST_EXIST
    );

    $pengawas = $DB->get_record(
        'user',
        ['id' => $record->penginput],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    $namapengawas = !empty($pengawas->lastname)
        ? $pengawas->lastname
        : $pengawas->firstname;

    return [

        '{waktu}'     => tanggal_indo($record->timecreated),
        '{nama}'      => format_nama_siswa($siswa->lastname),
        '{kelas}'     => get_nama_kelas($record->kelasid),
        '{guru}'      => $namaguru,
        '{alasan}'    => $record->alasan,
        '{keperluan}' => $record->keperluan,
        '{pengawas}'  => $namapengawas,

        // dipakai resolver tujuan
        'kelas'       => $record->kelasid,
        // penginput (pengawas), bukan murid — untuk blokir kirim ke diri sendiri
        'userid'      => $record->penginput ?? 0
    ];

case 'layanan_bk':

    $guru = $DB->get_record(
        'user',
        ['id' => $record->userid],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    $peserta = json_decode($record->peserta ?? '[]', true);

    if (is_array($peserta) && !empty($peserta)) {

        $peserta = array_map(
            'format_nama_siswa',
            $peserta
        );

        $peserta_str = implode(', ', $peserta);

    } else {

        $peserta_str = '-';
    }

    return [

        '{waktu}'         => tanggal_indo($record->timecreated),
        '{murid}'         => $peserta_str,
        '{kelas}'         => get_nama_kelas($record->kelas),
        '{jenislayanan}'  => $record->jenislayanan,
        '{topik}'         => $record->topik,
        '{tindaklanjut}'  => $record->tindaklanjut,
        '{catatan}'       => $record->catatan,
        '{gurubk}'        => $namaguru,

        // dipakai resolver tujuan
        'kelas'           => $record->kelas,
        'userid'          => $record->userid,

        // dipakai resolver peserta (jika diperlukan)
        'pesertaid'       => $record->pesertaid
    ];
    
case 'pembinaan':

    $guru = $DB->get_record(
        'user',
        ['id' => $record->userid],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    $peserta = json_decode($record->peserta ?? '[]', true);

    if (is_array($peserta) && !empty($peserta)) {

        $peserta = array_map(
            'format_nama_siswa',
            $peserta
        );

        $peserta_str = implode(', ', $peserta);

    } else {

        $peserta_str = '-';
    }

    return [

        '{waktu}'        => tanggal_indo($record->timecreated),
        '{murid}'        => $peserta_str,
        '{kelas}'        => get_nama_kelas($record->kelas),
        '{permasalahan}' => $record->permasalahan,
        '{upaya}'        => $record->tindakan,
        '{gurubk}'       => $namaguru,

        // dipakai resolver tujuan
        'kelas'          => $record->kelas,
        'userid'         => $record->userid,

        // dipakai resolver peserta
        'pesertaid'      => $record->pesertaid
    ];
    
case 'guruwali':

    $murid = $DB->get_record(
        'user',
        ['id' => $record->muridid],
        'lastname',
        MUST_EXIST
    );

    $guru = $DB->get_record(
        'user',
        ['id' => $record->guruid],
        'firstname,lastname',
        MUST_EXIST
    );

    $namaguru = !empty($guru->lastname)
        ? $guru->lastname
        : $guru->firstname;

    $kelas = $record->kelas;

    return [

        '{waktu}'        => tanggal_indo($record->timecreated),
        '{murid}'        => format_nama_siswa($murid->lastname),
        '{kelas}'        => $kelas,
        '{topik}'        => $record->topik,
        '{tindaklanjut}' => $record->tindaklanjut,
        '{keterangan}'   => $record->keterangan,
        '{guruwali}'     => $namaguru,

        // dipakai resolver tujuan
        'kelas'          => $record->kelas,
        'userid'         => $record->guruid ?? 0
    ];

    }

    return [];
}

function jm_kirim_template_auto(
    $kode,
    array $data
) {

    $nomor = jm_get_nomor_tujuan(
        $kode,
        $data
    );

    if (empty($nomor)) {
        return false;
    }

    return jm_kirim_template(
        $kode,
        $nomor,
        $data
    );
}

//fungsi nomor jabatan
function get_nomor_jabatan($configkey) {

    $userid = get_config(
        'local_jurnalmengajar',
        $configkey
    );

    if (empty($userid)) {
        return null;
    }

    return get_user_nowa($userid);
}

// fungsi baru
function get_nomor_wakasek_kesiswaan() {
    return get_nomor_jabatan(
        'wakasek_kesiswaan_userid'
    );
}

function get_nomor_wakasek_kurikulum() {
    return get_nomor_jabatan(
        'wakasek_kurikulum_userid'
    );
}

// get nomor bk
function get_nomor_guru_bk($kelas = null) {

    $json = get_config(
        'local_jurnalmengajar',
        'guru_bk_mapping'
    );

    $mapping = json_decode($json, true);

    if (!is_array($mapping)) {
        return [];
    }

    $nomor = [];

    foreach ($mapping as $userid) {

        $wa = get_user_nowa($userid);

        if (!empty($wa)) {
            $nomor[] = $wa;
        }
    }

    return array_unique($nomor);
}

/**
 * Ambil nomor WA Guru Wali berdasarkan peserta pembinaan
 */
function get_nomor_guru_wali($pesertaid) {
    global $DB;

    // pesertaid disimpan dalam bentuk JSON
    $peserta = json_decode($pesertaid, true);

    if (!is_array($peserta) || empty($peserta)) {
        return [];
    }

    $nomor = [];

    foreach ($peserta as $muridid) {

        $guruid = $DB->get_field(
            'local_jurnalmengajar_guruwali',
            'guruid',
            ['muridid' => (int)$muridid]
        );

        if (empty($guruid)) {
            continue;
        }

        $wa = get_user_nowa($guruid);

        if (!empty($wa)) {
            $nomor[] = $wa;
        }
    }

    return array_unique($nomor);
}

function jm_kirim_rekap_pending($pending, $tanggal) {

    if (empty($pending)) {
        return;
    }

    $isi = "";
    $no  = 1;

    foreach ($pending as $guru) {

        $isi .= $no++ . ". {$guru['lastname']}\n";

        foreach ($guru['kelasjam'] as $kelas => $jam) {

            sort($jam);

            $isi .= "   - {$kelas} jam " .
                implode(',', $jam) . "\n";
        }

        $isi .= "\n";
    }

    $data = [
        '{tanggal}' => $tanggal,
        '{jumlah}'  => count($pending),
        '{daftar}'  => trim($isi)
    ];

    return jm_kirim_template_auto(
        'rekap_reminder',
        $data
    );
}
