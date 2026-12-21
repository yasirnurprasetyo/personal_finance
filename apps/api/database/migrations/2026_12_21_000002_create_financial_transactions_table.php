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
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('transaction_number', 50)->nullable();
            $table->string('transaction_type', 20);
            $table->date('transaction_date');
            $table->decimal('amount', 20, 2);
            $table->foreignUuid('category_id')
                ->nullable()
                ->constrained('categories')
                ->restrictOnDelete();
            $table->foreignUuid('cash_bank_account_id')
                ->nullable()
                ->constrained('cash_bank_accounts')
                ->restrictOnDelete();
            $table->foreignUuid('source_account_id')
                ->nullable()
                ->constrained('cash_bank_accounts')
                ->restrictOnDelete();
            $table->foreignUuid('destination_account_id')
                ->nullable()
                ->constrained('cash_bank_accounts')
                ->restrictOnDelete();
            $table->foreignUuid('payment_method_id')
                ->nullable()
                ->constrained('payment_methods')
                ->restrictOnDelete();
            $table->foreignUuid('related_party_id')
                ->nullable()
                ->constrained('related_parties')
                ->restrictOnDelete();
            $table->foreignUuid('journal_entry_id')
                ->nullable()
                ->constrained('journal_entries')
                ->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->foreignUuid('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignUuid('posted_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index('workspace_id');
            $table->index(['workspace_id', 'transaction_type']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'transaction_date']);
            $table->index(['workspace_id', 'created_at']);
            $table->index('category_id');
            $table->index('cash_bank_account_id');
            $table->index('source_account_id');
            $table->index('destination_account_id');
            $table->index('payment_method_id');
            $table->index('related_party_id');
            $table->index('created_by');
            $table->index('posted_by');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT financial_transactions_type_check CHECK (transaction_type IN ('INCOME', 'EXPENSE', 'TRANSFER'))");
            DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT financial_transactions_status_check CHECK (status IN ('DRAFT', 'POSTED'))");
            DB::statement('ALTER TABLE financial_transactions ADD CONSTRAINT financial_transactions_amount_positive_check CHECK (amount > 0)');
            DB::statement('ALTER TABLE financial_transactions ADD CONSTRAINT financial_transactions_transfer_distinct_accounts_check CHECK (source_account_id IS NULL OR destination_account_id IS NULL OR source_account_id <> destination_account_id)');
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX financial_transactions_workspace_number_unique ON financial_transactions (workspace_id, transaction_number) WHERE transaction_number IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX financial_transactions_journal_entry_unique ON financial_transactions (journal_entry_id) WHERE journal_entry_id IS NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS financial_transactions_journal_entry_unique');
            DB::statement('DROP INDEX IF EXISTS financial_transactions_workspace_number_unique');
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT IF EXISTS financial_transactions_transfer_distinct_accounts_check');
            DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT IF EXISTS financial_transactions_amount_positive_check');
            DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT IF EXISTS financial_transactions_status_check');
            DB::statement('ALTER TABLE financial_transactions DROP CONSTRAINT IF EXISTS financial_transactions_type_check');
        }

        Schema::dropIfExists('financial_transactions');
    }
};
