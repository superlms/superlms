<?php

namespace App\Models\Admin\Iti;

use Illuminate\Database\Eloquent\Model;

/** An ITI of the school (Master Data): the name, code and logo its students and receipts carry, and its trades. */
class ItiInstitute extends Model
{
    protected $fillable = ['organization_id', 'name', 'code', 'logo', 'updated_by'];

    public function trades()
    {
        return $this->hasMany(ItiTrade::class)->orderBy('id');
    }

    public function students()
    {
        return $this->hasMany(ItiStudent::class);
    }
}
