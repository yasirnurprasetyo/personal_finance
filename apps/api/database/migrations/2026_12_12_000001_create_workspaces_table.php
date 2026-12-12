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
        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('type', 20);
            $table->text('description')->nullable();
            $table->foreignUuid('owner_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->index('owner_id');
            $table->index('type');
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE workspaces ADD CONSTRAINT workspaces_type_check CHECK (type IN ('PERSONAL', 'FAMILY', 'SHARED'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
