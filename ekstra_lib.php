<?php

defined('MOODLE_INTERNAL') || die();

function ekstra_get_pembina_ekstra($userid) {
    global $DB;

    return $DB->get_records_sql("
        SELECT e.*
        FROM {local_jm_ekstra} e
        JOIN {local_jm_ekstra_pembina} p
            ON p.ekstraid = e.id
        WHERE p.userid = ?
        ORDER BY e.namaekstra ASC
    ", [$userid]);
}

function ekstra_get_riwayat($userid, $limit = 20) {
    global $DB;

    return $DB->get_records_sql("
        SELECT j.*, e.namaekstra
        FROM {local_ekstra_jurnal} j
        JOIN {local_jm_ekstra} e
            ON e.id = j.ekstraid
        WHERE j.pembinaid = ?
        ORDER BY j.tanggal DESC, j.id DESC
    ", [$userid], 0, $limit);
}
function ekstra_get_peserta($ekstraid) {
    global $DB;

    return $DB->get_records_sql("
        SELECT
            p.userid,
            u.firstname,
            u.lastname
        FROM {local_jm_ekstra_peserta} p
        JOIN {user} u
            ON u.id = p.userid
        WHERE p.ekstraid = ?
        ORDER BY u.lastname ASC
    ", [$ekstraid]);
}

function ekstra_format_absensi($jurnalid) {
    global $DB;

    $rows = $DB->get_records_sql("
        SELECT
	    a.id,
	    a.status,
            u.firstname,
            u.lastname
        FROM {local_ekstra_absen} a
        JOIN {user} u
            ON u.id = a.userid
        WHERE a.jurnalid = ?
          AND a.status <> 'Hadir'
        ORDER BY a.status, u.lastname ASC
    ", [$jurnalid]);

    if (!$rows) {
        return 'Hadir semua';
    }

    $grouped = [];

    foreach ($rows as $r) {

        $nama = trim($r->firstname . ' ' . $r->lastname);

        $grouped[$r->status][] = $nama;
    }

    $hasil = [];

    foreach ($grouped as $status => $nama) {

        $hasil[] = $status . ': ' . implode(', ', $nama);
    }

    return implode('<br>', $hasil);
}

function ekstra_nav(string $aktif = ''): string {
    $context = context_system::instance();
    $admin = has_capability('moodle/site:config', $context);
    $menu = [];
    if ($admin) {
        $menu['ekstra.php'] = '🏆 Data Ekstra';
        $menu['pembina_ekstra.php'] = '👨‍🏫 Pembina';
        $menu['peserta_ekstra.php'] = '🧑‍🎓 Peserta';
    }
    $menu['ekstra_input.php'] = '📝 Input Jurnal';
    $menu['ekstra_riwayat.php'] = '📚 Riwayat Saya';
    if ($admin) {
        $menu['ekstra_semua_riwayat.php'] = '🗂️ Semua Riwayat';
    }
    $menu['pembina_ekstra_view.php'] = '🧑‍🏫 Daftar Pembina';
    $menu['peserta_ekstra_view.php'] = '👥 Daftar Peserta';
    $menu['export_jurnal_ekstra.php'] = '📥 Ekspor';
    $html = '<div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px;margin-bottom:16px;'
        . 'background:linear-gradient(135deg,#14532d,#166534);border-radius:14px;'
        . 'box-shadow:0 2px 8px rgba(0,0,0,.18);">';
    foreach ($menu as $file => $label) {
        $gaya = $file === $aktif
            ? 'background:#facc15;color:#14532d;font-weight:700;'
            : 'background:rgba(255,255,255,.14);color:#ffffff;';
        $html .= html_writer::link(
            new moodle_url('/local/jurnalmengajar/' . $file), $label,
            ['style' => $gaya . 'padding:8px 14px;border-radius:999px;text-decoration:none;'
                . 'font-size:14px;line-height:1.2;white-space:nowrap;']);
    }
    return $html . '</div>';
}
