<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

/** An earning (bonus …) or deduction (advance …) of one of a school's employees in one month. */
class AdminSalaryAdjustment extends Model
{
    protected $fillable = ['organization_id', 'admin_employee_id', 'month', 'kind', 'label', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
