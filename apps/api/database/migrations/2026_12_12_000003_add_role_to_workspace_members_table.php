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
        Schema::table('workspace_members', function (Blueprint $table) {
            $table->string('role', 20)->default('MEMBER')->after('user_id');
            $table->index('role');
            $table->index(['workspace_id', 'role']);
        });

        // Migrasi data eksisting secara aman: pemilik workspace menjadi OWNER, lainnya MEMBER.
        $owners = DB::table('workspaces')->select('id', 'owner_id')->get();
        foreach ($owners as $workspace) {
            DB::table('workspace_members')
                ->where('workspace_id', $workspace->id)
                ->where('user_id', $workspace->owner_id)
                ->update(['role' => 'OWNER']);
        }

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE workspace_members ADD CONSTRAINT workspace_members_role_check CHECK (role IN ('OWNER', 'ADMIN', 'MEMBER', 'VIEWER'))");
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX workspace_members_single_owner_unique ON workspace_members (workspace_id) WHERE role = 'OWNER'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS workspace_members_single_owner_unique');
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE workspace_members DROP CONSTRAINT IF EXISTS workspace_members_role_check');
        }

        Schema::table('workspace_members', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'role']);
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
