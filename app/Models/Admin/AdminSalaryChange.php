<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

/** One increment or decrement of a school's employee's monthly salary, from a month on. */
class AdminSalaryChange extends Model
{
    protected $fillable = ['organization_id', 'admin_employee_id', 'from_month', 'old_salary', 'new_salary', 'note', 'changed_by'];

    protected $casts = ['old_salary' => 'decimal:2', 'new_salary' => 'decimal:2'];
}
