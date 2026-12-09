<?php

use App\Models\AuditLog;
use App\Models\IntegrationBatch;
use App\Models\OutboxEvent;

function outboxEvent(string $status, ?string $ackedAt): OutboxEvent
{
    $event = OutboxEvent::query()->create([
        'event_type' => 'purchase_order.posted',
        'aggregate_type' => 'purchase_order',
        'aggregate_id' => 1,
        'payload' => ['schema' => 1],
        'status' => $status,
    ]);

    $event->forceFill(['acked_at' => $ackedAt])->save();

    return $event;
}

test('model:prune hanya memangkas event outbox yang sudah di-ack dan melewati masa simpan', function () {
    config(['integration.outbox_retention_days' => 180]);

    $oldAcked = outboxEvent(OutboxEvent::STATUS_ACKED, now()->subDays(200)->toDateTimeString());
    $recentAcked = outboxEvent(OutboxEvent::STATUS_ACKED, now()->subDays(10)->toDateTimeString());
    $oldPending = outboxEvent(OutboxEvent::STATUS_PENDING, null);
    $oldPending->forceFill(['created_at' => now()->subDays(400)])->save();

    $this->artisan('model:prune', ['--model' => [OutboxEvent::class]])->assertSuccessful();

    expect(OutboxEvent::query()->pluck('id')->all())
        ->toEqualCanonicalizing([$recentAcked->id, $oldPending->id])
        ->not->toContain($oldAcked->id);
});

test('model:prune memangkas catatan batch integrasi dan audit log lama', function () {
    config(['integration.batch_retention_days' => 90, 'salespo.audit.retention_days' => 730]);

    $old = IntegrationBatch::query()->create([
        'batch_id' => 'batch-lama-0001', 'key_id' => 'erp', 'entity' => 'employee',
        'received' => 1, 'changed' => 1, 'payload_hash' => str_repeat('a', 64),
    ]);
    $old->forceFill(['created_at' => now()->subDays(100)])->save();

    $recent = IntegrationBatch::query()->create([
        'batch_id' => 'batch-baru-0001', 'key_id' => 'erp', 'entity' => 'employee',
        'received' => 1, 'changed' => 1, 'payload_hash' => str_repeat('b', 64),
    ]);

    $oldLog = AuditLog::query()->forceCreate(['event' => 'uji.lama', 'created_at' => now()->subDays(800)]);
    $newLog = AuditLog::query()->forceCreate(['event' => 'uji.baru', 'created_at' => now()->subDay()]);

    $this->artisan('model:prune', ['--model' => [IntegrationBatch::class, AuditLog::class]])->assertSuccessful();

    expect(IntegrationBatch::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(AuditLog::query()->whereKey([$oldLog->id, $newLog->id])->pluck('id')->all())->toBe([$newLog->id]);
});
