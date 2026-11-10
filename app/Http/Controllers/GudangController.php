<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GudangController extends Controller
{
    // Tampilan Dashboard Gudang
    public function dashboard()
    {
        $penerimaanCount = DB::select('SELECT COUNT(*) as c FROM penerimaan')[0]->c ?? 0;
        $returCount      = DB::select('SELECT COUNT(*) as c FROM retur')[0]->c ?? 0;
        $totalStok       = DB::select('SELECT SUM(masuk - keluar) as s FROM kartu_stok')[0]->s ?? 0;

        $barang = DB::select(
            'SELECT b.idbarang, b.nama, s.nama_satuan, b.status,
                    IFNULL((SELECT SUM(k.masuk - k.keluar) FROM kartu_stok k WHERE k.idbarang = b.idbarang), 0) as stok
            FROM barang b
            JOIN satuan s ON b.idsatuan = s.idsatuan
            ORDER BY b.idbarang ASC'
        );

        return view('gudang.dashboard', [
            'penerimaanCount' => $penerimaanCount,
            'returCount'      => $returCount,
            'totalStok'       => $totalStok,
            'barang'          => $barang,
        ]);
    }

    // Tampilan Kelola Penerimaan (Antrean Pengadaan Pending & Riwayat Selesai)
    public function penerimaan()
    {
        // 1. Antrean Penerimaan: pesanan dari pengadaan yang statusnya masih 'P' (menunggu fisik datang)
        $antrean = DB::select(
            'SELECT pg.idpengadaan, pg.timestamp as created_at, v.nama_vendor, u.username as pembuat,
                    dp.idbarang, b.nama as nama_barang, dp.jumlah as jumlah_dipesan, dp.harga_satuan,
                    IFNULL((
                        SELECT SUM(dpen.jumlah_terima)
                        FROM detail_penerimaan dpen
                        JOIN penerimaan pen ON dpen.idpenerimaan = pen.idpenerimaan
                        WHERE pen.idpengadaan = pg.idpengadaan AND dpen.barang_idbarang = dp.idbarang
                    ), 0) as jumlah_diterima
             FROM pengadaan pg
             JOIN vendor v ON pg.vendor_idvendor = v.idvendor
             JOIN user u ON pg.user_iduser = u.iduser
             JOIN detail_pengadaan dp ON pg.idpengadaan = dp.idpengadaan
             JOIN barang b ON dp.idbarang = b.idbarang
             WHERE pg.status = \'P\'
             HAVING (jumlah_dipesan - jumlah_diterima) > 0
             ORDER BY pg.idpengadaan ASC'
        );

        // 2. Riwayat Penerimaan: daftar barang fisik yang sudah sukses diterima di gudang
        $riwayat = DB::select(
            'SELECT p.idpenerimaan, p.created_at, p.idpengadaan, v.nama_vendor, u.username as penerima,
                    b.nama as nama_barang, dp.jumlah_terima, dp.harga_satuan_terima, dp.sub_total_terima
             FROM penerimaan p
             JOIN pengadaan pg ON p.idpengadaan = pg.idpengadaan
             JOIN vendor v ON pg.vendor_idvendor = v.idvendor
             JOIN user u ON p.iduser = u.iduser
             JOIN detail_penerimaan dp ON p.idpenerimaan = dp.idpenerimaan
             JOIN barang b ON dp.barang_idbarang = b.idbarang
             ORDER BY p.idpenerimaan DESC'
        );

        return view('gudang.penerimaan', [
            'antrean' => $antrean,
            'riwayat' => $riwayat,
        ]);
    }

    // Tampilan Form Terima Barang (Bisa manual bebas atau shortcut dari antrean)
    public function terima(Request $request)
    {
        $selectedPengadaan = $request->query('idpengadaan');
        $selectedBarang    = $request->query('idbarang');

        $pengadaan = DB::select(
            'SELECT p.idpengadaan, p.timestamp as created_at, p.status, v.nama_vendor
             FROM pengadaan p
             JOIN vendor v ON p.vendor_idvendor = v.idvendor
             ORDER BY p.idpengadaan DESC'
        );

        $barang = DB::select('SELECT idbarang, nama, harga FROM barang WHERE status = 1 ORDER BY nama ASC');

        // Ambil info pesanan pengadaan jika dibuka via tombol shortcut antrean
        $infoPesanan = null;
        if ($selectedPengadaan && $selectedBarang) {
            $info = DB::select(
                'SELECT dp.jumlah as jumlah_dipesan, dp.harga_satuan,
                        IFNULL((
                            SELECT SUM(dpen.jumlah_terima)
                            FROM detail_penerimaan dpen
                            JOIN penerimaan pen ON dpen.idpenerimaan = pen.idpenerimaan
                            WHERE pen.idpengadaan = dp.idpengadaan AND dpen.barang_idbarang = dp.idbarang
                        ), 0) as jumlah_diterima
                 FROM detail_pengadaan dp
                 WHERE dp.idpengadaan = ? AND dp.idbarang = ?
                 LIMIT 1',
                [$selectedPengadaan, $selectedBarang]
            );

            if (!empty($info)) {
                $infoPesanan = $info[0];
                $infoPesanan->sisa = max(0, $infoPesanan->jumlah_dipesan - $infoPesanan->jumlah_diterima);
            }
        }

        return view('gudang.terima', [
            'pengadaan'         => $pengadaan,
            'barang'            => $barang,
            'selectedPengadaan' => $selectedPengadaan,
            'selectedBarang'    => $selectedBarang,
            'infoPesanan'       => $infoPesanan,
        ]);
    }

    // Simpan data penerimaan barang dari vendor
    public function simpanTerima(Request $request)
    {
        $request->validate([
            'idpengadaan'         => 'required|numeric',
            'idbarang'            => 'required|numeric',
            'jumlah_terima'       => 'required|numeric|min:1',
            'harga_satuan_terima' => 'required|numeric|min:0',
        ]);

        $idpengadaan  = (int) $request->input('idpengadaan');
        $idbarang     = (int) $request->input('idbarang');
        $jumlahTerima = (int) $request->input('jumlah_terima');
        $hargaTerima  = (int) $request->input('harga_satuan_terima');
        $iduser       = (int) session('iduser', 3);

        // Validasi aturan proses bisnis: detail penerimaan berpatokan pada pesanan pengadaan.
        // Barang wajib ada di pengadaan dan jumlah yang diterima wajib <= sisa yang dipesan.
        $infoPesanan = DB::select(
            'SELECT dp.jumlah as jumlah_dipesan, dp.harga_satuan,
                    IFNULL((
                        SELECT SUM(dpen.jumlah_terima)
                        FROM detail_penerimaan dpen
                        JOIN penerimaan pen ON dpen.idpenerimaan = pen.idpenerimaan
                        WHERE pen.idpengadaan = dp.idpengadaan AND dpen.barang_idbarang = dp.idbarang
                    ), 0) as jumlah_diterima
             FROM detail_pengadaan dp
             WHERE dp.idpengadaan = ? AND dp.idbarang = ?
             LIMIT 1',
            [$idpengadaan, $idbarang]
        )[0] ?? null;

        if (!$infoPesanan) {
            return redirect()->back()->with('error', 'Barang ini tidak ditemukan dalam daftar pesanan pengadaan #' . $idpengadaan . '!');
        }

        $sisaPesan = (int) $infoPesanan->jumlah_dipesan - (int) $infoPesanan->jumlah_diterima;
        if ($sisaPesan <= 0) {
            return redirect()->back()->with('error', 'Barang ini sudah tuntas diterima seluruhnya pada pengadaan #' . $idpengadaan . '!');
        }

        if ($jumlahTerima > $sisaPesan) {
            return redirect()->back()->with('error', 'Jumlah terima (' . $jumlahTerima . ' item) melebihi sisa pesanan pengadaan (' . $sisaPesan . ' item)!');
        }

        // Hitung subtotal menggunakan function database
        $calcSubtotal = DB::select('SELECT fn_hitung_subtotal(?, ?) AS subtotal', [$jumlahTerima, $hargaTerima]);
        $subtotal = (int) ($calcSubtotal[0]->subtotal ?? ($jumlahTerima * $hargaTerima));

        // 1. Simpan header penerimaan terlebih dahulu
        DB::insert(
            'INSERT INTO penerimaan (idpengadaan, iduser, status, created_at)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP)',
            [$idpengadaan, $iduser, '1']
        );

        $idPenerimaan = DB::getPdo()->lastInsertId();

        // 2. Simpan detail penerimaan
        // Trigger `trg_after_insert_detail_penerimaan` otomatis mencatat mutasi 'M' ke kartu_stok
        // dan mengupdate harga beli modal terbaru di master barang.
        DB::insert(
            'INSERT INTO detail_penerimaan (idpenerimaan, barang_idbarang, jumlah_terima, harga_satuan_terima, sub_total_terima) 
             VALUES (?, ?, ?, ?, ?)',
            [$idPenerimaan, $idbarang, $jumlahTerima, $hargaTerima, $subtotal]
        );

        // 3. Cek apakah seluruh barang di pengadaan ini sudah tuntas diterima
        $cekStatus = DB::select(
            'SELECT 
                (SELECT IFNULL(SUM(jumlah), 0) FROM detail_pengadaan WHERE idpengadaan = ?) as total_pesan,
                (SELECT IFNULL(SUM(dp.jumlah_terima), 0) 
                 FROM detail_penerimaan dp 
                 JOIN penerimaan p ON dp.idpenerimaan = p.idpenerimaan 
                 WHERE p.idpengadaan = ?) as total_terima',
            [$idpengadaan, $idpengadaan]
        )[0] ?? null;

        if ($cekStatus && $cekStatus->total_terima >= $cekStatus->total_pesan) {
            // Diterima tuntas -> status pengadaan berubah jadi S (Selesai)
            DB::statement('UPDATE pengadaan SET status = \'S\' WHERE idpengadaan = ?', [$idpengadaan]);
        }

        return redirect()->route('gudang.penerimaan')->with('sukses', 'Barang penerimaan #' . $idPenerimaan . ' berhasil diverifikasi fisik. Stok otomatis masuk via Trigger!');
    }

    // Tampilan Kelola Retur
    public function retur()
    {
        $retur = DB::select(
            'SELECT r.idretur, r.created_at, r.idpenerimaan, u.username
             FROM retur r
             JOIN penerimaan p ON r.idpenerimaan = p.idpenerimaan
             JOIN user u ON r.iduser = u.iduser
             ORDER BY r.idretur DESC'
        );

        return view('gudang.retur', [
            'retur' => $retur,
        ]);
    }

    // Tampilan Kartu Stok
    public function kartuStok()
    {
        $kartuStok = DB::select(
            'SELECT k.idkartu_stok, k.created_at, b.nama as nama_barang, k.jenis_transaksi, k.masuk, k.keluar, k.stok, k.stok as stok_akhir 
             FROM kartu_stok k
             JOIN barang b ON k.idbarang = b.idbarang
             ORDER BY k.idkartu_stok DESC'
        );

        return view('gudang.kartu-stok', [
            'kartuStok' => $kartuStok,
        ]);
    }
}
