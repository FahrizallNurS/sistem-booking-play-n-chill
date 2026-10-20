<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'nama_pengguna' => 'Super Admin', // Pastikan menggunakan nama_pengguna, bukan name
            'email'         => 'superadmin@playnchill.com',
            'password'      => Hash::make('superpassword123'),
            'role'          => 'superadmin',
            // 'status'     => 1, // Hapus komentar jika butuh status aktif
        ]);
    }
}