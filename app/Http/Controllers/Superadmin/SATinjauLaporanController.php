<?php

namespace App\Http\Controllers\Superadmin;

use App\Exports\TransaksiExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class SATinjauLaporanController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    private function reportData(Request $request): array
    {
        // Default sama dengan Admin; filter dan data dihitung oleh service yang sama.
        return $this->reports->build($request->query(), 'harian');
    }

    public function index(Request $request)
    {
        $data = $this->reportData($request);
        $data['transaksisPaged'] = $this->reports->paginate(
            $data['transaksis'],
            (int) $request->query('page', 1),
            $request->url(),
            $request->query()
        );
        $data['admins'] = User::where('role', 'admin')
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna']);
        $data['totalPelanggan'] = User::where('role', 'pelanggan')->count();
        $data['totalAdmin'] = User::where('role', 'admin')->count();

        if ($request->ajax() && $request->has('page')) {
            return response()->json([
                'html' => view('superadmin.laporan-sa.partials.table-rows', [
                    'transaksis' => $data['transaksisPaged'],
                ])->render(),
                'pagination' => view('superadmin.laporan-sa.partials.pagination-links', [
                    'transaksisPaged' => $data['transaksisPaged'],
                ])->render(),
                'modals' => view('superadmin.laporan-sa.partials.modal-items', [
                    'transaksis' => $data['transaksisPaged'],
                ])->render(),
                'info' => sprintf(
                    'Menampilkan %s hingga %s dari %s entri',
                    $data['transaksisPaged']->firstItem() ?? 0,
                    $data['transaksisPaged']->lastItem() ?? 0,
                    $data['transaksisPaged']->total()
                ),
            ]);
        }

        return view('superadmin.laporan-sa.index', $data);
    }

    public function exportExcel(Request $request)
    {
        $data = $this->reportData($request);
        $filename = 'Laporan_Transaksi_' . $data['start']->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new TransaksiExport($this->reports->flatten($data['transaksis'])),
            $filename
        );
    }

    public function exportPdf(Request $request)
    {
        $data = $this->reportData($request);
        $data['rows'] = $this->reports->pdfRows(
            $this->reports->flatten($data['transaksis'])
        );
        $data['tanggalCetak'] = now('Asia/Jakarta')->translatedFormat('d F Y H:i');
        $data['admin'] = $request->user()->nama_pengguna;

        $pdf = Pdf::loadView('superadmin.laporan-sa.pdf', $data)->setPaper('a4', 'landscape');
        $filename = 'Laporan_Transaksi_' . $data['start']->format('Y-m-d') . '.pdf';

        return $pdf->download($filename);
    }
}
