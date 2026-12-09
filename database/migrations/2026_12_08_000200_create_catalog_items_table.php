<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TABEL BARU (read model SalesPO): satu baris per "kartu produk" =
 * Sub Kategori + No Seri + Ukuran (mis. "GRKT - 10417 (P175)"), dibangun ulang
 * dari tabel cermin product/productcategory/designsize/mastertray3dp setelah sinkronisasi.
 * Dipakai untuk pencarian katalog server-side dan cache offline di perangkat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->unsignedInteger('product_model');
            $table->unsignedInteger('serial_no');
            $table->unsignedInteger('var_size')->default(0);
            $table->string('sub_category_code', 30);
            $table->string('size_code', 20)->nullable();
            $table->string('label', 100);
            $table->string('description', 150)->nullable();
            $table->string('photo', 120)->nullable();
            $table->decimal('weight_min', 10, 3)->nullable();
            $table->decimal('weight_max', 10, 3)->nullable();
            $table->boolean('is_dc')->default(false);
            $table->unsignedInteger('platform_tray')->nullable();
            $table->unsignedInteger('min_order')->nullable();
            $table->boolean('is_packing')->default(false);
            // [{carat_id, weight, variants: [{product_id, sepuh_id}]}] — kadar yang tersedia beserta varian produknya.
            $table->json('carats');
            $table->string('search_text', 255);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['product_model', 'serial_no', 'var_size']);
            $table->index(['updated_at', 'id']);
            $table->index('search_text');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
