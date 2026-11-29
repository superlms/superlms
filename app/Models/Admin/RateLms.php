<?php

namespace App\Models\Admin;

use App\Models\Organization;
use App\Traits\HasCommonScopes;
use Illuminate\Database\Eloquent\Model;

class RateLms extends Model
{
    use HasCommonScopes;
    protected $fillable = [
        'organization_id',
        'feedback',
        'rating',
        'status',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * A comment as it was typed, wherever it is shown. It is kept as JSON
     * (quotes round it, "\n" for a new line, \uXXXX for Hindi); one that is
     * plain text is left as it is.
     */
    public static function words(?string $feedback): string
    {
        $typed = json_decode((string) $feedback, true);

        return trim(is_string($typed) ? $typed : (string) $feedback);
    }
}
