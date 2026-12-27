<?php

namespace App\Models\Teacher;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TeacherAttendance extends Model
{
    // punch_in / punch_out / source: a biometric machine's first and last punch of the day (App\Support\BiometricPunches).
    protected $fillable = ['teacher_detail_id', 'organization_id', 'attendance_date', 'status', 'remarks', 'marked_by', 'punch_in', 'punch_out', 'source'];

    protected $dates = [
        'attendance_date',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'attendance_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /** whereDate('attendance_date', …) from the index (App\Models\Concerns\AttendanceBuilder). */
    public function newEloquentBuilder($query)
    {
        return new \App\Models\Concerns\AttendanceBuilder($query);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function teacherDetail()
    {
        return $this->belongsTo(TeacherDetail::class, 'teacher_detail_id');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'marked_by');
    }

    public function getStatusLabelAttribute()
    {
        $statusMap = [
            1 => 'present',
            0 => 'absent',
            2 => 'half_day',
            3 => 'holiday',
        ];

        return $statusMap[$this->status] ?? 'present';
    }
}
