@extends('layouts.app')

@section('title', 'Kelola Penerimaan')

@section('content')
<div class="flex flex-col w-full relative">
    {{-- Header Section --}}
    <header class="flex flex-col gap-3 pt-8 mb-6">
        <div class="flex items-center gap-3.5 flex-wrap">
            <h1 class="font-page-title text-page-title text-on-surface leading-none tracking-tight">Kelola</h1>
            <span class="inline-flex items-center justify-center bg-primary-container text-on-surface font-page-title text-page-title px-4 py-1.5 rounded-[12px] border border-[#C9B8EC]/40 leading-none shadow-sm">Penerimaan</span>
        </div>
        <p class="font-body text-body text-[#504446]">Pantau antrean pesanan dari pengadaan dan catat verifikasi fisik barang yang tiba dari vendor.</p>
    </header>

    {{-- Toolbar & Stats --}}
    <div class="flex flex-wrap items-center justify-between gap-space-sm mb-6">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="inline-flex items-center gap-2 px-4 h-11 rounded-full bg-[#FFF3E0] text-[#E65100] border border-[#FFE0B2] font-badge text-body-small font-semibold">
                <span class="material-symbols-outlined text-[18px]">pending_actions</span>
                <span>{{ count($antrean) }} Antrean Pesanan</span>
            </span>
            <span class="inline-flex items-center gap-2 px-4 h-11 rounded-full bg-[#EDE7FA] text-[#20133d] border border-[#C9B8EC]/40 font-badge text-body-small font-semibold">
                <span class="material-symbols-outlined text-[18px]">verified</span>
                <span>{{ count($riwayat) }} Riwayat Selesai</span>
            </span>
        </div>
        <a href="/gudang/penerimaan/terima" class="h-11 px-6 rounded-[14px] bg-primary-container text-on-surface font-card-title text-body-small font-semibold flex items-center gap-2 hover:opacity-95 shadow-sm active:scale-[0.98] transition-all cursor-pointer whitespace-nowrap">
            <span class="material-symbols-outlined text-[20px]">add_box</span>
            <span>Terima Barang Manual</span>
        </a>
    </div>

    {{-- BAGIAN 1: ANTREAN PENERIMAAN (SHORTCUT DARI PENGADAAN) --}}
    <div class="w-full rounded-[20px] bg-white border border-[#E8E1EC] shadow-[0_8px_24px_rgba(43,38,48,0.06)] overflow-hidden flex flex-col mb-8">
        <div class="px-6 py-4 bg-[#FBF8FE] border-b border-[#E8E1EC] flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-[#E65100] text-[22px]">inbox</span>
                <h2 class="font-card-title text-card-title text-[#2B2630] font-semibold">Antrean Penerimaan Pengadaan</h2>
                <span class="text-caption font-medium text-[#6F6677]">(Menunggu Kedatangan Fisik dari Vendor)</span>
            </div>
            <span class="text-caption font-medium text-[#6F6677]">Klik "Terima Barang" untuk auto-fill data</span>
        </div>

        <div class="w-full overflow-x-auto">
            <table class="w-full text-left border-collapse text-body-small">
                <thead>
                    <tr class="bg-[#EDE7FA] h-12 text-caption font-semibold uppercase tracking-wider text-[#4d3f6b]">
                        <th class="px-6">NO PENGADAAN</th>
                        <th class="px-6">TANGGAL PESAN</th>
                        <th class="px-6">VENDOR</th>
                        <th class="px-6">BARANG</th>
                        <th class="px-6 text-center">DIPESAN</th>
                        <th class="px-6 text-center">DITERIMA</th>
                        <th class="px-6 text-center">SISA BELUM DATANG</th>
                        <th class="px-6 text-right pr-8">AKSI SHORTCUT</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E8E1EC]">
                    @forelse ($antrean as $item)
                        @php
                            $sisa = $item->jumlah_dipesan - $item->jumlah_diterima;
                        @endphp
                        <tr class="h-14 hover:bg-[#FAF7FE] transition-colors">
                            <td class="px-6 font-semibold text-primary">#PGD-{{ str_pad($item->idpengadaan, 3, '0', STR_PAD_LEFT) }}</td>
                            <td class="px-6 font-medium text-[#504446]">{{ $item->created_at }}</td>
                            <td class="px-6 font-semibold text-on-surface">{{ $item->nama_vendor }}</td>
                            <td class="px-6 font-medium text-on-surface">{{ $item->nama_barang }}</td>
                            <td class="px-6 text-center font-semibold text-[#504446]">{{ $item->jumlah_dipesan }}</td>
                            <td class="px-6 text-center font-semibold text-tertiary">{{ $item->jumlah_diterima }}</td>
                            <td class="px-6 text-center">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-caption font-bold bg-[#FFF3E0] text-[#E65100] border border-[#FFE0B2]">
                                    {{ $sisa }} item
                                </span>
                            </td>
                            <td class="px-6 text-right pr-8">
                                <a href="/gudang/penerimaan/terima?idpengadaan={{ $item->idpengadaan }}&idbarang={{ $item->idbarang }}"
                                   class="inline-flex items-center gap-1.5 h-8 px-4 rounded-[10px] bg-primary-container text-on-surface font-semibold text-caption hover:opacity-90 shadow-sm active:scale-95 transition-all">
                                    <span class="material-symbols-outlined text-[16px]">how_to_reg</span>
                                    <span>Terima Barang</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-[#504446]">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-[36px] text-tertiary">check_circle</span>
                                    <span class="font-medium">Tidak ada antrean pending. Semua pesanan pengadaan vendor telah lengkap diterima di gudang!</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- BAGIAN 2: RIWAYAT PENERIMAAN SELESAI --}}
    <div class="w-full rounded-[20px] bg-white border border-[#E8E1EC] shadow-[0_8px_24px_rgba(43,38,48,0.06)] overflow-hidden flex flex-col mb-12">
        <div class="px-6 py-4 bg-[#FBF8FE] border-b border-[#E8E1EC] flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-tertiary text-[22px]">history</span>
                <h2 class="font-card-title text-card-title text-[#2B2630] font-semibold">Riwayat Penerimaan Fisik Selesai</h2>
            </div>
            <span class="text-caption font-medium text-[#6F6677]">Total {{ count($riwayat) }} data tersimpan</span>
        </div>

        <div class="w-full overflow-x-auto">
            <table class="w-full text-left border-collapse text-body-small">
                <thead>
                    <tr class="bg-[#EDE7FA] h-12 text-caption font-semibold uppercase tracking-wider text-[#4d3f6b]">
                        <th class="px-6 w-16 text-center">ID</th>
                        <th class="px-6">WAKTU TERIMA</th>
                        <th class="px-6">REF PENGADAAN</th>
                        <th class="px-6">VENDOR</th>
                        <th class="px-6">BARANG</th>
                        <th class="px-6 text-center">QTY</th>
                        <th class="px-6 text-right">HARGA SATUAN</th>
                        <th class="px-6 text-right">SUBTOTAL</th>
                        <th class="px-6 text-center">PETUGAS</th>
                        <th class="px-6 text-center">STATUS</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E8E1EC]">
                    @forelse ($riwayat as $row)
                        <tr class="h-14 hover:bg-[#FAF7FE] transition-colors">
                            <td class="px-6 text-center font-bold text-[#6F6677]">#RCV-{{ str_pad($row->idpenerimaan, 3, '0', STR_PAD_LEFT) }}</td>
                            <td class="px-6 font-medium text-[#504446]">{{ $row->created_at }}</td>
                            <td class="px-6 font-medium text-primary">#PGD-{{ str_pad($row->idpengadaan, 3, '0', STR_PAD_LEFT) }}</td>
                            <td class="px-6 font-semibold text-on-surface">{{ $row->nama_vendor }}</td>
                            <td class="px-6 font-medium text-on-surface">{{ $row->nama_barang }}</td>
                            <td class="px-6 text-center font-bold text-tertiary">{{ $row->jumlah_terima }}</td>
                            <td class="px-6 text-right font-medium text-[#504446]">Rp {{ number_format($row->harga_satuan_terima, 0, ',', '.') }}</td>
                            <td class="px-6 text-right font-bold text-on-surface">Rp {{ number_format($row->sub_total_terima, 0, ',', '.') }}</td>
                            <td class="px-6 text-center font-medium text-[#6F6677]">{{ $row->penerima }}</td>
                            <td class="px-6 text-center">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-caption font-medium bg-[#BFE8D6] text-[#2B2630]">
                                    Masuk Stok
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-12 text-center text-[#504446]">
                                Belum ada riwayat penerimaan barang fisik yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
