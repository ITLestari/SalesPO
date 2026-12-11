<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salinan PERSIS struktur 6 tabel milik pengguna (Doc/StrukturDB.md) untuk database SQLite
 * lokal proyek (pengembangan & test). Tidak ada tabel tambahan (ADR-0007).
 *
 * Migrasi ini TIDAK PERNAH dijalankan ke MySQL/MariaDB: perintah migrate/db:seed/db:wipe
 * diblokir untuk koneksi selain SQLite (App\Support\SchemaGuard), karena struktur database
 * pengguna dikelola pengguna sendiri.
 *
 * - SQLite tidak menegakkan panjang varchar; panjang ditegakkan oleh validasi aplikasi.
 * - Kolom teks memakai collation NOCASE agar perbandingannya sama dengan collation
 *   utf8mb4_0900_ai_ci (tidak membedakan huruf besar/kecil) di MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->integer('ID')->primary();
            $table->string('SW', 10)->collation('NOCASE');
            $table->string('Password', 20)->collation('NOCASE');
            $table->integer('Permission');
        });

        Schema::create('productorderitem', function (Blueprint $table) {
            $table->integer('IDM')->primary();
            $table->integer('Salesman');
            $table->integer('Customer');
            $table->integer('Carat6K');
            $table->integer('Carat8K');
            $table->integer('Carat16K');
            $table->integer('Carat17K')->nullable();
        });

        Schema::create('productorder', function (Blueprint $table) {
            $table->integer('ID')->primary();
            $table->dateTime('CreateDate');
            $table->string('CreateBy', 10)->collation('NOCASE');
            $table->integer('Product');
        });

        Schema::create('product', function (Blueprint $table) {
            $table->integer('ID')->primary();
            $table->integer('Model');
            $table->integer('SerialNo')->nullable();
            $table->string('Description', 100)->collation('NOCASE');
            $table->date('UploadDate')->nullable();
            $table->char('Active', 1)->collation('NOCASE');
            $table->integer('Platform')->nullable();
        });

        Schema::create('permission', function (Blueprint $table) {
            $table->integer('ID')->primary();
            $table->string('Module', 50)->collation('NOCASE');
            $table->char('Type', 1)->collation('NOCASE');
        });

        Schema::create('customer', function (Blueprint $table) {
            $table->integer('ID')->primary();
            $table->string('Description', 100)->collation('NOCASE');
            $table->integer('Salesman');
        });
    }

    public function down(): void
    {
        foreach (['customer', 'permission', 'product', 'productorder', 'productorderitem', 'user'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
