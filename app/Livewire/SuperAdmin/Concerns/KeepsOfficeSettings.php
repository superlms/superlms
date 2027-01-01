<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Support\Platform;
use App\Support\StaffBiometric;
use App\Support\StaffPayroll;

/**
 * Super Admin → Payroll → Settings: the office's own biometric machine, its
 * timings, the weekly off, the paid leaves and the pay day. The company's
 * alone — a school's Payroll has its own settings.
 */
trait KeepsOfficeSettings
{
    // Payroll settings: the machine, its timings, the pay day.
    public string $bioSerial   = '';
    public string $bioName     = '';
    public string $setLate     = '';
    public string $setHalf     = '';
    public string $setIn       = '';
    public string $setOut      = '';
    public array  $setOffs     = ['0'];
    public        $setLeaves   = 1;
    public bool   $setAbsent   = true;
    public        $setPayDay   = 7;

    // ─── Settings and the office machine ──────────────────────────────────────

    public function openPaySettings(): void
    {
        $this->closePayoutPanels();
        $s = StaffBiometric::settings();
        $this->setLate   = $s['late_after'];
        $this->setHalf   = $s['half_after'];
        $this->setIn     = $s['punch_in'];
        $this->setOut    = $s['punch_out'];
        $this->setOffs   = array_map('strval', $s['weekly_offs']);
        $this->setLeaves = StaffPayroll::paidLeaves();
        $this->setAbsent = $s['auto_absent'];
        $this->setPayDay = StaffPayroll::payDay();
        $this->bioSerial = $this->bioName = '';
        $this->showPaySettings = true;
    }

    public function savePaySettings(): void
    {
        $this->validate([
            'setIn'     => 'required|date_format:H:i',
            'setOut'    => 'required|date_format:H:i|after:setHalf',
            'setLate'   => 'required|date_format:H:i|after_or_equal:setIn',
            'setHalf'   => 'required|date_format:H:i|after:setLate',
            'setOffs'   => 'array|max:7',
            'setOffs.*' => 'in:0,1,2,3,4,5,6',
            'setLeaves' => 'required|integer|min:0|max:31',
            'setPayDay' => 'required|integer|min:1|max:28',
        ], ['setHalf.after' => 'Half day has to start after the late time.', 'setLate.after_or_equal' => 'Late cannot start before the punch in time.', 'setOut.after' => 'Punch out has to be after the half-day time.'],
            ['setLate' => 'late time', 'setHalf' => 'half-day time', 'setIn' => 'punch in time', 'setOut' => 'punch out time', 'setOffs' => 'weekly off', 'setLeaves' => 'paid leaves', 'setPayDay' => 'pay day']);

        Platform::set('payroll_late_after', $this->setLate);
        Platform::set('payroll_half_after', $this->setHalf);
        Platform::set('payroll_punch_in', $this->setIn);
        Platform::set('payroll_punch_out', $this->setOut);
        $offs = array_map('strval', array_unique(array_map('intval', $this->setOffs)));
        sort($offs);
        Platform::set('payroll_weekly_off', $offs ? implode(',', $offs) : 'none');
        if ((int) $this->setLeaves !== StaffPayroll::paidLeaves()) {
            // Months already paid keep the figures they were paid on.
            foreach (StaffPayroll::rows('payments')->with('employee')->where('status', 'paid')->where('month', '<', now()->format('Y-m'))->get()->unique(fn ($p) => $p->{StaffPayroll::KEY} . '|' . $p->month) as $p) {
                if ($p->employee && StaffPayroll::isMonth($p->month)) {
                    StaffPayroll::fix($p->employee, $p->month);
                }
            }
            Platform::set('payroll_paid_leaves', (string) (int) $this->setLeaves);
        }
        Platform::set('payroll_auto_absent', $this->setAbsent ? '1' : '0');
        Platform::set('payroll_pay_day', (string) (int) $this->setPayDay);
        $this->closePayoutPanels();
        $this->notification()->success('Settings saved');
    }

    public function addMachine(): void
    {
        $this->bioSerial = strtoupper(trim($this->bioSerial));
        $this->validate([
            'bioSerial' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/', 'unique:staff_biometric_devices,serial_number', 'unique:biometric_devices,serial_number'],
            'bioName'   => 'nullable|string|max:100',
        ], ['bioSerial.unique' => 'This machine is already added, here or in a school.'], ['bioSerial' => 'serial number', 'bioName' => 'name']);

        StaffBiometricDevice::create(['serial_number' => $this->bioSerial, 'name' => trim($this->bioName) ?: null]);
        $this->bioSerial = $this->bioName = '';
        $this->notification()->success('Machine added', 'It shows as online when it next calls.');
    }

    public function removeMachine(int $id): void
    {
        StaffBiometricDevice::whereKey($id)->delete();
        $this->notification()->success('Machine removed', 'The attendance it marked stays.');
    }
}
