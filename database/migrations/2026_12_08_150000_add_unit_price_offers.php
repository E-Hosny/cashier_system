<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('kind', 32)->default('bundle')->after('description');
            $table->unsignedSmallInteger('min_quantity')->nullable()->after('offer_price');
            $table->foreignId('category_id')->nullable()->after('min_quantity')->constrained()->nullOnDelete();
        });

        // Avoid doctrine/dbal dependency for column change.
        \Illuminate\Support\Facades\DB::statement('ALTER TABLE offers MODIFY offer_price DECIMAL(10,2) NULL');

        Schema::create('offer_unit_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('size', 64)->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();

            $table->index(['offer_id', 'product_id', 'size']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_unit_prices');

        Schema::table('offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['kind', 'min_quantity']);
        });

        \Illuminate\Support\Facades\DB::statement('ALTER TABLE offers MODIFY offer_price DECIMAL(10,2) NOT NULL');
    }
};
