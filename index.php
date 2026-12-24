<?php
require_once(__DIR__ . '/../../config.php');
//require_once($_SERVER['DOCUMENT_ROOT'] . '/config.php');
require_login();

use local_jurnalmengajar\form\jurnal_form;

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/index.php'));
$PAGE->set_title('Isi Jurnal Mengajar');
$PAGE->set_heading('Jurnal Mengajar');

require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/lib_notifikasi.php');
require_once(__DIR__ . '/jam_pelajaran_lib.php');
require_once(__DIR__ . '/jadwal_acuan_lib.php');
jurnalmengajar_log_page_access();
// ================= JS (Tetap dipertahankan, namun disarankan pindah ke AMD) =================
$PAGE->requires->jquery();
$PAGE->requires->js_init_code(<<<JS
$(document).ready(function() {

    function escHtml(teks) {
        return $('<div>').text(teks == null ? '' : String(teks)).html();
    }

    // Kunci tombol simpan sesudah diklik supaya tidak terkirim dua kali.
    // Hanya dikunci bila isian wajib sudah terisi: bila validasi form
    // menolak kiriman (mis. materi kosong), tombol harus tetap bisa
    // diklik lagi sesudah isian dilengkapi, tanpa memuat ulang halaman.
    $('form').on('submit', function() {
        const wajib = ['kelas', 'jamke', 'matapelajaran', 'materi', 'aktivitas'];
        for (const nama of wajib) {
            const nilai = $(this).find('[name="' + nama + '"]').val();
            if (!$.trim(nilai == null ? '' : String(nilai))) {
                return;
            }
        }
        const tombol = $(this)
            .find('input[type="submit"], button[type="submit"]');
        tombol.prop('disabled', true);
        // Pengaman: bila halaman tidak berpindah (validasi lain menolak),
        // tombol hidup lagi supaya guru tidak terkunci.
        setTimeout(function() { tombol.prop('disabled', false); }, 15000);
    });

    $('input[name="jamke"]').on('input', function () {
        const val = $(this).val();
        const valid = /^(\d+(,\d+)*)?$/.test(val);
        if (!valid) {
            this.setCustomValidity("Isian hanya boleh angka dan koma, misalnya: 2,3");
        } else {
            this.setCustomValidity("");
        }
    });

function loadSiswa(kelas) {

    if (!kelas) {
        return;
    }

    const mapel = $('select[name="matapelajaran"]').val();

    $.get(
        "/local/jurnalmengajar/get_students.php",
        {
            kelas: kelas,
            mapel: mapel
        },
        function(data) {
            $("#absen-area").html(data);
            bindAbsenEvent();
            // Pulihkan centang absen dari isian sebelumnya (mis. sesudah
            // peringatan jurnal dobel), supaya tidak perlu mencentang ulang.
            try {
                const tersimpan = JSON.parse($('input[name="absenid"]').val() || '{}');
                $('.absen-checkbox').each(function() {
                    const alasan = tersimpan[$(this).data('userid')];
                    if (alasan) {
                        $(this).prop('checked', true);
                        $(this).closest('.absen-item')
                            .find('.absen-alasan')
                            .prop('disabled', false).val(alasan);
                    }
                });
            } catch (e) {}
        }
    );
}

    function bindAbsenEvent() {

    $('.absen-checkbox').on('change', function() {

        const parent = $(this).closest('.absen-item');
        const dropdown = parent.find('.absen-alasan');

        if ($(this).is(':checked')) {

            dropdown.prop('disabled', false);

        } else {

            dropdown.prop('disabled', true).val('');
        }

        updateAbsenField();
    });

    $('.absen-alasan').on(
        'change',
        updateAbsenField
    );

}

    function updateAbsenField() {

    const data = {};
    const dataid = {};

    $('.absen-checkbox:checked').each(function() {

        const nama = $(this).data('nama');
        const userid = $(this).data('userid');

        const alasan = $(this)
            .closest('.absen-item')
            .find('.absen-alasan')
            .val();

        if (alasan) {

            data[nama] = alasan;
            dataid[userid] = alasan;
        }
    });

    $('textarea[name="absen"]')
        .val(JSON.stringify(data));

    $('input[name="absenid"]')
        .val(JSON.stringify(dataid));
}

	$('select[name=kelas]').on('change', function() {

	    const kelas = $(this).val();

	    loadSiswa(kelas);
	    loadDropdownMurid(kelas);

	});
	$('select[name="matapelajaran"]').on('change', function() {

    const kelas = $('select[name="kelas"]').val();

    loadSiswa(kelas);

});

function loadDropdownMurid(kelas) {

    if (!kelas) {
        return;
    }

    $.get(
        "/local/jurnalmengajar/get_students_dropdown.php",
        {kelas: kelas},
        function(data) {

            $('select[name="murid_pembinaan"]').html(data);

        }
    );
}

let daftarPembinaan = [];

$('#tambah-pembinaan').on('click', function() {

    const muridid = $('select[name="murid_pembinaan"]').val();
    const murid = $('select[name="murid_pembinaan"] option:selected').text();

    const jenis = $('select[name="jenis_pembinaan"]').val();
    const jenisText = $('select[name="jenis_pembinaan"] option:selected').text();

    const catatan = $('textarea[name="catatan_pembinaan"]').val();
    const tindaklanjut = $('textarea[name="tindaklanjut_pembinaan"]').val();

    if (!muridid) {
        alert('Pilih murid terlebih dahulu');
        return;
    }

    if (!jenis) {
        alert('Pilih jenis pembinaan');
        return;
    }

    daftarPembinaan.push({
        muridid: muridid,
        murid: murid,
        jenis: jenis,
        catatan: catatan,
        tindaklanjut: tindaklanjut
    });

    $('input[name="pembinaanjson"]')
        .val(JSON.stringify(daftarPembinaan));

    let html = '';

    daftarPembinaan.forEach(function(item, index) {

        html += '<div style="margin-bottom:10px;">';
        html += '<strong>' + (index + 1) + '. ' + escHtml(item.murid) + '</strong><br>';
        html += 'Jenis: ' + escHtml(item.jenis) + '<br>';
        html += 'Catatan: ' + escHtml(item.catatan) + '<br>';
        html += 'Tindak lanjut: ' + escHtml(item.tindaklanjut);
        html += '</div><hr>';
    });

    $('#daftar-pembinaan').html(html);

    $('textarea[name="catatan_pembinaan"]').val('');
    $('textarea[name="tindaklanjut_pembinaan"]').val('');
});

    try {
        const awal = JSON.parse($('input[name="pembinaanjson"]').val() || '[]');
        if (Array.isArray(awal) && awal.length) {
            daftarPembinaan = awal;
            let html = '';
            daftarPembinaan.forEach(function(item, index) {
                html += '<div style="margin-bottom:10px;">';
                html += '<strong>' + (index + 1) + '. ' + escHtml(item.murid) + '</strong><br>';
                html += 'Jenis: ' + escHtml(item.jenis) + '<br>';
                html += 'Catatan: ' + escHtml(item.catatan) + '<br>';
                html += 'Tindak lanjut: ' + escHtml(item.tindaklanjut);
                html += '</div><hr>';
            });
            $('#daftar-pembinaan').html(html);
        }
    } catch (e) {}

    const kelasawal = $('select[name=kelas]').val();

	loadSiswa(kelasawal);
	loadDropdownMurid(kelasawal);

});
JS);

// ================= ISI OTOMATIS DARI JADWAL MENGAJAR =================
// Kelas, jam ke, dan mapel diisi dari jadwal mengajar guru yang login,
// diurutkan sebagai antrean: blok terawal hari ini yang sudah waktunya
// (sedang berjalan atau sudah lewat) dan belum ada jurnalnya. Sesudah
// blok itu disimpan, membuka halaman lagi memunculkan blok berikutnya
// yang belum ada jurnalnya. Bila semua blok yang sudah waktunya sudah
// ada jurnalnya, dipakai blok yang sedang berjalan/terakhir lewat.
// Tetap bisa diganti manual. Mapel hanya diisi bila namanya ada di
// daftar mapel form.
$isiotomatis = null;
$namahariini = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
                5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'][(int)date('N')];
$rentangjam = jurnalmengajar_generate_jam_hari($namahariini);
if ($rentangjam) {
    $jadwalhariini = [];
    foreach (jurnalmengajar_get_jadwal_acuan() as $j) {
        if ((int)$j['userid'] === (int)$USER->id && $j['hari'] === $namahariini) {
            $jadwalhariini[(int)$j['jamke']] = $j;
        }
    }
    if ($jadwalhariini) {
        $sekarang = time();
        $jamsekarang = 0;
        $jamterakhirlewat = 0;
        foreach ($rentangjam as $nomor => $rentang) {
            $mulai = strtotime(date('Y-m-d') . ' ' . $rentang['mulai']);
            $selesai = strtotime(date('Y-m-d') . ' ' . $rentang['selesai']);
            if ($sekarang >= $mulai && $sekarang < $selesai) {
                $jamsekarang = (int)$nomor;
            }
            if ($sekarang >= $selesai) {
                $jamterakhirlewat = (int)$nomor;
            }
        }
        // Pecah jadwal hari ini menjadi blok-blok jam berurutan dengan
        // kelas dan mapel yang sama, urut dari jam paling awal.
        $blokblok = [];
        $jamurut = array_keys($jadwalhariini);
        sort($jamurut);
        foreach ($jamurut as $n) {
            $j = $jadwalhariini[$n];
            $terakhir = end($blokblok);
            if ($terakhir && $terakhir['akhir'] === $n - 1
                    && $terakhir['kelas'] === $j['kelas']
                    && $terakhir['mapel'] === $j['mapel']) {
                $blokblok[count($blokblok) - 1]['akhir'] = $n;
            } else {
                $blokblok[] = ['awal' => $n, 'akhir' => $n,
                               'kelas' => $j['kelas'], 'mapel' => $j['mapel']];
            }
        }
        // Jurnal guru ini yang sudah tersimpan hari ini.
        $jurnalhariini = $DB->get_records_select('local_jurnalmengajar',
            'userid = ? AND timecreated >= ? AND timecreated < ?',
            [$USER->id, strtotime(date('Y-m-d')),
             strtotime(date('Y-m-d') . ' +1 day')], '', 'id, kelas, jamke');
        $sudahjurnal = function($b) use ($DB, $jurnalhariini) {
            $cohortid = $DB->get_field('cohort', 'id', ['name' => $b['kelas']]);
            if (!$cohortid) {
                return false;
            }
            foreach ($jurnalhariini as $jr) {
                if ((int)$jr->kelas !== (int)$cohortid) {
                    continue;
                }
                $jamjurnal = array_map('intval', explode(',', $jr->jamke));
                // Blok dianggap sudah dijurnal bila ada jamnya yang
                // tumpang tindih dengan jurnal kelas yang sama hari ini.
                if (array_intersect($jamjurnal, range($b['awal'], $b['akhir']))) {
                    return true;
                }
            }
            return false;
        };
        // Antrean: blok terawal yang sudah waktunya dan belum dijurnal.
        $bataswaktu = max($jamsekarang, $jamterakhirlewat);
        $blok = null;
        $sisablok = 0;
        foreach ($blokblok as $b) {
            if ($b['awal'] <= $bataswaktu && !$sudahjurnal($b)) {
                $sisablok++;
                if ($blok === null) {
                    $blok = $b;
                }
            }
        }
        if ($blok === null) {
            // Semua blok yang sudah waktunya sudah dijurnal (atau belum
            // ada yang mulai): blok yang sedang berjalan, atau blok
            // terakhir yang sudah lewat, atau blok pertama hari ini.
            $jamacuan = 0;
            if ($jamsekarang && isset($jadwalhariini[$jamsekarang])) {
                $jamacuan = $jamsekarang;
            } else {
                $kandidat = array_filter($jamurut,
                    function($n) use ($jamterakhirlewat) { return $n <= $jamterakhirlewat; });
                $jamacuan = $kandidat ? max($kandidat) : min($jamurut);
            }
            foreach ($blokblok as $b) {
                if ($jamacuan >= $b['awal'] && $jamacuan <= $b['akhir']) {
                    $blok = $b;
                    break;
                }
            }
        }
        $awal = $blok['awal'];
        $akhir = $blok['akhir'];
        $cohortid = $DB->get_field('cohort', 'id', ['name' => $blok['kelas']]);
        if ($cohortid) {
            $daftar = get_config('local_jurnalmengajar', 'mapel_list');
            $mapelvalid = $daftar
                ? array_map('trim', explode(',', $daftar))
                : ['Fisika', 'Matematika', 'Bahasa Indonesia'];
            $isiotomatis = (object)[
                'kelas' => (int)$cohortid,
                'namakelas' => $blok['kelas'],
                'jamke' => implode(',', range($awal, $akhir)),
                'matapelajaran' => in_array($blok['mapel'], $mapelvalid, true)
                    ? $blok['mapel'] : '',
                'mapeljadwal' => $blok['mapel'],
                'sisablok' => $sisablok,
            ];
        }
    }
}

// ================= FORM =================
$mform = new jurnal_form();
$peringatan = '';
if ($isiotomatis && !$mform->is_submitted()) {
    $mform->set_data([
        'kelas' => $isiotomatis->kelas,
        'jamke' => $isiotomatis->jamke,
        'matapelajaran' => $isiotomatis->matapelajaran,
    ]);
}

// ================= PROSES SIMPAN =================
if ($mform->is_cancelled()) {
    redirect(new moodle_url('/my'));

} else if ($data = $mform->get_data()) {

    // Validasi jam ke: angka 1-11, urut, tanpa kembar.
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

    // Validasi kelas dan mapel.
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

    // Murid tidak hadir dan murid pembinaan harus anggota kelas itu,
    // alasan dan jenis pembinaan harus dari daftar resmi.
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

    // Anti jurnal dobel: guru, kelas, jam, dan mapel yang sama hari ini.
    $awalhari = strtotime(date('Y-m-d') . ' 00:00:00');
    $sudahada = $DB->record_exists_select('local_jurnalmengajar',
        'userid = ? AND kelas = ? AND jamke = ? AND matapelajaran = ?
         AND timecreated >= ? AND timecreated < ?',
        [$USER->id, (int)$data->kelas, $data->jamke, $data->matapelajaran,
         $awalhari, $awalhari + 86400]);
    if ($sudahada && optional_param('confirmdup', 0, PARAM_INT) !== 1) {
        $peringatan = 'Jurnal kelas ' . get_nama_kelas((int)$data->kelas)
            . ' jam ' . $data->jamke . ' ' . $data->matapelajaran
            . ' sudah pernah Guru simpan hari ini. Bila ini memang jurnal'
            . ' lain, klik Simpan Jurnal sekali lagi.';
        $mform->set_data($data);
        $data = null;
    }
}

if (!empty($data)) {

$now = time();

    $record = new stdClass();
    $record->userid = $USER->id;

    // Nomor otomatis
    $last = $DB->get_record_sql("
        SELECT MAX(nomor) AS maxnomor
        FROM {local_jurnalmengajar}
        WHERE userid = ?
    ", [$USER->id]);

    $record->nomor = ($last && $last->maxnomor) ? $last->maxnomor + 1 : 1;

    $record->kelas = (int)$data->kelas;
    $record->jamke = $data->jamke;
    $record->matapelajaran = $data->matapelajaran;
    $record->materi = $data->materi;
    $record->aktivitas = $data->aktivitas;
    $record->absen = jurnalmengajar_absen_nama_json($data->absenid ?? '{}');
    $record->absenid = $data->absenid ?? '{}';
    $record->keterangan = $data->keterangan ?: '-';
    $record->timecreated = $now;

    // Simpan ke database
$jurnalid = $DB->insert_record(
    'local_jurnalmengajar',
    $record
);

$namaguru = !empty($USER->lastname)
    ? $USER->lastname
    : $USER->firstname;

$kelas = get_nama_kelas($record->kelas);

$pembinaan = json_decode(
    $data->pembinaanjson ?? '[]',
    true
);

if (!empty($pembinaan)) {

    foreach ($pembinaan as $p) {

        $pb = new stdClass();

        $pb->jurnalid = $jurnalid;
        $pb->userid = $USER->id;

        $pb->muridid = (int)$p['muridid'];

        $pb->kelas = (int)$data->kelas;

        $pb->jenis = $p['jenis'] ?? '';
        $pb->catatan = $p['catatan'] ?? '';
        $pb->tindaklanjut = $p['tindaklanjut'] ?? '';

$pb->timecreated  = $now;
$pb->timemodified = $now;

        $DB->insert_record(
            'local_jurnalmengajar_pembinaanmapel',
            $pb
        );
        // Nama murid
$murid = $DB->get_record(
    'user',
    ['id' => $pb->muridid],
    'lastname',
    MUST_EXIST
);

$datawa = [
    '{waktu}' => tanggal_indo($now),
    '{murid}'        => format_nama_siswa($murid->lastname),
    '{kelas}' => $kelas,
    '{mapel}'        => $record->matapelajaran,
    '{guru}'         => $namaguru,
    '{jenis}'        => $pb->jenis,
    '{catatan}'      => $pb->catatan,
    '{tindaklanjut}' => $pb->tindaklanjut,

    // data internal
    'kelas'     => $pb->kelas,
    'pesertaid' => json_encode([$pb->muridid]),
    'userid'    => $USER->id
];

$hasilwa = jm_kirim_template_auto(
        'pembinaan_mapel',
        $datawa
    );
    // Hari libur WA memang sengaja tidak dikirim, itu bukan kegagalan.
    $wagagal = (jurnalmengajar_boleh_kirim_wa() && !$hasilwa)
        || ($wagagal ?? false);

    }
}

// ================= KIRIM NOTIF WA =================
$kelasid = $record->kelas ?? null;

if ($kelasid) {

    $jamke      = $record->jamke ?? '-';
    $mapel      = $record->matapelajaran ?? '-';
    $materi     = $record->materi ?? '-';
    $aktivitas  = $record->aktivitas ?? '-';

    $absenjson = $record->absen ?? '{}';
    $absenarr  = json_decode($absenjson, true);

    $absen = '-';

    if (!empty($absenarr)) {

        $formatted = [];
        $no = 1;

        foreach ($absenarr as $nama => $alasan) {
            $formatted[] = $no++ . ". {$nama}: {$alasan}";
        }

        $absen = implode("\n", $formatted);
    }

    $keterangan = $record->keterangan ?? '-';
    $sekolah = get_config('local_jurnalmengajar', 'nama_sekolah') ?: 'Nama Sekolah';

    $tanggal = tanggal_indo($now, 'judul');
    $jam     = tanggal_indo($now, 'jam');

    $datawa = [
        '{guru}'       => $namaguru,
        '{kelas}'      => $kelas,
        '{jamke}'      => $jamke,
        '{mapel}'      => $mapel,
        '{materi}'     => $materi,
        '{aktivitas}'  => $aktivitas,
        '{absen}'      => $absen,
        '{keterangan}' => $keterangan,
        '{tanggal}'    => $tanggal,
        '{jam}'        => $jam,
        '{sekolah}'    => $sekolah,

        // Data internal
        'kelas'  => $kelasid,
        'userid' => $USER->id
    ];

    $hasilwa = jm_kirim_template_auto(
        'jurnal',
        $datawa
    );
    $wagagal = (jurnalmengajar_boleh_kirim_wa() && !$hasilwa)
        || ($wagagal ?? false);
}
    if (!empty($wagagal)) {
        redirect(
            new moodle_url('/local/jurnalmengajar/index.php'),
            '⚠️ Jurnal tersimpan, tetapi notifikasi WhatsApp gagal terkirim.'
                . ' Periksa nomor tujuan atau hubungi admin.',
            5,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    redirect(
        new moodle_url('/local/jurnalmengajar/index.php'),
        '✅ Jurnal berhasil disimpan. Cek Riwayat Jurnal di bawah.',
        2
    );
}

//$PAGE->requires->js_call_amd('local_jurnalmengajar/absen', 'init');

// ================= TAMPILAN MCOODLE =================
echo $OUTPUT->header();

// CSS khusus halaman ini (tampilan saja, tidak menyentuh fungsi/form/JS)
$jurnal_css = '
.jurnal-hero{background:linear-gradient(135deg,#155e75 0%,#2a9d8f 100%);border-radius:16px;color:#fff;padding:22px 26px;margin-bottom:20px;box-shadow:0 6px 18px rgba(21,94,117,.25);}
.jurnal-hero-title{font-size:1.5rem;font-weight:700;color:#fff;line-height:1.2;}
.jurnal-hero p{margin:6px 0 0;opacity:.92;}
.jurnal-card{border:0;border-radius:16px;box-shadow:0 4px 16px rgba(0,0,0,.08);overflow:hidden;}
.jurnal-card .card-body{padding:26px;}
.jurnal-card .col-form-label,.jurnal-card label{font-weight:600;}
.jurnal-card .form-control:focus{border-color:#2a9d8f;box-shadow:0 0 0 .2rem rgba(42,157,143,.25);}
#absen-area .absen-item{border-radius:10px;padding:8px 10px;}
#absen-area .absen-item:hover{background:#f0f7f5;}
#absen-area .absen-checkbox{width:18px;height:18px;accent-color:#2a9d8f;}
#absen-area .absen-alasan{border-radius:8px;}
.jurnal-section{display:flex;align-items:center;gap:10px;margin:28px 0 14px;}
.jurnal-section h3{margin:0;font-weight:700;}
.jurnal-count{background:#e6f4f1;color:#155e75;border-radius:999px;padding:2px 12px;font-size:.85rem;font-weight:600;}
.jurnal-riwayat{border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.08);}
.jurnal-riwayat thead th{background:#155e75;color:#fff;border:0;font-weight:600;white-space:nowrap;}
.jurnal-riwayat tbody tr:hover{background:#f0f7f5;}
.jurnal-nav .btn{border-radius:999px;padding:8px 20px;}
';
echo html_writer::tag('style', $jurnal_css);

// Banner judul + tanggal hari ini
echo html_writer::start_div('jurnal-hero');
echo html_writer::tag('div', 'Input Jurnal Mengajar', ['class' => 'jurnal-hero-title']);
echo html_writer::tag('p', tanggal_indo(time(), 'judul') . ' — Catat materi, aktivitas, dan kehadiran murid hari ini.');
echo html_writer::end_div();

if ($isiotomatis && !$mform->is_submitted()) {
    echo html_writer::div(
        'Terisi otomatis dari jadwal mengajar: kelas '
        . s($isiotomatis->namakelas) . ' jam ' . s($isiotomatis->jamke)
        . ($isiotomatis->matapelajaran
            ? ' ' . s($isiotomatis->matapelajaran)
            : ' (mapel ' . s($isiotomatis->mapeljadwal)
              . ' tidak ada di daftar mapel form, pilih manual)')
        . ($isiotomatis->sisablok > 1
            ? '. Ini blok terawal hari ini yang belum ada jurnalnya, masih ada '
              . (int)$isiotomatis->sisablok
              . ' blok yang belum dijurnal; sesudah disimpan, blok berikutnya muncul sendiri'
            : '')
        . '. Bisa diganti manual bila tidak sesuai.',
        'alert alert-info');
}
if ($peringatan) {
    echo html_writer::div('⚠️ ' . s($peringatan), 'alert alert-warning');
    // Kiriman berikutnya dianggap konfirmasi jurnal dobel.
    $PAGE->requires->js_init_code(
        "$('form').append('<input type=\"hidden\" name=\"confirmdup\" value=\"1\">');");
}

// Form ditaruh di dalam Card Bootstrap agar lebih rapi & fokus
echo html_writer::start_div('card jurnal-card mb-4');
echo html_writer::start_div('card-body');
$mform->display();
echo html_writer::end_div();
echo html_writer::end_div();

// ================= SECTION RIWAYAT =================
$sql = "SELECT * FROM {local_jurnalmengajar} WHERE userid = :userid ORDER BY id DESC LIMIT 7";
$params = ['userid' => $USER->id];
$entries = $DB->get_records_sql($sql, $params);

echo html_writer::start_div('jurnal-section');
echo html_writer::tag('h3', '📚 Riwayat Jurnal Saya');
echo html_writer::tag('span', count($entries) . ' entri terakhir', ['class' => 'jurnal-count']);
echo html_writer::end_div();

if ($entries) {
    // Penambahan class 'table-responsive' agar aman dibuka di HP
    echo html_writer::start_div('table-responsive jurnal-riwayat');
    echo html_writer::start_tag('table', ['class' => 'table table-striped table-hover generaltable mb-0']);
    echo html_writer::start_tag('thead'); // Warna header diatur CSS .jurnal-riwayat
    echo html_writer::start_tag('tr');
    echo html_writer::tag('th', '#', ['scope' => 'col', 'style' => 'width: 5%;']);
    echo html_writer::tag('th', 'Kelas', ['scope' => 'col']);
    echo html_writer::tag('th', 'Jam Ke', ['scope' => 'col']);
    echo html_writer::tag('th', 'Mapel', ['scope' => 'col']);
    echo html_writer::tag('th', 'Materi', ['scope' => 'col']);
    echo html_writer::tag('th', 'Absen', ['scope' => 'col', 'class' => 'd-none d-md-table-cell']);
    echo html_writer::tag('th', 'Waktu', ['scope' => 'col']);
    echo html_writer::tag('th', 'Aksi', ['scope' => 'col', 'class' => 'text-center']);
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');

    $no = 1;
    foreach ($entries as $e) {
        $absendata = json_decode($e->absen, true);
        $absentext = '';

        if (is_array($absendata)) {
            foreach ($absendata as $nama => $alasan) {
                $absentext .= "$nama ($alasan), ";
            }
            $absentext = rtrim($absentext, ', ');
        } else {
            $absentext = $e->absen;
        }

        $namakelas = get_nama_kelas($e->kelas);
        $editurl = new moodle_url('/local/jurnalmengajar/edit.php', ['id' => $e->id]);
        
        // Tombol edit dengan style Bootstrap primary kecil (btn-sm) + Icon Pensil
        $editicon = $OUTPUT->pix_icon('t/edit', 'Edit');
        $editlink = html_writer::link($editurl, $editicon . ' Edit', ['class' => 'btn btn-outline-primary btn-sm']);

        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', $no++);
        echo html_writer::tag('td', html_writer::tag('span', s($namakelas), ['class' => 'badge badge-primary']));
        echo html_writer::tag('td', s($e->jamke));
        echo html_writer::tag('td', s($e->matapelajaran));
        echo html_writer::tag('td', s(shorten_text($e->materi, 30)), ['title' => $e->materi]);
        echo html_writer::tag('td', $absentext ? s(shorten_text($absentext, 25)) : '-', ['title' => $absentext, 'class' => 'd-none d-md-table-cell']);
        echo html_writer::tag('td', html_writer::tag('small', tanggal_indo($e->timecreated)));
        echo html_writer::tag('td', $editlink, ['class' => 'text-center']);
        echo html_writer::end_tag('tr');
    }

    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div(); // close table-responsive

} else {
    echo html_writer::div('📭 Belum ada riwayat jurnal.', 'alert alert-info shadow-sm');
}

// ================= TOMBOL NAVIGASI BAWAH =================
// Menggunakan utilitas flexbox d-flex Bootstrap untuk perataan tombol
echo html_writer::start_div('jurnal-nav d-flex justify-content-between align-items-center mt-4 mb-5');

echo html_writer::link(
    '#',
    '<i class="fa fa-arrow-left"></i> Kembali',
    [
        'class' => 'btn btn-secondary',
        'onclick' => 'history.back(); return false;'
    ]
);

echo html_writer::link(
    new moodle_url('/local/jurnalmengajar/riwayat_jurnal.php'),
    '📚 Riwayat Jurnal Bulanan',
    ['class' => 'btn btn-primary shadow-sm']
);

echo html_writer::end_div();

echo $OUTPUT->footer();
