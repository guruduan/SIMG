<?php
$capabilities = [
    'local/jurnalmengajar:submit' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'teacher' => CAP_ALLOW
        ],
    ],
    'local/jurnalmengajar:view' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'teacher' => CAP_ALLOW
        ],
    ],
    'local/jurnalmengajar:submitsuratizin' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        // jangan tambahkan archetypes custom
    ],
    'local/jurnalmengajar:viewallsuratizin' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        // jangan tambahkan archetypes custom
    ],
    // Buku Induk Siswa: data sensitif (NIK, KK, kesehatan, orang tua).
    // Hanya manager bawaan; role TU diberi manual oleh admin lewat
    // Site administration > Users > Permissions > Define roles.
    // Jangan beri ke editingteacher/teacher (semua guru).
    'local/jurnalmengajar:bukuinduk' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW
        ],
    ],
    // Sekolah Aman: aduan rahasia perundungan/kekerasan. Hanya manager
    // bawaan; tim BSAN diberi manual oleh admin lewat Define roles.
    // Jangan beri ke editingteacher/teacher (semua guru).
    'local/jurnalmengajar:sekolahaman' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW
        ],
    ],
];
