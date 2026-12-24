<?php

namespace App\Services;

use App\Enums\AssetAuditEventType;
use App\Models\AssetAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class AssetAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $assetId,
        AssetAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): AssetAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return AssetAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'asset_id' => $assetId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
