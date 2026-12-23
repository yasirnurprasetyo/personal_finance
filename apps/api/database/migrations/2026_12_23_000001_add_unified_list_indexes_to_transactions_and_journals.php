<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->index(['workspace_id', 'amount'], 'ft_workspace_amount_idx');
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->index(['workspace_id', 'total_debit'], 'je_workspace_total_debit_idx');
            $table->index(['workspace_id', 'reversed_at'], 'je_workspace_reversed_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->dropIndex('ft_workspace_amount_idx');
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex('je_workspace_total_debit_idx');
            $table->dropIndex('je_workspace_reversed_at_idx');
        });
    }
};
