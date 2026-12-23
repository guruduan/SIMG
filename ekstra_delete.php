<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
require_capability('local/jurnalmengajar:submit', context_system::instance());
require_sesskey();

global $DB, $USER;

$id = required_param('id', PARAM_INT);
$record = $DB->get_record('local_ekstra_jurnal', ['id' => $id], '*', MUST_EXIST);

// Hanya pembina pemilik jurnal dan admin yang boleh menghapus
// (pola sama dengan ekstra_edit.php; audit 23 Des 2026).
if ((int)$record->pembinaid !== (int)$USER->id && !is_siteadmin()) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Jurnal ekstra ini bukan milik Anda, tidak bisa dihapus.');
}

$DB->delete_records('local_ekstra_absen', ['jurnalid' => $id]);
$DB->delete_records('local_ekstra_jurnal', ['id' => $id]);

redirect(
    new moodle_url('/local/jurnalmengajar/ekstra_riwayat.php'),
    'Jurnal ekstra berhasil dihapus.',
    null,
    \core\output\notification::NOTIFY_SUCCESS
);
