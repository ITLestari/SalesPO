<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel CERMIN ERP (read-only di SalesPO, diisi oleh sinkronisasi dari konektor ERP).
 *
 * Nama tabel & kolom mengikuti ERP (ERPLMS) agar pemetaan 1:1 saat integrasi.
 * Kolom snake_case `synced_at` & `row_hash` adalah metadata sinkronisasi milik SalesPO.
 * Tidak ada foreign key antar tabel cermin: urutan sinkronisasi bebas dan data ERP
 * tidak dihapus keras (penonaktifan lewat kolom Active).
 */
return new class extends Migration
{
    public function up(): void
    {
        // erp.employee — Salesman / Admin order (kolom ADMIN pada formulir kertas).
        Schema::create('employee', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('SW', 30)->index();
            $table->string('Description', 100);
            $table->unsignedInteger('Department')->nullable();
            $table->char('Active', 1)->default('Y');
            $this->syncColumns($table);
        });

        // erp.customer — kode customer (BMJ, BMS, ...) dan pemiliknya (Salesman = employee.ID).
        Schema::create('customer', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('SW', 30)->index();
            $table->string('Description', 100);
            $table->unsignedInteger('Salesman')->nullable()->index();
            $table->char('Active', 1)->default('Y');
            $this->syncColumns($table);
        });

        // productcategory — Sub Kategori (mis. GRKT). ProductID = product.Model.
        Schema::create('productcategory', function (Blueprint $table) {
            $table->unsignedInteger('ProductID')->primary();
            $table->string('SW', 30)->index();
            $table->string('Description', 100)->nullable();
            $table->unsignedTinyInteger('Active')->default(1);
            $table->unsignedTinyInteger('OutSourcing')->default(0);
            $table->unsignedTinyInteger('IsPacking')->default(0);
            $this->syncColumns($table);
        });

        // productcarat — Kadar (6K=1, 8K=3, 8KP=13, 16K=4, 17K=5, 17KP=6, ...).
        Schema::create('productcarat', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('SKU', 10);
            $table->string('Alloy', 10)->nullable();
            $table->string('Description', 30);
            $table->string('SW', 10)->nullable();
            $table->char('Regular', 1)->default('Y');
            $this->syncColumns($table);
        });

        // designsize — kode Ukuran (mis. P175).
        Schema::create('designsize', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('SW', 20);
            $table->string('Description', 100)->nullable();
            $this->syncColumns($table);
        });

        // shorttext — lookup varian; Type 'Sepuh Variation' = Warna Sepuh.
        Schema::create('shorttext', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('Type', 50)->index();
            $table->string('SW', 50)->nullable();
            $table->string('Description', 100);
            $table->string('Remarks', 255)->nullable();
            $table->char('Active', 1)->default('Y');
            $this->syncColumns($table);
        });

        // product — satu baris per varian (kadar, ukuran, sepuh, ...). Weight dari erp.productsize.
        Schema::create('product', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->string('SW', 60)->nullable();
            $table->string('SKU', 60)->nullable();
            $table->string('Description', 150)->nullable();
            $table->unsignedInteger('Model')->index();
            $table->unsignedInteger('SerialNo')->index();
            $table->unsignedInteger('VarCarat')->nullable()->index();
            $table->unsignedInteger('VarSize')->nullable();
            $table->unsignedInteger('VarSepuh')->nullable();
            $table->unsignedInteger('VarPutih')->nullable();
            $table->string('Photo', 120)->nullable();
            $table->decimal('Weight', 10, 3)->nullable();
            // 'Y' bila produk Direct Casting (dihitung konektor dari part ber-header Type 'DC').
            $table->char('IsDC', 1)->default('N');
            $table->char('Type', 1)->default('F');
            $table->char('Active', 1)->default('Y');
            $this->syncColumns($table);

            $table->index(['Model', 'SerialNo', 'VarSize']);
        });

        // mastertray3dp — Platform (Tray = pcs per platform) & Min Order (MinimumPrintType).
        Schema::create('mastertray3dp', function (Blueprint $table) {
            $table->unsignedInteger('ID')->primary();
            $table->unsignedInteger('Model');
            $table->unsignedInteger('SerialNo');
            $table->unsignedInteger('VarSize')->default(0);
            // 99 = berlaku untuk semua kadar.
            $table->unsignedInteger('VarCarat')->default(99);
            $table->unsignedInteger('Tray')->default(0);
            $table->unsignedInteger('MinimumPrintType')->nullable();
            $this->syncColumns($table);

            $table->index(['Model', 'SerialNo', 'VarSize']);
        });
    }

    public function down(): void
    {
        foreach (['mastertray3dp', 'product', 'shorttext', 'designsize', 'productcarat', 'productcategory', 'customer', 'employee'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function syncColumns(Blueprint $table): void
    {
        $table->timestamp('synced_at')->nullable()->index();
        $table->char('row_hash', 40)->nullable();
    }
};
