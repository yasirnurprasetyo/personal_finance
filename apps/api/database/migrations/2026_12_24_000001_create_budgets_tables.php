<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'year'], 'budget_sequences_workspace_year_unique');
        });

        Schema::create('budgets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('budget_number', 50);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('period_type', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('DRAFT');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'budget_number'], 'budgets_workspace_number_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'start_date', 'end_date']);
            $table->index('created_by');
        });

        Schema::create('budget_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('budget_id')
                ->constrained('budgets')
                ->cascadeOnDelete();
            $table->foreignUuid('category_id')
                ->constrained('categories')
                ->restrictOnDelete();
            $table->decimal('planned_amount', 20, 2);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['budget_id', 'category_id'], 'budget_items_budget_category_unique');
            $table->index('category_id');
        });

        Schema::create('budget_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->uuid('budget_id');
            $table->string('event_type', 40);
            $table->foreignUuid('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('event_timestamp');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['workspace_id', 'budget_id', 'event_timestamp'], 'budget_audit_ws_budget_ts_idx');
            $table->index(['workspace_id', 'event_type']);
            $table->index('actor_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_period_type_check CHECK (period_type IN ('MONTHLY', 'YEARLY'))");
            DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_status_check CHECK (status IN ('DRAFT', 'ACTIVE', 'CLOSED'))");
            DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_date_range_check CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_planned_amount_positive_check CHECK (planned_amount > 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE budget_items DROP CONSTRAINT IF EXISTS budget_items_planned_amount_positive_check');
            DB::statement('ALTER TABLE budgets DROP CONSTRAINT IF EXISTS budgets_date_range_check');
            DB::statement('ALTER TABLE budgets DROP CONSTRAINT IF EXISTS budgets_status_check');
            DB::statement('ALTER TABLE budgets DROP CONSTRAINT IF EXISTS budgets_period_type_check');
        }

        Schema::dropIfExists('budget_audit_events');
        Schema::dropIfExists('budget_items');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('budget_sequences');
    }
};
