<?php
// Penyaji foto Buku Induk — local/jurnalmengajar.
// Foto di dataroot foto_bukuinduk/<userid>.jpg, hanya admin dan
// pemegang capability local/jurnalmengajar:bukuinduk (role TU).

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $CFG;

if (!jurnalmengajar_boleh_buku_induk()) {
    throw new moodle_exception('nopermissions', 'error', '',
        'melihat foto Buku Induk Siswa');
}

$userid = required_param('userid', PARAM_INT);
$berkas = $CFG->dataroot . '/foto_bukuinduk/' . $userid . '.jpg';
if (!is_readable($berkas)) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($berkas));
header('Cache-Control: private, max-age=3600');
readfile($berkas);
