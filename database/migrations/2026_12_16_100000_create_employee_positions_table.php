<?php

use App\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        // انقل الوظائف النصية الحالية إلى القائمة القابلة للاختيار
        $rows = DB::table('employees')
            ->select('tenant_id', 'position')
            ->whereNotNull('position')
            ->where('position', '!=', '')
            ->distinct()
            ->get();

        $now = now();
        foreach ($rows as $row) {
            if (! $row->tenant_id || ! filled($row->position)) {
                continue;
            }

            DB::table('employee_positions')->updateOrInsert(
                [
                    'tenant_id' => $row->tenant_id,
                    'name' => trim((string) $row->position),
                ],
                [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        app(PermissionSyncService::class)->sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_positions');
    }
};
