<?php

namespace App\Http\Requests\Course;

use App\Models\Course;
use App\Services\CourseAttachmentAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $course = $this->route('course');
        if ($course instanceof Course) {
            return Gate::forUser($user)->allows('update', $course);
        }

        if ($user->hasPermission('courses.create') || $user->isSuperAdmin()) {
            return true;
        }

        return false;
    }

    public function rules(): array
    {
        $courseId = $this->route('course')?->id ?? $this->route('course');
        $departmentId = $this->input('department_id') ?? $this->route('course')?->department_id;
        $attachmentAccess = app(CourseAttachmentAccessService::class);
        $validateAttachmentOwnership = function (string $attribute, mixed $value, \Closure $fail) use ($attachmentAccess): void {
            $user = $this->user();
            if (
                ! $user
                || ! \is_string($value)
                || (
                    ! $attachmentAccess->isExternalUrl($value)
                    && ! $attachmentAccess->canAttach($user, $value)
                )
            ) {
                $fail("The attachment for {$attribute} is not available to this course.");
            }
        };

        return [
            'department_id' => ['required', 'uuid', 'exists:departments,id'],
            'programme_id' => ['nullable', 'uuid', 'exists:programmes,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('courses', 'code')
                    ->where('department_id', $departmentId)
                    ->ignore($courseId),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'credits' => ['required', 'integer', 'min:1', 'max:12'],
            'level' => ['sometimes', 'string', 'in:Undergraduate,Postgraduate,Diploma,Certificate'],
            'semester_number' => ['nullable', 'integer', 'min:1', 'max:16'],
            'status' => ['sometimes', 'string', 'in:draft,published,archived'],
            'syllabus' => ['nullable', 'string'],
            'video_url' => ['nullable', 'string', 'max:500', $validateAttachmentOwnership],
            'materials' => ['nullable', 'array'],
            'materials.*.title' => ['required_with:materials', 'string', 'max:255'],
            'materials.*.type' => ['required_with:materials', 'string', 'in:pdf,docx,excel,image,video,video_embed'],
            'materials.*.url' => [
                'required_with:materials',
                'string',
                'max:1000',
                $validateAttachmentOwnership,
            ],
            'materials.*.name' => ['nullable', 'string', 'max:255'],
            'materials.*.extension' => ['nullable', 'string', 'max:20'],
        ];
    }
}
