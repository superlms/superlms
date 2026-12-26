<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;

/** A month's salary slip: its figures as they were when it was given or first paid (App\Support\StaffPayroll). */
class SuperAdminPayslip extends Model
{
    protected $fillable = ['super_admin_employee_id', 'month', 'data'];

    protected $casts = ['data' => 'array'];
}
