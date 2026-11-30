<?php

namespace App\Http\Resources\Lesson;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LessonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isAccessible = $this->isAccessibleBy($user);
        $attachmentEndpoint = '/api/v1/lessons/'.$this->id.'/attachment';
        $videoPath = $this->video_url ?: ($this->type === 'video' ? $this->attachment_path : null);
        $isPrivateVideo = $this->type === 'video'
            && $videoPath
            && ! filter_var($videoPath, FILTER_VALIDATE_URL);

        $progress = null;
        if ($user) {
            $progressRecord = $this->relationLoaded('progressRecords')
                ? $this->progressRecords->first(fn ($record) =>
                    $record->lesson_id === $this->id && $record->user_id === $user->id
                )
                : null;

            if ($progressRecord) {
                $progress = [
                    'is_completed' => (bool) $progressRecord->is_completed,
                    'completed_at' => $progressRecord->completed_at?->toIso8601String(),
                    'last_position_seconds' => $progressRecord->last_position_seconds,
                ];
            }
        }

        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'section_id' => $this->section_id,
            'title' => $this->title,
            'type' => $this->type,
            'order_index' => $this->order_index,
            'is_free_preview' => (bool) $this->is_free_preview,
            'is_accessible' => $isAccessible,
            'video_duration_seconds' => $this->video_duration_seconds,
            // Only expose content and stream URLs if user has access!
            'content' => $isAccessible ? $this->content : null,
            'video_url' => $isAccessible
                ? ($isPrivateVideo ? $attachmentEndpoint.'?source=video' : $videoPath)
                : null,
            'attachment_name' => $isAccessible ? $this->attachment_name : null,
            'attachment_path' => $isAccessible ? $this->attachment_path : null,
            'attachment_url' => $isAccessible && $this->attachment_path
                ? (str_starts_with($this->attachment_path, 'http') ? $this->attachment_path : $attachmentEndpoint)
                : null,
            'status' => $this->status,
            'progress' => $progress,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
