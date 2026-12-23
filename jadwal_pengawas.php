<?php

require('../../config.php');

require_login();

require_capability(
    'moodle/site:config',
    context_system::instance()
);

$PAGE->set_url(
    new moodle_url(
        '/local/jurnalmengajar/jadwal_pengawas.php'
    )
);

$PAGE->set_context(
    context_system::instance()
);

$PAGE->set_title('Import Jadwal ASAS');

$PAGE->set_heading('Import Jadwal ASAS');

echo $OUTPUT->header();

/*
=====================================================
KELOMPOK PDF -> NAMA KELAS
(revisi 29 Nov 2026 — untuk import jadwal mapel)
=====================================================
"XI A, B, dan C" -> ["XI-A", "XI-B", "XI-C"].
"X" (tanpa huruf) -> semua kelas tingkat itu yang ada
di cohort (X-A s.d. X-G). Hanya kelas yang memang ada
di tabel cohort yang dikembalikan (nama cohort dipakai
apa adanya, termasuk kalau ada imbuhan di belakangnya).
*/
function kelompok_ke_kelas(string $kelompok, array $daftar_kelas): array {

    $kelompok = trim($kelompok);

    if (!preg_match('/^(XII|XI|X)\b\s*(.*)$/', $kelompok, $m)) {
        return [];
    }

    $tingkat = $m[1];

    // Huruf kelas yang disebut, mis. "A, B, dan C" -> A, B, C.
    $huruf = [];

    if (preg_match_all('/[A-Z]/', $m[2], $cocok)) {
        $huruf = $cocok[0];
    }

    $hasil = [];

    if (empty($huruf)) {

        // Tanpa huruf = seluruh tingkat itu.
        foreach ($daftar_kelas as $nama) {

            if (preg_match('/^' . $tingkat . '-[A-Z]/', $nama)) {
                $hasil[] = $nama;
            }
        }

    } else {

        foreach ($huruf as $h) {

            $awalan = $tingkat . '-' . $h;

            foreach ($daftar_kelas as $nama) {

                if (strpos($nama, $awalan) === 0) {
                    $hasil[] = $nama;
                    break;
                }
            }
        }
    }

    return $hasil;
}

/*
=====================================================
UPLOAD CSV
=====================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_sesskey();

    // Dua jenis import dalam satu halaman (revisi 29 Nov 2026):
    // 'pengawas' -> jadwal_pengawas.json, 'mapel' -> jadwal_mapel.json.
    // Form masing-masing mengirim hidden field 'jenis'.
    $jenis = $_POST['jenis'] ?? 'pengawas';

    if ($jenis === 'mapel') {

        /*
        =============================================
        IMPORT JADWAL MATA PELAJARAN
        (revisi 29 Nov 2026 — dari PDF jadwal ASAS)
        =============================================
        Format CSV: Hari;Tanggal;Kelompok;Mapel1;Mapel2
        Kelompok sesuai PDF: X | XI A, B, dan C | XI D dan E |
        XI F dan G | XII A, B, C, dan D | XII E, F, dan G.
        Tiap kelompok dikembangkan ke nama kelas (X-A dst.)
        dari tabel cohort, lalu disimpan per tanggal+kelas
        ke jadwal_mapel.json — dibaca jadwal_asesmen.php.
        Baris susulan tidak perlu diimport (tidak ada jadwal
        ujiannya, jadi tidak pernah ditampilkan).
        */

        if (
            empty($_FILES['csv']['tmp_name'])
            || (($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        ) {

            echo $OUTPUT->notification(
                'Upload CSV gagal. Pastikan file CSV dipilih dan ukurannya tidak melebihi batas.',
                'notifyproblem'
            );

        } else {

            $jsonfile =
                __DIR__.'/jadwal_mapel.json';

            $mapellama = [];

            if (file_exists($jsonfile)) {

                $isilama =
                    json_decode(
                        file_get_contents($jsonfile),
                        true
                    );

                if (is_array($isilama)) {

                    $mapellama = $isilama;
                }
            }

            // Daftar kelas dari cohort (X-A s.d. XII-G) — untuk
            // mengembangkan nama kelompok menjadi nama kelas.
            $daftar_kelas =
                $DB->get_fieldset_select(
                    'cohort',
                    'name',
                    '',
                    []
                );

            $tmp =
                $_FILES['csv']['tmp_name'];

            $handle =
                fopen($tmp, 'r');

            if ($handle === false) {

                echo $OUTPUT->notification(
                    'File CSV tidak bisa dibaca.',
                    'notifyproblem'
                );

            } else {

                $delimiter = ';';

                $barispertama =
                    fgets($handle);

                if (
                    $barispertama !== false
                    && strpos($barispertama, ';') === false
                    && strpos($barispertama, ',') !== false
                ) {

                    $delimiter = ',';
                }

                rewind($handle);

                $data = [];

                $header = true;

                $jmlmasuk = 0;
                $jmldilewati = 0;
                $jmlditimpa = 0;
                $peringatan = [];

                $namahari = [
                    'senin'  => 1,
                    'selasa' => 2,
                    'rabu'   => 3,
                    'kamis'  => 4,
                    'jumat'  => 5,
                    'sabtu'  => 6,
                    'minggu' => 7,
                ];

                while (($row = fgetcsv($handle, 1000, $delimiter)) !== false) {

                    if ($header) {

                        $header = false;
                        continue;
                    }

                    if (count($row) < 4) {

                        $jmldilewati++;
                        continue;
                    }

                    $hari =
                        trim($row[0]);

                    $tanggal =
                        trim($row[1]);

                    $kelompok =
                        trim($row[2]);

                    $mapel1 =
                        trim($row[3]);

                    $mapel2 =
                        isset($row[4])
                        ? trim($row[4])
                        : '';

                    $tanggalok =
                        preg_match(
                            '/^\d{4}-\d{2}-\d{2}$/',
                            $tanggal
                        )
                        && checkdate(
                            (int)substr($tanggal, 5, 2),
                            (int)substr($tanggal, 8, 2),
                            (int)substr($tanggal, 0, 4)
                        );

                    // Kelompok dikembangkan ke nama-nama kelas.
                    $kelas_kelompok =
                        kelompok_ke_kelas(
                            $kelompok,
                            $daftar_kelas
                        );

                    if (
                        !$tanggalok
                        || $mapel1 === ''
                        || empty($kelas_kelompok)
                    ) {

                        $jmldilewati++;
                        continue;
                    }

                    // Cek hari vs tanggal (peringatan saja).
                    $harikey =
                        strtolower($hari);

                    if (isset($namahari[$harikey])) {

                        $haritanggal =
                            (int)date(
                                'N',
                                strtotime($tanggal)
                            );

                        if ($namahari[$harikey] !== $haritanggal) {

                            $peringatan[] =
                                'Tanggal '.$tanggal
                                .' tertulis '.$hari
                                .', seharusnya '
                                .array_search(
                                    $haritanggal,
                                    $namahari
                                );
                        }
                    }

                    // Mapel hari itu untuk kelompok ini
                    // (Mapel2 kosong = hanya satu mapel hari itu;
                    //  Mapel1 = Mapel2 dihapus duplikatnya).
                    $mapel_hari_ini = [$mapel1];

                    if (
                        $mapel2 !== ''
                        && $mapel2 !== $mapel1
                    ) {

                        $mapel_hari_ini[] = $mapel2;
                    }

                    foreach ($kelas_kelompok as $kelas) {

                        if (
                            isset($data[$tanggal][$kelas])
                            || isset($mapellama[$tanggal][$kelas])
                        ) {

                            $jmlditimpa++;
                        }

                        if (!isset($data[$tanggal])) {
                            $data[$tanggal] = [];
                        }

                        $data[$tanggal][$kelas] =
                            $mapel_hari_ini;

                        $jmlmasuk++;
                    }
                }

                fclose($handle);

                $gabungan =
                    array_replace_recursive(
                        $mapellama,
                        $data
                    );

                file_put_contents(
                    $jsonfile,
                    json_encode(
                        $gabungan,
                        JSON_PRETTY_PRINT
                        |
                        JSON_UNESCAPED_UNICODE
                    )
                );

                if ($jmlmasuk === 0) {

                    echo $OUTPUT->notification(
                        'Tidak ada baris yang berhasil diimport. '
                        .'Periksa format CSV: pemisah titik koma, '
                        .'tanggal YYYY-MM-DD, kelompok sesuai PDF, '
                        .'Mapel1 tidak kosong.',
                        'notifyproblem'
                    );

                } else {

                    $pesan =
                        'Import berhasil: '
                        .$jmlmasuk.' jadwal mapel masuk';

                    if ($jmlditimpa) {

                        $pesan .=
                            ', '.$jmlditimpa
                            .' menimpa jadwal lama';
                    }

                    if ($jmldilewati) {

                        $pesan .=
                            ', '.$jmldilewati
                            .' baris dilewati (format tidak valid)';
                    }

                    if (count($peringatan)) {

                        $pesan .=
                            ', '.count($peringatan)
                            .' baris harinya tidak cocok dengan tanggal';
                    }

                    echo $OUTPUT->notification(
                        $pesan,
                        'notifysuccess'
                    );
                }

                if (!empty($peringatan)) {

                    echo '<div class="alert alert-warning">'
                        .'<strong>Perhatian, tanggal yang dipakai tetap yang tertulis di CSV:</strong>'
                        .'<ul>';

                    foreach (array_slice($peringatan, 0, 5) as $p) {

                        echo '<li>'.s($p).'</li>';
                    }

                    if (count($peringatan) > 5) {

                        echo '<li>... dan '
                            .(count($peringatan) - 5)
                            .' lainnya.</li>';
                    }

                    echo '</ul></div>';
                }
            }
        }

    } else {

    if (
        empty($_FILES['csv']['tmp_name'])
        || (($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
    ) {

        echo $OUTPUT->notification(
            'Upload CSV gagal. Pastikan file CSV dipilih dan ukurannya tidak melebihi batas.',
            'notifyproblem'
        );

    } else {

        /*
        =============================================
        JADWAL LAMA (UNTUK DIGABUNG)
        =============================================
        */

        $jsonfile =
            $CFG->dataroot.'/jadwal_pengawas.json';

        $jadwallama = [];

        if (file_exists($jsonfile)) {

            $isilama =
                json_decode(
                    file_get_contents($jsonfile),
                    true
                );

            if (is_array($isilama)) {

                $jadwallama = $isilama;
            }
        }

        $tmp =
            $_FILES['csv']['tmp_name'];

        $handle =
            fopen($tmp, 'r');

        if ($handle === false) {

            echo $OUTPUT->notification(
                'File CSV tidak bisa dibaca.',
                'notifyproblem'
            );

        } else {

            /*
            =============================================
            DETEKSI PEMISAH
            =============================================
            */

            $delimiter = ';';

            $barispertama =
                fgets($handle);

            if (
                $barispertama !== false
                && strpos($barispertama, ';') === false
                && strpos($barispertama, ',') !== false
            ) {

                $delimiter = ',';
            }

            rewind($handle);

            $data = [];

            $header = true;

            $jmlmasuk = 0;
            $jmldilewati = 0;
            $jmlditimpa = 0;
            $peringatan = [];

            $namahari = [
                'senin'  => 1,
                'selasa' => 2,
                'rabu'   => 3,
                'kamis'  => 4,
                'jumat'  => 5,
                'sabtu'  => 6,
                'minggu' => 7,
            ];

            while (($row = fgetcsv($handle, 1000, $delimiter)) !== false) {

                /*
                =============================================
                SKIP HEADER
                =============================================
                */

                if ($header) {

                    $header = false;
                    continue;
                }

                /*
                =============================================
                VALIDASI
                =============================================
                */

                if (count($row) < 6) {

                    $jmldilewati++;
                    continue;
                }

                $hari =
                    trim($row[0]);

                $tanggal =
                    trim($row[1]);

                $sesi =
                    trim($row[2]);

                $ruang =
                    trim($row[3]);

                $guru =
                    trim($row[4]);

                $username =
                    trim($row[5]);

                $tanggalok =
                    preg_match(
                        '/^\d{4}-\d{2}-\d{2}$/',
                        $tanggal
                    )
                    && checkdate(
                        (int)substr($tanggal, 5, 2),
                        (int)substr($tanggal, 8, 2),
                        (int)substr($tanggal, 0, 4)
                    );

                if (
                    !$tanggalok
                    || !ctype_digit($sesi)
                    || $ruang === ''
                    || $guru === ''
                    || $username === ''
                ) {

                    $jmldilewati++;
                    continue;
                }

                /*
                =============================================
                CEK HARI VS TANGGAL
                =============================================
                */

                $harikey =
                    strtolower($hari);

                if (isset($namahari[$harikey])) {

                    $haritanggal =
                        (int)date(
                            'N',
                            strtotime($tanggal)
                        );

                    if ($namahari[$harikey] !== $haritanggal) {

                        $peringatan[] =
                            'Tanggal '.$tanggal
                            .' tertulis '.$hari
                            .', seharusnya '
                            .array_search(
                                $haritanggal,
                                $namahari
                            );
                    }
                }

                /*
                =============================================
                SIMPAN
                =============================================
                */

                if (
                    isset($data[$tanggal][$sesi][$ruang])
                    || isset($jadwallama[$tanggal][$sesi][$ruang])
                ) {

                    $jmlditimpa++;
                }

                if (!isset($data[$tanggal])) {
                    $data[$tanggal] = [];
                }

                if (!isset($data[$tanggal][$sesi])) {
                    $data[$tanggal][$sesi] = [];
                }

                $data[$tanggal][$sesi][$ruang] = [
                    'guru'     => $guru,
                    'username' => $username
                ];

                $jmlmasuk++;
            }

            fclose($handle);

            /*
            =============================================
            GABUNG + SAVE JSON
            =============================================
            */

            $gabungan =
                array_replace_recursive(
                    $jadwallama,
                    $data
                );

            file_put_contents(
                $jsonfile,
                json_encode(
                    $gabungan,
                    JSON_PRETTY_PRINT
                    |
                    JSON_UNESCAPED_UNICODE
                )
            );

            /*
            =============================================
            LAPORAN HASIL
            =============================================
            */

            if ($jmlmasuk === 0) {

                echo $OUTPUT->notification(
                    'Tidak ada baris yang berhasil diimport. '
                    .'Periksa format CSV: pemisah titik koma, '
                    .'tanggal YYYY-MM-DD, sesi berupa angka.',
                    'notifyproblem'
                );

            } else {

                $pesan =
                    'Import berhasil: '
                    .$jmlmasuk.' jadwal masuk';

                if ($jmlditimpa) {

                    $pesan .=
                        ', '.$jmlditimpa
                        .' menimpa jadwal lama';
                }

                if ($jmldilewati) {

                    $pesan .=
                        ', '.$jmldilewati
                        .' baris dilewati (format tidak valid)';
                }

                if (count($peringatan)) {

                    $pesan .=
                        ', '.count($peringatan)
                        .' baris harinya tidak cocok dengan tanggal';
                }

                echo $OUTPUT->notification(
                    $pesan,
                    'notifysuccess'
                );
            }

            if (!empty($peringatan)) {

                echo '<div class="alert alert-warning">'
                    .'<strong>Perhatian, tanggal yang dipakai tetap yang tertulis di CSV:</strong>'
                    .'<ul>';

                foreach (array_slice($peringatan, 0, 5) as $p) {

                    echo '<li>'.s($p).'</li>';
                }

                if (count($peringatan) > 5) {

                    echo '<li>... dan '
                        .(count($peringatan) - 5)
                        .' lainnya.</li>';
                }

                echo '</ul></div>';
            }
        }
    }
    }
}

?>

<h2>
Import CSV Jadwal Pengawas
</h2>

<form
    method="post"
    enctype="multipart/form-data"
>

    <input
        type="hidden"
        name="sesskey"
        value="<?= sesskey(); ?>"
    >

    <input
        type="hidden"
        name="jenis"
        value="pengawas"
    >

    <input
        type="file"
        name="csv"
        accept=".csv"
        required
    >

    <br><br>

    <button
        type="submit"
        class="btn btn-primary"
    >
        Import CSV
    </button>

</form>

<hr>

<p>

Format CSV (pemisah titik koma):

</p>

<pre>
Hari;Tanggal;Sesi;Ruang;Guru;Username
Selasa;2026-06-02;1;R1;Guru A;gurua
Selasa;2026-06-02;1;R2;Guru B;gurub
</pre>

<p>

Catatan: import digabung dengan jadwal yang sudah ada, tanggal lain
tidak terhapus. File CSV dengan pemisah koma juga bisa diimport
(otomatis dikenali). Kolom Hari dicek dengan tanggalnya, kalau tidak
cocok akan muncul peringatan.

</p>

<hr>

<h2>
Import CSV Jadwal Mata Pelajaran
</h2>

<form
    method="post"
    enctype="multipart/form-data"
>

    <input
        type="hidden"
        name="sesskey"
        value="<?= sesskey(); ?>"
    >

    <input
        type="hidden"
        name="jenis"
        value="mapel"
    >

    <input
        type="file"
        name="csv"
        accept=".csv"
        required
    >

    <br><br>

    <button
        type="submit"
        class="btn btn-primary"
    >
        Import CSV
    </button>

</form>

<hr>

<p>

Format CSV (pemisah titik koma):

</p>

<pre>
Hari;Tanggal;Kelompok;Mapel1;Mapel2
Senin;2026-11-30;X;MATEMATIKA;PENDIDIKAN AGAMA
Selasa;2026-12-01;XI A, B, dan C;MTK LANJUT;SEJARAH
Jumat;2026-12-04;X;SENI BUDAYA;
</pre>

<p>

Catatan: Kelompok ditulis seperti di PDF jadwal (X, XI A, B, dan C,
XI D dan E, XI F dan G, XII A, B, C, dan D, XII E, F, dan G). Tiap
kelompok dikembangkan ke kelas-kelasnya (mis. XI A, B, dan C menjadi
XI-A, XI-B, XI-C) dan disimpan per tanggal+kelas ke jadwal_mapel.json
— dibaca halaman Jadwal ASAS per kelas, jadi mata pelajarannya tepat
per kelas, bukan gabungan satu tingkat. Mapel2 dikosongkan kalau hari
itu hanya satu mapel (mis. Jumat dan gelombang 10 Desember). Import
digabung dengan jadwal mapel yang sudah ada, tanggal lain tidak
terhapus. File CSV dengan pemisah koma juga bisa diimport (otomatis
dikenali). Kolom Hari dicek dengan tanggalnya, kalau tidak cocok akan
muncul peringatan. Baris susulan (ASAS SUSULAN) tidak perlu diimport
— tidak ada jadwal ujiannya, jadi tidak pernah ditampilkan.

</p>

<?php

echo $OUTPUT->footer();
