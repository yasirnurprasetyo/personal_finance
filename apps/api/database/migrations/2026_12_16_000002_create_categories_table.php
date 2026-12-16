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
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 20);
            $table->uuid('parent_id')->nullable();
            $table->uuid('linked_coa_id')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('linked_coa_id')
                ->references('id')
                ->on('accounts')
                ->restrictOnDelete();

            $table->unique(['workspace_id', 'type', 'name']);
            $table->index('workspace_id');
            $table->index(['workspace_id', 'type']);
            $table->index(['workspace_id', 'is_active']);
            $table->index(['workspace_id', 'parent_id']);
            $table->index('parent_id');
            $table->index('linked_coa_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->foreign('parent_id')
                ->references('id')
                ->on('categories')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_type_check CHECK (type IN ('INCOME', 'EXPENSE'))");
            DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_no_self_parent_check CHECK (parent_id IS NULL OR parent_id <> id)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE categories DROP CONSTRAINT IF EXISTS categories_no_self_parent_check');
            DB::statement('ALTER TABLE categories DROP CONSTRAINT IF EXISTS categories_type_check');
        }

        Schema::dropIfExists('categories');
    }
};
