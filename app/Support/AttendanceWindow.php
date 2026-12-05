<?php

namespace App\Support;

use Carbon\Carbon;

class AttendanceWindow
{
    public const CLOCK_IN_EARLY_MINUTES = 30;

    public const BREAK_TOLERANCE_MINUTES = 15;

    public static function scheduledBreakAt(object $schedule, string $field, string $timezone): ?Carbon
    {
        $time = $schedule->{$field} ?? null;
        if (! $time) {
            return null;
        }

        $shiftStart = Carbon::parse($schedule->scheduled_start_at, $timezone);
        $breakAt = Carbon::parse($shiftStart->toDateString().' '.$time, $timezone);

        if ($breakAt->lessThan($shiftStart)) {
            $breakAt->addDay();
        }

        return $breakAt;
    }

    public static function clockInIsOpen(Carbon $now, Carbon $scheduledStart, Carbon $scheduledEnd): bool
    {
        return $now->greaterThanOrEqualTo($scheduledStart->copy()->subMinutes(self::CLOCK_IN_EARLY_MINUTES))
            && $now->lessThan($scheduledEnd);
    }

    public static function breakIsOpen(Carbon $now, ?Carbon $scheduledBreak): bool
    {
        if (! $scheduledBreak) {
            return false;
        }

        return $now->greaterThanOrEqualTo($scheduledBreak->copy()->subMinutes(self::BREAK_TOLERANCE_MINUTES))
            && $now->lessThanOrEqualTo($scheduledBreak->copy()->addMinutes(self::BREAK_TOLERANCE_MINUTES));
    }

    public static function clockOutIsOpen(Carbon $now, Carbon $scheduledEnd): bool
    {
        return $now->greaterThanOrEqualTo($scheduledEnd);
    }
}
