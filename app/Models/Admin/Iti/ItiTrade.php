<?php

namespace App\Models\Admin\Iti;

use Illuminate\Database\Eloquent\Model;

/** A trade of an ITI: one or two years long, with each year's fee. */
class ItiTrade extends Model
{
    /** What a new ITI's form starts with. */
    public const USUAL = ['Electrician', 'Fitter'];

    protected $fillable = ['organization_id', 'iti_institute_id', 'name', 'years', 'first_year_fee', 'second_year_fee'];

    protected $casts = ['years' => 'integer', 'first_year_fee' => 'decimal:2', 'second_year_fee' => 'decimal:2'];

    public function institute()
    {
        return $this->belongsTo(ItiInstitute::class, 'iti_institute_id');
    }

    public function students()
    {
        return $this->hasMany(ItiStudent::class);
    }

    public function feeOf(int $year): float
    {
        return (float) ($year === 2 ? $this->second_year_fee : $this->first_year_fee);
    }
}
