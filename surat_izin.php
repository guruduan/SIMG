<?php
// Halaman lama duplikat izin_murid.php.
// Semua menu dan form sudah mengarah ke izin_murid.php, jadi alamat lama
// ini cukup diteruskan ke sana agar logika lama (hapus tanpa cek pemilik,
// anti-duplikat lama, WA lama) tidak bisa dipakai lagi lewat pintu belakang.
require_once('../../config.php');
require_login();

$kelasid = optional_param('kelasid', 0, PARAM_INT);
$params = $kelasid ? ['kelasid' => $kelasid] : [];

redirect(new moodle_url('/local/jurnalmengajar/izin_murid.php', $params));
