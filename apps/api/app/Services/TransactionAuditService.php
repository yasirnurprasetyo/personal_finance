<?php

namespace App\Services;

use App\Enums\TransactionAuditEventType;
use App\Models\TransactionAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class TransactionAuditService
{
    /**
     * Catat event audit siklus hidup transaksi secara append-only tanpa menyimpan kredensial sensitif.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $transactionId,
        TransactionAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): TransactionAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return TransactionAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'transaction_id' => $transactionId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
