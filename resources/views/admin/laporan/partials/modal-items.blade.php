@foreach($transaksis as $t)
    @if($t->jenis_laporan === 'Booking')
        @include('admin.laporan.partials.modal-booking', ['t' => $t])
    @else
        @include('admin.laporan.partials.modal-fnb', ['t' => $t])
    @endif
@endforeach
