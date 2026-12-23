<?php
defined('MOODLE_INTERNAL') || die();

function jurnalmengajar_get_jadwal_acuan() {
    global $DB;

    // Kolom mapel ditambahkan belakangan (untuk ekspor PDF jadwal).
    // Bila kolomnya belum ada di database, mapel dikembalikan kosong
    // supaya halaman lama tetap jalan.
    $dbman = $DB->get_manager();
    $table = new xmldb_table('local_jurnalmengajar_jadwal');
    $field = new xmldb_field('mapel');
    $adamapel = $dbman->field_exists($table, $field);

    $kolommapel = $adamapel ? 'j.mapel' : "'' AS mapel";

    $sql = "SELECT j.id, j.userid, j.hari, j.kelas, j.jamke, $kolommapel,
                   u.lastname
            FROM {local_jurnalmengajar_jadwal} j
            JOIN {user} u ON u.id = j.userid
            ORDER BY u.lastname, j.hari, j.jamke";

    $records = $DB->get_records_sql($sql);

    $jadwal = [];

    foreach ($records as $r) {
        $jadwal[] = [
            'userid'   => $r->userid,
            'hari'     => $r->hari,
            'kelas'    => $r->kelas,
            'jamke'    => $r->jamke,
            'mapel'    => $r->mapel ?? '',
            'lastname' => $r->lastname
        ];
    }

    return $jadwal;
}
