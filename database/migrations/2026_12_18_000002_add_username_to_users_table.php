<?php

use Database\Seeders\UserSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom `username` agar pengguna dapat login memakai email
     * maupun username biasa, lalu isi ulang data akun resmi.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
        });

        // Isi ulang akun resmi agar kolom `username` dan `email` terisi.
        // Seeder bersifat idempoten (firstOrNew), aman dijalankan berulang.
        (new UserSeeder())->run();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
