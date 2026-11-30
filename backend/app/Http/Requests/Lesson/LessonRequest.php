<?php

namespace App\Http\Requests\Lesson;

use App\Services\CourseAttachmentAccessService;
use Illuminate\Foundation\Http\FormRequest;

class LessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $section = $this->route('section');
        $lesson = $this->route('lesson');
        $course = $section?->course ?? $lesson?->course;

        if ($course && (
            $course->isTaughtBy($user)
            || $user->isSuperAdmin()
            || ($user->hasPermission('lessons.manage') && ! $user->hasRole('teacher'))
        )) {
            return true;
        }

        return false;
    }

    public function rules(): array
    {
        $attachmentAccess = app(CourseAttachmentAccessService::class);
        $validateAttachmentOwnership = function (string $attribute, mixed $value, \Closure $fail) use ($attachmentAccess): void {
            $user = $this->user();
            if (
                ! $user
                || ! \is_string($value)
                || (
                    ! ($attribute === 'video_url' && $attachmentAccess->isExternalUrl($value))
                    && ! $attachmentAccess->canAttach($user, $value)
                )
            ) {
                $fail("The attachment for {$attribute} is not available to this course.");
            }
        };

        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:text,video,pdf,doc,word,excel,spreadsheet,link,embed'],
            'content' => ['nullable', 'string'],
            'video_url' => ['nullable', 'string', 'max:500', $validateAttachmentOwnership],
            'video_duration_seconds' => ['nullable', 'integer', 'min:0'],
            'attachment_path' => ['nullable', 'string', 'max:500', $validateAttachmentOwnership],
            'attachment_name' => ['nullable', 'string', 'max:255'],
            'order_index' => ['sometimes', 'integer', 'min:0'],
            'is_free_preview' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', 'in:draft,published'],
        ];
    }
}
