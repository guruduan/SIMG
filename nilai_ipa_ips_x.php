<?php
// Input Nilai IPA / IPS Kelas X — local/jurnalmengajar
//
// Halaman khusus guru (capability local/jurnalmengajar:submit, sama
// seperti index.php Jurnal Mengajar) untuk menginput nilai komponen
// mapel gabungan kelas X:
//   IPA : Kimia, Fisika, Biologi
//   IPS : Sejarah, Sosiologi, Ekonomi, Geografi
//
// Cara pakai:
//   1. Guru buka /local/jurnalmengajar/nilai_ipa_ips_x.php
//   2. Pilih IPA atau IPS, lalu pilih kelas (X-A s.d. X-G).
//   3. Isi nilai pada kolom mapel ampuannya, lalu klik tombol Simpan
//      di bawah kolom mapel tersebut. Tombol itu hanya menyimpan
//      kolom mapelnya sendiri, kolom lain tidak ikut tersimpan.
//      Nilai bisa diketik, atau ditempel dari Excel / LibreOffice
//      Calc: salin satu kolom nilai atau beberapa kolom mapel,
//      klik sel nilai murid pertama pada kolom tujuan, Ctrl+V.
//   4. Sesudah disimpan, nama guru penyimpan tampil di bawah nama
//      mapel. Kolom yang sudah disimpan terkunci: hanya guru yang
//      menyimpannya yang bisa mengubah nilai di kolom itu (untuk
//      kelas, jenis, tahun ajaran, dan semester yang sama). Guru
//      lain hanya bisa melihat nilainya.
//   5. NILAI RAPOR dihitung otomatis: rata-rata nilai mapel yang
//      sudah terisi, dibulatkan ke bilangan bulat terdekat (0,5 ke
//      atas), sama seperti rumus di spreadsheet Nilai IPA/IPS.
//   6. Untuk memindahkan NILAI RAPOR ke e-Rapor: tarik tombol
//      "🔖 Isi Nilai Rapor e-Rapor" ke bilah bookmark, buka halaman
//      Input Nilai Rapor e-Rapor pada kelas dan mapel gabungan yang
//      sama, lalu klik bookmarknya. Kolom Nilai terisi otomatis,
//      dicocokkan per murid lewat NIS (cadangan: nama). Bookmarklet
//      tidak menyimpan dan tidak menyentuh centang TP: periksa,
//      centang TP, lalu simpan sendiri di e-Rapor. Buat ulang
//      bookmarknya setiap nilai berubah, karena angkanya tertanam
//      di dalam bookmark.
//
// Nilai boleh desimal (koma atau titik), rentang 0-100. Kolom yang
// dikosongkan semua lalu disimpan akan melepas kunci kepemilikannya,
// sehingga guru lain bisa mengisi kolom itu.
//
// Tabel penyimpanan: mdl_local_jurnalmengajar_nilaiipaips
// (buat sekali lewat buat-tabel-nilai-ipa-ips.sql di database moodle2).
//
// Nama murid dan nama guru ditampilkan pakai lastname saja,
// JANGAN fullname().

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/jurnalmengajar/lib.php');

require_login();
jurnalmengajar_log_page_access();

$context = context_system::instance();
require_capability('local/jurnalmengajar:submit', $context);

global $DB, $USER, $PAGE, $OUTPUT;

// ---------- Definisi mapel ----------
$mapel_per_jenis = [
    'ipa' => [
        'kimia'   => 'Kimia',
        'fisika'  => 'Fisika',
        'biologi' => 'Biologi',
    ],
    'ips' => [
        'sejarah'   => 'Sejarah',
        'sosiologi' => 'Sosiologi',
        'ekonomi'   => 'Ekonomi',
        'geografi'  => 'Geografi',
    ],
];

$jenis = optional_param('jenis', 'ipa', PARAM_ALPHA);
if (!isset($mapel_per_jenis[$jenis])) {
    $jenis = 'ipa';
}
$daftar_mapel = $mapel_per_jenis[$jenis];
$label_jenis = strtoupper($jenis);

// ---------- Tahun ajaran + semester berjalan ----------
$tahunajaran_config = get_config('local_jurnalmengajar', 'tahun_ajaran');
if (is_string($tahunajaran_config) && preg_match('/^\d{4}\/\d{4}$/', $tahunajaran_config)) {
    $tahunajaran = $tahunajaran_config;
} else {
    $bulan_ini = (int)date('n');
    $tahun_mulai = ($bulan_ini >= 7) ? (int)date('Y') : (int)date('Y') - 1;
    $tahunajaran = $tahun_mulai . '/' . ($tahun_mulai + 1);
}
$semester = ((int)date('n') >= 7) ? 'Ganjil' : 'Genap';

// ---------- Pilihan kelas X ----------
// Saring di SQL supaya tidak membaca semua cohort sekolah.
$semua_kelas = [];
$cohortx = $DB->get_records_select(
    'cohort', "name LIKE 'X-%'", null, 'name ASC', 'id,name'
);
foreach ($cohortx as $c) {
    if (preg_match('/^X-[A-Z]$/', $c->name)) {
        $semua_kelas[(int)$c->id] = $c->name;
    }
}

$cohortid = optional_param('cohortid', 0, PARAM_INT);
if ($cohortid && !isset($semua_kelas[$cohortid])) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', 'Kelas tidak ditemukan.');
}
$namakelas = $cohortid ? $semua_kelas[$cohortid] : '';

// ---------- Murid kelas ini + NIS ----------
// Satu query gabungan, bukan cohort_members lalu user terpisah.
$murid = [];
if ($cohortid) {
    $murid = $DB->get_records_sql("
        SELECT u.id, u.lastname, nis.data AS nis
        FROM {cohort_members} cm
        JOIN {user} u ON u.id = cm.userid
        LEFT JOIN {user_info_field} f ON f.shortname = 'nis'
        LEFT JOIN {user_info_data} nis
               ON nis.userid = u.id AND nis.fieldid = f.id
        WHERE cm.cohortid = ?
        ORDER BY u.lastname ASC
    ", [$cohortid]);
}

// ---------- Nilai tersimpan ----------
// Tabelnya dianggap ada; kalau query-nya gagal karena tabel belum
// dibuat, halaman tetap tampil dengan simpan nonaktif. Cara ini
// menghindari pemeriksaan metadata tabel di setiap halaman dibuka.
$tabel = 'local_jurnalmengajar_nilaiipaips';
$tabelada = true;

// $nilai[mapel][userid] = float|null ; $penyimpan[mapel] = object guru
$nilai = [];
$penyimpan = [];
foreach ($daftar_mapel as $kode => $label) {
    $nilai[$kode] = [];
}
if ($cohortid) {
    try {
        $rows = $DB->get_records($tabel, [
            'cohortid' => $cohortid,
            'jenis' => $jenis,
            'tahunajaran' => $tahunajaran,
            'semester' => $semester,
        ]);
    } catch (dml_exception $e) {
        $tabelada = false;
        $rows = [];
    }
    $penyimpanid = [];
    foreach ($rows as $r) {
        if (!isset($daftar_mapel[$r->mapel])) {
            continue;
        }
        $nilai[$r->mapel][(int)$r->userid] =
            ($r->nilai === null) ? null : (float)$r->nilai;
        if (!empty($r->savedby)) {
            $penyimpanid[$r->mapel] = (int)$r->savedby;
        }
    }
    $daftar_guru = $penyimpanid
        ? $DB->get_records_list(
            'user', 'id', array_values($penyimpanid), '', 'id,lastname'
        )
        : [];
    foreach ($penyimpanid as $kode => $gid) {
        $penyimpan[$kode] = $daftar_guru[$gid]
            ?? (object)['id' => $gid, 'lastname' => '-'];
    }
}

// Kolom terkunci untuk guru ini bila sudah disimpan guru lain.
$terkunci = [];
foreach ($daftar_mapel as $kode => $label) {
    $terkunci[$kode] = isset($penyimpan[$kode])
        && (int)$penyimpan[$kode]->id !== (int)$USER->id;
}

// ---------- Simpan satu kolom mapel ----------
$pesan = '';
$pesan_error = '';
$isiform = []; // Nilai mentah dari POST, untuk ditampilkan lagi bila gagal.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $mapel_simpan = optional_param('simpan_mapel', '', PARAM_ALPHA);

    if (!$cohortid) {
        $pesan_error = 'Pilih kelas terlebih dahulu.';
    } else if (!isset($daftar_mapel[$mapel_simpan])) {
        $pesan_error = 'Mata pelajaran tidak dikenal.';
    } else if (!$tabelada) {
        $pesan_error = 'Tabel nilai belum dibuat. Jalankan buat-tabel-nilai-ipa-ips.sql '
            . 'di database moodle2 terlebih dahulu.';
    } else if ($terkunci[$mapel_simpan]) {
        $pesan_error = 'Nilai ' . $daftar_mapel[$mapel_simpan] . ' kelas ' . $namakelas
            . ' sudah disimpan oleh ' . $penyimpan[$mapel_simpan]->lastname
            . '. Hanya beliau yang bisa mengubahnya.';
    } else {
        // Ambil isian kolom ini saja, kunci userid dari daftar murid kelas.
        $postnilai = [];
        if (isset($_POST['nilai'][$mapel_simpan])
                && is_array($_POST['nilai'][$mapel_simpan])) {
            $postnilai = $_POST['nilai'][$mapel_simpan];
        }

        $bersih = [];   // userid => float|null
        $salah = [];    // Nama murid yang isiannya tidak valid.
        foreach ($murid as $uid => $u) {
            $mentah = isset($postnilai[$uid]) ? trim((string)$postnilai[$uid]) : '';
            $isiform[$uid] = $mentah;
            if ($mentah === '') {
                $bersih[$uid] = null;
                continue;
            }
            $angka = str_replace(',', '.', $mentah);
            if (!is_numeric($angka) || (float)$angka < 0 || (float)$angka > 100) {
                $salah[] = $u->lastname . ' ("' . $mentah . '")';
                continue;
            }
            $bersih[$uid] = round((float)$angka, 2);
        }

        if ($salah) {
            $pesan_error = 'Nilai ' . $daftar_mapel[$mapel_simpan]
                . ' belum disimpan. Isian harus angka 0-100, periksa: '
                . implode(', ', $salah) . '.';
        } else {
            $sekarang = time();
            $transaksi = $DB->start_delegated_transaction();
            try {
                // Periksa ulang kepemilikan di dalam transaksi, untuk
                // berjaga-jaga bila guru lain baru saja menyimpan.
                $pemiliklain = $DB->get_records_select(
                    $tabel,
                    'cohortid = ? AND jenis = ? AND mapel = ? '
                        . 'AND tahunajaran = ? AND semester = ? AND savedby <> ?',
                    [$cohortid, $jenis, $mapel_simpan, $tahunajaran, $semester, $USER->id],
                    '',
                    'id'
                );
                if ($pemiliklain) {
                    $galat = new moodle_exception(
                        'Nilai ' . $daftar_mapel[$mapel_simpan] . ' kelas ' . $namakelas
                        . ' baru saja disimpan guru lain, jadi isian Guru tidak disimpan.'
                    );
                    $transaksi->rollback($galat);
                    // rollback() biasanya melempar galatnya sendiri;
                    // baris ini berjaga-jaga supaya penyimpanan tetap
                    // berhenti bila tidak dilempar.
                    throw $galat;
                }

                $adaisi = false;
                foreach ($bersih as $uid => $angka) {
                    if ($angka !== null) {
                        $adaisi = true;
                    }
                    $lama = $DB->get_record($tabel, [
                        'cohortid' => $cohortid,
                        'userid' => $uid,
                        'jenis' => $jenis,
                        'mapel' => $mapel_simpan,
                        'tahunajaran' => $tahunajaran,
                        'semester' => $semester,
                    ]);
                    if ($lama) {
                        $lama->nilai = $angka;
                        $lama->savedby = $USER->id;
                        $lama->timemodified = $sekarang;
                        $DB->update_record($tabel, $lama);
                    } else if ($angka !== null) {
                        $DB->insert_record($tabel, (object)[
                            'cohortid' => $cohortid,
                            'userid' => $uid,
                            'jenis' => $jenis,
                            'mapel' => $mapel_simpan,
                            'nilai' => $angka,
                            'tahunajaran' => $tahunajaran,
                            'semester' => $semester,
                            'savedby' => $USER->id,
                            'timecreated' => $sekarang,
                            'timemodified' => $sekarang,
                        ]);
                    }
                }

                if (!$adaisi) {
                    // Semua dikosongkan: hapus baris kolom ini supaya
                    // kunci kepemilikannya lepas.
                    $DB->delete_records($tabel, [
                        'cohortid' => $cohortid,
                        'jenis' => $jenis,
                        'mapel' => $mapel_simpan,
                        'tahunajaran' => $tahunajaran,
                        'semester' => $semester,
                    ]);
                }
                $transaksi->allow_commit();
            } catch (Exception $e) {
                $pesan_error = $e->getMessage();
            }

            if (!$pesan_error) {
                // Muat ulang halaman supaya nama penyimpan dan kunci
                // kolom langsung tampil, sekaligus mencegah simpan ganda.
                $url = new moodle_url('/local/jurnalmengajar/nilai_ipa_ips_x.php', [
                    'jenis' => $jenis,
                    'cohortid' => $cohortid,
                    'tersimpan' => $mapel_simpan,
                ]);
                redirect($url);
            }
        }
    }
}

$tersimpan = optional_param('tersimpan', '', PARAM_ALPHA);
if (!$pesan_error && isset($daftar_mapel[$tersimpan])) {
    $pesan = 'Nilai ' . $daftar_mapel[$tersimpan] . ' kelas ' . $namakelas
        . ' berhasil disimpan oleh ' . $USER->lastname . '.';
}

// ---------- Bantu format nilai ----------
function nilai_ipa_ips_format($angka) {
    if ($angka === null || $angka === '') {
        return '';
    }
    $teks = number_format((float)$angka, 2, ',', '.');
    $teks = rtrim(rtrim($teks, '0'), ',');
    return $teks;
}

function nilai_ipa_ips_rapor($daftar_mapel, $nilai, $uid) {
    $jumlah = 0.0;
    $terisi = 0;
    foreach ($daftar_mapel as $kode => $label) {
        if (isset($nilai[$kode][$uid]) && $nilai[$kode][$uid] !== null) {
            $jumlah += $nilai[$kode][$uid];
            $terisi++;
        }
    }
    if (!$terisi) {
        return [null, 0];
    }
    // Rata-rata mapel terisi, bulat setengah ke atas.
    return [(int)floor(($jumlah / $terisi) + 0.5), $terisi];
}

// ---------- Tampilan ----------
$judul = 'Input Nilai ' . $label_jenis . ' Kelas X'
    . ($namakelas ? ' — ' . $namakelas : '')
    . ' (' . $semester . ' ' . $tahunajaran . ')';
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/jurnalmengajar/nilai_ipa_ips_x.php', [
    'jenis' => $jenis,
    'cohortid' => $cohortid,
]));
$PAGE->set_title($judul);
$PAGE->set_heading($judul);

// Nilai rapor ikut berubah saat guru mengetik, sebelum disimpan.
// Mendukung copy-paste dari Excel / LibreOffice Calc: klik sel nilai
// pertama, lalu tempel (Ctrl+V) satu kolom nilai atau beberapa kolom
// sekaligus; nilai terisi ke bawah dan ke kanan mengikuti urutan
// murid dan mapel di tabel. Kolom yang terkunci dilewati.
$PAGE->requires->js_init_code(<<<JS
function hitungRapor(uid) {
    var inputs = document.querySelectorAll('.nilai-input[data-userid="' + uid + '"]');
    var jumlah = 0, terisi = 0;
    inputs.forEach(function(inp) {
        var v = inp.value.trim().replace(',', '.');
        if (v !== '' && !isNaN(v) && parseFloat(v) >= 0 && parseFloat(v) <= 100) {
            jumlah += parseFloat(v);
            terisi++;
        }
    });
    var sel = document.getElementById('rapor-' + uid);
    if (sel) {
        sel.textContent = terisi ? Math.floor(jumlah / terisi + 0.5) : '-';
    }
    var ket = document.getElementById('rapor-ket-' + uid);
    if (ket) {
        ket.textContent = terisi ? terisi + ' mapel terisi' : '';
    }
    updateBookmarkletRapor();
}

document.addEventListener('input', function(e) {
    if (!e.target.classList || !e.target.classList.contains('nilai-input')) {
        return;
    }
    e.target.classList.remove('is-invalid');
    hitungRapor(e.target.getAttribute('data-userid'));
});

// Enter dan panah atas/bawah pindah ke baris berikutnya/sebelumnya
// pada kolom yang sama, seperti di spreadsheet.
document.addEventListener('keydown', function(e) {
    if (!e.target.classList || !e.target.classList.contains('nilai-input')) {
        return;
    }
    var geser = 0;
    if (e.key === 'Enter' || e.key === 'ArrowDown') {
        geser = 1;
    } else if (e.key === 'ArrowUp') {
        geser = -1;
    }
    if (!geser) {
        return;
    }
    e.preventDefault();
    var baris = parseInt(e.target.getAttribute('data-row'), 10) + geser;
    var kolom = e.target.getAttribute('data-col');
    var tujuan = document.querySelector(
        '.nilai-input[data-row="' + baris + '"][data-col="' + kolom + '"]:not([disabled])'
    );
    if (tujuan) {
        tujuan.focus();
        tujuan.select();
    }
});

// Tempel dari Excel / LibreOffice Calc (format TSV: kolom dipisah
// tab, baris dipisah baris baru).
document.addEventListener('paste', function(e) {
    if (!e.target.classList || !e.target.classList.contains('nilai-input')) {
        return;
    }
    var teks = '';
    if (e.clipboardData) {
        teks = e.clipboardData.getData('text/plain') || e.clipboardData.getData('text');
    }
    if (!teks || (teks.indexOf('\\n') === -1 && teks.indexOf('\\t') === -1)) {
        return; // Tempel satu nilai biasa, biarkan perilaku bawaan.
    }
    e.preventDefault();

    var barisdata = teks.replace(/\\r\\n/g, '\\n').replace(/\\r/g, '\\n').split('\\n');
    // Buang baris kosong di akhir hasil salinan.
    while (barisdata.length && barisdata[barisdata.length - 1].trim() === '') {
        barisdata.pop();
    }

    var barisawal = parseInt(e.target.getAttribute('data-row'), 10);
    var kolomawal = parseInt(e.target.getAttribute('data-col'), 10);
    var ditempel = 0, dilewati = 0, tidakvalid = 0;
    var uidberubah = {};

    barisdata.forEach(function(baris, i) {
        baris.split('\\t').forEach(function(sel, j) {
            var tujuan = document.querySelector(
                '.nilai-input[data-row="' + (barisawal + i) + '"]'
                + '[data-col="' + (kolomawal + j) + '"]'
            );
            if (!tujuan) {
                return; // Di luar tabel (misalnya kolom rapor ikut tersalin).
            }
            if (tujuan.disabled) {
                dilewati++;
                return;
            }
            var nilai = sel.trim().replace(/%$/, '').trim();
            tujuan.value = nilai;
            var angka = nilai.replace(',', '.');
            if (nilai !== '' && (isNaN(angka) || parseFloat(angka) < 0
                    || parseFloat(angka) > 100)) {
                tujuan.classList.add('is-invalid');
                tidakvalid++;
            } else {
                tujuan.classList.remove('is-invalid');
            }
            ditempel++;
            uidberubah[tujuan.getAttribute('data-userid')] = true;
        });
    });

    Object.keys(uidberubah).forEach(hitungRapor);

    var status = document.getElementById('paste-status');
    if (status) {
        var pesan = ditempel + ' sel terisi dari tempelan.';
        if (dilewati) {
            pesan += ' ' + dilewati + ' sel dilewati karena kolomnya terkunci '
                + 'atau belum bisa disimpan.';
        }
        if (tidakvalid) {
            pesan += ' ' + tidakvalid + ' sel ditandai merah karena isinya '
                + 'bukan angka 0-100, periksa sebelum menyimpan.';
        }
        pesan += ' Periksa urutan muridnya, lalu klik tombol Simpan '
            + 'di bawah kolom mapelnya.';
        status.textContent = pesan;
        status.className = 'alert ' + (tidakvalid ? 'alert-warning' : 'alert-success');
        status.style.display = '';
    }
});

// Bookmarklet e-Rapor dibangun dari NILAI RAPOR yang sedang tampil,
// jadi nilai yang baru ditempel/diedit pun ikut. Tarik tombolnya ke
// bilah bookmark, buka Input Nilai Rapor e-Rapor kelas dan mapel
// gabungan yang sama, lalu klik bookmarknya. Kolom Nilai di e-Rapor
// terisi dicocokkan lewat NIS (kolom NISN / NIS, diambil bagian
// sesudah garis miring), cadangan nama persis. Centang TP tidak
// disentuh dan tidak ada simpan otomatis.
function updateBookmarkletRapor() {
    var tautan = document.getElementById('bookmarklet-rapor');
    if (!tautan) {
        return;
    }
    var data = [];
    document.querySelectorAll('.rapor-nilai').forEach(function(el) {
        var rapor = el.textContent.trim();
        data.push([
            el.getAttribute('data-nis') || '',
            el.getAttribute('data-nama') || '',
            rapor === '-' ? '' : rapor
        ]);
    });
    var code = "(function(){"
        + "var data=" + JSON.stringify(data) + ";"
        + "function norm(s){return (s||'').toLowerCase().replace(/\\\\s+/g,' ').trim();}"
        + "var byNis={},byNama={};"
        + "data.forEach(function(d){if(d[0]){byNis[String(d[0]).trim()]=d;}"
        + "byNama[norm(d[1])]=d;});"
        + "var filled=0,missing=[],kosong=[];"
        + "var setter=Object.getOwnPropertyDescriptor("
        + "window.HTMLInputElement.prototype,'value').set;"
        + "document.querySelectorAll('table tbody tr').forEach(function(row){"
        + "var cells=row.querySelectorAll('td');"
        + "if(cells.length<4){return;}"
        + "var input=cells[3].querySelector("
        + "'input:not([type=hidden]):not([type=checkbox])');"
        + "if(!input){return;}"
        + "var nama=cells[1].textContent.trim();"
        + "var bagian=cells[2].textContent.split('/');"
        + "var nisn=bagian[0].trim();"
        + "var nis=bagian.length>1?bagian[1].trim():nisn;"
        + "var d=byNis[nis]||byNis[nisn]||byNama[norm(nama)];"
        + "if(!d){missing.push(nama+' ('+nis+')');return;}"
        + "if(d[2]===''){kosong.push(nama);return;}"
        + "setter.call(input,String(d[2]));"
        + "input.dispatchEvent(new Event('input',{bubbles:true}));"
        + "input.dispatchEvent(new Event('change',{bubbles:true}));"
        + "filled++;});"
        + "alert('Nilai rapor terisi: '+filled+' murid.'"
        + "+(kosong.length?'\\\\nNilai rapornya masih kosong di SIM: '"
        + "+kosong.join(', '):'')"
        + "+(missing.length?'\\\\nTidak ketemu di data SIM: '"
        + "+missing.join(', '):'')"
        + "+'\\\\nPeriksa nilainya, centang TP-nya, lalu simpan di e-Rapor.');"
        + "})();";
    tautan.href = 'javascript:' + encodeURIComponent(code);
}

document.addEventListener('DOMContentLoaded', updateBookmarkletRapor);
JS);

echo $OUTPUT->header();
echo $OUTPUT->heading($judul, 2);

if ($pesan) {
    echo $OUTPUT->notification($pesan, 'notifysuccess');
}
if ($pesan_error) {
    echo $OUTPUT->notification($pesan_error, 'notifyproblem');
}
if (!$tabelada) {
    echo $OUTPUT->notification(
        'Tabel nilai belum dibuat, jadi nilai belum bisa disimpan. '
        . 'Jalankan buat-tabel-nilai-ipa-ips.sql di database moodle2 terlebih dahulu.',
        'notifyproblem'
    );
}

// Pilihan IPA / IPS.
echo html_writer::start_div('mb-3');
foreach (['ipa' => 'IPA (Kimia, Fisika, Biologi)',
          'ips' => 'IPS (Sejarah, Sosiologi, Ekonomi, Geografi)'] as $j => $label) {
    $url = new moodle_url('/local/jurnalmengajar/nilai_ipa_ips_x.php', [
        'jenis' => $j,
        'cohortid' => $cohortid,
    ]);
    echo html_writer::link($url, $label, [
        'class' => 'btn me-2 ' . ($j === $jenis ? 'btn-primary' : 'btn-outline-primary'),
    ]);
}
echo html_writer::end_div();

// Pilihan kelas.
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'mb-4']);
echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'jenis', 'value' => $jenis,
]);
echo html_writer::tag('label', 'Kelas: ', ['for' => 'cohortid', 'class' => 'form-label me-2']);
$options = ['' => '-- Pilih kelas --'] + $semua_kelas;
echo html_writer::select($options, 'cohortid', $cohortid, false, [
    'id' => 'cohortid',
    'class' => 'form-select d-inline-block w-auto',
    'onchange' => 'this.form.submit()',
]);
echo ' ';
echo html_writer::tag('button', 'Tampilkan', [
    'type' => 'submit', 'class' => 'btn btn-secondary',
]);
echo html_writer::end_tag('form');

if (!$cohortid) {
    echo $OUTPUT->notification(
        'Pilih kelas terlebih dahulu untuk menampilkan daftar murid dan kolom nilai '
        . $label_jenis . '.',
        'notifyinfo'
    );
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::div(
    'Isi nilai pada kolom mata pelajaran yang Guru ampu, lalu klik tombol '
    . '<strong>Simpan</strong> di bawah kolom tersebut. Kolom yang sudah '
    . 'disimpan hanya bisa diubah oleh guru penyimpannya. '
    . '<strong>NILAI RAPOR</strong> adalah rata-rata nilai mapel yang sudah '
    . 'terisi, dibulatkan ke bilangan bulat terdekat.<br>'
    . '<strong>Copy-paste dari Excel / LibreOffice Calc:</strong> salin '
    . 'satu kolom nilai (atau beberapa kolom mapel sekaligus), klik sel '
    . 'nilai murid pertama pada kolom tujuan, lalu tekan <strong>Ctrl+V</strong>. '
    . 'Nilai terisi ke bawah mengikuti urutan murid di tabel ini, jadi '
    . 'pastikan urutan murid di file Guru sama. Sesudah ditempel, periksa '
    . 'lalu klik tombol Simpan di bawah kolom mapelnya.<br>'
    . '<strong>Memindahkan NILAI RAPOR ke e-Rapor:</strong> sesudah semua '
    . 'kolom mapel tersimpan, tarik tombol <strong>🔖 Isi Nilai Rapor '
    . 'e-Rapor</strong> di bawah ini ke bilah bookmark, buka halaman '
    . '<strong>Input Nilai Rapor</strong> di e-Rapor pada kelas '
    . s($namakelas) . ' dan mapel gabungan ' . $label_jenis
    . ' yang sama, lalu klik bookmarknya. Kolom Nilai terisi otomatis '
    . 'per murid dicocokkan lewat NIS. Centang TP tidak ikut terisi dan '
    . 'tidak ada simpan otomatis: periksa, centang TP, lalu simpan '
    . 'sendiri di e-Rapor. Buat ulang bookmarknya setiap nilai berubah.',
    'alert alert-info'
);
echo html_writer::div('', 'alert alert-success', [
    'id' => 'paste-status',
    'style' => 'display: none;',
]);

$bookmarklet = html_writer::link(
    '#',
    '🔖 Isi Nilai Rapor e-Rapor ' . $namakelas . ' ' . $label_jenis,
    [
        'id' => 'bookmarklet-rapor',
        'class' => 'btn btn-warning',
        'title' => 'Tarik tautan ini ke bilah bookmark, buka Input Nilai Rapor '
            . 'e-Rapor kelas ' . $namakelas . ' mapel ' . $label_jenis
            . ', lalu klik bookmarknya',
        'onclick' => "alert('Tarik tautan ini ke bilah bookmark dulu, lalu klik "
            . "bookmarknya saat halaman Input Nilai Rapor e-Rapor kelas "
            . $namakelas . " terbuka.');return false;",
    ]
);
echo html_writer::div($bookmarklet, 'mb-3');

echo html_writer::start_tag('form', ['method' => 'post']);
echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey(),
]);
echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'jenis', 'value' => $jenis,
]);
echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'cohortid', 'value' => $cohortid,
]);

echo html_writer::start_div('table-responsive card mb-4');
echo html_writer::start_tag('table', [
    'class' => 'table table-striped table-hover m-0 table-bordered align-middle',
]);

// Kepala tabel: nama mapel + nama guru penyimpan.
echo html_writer::start_tag('thead', ['class' => 'table-dark text-center']);
echo html_writer::start_tag('tr');
echo html_writer::tag('th', 'No');
echo html_writer::tag('th', 'Nama Murid', ['class' => 'text-start']);
echo html_writer::tag('th', 'NIS');
foreach ($daftar_mapel as $kode => $label) {
    $isi = '<strong>' . s($label) . '</strong>';
    if (isset($penyimpan[$kode])) {
        $isi .= '<br><small class="fw-normal">Disimpan oleh:<br>'
            . s($penyimpan[$kode]->lastname) . '</small>';
        if ($terkunci[$kode]) {
            $isi .= '<br><small class="fw-normal">🔒 terkunci</small>';
        }
    } else {
        $isi .= '<br><small class="fw-normal">belum disimpan</small>';
    }
    echo html_writer::tag('th', $isi);
}
echo html_writer::tag('th', 'NILAI RAPOR<br><small class="fw-normal">'
    . $label_jenis . '</small>');
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');

// Isi tabel.
echo html_writer::start_tag('tbody');
$no = 1;
$indeks_mapel = array_flip(array_keys($daftar_mapel));
foreach ($murid as $uid => $u) {
    $baris = $no - 1;
    echo html_writer::start_tag('tr');
    echo html_writer::tag('td', $no++, ['class' => 'text-center']);
    echo html_writer::tag('td', '<strong>' . s($u->lastname) . '</strong>');
    echo html_writer::tag('td', s($u->nis ?? '-'), ['class' => 'text-center']);
    foreach ($daftar_mapel as $kode => $label) {
        // Bila simpan gagal, tampilkan lagi isian yang baru diketik.
        if ($pesan_error && isset($isiform[$uid])
                && optional_param('simpan_mapel', '', PARAM_ALPHA) === $kode) {
            $tampil = $isiform[$uid];
        } else {
            $tampil = nilai_ipa_ips_format($nilai[$kode][$uid] ?? null);
        }
        $atribut = [
            'type' => 'text',
            'inputmode' => 'decimal',
            'name' => 'nilai[' . $kode . '][' . $uid . ']',
            'value' => $tampil,
            'class' => 'form-control text-center nilai-input',
            'style' => 'min-width: 90px;',
            'data-userid' => $uid,
            'data-row' => $baris,
            'data-col' => $indeks_mapel[$kode],
            'aria-label' => 'Nilai ' . $label . ' ' . $u->lastname,
        ];
        if ($terkunci[$kode] || !$tabelada) {
            $atribut['disabled'] = 'disabled';
        }
        echo html_writer::tag('td', html_writer::empty_tag('input', $atribut));
    }
    list($rapor, $terisi) = nilai_ipa_ips_rapor($daftar_mapel, $nilai, $uid);
    echo html_writer::tag('td',
        '<strong id="rapor-' . $uid . '" class="rapor-nilai"'
        . ' data-nis="' . s($u->nis ?? '') . '"'
        . ' data-nama="' . s($u->lastname) . '">'
        . ($rapor === null ? '-' : $rapor) . '</strong>'
        . '<br><small class="text-muted" id="rapor-ket-' . $uid . '">'
        . ($terisi ? $terisi . ' mapel terisi' : '') . '</small>',
        ['class' => 'text-center']);
    echo html_writer::end_tag('tr');
}
echo html_writer::end_tag('tbody');

// Kaki tabel: tombol simpan di bawah tiap kolom mapel.
echo html_writer::start_tag('tfoot');
echo html_writer::start_tag('tr');
echo html_writer::tag('td', '', ['colspan' => 3]);
foreach ($daftar_mapel as $kode => $label) {
    if ($terkunci[$kode]) {
        $isi = '<small class="text-muted">Hanya '
            . s($penyimpan[$kode]->lastname) . ' yang bisa mengubah</small>';
    } else {
        $atribut = [
            'type' => 'submit',
            'name' => 'simpan_mapel',
            'value' => $kode,
            'class' => 'btn btn-success w-100',
        ];
        if (!$tabelada) {
            $atribut['disabled'] = 'disabled';
        }
        $isi = html_writer::tag('button', '💾 Simpan ' . s($label), $atribut);
    }
    echo html_writer::tag('td', $isi, ['class' => 'text-center']);
}
echo html_writer::tag('td', '');
echo html_writer::end_tag('tr');
echo html_writer::end_tag('tfoot');

echo html_writer::end_tag('table');
echo html_writer::end_div();
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
