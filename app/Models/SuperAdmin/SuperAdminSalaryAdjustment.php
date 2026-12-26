<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;

/** An earning (bonus, incentive …) or deduction (advance …) of one employee in one month. */
class SuperAdminSalaryAdjustment extends Model
{
    protected $fillable = ['super_admin_employee_id', 'month', 'kind', 'label', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
