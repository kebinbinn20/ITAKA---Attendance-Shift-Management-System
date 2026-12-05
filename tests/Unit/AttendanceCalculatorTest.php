<?php

namespace Tests\Unit;

use App\Support\AttendanceCalculator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    /** Shift 22.00–06.00 harus berakhir pada tanggal berikutnya. */
    public function test_shift_lintas_hari_membentuk_waktu_pulang_h_plus_satu(): void
    {
        [$mulai, $selesai] = AttendanceCalculator::shiftDateTimes(
            '2026-10-10',
            '22:00',
            '06:00',
            'Asia/Jakarta'
        );

        $this->assertSame('2026-10-10 22:00', $mulai->format('Y-m-d H:i'));
        $this->assertSame('2026-10-11 06:00', $selesai->format('Y-m-d H:i'));
    }

    /** Shift yang selesai pada hari yang sama tetap memakai tanggal kerja awal. */
    public function test_shift_pagi_tidak_mengubah_tanggal_pulang(): void
    {
        [$mulai, $selesai] = AttendanceCalculator::shiftDateTimes(
            '2026-10-10',
            '08:00',
            '17:00',
            'Asia/Jakarta'
        );

        $this->assertSame('2026-10-10 08:00', $mulai->format('Y-m-d H:i'));
        $this->assertSame('2026-10-10 17:00', $selesai->format('Y-m-d H:i'));
    }

    /** Keterlambatan dibandingkan dengan jadwal karyawan dan waktu lebih awal bernilai nol. */
    public function test_keterlambatan_dihitung_dari_jadwal_masing_masing(): void
    {
        $this->assertSame(
            15,
            AttendanceCalculator::menitTerlambat(
                Carbon::parse('2026-10-10 22:00', 'Asia/Jakarta'),
                Carbon::parse('2026-10-10 22:15', 'Asia/Jakarta')
            )
        );
        $this->assertSame(
            0,
            AttendanceCalculator::menitTerlambat(
                Carbon::parse('2026-10-10 08:00', 'Asia/Jakarta'),
                Carbon::parse('2026-10-10 07:55', 'Asia/Jakarta')
            )
        );
    }

    /** Durasi bersih mengikuti jam aktual dan mengurangi istirahat aktual. */
    public function test_durasi_kerja_bersih_mengurangi_istirahat(): void
    {
        $hasil = AttendanceCalculator::menitKerjaBersih(
            Carbon::parse('2026-10-10 08:10', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 17:00', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 12:00', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 13:00', 'Asia/Jakarta')
        );

        $this->assertSame(470, $hasil);
    }

    public function test_input_ilustratif_shift_normal_menghasilkan_10_menit_dan_7_jam_50_menit(): void
    {
        $masukJadwal = Carbon::parse('2026-10-10 08:00', 'Asia/Jakarta');
        $masukAktual = Carbon::parse('2026-10-10 08:10', 'Asia/Jakarta');

        $this->assertSame(10, AttendanceCalculator::menitTerlambat($masukJadwal, $masukAktual));
        $this->assertSame(470, AttendanceCalculator::menitKerjaBersih(
            $masukAktual,
            Carbon::parse('2026-10-10 17:00', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 12:00', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 13:00', 'Asia/Jakarta')
        ));
    }

    public function test_toleransi_shift_dikurangkan_dari_keterlambatan(): void
    {
        $this->assertSame(5, AttendanceCalculator::menitTerlambat(
            Carbon::parse('2026-10-10 08:00', 'Asia/Jakarta'),
            Carbon::parse('2026-10-10 08:10', 'Asia/Jakarta'),
            5
        ));
    }
}
