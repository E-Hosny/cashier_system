<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_unit_prices', function (Blueprint $table) {
            $table->foreignId('category_id')
                ->nullable()
                ->after('product_id')
                ->constrained()
                ->cascadeOnDelete();
        });

        // Backfill category-level rows that previously relied on offers.category_id.
        DB::table('offer_unit_prices')
            ->whereNull('product_id')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $categoryId = DB::table('offers')->where('id', $row->offer_id)->value('category_id');
                    if ($categoryId) {
                        DB::table('offer_unit_prices')
                            ->where('id', $row->id)
                            ->update(['category_id' => $categoryId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('offer_unit_prices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
