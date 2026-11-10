<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasirController extends Controller
{
    // Tampilan Layar Kasir Penjualan
    public function index()
    {
        // Ambil master barang aktif, harga jual otomatis dari function, dan stok fisik dari kartu stok
        $barang = DB::select(
            'SELECT b.idbarang, b.nama, b.harga AS modal,
                    fn_hitung_harga_jual(b.idbarang) AS harga_jual,
                    IFNULL((SELECT SUM(k.masuk - k.keluar) FROM kartu_stok k WHERE k.idbarang = b.idbarang), 0) AS stok
             FROM barang b
             WHERE b.status = 1
             ORDER BY b.nama ASC'
        );

        // Ambil riwayat nota penjualan (Many-to-Many: 1 nota dapat memuat banyak barang)
        // Pakai query JOIN standar relasi 4 tabel tanpa fungsi aneh-aneh
        $penjualanRaw = DB::select(
            'SELECT p.idpenjualan, p.created_at, p.subtotal_nilai, p.ppn, p.total_nilai, u.username,
                    dp.jumlah, b.nama AS nama_barang
             FROM penjualan p
             JOIN user u ON p.iduser = u.iduser
             LEFT JOIN detail_penjualan dp ON p.idpenjualan = dp.penjualan_idpenjualan
             LEFT JOIN barang b ON dp.idbarang = b.idbarang
             ORDER BY p.idpenjualan DESC'
        );

        // Rapikan daftar barang per nota di PHP agar tampilan tabel rapi
        $penjualanMap = [];
        foreach ($penjualanRaw as $row) {
            $id = $row->idpenjualan;
            if (!isset($penjualanMap[$id])) {
                $penjualanMap[$id] = (object) [
                    'idpenjualan'    => $row->idpenjualan,
                    'created_at'     => $row->created_at,
                    'subtotal_nilai' => $row->subtotal_nilai,
                    'ppn'            => $row->ppn,
                    'total_nilai'    => $row->total_nilai,
                    'username'       => $row->username,
                    'total_item'     => 0,
                    'items'          => [],
                    'daftar_barang'  => '',
                ];
            }
            if ($row->nama_barang) {
                $penjualanMap[$id]->items[] = $row->nama_barang . ' (' . $row->jumlah . ' pcs)';
                $penjualanMap[$id]->total_item += $row->jumlah;
            }
        }
        foreach ($penjualanMap as $p) {
            $p->daftar_barang = implode(', ', $p->items);
        }
        $penjualan = array_values(array_slice($penjualanMap, 0, 10));

        // Ambil persen margin penjualan aktif
        $marginRow = DB::select('SELECT persen FROM margin_penjualan WHERE status = 1 ORDER BY updated_at DESC LIMIT 1');
        $marginAktif = !empty($marginRow) ? $marginRow[0]->persen : 10;

        return view('kasir.penjualan', [
            'barang'      => $barang,
            'penjualan'   => $penjualan,
            'marginAktif' => $marginAktif,
        ]);
    }

    // Proses Transaksi Penjualan (Many-to-Many via SP sp_buat_penjualan & sp_tambah_item_penjualan)
    public function prosesPenjualan(Request $request)
    {
        $idbarangList = $request->input('idbarang');
        $jumlahList   = $request->input('jumlah');

        // Format input multi-item atau single item
        if (!is_array($idbarangList)) {
            $idbarangList = [$idbarangList];
            $jumlahList   = [$jumlahList];
        }

        $items = [];
        for ($i = 0; $i < count($idbarangList); $i++) {
            $bId = (int) ($idbarangList[$i] ?? 0);
            $qty = (int) ($jumlahList[$i] ?? 0);
            if ($bId > 0 && $qty > 0) {
                $items[] = [
                    'idbarang' => $bId,
                    'jumlah'   => $qty,
                ];
            }
        }

        if (empty($items)) {
            return back()->with('error', 'Silakan pilih minimal 1 barang dengan jumlah minimal 1!')->withInput();
        }

        $iduser = (int) session('iduser', 2);

        // Transaction ACID (START TRANSACTION, COMMIT, ROLLBACK)
        DB::beginTransaction();
        try {
            // 1. Buat Header Penjualan via Stored Procedure sp_buat_penjualan
            DB::statement('CALL sp_buat_penjualan(?, @idpenjualan_baru)', [$iduser]);
            $res = DB::select('SELECT @idpenjualan_baru AS idpenjualan');
            $idPenjualan = $res[0]->idpenjualan ?? null;

            if (!$idPenjualan) {
                throw new \Exception('Gagal membuat ID nota transaksi penjualan di database!');
            }

            // 2. Tambahkan Detail Barang via Stored Procedure sp_tambah_item_penjualan
            // Relasi Many-to-Many: 1 nota dapat memiliki banyak barang di detail_penjualan
            // Trigger trg_after_insert_detail_penjualan otomatis memotong kartu stok tanpa SP menyentuh kartu stok
            $totalItemDiproses = 0;
            foreach ($items as $item) {
                DB::statement('CALL sp_tambah_item_penjualan(?, ?, ?, @status)', [
                    $idPenjualan,
                    $item['idbarang'],
                    $item['jumlah'],
                ]);

                $statusRes = DB::select('SELECT @status AS st')[0]->st ?? '';

                if (str_starts_with($statusRes, 'GAGAL')) {
                    throw new \Exception($statusRes);
                }

                $totalItemDiproses += $item['jumlah'];
            }

            DB::commit();

            return back()->with('sukses', "Transaksi Penjualan #{$idPenjualan} berhasil diproses! ({$totalItemDiproses} item barang, stok otomatis terpotong via Trigger).");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Transaksi penjualan dibatalkan: ' . $e->getMessage())->withInput();
        }
    }
}
