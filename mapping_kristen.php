<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/mapping_kristen.php'));
$PAGE->set_title('Mapping Murid Kristen');
$PAGE->set_heading('Mapping Murid Kristen');

$kelasid = optional_param('kelas', 0, PARAM_INT);

// ======================
// PROSES SIMPAN
// (dipindah ke atas, sebelum header, supaya redirect jalan)
// ======================

if (optional_param('simpan', '', PARAM_TEXT)) {

    require_sesskey();

    $useriddipilih = optional_param_array(
        'userid',
        [],
        PARAM_INT
    );

    // Ambil seluruh murid pada kelas.
    $members = $DB->get_records_sql("
        SELECT u.id
        FROM {cohort_members} cm
        JOIN {user} u
            ON u.id = cm.userid
        WHERE cm.cohortid = ?
    ", [$kelasid]);

    $userkelas = [];

    foreach ($members as $m) {
        $userkelas[] = $m->id;
    }

    // Hapus mapping lama hanya untuk murid di kelas ini.
    if (!empty($userkelas)) {

        list($sqlin, $params) = $DB->get_in_or_equal($userkelas);

        $DB->delete_records_select(
            'local_jurnalmengajar_kristen',
            "userid $sqlin",
            $params
        );
    }

    // Simpan mapping baru.
    foreach ($useriddipilih as $userid) {

        $record = new stdClass();
        $record->userid       = $userid;
        $record->timecreated  = time();
        $record->timemodified = time();

        $DB->insert_record(
            'local_jurnalmengajar_kristen',
            $record
        );
    }

    redirect(
        new moodle_url(
            '/local/jurnalmengajar/mapping_kristen.php',
            ['kelas' => $kelasid]
        ),
        'Mapping murid Kristen berhasil disimpan.',
        2
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading('Mapping Murid Kristen');

// ======================
// Ambil daftar kelas
// ======================

$kelasoptions = [];

$cohorts = $DB->get_records_sql("
    SELECT id, name
    FROM {cohort}
    ORDER BY name ASC
");

foreach ($cohorts as $c) {
    $kelasoptions[$c->id] = format_string($c->name);
}

// ======================
// Form pilih kelas
// ======================

echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => new moodle_url('/local/jurnalmengajar/mapping_kristen.php')
]);

echo html_writer::start_div('mb-3');

echo html_writer::tag(
    'label',
    'Kelas',
    [
        'for' => 'kelas'
    ]
);

echo html_writer::select(
    $kelasoptions,
    'kelas',
    $kelasid,
    ['' => '-- Pilih Kelas --'],
    [
        'id' => 'kelas',
        'class' => 'form-control',
        'onchange' => 'this.form.submit();'
    ]
);

echo html_writer::end_div();

echo html_writer::end_tag('form');

// ======================
// Belum memilih kelas:
// langsung tampilkan SEMUA murid Kristen
// No | Nama | Kelas — tanpa perlu pilih kelas
// ======================

if (empty($kelasid)) {

    // Kolom pertama harus unik (k.id) — kalau pakai cohortid,
    // get_records_sql akan menimpa murid sekelas jadi tinggal 1 per kelas.
    $semua = $DB->get_records_sql("
        SELECT
            k.id,
            c.name AS namakelas,
            u.id AS userid,
            u.firstname,
            u.lastname
        FROM {local_jurnalmengajar_kristen} k
        JOIN {user} u
            ON u.id = k.userid
        JOIN {cohort_members} cm
            ON cm.userid = u.id
        JOIN {cohort} c
            ON c.id = cm.cohortid
        ORDER BY c.name ASC, u.lastname ASC
    ");

    if (!$semua) {
        echo $OUTPUT->notification(
            'Belum ada murid Kristen yang ditandai di kelas mana pun.',
            'notifyinfo'
        );
        echo $OUTPUT->footer();
        exit;
    }

    echo html_writer::tag('h4', 'Daftar Murid Kristen — Semua Kelas (' . count($semua) . ' murid)');

    // Tingkat dari nama kelas ("X-A" -> X, "XI-A" -> XI, "XII-A" -> XII).
    $ambillevel = function($namakelas) {
        if (preg_match('/^(XII|XI|X)\b/', trim($namakelas), $m)) {
            return $m[1];
        }
        $p = explode('-', trim($namakelas), 2);
        return trim($p[0]);
    };

    // Urutkan X dulu, lalu XI, lalu XII, baru nama kelas dan nama murid.
    $urutan = ['X' => 1, 'XI' => 2, 'XII' => 3];
    usort($semua, function($a, $b) use ($urutan, $ambillevel) {
        $la = $ambillevel($a->namakelas);
        $lb = $ambillevel($b->namakelas);
        $ra = $urutan[$la] ?? 99;
        $rb = $urutan[$lb] ?? 99;
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }
        $c = strcmp($a->namakelas, $b->namakelas);
        if ($c !== 0) {
            return $c;
        }
        return strcmp($a->lastname, $b->lastname);
    });

    // Hitung jumlah per tingkat untuk label pembatas.
    $jumlahperlevel = [];
    foreach ($semua as $row) {
        $t = $ambillevel($row->namakelas);
        $jumlahperlevel[$t] = ($jumlahperlevel[$t] ?? 0) + 1;
    }

    echo html_writer::start_tag('table', ['class' => 'table table-striped']);
    echo html_writer::start_tag('thead');
    echo html_writer::tag('tr',
        html_writer::tag('th', 'No') .
        html_writer::tag('th', 'Nama') .
        html_writer::tag('th', 'Kelas')
    );
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');

    // Nomor urut jalan terus lintas tingkat: X 1,2,3... XI 4,5... XII 6...
    $no = 1;
    $level = '';
    foreach ($semua as $row) {
        $tingkat = $ambillevel($row->namakelas);
        if ($tingkat !== $level) {
            $level = $tingkat;
            echo html_writer::tag('tr',
                html_writer::tag('td', '<strong>Kelas ' . format_string($level) . ' (jumlah ' . $jumlahperlevel[$level] . ' orang)</strong>', ['colspan' => 3]),
                ['class' => 'table-primary']
            );
        }
        echo html_writer::tag('tr',
            html_writer::tag('td', $no++) .
            html_writer::tag('td', format_string($row->lastname)) .
            html_writer::tag('td', format_string($row->namakelas))
        );
    }

    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');

    echo $OUTPUT->footer();
    exit;
}

// ======================
// Ambil seluruh siswa kelas yang dipilih
// ======================

$members = $DB->get_records_sql("
    SELECT
        u.id,
        u.firstname,
        u.lastname
    FROM {cohort_members} cm
    JOIN {user} u
        ON u.id = cm.userid
    WHERE cm.cohortid = ?
    ORDER BY u.lastname ASC
", [$kelasid]);

if (!$members) {

    echo $OUTPUT->notification(
        'Tidak ada murid pada kelas ini.',
        'notifyinfo'
    );

    echo $OUTPUT->footer();
    exit;
}

// ======================
// Ambil mapping Kristen
// ======================

$mapping = $DB->get_records(
    'local_jurnalmengajar_kristen'
);

$mappinguserid = [];

foreach ($mapping as $m) {
    $mappinguserid[$m->userid] = true;
}

// ======================
// Form simpan (centang)
// ======================

echo html_writer::start_tag('form', [
    'method' => 'post'
]);

echo html_writer::empty_tag('input', [
    'type' => 'hidden',
    'name' => 'kelas',
    'value' => $kelasid
]);

echo html_writer::empty_tag('input', [
    'type' => 'hidden',
    'name' => 'sesskey',
    'value' => sesskey()
]);

echo html_writer::start_div('card');

echo html_writer::start_div('card-body');

echo html_writer::tag(
    'h4',
    'Daftar Murid'
);

foreach ($members as $user) {

    $checked = isset($mappinguserid[$user->id]);

    echo html_writer::start_div(
        'form-check'
    );

    echo html_writer::checkbox(
        'userid[]',
        $user->id,
        $checked,
        format_string($user->lastname),
        [
            'class' => 'form-check-input'
        ]
    );

    echo html_writer::end_div();
}

echo html_writer::end_div(); // card-body
echo html_writer::end_div(); // card

echo html_writer::empty_tag('br');

echo html_writer::empty_tag('input', [
    'type'  => 'submit',
    'name'  => 'simpan',
    'value' => 'Simpan',
    'class' => 'btn btn-primary'
]);

echo html_writer::end_tag('form');

// ======================
// TAMPILKAN daftar murid Kristen di kelas ini
// ======================

$kristenkelas = [];
foreach ($members as $user) {
    if (isset($mappinguserid[$user->id])) {
        $kristenkelas[] = $user;
    }
}

echo html_writer::empty_tag('br');
echo html_writer::tag(
    'h4',
    'Murid Kristen — ' . format_string($kelasoptions[$kelasid]) . ' (' . count($kristenkelas) . ' murid)'
);

if (!$kristenkelas) {
    echo $OUTPUT->notification(
        'Belum ada murid Kristen yang ditandai di kelas ini.',
        'notifyinfo'
    );
} else {
    $table = new html_table();
    $table->head = ['No', 'Nama', 'Kelas'];
    $table->attributes['class'] = 'table table-striped';

    $no = 1;
    foreach ($kristenkelas as $user) {
        $table->data[] = [
            $no++,
            format_string($user->lastname),
            format_string($kelasoptions[$kelasid]),
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();
