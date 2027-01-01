<?php

namespace App\Models\Admin;

use App\Models\SuperAdmin\SuperAdminEmployeeDocument;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file kept for one of a school's employees (Payroll → Documents): private, as the Super Admin's are. */
class AdminEmployeeDocument extends SuperAdminEmployeeDocument
{
    protected $table = 'admin_employee_documents';

    protected $fillable = ['organization_id', 'admin_employee_id', 'title', 'file_path', 'file_name', 'file_size', 'mime_type', 'uploaded_by'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(AdminEmployee::class, 'admin_employee_id');
    }
}
