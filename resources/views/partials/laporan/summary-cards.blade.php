{{-- Ringkasan penjualan; nilai dihitung sekali di ReportService, bukan di Blade. --}}
<div class="row">
    <div class="col-md-3">
        <div class="small-box bg-info">
            <div class="inner">
                <h3>{{ $jenisTransaksi === 'fnb' ? $totalFnb : $totalBooking }}</h3>
                <p>{{ $jenisTransaksi === 'fnb' ? 'Total Nota F&B' : 'Total Booking' }}</p>
            </div>
            <div class="icon"><i class="fas fa-receipt"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="small-box bg-success">
            <div class="inner">
                @if($jenisTransaksi === 'booking')
                    <h3>{{ $bookingSelesai }}</h3>
                    <p>Booking Berstruk</p>
                @elseif($jenisTransaksi === 'fnb')
                    <h3>{{ $fnbSelesai }}</h3>
                    <p>Nota F&amp;B Berstruk</p>
                @else
                    <h3>{{ $totalFnb }}</h3>
                    <p>Total Nota F&amp;B</p>
                @endif
            </div>
            <div class="icon"><i class="fas fa-check-circle"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="small-box bg-danger">
            <div class="inner">
                <h3>{{ $jenisTransaksi === 'booking' ? $bookingDibatalkan : ($jenisTransaksi === 'fnb' ? $fnbDibatalkan : $totalDibatalkan) }}</h3>
                <p>{{ $jenisTransaksi === 'booking' ? 'Booking Dibatalkan' : ($jenisTransaksi === 'fnb' ? 'F&B Dibatalkan' : 'Total Dibatalkan') }}</p>
            </div>
            <div class="icon"><i class="fas fa-times-circle"></i></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="small-box bg-warning">
            <div class="inner">
                <h3>Rp {{ number_format($jenisTransaksi === 'booking' ? $pendapatanBooking : ($jenisTransaksi === 'fnb' ? $pendapatanFnb : $totalPendapatan), 0, ',', '.') }}</h3>
                <p>{{ $jenisTransaksi === 'booking' ? 'Penjualan Booking' : ($jenisTransaksi === 'fnb' ? 'Penjualan F&B' : 'Total Penjualan') }}</p>
            </div>
            <div class="icon"><i class="fas fa-money-bill-wave"></i></div>
        </div>
    </div>
</div>
