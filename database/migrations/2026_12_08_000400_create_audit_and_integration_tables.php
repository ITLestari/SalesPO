<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TABEL BARU: audit log (append-only) dan TABEL INTEGRASI (outbox & batch master).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 64)->index();
            $table->string('auditable_type', 100)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['auditable_type', 'auditable_id']);
        });

        // Outbox: event ditulis dalam transaksi yang sama dengan perubahan status PO,
        // lalu di-pull oleh konektor ERP (at-least-once) dan di-ack (idempoten).
        Schema::create('integration_outbox', function (Blueprint $table) {
            $table->id();
            $table->ulid('event_id')->unique();
            $table->string('event_type', 60)->index();
            $table->string('aggregate_type', 60);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->string('ack_status', 20)->nullable();
            $table->string('ack_message', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index(['aggregate_type', 'aggregate_id']);
        });

        // Batch master data dari konektor ERP (idempotensi per batch_id).
        Schema::create('integration_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id', 64)->unique();
            $table->string('key_id', 64);
            $table->string('entity', 40)->index();
            $table->unsignedInteger('received')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->char('payload_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_batches');
        Schema::dropIfExists('integration_outbox');
        Schema::dropIfExists('audit_logs');
    }
};
