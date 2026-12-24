<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('asset_code', 50);
            $table->string('name', 150);
            $table->string('asset_category', 80);
            $table->text('description')->nullable();
            $table->date('acquisition_date')->nullable();
            $table->decimal('acquisition_cost', 20, 2)->default('0.00');
            $table->decimal('current_value', 20, 2)->default('0.00');
            $table->decimal('carrying_amount', 20, 2)->default('0.00');
            $table->foreignUuid('asset_coa_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->string('acquisition_method', 50)->nullable();
            $table->string('registration_mode', 30)->default('HISTORICAL');
            $table->boolean('is_historical')->default(true);
            $table->foreignUuid('opening_journal_entry_id')
                ->nullable()
                ->constrained('journal_entries')
                ->restrictOnDelete();
            $table->string('location', 150)->nullable();
            $table->foreignUuid('related_party_id')
                ->nullable()
                ->constrained('related_parties')
                ->restrictOnDelete();
            $table->string('status', 20)->default('ACTIVE');
            $table->date('disposed_at')->nullable();
            $table->text('disposal_notes')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'asset_code'], 'assets_workspace_code_unique');
            $table->unique('opening_journal_entry_id', 'assets_opening_journal_unique');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'asset_category']);
            $table->index(['workspace_id', 'is_historical']);
            $table->index('asset_coa_id');
            $table->index('related_party_id');
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_status_check CHECK (status IN ('ACTIVE', 'DISPOSED'))");
            DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_registration_mode_check CHECK (registration_mode IN ('HISTORICAL', 'OPENING_BALANCE', 'ACQUISITION'))");
            DB::statement('ALTER TABLE assets ADD CONSTRAINT assets_acquisition_cost_non_negative_check CHECK (acquisition_cost >= 0)');
            DB::statement('ALTER TABLE assets ADD CONSTRAINT assets_current_value_non_negative_check CHECK (current_value >= 0)');
            DB::statement('ALTER TABLE assets ADD CONSTRAINT assets_carrying_amount_non_negative_check CHECK (carrying_amount >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_carrying_amount_non_negative_check');
            DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_current_value_non_negative_check');
            DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_acquisition_cost_non_negative_check');
            DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_registration_mode_check');
            DB::statement('ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_status_check');
        }

        Schema::dropIfExists('assets');
    }
};
