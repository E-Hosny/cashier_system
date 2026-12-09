<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('promo_juice_run_enabled')->default(false);
        });

        // تفعيل الحملة لتينانت عم حسني فقط (بالاسم أو التينانت الافتراضي الحامل للوجو).
        DB::table('tenants')
            ->where(function ($q) {
                $q->where('name', 'like', '%حسني%')
                    ->orWhere('name', 'like', '%hosny%')
                    ->orWhere('name', 'like', '%Hosny%')
                    ->orWhere('slug', 'like', '%hosny%')
                    ->orWhere('id', 1);
            })
            ->update(['promo_juice_run_enabled' => true]);

        // أي تينانت آخر يبقى مغلق صراحة.
        DB::table('tenants')
            ->where('promo_juice_run_enabled', false)
            ->update(['promo_juice_run_enabled' => false]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('promo_juice_run_enabled');
        });
    }
};
