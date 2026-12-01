<?php

namespace App\Models\SuperAdmin;

use App\Models\AcademicSession;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the super admin noted for a school in a session (Super Admin → Session
 * → Fee Plan): whether it goes on, and a note. A record only — it switches
 * nothing on or off for the school, and the school never sees it.
 */
class SchoolSession extends Model
{
    public const STATUSES = [
        'continuing' => 'Continuing',
        'undecided'  => 'Not decided',
        'leaving'    => 'Not continuing',
    ];

    protected $fillable = ['organization_id', 'academic_session_id', 'status', 'note'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }
}
