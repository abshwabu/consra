<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

trait HasAttachments
{
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function attachFile(
        UploadedFile $file,
        string $collection = 'default',
        string $disk = 'public',
        array $meta = [],
    ): Attachment {
        $companyId = $this->company_id ?? Auth::user()?->company_id;
        $directory = sprintf('companies/%s/%s/%s', $companyId ?? 'global', strtolower(class_basename($this)), $this->getKey());
        $path = $file->store($directory, $disk);

        return $this->attachments()->create([
            'company_id' => $companyId,
            'uploaded_by' => Auth::id(),
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'collection' => $collection,
            'meta' => $meta,
        ]);
    }
}
