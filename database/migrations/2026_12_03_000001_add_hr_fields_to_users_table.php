<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambah identitas karyawan dan pembeda dua peran aplikasi.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('employee')->after('password');
            $table->string('employee_code')->nullable()->unique()->after('role');
            $table->string('job_title')->nullable()->after('employee_code');
            $table->boolean('is_active')->default(true)->after('job_title');
        });
    }

    /**
     * Mengembalikan tabel pengguna ke struktur sebelumnya.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_code']);
            $table->dropColumn(['role', 'employee_code', 'job_title', 'is_active']);
        });
    }
};
