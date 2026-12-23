<?php
require_once(__DIR__ . '/../../config.php');
require_login();
require_capability('local/jurnalmengajar:submit', context_system::instance());

// Halaman lama: form-nya menunjuk simpan_jurnal_ekstra.php yang tidak ada.
// Input jurnal ekstra yang berjalan sekarang ekstra_input.php
// (audit 23 Des 2026).
redirect(new moodle_url('/local/jurnalmengajar/ekstra_input.php'));
