<?php

namespace App\Models\SuperAdmin;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Excel file of students or teachers being added to a school
 * (Super Admin → Students / Teachers → Import).
 *
 *   draft    being checked on screen, nobody added
 *   queued   Import pressed, App\Jobs\RunDataImport is on its way
 *   running  being added
 *   done     gone through; the lines still wrong can be corrected and sent again
 */
class DataImport extends Model
{
    protected $fillable = [
        'organization_id', 'created_by', 'kind', 'file_name', 'status', 'columns', 'mapping',
        'options', 'total', 'done', 'welcome', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'columns'     => 'array',
        'mapping'     => 'array',
        'options'     => 'array',
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function rows(): HasMany
    {
        return $this->hasMany(DataImportRow::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** How many lines stand at each status: ['ready' => 480, 'error' => 12, …]. */
    public function counts(): array
    {
        $counts = $this->rows()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();

        return $counts + ['ready' => 0, 'error' => 0, 'duplicate' => 0, 'skipped' => 0, 'added' => 0, 'failed' => 0];
    }

    public function working(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    /** Whether its welcome messages are going out. */
    public function welcoming(): bool
    {
        return !$this->working() && in_array($this->welcome, ['queued', 'sending'], true);
    }

    /** Working, but nothing has moved for three minutes: the server was restarted under it. */
    public function stalled(): bool
    {
        return ($this->working() || $this->welcoming()) && $this->updated_at->lt(now()->subMinutes(3));
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return ($this->options ?? [])[$key] ?? $default;
    }

    public function setOption(string $key, mixed $value): void
    {
        $this->options = array_merge($this->options ?? [], [$key => $value]);
    }
}
