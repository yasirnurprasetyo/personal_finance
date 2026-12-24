<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->foreignUuid('asset_id')
                ->constrained('assets')
                ->restrictOnDelete();
            $table->string('event_type', 30);
            $table->date('event_date');
            $table->decimal('amount', 20, 2)->default('0.00');
            $table->foreignUuid('counterpart_coa_id')
                ->nullable()
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->foreignUuid('cash_bank_account_id')
                ->nullable()
                ->constrained('cash_bank_accounts')
                ->restrictOnDelete();
            $table->foreignUuid('liability_id')
                ->nullable()
                ->constrained('liabilities')
                ->restrictOnDelete();
            $table->foreignUuid('journal_entry_id')
                ->nullable()
                ->constrained('journal_entries')
                ->restrictOnDelete();
            $table->boolean('is_opening_balance')->default(false);
            $table->string('adjustment_direction', 20)->nullable();
            $table->text('description');
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique('journal_entry_id', 'asset_events_journal_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'asset_id', 'event_date']);
            $table->index(['workspace_id', 'event_type']);
            $table->index('cash_bank_account_id');
            $table->index('liability_id');
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE asset_events ADD CONSTRAINT asset_events_type_check CHECK (event_type IN ('ACQUISITION', 'VALUE_ADJUSTMENT', 'DISPOSAL'))");
            DB::statement('ALTER TABLE asset_events ADD CONSTRAINT asset_events_amount_non_negative_check CHECK (amount >= 0)');
            DB::statement("ALTER TABLE asset_events ADD CONSTRAINT asset_events_direction_check CHECK (adjustment_direction IS NULL OR adjustment_direction IN ('INCREASE', 'DECREASE'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE asset_events DROP CONSTRAINT IF EXISTS asset_events_direction_check');
            DB::statement('ALTER TABLE asset_events DROP CONSTRAINT IF EXISTS asset_events_amount_non_negative_check');
            DB::statement('ALTER TABLE asset_events DROP CONSTRAINT IF EXISTS asset_events_type_check');
        }

        Schema::dropIfExists('asset_events');
    }
};
