@extends('adminlte::page')
@include('partials.sidebar-superadmin')

@section('title', 'Laporan Superadmin')

@section('content_header')
    <div class="container-fluid">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1>Laporan Transaksi</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active">Laporan</li>
                </ol>
            </div>
        </div>
    </div>
@stop

@section('content')
<div class="container-fluid">

    {{-- Filter — disamakan persis dengan pola filter di Beranda Superadmin --}}
    <div class="mb-4">
        <x-filter-card :action="route('superadmin.laporan.index')">
            <x-filter-select
                name="periode"
                label="Periode"
                :options="['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan']"
                width="col-md-3 col-sm-6"
                default="harian"
            />
            <x-filter-dynamic-date width="col-md-3 col-sm-6" timezone="Asia/Jakarta" />
            <x-filter-select
                name="jenis_transaksi"
                label="Jenis Transaksi"
                :options="['semua' => 'Semua', 'booking' => 'Booking', 'fnb' => 'F&B']"
                width="col-md-3 col-sm-6"
                default="semua"
            />
            <x-filter-select
                name="sumber"
                label="Sumber Pesanan"
                :options="['' => 'Semua', 'Kasir' => 'Kasir', 'Online' => 'Online']"
                width="col-md-3 col-sm-6"
                default=""
            />
            <div class="col-md-3 col-sm-6 mb-3 mb-md-0">
                <label class="custom-label" for="id_admin">Ditangani Admin</label>
                <select name="id_admin" id="id_admin" class="form-control custom-input">
                    <option value="">Semua</option>
                    @foreach($admins as $a)
                        <option value="{{ $a->id_pengguna }}" {{ (string) request('id_admin') === (string) $a->id_pengguna ? 'selected' : '' }}>{{ $a->nama_pengguna }}</option>
                    @endforeach
                </select>
            </div>
            <x-filter-select
                name="status_transaksi"
                label="Status Transaksi"
                :options="['' => 'Semua', 'selesai' => 'Struk Terbit', 'dibatalkan' => 'Dibatalkan']"
                width="col-md-3 col-sm-6"
                default=""
            />
        </x-filter-card>
    </div>

    @include('superadmin.laporan-sa.partials.summary-cards')

    @include('superadmin.laporan-sa.partials.table-transaksi')

    <div id="report-modals">
        @include('superadmin.laporan-sa.partials.modal-items', ['transaksis' => $transaksisPaged])
    </div>

</div>
@stop

@section('js')
    @include('superadmin.laporan-sa.partials.js-pagination')
@stop