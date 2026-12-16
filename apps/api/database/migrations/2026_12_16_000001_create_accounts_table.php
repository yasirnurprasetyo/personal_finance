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
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('account_type', 20);
            $table->string('normal_balance', 10);
            $table->uuid('parent_id')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['workspace_id', 'code']);
            $table->index('workspace_id');
            $table->index(['workspace_id', 'account_type']);
            $table->index(['workspace_id', 'is_active']);
            $table->index(['workspace_id', 'parent_id']);
            $table->index('parent_id');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreign('parent_id')
                ->references('id')
                ->on('accounts')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_account_type_check CHECK (account_type IN ('ASSET', 'LIABILITY', 'EQUITY', 'INCOME', 'EXPENSE'))");
            DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_normal_balance_check CHECK (normal_balance IN ('DEBIT', 'CREDIT'))");
            DB::statement('ALTER TABLE accounts ADD CONSTRAINT accounts_no_self_parent_check CHECK (parent_id IS NULL OR parent_id <> id)');
            DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_normal_balance_match_check CHECK ((account_type IN ('ASSET', 'EXPENSE') AND normal_balance = 'DEBIT') OR (account_type IN ('LIABILITY', 'EQUITY', 'INCOME') AND normal_balance = 'CREDIT'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_normal_balance_match_check');
            DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_no_self_parent_check');
            DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_normal_balance_check');
            DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_account_type_check');
        }

        Schema::dropIfExists('accounts');
    }
};
