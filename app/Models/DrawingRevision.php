<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DrawingRevision extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'drawing_id',
        'revision_code',
        'revision_number',
        'status',
        'is_current',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'notes',
        'issued_date',
        'issued_by',
        'superseded_at',
    ];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'is_current' => 'boolean',
            'size' => 'integer',
            'issued_date' => 'date',
            'superseded_at' => 'datetime',
        ];
    }

    public function drawing(): BelongsTo
    {
        return $this->belongsTo(Drawing::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function downloadLogs(): MorphMany
    {
        return $this->morphMany(DocumentDownloadLog::class, 'downloadable');
    }

    public function shareLinks(): MorphMany
    {
        return $this->morphMany(ShareLink::class, 'shareable');
    }

    public function isPreviewable(): bool
    {
        return $this->mime_type === 'application/pdf'
            || str_starts_with((string) $this->mime_type, 'image/');
    }
}
