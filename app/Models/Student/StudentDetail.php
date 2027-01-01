<?php

namespace App\Models\Student;

use App\Models\Admin\ExamCopy;
use App\Models\Admin\StudentIdCard;
use App\Models\Admin\Transportation;
use App\Models\Organization;
use App\Models\User;
use App\Support\StudentNumbers;
use App\Support\StudentSection;
use App\Traits\HasCommonScopes;
use Illuminate\Database\Eloquent\Model;
use App\Support\Cascade;

class StudentDetail extends Model
{
    use HasCommonScopes;
    protected $fillable = [
        'user_id',
        'standard_id',
        'section_id',
        'full_name',
        'father_name',
        'mother_name',
        'email',
        'dob',
        'gender',
        'religion',
        'local_address',
        'permanent_address',
        'city',
        'state',
        'pincode',
        'admission_no',
        'date_of_admission',
        'roll_no',
        'board',
        'aadhar_no',
        'phone',
        'image',
        'organization_id',
        'transportation_required',
        'appar_id',
        // Permanent Education Number — the transfer certificate prints it.
        'pen_no',
        'registration_number'
    ];

    protected $casts = [
        'date_of_admission' => 'date',
        'dob' => 'date'
    ];

    protected static function booted(): void
    {
        // Deleted: what the school paid the Super Admin on the student's fee row
        // moves to the next students still owing (SuperAdminFeeAllocator), then
        // every record of the student's, and of their login's, goes with it (Cascade::student).
        static::deleting(function (self $detail) {
            \App\Support\SuperAdminFeeAllocator::studentLeaving((int) $detail->getKey());
            Cascade::student((int) $detail->getKey(), $detail->user_id ? (int) $detail->user_id : null);
        });

        // A new student takes money carried on the school's fee from students deleted before.
        static::created(fn (self $detail) => \App\Support\SuperAdminFeeAllocator::settleCarried((int) $detail->organization_id));

        // Whoever saves a student — the panel, the admin or teacher app, the
        // Super Admin — the section is one of their class's own: none picked
        // in a class with a single section puts them in it, and another
        // class's section becomes this class's of the same name
        // (StudentSection has the rule).
        static::saving(function (self $detail) {
            if (! $detail->standard_id) {
                return;
            }
            if ($detail->exists && ! $detail->isDirty(['standard_id', 'section_id']) && $detail->section_id) {
                return;
            }
            $detail->section_id = StudentSection::resolve($detail->standard_id, $detail->section_id);
        });

        // A roll is the class's code + a serial (StudentNumbers), so a student
        // moved to another class takes the next roll of that class — unless the
        // move came with a roll of its own.
        static::saving(function (self $detail) {
            if ($detail->exists && $detail->standard_id && $detail->getOriginal('standard_id')
                && $detail->isDirty('standard_id') && ! $detail->isDirty('roll_no')) {
                $detail->roll_no = StudentNumbers::rollNumber($detail->standard_id);
            }
        });

        // A new roll reaches the admit cards that showed the old one.
        static::updated(function (self $detail) {
            if ($detail->wasChanged('roll_no') && $detail->roll_no) {
                StudentNumbers::followOnCards((int) $detail->getKey(), $detail->getOriginal('roll_no'), (string) $detail->roll_no);
            }
        });
    }

    /**
     * The student's one address. Local and permanent used to be asked for
     * apart; a student who was given only a permanent one still shows it.
     */
    public function getAddressAttribute(): ?string
    {
        return trim((string) $this->local_address) !== '' ? $this->local_address : ($this->permanent_address ?: null);
    }

    /**
     * What saving the one address writes. A permanent address saved before is
     * left as it is, except when the address is cleared: it would show again.
     *
     * @return array<string, ?string>
     */
    public static function addressColumns(?string $address): array
    {
        $address = trim((string) $address);

        return $address !== ''
            ? ['local_address' => $address]
            : ['local_address' => null, 'permanent_address' => null];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function standard()
    {
        return $this->belongsTo(Standard::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function attendance()
    {
        return $this->hasMany(StudentAttendance::class);
    }

    public function idCard()
    {
        return $this->hasOne(StudentIdCard::class, 'student_detail_id');
    }

    public function idCards()
    {
        return $this->hasMany(StudentIdCard::class, 'student_detail_id');
    }

    public function admitCards()
    {
        return $this->hasMany(AdmitCard::class, 'student_detail_id');
    }

    public function examCopies()
    {
        return $this->hasMany(ExamCopy::class, 'student_detail_id');
    }

    public function transportations()
    {
        return $this->belongsToMany(
            Transportation::class,
            'transportation_students',
            'student_detail_id',
            'transportation_id'
        )->withTimestamps();
    }

    public function activeTransportation()
    {
        return $this->transportations()->where('is_active', true)->first();
    }

    public function studentAttendances()
    {
        return $this->hasMany(StudentAttendance::class, 'student_detail_id');
    }
}
