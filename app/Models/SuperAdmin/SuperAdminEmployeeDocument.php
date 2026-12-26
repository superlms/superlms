<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A file kept for one of SuperLMS's own staff (Payroll → Documents), under a title. */
class SuperAdminEmployeeDocument extends Model
{
    protected $fillable = ['super_admin_employee_id', 'title', 'file_path', 'file_name', 'file_size', 'mime_type', 'uploaded_by'];

    protected $casts = ['file_size' => 'integer'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(SuperAdminEmployee::class, 'super_admin_employee_id');
    }

    /** A link that opens the file for half an hour: these papers are never public. */
    public function openUrl(): ?string
    {
        try {
            return Storage::disk('s3')->temporaryUrl($this->file_path, now()->addMinutes(30));
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function readableSize(): string
    {
        return SuperAdminDocument::readableBytes((int) $this->file_size);
    }

    public function extension(): string
    {
        return strtolower(pathinfo((string) $this->file_name, PATHINFO_EXTENSION));
    }

    public function downloadName(): string
    {
        $name = trim(str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|', '%'], ' ', (string) $this->title)) ?: 'document';
        $ext  = $this->extension();

        return $ext !== '' && !str_ends_with(strtolower($name), '.' . $ext) ? $name . '.' . $ext : $name;
    }
}
