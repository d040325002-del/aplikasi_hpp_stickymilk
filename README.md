# Aplikasi Web Perhitungan HPP — Sticky Milk

Aplikasi berbasis web untuk mencatat biaya produksi, menghitung total biaya produksi, menentukan Harga Pokok Produksi (HPP) per gelas, membandingkan HPP dengan harga jual, serta mencetak dan mengunduh laporan HPP secara otomatis dalam format PDF untuk usaha minuman **Sticky Milk**.

## Fitur Utama

1. **Dashboard Ringkasan**: Menampilkan total biaya produksi, jumlah produksi, HPP per gelas, jumlah penjualan, grafik proporsi biaya, perbandingan produksi vs penjualan, laba kotor, dan BEP harian.
2. **Identitas Usaha**: Menampilkan dan mengedit profil usaha, hari operasional bulanan, dan harga jual default.
3. **Biaya Bahan Baku (CRUD)**: Menghitung biaya pemakaian per gelas secara otomatis berdasarkan jumlah pemakaian, konversi satuan, dan harga beli.
4. **Biaya Tenaga Kerja Langsung (CRUD)**: Menghitung total biaya tenaga kerja harian secara otomatis (`jumlah pekerja × upah per jam × jam kerja`).
5. **Biaya Overhead Pabrik (CRUD)**: Menghitung total bulanan dan alokasi harian berdasarkan hari operasional (default 26 hari), dilengkapi pencegahan hitung ganda untuk es batu & kemasan.
6. **Jumlah Produksi & Penjualan (CRUD)**: Menghitung sisa produksi otomatis (`produksi − penjualan`), mencatat varian minuman, tanggal, kondisi cuaca, dan harga jual.
7. **Perhitungan Total Biaya Produksi**: Menggabungkan bahan baku, tenaga kerja langsung, dan overhead pabrik secara otomatis.
8. **Perhitungan HPP per Unit**: Menampilkan HPP per gelas, editor harga jual, selisih/margin, analisis laba, BEP, dan simulasi interaktif.
9. **Laporan Hasil Perhitungan HPP**: Memuat seluruh rincian laporan, arsip riwayat (`laporan_hpp`), **Cetak Laporan** (`@media print`), serta **Unduh PDF** murni offline (`api/laporan_pdf.php`).
10. **Login, Autentikasi & Manajemen Akun**: Dilengkapi halaman login modern, kotak **AKUN DEMO** dengan tombol salin username/password, PHP Session aman (`password_hash` / `password_verify`), proteksi seluruh endpoint API & PDF, serta menu **Manajemen Akun** khusus **Admin** dengan dua hak akses (**Admin** & **Pengguna**).

## Akun Demo Default

- **Username:** `admin`
- **Password:** `StickyMilk123!`
- **Hak Akses:** Admin (akses penuh termasuk Manajemen Akun)

## Cara Menjalankan (Windows)

### Cara 1: Paling Mudah (Otomatis)
Klik dua kali file **`jalankan_aplikasi.bat`**. Skrip akan memeriksa MySQL (menyalakan MySQL Laragon/XAMPP jika belum aktif), menjalankan server PHP di `http://localhost:8080`, dan membuka aplikasi di browser.

Database `stickymilk_hpp` beserta tabel dan **data awal Sticky Milk** akan dibuat secara otomatis saat aplikasi pertama kali terhubung ke MySQL.

### Cara 2: Melalui Laragon atau XAMPP
1. Salin atau hubungkan folder `aplikasi_hpp_stickymilk` ke:
   - Laragon: `C:\laragon\www\aplikasi_hpp_stickymilk`
   - XAMPP: `C:\xampp\htdocs\aplikasi_hpp_stickymilk`
2. Nyalakan **Apache** dan **MySQL/MariaDB**.
3. (Opsional) Import file [`database/stickymilk_hpp.sql`](database/stickymilk_hpp.sql) melalui phpMyAdmin — atau biarkan aplikasi membuatnya otomatis.
4. Buka browser dan akses `http://localhost/aplikasi_hpp_stickymilk`.

## Konfigurasi Database

Pengaturan default berada di `api/config.php`:
- Host: `127.0.0.1`
- Port: `3306`
- Database: `stickymilk_hpp`
- User: `root`
- Password: *(kosong)*

Anda dapat menyesuaikannya melalui konstanta di `api/config.php` atau variabel lingkungan (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).

## Struktur Database (`stickymilk_hpp`)

| Tabel | Fungsi |
|---|---|
| `identitas_usaha` | Profil usaha Sticky Milk, hari operasional/bulan, harga jual default |
| `bahan_baku` | Data bahan baku per varian beserta takaran, harga satuan, konversi, dan biaya/gelas |
| `tenaga_kerja` | Data pekerja aktif/nonaktif, upah/jam, jam kerja, sistem pembayaran, dan total harian |
| `overhead_pabrik` | Data biaya overhead bulanan |
| `produksi` | Catatan produksi, penjualan, sisa otomatis, cuaca, dan harga jual per tanggal/varian |
| `laporan_hpp` | Arsip snapshot laporan HPP yang pernah disimpan |
| `users` | Akun login, hash password (`password_hash()`), hak akses (`admin` / `pengguna`), status aktif, dan login terakhir |

## Ringkasan Data Awal & Sumber Data

> **Penting:** Aplikasi secara jelas membedakan **Data Hasil Wawancara** dan **Data Estimasi**. Seluruh data estimasi bukan merupakan data terverifikasi dan dapat diedit langsung oleh pemilik usaha.

- **Data Hasil Wawancara:**
  - Nama usaha: Sticky Milk
  - Nama pemilik: Norhamidah
  - Tanggal berdiri: 8 Juli 2026
  - Lokasi usaha: Pantai Hambawang Barat
  - Jumlah pekerja di booth: 2 orang
  - Varian paling banyak terjual: Sticky Milk Cokelat
- **Data Estimasi (dapat diedit):**
  - Bahan baku per gelas (`Sticky Milk Cokelat`):
    - Susu krimer: 30 g × Rp30.000/kg = **Rp900**
    - Susu full cream: 100 ml × Rp22.000/liter = **Rp2.200**
    - Perasa cokelat: 20 g × Rp60.000/kg = **Rp1.200**
    - Es batu: 1 porsi × Rp400 = **Rp400**
    - Gelas dan sedotan: 1 set × Rp700 = **Rp700**
    - **Total bahan baku/gelas = Rp5.400**
  - Tenaga kerja: 2 orang × Rp5.000/jam × 8 jam = **Rp80.000/hari**
  - Overhead bulanan: Sewa Rp1.500.000 + Listrik Rp300.000 + Air Rp100.000 + Penyusutan Rp260.000 = **Rp2.160.000/bulan**
  - Asumsi hari operasional: 26 hari/bulan → Overhead harian = **Rp83.077** *(dibulatkan)*
  - Produksi: 150 gelas/hari | Penjualan: 100 gelas/hari | Sisa: **50 gelas**
  - Total biaya produksi: `Rp810.000 + Rp80.000 + Rp83.077` = **Rp973.077**
  - HPP per gelas: `Rp973.077 ÷ 150` = **Rp6.487,18**
  - Contoh harga jual: **Rp10.000** → Selisih **Rp3.512,82** (margin **35,13%**)

*(Biaya es batu dan kemasan tidak dihitung ulang sebagai overhead karena sudah dimasukkan ke dalam biaya bahan baku.)*
