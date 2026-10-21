<div class="table-responsive">
    <table class="table table-bordered table-hover mb-0">
        <thead class="thead-light">
            <tr>
                <th>No.</th>
                @if($jenisTransaksi === 'booking')
                    <th>Kode Booking</th>
                    <th>Pelanggan</th>
                    <th>Ruangan</th>
                    <th>Paket</th>
                @elseif($jenisTransaksi === 'fnb')
                    <th>Kode POS</th>
                    <th>Pelanggan</th>
                    <th>Terkait Booking</th>
                @else
                    <th>Jenis</th>
                    <th>Kode</th>
                    <th>Pelanggan</th>
                @endif
                <th>Tanggal Pelunasan</th>
                <th>Sumber</th>
                <th>Admin</th>
                <th>Total</th>
                <th>Metode Pembayaran</th>
                <th>Status Transaksi</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody id="table-body">
            @include('admin.laporan.partials.table-rows', ['transaksis' => $transaksisPaged])
        </tbody>
    </table>
</div>
<div class="d-flex justify-content-between align-items-center p-3 border-top">
    <div id="table-info" class="text-muted text-sm">
        Menampilkan {{ $transaksisPaged->firstItem() ?? 0 }} hingga {{ $transaksisPaged->lastItem() ?? 0 }} dari {{ $transaksisPaged->total() }} entri
    </div>
    <div id="pagination-container">
        @include('admin.laporan.partials.pagination-links', ['transaksisPaged' => $transaksisPaged])
    </div>
</div>
