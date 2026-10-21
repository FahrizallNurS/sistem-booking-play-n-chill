<?php

namespace App\Services;

use App\Models\TrPos;
use App\Models\TrTransaksi;
use Carbon\CarbonImmutable;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sumber data bersama laporan penjualan Admin dan Superadmin.
 *
 * Penjualan = pembayaran lunas + struk diterbitkan. Status operasional
 * (booking selesai / pesanan disajikan) tidak menentukan tanggal penjualan.
 * Baris dibatalkan hanya sebagai catatan; tidak ikut pendapatan.
 *
 * PENTING: timestamp MySQL TIMESTAMP dibaca sesuai timezone sesi koneksi.
 * Pastikan timezone sesi database selaras dengan Asia/Jakarta pada deployment.
 */
class ReportService
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const VALID_PERIODS = ['harian', 'mingguan', 'bulanan'];
    private const VALID_KINDS = ['semua', 'booking', 'fnb'];
    private const VALID_STATUSES = ['', 'selesai', 'dibatalkan'];
    private const VALID_SOURCES = ['', 'Kasir', 'Online'];

    /**
     * Analytics share the same WIB calendar as the transaction report.
     * The end supplied to older chart controllers is the final *inclusive* second.
     * Query filters below convert it back to the half-open interval [start, end).
     *
     * @return array{Carbon, Carbon, string}
     */
    public function analyticsDateRange(Request $request, string $defaultPeriod = 'harian'): array
    {
        $period = (string) $request->input('periode', $defaultPeriod);
        $this->assertAllowed('periode', $period, self::VALID_PERIODS);

        // Existing date-range picker supplies e.g. "20 Oct 2026 - 22 Oct 2026".
        // Only analytics use this additional filter; standard reports use a single date.
        $range = (string) ($request->input('tanggal') ?: $request->input('rentang_tanggal', ''));
        if ($period === 'harian' && str_contains($range, ' - ')) {
            $parts = explode(' - ', $range);
            if (count($parts) !== 2) {
                throw ValidationException::withMessages(['tanggal' => 'Rentang tanggal tidak valid.']);
            }
            try {
                $start = CarbonImmutable::parse(trim($parts[0]), self::TIMEZONE)->startOfDay();
                $lastDay = CarbonImmutable::parse(trim($parts[1]), self::TIMEZONE)->startOfDay();
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['tanggal' => 'Rentang tanggal tidak valid.']);
            }
            if ($lastDay->lessThan($start)) {
                throw ValidationException::withMessages(['tanggal' => 'Rentang tanggal terbalik.']);
            }
            $endExclusive = $lastDay->addDay();
        } else {
            // Filter kosong dari form AJAX dianggap tidak diisi, bukan tanggal invalid.
            $periodFilters = array_filter($request->all(), static fn ($value) => $value !== null && $value !== '');
            [$start, $endExclusive] = $this->periodBounds($periodFilters, $period);
        }

        return [Carbon::instance($start), Carbon::instance($endExclusive->subSecond()), $period];
    }

    /**
     * The previous comparison uses a preceding period of equal calendar scope.
     * Monthly comparisons are full calendar months, not an arbitrary 30-day window.
     *
     * @return array{Carbon, Carbon, Carbon, Carbon, string}
     */
    public function analyticsComparisonRanges(Request $request, string $defaultPeriod = 'bulanan'): array
    {
        [$start, $end, $period] = $this->analyticsDateRange($request, $defaultPeriod);

        if ($period === 'bulanan') {
            $previousStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
            $previousEnd = $previousStart->copy()->endOfMonth()->setTime(23, 59, 59);
        } elseif ($period === 'mingguan') {
            $previousStart = $start->copy()->subWeek();
            $previousEnd = $end->copy()->subWeek();
        } else {
            $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
            $previousStart = $start->copy()->subDays($days);
            $previousEnd = $end->copy()->subDays($days);
        }

        return [$start, $end, $previousStart, $previousEnd, $period];
    }

    /**
     * A single SQL definition of a valid sale for all controllers.
     * Qualified columns make these scopes safe on joined aggregate queries.
     * Booking cancellation and F&B cancellation remain operational flags.
     *
     * @template T of EloquentBuilder|QueryBuilder
     * @param T $query
     * @return T
     */
    public function applyBookingSale($query, CarbonInterface $start, CarbonInterface $endInclusive)
    {
        return $this->saleScope($query, 'tr_transaksi', 'status_sewa', $start, $endInclusive);
    }

    /**
     * @template T of EloquentBuilder|QueryBuilder
     * @param T $query
     * @return T
     */
    public function applyFnbSale($query, CarbonInterface $start, CarbonInterface $endInclusive)
    {
        return $this->saleScope($query, 'tr_pos', 'status_pesanan', $start, $endInclusive);
    }

    /** @return EloquentBuilder<TrTransaksi> */
    public function bookingSalesQuery(CarbonInterface $start, CarbonInterface $endInclusive): EloquentBuilder
    {
        return $this->applyBookingSale(TrTransaksi::query(), $start, $endInclusive);
    }

    /** @return EloquentBuilder<TrPos> */
    public function fnbSalesQuery(CarbonInterface $start, CarbonInterface $endInclusive): EloquentBuilder
    {
        return $this->applyFnbSale(TrPos::query(), $start, $endInclusive);
    }

    private function saleScope($query, string $table, string $operationalStatus, CarbonInterface $start, CarbonInterface $endInclusive)
    {
        $endExclusive = $endInclusive->copy()->addSecond();

        return $query->where("{$table}.status_pembayaran", 'lunas')
            ->whereNotNull("{$table}.struk_created_at")
            ->where("{$table}.{$operationalStatus}", '!=', 'dibatalkan')
            ->where("{$table}.struk_created_at", '>=', $start->format('Y-m-d H:i:s'))
            ->where("{$table}.struk_created_at", '<', $endExclusive->format('Y-m-d H:i:s'));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, string $defaultPeriod = 'harian'): array
    {
        $periode = (string) ($filters['periode'] ?? $defaultPeriod);
        $jenisTransaksi = (string) ($filters['jenis_transaksi'] ?? 'semua');
        $statusTransaksi = (string) ($filters['status_transaksi'] ?? '');
        $sumber = (string) ($filters['sumber'] ?? '');
        $idAdmin = (string) ($filters['id_admin'] ?? '');

        $this->assertAllowed('periode', $periode, self::VALID_PERIODS);
        $this->assertAllowed('jenis_transaksi', $jenisTransaksi, self::VALID_KINDS);
        $this->assertAllowed('status_transaksi', $statusTransaksi, self::VALID_STATUSES);
        $this->assertAllowed('sumber', $sumber, self::VALID_SOURCES);

        if ($idAdmin !== '' && (!ctype_digit($idAdmin) || (int) $idAdmin < 1)) {
            throw ValidationException::withMessages(['id_admin' => 'Filter admin tidak valid.']);
        }

        [$start, $endExclusive] = $this->periodBounds($filters, $periode);

        $bookings = $this->bookings($start, $endExclusive, $sumber, $idAdmin);
        $fnb = $this->fnb($start, $endExclusive, $sumber, $idAdmin);

        if ($statusTransaksi !== '') {
            $bookings = $bookings->where('status_laporan', $statusTransaksi)->values();
            $fnb = $fnb->where('status_laporan', $statusTransaksi)->values();
        }

        if ($jenisTransaksi === 'booking') {
            $fnb = collect();
        } elseif ($jenisTransaksi === 'fnb') {
            $bookings = collect();
        }

        $transaksis = $bookings->concat($fnb)
            ->sortByDesc('tanggal_laporan')
            ->values();

        $bookingSelesai = $bookings->where('status_laporan', 'selesai')->count();
        $fnbSelesai = $fnb->where('status_laporan', 'selesai')->count();
        $bookingDibatalkan = $bookings->where('status_laporan', 'dibatalkan')->count();
        $fnbDibatalkan = $fnb->where('status_laporan', 'dibatalkan')->count();

        // Pakai nilai transaksi induk, bukan jumlah baris detail F&B.
        $pendapatanBooking = (int) $bookings->where('status_laporan', 'selesai')->sum('total_harga');
        $pendapatanFnb = (int) $fnb->where('status_laporan', 'selesai')->sum('total_pos');

        // Breakdown penjualan dihitung dari transaksi INDUK yang sama dengan
        // Total Penjualan. Bukan dari item F&B atau halaman pagination.
        $pendapatanMetode = ['QRIS' => 0, 'Cash' => 0];
        foreach ($bookings->concat($fnb) as $transaksi) {
            if ($transaksi->status_laporan !== 'selesai') {
                continue;
            }

            $metode = $transaksi->metode_pembayaran_laporan;
            if (array_key_exists($metode, $pendapatanMetode)) {
                $pendapatanMetode[$metode] += (int) (
                    $transaksi->jenis_laporan === 'Booking'
                        ? $transaksi->total_harga
                        : $transaksi->total_pos
                );
            }
        }

        $totalPendapatan = $pendapatanBooking + $pendapatanFnb;
        $selisihMetodePembayaran = $totalPendapatan - array_sum($pendapatanMetode);

        return [
            'transaksis' => $transaksis,
            'jenisTransaksi' => $jenisTransaksi,
            'statusTransaksi' => $statusTransaksi,
            'sumber' => $sumber,
            'idAdmin' => $idAdmin,
            'totalBooking' => $bookingSelesai,
            'totalFnb' => $fnbSelesai,
            // Nama key lama dipertahankan untuk kompatibilitas Blade tahap A.
            // "Selesai" di sini berarti penjualan FINAL, bukan selesai bermain/disajikan.
            'bookingSelesai' => $bookingSelesai,
            'fnbSelesai' => $fnbSelesai,
            'bookingDibatalkan' => $bookingDibatalkan,
            'fnbDibatalkan' => $fnbDibatalkan,
            'totalSelesai' => $bookingSelesai + $fnbSelesai,
            'totalDibatalkan' => $bookingDibatalkan + $fnbDibatalkan,
            'pendapatanBooking' => $pendapatanBooking,
            'pendapatanFnb' => $pendapatanFnb,
            'totalPendapatan' => $totalPendapatan,
            'pendapatanQris' => $pendapatanMetode['QRIS'],
            'pendapatanCash' => $pendapatanMetode['Cash'],
            'selisihMetodePembayaran' => $selisihMetodePembayaran,
            'periode' => $periode,
            'start' => $start,
            // Tampilan existing menganggap $end sebagai akhir INKLUSIF.
            'end' => $endExclusive->subMicrosecond(),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{CarbonImmutable, CarbonImmutable} [mulai inklusif, akhir eksklusif]
     */
    private function periodBounds(array $filters, string $periode): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);

        if ($periode === 'mingguan') {
            $minggu = (string) ($filters['minggu'] ?? $now->format('o-\WW'));
            if (!preg_match('/^(\d{4})-W(\d{2})$/', $minggu, $match)) {
                throw ValidationException::withMessages(['minggu' => 'Format minggu tidak valid.']);
            }
            $start = $now->setISODate((int) $match[1], (int) $match[2])->startOfWeek();
            if ($start->format('o-\WW') !== $minggu) {
                throw ValidationException::withMessages(['minggu' => 'Minggu tidak valid.']);
            }
            return [$start, $start->addWeek()];
        }

        if ($periode === 'bulanan') {
            $bulan = (string) ($filters['bulan'] ?? $now->format('Y-m'));
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
                throw ValidationException::withMessages(['bulan' => 'Format bulan tidak valid.']);
            }
            $start = $this->parseDate($bulan . '-01', 'bulan');
            return [$start, $start->addMonth()];
        }

        $tanggal = (string) ($filters['tanggal'] ?? $now->format('Y-m-d'));
        $start = $this->parseDate($tanggal, 'tanggal');
        return [$start, $start->addDay()];
    }

    private function parseDate(string $value, string $field): CarbonImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw ValidationException::withMessages([$field => 'Tanggal tidak valid.']);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);
        } catch (\Exception $e) {
            throw ValidationException::withMessages([$field => 'Tanggal tidak valid.']);
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([$field => 'Tanggal tidak valid.']);
        }

        return $date;
    }

    /** @param list<string> $allowed */
    private function assertAllowed(string $field, string $value, array $allowed): void
    {
        if (!in_array($value, $allowed, true)) {
            throw ValidationException::withMessages([$field => 'Pilihan filter tidak valid.']);
        }
    }

    private function bookings(
        CarbonImmutable $start,
        CarbonImmutable $endExclusive,
        string $sumber,
        string $idAdmin
    ): Collection {
        $query = TrTransaksi::with(['pengguna', 'admin', 'penetapanHarga.ruangan', 'penetapanHarga.paket'])
            ->where(function ($query) use ($start, $endExclusive) {
                $query->where(function ($sale) use ($start, $endExclusive) {
                    $this->applyBookingSale($sale, $start, $endExclusive->subSecond());
                })->orWhere(function ($cancelled) use ($start, $endExclusive) {
                    // Tanpa timestamp pembatalan, catatan batal memakai created_at.
                    // Ini bukan penjualan dan tidak masuk omzet.
                    $cancelled->where('status_sewa', 'dibatalkan');
                    $this->applyRange($cancelled, 'created_at', $start, $endExclusive);
                });
            });

        if ($sumber !== '') {
            $query->where('sumber_booking', $sumber);
        }
        if ($idAdmin !== '') {
            $query->where('id_admin', (int) $idAdmin);
        }

        return $query->get()->map(function (TrTransaksi $booking) {
            $isCancelled = $booking->status_sewa === 'dibatalkan';
            $booking->jenis_laporan = 'Booking';
            $booking->kode_transaksi = $booking->kode_sewa;
            $booking->kasir = $booking->admin?->nama_pengguna;
            $booking->status_laporan = $isCancelled ? 'dibatalkan' : 'selesai';
            $booking->metode_pembayaran_laporan = $this->paymentMethodLabel($booking->metode_pembayaran, $isCancelled);
            $booking->tanggal_laporan = $this->formatTimestamp(
                $isCancelled ? $booking->created_at : $booking->struk_created_at
            );
            return $booking;
        });
    }

    private function fnb(
        CarbonImmutable $start,
        CarbonImmutable $endExclusive,
        string $sumber,
        string $idAdmin
    ): Collection {
        $query = TrPos::with(['pengguna', 'admin', 'transaksi.penetapanHarga.ruangan', 'details.produk'])
            ->where(function ($query) use ($start, $endExclusive) {
                $query->where(function ($sale) use ($start, $endExclusive) {
                    $this->applyFnbSale($sale, $start, $endExclusive->subSecond());
                })->orWhere(function ($cancelled) use ($start, $endExclusive) {
                    $cancelled->where('status_pesanan', 'Dibatalkan');
                    $this->applyRange($cancelled, 'created_at', $start, $endExclusive);
                });
            });

        if ($sumber !== '') {
            $query->where('sumber_pesanan', $sumber);
        }
        if ($idAdmin !== '') {
            $query->where('id_admin', (int) $idAdmin);
        }

        return $query->get()->map(function (TrPos $pos) {
            $isCancelled = strtolower((string) $pos->status_pesanan) === 'dibatalkan';
            $pos->jenis_laporan = 'F&B';
            $pos->kode_transaksi = $pos->kode_pos;
            $pos->kasir = $pos->admin?->nama_pengguna;
            $pos->nama = $pos->nama_pelanggan;
            $pos->ruangan = $pos->transaksi?->penetapanHarga?->ruangan?->nama_ruangan ?? '-';
            $pos->status_sewa = strtolower((string) $pos->status_pesanan); // kompatibilitas tampilan lama
            $pos->status_laporan = $isCancelled ? 'dibatalkan' : 'selesai';
            $pos->metode_pembayaran_laporan = $this->paymentMethodLabel($pos->metode_pembayaran, $isCancelled);
            $pos->total_harga = $pos->total_pos; // kompatibilitas tabel Superadmin
            $pos->sumber_booking = $pos->sumber_pesanan;
            $pos->tanggal_laporan = $this->formatTimestamp(
                $isCancelled ? $pos->created_at : $pos->struk_created_at
            );
            $pos->waktu_mulai = $pos->tanggal_laporan; // kompatibilitas modal F&B lama
            $pos->items = $pos->details->map(fn ($detail) => (object) [
                'produk' => $detail->produk?->nama_produk ?? 'Produk dihapus',
                'harga' => $detail->harga_satuan,
                'jumlah' => $detail->jumlah,
                'subtotal' => $detail->subtotal,
            ]);
            return $pos;
        });
    }

    /**
     * Label tunggal untuk tabel, modal, PDF, dan Excel.
     * Pembatalan tidak menampilkan metode walaupun pernah tersimpan.
     */
    private function paymentMethodLabel(?string $method, bool $cancelled): string
    {
        if ($cancelled) {
            return '-';
        }

        return match (strtoupper(trim((string) $method))) {
            'QRIS' => 'QRIS',
            'TUNAI' => 'Cash',
            default => '-',
        };
    }

    /** Summary of all finalized sales for an analytics period, independent of chart pagination. */
    public function salesTotals(CarbonInterface $start, CarbonInterface $endInclusive): array
    {
        $booking = $this->bookingSalesQuery($start, $endInclusive);
        $fnb = $this->fnbSalesQuery($start, $endInclusive);

        return [
            'booking_count' => (clone $booking)->count(),
            'fnb_count' => (clone $fnb)->count(),
            'booking_revenue' => (int) (clone $booking)->sum('total_harga'),
            'fnb_revenue' => (int) (clone $fnb)->sum('total_pos'),
        ];
    }

    private function applyRange($query, string $column, CarbonImmutable $start, CarbonImmutable $endExclusive): void
    {
        $query->where($column, '>=', $start->format('Y-m-d H:i:s'))
            ->where($column, '<', $endExclusive->format('Y-m-d H:i:s'));
    }

    private function formatTimestamp($value): string
    {
        return CarbonImmutable::parse($value, self::TIMEZONE)->format('Y-m-d H:i:s');
    }

    public function paginate(Collection $transaksis, int $page, string $path, array $query): LengthAwarePaginator
    {
        $page = max(1, $page);
        $perPage = 10;

        return new LengthAwarePaginator(
            $transaksis->forPage($page, $perPage)->values(),
            $transaksis->count(),
            $perPage,
            $page,
            ['path' => $path, 'query' => $query]
        );
    }

    /**
     * Satu mapping untuk XLSX dan PDF agar keduanya memakai angka/tanggal yang sama.
     * F&B ditampilkan per produk, tetapi omzet tetap dijumlah dari nota induk.
     * @return list<array<string, mixed>>
     */
    public function flatten(Collection $transaksis): array
    {
        $rows = [];

        foreach ($transaksis as $t) {
            $base = [
                'kode_transaksi' => $t->kode_transaksi,
                'jenis_laporan' => $t->jenis_laporan,
                'tanggal_transaksi' => $t->status_laporan === 'selesai' ? $t->tanggal_laporan : null,
                'pelanggan' => $t->jenis_laporan === 'F&B'
                    ? ($t->nama_pelanggan ?: ($t->pengguna?->nama_pengguna ?? '-'))
                    : ($t->pengguna?->nama_pengguna ?? '-'),
                'kasir' => $t->kasir ?? '-',
                'metode_pembayaran' => $t->metode_pembayaran_laporan,
                'sumber_booking' => $t->sumber_booking ?? 'Kasir',
                'status_sewa' => $t->status_laporan,
            ];

            if ($t->jenis_laporan === 'Booking') {
                $rows[] = array_merge($base, [
                    'nama_produk' => $t->penetapanHarga?->paket?->nama_paket ?? 'Paket Terhapus',
                    'jumlah' => $t->durasi_total_jam,
                    'nominal_transaksi' => (int) $t->total_harga,
                ]);
                continue;
            }

            if ($t->items->isEmpty()) {
                $rows[] = array_merge($base, [
                    'nama_produk' => '-',
                    'jumlah' => '-',
                    'nominal_transaksi' => (int) $t->total_pos,
                ]);
                continue;
            }

            foreach ($t->items as $item) {
                $rows[] = array_merge($base, [
                    'nama_produk' => $item->produk,
                    'jumlah' => $item->jumlah,
                    'nominal_transaksi' => (int) $item->subtotal,
                ]);
            }
        }

        return $rows;
    }

    /** @param list<array<string, mixed>> $flatData */
    public function pdfRows(array $flatData): array
    {
        return array_map(static fn (array $item) => (object) [
            'kode_transaksi' => $item['kode_transaksi'],
            'jenis_laporan' => $item['jenis_laporan'],
            'pelanggan' => $item['pelanggan'],
            'kasir' => $item['kasir'],
            'produk' => $item['nama_produk'],
            'jumlah' => $item['jumlah'],
            'total' => $item['nominal_transaksi'],
            'metode' => $item['metode_pembayaran'],
            'sumber' => $item['sumber_booking'],
            'status' => $item['status_sewa'],
        ], $flatData);
    }
}
