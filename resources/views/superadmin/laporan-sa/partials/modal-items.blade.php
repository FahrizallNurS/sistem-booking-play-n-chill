@foreach($transaksis as $t)
    @if($t->jenis_laporan === 'Booking')
        @include('superadmin.laporan-sa.partials.modal-booking', ['t' => $t])
    @else
        @include('superadmin.laporan-sa.partials.modal-fnb', ['t' => $t])
    @endif
@endforeach
