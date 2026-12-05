@extends('adminlte::page')
@include('partials.sidebar-admin')
@section('title', 'Edit Paket')

@section('content_header')
    <h1>Edit Paket</h1>
@stop

@section('content')

@php
    $tipeLabel = ['harian' => 'Harian', 'akhir_pekan' => 'Akhir Pekan', 'liburan' => 'All Day'];
    $tipeBadge = ['harian' => 'success', 'akhir_pekan' => 'warning', 'liburan' => 'info'];
    $hapusLama = array_map('intval', (array) old('hapus', []));
@endphp

@if(session('success'))
    <div class="alert alert-success alert-dismissible">
        <button type="button" class="close" data-dismiss="alert" aria-label="Tutup">&times;</button>
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
@endif

@if(session('info'))
    <div class="alert alert-info alert-dismissible">
        <button type="button" class="close" data-dismiss="alert" aria-label="Tutup">&times;</button>
        {{ session('info') }}
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

{{-- SATU alert error untuk seluruh halaman. Detailnya juga tampil tepat di
     field / baris yang bermasalah. --}}
@if($errors->any())
    <div class="alert alert-danger" id="alertError">
        <strong><i class="fas fa-exclamation-circle"></i> Perubahan belum disimpan.</strong>
        Periksa isian berikut:
        <ul class="mb-0 mt-1">
            @foreach(array_unique($errors->all()) as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- ============================================================ --}}
{{-- SATU FORM untuk info paket + semua perubahan harga.            --}}
{{-- Satu tombol simpan => tidak ada lagi perubahan yang saling     --}}
{{-- menghapus karena halaman reload.                               --}}
{{-- ============================================================ --}}
<form id="formPaket" action="{{ route('admin.paket.update', $paket->id_paket) }}" method="POST">
    @csrf
    @method('PUT')

    {{-- CARD 1: INFO PAKET --}}
    <div class="card">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-box"></i> Info Paket</h5>
        </div>
        <div class="card-body">

            <div class="form-group">
                <label for="sub_kategori_select">Sub Kategori Paket</label>
                <select name="id_sub_kategori_paket" id="sub_kategori_select"
                    class="form-control @error('id_sub_kategori_paket') is-invalid @enderror">
                    <option value="">-- Pilih Sub Kategori --</option>
                    @foreach($subKategoris as $sk)
                        <option value="{{ $sk->id_sub_kategori_paket }}"
                            {{ old('id_sub_kategori_paket', $paket->ms_sub_kategori_paket_id_sub_kategori_paket) == $sk->id_sub_kategori_paket ? 'selected' : '' }}>
                            {{ $sk->nama_sub_kategori }}
                        </option>
                    @endforeach
                    <option value="__baru__" {{ old('sub_kategori_baru') ? 'selected' : '' }}>+ Tambah Sub Kategori Baru</option>
                </select>
                @error('id_sub_kategori_paket')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror

                <input type="text" name="sub_kategori_baru" id="sub_kategori_baru" maxlength="50"
                    class="form-control mt-2 @error('sub_kategori_baru') is-invalid @enderror"
                    placeholder="Nama sub kategori baru, contoh: PS4 Reguler"
                    value="{{ old('sub_kategori_baru') }}"
                    style="{{ old('sub_kategori_baru') ? '' : 'display:none' }}">
                @error('sub_kategori_baru')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-group">
                <label for="nama_paket">Nama Paket</label>
                <input type="text" name="nama_paket" id="nama_paket"
                    class="form-control @error('nama_paket') is-invalid @enderror"
                    required maxlength="110"
                    value="{{ old('nama_paket', $paket->nama_paket) }}">
                <small class="form-text text-muted text-right"><span id="cntNama">0</span>/110</small>
                @error('nama_paket')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-group">
                <label for="deskripsi_paket">Deskripsi</label>
                <textarea name="deskripsi_paket" id="deskripsi_paket" rows="4" maxlength="255"
                    class="form-control @error('deskripsi_paket') is-invalid @enderror">{{ old('deskripsi_paket', $paket->deskripsi_paket) }}</textarea>
                <small class="form-text text-muted text-right"><span id="cntDeskripsi">0</span>/255</small>
                @error('deskripsi_paket')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="maksimal_orang">Maksimal Orang</label>
                    <input type="number" name="maksimal_orang" id="maksimal_orang" min="1"
                        class="form-control @error('maksimal_orang') is-invalid @enderror"
                        value="{{ old('maksimal_orang', $paket->maksimal_orang) }}" required>
                    @error('maksimal_orang')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group col-md-6">
                    <label for="is_active">Status</label>
                    <select name="is_active" id="is_active" class="form-control @error('is_active') is-invalid @enderror">
                        <option value="1" {{ old('is_active', $paket->is_active) == 1 ? 'selected' : '' }}>Aktif</option>
                        <option value="0" {{ old('is_active', $paket->is_active) == 0 ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                    @error('is_active')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    {{-- CARD 2: PENETAPAN HARGA (edit langsung di tabel) --}}
    <div class="card mt-3">
        <div class="card-header bg-info">
            <h3 class="card-title mt-1"><i class="fas fa-tags"></i> Harga yang Berlaku Saat Ini</h3>
        </div>

        <div class="card-body">
            <p class="text-muted small mb-3">
                <i class="fas fa-info-circle"></i>
                Ubah nominal langsung di tabel, lalu tekan <strong>Simpan Perubahan</strong> di bawah.
                Harga yang sudah dipakai transaksi tidak ditimpa: perubahannya disimpan sebagai versi baru,
                sedangkan transaksi lama tetap memakai harga lamanya.
            </p>

            <div class="table-responsive">
                <table class="table table-bordered table-sm table-hover mb-2" id="tabelHarga">
                    <thead class="thead-light">
                        <tr>
                            <th style="min-width:190px">Ruangan</th>
                            <th style="min-width:150px">Tipe Hari</th>
                            <th style="min-width:90px">Durasi</th>
                            <th style="min-width:190px">Harga</th>
                            <th style="min-width:110px">SKU</th>
                            <th style="width:110px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyHarga">
                        @foreach($paket->penetapanHarga as $ph)
                            @php
                                $rid        = $ph->id_penetapan_harga;
                                $dipakai    = $ph->transaksis_count > 0;
                                $riwayat    = (bool) ($ph->punya_riwayat ?? false);
                                $ditandaiHapus = in_array($rid, $hapusLama, true);
                                $namaRuangan = $ph->ruangan->nama_ruangan ?? '-';
                                $labelBaris = $namaRuangan . ' · ' . ($tipeLabel[$ph->tipe_hari] ?? $ph->tipe_hari) . ' · ' . $ph->durasi_jam . ' jam';
                                $errBaris   = $errors->first("harga_existing.$rid");
                            @endphp
                            <tr class="row-harga {{ $ditandaiHapus ? 'is-deleted' : '' }}"
                                data-id="{{ $rid }}"
                                data-original="{{ $ph->harga }}"
                                data-used="{{ $dipakai ? 1 : 0 }}"
                                data-label="{{ $labelBaris }}">
                                <td class="align-middle">
                                    <span class="badge badge-primary cell-text">{{ $namaRuangan }}</span>
                                    @if($dipakai)
                                        <span class="badge badge-light border"
                                              title="Sudah dipakai transaksi. Perubahan harga disimpan sebagai versi baru.">
                                            <i class="fas fa-history"></i> Dipakai transaksi
                                        </span>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    <span class="badge badge-{{ $tipeBadge[$ph->tipe_hari] ?? 'secondary' }}">
                                        {{ $tipeLabel[$ph->tipe_hari] ?? $ph->tipe_hari }}
                                    </span>
                                </td>
                                <td class="align-middle cell-text">{{ $ph->durasi_jam }} jam</td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <div class="input-group-prepend"><span class="input-group-text">Rp</span></div>
                                        <input type="text" inputmode="numeric" autocomplete="off"
                                            name="harga_existing[{{ $rid }}]"
                                            class="form-control inp-harga {{ $errBaris ? 'is-invalid' : '' }}"
                                            value="{{ old("harga_existing.$rid", number_format($ph->harga, 0, ',', '.')) }}"
                                            {{ $ditandaiHapus ? 'readonly' : '' }} required
                                            aria-label="Harga {{ $labelBaris }}">
                                    </div>
                                    <div class="field-hint d-none"></div>
                                    @if($errBaris)
                                        <div class="field-error">{{ $errBaris }}</div>
                                    @endif
                                </td>
                                <td class="align-middle cell-text">{{ $ph->sku ?? '-' }}</td>
                                <td class="align-middle text-nowrap">
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-reset d-none" title="Kembalikan ke harga semula">
                                        <i class="fas fa-undo"></i>
                                    </button>

                                    @if($dipakai)
                                        <button type="button" class="btn btn-light btn-sm border" disabled
                                            title="Tidak bisa dihapus: sudah dipakai transaksi">
                                            <i class="fas fa-lock text-muted"></i>
                                        </button>
                                    @elseif($riwayat)
                                        <button type="button" class="btn btn-light btn-sm border" disabled
                                            title="Tidak bisa dihapus: punya riwayat versi lama. Ubah nominalnya saja.">
                                            <i class="fas fa-lock text-muted"></i>
                                        </button>
                                    @else
                                        <input type="hidden" name="hapus[]" value="{{ $rid }}" class="hapus-input"
                                            {{ $ditandaiHapus ? '' : 'disabled' }}>
                                        <button type="button" class="btn btn-outline-danger btn-sm btn-toggle-hapus"
                                            title="{{ $ditandaiHapus ? 'Batalkan hapus' : 'Hapus baris ini saat disimpan' }}">
                                            <i class="fas {{ $ditandaiHapus ? 'fa-undo' : 'fa-trash' }}"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach

                        <tr id="rowKosong" class="{{ $paket->penetapanHarga->count() ? 'd-none' : '' }}">
                            <td colspan="6" class="text-center text-muted py-3">
                                <i class="fas fa-exclamation-triangle text-warning"></i>
                                Belum ada harga untuk paket ini. Klik "Tambah Harga" untuk membuat baris baru.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <button type="button" id="btnTambahBaris" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-plus"></i> Tambah Harga
            </button>
        </div>
    </div>

    {{-- BAR SIMPAN (menempel di bawah layar) --}}
    <div class="save-bar" id="saveBar">
        <div id="saveStatus" class="save-status">
            <i class="fas fa-check-circle text-success"></i> Tidak ada perubahan
        </div>
        <div>
            <a href="{{ route('admin.paket.index') }}" class="btn btn-outline-secondary">Kembali</a>
            <button type="submit" id="btnSimpan" class="btn btn-primary" disabled>
                <i class="fas fa-save"></i> Simpan Perubahan
            </button>
        </div>
    </div>
</form>

{{-- MODAL KONFIRMASI: ringkasan perubahan harga sebelum benar-benar disimpan --}}
<div class="modal fade" id="modalKonfirmasi" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Konfirmasi perubahan harga</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="ringkasanPerubahan"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Periksa lagi</button>
                <button type="button" class="btn btn-primary" id="btnKonfirmasiSimpan">Ya, simpan</button>
            </div>
        </div>
    </div>
</div>

@stop

@section('css')
<style>
    .row-harga.is-changed td { background: #fff9e6; }
    .row-harga.is-deleted td { background: #fdf0f0; }
    .row-harga.is-deleted .cell-text,
    .row-harga.is-deleted .inp-harga { text-decoration: line-through; opacity: .65; }
    .row-baru td { background: #eef6ff; vertical-align: top; }

    .field-error { color: #dc3545; font-size: .8rem; margin-top: .25rem; }
    .field-hint  { color: #138496; font-size: .8rem; margin-top: .25rem; }

    .save-bar {
        position: sticky; bottom: 0; z-index: 1020;
        display: flex; justify-content: space-between; align-items: center;
        flex-wrap: wrap; gap: .75rem;
        margin-top: 1rem; padding: .75rem 1rem;
        background: #fff; border: 1px solid #dee2e6; border-radius: .25rem;
        box-shadow: 0 -4px 12px rgba(0, 0, 0, .06);
    }
    .save-bar.is-dirty { border-color: #ffc107; background: #fffdf5; }
    .save-status { font-size: .95rem; }

    .ringkasan-item { padding: .4rem 0; border-bottom: 1px solid #eee; }
    .ringkasan-item:last-child { border-bottom: 0; }
</style>
@stop

@section('js')
<script>
(function () {
    // ---------- Data dari server ----------
    const RUANGANS = @json($ruangans->map(fn ($r) => ['id' => $r->id_ruangan, 'nama' => $r->nama_ruangan . ' (' . $r->kategori . ')'])->values());
    const TIPE_HARI = [
        { v: 'harian',      t: 'Harian (Sen–Kam)' },
        { v: 'akhir_pekan', t: 'Akhir Pekan (Jum–Min)' },
        { v: 'liburan',     t: 'All Day (Sen–Min)' },
    ];
    const OLD_BARU = @json(old('baru', []));
    const ERRORS = @json($errors->messages());
    const ADA_ERROR = @json($errors->any());

    const form = document.getElementById('formPaket');
    const tbody = document.getElementById('tbodyHarga');
    const rowKosong = document.getElementById('rowKosong');
    const btnSimpan = document.getElementById('btnSimpan');
    const saveBar = document.getElementById('saveBar');
    const saveStatus = document.getElementById('saveStatus');

    let submitting = false;
    let confirmed = false;

    // ---------- Util ----------
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const digits = s => String(s ?? '').replace(/\D/g, '');
    const fmt = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const rp = n => 'Rp ' + fmt(n);
    const firstErr = key => (ERRORS[key] && ERRORS[key][0]) ? ERRORS[key][0] : '';
    const errHtml = m => m ? `<div class="field-error">${esc(m)}</div>` : '';

    // Format rupiah otomatis (titik ribuan) sambil menjaga posisi kursor.
    function bindRupiah(input) {
        input.addEventListener('input', function () {
            const pos = this.selectionStart;
            const digitsBefore = this.value.slice(0, pos).replace(/\D/g, '').length;
            let d = digits(this.value).replace(/^0+(?=\d)/, '').slice(0, 9);
            this.value = d === '' ? '' : fmt(d);

            let seen = 0, np = 0;
            while (np < this.value.length && seen < digitsBefore) {
                if (/\d/.test(this.value[np])) seen++;
                np++;
            }
            this.setSelectionRange(np, np);
        });
    }

    // ---------- Sub kategori baru ----------
    const subSelect = document.getElementById('sub_kategori_select');
    const subBaru = document.getElementById('sub_kategori_baru');
    function toggleSubKategoriBaru() {
        if (subSelect.value === '__baru__') {
            subBaru.style.display = 'block';
            subSelect.name = '';
        } else {
            subBaru.style.display = 'none';
            subBaru.value = '';
            subSelect.name = 'id_sub_kategori_paket';
        }
    }
    subSelect.addEventListener('change', function () { toggleSubKategoriBaru(); refresh(); });
    toggleSubKategoriBaru();

    // ---------- Counter karakter ----------
    const namaEl = document.getElementById('nama_paket');
    const deskEl = document.getElementById('deskripsi_paket');
    const cntNama = document.getElementById('cntNama');
    const cntDesk = document.getElementById('cntDeskripsi');
    function updateCounters() {
        cntNama.textContent = namaEl.value.length;
        cntDesk.textContent = deskEl.value.length;
    }

    // ---------- Deteksi perubahan info paket ----------
    const infoFields = ['sub_kategori_select', 'sub_kategori_baru', 'nama_paket', 'deskripsi_paket', 'maksimal_orang', 'is_active']
        .map(id => document.getElementById(id));
    const infoState = () => JSON.stringify(infoFields.map(el => el.value));
    const infoAwal = infoState();
    infoFields.forEach(el => {
        el.addEventListener('input', refresh);
        el.addEventListener('change', refresh);
    });

    // ---------- Baris harga yang sudah ada ----------
    function setupRowExisting(tr) {
        const input = tr.querySelector('.inp-harga');
        const btnReset = tr.querySelector('.btn-reset');
        const btnHapus = tr.querySelector('.btn-toggle-hapus');
        const hapusInput = tr.querySelector('.hapus-input');

        bindRupiah(input);
        input.addEventListener('input', () => { updateRow(tr); refresh(); });

        btnReset.addEventListener('click', () => {
            input.value = fmt(tr.dataset.original);
            updateRow(tr);
            refresh();
        });

        if (btnHapus) {
            btnHapus.addEventListener('click', () => {
                const nowDeleted = !tr.classList.contains('is-deleted');
                tr.classList.toggle('is-deleted', nowDeleted);
                hapusInput.disabled = !nowDeleted;
                input.readOnly = nowDeleted;
                btnHapus.querySelector('i').className = 'fas ' + (nowDeleted ? 'fa-undo' : 'fa-trash');
                btnHapus.title = nowDeleted ? 'Batalkan hapus' : 'Hapus baris ini saat disimpan';
                updateRow(tr);
                refresh();
            });
        }
        updateRow(tr);
    }

    function updateRow(tr) {
        const input = tr.querySelector('.inp-harga');
        const hint = tr.querySelector('.field-hint');
        const deleted = tr.classList.contains('is-deleted');
        const original = Number(tr.dataset.original);
        const used = tr.dataset.used === '1';
        const raw = digits(input.value);
        const changed = !deleted && raw !== '' && Number(raw) !== original;

        tr.classList.toggle('is-changed', changed);
        tr.querySelector('.btn-reset').classList.toggle('d-none', !changed);

        if (changed) {
            hint.classList.remove('d-none');
            hint.textContent = used
                ? `Disimpan sebagai versi baru. Transaksi lama tetap memakai ${rp(original)}.`
                : `Sebelumnya ${rp(original)}.`;
        } else if (deleted) {
            hint.classList.remove('d-none');
            hint.textContent = 'Akan dihapus saat disimpan.';
        } else {
            hint.classList.add('d-none');
            hint.textContent = '';
        }
    }

    // ---------- Baris harga baru ----------
    let nextIndex = 0;

    function baruRowHtml(i, v, e) {
        v = v || {}; e = e || {};
        const opsiRuangan = '<option value="">-- Pilih --</option>' + RUANGANS.map(r =>
            `<option value="${esc(r.id)}" ${String(v.id_ruangan) === String(r.id) ? 'selected' : ''}>${esc(r.nama)}</option>`).join('');
        const opsiTipe = '<option value="">-- Pilih --</option>' + TIPE_HARI.map(t =>
            `<option value="${t.v}" ${v.tipe_hari === t.v ? 'selected' : ''}>${esc(t.t)}</option>`).join('');

        return `
        <tr class="row-baru" data-index="${i}">
            <td>
                <span class="badge badge-primary mb-1">Baru</span>
                <select name="baru[${i}][id_ruangan]" class="form-control form-control-sm ${e.id_ruangan ? 'is-invalid' : ''}" required>${opsiRuangan}</select>
                ${errHtml(e.id_ruangan)}
            </td>
            <td>
                <select name="baru[${i}][tipe_hari]" class="form-control form-control-sm ${e.tipe_hari ? 'is-invalid' : ''}" required>${opsiTipe}</select>
                ${errHtml(e.tipe_hari)}
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <input type="number" min="1" name="baru[${i}][durasi_jam]" class="form-control ${e.durasi_jam ? 'is-invalid' : ''}"
                        value="${esc(v.durasi_jam || '')}" required style="min-width:60px">
                    <div class="input-group-append"><span class="input-group-text">jam</span></div>
                </div>
                ${errHtml(e.durasi_jam)}
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <div class="input-group-prepend"><span class="input-group-text">Rp</span></div>
                    <input type="text" inputmode="numeric" autocomplete="off" name="baru[${i}][harga]"
                        class="form-control inp-harga-baru ${e.harga ? 'is-invalid' : ''}" value="${esc(v.harga || '')}" required>
                </div>
                ${errHtml(e.harga)}
            </td>
            <td>
                <input type="text" maxlength="10" name="baru[${i}][sku]" placeholder="SKU"
                    class="form-control form-control-sm ${e.sku ? 'is-invalid' : ''}" value="${esc(v.sku || '')}" required>
                ${errHtml(e.sku)}
            </td>
            <td class="text-nowrap">
                <button type="button" class="btn btn-outline-danger btn-sm btn-hapus-baru" title="Buang baris ini">
                    <i class="fas fa-times"></i>
                </button>
            </td>
        </tr>`;
    }

    function tambahBaris(i, v, e, fokus) {
        rowKosong.insertAdjacentHTML('beforebegin', baruRowHtml(i, v, e));
        const tr = rowKosong.previousElementSibling;
        bindRupiah(tr.querySelector('.inp-harga-baru'));
        tr.querySelectorAll('input, select').forEach(el => {
            el.addEventListener('input', refresh);
            el.addEventListener('change', refresh);
        });
        tr.querySelector('.btn-hapus-baru').addEventListener('click', () => { tr.remove(); refresh(); });
        if (fokus) tr.querySelector('select').focus();
    }

    document.getElementById('btnTambahBaris').addEventListener('click', () => {
        tambahBaris(nextIndex++, {}, {}, true);
        refresh();
    });

    // ---------- Kumpulkan perubahan ----------
    function collectChanges() {
        const ubah = [], hapus = [], baru = [];

        tbody.querySelectorAll('tr.row-harga').forEach(tr => {
            const label = tr.dataset.label;
            const original = Number(tr.dataset.original);
            const used = tr.dataset.used === '1';
            if (tr.classList.contains('is-deleted')) {
                hapus.push({ label, original });
                return;
            }
            const raw = digits(tr.querySelector('.inp-harga').value);
            if (raw !== '' && Number(raw) !== original) {
                ubah.push({ label, original, baru: Number(raw), used });
            }
        });

        tbody.querySelectorAll('tr.row-baru').forEach(tr => {
            const sel = tr.querySelectorAll('select');
            const ruangan = sel[0].selectedOptions[0] ? sel[0].selectedOptions[0].textContent : '';
            const tipe = sel[1].selectedOptions[0] ? sel[1].selectedOptions[0].textContent : '';
            const durasi = tr.querySelector('input[type=number]').value;
            const harga = digits(tr.querySelector('.inp-harga-baru').value);
            baru.push({ label: [ruangan, tipe, durasi ? durasi + ' jam' : ''].filter(x => x && !x.startsWith('--')).join(' · ') || 'Baris baru', harga: Number(harga || 0) });
        });

        return { ubah, hapus, baru };
    }

    // ---------- Status & tombol simpan ----------
    function refresh() {
        const ch = collectChanges();
        const infoBerubah = infoState() !== infoAwal;
        const adaHarga = ch.ubah.length + ch.hapus.length + ch.baru.length > 0;
        const dirty = ADA_ERROR || infoBerubah || adaHarga;

        rowKosong.classList.toggle('d-none', tbody.querySelectorAll('tr.row-harga, tr.row-baru').length > 0);

        const bagian = [];
        if (infoBerubah) bagian.push('info paket');
        if (ch.ubah.length) bagian.push(`${ch.ubah.length} harga diubah`);
        if (ch.baru.length) bagian.push(`${ch.baru.length} harga baru`);
        if (ch.hapus.length) bagian.push(`${ch.hapus.length} harga dihapus`);

        saveBar.classList.toggle('is-dirty', dirty);
        btnSimpan.disabled = !dirty || submitting;

        if (!dirty) {
            saveStatus.innerHTML = '<i class="fas fa-check-circle text-success"></i> Tidak ada perubahan';
        } else {
            saveStatus.innerHTML = '<i class="fas fa-pen text-warning"></i> <strong>Ada perubahan yang belum disimpan</strong>'
                + (bagian.length ? ` <span class="text-muted">(${esc(bagian.join(', '))})</span>` : '');
        }
        return dirty;
    }

    // Peringatan kalau halaman ditutup / pindah dengan perubahan belum disimpan.
    window.addEventListener('beforeunload', function (e) {
        if (!submitting && refresh()) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // ---------- Submit + konfirmasi ----------
    function buatRingkasan(ch) {
        let html = '';
        const adaVersiBaru = ch.ubah.some(x => x.used);

        ch.ubah.forEach(x => {
            html += `<div class="ringkasan-item"><strong>${esc(x.label)}</strong><br>
                ${rp(x.original)} <i class="fas fa-arrow-right text-muted"></i> <strong>${rp(x.baru)}</strong>
                ${x.used ? '<span class="badge badge-warning ml-1">versi baru</span>' : ''}</div>`;
        });
        ch.baru.forEach(x => {
            html += `<div class="ringkasan-item"><span class="badge badge-primary">Baru</span> <strong>${esc(x.label)}</strong>
                — ${rp(x.harga)}</div>`;
        });
        ch.hapus.forEach(x => {
            html += `<div class="ringkasan-item"><span class="badge badge-danger">Dihapus</span> <strong>${esc(x.label)}</strong>
                — ${rp(x.original)}</div>`;
        });
        if (adaVersiBaru) {
            html += `<p class="text-muted small mt-3 mb-0"><i class="fas fa-info-circle"></i>
                Baris bertanda "versi baru" sudah dipakai transaksi. Harga lamanya tetap tersimpan sebagai riwayat,
                dan transaksi yang sudah ada tidak berubah.</p>`;
        }
        return html;
    }

    function kunciSubmit() {
        submitting = true;
        btnSimpan.disabled = true;
        btnSimpan.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Menyimpan...';
    }

    form.addEventListener('submit', function (e) {
        if (submitting) { e.preventDefault(); return; }

        const ch = collectChanges();
        const adaHarga = ch.ubah.length + ch.hapus.length + ch.baru.length > 0;

        if (adaHarga && !confirmed) {
            e.preventDefault();
            document.getElementById('ringkasanPerubahan').innerHTML = buatRingkasan(ch);
            $('#modalKonfirmasi').modal('show');
            return;
        }
        kunciSubmit();
    });

    document.getElementById('btnKonfirmasiSimpan').addEventListener('click', function () {
        confirmed = true;
        $('#modalKonfirmasi').modal('hide');
        if (form.requestSubmit) { form.requestSubmit(); } else { kunciSubmit(); form.submit(); }
    });

    // ---------- Inisialisasi ----------
    tbody.querySelectorAll('tr.row-harga').forEach(setupRowExisting);

    // Pulihkan baris baru kalau validasi server gagal (input tidak hilang).
    const idxLama = Object.keys(OLD_BARU).map(Number).sort((a, b) => a - b);
    idxLama.forEach(i => {
        tambahBaris(i, OLD_BARU[i], {
            id_ruangan: firstErr(`baru.${i}.id_ruangan`),
            tipe_hari:  firstErr(`baru.${i}.tipe_hari`),
            durasi_jam: firstErr(`baru.${i}.durasi_jam`),
            harga:      firstErr(`baru.${i}.harga`),
            sku:        firstErr(`baru.${i}.sku`),
        }, false);
    });
    nextIndex = idxLama.length ? idxLama[idxLama.length - 1] + 1 : 0;

    namaEl.addEventListener('input', updateCounters);
    deskEl.addEventListener('input', updateCounters);
    updateCounters();
    refresh();

    // Kalau ada error, arahkan pandangan ke yang pertama bermasalah.
    if (ADA_ERROR) {
        const target = document.querySelector('.is-invalid, .field-error');
        if (target) target.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
})();
</script>
@stop