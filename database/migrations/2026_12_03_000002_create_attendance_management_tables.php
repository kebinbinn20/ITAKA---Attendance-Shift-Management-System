<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel lokasi, shift, jadwal, absensi, dan pengajuan koreksi.
     */
    public function up(): void
    {
        Schema::create('work_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters')->default(150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->time('start_time');
            $table->time('end_time');
            $table->time('break_start_time')->nullable();
            $table->time('break_end_time')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(60);
            $table->unsignedSmallInteger('late_grace_minutes')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_location_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('shift_name_snapshot');
            $table->string('location_name_snapshot');
            $table->decimal('latitude_snapshot', 10, 7);
            $table->decimal('longitude_snapshot', 10, 7);
            $table->unsignedInteger('radius_meters_snapshot');
            $table->dateTime('scheduled_start_at');
            $table->dateTime('scheduled_end_at');
            $table->time('break_start_time_snapshot')->nullable();
            $table->time('break_end_time_snapshot')->nullable();
            $table->unsignedSmallInteger('break_minutes_snapshot')->default(60);
            $table->unsignedSmallInteger('late_grace_minutes_snapshot')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'work_date']);
            $table->index(['work_date', 'shift_id']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->unique()->constrained()->cascadeOnDelete();
            $table->dateTime('clock_in_at')->nullable();
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->dateTime('break_in_at')->nullable();
            $table->dateTime('break_out_at')->nullable();
            $table->dateTime('clock_out_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('field', 30);
            $table->dateTime('old_value')->nullable();
            $table->dateTime('requested_value');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Menghapus tabel sesuai urutan relasi saat rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('work_locations');
    }
};
