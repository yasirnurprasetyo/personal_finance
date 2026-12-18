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
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('journal_number', 50)->nullable();
            $table->date('journal_date');
            $table->text('description');
            $table->string('reference_number', 100)->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->decimal('total_debit', 20, 2)->default('0.00');
            $table->decimal('total_credit', 20, 2)->default('0.00');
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
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'journal_date']);
            $table->index(['workspace_id', 'created_at']);
            $table->index('created_by');
            $table->index('posted_by');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('DRAFT', 'POSTED'))");
            DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_total_debit_non_negative_check CHECK (total_debit >= 0)');
            DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_total_credit_non_negative_check CHECK (total_credit >= 0)');
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX journal_entries_workspace_journal_number_unique ON journal_entries (workspace_id, journal_number) WHERE journal_number IS NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS journal_entries_workspace_journal_number_unique');
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT IF EXISTS journal_entries_total_credit_non_negative_check');
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT IF EXISTS journal_entries_total_debit_non_negative_check');
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT IF EXISTS journal_entries_status_check');
        }

        Schema::dropIfExists('journal_entries');
    }
};
