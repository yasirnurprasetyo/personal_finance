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
        Schema::create('related_parties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('party_type', 20);
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('workspace_id');
            $table->index(['workspace_id', 'party_type']);
            $table->index(['workspace_id', 'is_active']);
            $table->index(['workspace_id', 'name']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE related_parties ADD CONSTRAINT related_parties_party_type_check CHECK (party_type IN ('CUSTOMER', 'SUPPLIER', 'EMPLOYEE', 'OTHER'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE related_parties DROP CONSTRAINT IF EXISTS related_parties_party_type_check');
        }

        Schema::dropIfExists('related_parties');
    }
};
