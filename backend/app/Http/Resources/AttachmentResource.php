<?php

namespace App\Http\Resources;

use App\Models\TaskAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/** @mixin TaskAttachment */
class AttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'is_image' => $this->isImage(),
            // Files are streamed through the app so task visibility rules apply.
            'download_url' => route('api.attachments.download', $this->resource),
            // Short-lived link for browsers/url_launcher, which cannot send the bearer token.
            // Only handed to users who can see the task.
            'signed_url' => URL::temporarySignedRoute('attachments.signed', now()->addMinutes(10), ['attachment' => $this->id]),
            'uploaded_by' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
