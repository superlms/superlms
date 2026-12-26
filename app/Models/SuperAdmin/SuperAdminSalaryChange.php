<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;

/** One increment or decrement of an employee's monthly salary, from a month on. */
class SuperAdminSalaryChange extends Model
{
    protected $fillable = ['super_admin_employee_id', 'from_month', 'old_salary', 'new_salary', 'note', 'changed_by'];

    protected $casts = ['old_salary' => 'decimal:2', 'new_salary' => 'decimal:2'];
}
