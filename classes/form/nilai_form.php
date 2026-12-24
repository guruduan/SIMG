<?php
namespace local_jurnalmengajar\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class nilai_form extends \moodleform {
    public function definition() {
        global $DB;

        $mform = $this->_form;

        // ====== Sumber daftar mapel ======
        $mapelraw = \get_config('local_jurnalmengajar', 'mapel_list');
        $mapels = [];
        if (!empty($mapelraw)) {
            foreach (explode(',', $mapelraw) as $m) {
                $m = trim($m);
                if ($m !== '') { $mapels[$m] = $m; }
            }
        }
        if (empty($mapels)) {
            $defaults = ['Fisika','Matematika','Kimia','Biologi','Bahasa Indonesia','Bahasa Inggris','PPKN','Sejarah'];
            foreach ($defaults as $d) { $mapels[$d] = $d; }
        }

        // ====== Daftar cohort: pakai NAME saja, dedup by name ======
        $cohorts = [];
        $seen = [];
        $rs = $DB->get_records('cohort', null, 'name ASC', 'id,name');
        foreach ($rs as $c) {
            if (isset($seen[$c->name])) { continue; }
            $cohorts[$c->id] = $c->name;
            $seen[$c->name] = true;
        }

        // ====== Header form ======
        $mform->addElement('header', 'hdr', 'Input Nilai Harian');

$record = $this->_customdata['record'] ?? null;

$mform->addElement('hidden', 'id');
$mform->setType('id', PARAM_INT);

if ($record) {
    $mform->setDefault('id', $record->id);
}

        // ====== Mata Pelajaran — dengan placeholder ======
        $mapelops = ['' => '- Pilih Mata Pelajaran -'] + $mapels;
        $mform->addElement('select', 'mapel', 'Mata Pelajaran', $mapelops);
        $mform->setType('mapel', PARAM_TEXT);
        $mform->setDefault('mapel', '');
        $mform->addRule('mapel', \get_string('required'), 'required', null, 'client');

// ====== Judul Penilaian ======
$mform->addElement(
    'text',
    'judul',
    'Nama Penilaian',
    ['size' => 60]
);
$mform->setType('judul', PARAM_TEXT);
$mform->setDefault('judul', '');
$mform->addRule(
    'judul',
    \get_string('required'),
    'required',
    null,
    'client'
);

        // ====== Kelas (cohort) — placeholder + auto-submit ======
        $cohortops = ['' => '-- Pilih Kelas --'] + $cohorts;
        $mform->addElement('select', 'cohortid', 'Kelas', $cohortops);
        $mform->setType('cohortid', PARAM_INT);
        $mform->setDefault('cohortid', '');
        $mform->addRule('cohortid', \get_string('required'), 'required', null, 'client');
        $mform->getElement('cohortid')->updateAttributes(['onchange' => 'this.form.submit();']);

        // ====== Hari/Tanggal (default: hari ini) ======
        $mform->addElement('date_selector', 'tanggal', 'Hari/Tanggal', [
            'startyear' => date('Y') - 1,
            'stopyear'  => date('Y') + 1
        ]);
        $mform->setDefault('tanggal', time());

        // Placeholder tabel siswa + nilai akan di-render di definition_after_data().
        $mform->addElement('html', \html_writer::div('', 'nilai-table-placeholder'));

        // Placeholder untuk pesan error "minimal satu nilai"
        $mform->addElement('static', 'nilaihint', '', '');

        // Tombol
        $this->add_action_buttons(true, 'Simpan Nilai');
    }

public function definition_after_data() {
    global $DB;

    $mform = $this->_form;

    $data = $this->get_data();

$record = $this->_customdata['record'] ?? null;


    // Ambil cohort yang dipilih.
    $cohortid = \optional_param('cohortid', 0, PARAM_INT);
    $jurnal = $this->_customdata['jurnal'] ?? null;
    if (empty($cohortid) && $jurnal) {
        $cohortid = (int)$jurnal->kelas;
    }

if (empty($cohortid)) {

    if (!empty($data) && !empty($data->cohortid)) {

        $cohortid = $data->cohortid;

    } else if ($record && !empty($record->cohortid)) {

        $cohortid = $record->cohortid;

    }

}
    if ($cohortid) {

        // Ambil anggota cohort
        $members = $DB->get_records_sql("
            SELECT
                u.id,
                u.firstname,
                u.lastname
            FROM {cohort_members} cm
            JOIN {user} u
                ON u.id = cm.userid
            WHERE cm.cohortid = :cid
            ORDER BY
                u.lastname,
                u.firstname
        ", ['cid' => $cohortid]);
        $nilaimap = [];

if ($record && !empty($record->nilaijson)) {

    $items = json_decode($record->nilaijson, true);

    if (is_array($items)) {

        foreach ($items as $item) {

if (isset($item['userid'], $item['nilai'])) {
    $nilaimap[(int)$item['userid']] = $item['nilai'];
}

        }

    }

}
            // Tanda tidak hadir dari jurnal guru ini, kelas dan tanggal sama.
            $absenmap = [];
            $userid = (int)($this->_customdata['userid'] ?? 0);
            $tanggalparam = \optional_param_array('tanggal', [], PARAM_INT);
            if (!empty($tanggalparam['year'])) {
                $awalhari = mktime(0, 0, 0, (int)$tanggalparam['month'],
                    (int)$tanggalparam['day'], (int)$tanggalparam['year']);
            } else if ($record && !empty($record->tanggal)) {
                $awalhari = is_numeric($record->tanggal)
                    ? strtotime(date('Y-m-d', $record->tanggal))
                    : strtotime($record->tanggal);
            } else {
                $awalhari = strtotime(date('Y-m-d'));
            }
            if ($jurnal) {
                $absenmap = \jurnalmengajar_absen_map($jurnal);
            } else if ($userid && $awalhari) {
                $jurnals = $DB->get_records_select('local_jurnalmengajar',
                    'userid = ? AND kelas = ? AND timecreated >= ? AND timecreated < ?',
                    [$userid, $cohortid, $awalhari, $awalhari + 86400], '', 'id, absenid');
                foreach ($jurnals as $j) {
                    $absenmap += \jurnalmengajar_absen_map($j);
                }
            }

            // Render tabel input nilai, diawali isi cepat.
            $html  = '<div class="mb-2"><label>Isi cepat: '
                . '<input type="number" id="nilai-isi-cepat" min="0" max="100" step="1" style="width:90px;" /></label> '
                . '<button type="button" class="btn btn-secondary btn-sm" id="nilai-isi-semua">Isi Semua</button> '
                . '<button type="button" class="btn btn-outline-secondary btn-sm" id="nilai-kosongkan">Kosongkan</button></div>';
            $html .= '<div class="table-responsive">';
            $html .= '<table class="generaltable">';
            $html .= '<thead><tr><th style="width:60px;">No</th><th>Nama Murid</th><th style="width:160px;">Nilai</th></tr></thead><tbody>';

            $no = 1;
            foreach ($members as $u) {
                $lastname = ucwords(strtolower($u->lastname)); // lastname Proper Case
                $html .= '<tr>';
                $html .= '<td>' . $no++ . '</td>';
                $html .= '<td>' . \s($lastname) . '</td>';
                $value = '';

if (isset($nilaimap[$u->id])) {
    $value = (int)$nilaimap[$u->id];
}

if (isset($absenmap[(int)$u->id])) {
    $html .= '<td><span class="badge badge-warning">'
        . \s($absenmap[(int)$u->id]) . '</span> '
        . '<label class="small"><input type="checkbox" class="nilai-buka" data-userid="' . (int)$u->id . '" /> buka</label>'
        . '<span class="nilai-buka-input" style="display:none;">'
        . '<input type="number" name="nilai[' . (int)$u->id . ']" step="1" min="0" max="100" style="width:90px;" />'
        . '<input type="hidden" name="buka[]" value="' . (int)$u->id . '" disabled /></span></td>';
} else {
    $html .= '<td><input type="number" class="nilai-input"
    name="nilai['.$u->id.']"
    value="'.$value.'"
    step="1"
    min="0"
    max="100"
    style="width:140px;" /></td>';
}
                $html .= '</tr>';
            }

            if ($no === 1) {
                $html .= '<tr><td colspan="3"><em>Tidak ada anggota cohort.</em></td></tr>';
            }

            $html .= '</tbody></table></div>';
            $html .= '<script>
document.getElementById("nilai-isi-semua").addEventListener("click", function() {
    var v = document.getElementById("nilai-isi-cepat").value;
    if (v === "") { return; }
    document.querySelectorAll(".nilai-input").forEach(function(i) { i.value = v; });
});
document.getElementById("nilai-kosongkan").addEventListener("click", function() {
    document.querySelectorAll(".nilai-input").forEach(function(i) { i.value = ""; });
});
document.querySelectorAll(".nilai-buka").forEach(function(c) {
    c.addEventListener("change", function() {
        var box = c.closest("td").querySelector(".nilai-buka-input");
        box.style.display = c.checked ? "inline" : "none";
        box.querySelectorAll("input").forEach(function(i) { i.disabled = !c.checked; });
    });
});
</script>';

            // Sisipkan HTML tabel ke form (sebelum tombol).
            $mform->insertElementBefore($mform->createElement('html', $html), 'buttonar');
        } else {
            $mform->insertElementBefore(
                $mform->createElement('html', \html_writer::div(
                    'Pilih Kelas terlebih dahulu, untuk menampilkan daftar murid.',
                    'alert alert-info'
                )),
                'buttonar'
            );
        }
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        // Hanya cek ketika tombol Simpan ditekan.
        $pressed = \optional_param('submitbutton', null, PARAM_RAW);
        if ($pressed !== null && !empty($data['cohortid'])) {
            // Ambil nilai langsung dari POST, karena bukan elemen QuickForm.
            $nilai = \optional_param_array('nilai', [], PARAM_RAW);
            $hasvalue = false;
            foreach ($nilai as $v) {
                if ($v !== '' && $v !== null) { $hasvalue = true; break; }
            }
            if (!$hasvalue) {
                $errors['nilaihint'] = 'Isi minimal satu nilai.';
            }
        }

        return $errors;
    }
}
