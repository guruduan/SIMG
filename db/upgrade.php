<?php
// This file keeps track of upgrades to the jurnalmengajar plugin.

defined('MOODLE_INTERNAL') || die();

/**
 * Execute local_jurnalmengajar upgrade from the given old version
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_jurnalmengajar_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    // === Buat tabel layanan BK (sudah ada sebelumnya) ===
    if ($oldversion < 2025073100) {
        // Define table local_jurnallayananbk to be created.
        $table = new xmldb_table('local_jurnallayananbk');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('jenislayanan', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('topik', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('peserta', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('tindaklanjut', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid_fk', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2025073100, 'local', 'jurnalmengajar');
    }

    // === Buat tabel pembinaan ===
    if ($oldversion < 2025073200) {
        $table = new xmldb_table('local_jurnalpembinaan');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('peserta', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('permasalahan', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('tindakan', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('tempat', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid_fk', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2025073200, 'local', 'jurnalmengajar');
    }

    // === Buat tabel jurnal guru wali ===
if ($oldversion < 2025083100) {
    $table = new xmldb_table('local_jurnalguruwali');

    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);

    // guru pengisi jurnal
    $table->add_field('guruid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    // murid yang dibina
    $table->add_field('muridid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

    $table->add_field('topik', XMLDB_TYPE_TEXT, null, null, null, null, null);
    $table->add_field('tindaklanjut', XMLDB_TYPE_TEXT, null, null, null, null, null);
    $table->add_field('keterangan', XMLDB_TYPE_TEXT, null, null, null, null, null);

    $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

    // keys
    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
    $table->add_key('guruid_fk', XMLDB_KEY_FOREIGN, ['guruid'], 'user', ['id']);
    $table->add_key('muridid_fk', XMLDB_KEY_FOREIGN, ['muridid'], 'user', ['id']);

    // index opsional yang tidak tumpang tindih dengan FK
    $table->add_index('idx_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);

    if (!$dbman->table_exists($table)) {
        $dbman->create_table($table);
    }

    upgrade_plugin_savepoint(true, 2025083100, 'local', 'jurnalmengajar');
}
    // === Buat tabel Nilai Harian ===
    if ($oldversion < 2025091100) {
        // Tabel header + payload nilai (JSON).
        $table = new xmldb_table('local_jm_nilaiharian');

        $table->add_field('id',           XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('timecreated',  XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);

        // Guru penginput nilai.
        $table->add_field('userid',       XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);

        // Metadata entri.
        $table->add_field('mapel',        XMLDB_TYPE_CHAR,    '100', null, XMLDB_NOTNULL, null, '');
        $table->add_field('cohortid',     XMLDB_TYPE_INTEGER, '10',  null, XMLDB_NOTNULL, null, 0);
        $table->add_field('kelas',        XMLDB_TYPE_CHAR,    '100', null, XMLDB_NOTNULL, null, '');   // cache nama cohort
        $table->add_field('tanggal',      XMLDB_TYPE_CHAR,    '10',  null, XMLDB_NOTNULL, null, '');   // YYYY-MM-DD (WITA)

        // Payload nilai: [{"no":1,"userid":123,"name":"Nama","nilai":88}, ...]
        $table->add_field('nilaijson',    XMLDB_TYPE_TEXT,    null,  null, null, null, null);

        // Keys & index.
        $table->add_key('primary',    XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid_fk',  XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('cohortid_idx', XMLDB_INDEX_NOTUNIQUE, ['cohortid']);
        $table->add_index('tanggal_idx',  XMLDB_INDEX_NOTUNIQUE, ['tanggal']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2025091100, 'local', 'jurnalmengajar');
    }
// === Buat tabel Jadwal Mengajar ===
if ($oldversion < 2026030201) {

    $table = new xmldb_table('local_jurnalmengajar_jadwal');

    $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
    $table->add_field('hari', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
    $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
    $table->add_field('jamke', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, null);
    $table->add_field('ruang', XMLDB_TYPE_CHAR, '20', null, null, null, null);
    $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
    $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, null, null, null);

    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
    $table->add_key('userid_fk', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

    if (!$dbman->table_exists($table)) {
        $dbman->create_table($table);
    }

    upgrade_plugin_savepoint(true, 2026030201, 'local', 'jurnalmengajar');
}
// =====================================================
// 2026033001 - Tabel Jurnal Ekstrakurikuler
// =====================================================
if ($oldversion < 2026033001) {

    // Tabel Ekstrakurikuler
    $table = new xmldb_table('local_jm_ekstra');

    if (!$dbman->table_exists($table)) {
        $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('namaekstra', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($table);
    }

    // Mapping Pembina
    $table = new xmldb_table('local_jm_ekstra_pembina');

    if (!$dbman->table_exists($table)) {
        $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('ekstraid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('ekstraid_idx', XMLDB_INDEX_NOTUNIQUE, ['ekstraid']);
        $table->add_index('userid_idx', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        $dbman->create_table($table);
    }

    // Peserta Ekstra
    $table = new xmldb_table('local_jm_ekstra_peserta');

    if (!$dbman->table_exists($table)) {
        $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('ekstraid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
        $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, null, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $dbman->create_table($table);
    }

    // Jurnal dan absensi ekstra memakai local_ekstra_jurnal dan
    // local_ekstra_absen. Tabel local_jm_ekstra_jurnal dan
    // local_jm_ekstra_absen tidak dibuat: tidak dipakai halaman mana pun.

    upgrade_plugin_savepoint(true, 2026033001, 'local', 'jurnalmengajar');
}


// =====================================================
// 2026033002 - Tambah cohortid di peserta ekstra
// =====================================================
if ($oldversion < 2026033002) {

    $table = new xmldb_table('local_jm_ekstra_peserta');
    $field = new xmldb_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, null, null, null, 'userid');

    if (!$dbman->field_exists($table, $field)) {
        $dbman->add_field($table, $field);
    }

    upgrade_plugin_savepoint(true, 2026033002, 'local', 'jurnalmengajar');
}
// =====================================================
// 2026053001 - Tabel Jurnal Wali Kelas
// =====================================================
if ($oldversion < 2026053001) {

    $table = new xmldb_table('local_jurnalwalikelas');

    if (!$dbman->table_exists($table)) {

        // Fields
        $table->add_field(
            'id',
            XMLDB_TYPE_INTEGER,
            '19',
            null,
            XMLDB_NOTNULL,
            XMLDB_SEQUENCE,
            null
        );

        $table->add_field(
            'userid',
            XMLDB_TYPE_INTEGER,
            '19',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );

        $table->add_field(
            'kelas',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );

        $table->add_field(
            'jenis',
            XMLDB_TYPE_CHAR,
            '50',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );

        $table->add_field(
            'muridid',
            XMLDB_TYPE_INTEGER,
            '19',
            null,
            XMLDB_NOTNULL,
            null,
            0
        );

        $table->add_field(
            'topik',
            XMLDB_TYPE_TEXT,
            null,
            null,
            null,
            null,
            null
        );

        $table->add_field(
            'tindaklanjut',
            XMLDB_TYPE_TEXT,
            null,
            null,
            null,
            null,
            null
        );

        $table->add_field(
            'uraian',
            XMLDB_TYPE_TEXT,
            null,
            null,
            null,
            null,
            null
        );

        $table->add_field(
            'timecreated',
            XMLDB_TYPE_INTEGER,
            '19',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );

        $table->add_field(
            'timemodified',
            XMLDB_TYPE_INTEGER,
            '19',
            null,
            null,
            null,
            null
        );

        // Keys
        $table->add_key(
            'primary',
            XMLDB_KEY_PRIMARY,
            ['id']
        );

        // Indexes
        $table->add_index(
            'userid_idx',
            XMLDB_INDEX_NOTUNIQUE,
            ['userid']
        );

        $table->add_index(
            'muridid_idx',
            XMLDB_INDEX_NOTUNIQUE,
            ['muridid']
        );

        $table->add_index(
            'kelas_idx',
            XMLDB_INDEX_NOTUNIQUE,
            ['kelas']
        );

        $table->add_index(
            'jenis_idx',
            XMLDB_INDEX_NOTUNIQUE,
            ['jenis']
        );

        $dbman->create_table($table);
    }

    upgrade_plugin_savepoint(
        true,
        2026053001,
        'local',
        'jurnalmengajar'
    );
}
 
// =====================================================
// 2026053101 - Riwayat Kelas Siswa
// =====================================================
if ($oldversion < 2026053101) {

    $table = new xmldb_table('local_jurnalmengajar_riwayatkelas');

    if (!$dbman->table_exists($table)) {

        $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
        $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('userid_idx', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('cohortid_idx', XMLDB_INDEX_NOTUNIQUE, ['cohortid']);
        $table->add_index('tahunajaran_idx', XMLDB_INDEX_NOTUNIQUE, ['tahunajaran']);

        $dbman->create_table($table);
    }

    upgrade_plugin_savepoint(
        true,
        2026053101,
        'local',
        'jurnalmengajar'
    );
} 
    // Gelombang 3 audit 23 Des 2026: catat resmi tabel/kolom yang selama ini
    // hanya ada di server produksi. Idempoten: yang sudah ada dilewati.
    if ($oldversion < 2026122301) {
        if (!$dbman->table_exists('local_ekstra_absen')) {
            $table = new xmldb_table('local_ekstra_absen');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('jurnalid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_ekstra_jurnal')) {
            $table = new xmldb_table('local_ekstra_jurnal');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('ekstraid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('pembinaid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('materi', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('aktivitas', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jm_ekstra')) {
            $table = new xmldb_table('local_jm_ekstra');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('namaekstra', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jm_ekstra_pembina')) {
            $table = new xmldb_table('local_jm_ekstra_pembina');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('ekstraid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jm_ekstra_peserta')) {
            $table = new xmldb_table('local_jm_ekstra_peserta');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('ekstraid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if ($dbman->table_exists('local_jm_nilaiharian') && !$dbman->field_exists('local_jm_nilaiharian', 'judul')) {
            $table = new xmldb_table('local_jm_nilaiharian');
            $field = new xmldb_field('judul', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalguruwali') && !$dbman->field_exists('local_jurnalguruwali', 'userid')) {
            $table = new xmldb_table('local_jurnalguruwali');
            $field = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalguruwali') && !$dbman->field_exists('local_jurnalguruwali', 'kelas')) {
            $table = new xmldb_table('local_jurnalguruwali');
            $field = new xmldb_field('kelas', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnallayananbk') && !$dbman->field_exists('local_jurnallayananbk', 'pesertaid')) {
            $table = new xmldb_table('local_jurnallayananbk');
            $field = new xmldb_field('pesertaid', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalmengajar') && !$dbman->field_exists('local_jurnalmengajar', 'absenid')) {
            $table = new xmldb_table('local_jurnalmengajar');
            $field = new xmldb_field('absenid', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalmengajar') && !$dbman->field_exists('local_jurnalmengajar', 'timemodified')) {
            $table = new xmldb_table('local_jurnalmengajar');
            $field = new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalmengajar') && !$dbman->field_exists('local_jurnalmengajar', 'modifiedby')) {
            $table = new xmldb_table('local_jurnalmengajar');
            $field = new xmldb_field('modifiedby', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $dbman->add_field($table, $field);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_asesmen')) {
            $table = new xmldb_table('local_jurnalmengajar_asesmen');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('namaasesmen', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelasid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('ruang', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $table->add_field('sesi', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('pengawasid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('jumlahpeserta', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('hadir', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('sakit', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('izin', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('alpa', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('gangguan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_asesmen_catatan')) {
            $table = new xmldb_table('local_jurnalmengajar_asesmen_catatan');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('asesmenid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sesiaktual', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('pengawasid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_asesmen_detail')) {
            $table = new xmldb_table('local_jurnalmengajar_asesmen_detail');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('asesmenid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('pengawasid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sesiaktual', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '1', null, XMLDB_NOTNULL, null, null);
            $table->add_field('keterangan', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_asesmen_jadwal')) {
            $table = new xmldb_table('local_jurnalmengajar_asesmen_jadwal');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('asesmenid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sesiaktual', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_asesmen_peserta')) {
            $table = new xmldb_table('local_jurnalmengajar_asesmen_peserta');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('asesmenid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelasid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sesi', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('ruang', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('nomeja', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_biodata')) {
            $table = new xmldb_table('local_jurnalmengajar_biodata');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('peserta_didik_id', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $table->add_field('nama', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('nisn', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('no_kk', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('reg_akta_lahir', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('alamat_jalan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('rt', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('rw', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('nama_dusun', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('kode_wilayah', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('kode_pos', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('lintang_dan_bujur', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $table->add_field('jenis_tinggal_id', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('alat_transportasi_id', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('nomor_telepon_rumah', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('nomor_telepon_seluler', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('email', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('nama_ayah', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('nik_ayah', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('tahun_lahir_ayah', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('jenjang_pendidikan_ayah', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('pekerjaan_id_ayah', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('penghasilan_id_ayah', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('nik_ibu', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('tahun_lahir_ibu', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('jenjang_pendidikan_ibu', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('pekerjaan_id_ibu', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('penghasilan_id_ibu', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('modifiedby', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_field('tempat_lahir', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('tanggal_lahir', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('jenis_kelamin', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('agama', XMLDB_TYPE_CHAR, '30', null, null, null, null);
            $table->add_field('anak_ke', XMLDB_TYPE_INTEGER, '9', null, null, null, null);
            $table->add_field('nama_ibu', XMLDB_TYPE_CHAR, '150', null, null, null, null);
            $table->add_field('nama_wali', XMLDB_TYPE_CHAR, '150', null, null, null, null);
            $table->add_field('pekerjaan_wali', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('alamat_wali', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('sekolah_asal', XMLDB_TYPE_CHAR, '150', null, null, null, null);
            $table->add_field('diterima_kelas', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('tanggal_diterima', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_catatanwalikelas')) {
            $table = new xmldb_table('local_jurnalmengajar_catatanwalikelas');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('semester', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('modifiedby', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_guruwali')) {
            $table = new xmldb_table('local_jurnalmengajar_guruwali');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('guruid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('muridid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if ($dbman->table_exists('local_jurnalmengajar_jadwal') && !$dbman->field_exists('local_jurnalmengajar_jadwal', 'mapel')) {
            $table = new xmldb_table('local_jurnalmengajar_jadwal');
            $field = new xmldb_field('mapel', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $dbman->add_field($table, $field);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_kegiatan')) {
            $table = new xmldb_table('local_jurnalmengajar_kegiatan');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('jamke', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('keterangan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_kehadiran')) {
            $table = new xmldb_table('local_jurnalmengajar_kehadiran');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggalmulai', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggalselesai', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('keterangan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('penginput', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_kristen')) {
            $table = new xmldb_table('local_jurnalmengajar_kristen');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_nilaiipaips')) {
            $table = new xmldb_table('local_jurnalmengajar_nilaiipaips');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('jenis', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, null);
            $table->add_field('mapel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('nilai', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, null);
            $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '9', null, XMLDB_NOTNULL, null, null);
            $table->add_field('semester', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('savedby', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_nilairapor')) {
            $table = new xmldb_table('local_jurnalmengajar_nilairapor');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('nis', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('nama', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('semester', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('matapelajaran', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL, null, null);
            $table->add_field('nilai', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, null);
            $table->add_field('uploadedby', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_pembinaanmapel')) {
            $table = new xmldb_table('local_jurnalmengajar_pembinaanmapel');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('jurnalid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('muridid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('jenis', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('tindaklanjut', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_riwayatakademik')) {
            $table = new xmldb_table('local_jurnalmengajar_riwayatakademik');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('jenis', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggal', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('keterangan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('useridinput', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_riwayatkelas')) {
            $table = new xmldb_table('local_jurnalmengajar_riwayatkelas');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahunajaran', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        if ($dbman->table_exists('local_jurnalmengajar_suratizin') && !$dbman->field_exists('local_jurnalmengajar_suratizin', 'kelas')) {
            $table = new xmldb_table('local_jurnalmengajar_suratizin');
            $field = new xmldb_field('kelas', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalmengajar_suratizin') && !$dbman->field_exists('local_jurnalmengajar_suratizin', 'catatan')) {
            $table = new xmldb_table('local_jurnalmengajar_suratizin');
            $field = new xmldb_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalmengajar_suratizinguru') && !$dbman->field_exists('local_jurnalmengajar_suratizinguru', 'userinput')) {
            $table = new xmldb_table('local_jurnalmengajar_suratizinguru');
            $field = new xmldb_field('userinput', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if ($dbman->table_exists('local_jurnalpembinaan') && !$dbman->field_exists('local_jurnalpembinaan', 'pesertaid')) {
            $table = new xmldb_table('local_jurnalpembinaan');
            $field = new xmldb_field('pesertaid', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $dbman->add_field($table, $field);
        }
        if (!$dbman->table_exists('local_jurnalwalikelas')) {
            $table = new xmldb_table('local_jurnalwalikelas');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('jenis', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('muridid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('topik', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('tindaklanjut', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('uraian', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        // Tracer alumni: penanda alumni + isian tracer per tahun.
        // Di Debian tabel dibuat manual lewat tambah-tabel-alumni-tracer.sql;
        // blok ini untuk laptop/GitHub dan aman diulang.
        if (!$dbman->table_exists('local_jurnalmengajar_alumni')) {
            $table = new xmldb_table('local_jurnalmengajar_alumni');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahun_lulus', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kelas_terakhir', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid_unik', XMLDB_KEY_UNIQUE, ['userid']);
            $table->add_index('tahun_lulus_idx', XMLDB_INDEX_NOTUNIQUE, ['tahun_lulus']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_tracer')) {
            $table = new xmldb_table('local_jurnalmengajar_tracer');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tahun_isi', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kegiatan', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tempat', XMLDB_TYPE_CHAR, '150', null, XMLDB_NOTNULL, null, '');
            $table->add_field('jabatan_prodi', XMLDB_TYPE_CHAR, '150', null, XMLDB_NOTNULL, null, '');
            $table->add_field('kota', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
            $table->add_field('tahun_mulai', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('jalur_masuk', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '');
            $table->add_field('sesuai_minat', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('nowa', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, '');
            $table->add_field('email', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
            $table->add_field('tampil_publik', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('catatan', XMLDB_TYPE_CHAR, '500', null, XMLDB_NOTNULL, null, '');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid_tahun_unik', XMLDB_KEY_UNIQUE, ['userid', 'tahun_isi']);
            $table->add_index('tahun_isi_idx', XMLDB_INDEX_NOTUNIQUE, ['tahun_isi']);
            $dbman->create_table($table);
        }
        // Buku Induk Siswa: kolom biodata, termasuk penyesuaian lembar
        // resmi 57 item A-K. Di Debian kolom dibuat manual lewat
        // tambah-kolom-buku-induk.sql dan tambah-kolom-buku-induk-resmi.sql;
        // blok ini untuk laptop/GitHub dan aman diulang.
        if ($dbman->table_exists('local_jurnalmengajar_biodata')) {
            $table = new xmldb_table('local_jurnalmengajar_biodata');
            $kolombukuinduk = [
                ['nik_murid', XMLDB_TYPE_CHAR, '20'],
                ['kewarganegaraan', XMLDB_TYPE_CHAR, '50'],
                ['jumlah_saudara', XMLDB_TYPE_INTEGER, '9'],
                ['prestasi', XMLDB_TYPE_TEXT, null],
                ['nomor_ijazah', XMLDB_TYPE_CHAR, '100'],
                ['nomor_skhun', XMLDB_TYPE_CHAR, '100'],
                ['telepon_orangtua', XMLDB_TYPE_CHAR, '20'],
                ['alamat_orangtua', XMLDB_TYPE_TEXT, null],
                ['saudara_tiri', XMLDB_TYPE_INTEGER, '9'],
                ['saudara_angkat', XMLDB_TYPE_INTEGER, '9'],
                ['status_yatim', XMLDB_TYPE_CHAR, '30'],
                ['bahasa_rumah', XMLDB_TYPE_CHAR, '100'],
                ['tinggal_dengan', XMLDB_TYPE_CHAR, '100'],
                ['jarak_rumah_sekolah', XMLDB_TYPE_CHAR, '50'],
                ['golongan_darah', XMLDB_TYPE_CHAR, '10'],
                ['penyakit_pernah', XMLDB_TYPE_TEXT, null],
                ['kelainan_jasmani', XMLDB_TYPE_TEXT, null],
                ['tinggi_badan', XMLDB_TYPE_INTEGER, '9'],
                ['berat_badan', XMLDB_TYPE_INTEGER, '9'],
                ['tanggal_sttb_asal', XMLDB_TYPE_CHAR, '10'],
                ['nomor_sttb_asal', XMLDB_TYPE_CHAR, '100'],
                ['lama_belajar_asal', XMLDB_TYPE_CHAR, '50'],
                ['pindahan_dari', XMLDB_TYPE_CHAR, '150'],
                ['alasan_pindah', XMLDB_TYPE_TEXT, null],
                ['diterima_tingkat', XMLDB_TYPE_CHAR, '20'],
                ['diterima_kelompok', XMLDB_TYPE_CHAR, '50'],
                ['diterima_jurusan', XMLDB_TYPE_CHAR, '100'],
                ['tempat_lahir_ayah', XMLDB_TYPE_CHAR, '100'],
                ['tanggal_lahir_ayah', XMLDB_TYPE_CHAR, '10'],
                ['agama_ayah', XMLDB_TYPE_CHAR, '30'],
                ['kewarganegaraan_ayah', XMLDB_TYPE_CHAR, '50'],
                ['alamat_ayah', XMLDB_TYPE_TEXT, null],
                ['telepon_ayah', XMLDB_TYPE_CHAR, '20'],
                ['status_hidup_ayah', XMLDB_TYPE_CHAR, '50'],
                ['tempat_lahir_ibu', XMLDB_TYPE_CHAR, '100'],
                ['tanggal_lahir_ibu', XMLDB_TYPE_CHAR, '10'],
                ['agama_ibu', XMLDB_TYPE_CHAR, '30'],
                ['kewarganegaraan_ibu', XMLDB_TYPE_CHAR, '50'],
                ['alamat_ibu', XMLDB_TYPE_TEXT, null],
                ['telepon_ibu', XMLDB_TYPE_CHAR, '20'],
                ['status_hidup_ibu', XMLDB_TYPE_CHAR, '50'],
                ['tempat_lahir_wali', XMLDB_TYPE_CHAR, '100'],
                ['tanggal_lahir_wali', XMLDB_TYPE_CHAR, '10'],
                ['agama_wali', XMLDB_TYPE_CHAR, '30'],
                ['kewarganegaraan_wali', XMLDB_TYPE_CHAR, '50'],
                ['pendidikan_wali', XMLDB_TYPE_CHAR, '100'],
                ['penghasilan_wali', XMLDB_TYPE_CHAR, '100'],
                ['telepon_wali', XMLDB_TYPE_CHAR, '20'],
                ['kegemaran_kesenian', XMLDB_TYPE_CHAR, '255'],
                ['kegemaran_olahraga', XMLDB_TYPE_CHAR, '255'],
                ['kegemaran_organisasi', XMLDB_TYPE_CHAR, '255'],
                ['kegemaran_lain', XMLDB_TYPE_CHAR, '255'],
                ['beasiswa', XMLDB_TYPE_TEXT, null],
                ['tamat_belajar', XMLDB_TYPE_CHAR, '100'],
                ['nomor_sttb', XMLDB_TYPE_CHAR, '100'],
                ['prestasi_kelas_x', XMLDB_TYPE_TEXT, null],
                ['prestasi_kelas_xi', XMLDB_TYPE_TEXT, null],
                ['prestasi_kelas_xii', XMLDB_TYPE_TEXT, null],
                ['ekstra_x_ganjil', XMLDB_TYPE_TEXT, null],
                ['ekstra_x_genap', XMLDB_TYPE_TEXT, null],
                ['ekstra_xi_ganjil', XMLDB_TYPE_TEXT, null],
                ['ekstra_xi_genap', XMLDB_TYPE_TEXT, null],
                ['ekstra_xii_ganjil', XMLDB_TYPE_TEXT, null],
                ['ekstra_xii_genap', XMLDB_TYPE_TEXT, null],
            ];
            foreach ($kolombukuinduk as [$namakolom, $tipekolom, $panjangkolom]) {
                if (!$dbman->field_exists($table, $namakolom)) {
                    $field = new xmldb_field($namakolom, $tipekolom, $panjangkolom,
                        null, null, null, null);
                    $dbman->add_field($table, $field);
                }
            }
        }
        // Sekolah Aman: aduan rahasia + catatan penanganan.
        // Di Debian tabel dibuat manual lewat tambah-tabel-sekolah-aman.sql;
        // blok ini untuk laptop/GitHub dan aman diulang.
        if (!$dbman->table_exists('local_jurnalmengajar_aman_kasus')) {
            $table = new xmldb_table('local_jurnalmengajar_aman_kasus');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('kode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('pelaporid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('anonim', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('kategori', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tanggalkejadian', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lokasi', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('kronologi', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'baru');
            $table->add_field('rujukpokja', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('kode_unik', XMLDB_KEY_UNIQUE, ['kode']);
            $table->add_index('status_idx', XMLDB_INDEX_NOTUNIQUE, ['status']);
            $table->add_index('pelaporid_idx', XMLDB_INDEX_NOTUNIQUE, ['pelaporid']);
            $dbman->create_table($table);
        }
        if (!$dbman->table_exists('local_jurnalmengajar_aman_catatan')) {
            $table = new xmldb_table('local_jurnalmengajar_aman_catatan');
            $table->add_field('id', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('kasusid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('catatan', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('statusbaru', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '19', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('kasusid_idx', XMLDB_INDEX_NOTUNIQUE, ['kasusid']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122301, 'local', 'jurnalmengajar');
    }
    return true;
}