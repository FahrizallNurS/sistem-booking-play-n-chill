<?php

namespace App\Http\Controllers\Admin;

use App\Exports\TransaksiExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class LaporanController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    private function reportData(Request $request): array
    {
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

        if ($request->ajax() && $request->has('page')) {
            return response()->json([
                'html' => view('admin.laporan.partials.table-rows', [
                    'transaksis' => $data['transaksisPaged'],
                    'jenisTransaksi' => $data['jenisTransaksi'],
                ])->render(),
                'pagination' => view('admin.laporan.partials.pagination-links', [
                    'transaksisPaged' => $data['transaksisPaged'],
                ])->render(),
                'modals' => view('admin.laporan.partials.modal-items', [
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

        return view('admin.laporan.index', $data);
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

        $pdf = Pdf::loadView('admin.laporan.pdf', $data)->setPaper('a4', 'landscape');
        $filename = 'Laporan_Transaksi_' . $data['start']->format('Y-m-d') . '.pdf';

        return $pdf->download($filename);
    }
}
