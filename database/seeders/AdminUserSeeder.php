<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();

        DB::table('users')->updateOrInsert(
            ['email' => 'admin@playnchill.id'], // maksimal 30 karakter
            [
                'nama_pengguna'     => 'Admin PlaynChill',
                'password'          => Hash::make('Admin12345!'),
                'no_hp'             => '081234567890',
                'status'            => 1,
                'google_id'         => null,
                'alamat'            => 'Yogyakarta',
                'role'              => 'admin',
                'email_verified_at' => $now,
                'remember_token'    => null,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]
        );
    }
}