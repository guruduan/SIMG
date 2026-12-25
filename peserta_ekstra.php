<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/ekstra_lib.php');
require_login();

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url('/local/jurnalmengajar/peserta_ekstra.php');
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Peserta Ekstrakurikuler');
$PAGE->set_heading('Peserta Ekstrakurikuler');

global $DB;

// =======================
// AMBIL PARAMETER (AMAN)
// =======================
$selected_ekstra = optional_param('ekstraid', 0, PARAM_INT);
$selected_cohort = optional_param('cohortid', 0, PARAM_INT);

// =======================
// SIMPAN PESERTA
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_sesskey();

    $ekstraid = required_param('ekstraid', PARAM_INT);
    if (optional_param('action', '', PARAM_ALPHA) === 'lihat') {
        $tetap = optional_param_array('peserta', [], PARAM_INT);
        $sebelum = $DB->count_records('local_jm_ekstra_peserta', ['ekstraid' => $ekstraid]);
        if ($tetap) {
            list($insql, $inparams) = $DB->get_in_or_equal($tetap, SQL_PARAMS_QM, 'param', false);
            $DB->delete_records_select('local_jm_ekstra_peserta',
                "ekstraid = ? AND userid $insql", array_merge([$ekstraid], $inparams));
        } else {
            $DB->delete_records('local_jm_ekstra_peserta', ['ekstraid' => $ekstraid]);
        }
        redirect(
            new moodle_url('/local/jurnalmengajar/peserta_ekstra.php',
                ['ekstraid' => $ekstraid, 'lihat' => 1]),
            'Peserta tersimpan: ' . count($tetap) . ' dari ' . $sebelum
                . '. Jurnal dan absensi lama tidak dihapus.',
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if (optional_param('action', '', PARAM_ALPHA) === 'kosongkan') {
        $jumlah = $DB->count_records('local_jm_ekstra_peserta', ['ekstraid' => $ekstraid]);
        $DB->delete_records('local_jm_ekstra_peserta', ['ekstraid' => $ekstraid]);
        redirect(
            new moodle_url('/local/jurnalmengajar/peserta_ekstra.php', ['ekstraid' => $ekstraid]),
            $jumlah . ' peserta dikosongkan. Jurnal dan absensi lama tidak dihapus.',
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $cohortid = required_param('cohortid', PARAM_INT);
    $peserta  = optional_param_array('peserta', [], PARAM_INT);

    // transaksi biar aman
    $transaction = $DB->start_delegated_transaction();

    $DB->delete_records('local_jm_ekstra_peserta', [
        'ekstraid' => $ekstraid,
        'cohortid' => $cohortid
    ]);

    foreach ($peserta as $userid) {
        $data = (object)[
            'ekstraid' => $ekstraid,
            'userid'   => $userid,
            'cohortid' => $cohortid
        ];
        $DB->insert_record('local_jm_ekstra_peserta', $data);
    }

    $transaction->allow_commit();

    redirect(
        new moodle_url('/local/jurnalmengajar/peserta_ekstra.php', [
            'ekstraid' => $ekstraid,
            'cohortid' => $cohortid
        ]),
        'Peserta ekstrakurikuler berhasil disimpan',
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo ekstra_nav('peserta_ekstra.php');

// =======================
// AMBIL DATA
// =======================
$ekstra_list = $DB->get_records('local_jm_ekstra');
$cohort_list = array_filter($DB->get_records('cohort'), function($c) {
    return preg_match('/^(X|XI|XII)[\s\-]/', trim($c->name));
});

// Ambil siswa dari cohort
$siswa_list = [];
if ($selected_cohort) {
    $sql = "SELECT u.id, u.firstname, u.lastname
            FROM {cohort_members} cm
            JOIN {user} u ON u.id = cm.userid
            WHERE cm.cohortid = ?
            ORDER BY u.lastname";
    $siswa_list = $DB->get_records_sql($sql, [$selected_cohort]);
}

// Ambil peserta terpilih
$peserta_terpilih = [];
if ($selected_ekstra && $selected_cohort) {
    $records = $DB->get_records('local_jm_ekstra_peserta', [
        'ekstraid' => $selected_ekstra,
        'cohortid' => $selected_cohort
    ]);

    foreach ($records as $r) {
        $peserta_terpilih[] = $r->userid;
    }
}

// =======================
// FORM
// =======================
echo '<form method="post">';
echo '<input type="hidden" name="sesskey" value="'.sesskey().'">';

// EKSTRA
echo '<h3>Pilih Ekstrakurikuler</h3>';
echo '<select name="ekstraid" onchange="location.href=\'?ekstraid=\'+this.value+\'&cohortid='.$selected_cohort.'\'">';
echo '<option value="">-- Pilih Ekstra --</option>';

foreach ($ekstra_list as $e) {
    $sel = ($selected_ekstra == $e->id) ? 'selected' : '';
    echo '<option value="'.$e->id.'" '.$sel.'>'.format_string($e->namaekstra).'</option>';
}
echo '</select>';
if ($selected_ekstra) {
    $jumlahpeserta = $DB->count_records('local_jm_ekstra_peserta', ['ekstraid' => $selected_ekstra]);
    echo '<div class="mt-2"><a class="btn btn-outline-primary btn-sm" href="peserta_ekstra.php?ekstraid='
        . $selected_ekstra . '&lihat=1">Lihat Semua Peserta (' . $jumlahpeserta . ')</a> '
        . '<button type="submit" name="action" value="kosongkan" class="btn btn-outline-danger btn-sm" '
        . 'onclick="return confirm(\'Kosongkan ' . $jumlahpeserta . ' peserta ekstra ini dari semua kelas? '
        . 'Jurnal dan absensi lama tidak dihapus.\')">Kosongkan Semua Peserta (' . $jumlahpeserta . ')</button></div>';
}

// COHORT
echo '<h3>Pilih Kelas</h3>';
echo '<select name="cohortid" onchange="location.href=\'?ekstraid='.$selected_ekstra.'&cohortid=\'+this.value">';
echo '<option value="">-- Pilih Cohort --</option>';

foreach ($cohort_list as $c) {
    $sel = ($selected_cohort == $c->id) ? 'selected' : '';
    echo '<option value="'.$c->id.'" '.$sel.'>'.format_string($c->name).'</option>';
}
echo '</select>';

// =======================
// LIHAT SEMUA PESERTA
// =======================
if ($selected_ekstra && optional_param('lihat', 0, PARAM_INT)) {
    $semua = $DB->get_records_sql(
        "SELECT p.id, p.userid, p.cohortid, u.lastname, c.name AS cohortname
           FROM {local_jm_ekstra_peserta} p
           JOIN {user} u ON u.id = p.userid
      LEFT JOIN {cohort} c ON c.id = p.cohortid
          WHERE p.ekstraid = ?
       ORDER BY c.name, u.lastname", [$selected_ekstra]);
    echo '<h3>Semua Peserta (' . count($semua) . ')</h3>';
    echo '<p>Hilangkan centang untuk mengeluarkan peserta, lalu Simpan. '
        . 'Menambah peserta baru lewat pilihan kelas di atas.</p>';
    echo '<input type="search" id="cariPeserta" class="form-control mb-2" placeholder="Cari nama murid..." autocomplete="off">';
    $kelas = null;
    foreach ($semua as $r) {
        if ($r->cohortname !== $kelas) {
            if ($kelas !== null) { echo '</div>'; }
            $kelas = $r->cohortname;
            echo '<h4>' . format_string($kelas ?: 'Tanpa kelas') . '</h4><div>';
        }
        echo '<div class="sel-peserta" data-nama="' . format_string($r->lastname) . '">'
            . '<label style="cursor:pointer;"><input type="checkbox" class="cb-peserta" checked '
            . 'data-nama="' . format_string($r->lastname) . '" name="peserta[]" value="' . $r->userid . '"> '
            . format_string($r->lastname) . '</label></div>';
    }
    if ($kelas !== null) { echo '</div>'; }
    echo '<br><button type="submit" name="action" value="lihat" class="btn btn-primary">'
        . 'Simpan Peserta (<span id="jumlahTerpilih">0</span> terpilih)</button>';
    echo '<div id="previewPeserta" style="display:none;"></div>';
} else if ($selected_cohort && $selected_ekstra) {

echo '<h4>Peserta Terpilih:</h4>';
echo '<div id="previewPeserta" style="padding:10px; border:1px solid #ccc;"></div>';

    echo '<h3>Daftar Siswa ('.count($siswa_list).')</h3>';
    echo '<input type="search" id="cariPeserta" class="form-control mb-2" placeholder="Cari nama murid..." autocomplete="off">';

    echo '<button type="button" onclick="checkAll(true)">Pilih Semua</button> ';
    echo '<button type="button" onclick="checkAll(false)">Hapus Semua</button>';

    echo '<table>';
    $i = 0;

    foreach ($siswa_list as $s) {

        if ($i % 3 == 0) echo '<tr>';

        $checked = in_array($s->id, $peserta_terpilih) ? 'checked' : '';

        echo '<td class="sel-peserta" data-nama="'.format_string($s->lastname).'" style="padding:5px 25px;">';
        echo '<label style="cursor:pointer;"><input type="checkbox" class="cb-peserta" data-nama="'.format_string($s->lastname).'" name="peserta[]" value="'.$s->id.'" '.$checked.'> ';
        echo format_string($s->lastname).'</label>';
        echo '</td>';

        if ($i % 3 == 2) echo '</tr>';

        $i++;
    }

    echo '</table>';

    echo '<br><button type="submit" class="btn btn-primary">Simpan Peserta (<span id="jumlahTerpilih">0</span> terpilih)</button>';
} else {
    echo '<p style="color:red">Silakan pilih ekstrakurikuler dan cohort terlebih dahulu.</p>';
}

echo '</form>';

// JS select all
echo '
<script>
function checkAll(state){
    document.querySelectorAll("input[name=\'peserta[]\']").forEach(cb => cb.checked = state);
    updatePreview();
}

function updatePreview(){
    let list = [];
    document.querySelectorAll(".cb-peserta:checked").forEach(cb => {
        list.push(cb.dataset.nama);
    });

    document.getElementById("jumlahTerpilih").textContent = list.length;
    let box = document.getElementById("previewPeserta");

    if (list.length === 0) {
        box.innerHTML = "<i>Belum ada peserta dipilih</i>";
    } else {
        box.innerHTML = list.join("<br>");
    }
}

// trigger saat klik
document.querySelectorAll(".cb-peserta").forEach(cb => {
    cb.addEventListener("change", updatePreview);
});

document.getElementById("cariPeserta").addEventListener("input", function(){
    let kata = this.value.toLowerCase();
    document.querySelectorAll(".sel-peserta").forEach(td => {
        td.style.visibility = td.dataset.nama.toLowerCase().includes(kata) ? "" : "hidden";
    });
});

// jalankan saat load
updatePreview();
</script>
';

echo $OUTPUT->footer();
