<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

/** A month's salary slip of a school's employee: its figures as they were when it was given or first paid (App\Support\SchoolPayroll). */
class AdminPayslip extends Model
{
    protected $fillable = ['organization_id', 'admin_employee_id', 'month', 'data'];

    protected $casts = ['data' => 'array'];
}
