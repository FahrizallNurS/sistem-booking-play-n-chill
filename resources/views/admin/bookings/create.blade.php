@extends('adminlte::page')
@include('partials.sidebar-admin')
@section('title', 'Tambah Booking')

@section('content_header')
    <h1>Tambah Booking</h1>
@stop

@section('content')

    {{-- $ruangans & $pakets dikirim dari controller (data ASLI, bukan dummy) --}}

    <div id="alert-container"></div>

    @include('admin.bookings.partials.create.form-pelanggan')
    @include('admin.bookings.partials.create.form-booking')

    {{-- Tombol Aksi --}}
    <div class="d-flex flex-wrap justify-content-end" style="gap: 10px; margin-top: 1.5rem; margin-bottom: 2rem;">
        <button type="button" id="btnTambahFnb" class="btn font-weight-bold px-4"
            style="background-color: #fd7e14; color: #fff;" title="Tambah pesanan F&B ke booking ini">
            <i class="fas fa-shopping-cart mr-1"></i> Tambahkan pesanan F&B
        </button>
        <button type="button" id="btnBookingTanpaFnb" class="btn font-weight-bold px-4"
            style="background-color: #ece9f7; color: #6f42c1;">
            <i class="fas fa-clipboard-list mr-1"></i> Buat booking tanpa pesanan F&B
        </button>
    </div>

    @include('admin.bookings.partials.modal-rincian')
    @include('admin.bookings.partials.modal-fb')

    <iframe id="cetak-struk-iframe"></iframe>

@stop

@section('css')
<style>
    .btn-payment-option {
        height: calc(1.5em + .75rem + 2px);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        transition: all .15s ease-in-out;
    }
    .btn-payment-option.active-payment {
        background-color: #6f42c1;
        border-color: #6f42c1;
        color: #fff;
    }
    .btn-payment-option:not(.active-payment) {
        background-color: #fff;
        border-color: #ced4da;
        color: #6c757d;
    }

    /* ============= Dropdown Ruangan & Paket ============= */
    .select-pnc {
        appearance: none;
        -webkit-appearance: none;
        -moz-appearance: none;
        background-color: #fff;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 8'%3E%3Cpath fill='%236f42c1' d='M1 1l5 5 5-5'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
        background-size: 11px 7px;
        padding-right: 36px;
        border: 1px solid #ced4da;
        border-radius: 6px;
        height: calc(1.5em + .75rem + 2px);
        cursor: pointer;
        transition: border-color .15s ease-in-out, box-shadow .15s ease-in-out;
    }
    .select-pnc:focus {
        border-color: #6f42c1;
        box-shadow: 0 0 0 0.2rem rgba(111, 66, 193, 0.15);
        outline: none;
    }
    .select-pnc:hover {
        border-color: #b8aee0;
    }

    /* ============= Kartu Durasi & Harga ============= */
    #durasi-options .btn-durasi-option {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 3px;
        min-width: 132px;
        padding: 10px 18px;
        border: 1.5px solid #dcd6f7;
        border-radius: 10px;
        background-color: #fff;
        cursor: pointer;
        transition: all .15s ease-in-out;
    }
    #durasi-options .btn-durasi-option:hover {
        border-color: #6f42c1;
        background-color: #faf9ff;
    }
    #durasi-options .btn-durasi-option .durasi-option-jam {
        font-weight: 700;
        font-size: 0.95rem;
        color: #2c2c2c;
        line-height: 1.2;
    }
    #durasi-options .btn-durasi-option .durasi-option-tipe {
        font-size: 0.75rem;
        color: #6c757d;
        line-height: 1.2;
    }
    #durasi-options .btn-durasi-option .durasi-option-harga {
        font-weight: 600;
        font-size: 0.85rem;
        color: #6f42c1;
        margin-top: 3px;
        line-height: 1.2;
    }
    #durasi-options .btn-durasi-option.active-durasi {
        background-color: #6f42c1;
        border-color: #6f42c1;
    }
    #durasi-options .btn-durasi-option.active-durasi .durasi-option-jam,
    #durasi-options .btn-durasi-option.active-durasi .durasi-option-tipe,
    #durasi-options .btn-durasi-option.active-durasi .durasi-option-harga {
        color: #fff;
    }

    /* Iframe struk disembunyikan tapi tetap "hidup" (bukan display:none)
       supaya window.print() dari dalam iframe tetap bisa jalan di semua browser */
    #cetak-struk-iframe {
        position: absolute;
        width: 0;
        height: 0;
        border: 0;
        visibility: hidden;
    }

    /* Saat print, hanya tampilkan area struk (#print-area) di dalam modal */
    @media print {
        body * { visibility: hidden; }
        #print-area, #print-area * { visibility: visible; }
        #print-area {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
    }
</style>
@stop

@section('js')
<script>
$(document).ready(function () {

    const penetapanHargaUrl = "{{ route('admin.booking.penetapan-harga') }}";
    const getPaketUrl = "{{ route('admin.booking.paket-by-ruangan') }}";
    const storeUrl = "{{ route('admin.booking.manual.store') }}";
    const cekJadwalUrl = "{{ route('admin.booking.cek-jadwal') }}";
    const csrfToken = "{{ csrf_token() }}";
    
    // State utama pilihan dan request asinkron.
    let selectedPricing = null;
    let isJadwalAman = false;
    let paketRequestToken = 0;
    let durasiRequestToken = 0;
    let jadwalRequestToken = 0;
    let jadwalTerverifikasi = null;
    let jadwalDebounceTimer = null;
    let jadwalRequestAktif = null;

    const JADWAL_DEBOUNCE_MS = 300;

    const tipeHariLabels = {
        'harian':      'Senin - Kamis',
        'akhir_pekan': 'Jumat - Minggu',
        'liburan':     'Hari Libur',
    };

    function labelTipeHari(raw) {
        return tipeHariLabels[raw] || raw;
    }

    // ================= Jumlah Sesi Booking =================
    // Satu state untuk stepper; DOM hanya mengikuti state tersebut.
    const uiSesi = {
        area: $('#booking-sesi-area'),
        input: $('#jumlah_sesi'),
        angka: $('#booking-sesi-angka'),
        kurang: $('#booking-sesi-kurang'),
        tambah: $('#booking-sesi-tambah'),
        durasi: $('#booking-total-durasi'),
        harga: $('#booking-total-harga'),
    };

    const maxJumlahSesi = Number(uiSesi.area.attr('data-max-sesi'));

    if (!Number.isInteger(maxJumlahSesi) || maxJumlahSesi < 1) {
        throw new Error('Konfigurasi jumlah sesi tidak valid (data-max-sesi).');
    }

    let jumlahSesi = 1;

    function durasiTotal() {
        return selectedPricing
            ? Number(selectedPricing.durasi_jam) * jumlahSesi
            : 0;
    }

    function hargaTotal() {
        return selectedPricing
            ? Number(selectedPricing.harga) * jumlahSesi
            : 0;
    }

    // Render saja: fungsi ini tidak mengubah state maupun memanggil AJAX.
    function renderJumlahSesi() {
        const adaPilihan = selectedPricing !== null;

        uiSesi.area.toggleClass('d-none', !adaPilihan);
        uiSesi.input.val(jumlahSesi);
        uiSesi.angka.text(jumlahSesi);
        uiSesi.kurang.prop('disabled', !adaPilihan || jumlahSesi <= 1);
        uiSesi.tambah.prop('disabled', !adaPilihan || jumlahSesi >= maxJumlahSesi);

        uiSesi.durasi.text(adaPilihan ? `${durasiTotal()} Jam` : '-');
        uiSesi.harga.text(
            adaPilihan ? `Rp ${hargaTotal().toLocaleString('id-ID')}` : '-'
        );
    }

    // Semua jalur pengecekan memakai data yang sama, termasuk durasi total.
    function dataCekJadwal() {
        const ruangan = $('#select_ruangan').val();
        const waktuMulai = $('#waktu_mulai').val();
        const durasi = durasiTotal();

        if (!ruangan || !waktuMulai || !Number.isInteger(durasi) || durasi < 1) {
            return null;
        }

        return { ruangan, waktu_mulai: waktuMulai, durasi_jam: durasi };
    }

    function jadwalAmanUntukPilihanAktif() {
        const data = dataCekJadwal();
        return data !== null &&
            isJadwalAman &&
            jadwalTerverifikasi === JSON.stringify(data);
    }

    // Menggugurkan request/timer lama, baik ketika opsi berubah maupun saat reset.
    function invalidasiJadwal() {
        jadwalRequestToken += 1;
        isJadwalAman = false;
        jadwalTerverifikasi = null;

        if (jadwalDebounceTimer !== null) {
            clearTimeout(jadwalDebounceTimer);
            jadwalDebounceTimer = null;
        }

        if (jadwalRequestAktif && jadwalRequestAktif.readyState !== 4) {
            jadwalRequestAktif.abort();
        }
        jadwalRequestAktif = null;

        $('#jadwal-feedback').remove();
        $('#waktu_mulai').removeClass('is-valid is-invalid');
    }

    // Kirim hanya setelah pilihan stabil selama beberapa ratus milidetik.
    function jadwalkanCekJadwal() {
        invalidasiJadwal();

        if (!dataCekJadwal()) {
            return;
        }

        jadwalDebounceTimer = setTimeout(function () {
            jadwalDebounceTimer = null;
            checkJadwalRealtime();
        }, JADWAL_DEBOUNCE_MS);
    }

    // Satu pintu untuk merender, memperbarui preview, dan mengatur validitas jadwal.
    function sinkronkanDurasi({ cekJadwal = false } = {}) {
        renderJumlahSesi();
        updateWaktuSelesaiPreview();

        if (cekJadwal) {
            jadwalkanCekJadwal();
        } else {
            invalidasiJadwal();
        }
    }

    function resetJumlahSesi() {
        jumlahSesi = 1;
    }

    function resetPilihanDurasi() {
        selectedPricing = null;
        resetJumlahSesi();
        $('#id_penetapan_harga').val('');
        sinkronkanDurasi();
    }

    function aturJumlahSesi(nilaiBaru) {
        if (!selectedPricing || !Number.isInteger(nilaiBaru)) {
            return;
        }

        const nilaiValid = Math.max(1, Math.min(maxJumlahSesi, nilaiBaru));
        if (nilaiValid === jumlahSesi) {
            return;
        }

        jumlahSesi = nilaiValid;
        sinkronkanDurasi({ cekJadwal: true });
    }

    uiSesi.kurang.on('click', function () {
        aturJumlahSesi(jumlahSesi - 1);
    });

    uiSesi.tambah.on('click', function () {
        aturJumlahSesi(jumlahSesi + 1);
    });

    renderJumlahSesi();

    // ================= Toggle Metode Pembayaran =================
    $('.btn-payment-option').on('click', function () {
        $('.btn-payment-option').removeClass('active-payment');
        $(this).addClass('active-payment');
        $('#metode_pembayaran').val($(this).data('value'));
    });

    // ================= Fetch kombinasi durasi+tipe_hari+harga saat Ruangan/Paket berubah =================
    function muatOpsiDurasi() {
        const idRuangan = $('#select_ruangan').val();
        const idPaket = $('#select_paket').val();
        const container = $('#durasi-options');
        const requestToken = ++durasiRequestToken;

        resetPilihanDurasi();
        container.empty();

        if (!idRuangan || !idPaket) {
            container.html('<small class="text-muted">Pilih ruangan &amp; paket terlebih dahulu.</small>');
            return;
        }

        container.html('<small class="text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat opsi harga...</small>');

        $.getJSON(penetapanHargaUrl, { ruangan: idRuangan, paket: idPaket })
            .done(function (res) {
                if (requestToken !== durasiRequestToken) return;

                container.empty();

                if (!res.options || res.options.length === 0) {
                    container.html('<small class="text-danger">Tidak ada kombinasi durasi/harga untuk ruangan &amp; paket ini.</small>');
                    return;
                }

                res.options.forEach(function (opt) {
                    const tipeHari = labelTipeHari(opt.tipe_hari);
                    const hargaFormatted = Number(opt.harga).toLocaleString('id-ID');

                    const btn = $('<button type="button" class="btn-durasi-option"></button>')
                        .attr('data-id', opt.id_penetapan_harga)
                        .attr('data-durasi', opt.durasi_jam)
                        .attr('data-tipe-hari', tipeHari)
                        .attr('data-harga', opt.harga);

                    btn.append($('<span class="durasi-option-jam"></span>').text(opt.durasi_jam + ' Jam'));
                    btn.append($('<span class="durasi-option-tipe"></span>').text(tipeHari));
                    btn.append($('<span class="durasi-option-harga"></span>').text('Rp ' + hargaFormatted));

                    container.append(btn);
                });
            })
            .fail(function () {
                if (requestToken !== durasiRequestToken) return;
                container.html('<small class="text-danger">Gagal memuat data harga. Coba lagi.</small>');
            });
    }

    // ================= Reset Paket & Durasi (dipakai ulang di beberapa tempat) =================
    function resetPaketDanDurasi(placeholderPaket) {
        // Batalkan pengaruh respons opsi harga yang masih dalam perjalanan.
        durasiRequestToken += 1;
        resetPilihanDurasi();

        $('#select_paket')
            .prop('disabled', true)
            .empty()
            .append($('<option></option>').val('').html(placeholderPaket));

        $('#durasi-options').html(
            '<small class="text-muted">Pilih ruangan, waktu mulai &amp; paket terlebih dahulu.</small>'
        );
    }

    // ================= Fetch Paket berdasarkan Ruangan + Waktu Mulai =================
    function muatOpsiPaket() {
        const idRuangan  = $('#select_ruangan').val();
        const waktuMulai = $('#waktu_mulai').val();
        const selectPaket = $('#select_paket');
        const requestToken = ++paketRequestToken;

        resetPaketDanDurasi('Pilih ruangan &amp; waktu mulai dahulu');

        if (!idRuangan || !waktuMulai) {
            return;
        }

        selectPaket.prop('disabled', true).empty().append('<option value="">Memuat paket...</option>');

        $.getJSON(getPaketUrl, { ruangan: idRuangan, waktu_mulai: waktuMulai })
            .done(function (res) {
                if (requestToken !== paketRequestToken) return; // response basi, ada request lebih baru

                selectPaket.empty().append('<option value="">Pilih Paket</option>');

                if (res.pakets && res.pakets.length > 0) {
                    res.pakets.forEach(function (paket) {
                        selectPaket.append('<option value="' + paket.id_paket + '">' + paket.nama_paket + '</option>');
                    });
                } else {
                    selectPaket.empty().append('<option value="">Tidak ada paket untuk hari ini</option>');
                }
            })
            .fail(function () {
                if (requestToken !== paketRequestToken) return;
                selectPaket.empty().append('<option value="">Gagal memuat paket</option>');
            })
            .always(function () {
                if (requestToken !== paketRequestToken) return;
                selectPaket.prop('disabled', false);
            });
    }

    $('#select_ruangan').on('change', muatOpsiPaket);

    $('#select_paket').on('change', muatOpsiDurasi);

    $('#durasi-options').on('click', '.btn-durasi-option', function () {
        const $kartu = $(this);
        const idHarga = String($kartu.data('id'));

        // Klik kartu aktif: jumlah sesi tidak berubah.
        if (
            selectedPricing &&
            String(selectedPricing.id_penetapan_harga) === idHarga
        ) {
            return;
        }

        $('.btn-durasi-option').removeClass('active-durasi');
        $kartu.addClass('active-durasi');

        selectedPricing = {
            id_penetapan_harga: $kartu.data('id'),
            durasi_jam: $kartu.data('durasi'),
            tipe_hari: $kartu.data('tipe-hari'),
            harga: $kartu.data('harga'),
        };

        $('#id_penetapan_harga').val(idHarga);
        resetJumlahSesi();
        sinkronkanDurasi({ cekJadwal: true });
    });

    // ================= Preview Waktu Selesai =================
    function updateWaktuSelesaiPreview() {
        const waktuMulai = $('#waktu_mulai').val(); 
        if (!waktuMulai || !selectedPricing) {
            $('#waktu_selesai_preview').val('-');
            return;
        }

        const mulai = new Date(waktuMulai);
        mulai.setHours(mulai.getHours() + durasiTotal());

        const pad = n => String(n).padStart(2, '0');
        const formatted = pad(mulai.getDate()) + '/' + pad(mulai.getMonth() + 1) + '/' + mulai.getFullYear() +
            ' ' + pad(mulai.getHours()) + ':' + pad(mulai.getMinutes());

        $('#waktu_selesai_preview').val(formatted);
    }

    // ================= Handler waktu_mulai TUNGGAL (satu-satunya sumber kebenaran) =================
    $('#waktu_mulai').on('change', muatOpsiPaket);

    // ================= Cek Jadwal Realtime =================
    // Respon server hanya valid untuk data request yang persis sama.
    function tampilkanFeedbackJadwal($container, tipe, pesan) {
        const tampilan = {
            info: { kelas: 'text-info', ikon: 'fa-spinner fa-spin' },
            sukses: { kelas: 'text-success', ikon: 'fa-check-circle' },
            gagal: { kelas: 'text-danger', ikon: 'fa-exclamation-triangle' },
            bentrok: { kelas: 'text-danger', ikon: 'fa-times-circle' },
        }[tipe];

        const $pesan = $('<span></span>').addClass(tampilan.kelas);
        $pesan.append($('<i></i>').addClass(`fas ${tampilan.ikon} mr-1`));
        $pesan.append(document.createTextNode(pesan));
        $container.empty().append($pesan);
    }

    function checkJadwalRealtime() {
        const data = dataCekJadwal();
        invalidasiJadwal();

        if (!data) {
            return;
        }

        const requestToken = jadwalRequestToken;
        const identitasRequest = JSON.stringify(data);
        const $inputWaktu = $('#waktu_mulai');
        const $feedback = $('<div id="jadwal-feedback" class="mt-2"></div>')
            .css({ fontSize: '0.85rem', fontWeight: 600 });

        $inputWaktu.parent().append($feedback);
        tampilkanFeedbackJadwal($feedback, 'info', ' Mengecek ketersediaan jadwal...');

        jadwalRequestAktif = $.ajax({
            url: cekJadwalUrl,
            type: 'GET',
            data: data,
            success: function (res) {
                if (requestToken !== jadwalRequestToken) return;

                // Tangani perubahan form, termasuk perubahan yang belum memicu event.
                if (JSON.stringify(dataCekJadwal()) !== identitasRequest) {
                    invalidasiJadwal();
                    return;
                }

                if (res && res.tersedia === true) {
                    isJadwalAman = true;
                    jadwalTerverifikasi = identitasRequest;
                    tampilkanFeedbackJadwal($feedback, 'sukses', ' Jadwal tersedia dan aman digunakan.');
                    $inputWaktu.addClass('is-valid').removeClass('is-invalid');
                    return;
                }

                isJadwalAman = false;
                jadwalTerverifikasi = null;
                $inputWaktu.removeClass('is-valid');

                if (res && res.tersedia === false) {
                    tampilkanFeedbackJadwal(
                        $feedback,
                        'bentrok',
                        ' ' + (typeof res.pesan === 'string' ? res.pesan : 'Jadwal tidak tersedia.')
                    );
                    $inputWaktu.addClass('is-invalid');
                } else {
                    tampilkanFeedbackJadwal($feedback, 'gagal', ' Respons pengecekan jadwal tidak valid.');
                    $inputWaktu.removeClass('is-invalid');
                }
            },
            error: function (_xhr, status) {
                if (requestToken !== jadwalRequestToken || status === 'abort') return;

                isJadwalAman = false;
                jadwalTerverifikasi = null;
                tampilkanFeedbackJadwal($feedback, 'gagal', ' Gagal terhubung ke server.');
                $inputWaktu.removeClass('is-valid is-invalid');
            },
            complete: function () {
                if (requestToken === jadwalRequestToken) {
                    jadwalRequestAktif = null;
                }
            },
        });
    }

    // ================= Alert helper =================
    function tampilkanAlert(type, message) {
        const alertHtml = `
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${message}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>`;
        $('#alert-container').html(alertHtml);
        $('html, body').animate({ scrollTop: 0 }, 300);
    }

    // ================= Validasi sebelum tampilkan modal rincian =================
    function validasiForm() {
        if (!$('input[name="nama_pelanggan"]').val().trim()) {
            tampilkanAlert('danger', 'Nama pelanggan wajib diisi.');
            return false;
        }
        if (!$('#select_ruangan').val()) {
            tampilkanAlert('danger', 'Silakan pilih ruangan.');
            return false;
        }
        if (!$('#select_paket').val()) {
            tampilkanAlert('danger', 'Silakan pilih paket.');
            return false;
        }
        if (!selectedPricing) {
            tampilkanAlert('danger', 'Silakan pilih durasi & harga.');
            return false;
        }
        if (!$('#waktu_mulai').val()) {
            tampilkanAlert('danger', 'Silakan isi waktu mulai.');
            return false;
        }
        if (!jadwalAmanUntukPilihanAktif()) {
            tampilkanAlert('danger', 'Jadwal belum terverifikasi tersedia. Tunggu pengecekan selesai atau pilih waktu lain.');
            return false;
        }
        if (!$('#metode_pembayaran').val()) {
            tampilkanAlert('danger', 'Silakan pilih metode pembayaran (Tunai / QRIS).');
            return false;
        }
        return true;
    }

    // ================= Isi preview modal rincian =================
    function isiModalRincian() {
        const namaRuangan = $('#select_ruangan option:selected').text();
        const namaPaket   = $('#select_paket option:selected').text();
        const waktuMulaiRaw = $('#waktu_mulai').val();

        $('#rincian-kode-sewa').text('Akan digenerate otomatis setelah disimpan');
        $('#rincian-nama').text($('input[name="nama_pelanggan"]').val() || '-');
        $('#rincian-email').text($('input[name="email"]').val() || '-');
        $('#rincian-no-hp').text($('input[name="no_telp"]').val() || '-');
        $('#rincian-ruangan').text(namaRuangan);
        $('#rincian-paket').text(namaPaket);

        if (waktuMulaiRaw) {
            const d = new Date(waktuMulaiRaw);
            const pad = n => String(n).padStart(2, '0');
            $('#rincian-waktu-mulai').text(pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() +
                ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()));
        }

        $('#rincian-waktu-selesai').text($('#waktu_selesai_preview').val());
        $('#rincian-durasi').text(durasiTotal() + ' Jam');
        $('#rincian-tipe-hari').text(selectedPricing.tipe_hari);
        $('#rincian-total-harga').text('Rp ' + hargaTotal().toLocaleString('id-ID'));
        $('#rincian-grand-total').text('Rp ' + hargaTotal().toLocaleString('id-ID'));
        $('#detail-metode-bayar').text($('#metode_pembayaran').val());
    }

    let bookingSudahTersimpan = false;

    function resetRincianModalState() {
        bookingSudahTersimpan = false;
        $('#btn-selesai').addClass('d-none');
        $('#btn-cetak-struk').html('<i class="fas fa-print mr-1"></i> Cetak Struk').prop('disabled', false);
    }

    // ================= Tombol Buat Booking =================
    $('#btnBookingTanpaFnb').on('click', function () {
        if (!validasiForm()) return; 

        window.fnbState = null;
        resetRincianModalState();
        isiModalRincian();
        $('#modalDetailPesanan').modal('show');
    });

    window.fnbGetFormSnapshot = function () {
        const waktuMulaiRaw = $('#waktu_mulai').val();
        let waktuMulaiFormatted = '-';

        if (waktuMulaiRaw) {
            const d = new Date(waktuMulaiRaw);
            const pad = n => String(n).padStart(2, '0');
            waktuMulaiFormatted = pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() +
                ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
        }

        return {
            nama: $('input[name="nama_pelanggan"]').val() || '-',
            email: $('input[name="email"]').val() || '-',
            telp: $('input[name="no_telp"]').val() || '-',
            ruangan: $('#select_ruangan option:selected').text(),
            paket: $('#select_paket option:selected').text(),
            waktuMulai: waktuMulaiFormatted,
            waktuSelesai: $('#waktu_selesai_preview').val(),
            durasi: selectedPricing ? durasiTotal() : '-',
            tipeHari: selectedPricing ? labelTipeHari(selectedPricing.tipe_hari) : '-',
            totalHarga: hargaTotal(),
            sisaBayar: 0, 
            metodeBayar: $('#metode_pembayaran').val() || '-',
        };
    };

    $('#btnTambahFnb').on('click', function () {
        if (!validasiForm()) return;
        resetRincianModalState();
        window.fnbContext = 'booking-form';
        $('#modalFB').modal('show');
    });

    function triggerPrintStruk() {
        const iframe = document.getElementById('cetak-struk-iframe');
        if (iframe && iframe.contentWindow) {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        }
    }

    window.fnbSubmitOverride = function (btnCetak, fnbState) {
        if (bookingSudahTersimpan) {
            triggerPrintStruk();
            return;
        }

        if (!validasiForm()) {
            return;
        }

        if (typeof window.validasiRincianPembayaranSiap === 'function' && !window.validasiRincianPembayaranSiap()) {
            return;
        }

        const items = (fnbState && Array.isArray(fnbState.items)) ? fnbState.items : [];
        const originalText = btnCetak.html();
        btnCetak.html('<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...').prop('disabled', true);

        const payload = {
            _token: csrfToken,
            nama_pelanggan: $('input[name="nama_pelanggan"]').val(),
            no_telp: $('input[name="no_telp"]').val(),
            email: $('input[name="email"]').val(),
            ruangan: $('#select_ruangan').val(),
            paket: $('#select_paket').val(),
            id_penetapan_harga: $('#id_penetapan_harga').val(),
            jumlah_sesi: jumlahSesi,
            waktu_mulai: $('#waktu_mulai').val(),
            metode_pembayaran: $('#metode_pembayaran').val(),
            uang_diterima: (typeof window.getRincianUangDiterima === 'function') ? window.getRincianUangDiterima() : null,
            catatan: $('#catatan').val(),
            items: items,
        };

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: payload,
            success: function (response) {
                tampilkanAlert('success', 'Pesanan berhasil dibuat!');
                const pdfUrl = response.data.pdf_url;
                const iframe = document.getElementById('cetak-struk-iframe');

                btnCetak.html('<i class="fas fa-print mr-1"></i> Cetak Struk').prop('disabled', false);

                if (pdfUrl) {
                    iframe.onload = function () {
                        triggerPrintStruk();
                        $('#btn-selesai').removeClass('d-none');
                        $('#btn-cetak-struk').html('<i class="fas fa-print mr-1"></i> Cetak Ulang');
                    };
                    iframe.src = pdfUrl;
                }

                bookingSudahTersimpan = true;
                resetForm();
                window.fnbState = null;
            },
            error: function (xhr) {
                btnCetak.html(originalText).prop('disabled', false);

                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstError = Object.values(errors)[0][0];
                    tampilkanAlert('danger', firstError);
                } else {
                    tampilkanAlert('danger', 'Terjadi kesalahan saat menyimpan pesanan. Silakan coba lagi.');
                }
            }
        });
    };

    function resetForm() {
        paketRequestToken += 1;
        $('input[name="nama_pelanggan"]').val('');
        $('input[name="no_telp"]').val('');
        $('input[name="email"]').val('');
        $('#select_ruangan').val('');
        resetPaketDanDurasi('Pilih ruangan &amp; waktu mulai dahulu');
        $('#waktu_mulai').val('');
        $('.btn-payment-option').removeClass('active-payment');
        $('#metode_pembayaran').val('');
        $('#catatan').val('');
    }

});
</script>
@stop