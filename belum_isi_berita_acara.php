<?php

require('../../config.php');
require_login();

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);
require_once(__DIR__ . '/jadwal_asesmen_lib.php');
require_once(__DIR__ . '/lib.php');

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/belum_isi_berita_acara.php'));
$PAGE->set_title('Belum Mengisi Berita Acara');
$PAGE->set_heading('Belum Mengisi Berita Acara');

echo $OUTPUT->header();

$tanggal = optional_param('tanggal', date('Y-m-d'), PARAM_TEXT);

$jsonfile = $CFG->dataroot . '/jadwal_pengawas.json';

if (!file_exists($jsonfile)) {
    echo $OUTPUT->notification('File jadwal_pengawas.json tidak ditemukan.', 'notifyproblem');
    echo $OUTPUT->footer();
    exit;
}

$jadwal = json_decode(file_get_contents($jsonfile), true);

echo html_writer::start_tag('form', ['method' => 'get']);

echo 'Tanggal: ';
echo html_writer::empty_tag('input', [
    'type' => 'date',
    'name' => 'tanggal',
    'value' => $tanggal
]);

echo ' ';
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => 'Tampilkan'
]);

echo html_writer::end_tag('form');

echo '<br>';

if (empty($jadwal[$tanggal])) {
    echo $OUTPUT->notification('Tidak ada jadwal pengawas pada tanggal tersebut.', 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [
    'No',
    'Tanggal',
    'Sesi',
    'Ruang',
    'Nama Guru'
];

$no = 1;
$rows = [];
$mapruang = [
    'R1' => 'Komputer',
    'R2' => 'Bahasa',
    'R3' => 'PSB'
];
foreach ($jadwal[$tanggal] as $sesi => $ruangs) {

    foreach ($ruangs as $ruang => $info) {

        $user = $DB->get_record('user', [
            'username' => $info['username']
        ]);

        if (!$user) {
$rows[] = [
    'tanggal' => userdate(strtotime($tanggal), '%d-%m-%Y'),
    'sesi'    => $sesi,
    'ruang'   => $namaruang,
    'nama'    => 'USER TIDAK DITEMUKAN (' . $info['username'] . ')'
];
            continue;
        }


$namaruang = $mapruang[$ruang] ?? '';

$jadwals = $DB->get_records(
    'local_jurnalmengajar_asesmen_jadwal',
    [
        'tanggal'    => strtotime($tanggal),
        'sesiaktual' => $sesi
    ]
);

$asesmen = false;

foreach ($jadwals as $j) {

    $a = $DB->get_record(
        'local_jurnalmengajar_asesmen',
        ['id' => $j->asesmenid]
    );

    if ($a && $a->ruang === $namaruang) {
        $asesmen = $a;
        break;
    }
}
$sudahisi = false;

if ($asesmen) {

    $sudahisi = $DB->record_exists(
        'local_jurnalmengajar_asesmen_detail',
        [
            'asesmenid'  => $asesmen->id,
            'tanggal'    => strtotime($tanggal),
            'sesiaktual' => $sesi
        ]
    );
}

if (!$sudahisi) {
    $rows[] = [
    'tanggal' => userdate(strtotime($tanggal), '%d-%m-%Y'),
    'sesi'    => $sesi,
    'ruang'   => $namaruang,
    'nama'    => $user->lastname
  ];
}
    }
}

usort($rows, function($a, $b) {

    // Ruang ASC
    $ruang = strcmp($a['ruang'], $b['ruang']);
    if ($ruang !== 0) {
        return $ruang;
    }

    // Sesi ASC
    if ($a['sesi'] != $b['sesi']) {
        return $a['sesi'] <=> $b['sesi'];
    }

    // Nama ASC
    return strcmp($a['nama'], $b['nama']);
});

$no = 1;

foreach ($rows as $r) {
    $table->data[] = [
        $no++,
        $r['tanggal'],
        $r['sesi'],
        $r['ruang'],
        $r['nama']
    ];
}

if (empty($table->data)) {
    echo $OUTPUT->notification('Semua guru pengawas sudah mengisi berita acara.', 'success');
} else {
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
