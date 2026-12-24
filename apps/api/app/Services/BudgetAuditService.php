<?php

namespace App\Services;

use App\Enums\BudgetAuditEventType;
use App\Models\BudgetAuditEvent;
use App\Support\AuditMetadataSanitizer;
use Carbon\CarbonInterface;

class BudgetAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $workspaceId,
        string $budgetId,
        BudgetAuditEventType $eventType,
        string $actorId,
        array $metadata = [],
        ?CarbonInterface $timestamp = null,
    ): BudgetAuditEvent {
        $sanitizedMetadata = AuditMetadataSanitizer::sanitize($metadata);

        return BudgetAuditEvent::query()->create([
            'workspace_id' => $workspaceId,
            'budget_id' => $budgetId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_timestamp' => $timestamp ?? now(),
            'metadata' => $sanitizedMetadata === [] ? null : $sanitizedMetadata,
        ]);
    }
}
