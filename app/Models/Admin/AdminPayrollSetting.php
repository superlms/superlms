<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

/** A school's Payroll settings: paid leaves a month, the pay day, the weekly off. */
class AdminPayrollSetting extends Model
{
    protected $fillable = ['organization_id', 'paid_leaves', 'pay_day', 'weekly_offs'];
}
