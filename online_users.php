<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/online_users.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Aktivitas Guru Hari Ini');
$PAGE->set_heading('Aktivitas Guru Hari Ini');

// Semua tanggal/jam di halaman ini memakai WITA
// (Asia/Makassar), sesuai jam sekolah di Kandangan.
date_default_timezone_set('Asia/Makassar');

// Nama tanggal Indonesia, mis. 'Selasa, 25 November 2026'.
function online_users_tanggal_indo($tanggal) {
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $ts = strtotime($tanggal . ' 12:00:00');
    if ($ts === false) {
        return $tanggal;
    }
    return $hari[(int)date('w', $ts)] . ', ' . (int)date('j', $ts)
        . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

// '12 menit lalu', '1 jam 5 menit lalu', 'baru saja'.
function online_users_selisih_teks($detik) {
    if ($detik < 0) {
        $detik = 0;
    }
    if ($detik < 60) {
        return 'baru saja';
    }
    $menit = (int)floor($detik / 60);
    if ($menit < 60) {
        return $menit . ' menit lalu';
    }
    $jam = (int)floor($menit / 60);
    $sisa = $menit % 60;
    if ($sisa === 0) {
        return $jam . ' jam lalu';
    }
    return $jam . ' jam ' . $sisa . ' menit lalu';
}

// Baca log dari BELAKANG, hanya untuk satu tanggal.
// Log ditulis berurutan, jadi begitu ketemu tanggal yang
// lebih lama dari yang dicari, pembacaan berhenti —
// file log yang sudah besar tidak perlu dibaca seluruhnya.
// Kalau gagal dibuka, kembalikan array kosong.
function online_users_baca_log_tanggal($logfile, $tanggal) {
    $fp = @fopen($logfile, 'rb');
    if ($fp === false) {
        return [];
    }
    $ukuran = filesize($logfile);
    if ($ukuran === false || $ukuran === 0) {
        fclose($fp);
        return [];
    }
    $pos = $ukuran;
    $buffer = '';
    $baris = [];
    $selesai = false;
    while ($pos > 0 && !$selesai) {
        $baca = min(8192, $pos);
        $pos -= $baca;
        fseek($fp, $pos);
        $chunk = fread($fp, $baca);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $buffer = $chunk . $buffer;
        $potongan = explode("\n", $buffer);
        // Potongan pertama belum lengkap (awal chunk),
        // simpan untuk putaran berikutnya.
        $buffer = array_shift($potongan);
        for ($i = count($potongan) - 1; $i >= 0; $i--) {
            $barislog = trim($potongan[$i]);
            if ($barislog === '') {
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $barislog, $cocok)) {
                continue;
            }
            $tglbaris = substr($barislog, 0, 10);
            if ($tglbaris < $tanggal) {
                $selesai = true;
                break;
            }
            if ($tglbaris === $tanggal) {
                $baris[] = $barislog;
            }
        }
    }
    if (!$selesai && $buffer !== '') {
        $barislog = trim($buffer);
        if ($barislog !== '' && substr($barislog, 0, 10) === $tanggal) {
            $baris[] = $barislog;
        }
    }
    fclose($fp);
    return array_reverse($baris);
}

// ==========================================================
// JUDUL HALAMAN PER FILE PHP
// ==========================================================
//
// Kolom tabel di bawah menampilkan judul ini, bukan nama
// file mentah (mis. index.php -> 'Isi Jurnal Mengajar').
// Judul diambil dari \$PAGE->set_title() masing-masing file
// di local/jurnalmengajar (audit 25 Nov 2026). Untuk file
// yang judulnya dinamis (ada nama guru/kelas/tanggal),
// dipakai judul dasarnya saja. File tanpa set_title()
// (ekspor/cetak/hapus/AJAX) diberi judul deskriptif.
// Nama file tetap ditampilkan kecil di bawah judul,
// supaya admin tetap bisa melacak file aslinya.
// Kalau ada file baru, tambahkan satu baris di sini.
//
$judul_halaman = [
    'absensi_bulanan.php' => 'Daftar Hadir Siswa',
    'absensi_harian.php' => 'Absensi Harian',
    'akun_murid.php' => 'Salin Akun Murid',
    'all_jurnal.php' => 'Semua Jurnal Mengajar',
    'all_jurnalguruwali.php' => 'Semua Jurnal Guru Wali',
    'all_pembinaan_mapel.php' => 'Semua Pembinaan Murid',
    'banner.php' => 'Kelola Banner TV',
    'belum_isi_berita_acara.php' => 'Belum Mengisi Berita Acara',
    'berita_acara.php' => 'Berita Acara Asesmen',
    'bydate.php' => 'Jurnal Mengajar per Tanggal',
    'cetak_harian_bulanan.php' => 'Cetak Surat Izin',
    'cetak_permurid.php' => 'Cetak Rekap Kehadiran Murid',
    'cetak_surat_izin.php' => 'Cetak Surat Izin Keluar/Masuk Murid',
    'cetak_surat_izin_banyak.php' => 'Cetak Banyak Surat Izin Keluar/Masuk Murid',
    'cetak_surat_izin_form.php' => 'Cetak Banyak Surat Izin',
    'cetak_surat_izin_guru.php' => 'Cetak Surat Izin Keluar Guru',
    'cetak_surat_izin_guru_pdf.php' => 'Cetak Surat Izin Keluar Guru (PDF)',
    'daftar_tidak_hadir_hari_ini.php' => 'Daftar murid tidak hadir hari ini',
    'daftar_tidak_hadir_tgl.php' => 'Daftar murid tidak hadir per tanggal',
    'dashboard.php' => 'Beranda Guru',
    'dashboard_admin.php' => 'Dashboard Admin Jurnal Mengajar',
    'delete.php' => 'Hapus Jurnal Mengajar',
    'delete_layananbk.php' => 'Hapus Layanan BK',
    'delete_pembinaan_mapel.php' => 'Hapus Pembinaan Murid',
    'delete_pramuka.php' => 'Hapus Jurnal Pramuka',
    'download_format_acuan.php' => 'Unduh Format Jadwal Acuan',
    'download_format_binaan.php' => 'Unduh Format Data Guru Wali',
    'edit.php' => 'Edit Jurnal Mengajar',
    'edit_jurnal.php' => 'Edit Jurnal (Admin)',
    'edit_pembinaan_mapel.php' => 'Edit Pembinaan Murid',
    'ekstra.php' => 'Data Ekstrakurikuler',
    'ekstra_edit.php' => 'Edit Jurnal Ekstrakurikuler',
    'ekstra_export.php' => 'Ekspor Jurnal Ekstrakurikuler',
    'ekstra_input.php' => 'Input Jurnal Ekstrakurikuler',
    'ekstra_riwayat.php' => 'Riwayat Jurnal Ekstra',
    'ekstra_semua_riwayat.php' => 'Semua Riwayat Jurnal Ekstra',
    'export_berita_acara_form.php' => 'Export Berita Acara Asesmen',
    'export_berita_acara_pdf.php' => 'Ekspor Berita Acara Asesmen (PDF)',
    'export_berita_acara_xlsx.php' => 'Ekspor Berita Acara Asesmen (Excel)',
    'export_binaan.php' => 'Ekspor Data Guru Wali',
    'export_form.php' => 'Ekspor Jurnal per Bulan',
    'export_gurujurnal.php' => 'Ekspor Jurnal Guru',
    'export_jadwal_perhari_xlsx.php' => 'Ekspor Jadwal Per Hari (Excel)',
    'export_jurnal_ekstra.php' => 'Ekspor Jurnal Ekstrakurikuler',
    'export_jurnalwalikelas_form.php' => 'Ekspor Jurnal Wali Kelas',
    'export_jurnalwalikelas_xlsx.php' => 'Ekspor Jurnal Wali Kelas (Excel)',
    'export_layananbk.php' => 'Ekspor Layanan BK',
    'export_pembinaan.php' => 'Ekspor Pembinaan Siswa',
    'export_siswaaktif.php' => 'Ekspor Siswa Aktif',
    'export_xlsx.php' => 'Ekspor Jurnal (Excel)',
    'exportguruwali_form.php' => 'Ekspor Jurnal Guru Wali per Bulan',
    'exportguruwali_xlsx.php' => 'Ekspor Jurnal Guru Wali (Excel)',
    'generate_snapshot_beban.php' => 'Generate Snapshot Beban Mengajar',
    'get_students.php' => 'Ambil Data Murid',
    'get_students_bk.php' => 'Ambil Data Murid (BK)',
    'get_students_dropdown.php' => 'Ambil Data Murid (Dropdown)',
    'get_students_pembinaan.php' => 'Ambil Data Murid (Pembinaan)',
    'guru_bk.php' => 'Mapping Guru BK',
    'mapping_guru_bk.php' => 'Mapping Guru BK',
    'foto_jurnal.php' => 'Foto Jurnal Mengajar',
    'foto_guruwali.php' => 'Foto Jurnal Guru Wali',
    'foto_walikelas.php' => 'Foto Jurnal Wali Kelas',
    'foto_layananbk.php' => 'Foto Layanan BK',
    'foto_pembinaan.php' => 'Foto Pembinaan BK',
    'guru_takhadir.php' => 'Guru Tidak Hadir',
    'guru_takhadir_add.php' => 'Tambah Guru Tidak Hadir',
    'guru_takhadir_delete.php' => 'Hapus Guru Tidak Hadir',
    'guru_takhadir_edit.php' => 'Edit Guru Tidak Hadir',
    'guruwali_add.php' => 'Tambah Murid Binaan',
    'guruwali_cleanup.php' => 'Bersihkan Data Guru Wali',
    'guruwali_delete.php' => 'Hapus Murid Binaan',
    'guruwali_manage.php' => 'Manajemen Guru Wali',
    'guruwali_view.php' => 'Data Murid Binaan Guru Wali',
    'hapus_surat_izin_guru.php' => 'Hapus Surat Izin Guru',
    'histori_guru_semester.php' => 'Riwayat Jurnal Mengajar Guru Per Semester',
    'histori_perguru.php' => 'Riwayat Mengajar Guru',
    'histori_rekap.php' => 'Riwayat Jurnal Mengajar Guru Tiap Tahun Ajaran',
    'import_acuan.php' => 'Import Jadwal Acuan',
    'import_binaan.php' => 'Import Data Guru Wali',
    'index.php' => 'Isi Jurnal Mengajar',
    'izin_guru.php' => 'Input Surat Izin Guru/Pegawai',
    'izin_guru_hapus.php' => 'Input Surat Izin Guru/Pegawai',
    'izin_id.php' => 'ID Surat Izin Keluar/Masuk',
    'izin_murid.php' => 'Surat Izin Keluar/Masuk',
    'jabatan.php' => 'Mapping Jabatan',
    'jadwal_add.php' => 'Tambah Jadwal Mengajar',
    'jadwal_asesmen.php' => 'Jadwal Asesmen',
    'jadwal_asesmen_muridwali.php' => 'Jadwal Asesmen Murid Binaan',
    'jadwal_edit.php' => 'Edit Jadwal Mengajar',
    'jadwal_guru_hari.php' => 'Jadwal Mengajar Hari Ini',
    'jadwal_kelas.php' => 'Jadwal Per Kelas',
    'jadwal_manage.php' => 'Manajemen Jadwal Mengajar',
    'jadwal_pengawas.php' => 'Import Jadwal Pengawas',
    'jadwal_pengawas_view.php' => 'Jadwal Pengawas',
    'jadwal_perhari.php' => 'Jadwal Per Hari',
    'jadwal_view.php' => 'Jadwal Mengajar',
    'jam_pelajaran.php' => 'Jam Pelajaran',
    'jam_pelajaran_view.php' => 'Jam Pelajaran',
    'jurnal_ekstra.php' => 'Jurnal Ekstrakurikuler',
    'jurnal_walikelas.php' => 'Jurnal Wali Kelas',
    'jurnalguruwali.php' => 'Jurnal Guru Wali',
    'kartu_ujian.php' => 'Generate Kartu Peserta Ujian / Daftar Hadir',
    'kegiatan_add.php' => 'Jam Tidak Belajar',
    'kegiatan_manage.php' => 'Kelola Jam Tidak Belajar',
    'kontrol_kehadiran_guru.php' => 'Kontrol Kehadiran Guru',
    'layananbk.php' => 'Layanan BK',
    'mapping_kristen.php' => 'Mapping Murid Kristen',
    'migrate_binaan.php' => 'Migrasi Data Guru Wali',
    'murid_kelas.php' => 'Daftar Murid Kelas',
    'nilaiharian.php' => 'Edit Nilai Harian',
    'online_users.php' => 'Aktivitas Guru Hari Ini',
    'pembina_ekstra.php' => 'Mapping Pembina Ekstrakurikuler',
    'pembina_ekstra_view.php' => 'Data Pembina Ekstrakurikuler',
    'pembinaan.php' => 'Laporan Pembinaan Siswa',
    'peserta_ekstra.php' => 'Peserta Ekstrakurikuler',
    'peserta_ekstra_view.php' => 'Peserta Ekstrakurikuler',
    'peserta_tidak_hadir_asesmen.php' => 'Peserta Tidak Hadir Asesmen',
    'pramuka.php' => 'Jurnal Kegiatan Pramuka',
    'preview_notifikasi.php' => 'Preview Notifikasi WhatsApp',
    'proses_notifikasi.php' => 'Proses Rekap & Notifikasi Jurnal',
    'rekap_guru_semester.php' => 'Rekap Jurnal Mengajar Guru Semester',
    'rekap_jurnal_walikelas.php' => 'Rekap Jurnal Wali Kelas',
    'rekap_kehadiran.php' => 'Rekap Kehadiran Murid',
    'rekap_kehadiran_bulanan.php' => 'Rekap Kehadiran Murid Per Bulan',
    'rekap_kehadiran_export.php' => 'Ekspor Rekap Kehadiran Murid',
    'rekap_kehadiran_muridwali.php' => 'Rekap Kehadiran Murid Binaan Guru Wali',
    'rekap_kelas_perminggu.php' => 'Rekap Pekanan KBM Kelas',
    'rekap_perbulan.php' => 'Rekap Bulanan Jurnal Mengajar Guru',
    'rekap_perguru.php' => 'Riwayat Mengajar Guru',
    'rekap_perguru_bulan.php' => 'Detail Rekap Bulanan Guru',
    'rekap_perminggu.php' => 'Rekap Mingguan Jurnal Mengajar Guru',
    'rekap_perminggucetak.php' => 'Rekap Mingguan Jurnal Mengajar Guru',
    'rekap_permurid.php' => 'Rekap Kehadiran Murid',
    'rekap_peserta_ekstra.php' => 'Rekap Peserta Ekstrakurikuler',
    'rekap_pramuka.php' => 'Rekap Kegiatan Pramuka',
    'rekap_pramuka_export.php' => 'Ekspor Rekap Kegiatan Pramuka',
    'rekap_surat_izin.php' => 'Rekap Surat Izin',
    'rekap_surat_izin_guru.php' => 'Rekap Surat Izin Guru/Pegawai',
    'alumni_tracer.php' => 'Isi Tracer Alumni',
    'alumni_rekap.php' => 'Rekap Tracer Alumni',
    'alumni_direktori.php' => 'Direktori Alumni',
    'buku_induk.php' => 'Buku Induk Siswa',
    'akun_alumni.php' => 'Salin Akun Alumni (di luar cohort)',
    'aman_lapor.php' => 'Sekolah Aman: Lapor Aduan',
    'aman_kasus.php' => 'Sekolah Aman: Penanganan Aduan',
    'rekap_tidakhadir.php' => 'Rekap Murid Tidak Hadir',
    'rekap_tidakhadir_muridwali.php' => 'Rekap Murid Binaan Guru Wali Tidak Hadir',
    'rekapnilai.php' => 'Rekap Nilai Harian',
    'reminder_manual.php' => 'Reminder Manual Jurnal',
    'repair_absenid.php' => 'Perbaiki ID Absensi',
    'repair_pembinaanid.php' => 'Perbaiki ID Pembinaan',
    'riwayat_berita_acara.php' => 'Riwayat Berita Acara',
    'riwayat_individu.php' => 'Riwayat Individu Murid',
    'riwayat_jurnal.php' => 'Riwayat Jurnal',
    'riwayat_layananbk.php' => 'Riwayat Layanan BK',
    'riwayat_nonaktif.php' => 'Riwayat Murid Nonaktif',
    'riwayat_pembinaan.php' => 'Riwayat Pembinaan',
    'riwayat_pramuka.php' => 'Riwayat Pramuka',
    'riwayat_terbaru.php' => 'Riwayat Murid Terbaru',
    'riwayat_terbaru_muridbinaan.php' => 'Riwayat Terbaru Murid Binaan',
    'settings.php' => 'Pengaturan Jurnal Mengajar',
    'simpan_riwayatkelas.php' => 'Simpan Riwayat Kelas',
    'statusakademik.php' => 'Status Akademik',
    'statuslulus.php' => 'Status Kelulusan',
    'surat_izin.php' => 'Surat Izin Keluar/Masuk',
    'surat_izin_murid_all.php' => 'Riwayat Surat Izin Murid',
    'template_notifikasi.php' => 'Template Notifikasi',
    'today.php' => 'Jurnal Hari Ini',
    'today_perguru.php' => 'Jurnal Hari Ini Per Guru',
    'tujuan_notifikasi.php' => 'Tujuan Notifikasi WhatsApp',
    'tv.php' => 'TV',
    'wali_kelas.php' => 'Daftar Wali Kelas',
    'walikelas_manage.php' => 'Mapping Wali Kelas',
];

function online_users_judul_halaman($file, $judul_halaman) {
    $file = strtolower(trim((string)$file));
    if ($file === '' || $file === '-') {
        return '-';
    }
    if (isset($judul_halaman[$file])) {
        return $judul_halaman[$file];
    }
    // File belum ada di daftar: jadikan judul dari nama file,
    // mis. rekap_baru.php -> 'Rekap Baru'.
    $nama = preg_replace('/\.php$/i', '', $file);
    $nama = str_replace(['_', '-'], ' ', (string)$nama);
    $nama = ucwords(trim((string)$nama));
    return $nama !== '' ? $nama : $file;
}

// ==========================================================
// FILE LOG
// ==========================================================

$logfile = $CFG->dataroot . '/logs/jurnalmengajar_access.log';

// Tanggal yang ditampilkan: dari ?tanggal=YYYY-MM-DD,
// default hari ini (WITA). Tanggal di masa depan
// dikembalikan ke hari ini.
$hariini = date('Y-m-d');
$tanggal = $hariini;
$paramtanggal = optional_param('tanggal', '', PARAM_TEXT);
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim((string)$paramtanggal), $cocok)
    && checkdate((int)$cocok[2], (int)$cocok[3], (int)$cocok[1])) {
    $tanggal = $cocok[1] . '-' . $cocok[2] . '-' . $cocok[3];
}
if ($tanggal > $hariini) {
    $tanggal = $hariini;
}
$is_hari_ini = ($tanggal === $hariini);
$kemarin = date('Y-m-d', strtotime($hariini . ' -1 day'));
$tanggal_tampil = online_users_tanggal_indo($tanggal);

// ==========================================================
// BACA LOG HARI INI
// ==========================================================

$aktivitas = [];

if (file_exists($logfile) && is_readable($logfile)) {

    $lines = online_users_baca_log_tanggal($logfile, $tanggal);

    if ($lines !== false) {

        foreach ($lines as $line) {

            /*
             * Format log:
             *
             * 2026-09-11 14:00:09 |
             * userid=2 |
             * guru=Guru Noor Ridhwan, S.Pd, M.A |
             * file=index.php |
             * ip=... |
             * url=... |
             * useragent=...
             */

            $parts = array_map('trim', explode('|', $line));

            if (count($parts) < 4) {
                continue;
            }

            // ==================================================
            // HANYA AMBIL LOG HARI INI
            // ==================================================

            $waktu = $parts[0];

            if (substr($waktu, 0, 10) !== $tanggal) {
                continue;
            }

            // ==================================================
            // PARSING DATA
            // ==================================================

            $data = [];

            foreach (array_slice($parts, 1) as $part) {

                $pos = strpos($part, '=');

                if ($pos === false) {
                    continue;
                }

                $key = trim(substr($part, 0, $pos));
                $value = trim(substr($part, $pos + 1));

                $data[$key] = $value;
            }

            if (empty($data['userid'])) {
                continue;
            }

            $userid = (int)$data['userid'];

            $guru = $data['guru'] ?? ('User ID ' . $userid);

            // Normalisasi: buang query string (?...) dan path,
            // ambil nama file saja, mis. 'index.php'.
            $filementah = $data['file'] ?? '-';
            $file = basename(preg_replace('/[?#].*$/', '', trim((string)$filementah)));
            if ($file === '') {
                $file = '-';
            }

            $judul = online_users_judul_halaman($file, $judul_halaman);
            $ip   = $data['ip'] ?? '-';

            $timestamp = strtotime($waktu);

            // ==================================================
            // KELOMPOKKAN BERDASARKAN GURU
            // ==================================================

            if (!isset($aktivitas[$userid])) {

                $aktivitas[$userid] = [
                    'userid' => $userid,
                    'guru' => $guru,
                    'ip' => $ip,
                    'akses' => []
                ];
            }

            $aktivitas[$userid]['akses'][] = [
                'waktu' => $waktu,
                'jam' => date('H:i:s', $timestamp),
                'file' => $file,
                'judul' => $judul,
                'ip' => $ip,
                'timestamp' => $timestamp
            ];
        }
    }
}

// ==========================================================
// URUTKAN GURU BERDASARKAN AKSES TERAKHIR
// ==========================================================

foreach ($aktivitas as &$guru) {

    usort($guru['akses'], function($a, $b) {

        return $a['timestamp'] <=> $b['timestamp'];

    });

    // Ringkasan: berapa kali tiap halaman dibuka guru ini,
    // diurutkan dari yang paling sering.
    $ringkasan = [];
    foreach ($guru['akses'] as $itemakses) {
        $judulringkas = $itemakses['judul'] ?? $itemakses['file'];
        $ringkasan[$judulringkas] = ($ringkasan[$judulringkas] ?? 0) + 1;
    }
    arsort($ringkasan);
    $guru['ringkasan'] = $ringkasan;
}

unset($guru);

uasort($aktivitas, function($a, $b) {

    $lastA = end($a['akses']);
    $lastB = end($b['akses']);

    return ($lastB['timestamp'] ?? 0) <=> ($lastA['timestamp'] ?? 0);
});

// ==========================================================
// STATISTIK
// ==========================================================

$totalguru = count($aktivitas);

$totalakses = 0;
$sekarang = time();
$batasaktif = 5 * 60;
$jumlahaktif = 0;

foreach ($aktivitas as $guru) {

    $totalakses += count($guru['akses']);

    $terakhir = end($guru['akses']);

    if ($is_hari_ini && $terakhir && ($sekarang - $terakhir['timestamp']) <= $batasaktif) {
        $jumlahaktif++;
    }
}

// ==========================================================
// OUTPUT
// ==========================================================

echo $OUTPUT->header();

?>

<style>

.aktivitas-wrapper {
    max-width: 1200px;
    margin: 0 auto;
}

/* ==========================================================
   STATISTIK
   ========================================================== */

.aktivitas-stat {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.stat-card {
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 15px 20px;
    background: #fff;
    min-width: 180px;
    box-shadow: 0 2px 5px rgba(0,0,0,.08);
}

.stat-card .label {
    font-size: 14px;
    color: #666;
}

.stat-card .angka {
    font-size: 28px;
    font-weight: bold;
}

/* ==========================================================
   BLOK GURU
   ========================================================== */

.guru-block {
    margin-bottom: 25px;
    border: 1px solid #d9d9d9;
    border-radius: 8px;
    overflow: hidden;
    background: #fff;
}

.guru-header {
    padding: 12px 15px;
    background: #f2f2f2;
    border-bottom: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.guru-nama {
    font-size: 16px;
    font-weight: bold;
}

.guru-info {
    font-size: 13px;
    color: #666;
}

.guru-status-aktif {
    color: #198754;
    font-weight: bold;
}

.guru-status-tidak {
    color: #777;
    font-weight: bold;
}

/* ==========================================================
   TABEL
   ========================================================== */

.aktivitas-table {
    width: 100%;
    border-collapse: collapse;
}

.aktivitas-table th,
.aktivitas-table td {
    border: 1px solid #ddd;
    padding: 8px 10px;
}

.aktivitas-table th {
    background: #343a40;
    color: #fff;
    text-align: center;
}

.aktivitas-table td {
    background: #fff;
}

.aktivitas-table tr:hover td {
    background: #f7f7f7;
}

.nomor {
    width: 50px;
    text-align: center;
}

.jam {
    width: 120px;
    text-align: center;
    white-space: nowrap;
    font-family: monospace;
}

.halaman-judul {
    font-weight: 600;
}

.halaman-file {
    font-family: monospace;
    font-size: 12px;
    color: #777;
    margin-top: 2px;
}

.ip {
    width: 150px;
    font-size: 12px;
}

/* ==========================================================
   FILTER + RINGKASAN
   ========================================================== */

.filter-bar {
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 12px 15px;
    background: #fff;
    margin-bottom: 20px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.filter-tanggal {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.filter-tanggal input[type="date"] {
    padding: 4px 6px;
}

.filter-cari {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.filter-cari input[type="search"] {
    padding: 6px 10px;
    min-width: 260px;
    flex: 1;
}

.filter-aktif {
    font-size: 14px;
    white-space: nowrap;
}

.filter-info {
    font-size: 13px;
    color: #666;
}

.guru-ringkasan {
    margin-top: 8px;
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.chip {
    display: inline-block;
    font-size: 12px;
    background: #eef4ff;
    border: 1px solid #cdd9f5;
    border-radius: 20px;
    padding: 2px 9px;
    color: #333;
}

/* ==========================================================
   HEADER
   ========================================================== */

.info-hari {
    margin-bottom: 20px;
}

.refresh-info {
    margin-top: 15px;
    color: #666;
    font-size: 13px;
}

/* ==========================================================
   MOBILE
   ========================================================== */

@media (max-width: 768px) {

    .guru-header {
        display: block;
    }

    .guru-info {
        margin-top: 5px;
    }

    .aktivitas-table {
        font-size: 12px;
    }

    .aktivitas-table th,
    .aktivitas-table td {
        padding: 6px 5px;
    }

    .ip {
        display: none;
    }

}

</style>

<div class="aktivitas-wrapper">

    <!-- =====================================================
         INFORMASI
         ===================================================== -->

    <div class="alert alert-info info-hari">

        <strong>Aktivitas Guru Hari Ini</strong><br>

        Menampilkan seluruh halaman Jurnal Mengajar
        yang diakses setiap guru pada tanggal
        <strong><?php echo s($tanggal_tampil); ?></strong>.
        <?php if (!$is_hari_ini): ?>
        <br>Ini arsip tanggal lalu; status aktif tidak dihitung.
        <?php endif; ?>

    </div>


    <!-- =====================================================
         STATISTIK
         ===================================================== -->

    <div class="aktivitas-stat">

        <div class="stat-card">

            <div class="label">
                Guru yang Mengakses
            </div>

            <div class="angka">
                <?php echo $totalguru; ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="label">
                Total Akses Hari Ini
            </div>

            <div class="angka">
                <?php echo $totalakses; ?>
            </div>

        </div>


        <?php if ($is_hari_ini): ?>
        <div class="stat-card">

            <div class="label">
                Aktif ≤ 5 Menit
            </div>

            <div class="angka text-success">
                <?php echo $jumlahaktif; ?>
            </div>

        </div>
        <?php endif; ?>

    </div>


    <!-- =====================================================
         FILTER TANGGAL + CARI
         ===================================================== -->

    <div class="filter-bar">

        <form method="get" action="online_users.php" class="filter-tanggal">
            <label for="tanggal">Tanggal:</label>
            <input type="date" id="tanggal" name="tanggal"
                value="<?php echo s($tanggal); ?>"
                max="<?php echo s($hariini); ?>">
            <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
            <a href="online_users.php">Hari ini</a>
            &nbsp;|&nbsp;
            <a href="online_users.php?tanggal=<?php echo s($kemarin); ?>">Kemarin</a>
        </form>

        <div class="filter-cari">
            <input type="search" id="cari-guru"
                placeholder="Cari guru atau halaman&hellip;"
                autocomplete="off">
            <?php if ($is_hari_ini): ?>
            <label class="filter-aktif">
                <input type="checkbox" id="hanya-aktif">
                Hanya yang aktif
            </label>
            <?php endif; ?>
            <span id="info-filter" class="filter-info"></span>
        </div>

    </div>

    <div id="tidak-cocok" class="alert alert-warning" style="display: none;">
        Tidak ada guru atau halaman yang cocok dengan pencarian.
    </div>


    <!-- =====================================================
         DAFTAR AKTIVITAS GURU
         ===================================================== -->

    <?php if (empty($aktivitas)): ?>

        <div class="alert alert-warning">

            Belum ada aktivitas guru yang tercatat hari ini.

        </div>

    <?php else: ?>


        <?php foreach ($aktivitas as $guru): ?>

            <?php

            $akses = $guru['akses'];

            $terakhir = end($akses);

            $selisih = $sekarang - $terakhir['timestamp'];

            if ($selisih < 0) {
                $selisih = 0;
            }

            $teksmenit = $is_hari_ini
                ? ' (' . online_users_selisih_teks($selisih) . ')'
                : '';

            if (!$is_hari_ini) {

                $status = '<span class="guru-status-tidak">Arsip</span>';

            } else if ($selisih <= $batasaktif) {

                $status = '<span class="guru-status-aktif">🟢 Aktif</span>';

            } else {

                $status = '<span class="guru-status-tidak">⚪ Tidak aktif</span>';

            }

            ?>

            <div class="guru-block"
                data-nama="<?php echo s(strtolower($guru['guru'])); ?>"
                data-aktif="<?php echo ($is_hari_ini && $selisih <= $batasaktif) ? '1' : '0'; ?>">

                <!-- HEADER GURU -->

                <div class="guru-header">

                    <div>

                        <div class="guru-nama">

                            <?php echo s($guru['guru']); ?>

                        </div>

                        <div class="guru-info">

                            <?php echo count($akses); ?>
                            akses hari ini
                            &nbsp; | &nbsp;

                            Akses terakhir:
                            <?php echo s($terakhir['jam']); ?><?php echo $teksmenit; ?>

                            &nbsp; | &nbsp;

                            <?php echo $status; ?>

                        </div>

                        <?php if (!empty($guru['ringkasan'])): ?>
                        <div class="guru-ringkasan">
                            <?php foreach ($guru['ringkasan'] as $judulringkas => $jumlah): ?>
                            <span class="chip"><?php echo s($judulringkas); ?> &times;<?php echo $jumlah; ?></span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                    </div>

                </div>


                <!-- TABEL AKTIVITAS -->

                <div class="table-responsive">

                    <table class="aktivitas-table">

                        <thead>

                            <tr>

                                <th class="nomor">
                                    No
                                </th>

                                <th class="jam">
                                    Waktu
                                </th>

                                <th>
                                    Halaman
                                </th>

                                <th class="ip">
                                    IP
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                        <?php

                        $no = 1;

                        foreach ($akses as $item):

                        ?>

                            <tr data-judul="<?php echo s(strtolower(($item['judul'] ?? '') . ' ' . $item['file'])); ?>">

                                <td class="nomor">
                                    <?php echo $no++; ?>
                                </td>

                                <td class="jam">
                                    <?php echo s($item['jam']); ?>
                                </td>

                                <td>
                                    <div class="halaman-judul"><?php echo s($item['judul'] ?? $item['file']); ?></div>
                                    <?php if (!empty($item['file']) && $item['file'] !== '-'): ?>
                                    <div class="halaman-file"><?php echo s($item['file']); ?></div>
                                    <?php endif; ?>
                                </td>

                                <td class="ip">
                                    <?php echo s($item['ip'] ?? $guru['ip'] ?? '-'); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        <?php endforeach; ?>


    <?php endif; ?>


    <div class="refresh-info">

        <?php if ($is_hari_ini): ?>
        🔄 Halaman diperbarui otomatis setiap 30 detik.
        <?php else: ?>
        Arsip tanggal lalu &mdash; tidak diperbarui otomatis.
        <?php endif; ?>

    </div>

</div>


<script>

(function() {

    var kunciScroll = 'online_users_scroll';
    var kunciCari = 'online_users_cari';
    var kunciAktif = 'online_users_hanya_aktif';
    var cariEl = document.getElementById('cari-guru');
    var aktifEl = document.getElementById('hanya-aktif');
    var isHariIni = <?php echo $is_hari_ini ? 'true' : 'false'; ?>;

    // Kembalikan posisi scroll setelah reload otomatis.
    try {
        var posScroll = sessionStorage.getItem(kunciScroll);
        if (posScroll !== null) {
            window.scrollTo(0, parseInt(posScroll, 10) || 0);
            sessionStorage.removeItem(kunciScroll);
        }
        if (cariEl && sessionStorage.getItem(kunciCari)) {
            cariEl.value = sessionStorage.getItem(kunciCari);
        }
        if (aktifEl && sessionStorage.getItem(kunciAktif) === '1') {
            aktifEl.checked = true;
        }
    } catch (e) {}

    function terapkanFilter() {

        var q = cariEl ? cariEl.value.toLowerCase().trim() : '';
        var hanyaAktif = aktifEl ? aktifEl.checked : false;
        var blokList = document.querySelectorAll('.guru-block');
        var tampil = 0;

        blokList.forEach(function(blok) {

            var nama = blok.getAttribute('data-nama') || '';
            var cocokNama = !q || nama.indexOf(q) !== -1;
            var adaBarisCocok = false;

            blok.querySelectorAll('tbody tr').forEach(function(tr) {

                var judul = tr.getAttribute('data-judul') || '';
                var cocokBaris = !q || cocokNama || judul.indexOf(q) !== -1;
                tr.style.display = cocokBaris ? '' : 'none';
                if (cocokBaris) {
                    adaBarisCocok = true;
                }

            });

            var cocokAktif = !hanyaAktif || blok.getAttribute('data-aktif') === '1';
            var tampilBlok = adaBarisCocok && cocokAktif;
            blok.style.display = tampilBlok ? '' : 'none';
            if (tampilBlok) {
                tampil++;
            }

        });

        var info = document.getElementById('info-filter');
        if (info) {
            info.textContent = (q || hanyaAktif)
                ? ('Menampilkan ' + tampil + ' dari ' + blokList.length + ' guru')
                : '';
        }

        var kosong = document.getElementById('tidak-cocok');
        if (kosong) {
            kosong.style.display = (blokList.length > 0 && tampil === 0) ? '' : 'none';
        }

    }

    if (cariEl) {
        cariEl.addEventListener('input', function() {
            try { sessionStorage.setItem(kunciCari, cariEl.value); } catch (e) {}
            terapkanFilter();
        });
    }

    if (aktifEl) {
        aktifEl.addEventListener('change', function() {
            try { sessionStorage.setItem(kunciAktif, aktifEl.checked ? '1' : '0'); } catch (e) {}
            terapkanFilter();
        });
    }

    terapkanFilter();

    // Reload otomatis hanya untuk hari ini, dan
    // posisi scroll + pencarian ikut tersimpan.
    if (isHariIni) {
        setTimeout(function() {
            try { sessionStorage.setItem(kunciScroll, window.scrollY); } catch (e) {}
            location.reload();
        }, 30000);
    }

})();

</script>


<?php

echo $OUTPUT->footer();
