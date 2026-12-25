<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
jurnalmengajar_log_page_access();
$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);

$PAGE->set_url(new moodle_url('/local/jurnalmengajar/dashboard.php'));
$PAGE->set_context($context);
$PAGE->set_title('Beranda Guru');
$PAGE->set_heading('');

global $DB, $USER;
$iswali = is_wali_kelas($USER->id);
$isbk   = is_guru_bk($USER->id);

// Awal bulan sampai hari ini.
$awalbulan = strtotime(date('Y-m-01 00:00:00'));

// Hitung statistik Jurnal Umum (dijalankan untuk semua user)
$jurnal = $DB->count_records_select(
    'local_jurnalmengajar',
    'userid = ? AND timecreated >= ?',
    [$USER->id, $awalbulan]
);

$guruwali = $DB->count_records_select(
    'local_jurnalguruwali',
    'guruid = ? AND timecreated >= ?',
    [$USER->id, $awalbulan]
);

// Inisialisasi variabel agar tidak undefined
$bk = 0;
$pembinaan = 0;
$jurnalwalikelas = 0;

// OPTIMASI: Hanya query tabel BK jika user adalah Guru BK
if ($isbk) {
    if ($DB->get_manager()->table_exists('local_jurnallayananbk')) {
        $bk = $DB->count_records_select(
            'local_jurnallayananbk',
            'userid = ? AND timecreated >= ?',
            [$USER->id, $awalbulan]
        );
    }
    if ($DB->get_manager()->table_exists('local_jurnalpembinaan')) {
        $pembinaan = $DB->count_records_select(
            'local_jurnalpembinaan',
            'userid = ? AND timecreated >= ?',
            [$USER->id, $awalbulan]
        );
    }
}

// OPTIMASI: Hanya query tabel Wali Kelas jika user adalah Wali Kelas
if ($iswali) {
    $jurnalwalikelas = $DB->count_records_select(
        'local_jurnalwalikelas',
        'userid = ? AND timecreated >= ?',
        [$USER->id, $awalbulan]
    );
}

echo $OUTPUT->header();
?>

<div class="container-fluid">
    <div style="background:linear-gradient(135deg,#14532d,#166534);color:#fff;border-radius:20px;padding:26px 24px;margin-bottom:20px;box-shadow:0 6px 18px rgba(0,0,0,.16);">
        <div style="font-size:26px;font-weight:800;">Selamat Datang, <?php echo format_string($USER->lastname); ?></div>
        <div style="opacity:.92;margin-top:4px;"><?php echo tanggal_indo(time(), 'judul'); ?></div>
    </div>

    <h3 style="font-weight:800;color:#14532d;">📊 Statistik Bulan <?php echo tanggal_indo(time(), 'bulan'); ?></h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px;margin-bottom:24px;">
        <div style="background:linear-gradient(135deg,#01579b,#0288d1);color:#fff;border-radius:18px;padding:22px;text-align:center;box-shadow:0 6px 16px rgba(0,0,0,.14);">
            <div style="font-size:42px;font-weight:800;line-height:1;"><?php echo $jurnal; ?></div>
            <div style="font-weight:700;margin-top:8px;">📖 Jurnal Mengajar Guru</div>
        </div>
        <div style="background:linear-gradient(135deg,#4a148c,#7b1fa2);color:#fff;border-radius:18px;padding:22px;text-align:center;box-shadow:0 6px 16px rgba(0,0,0,.14);">
            <div style="font-size:42px;font-weight:800;line-height:1;"><?php echo $guruwali; ?></div>
            <div style="font-weight:700;margin-top:8px;">📖 Jurnal Guru Wali</div>
        </div>
        <?php if ($isbk): ?>
        <div style="background:linear-gradient(135deg,#0d47a1,#1976d2);color:#fff;border-radius:18px;padding:22px;text-align:center;box-shadow:0 6px 16px rgba(0,0,0,.14);">
            <div style="font-size:42px;font-weight:800;line-height:1;"><?php echo $bk; ?></div>
            <div style="font-weight:700;margin-top:8px;">📖 Layanan Guru BK</div>
        </div>
        <div style="background:linear-gradient(135deg,#1565c0,#42a5f5);color:#fff;border-radius:18px;padding:22px;text-align:center;box-shadow:0 6px 16px rgba(0,0,0,.14);">
            <div style="font-size:42px;font-weight:800;line-height:1;"><?php echo $pembinaan; ?></div>
            <div style="font-weight:700;margin-top:8px;">📖 Pembinaan Guru BK</div>
        </div>
        <?php endif; ?>
        <?php if ($iswali): ?>
        <div style="background:linear-gradient(135deg,#0a1347,#1a237e);color:#fff;border-radius:18px;padding:22px;text-align:center;box-shadow:0 6px 16px rgba(0,0,0,.14);">
            <div style="font-size:42px;font-weight:800;line-height:1;"><?php echo $jurnalwalikelas; ?></div>
            <div style="font-weight:700;margin-top:8px;">📖 Jurnal Wali Kelas</div>
        </div>
        <?php endif; ?>
    </div>

    <h3 style="font-weight:800;color:#14532d;">Menu</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-bottom:24px;">
        <a href="index.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#01579b,#0288d1);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">📚</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Aktivitas Guru &amp; Jadwal Mengajar</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Isi jurnal, jadwal, riwayat, ekspor, dan rekap KBM.</div></a>
        <a href="daftar_tidak_hadir_hari_ini.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#2e7d32,#43a047);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">⏱️</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Presensi &amp; Riwayat Murid</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Tidak hadir hari ini, rekap kehadiran, dan riwayat murid.</div></a>
        <a href="jurnalguruwali.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#4a148c,#7b1fa2);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">📌</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Fitur Guru Wali</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Jurnal guru wali, murid binaan, dan jadwal asesmen.</div></a>
        <a href="nilaiharian.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#bf360c,#eb7734);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">📐</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Penilaian Murid</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Nilai harian, berita acara, dan perkembangan nilai rapor.</div></a>
        <a href="izin_murid.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#1b5e20,#2e7d32);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">👮🏻‍♂️</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Piket Harian</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Surat izin keluar, masuk, dan pulang murid.</div></a>
        <a href="jurnal_walikelas.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#0a1347,#1a237e);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">🛞</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Manajemen Jurnal Wali Kelas</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Jurnal wali kelas, absensi, catatan rapor, dan ranking.</div></a>
        <a href="layananbk.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#0d47a1,#1976d2);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">🤝</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Layanan BK &amp; Pembinaan Murid</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Layanan BK, pembinaan, dan riwayatnya.</div></a>
        <a href="ekstra_input.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#4e342e;background:linear-gradient(135deg,#f9a825,#fdd835);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">🧩</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Jurnal Ekstrakurikuler</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Jurnal pembina, peserta, riwayat, dan ekspor ekstra.</div></a>
        <a href="<?php echo $CFG->wwwroot; ?>/my/courses.php" style="display:block;padding:26px 22px;border-radius:20px;text-decoration:none;color:#ffffff;background:linear-gradient(135deg,#00695c,#00897b);box-shadow:0 6px 18px rgba(0,0,0,.16);"><div style="font-size:40px;line-height:1;margin-bottom:12px;">🎓</div><div style="font-size:20px;font-weight:800;line-height:1.25;">Mata Pelajaran Saya</div><div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.45;">Buka mata pelajaran dan kelas yang Bapak/Ibu ampu.</div></a>
    </div>
</div>

<?php
echo $OUTPUT->footer();
