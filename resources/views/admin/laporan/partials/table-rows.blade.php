@forelse($transaksis as $i => $t)
    @php
        $isBooking = $t->jenis_laporan === 'Booking';
        $namaPelanggan = $isBooking
            ? ($t->pengguna?->nama_pengguna ?? '-')
            : ($t->nama_pelanggan ?: ($t->pengguna?->nama_pengguna ?? 'Pelanggan Umum (Kasir)'));
        $modalId = $isBooking ? 'modalBooking' . $t->id_transaksi : 'modalFNB' . $t->id_pos;
    @endphp
    <tr>
        <td>{{ $transaksis->firstItem() + $i }}</td>
        @if($jenisTransaksi === 'booking')
            <td><code>{{ $t->kode_sewa }}</code></td>
            <td>{{ $namaPelanggan }}</td>
            <td>{{ $t->penetapanHarga?->ruangan?->nama_ruangan ?? '-' }}</td>
            <td>{{ $t->penetapanHarga?->paket?->nama_paket ?? '-' }}</td>
            <td>{{ $t->status_laporan === 'selesai' ? \Carbon\Carbon::parse($t->tanggal_laporan)->format('d/m/Y H:i') : '-' }}</td>
        @elseif($jenisTransaksi === 'fnb')
            <td><code>{{ $t->kode_pos }}</code></td>
            <td>{{ $namaPelanggan }}</td>
            <td>{{ $t->transaksi?->kode_sewa ?? '-' }}</td>
            <td>{{ $t->status_laporan === 'selesai' ? \Carbon\Carbon::parse($t->tanggal_laporan)->format('d/m/Y H:i') : '-' }}</td>
        @else
            <td><span class="badge badge-{{ $isBooking ? 'primary' : 'secondary' }}">{{ $t->jenis_laporan }}</span></td>
            <td><code>{{ $t->kode_transaksi }}</code></td>
            <td>{{ $namaPelanggan }}</td>
            <td>{{ $t->status_laporan === 'selesai' ? \Carbon\Carbon::parse($t->tanggal_laporan)->format('d/m/Y H:i') : '-' }}</td>
        @endif
        <td>
            @if($t->sumber_booking === 'Online')
                <span class="badge text-white" style="background-color:#0084ff;"><i class="fas fa-globe"></i> Online</span>
            @else
                <span class="badge text-dark border" style="background-color:#f3f4f6;"><i class="fas fa-desktop"></i> Kasir</span>
            @endif
        </td>
        <td>{{ $t->kasir ?? '-' }}</td>
        <td class="font-weight-bold">Rp {{ number_format($t->total_harga, 0, ',', '.') }}</td>
        <td>{{ $t->metode_pembayaran_laporan }}</td>
        <td>
            @if($t->status_laporan === 'selesai')
                <span class="badge badge-success">Lunas</span>
            @else
                <span class="badge badge-danger">Dibatalkan</span>
            @endif
        </td>
        <td>
            <button type="button" class="btn btn-link btn-sm font-weight-bold p-0"
                data-toggle="modal" data-target="#{{ $modalId }}">
                Detail <i class="fas fa-eye ml-1"></i>
            </button>
        </td>
    </tr>
@empty
    <tr><td colspan="{{ $jenisTransaksi === 'booking' ? 12 : 11 }}" class="text-center text-muted py-4">Tidak ada data untuk filter ini.</td></tr>
@endforelse
