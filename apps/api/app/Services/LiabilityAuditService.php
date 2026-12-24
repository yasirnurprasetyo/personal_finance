<?php

namespace App\Services;

use App\Enums\LiabilityAuditEventType;
use App\Models\LiabilityAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class LiabilityAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $liabilityId,
        LiabilityAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): LiabilityAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return LiabilityAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'liability_id' => $liabilityId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
