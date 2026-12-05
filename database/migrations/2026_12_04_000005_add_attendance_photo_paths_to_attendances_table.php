<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->string('clock_in_photo_path')->nullable()->after('clock_in_longitude');
            $table->string('break_in_photo_path')->nullable()->after('break_in_longitude');
            $table->string('break_out_photo_path')->nullable()->after('break_out_longitude');
            $table->string('clock_out_photo_path')->nullable()->after('clock_out_longitude');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn([
                'clock_in_photo_path',
                'break_in_photo_path',
                'break_out_photo_path',
                'clock_out_photo_path',
            ]);
        });
    }
};
