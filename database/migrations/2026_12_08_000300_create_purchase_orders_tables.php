<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TABEL BARU: dokumen PO SalesPO (header + baris).
 *
 * Header ~ erp.worksuggestion / erp.salesorder, baris ~ erp.worksuggestionitem
 * (satu baris = satu customer + satu kadar + qty). Snapshot data produk disimpan
 * agar cetak & audit tetap benar walau master berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->unsignedInteger('last_value')->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('number', 20)->unique();
            // Idempotency key dari perangkat (UUID); mencegah PO ganda saat sinkron offline.
            $table->string('client_key', 64)->unique();

            // ADMIN pada formulir kertas = Salesman di ERP (employee.ID).
            $table->unsignedInteger('salesman_id')->index();
            $table->string('salesman_code', 30);

            // Snapshot kartu produk.
            $table->unsignedInteger('product_model');
            $table->unsignedInteger('product_serial_no');
            $table->unsignedInteger('product_var_size')->default(0);
            $table->string('product_label', 100);
            $table->string('product_photo', 120)->nullable();
            $table->decimal('product_weight_min', 10, 3)->nullable();
            $table->decimal('product_weight_max', 10, 3)->nullable();
            $table->boolean('product_is_dc')->default(false);
            $table->unsignedInteger('platform_tray')->nullable();
            $table->unsignedInteger('min_order')->nullable();

            $table->date('trans_date');
            $table->date('require_date');
            $table->boolean('is_urgent')->default(false);
            $table->string('note', 255)->nullable();

            $table->char('status', 1)->default('A');
            $table->unsignedInteger('total_qty')->default(0);
            $table->unsignedInteger('version')->default(1);

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 100)->nullable();

            // Status integrasi ERP (lihat docs/05-integration.md).
            $table->string('erp_status', 20)->nullable()->index();
            $table->string('erp_reference', 255)->nullable();
            $table->string('erp_message', 255)->nullable();
            $table->timestamp('erp_synced_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'trans_date']);
            $table->index(['salesman_id', 'status']);
            $table->index(['product_model', 'product_serial_no', 'product_var_size'], 'po_product_index');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ordinal');
            // ERP customer.ID; 0 = baris STOK (purpose Stock).
            $table->unsignedInteger('customer_id')->default(0)->index();
            $table->string('customer_code', 30);
            $table->string('purpose', 10)->default('Customer');
            // ERP productcarat.ID
            $table->unsignedInteger('carat_id')->index();
            $table->string('carat_code', 20);
            // ERP product.ID varian bila dapat ditentukan unik; null = diresolusi di ERP.
            $table->unsignedInteger('product_id')->nullable();
            $table->unsignedInteger('qty');
            // Warna Sepuh: ERP shorttext.ID (Type 'Sepuh Variation').
            $table->unsignedInteger('sepuh_id')->nullable();
            $table->string('sepuh_label', 100)->nullable();
            // KETERANGAN per baris customer.
            $table->string('note', 150)->nullable();
            $table->timestamps();

            $table->unique(['purchase_order_id', 'customer_id', 'carat_id'], 'po_item_unique_cell');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('document_sequences');
    }
};
