<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an imported file. `raw`, `edits` and `data` hold a person's
 * details, so they are encrypted, and emptied as soon as the person is added.
 */
class DataImportRow extends Model
{
    protected $fillable = [
        'data_import_id', 'row_no', 'sheet', 'raw', 'edits', 'data', 'errors', 'notes', 'status',
        'skip', 'class_key', 'match_key', 'second_key', 'user_id', 'welcomed_at',
    ];

    protected $casts = [
        'raw'         => 'encrypted:array',
        'edits'       => 'encrypted:array',
        'data'        => 'encrypted:array',
        'errors'      => 'array',
        'notes'       => 'array',
        'skip'        => 'boolean',
        'welcomed_at' => 'datetime',
    ];

    /** What the line gives for a field: the correction made on screen, else the file's own cell. */
    public function given(string $field): string
    {
        $edits = $this->edits ?? [];
        if (array_key_exists($field, $edits)) {
            return trim((string) $edits[$field]);
        }

        $column = ($this->import->mapping ?? [])[$field] ?? null;

        return $column === null ? '' : trim((string) (($this->raw ?? [])[(int) $column] ?? ''));
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(DataImport::class, 'data_import_id');
    }
}
