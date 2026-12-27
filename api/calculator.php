<?php
/**
 * Engine Perhitungan HPP Terpusat Sticky Milk
 * Seluruh menu (Dashboard, Total Biaya, HPP per Unit, Laporan, dan PDF)
 * menggunakan fungsi ini agar hasil 100% konsisten.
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

/**
 * Mengambil seluruh data master & menghitung ringkasan HPP untuk suatu record produksi.
 */
function build_hpp_summary(PDO $pdo, $produksiId = null) {
    // 1. Identitas usaha
    $identitas = $pdo->query("SELECT * FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
    if (!$identitas) {
        $identitas = array(
            'id' => 0,
            'nama_usaha' => 'Sticky Milk',
            'nama_pemilik' => 'Norhamidah',
            'tanggal_berdiri' => '2026-07-08',
            'lokasi_usaha' => 'Pantai Hambawang Barat',
            'jumlah_pekerja_booth' => 2,
            'hari_operasional_bulan' => 26,
            'harga_jual_default' => 10000,
            'sumber_data' => 'wawancara',
            'catatan' => ''
        );
    }

    $hariOperasional = max(1, (int)$identitas['hari_operasional_bulan']);
    $hargaJualDefault = (float)$identitas['harga_jual_default'];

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
    $jumlahProduksi = $selectedProduksi ? (int)$selectedProduksi['jumlah_produksi'] : 0;
    $jumlahPenjualan = $selectedProduksi ? (int)$selectedProduksi['jumlah_penjualan'] : 0;
    $sisaProduksi = max(0, $jumlahProduksi - $jumlahPenjualan);
    $hargaJual = $selectedProduksi && (float)$selectedProduksi['harga_jual_per_gelas'] > 0
        ? (float)$selectedProduksi['harga_jual_per_gelas']
        : $hargaJualDefault;
    $tanggalProduksi = $selectedProduksi ? $selectedProduksi['tanggal'] : date('Y-m-d');
    $kondisiCuaca = $selectedProduksi ? $selectedProduksi['kondisi_cuaca'] : 'Cerah';

    // 3. Bahan baku (filter berdasarkan varian produksi jika ada, kalau tidak ada pakai semua)
    $allBahan = $pdo->query("SELECT * FROM `bahan_baku` ORDER BY `produk_varian` ASC, `id` ASC")->fetchAll();
    $bahanTerpakai = array();
    foreach ($allBahan as $b) {
        if (strcasecmp(trim($b['produk_varian']), trim($produkVarian)) === 0) {
            $bahanTerpakai[] = $b;
        }
    }
    $isFallbackBahan = false;
    if (count($bahanTerpakai) === 0 && count($allBahan) > 0) {
        $bahanTerpakai = $allBahan;
        $isFallbackBahan = true;
    }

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
    $totalTenagaKerja = 0.0;
    $totalPekerjaAktif = 0;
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
        if ($tk['status_aktif'] === 1) {
            $totalTenagaKerja += $tk['total_biaya_harian'];
            $totalPekerjaAktif += $tk['jumlah_pekerja'];
        }
    }
    unset($tk);
    $totalTenagaKerja = round($totalTenagaKerja, 2);

    // 5. Overhead pabrik bulanan -> dibulatkan ke Rupiah terdekat per hari sesuai spesifikasi
    $overheadList = $pdo->query("SELECT * FROM `overhead_pabrik` ORDER BY `id` ASC")->fetchAll();
    $totalOverheadBulanan = 0.0;
    foreach ($overheadList as &$oh) {
        $oh['biaya_per_bulan'] = (float)$oh['biaya_per_bulan'];
        $oh['biaya_per_hari'] = round($oh['biaya_per_bulan'] / $hariOperasional, 2);
        $totalOverheadBulanan += $oh['biaya_per_bulan'];
    }
    unset($oh);
    $totalOverheadBulanan = round($totalOverheadBulanan, 2);
    $totalOverheadHarianRaw = $totalOverheadBulanan / $hariOperasional;
    $totalOverheadHarian = round($totalOverheadHarianRaw, 0); // Rp2.160.000 / 26 = Rp83.077

    // 6. Total Biaya Produksi
    $totalBiayaProduksi = round($totalBiayaBahanBaku + $totalTenagaKerja + $totalOverheadHarian, 2);

    // 7. HPP per Unit & perbandingan Harga Jual
    $hppPerUnit = $jumlahProduksi > 0 ? round($totalBiayaProduksi / $jumlahProduksi, 2) : 0.0;
    $selisihPerUnit = round($hargaJual - $hppPerUnit, 2);
    $marginPersen = $hargaJual > 0 ? round(($selisihPerUnit / $hargaJual) * 100, 2) : 0.0;
    $markupPersen = $hppPerUnit > 0 ? round(($selisihPerUnit / $hppPerUnit) * 100, 2) : 0.0;

    // 8. Analitik penjualan & titik impas (BEP)
    $biayaTetapHarian = $totalTenagaKerja + $totalOverheadHarian;
    $kontribusiMargin = $hargaJual - $biayaBahanPerUnit;
    $bepUnit = $kontribusiMargin > 0 ? (int)ceil($biayaTetapHarian / $kontribusiMargin) : 0;
    $pendapatanPenjualan = round($jumlahPenjualan * $hargaJual, 2);
    $hppTerjual = round($jumlahPenjualan * $hppPerUnit, 2);
    $labaKotorPenjualan = round($pendapatanPenjualan - $hppTerjual, 2);
    $potensiPendapatanPenuh = round($jumlahProduksi * $hargaJual, 2);
    $potensiLabaPenuh = round($potensiPendapatanPenuh - $totalBiayaProduksi, 2);

    // 9. Proporsi komponen biaya (%)
    $persenBahan = $totalBiayaProduksi > 0 ? round(($totalBiayaBahanBaku / $totalBiayaProduksi) * 100, 1) : 0;
    $persenTk = $totalBiayaProduksi > 0 ? round(($totalTenagaKerja / $totalBiayaProduksi) * 100, 1) : 0;
    $persenOverhead = $totalBiayaProduksi > 0 ? round(($totalOverheadHarian / $totalBiayaProduksi) * 100, 1) : 0;

    // 10. Daftar varian unik
    $varianSet = array();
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

    // 11. Hitung ringkasan data sumber (wawancara vs estimasi)
    $identitas['jumlah_pekerja_booth'] = (int)$identitas['jumlah_pekerja_booth'];
    $identitas['hari_operasional_bulan'] = $hariOperasional;
    $identitas['harga_jual_default'] = $hargaJualDefault;

    return array(
        'identitas' => $identitas,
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
        'varian_list' => array_keys($varianSet),
        'perhitungan' => array(
            'tanggal' => $tanggalProduksi,
            'produk_varian' => $produkVarian,
            'kondisi_cuaca' => $kondisiCuaca,
            'hari_operasional_bulan' => $hariOperasional,
            'jumlah_pekerja_aktif' => $totalPekerjaAktif,
            'jumlah_produksi' => $jumlahProduksi,
            'jumlah_penjualan' => $jumlahPenjualan,
            'sisa_produksi' => $sisaProduksi,
            'biaya_bahan_baku_per_unit' => $biayaBahanPerUnit,
            'total_biaya_bahan_baku' => $totalBiayaBahanBaku,
            'total_biaya_tenaga_kerja' => $totalTenagaKerja,
            'total_overhead_bulanan' => $totalOverheadBulanan,
            'total_overhead_harian_raw' => round($totalOverheadHarianRaw, 2),
            'total_biaya_overhead' => $totalOverheadHarian,
            'total_biaya_produksi' => $totalBiayaProduksi,
            'hpp_per_unit' => $hppPerUnit,
            'harga_jual_per_unit' => $hargaJual,
            'selisih_per_unit' => $selisihPerUnit,
            'margin_persen' => $marginPersen,
            'markup_persen' => $markupPersen,
            'biaya_tetap_harian' => $biayaTetapHarian,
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
        )
    );
}
