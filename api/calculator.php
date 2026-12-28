<?php
/**
 * Engine Perhitungan HPP Terpusat Sticky Milk
 * Mendukung periode Harian / Mingguan / Bulanan, kartu HPP per produk/varian,
 * dan uji banding manual vs aplikasi.
 */

function hitung_biaya_bahan_per_gelas($jumlahPemakaian, $hargaBeli, $isiPerSatuanBeli) {
    $isi = (float)$isiPerSatuanBeli;
    if ($isi <= 0) {
        return 0.0;
    }
    $biaya = ((float)$jumlahPemakaian / $isi) * (float)$hargaBeli;
    return round($biaya, 2);
}

function hitung_biaya_tenaga_kerja_harian($jumlahPekerja, $upahPerJam, $jamKerjaPerHari) {
    return round((int)$jumlahPekerja * (float)$upahPerJam * (float)$jamKerjaPerHari, 2);
}

function normalize_periode($periode) {
    $p = strtolower(trim((string)$periode));
    if ($p === 'mingguan' || $p === 'bulanan' || $p === 'harian') {
        return $p;
    }
    return 'harian';
}

function get_periode_meta($periode, $hariOperasionalBulan) {
    $p = normalize_periode($periode);
    $hariBulan = max(1, (int)$hariOperasionalBulan);

    if ($p === 'mingguan') {
        $hari = min(6, $hariBulan);
        return array(
            'key' => 'mingguan',
            'label' => 'Mingguan',
            'deskripsi' => $hari . ' hari operasional',
            'hari' => $hari,
            'hari_bulan' => $hariBulan
        );
    }
    if ($p === 'bulanan') {
        return array(
            'key' => 'bulanan',
            'label' => 'Bulanan',
            'deskripsi' => $hariBulan . ' hari operasional',
            'hari' => $hariBulan,
            'hari_bulan' => $hariBulan
        );
    }
    return array(
        'key' => 'harian',
        'label' => 'Harian',
        'deskripsi' => '1 hari operasional',
        'hari' => 1,
        'hari_bulan' => $hariBulan
    );
}

/**
 * Mengalokasikan biaya overhead bulanan sesuai periode terpilih.
 */
function alokasi_overhead_periode($biayaBulanan, $periodeKey, $hariPeriode, $hariBulan) {
    $bulanan = (float)$biayaBulanan;
    $hb = max(1, (int)$hariBulan);
    if ($periodeKey === 'bulanan') {
        return round($bulanan, 0);
    }
    return round(($bulanan / $hb) * (int)$hariPeriode, 0);
}

/**
 * Mengambil bahan baku untuk suatu varian (beserta status apakah resep khusus atau acuan).
 */
function resolve_bahan_for_varian(array $allBahan, $namaProduk, $resepAcuan = null) {
    $custom = array();
    foreach ($allBahan as $b) {
        if (strcasecmp(trim($b['produk_varian']), trim($namaProduk)) === 0) {
            $custom[] = $b;
        }
    }
    if (count($custom) > 0) {
        return array(
            'items' => $custom,
            'is_custom' => true,
            'is_fallback' => false,
            'resep_sumber' => $namaProduk
        );
    }

    if ($resepAcuan !== null && trim((string)$resepAcuan) !== '') {
        $refItems = array();
        foreach ($allBahan as $b) {
            if (strcasecmp(trim($b['produk_varian']), trim($resepAcuan)) === 0) {
                $refItems[] = $b;
            }
        }
        if (count($refItems) > 0) {
            return array(
                'items' => $refItems,
                'is_custom' => false,
                'is_fallback' => true,
                'resep_sumber' => $resepAcuan
            );
        }
    }

    if (count($allBahan) > 0) {
        $firstVarian = $allBahan[0]['produk_varian'];
        $refItems = array();
        foreach ($allBahan as $b) {
            if (strcasecmp(trim($b['produk_varian']), trim($firstVarian)) === 0) {
                $refItems[] = $b;
            }
        }
        return array(
            'items' => $refItems,
            'is_custom' => false,
            'is_fallback' => true,
            'resep_sumber' => $firstVarian
        );
    }

    return array(
        'items' => array(),
        'is_custom' => false,
        'is_fallback' => false,
        'resep_sumber' => null
    );
}

/**
 * Membangun array kartu HPP per produk/varian dengan rincian BBB, BTKL, BOP lengkap
 * serta perhitungan sesuai periode yang dipilih (harian/mingguan/bulanan).
 */
function build_produk_cards(
    array $produkMaster,
    array $allBahan,
    array $tenagaKerjaList,
    array $overheadList,
    array $produksiList,
    array $periodeMeta,
    $defaultHargaJual
) {
    $hariPeriode = (int)$periodeMeta['hari'];
    $hariBulan = (int)$periodeMeta['hari_bulan'];
    $periodeKey = $periodeMeta['key'];

    // Hitung BTKL aktif per hari & periode
    $btklItems = array();
    $totalBtklHarian = 0.0;
    $totalPekerjaAktif = 0;
    foreach ($tenagaKerjaList as $tk) {
        if ((int)$tk['status_aktif'] !== 1) continue;
        $harian = hitung_biaya_tenaga_kerja_harian($tk['jumlah_pekerja'], $tk['upah_per_jam'], $tk['jam_kerja_per_hari']);
        $totalBtklHarian += $harian;
        $totalPekerjaAktif += (int)$tk['jumlah_pekerja'];
        $btklItems[] = array(
            'id' => (int)$tk['id'],
            'nama_posisi' => $tk['nama_posisi'],
            'jumlah_pekerja' => (int)$tk['jumlah_pekerja'],
            'upah_per_jam' => (float)$tk['upah_per_jam'],
            'jam_kerja_per_hari' => (float)$tk['jam_kerja_per_hari'],
            'jam_kerja_periode' => round((float)$tk['jam_kerja_per_hari'] * $hariPeriode, 2),
            'sistem_pembayaran' => $tk['sistem_pembayaran'],
            'biaya_harian' => $harian,
            'total_biaya_periode' => round($harian * $hariPeriode, 2),
            'sumber_data' => $tk['sumber_data']
        );
    }
    $totalBtklPeriode = round($totalBtklHarian * $hariPeriode, 2);

    // Hitung BOP per periode
    $totalBopBulanan = 0.0;
    $bopItems = array();
    foreach ($overheadList as $oh) {
        $bulanan = (float)$oh['biaya_per_bulan'];
        $totalBopBulanan += $bulanan;
        $alokasi = $periodeKey === 'bulanan'
            ? round($bulanan, 2)
            : round(($bulanan / $hariBulan) * $hariPeriode, 2);
        $bopItems[] = array(
            'id' => (int)$oh['id'],
            'nama_biaya' => $oh['nama_biaya'],
            'biaya_per_bulan' => $bulanan,
            'periode_asal' => 'Bulanan',
            'alokasi_periode' => $alokasi,
            'sumber_data' => $oh['sumber_data'],
            'catatan' => $oh['catatan']
        );
    }
    $totalBopPeriode = alokasi_overhead_periode($totalBopBulanan, $periodeKey, $hariPeriode, $hariBulan);

    // Indeks produksi terbaru per varian
    $latestProdByVarian = array();
    foreach ($produksiList as $pr) {
        $key = strtolower(trim($pr['produk_varian']));
        if (!isset($latestProdByVarian[$key])) {
            $latestProdByVarian[$key] = $pr;
        }
    }

    $cards = array();
    foreach ($produkMaster as $pm) {
        if (isset($pm['status_aktif']) && (int)$pm['status_aktif'] !== 1) continue;

        $nama = $pm['nama_produk'];
        $key = strtolower(trim($nama));
        $latestProd = isset($latestProdByVarian[$key]) ? $latestProdByVarian[$key] : null;

        $qtyHarian = $latestProd ? (int)$latestProd['jumlah_produksi'] : max(0, (int)$pm['target_produksi_harian']);
        $jualHarian = $latestProd ? (int)$latestProd['jumlah_penjualan'] : $qtyHarian;
        $hargaJual = $latestProd && (float)$latestProd['harga_jual_per_gelas'] > 0
            ? (float)$latestProd['harga_jual_per_gelas']
            : ((float)$pm['harga_jual'] > 0 ? (float)$pm['harga_jual'] : (float)$defaultHargaJual);
        $sumberProduksi = $latestProd ? 'Catatan Produksi (' . $latestProd['tanggal'] . ')' : 'Target Produksi Harian (Estimasi)';

        $qtyPeriode = $qtyHarian * $hariPeriode;
        $jualPeriode = $jualHarian * $hariPeriode;

        $resolved = resolve_bahan_for_varian($allBahan, $nama, $pm['resep_acuan']);
        $bbbItems = array();
        $bbbPerUnit = 0.0;
        foreach ($resolved['items'] as $b) {
            $unitCost = hitung_biaya_bahan_per_gelas($b['jumlah_pemakaian'], $b['harga_beli'], $b['isi_per_satuan_beli']);
            $bbbPerUnit += $unitCost;
            $bbbItems[] = array(
                'id' => (int)$b['id'],
                'nama_bahan' => $b['nama_bahan'],
                'jumlah_pemakaian' => (float)$b['jumlah_pemakaian'],
                'satuan_pakai' => $b['satuan_pakai'],
                'harga_beli' => (float)$b['harga_beli'],
                'satuan_beli' => $b['satuan_beli'],
                'isi_per_satuan_beli' => (float)$b['isi_per_satuan_beli'],
                'biaya_per_gelas' => $unitCost,
                'total_pemakaian_periode' => round((float)$b['jumlah_pemakaian'] * $qtyPeriode, 2),
                'total_biaya_periode' => round($unitCost * $qtyPeriode, 2),
                'sumber_data' => $b['sumber_data']
            );
        }
        $bbbPerUnit = round($bbbPerUnit, 2);
        $totalBbbPeriode = round($bbbPerUnit * $qtyPeriode, 2);

        $btklPerUnit = $qtyPeriode > 0 ? round($totalBtklPeriode / $qtyPeriode, 2) : 0.0;
        $bopPerUnit = $qtyPeriode > 0 ? round($totalBopPeriode / $qtyPeriode, 2) : 0.0;
        $bbbPerUnitCalc = $qtyPeriode > 0 ? round($totalBbbPeriode / $qtyPeriode, 2) : 0.0;

        $totalBiayaProduksi = round($totalBbbPeriode + $totalBtklPeriode + $totalBopPeriode, 2);
        // HPP per gelas wajib merupakan penjumlahan komponen biaya per gelas
        $hppPerUnit = $qtyPeriode > 0 ? round($bbbPerUnitCalc + $btklPerUnit + $bopPerUnit, 2) : 0.0;
        $labaKotorPerUnit = round($hargaJual - $hppPerUnit, 2);
        $marginPersen = $hargaJual > 0 ? round(($labaKotorPerUnit / $hargaJual) * 100, 2) : 0.0;
        $kontribusi = $hargaJual - $bbbPerUnitCalc;
        $bepUnit = $kontribusi > 0 ? (int)ceil(($totalBtklPeriode + $totalBopPeriode) / $kontribusi) : 0;

        $cards[] = array(
            'id' => (int)$pm['id'],
            'nama_produk' => $nama,
            'deskripsi' => $pm['deskripsi'],
            'sumber_data' => $pm['sumber_data'],
            'sumber_produksi' => $sumberProduksi,
            'has_produksi_record' => $latestProd !== null,
            'resep_khusus' => $resolved['is_custom'],
            'resep_acuan' => $resolved['is_fallback'] ? $resolved['resep_sumber'] : null,
            'target_produksi_harian' => (int)$pm['target_produksi_harian'],
            'jumlah_produksi_harian' => $qtyHarian,
            'jumlah_produksi' => $qtyPeriode,
            'jumlah_penjualan' => $jualPeriode,
            'sisa_produksi' => max(0, $qtyPeriode - $jualPeriode),
            'bbb_per_unit' => $bbbPerUnitCalc,
            'btkl_per_unit' => $btklPerUnit,
            'bop_per_unit' => $bopPerUnit,
            'total_bbb' => $totalBbbPeriode,
            'total_btkl' => $totalBtklPeriode,
            'total_bop_bulanan' => round($totalBopBulanan, 2),
            'total_bop' => $totalBopPeriode,
            'total_biaya_produksi' => $totalBiayaProduksi,
            'hpp_per_unit' => $hppPerUnit,
            'harga_jual' => $hargaJual,
            'laba_kotor_per_unit' => $labaKotorPerUnit,
            'margin_persen' => $marginPersen,
            'bep_unit' => $bepUnit,
            'rincian' => array(
                'bbb' => $bbbItems,
                'btkl' => $btklItems,
                'bop' => $bopItems
            )
        );
    }

    return $cards;
}

/**
 * Uji Banding: menghitung ulang secara manual langkah-demi-langkah langsung dari data mentah DB,
 * lalu membandingkannya dengan hasil kalkulator aplikasi.
 */
function build_uji_banding(array $appPerhitungan, array $bahanTerpakai, array $tenagaKerjaList, array $overheadList, array $periodeMeta) {
    $qty = (int)$appPerhitungan['jumlah_produksi'];
    $hariPeriode = (int)$periodeMeta['hari'];
    $hariBulan = (int)$periodeMeta['hari_bulan'];
    $periodeKey = $periodeMeta['key'];

    // Hitung manual BBB (jumlah setiap baris bahan * qty)
    $manualBbbUnit = 0.0;
    $langkahBbb = array();
    foreach ($bahanTerpakai as $b) {
        $isi = (float)$b['isi_per_satuan_beli'];
        $baris = $isi > 0 ? round(((float)$b['jumlah_pemakaian'] / $isi) * (float)$b['harga_beli'], 2) : 0.0;
        $manualBbbUnit += $baris;
        $langkahBbb[] = $b['nama_bahan'] . ': (' . rtrim(rtrim(number_format((float)$b['jumlah_pemakaian'], 2, ',', '.'), '0'), ',') . ' / ' . rtrim(rtrim(number_format($isi, 2, ',', '.'), '0'), ',') . ') x Rp' . number_format((float)$b['harga_beli'], 0, ',', '.') . ' = Rp' . number_format($baris, 0, ',', '.');
    }
    $manualBbbTotal = round($manualBbbUnit * $qty, 2);

    // Hitung manual BTKL
    $manualBtklHarian = 0.0;
    $langkahBtkl = array();
    foreach ($tenagaKerjaList as $tk) {
        if ((int)$tk['status_aktif'] !== 1) continue;
        $rowTotal = (int)$tk['jumlah_pekerja'] * (float)$tk['upah_per_jam'] * (float)$tk['jam_kerja_per_hari'];
        $manualBtklHarian += $rowTotal;
        $langkahBtkl[] = $tk['jumlah_pekerja'] . ' org x Rp' . number_format((float)$tk['upah_per_jam'], 0, ',', '.') . ' x ' . rtrim(rtrim(number_format((float)$tk['jam_kerja_per_hari'], 1, ',', '.'), '0'), ',') . ' jam x ' . $hariPeriode . ' hari = Rp' . number_format($rowTotal * $hariPeriode, 0, ',', '.');
    }
    $manualBtklTotal = round($manualBtklHarian * $hariPeriode, 2);

    // Hitung manual BOP
    $manualBopBulan = 0.0;
    foreach ($overheadList as $oh) {
        $manualBopBulan += (float)$oh['biaya_per_bulan'];
    }
    $manualBopTotal = $periodeKey === 'bulanan'
        ? round($manualBopBulan, 0)
        : round(($manualBopBulan / max(1, $hariBulan)) * $hariPeriode, 0);

    // Hitung manual per gelas (wajib dihitung per komponen terlebih dahulu)
    $manualBbbPerGelas = $qty > 0 ? round($manualBbbTotal / $qty, 2) : 0.0;
    $manualBtklPerGelas = $qty > 0 ? round($manualBtklTotal / $qty, 2) : 0.0;
    $manualBopPerGelas = $qty > 0 ? round($manualBopTotal / $qty, 2) : 0.0;

    // Hitung manual Total & HPP per Unit (penjumlahan biaya per gelas)
    $manualTotal = round($manualBbbTotal + $manualBtklTotal + $manualBopTotal, 2);
    $manualHpp = $qty > 0 ? round($manualBbbPerGelas + $manualBtklPerGelas + $manualBopPerGelas, 2) : 0.0;

    $rows = array(
        array('komponen' => 'Total Biaya Bahan Baku (BBB)', 'manual' => $manualBbbTotal, 'aplikasi' => (float)$appPerhitungan['total_biaya_bahan_baku']),
        array('komponen' => 'Total Biaya Tenaga Kerja Langsung (BTKL)', 'manual' => $manualBtklTotal, 'aplikasi' => (float)$appPerhitungan['total_biaya_tenaga_kerja']),
        array('komponen' => 'Total Biaya Overhead Pabrik (BOP)', 'manual' => $manualBopTotal, 'aplikasi' => (float)$appPerhitungan['total_biaya_overhead']),
        array('komponen' => 'Total Biaya Produksi', 'manual' => $manualTotal, 'aplikasi' => (float)$appPerhitungan['total_biaya_produksi']),
        array('komponen' => 'BBB per Gelas (Total BBB ÷ Jumlah Produksi)', 'manual' => $manualBbbPerGelas, 'aplikasi' => (float)$appPerhitungan['bbb_per_unit']),
        array('komponen' => 'BTKL per Gelas (Total BTKL ÷ Jumlah Produksi)', 'manual' => $manualBtklPerGelas, 'aplikasi' => (float)$appPerhitungan['btkl_per_unit']),
        array('komponen' => 'BOP per Gelas (Total BOP ÷ Jumlah Produksi)', 'manual' => $manualBopPerGelas, 'aplikasi' => (float)$appPerhitungan['bop_per_unit']),
        array('komponen' => 'HPP per Gelas (BBB + BTKL + BOP per Gelas)', 'manual' => $manualHpp, 'aplikasi' => (float)$appPerhitungan['hpp_per_unit'])
    );

    $allMatch = true;
    foreach ($rows as &$r) {
        $r['selisih'] = round($r['aplikasi'] - $r['manual'], 2);
        $r['sesuai'] = abs($r['selisih']) < 0.01;
        if (!$r['sesuai']) $allMatch = false;
    }
    unset($r);

    return array(
        'semua_sesuai' => $allMatch,
        'periode' => $periodeMeta['label'],
        'jumlah_produksi' => $qty,
        'rows' => $rows,
        'langkah' => array(
            'bbb' => $langkahBbb,
            'bbb_formula' => 'Rp' . number_format($manualBbbUnit, 0, ',', '.') . ' x ' . number_format($qty, 0, ',', '.') . ' cup = Rp' . number_format($manualBbbTotal, 0, ',', '.') . ' (per gelas: Rp' . number_format($manualBbbPerGelas, 2, ',', '.') . ')',
            'btkl' => $langkahBtkl,
            'btkl_unit_formula' => $qty > 0 ? 'Rp' . number_format($manualBtklTotal, 0, ',', '.') . ' / ' . number_format($qty, 0, ',', '.') . ' cup = Rp' . number_format($manualBtklPerGelas, 2, ',', '.') . ' / gelas' : 'Jumlah produksi = 0',
            'bop_formula' => $periodeKey === 'bulanan'
                ? 'Total bulanan = Rp' . number_format($manualBopTotal, 0, ',', '.') . ' (per gelas: Rp' . number_format($manualBopPerGelas, 2, ',', '.') . ')'
                : 'Rp' . number_format($manualBopBulan, 0, ',', '.') . ' / ' . $hariBulan . ' hari x ' . $hariPeriode . ' hari = Rp' . number_format($manualBopTotal, 0, ',', '.') . ' (per gelas: Rp' . number_format($manualBopPerGelas, 2, ',', '.') . ')',
            'total_formula' => 'Rp' . number_format($manualBbbTotal, 0, ',', '.') . ' + Rp' . number_format($manualBtklTotal, 0, ',', '.') . ' + Rp' . number_format($manualBopTotal, 0, ',', '.') . ' = Rp' . number_format($manualTotal, 0, ',', '.'),
            'hpp_formula' => $qty > 0
                ? 'Rp' . number_format($manualBbbPerGelas, 2, ',', '.') . ' + Rp' . number_format($manualBtklPerGelas, 2, ',', '.') . ' + Rp' . number_format($manualBopPerGelas, 2, ',', '.') . ' = Rp' . number_format($manualHpp, 2, ',', '.') . ' / gelas'
                : 'Jumlah produksi = 0'
        )
    );
}

/**
 * Mengambil seluruh data master & menghitung ringkasan HPP untuk suatu record produksi & periode.
 */
function build_hpp_summary(PDO $pdo, $produksiId = null, $periode = 'harian') {
    // 1. Identitas usaha
    $identitas = $pdo->query("SELECT * FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
    if (!$identitas) {
        $identitas = array(
            'id' => 0,
            'nama_usaha' => '',
            'nama_pemilik' => '',
            'tanggal_berdiri' => '',
            'lokasi_usaha' => '',
            'jumlah_pekerja_booth' => 0,
            'hari_operasional_bulan' => 26,
            'harga_jual_default' => 10000,
            'sumber_data' => 'wawancara',
            'catatan' => ''
        );
    }

    $hariOperasional = max(1, (int)$identitas['hari_operasional_bulan']);
    $hargaJualDefault = (float)$identitas['harga_jual_default'];
    $periodeMeta = get_periode_meta($periode, $hariOperasional);
    $hariPeriode = (int)$periodeMeta['hari'];

    // 2. Semua data produksi (terbaru di atas)
    $produksiList = $pdo->query("SELECT * FROM `produksi` ORDER BY `tanggal` DESC, `id` DESC")->fetchAll();
    $selectedProduksi = null;

    if ($produksiId !== null && (int)$produksiId > 0) {
        foreach ($produksiList as $p) {
            if ((int)$p['id'] === (int)$produksiId) {
                $selectedProduksi = $p;
                break;
            }
        }
    }
    if ($selectedProduksi === null && count($produksiList) > 0) {
        $selectedProduksi = $produksiList[0];
    }

    $produkVarian = $selectedProduksi ? $selectedProduksi['produk_varian'] : 'Sticky Milk Cokelat';
    $jumlahProduksiHarian = $selectedProduksi ? (int)$selectedProduksi['jumlah_produksi'] : 0;
    $jumlahPenjualanHarian = $selectedProduksi ? (int)$selectedProduksi['jumlah_penjualan'] : 0;
    $jumlahProduksi = $jumlahProduksiHarian * $hariPeriode;
    $jumlahPenjualan = $jumlahPenjualanHarian * $hariPeriode;
    $sisaProduksi = max(0, $jumlahProduksi - $jumlahPenjualan);
    $hargaJual = $selectedProduksi && (float)$selectedProduksi['harga_jual_per_gelas'] > 0
        ? (float)$selectedProduksi['harga_jual_per_gelas']
        : $hargaJualDefault;
    $tanggalProduksi = $selectedProduksi ? $selectedProduksi['tanggal'] : date('Y-m-d');
    $kondisiCuaca = $selectedProduksi ? $selectedProduksi['kondisi_cuaca'] : 'Cerah';

    // 3. Bahan baku (filter berdasarkan varian produksi jika ada, kalau tidak ada pakai resep acuan)
    $allBahan = $pdo->query("SELECT * FROM `bahan_baku` ORDER BY `produk_varian` ASC, `id` ASC")->fetchAll();
    $resolvedBahan = resolve_bahan_for_varian($allBahan, $produkVarian, 'Sticky Milk Cokelat');
    $bahanTerpakai = $resolvedBahan['items'];
    $isFallbackBahan = $resolvedBahan['is_fallback'];

    $biayaBahanPerUnit = 0.0;
    foreach ($bahanTerpakai as &$b) {
        $b['jumlah_pemakaian'] = (float)$b['jumlah_pemakaian'];
        $b['harga_beli'] = (float)$b['harga_beli'];
        $b['isi_per_satuan_beli'] = (float)$b['isi_per_satuan_beli'];
        $b['biaya_per_gelas'] = hitung_biaya_bahan_per_gelas(
            $b['jumlah_pemakaian'],
            $b['harga_beli'],
            $b['isi_per_satuan_beli']
        );
        $b['total_biaya_batch'] = round($b['biaya_per_gelas'] * $jumlahProduksi, 2);
        $biayaBahanPerUnit += $b['biaya_per_gelas'];
    }
    unset($b);
    $biayaBahanPerUnit = round($biayaBahanPerUnit, 2);
    $totalBiayaBahanBaku = round($biayaBahanPerUnit * $jumlahProduksi, 2);

    // 4. Tenaga kerja langsung (yang aktif)
    $tenagaKerjaList = $pdo->query("SELECT * FROM `tenaga_kerja` ORDER BY `status_aktif` DESC, `id` ASC")->fetchAll();
    $totalTenagaKerjaHarian = 0.0;
    $totalPekerjaAktif = 0;
    $countTkAktif = 0;
    foreach ($tenagaKerjaList as &$tk) {
        $tk['jumlah_pekerja'] = (int)$tk['jumlah_pekerja'];
        $tk['upah_per_jam'] = (float)$tk['upah_per_jam'];
        $tk['jam_kerja_per_hari'] = (float)$tk['jam_kerja_per_hari'];
        $tk['status_aktif'] = (int)$tk['status_aktif'];
        $tk['total_biaya_harian'] = hitung_biaya_tenaga_kerja_harian(
            $tk['jumlah_pekerja'],
            $tk['upah_per_jam'],
            $tk['jam_kerja_per_hari']
        );
        $tk['total_biaya_periode'] = round($tk['total_biaya_harian'] * $hariPeriode, 2);
        if ($tk['status_aktif'] === 1) {
            $totalTenagaKerjaHarian += $tk['total_biaya_harian'];
            $totalPekerjaAktif += $tk['jumlah_pekerja'];
            $countTkAktif++;
        }
    }
    unset($tk);
    $totalTenagaKerja = round($totalTenagaKerjaHarian * $hariPeriode, 2);

    // 5. Overhead pabrik bulanan -> dikonversi sesuai periode terpilih
    $overheadList = $pdo->query("SELECT * FROM `overhead_pabrik` ORDER BY `id` ASC")->fetchAll();
    $totalOverheadBulanan = 0.0;
    foreach ($overheadList as &$oh) {
        $oh['biaya_per_bulan'] = (float)$oh['biaya_per_bulan'];
        $oh['biaya_per_hari'] = round($oh['biaya_per_bulan'] / $hariOperasional, 2);
        $oh['biaya_periode'] = $periodeMeta['key'] === 'bulanan'
            ? round($oh['biaya_per_bulan'], 2)
            : round(($oh['biaya_per_bulan'] / $hariOperasional) * $hariPeriode, 2);
        $totalOverheadBulanan += $oh['biaya_per_bulan'];
    }
    unset($oh);
    $totalOverheadBulanan = round($totalOverheadBulanan, 2);
    $totalOverheadHarianRaw = $totalOverheadBulanan / $hariOperasional;
    $totalOverheadPeriode = alokasi_overhead_periode($totalOverheadBulanan, $periodeMeta['key'], $hariPeriode, $hariOperasional);

    // 6. Total Biaya Produksi & Komponen per Gelas
    $totalBiayaProduksi = round($totalBiayaBahanBaku + $totalTenagaKerja + $totalOverheadPeriode, 2);

    $bbbPerGelas = $jumlahProduksi > 0 ? round($totalBiayaBahanBaku / $jumlahProduksi, 2) : 0.0;
    $btklPerGelas = $jumlahProduksi > 0 ? round($totalTenagaKerja / $jumlahProduksi, 2) : 0.0;
    $bopPerGelas = $jumlahProduksi > 0 ? round($totalOverheadPeriode / $jumlahProduksi, 2) : 0.0;

    // 7. HPP per Gelas = BBB per gelas + BTKL per gelas + BOP per gelas
    $hppPerUnit = $jumlahProduksi > 0 ? round($bbbPerGelas + $btklPerGelas + $bopPerGelas, 2) : 0.0;
    $selisihPerUnit = round($hargaJual - $hppPerUnit, 2);
    $marginPersen = $hargaJual > 0 ? round(($selisihPerUnit / $hargaJual) * 100, 2) : 0.0;
    $markupPersen = $hppPerUnit > 0 ? round(($selisihPerUnit / $hppPerUnit) * 100, 2) : 0.0;

    // 8. Analitik penjualan & titik impas (BEP)
    $biayaTetapPeriode = $totalTenagaKerja + $totalOverheadPeriode;
    $kontribusiMargin = $hargaJual - $biayaBahanPerUnit;
    $bepUnit = $kontribusiMargin > 0 ? (int)ceil($biayaTetapPeriode / $kontribusiMargin) : 0;
    $pendapatanPenjualan = round($jumlahPenjualan * $hargaJual, 2);
    $hppTerjual = round($jumlahPenjualan * $hppPerUnit, 2);
    $labaKotorPenjualan = round($pendapatanPenjualan - $hppTerjual, 2);
    $potensiPendapatanPenuh = round($jumlahProduksi * $hargaJual, 2);
    $potensiLabaPenuh = round($potensiPendapatanPenuh - $totalBiayaProduksi, 2);

    // 9. Proporsi komponen biaya (%)
    $persenBahan = $totalBiayaProduksi > 0 ? round(($totalBiayaBahanBaku / $totalBiayaProduksi) * 100, 1) : 0;
    $persenTk = $totalBiayaProduksi > 0 ? round(($totalTenagaKerja / $totalBiayaProduksi) * 100, 1) : 0;
    $persenOverhead = $totalBiayaProduksi > 0 ? round(($totalOverheadPeriode / $totalBiayaProduksi) * 100, 1) : 0;

    // 10. Produk master & kartu HPP per produk/varian
    $produkMaster = $pdo->query("SELECT * FROM `produk_varian` ORDER BY `status_aktif` DESC, `id` ASC")->fetchAll();
    $produkCards = build_produk_cards(
        $produkMaster,
        $allBahan,
        $tenagaKerjaList,
        $overheadList,
        $produksiList,
        $periodeMeta,
        $hargaJualDefault
    );

    // Daftar varian unik (master + bahan baku + produksi)
    $varianSet = array();
    foreach ($produkMaster as $pm) {
        $v = trim($pm['nama_produk']);
        if ($v !== '') $varianSet[$v] = true;
    }
    foreach ($allBahan as $b) {
        $v = trim($b['produk_varian']);
        if ($v !== '') $varianSet[$v] = true;
    }
    foreach ($produksiList as $p) {
        $v = trim($p['produk_varian']);
        if ($v !== '') $varianSet[$v] = true;
    }
    if (empty($varianSet)) {
        $varianSet['Sticky Milk Cokelat'] = true;
    }

    $perhitungan = array(
        'periode_key' => $periodeMeta['key'],
        'periode_label' => $periodeMeta['label'],
        'periode_deskripsi' => $periodeMeta['deskripsi'],
        'hari_periode' => $hariPeriode,
        'tanggal' => $tanggalProduksi,
        'produk_varian' => $produkVarian,
        'kondisi_cuaca' => $kondisiCuaca,
        'hari_operasional_bulan' => $hariOperasional,
        'jumlah_pekerja_aktif' => $totalPekerjaAktif,
        'jumlah_produksi_harian' => $jumlahProduksiHarian,
        'jumlah_produksi' => $jumlahProduksi,
        'jumlah_penjualan_harian' => $jumlahPenjualanHarian,
        'jumlah_penjualan' => $jumlahPenjualan,
        'sisa_produksi' => $sisaProduksi,
        'biaya_bahan_baku_per_unit' => $biayaBahanPerUnit,
        'bbb_per_unit' => $bbbPerGelas,
        'btkl_per_unit' => $btklPerGelas,
        'bop_per_unit' => $bopPerGelas,
        'total_biaya_bahan_baku' => $totalBiayaBahanBaku,
        'total_biaya_tenaga_kerja_harian' => round($totalTenagaKerjaHarian, 2),
        'total_biaya_tenaga_kerja' => $totalTenagaKerja,
        'total_overhead_bulanan' => $totalOverheadBulanan,
        'total_overhead_harian_raw' => round($totalOverheadHarianRaw, 2),
        'total_biaya_overhead' => $totalOverheadPeriode,
        'total_biaya_produksi' => $totalBiayaProduksi,
        'hpp_per_unit' => $hppPerUnit,
        'harga_jual_per_unit' => $hargaJual,
        'selisih_per_unit' => $selisihPerUnit,
        'margin_persen' => $marginPersen,
        'markup_persen' => $markupPersen,
        'biaya_tetap_harian' => $biayaTetapPeriode,
        'kontribusi_margin_per_unit' => round($kontribusiMargin, 2),
        'bep_unit' => $bepUnit,
        'pendapatan_penjualan' => $pendapatanPenjualan,
        'hpp_terjual' => $hppTerjual,
        'laba_kotor_penjualan' => $labaKotorPenjualan,
        'potensi_pendapatan_penuh' => $potensiPendapatanPenuh,
        'potensi_laba_penuh' => $potensiLabaPenuh,
        'persen_bahan_baku' => $persenBahan,
        'persen_tenaga_kerja' => $persenTk,
        'persen_overhead' => $persenOverhead
    );

    // 12. Uji Banding manual vs aplikasi
    $ujiBanding = build_uji_banding($perhitungan, $bahanTerpakai, $tenagaKerjaList, $overheadList, $periodeMeta);

    $identitas['jumlah_pekerja_booth'] = (int)$identitas['jumlah_pekerja_booth'];
    $identitas['hari_operasional_bulan'] = $hariOperasional;
    $identitas['harga_jual_default'] = $hargaJualDefault;

    return array(
        'identitas' => $identitas,
        'periode' => $periodeMeta,
        'produksi_terpilih' => $selectedProduksi ? array(
            'id' => (int)$selectedProduksi['id'],
            'tanggal' => $selectedProduksi['tanggal'],
            'produk_varian' => $selectedProduksi['produk_varian'],
            'jumlah_produksi' => (int)$selectedProduksi['jumlah_produksi'],
            'jumlah_penjualan' => (int)$selectedProduksi['jumlah_penjualan'],
            'sisa_produksi' => (int)$selectedProduksi['sisa_produksi'],
            'kondisi_cuaca' => $selectedProduksi['kondisi_cuaca'],
            'harga_jual_per_gelas' => (float)$selectedProduksi['harga_jual_per_gelas'],
            'sumber_data' => $selectedProduksi['sumber_data'],
            'catatan' => $selectedProduksi['catatan']
        ) : null,
        'produksi_list' => $produksiList,
        'bahan_baku' => $bahanTerpakai,
        'bahan_baku_fallback' => $isFallbackBahan,
        'tenaga_kerja' => $tenagaKerjaList,
        'overhead' => $overheadList,
        'produk_master' => $produkMaster,
        'produk_cards' => $produkCards,
        'varian_list' => array_keys($varianSet),
        'uji_banding' => $ujiBanding,
        'jumlah_data' => array(
            'bahan_baku' => count($allBahan),
            'tenaga_kerja' => count($tenagaKerjaList),
            'tenaga_kerja_aktif' => $countTkAktif,
            'overhead' => count($overheadList),
            'produksi' => count($produksiList),
            'produk_varian' => count($produkMaster)
        ),
        'perhitungan' => $perhitungan
    );
}
