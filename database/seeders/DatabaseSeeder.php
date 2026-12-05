<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /** Menyediakan akun demo, shift awal, dan titik kantor contoh untuk simulasi. */
    public function run(): void
    {
        DB::table('users')->updateOrInsert(
            ['email' => 'hr@itaka.co.id'],
            ['name' => 'HR ITAKA', 'password' => Hash::make('password'), 'role' => 'hr',
                'employee_code' => 'HR001', 'job_title' => 'Human Resources', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now()]
        );
        DB::table('users')->updateOrInsert(
            ['email' => 'karyawan@itaka.co.id'],
            ['name' => 'Rizky Setiawan', 'password' => Hash::make('password'), 'role' => 'employee',
                'employee_code' => 'EMP001', 'job_title' => 'Staff IT', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now()]
        );

        $shiftAwal = [
            ['name' => 'Shift Pagi', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start_time' => '12:00', 'break_end_time' => '13:00'],
            ['name' => 'Shift Siang', 'start_time' => '14:00', 'end_time' => '23:00', 'break_start_time' => '18:00', 'break_end_time' => '19:00'],
            ['name' => 'Shift Malam', 'start_time' => '22:00', 'end_time' => '06:00', 'break_start_time' => '02:00', 'break_end_time' => '03:00'],
        ];
        foreach ($shiftAwal as $shift) {
            DB::table('shifts')->updateOrInsert(['name' => $shift['name']], $shift + [
                'break_minutes' => 60, 'late_grace_minutes' => 0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $lokasiEthes = DB::table('work_locations')
            ->whereIn('name', ['Ethes Tech', 'PT. Ethes Tech'])
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['Ethes Tech'])
            ->first(['id']);
        if ($lokasiEthes) {
            DB::table('work_locations')->where('id', $lokasiEthes->id)->update([
                'name' => 'Ethes Tech', 'address' => null,
                'latitude' => -7.2548260, 'longitude' => 110.1850350, 'radius_meters' => 50,
                'is_active' => true, 'deleted_at' => null, 'updated_at' => now(),
            ]);
        } else {
            DB::table('work_locations')->insert([
                'name' => 'Ethes Tech', 'address' => null,
                'latitude' => -7.2548260, 'longitude' => 110.1850350, 'radius_meters' => 50,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
