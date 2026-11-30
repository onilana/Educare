<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentResponseService
{
    private const INLINE_MIME_TYPES = [
        'image/avif',
        'image/gif',
        'image/jpeg',
        'image/png',
        'image/webp',
        'video/mp4',
        'video/ogg',
        'video/quicktime',
        'video/webm',
    ];

    public function respond(FilesystemAdapter $disk, string $path, string $name): StreamedResponse
    {
        $mimeType = $disk->mimeType($path);
        if (in_array($mimeType, self::INLINE_MIME_TYPES, true)) {
            return $disk->response(
                $path,
                $name,
                ['X-Content-Type-Options' => 'nosniff'],
                'inline'
            );
        }

        return $disk->download($path, $name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
