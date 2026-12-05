<?php

use App\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('raw_material_pending_labels')
            && ! Schema::hasColumn('raw_material_pending_labels', 'received_by')) {
            Schema::table('raw_material_pending_labels', function (Blueprint $table) {
                $table->foreignId('received_by')
                    ->nullable()
                    ->after('received_at')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('fridge_pending_labels')
            && ! Schema::hasColumn('fridge_pending_labels', 'received_by')) {
            Schema::table('fridge_pending_labels', function (Blueprint $table) {
                $table->foreignId('received_by')
                    ->nullable()
                    ->after('received_at')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        app(PermissionSyncService::class)->sync();
    }

    public function down(): void
    {
        if (Schema::hasTable('raw_material_pending_labels')
            && Schema::hasColumn('raw_material_pending_labels', 'received_by')) {
            Schema::table('raw_material_pending_labels', function (Blueprint $table) {
                $table->dropConstrainedForeignId('received_by');
            });
        }

        if (Schema::hasTable('fridge_pending_labels')
            && Schema::hasColumn('fridge_pending_labels', 'received_by')) {
            Schema::table('fridge_pending_labels', function (Blueprint $table) {
                $table->dropConstrainedForeignId('received_by');
            });
        }
    }
};
