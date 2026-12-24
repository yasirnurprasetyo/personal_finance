<?php

namespace App\Services;

use App\Enums\SavingsGoalAuditEventType;
use App\Models\SavingsGoalAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class SavingsGoalAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $savingsGoalId,
        SavingsGoalAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): SavingsGoalAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return SavingsGoalAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'savings_goal_id' => $savingsGoalId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
