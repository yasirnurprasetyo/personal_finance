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
        Schema::create('transaction_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'year']);
            $table->index('workspace_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transaction_sequences ADD CONSTRAINT transaction_sequences_year_check CHECK (year >= 1900 AND year <= 9999)');
            DB::statement('ALTER TABLE transaction_sequences ADD CONSTRAINT transaction_sequences_last_number_check CHECK (last_number >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transaction_sequences DROP CONSTRAINT IF EXISTS transaction_sequences_last_number_check');
            DB::statement('ALTER TABLE transaction_sequences DROP CONSTRAINT IF EXISTS transaction_sequences_year_check');
        }

        Schema::dropIfExists('transaction_sequences');
    }
};
