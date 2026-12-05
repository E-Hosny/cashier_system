<?php

use App\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fridge_unit_barcodes')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                if (! Schema::hasColumn('fridge_unit_barcodes', 'wasted_at')) {
                    $table->timestamp('wasted_at')->nullable()->after('sold_at');
                }
                if (! Schema::hasColumn('fridge_unit_barcodes', 'wasted_by')) {
                    $table->foreignId('wasted_by')
                        ->nullable()
                        ->after('wasted_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('fridge_unit_barcodes', 'waste_note')) {
                    $table->string('waste_note', 255)->nullable()->after('wasted_by');
                }
            });
        }

        app(PermissionSyncService::class)->sync();
    }

    public function down(): void
    {
        if (Schema::hasTable('fridge_unit_barcodes')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                if (Schema::hasColumn('fridge_unit_barcodes', 'wasted_by')) {
                    $table->dropConstrainedForeignId('wasted_by');
                }
                foreach (['wasted_at', 'waste_note'] as $column) {
                    if (Schema::hasColumn('fridge_unit_barcodes', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
