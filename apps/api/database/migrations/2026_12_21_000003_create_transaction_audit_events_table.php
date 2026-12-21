<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transaction_audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->uuid('transaction_id');
            $table->string('event_type', 40);
            $table->foreignUuid('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('event_timestamp');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('workspace_id');
            $table->index('transaction_id');
            $table->index(['workspace_id', 'transaction_id']);
            $table->index(['workspace_id', 'event_type']);
            $table->index('actor_id');
            $table->index('event_timestamp');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE transaction_audit_events ADD CONSTRAINT transaction_audit_events_type_check CHECK (event_type IN ('TRANSACTION_CREATED', 'TRANSACTION_UPDATED', 'TRANSACTION_DELETED', 'TRANSACTION_POSTED'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transaction_audit_events DROP CONSTRAINT IF EXISTS transaction_audit_events_type_check');
        }

        Schema::dropIfExists('transaction_audit_events');
    }
};
