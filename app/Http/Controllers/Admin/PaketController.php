<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MsPaket;
use App\Models\MsRuangan;
use App\Models\MsSubKategoriPaket;
use App\Models\PenetapanHarga;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaketController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status', 'all');

        $query = MsPaket::latest();

        if ($status === 'active') {
            $query->where('is_active', 1);
        } elseif ($status === 'inactive') {
            $query->where('is_active', 0);
        }

        $pakets = $query->with([
            'subKategori',
            'penetapanHarga' => function ($q) {
                $q->currentPrices()->with('ruangan');
            },
        ])->get();

        // FIX: badge "punya transaksi" di halaman index harus mengecek SEMUA
        // penetapan harga milik paket (current + historical), bukan cuma yang
        // current. Kalau tidak, admin bisa lihat tombol "Hapus Permanen" untuk
        // paket yang sebenarnya punya transaksi di harga lama — baru ditolak
        // setelah submit, karena destroy() sudah benar mengecek semuanya.
        $paketIdsWithTransaksi = PenetapanHarga::whereIn('id_paket', $pakets->pluck('id_paket'))
            ->whereHas('transaksis')
            ->distinct()
            ->pluck('id_paket')
            ->flip();

        $pakets->each(function ($paket) use ($paketIdsWithTransaksi) {
            $paket->punya_transaksi = $paketIdsWithTransaksi->has($paket->id_paket);
        });

        return view('admin.paket.index', compact('pakets', 'status'));
    }

    public function create()
    {
        $ruangans = MsRuangan::where('is_active', 1)->get();
        $subKategoris = MsSubKategoriPaket::where('is_active', 1)->orderBy('nama_sub_kategori')->get();
        return view('admin.paket.create', compact('ruangans', 'subKategoris'));
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'nama_paket' => [
                'required',
                'string',
                'max:110', // sama dengan VARCHAR(110) di tabel ms_paket
                \Illuminate\Validation\Rule::unique('ms_paket', 'nama_paket')
                    ->where('is_active', 1)
            ],
            'id_sub_kategori_paket'  => 'required_without:sub_kategori_baru|nullable|exists:ms_sub_kategori_paket,id_sub_kategori_paket',
            'sub_kategori_baru'      => 'required_without:id_sub_kategori_paket|nullable|string|max:50',
            'deskripsi_paket'  => 'nullable|string|max:255', // VARCHAR(255)
            'maksimal_orang'   => 'required|integer|min:1',
            'is_active'        => 'required|in:0,1',
            'ruangan_ids'      => 'nullable|array',
            'ruangan_ids.*'    => 'exists:ms_ruangan,id_ruangan',
            'tipe_hari'        => 'nullable|in:harian,akhir_pekan,liburan',
            'durasi_jam'       => 'nullable|array',
            'durasi_jam.*'     => 'nullable|integer|min:1',
            'harga'            => 'nullable|array',
            'sku'              => 'nullable|array',
        ]);

        $validator->after(fn($v) => $this->validateMatrixCells($request, $v));
        $validator->validate();

        // FIX: seluruh proses (buat/pakai sub-kategori -> buat paket -> insert
        // banyak baris penetapan harga) dibungkus transaction. Kalau ada error
        // di tengah loop matrix, semuanya rollback, tidak ada state "setengah jalan".
        return DB::transaction(function () use ($request) {
            $idSubKategori = $this->resolveSubKategori($request);

            $paket = MsPaket::create([
                'nama_paket'      => $request->nama_paket,
                'ms_sub_kategori_paket_id_sub_kategori_paket' => $idSubKategori,
                'deskripsi_paket' => $request->deskripsi_paket,
                'maksimal_orang'  => $request->maksimal_orang,
                'is_active'       => $request->is_active,
            ]);

            $this->savePenetapanHargaMatrix($request, $paket->id_paket);

            return redirect()->route('admin.paket.index')
                ->with('success', 'Paket berhasil dibuat!');
        });
    }

    public function show($id)
    {
        $paket = MsPaket::with('penetapanHarga.ruangan')->findOrFail($id);
        return view('admin.paket.show', compact('paket'));
    }

    public function edit($id)
    {
        $paket = MsPaket::with([
            'penetapanHarga' => function ($q) {
                $q->currentPrices()->withCount('transaksis')->with('ruangan');
            }
        ])->findOrFail($id);

        // Urutkan supaya tabel mudah dibaca: ruangan -> tipe hari -> durasi.
        $urutanHari = ['harian' => 1, 'akhir_pekan' => 2, 'liburan' => 3];
        $rows = $paket->penetapanHarga
            ->sort(function ($a, $b) use ($urutanHari) {
                return strcmp($a->ruangan->nama_ruangan ?? '', $b->ruangan->nama_ruangan ?? '')
                    ?: (($urutanHari[$a->tipe_hari] ?? 9) <=> ($urutanHari[$b->tipe_hari] ?? 9))
                    ?: ($a->durasi_jam <=> $b->durasi_jam);
            })
            ->values();

        // Tandai baris yang punya versi lama (riwayat). Baris seperti ini tidak
        // boleh dihapus karena penghapusan akan "menghidupkan" harga lama lagi.
        $jumlahPerKombinasi = PenetapanHarga::where('id_paket', $paket->id_paket)
            ->get(['id_ruangan', 'tipe_hari', 'durasi_jam'])
            ->countBy(fn ($r) => $this->kombinasiKey($r->id_ruangan, $r->tipe_hari, $r->durasi_jam));

        $rows->each(function ($ph) use ($jumlahPerKombinasi) {
            $ph->punya_riwayat = ($jumlahPerKombinasi[$this->kombinasiKey($ph->id_ruangan, $ph->tipe_hari, $ph->durasi_jam)] ?? 1) > 1;
        });

        $paket->setRelation('penetapanHarga', $rows);

        $ruangans = MsRuangan::where('is_active', 1)->get();
        $subKategoris = MsSubKategoriPaket::where('is_active', 1)->orderBy('nama_sub_kategori')->get();

        return view('admin.paket.edit', compact('paket', 'ruangans', 'subKategoris'));
    }

    /**
     * SATU aksi simpan untuk halaman edit paket:
     *  - info paket
     *  - ubah harga baris yang ada   (harga_existing[id_penetapan_harga])
     *  - hapus baris harga           (hapus[])
     *  - tambah baris harga baru     (baru[n][...])
     *
     * Semua dijalankan dalam satu DB transaction: kalau ada yang gagal,
     * tidak ada yang tersimpan setengah jalan.
     *
     * ATURAN RIWAYAT HARGA (tidak boleh dilanggar):
     * baris penetapan_harga yang sudah dipakai transaksi TIDAK pernah di-update
     * atau dihapus. Perubahan harga dibuat sebagai baris versi baru
     * (id lebih besar -> otomatis jadi "harga berlaku" lewat scopeCurrentPrices).
     */
    public function update(Request $request, $id)
    {
        $paket = MsPaket::findOrFail($id);

        $rules = [
            'nama_paket' => [
                'required',
                'string',
                'max:110', // sama dengan VARCHAR(110) di tabel ms_paket
                \Illuminate\Validation\Rule::unique('ms_paket', 'nama_paket')
                    ->where('is_active', 1)
                    ->ignore($id, 'id_paket'),
            ],
            'id_sub_kategori_paket'  => 'required_without:sub_kategori_baru|nullable|exists:ms_sub_kategori_paket,id_sub_kategori_paket',
            'sub_kategori_baru'      => 'required_without:id_sub_kategori_paket|nullable|string|max:50',
            'deskripsi_paket' => 'nullable|string|max:255', // VARCHAR(255)
            'maksimal_orang'  => 'required|integer|min:1|max:32767',
            'is_active'       => 'required|in:0,1',

            'harga_existing'   => 'nullable|array',
            'harga_existing.*' => ['required', 'string', 'regex:' . self::REGEX_RUPIAH],
            'hapus'            => 'nullable|array',
            'hapus.*'          => 'integer',

            'baru'               => 'nullable|array',
            'baru.*.id_ruangan'  => 'required|exists:ms_ruangan,id_ruangan',
            'baru.*.tipe_hari'   => 'required|in:harian,akhir_pekan,liburan',
            'baru.*.durasi_jam'  => 'required|integer|min:1',
            'baru.*.harga'       => ['required', 'string', 'regex:' . self::REGEX_RUPIAH],
            'baru.*.sku'         => 'required|string|max:10',
        ];

        $messages = [
            'required'      => ':attribute wajib diisi.',
            'max.string'    => ':attribute maksimal :max karakter.',
            'integer'       => ':attribute harus berupa angka bulat.',
            'min.numeric'   => ':attribute minimal :min.',
            'regex'         => ':attribute harus berupa angka (contoh: 150.000).',
            'exists'        => ':attribute tidak valid.',
            'in'            => ':attribute tidak valid.',
            'nama_paket.unique' => 'Nama paket sudah dipakai paket aktif lain.',
        ];

        $attributes = [
            'nama_paket'            => 'Nama paket',
            'id_sub_kategori_paket' => 'Sub kategori',
            'sub_kategori_baru'     => 'Nama sub kategori baru',
            'deskripsi_paket'       => 'Deskripsi',
            'maksimal_orang'        => 'Maksimal orang',
            'is_active'             => 'Status',
        ];
        foreach (array_keys((array) $request->input('harga_existing', [])) as $rowId) {
            $attributes["harga_existing.$rowId"] = 'Harga';
        }
        foreach (array_keys((array) $request->input('baru', [])) as $i) {
            $no = (int) $i + 1;
            $attributes["baru.$i.id_ruangan"] = "Ruangan (baris baru #$no)";
            $attributes["baru.$i.tipe_hari"]  = "Tipe hari (baris baru #$no)";
            $attributes["baru.$i.durasi_jam"] = "Durasi (baris baru #$no)";
            $attributes["baru.$i.harga"]      = "Harga (baris baru #$no)";
            $attributes["baru.$i.sku"]        = "SKU (baris baru #$no)";
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, $messages, $attributes);

        // Baris harga yang sedang berlaku untuk paket ini (basis semua pengecekan).
        $currentRows = PenetapanHarga::currentPrices()
            ->where('id_paket', $paket->id_paket)
            ->get()
            ->keyBy('id_penetapan_harga');

        $validator->after(function ($v) use ($request, $currentRows, $paket) {
            $this->validateEditPerubahanHarga($request, $v, $currentRows, $paket);
        });

        $validator->validate();

        $hasil = DB::transaction(function () use ($request, $paket, $currentRows) {
            // Kunci baris paket supaya dua admin tidak menyimpan bersamaan.
            MsPaket::where('id_paket', $paket->id_paket)->lockForUpdate()->first();

            $idSubKategori = $this->resolveSubKategori($request);

            $paket->update([
                'nama_paket'      => $request->nama_paket,
                'ms_sub_kategori_paket_id_sub_kategori_paket' => $idSubKategori,
                'deskripsi_paket' => $request->deskripsi_paket,
                'maksimal_orang'  => $request->maksimal_orang,
                'is_active'       => $request->is_active,
            ]);

            $hapusIds = collect((array) $request->input('hapus', []))->map(fn ($v) => (int) $v)->all();
            $r = ['diubah' => 0, 'versi_baru' => 0, 'ditambah' => 0, 'dihapus' => 0];

            // 1) hapus
            foreach ($hapusIds as $rowId) {
                if ($row = $currentRows->get($rowId)) {
                    $row->delete();
                    $r['dihapus']++;
                }
            }

            // 2) ubah harga (lewati yang dihapus & yang tidak berubah)
            foreach ((array) $request->input('harga_existing', []) as $rowId => $hargaRaw) {
                $rowId = (int) $rowId;
                $row = $currentRows->get($rowId);
                if (!$row || in_array($rowId, $hapusIds, true)) {
                    continue;
                }

                $hargaBaru = $this->parseRupiah($hargaRaw);
                if ($hargaBaru === (int) $row->harga) {
                    continue; // tidak berubah -> jangan bikin versi baru
                }

                if ($row->transaksis()->exists()) {
                    PenetapanHarga::create([
                        'id_paket'   => $row->id_paket,
                        'id_ruangan' => $row->id_ruangan,
                        'tipe_hari'  => $row->tipe_hari,
                        'durasi_jam' => $row->durasi_jam,
                        'sku'        => $row->sku,
                        'harga'      => $hargaBaru,
                    ]);
                    $r['versi_baru']++;
                } else {
                    $row->update(['harga' => $hargaBaru]);
                    $r['diubah']++;
                }
            }

            // 3) tambah baris baru
            foreach ((array) $request->input('baru', []) as $b) {
                PenetapanHarga::create([
                    'id_paket'   => $paket->id_paket,
                    'id_ruangan' => $b['id_ruangan'],
                    'tipe_hari'  => $b['tipe_hari'],
                    'durasi_jam' => (int) $b['durasi_jam'],
                    'harga'      => $this->parseRupiah($b['harga']),
                    'sku'        => trim($b['sku']),
                ]);
                $r['ditambah']++;
            }

            return $r;
        });

        // Pesan hasil yang jelas, supaya admin tahu persis apa yang terjadi.
        $bagian = [];
        if ($hasil['diubah'])    $bagian[] = "{$hasil['diubah']} harga diubah";
        if ($hasil['versi_baru']) $bagian[] = "{$hasil['versi_baru']} harga disimpan sebagai versi baru (transaksi lama tetap memakai harga lama)";
        if ($hasil['ditambah'])  $bagian[] = "{$hasil['ditambah']} harga ditambahkan";
        if ($hasil['dihapus'])   $bagian[] = "{$hasil['dihapus']} harga dihapus";

        $pesan = 'Perubahan paket berhasil disimpan.';
        if ($bagian) {
            $pesan .= ' ' . ucfirst(implode(', ', $bagian)) . '.';
        }

        return redirect()->route('admin.paket.edit', $paket->id_paket)->with('success', $pesan);
    }

    public function storePenetapanHarga(Request $request, $id)
    {
        $paket = MsPaket::findOrFail($id);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'ruangan_ids'      => 'nullable|array',
            'ruangan_ids.*'    => 'exists:ms_ruangan,id_ruangan',
            'tipe_hari'        => 'nullable|in:harian,akhir_pekan,liburan',
            'durasi_jam'       => 'nullable|array',
            'durasi_jam.*'     => 'nullable|integer|min:1',
            'harga'            => 'nullable|array',
            'sku'              => 'nullable|array',
        ]);

        $validator->after(fn($v) => $this->validateMatrixCells($request, $v));
        $validator->validate();

        DB::transaction(function () use ($request, $paket) {
            $this->savePenetapanHargaMatrix($request, $paket->id_paket);
        });

        return redirect()->route('admin.paket.edit', $paket->id_paket)
            ->with('success', 'Penetapan harga berhasil disimpan!');
    }

    public function toggleAktif($id)
    {
        $paket = MsPaket::findOrFail($id);
        
        $newStatus = $paket->is_active == 1 ? 0 : 1;
        $paket->update(['is_active' => $newStatus]);
        
        $message = $newStatus == 1 
            ? 'Paket berhasil diaktifkan!' 
            : 'Paket berhasil dinonaktifkan!';

        return redirect()->route('admin.paket.index')
            ->with('success', $message);
    }

    public function activate($id)
    {
        $paket = MsPaket::findOrFail($id);
        
        $paket->update(['is_active' => 1]);

        return redirect()->route('admin.paket.index')
            ->with('success', 'Paket berhasil diaktifkan kembali!');
    }

    public function getRuanganByKategori($kategori)
    {
        $ruangans = MsRuangan::where('kategori', $kategori)
            ->where('is_active', 1)
            ->get(['id_ruangan', 'nama_ruangan']);
        return response()->json($ruangans);
    }

    public function destroy($id){

        $paket = MsPaket::findOrFail($id);
        $punya_transaksi = $paket->penetapanHarga()
        ->whereHas('transaksis')
        ->exists();

         if ($punya_transaksi) {
            return back()->with('error', 'Paket tidak dapat dihapus karena memiliki data transaksi.');
        }

        $paket->penetapanHarga()->delete();
        $paket->delete();
            return redirect()->route('admin.paket.index')
                ->with('success', 'Paket berhasil dihapus!');

    }
    
    public function destroyPenetapan($id)
    {
        $penetapan = PenetapanHarga::findOrFail($id);
        if ($penetapan->transaksis()->exists()) {
            return back()->with('error', 'Penetapan harga tidak dapat dihapus karena sudah ada transaksi terkait.');
        }
        
        $penetapan->delete();
        
        return back()->with('success', 'Penetapan harga berhasil dihapus!');
    }

    // FIX 1: UPDATE HARGA INLINE (SILENT INSERT JIKA ADA TRANSAKSI)
    public function updatePenetapanInline(Request $request, $id)
    {
        $penetapan = PenetapanHarga::findOrFail($id);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'harga' => 'required|string',
        ]);
        $validator->validateWithBag('editHarga'); // <-- bag terpisah
        $validated = $validator->validated();

        $harga = (int) str_replace('.', '', $validated['harga']);

        if ($penetapan->transaksis()->exists()) {
            PenetapanHarga::create([
                'id_paket'   => $penetapan->id_paket,
                'id_ruangan' => $penetapan->id_ruangan,
                'tipe_hari'  => $penetapan->tipe_hari,
                'durasi_jam' => $penetapan->durasi_jam,
                'sku'        => $penetapan->sku,
                'harga'      => $harga,
            ]);
        } else {
            $penetapan->update(['harga' => $harga]);
        }

        return back()->with('success', 'Harga berhasil diupdate!');
    }

    // FIX 2: METHOD BARU UNTUK MODAL TAMBAH
    public function storePenetapanModal(Request $request, $id)
    {
        $paket = MsPaket::findOrFail($id);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'id_ruangan' => 'required|exists:ms_ruangan,id_ruangan',
            'tipe_hari'  => 'required|in:harian,akhir_pekan,liburan',
            'durasi_jam' => 'required|integer|min:1',
            'harga'      => 'required|string',
            'sku'        => 'required|string|max:10',
        ]);
        $validator->validateWithBag('tambahHarga'); // <-- bag terpisah
        $validated = $validator->validated();

        $harga = (int) str_replace('.', '', $validated['harga']);
        $sku = trim($validated['sku']);

        $kombinasiAda = PenetapanHarga::currentPrices()
            ->where('id_paket', $paket->id_paket)
            ->where('id_ruangan', $validated['id_ruangan'])
            ->where('tipe_hari', $validated['tipe_hari'])
            ->where('durasi_jam', $validated['durasi_jam'])
            ->exists();

        if ($kombinasiAda) {
            return back()
                ->withErrors(['kombinasi' => 'Kombinasi Ruangan, Hari, dan Durasi ini sudah ada. Silakan gunakan tombol Edit pada tabel.'], 'tambahHarga')
                ->withInput();
        }

        $skuBentrok = PenetapanHarga::currentPrices()->where('sku', $sku)->exists();
        if ($skuBentrok) {
            return back()
                ->withErrors(['sku' => "SKU \"{$sku}\" sudah dipakai di sistem. Gunakan SKU lain."], 'tambahHarga')
                ->withInput();
        }

        PenetapanHarga::create([
            'id_paket'   => $paket->id_paket,
            'id_ruangan' => $validated['id_ruangan'],
            'tipe_hari'  => $validated['tipe_hari'],
            'durasi_jam' => $validated['durasi_jam'],
            'harga'      => $harga,
            'sku'        => $sku,
        ]);

        return back()->with('success', 'Penetapan harga baru berhasil ditambahkan!');
    }


    private function resolveSubKategori(Request $request): int
    {
        if ($request->filled('sub_kategori_baru')) {
            $nama = trim($request->sub_kategori_baru);

            $existing = MsSubKategoriPaket::whereRaw('LOWER(nama_sub_kategori) = ?', [mb_strtolower($nama)])
                ->first();

            if ($existing) {
                if (!$existing->is_active) {
                    $existing->update(['is_active' => 1]);
                }
                return $existing->id_sub_kategori_paket;
            }

            $subKategori = MsSubKategoriPaket::create([
                'nama_sub_kategori' => $nama,
                'is_active'         => 1,
            ]);

            return $subKategori->id_sub_kategori_paket;
        }

        return (int) $request->id_sub_kategori_paket;
    }

    private function validateMatrixCells(Request $request, $validator): void
{
    if (!$request->ruangan_ids || !$request->durasi_jam || !$request->tipe_hari) {
        return;
    }

    $durasiList = array_unique(array_filter($request->durasi_jam));
    $skusInRequest = [];

    foreach ($request->ruangan_ids as $ruanganId) {
        foreach ($durasiList as $durasi) {
            $hargaRaw = $request->input("harga.$ruanganId.$durasi");
            if ($hargaRaw === null || $hargaRaw === '') {
                continue; // sel memang dikosongkan, dilewati
            }

            $field = "sku.$ruanganId.$durasi";
            $sku = trim((string) $request->input($field));

            if ($sku === '') {
                $validator->errors()->add($field, "SKU wajib diisi (ada harga untuk durasi {$durasi} jam).");
                continue;
            }

            if (mb_strlen($sku) > 10) {
                $validator->errors()->add($field, 'SKU maksimal 10 karakter.');
                continue;
            }

            if (isset($skusInRequest[$sku])) {
                $validator->errors()->add($field, "SKU \"{$sku}\" dipakai lebih dari sekali di form ini.");
                continue;
            }

            $skusInRequest[$sku] = true;
        }
    }

    if (!empty($skusInRequest)) {
        $clashes = PenetapanHarga::whereIn('sku', array_keys($skusInRequest))
            ->pluck('sku')
            ->unique();

        foreach ($clashes as $clashSku) {
            $validator->errors()->add('sku_conflict', "SKU \"{$clashSku}\" sudah dipakai di sistem, gunakan SKU lain.");
        }
    }
}
    private function savePenetapanHargaMatrix(Request $request, int $idPaket): void
    {
        if (!$request->ruangan_ids || !$request->durasi_jam || !$request->tipe_hari) {
            return;
        }

        $durasiList = array_unique(array_filter($request->durasi_jam));

        foreach ($request->ruangan_ids as $ruanganId) {
            foreach ($durasiList as $durasi) {
                $hargaRaw = $request->input("harga.$ruanganId.$durasi");
                if ($hargaRaw === null || $hargaRaw === '') {
                    continue;
                }

                $harga = (int) str_replace('.', '', $hargaRaw);
                $sku   = trim((string) $request->input("sku.$ruanganId.$durasi"));

                PenetapanHarga::create([
                    'id_ruangan' => $ruanganId,
                    'id_paket'   => $idPaket,
                    'tipe_hari'  => $request->tipe_hari,
                    'durasi_jam' => $durasi,
                    'harga'      => $harga,
                    'sku'        => $sku,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------
    // Helper untuk update() satu-halaman
    // ------------------------------------------------------------------

    /** Angka rupiah: "150000" atau "150.000" (titik hanya sebagai pemisah ribuan). */
    private const REGEX_RUPIAH = '/^(\d{1,3}(\.\d{3})+|\d+)$/';

    private function parseRupiah($raw): int
    {
        return (int) str_replace('.', '', (string) $raw);
    }

    private function kombinasiKey($idRuangan, $tipeHari, $durasi): string
    {
        return $idRuangan . '|' . $tipeHari . '|' . (int) $durasi;
    }

    /**
     * Pengecekan yang butuh data DB. Semua error ditempelkan ke key field
     * (harga_existing.{id} / baru.{i}.{field}) supaya muncul tepat di baris
     * yang bermasalah pada halaman edit.
     */
    private function validateEditPerubahanHarga(Request $request, $v, $currentRows, MsPaket $paket): void
    {
        $hapusIds = collect((array) $request->input('hapus', []))->map(fn ($x) => (int) $x)->unique()->values();

        // Nominal harus masuk akal (lebih dari 0, tidak melebihi batas kolom INT).
        $cekNominal = function ($raw, string $key) use ($v) {
            if (!is_string($raw) || !preg_match(self::REGEX_RUPIAH, $raw)) {
                return; // sudah ditangani aturan regex di atas
            }
            $n = $this->parseRupiah($raw);
            if ($n <= 0) {
                $v->errors()->add($key, 'Harga harus lebih dari 0.');
            } elseif ($n > 999999999) {
                $v->errors()->add($key, 'Harga terlalu besar (maksimal 999.999.999).');
            }
        };
        foreach ((array) $request->input('harga_existing', []) as $rowId => $raw) {
            $cekNominal($raw, "harga_existing.$rowId");
        }
        foreach ((array) $request->input('baru', []) as $i => $b) {
            $cekNominal($b['harga'] ?? null, "baru.$i.harga");
        }

        // Baris yang dikirim harus benar-benar baris harga aktif milik paket ini.
        // Kalau tidak, halaman sudah basi (mis. admin lain mengubah harga).
        $basi = false;
        foreach (array_keys((array) $request->input('harga_existing', [])) as $rowId) {
            if (!$currentRows->has((int) $rowId)) {
                $basi = true;
            }
        }
        foreach ($hapusIds as $rowId) {
            if (!$currentRows->has($rowId)) {
                $basi = true;
            }
        }
        if ($basi) {
            $v->errors()->add('harga_basi', 'Data harga paket ini sudah berubah sejak halaman dibuka (mungkin diubah admin lain). Muat ulang halaman, lalu ulangi perubahan Anda.');
            return;
        }

        // Aturan hapus: tidak boleh jika dipakai transaksi atau punya versi lama.
        foreach ($hapusIds as $rowId) {
            $row = $currentRows->get($rowId);
            $key = "harga_existing.$rowId";

            if ($row->transaksis()->exists()) {
                $v->errors()->add($key, 'Harga ini sudah dipakai transaksi sehingga tidak dapat dihapus.');
                continue;
            }

            $punyaRiwayat = PenetapanHarga::where('id_paket', $row->id_paket)
                ->where('id_ruangan', $row->id_ruangan)
                ->where('tipe_hari', $row->tipe_hari)
                ->where('durasi_jam', $row->durasi_jam)
                ->where('id_penetapan_harga', '<', $row->id_penetapan_harga)
                ->exists();

            if ($punyaRiwayat) {
                $v->errors()->add($key, 'Harga ini punya riwayat versi lama; jika dihapus, harga lama akan aktif kembali. Ubah nominalnya saja.');
            }
        }

        // Baris baru: tidak boleh kembar kombinasi / SKU.
        $baru = (array) $request->input('baru', []);
        if (!$baru) {
            return;
        }

        // Kombinasi yang sudah ada (di luar yang sedang dihapus pada request ini).
        $kombinasiAda = [];
        foreach ($currentRows as $rowId => $row) {
            if ($hapusIds->contains((int) $rowId)) {
                continue;
            }
            $kombinasiAda[$this->kombinasiKey($row->id_ruangan, $row->tipe_hari, $row->durasi_jam)] = true;
        }

        $skuTerpakai = PenetapanHarga::whereNotNull('sku')
            ->whereNotIn('id_penetapan_harga', $hapusIds->all())
            ->pluck('sku')
            ->map(fn ($s) => mb_strtolower(trim($s)))
            ->flip();

        $kombinasiRequest = [];
        $skuRequest = [];

        foreach ($baru as $i => $b) {
            $key = $this->kombinasiKey($b['id_ruangan'] ?? '', $b['tipe_hari'] ?? '', $b['durasi_jam'] ?? 0);

            if (isset($kombinasiAda[$key])) {
                $v->errors()->add("baru.$i.durasi_jam", 'Kombinasi ruangan, tipe hari, dan durasi ini sudah ada di tabel. Ubah harganya langsung pada baris yang ada.');
            } elseif (isset($kombinasiRequest[$key])) {
                $v->errors()->add("baru.$i.durasi_jam", 'Kombinasi ini dobel dengan baris baru lain di form.');
            }
            $kombinasiRequest[$key] = true;

            $sku = mb_strtolower(trim((string) ($b['sku'] ?? '')));
            if ($sku !== '') {
                if ($skuTerpakai->has($sku)) {
                    $v->errors()->add("baru.$i.sku", "SKU \"" . trim($b['sku']) . "\" sudah dipakai di sistem. Gunakan SKU lain.");
                } elseif (isset($skuRequest[$sku])) {
                    $v->errors()->add("baru.$i.sku", "SKU \"" . trim($b['sku']) . "\" dipakai lebih dari sekali di form ini.");
                }
                $skuRequest[$sku] = true;
            }
        }
    }

}