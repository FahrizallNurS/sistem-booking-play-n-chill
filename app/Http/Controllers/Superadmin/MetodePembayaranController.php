<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use App\Models\TrTransaksi;
use App\Models\TrPos;

class MetodePembayaranController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request)
    {
        [$start, $end, $periode] = $this->reports->analyticsDateRange($request, 'harian');
        $jenisFilter = strtolower((string) $request->input('jenis', 'semua'));
        if (!in_array($jenisFilter, ['semua', 'qris', 'tunai'], true)) {
            abort(422, 'Metode pembayaran tidak valid.');
        }

        $booking = $this->reports->bookingSalesQuery($start, $end)
            ->get(['total_harga', 'struk_created_at', 'metode_pembayaran']);
        $fnb = $this->reports->fnbSalesQuery($start, $end)
            ->get(['total_pos', 'struk_created_at', 'metode_pembayaran']);

        $rows = collect();
        foreach ($booking as $t) {
            $rows->push((object) [
                'method' => strtoupper(trim((string) $t->metode_pembayaran)),
                'amount' => (int) $t->total_harga,
                'timestamp' => $t->struk_created_at,
            ]);
        }
        foreach ($fnb as $t) {
            $rows->push((object) [
                'method' => strtoupper(trim((string) $t->metode_pembayaran)),
                'amount' => (int) $t->total_pos,
                'timestamp' => $t->struk_created_at,
            ]);
        }

        if ($jenisFilter !== 'semua') {
            $rows = $rows->filter(fn ($t) => $t->method === strtoupper($jenisFilter));
        }

        $stats = [
            'QRIS' => ['count' => 0, 'revenue' => 0],
            'TUNAI' => ['count' => 0, 'revenue' => 0],
            'LAINNYA' => ['count' => 0, 'revenue' => 0],
        ];
        foreach ($rows as $row) {
            $method = in_array($row->method, ['QRIS', 'TUNAI'], true) ? $row->method : 'LAINNYA';
            $stats[$method]['count']++;
            $stats[$method]['revenue'] += $row->amount;
        }

        $totalTrx = $rows->count();
        $totalRev = (int) $rows->sum('amount');
        $known = array_filter($stats, fn ($v, $k) => $k !== 'LAINNYA', ARRAY_FILTER_USE_BOTH);
        $mostUsedName = '-';
        $mostUsedTx = 0;
        $highestRevName = '-';
        $highestRevAmount = 0;
        foreach ($known as $m => $stat) {
            if ($stat['count'] > $mostUsedTx) {
                $mostUsedTx = $stat['count'];
                $mostUsedName = $m;
            }
            if ($stat['revenue'] > $highestRevAmount) {
                $highestRevAmount = $stat['revenue'];
                $highestRevName = $m;
            }
        }
        $summary = [
            'total_trx' => $totalTrx,
            'total_revenue' => $totalRev,
            'most_used_name' => $mostUsedName,
            'most_used_tx' => $mostUsedTx,
            'highest_rev_name' => $highestRevName,
            'highest_rev_amount' => $highestRevAmount,
        ];

        $tableData = [];
        foreach ($stats as $m => $stat) {
            if ($stat['count'] === 0 && $m === 'LAINNYA') continue;
            if ($stat['count'] === 0 && $jenisFilter !== 'semua') continue;
            $tableData[] = [
                'metode' => $m,
                'jml_trx' => $stat['count'],
                'persentase' => ($totalRev > 0 ? round($stat['revenue'] / $totalRev * 100, 1) : 0) . '%',
                'total_pendapatan' => $stat['revenue'],
            ];
        }

        $chartLabels = [];
        $slots = [];
        if ($periode === 'harian') {
            for ($h = 0; $h <= 23; $h++) {
                $key = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
                $chartLabels[] = $key . ':00';
                $slots[] = $key;
            }
        } else {
            foreach (CarbonPeriod::create($start, '1 day', $end) as $date) {
                $chartLabels[] = $periode === 'mingguan'
                    ? $date->locale('id')->translatedFormat('l')
                    : $date->format('d');
                $slots[] = $date->format('Y-m-d');
            }
        }

        $colors = ['QRIS' => '#0ea5e9', 'TUNAI' => '#22c55e'];
        $chartDatasets = [];
        $selectedMethods = $jenisFilter === 'semua' ? ['QRIS', 'TUNAI'] : [strtoupper($jenisFilter)];
        foreach ($selectedMethods as $method) {
            $values = array_fill_keys($slots, 0);
            foreach ($rows as $transaction) {
                if ($transaction->method !== $method) continue;
                $at = Carbon::parse($transaction->timestamp, 'Asia/Jakarta');
                $key = $periode === 'harian' ? $at->format('H') : $at->format('Y-m-d');
                if (array_key_exists($key, $values)) {
                    $values[$key] += $transaction->amount;
                }
            }
            $chartDatasets[] = [
                'label' => $method,
                'data' => array_values($values),
                'color' => $colors[$method],
            ];
        }

        if ($request->ajax()) {
            $tableHtml = '';
            foreach ($tableData as $idx => $row) {
                $tableHtml .= '<tr>'
                    . '<td class="py-3 text-muted" style="font-size: 13px;">' . ($idx + 1) . '</td>'
                    . '<td class="py-3 text-dark font-weight-bold" style="font-size: 13px;">' . e($row['metode']) . '</td>'
                    . '<td class="py-3 text-muted" style="font-size: 13px;">' . $row['jml_trx'] . '</td>'
                    . '<td class="py-3 text-muted" style="font-size: 13px;">' . $row['persentase'] . '</td>'
                    . '<td class="py-3 text-dark font-weight-bold" style="font-size: 13px;">Rp ' . number_format($row['total_pendapatan'], 0, ',', '.') . '</td>'
                    . '</tr>';
            }
            return response()->json([
                'success' => true,
                'labels' => $chartLabels,
                'datasets' => $chartDatasets,
                'html' => $tableHtml,
                'total' => count($tableData),
                'summary' => $summary,
            ]);
        }

        return view('superadmin.metode-pembayaran.index', compact(
            'chartLabels', 'chartDatasets', 'tableData', 'summary'
        ));
    }
}
