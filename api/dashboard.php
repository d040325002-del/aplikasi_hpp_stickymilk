<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

$method = require_methods(array('GET'));
require_auth();
$pdo = get_db();

$produksiId = isset($_GET['produksi_id']) && is_numeric($_GET['produksi_id'])
    ? (int)$_GET['produksi_id']
    : null;
$periode = isset($_GET['periode']) ? normalize_periode($_GET['periode']) : 'harian';

$summary = build_hpp_summary($pdo, $produksiId, $periode);

// Statistik agregat produksi semua catatan
$agg = $pdo->query("
    SELECT
        COUNT(*) AS total_catatan,
        COALESCE(SUM(jumlah_produksi), 0) AS total_produksi_all,
        COALESCE(SUM(jumlah_penjualan), 0) AS total_penjualan_all,
        COALESCE(SUM(sisa_produksi), 0) AS total_sisa_all
    FROM `produksi`
")->fetch();

// 7 catatan produksi terakhir untuk grafik tren
$trendRows = $pdo->query("
    SELECT `id`, `tanggal`, `produk_varian`, `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`, `kondisi_cuaca`
    FROM `produksi`
    ORDER BY `tanggal` DESC, `id` DESC
    LIMIT 7
")->fetchAll();
$trendRows = array_reverse($trendRows);

send_json(array(
    'success' => true,
    'data' => array(
        'identitas' => $summary['identitas'],
        'periode' => $summary['periode'],
        'produksi_terpilih' => $summary['produksi_terpilih'],
        'produksi_list' => $summary['produksi_list'],
        'bahan_baku' => $summary['bahan_baku'],
        'bahan_baku_fallback' => $summary['bahan_baku_fallback'],
        'tenaga_kerja' => $summary['tenaga_kerja'],
        'overhead' => $summary['overhead'],
        'produk_master' => $summary['produk_master'],
        'produk_cards' => $summary['produk_cards'],
        'varian_list' => $summary['varian_list'],
        'uji_banding' => $summary['uji_banding'],
        'jumlah_data' => $summary['jumlah_data'],
        'perhitungan' => $summary['perhitungan'],
        'agregat' => array(
            'total_catatan' => (int)$agg['total_catatan'],
            'total_produksi_all' => (int)$agg['total_produksi_all'],
            'total_penjualan_all' => (int)$agg['total_penjualan_all'],
            'total_sisa_all' => (int)$agg['total_sisa_all']
        ),
        'trend' => $trendRows
    )
));
