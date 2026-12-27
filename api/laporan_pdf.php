<?php
/**
 * Generator PDF 1.4 Murni PHP (Tanpa Library Eksternal / 100% Offline)
 * Menghasilkan Laporan Perhitungan HPP Sticky Milk berformat A4 vektor tajam.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

class SimpleStickyMilkPdf {
    private $pageWidth = 595.28;
    private $pageHeight = 841.89;
    private $pages = array();
    private $currentPage = -1;

    public function addPage() {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
    }

    private function append($cmd) {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    private function pdfY($top) {
        return $this->pageHeight - $top;
    }

    private function sanitize($text) {
        $str = (string)$text;
        $str = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', $str);
        $str = str_replace(array('×', '÷', '–', '—', '•'), array('x', '/', '-', '-', '-'), $str);
        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $str);
            if ($conv !== false) {
                $str = $conv;
            }
        }
        $str = preg_replace('/[^\x20-\x7E\xA0-\xFF]/', '', $str);
        $str = str_replace('\\', '\\\\', $str);
        $str = str_replace('(', '\\(', $str);
        $str = str_replace(')', '\\)', $str);
        return $str;
    }

    private function estimateWidth($text, $size, $bold = false) {
        $factor = $bold ? 0.56 : 0.52;
        return strlen($this->sanitize($text)) * $size * $factor;
    }

    public function setFillRgb($r, $g, $b) {
        $this->append(sprintf('%.3f %.3f %.3f rg', $r / 255, $g / 255, $b / 255));
    }

    public function setStrokeRgb($r, $g, $b) {
        $this->append(sprintf('%.3f %.3f %.3f RG', $r / 255, $g / 255, $b / 255));
    }

    public function rect($x, $top, $w, $h, $style = 'F') {
        $y = $this->pdfY($top + $h);
        $this->append(sprintf('%.2f %.2f %.2f %.2f re %s', $x, $y, $w, $h, $style));
    }

    public function line($x1, $top1, $x2, $top2, $width = 0.7) {
        $this->append(sprintf('%.2f w %.2f %.2f m %.2f %.2f l S', $width, $x1, $this->pdfY($top1), $x2, $this->pdfY($top2)));
    }

    public function text($x, $top, $text, $size = 10, $font = 'F1', $align = 'L', $maxW = 0) {
        $safe = $this->sanitize($text);
        $drawX = $x;
        $bold = ($font === 'F2');
        if ($align === 'R' && $maxW > 0) {
            $w = $this->estimateWidth($text, $size, $bold);
            $drawX = $x + $maxW - $w;
        } elseif ($align === 'C' && $maxW > 0) {
            $w = $this->estimateWidth($text, $size, $bold);
            $drawX = $x + ($maxW - $w) / 2;
        }
        $baselineY = $this->pdfY($top) - ($size * 0.78);
        $this->append(sprintf('BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $drawX, $baselineY, $safe));
    }

    public function clipText($text, $maxChars) {
        $clean = trim((string)$text);
        if (function_exists('mb_strlen') && mb_strlen($clean, 'UTF-8') > $maxChars) {
            return mb_substr($clean, 0, $maxChars - 3, 'UTF-8') . '...';
        }
        if (strlen($clean) > $maxChars) {
            return substr($clean, 0, $maxChars - 3) . '...';
        }
        return $clean;
    }

    public function output($filename) {
        $objects = array();
        $addObj = function ($body) use (&$objects) {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $addObj(''); // placeholder 1
        $pagesId = $addObj('');   // placeholder 2
        $f1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $f3Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>');

        $pageIds = array();
        foreach ($this->pages as $content) {
            $contentLen = strlen($content);
            $contentId = $addObj("<< /Length {$contentLen} >>\nstream\n{$content}endstream");
            $pageObj = "<< /Type /Page /Parent {$pagesId} 0 R "
                . "/MediaBox [0 0 " . sprintf('%.2f %.2f', $this->pageWidth, $this->pageHeight) . "] "
                . "/Resources << /Font << /F1 {$f1Id} 0 R /F2 {$f2Id} 0 R /F3 {$f3Id} 0 R >> >> "
                . "/Contents {$contentId} 0 R >>";
            $pageIds[] = $addObj($pageObj);
        }

        $kidsStr = '';
        foreach ($pageIds as $pid) {
            $kidsStr .= $pid . ' 0 R ';
        }
        $objects[$pagesId - 1] = "<< /Type /Pages /Kids [ " . trim($kidsStr) . " ] /Count " . count($pageIds) . " >>";
        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = array(0);
        foreach ($objects as $idx => $body) {
            $offsets[] = strlen($pdf);
            $num = $idx + 1;
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $pdf;
        exit;
    }
}

require_auth(true);
$pdo = get_db();

$laporanId = isset($_GET['laporan_id']) && is_numeric($_GET['laporan_id']) ? (int)$_GET['laporan_id'] : 0;
$produksiId = isset($_GET['produksi_id']) && is_numeric($_GET['produksi_id']) ? (int)$_GET['produksi_id'] : null;
$periodeOverride = isset($_GET['periode']) ? trim((string)$_GET['periode']) : '';

$kodeLaporan = 'DRAFT-' . date('Ymd-His');
$periodeLabel = '';

if ($laporanId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM `laporan_hpp` WHERE `id` = ?");
    $stmt->execute(array($laporanId));
    $lapRow = $stmt->fetch();
    if (!$lapRow || empty($lapRow['snapshot_json'])) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Data riwayat laporan tidak ditemukan.';
        exit;
    }
    $summary = json_decode($lapRow['snapshot_json'], true);
    $kodeLaporan = $lapRow['kode_laporan'];
    $periodeLabel = $lapRow['periode_label'];
} else {
    $summary = build_hpp_summary($pdo, $produksiId);
    $periodeLabel = $periodeOverride !== ''
        ? $periodeOverride
        : 'Harian - ' . format_tanggal_id($summary['perhitungan']['tanggal']);
}

$id = $summary['identitas'];
$p = $summary['perhitungan'];
$bahanList = $summary['bahan_baku'];
$tkList = $summary['tenaga_kerja'];
$ohList = $summary['overhead'];

$pdf = new SimpleStickyMilkPdf();
$pdf->addPage();

$marginX = 36;
$contentW = 595.28 - ($marginX * 2); // 523.28

// Header banner cokelat susu
$pdf->setFillRgb(111, 69, 40);
$pdf->rect(0, 0, 595.28, 76, 'F');
$pdf->setFillRgb(184, 138, 100);
$pdf->rect(0, 76, 595.28, 4, 'F');

$pdf->setFillRgb(255, 255, 255);
$pdf->text($marginX, 18, 'LAPORAN PERHITUNGAN HPP', 16, 'F2');
$pdf->setFillRgb(250, 243, 232);
$pdf->text($marginX, 40, strtoupper($id['nama_usaha']) . ' - ' . $p['produk_varian'], 10.5, 'F2');
$pdf->text($marginX, 56, 'Periode: ' . $periodeLabel, 9, 'F1');

$pdf->setFillRgb(255, 255, 255);
$pdf->text($marginX, 20, 'Kode: ' . $kodeLaporan, 8.2, 'F1', 'R', $contentW);
$pdf->text($marginX, 34, 'Dicetak: ' . format_tanggal_id(date('Y-m-d')) . ' ' . date('H:i') . ' WITA', 8.2, 'F1', 'R', $contentW);
$pdf->text($marginX, 56, 'Status: Menggabungkan Data Wawancara & Estimasi', 7.8, 'F3', 'R', $contentW);

$y = 92;

// 1. IDENTITAS USAHA & PRODUKSI (2 Kolom)
$colW = ($contentW - 14) / 2;
$pdf->setFillRgb(250, 243, 232);
$pdf->setStrokeRgb(217, 185, 155);
$pdf->rect($marginX, $y, $colW, 84, 'B');
$pdf->rect($marginX + $colW + 14, $y, $colW, 84, 'B');

// Header kotak kiri
$pdf->setFillRgb(139, 94, 60);
$pdf->text($marginX + 10, $y + 7, 'IDENTITAS USAHA [Hasil Wawancara]', 8.4, 'F2');
$pdf->setStrokeRgb(217, 185, 155);
$pdf->line($marginX + 10, $y + 19, $marginX + $colW - 10, $y + 19, 0.5);

$pdf->setFillRgb(60, 40, 28);
$idRows = array(
    array('Nama Usaha', $id['nama_usaha']),
    array('Nama Pemilik', $id['nama_pemilik']),
    array('Tanggal Berdiri', format_tanggal_id($id['tanggal_berdiri'])),
    array('Lokasi Usaha', $pdf->clipText($id['lokasi_usaha'], 28)),
    array('Pekerja di Booth', $id['jumlah_pekerja_booth'] . ' orang')
);
$ry = $y + 24;
foreach ($idRows as $ir) {
    $pdf->text($marginX + 10, $ry, $ir[0], 8, 'F1');
    $pdf->text($marginX + 90, $ry, ': ' . $ir[1], 8, 'F2');
    $ry += 11.2;
}

// Header kotak kanan
$rx = $marginX + $colW + 14;
$pdf->setFillRgb(139, 94, 60);
$pdf->text($rx + 10, $y + 7, 'RINGKASAN PRODUKSI & PRODUK', 8.4, 'F2');
$pdf->line($rx + 10, $y + 19, $rx + $colW - 10, $y + 19, 0.5);

$pdf->setFillRgb(60, 40, 28);
$prodRows = array(
    array('Varian Minuman', $pdf->clipText($p['produk_varian'], 26)),
    array('Tanggal Data', format_tanggal_id($p['tanggal']) . ' (' . $p['kondisi_cuaca'] . ')'),
    array('Jumlah Produksi', number_format($p['jumlah_produksi'], 0, ',', '.') . ' gelas'),
    array('Jumlah Penjualan', number_format($p['jumlah_penjualan'], 0, ',', '.') . ' gelas'),
    array('Sisa Produksi', number_format($p['sisa_produksi'], 0, ',', '.') . ' gelas')
);
$ry = $y + 24;
foreach ($prodRows as $pr) {
    $pdf->text($rx + 10, $ry, $pr[0], 8, 'F1');
    $pdf->text($rx + 94, $ry, ': ' . $pr[1], 8, 'F2');
    $ry += 11.2;
}

$y += 96;

// Highlight 4 KPI Cards
$cardGap = 8;
$cardW = ($contentW - ($cardGap * 3)) / 4;
$kpis = array(
    array('TOTAL BIAYA PRODUKSI', format_rupiah($p['total_biaya_produksi']), 'Bahan + TK + Overhead', array(255, 255, 255), array(111, 69, 40)),
    array('HPP PER GELAS', format_rupiah($p['hpp_per_unit'], 2), 'Total / ' . $p['jumlah_produksi'] . ' gelas', array(139, 94, 60), array(255, 255, 255)),
    array('HARGA JUAL / GELAS', format_rupiah($p['harga_jual_per_unit']), 'Dapat diubah pengguna', array(255, 255, 255), array(111, 69, 40)),
    array('SELISIH (MARGIN)', format_rupiah($p['selisih_per_unit'], 2), 'Margin: ' . number_format($p['margin_persen'], 2, ',', '.') . '%', array(243, 230, 211), array(75, 48, 30))
);

foreach ($kpis as $i => $k) {
    $cx = $marginX + $i * ($cardW + $cardGap);
    $pdf->setFillRgb($k[3][0], $k[3][1], $k[3][2]);
    $pdf->setStrokeRgb(184, 138, 100);
    $pdf->rect($cx, $y, $cardW, 48, 'B');
    $pdf->setFillRgb($k[4][0], $k[4][1], $k[4][2]);
    $pdf->text($cx + 8, $y + 7, $k[0], 6.6, 'F2');
    $pdf->text($cx + 8, $y + 19, $k[1], 11.2, 'F2');
    $pdf->text($cx + 8, $y + 35, $k[2], 6.8, 'F1');
}

$y += 60;

// Helper buat ganti halaman jika penuh
$ensureSpace = function ($needed) use (&$pdf, &$y, $marginX, $contentW) {
    if ($y + $needed > 790) {
        $pdf->addPage();
        $pdf->setFillRgb(111, 69, 40);
        $pdf->rect(0, 0, 595.28, 30, 'F');
        $pdf->setFillRgb(255, 255, 255);
        $pdf->text($marginX, 10, 'LANJUTAN LAPORAN HPP STICKY MILK', 9, 'F2');
        $y = 48;
    }
};

// 2. TABEL RINCIAN BAHAN BAKU
$pdf->setFillRgb(111, 69, 40);
$pdf->text($marginX, $y, 'A. RINCIAN BIAYA BAHAN BAKU (' . $p['produk_varian'] . ')', 9.5, 'F2');
$y += 15;

// Header tabel bahan
$pdf->setFillRgb(139, 94, 60);
$pdf->rect($marginX, $y, $contentW, 18, 'F');
$pdf->setFillRgb(255, 255, 255);
$pdf->text($marginX + 6, $y + 5, 'No', 7.8, 'F2');
$pdf->text($marginX + 26, $y + 5, 'Nama Bahan', 7.8, 'F2');
$pdf->text($marginX + 150, $y + 5, 'Pemakaian', 7.8, 'F2');
$pdf->text($marginX + 220, $y + 5, 'Harga Satuan', 7.8, 'F2');
$pdf->text($marginX + 312, $y + 5, 'Biaya/Gelas', 7.8, 'F2', 'R', 72);
$pdf->text($marginX + 398, $y + 5, 'Total (' . $p['jumlah_produksi'] . ' gls)', 7.8, 'F2', 'R', 78);
$pdf->text($marginX + 486, $y + 5, 'Sumber', 7.2, 'F2');
$y += 18;

foreach ($bahanList as $idx => $b) {
    $ensureSpace(18);
    if ($idx % 2 === 1) {
        $pdf->setFillRgb(250, 243, 232);
        $pdf->rect($marginX, $y, $contentW, 16, 'F');
    }
    $pdf->setStrokeRgb(230, 214, 196);
    $pdf->rect($marginX, $y, $contentW, 16, 'S');
    $pdf->setFillRgb(60, 40, 28);
    $pdf->text($marginX + 6, $y + 4, (string)($idx + 1), 7.6, 'F1');
    $pdf->text($marginX + 26, $y + 4, $pdf->clipText($b['nama_bahan'], 24), 7.6, 'F1');
    $pdf->text($marginX + 150, $y + 4, rtrim(rtrim(number_format($b['jumlah_pemakaian'], 2, ',', '.'), '0'), ',') . ' ' . $b['satuan_pakai'], 7.6, 'F1');
    $pdf->text($marginX + 220, $y + 4, format_rupiah($b['harga_beli']) . '/' . $b['satuan_beli'], 7.5, 'F1');
    $pdf->text($marginX + 312, $y + 4, format_rupiah($b['biaya_per_gelas']), 7.6, 'F1', 'R', 72);
    $pdf->text($marginX + 398, $y + 4, format_rupiah($b['biaya_per_gelas'] * $p['jumlah_produksi']), 7.6, 'F1', 'R', 78);
    $pdf->text($marginX + 486, $y + 4, $b['sumber_data'] === 'wawancara' ? 'Wwcr' : 'Est', 7.2, 'F3');
    $y += 16;
}

// Total Bahan Baku
$pdf->setFillRgb(243, 230, 211);
$pdf->setStrokeRgb(184, 138, 100);
$pdf->rect($marginX, $y, $contentW, 18, 'B');
$pdf->setFillRgb(80, 50, 30);
$pdf->text($marginX + 26, $y + 5, 'TOTAL BIAYA BAHAN BAKU', 8, 'F2');
$pdf->text($marginX + 312, $y + 5, format_rupiah($p['biaya_bahan_baku_per_unit']), 8, 'F2', 'R', 72);
$pdf->text($marginX + 398, $y + 5, format_rupiah($p['total_biaya_bahan_baku']), 8, 'F2', 'R', 78);
$y += 28;

// 3. TABEL TENAGA KERJA LANGSUNG
$ensureSpace(75);
$pdf->setFillRgb(111, 69, 40);
$pdf->text($marginX, $y, 'B. BIAYA TENAGA KERJA LANGSUNG (PER HARI)', 9.5, 'F2');
$y += 14;

$pdf->setFillRgb(139, 94, 60);
$pdf->rect($marginX, $y, $contentW, 18, 'F');
$pdf->setFillRgb(255, 255, 255);
$pdf->text($marginX + 6, $y + 5, 'Posisi / Keterangan', 7.8, 'F2');
$pdf->text($marginX + 190, $y + 5, 'Pekerja', 7.8, 'F2');
$pdf->text($marginX + 245, $y + 5, 'Upah/Jam', 7.8, 'F2');
$pdf->text($marginX + 320, $y + 5, 'Jam/Hari', 7.8, 'F2');
$pdf->text($marginX + 375, $y + 5, 'Sistem', 7.8, 'F2');
$pdf->text($marginX + 422, $y + 5, 'Total / Hari', 7.8, 'F2', 'R', 92);
$y += 18;

foreach ($tkList as $idx => $tk) {
    if ((int)$tk['status_aktif'] !== 1) continue;
    $ensureSpace(18);
    if ($idx % 2 === 1) {
        $pdf->setFillRgb(250, 243, 232);
        $pdf->rect($marginX, $y, $contentW, 16, 'F');
    }
    $pdf->setStrokeRgb(230, 214, 196);
    $pdf->rect($marginX, $y, $contentW, 16, 'S');
    $pdf->setFillRgb(60, 40, 28);
    $pdf->text($marginX + 6, $y + 4, $pdf->clipText($tk['nama_posisi'], 34), 7.6, 'F1');
    $pdf->text($marginX + 190, $y + 4, $tk['jumlah_pekerja'] . ' orang', 7.6, 'F1');
    $pdf->text($marginX + 245, $y + 4, format_rupiah($tk['upah_per_jam']), 7.6, 'F1');
    $pdf->text($marginX + 320, $y + 4, rtrim(rtrim(number_format($tk['jam_kerja_per_hari'], 1, ',', '.'), '0'), ',') . ' jam', 7.6, 'F1');
    $pdf->text($marginX + 375, $y + 4, $tk['sistem_pembayaran'], 7.6, 'F1');
    $pdf->text($marginX + 422, $y + 4, format_rupiah($tk['total_biaya_harian']), 7.6, 'F1', 'R', 92);
    $y += 16;
}

$pdf->setFillRgb(243, 230, 211);
$pdf->setStrokeRgb(184, 138, 100);
$pdf->rect($marginX, $y, $contentW, 18, 'B');
$pdf->setFillRgb(80, 50, 30);
$pdf->text($marginX + 6, $y + 5, 'TOTAL BIAYA TENAGA KERJA LANGSUNG / HARI', 8, 'F2');
$pdf->text($marginX + 422, $y + 5, format_rupiah($p['total_biaya_tenaga_kerja']), 8, 'F2', 'R', 92);
$y += 28;

// 4. TABEL OVERHEAD PABRIK
$ensureSpace(75);
$pdf->setFillRgb(111, 69, 40);
$pdf->text($marginX, $y, 'C. BIAYA OVERHEAD PABRIK (ASUMSI ' . $p['hari_operasional_bulan'] . ' HARI OPERASIONAL/BULAN)', 9.2, 'F2');
$y += 14;

$pdf->setFillRgb(139, 94, 60);
$pdf->rect($marginX, $y, $contentW, 18, 'F');
$pdf->setFillRgb(255, 255, 255);
$pdf->text($marginX + 6, $y + 5, 'No', 7.8, 'F2');
$pdf->text($marginX + 26, $y + 5, 'Jenis Biaya Overhead', 7.8, 'F2');
$pdf->text($marginX + 275, $y + 5, 'Biaya / Bulan', 7.8, 'F2', 'R', 92);
$pdf->text($marginX + 382, $y + 5, 'Alokasi / Hari', 7.8, 'F2', 'R', 92);
$pdf->text($marginX + 486, $y + 5, 'Sumber', 7.2, 'F2');
$y += 18;

foreach ($ohList as $idx => $oh) {
    $ensureSpace(18);
    if ($idx % 2 === 1) {
        $pdf->setFillRgb(250, 243, 232);
        $pdf->rect($marginX, $y, $contentW, 16, 'F');
    }
    $pdf->setStrokeRgb(230, 214, 196);
    $pdf->rect($marginX, $y, $contentW, 16, 'S');
    $pdf->setFillRgb(60, 40, 28);
    $pdf->text($marginX + 6, $y + 4, (string)($idx + 1), 7.6, 'F1');
    $pdf->text($marginX + 26, $y + 4, $pdf->clipText($oh['nama_biaya'], 42), 7.6, 'F1');
    $pdf->text($marginX + 275, $y + 4, format_rupiah($oh['biaya_per_bulan']), 7.6, 'F1', 'R', 92);
    $pdf->text($marginX + 382, $y + 4, format_rupiah($oh['biaya_per_hari']), 7.6, 'F1', 'R', 92);
    $pdf->text($marginX + 486, $y + 4, $oh['sumber_data'] === 'wawancara' ? 'Wwcr' : 'Est', 7.2, 'F3');
    $y += 16;
}

$pdf->setFillRgb(243, 230, 211);
$pdf->setStrokeRgb(184, 138, 100);
$pdf->rect($marginX, $y, $contentW, 18, 'B');
$pdf->setFillRgb(80, 50, 30);
$pdf->text($marginX + 26, $y + 5, 'TOTAL BIAYA OVERHEAD (Dibulatkan ke Rupiah)', 8, 'F2');
$pdf->text($marginX + 275, $y + 5, format_rupiah($p['total_overhead_bulanan']), 8, 'F2', 'R', 92);
$pdf->text($marginX + 382, $y + 5, format_rupiah($p['total_biaya_overhead']), 8, 'F2', 'R', 92);
$y += 28;

// 5. REKAPITULASI TOTAL BIAYA PRODUKSI & HPP
$ensureSpace(140);
$pdf->setFillRgb(111, 69, 40);
$pdf->text($marginX, $y, 'D. REKAPITULASI PERHITUNGAN HPP & ANALISIS HARGA JUAL', 9.2, 'F2');
$y += 14;

$pdf->setFillRgb(255, 255, 255);
$pdf->setStrokeRgb(184, 138, 100);
$pdf->rect($marginX, $y, $contentW, 124, 'B');

$recap = array(
    array('Biaya Bahan Baku (' . format_rupiah($p['biaya_bahan_baku_per_unit']) . ' x ' . $p['jumlah_produksi'] . ' gelas)', format_rupiah($p['total_biaya_bahan_baku']), false),
    array('Biaya Tenaga Kerja Langsung', format_rupiah($p['total_biaya_tenaga_kerja']), false),
    array('Biaya Overhead Pabrik (' . format_rupiah($p['total_overhead_bulanan']) . ' / ' . $p['hari_operasional_bulan'] . ' hari)', format_rupiah($p['total_biaya_overhead']), false),
    array('TOTAL BIAYA PRODUKSI', format_rupiah($p['total_biaya_produksi']), true),
    array('Jumlah Produksi', number_format($p['jumlah_produksi'], 0, ',', '.') . ' gelas', false),
    array('HPP per Gelas (Total Biaya / Jumlah Produksi)', format_rupiah($p['hpp_per_unit'], 2), true),
    array('Harga Jual per Gelas', format_rupiah($p['harga_jual_per_unit']), false),
    array('Selisih Harga Jual - HPP (Margin ' . number_format($p['margin_persen'], 2, ',', '.') . '%)', format_rupiah($p['selisih_per_unit'], 2), true)
);

$ry = $y + 6;
foreach ($recap as $idx => $rr) {
    if ($rr[2]) {
        $pdf->setFillRgb(243, 230, 211);
        $pdf->rect($marginX + 1, $ry - 2, $contentW - 2, 15, 'F');
    }
    $pdf->setFillRgb(60, 40, 28);
    $pdf->text($marginX + 10, $ry + 1, $rr[0], 8, $rr[2] ? 'F2' : 'F1');
    $pdf->text($marginX + 360, $ry + 1, $rr[1], 8.2, $rr[2] ? 'F2' : 'F1', 'R', 152);
    $ry += 14.5;
}
$y += 135;

// Catatan Penting: Wawancara vs Estimasi + Non Double Counting
$ensureSpace(50);
$pdf->setFillRgb(250, 243, 232);
$pdf->setStrokeRgb(217, 185, 155);
$pdf->rect($marginX, $y, $contentW, 46, 'B');
$pdf->setFillRgb(111, 69, 40);
$pdf->text($marginX + 10, $y + 6, 'Catatan Sumber Data:', 7.8, 'F2');
$pdf->setFillRgb(80, 58, 42);
$pdf->text($marginX + 10, $y + 17, '1. [Wwcr] = Data hasil wawancara pemilik usaha (identitas usaha, jumlah pekerja booth, varian terlaris).', 7.3, 'F1');
$pdf->text($marginX + 10, $y + 27, '2. [Est] = Data estimasi sementara dan bukan data terverifikasi; dapat diperbarui sewaktu-waktu oleh pemilik.', 7.3, 'F1');
$pdf->text($marginX + 10, $y + 37, '3. Es batu & kemasan (gelas & sedotan) sudah termasuk dalam Bahan Baku sehingga tidak dihitung ulang di Overhead.', 7.3, 'F1');

// Footer
$pdf->setStrokeRgb(217, 185, 155);
$pdf->line($marginX, 808, $marginX + $contentW, 808, 0.5);
$pdf->setFillRgb(120, 92, 72);
$pdf->text($marginX, 814, 'Aplikasi Perhitungan HPP - ' . $id['nama_usaha'] . ' (' . $id['lokasi_usaha'] . ')', 7.5, 'F1');
$pdf->text($marginX, 814, 'Dokumen dihasilkan otomatis oleh sistem', 7.5, 'F3', 'R', $contentW);

$safeFilename = 'Laporan_HPP_Sticky_Milk_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $p['tanggal']) . '.pdf';
$pdf->output($safeFilename);
