<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('role_permissions')) {
            DB::table('role_permissions')
                ->where('module', 'gate-scanner')
                ->where('role', '!=', 'Guard')
                ->update(['allowed' => false, 'updated_at' => now()]);
        }

        if (Schema::hasTable('user_permission_overrides')) {
            DB::table('user_permission_overrides')
                ->where('module', 'gate-scanner')
                ->whereIn('user_id', DB::table('users')->where('role', '!=', 'Guard')->select('id'))
                ->update(['allowed' => false, 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Scanner access remains guard-only after rollback to avoid restoring an unsafe privilege.
    }
};
