<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom `username` agar pengguna dapat login memakai email
     * maupun username biasa.
     *
     * Migrasi ini sengaja diberi urutan paling awal (000000) agar kolom
     * `username` sudah tersedia sebelum migrasi pembuatan akun
     * (2026_12_18_000001) menjalankan seeder yang mengisi kolom tersebut.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'username')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
