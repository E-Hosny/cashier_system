<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fridge_unit_barcodes')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                if (! Schema::hasColumn('fridge_unit_barcodes', 'shortage_at')) {
                    $table->timestamp('shortage_at')->nullable()->after('wasted_at');
                }
                if (! Schema::hasColumn('fridge_unit_barcodes', 'shortage_by')) {
                    $table->unsignedBigInteger('shortage_by')->nullable()->after('shortage_at');
                }
                if (! Schema::hasColumn('fridge_unit_barcodes', 'shortage_note')) {
                    $table->string('shortage_note', 255)->nullable()->after('shortage_by');
                }
                if (! Schema::hasColumn('fridge_unit_barcodes', 'shortage_submission_id')) {
                    $table->unsignedBigInteger('shortage_submission_id')->nullable()->after('shortage_note');
                }
            });
        }

        if (Schema::hasTable('closing_photo_report_fridge_counts')) {
            Schema::table('closing_photo_report_fridge_counts', function (Blueprint $table) {
                if (! Schema::hasColumn('closing_photo_report_fridge_counts', 'present_unit_codes')) {
                    $table->json('present_unit_codes')->nullable()->after('diff_qty');
                }
                if (! Schema::hasColumn('closing_photo_report_fridge_counts', 'missing_unit_codes')) {
                    $table->json('missing_unit_codes')->nullable()->after('present_unit_codes');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fridge_unit_barcodes')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                foreach (['shortage_submission_id', 'shortage_note', 'shortage_by', 'shortage_at'] as $col) {
                    if (Schema::hasColumn('fridge_unit_barcodes', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('closing_photo_report_fridge_counts')) {
            Schema::table('closing_photo_report_fridge_counts', function (Blueprint $table) {
                foreach (['missing_unit_codes', 'present_unit_codes'] as $col) {
                    if (Schema::hasColumn('closing_photo_report_fridge_counts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
