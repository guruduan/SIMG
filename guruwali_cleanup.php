<?php
require('../../config.php');

require_login();
require_sesskey();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

global $DB;

// Ambil seluruh relasi murid yang tidak memiliki cohort.
$sql = "
SELECT gw.id
FROM {local_jurnalmengajar_guruwali} gw
LEFT JOIN {cohort_members} cm
       ON cm.userid = gw.muridid
WHERE cm.userid IS NULL
";

$rows = $DB->get_records_sql($sql);

$jumlah = 0;

foreach ($rows as $r) {
    $DB->delete_records(
        'local_jurnalmengajar_guruwali',
        ['id' => $r->id]
    );
    $jumlah++;
}

redirect(
    new moodle_url('/local/jurnalmengajar/guruwali_manage.php'),
    $jumlah . ' murid binaan tanpa cohort berhasil dihapus.',
    null,
    \core\output\notification::NOTIFY_SUCCESS
);
