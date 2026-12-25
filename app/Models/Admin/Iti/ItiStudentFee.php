<?php

namespace App\Models\Admin\Iti;

use Illuminate\Database\Eloquent\Model;

/** What one ITI student owes for one year. */
class ItiStudentFee extends Model
{
    protected $fillable = ['organization_id', 'iti_student_id', 'year', 'amount'];

    protected $casts = ['year' => 'integer', 'amount' => 'decimal:2'];
}
