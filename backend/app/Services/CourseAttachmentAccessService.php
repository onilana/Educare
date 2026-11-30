<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class CourseAttachmentAccessService
{
    public function isExternalUrl(string $value): bool
    {
        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }

        return in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public function canAttach(User $user, string $path): bool
    {
        if (
            $this->isExternalUrl($path)
            || str_starts_with($path, '//')
            || preg_match('/^[a-z][a-z0-9+.-]*:/i', $path)
            || str_contains($path, '\\')
        ) {
            return false;
        }

        if (str_starts_with($path, '/') && ! str_starts_with($path, '/storage/')) {
            return false;
        }

        $relativePath = ltrim(preg_replace('#^/storage/#', '', $path), '/');
        if (
            $relativePath === ''
            || in_array('.', explode('/', $relativePath), true)
            || in_array('..', explode('/', $relativePath), true)
        ) {
            return false;
        }

        $pathVariants = array_unique([$path, $relativePath, '/storage/'.$relativePath]);
        $courseIds = Course::query()
            ->where(function ($query) use ($pathVariants): void {
                foreach ($pathVariants as $pathVariant) {
                    $query->orWhereJsonContains('materials', [['url' => $pathVariant]]);
                }
            })
            ->pluck('id')
            ->merge(
                Course::query()
                    ->whereIn('video_url', $pathVariants)
                    ->pluck('id')
            )
            ->merge(
                Lesson::query()
                    ->where(function ($query) use ($pathVariants): void {
                        $query->whereIn('attachment_path', $pathVariants)
                            ->orWhereIn('video_url', $pathVariants);
                    })
                    ->pluck('course_id')
            )
            ->filter()
            ->unique();

        if ($courseIds->isNotEmpty()) {
            foreach (Course::whereIn('id', $courseIds)->get() as $course) {
                if (
                    ! Gate::forUser($user)->allows('manageEnrolments', $course)
                    && ! $course->hasStudent($user)
                ) {
                    return false;
                }
            }

            return true;
        }

        return preg_match(
            '#^lesson-materials/'.preg_quote($user->id, '#').'/[^/]+$#D',
            $relativePath
        ) === 1
            && Storage::disk(config('lms.attachments_disk', 'local'))->exists($relativePath);
    }
}
