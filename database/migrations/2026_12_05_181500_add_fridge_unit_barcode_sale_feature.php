<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && ! Schema::hasColumn('tenants', 'fridge_barcode_sale_enabled')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->boolean('fridge_barcode_sale_enabled')->default(false)->after('sales_report_show_refunds');
            });
        }

        if (Schema::hasTable('fridge_product_configs')
            && ! Schema::hasColumn('fridge_product_configs', 'exclude_from_barcode_sale')) {
            Schema::table('fridge_product_configs', function (Blueprint $table) {
                $table->boolean('exclude_from_barcode_sale')->default(false)->after('exclude_from_closing_count');
            });
        }

        if (! Schema::hasTable('fridge_unit_barcodes')) {
            Schema::create('fridge_unit_barcodes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('fridge_pending_label_id')
                    ->nullable()
                    ->constrained('fridge_pending_labels')
                    ->nullOnDelete();
                $table->foreignId('fridge_product_config_id')
                    ->constrained('fridge_product_configs')
                    ->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('size')->default('');
                $table->string('unit_code', 32)->unique();
                $table->timestamp('coded_at')->nullable();
                $table->timestamp('printed_at')->nullable();
                $table->string('status', 20)->default('in_stock'); // in_stock|sold|void
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->unsignedBigInteger('order_item_id')->nullable();
                $table->timestamp('sold_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'branch_id']);
                $table->index(['fridge_pending_label_id']);
                $table->index(['product_id', 'size', 'branch_id', 'status']);
                $table->index(['order_item_id']);
            });
        }

        if (Schema::hasTable('order_items') && ! Schema::hasColumn('order_items', 'fridge_unit_barcode_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->foreignId('fridge_unit_barcode_id')
                    ->nullable()
                    ->after('from_fridge')
                    ->constrained('fridge_unit_barcodes')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('fridge_unit_barcodes')
            && Schema::hasTable('order_items')
            && Schema::hasColumn('fridge_unit_barcodes', 'order_item_id')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                $table->foreign('order_item_id')
                    ->references('id')
                    ->on('order_items')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'fridge_unit_barcode_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('fridge_unit_barcode_id');
            });
        }

        Schema::dropIfExists('fridge_unit_barcodes');

        if (Schema::hasTable('fridge_product_configs')
            && Schema::hasColumn('fridge_product_configs', 'exclude_from_barcode_sale')) {
            Schema::table('fridge_product_configs', function (Blueprint $table) {
                $table->dropColumn('exclude_from_barcode_sale');
            });
        }

        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'fridge_barcode_sale_enabled')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('fridge_barcode_sale_enabled');
            });
        }
    }
};
