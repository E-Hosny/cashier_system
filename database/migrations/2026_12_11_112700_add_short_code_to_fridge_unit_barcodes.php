<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fridge_unit_barcodes')) {
            return;
        }

        Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
            if (! Schema::hasColumn('fridge_unit_barcodes', 'short_code')) {
                $table->string('short_code', 4)->nullable()->after('unit_code');
                $table->index(['branch_id', 'short_code', 'status'], 'fridge_units_branch_short_status_idx');
            }
        });

        // تعبئة الأكواد القصيرة للوحدات الحالية في المخزون (فريدة لكل فرع بين in_stock)
        $rows = DB::table('fridge_unit_barcodes')
            ->where('status', 'in_stock')
            ->where(function ($q) {
                $q->whereNull('short_code')->orWhere('short_code', '');
            })
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get(['id', 'branch_id']);

        $usedByBranch = [];
        foreach (
            DB::table('fridge_unit_barcodes')
                ->where('status', 'in_stock')
                ->whereNotNull('short_code')
                ->where('short_code', '!=', '')
                ->get(['branch_id', 'short_code']) as $existing
        ) {
            $bid = (int) $existing->branch_id;
            $usedByBranch[$bid][$existing->short_code] = true;
        }

        foreach ($rows as $row) {
            $bid = (int) $row->branch_id;
            if (! isset($usedByBranch[$bid])) {
                $usedByBranch[$bid] = [];
            }

            $code = null;
            for ($i = 0; $i < 200; $i++) {
                $candidate = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                if (! isset($usedByBranch[$bid][$candidate])) {
                    $code = $candidate;
                    break;
                }
            }

            if ($code === null) {
                // احتياطي تسلسلي لو العشوائي فشل
                for ($n = 0; $n <= 9999; $n++) {
                    $candidate = str_pad((string) $n, 4, '0', STR_PAD_LEFT);
                    if (! isset($usedByBranch[$bid][$candidate])) {
                        $code = $candidate;
                        break;
                    }
                }
            }

            if ($code === null) {
                continue;
            }

            $usedByBranch[$bid][$code] = true;
            DB::table('fridge_unit_barcodes')->where('id', $row->id)->update(['short_code' => $code]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fridge_unit_barcodes')) {
            return;
        }

        Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
            if (Schema::hasColumn('fridge_unit_barcodes', 'short_code')) {
                $table->dropIndex('fridge_units_branch_short_status_idx');
                $table->dropColumn('short_code');
            }
        });
    }
};
