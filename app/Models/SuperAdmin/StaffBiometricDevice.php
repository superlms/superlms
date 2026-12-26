<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;

/** SuperLMS's own office attendance machine (the schools' are App\Models\Biometric\BiometricDevice). */
class StaffBiometricDevice extends Model
{
    protected $fillable = ['serial_number', 'name', 'protocol', 'last_seen_at', 'last_ip', 'attlog_stamp'];

    protected $casts = ['last_seen_at' => 'datetime'];

    public function online(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->gt(now()->subMinutes(3));
    }
}
