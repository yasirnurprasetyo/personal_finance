<?php

namespace App\Services;

use App\Enums\JournalAuditEventType;
use App\Models\JournalAuditEvent;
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
        $sanitizedMetadata = $this->sanitizeMetadata($metadata);

        return JournalAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'journal_id' => $journalId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $forbiddenKeys = ['password', 'token', 'secret', 'cookie', 'authorization', 'pin', 'cvv'];
        $cleaned = [];

        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), $forbiddenKeys, true)) {
                continue;
            }

            if (is_array($value)) {
                $cleaned[$key] = $this->sanitizeMetadata($value);
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }
}
