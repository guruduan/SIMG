<?php

require_once(__DIR__ . '/../../config.php');
require_login();

$context = context_system::instance();

require_capability(
    'local/jurnalmengajar:submit',
    $context
);

$PAGE->set_context($context);

$PAGE->set_url(
    new moodle_url(
        '/local/jurnalmengajar/riwayat_berita_acara.php'
    )
);

$PAGE->set_title('Riwayat Berita Acara');

$PAGE->set_heading('Riwayat Berita Acara');

require_once(__DIR__ . '/lib.php');

echo $OUTPUT->header();
echo jurnalmengajar_penilaian_nav('riwayat_berita_acara.php');

echo $OUTPUT->heading(
    'Riwayat Berita Acara Asesmen'
);

/*
=========================================
BATASI SAMPAI HARI INI
=========================================
*/

$hariini = strtotime(date('Y-m-d'));

$tanggalterakhir = $DB->get_field_sql("
    SELECT MAX(tanggal)
    FROM {local_jurnalmengajar_asesmen_jadwal}
");

$tanggalfilter = optional_param('tanggal', 0, PARAM_INT);

$wheres = [];
$params = [];

if ($tanggalterakhir && $hariini <= $tanggalterakhir) {

    $wheres[] = 'j.tanggal <= :hariini';
    $params['hariini'] = $hariini;
}

if ($tanggalfilter) {

    $wheres[] = 'j.tanggal = :tanggalfilter';
    $params['tanggalfilter'] = $tanggalfilter;
}

$where = $wheres ? 'WHERE ' . implode(' AND ', $wheres) : '';

/*
=========================================
FILTER TANGGAL
=========================================
*/

$tanggalopsi = $DB->get_records_sql("
    SELECT DISTINCT tanggal
    FROM {local_jurnalmengajar_asesmen_jadwal}
    WHERE tanggal <= :hariini
    ORDER BY tanggal
", ['hariini' => $hariini]);

echo '<form method="get" class="form-inline my-3">';

echo '<label class="mr-2 font-weight-bold">Tanggal:</label>';

echo '<select name="tanggal" class="form-control mr-2" onchange="this.form.submit()">';

echo '<option value="0">-- Semua tanggal --</option>';

foreach ($tanggalopsi as $t) {

    $selected = ($tanggalfilter == $t->tanggal) ? ' selected' : '';

    echo '<option value="' . $t->tanggal . '"' . $selected . '>';

    echo tanggal_indo($t->tanggal, 'tanggal');

    echo '</option>';
}

echo '</select>';

echo '<button type="submit" class="btn btn-primary">Tampilkan</button>';

echo '</form>';

/*
=========================================
QUERY DATA RIWAYAT
=========================================
*/

$sql = "
SELECT
    CONCAT(
        a.id,
        '_',
        j.tanggal,
        '_',
        j.sesiaktual
    ) AS id,

    a.id AS asesmenid,

    a.namaasesmen,
    a.ruang,

    j.tanggal,
    j.sesiaktual,

    MIN(d.pengawasid) AS pengawasid,
    MIN(u.lastname) AS pengawas

FROM
    {local_jurnalmengajar_asesmen} a

JOIN
    {local_jurnalmengajar_asesmen_jadwal} j
        ON j.asesmenid = a.id

LEFT JOIN
    {local_jurnalmengajar_asesmen_detail} d
        ON d.asesmenid = a.id
       AND d.tanggal = j.tanggal
       AND d.sesiaktual = j.sesiaktual

LEFT JOIN
    {user} u
        ON u.id = d.pengawasid

$where

GROUP BY
    a.id,
    j.tanggal,
    j.sesiaktual

ORDER BY
    j.tanggal ASC,
    a.ruang ASC,
    j.sesiaktual ASC
";

$rows = $DB->get_records_sql(
    $sql,
    $params
);

/*
=========================================
REKAP SEKALIGUS (1 QUERY, BUKAN 5 PER BARIS)
=========================================
*/

$rekapmap = [];

$rekaps = $DB->get_records_sql("
    SELECT
        CONCAT(
            asesmenid,
            '_',
            tanggal,
            '_',
            sesiaktual
        ) AS id,
        COUNT(DISTINCT CASE WHEN status = 'H' THEN userid END) AS hadir,
        COUNT(DISTINCT CASE WHEN status = 'S' THEN userid END) AS sakit,
        COUNT(DISTINCT CASE WHEN status = 'I' THEN userid END) AS izin,
        COUNT(DISTINCT CASE WHEN status = 'A' THEN userid END) AS alpa,
        COUNT(DISTINCT CASE WHEN status = 'D' THEN userid END) AS dispensasi
    FROM {local_jurnalmengajar_asesmen_detail}
    GROUP BY asesmenid, tanggal, sesiaktual
");

foreach ($rekaps as $rk) {
    $rekapmap[$rk->id] = $rk;
}

/*
=========================================
SESI TERBANYAK (UNTUK LABEL GELOMBANG)
=========================================
*/

$maxsesi = 0;

foreach ($rows as $r) {
    if ($r->sesiaktual > $maxsesi) {
        $maxsesi = $r->sesiaktual;
    }
}

echo '<table class="table table-bordered table-striped">';

echo '<tr>';

echo '<th width="60">No</th>';

echo '<th>Tanggal</th>';

echo '<th>Sesi</th>';

echo '<th>Ruang</th>';

echo '<th>Hadir</th>';

echo '<th>Sakit</th>';

echo '<th>Izin</th>';

echo '<th>Alpa</th>';

echo '<th>Dispensasi</th>';

echo '<th>Pengawas</th>';

echo '<th>Download</th>';

echo '</tr>';

$no = 1;

foreach ($rows as $r) {

    $style = '';

    if (
        !empty($r->pengawasid) &&
        (int)$r->pengawasid === (int)$USER->id
    ) {
        $style = ' style="background:#eb7734;font-weight:bold;"';
    }

    echo '<tr' . $style . '>';

    $rek = $rekapmap[$r->id] ?? null;

    $hadir      = $rek ? (int)$rek->hadir : 0;
    $sakit      = $rek ? (int)$rek->sakit : 0;
    $izin       = $rek ? (int)$rek->izin : 0;
    $alpa       = $rek ? (int)$rek->alpa : 0;
    $dispensasi = $rek ? (int)$rek->dispensasi : 0;

   echo '<td>' .
    $no++ .
    '</td>';
    echo '<td>' .
        tanggal_indo($r->tanggal, 'tanggal') .
        '</td>';

    $isgelombang = (
        $tanggalterakhir &&
        $r->tanggal == $tanggalterakhir &&
        $maxsesi > 3 &&
        $r->sesiaktual <= 3
    );

    echo '<td>' .
        ($isgelombang ? 'Gelombang ' . $r->sesiaktual : $r->sesiaktual) .
        '</td>';

    echo '<td>' .
    s($r->ruang) .
    '</td>';

	echo '<td>' . $hadir . '</td>';

	echo '<td>' . $sakit . '</td>';

	echo '<td>' . $izin . '</td>';

	echo '<td>' . $alpa . '</td>';
	
	echo '<td>' . $dispensasi . '</td>';

	echo '<td>' .
    s($r->pengawas ?? '-') .
    '</td>';

echo '<td>';

echo html_writer::link(
    new moodle_url(
        '/local/jurnalmengajar/export_berita_acara_pdf.php',
        [
            'tanggal'    => $r->tanggal,
            'sesiaktual' => $r->sesiaktual,
            'ruang'      => $r->ruang
        ]
    ),
    '📄 PDF',
    [
        'target' => '_blank'
    ]
);

echo '</td>';
    echo '</tr>';

}

echo '</table>';

echo $OUTPUT->footer();
