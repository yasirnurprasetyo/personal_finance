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
        Schema::create('cash_bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->foreignUuid('linked_coa_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->string('name', 150);
            $table->string('account_type', 20);
            $table->string('institution_name', 150)->nullable();
            $table->string('account_number', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('linked_coa_id');
            $table->index('workspace_id');
            $table->index(['workspace_id', 'account_type']);
            $table->index(['workspace_id', 'is_active']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cash_bank_accounts ADD CONSTRAINT cash_bank_accounts_account_type_check CHECK (account_type IN ('CASH', 'BANK', 'E_WALLET'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cash_bank_accounts DROP CONSTRAINT IF EXISTS cash_bank_accounts_account_type_check');
        }

        Schema::dropIfExists('cash_bank_accounts');
    }
};
