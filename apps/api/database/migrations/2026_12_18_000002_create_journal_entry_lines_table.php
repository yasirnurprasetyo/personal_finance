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
        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('journal_entry_id')
                ->constrained('journal_entries')
                ->cascadeOnDelete();
            $table->foreignUuid('account_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->text('description')->nullable();
            $table->decimal('debit', 20, 2)->default('0.00');
            $table->decimal('credit', 20, 2)->default('0.00');
            $table->unsignedInteger('line_number');
            $table->timestamps();

            $table->unique(['journal_entry_id', 'line_number']);
            $table->index('journal_entry_id');
            $table->index('account_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_entry_lines ADD CONSTRAINT journal_entry_lines_debit_non_negative_check CHECK (debit >= 0)');
            DB::statement('ALTER TABLE journal_entry_lines ADD CONSTRAINT journal_entry_lines_credit_non_negative_check CHECK (credit >= 0)');
            DB::statement('ALTER TABLE journal_entry_lines ADD CONSTRAINT journal_entry_lines_single_side_positive_check CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');
            DB::statement('ALTER TABLE journal_entry_lines ADD CONSTRAINT journal_entry_lines_line_number_positive_check CHECK (line_number >= 1)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_entry_lines DROP CONSTRAINT IF EXISTS journal_entry_lines_line_number_positive_check');
            DB::statement('ALTER TABLE journal_entry_lines DROP CONSTRAINT IF EXISTS journal_entry_lines_single_side_positive_check');
            DB::statement('ALTER TABLE journal_entry_lines DROP CONSTRAINT IF EXISTS journal_entry_lines_credit_non_negative_check');
            DB::statement('ALTER TABLE journal_entry_lines DROP CONSTRAINT IF EXISTS journal_entry_lines_debit_non_negative_check');
        }

        Schema::dropIfExists('journal_entry_lines');
    }
};
