<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/pdflib.php');
require_login();

$context = context_system::instance();
require_capability('local/jurnalmengajar:view', $context);

$bulan = optional_param('bulan', date('m'), PARAM_TEXT);
$tahun = optional_param('tahun', (int)date('Y'), PARAM_INT);
$awal = mktime(0, 0, 0, (int)$bulan, 1, $tahun);
$akhir = mktime(0, 0, 0, (int)$bulan + 1, 1, $tahun);
$bulanmap = ['01'=>'Januari','02'=>'Februari','03'=>'Maret','04'=>'April',
    '05'=>'Mei','06'=>'Juni','07'=>'Juli','08'=>'Agustus',
    '09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'];
$namabulan = $bulanmap[str_pad($bulan, 2, '0', STR_PAD_LEFT)] ?? '';
$namasekolah = get_config('local_jurnalmengajar', 'nama_sekolah') ?: 'SMAN 2 KANDANGAN';
$tahunajaran = get_config('local_jurnalmengajar', 'tahun_ajaran') ?: '';
$tempat = get_config('local_jurnalmengajar', 'tempat_ttd') ?: 'Hulu Sungai Selatan';
$namakepsek = get_config('local_jurnalmengajar', 'nama_kepsek') ?: '';
$nipkepsek = get_config('local_jurnalmengajar', 'nip_kepsek') ?: '';
$fieldidnip = $DB->get_field('user_info_field', 'id', ['shortname' => 'nip']);
$nipguru = $fieldidnip
    ? ($DB->get_field('user_info_data', 'data',
        ['userid' => $USER->id, 'fieldid' => $fieldidnip]) ?: '-')
    : '-';

$kelasid = jurnalmengajar_get_kelas_wali($USER->id);
if (!$kelasid) {
    throw new moodle_exception('nopermissions', 'error', '', 'Akun Anda belum ditetapkan sebagai wali kelas.');
}
$kelasnama = get_nama_kelas($kelasid);
$jurnals = $DB->get_records_select('local_jurnalwalikelas',
    'kelas = ? AND timecreated >= ? AND timecreated < ?',
    [$kelasid, $awal, $akhir], 'timecreated ASC');

$pdf = new pdf('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('SiM SMAN 2 Kandangan');
$pdf->SetTitle('Jurnal Wali Kelas ' . $kelasnama . ' ' . $namabulan . ' ' . $tahun);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 13);
$pdf->Cell(0, 7, 'JURNAL WALI KELAS', 0, 1, 'C');
$pdf->Cell(0, 7, strtoupper($namasekolah), 0, 1, 'C');
if ($tahunajaran) {
    $pdf->Cell(0, 7, 'TAHUN AJARAN ' . $tahunajaran, 0, 1, 'C');
}
$pdf->Ln(3);
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(36, 6, 'Nama Wali Kelas:', 0, 0);
$pdf->Cell(0, 6, $USER->lastname, 0, 1);
$pdf->Cell(36, 6, 'Kelas:', 0, 0);
$pdf->Cell(0, 6, $kelasnama, 0, 1);
$pdf->Cell(36, 6, 'Bulan:', 0, 0);
$pdf->Cell(0, 6, $namabulan . ' ' . $tahun, 0, 1);
$pdf->Ln(3);
$kolom = [['No', 10], ['Tanggal', 36], ['Jenis', 30], ['Murid', 45],
    ['Topik', 52], ['Tindak Lanjut', 52], ['Uraian Kegiatan', 52]];
$header = function() use ($pdf, $kolom) {
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetFillColor(217, 237, 247);
    foreach ($kolom as [$h, $w]) {
        $pdf->Cell($w, 7, $h, 1, 0, 'C', true);
    }
    $pdf->Ln();
};
$header();
$pdf->SetFont('helvetica', '', 9);
$jenis = ['umum' => 'Kegiatan Umum', 'pembinaan' => 'Pembinaan Murid'];
$no = 1;
foreach ($jurnals as $j) {
    $murid = !empty($j->muridid)
        ? format_nama_siswa($DB->get_field('user', 'lastname', ['id' => $j->muridid]) ?: '-')
        : 'Kelas ' . $kelasnama;
    $baris = [(string)$no++, tanggal_indo($j->timecreated, 'judul'),
        $jenis[$j->jenis] ?? $j->jenis, $murid,
        (string)($j->topik ?: '-'), (string)($j->tindaklanjut ?: '-'),
        (string)($j->uraian ?: '-')];
    $tinggi = 7;
    foreach ($baris as $i => $teks) {
        $tinggi = max($tinggi, $pdf->getNumLines($teks, $kolom[$i][1] - 2) * 4.6 + 2);
    }
    if ($pdf->GetY() + $tinggi > 195) {
        $pdf->AddPage();
        $header();
        $pdf->SetFont('helvetica', '', 9);
    }
    $x = $pdf->GetX();
    $y = $pdf->GetY();
    foreach ($baris as $i => $teks) {
        $pdf->MultiCell($kolom[$i][1], $tinggi, $teks, 1, 'L', false, 0, $x, $y, true, 0, false, true, $tinggi, 'T');
        $x += $kolom[$i][1];
    }
    $pdf->SetXY(10, $y + $tinggi);
}
if ($pdf->GetY() + 45 > 195) {
    $pdf->AddPage();
}
$pdf->Ln(8);
$pdf->SetFont('helvetica', '', 10);
$y = $pdf->GetY();
$pdf->SetXY(20, $y);
$pdf->Cell(90, 6, 'Mengetahui', 0, 0);
$pdf->SetXY(190, $y);
$pdf->Cell(90, 6, $tempat . ', ' . tanggal_indo(time(), 'tanggal'), 0, 1);
$pdf->SetXY(20, $y + 6);
$pdf->Cell(90, 6, 'Kepala ' . $namasekolah, 0, 0);
$pdf->SetXY(190, $y + 6);
$pdf->Cell(90, 6, 'Wali Kelas ' . $kelasnama, 0, 1);
$pdf->SetXY(20, $y + 30);
$pdf->Cell(90, 6, $namakepsek, 0, 0);
$pdf->SetXY(190, $y + 30);
$pdf->Cell(90, 6, $USER->lastname, 0, 1);
$pdf->SetXY(20, $y + 36);
$pdf->Cell(90, 6, 'NIP ' . $nipkepsek, 0, 0);
$pdf->SetXY(190, $y + 36);
$pdf->Cell(90, 6, 'NIP ' . $nipguru, 0, 1);
$adafoto = false;
foreach ($jurnals as $j) {
    $fotos = glob($CFG->dataroot . '/foto_walikelas/' . (int)$j->id . '_*.jpg') ?: [];
    sort($fotos);
    foreach ($fotos as $f) {
        if (!$adafoto) {
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 13);
            $pdf->Cell(0, 8, 'Lampiran Foto Jurnal Wali Kelas', 0, 1, 'C');
            $adafoto = true;
        }
        $info = getimagesize($f);
        $lebar = 170;
        $tinggifoto = $info ? $lebar * $info[1] / max(1, $info[0]) : 95;
        if ($tinggifoto > 155) {
            $lebar = $lebar * 155 / $tinggifoto;
            $tinggifoto = 155;
        }
        if ($pdf->GetY() + $tinggifoto + 12 > 195) {
            $pdf->AddPage();
        }
        $murid = !empty($j->muridid)
            ? format_nama_siswa($DB->get_field('user', 'lastname', ['id' => $j->muridid]) ?: '-')
            : 'Kelas ' . $kelasnama;
        $isi = $j->jenis === 'pembinaan' ? $j->topik : $j->uraian;
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Ln(3);
        $pdf->SetX((297 - $lebar) / 2);
        $pdf->MultiCell($lebar, 6, str_replace(',', '', tanggal_indo($j->timecreated, 'judul'))
            . ' · Kelas ' . $kelasnama . ' · Murid ' . $murid
            . ' · ' . $isi, 0, 'C');
        $pdf->Image($f, (297 - $lebar) / 2, $pdf->GetY(), $lebar);
        $pdf->SetY($pdf->GetY() + $tinggifoto + 4);
    }
}
$pdf->Output('jurnal_walikelas_' . $kelasnama . '_' . $namabulan . '_' . $tahun . '.pdf', 'D');
