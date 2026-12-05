<?php

namespace App\Support;

use Carbon\Carbon;

class AttendanceCalculator
{
    /**
     * Membentuk waktu mulai dan selesai; shift yang melewati tengah malam berakhir H+1.
     */
    public static function shiftDateTimes(string $tanggal, string $jamMulai, string $jamSelesai, string $zonaWaktu): array
    {
        $mulai = Carbon::parse($tanggal.' '.$jamMulai, $zonaWaktu);
        $selesai = Carbon::parse($tanggal.' '.$jamSelesai, $zonaWaktu);

        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai->addDay();
        }

        return [$mulai, $selesai];
    }

    /**
     * Menghitung keterlambatan dari jadwal spesifik karyawan, bukan dari jam baku.
     */
    public static function menitTerlambat(Carbon $jadwalMasuk, Carbon $aktualMasuk, int $toleransiMenit = 0): int
    {
        return max(0, intdiv($aktualMasuk->getTimestamp() - $jadwalMasuk->getTimestamp(), 60) - $toleransiMenit);
    }

    /**
     * Menghitung durasi bersih dengan mengurangi istirahat yang benar-benar tercatat.
     */
    public static function menitKerjaBersih(Carbon $masuk, Carbon $pulang, ?Carbon $istirahatMulai, ?Carbon $istirahatSelesai): int
    {
        $durasi = intdiv(max(0, $pulang->getTimestamp() - $masuk->getTimestamp()), 60);

        if ($istirahatMulai && $istirahatSelesai) {
            $durasi -= intdiv(max(0, $istirahatSelesai->getTimestamp() - $istirahatMulai->getTimestamp()), 60);
        }

        return max(0, $durasi);
    }
}
