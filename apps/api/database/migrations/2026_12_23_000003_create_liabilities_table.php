<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('liability_code', 50);
            $table->string('name', 150);
            $table->string('liability_type', 50);
            $table->string('creditor_name', 150)->nullable();
            $table->foreignUuid('related_party_id')
                ->nullable()
                ->constrained('related_parties')
                ->restrictOnDelete();
            $table->foreignUuid('liability_coa_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->decimal('initial_amount', 20, 2)->default('0.00');
            $table->decimal('outstanding_amount', 20, 2)->default('0.00');
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('interest_rate', 7, 4)->nullable();
            $table->text('description')->nullable();
            $table->string('registration_mode', 30)->default('HISTORICAL');
            $table->boolean('is_historical')->default(true);
            $table->foreignUuid('opening_journal_entry_id')
                ->nullable()
                ->constrained('journal_entries')
                ->restrictOnDelete();
            $table->string('status', 20)->default('ACTIVE');
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'liability_code'], 'liabilities_workspace_code_unique');
            $table->unique('opening_journal_entry_id', 'liabilities_opening_journal_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'liability_type']);
            $table->index(['workspace_id', 'is_historical']);
            $table->index('liability_coa_id');
            $table->index('related_party_id');
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE liabilities ADD CONSTRAINT liabilities_status_check CHECK (status IN ('ACTIVE', 'PAID_OFF'))");
            DB::statement("ALTER TABLE liabilities ADD CONSTRAINT liabilities_registration_mode_check CHECK (registration_mode IN ('HISTORICAL', 'OPENING_BALANCE', 'RECOGNITION'))");
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT liabilities_initial_amount_non_negative_check CHECK (initial_amount >= 0)');
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT liabilities_outstanding_amount_non_negative_check CHECK (outstanding_amount >= 0)');
            DB::statement('ALTER TABLE liabilities ADD CONSTRAINT liabilities_interest_rate_non_negative_check CHECK (interest_rate IS NULL OR interest_rate >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE liabilities DROP CONSTRAINT IF EXISTS liabilities_interest_rate_non_negative_check');
            DB::statement('ALTER TABLE liabilities DROP CONSTRAINT IF EXISTS liabilities_outstanding_amount_non_negative_check');
            DB::statement('ALTER TABLE liabilities DROP CONSTRAINT IF EXISTS liabilities_initial_amount_non_negative_check');
            DB::statement('ALTER TABLE liabilities DROP CONSTRAINT IF EXISTS liabilities_registration_mode_check');
            DB::statement('ALTER TABLE liabilities DROP CONSTRAINT IF EXISTS liabilities_status_check');
        }

        Schema::dropIfExists('liabilities');
    }
};
