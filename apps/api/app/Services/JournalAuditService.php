<?php

namespace App\Services;

use App\Enums\JournalAuditEventType;
use App\Models\JournalAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class JournalAuditService
{
    /**
     * Catat event audit siklus hidup jurnal secara append-only tanpa menyimpan kredensial sensitif.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $journalId,
        JournalAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): JournalAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return JournalAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'journal_id' => $journalId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
