<?php

require('../../config.php');
require_login();

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);
require_once(__DIR__ . '/jadwal_asesmen_lib.php');
require_once(__DIR__ . '/lib.php');
jurnalmengajar_log_page_access();

global $USER;

$PAGE->set_url(new moodle_url('/local/jurnalmengajar/jadwal_pengawas_view.php'));
$PAGE->set_context($context);
$PAGE->set_title('Jadwal Pengawas');
//$PAGE->set_heading('Jadwal Pengawas');

/*
=====================================================
FILTER TANGGAL
=====================================================
*/
$tanggal = optional_param('tanggal', date('Y-m-d'), PARAM_TEXT);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
}

/*
=====================================================
LOAD JSON
=====================================================
*/
$jadwalpengawas = [];
$jsonfile = $CFG->dataroot . '/jadwal_pengawas.json';

if (file_exists($jsonfile)) {
    $json = file_get_contents($jsonfile);
    $jadwalpengawas = json_decode($json, true);
}

/*
=====================================================
SESI
=====================================================
*/
$hari =
    strtolower(
        date(
            'l',
            strtotime($tanggal)
        )
    );

if ($hari == 'friday') {

    $mulaipukul =
        get_config(
            'local_jurnalmengajar',
            'asesmen_mulai_jumat'
        ) ?: '07:30';

} else {

    $mulaipukul =
        get_config(
            'local_jurnalmengajar',
            'asesmen_mulai'
        ) ?: '08:00';
}

/*
=====================================================
HARI GELOMBANG (10 Des: X saja, 3 gelombang 35 mnt)
Tanggal terakhir di JSON yang sesinya <= 3,
sementara hari lain 7 sesi, adalah hari gelombang.
=====================================================
*/
$is_gelombang = false;

if (!empty($jadwalpengawas)) {

    $tanggal_terakhir =
        max(array_keys($jadwalpengawas));

    $max_sesi_keseluruhan = 0;

    foreach ($jadwalpengawas as $tgl => $sesi_hari) {

        if (is_array($sesi_hari)) {

            $max_sesi_keseluruhan =
                max(
                    $max_sesi_keseluruhan,
                    max(array_keys($sesi_hari))
                );
        }
    }

    $is_gelombang =
        $tanggal === $tanggal_terakhir
        && !empty($jadwalpengawas[$tanggal])
        && count($jadwalpengawas[$tanggal]) <= 3
        && $max_sesi_keseluruhan > 3;
}

if ($is_gelombang) {

    /*
    =============================================
    GELOMBANG: 35 MENIT PER GELOMBANG (ASAS)
    =============================================
    */

    $sesiasesmen = [];

    $current =
        strtotime($mulaipukul);

    for ($i = 1; $i <= count($jadwalpengawas[$tanggal]); $i++) {

        $mulai =
            date('H:i:s', $current);

        $selesai =
            date(
                'H:i:s',
                strtotime('+35 minutes', $current)
            );

        $sesiasesmen[$i] = [
            'sesi' => $i,
            'mulai' => $mulai,
            'selesai' => $selesai
        ];

        $current =
            strtotime($selesai);
    }

} elseif ($hari == 'friday') {

    /*
    =============================================
    JUMAT: PAKAI JUMLAH + DURASI JUMAT SENDIRI
    (lib hanya baca durasi Sen-Kam kalau tidak
    dikirim lewat parameter ke-2 dan ke-3)
    =============================================
    */

    $jumlahjumat =
        (int)get_config(
            'local_jurnalmengajar',
            'asesmen_jumlah_sesi_jumat'
        ) ?: 7;

    $durasijumat =
        (int)get_config(
            'local_jurnalmengajar',
            'asesmen_durasi_sesi_jumat'
        ) ?: 30;

    $sesiasesmen =
        jurnalmengajar_generate_sesi_asesmen(
            $mulaipukul,
            $jumlahjumat,
            $durasijumat
        );

} else {

    $sesiasesmen =
        jurnalmengajar_generate_sesi_asesmen(
            $mulaipukul
        );
}

function tampil_pengawas($data, $userlogin) {

    if (empty($data) || !is_array($data)) {
        return '-';
    }

    $guru = $data['guru'] ?? '-';
    $username = $data['username'] ?? '';

    if ($username === $userlogin) {
        return '<span style="color:#dc3545;font-weight:bold;">'
            . s($guru)
            . '</span>';
    }

    return s($guru);
}

echo $OUTPUT->header();
echo jurnalmengajar_penilaian_nav('jadwal_pengawas_view.php');

?>

<div class="container-fluid mb-4">
    <h2>Jadwal Pengawas Asesmen</h2>

    <form method="get" id="filterform" class="form-inline my-3">
    <div class="form-group">
        <label for="tanggal" class="mr-2 font-weight-bold">Hari / Tanggal:</label>
        <input 
            type="date" 
            id="tanggal"
            name="tanggal" 
            class="form-control"
            value="<?= s($tanggal); ?>" 
            onchange="document.getElementById('filterform').submit();"
        >
    </div>
</form>

<p class="mt-2 mb-3 text-muted">
    <?= tanggal_indo(strtotime($tanggal), 'judul'); ?>
</p>

    <div class="table-responsive">
        <table class="generaltable table table-striped table-bordered table-hover">
            <thead class="thead-dark">
                <tr>
                    <th scope="col" class="text-center">No</th>
                    <th scope="col">Sesi</th>
                    <th scope="col">Waktu</th>
                    <th scope="col">Ruang 1</th>
                    <th scope="col">Ruang 2</th>
                    <th scope="col">Ruang 3</th>
                </tr>
            </thead>
            <tbody>

            <?php
            $no = 1;

            if (!empty($jadwalpengawas[$tanggal])) {
                foreach ($jadwalpengawas[$tanggal] as $sesi => $ruang) {
                    $waktu = '-';

                    if (!empty($sesiasesmen[$sesi])) {
                        $waktu_mulai = substr($sesiasesmen[$sesi]['mulai'], 0, 5);
                        $waktu_selesai = substr($sesiasesmen[$sesi]['selesai'], 0, 5);
                        $waktu = $waktu_mulai . ' s/d ' . $waktu_selesai;
                    }
                    ?>
                    <tr>
                        <td class="text-center"><?= $no++; ?></td>
                        <td><?= $is_gelombang ? 'Gelombang ' . s($sesi) : s($sesi); ?></td>
                        <td><?= s($waktu); ?></td>
			<td><?= tampil_pengawas($ruang['R1'] ?? null, $USER->username); ?></td>
			<td><?= tampil_pengawas($ruang['R2'] ?? null, $USER->username); ?></td>
			<td><?= tampil_pengawas($ruang['R3'] ?? null, $USER->username); ?></td>
                    </tr>
                    <?php
                }
            } else {
                ?>
                <tr>
                    <td colspan="6" class="text-center text-muted">
                        <em>Tidak ada jadwal pengawas untuk tanggal ini.</em>
                    </td>
                </tr>
                <?php
            }
            ?>
            </tbody>
        </table>
    </div>
</div>

<?php
echo $OUTPUT->footer();
