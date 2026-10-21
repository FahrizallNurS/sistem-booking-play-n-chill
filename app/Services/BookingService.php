<?php

namespace App\Services;

use App\Models\PenetapanHarga;
use App\Models\TrTransaksi;
use App\Models\TrPos;
use App\Models\TrPosDetail;
use App\Models\MsProduk;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\MsPengaturan;
use App\Services\Concerns\GeneratesStrukPdf;

class BookingService
{
    use GeneratesStrukPdf;

    public function createManualBooking(array $data): TrTransaksi
    {
        return DB::transaction(function () use ($data) {

            $ph = PenetapanHarga::where('id_penetapan_harga', $data['id_penetapan_harga'])
                ->where('id_ruangan', $data['id_ruangan'])
                ->where('id_paket', $data['id_paket'])
                ->currentPrices()
                ->first();

            if (!$ph) {
                throw ValidationException::withMessages([
                    'id_penetapan_harga' => 'Kombinasi ruangan, paket, dan harga tidak valid. Silakan pilih ulang.',
                ]);
            }

            $ph->loadMissing('paket');
            
            $jumlahSesi = filter_var(
                $data['jumlah_sesi'] ?? 1,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => TrTransaksi::MAX_JUMLAH_SESI,
                    ],
                ]
            );

            if ($jumlahSesi === false) {
                throw ValidationException::withMessages([
                    'jumlah_sesi' => 'Jumlah sesi harus antara 1 sampai '
                        . TrTransaksi::MAX_JUMLAH_SESI . '.',
                ]);
            }

            
            $calonTransaksi = new TrTransaksi([
                'id_penetapan_harga' => $ph->id_penetapan_harga,
                'jumlah_sesi' => $jumlahSesi,
            ]);

            $calonTransaksi->setRelation('penetapanHarga', $ph);

            $durasiTotalJam = $calonTransaksi->durasi_total_jam;

            $waktuMulai = Carbon::createFromFormat(
                'Y-m-d\TH:i',
                $data['waktu_mulai']
            );

            $waktuSelesai = $waktuMulai->copy()->addHours($durasiTotalJam);
            
            if ($ph->harga === null || (int) $ph->harga < 0) {
                throw ValidationException::withMessages([
                    'id_penetapan_harga' => 'Harga paket tidak valid.',
                ]);
            }

            $totalHargaBooking = (int) $ph->harga * $jumlahSesi;

            $noTelp = trim($data['no_telp'] ?? '');

            if ($noTelp !== '') {
                $user = User::firstOrCreate(
                    ['no_hp' => $noTelp],
                    [
                        'nama_pengguna' => $data['nama_pelanggan'],
                        'email'         => $data['email'] ?? null,
                        'role'          => 'pelanggan',
                    ]
                );
            } else {
                $user = User::create([
                    'nama_pengguna' => $data['nama_pelanggan'],
                    'email'         => $data['email'] ?? null,
                    'no_hp'         => null,
                    'role'          => 'pelanggan',
                ]);
            }

            $konflik = TrTransaksi::whereHas('penetapanHarga', function ($q) use ($ph) {
                    $q->where('id_ruangan', $ph->id_ruangan);
                })
                ->where('status_sewa', 'dikonfirmasi')
                ->where(function ($query) use ($waktuMulai, $waktuSelesai) {
                    $query->where('waktu_mulai', '<', $waktuSelesai)
                          ->where('waktu_selesai', '>', $waktuMulai);
                })
                ->lockForUpdate()
                ->exists();

            if ($konflik) {
                throw ValidationException::withMessages([
                    'waktu_mulai' => 'Ruangan sudah dibooking pada jam tersebut. Silakan pilih jam lain.',
                ]);
            }

            $kode = TrTransaksi::generateKodeSewa();

           $transaksi = TrTransaksi::create([
                'id_penetapan_harga' => $ph->id_penetapan_harga,
                'jumlah_sesi'        => $jumlahSesi,
                'id_pengguna'        => $user->id_pengguna,
                'id_admin'           => $data['id_admin'] ?? null,   // <-- baru
                'kode_sewa'          => $kode,
                'waktu_mulai'        => $waktuMulai,
                'waktu_selesai'      => $waktuSelesai,
                'total_harga'        => $totalHargaBooking,
                'opsi_pembayaran'    => 'full',
                'metode_pembayaran'  => $data['metode_pembayaran'],
                'jumlah_dp'          => null,
                'status_sewa'        => 'ditahan',
                'status_pembayaran'  => 'menunggu',
                'sisa_bayar'         => 0,
                'sumber_booking'     => 'Kasir',
                'catatan_pembayaran' => $data['catatan'] ?? null,
            ]);

            $this->finalisasiStruk(
                $transaksi,
                $data['items'] ?? [],
                $data['metode_pembayaran'],
                $data['dicetak_oleh'] ?? 'Admin',
                $data['id_admin'] ?? null,
                $data['uang_diterima'] ?? null

            );

            return $transaksi->fresh();
        });
    }

    public function finalisasiStruk(
        TrTransaksi $transaksi,
        array $itemsFnb,
        string $metodePembayaran,
        string $dicetakOleh,
        ?int $idAdminPencetak = null,
        ?int $uangDiterima = null
    ): string {
        return DB::transaction(function () use ($transaksi, $itemsFnb, $metodePembayaran, $dicetakOleh, $idAdminPencetak, $uangDiterima) {

            $transaksi = TrTransaksi::where('id_transaksi', $transaksi->id_transaksi)
                ->lockForUpdate()
                ->firstOrFail();

            $pdfRelativePath = 'assets/struk/' . $transaksi->kode_sewa . '.pdf';

            if (!empty($transaksi->struk_created_at)) {
                return $pdfRelativePath;
            }

            // Hanya kasir saat penerbitan pertama yang boleh tercatat.
            if ($idAdminPencetak === null) {
                throw ValidationException::withMessages([
                    'id_admin' => 'Identitas kasir tidak ditemukan. Silakan login kembali.',
                ]);
            }

            $waktuCetak = now();

            $transaksi->loadMissing('penetapanHarga.ruangan', 'penetapanHarga.paket', 'pengguna');
            $ph   = $transaksi->penetapanHarga;
            $user = $transaksi->pengguna;

            $fnbDetailRows = [];
            $totalFnb = 0;

            $trPos = TrPos::where('id_transaksi', $transaksi->id_transaksi)
                ->lockForUpdate()
                ->first();

            if ($trPos) {
                $existingDetails = TrPosDetail::where('id_pos', $trPos->id_pos)->get();
                $existingQtyByProduk = $existingDetails->keyBy('id_produk')->map(fn ($d) => (int) $d->jumlah);

                $requestedByProduk = collect($itemsFnb)
                    ->filter(fn ($item) => (int) ($item['jumlah'] ?? 0) > 0)
                    ->keyBy('id_produk')
                    ->map(fn ($item) => (int) $item['jumlah']);

                foreach ($existingQtyByProduk as $idProdukLama => $qtyLama) {
                    if (!$requestedByProduk->has($idProdukLama)) {
                        $produkLama = MsProduk::where('id_produk', $idProdukLama)->lockForUpdate()->first();
                        if ($produkLama) {
                            $produkLama->increment('stock', $qtyLama);
                        }
                    }
                }

                $newDetailRows = [];
                foreach ($requestedByProduk as $idProduk => $qtyBaru) {
                    $produk = MsProduk::where('id_produk', $idProduk)->lockForUpdate()->first();

                    if (!$produk) {
                        throw ValidationException::withMessages([
                            'items' => 'Produk F&B tidak ditemukan.',
                        ]);
                    }

                    $qtyLama = (int) ($existingQtyByProduk[$idProduk] ?? 0);
                    $delta   = $qtyBaru - $qtyLama;

                    if ($delta > 0) {
                        if ($produk->stock < $delta) {
                            throw ValidationException::withMessages([
                                'items' => "Stock '{$produk->nama_produk}' tidak cukup (sisa {$produk->stock}).",
                            ]);
                        }
                        $produk->decrement('stock', $delta);
                    } elseif ($delta < 0) {
                        $produk->increment('stock', abs($delta));
                    }

                    $hargaSatuan = (int) $produk->harga_jual;
                    $subtotal    = $hargaSatuan * $qtyBaru;
                    $totalFnb   += $subtotal;

                    $newDetailRows[] = [
                        'produk'       => $produk,
                        'nama_produk'  => $produk->nama_produk,
                        'jumlah'       => $qtyBaru,
                        'harga_satuan' => $hargaSatuan,
                        'subtotal'     => $subtotal,
                    ];
                }

                TrPosDetail::where('id_pos', $trPos->id_pos)->delete();
                foreach ($newDetailRows as $row) {
                    TrPosDetail::create([
                        'id_pos'       => $trPos->id_pos,
                        'id_produk'    => $row['produk']->id_produk,
                        'jumlah'       => $row['jumlah'],
                        'harga_satuan' => $row['harga_satuan'],
                        'subtotal'     => $row['subtotal'],
                    ]);
                }

                $fnbDetailRows = $newDetailRows;

                $trPos->update([
                    'total_pos'         => $totalFnb, // [BARU]
                    'status_pembayaran' => 'lunas',
                    'metode_pembayaran' => $metodePembayaran,
                    'id_admin'          => $idAdminPencetak ?? $trPos->id_admin,
                    'struk_created_at'  => $waktuCetak,
                ]);

            } elseif (!empty($itemsFnb)) {

                foreach ($itemsFnb as $item) {
                    $jumlah = (int) ($item['jumlah'] ?? 0);
                    if ($jumlah <= 0) {
                        continue;
                    }

                    $produk = MsProduk::where('id_produk', $item['id_produk'])
                        ->lockForUpdate()
                        ->first();

                    if (!$produk) {
                        throw ValidationException::withMessages([
                            'items' => "Produk F&B tidak ditemukan.",
                        ]);
                    }

                    if ($produk->stock < $jumlah) {
                        throw ValidationException::withMessages([
                            'items' => "Stock '{$produk->nama_produk}' tidak cukup (sisa {$produk->stock}).",
                        ]);
                    }

                    $hargaSatuan = (int) $produk->harga_jual;
                    $subtotal    = $hargaSatuan * $jumlah;
                    $totalFnb   += $subtotal;

                    $fnbDetailRows[] = [
                        'produk'       => $produk,
                        'nama_produk'  => $produk->nama_produk,
                        'jumlah'       => $jumlah,
                        'harga_satuan' => $hargaSatuan,
                        'subtotal'     => $subtotal,
                    ];
                }

                if (!empty($fnbDetailRows)) {
                    $trPos = TrPos::create([
                        'id_transaksi'      => $transaksi->id_transaksi,
                        'id_pengguna'       => $transaksi->id_pengguna,
                        'id_admin'          => $idAdminPencetak ?? $transaksi->id_admin,
                        'total_pos'         => $totalFnb,
                        'sumber_pesanan'    => $transaksi->sumber_booking ?? 'Kasir',
                        'status_pesanan'    => 'Menunggu',
                        'status_pembayaran' => 'lunas',
                        'metode_pembayaran' => $metodePembayaran,
                        'catatan'           => null,
                        'struk_created_at'  => $waktuCetak,
                    ]);

                    // --- FIX: simpan tiap baris ke tr_pos_detail & potong stok ---
                    foreach ($fnbDetailRows as $row) {
                        TrPosDetail::create([
                            'id_pos'       => $trPos->id_pos,
                            'id_produk'    => $row['produk']->id_produk,
                            'jumlah'       => $row['jumlah'],
                            'harga_satuan' => $row['harga_satuan'],
                            'subtotal'     => $row['subtotal'],
                        ]);

                        $row['produk']->decrement('stock', $row['jumlah']);
                    }
                }
            }


            // --- Finalisasi status booking ---
            $totalTagihan = (int) $transaksi->total_harga + $totalFnb;
            
            // FIX BUG UANG DITERIMA KURANG:
            // Cek berapa uang yang SUDAH dibayarkan sebelumnya untuk booking ruangan ini
            $sudahDibayarBooking = 0;
            if ($transaksi->status_pembayaran === 'lunas') {
                $sudahDibayarBooking = (int) $transaksi->total_harga;
            } elseif ($transaksi->status_pembayaran === 'dp') {
                $sudahDibayarBooking = (int) $transaksi->jumlah_dp;
            }

            // Sisa yang benar-benar harus dibayar di kasir saat ini
            $sisaYangDibayar = $totalTagihan - $sudahDibayarBooking;

            // Kembalian cuma relevan buat TUNAI.
            $kembalian = null;
            if ($metodePembayaran === 'TUNAI') {
                if ($uangDiterima === null || $uangDiterima < $sisaYangDibayar) {
                    throw ValidationException::withMessages([
                        'uang_diterima' => 'Uang diterima kurang dari total tagihan yang harus dibayar (Minimal Rp ' . number_format($sisaYangDibayar, 0, ',', '.') . ').',
                    ]);
                }
                $kembalian = $uangDiterima - $sisaYangDibayar;
            } else {
                $uangDiterima = null;
            }

            $nomorNota = $this->generateNomorNota();
            $transaksi->update([
                'status_sewa'       => 'dikonfirmasi',
                'status_pembayaran' => 'lunas',
                'sisa_bayar'        => 0,
                'metode_pembayaran' => $metodePembayaran,
                'id_admin'          => $idAdminPencetak, // Pencetak pertama
                'struk_created_at'  => $waktuCetak,
                'nomor_nota'        => $nomorNota,
            ]);

            // --- Generate PDF struk (gabungan item ruangan + F&B) ---
            $this->generateStrukPdf(
                $transaksi,
                $ph,
                $user,
                $dicetakOleh,
                $fnbDetailRows,
                $totalTagihan,
                $metodePembayaran,
                $sudahDibayarBooking, // <--- UBAH BAGIAN INI (Sebelumnya $jumlahDp)
                $uangDiterima,
                $kembalian
            );

            return $pdfRelativePath;

        });
    }

        private function generateStrukPdf(
        TrTransaksi $transaksi,
        PenetapanHarga $ph,
        User $user,
        string $dicetakOleh,
        array $fnbDetailRows = [],
        ?int $totalTagihanOverride = null,
        ?string $metodePembayaranOverride = null,
        int $jumlahDp = 0,
        ?int $uangDiterima = null,
        ?int $kembalian = null
    ): void {
        $pengaturan = MsPengaturan::current();

        $teksTipeHari = match($ph->tipe_hari) {
            'harian' => 'Senin-Kamis',
            'akhir_pekan' => 'Jumat-Minggu',
            'liburan' => 'Hari Libur',
            default => $ph->tipe_hari
        };

            $jumlahSesi = (int) ($transaksi->jumlah_sesi ?? 1);
            $totalHargaBooking = $transaksi->total_harga;

            if (
                $jumlahSesi < 1 ||
                $totalHargaBooking === null ||
                (int) $totalHargaBooking < 0 ||
                (int) $totalHargaBooking % $jumlahSesi !== 0
            ) {
                throw new \LogicException(
                    'Data jumlah sesi atau harga transaksi tidak valid untuk struk.'
                );
            }

            $totalHargaBooking = (int) $totalHargaBooking;
            $hargaPerSesi = intdiv($totalHargaBooking, $jumlahSesi);

            $items = [
                [
                    'nama'     => $ph->paket->nama_paket . ' ' . (int) $ph->durasi_jam . 'J',
                    'sub'      => $teksTipeHari,
                    'qty'      => $jumlahSesi,
                    'harga'    => $hargaPerSesi,
                    'subtotal' => $totalHargaBooking,
                ],
            ];

        foreach ($fnbDetailRows as $row) {
            $items[] = [
                'nama'     => $row['produk']->nama_produk,
                'sub'      => null,
                'qty'      => $row['jumlah'],
                'harga'    => $row['harga_satuan'],
                'subtotal' => $row['subtotal'],
            ];
        }

        $subTotal     = array_sum(array_column($items, 'subtotal'));
        $totalTagihan = $totalTagihanOverride ?? $subTotal;
        $metodeBayar  = $metodePembayaranOverride ?? $transaksi->metode_pembayaran;
        $sisaYangDibayar = $totalTagihan - $jumlahDp;

        $data = [
            'jumlahDp'         => $jumlahDp,
            'totalTagihan'     => $totalTagihan,
            'totalBayar'       => $sisaYangDibayar,
            'uangDiterima'     => $uangDiterima,
            'kembalian'        => $kembalian,
            'pengaturan'       => $pengaturan,
            'kodeSewa'         => $transaksi->kode_sewa,
            'nomorNota'        => $transaksi->nomor_nota ?: $transaksi->kode_sewa,
            'wifiSsid'         => $pengaturan->wifi_ssid,
            'wifiPassword'     => $pengaturan->wifi_password,
            'waktu'            => now()->format('d/m/Y H:i'),
            'kasir'            => $dicetakOleh,
            'customer'         => $user->nama_pengguna,
            'items'            => $items,
            'subTotal'         => $subTotal,
            'metodePembayaran' => $metodeBayar,
            'catatan'          => $transaksi->catatan_pembayaran,
            'waktuPembayaran'  => now()->format('d/m/Y H:i'),
            'dicetakOleh'      => $dicetakOleh,
        ];

        $this->simpanStrukPdf('admin.bookings.struk-pdf', $data, $transaksi->kode_sewa);
    }

    public function ubahJadwal(TrTransaksi $booking, string $waktuMulaiBaru): TrTransaksi
    {
        return DB::transaction(function () use ($booking, $waktuMulaiBaru) {

            $booking = TrTransaksi::where('id_transaksi', $booking->id_transaksi)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($booking->status_sewa, ['ditahan', 'dikonfirmasi'])) {
                throw ValidationException::withMessages([
                    'waktu_mulai' => 'Jadwal hanya bisa diubah untuk booking berstatus ditahan atau dikonfirmasi.',
                ]);
            }

                        
            $booking->loadMissing('penetapanHarga');
            $ph = $booking->penetapanHarga;

            $waktuMulaiBaruCarbon = Carbon::createFromFormat('Y-m-d\TH:i', $waktuMulaiBaru);

            $waktuSelesaiBaru = $waktuMulaiBaruCarbon->copy()
                ->addHours($booking->durasi_total_jam);


            $konflik = TrTransaksi::whereHas('penetapanHarga', function ($q) use ($ph) {
                    $q->where('id_ruangan', $ph->id_ruangan);
                })
                ->where('id_transaksi', '!=', $booking->id_transaksi)
                ->where('status_sewa', 'dikonfirmasi')
                ->where(function ($query) use ($waktuMulaiBaruCarbon, $waktuSelesaiBaru) {
                    $query->where('waktu_mulai', '<', $waktuSelesaiBaru)
                        ->where('waktu_selesai', '>', $waktuMulaiBaruCarbon);
                })
                ->lockForUpdate()
                ->exists();

            if ($konflik) {
                throw ValidationException::withMessages([
                    'waktu_mulai' => 'Ruangan sudah dibooking pada jam tersebut. Silakan pilih jam lain.',
                ]);
            }

            $booking->update([
                'waktu_mulai'   => $waktuMulaiBaruCarbon,
                'waktu_selesai' => $waktuSelesaiBaru,
            ]);

            return $booking->fresh();
        });
    }

    public function getFnbCartState(int $idTransaksi): array
    {
        $trPos = TrPos::where('id_transaksi', $idTransaksi)->first();

        if (!$trPos) {
            return [];
        }

        return TrPosDetail::where('id_pos', $trPos->id_pos)
            ->get()
            ->map(function ($d) {
                $produk = MsProduk::find($d->id_produk);
                return [
                    'id_produk' => $d->id_produk,
                    'nama'      => $produk->nama_produk ?? 'Produk Dihapus',
                    'harga'     => (int) $d->harga_satuan,
                    'jumlah'    => (int) $d->jumlah,
                ];
            })
            ->values()
            ->toArray();
    }
}