@extends('layouts.app')

@section('title', 'Terima Barang')

@section('content')
<div class="flex flex-col w-full relative max-w-[1200px] mx-auto">
    {{-- Back Link --}}
    <div class="mb-3 pt-4">
        <a href="/gudang/penerimaan" class="inline-flex items-center gap-2 text-sm font-medium text-[#6F6677] hover:text-[#2B2630] transition-colors">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            <span>Kembali ke Daftar &amp; Antrean Penerimaan</span>
        </a>
    </div>

    {{-- Page Header --}}
    <header class="flex flex-col gap-2 mb-6">
        <h1 class="font-page-title text-page-title text-on-surface tracking-tight flex items-center gap-3">
            <span>Terima</span>
            <span class="bg-primary-container text-on-surface rounded-[12px] px-4 py-1 font-page-title text-page-title leading-tight font-bold border border-[#C9B8EC]/40">
                Barang Fisik
            </span>
        </h1>
        <p class="font-body text-body text-[#504446]">Verifikasi dan hitung fisik kedatangan barang dari vendor. Input manual jumlah yang diterima untuk mencegah data fiktif (bisa parsial/dicicil).</p>
    </header>

    @if ($infoPesanan)
        {{-- Banner Info Shortcut Antrean --}}
        <div class="mb-6 p-4 rounded-[16px] bg-[#FFF3E0] border border-[#FFE0B2] flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-[#E65100] text-[24px]">verified</span>
                <div>
                    <h3 class="font-semibold text-body-small text-[#E65100]">Mode Shortcut dari Antrean Pengadaan</h3>
                    <p class="text-caption text-[#504446]">
                        Pesanan <strong>#PGD-{{ str_pad($selectedPengadaan, 3, '0', STR_PAD_LEFT) }}</strong>: Dipesan <strong>{{ $infoPesanan->jumlah_dipesan }}</strong> item | Sudah diterima <strong>{{ $infoPesanan->jumlah_diterima }}</strong> item | Sisa yang ditunggu: <span class="font-bold text-[#E65100]">{{ $infoPesanan->sisa }} item</span>.
                    </p>
                </div>
            </div>
            <span class="px-3 py-1 bg-white text-[#E65100] text-caption font-bold rounded-full border border-[#FFE0B2]">
                Wajib Hitung &amp; Input Manual
            </span>
        </div>
    @endif

    {{-- Grid Layout --}}
    <form action="{{ route('gudang.terima.simpan') }}" method="POST" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start mb-12">
        @csrf
        {{-- Left: Form & Items --}}
        <div class="lg:col-span-8 bg-white border border-[#E8E1EC] rounded-[20px] p-6 shadow-[0_8px_24px_rgba(43,38,48,0.06)] flex flex-col gap-6">
            {{-- Pengadaan Select --}}
            <div class="flex flex-col gap-2">
                <label class="font-body-small text-body-small font-semibold text-on-surface" for="pengadaan-select">
                    Pilih Nomor Pengadaan <span class="text-error">*</span>
                </label>
                <select name="idpengadaan" required class="w-full h-12 rounded-[12px] border border-[#E8E1EC] bg-white text-on-surface text-body-small font-medium px-4 outline-none focus:border-[#C9B8EC] focus:shadow-md transition-all cursor-pointer" id="pengadaan-select">
                    <option value="">-- Pilih Pengadaan --</option>
                    @foreach ($pengadaan as $p)
                        <option value="{{ $p->idpengadaan }}" {{ ($selectedPengadaan == $p->idpengadaan) ? 'selected' : '' }}>
                            #PGD-{{ str_pad($p->idpengadaan, 3, '0', STR_PAD_LEFT) }} - {{ $p->nama_vendor }} (Status: {{ $p->status == 'P' ? 'Pending' : 'Selesai' }})
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Table header --}}
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#4d3f6b] text-[20px]">inventory</span>
                    <h2 class="text-lg font-semibold text-[#2B2630]">Input Validasi Fisik Barang</h2>
                </div>
                <span class="text-caption text-[#504446]">*Petugas gudang wajib mengisi jumlah fisik real</span>
            </div>

            {{-- Table Input --}}
            <div class="border border-[#E8E1EC] rounded-[14px] overflow-hidden">
                <table class="w-full text-left border-collapse text-body-small">
                    <thead>
                        <tr class="bg-[#EDE7FA] h-11 text-caption font-semibold uppercase tracking-wider text-[#4d3f6b]">
                            <th class="py-2 px-4">PILIH BARANG</th>
                            <th class="py-2 px-4 text-center w-40">HARGA BELI SATUAN (RP)</th>
                            <th class="py-2 px-4 text-center w-36">JUMLAH TERIMA REAL</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E8E1EC]">
                        <tr class="h-16 hover:bg-[#FAF7FE] transition-colors">
                            <td class="px-4 py-2">
                                <select name="idbarang" id="select-barang-terima" required class="w-full h-11 text-body-small rounded-[8px] border border-[#E8E1EC] text-on-surface bg-white outline-none px-3 font-medium" onchange="updateHargaBeli()">
                                    <option value="">-- Pilih Barang --</option>
                                    @foreach ($barang as $b)
                                        <option value="{{ $b->idbarang }}" data-harga="{{ $b->harga }}" {{ ($selectedBarang == $b->idbarang) ? 'selected' : '' }}>
                                            {{ $b->nama }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-4 py-2">
                                <input type="number" name="harga_satuan_terima" id="input-harga-terima" 
                                       value="{{ $infoPesanan ? $infoPesanan->harga_satuan : 0 }}" min="0" required 
                                       class="w-full h-11 text-center font-semibold rounded-[8px] border border-[#E8E1EC] outline-none focus:border-[#C9B8EC]">
                            </td>
                            <td class="px-4 py-2">
                                <input type="number" name="jumlah_terima" id="input-jumlah-terima" 
                                       value="{{ $infoPesanan ? $infoPesanan->sisa : 1 }}" min="1" required 
                                       class="w-full h-11 text-center font-bold text-primary rounded-[8px] border border-[#E8E1EC] outline-none focus:border-[#C9B8EC]">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Note Trigger --}}
            <div class="bg-[#F8F5FB] rounded-[12px] p-3.5 border border-[#E8E1EC] flex items-start gap-2.5 text-caption text-[#504446]">
                <span class="material-symbols-outlined text-[18px] text-[#4d3f6b] shrink-0 mt-0.5">info</span>
                <span>
                    <strong>Otomasi Trigger:</strong> Saat penerimaan disimpan, Trigger database <code>trg_after_insert_detail_penerimaan</code> akan otomatis menambah saldo di kartu stok fisik dan memperbarui harga modal di tabel barang.
                </span>
            </div>
        </div>

        {{-- Right: Actions & Info --}}
        <div class="lg:col-span-4 bg-white border border-[#E8E1EC] rounded-[20px] p-6 shadow-[0_8px_24px_rgba(43,38,48,0.06)] flex flex-col gap-5">
            <h2 class="font-card-title text-card-title text-[#2B2630] font-semibold border-b border-[#E8E1EC] pb-3">Konfirmasi Kedatangan</h2>
            <div class="flex flex-col gap-3 font-body-small text-body-small">
                <div class="flex justify-between text-[#504446]">
                    <span>Petugas Verifikator</span>
                    <span class="font-semibold text-on-surface">{{ session('username', 'gudang1') }} (Role: {{ session('role', 'Gudang') }})</span>
                </div>
                <div class="flex justify-between text-[#504446]">
                    <span>Pencatatan Stok</span>
                    <span class="font-medium text-tertiary">Otomatis via Trigger</span>
                </div>
            </div>

            <div class="flex flex-col gap-2.5 pt-4">
                <button type="submit" class="h-12 w-full rounded-[14px] bg-primary-container text-on-surface font-card-title text-body-small font-semibold flex items-center justify-center gap-2 hover:opacity-95 shadow-sm active:scale-[0.98] transition-all cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">verified</span>
                    <span>Simpan Penerimaan Barang</span>
                </button>
                <a href="/gudang/penerimaan" class="h-12 w-full rounded-[14px] bg-[#EDE7FA] text-[#4d3f6b] hover:bg-[#C9B8EC]/50 font-card-title text-body-small font-semibold flex items-center justify-center gap-2 shadow-sm transition-all text-center">
                    Batal
                </a>
            </div>
        </div>
    </form>

    <script>
    function updateHargaBeli() {
        const select = document.getElementById('select-barang-terima');
        const opt = select.options[select.selectedIndex];
        const inputHarga = document.getElementById('input-harga-terima');
        if (opt && opt.dataset.harga && inputHarga.value == '0') {
            inputHarga.value = opt.dataset.harga;
        }
    }
    </script>
</div>
@endsection
