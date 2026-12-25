<?php

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$context = context_system::instance();

require_capability(
    'local/jurnalmengajar:submit',
    $context
);

$PAGE->set_context($context);

$PAGE->set_url(
    new moodle_url(
        '/local/jurnalmengajar/peserta_tidak_hadir_asesmen.php'
    )
);

$PAGE->set_title(
    'Peserta Tidak Hadir Asesmen'
);

$PAGE->set_heading(
    'Peserta Tidak Hadir Asesmen'
);

echo $OUTPUT->header();
echo jurnalmengajar_penilaian_nav('peserta_tidak_hadir_asesmen.php');

/*
=========================================
FILTER
=========================================
*/

$ftanggal =
    optional_param('tanggal', '', PARAM_TEXT);

$fstatus =
    optional_param('status', '', PARAM_ALPHA);

$fperiode =
    optional_param('periode', '2bulan', PARAM_ALPHANUM);

/*
=========================================
QUERY
=========================================
*/

$where = "
d.status IN ('S','I','A','D')
";

$params = [];

if (
    $ftanggal !== ''
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ftanggal)
) {

    $awaltanggal =
        strtotime($ftanggal);

    if ($awaltanggal !== false) {

        $where .= "
        AND d.tanggal >= :awaltanggal
        AND d.tanggal < :akhirtanggal
        ";

        $params['awaltanggal'] =
            $awaltanggal;

        $params['akhirtanggal'] =
            $awaltanggal + 86400;
    }
}

/*
=========================================
PERIODE OTOMATIS (2 BULAN TERAKHIR)
=========================================
*/

$tanggaldipakai =
    $ftanggal !== ''
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ftanggal)
    && strtotime($ftanggal) !== false;

if (!$tanggaldipakai && $fperiode !== 'semua') {

    $awalbulanini =
        strtotime(date('Y-m-01'));

    $awalbulanlalu =
        strtotime(
            date('Y-m-01', strtotime('-1 month'))
        );

    $awalbulandepan =
        strtotime(
            date('Y-m-01', strtotime('+1 month'))
        );

    if ($fperiode === 'bulanini') {

        $awalperiode = $awalbulanini;
        $akhirperiode = $awalbulandepan;

    } elseif ($fperiode === 'bulanlalu') {

        $awalperiode = $awalbulanlalu;
        $akhirperiode = $awalbulanini;

    } else {

        $awalperiode = $awalbulanlalu;
        $akhirperiode = $awalbulandepan;
    }

    $where .= "
    AND d.tanggal >= :awalperiode
    AND d.tanggal < :akhirperiode
    ";

    $params['awalperiode'] = $awalperiode;
    $params['akhirperiode'] = $akhirperiode;
}

$statusvalid = ['S', 'I', 'A', 'D'];

if (in_array($fstatus, $statusvalid, true)) {

    $where .= "
    AND d.status = :fstatus
    ";

    $params['fstatus'] = $fstatus;
}

$sql = "
SELECT
    CONCAT(
        d.id,
        '_',
        d.userid
    ) AS id,

    d.tanggal,
    d.sesiaktual,

    a.ruang,

    u.lastname,

    c.name AS kelas,

    d.status,

    pu.lastname AS pengawas

FROM
    {local_jurnalmengajar_asesmen_detail} d

JOIN
    {user} u
        ON u.id = d.userid

JOIN
    {local_jurnalmengajar_asesmen} a
        ON a.id = d.asesmenid

LEFT JOIN (
    SELECT
        userid,
        asesmenid,
        MIN(kelasid) AS kelasid
    FROM
        {local_jurnalmengajar_asesmen_peserta}
    GROUP BY
        userid,
        asesmenid
) p
    ON p.userid = d.userid
   AND p.asesmenid = d.asesmenid

LEFT JOIN
    {cohort} c
        ON c.id = p.kelasid

LEFT JOIN
    {user} pu
        ON pu.id = d.pengawasid

WHERE
    $where

ORDER BY
    d.tanggal ASC,
    d.sesiaktual ASC,
    a.ruang ASC,
    u.lastname ASC
";

$rows = $DB->get_recordset_sql(
    $sql,
    $params
);

?>

<form method="get">

    <label>
        Periode
        <select name="periode">
            <option value="2bulan" <?= $fperiode === '2bulan' ? 'selected' : ''; ?>>2 Bulan Terakhir</option>
            <option value="bulanini" <?= $fperiode === 'bulanini' ? 'selected' : ''; ?>>Bulan Ini</option>
            <option value="bulanlalu" <?= $fperiode === 'bulanlalu' ? 'selected' : ''; ?>>Bulan Lalu</option>
            <option value="semua" <?= $fperiode === 'semua' ? 'selected' : ''; ?>>Semua Data</option>
        </select>
    </label>

    &nbsp;

    <label>
        Tanggal
        <input
            type="date"
            name="tanggal"
            value="<?= s($ftanggal); ?>"
        >
    </label>

    &nbsp;

    <label>
        Status
        <select name="status">
            <option value="" <?= $fstatus === '' ? 'selected' : ''; ?>>Semua</option>
            <option value="S" <?= $fstatus === 'S' ? 'selected' : ''; ?>>Sakit</option>
            <option value="I" <?= $fstatus === 'I' ? 'selected' : ''; ?>>Izin</option>
            <option value="A" <?= $fstatus === 'A' ? 'selected' : ''; ?>>Alpa</option>
            <option value="D" <?= $fstatus === 'D' ? 'selected' : ''; ?>>Dispensasi</option>
        </select>
    </label>

    &nbsp;

    <button
        type="submit"
        class="btn btn-primary"
    >
        Tampilkan
    </button>

    <a
        href="peserta_tidak_hadir_asesmen.php"
        class="btn btn-secondary"
    >
        Reset
    </a>

    <br>
    <small>Isi Tanggal untuk melihat satu hari tertentu (mengalahkan Periode).</small>

</form>

<br>

<?php

echo '<table class="table table-bordered table-striped">';

echo '<thead>';

echo '<tr>';

echo '<th width="60">No</th>';

echo '<th>Tanggal</th>';

echo '<th>Sesi</th>';

echo '<th>Ruang</th>';

echo '<th>Nama Murid</th>';

echo '<th>Kelas</th>';

echo '<th>Status</th>';

echo '<th>Pengawas</th>';

echo '</tr>';

echo '</thead>';

echo '<tbody>';

$no = 1;

$ada = false;

foreach ($rows as $r) {

    $ada = true;

    switch ($r->status) {

        case 'S':
            $status = 'Sakit';
            $warna = '#fff3cd';
            break;

        case 'I':
            $status = 'Izin';
            $warna = '#d1ecf1';
            break;

        case 'A':
            $status = 'Alpa';
            $warna = '#f8d7da';
            break;

        case 'D':
            $status = 'Dispensasi';
            $warna = '#d4edda';
            break;

        default:
            $status = $r->status;
            $warna = '#ffffff';
    }

    echo '<tr>';

    echo '<td>' .
        $no++ .
        '</td>';

    echo '<td>' .
        tanggal_indo(
            $r->tanggal,
            'tanggal'
        ) .
        '</td>';

    echo '<td>' .
        $r->sesiaktual .
        '</td>';

    echo '<td>' .
        s($r->ruang) .
        '</td>';

    echo '<td>' .
        s(
            ucwords(
                strtolower(
                    $r->lastname
                )
            )
        ) .
        '</td>';

    echo '<td>' .
        s($r->kelas ?? '-') .
        '</td>';

    echo '<td style="background:' .
        $warna .
        ';font-weight:bold;">' .
        $status .
        '</td>';

    echo '<td>' .
        s($r->pengawas ?? '-') .
        '</td>';

    echo '</tr>';
}

$rows->close();

if (!$ada) {

    echo '<tr>';

    echo '<td colspan="8" class="text-center">';

    echo 'Tidak ada data.';

    echo '</td>';

    echo '</tr>';
}

echo '</tbody>';

echo '</table>';

echo $OUTPUT->footer();
?>
