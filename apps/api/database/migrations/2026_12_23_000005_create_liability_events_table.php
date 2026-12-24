<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liability_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->foreignUuid('liability_id')
                ->constrained('liabilities')
                ->restrictOnDelete();
            $table->string('event_type', 30);
            $table->date('event_date');
            $table->decimal('amount', 20, 2);
            $table->decimal('principal_amount', 20, 2)->default('0.00');
            $table->decimal('interest_amount', 20, 2)->default('0.00');
            $table->foreignUuid('counterpart_coa_id')
                ->nullable()
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->foreignUuid('cash_bank_account_id')
                ->nullable()
                ->constrained('cash_bank_accounts')
                ->restrictOnDelete();
            $table->foreignUuid('interest_expense_coa_id')
                ->nullable()
                ->constrained('accounts')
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

            $table->unique('journal_entry_id', 'liability_events_journal_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'liability_id', 'event_date']);
            $table->index(['workspace_id', 'event_type']);
            $table->index('cash_bank_account_id');
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE liability_events ADD CONSTRAINT liability_events_type_check CHECK (event_type IN ('INITIAL_RECOGNITION', 'REPAYMENT', 'LIABILITY_ADJUSTMENT'))");
            DB::statement('ALTER TABLE liability_events ADD CONSTRAINT liability_events_amount_positive_check CHECK (amount > 0)');
            DB::statement('ALTER TABLE liability_events ADD CONSTRAINT liability_events_principal_non_negative_check CHECK (principal_amount >= 0)');
            DB::statement('ALTER TABLE liability_events ADD CONSTRAINT liability_events_interest_non_negative_check CHECK (interest_amount >= 0)');
            DB::statement("ALTER TABLE liability_events ADD CONSTRAINT liability_events_direction_check CHECK (adjustment_direction IS NULL OR adjustment_direction IN ('INCREASE', 'DECREASE'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE liability_events DROP CONSTRAINT IF EXISTS liability_events_direction_check');
            DB::statement('ALTER TABLE liability_events DROP CONSTRAINT IF EXISTS liability_events_interest_non_negative_check');
            DB::statement('ALTER TABLE liability_events DROP CONSTRAINT IF EXISTS liability_events_principal_non_negative_check');
            DB::statement('ALTER TABLE liability_events DROP CONSTRAINT IF EXISTS liability_events_amount_positive_check');
            DB::statement('ALTER TABLE liability_events DROP CONSTRAINT IF EXISTS liability_events_type_check');
        }

        Schema::dropIfExists('liability_events');
    }
};
