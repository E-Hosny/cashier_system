<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('closing_photo_report_submissions')) {
            return;
        }

        Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
            if (! Schema::hasColumn('closing_photo_report_submissions', 'fridge_shortage_employee_id')) {
                $table->unsignedBigInteger('fridge_shortage_employee_id')->nullable()->after('fridge_counted_at');
            }
            if (! Schema::hasColumn('closing_photo_report_submissions', 'fridge_shortage_discount_id')) {
                $table->unsignedBigInteger('fridge_shortage_discount_id')->nullable()->after('fridge_shortage_employee_id');
            }
            if (! Schema::hasColumn('closing_photo_report_submissions', 'fridge_shortage_amount')) {
                $table->decimal('fridge_shortage_amount', 10, 2)
                    ->nullable()
                    ->after('fridge_shortage_discount_id');
            }
        });

        try {
            Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
                $table->foreign('fridge_shortage_employee_id', 'cpr_fridge_shortage_emp_fk')
                    ->references('id')
                    ->on('employees')
                    ->nullOnDelete();
            });
        } catch (\Throwable $e) {
            // already exists
        }

        try {
            Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
                $table->foreign('fridge_shortage_discount_id', 'cpr_fridge_shortage_disc_fk')
                    ->references('id')
                    ->on('employee_discounts')
                    ->nullOnDelete();
            });
        } catch (\Throwable $e) {
            // already exists
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('closing_photo_report_submissions')) {
            return;
        }

        try {
            Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
                $table->dropForeign('cpr_fridge_shortage_disc_fk');
            });
        } catch (\Throwable $e) {
        }

        try {
            Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
                $table->dropForeign('cpr_fridge_shortage_emp_fk');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('closing_photo_report_submissions', function (Blueprint $table) {
            $cols = [];
            foreach (['fridge_shortage_discount_id', 'fridge_shortage_employee_id', 'fridge_shortage_amount'] as $col) {
                if (Schema::hasColumn('closing_photo_report_submissions', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
