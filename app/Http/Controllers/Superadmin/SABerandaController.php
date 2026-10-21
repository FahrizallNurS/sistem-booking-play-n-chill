<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use App\Models\TrTransaksi;
use App\Models\TrPos;
use App\Models\User;
use Carbon\Carbon;
use Exception;

class SABerandaController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /**
     * Hitung rentang waktu Periode Sekarang (Current) dan Periode Sebelumnya (Previous)
     */
    private function getPeriodRanges(Request $request): array
    {
        return $this->reports->analyticsComparisonRanges($request, 'bulanan');
    }

    /**
     * Membangun susunan label Sumbu X dan array data grafik (gabungan Booking + F&B)
     */
    private function buildChartData($curStart, $curEnd, $prevStart, $prevEnd, $periode): array
    {
        $labels = [];
        $currentSlots = [];
        $previousSlots = [];

        if ($periode === 'mingguan') {
            $labels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
            for ($i = 1; $i <= 7; $i++) {
                $currentSlots[$i] = 0;
                $previousSlots[$i] = 0;
            }
            $suggestedMax = 1000000;

        } elseif ($periode === 'bulanan') {
            $daysInMonth = $curStart->daysInMonth;
            for ($i = 1; $i <= $daysInMonth; $i++) {
                $labels[] = str_pad($i, 2, '0', STR_PAD_LEFT);
                $currentSlots[$i] = 0;
                $previousSlots[$i] = 0;
            }
            $suggestedMax = 1000000;

        } else {
            // Harian: Slot 24 jam kalender WIB (00:00 s/d 23:00)
            for ($h = 0; $h <= 23; $h++) {
                $labels[] = str_pad($h, 2, '0', STR_PAD_LEFT) . ':00';
                $currentSlots[$h] = 0;
                $previousSlots[$h] = 0;
            }
            $suggestedMax = 400000;
        }

        // Kueri Data Periode Sekarang
        $curBooking = $this->queryBookingData($curStart, $curEnd);
        $curPos     = $this->queryPosData($curStart, $curEnd);

        // Kueri Data Periode Sebelumnya
        $prevBooking = $this->queryBookingData($prevStart, $prevEnd);
        $prevPos     = $this->queryPosData($prevStart, $prevEnd);

        // Petakan transaksi ke dalam slot sumbu X
        $this->populateSlots($currentSlots, $curBooking, $curPos, $periode);
        $this->populateSlots($previousSlots, $prevBooking, $prevPos, $periode);

        // SESUDAH
        $currentValues  = array_values($currentSlots);
        $previousValues = array_values($previousSlots);
        $peakValue      = max(array_merge($currentValues, $previousValues, [0]));

        // Beri headroom 20% di atas nilai tertinggi, tapi jangan lebih kecil dari fallback dasar
        $dynamicMax = $peakValue > 0 ? (int) ceil($peakValue * 1.2) : $suggestedMax;

        return [
            'labels'       => $labels,
            'currentData'  => $currentValues,
            'previousData' => $previousValues,
            'suggestedMax' => max($dynamicMax, $suggestedMax > 400000 ? 0 : $suggestedMax), // fallback minimum tetap ada saat data kosong
        ];
        
    }

    private function queryBookingData($start, $end)
    {
        return $this->reports->bookingSalesQuery($start, $end)
            ->get(['total_harga', 'struk_created_at']);
    }

    private function queryPosData($start, $end)
    {
        return $this->reports->fnbSalesQuery($start, $end)
            ->get(['total_pos', 'struk_created_at']);
    }

    private function populateSlots(&$slots, $bookingData, $posData, $periode)
    {
        foreach ($bookingData as $row) {
            $dt  = Carbon::parse($row->struk_created_at);
            $key = $this->getSlotKey($dt, $periode);
            if (array_key_exists($key, $slots)) {
                $slots[$key] += (float) $row->total_harga;
            }
        }

        foreach ($posData as $row) {
            $dt  = Carbon::parse($row->struk_created_at);
            $key = $this->getSlotKey($dt, $periode);
            if (array_key_exists($key, $slots)) {
                $slots[$key] += (float) $row->total_pos;
            }
        }
    }

    private function getSlotKey(Carbon $dt, string $periode): int
    {
        if ($periode === 'mingguan') {
            return $dt->dayOfWeekIso; // 1 (Senin) .. 7 (Minggu)
        } elseif ($periode === 'bulanan') {
            return (int) $dt->format('j'); // 1 .. 31
        } else {
            return (int) $dt->format('G'); // 0 .. 23 (Jam tanpa leading zero)
        }
    }

    /**
     * Hitung persentase aman terhadap pembagian nol, dibulatkan ke integer.
     */
    private function safePercent(int|float $part, int|float $total): int
    {
        return $total > 0 ? (int) round($part / $total * 100) : 0;
    }

    /**
     * Bangun data 6 card analitik berdasarkan data transaksi asli pada rentang periode.
     * Setiap card mengembalikan array item ['label', 'value', 'percent', 'color'].
     */
    private function buildAnalysisCardsData($curStart, $curEnd, float $pendapatanBooking, float $pendapatanFnb): array
    {
        // ------------------------------------------------------------
        // 1. Analisis Pendapatan (Booking vs F&B) — basis nominal
        // ------------------------------------------------------------
        $totalPendapatan = $pendapatanBooking + $pendapatanFnb;
        $persenBooking    = $this->safePercent($pendapatanBooking, $totalPendapatan);
        $persenFnb        = $this->safePercent($pendapatanFnb, $totalPendapatan);

        $analisisPendapatan = [
            [
                'label'   => 'Booking',
                'value'   => 'Rp ' . number_format($pendapatanBooking, 0, ',', '.') . ' (' . $persenBooking . '%)',
                'percent' => $persenBooking,
                'color'   => 'primary',
            ],
            [
                'label'   => 'F&B',
                'value'   => 'Rp ' . number_format($pendapatanFnb, 0, ',', '.') . ' (' . $persenFnb . '%)',
                'percent' => $persenFnb,
                'color'   => 'success',
            ],
        ];


        $ruanganCounts = TrTransaksi::join('penetapan_harga', 'tr_transaksi.id_penetapan_harga', '=', 'penetapan_harga.id_penetapan_harga')
            ->join('ms_ruangan', 'penetapan_harga.id_ruangan', '=', 'ms_ruangan.id_ruangan')
            ->whereIn('tr_transaksi.id_transaksi', $this->reports->bookingSalesQuery($curStart, $curEnd)->select('id_transaksi'))
            ->selectRaw('ms_ruangan.kategori as kategori, COUNT(*) as total')
            ->groupBy('ms_ruangan.kategori')
            ->pluck('total', 'kategori');

        $privateCount  = (int) ($ruanganCounts['PRIVATE-ROOM'] ?? 0);
        $regularCount  = (int) ($ruanganCounts['REGULAR'] ?? 0);
        $totalRuangan  = $privateCount + $regularCount;
        $persenPrivate = $this->safePercent($privateCount, $totalRuangan);
        $persenRegular = $this->safePercent($regularCount, $totalRuangan);

        $produkLayanan = [
            [
                'label'   => 'Private Room',
                'value'   => $persenPrivate . '%',
                'percent' => $persenPrivate,
                'color'   => 'info',
            ],
            [
                'label'   => 'Regular',
                'value'   => $persenRegular . '%',
                'percent' => $persenRegular,
                'color'   => 'secondary',
            ],
        ];

        // ------------------------------------------------------------
        // 3. Produk F&B (Makanan vs Minuman) — basis qty terjual (tr_pos_detail.jumlah)
        // ------------------------------------------------------------
        $fnbQty = TrPos::join('tr_pos_detail', 'tr_pos.id_pos', '=', 'tr_pos_detail.id_pos')
            ->join('ms_produk', 'tr_pos_detail.id_produk', '=', 'ms_produk.id_produk')
            ->join('ms_sub_kategori_produk', 'ms_produk.ms_sub_kategori_produk_id_sub_kategori_produk', '=', 'ms_sub_kategori_produk.id_sub_kategori_produk')
            ->whereIn('tr_pos.id_pos', $this->reports->fnbSalesQuery($curStart, $curEnd)->select('id_pos'))
            ->selectRaw('ms_sub_kategori_produk.sub_kategori_produk as sub_kategori, SUM(tr_pos_detail.jumlah) as total_qty')
            ->groupBy('ms_sub_kategori_produk.sub_kategori_produk')
            ->pluck('total_qty', 'sub_kategori');

        $makananQty   = (int) ($fnbQty['Makanan ringan'] ?? 0) + (int) ($fnbQty['Makanan berat'] ?? 0);
        $minumanQty   = (int) ($fnbQty['Minuman'] ?? 0);
        $totalFnbQty  = $makananQty + $minumanQty;
        $persenMakanan = $this->safePercent($makananQty, $totalFnbQty);
        $persenMinuman = $this->safePercent($minumanQty, $totalFnbQty);

        $produkFnb = [
            [
                'label'   => 'Makanan',
                'value'   => $persenMakanan . '%',
                'percent' => $persenMakanan,
                'color'   => 'warning',
            ],
            [
                'label'   => 'Minuman',
                'value'   => $persenMinuman . '%',
                'percent' => $persenMinuman,
                'color'   => 'danger',
            ],
        ];

        // ------------------------------------------------------------
        // 4. Metode Pembayaran (QRIS vs Tunai) — gabungan tr_transaksi + tr_pos, basis jumlah transaksi
        // ------------------------------------------------------------
        $metodeBooking = $this->reports->bookingSalesQuery($curStart, $curEnd)
            ->selectRaw('metode_pembayaran, COUNT(*) as total')
            ->groupBy('metode_pembayaran')
            ->pluck('total', 'metode_pembayaran');

        $metodeFnb = $this->reports->fnbSalesQuery($curStart, $curEnd)
            ->selectRaw('metode_pembayaran, COUNT(*) as total')
            ->groupBy('metode_pembayaran')
            ->pluck('total', 'metode_pembayaran');

        $qrisCount   = (int) ($metodeBooking['QRIS'] ?? 0) + (int) ($metodeFnb['QRIS'] ?? 0);
        $tunaiCount  = (int) ($metodeBooking['TUNAI'] ?? 0) + (int) ($metodeFnb['TUNAI'] ?? 0);
        $totalMetode = $qrisCount + $tunaiCount;
        $persenQris  = $this->safePercent($qrisCount, $totalMetode);
        $persenTunai = $this->safePercent($tunaiCount, $totalMetode);

        $metodePembayaran = [
            [
                'label'   => 'QRIS',
                'value'   => $persenQris . '%',
                'percent' => $persenQris,
                'color'   => 'purple',
            ],
            [
                'label'   => 'Cash/Tunai',
                'value'   => $persenTunai . '%',
                'percent' => $persenTunai,
                'color'   => 'teal',
            ],
        ];

        // ------------------------------------------------------------
        // 5. Performa Kasir — gabungan jumlah booking + pos yang ditangani tiap admin, top 3
        //    Tidak difilter status: yang dihitung adalah beban penanganan, bukan revenue.
        // ------------------------------------------------------------
        $kasirBooking = $this->reports->bookingSalesQuery($curStart, $curEnd)
            ->selectRaw('id_admin, COUNT(*) as total')
            ->groupBy('id_admin')
            ->pluck('total', 'id_admin');

        $kasirPos = $this->reports->fnbSalesQuery($curStart, $curEnd)
            ->selectRaw('id_admin, COUNT(*) as total')
            ->groupBy('id_admin')
            ->pluck('total', 'id_admin');

        $kasirTotals = [];
        foreach ($kasirBooking as $idAdmin => $count) {
            $kasirTotals[$idAdmin] = ($kasirTotals[$idAdmin] ?? 0) + (int) $count;
        }
        foreach ($kasirPos as $idAdmin => $count) {
            $kasirTotals[$idAdmin] = ($kasirTotals[$idAdmin] ?? 0) + (int) $count;
        }

        arsort($kasirTotals);
        $topKasir      = array_slice($kasirTotals, 0, 3, true);
        $maxKasirCount = $topKasir ? max($topKasir) : 0;

        $kasirNames = $topKasir
            ? User::whereIn('id_pengguna', array_keys($topKasir))->pluck('nama_pengguna', 'id_pengguna')
            : collect();

        $performaKasir = [];
        foreach ($topKasir as $idAdmin => $count) {
            $performaKasir[] = [
                'label'   => $idAdmin ? ($kasirNames[$idAdmin] ?? ('Admin #' . $idAdmin)) : 'Tidak Teratribusi',
                'value'   => '(' . $count . ')',
                'percent' => $this->safePercent($count, $maxKasirCount),
                'color'   => 'danger',
            ];
        }

        // ------------------------------------------------------------
        // 6. Laporan Transaksi (Selesai vs Dibatalkan) — hanya dari tr_transaksi
        // ------------------------------------------------------------
        $selesaiCount = $this->reports->bookingSalesQuery($curStart, $curEnd)->count()
            + $this->reports->fnbSalesQuery($curStart, $curEnd)->count();
        // Tanpa timestamp pembatalan, tanggal record batal hanya catatan operasional.
        $dibatalkanCount = TrTransaksi::where('status_sewa', 'dibatalkan')
            ->whereBetween('created_at', [$curStart, $curEnd])->count()
            + TrPos::where('status_pesanan', 'Dibatalkan')
            ->whereBetween('created_at', [$curStart, $curEnd])->count();
        $totalStatus     = $selesaiCount + $dibatalkanCount;
        $persenSelesai   = $this->safePercent($selesaiCount, $totalStatus);
        $persenDibatalkan = $this->safePercent($dibatalkanCount, $totalStatus);

        $laporanTransaksi = [
            [
                'label'   => 'Lunas',
                'value'   => $selesaiCount . ' (' . $persenSelesai . '%)',
                'percent' => $persenSelesai,
                'color'   => 'success',
            ],
            [
                'label'   => 'Dibatalkan',
                'value'   => $dibatalkanCount . ' (' . $persenDibatalkan . '%)',
                'percent' => $persenDibatalkan,
                'color'   => 'danger',
            ],
        ];

        return compact(
            'analisisPendapatan',
            'produkLayanan',
            'produkFnb',
            'metodePembayaran',
            'performaKasir',
            'laporanTransaksi'
        );
    }

    public function index(Request $request)
    {
        [$curStart, $curEnd, $prevStart, $prevEnd, $periode] = $this->getPeriodRanges($request);

        $totals = $this->reports->salesTotals($curStart, $curEnd);
        $totalBookingCount = $totals['booking_count'];
        $totalFnbCount = $totals['fnb_count'];
        $bookingSelesaiCount = $totalBookingCount;
        $fnbLunasCount = $totalFnbCount;
        $pendapatanBooking = (float) $totals['booking_revenue'];
        $pendapatanFnb = (float) $totals['fnb_revenue'];

        $totalPendapatanVal    = $pendapatanBooking + $pendapatanFnb;
        $totalTransaksiBerhasil = $bookingSelesaiCount + $fnbLunasCount;
        $rataRataVal            = $totalTransaksiBerhasil > 0 ? round($totalPendapatanVal / $totalTransaksiBerhasil) : 0;

        $metricsData = [
            'total_pendapatan' => 'Rp ' . number_format($totalPendapatanVal, 0, ',', '.'),
            'total_booking'    => number_format($totalBookingCount, 0, ',', '.'),
            'total_fnb'        => number_format($totalFnbCount, 0, ',', '.'),
            'rata_rata'        => 'Rp ' . number_format($rataRataVal, 0, ',', '.'),
        ];

        // 2. Olah Data Grafik Pembanding
        $chartData = $this->buildChartData($curStart, $curEnd, $prevStart, $prevEnd, $periode);

        // 3. Olah Data 6 Card Analitik (data asli, bukan dummy)
        $analysisCardsData = $this->buildAnalysisCardsData($curStart, $curEnd, $pendapatanBooking, $pendapatanFnb);

        // 4. Respon AJAX jika dipanggil via Filter Form
        if ($request->ajax()) {
            $cardsHtml = [];
            foreach ($analysisCardsData as $key => $items) {
                $cardsHtml[$key] = view('superadmin.beranda-sa.partials.analysis-items', ['items' => $items])->render();
            }

            return response()->json([
                'success' => true,
                'data'    => [
                    'metrics' => $metricsData,
                    'chart'   => $chartData,
                    'cards'   => $cardsHtml,
                    'periode' => [
                        'start' => $curStart->translatedFormat('d M Y H:i'),
                        'end'   => $curEnd->translatedFormat('d M Y H:i'),
                    ]
                ],
                'message' => 'Data berhasil diperbarui'
            ]);
        }

        // 5. Render Web Biasa (Initial Load)
        return view('superadmin.beranda-sa.index', compact(
            'metricsData',
            'chartData',
            'analysisCardsData',
            'curStart',
            'curEnd',
            'periode'
        ));
    }
}