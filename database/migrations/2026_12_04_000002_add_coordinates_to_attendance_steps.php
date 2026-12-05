<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->decimal('break_in_latitude', 10, 7)->nullable()->after('break_in_at');
            $table->decimal('break_in_longitude', 10, 7)->nullable()->after('break_in_latitude');
            $table->decimal('break_out_latitude', 10, 7)->nullable()->after('break_out_at');
            $table->decimal('break_out_longitude', 10, 7)->nullable()->after('break_out_latitude');
            $table->decimal('clock_out_latitude', 10, 7)->nullable()->after('clock_out_at');
            $table->decimal('clock_out_longitude', 10, 7)->nullable()->after('clock_out_latitude');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn([
                'break_in_latitude', 'break_in_longitude',
                'break_out_latitude', 'break_out_longitude',
                'clock_out_latitude', 'clock_out_longitude',
            ]);
        });
    }
};
