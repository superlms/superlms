<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;

/** One tap on the office's machine. */
class StaffBiometricPunch extends Model
{
    protected $fillable = ['staff_biometric_device_id', 'super_admin_employee_id', 'number', 'punched_at'];

    protected $casts = ['punched_at' => 'datetime'];
}
