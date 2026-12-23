#!/usr/bin/env php
<?php
// =====================================================
// NOTIFIKASI PENGAWAS ASESMEN - CLI (CRON)
// =====================================================
// - Dijalankan crontab tiap 5 menit selama asesmen (ASAS/ASAJ), misal:
//   0,5,10,15,20,25,30,35,40,45,50,55 7-15 * * 1-5 /usr/bin/php /var/www/html/moodle/local/jurnalmengajar/cli/notif_pengawas.php >> /var/log/notif_pengawas.log 2>&1
//   (bentuk ringkasnya: bintang/garis-miring-5 7-15 * * 1-5 -
//   ditulis panjang di sini supaya tidak tertukar dengan
//   penutup komentar PHP.)
//   JANGAN jalankan manual saat cron aktif - kecuali
//   --dry-run - supaya WA tidak terkirim dua kali.
//   --force memang sengaja menembus pengaman itu, hanya
//   untuk tes ke satu sesi.
// - Membaca jadwal_pengawas.json di folder plugin
//   (struktur: [tanggal][sesi][R1|R2|R3] =
//   ['guru'=>..., 'username'=>...]) - file yang sama
//   dengan yang dibaca jadwal_pengawas_view.php dan
//   jadwal_pengawas_publik.php.
// - Aturan jam sesi SAMA dengan kedua halaman itu:
//   mulai 07:45; Senin-Kamis 7 x 70 menit;
//   Jumat 7 x 30 menit; hari gelombang (tanggal
//   terakhir di JSON, sesi <= 3) 3 x 35 menit;
//   tanpa istirahat.
// - Tiap sesi, WA dikirim ke nomor pribadi (profile
//   field 'nowa') guru pengawasnya, 30 menit sebelum
//   sesi mulai, berisi perintah supaya sudah berada
//   di ruang asesmen 10 menit sebelum sesi dimulai
//   (= 20 menit sesudah WA diterima).
//   Kalau seorang guru mengawasi sesi BERURUTAN
//   (mis. sesi 1 dan 2), sesi-sesi itu digabung jadi
//   satu WA saja yang dikirim 30 menit sebelum sesi
//   pertama dan mendaftar semua sesi + ruangnya —
//   jadi sesi ke-2 (dan ke-3, kalau berurutan) TIDAK
//   dikirim pesan lagi. Sesi yang tidak berurutan
//   tetap menerima WA sendiri.
// - Supaya cron 5-menitan tidak mengirim dua kali,
//   ada dua pengaman: (1) jendela kirim TEPAT 30 menit
//   - hanya pada menit yang dimulai tepat 30 menit
//   sebelum sesi (mis. sesi 07.45 hanya dikirim pada
//   07.15.00-07.15.59); kalau cron terlewat menit itu,
//   sesi itu TIDAK dikirim sama sekali; (2) file jejak
//   notif_pengawas_terkirim.json di folder plugin -
//   satu slot tanggal|sesi|ruang|username hanya
//   dikirim sekali.
// - Kalau tanggal target tercatat libur di setting
//   plugin (tanggallibur), tidak ada WA yang dikirim.
// - Pasang: scp ke folder cli/ plugin, lalu php -l
//   di Debian. Tes dulu:
//     php notif_pengawas.php --date=2026-12-03 --sesi=1 --dry-run --debug
//     php notif_pengawas.php --date=2026-12-03 --sesi=1 --force --debug
//   (yang kedua MENGIRIM WA sungguhan ke pengawas
//   sesi 1 tanggal itu - pakai hanya untuk tes.)

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php'); // tetap load Moodle (untuk mtrace)
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib_notifikasi.php');

/* ============================ CLI args ================================== */
$debug  = false;
$dryrun = false;
$force  = false;
$dateOverride = null;
$sesiOverride = null;
$menitSebelum = 30;   // WA dikirim sekian menit sebelum sesi mulai
$menitHadir   = 10;   // pengawas diminta sudah di ruang sekian menit sebelum sesi mulai
$namaUjian    = '';   // nama ujian di kalimat pesan (--nama=ASAS / --nama=ASAJ);
                      // kosong = generik "Asesmen", jadi script yang sama
                      // bisa dipakai ASAS maupun ASAJ tanpa ubah pesan.

foreach ($argv as $arg) {
    if ($arg === '--debug') {
        $debug = true;
    } elseif ($arg === '--dry-run') {
        $dryrun = true;
    } elseif ($arg === '--force') {
        $force = true;
    } elseif (preg_match('/^--nama=(.+)$/', $arg, $m)) {
        $namaUjian = trim($m[1]);
    } elseif (preg_match('/^--date=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $dateOverride = $m[1];
    } elseif (preg_match('/^--sesi=(\d+)$/', $arg, $m)) {
        $sesiOverride = (int)$m[1];
    } elseif (preg_match('/^--menit=(\d+)$/', $arg, $m)) {
        $menitSebelum = (int)$m[1];
    }
}

/* ======================= Tanggal target ================================= */
$tz = core_date::get_user_timezone_object();
$now = new DateTimeImmutable('now', $tz);
$tanggal = $dateOverride ?: $now->format('Y-m-d');
$tsTanggal = strtotime($tanggal);
$hariEn = strtolower(date('l', $tsTanggal));

if ($debug) {
    mtrace("DEBUG now      : " . $now->format('Y-m-d H:i:s'));
    mtrace("DEBUG tanggal  : $tanggal ($hariEn)");
    mtrace("DEBUG nama     : " . ($namaUjian !== '' ? $namaUjian : '(generik: Asesmen)'));
    mtrace("DEBUG menit    : kirim $menitSebelum mnt sebelum sesi, hadir $menitHadir mnt sebelum sesi");
    mtrace("DEBUG dry-run  : " . ($dryrun ? 'ya' : 'tidak') . "  force: " . ($force ? 'ya' : 'tidak'));
}

// Nama ujian di kalimat pesan: kalau --nama diisi (ASAS /
// ASAJ), nama itu yang dipakai; kalau tidak, kalimatnya
// generik ("Pengingat Pengawas Asesmen", "Sesi 1 hari
// ini, ...") — benar untuk ASAS maupun ASAJ.
$judulUjian = $namaUjian !== '' ? $namaUjian : 'Asesmen';
$sisipUjian = $namaUjian !== '' ? $namaUjian . ' ' : '';

/* ======================= Libur? ========================================= */
if (!$force && function_exists('jurnalmengajar_cek_libur') && jurnalmengajar_cek_libur($tanggal)) {
    mtrace("[INFO] $tanggal adalah hari libur — tidak ada WA pengawas.");
    exit(0);
}

/* ======================= Load jadwal pengawas =========================== */
$jsonfile = __DIR__ . '/../jadwal_pengawas.json';
if (!file_exists($jsonfile)) {
    mtrace("[ERR] jadwal_pengawas.json tidak ditemukan: $jsonfile");
    exit(1);
}
$jadwalpengawas = json_decode(file_get_contents($jsonfile), true);
if (!is_array($jadwalpengawas)) {
    mtrace("[ERR] jadwal_pengawas.json rusak (bukan JSON array).");
    exit(1);
}
if (empty($jadwalpengawas[$tanggal])) {
    mtrace("[INFO] Tidak ada jadwal pengawas untuk $tanggal.");
    exit(0);
}
$jadwalHariIni = $jadwalpengawas[$tanggal];

/* ======================= Hari gelombang? =================================
   Aturan yang sama dengan jadwal_pengawas_publik.php:
   tanggal terakhir di JSON, sesi <= 3, sementara hari
   lain 7 sesi.
*/
$isGelombang = false;
$tanggalTerakhir = max(array_keys($jadwalpengawas));
$maxSesiKeseluruhan = 0;
foreach ($jadwalpengawas as $tgl => $sesiHari) {
    if (is_array($sesiHari) && !empty($sesiHari)) {
        $maxSesiKeseluruhan = max($maxSesiKeseluruhan, max(array_keys($sesiHari)));
    }
}
$isGelombang = $tanggal === $tanggalTerakhir
    && count($jadwalHariIni) <= 3
    && $maxSesiKeseluruhan > 3;

/* ======================= Hitung jam sesi ================================ */
function buat_sesi($mulaiPukul, $jumlah, $durasiMenit) {
    $hasil = [];
    $current = strtotime($mulaiPukul);
    for ($i = 1; $i <= $jumlah; $i++) {
        $mulai = date('H:i', $current);
        $selesai = date('H:i', strtotime('+' . $durasiMenit . ' minutes', $current));
        $hasil[$i] = ['sesi' => $i, 'mulai' => $mulai, 'selesai' => $selesai];
        $current = strtotime($selesai);
    }
    return $hasil;
}

$MULAI = '07:45';
if ($isGelombang) {
    $sesiWaktu = buat_sesi($MULAI, count($jadwalHariIni), 35);
} elseif ($hariEn === 'friday') {
    $sesiWaktu = buat_sesi($MULAI, 7, 30);
} else {
    $sesiWaktu = buat_sesi($MULAI, 7, 70);
}

if ($debug) {
    mtrace("DEBUG gelombang: " . ($isGelombang ? 'ya' : 'tidak'));
    foreach ($sesiWaktu as $s) {
        mtrace("DEBUG sesi {$s['sesi']}: {$s['mulai']}–{$s['selesai']}");
    }
}

/* ======================= File jejak terkirim ============================ */
$logTerkirimFile = __DIR__ . '/../notif_pengawas_terkirim.json';
$terkirim = [];
if (file_exists($logTerkirimFile)) {
    $isi = json_decode(file_get_contents($logTerkirimFile), true);
    if (is_array($isi)) {
        $terkirim = $isi;
    }
}
// Buang jejak lebih dari 2 hari lalu supaya file tidak menggelembung.
$batasLama = strtotime($tanggal . ' -2 days');
foreach ($terkirim as $kunci => $waktu) {
    $tglKunci = substr($kunci, 0, 10);
    if (strtotime($tglKunci) < $batasLama) {
        unset($terkirim[$kunci]);
    }
}
$terkirimBerubah = false;

/* ======================= Wablas (pribadi) ================================
   Payload sama seperti jurnalmengajar_kirim_wa() di
   lib_notifikasi.php (phone = nomor pribadi, bukan grup),
   tapi mengembalikan sukses/gagal per nomor supaya CLI
   tahu mana yang benar-benar terkirim (fungsi lib itu
   selalu mengembalikan true).
*/
$config = get_config('local_jurnalmengajar');
$WABLAS_TOKEN  = $config->apikey ?? '';
$WABLAS_SECRET = $config->secretkey ?? '';
$WABLAS_URL    = $config->wablas_url ?? '';

function wablas_send_personal($url, $token, $secret, $nomor, $message, $debug = false) {
    $payload = [
        "data" => [[
            "phone"    => $nomor,
            "message"  => $message,
            "secret"   => false,
            "priority" => false,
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $resp  = curl_exec($ch);
    $errno = curl_errno($ch);
    $err   = curl_error($ch);
    curl_close($ch);

    if ($debug) {
        if ($errno) {
            mtrace("DEBUG cURL   : ($errno) $err");
        }
        mtrace("DEBUG resp    : " . substr((string)$resp, 0, 400));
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
        if (stripos((string)$resp, 'success') !== false) {
            return true;
        }
    }
    return false;
}

/* ======================= Sapaan Bpk/Ibu dari field 'gender' ================
   Profile field 'gender' (L/P) sudah ada dan sudah dipakai kartu ujian,
   murid_kelas dan absensi untuk murid. Field yang sama dipakai di sini
   untuk guru pengawas: L -> 'Bpk', P -> 'Ibu'. Kalau belum terisi,
   fallback 'Bpk/Ibu' seperti sebelumnya, jadi WA tetap terkirim.
*/
function get_sapaan_guru($userid) {
    global $DB;

    $g = $DB->get_field_sql(
        "SELECT d.data FROM {user_info_data} d
           JOIN {user_info_field} f ON f.id = d.fieldid
          WHERE d.userid = :userid
            AND f.shortname = :shortname",
        ['userid' => (int)$userid, 'shortname' => 'gender']
    );

    $g = strtoupper(trim((string)$g));
    if ($g === 'L' || strpos($g, 'LAKI') === 0) {
        return 'Bpk';
    }
    if ($g === 'P' || strpos($g, 'PEREMPUAN') === 0) {
        return 'Ibu';
    }
    return 'Bpk/Ibu';
}

if (empty($WABLAS_TOKEN) || empty($WABLAS_SECRET) || empty($WABLAS_URL)) {
    mtrace("[ERR] Konfigurasi Wablas belum lengkap (apikey / secretkey / wablas_url di setting plugin).");
    exit(1);
}

/* ======================= Proses tiap sesi =============================== */
$tanggalTeks = tanggal_indo($tsTanggal, 'judul');
$dikirim = 0;
$dilewati = 0;
$gagal = 0;

/* ======================= Sesi per guru -> blok berurutan ================ */
// Satu guru bisa mengawasi beberapa sesi sehari. Sesi yang
// BERURUTAN (mis. sesi 1 dan 2) digabung jadi SATU blok:
// satu WA saja, dikirim 30 menit sebelum sesi pertama blok
// itu, dan isinya mendaftar semua sesi dalam blok itu
// (jam + ruang masing-masing). Jadi guru yang mengawasi
// sesi 1 dan 2 TIDAK menerima WA lagi untuk sesi 2.
// Sesi yang tidak berurutan (mis. sesi 1 lalu sesi 4)
// tetap blok sendiri dan tetap menerima WA sendiri.
$perGuru = [];
ksort($jadwalHariIni);
foreach ($jadwalHariIni as $sesi => $ruang) {
    $sesi = (int)$sesi;
    if (empty($sesiWaktu[$sesi])) {
        mtrace("[WARN] Sesi $sesi ada di JSON tapi tidak ada jamnya — dilewati.");
        continue;
    }
    foreach ($ruang as $kodeRuang => $info) {
        $username = trim($info['username'] ?? '');
        $namaGuru = trim($info['guru'] ?? $username);
        if ($username === '') {
            mtrace("[WARN] Sesi $sesi $kodeRuang: username kosong — dilewati.");
            continue;
        }
        if (!isset($perGuru[$username])) {
            $perGuru[$username] = ['nama' => $namaGuru, 'sesi' => []];
        }
        if (!isset($perGuru[$username]['sesi'][$sesi])) {
            $perGuru[$username]['sesi'][$sesi] = [];
        }
        $perGuru[$username]['sesi'][$sesi][] = $kodeRuang;
    }
}

foreach ($perGuru as $username => $guru) {
    $nomorSesi = array_keys($guru['sesi']);
    sort($nomorSesi, SORT_NUMERIC);

    // Bagi ke blok-blok sesi berurutan.
    $blok = [];
    $jalan = [$nomorSesi[0]];
    foreach (array_slice($nomorSesi, 1) as $s) {
        if ($s === end($jalan) + 1) {
            $jalan[] = $s;
        } else {
            $blok[] = $jalan;
            $jalan = [$s];
        }
    }
    $blok[] = $jalan;

    foreach ($blok as $sesiBlok) {
        $sesiAwal = $sesiBlok[0];
        $sesiAkhir = end($sesiBlok);
        if ($sesiOverride !== null && !in_array($sesiOverride, $sesiBlok, true)) {
            continue;
        }

        $sebutan = $isGelombang ? 'Gelombang' : 'Sesi';
        if (count($sesiBlok) === 1) {
            $labelBlok = "$sebutan $sesiAwal";
        } elseif (count($sesiBlok) === 2) {
            $labelBlok = "$sebutan {$sesiBlok[0]} dan {$sesiBlok[1]}";
        } else {
            $labelBlok = $sebutan . ' ' . implode(', ', array_slice($sesiBlok, 0, -1)) . ', dan ' . end($sesiBlok);
        }

        // Jendela kirim TEPAT $menitSebelum menit sebelum sesi
        // PERTAMA blok ini (sisa 29 mnt 01 dtk s/d 30 mnt 00 dtk).
        // Cron */5 hanya masuk menit ini sekali; kalau menit
        // ini terlewat, blok ini TIDAK dikirim sama sekali.
        // --force menembus jendela (untuk tes).
        $mulaiTs   = strtotime("$tanggal {$sesiWaktu[$sesiAwal]['mulai']}");
        $hadirTs   = $mulaiTs - ($menitHadir * 60);
        $sisaDetik = $mulaiTs - $now->getTimestamp();
        $sisaMenit = (int)floor($sisaDetik / 60);

        if (!$force) {
            if ($sisaDetik > ($menitSebelum * 60) || $sisaDetik <= (($menitSebelum - 1) * 60)) {
                if ($debug) {
                    mtrace("DEBUG $labelBlok ($username): sisa $sisaMenit mnt — bukan menit ke-$menitSebelum sebelum sesi pertama blok, dilewati.");
                }
                $dilewati++;
                continue;
            }
        }

        $kunci = "$tanggal|blok:$sesiAwal-$sesiAkhir|$username";

        if (!$force && isset($terkirim[$kunci])) {
            mtrace("[INFO] $labelBlok — $username sudah dikirim (" . $terkirim[$kunci] . "), dilewati.");
            $dilewati++;
            continue;
        }

        // username -> userid -> nomor WA (profile field 'nowa').
        $userid = $DB->get_field('user', 'id', ['username' => $username]);
        if (empty($userid)) {
            mtrace("[WARN] $labelBlok — username '$username' tidak ditemukan di Moodle, dilewati.");
            $gagal++;
            continue;
        }
        $nowa = get_user_nowa((int)$userid);
        if (empty($nowa)) {
            mtrace("[WARN] $labelBlok — {$guru['nama']} ($username) tidak punya nomor WA (field nowa kosong), dilewati.");
            $gagal++;
            continue;
        }

        // Sapaan Bpk/Ibu dari profile field 'gender' (L/P).
        // Kalau belum terisi, fallback 'Bpk/Ibu' seperti sebelumnya.
        $sapaan = get_sapaan_guru((int)$userid);

        if (count($sesiBlok) === 1) {
            $daftarRuang = [];
            foreach ($guru['sesi'][$sesiAwal] as $kodeRuang) {
                $daftarRuang[] = 'Ruang ' . preg_replace('/[^0-9]/', '', $kodeRuang);
            }
            $ruangTeks = implode(', ', $daftarRuang);

            $pesan = "🔔 *Pengingat Pengawas $judulUjian*\n"
                . "Yth. $sapaan {$guru['nama']},\n"
                . "$labelBlok {$sisipUjian}hari ini, $tanggalTeks, pukul "
                . substr($sesiWaktu[$sesiAwal]['mulai'], 0, 5) . "–"
                . substr($sesiWaktu[$sesiAwal]['selesai'], 0, 5)
                . " WITA, $ruangTeks.\n"
                . "Mohon sudah berada di ruang asesmen pukul "
                . date('H.i', $hadirTs)
                . " WITA ($menitHadir menit sebelum sesi dimulai).\n"
                . "Terima kasih 🙏\n"
                . "_Dikirim otomatis melalui server SiM_";
        } else {
            $baris = [];
            foreach ($sesiBlok as $s) {
                $ruangSesi = [];
                foreach ($guru['sesi'][$s] as $kodeRuang) {
                    $ruangSesi[] = 'Ruang ' . preg_replace('/[^0-9]/', '', $kodeRuang);
                }
                $baris[] = "• $sebutan $s, pukul "
                    . substr($sesiWaktu[$s]['mulai'], 0, 5) . "–"
                    . substr($sesiWaktu[$s]['selesai'], 0, 5)
                    . " WITA, " . implode(', ', $ruangSesi);
            }

            $pesan = "🔔 *Pengingat Pengawas $judulUjian*\n"
                . "Yth. $sapaan {$guru['nama']},\n"
                . "$labelBlok {$sisipUjian}hari ini, $tanggalTeks:\n"
                . implode("\n", $baris) . "\n"
                . "Mohon sudah berada di ruang asesmen pukul "
                . date('H.i', $hadirTs)
                . " WITA ($menitHadir menit sebelum sesi pertama dimulai).\n"
                . "Terima kasih 🙏\n"
                . "_Dikirim otomatis melalui server SiM_";
        }

        if ($dryrun) {
            mtrace("[DRY-RUN] $labelBlok — ke $nowa ({$guru['nama']}):");
            mtrace($pesan);
            $dikirim++;
            continue;
        }

        if (wablas_send_personal($WABLAS_URL, $WABLAS_TOKEN, $WABLAS_SECRET, $nowa, $pesan, $debug)) {
            mtrace("[OK] $labelBlok — WA terkirim ke {$guru['nama']} ($nowa).");
            $terkirim[$kunci] = $now->format('Y-m-d H:i:s');
            $terkirimBerubah = true;
            $dikirim++;
            // Simpan jejak LANGSUNG sesudah tiap WA terkirim
            // (bukan hanya di akhir script) — supaya guru
            // tidak menerima WA yang sama dua kali kalau
            // script berhenti / dijalankan ulang di tengah jalan.
            if (file_put_contents(
                $logTerkirimFile,
                json_encode($terkirim, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                LOCK_EX
            ) === false) {
                mtrace("[WARN] Gagal menyimpan jejak terkirim ($logTerkirimFile) — pastikan folder plugin bisa ditulisi cron.");
            }
        } else {
            mtrace("[ERR] $labelBlok — GAGAL kirim ke {$guru['nama']} ($nowa).");
            $gagal++;
        }
    }
}

/* ======================= Simpan jejak =================================== */
if ($terkirimBerubah && !$dryrun) {
    file_put_contents(
        $logTerkirimFile,
        json_encode($terkirim, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

mtrace("[INFO] Selesai $tanggal: dikirim=$dikirim dilewati=$dilewati gagal=$gagal.");
