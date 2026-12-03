<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/** @mixin \App\Models\ArchiveImage */
class ArchivePhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Snap expiry to a fixed window so URLs stay identical (cacheable) across requests.
        $window = max(1, (int) config('archive.api_image_url_ttl')) * 60;
        $expires = Carbon::createFromTimestamp((intdiv(time(), $window) + 2) * $window);
        $url = fn (string $size) => URL::temporarySignedRoute(
            'api.v1.archive.photos.image', $expires, ['archiveImage' => $this->id, 'size' => $size]
        );

        return [
            'id' => $this->id,
            'filename' => $this->filename,
            'title' => $this->title,
            'description' => $this->description,
            'year' => $this->year,
            'month' => $this->month,
            'camera' => $this->camera,
            'film' => $this->film,
            'location' => $this->location,
            'width' => $this->width,
            'height' => $this->height,
            'file_size' => $this->file_size,
            'images' => [
                'thumbnail' => $url('thumbnail'),
                'medium' => $url('medium'),
                'original' => $url('original'),
                'expires_at' => $expires->toIso8601String(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
