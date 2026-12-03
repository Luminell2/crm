<?php

namespace App\Models;

use App\Enums\AttachmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['task_id', 'user_id', 'kind', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
class TaskAttachment extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => AttachmentKind::class,
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $a) => Storage::disk($a->disk)->delete($a->path));
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Raster formats only: SVG can carry scripts, so it is never treated as an image. */
    public const INLINE_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function isImage(): bool
    {
        return in_array($this->mime_type, self::INLINE_IMAGE_TYPES, true);
    }
}
