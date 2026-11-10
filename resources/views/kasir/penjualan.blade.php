@extends('layouts.app')

@section('title', 'Kasir Penjualan')

@section('content')
<div class="flex flex-col w-full relative">
    {{-- Decorative Background Accents --}}
    <div class="absolute -top-6 -right-6 w-36 h-36 rounded-full bg-secondary-fixed opacity-60 pointer-events-none select-none blur-2xl"></div>
    <div class="absolute top-[480px] -left-12 w-44 h-44 rounded-full bg-primary-container opacity-40 pointer-events-none select-none blur-3xl"></div>

    {{-- Page Header --}}
    <header class="flex flex-col gap-3 pt-8 mb-5">
        <div class="flex items-center gap-3.5 flex-wrap">
            <h1 class="font-page-title text-page-title text-on-surface leading-none tracking-tight">Kasir</h1>
            <span class="inline-flex items-center justify-center bg-primary-container text-on-surface font-page-title text-page-title px-4 py-1.5 rounded-[12px] border border-[#C9B8EC]/40 leading-none shadow-sm">Penjualan (Many-to-Many)</span>
        </div>
        <p class="font-body text-body text-[#504446]">Transaksi penjualan multi-item (1 nota banyak barang) dengan harga otomatis <code>fn_hitung_harga_jual</code>, Stored Procedure <code>sp_buat_penjualan</code> &amp; <code>sp_tambah_item_penjualan</code>, serta kartu stok via Trigger.</p>
    </header>

    {{-- Two Column Layout --}}
    <div class="grid grid-cols-12 gap-gutter items-start mb-12">
        {{-- Left: Form Transaksi Kasir Multi-Item --}}
        <div class="col-span-12 lg:col-span-5 flex flex-col gap-space-md">
            <div class="w-full rounded-[20px] bg-white border border-[#E8E1EC] p-6 shadow-[0_8px_24px_rgba(43,38,48,0.06)] flex flex-col gap-5">
                <div class="flex items-center justify-between pb-3 border-b border-[#E8E1EC]">
                    <div class="flex items-center gap-2.5">
                        <span class="material-symbols-outlined text-primary text-[24px]">point_of_sale</span>
                        <h2 class="font-card-title text-card-title text-[#2B2630] font-semibold">Buat Nota Penjualan</h2>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#EDE7FA] text-[#4d3f6b] font-caption text-caption font-semibold">Margin {{ $marginAktif }}%</span>
                </div>

                {{-- Pilih Barang & Jumlah untuk ditambah ke nota --}}
                <div class="flex flex-col gap-3 p-4 rounded-[14px] bg-[#FAF7FE] border border-[#E8E1EC]">
                    <div class="flex flex-col gap-1.5">
                        <label class="font-body-small text-body-small font-semibold text-on-surface" for="select-barang-picker">Pilih Barang</label>
                        <select id="select-barang-picker" class="w-full h-11 px-3 rounded-[10px] bg-white border border-[#E8E1EC] text-on-surface text-body-small outline-none focus:border-[#C9B8EC]" onchange="updateBarangPicker()">
                            <option value="">-- Pilih Barang --</option>
                            @foreach ($barang as $b)
                                <option value="{{ $b->idbarang }}" data-nama="{{ $b->nama }}" data-harga="{{ $b->harga_jual }}" data-stok="{{ $b->stok }}">
                                    {{ $b->nama }} - Rp {{ number_format($b->harga_jual, 0, ',', '.') }} (Sisa Stok: {{ $b->stok }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3 items-end">
                        <div class="flex flex-col gap-1">
                            <label class="text-caption font-semibold text-[#504446]">Jumlah Beli</label>
                            <input type="number" id="input-jumlah-picker" value="1" min="1" class="w-full h-10 px-3 text-center rounded-[8px] bg-white border border-[#E8E1EC] font-bold text-on-surface outline-none">
                        </div>
                        <button type="button" onclick="tambahItemKeNota()" class="h-10 px-4 rounded-[10px] bg-secondary-fixed text-on-secondary-fixed font-semibold text-body-small flex items-center justify-center gap-1.5 hover:bg-secondary-fixed-dim transition-all shadow-sm cursor-pointer">
                            <span class="material-symbols-outlined text-[18px]">add_shopping_cart</span>
                            <span>Tambah Item</span>
                        </button>
                    </div>
                    <div id="picker-info" class="text-caption text-[#6F6677] hidden">
                        Harga Satuan: <span id="info-harga" class="font-semibold text-primary">Rp 0</span> | Sisa Stok: <span id="info-stok" class="font-semibold text-tertiary">0</span>
                    </div>
                </div>

                {{-- Form Kirim ke Controller --}}
                <form action="{{ route('kasir.penjualan.proses') }}" method="POST" id="form-penjualan" onsubmit="return validasiSebelumKirim(event)">
                    @csrf

                    {{-- Tabel Keranjang / Daftar Item di Nota (Many-to-Many) --}}
                    <div class="flex flex-col gap-2 mb-3">
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold text-body-small text-[#2B2630] flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px] text-primary">shopping_bag</span>
                                <span>Daftar Barang Belanja (Nota)</span>
                            </h3>
                            <span class="text-caption text-[#6F6677]" id="label-total-baris">0 item di nota</span>
                        </div>

                        <div class="border border-[#E8E1EC] rounded-[12px] overflow-hidden">
                            <table class="w-full text-left text-body-small">
                                <thead class="bg-[#EDE7FA] h-9 text-caption font-semibold uppercase text-[#4d3f6b]">
                                    <tr>
                                        <th class="px-3">Barang</th>
                                        <th class="px-2 text-center w-16">Qty</th>
                                        <th class="px-3 text-right">Subtotal</th>
                                        <th class="px-2 text-center w-10"></th>
                                    </tr>
                                </thead>
                                <tbody id="tabel-keranjang-body" class="divide-y divide-[#E8E1EC]">
                                    <tr id="empty-cart-row">
                                        <td colspan="4" class="py-6 text-center text-caption text-[#6F6677]">
                                            Keranjang nota masih kosong.<br>Pilih barang di atas lalu klik "Tambah Item".
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Ringkasan Perhitungan Real-time --}}
                    <div class="bg-surface-container-low rounded-[14px] p-4 flex flex-col gap-2 border border-[#E8E1EC]/60 mb-4">
                        <div class="flex justify-between text-body-small text-[#504446]">
                            <span>Subtotal Belanja</span>
                            <span class="font-semibold text-on-surface" id="tampil-subtotal">Rp 0</span>
                        </div>
                        <div class="flex justify-between text-body-small text-[#504446]">
                            <span>PPN 11% (fn_hitung_total_transaksi)</span>
                            <span class="font-semibold text-on-surface" id="tampil-ppn">Rp 0</span>
                        </div>
                        <hr class="border-t border-[#E8E1EC]">
                        <div class="flex justify-between items-baseline pt-1">
                            <span class="font-semibold text-on-surface text-body">Total Akhir Bayar</span>
                            <span class="font-bold text-xl text-primary" id="tampil-total">Rp 0</span>
                        </div>
                    </div>

                    {{-- Tombol Submit --}}
                    <button type="submit" id="btn-submit-penjualan" class="w-full h-12 rounded-[14px] bg-primary-container text-on-surface font-card-title text-body-small font-semibold flex items-center justify-center gap-2 hover:opacity-95 shadow-sm active:scale-[0.98] transition-all cursor-pointer">
                        <span class="material-symbols-outlined text-[20px]">shopping_cart_checkout</span>
                        <span>Proses Penjualan (SP + Trigger)</span>
                    </button>
                </form>
            </div>
        </div>

        {{-- Right: Riwayat Transaksi Penjualan Terkini (Many-to-Many) --}}
        <div class="col-span-12 lg:col-span-7 flex flex-col gap-space-md">
            {{-- Toolbar Riwayat --}}
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h2 class="font-card-title text-card-title text-on-surface font-semibold">Riwayat Penjualan Kasir</h2>
                    <span class="inline-flex items-center px-3 h-7 rounded-full bg-[#EDE7FA] text-[#4d3f6b] font-badge text-badge font-medium">Total: {{ count($penjualan) }} Nota</span>
                </div>
            </div>

            {{-- Table Card --}}
            <div class="w-full rounded-[20px] bg-white border border-[#E8E1EC] shadow-[0_8px_24px_rgba(43,38,48,0.06)] overflow-hidden flex flex-col">
                <div class="w-full overflow-x-auto">
                    <table class="w-full text-left border-collapse text-body-small">
                        <thead>
                            <tr class="bg-[#EDE7FA] h-12 text-caption font-semibold uppercase tracking-wider text-[#4d3f6b]">
                                <th class="px-5 w-16 text-center">NOTA</th>
                                <th class="px-5">TANGGAL</th>
                                <th class="px-5">ITEM BARANG DIBELI</th>
                                <th class="px-5 text-center">TOTAL QTY</th>
                                <th class="px-5 text-right">TOTAL NILAI</th>
                                <th class="px-5 text-center">KASIR</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E8E1EC]">
                            @forelse ($penjualan as $row)
                                <tr class="h-14 hover:bg-[#FAF7FE] transition-colors">
                                    <td class="px-5 text-center font-bold text-primary">#PJN-{{ str_pad($row->idpenjualan, 3, '0', STR_PAD_LEFT) }}</td>
                                    <td class="px-5 font-medium text-[#504446] whitespace-nowrap">{{ $row->created_at }}</td>
                                    <td class="px-5 font-medium text-on-surface">
                                        <div class="max-w-[280px] truncate" title="{{ $row->daftar_barang }}">
                                            {{ $row->daftar_barang ?? '-' }}
                                        </div>
                                    </td>
                                    <td class="px-5 text-center font-bold text-on-surface">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-[#EDE7FA] text-caption font-semibold text-[#4d3f6b]">
                                            {{ $row->total_item ?? 1 }} pcs
                                        </span>
                                    </td>
                                    <td class="px-5 text-right font-bold text-primary whitespace-nowrap">
                                        Rp {{ number_format($row->total_nilai, 0, ',', '.') }}
                                    </td>
                                    <td class="px-5 text-center font-medium text-[#504446]">{{ $row->username }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-12 text-center text-[#504446]">
                                        Belum ada data transaksi penjualan tersimpan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="h-12 px-6 bg-[#FAF7FE] border-t border-[#E8E1EC] flex items-center justify-between">
                    <span class="font-body-small text-body-small text-on-surface-variant font-medium">Transaksi kasir tersimpan dengan pemotongan kartu stok via Trigger</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let keranjang = [];

function updateBarangPicker() {
    const sel = document.getElementById('select-barang-picker');
    const opt = sel.options[sel.selectedIndex];
    const infoBox = document.getElementById('picker-info');
    if (opt && opt.value) {
        document.getElementById('info-harga').innerText = 'Rp ' + Number(opt.dataset.harga).toLocaleString('id-ID');
        document.getElementById('info-stok').innerText = opt.dataset.stok + ' pcs';
        infoBox.classList.remove('hidden');
    } else {
        infoBox.classList.add('hidden');
    }
}

function tambahItemKeNota() {
    const sel = document.getElementById('select-barang-picker');
    const opt = sel.options[sel.selectedIndex];
    const qtyInput = document.getElementById('input-jumlah-picker');
    const qty = parseInt(qtyInput.value) || 0;

    if (!opt || !opt.value) {
        alert('Silakan pilih barang terlebih dahulu!');
        return;
    }
    if (qty <= 0) {
        alert('Jumlah beli minimal 1!');
        return;
    }

    const idbarang = parseInt(opt.value);
    const nama = opt.dataset.nama;
    const harga = parseInt(opt.dataset.harga);
    const stok = parseInt(opt.dataset.stok);

    // Cek stok
    const existingIndex = keranjang.findIndex(item => item.idbarang === idbarang);
    let totalQtyRencana = qty;
    if (existingIndex > -1) {
        totalQtyRencana += keranjang[existingIndex].jumlah;
    }

    if (totalQtyRencana > stok) {
        alert('Stok tidak mencukupi! Sisa stok untuk ' + nama + ' adalah ' + stok + ' pcs.');
        return;
    }

    if (existingIndex > -1) {
        keranjang[existingIndex].jumlah += qty;
    } else {
        keranjang.push({
            idbarang: idbarang,
            nama: nama,
            harga: harga,
            jumlah: qty
        });
    }

    // Reset picker
    qtyInput.value = 1;
    sel.selectedIndex = 0;
    document.getElementById('picker-info').classList.add('hidden');

    renderKeranjang();
}

function hapusItem(index) {
    keranjang.splice(index, 1);
    renderKeranjang();
}

function renderKeranjang() {
    const tbody = document.getElementById('tabel-keranjang-body');
    const emptyRow = document.getElementById('empty-cart-row');
    const totalLabel = document.getElementById('label-total-baris');

    if (keranjang.length === 0) {
        tbody.innerHTML = `
            <tr id="empty-cart-row">
                <td colspan="4" class="py-6 text-center text-caption text-[#6F6677]">
                    Keranjang nota masih kosong.<br>Pilih barang di atas lalu klik "Tambah Item".
                </td>
            </tr>
        `;
        totalLabel.innerText = '0 item di nota';
        hitungRingkasan(0);
        return;
    }

    let html = '';
    let subtotalNilai = 0;
    let totalItemCount = 0;

    keranjang.forEach((item, idx) => {
        const itemSubtotal = item.harga * item.jumlah;
        subtotalNilai += itemSubtotal;
        totalItemCount += item.jumlah;

        html += `
            <tr class="h-11">
                <td class="px-3 py-1 font-medium text-on-surface text-caption">
                    ${item.nama}
                    <div class="text-[11px] text-[#6F6677]">@ Rp ${item.harga.toLocaleString('id-ID')}</div>
                    <input type="hidden" name="idbarang[]" value="${item.idbarang}">
                    <input type="hidden" name="jumlah[]" value="${item.jumlah}">
                </td>
                <td class="px-2 py-1 text-center font-bold text-on-surface text-caption">${item.jumlah}</td>
                <td class="px-3 py-1 text-right font-semibold text-primary text-caption">Rp ${itemSubtotal.toLocaleString('id-ID')}</td>
                <td class="px-2 py-1 text-center">
                    <button type="button" onclick="hapusItem(${idx})" class="w-6 h-6 rounded-full text-error hover:bg-error-container/50 flex items-center justify-center cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]">close</span>
                    </button>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
    totalLabel.innerText = keranjang.length + ' jenis barang (' + totalItemCount + ' pcs)';
    hitungRingkasan(subtotalNilai);
}

function hitungRingkasan(subtotal) {
    const ppn = Math.round(subtotal * 0.11);
    const total = subtotal + ppn;

    document.getElementById('tampil-subtotal').innerText = 'Rp ' + subtotal.toLocaleString('id-ID');
    document.getElementById('tampil-ppn').innerText = 'Rp ' + ppn.toLocaleString('id-ID');
    document.getElementById('tampil-total').innerText = 'Rp ' + total.toLocaleString('id-ID');
}

function validasiSebelumKirim(e) {
    // Jika keranjang kosong tapi user sudah memilih barang di picker
    if (keranjang.length === 0) {
        const sel = document.getElementById('select-barang-picker');
        if (sel && sel.value) {
            tambahItemKeNota();
            if (keranjang.length === 0) {
                e.preventDefault();
                return false;
            }
            return true;
        }

        alert('Keranjang nota masih kosong! Silakan pilih barang dan klik "Tambah Item" terlebih dahulu.');
        e.preventDefault();
        return false;
    }
    return true;
}
</script>
@endsection
