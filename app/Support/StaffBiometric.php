<?php

namespace App\Support;

use App\Models\Biometric\BiometricDevice;
use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Models\SuperAdmin\StaffBiometricPunch;
use App\Models\SuperAdmin\SuperAdminAttendance;
use App\Models\SuperAdmin\SuperAdminEmployee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * SuperLMS's own office machine: its staff's punches mark Payroll's
 * attendance. Kept apart from the schools' machines — a serial number is
 * looked for here only when no school has it.
 *
 * A person is enrolled on the machine itself (its Register screen) under the
 * Machine No. shown on their card in Payroll; nothing but the time is ever
 * sent to the machine.
 *
 * The first punch of the day is the punch-in and says what the day is:
 * Present, "(late)" after the late time, Half Day after the half-day time.
 * The last punch, five minutes or more after it, is the punch-out. A day
 * marked by hand (other than Absent) keeps its mark and only gets the times.
 */
class StaffBiometric
{
    /** Keeps this machine's clock and notes (cache, by id) apart from a school machine's of the same id. */
    private const PROXY_BASE = 1000000000;

    private const OUT_AFTER_SECONDS = 300;

    public static function ready(): bool
    {
        $key = 'staff.biometric.ready';
        if (!app()->bound($key)) {
            try {
                $has = Schema::hasTable('staff_biometric_devices') && Schema::hasColumn('super_admin_attendances', 'source');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** @return array{punch_in: string, punch_out: string, late_after: string, half_after: string, weekly_offs: list<int>, auto_absent: bool} */
    public static function settings(): array
    {
        $late = Platform::get('payroll_late_after') ?? '10:00';

        return [
            'punch_in'    => Platform::get('payroll_punch_in') ?? $late,
            'punch_out'   => Platform::get('payroll_punch_out') ?? '18:00',
            'late_after'  => $late,
            'half_after'  => Platform::get('payroll_half_after') ?? '12:00',
            // Kept as "0,6" (0 Sunday … 6 Saturday), or "none".
            'weekly_offs' => array_map('intval', array_values(array_filter(explode(',', Platform::get('payroll_weekly_off') ?? '0'), fn ($d) => preg_match('/^[0-6]$/', $d)))),
            'auto_absent' => (Platform::get('payroll_auto_absent') ?? '1') === '1',
        ];
    }

    /** The office machine calling, by its serial number — or null when it is not one. */
    public static function machine(string $serial, ?string $ip, ?string $protocol = null): ?StaffBiometricDevice
    {
        if ($serial === '' || !self::ready()) {
            return null;
        }
        $device = StaffBiometricDevice::where('serial_number', $serial)->first();
        if (!$device) {
            return null;
        }

        if ($protocol === 'fk' && $device->last_seen_at && $device->last_seen_at->lt(now()->subSeconds(BiometricFk::CLOCK_AWAY))) {
            BiometricFk::cameBack(self::proxy($device));
        }
        if ($device->protocol !== $protocol || !$device->last_seen_at || $device->last_seen_at->lt(now()->subSeconds(30)) || $device->last_ip !== $ip) {
            $device->update(['protocol' => $protocol, 'last_seen_at' => now(), 'last_ip' => $ip]);
        }

        return $device;
    }

    /**
     * The machine as BiometricFk knows one, never saved: for its clock and its
     * punches' times. Its numbers are read as they are ('id').
     */
    public static function proxy(StaffBiometricDevice $device): BiometricDevice
    {
        return (new BiometricDevice())->forceFill([
            'id'            => self::PROXY_BASE + $device->id,
            'serial_number' => $device->serial_number,
            'protocol'      => 'fk',
            'fk_numbers'    => 'id',
            'fk_released'   => false,
            'last_seen_at'  => $device->last_seen_at,
            'created_at'    => $device->created_at,
        ]);
    }

    /** Punch lines ("number\tYYYY-MM-DD HH:MM:SS…"), each onto its day. How many were read. */
    public static function receive(StaffBiometricDevice $device, string $body): int
    {
        $taken = 0;
        $from  = ($device->created_at ?? now())->copy()->startOfDay();

        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            $f = explode("\t", trim($line));
            if (count($f) < 2 || !preg_match('/^\d{1,9}$/', trim($f[0]))) {
                continue;
            }
            try {
                $at = Carbon::createFromFormat('Y-m-d H:i:s', trim($f[1]), config('app.timezone'));
            } catch (\Throwable $e) {
                continue;
            }
            $taken++;
            // Kept on it from before it was ours, or a clock that is ahead.
            if (!$at || $at->lt($from) || $at->gt(now()->addMinutes(10))) {
                continue;
            }

            $number = (string) (int) $f[0];
            $emp    = SuperAdminEmployee::where('biometric_no', (int) $number)->where('is_active', true)->first();
            $punch  = StaffBiometricPunch::firstOrCreate(
                ['staff_biometric_device_id' => $device->id, 'number' => $number, 'punched_at' => $at],
                ['super_admin_employee_id' => $emp?->id]
            );
            if ($emp && $punch->wasRecentlyCreated) {
                self::markDay($emp, $at->toDateString());
            }
        }

        return $taken;
    }

    /** The day worked out from all of that person's punches on it. */
    public static function markDay(SuperAdminEmployee $emp, string $date): void
    {
        $punches = StaffBiometricPunch::where('super_admin_employee_id', $emp->id)
            ->whereBetween('punched_at', [$date . ' 00:00:00', $date . ' 23:59:59'])
            ->orderBy('punched_at')->pluck('punched_at');
        if ($punches->isEmpty()) {
            return;
        }

        $in   = Carbon::parse($punches->first());
        $last = Carbon::parse($punches->last());
        $out  = $in->diffInSeconds($last, true) >= self::OUT_AFTER_SECONDS ? $last : null;

        $s      = self::settings();
        $hm     = $in->format('H:i');
        $status = $hm > $s['half_after'] ? 'half_day' : 'present';
        $note   = 'In ' . $hm . ($hm > $s['late_after'] ? ' (late)' : '') . ($out ? ' · Out ' . $out->format('H:i') : '');
        $times  = ['punch_in' => $in->format('H:i:s'), 'punch_out' => $out?->format('H:i:s')];

        $rec = SuperAdminAttendance::where('super_admin_employee_id', $emp->id)->whereDate('date', $date)->first();
        if ($rec && $rec->source !== 'biometric' && $rec->status !== 'absent') {
            $rec->update($times);
            return;
        }

        $values = $times + ['status' => $status, 'note' => $note, 'source' => 'biometric'];
        $rec ? $rec->update($values)
             : SuperAdminAttendance::create($values + ['super_admin_employee_id' => $emp->id, 'date' => $date]);
    }

    /**
     * At the day's end: who did not punch is Absent. Only on a working day the
     * machine was in use (someone punched), and only those who have used it —
     * so a holiday, a machine that was off, or someone not enrolled yet never
     * costs anyone a day. A punch that comes in late puts it right.
     * How many were marked.
     */
    public static function markAbsent(string $date): int
    {
        $s   = self::settings();
        $day = Carbon::parse($date);
        if (!self::ready() || !$s['auto_absent'] || in_array($day->dayOfWeek, $s['weekly_offs'], true)) {
            return 0;
        }

        $onDay = [$date . ' 00:00:00', $date . ' 23:59:59'];
        if (!StaffBiometricPunch::whereNotNull('super_admin_employee_id')->whereBetween('punched_at', $onDay)->exists()) {
            return 0;
        }

        $enrolled = StaffBiometricPunch::whereNotNull('super_admin_employee_id')->where('punched_at', '<=', $onDay[1])
            ->distinct()->pluck('super_admin_employee_id');
        $marked   = SuperAdminAttendance::whereDate('date', $date)->pluck('super_admin_employee_id');

        $n = 0;
        foreach (SuperAdminEmployee::whereIn('id', $enrolled->diff($marked))->where('is_active', true)->whereNotNull('biometric_no')->get() as $emp) {
            if ($emp->joining_date && Carbon::parse($emp->joining_date)->gt($day)) {
                continue;
            }
            SuperAdminAttendance::create(['super_admin_employee_id' => $emp->id, 'date' => $date, 'status' => 'absent', 'note' => 'No punch', 'source' => 'biometric']);
            $n++;
        }

        return $n;
    }

    /** The next free Machine No. */
    public static function nextNumber(): int
    {
        return (int) SuperAdminEmployee::max('biometric_no') + 1;
    }
}
