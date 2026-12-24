<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_goal_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'year'], 'savings_goal_sequences_workspace_year_unique');
        });

        Schema::create('savings_goals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('goal_number', 50);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('target_amount', 20, 2);
            $table->date('start_date');
            $table->date('target_date')->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'goal_number'], 'savings_goals_workspace_number_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'status']);
            $table->index('created_by');
        });

        Schema::create('savings_goal_contributions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->foreignUuid('savings_goal_id')
                ->constrained('savings_goals')
                ->restrictOnDelete();
            $table->date('contribution_date');
            $table->decimal('amount', 20, 2);
            $table->text('description')->nullable();
            $table->foreignUuid('transfer_transaction_id')
                ->nullable()
                ->constrained('financial_transactions')
                ->restrictOnDelete();
            $table->string('status', 30)->default('VALID');
            $table->timestamp('invalidated_at')->nullable();
            $table->text('invalidation_reason')->nullable();
            $table->foreignUuid('cancelled_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->index('workspace_id');
            $table->index(['workspace_id', 'savings_goal_id', 'status'], 'sgc_ws_goal_status_idx');
            $table->index(['workspace_id', 'transfer_transaction_id'], 'sgc_ws_transfer_idx');
            $table->index('created_by');
        });

        Schema::create('savings_goal_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->uuid('savings_goal_id');
            $table->string('event_type', 40);
            $table->foreignUuid('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('event_timestamp');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['workspace_id', 'savings_goal_id', 'event_timestamp'], 'sg_audit_ws_goal_ts_idx');
            $table->index(['workspace_id', 'event_type']);
            $table->index('actor_id');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_status_check CHECK (status IN ('ACTIVE', 'PAUSED', 'COMPLETED', 'CANCELLED'))");
            DB::statement('ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_target_amount_positive_check CHECK (target_amount > 0)');
            DB::statement('ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_target_date_check CHECK (target_date IS NULL OR target_date >= start_date)');
            DB::statement("ALTER TABLE savings_goal_contributions ADD CONSTRAINT sgc_status_check CHECK (status IN ('VALID', 'CANCELLED', 'INVALIDATED_BY_REVERSAL'))");
            DB::statement('ALTER TABLE savings_goal_contributions ADD CONSTRAINT sgc_amount_positive_check CHECK (amount > 0)');
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX sgc_valid_transfer_unique ON savings_goal_contributions (transfer_transaction_id) WHERE transfer_transaction_id IS NOT NULL AND status = 'VALID'");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS sgc_valid_transfer_unique');
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE savings_goal_contributions DROP CONSTRAINT IF EXISTS sgc_amount_positive_check');
            DB::statement('ALTER TABLE savings_goal_contributions DROP CONSTRAINT IF EXISTS sgc_status_check');
            DB::statement('ALTER TABLE savings_goals DROP CONSTRAINT IF EXISTS savings_goals_target_date_check');
            DB::statement('ALTER TABLE savings_goals DROP CONSTRAINT IF EXISTS savings_goals_target_amount_positive_check');
            DB::statement('ALTER TABLE savings_goals DROP CONSTRAINT IF EXISTS savings_goals_status_check');
        }

        Schema::dropIfExists('savings_goal_audit_events');
        Schema::dropIfExists('savings_goal_contributions');
        Schema::dropIfExists('savings_goals');
        Schema::dropIfExists('savings_goal_sequences');
    }
};
