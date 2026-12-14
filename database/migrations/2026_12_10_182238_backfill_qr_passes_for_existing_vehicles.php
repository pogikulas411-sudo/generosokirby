<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('vehicles')
            ->whereNull('current_pass_id')
            ->orderBy('id')
            ->chunkById(100, function ($vehicles): void {
                foreach ($vehicles as $vehicle) {
                    DB::table('vehicles')
                        ->where('id', $vehicle->id)
                        ->whereNull('current_pass_id')
                        ->update(['current_pass_id' => bin2hex(random_bytes(32))]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep generated pass IDs so rollback does not invalidate already-issued vehicle QR codes.
    }
};
