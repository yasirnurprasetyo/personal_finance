<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liability_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->uuid('liability_id');
            $table->string('event_type', 40);
            $table->foreignUuid('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('event_timestamp');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['workspace_id', 'liability_id', 'event_timestamp'], 'liability_audit_ws_liab_ts_idx');
            $table->index(['workspace_id', 'event_type']);
            $table->index('actor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liability_audit_events');
    }
};
