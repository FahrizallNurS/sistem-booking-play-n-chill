<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use App\Models\User;
use App\Models\TrPos;
use App\Models\TrTransaksi;

class PenjualanKasirController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    // Palet warna khusus grafik pembanding (maks 5, samain sama warna asli halaman ini)
    private $colorPalette = ['#7c3aed', '#10b981', '#f59e0b', '#3b82f6', '#ef4444'];

    // =======================================================
    // HELPER: Rentang tanggal (sama seperti logic asli)
    // =======================================================
    private function getDateRange(Request $request): array
    {
        return $this->reports->analyticsDateRange($request, 'harian');
    }

    // =======================================================
    // HELPER: Sumbu label + slot kosong buat chart
    // =======================================================
    private function buildAxes($start, $end, $periode): array
    {
        $labels = [];
        $slots = [];

        if ($periode === 'harian') {
            for ($i = 0; $i <= 23; $i++) {
                $hour = str_pad($i, 2, '0', STR_PAD_LEFT);
                $labels[] = $hour . ':00';
                $slots[$hour] = 0;
            }
        } elseif ($periode === 'mingguan') {
            foreach (CarbonPeriod::create($start, '1 day', $end) as $date) {
                $labels[] = $date->locale('id')->translatedFormat('l');
                $slots[$date->format('Y-m-d')] = 0;
            }
        } else {
            foreach (CarbonPeriod::create($start, '1 day', $end) as $date) {
                $labels[] = $date->format('d');
                $slots[$date->format('Y-m-d')] = 0;
            }
        }

        return ['labels' => $labels, 'slots' => $slots];
    }

    private function resolveSlotKey($rawDate, $periode)
    {
        $dt = Carbon::parse($rawDate);
        return $periode === 'harian' ? $dt->format('H') : $dt->format('Y-m-d');
    }

    // =======================================================
    // HELPER: 1 dataset garis chart untuk 1 kasir
    // =======================================================
    private function fetchDatasetForKasir($kasirId, $start, $end, $periode, $colorIndex)
    {
        $kasir = (int) $kasirId === 0
            ? (object) ['nama_pengguna' => 'Tidak Teratribusi']
            : User::where('id_pengguna', $kasirId)->first();
        $namaKasir = $kasir?->nama_pengguna ?? ('Admin #' . $kasirId);

        $axes = $this->buildAxes($start, $end, $periode);
        $slots = $axes['slots'];

        $fnbQuery = $this->reports->fnbSalesQuery($start, $end);
        $bookingQuery = $this->reports->bookingSalesQuery($start, $end);
        if ((int) $kasirId === 0) {
            $fnbQuery->whereNull('id_admin');
            $bookingQuery->whereNull('id_admin');
        } else {
            $fnbQuery->where('id_admin', $kasirId);
            $bookingQuery->where('id_admin', $kasirId);
        }
        $transaksiPos = $fnbQuery->get(['total_pos', 'struk_created_at']);
        $transaksiBooking = $bookingQuery->get(['total_harga', 'struk_created_at']);

        foreach ($transaksiPos as $trx) {
            $key = $this->resolveSlotKey($trx->struk_created_at, $periode);
            if (array_key_exists($key, $slots)) {
                $slots[$key] += (float) $trx->total_pos;
            }
        }

        foreach ($transaksiBooking as $trx) {
            $key = $this->resolveSlotKey($trx->struk_created_at, $periode);
            if (array_key_exists($key, $slots)) {
                $slots[$key] += (float) $trx->total_harga;
            }
        }

        return [
            'id_kasir' => (int) $kasirId,
            'label'    => $namaKasir,
            'data'     => array_values($slots),
            'color'    => $this->colorPalette[$colorIndex % count($this->colorPalette)],
        ];
    }

    // =======================================================
    // HELPER: Pool kasir yang "tersedia" sesuai filter NAMA KASIR
    // (perannya sama seperti kategori/sub_kategori di Produk Layanan)
    // =======================================================
    private function getAvailableKasirs(Request $request)
    {
        [$start, $end] = $this->getDateRange($request);
        $kasirFilter = (string) $request->input('nama_kasir', 'semua');

        // Termasuk user yang dahulu menangani transaksi meski role kini berubah.
        $salesIds = $this->reports->bookingSalesQuery($start, $end)
            ->whereNotNull('id_admin')->distinct()->pluck('id_admin')
            ->concat($this->reports->fnbSalesQuery($start, $end)
                ->whereNotNull('id_admin')->distinct()->pluck('id_admin'))
            ->map(fn ($id) => (int) $id)->unique()->values();

        $kasirs = User::where('role', 'admin')
            ->orWhereIn('id_pengguna', $salesIds->all())
            ->get(['id_pengguna', 'nama_pengguna']);
        $knownIds = $kasirs->pluck('id_pengguna')->map(fn ($id) => (int) $id)->all();
        foreach ($salesIds as $id) {
            if (!in_array($id, $knownIds, true)) {
                $kasirs->push((object) [
                    'id_pengguna' => $id,
                    'nama_pengguna' => 'Admin #' . $id,
                ]);
            }
        }
        $kasirs->push((object) ['id_pengguna' => 0, 'nama_pengguna' => 'Tidak Teratribusi']);

        if ($kasirFilter !== 'semua') {
            $kasirs = $kasirs->filter(fn ($k) => (string) $k->id_pengguna === $kasirFilter)->values();
        }

        return $kasirs;
    }

    // =======================================================
    // HELPER: Tentukan kasir mana yang tampil di chart
    // =======================================================
    private function resolveKasirIds(Request $request, $start, $end, $availableKasirs): array
    {
        $availableIds = $availableKasirs->pluck('id_pengguna')->toArray();

        if ($request->has('kasir_ids')) {
            $raw = $request->input('kasir_ids', '');
            $ids = is_array($raw) ? $raw : explode(',', $raw);

            $filtered = array_values(array_unique(array_filter(
                array_map('intval', $ids),
                fn($id) => in_array($id, $availableIds)
            )));

            if (!empty($filtered)) {
                return $filtered;
            }
        }

        // Top 4 berdasarkan omzet penjualan yang sama dengan laporan.
        $revenuePerKasir = [];
        foreach ($availableIds as $id) {
            $booking = $this->reports->bookingSalesQuery($start, $end);
            $fnb = $this->reports->fnbSalesQuery($start, $end);
            if ((int) $id === 0) {
                $booking->whereNull('id_admin');
                $fnb->whereNull('id_admin');
            } else {
                $booking->where('id_admin', $id);
                $fnb->where('id_admin', $id);
            }
            $revenuePerKasir[$id] = (int) $booking->sum('total_harga') + (int) $fnb->sum('total_pos');
        }
        arsort($revenuePerKasir);
        return array_slice(array_keys($revenuePerKasir), 0, 4);
    }

    // =======================================================
    // HELPER: Data tabel, HANYA untuk kasir yang aktif di chart
    // =======================================================
    private function buildTableData(array $kasirIds, $start, $end): array
    {
        if (empty($kasirIds)) return [];

        $tableData = [];

        $posQuery = $this->reports->fnbSalesQuery($start, $end);
        $bookingQuery = $this->reports->bookingSalesQuery($start, $end);
        $ids = array_values(array_filter($kasirIds, fn ($id) => (int) $id !== 0));
        $includeUnattributed = in_array(0, array_map('intval', $kasirIds), true);
        $condition = function ($query) use ($ids, $includeUnattributed) {
            $query->where(function ($scope) use ($ids, $includeUnattributed) {
                if ($ids) {
                    $scope->whereIn('id_admin', $ids);
                }
                if ($includeUnattributed) {
                    $ids ? $scope->orWhereNull('id_admin') : $scope->whereNull('id_admin');
                }
            });
        };
        $condition($posQuery);
        $condition($bookingQuery);
        $transaksiPos = $posQuery->get();
        $transaksiBooking = $bookingQuery->get();

        // Urutan tabel ikut urutan kasirIds (= urutan dataset di chart)
        $kasirs = User::whereIn('id_pengguna', $kasirIds)->get()->keyBy('id_pengguna');

        foreach ($kasirIds as $id) {
            $namaKasir = (int) $id === 0
                ? 'Tidak Teratribusi'
                : ($kasirs[$id]->nama_pengguna ?? ('Admin #' . $id));

            $fnbKasir = (int) $id === 0
                ? $transaksiPos->whereNull('id_admin')->sum('total_pos')
                : $transaksiPos->where('id_admin', $id)->sum('total_pos');
            $bookingKasir = (int) $id === 0
                ? $transaksiBooking->whereNull('id_admin')->sum('total_harga')
                : $transaksiBooking->where('id_admin', $id)->sum('total_harga');
            $refundKasir = 0;

            if ($bookingKasir + $fnbKasir === 0) {
                continue;
            }

            $tableData[] = [
                'nama'    => $namaKasir,
                'booking' => $bookingKasir,
                'fnb'     => $fnbKasir,
                'refund'  => $refundKasir,
                'total'   => $bookingKasir + $fnbKasir - $refundKasir,
                'jumlah_transaksi' => (int) $id === 0
                    ? $transaksiBooking->whereNull('id_admin')->count()
                        + $transaksiPos->whereNull('id_admin')->count()
                    : $transaksiBooking->where('id_admin', $id)->count()
                        + $transaksiPos->where('id_admin', $id)->count(),
            ];
        }

        return $tableData;
    }

    private function renderTableRows(array $tableData): string
    {
        $html = '';
        foreach ($tableData as $idx => $row) {
            $html .= '<tr>';
            $html .= '<td class="px-4 text-muted py-3" style="font-size: 13px;">'.($idx + 1).'</td>';
            $html .= '<td class="text-dark py-3" style="font-size: 13px;">'.e($row['nama']).'</td>';
            $html .= '<td class="text-muted text-right py-3" style="font-size: 13px;">Rp '.number_format($row['booking'], 0, ',', '.').'</td>';
            $html .= '<td class="text-muted text-right py-3" style="font-size: 13px;">Rp '.number_format($row['fnb'], 0, ',', '.').'</td>';
            $html .= '<td class="text-muted text-right py-3" style="font-size: 13px;">Rp '.number_format($row['refund'], 0, ',', '.').'</td>';
            $html .= '<td class="text-dark font-weight-bold text-right py-3" style="font-size: 13px;">Rp '.number_format($row['total'], 0, ',', '.').'</td>';
            $html .= '</tr>';
        }
        return $html;
    }

    // =======================================================
    // MAIN
    // =======================================================
    public function index(Request $request)
    {
        [$start, $end, $periode] = $this->getDateRange($request);

        $availableKasirs = $this->getAvailableKasirs($request);
        $kasirDb = $availableKasirs->pluck('nama_pengguna', 'id_pengguna')->toArray();
        $kasirOptions = ['semua' => 'Semua Kasir'] + $kasirDb;

        // Handler AJAX: tambah 1 baris pembanding ke chart (dipanggil dari card "+")
        if ($request->ajax() && $request->has('add_kasir_id')) {
            $availableIds = $availableKasirs->pluck('id_pengguna')->toArray();
            if (!in_array((int) $request->add_kasir_id, $availableIds)) {
                return response()->json(['success' => false, 'message' => 'Kasir tidak tersedia untuk filter saat ini.']);
            }

            $dataset = $this->fetchDatasetForKasir($request->add_kasir_id, $start, $end, $periode, $request->color_index ?? 0);
            return response()->json(['success' => true, 'dataset' => $dataset]);
        }

        $kasirIds = $this->resolveKasirIds($request, $start, $end, $availableKasirs);

        $axes = $this->buildAxes($start, $end, $periode);
        $chartLabels = $axes['labels'];
        $chartDatasets = [];

        foreach ($kasirIds as $index => $id) {
            $dataset = $this->fetchDatasetForKasir($id, $start, $end, $periode, $index);
            if ($dataset) {
                $chartDatasets[] = $dataset;
            }
        }

        // Tabel total default mencakup semua kasir agar bisa direkonsiliasi
        // dengan Laporan Transaksi, meskipun grafik hanya menampilkan top 4.
        // Bila pengguna memilih dataset grafik secara eksplisit, tabel ikut pilihan itu.
        $tableKasirIds = $request->has('kasir_ids')
            ? $kasirIds
            : $availableKasirs->pluck('id_pengguna')->all();
        $tableData = $this->buildTableData($tableKasirIds, $start, $end);

        // Handler AJAX: submit filter (periode/tanggal/nama_kasir berubah)
        if ($request->ajax()) {
            return response()->json([
                'success'          => true,
                'labels'           => $chartLabels,
                'datasets'         => $chartDatasets,
                'availableKasirs'  => $availableKasirs->map(fn($k) => [
                    'id_pengguna'   => $k->id_pengguna,
                    'nama_pengguna' => $k->nama_pengguna,
                ])->values(),
                'html'             => $this->renderTableRows($tableData),
                'total'            => count($tableData),
            ]);
        }

        return view('superadmin.penjualan-kasir.index', compact(
            'chartLabels', 'chartDatasets', 'tableData', 'kasirOptions', 'availableKasirs'
        ));
    }
}