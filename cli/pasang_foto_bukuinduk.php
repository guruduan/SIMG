<?php
// CLI: pasang foto Buku Induk dari folder berkas bernama NISN.jpg.
// Contoh: php cli/pasang_foto_bukuinduk.php /root/foto-xiia-2026
// Cocokkan NISN ke biodata, salin ke dataroot
// foto_bukuinduk/<userid>.jpg, laporkan cocok dan tidak cocok.

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');

global $CFG, $DB;

$folder = $argv[1] ?? '';
if ($folder === '' || !is_dir($folder)) {
    fwrite(STDERR, "Pemakaian: php cli/pasang_foto_bukuinduk.php <folder-foto>\n");
    exit(1);
}

$tujuan = $CFG->dataroot . '/foto_bukuinduk';
if (!is_dir($tujuan) && !mkdir($tujuan, 0770, true)) {
    fwrite(STDERR, "Gagal membuat folder $tujuan\n");
    exit(1);
}

$cocok = 0;
$tidak = [];
foreach (glob(rtrim($folder, '/') . '/*.jpg') as $berkas) {
    $nisn = basename($berkas, '.jpg');
    $bio = $DB->get_record('local_jurnalmengajar_biodata',
        ['nisn' => $nisn], 'userid');
    if (!$bio) {
        $tidak[] = $nisn;
        continue;
    }
    if (copy($berkas, $tujuan . '/' . $bio->userid . '.jpg')) {
        $cocok++;
    } else {
        $tidak[] = $nisn . ' (gagal salin)';
    }
}

echo "Cocok terpasang: $cocok\n";
echo 'Tidak cocok: ' . count($tidak) . "\n";
foreach ($tidak as $nisn) {
    echo "  $nisn\n";
}
