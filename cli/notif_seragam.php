#!/usr/bin/env php
<?php
define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php'); // tetap load Moodle (untuk mtrace)
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');

/* ============================ CLI args ================================== */
$mode   = 'auto';
$targetOverride = null;
$debug  = false;
$groupOverride = null;
$jidmode = 'auto';

foreach ($argv as $arg) {
    if (preg_match('/^--mode=(.+)$/', $arg, $m))        $mode = strtolower($m[1]);
    elseif (preg_match('/^--target=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) $targetOverride = $m[1];
    elseif ($arg === '--debug')                          $debug = true;
    elseif (preg_match('/^--group=(.+)$/', $arg, $m))    $groupOverride = trim($m[1]);
    elseif (preg_match('/^--jid=(auto|raw|gus|both)$/i', $arg, $m)) $jidmode = strtolower($m[1]);
}

/* =================== Wablas Config dari Settings Plugin =================== */
$config = get_config('local_jurnalmengajar');

$WABLAS_TOKEN  = $config->apikey;
$WABLAS_SECRET = $config->secretkey;
$WABLAS_URL    = $config->wablas_url;
$GROUP_ID      = $groupOverride ?: $config->wablas_group;

/* ======================= Tentukan target (H) ============================ */
$now = new DateTimeImmutable('now', core_date::get_user_timezone_object());
if ($targetOverride) {
    $target = DateTime::createFromFormat('Y-m-d', $targetOverride, core_date::get_user_timezone_object());
    if (!$target) { mtrace("[ERR] Format --target harus YYYY-MM-DD"); exit(1); }
} else {
    if     ($mode === 'before') $target = (clone $now)->modify('+1 day'); // besok
    elseif ($mode === 'after')  $target = (clone $now)->modify('+2 day'); // lusa
    else                        $target = ((int)$now->format('H') < 20) ? (clone $now)->modify('+1 day') : (clone $now)->modify('+2 day');
}

/* ============================ Helpers =================================== */

function label_waktu(
    DateTimeInterface $now,
    DateTimeInterface $target
): string {

    $diffDays = (int)$now->diff($target)->format('%a');

    if ($diffDays === 1) return 'besok';
    if ($diffDays === 2) return 'lusa';
    return 'pada';
}

function week_of_month(DateTimeInterface $dt): int {
    return intdiv(((int)$dt->format('j')) - 1, 7) + 1;
}

/* ===================== Komponen tanggal & aturan ======================== */
$dowN    = (int)$target->format('N');  // 1=Sen..7=Ming
$dayNum  = (int)$target->format('j');  // 1..31
$wom = week_of_month($target);
$tanggal = tanggal_indo($target->getTimestamp(), 'judul');
$label   = label_waktu($now, $target);

// Daftar nama hari dipindahkan ke sini agar bisa digunakan untuk cek guru piket
$hariIndoList = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu'
];
$hariIndo = $hariIndoList[$dowN];
$targetDate = $target->format('Y-m-d');

if ($debug) {
    mtrace("DEBUG now      : ".$now->format('Y-m-d H:i:s'));
    mtrace("DEBUG target   : ".$target->format('Y-m-d').' ('.$target->format('l').')');
    mtrace("DEBUG week     : $wom  dayNum=$dayNum  dowN=$dowN");
    mtrace("DEBUG label    : $label");
    mtrace("DEBUG hari     : $hariIndo");
    mtrace("DEBUG group    : $GROUP_ID");
    mtrace("DEBUG jidmode  : $jidmode");
}

/* ========================== Bangun pesan ================================ */
$pesan = [];
$pesanadministrasi = [];

// 1) Rabu minggu pertama: PDH abu-abu
if ($dowN === 3 && $wom === 1) {
    $pesan[] = "Pengingat seragam $label $tanggal: Rabu Minggu Pertama — *Baju PDL Bungas*.";
}

// 2) KORPRI tiap tanggal 17
// Jika tanggal 17 bertepatan dengan hari Kamis,
// KORPRI tetap dikirim dan Sasirangan tidak ditampilkan.
if ($dayNum === 17) {
    $pesan[] = "Pengingat seragam $label $tanggal: *Baju KORPRI*";
}

// 3a) eDialog SKP tgl 1
if ($dayNum === 1) {
    $pesanadministrasi[] = "Pengingat $label $tanggal: untuk *mengisi e-Dialog* (periode tanggal 1–5).";
}

// 3b) eDialog SKP tgl 5
if ($dayNum === 5) {
    $pesanadministrasi[] = "Pengingat $label $tanggal: jangan lupa *mengisi eDialog* (periode tanggal 1–5). Abaikan bila sudah";
}

// 4) Kamis: Sasirangan
// TIDAK dikirim jika tanggal 17 karena pada tanggal 17 berlaku KORPRI.
if ($dowN === 4 && $dayNum !== 17) {
    $warna = [
        1 => 'warna biru terbaru',
        2 => 'warna hitam',
        3 => 'warna ungu',
        4 => 'warna hijau lumut',
        5 => 'warna bebas'
    ];

    if (isset($warna[$wom])) {
        $pesan[] = "Pengingat seragam $label $tanggal: Kamis Minggu ke-$wom — *Sasirangan {$warna[$wom]}*.";
    }
}

// 5) Pengingat Guru Piket
// Mengambil nama setting secara otomatis
// (contoh: 'guru_piket_senin', 'guru_piket_selasa')
$setting_piket = 'guru_piket_' . strtolower($hariIndo);

if (isset($config->$setting_piket) && trim($config->$setting_piket) !== '') {
    // Memecah teks berdasarkan baris baru (enter)
    $list_nama = explode("\n", trim($config->$setting_piket));

    // Membersihkan spasi kosong di tiap baris
    // dan membuang baris yang kosong
    $list_nama = array_filter(array_map('trim', $list_nama));

    if (!empty($list_nama)) {
        $pesan_piket = "Pengingat *Guru Piket* $label $tanggal:\n";
        $nomor = 1;

        foreach ($list_nama as $nama) {
            $pesan_piket .= "  $nomor. $nama\n";
            $nomor++;
        }

        $pesan[] = trim($pesan_piket);
    }
}

/* ====================== Filter Hari Sekolah ====================== */
/*
 * Pengingat seragam dan guru piket hanya untuk hari sekolah yang
 * tidak libur. Pengingat administrasi (e-Dialog) tetap dikirim
 * walau libur, tetapi tidak ikut membawa pengingat seragam/piket.
 */
$hariSekolah = jurnalmengajar_get_hari_sekolah();
if (!isset($hariSekolah[$hariIndo])) {
    mtrace("Hari $hariIndo bukan hari sekolah, pengingat seragam/piket dilewati.");
    $pesan = [];
} else if (jurnalmengajar_cek_libur($targetDate)) {
    mtrace("Tanggal $targetDate adalah hari libur, pengingat seragam/piket dilewati.");
    $pesan = [];
}

$pesan = array_merge($pesanadministrasi, $pesan);

/* ====================== Pengecekan Akhir Pesan ====================== */
if (empty($pesan)) {
    mtrace("[INFO] Tidak ada notifikasi untuk $label ($tanggal).");
    if (!$debug) mtrace("      (Gunakan --debug, atau --mode=before / --target=YYYY-MM-DD)");
    exit(0);
}

$header = "📣 *Pengumuman Pengingat*\n";
$footer = "\n_Dikirim otomatis melalui server SiM_.Terima kasih 🙏";
$body   = implode("\n", array_map(fn($p) => "• ".$p, $pesan));
$message = $header.$body.$footer;

/* ===================== Kirim ke Wablas (Group) ========================== */
// sesuai dokumentasi: phone = Group ID/JID, dan isGroup = 'true'
function wablas_send_group($url, $token, $secret, $groupjid, $message, $debug = false) {
    $payload = [
        "data" => [[
            "phone"    => $groupjid,
            "message"  => $message,
            "isGroup"  => "true",   // HARUS string "true" sesuai contoh dok
        ]]
    ];
    $auth = $token . '.' . $secret;

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: $auth",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $resp  = curl_exec($ch);
    $errno = curl_errno($ch);
    $err   = curl_error($ch);
    curl_close($ch);

    if ($debug) {
        mtrace("DEBUG req.body: ".substr(json_encode($payload), 0, 400));
        if ($errno) mtrace("DEBUG cURL   : ($errno) $err");
        mtrace("DEBUG resp    : ".substr((string)$resp, 0, 400));
    }

    if ($errno === 0 && $resp) {
        $j = json_decode($resp, true);
        if (is_array($j)) {
            if ((isset($j['code']) && (int)$j['code'] === 200) ||
                (isset($j['success']) && $j['success'] === true) ||
                (isset($j['status']) && ($j['status'] === true || $j['status'] === 'success'))) {
                return true;
            }
        }
        if (stripos((string)$resp, 'success') !== false) return true;
    }
    return false;
}

/* ============ Siapkan kandidat JID sesuai --jid ============ */
$candidates = [];
switch ($jidmode) {
    case 'raw':
        $candidates = [$GROUP_ID];
        break;
    case 'gus':
        $candidates = [str_contains($GROUP_ID, '@g.us') ? $GROUP_ID : $GROUP_ID.'@g.us'];
        break;
    case 'both':
        $candidates = array_values(array_unique([
            $GROUP_ID,
            str_contains($GROUP_ID, '@g.us') ? $GROUP_ID : $GROUP_ID.'@g.us'
        ]));
        break;
    case 'auto':
    default:
        $candidates = [str_contains($GROUP_ID, '@g.us') ? $GROUP_ID : $GROUP_ID.'@g.us'];
        break;
}

if ($debug) mtrace("DEBUG try phones: ".implode(', ', $candidates));

$sent = false;
foreach ($candidates as $jid) {
    if (wablas_send_group($WABLAS_URL, $WABLAS_TOKEN, $WABLAS_SECRET, $jid, $message, $debug)) {
        mtrace("[OK] Notifikasi terkirim ke grup ($jid) — target: $tanggal, mode=$mode".($targetOverride ? ", override=$targetOverride" : "").".");
        $sent = true;
        break;
    } else {
        mtrace("[WARN] Gagal kirim ke: $jid, coba kandidat berikutnya…");
    }
}

// Catat hasil kirim ke berkas log di dataroot supaya jejaknya tetap ada
// sesudah cron selesai (23 Des 2026). Tanpa nomor/token di log.
global $CFG;
$logdir = $CFG->dataroot . '/logs';
if (!is_dir($logdir)) { mkdir($logdir, 0770, true); }
file_put_contents(
    $logdir . '/notif_seragam.log',
    date('Y-m-d H:i:s') . ' | target: ' . $tanggal . ' | mode=' . $mode
        . ' | status: ' . ($sent ? 'BERHASIL' : 'GAGAL') . "\n",
    FILE_APPEND
);

if (!$sent) {
    mtrace("[ERR] Semua percobaan gagal.");
    mtrace("     • Pastikan Group JID benar (format 120…-……@g.us)");
    mtrace("     • Device Wablas join grup & diizinkan");
    mtrace("     • Token & secret benar (Authorization: token.secret)");
    mtrace("     • Bisa coba: --group='120…-……@g.us' --jid=raw --debug");
}
