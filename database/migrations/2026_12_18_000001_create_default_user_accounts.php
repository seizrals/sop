<?php

use Database\Seeders\TeamSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Buat akun resmi pegawai BPS Kabupaten Gorontalo Utara beserta kata sandi awalnya.
     * Kata sandi awal: UserSeeder::DEFAULT_PASSWORD ('SoperaBps2026').
     */
    public function up(): void
    {
        // Pastikan data tim tersedia lebih dulu agar ketua tim dapat dipetakan ke timnya.
        (new TeamSeeder())->run();
        (new UserSeeder())->run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Akun tidak dihapus otomatis saat rollback demi keamanan data pengguna.
    }
};
