<?php
/*
=====================================================
JADWAL PENGAWAS ASESMEN — HALAMAN PUBLIK (DISPLAY)
=====================================================
- TIDAK perlu login Moodle: file ini standalone, tidak
  memanggil config.php / require_login().
- Membaca jadwal_pengawas.json di folder yang sama.
- Didesain untuk browser LANDSCAPE (IFP / TV / proyektor):
  tabel lebar, huruf besar, jam berjalan + countdown.
- Jam dihitung dari WAKTU SERVER (WITA) yang disematkan
  saat halaman dibuat, lalu diteruskan JavaScript tiap
  detik — jadi tidak terpengaruh zona waktu perangkat
  yang menampilkan (TV/IFP yang tersetel WIB sekalipun
  tetap menunjukkan WITA yang benar).
- Aturan jam sesi (sama dengan pengaturan ASAS yang
  tersimpan): mulai 07:45; Senin–Kamis 7 x 70 menit;
  Jumat 7 x 30 menit; hari gelombang (tanggal terakhir
  di JSON, sesi <= 3) 3 x 35 menit; tanpa istirahat.
- Tombol "Layar Penuh" di pojok kanan atas: sekali ketuk
  halaman masuk fullscreen (Chromium/IFP), ketuk lagi
  untuk keluar. Reload otomatis tiap 5 menit tidak
  mengeluarkan halaman dari fullscreen.
- MODE KIOSK (?kiosk=1): full layar saja - tombol Suara /
  Layar Penuh, navigasi hari, pemilih tanggal, dan catatan
  kaki disembunyikan, tabel memenuhi layar, kursor hilang
  sesudah 3 detik diam. Ketukan pertama di mana saja
  mencoba masuk fullscreen + membuka kunci audio. Keluar
  dari mode kiosk: klik-ganda pada bar judul (kembali ke
  tampilan biasa, tanggal tetap sama). Tombol "Mode Kiosk"
  di tampilan biasa membuka ?kiosk=1.
- Baris sesi yang sudah selesai dihilangkan otomatis
  (hanya untuk hari ini; melihat tanggal lain tampil
  lengkap). Kalau semua sesi sudah selesai, tampil
  pesan "Semua sesi hari ini sudah selesai."
- Suara ganti sesi: saat sesi baru mulai, halaman
  membunyikan MP3 pra-rekam yang sama dengan tv.php
  (suara/sesi-N.mp3, atau suara/gelombang-N.mp3 di hari
  gelombang). File-file itu harus ada di folder suara/
  — salin dari suara-asesmen.zip bila belum terpasang
  untuk tv.php. Tombol "Suara" di kanan atas mengaktifkan
  / mematikan suara (pilihan tersimpan); browser baru
  mengizinkan bunyi sesudah ada ketukan pengguna, jadi
  ketuk sekali tombol itu (atau di mana saja di halaman)
  untuk membuka kunci audio. Tiap sesi diumumkan sekali
  saja, tidak berulang walau halaman dimuat ulang.
- Pasang: scp ke folder yang sama dengan
  jadwal_pengawas_view.php, lalu php -l di Debian.
  Alamatnya sama seperti halaman jadwal pengawas biasa,
  tinggal ganti nama file menjadi jadwal_pengawas_publik.php
=====================================================
*/

date_default_timezone_set('Asia/Makassar');

/*
=====================================================
TANGGAL (?tanggal=YYYY-MM-DD, default hari ini)
=====================================================
*/
$tanggal = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
}

/* Mode kiosk (?kiosk=1): full layar saja, tanpa tombol/navigasi. */
$is_kiosk = (isset($_GET['kiosk']) && $_GET['kiosk'] !== '0' && $_GET['kiosk'] !== '')
    || (isset($_GET['mode']) && $_GET['mode'] === 'kiosk');

/* Penyembunyian sesi yang sudah lewat hanya berlaku untuk hari ini. */
$is_hari_ini = ($tanggal === date('Y-m-d'));

/*
=====================================================
LOAD JSON
Struktur: [tanggal][sesi][R1|R2|R3] = ['guru'=>..., 'username'=>...]
=====================================================
*/
$jadwalpengawas = [];
$jsonfile = $CFG->dataroot . '/jadwal_pengawas.json';

if (file_exists($jsonfile)) {
    $json = file_get_contents($jsonfile);
    $decoded = json_decode($json, true);
    if (is_array($decoded)) {
        $jadwalpengawas = $decoded;
    }
}

$jadwal_hari_ini = isset($jadwalpengawas[$tanggal]) && is_array($jadwalpengawas[$tanggal])
    ? $jadwalpengawas[$tanggal]
    : [];

/*
=====================================================
NAMA HARI / BULAN INDONESIA (manual, tanpa locale)
=====================================================
*/
$nama_hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$nama_bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$ts_tanggal = strtotime($tanggal);
$hari_ini_teks = $nama_hari[(int) date('w', $ts_tanggal)]
    . ', ' . date('d', $ts_tanggal)
    . ' ' . $nama_bulan[(int) date('n', $ts_tanggal)]
    . ' ' . date('Y', $ts_tanggal);
$hari_en = strtolower(date('l', $ts_tanggal));

/*
=====================================================
HARI GELOMBANG (tanggal terakhir di JSON, sesi <= 3,
sementara hari lain 7 sesi) — aturan yang sama dengan
jadwal_pengawas_view.php
=====================================================
*/
$is_gelombang = false;

if (!empty($jadwalpengawas)) {
    $tanggal_terakhir = max(array_keys($jadwalpengawas));
    $max_sesi_keseluruhan = 0;
    foreach ($jadwalpengawas as $tgl => $sesi_hari) {
        if (is_array($sesi_hari) && !empty($sesi_hari)) {
            $max_sesi_keseluruhan = max($max_sesi_keseluruhan, max(array_keys($sesi_hari)));
        }
    }
    $is_gelombang = $tanggal === $tanggal_terakhir
        && !empty($jadwal_hari_ini)
        && count($jadwal_hari_ini) <= 3
        && $max_sesi_keseluruhan > 3;
}

/*
=====================================================
HITUNG JAM SESI HARI INI
=====================================================
*/
function buat_sesi($mulai_pukul, $jumlah, $durasi_menit) {
    $hasil = [];
    $current = strtotime($mulai_pukul);
    for ($i = 1; $i <= $jumlah; $i++) {
        $mulai = date('H:i:s', $current);
        $selesai = date('H:i:s', strtotime('+' . $durasi_menit . ' minutes', $current));
        $hasil[$i] = ['sesi' => $i, 'mulai' => $mulai, 'selesai' => $selesai];
        $current = strtotime($selesai);
    }
    return $hasil;
}

$MULAI = '07:45';

if ($is_gelombang) {
    $sesiasesmen = buat_sesi($MULAI, count($jadwal_hari_ini), 35);
} elseif ($hari_en === 'friday') {
    $sesiasesmen = buat_sesi($MULAI, 7, 30);
} else {
    $sesiasesmen = buat_sesi($MULAI, 7, 70);
}

/*
=====================================================
SESI YANG SEDANG / BERIKUTNYA (dihitung server,
untuk pewarnaan awal; JavaScript memperbaruinya
tiap detik tanpa reload)
=====================================================
*/
$sekarang_detik = (int) date('G') * 3600 + (int) date('i') * 60 + (int) date('s');
$sesi_sedang = null;
$sesi_berikut = null;

if ($is_hari_ini) {
    foreach ($sesiasesmen as $s) {
        $m = strtotime($s['mulai']) - strtotime('today');
        $e = strtotime($s['selesai']) - strtotime('today');
        if ($sekarang_detik >= $m && $sekarang_detik < $e) {
            $sesi_sedang = $s['sesi'];
        } elseif ($m > $sekarang_detik && $sesi_berikut === null) {
            $sesi_berikut = $s['sesi'];
        }
    }
}

/*
=====================================================
NAVIGASI HARI (hanya tanggal yang ada di JSON)
=====================================================
*/
$tanggal_tersedia = array_keys($jadwalpengawas);
sort($tanggal_tersedia);
$idx = array_search($tanggal, $tanggal_tersedia);
$tanggal_sebelum = ($idx !== false && $idx > 0) ? $tanggal_tersedia[$idx - 1] : null;
$tanggal_sesudah = ($idx !== false && $idx < count($tanggal_tersedia) - 1) ? $tanggal_tersedia[$idx + 1] : null;

/* Data sesi untuk JavaScript (countdown). */
$sesi_js = [];
foreach ($sesiasesmen as $s) {
    $sesi_js[] = [
        'sesi' => $s['sesi'],
        'label' => $is_gelombang ? 'Gelombang ' . $s['sesi'] : 'Sesi ' . $s['sesi'],
        'mulai' => $s['mulai'],
        'selesai' => $s['selesai'],
    ];
}

function esc($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="300">
<title>Jadwal Pengawas Asesmen — <?= esc($hari_ini_teks); ?></title>
<style>
    * { box-sizing: border-box; }
    body {
        margin: 0;
        font-family: "Segoe UI", Arial, Helvetica, sans-serif;
        background: #f4f6f8;
        color: #212529;
    }
    .bar-atas {
        background: #1b2a4a;
        color: #fff;
        padding: 14px 28px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }
    .bar-atas h1 {
        margin: 0;
        font-size: 34px;
        line-height: 1.1;
    }
    .bar-atas .sub {
        font-size: 19px;
        opacity: .85;
        margin-top: 4px;
    }
    .jam-besar {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }
    .jam-besar .jam {
        font-size: 52px;
        font-weight: 700;
        line-height: 1;
        letter-spacing: 2px;
    }
    .jam-besar .ket {
        font-size: 17px;
        opacity: .85;
        margin-top: 4px;
    }
    .btn-fs {
        align-self: center;
        font-size: 19px;
        font-weight: 700;
        color: #fff;
        background: rgba(255,255,255,.15);
        border: 2px solid rgba(255,255,255,.6);
        border-radius: 8px;
        padding: 10px 18px;
        cursor: pointer;
        white-space: nowrap;
    }
    .btn-fs:hover { background: rgba(255,255,255,.3); }
    .pita-countdown {
        background: #0d6efd;
        color: #fff;
        text-align: center;
        padding: 18px 20px 20px;
    }
    .pita-countdown.selesai { background: #6c757d; }
    .pita-countdown.istirahat { background: #fd7e14; }
    /* Warna pita saat sesi berjalan: satu warna per sesi (1-7). */
    .pita-countdown.sesi-1 { background: #0d6efd; }
    .pita-countdown.sesi-2 { background: #198754; }
    .pita-countdown.sesi-3 { background: #6f42c1; }
    .pita-countdown.sesi-4 { background: #d63384; }
    .pita-countdown.sesi-5 { background: #20c997; }
    .pita-countdown.sesi-6 { background: #dc3545; }
    .pita-countdown.sesi-7 { background: #fd7e14; }
    .pita-countdown .label {
        font-size: 28px;
        letter-spacing: 1px;
        opacity: .9;
    }
    .pita-countdown .angka {
        font-size: 84px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        line-height: 1.05;
    }
    .pita-countdown .bar-luar {
        max-width: 900px;
        height: 14px;
        background: rgba(255,255,255,.35);
        border-radius: 5px;
        margin: 8px auto 0;
        overflow: hidden;
    }
    .pita-countdown .bar-dalam {
        height: 100%;
        width: 0%;
        background: #fff;
        border-radius: 5px;
        transition: width 1s linear;
    }
    .bungkus {
        padding: 18px 28px 24px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        background: #fff;
        font-size: 19px;
    }
    thead th {
        background: #212529;
        color: #fff;
        text-align: left;
        padding: 12px 14px;
        font-size: 18px;
    }
    tbody td {
        padding: 11px 14px;
        border-bottom: 1px solid #dee2e6;
    }
    tbody tr:nth-child(even) td { background: #f2f2f2; }
    tbody tr.sedang td {
        background: #d4edda;
        font-weight: 700;
    }
    tbody tr.berikutnya td {
        background: #fff3cd;
    }
    .lencana {
        display: inline-block;
        font-size: 14px;
        font-weight: 700;
        padding: 2px 10px;
        border-radius: 20px;
        margin-left: 10px;
        vertical-align: middle;
    }
    .lencana.sedang { background: #198754; color: #fff; }
    .lencana.berikutnya { background: #ffc107; color: #212529; }
    .kosong {
        text-align: center;
        color: #6c757d;
        font-style: italic;
        padding: 26px !important;
    }
    .nav-bawah {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin-top: 18px;
        font-size: 18px;
    }
    .nav-bawah a {
        color: #0d6efd;
        text-decoration: none;
        font-weight: 700;
    }
    .nav-bawah a.nonaktif { color: #adb5bd; pointer-events: none; }
    .nav-bawah form { display: inline; }
    .nav-bawah input[type="date"] {
        font-size: 18px;
        padding: 6px 10px;
        border: 1px solid #ced4da;
        border-radius: 6px;
    }
    .catatan {
        text-align: center;
        color: #6c757d;
        font-size: 15px;
        margin-top: 14px;
    }
    /* MODE KIOSK: full layar saja — sembunyikan semua kontrol. */
    body.kiosk { height: 100vh; display: flex; flex-direction: column; overflow: hidden; }
    body.kiosk .btn-fs, body.kiosk .nav-bawah, body.kiosk .catatan { display: none !important; }
    body.kiosk .bungkus { flex: 1; display: flex; flex-direction: column; min-height: 0; padding-bottom: 18px; }
    body.kiosk table { flex: 1; font-size: 22px; }
    body.kiosk tbody td { padding: 16px 14px; }
    body.kiosk .pita-countdown { padding: 22px 20px 26px; }
    body.kiosk .pita-countdown .label { font-size: 32px; }
    body.kiosk .pita-countdown .angka { font-size: 110px; }
    body.kiosk.kursor-sembunyi { cursor: none; }
    body.kiosk.kursor-sembunyi * { cursor: none !important; }
</style>
</head>
<body<?= $is_kiosk ? ' class="kiosk"' : ''; ?>>

<div class="bar-atas" id="bar-atas">
    <div>
        <h1>Jadwal Pengawas Asesmen</h1>
        <div class="sub"><?= esc($hari_ini_teks); ?> &middot; SMAN 2 Kandangan</div>
    </div>
    <div class="jam-besar">
        <div class="jam" id="jam">--:--:--</div>
    </div>
    <button type="button" class="btn-fs" id="btn-suara" onclick="toggleSuara()">Suara: Mati</button>
    <button type="button" class="btn-fs" id="btn-fs" onclick="toggleFullscreen()">&#9974; Layar Penuh</button>
    <?php if (!$is_kiosk): ?><button type="button" class="btn-fs" id="btn-kiosk" onclick="masukKiosk()">&#9635; Mode Kiosk</button><?php endif; ?>
</div>

<div class="pita-countdown" id="pita">
    <div class="label" id="cd-label">Memuat&hellip;</div>
    <div class="angka" id="cd-angka">--:--:--</div>
    <div class="bar-luar"><div class="bar-dalam" id="cd-bar"></div></div>
</div>

<div class="bungkus">
    <table>
        <thead>
            <tr>
                <th style="width:130px">Sesi</th>
                <th style="width:190px">Waktu</th>
                <th>Ruang 1</th>
                <th>Ruang 2</th>
                <th>Ruang 3</th>
            </tr>
        </thead>
        <tbody id="tbody-jadwal">
        <?php
        $ada_baris = false;
        if (!empty($jadwal_hari_ini)) {
            foreach ($jadwal_hari_ini as $sesi => $ruang) {
                $waktu = '-';
                if (!empty($sesiasesmen[$sesi])) {
                    $waktu = substr($sesiasesmen[$sesi]['mulai'], 0, 5)
                        . ' s/d ' . substr($sesiasesmen[$sesi]['selesai'], 0, 5);
                }
                /* Baris sesi yang sudah selesai dihilangkan (hari ini saja). */
                if ($is_hari_ini && !empty($sesiasesmen[$sesi])) {
                    $selesai_detik = strtotime($sesiasesmen[$sesi]['selesai']) - strtotime('today');
                    if ($sekarang_detik >= $selesai_detik) {
                        continue;
                    }
                }
                $ada_baris = true;
                $label_sesi = $is_gelombang ? 'Gelombang ' . (int) $sesi : (int) $sesi;
                $kelas = '';
                $lencana = '';
                if ($sesi_sedang !== null && (int) $sesi === (int) $sesi_sedang) {
                    $kelas = 'sedang';
                    $lencana = '<span class="lencana sedang">SEDANG BERLANGSUNG</span>';
                } elseif ($sesi_berikut !== null && (int) $sesi === (int) $sesi_berikut) {
                    $kelas = 'berikutnya';
                    $lencana = '<span class="lencana berikutnya">BERIKUTNYA</span>';
                }
                $mulai_attr = !empty($sesiasesmen[$sesi]) ? $sesiasesmen[$sesi]['mulai'] : '';
                $selesai_attr = !empty($sesiasesmen[$sesi]) ? $sesiasesmen[$sesi]['selesai'] : '';
                ?>
                <tr class="<?= $kelas; ?>" data-sesi="<?= (int) $sesi; ?>"
                    data-mulai="<?= esc($mulai_attr); ?>" data-selesai="<?= esc($selesai_attr); ?>">
                    <td><?= esc($label_sesi); ?><?= $lencana; ?></td>
                    <td><?= esc($waktu); ?></td>
                    <td><?= esc($ruang['R1']['guru'] ?? '-'); ?></td>
                    <td><?= esc($ruang['R2']['guru'] ?? '-'); ?></td>
                    <td><?= esc($ruang['R3']['guru'] ?? '-'); ?></td>
                </tr>
                <?php
            }
            /* Baris ini ditampilkan JavaScript saat sesi terakhir berakhir;
               langsung tampil kalau halaman dibuka sesudah semua sesi selesai. */
            ?>
            <tr id="baris-selesai"<?= (!$ada_baris && $is_hari_ini) ? '' : ' style="display:none"'; ?>><td colspan="5" class="kosong">Semua sesi hari ini sudah selesai.</td></tr>
            <?php
        } else {
            ?>
            <tr><td colspan="5" class="kosong">Tidak ada jadwal pengawas untuk tanggal ini.</td></tr>
            <?php
        }
        ?>
        </tbody>
    </table>

    <div class="nav-bawah">
        <a href="?tanggal=<?= esc($tanggal_sebelum ?? $tanggal); ?>"
           class="<?= $tanggal_sebelum ? '' : 'nonaktif'; ?>">&larr; Hari sebelumnya</a>
        <form method="get" action="">
            <label for="tanggal"><strong>Lihat tanggal:</strong></label>
            <input type="date" id="tanggal" name="tanggal" value="<?= esc($tanggal); ?>"
                   onchange="this.form.submit();">
        </form>
        <a href="?tanggal=<?= esc($tanggal_sesudah ?? $tanggal); ?>"
           class="<?= $tanggal_sesudah ? '' : 'nonaktif'; ?>">Hari berikutnya &rarr;</a>
    </div>

    <div class="catatan">
        Halaman publik &mdash; tidak perlu login. Halaman memuat ulang otomatis tiap 5 menit.
    </div>
</div>

<script>
/*
 * Jam + countdown berbasis WAKTU SERVER (WITA).
 * serverEpochMs = waktu server saat halaman dibuat;
 * jam perangkat hanya dipakai untuk mengukur waktu
 * yang berlalu sejak halaman dimuat, bukan sebagai
 * sumber jam — jadi aman walau IFP/TV tersetel WIB.
 */
var serverEpochMs = <?= (int) time() * 1000; ?>;
var pageLoadedAt = Date.now();
var sesi = <?= json_encode($sesi_js, JSON_UNESCAPED_UNICODE); ?>;
var isHariIni = <?= $is_hari_ini ? 'true' : 'false'; ?>;
var isGelombang = <?= $is_gelombang ? 'true' : 'false'; ?>;
var tanggalParam = <?= json_encode($tanggal, JSON_UNESCAPED_UNICODE); ?>;
var isKiosk = <?= $is_kiosk ? 'true' : 'false'; ?>;
var tanggalTeks = <?= json_encode($hari_ini_teks, JSON_UNESCAPED_UNICODE); ?>;

function pad(n) { return (n < 10 ? '0' : '') + n; }

function keDetik(jam) {
    var p = jam.split(':');
    return (+p[0]) * 3600 + (+p[1]) * 60 + (+p[2]);
}

function fmt(detik) {
    if (detik < 0) { detik = 0; }
    var j = Math.floor(detik / 3600);
    var m = Math.floor((detik % 3600) / 60);
    var d = detik % 60;
    return pad(j) + ':' + pad(m) + ':' + pad(d);
}

function tick() {
    var now = new Date(serverEpochMs + (Date.now() - pageLoadedAt));
    document.getElementById('jam').textContent =
        pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());

    var nowDetik = now.getHours() * 3600 + now.getMinutes() * 60 + now.getSeconds();
    var pita = document.getElementById('pita');
    var label = document.getElementById('cd-label');
    var angka = document.getElementById('cd-angka');
    var bar = document.getElementById('cd-bar');

    /* Melihat tanggal lain: tidak ada countdown (jam hari ini tidak berlaku). */
    if (!isHariIni) {
        label.textContent = 'JADWAL ' + tanggalTeks.toUpperCase();
        angka.textContent = '--:--:--';
        bar.style.width = '0%';
        pita.className = 'pita-countdown selesai';
        return;
    }

    var sedang = null, berikut = null;
    for (var i = 0; i < sesi.length; i++) {
        var s = sesi[i];
        if (nowDetik >= keDetik(s.mulai) && nowDetik < keDetik(s.selesai)) { sedang = s; }
        if (keDetik(s.mulai) > nowDetik && !berikut) { berikut = s; }
    }

    /* Ganti sesi: bunyikan pengumuman sekali per sesi. */
    if (sedang && sedang.sesi !== sesiTerakhir) {
        sesiTerakhir = sedang.sesi;
        putarSuara(sedang.sesi);
    } else if (!sedang) {
        sesiTerakhir = null;
    }

    if (sedang) {
        var sisa = keDetik(sedang.selesai) - nowDetik;
        var jalan = nowDetik - keDetik(sedang.mulai);
        var total = keDetik(sedang.selesai) - keDetik(sedang.mulai);
        label.textContent = sedang.label.toUpperCase() + ' BERAKHIR DALAM';
        angka.textContent = fmt(sisa);
        bar.style.width = (total > 0 ? (jalan / total * 100) : 0) + '%';
        pita.className = 'pita-countdown sesi-' + sedang.sesi;
    } else if (berikut) {
        label.textContent = berikut.label.toUpperCase() + ' DIMULAI DALAM';
        angka.textContent = fmt(keDetik(berikut.mulai) - nowDetik);
        bar.style.width = '0%';
        pita.className = 'pita-countdown istirahat';
    } else if (sesi.length === 0) {
        label.textContent = 'TIDAK ADA JADWAL PENGAWAS HARI INI';
        angka.textContent = '--:--:--';
        bar.style.width = '0%';
        pita.className = 'pita-countdown selesai';
    } else {
        label.textContent = 'ASESMEN HARI INI SELESAI';
        angka.textContent = '--:--:--';
        bar.style.width = '100%';
        pita.className = 'pita-countdown selesai';
    }

    /* Sembunyikan baris sesi yang sudah selesai (hari ini saja),
       perbarui pewarnaan baris tanpa reload. */
    var baris = document.querySelectorAll('#tbody-jadwal tr[data-sesi]');
    var terlihat = 0;
    for (var j = 0; j < baris.length; j++) {
        var tr = baris[j];
        var mulai = keDetik(tr.getAttribute('data-mulai') || '00:00:00');
        var selesai = keDetik(tr.getAttribute('data-selesai') || '00:00:00');
        if (isHariIni && nowDetik >= selesai) {
            tr.style.display = 'none';
            continue;
        }
        tr.style.display = '';
        terlihat++;
        var badge = tr.querySelector('.lencana');
        if (nowDetik >= mulai && nowDetik < selesai) {
            tr.className = 'sedang';
            if (badge) { badge.className = 'lencana sedang'; badge.textContent = 'SEDANG BERLANGSUNG'; }
        } else if (berikut && +tr.getAttribute('data-sesi') === berikut.sesi) {
            tr.className = 'berikutnya';
            if (badge) { badge.className = 'lencana berikutnya'; badge.textContent = 'BERIKUTNYA'; }
        } else {
            tr.className = '';
            if (badge) { badge.remove(); }
        }
    }
    var barisSelesai = document.getElementById('baris-selesai');
    if (barisSelesai) {
        barisSelesai.style.display =
            (isHariIni && sesi.length > 0 && terlihat === 0) ? '' : 'none';
    }
}

/* Variabel suara harus terisi SEBELUM tick() pertama jalan,
   karena tick() mendeteksi ganti sesi dan memutar suara. */
var suaraAktif = false;
try { suaraAktif = (localStorage.getItem('pengawas_publik_suara') === '1'); } catch (e) {}
var audioAktif = null;
var suaraTertunda = null;
var sesiTerakhir = null;

setInterval(tick, 1000);
tick();

/*
 * Suara ganti sesi: MP3 pra-rekam yang sama dengan tv.php
 * (suara/sesi-N.mp3, suara/gelombang-N.mp3 di hari gelombang).
 * Browser baru mengizinkan bunyi sesudah ada ketukan pengguna,
 * jadi ketukan pertama (tombol Suara, atau di mana saja di
 * halaman) membuka kunci audio; pengumuman yang tertahan
 * dibunyikan pada ketukan itu.
 */

function namaFileSuara(no) {
    return 'suara/' + (isGelombang ? 'gelombang-' : 'sesi-') + no + '.mp3';
}

function putarSuara(no) {
    if (!suaraAktif) { return; }
    var kunci = 'pengawas_suara_' + tanggalParam + '_' + no;
    try { if (sessionStorage.getItem(kunci)) { return; } } catch (e) {}
    if (audioAktif) { try { audioAktif.pause(); } catch (e) {} }
    var a = new Audio(namaFileSuara(no));
    audioAktif = a;
    var p = null;
    try { p = a.play(); } catch (e) { p = null; }
    if (p && p.then) {
        p.then(function () {
            try { sessionStorage.setItem(kunci, '1'); } catch (e) {}
        }).catch(function () { suaraTertunda = no; });
    } else {
        try { sessionStorage.setItem(kunci, '1'); } catch (e) {}
    }
}

function perbaruiTombolSuara() {
    var b = document.getElementById('btn-suara');
    if (b) { b.innerHTML = suaraAktif ? '&#128266; Suara: Nyala' : '&#128507; Suara: Mati'; }
}

function toggleSuara() {
    suaraAktif = !suaraAktif;
    try { localStorage.setItem('pengawas_publik_suara', suaraAktif ? '1' : '0'); } catch (e) {}
    perbaruiTombolSuara();
    if (suaraAktif) {
        /* Ketukan ini membuka kunci audio; kalau ada sesi yang
           sedang berjalan, bunyikan pengumumannya sekarang
           (sekaligus tes suara). */
        if (sesiTerakhir) { putarSuara(sesiTerakhir); }
        else if (suaraTertunda) { var no = suaraTertunda; suaraTertunda = null; putarSuara(no); }
    } else {
        if (audioAktif) { try { audioAktif.pause(); } catch (e) {} }
        suaraTertunda = null;
    }
}

document.addEventListener('pointerdown', function () {
    if (suaraAktif && suaraTertunda) {
        var no = suaraTertunda; suaraTertunda = null; putarSuara(no);
    }
});
document.addEventListener('keydown', function () {
    if (suaraAktif && suaraTertunda) {
        var no = suaraTertunda; suaraTertunda = null; putarSuara(no);
    }
});
perbaruiTombolSuara();

/* Masuk mode kiosk: tambah ?kiosk=1, tanggal tetap sama. */
function masukKiosk() {
    var u = new URL(window.location.href);
    u.searchParams.set('kiosk', '1');
    window.location.href = u.toString();
}

/* MODE KIOSK: full layar saja. Ketukan pertama di mana saja
   mencoba masuk fullscreen (browser hanya mengizinkan
   fullscreen sesudah ketukan pengguna) + membuka kunci audio.
   Klik-ganda pada bar judul keluar dari mode kiosk.
   Kursor hilang sesudah 3 detik diam, muncul lagi saat mouse bergerak. */
if (isKiosk) {
    var kioskFsDicoba = false;
    var kioskTimerKursor = null;
    function kioskMasukFullscreen(dariKetukan) {
        if (kioskFsDicoba || document.fullscreenElement || document.webkitFullscreenElement) { return; }
        /* Percobaan saat muat tidak mengunci: browser hampir pasti
           menolak fullscreen tanpa ketukan, jadi ketukan pertama
           harus tetap boleh mencoba lagi. */
        if (dariKetukan) { kioskFsDicoba = true; }
        var el = document.documentElement;
        try {
            if (el.requestFullscreen) { var pr = el.requestFullscreen(); if (pr && pr.catch) { pr.catch(function () { kioskFsDicoba = false; }); } }
            else if (el.webkitRequestFullscreen) { el.webkitRequestFullscreen(); }
        } catch (e) { kioskFsDicoba = false; }
    }
    /* Coba langsung saat muat (biasanya ditolak browser tanpa
       ketukan — gagal diam-diam, ketukan pertama yang mengunci). */
    kioskMasukFullscreen(false);
    document.addEventListener('pointerdown', function () {
        kioskMasukFullscreen(true);
        /* Ketukan ini juga membuka kunci audio bila suara aktif. */
        if (suaraAktif && suaraTertunda) {
            var no = suaraTertunda; suaraTertunda = null; putarSuara(no);
        }
    });
    document.getElementById('bar-atas').addEventListener('dblclick', function () {
        var u = new URL(window.location.href);
        u.searchParams.delete('kiosk');
        u.searchParams.delete('mode');
        window.location.href = u.toString();
    });
    function kioskSembunyikanKursor() {
        document.body.classList.add('kursor-sembunyi');
    }
    function kioskTampilkanKursor() {
        document.body.classList.remove('kursor-sembunyi');
        if (kioskTimerKursor) { clearTimeout(kioskTimerKursor); }
        kioskTimerKursor = setTimeout(kioskSembunyikanKursor, 3000);
    }
    document.addEventListener('mousemove', kioskTampilkanKursor);
    kioskTimerKursor = setTimeout(kioskSembunyikanKursor, 3000);
}

/* Layar penuh (Chromium/IFP): harus dipicu ketukan pengguna. */
function toggleFullscreen() {
    var el = document.documentElement;
    if (!document.fullscreenElement && !document.webkitFullscreenElement) {
        if (el.requestFullscreen) { el.requestFullscreen(); }
        else if (el.webkitRequestFullscreen) { el.webkitRequestFullscreen(); }
    } else {
        if (document.exitFullscreen) { document.exitFullscreen(); }
        else if (document.webkitExitFullscreen) { document.webkitExitFullscreen(); }
    }
}
function perbaruiTombolFs() {
    var aktif = !!(document.fullscreenElement || document.webkitFullscreenElement);
    document.getElementById('btn-fs').innerHTML =
        aktif ? '&#10005; Keluar Layar Penuh' : '&#9974; Layar Penuh';
}
document.addEventListener('fullscreenchange', perbaruiTombolFs);
document.addEventListener('webkitfullscreenchange', perbaruiTombolFs);
</script>

</body>
</html>
