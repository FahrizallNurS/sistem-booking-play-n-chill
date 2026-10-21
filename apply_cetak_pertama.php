<?php
/**
 * Patch PNC - identitas admin penerbit struk PERTAMA.
 * Jalankan di root Laravel: php apply_cetak_pertama.php
 *
 * Membaca file sumber TERKINI di komputer Anda, bukan menimpa file lama.
 * Semua pola diverifikasi dahulu. Backup bertimestamp dibuat sebelum file ditulis.
 */

declare(strict_types=1);

$root = __DIR__;
$paths = [
    'service' => 'app/Services/BookingService.php',
    'controller' => 'app/Http/Controllers/Admin/BookingController.php',
    'blade' => 'resources/views/admin/bookings/show.blade.php',
];

function replaceOnce(string $source, string $old, string $new, string $label): string
{
    if (substr_count($source, $old) !== 1) {
        throw new RuntimeException("Pola [$label] tidak cocok atau lebih dari satu; tidak ada file yang diubah.");
    }
    return str_replace($old, $new, $source);
}

function regexOnce(string $source, string $pattern, string $replacement, string $label): string
{
    $result = preg_replace($pattern, $replacement, $source, 1, $count);
    if ($result === null || $count !== 1) {
        throw new RuntimeException("Pola [$label] tidak cocok atau tidak unik; tidak ada file yang diubah.");
    }
    return $result;
}

/** Proses tepat satu method tanpa mengganggu method lain dalam kelas. */
function updateMethod(string $source, string $method, callable $modify): string
{
    $startPattern = '/\b(?:public|protected|private)\s+function\s+' . preg_quote($method, '/') . '\s*\(/';
    if (!preg_match($startPattern, $source, $match, PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException("Method [$method] tidak ditemukan.");
    }
    $start = $match[0][1];
    $searchStart = $start + strlen($match[0][0]);
    $end = preg_match('/\b(?:public|protected|private)\s+function\s+\w+\s*\(/',
        $source, $next, PREG_OFFSET_CAPTURE, $searchStart)
        ? $next[0][1] : strlen($source);
    $part = substr($source, $start, $end - $start);
    $new = $modify($part);
    return substr($source, 0, $start) . $new . substr($source, $end);
}

try {
    $input = [];
    foreach ($paths as $name => $path) {
        $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (!is_file($absolute)) {
            throw new RuntimeException("File tidak ada: $path. Simpan script ini di root Laravel.");
        }
        $input[$name] = file_get_contents($absolute);
        if ($input[$name] === false) {
            throw new RuntimeException("Gagal membaca: $path");
        }
        // Perlakukan seluruh perubahan di bawah dengan newline asli tiap file.
    }

    $service = updateMethod($input['service'], 'finalisasiStruk', function (string $part): string {
        $part = regexOnce(
            $part,
            '/(if\s*\(!empty\(\$transaksi->struk_created_at\)\)\s*\{\s*return \$pdfRelativePath;\s*\})/',
            "$1\n\n            // Hanya kasir saat penerbitan pertama yang boleh tercatat.\n            if (\$idAdminPencetak === null) {\n                throw ValidationException::withMessages([\n                    'id_admin' => 'Identitas kasir tidak ditemukan. Silakan login kembali.',\n                ]);\n            }",
            'cek id pencetak saat finalisasi'
        );
        $marker = '$nomorNota = $this->generateNomorNota();';
        if (substr_count($part, $marker) !== 1) {
            throw new RuntimeException('Penanda update transaksi final tidak ditemukan.');
        }
        [$before, $after] = explode($marker, $part, 2);
        $after = regexOnce(
            $after,
            "/(^[ \\t]*'struk_created_at'[ \\t]*=>[ \\t]*\\\$waktuCetak,)/m",
            "                'id_admin'          => \$idAdminPencetak, // Pencetak pertama\n$1",
            'simpan id_admin bersamaan dengan timestamp struk'
        );
        return $before . $marker . $after;
    });

    $service = updateMethod($service, 'ubahJadwal', function (string $part): string {
        $part = regexOnce($part, '/string\s+\$waktuMulaiBaru,\s*\?int\s+\$idAdmin\s*=\s*null/',
            'string $waktuMulaiBaru', 'parameter ubahJadwal');
        $part = regexOnce($part, '/use\s*\(\s*\$booking\s*,\s*\$waktuMulaiBaru\s*,\s*\$idAdmin\s*\)/',
            'use ($booking, $waktuMulaiBaru)', 'closure ubahJadwal');
        $part = regexOnce($part,
            '/^\h*\x27id_admin\x27\h*=>\h*\$idAdmin\h*\?\?\h*\$booking->id_admin,\h*\R/m',
            '', 'hapus overwrite id_admin saat ubah jadwal');
        return $part;
    });

    $controller = updateMethod($input['controller'], 'show', function (string $part): string {
        return regexOnce($part,
            "/'pengguna'(?=\\s*\\])/", "'pengguna', 'admin'", 'eager loading pencetak');
    });

    foreach (['konfirmasi', 'tolak', 'pembayaran', 'selesai', 'batalkan'] as $method) {
        $controller = updateMethod($controller, $method, function (string $part) use ($method): string {
            return regexOnce($part,
                '/^\h*\x27id_admin\x27\h*=>\h*auth\(\)->id\(\),\h*\R/m',
                '', "hapus overwrite di $method");
        });
    }

    $controller = updateMethod($controller, 'ubahJadwal', function (string $part): string {
        return regexOnce($part,
            '/\$this->bookingService->ubahJadwal\(\$booking,\s*\$request->waktu_mulai,\s*auth\(\)->id\(\)\)/',
            '$this->bookingService->ubahJadwal($booking, $request->waktu_mulai)',
            'pemanggilan service ubah jadwal');
    });

    $blade = regexOnce($input['blade'],
        '/(<tr>\s*<th>No\. HP<\/th>\s*<td>.*?<\/td>\s*<\/tr>)/s',
        "$1\n                                <tr>\n                                    <th>Dicetak Oleh</th>\n                                    <td>{{ \$booking->struk_created_at ? (\$booking->admin?->nama_pengguna ?? '-') : '-' }}</td>\n                                </tr>",
        'baris Dicetak Oleh di bawah No. HP');

    $output = ['service' => $service, 'controller' => $controller, 'blade' => $blade];
    $timestamp = date('Ymd_His');

    // Semua file sudah berhasil diverifikasi; buat backup lebih dahulu.
    foreach ($paths as $key => $path) {
        $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $backup = $absolute . '.backup_cetak_pertama_' . $timestamp;
        if (!copy($absolute, $backup)) {
            throw new RuntimeException("Gagal backup: $path; tidak ada sumber yang ditimpa.");
        }
    }
    foreach ($paths as $key => $path) {
        $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (file_put_contents($absolute, $output[$key]) === false) {
            throw new RuntimeException("Gagal menulis $path. Gunakan file .backup_cetak_pertama_ untuk restore.");
        }
        echo "OK: $path\n";
    }
    echo "Selesai. Backup dibuat di samping ketiga file. Jalankan php artisan view:clear.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Patch dihentikan: " . $error->getMessage() . "\n");
    exit(1);
}
