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
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->uuid('reversal_of_id')->nullable()->after('posted_at');
            $table->timestamp('reversed_at')->nullable()->after('reversal_of_id');
            $table->foreignUuid('reversed_by')
                ->nullable()
                ->after('reversed_at')
                ->constrained('users')
                ->restrictOnDelete();

            $table->index('reversal_of_id');
            $table->index('reversed_at');
            $table->index('reversed_by');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreign('reversal_of_id')
                ->references('id')
                ->on('journal_entries')
                ->restrictOnDelete();
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_no_self_reversal_check CHECK (reversal_of_id IS NULL OR reversal_of_id <> id)');
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX journal_entries_reversal_of_id_unique ON journal_entries (reversal_of_id) WHERE reversal_of_id IS NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS journal_entries_reversal_of_id_unique');
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE journal_entries DROP CONSTRAINT IF EXISTS journal_entries_no_self_reversal_check');
        }

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropForeign(['reversal_of_id']);
            $table->dropForeign(['reversed_by']);
            $table->dropIndex(['reversal_of_id']);
            $table->dropIndex(['reversed_at']);
            $table->dropIndex(['reversed_by']);
            $table->dropColumn(['reversal_of_id', 'reversed_at', 'reversed_by']);
        });
    }
};
