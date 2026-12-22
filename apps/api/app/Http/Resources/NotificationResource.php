<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->type,
            'action_url' => $this->safeActionUrl($this->action_url),
            'read_at' => $this->read_at ? $this->read_at->toISOString() : null,
            'created_at' => $this->created_at ? $this->created_at->toISOString() : null,
            'updated_at' => $this->updated_at ? $this->updated_at->toISOString() : null,
        ];
    }

    /**
     * Hanya izinkan path internal (diawali satu "/"). URL eksternal, protocol-
     * relative "//host", backslash, karakter kontrol, encoded separator
     * (/%2f%2f...), dan path traversal ditolak.
     */
    private function safeActionUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return null;
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        $decoded = rawurldecode($url);

        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $decoded) === 1) {
            return null;
        }

        if (! str_starts_with($decoded, '/') || str_starts_with($decoded, '//')) {
            return null;
        }

        if (in_array('..', explode('/', $decoded), true)) {
            return null;
        }

        return $url;
    }
}
