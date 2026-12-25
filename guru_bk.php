<?php
// Halaman lama, diganti nama menjadi mapping_guru_bk.php.
require('../../config.php');
require_login();
redirect(new moodle_url('/local/jurnalmengajar/mapping_guru_bk.php'));
