<?php

namespace App\Http\Controllers\Api\V1\Lesson;

use App\Http\Requests\Lesson\LessonRequest;
use App\Http\Resources\Lesson\LessonResource;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\Role;
use App\Services\AttachmentResponseService;
use App\Services\CourseAccessService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LessonController
{
    private const ACTIVE_CONTENT_EXTENSIONS = [
        'cgi',
        'cjs',
        'htm',
        'html',
        'hta',
        'mht',
        'mhtml',
        'mjs',
        'php',
        'php3',
        'php4',
        'php5',
        'phtml',
        'pht',
        'shtm',
        'shtml',
        'svg',
        'svgz',
        'xht',
        'xhtml',
        'xml',
        'xsl',
        'xslt',
        'xul',
        'js',
    ];

    private const ACTIVE_CONTENT_MIME_TYPES = [
        'text/html',
        'application/xhtml+xml',
        'image/svg+xml',
        'text/javascript',
        'application/javascript',
        'application/x-javascript',
        'text/ecmascript',
        'application/ecmascript',
        'application/vnd.mozilla.xul+xml',
        'application/x-httpd-php',
        'application/x-php',
        'text/x-php',
        'text/xml',
        'application/xml',
        'application/xslt+xml',
        'multipart/related',
    ];

    public function index(Request $request, CourseSection $section): JsonResponse
    {
        if ($section->course) {
            Gate::authorize('viewSection', [Lesson::class, $section->course]);
        }

        $lessons = Lesson::where('section_id', $section->id)
            ->with([
                'course',
                'section',
                'progressRecords' => fn ($query) => $query->where('user_id', $request->user()?->id),
            ])
            ->orderBy('order_index')
            ->get();

        return response()->json([
            'lessons' => LessonResource::collection($lessons),
        ]);
    }

    public function store(LessonRequest $request, CourseSection $section): JsonResponse
    {
        $data = $request->validated();
        $data['section_id'] = $section->id;
        $data['course_id'] = $section->course_id;

        $lesson = Lesson::create($data);
        if ($lesson->status === 'published' && $lesson->course) {
            CourseAccessService::syncCourseAccess($lesson->course);
        }

        return response()->json([
            'message' => 'Lesson created successfully.',
            'lesson' => new LessonResource($lesson),
        ], 201);
    }

    public function show(Request $request, Lesson $lesson): JsonResponse
    {
        $lesson->load([
            'course',
            'section',
            'progressRecords' => fn ($query) => $query->where('user_id', $request->user()?->id),
        ]);

        return response()->json([
            'lesson' => new LessonResource($lesson),
        ]);
    }

    public function update(LessonRequest $request, Lesson $lesson): JsonResponse
    {
        $lesson->update($request->validated());
        if ($lesson->status === 'published' && $lesson->course) {
            CourseAccessService::syncCourseAccess($lesson->course);
        }
        $lesson->load([
            'course',
            'section',
            'progressRecords' => fn ($query) => $query->where('user_id', $request->user()?->id),
        ]);

        return response()->json([
            'message' => 'Lesson updated successfully.',
            'lesson' => new LessonResource($lesson),
        ]);
    }

    public function destroy(Request $request, Lesson $lesson): JsonResponse
    {
        if (! Gate::allows('delete', $lesson)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $lesson->delete();

        return response()->json([
            'message' => 'Lesson deleted successfully.',
        ]);
    }

    public function access(Request $request, Lesson $lesson): JsonResponse
    {
        if (! Gate::allows('access', $lesson)) {
            return response()->json([
                'message' => 'Forbidden: You must be enrolled in this course to access this lesson content.',
            ], 403);
        }

        $attachmentUrl = null;
        if ($lesson->attachment_path) {
            $attachmentUrl = str_starts_with($lesson->attachment_path, 'http')
                ? $lesson->attachment_path
                : '/api/v1/lessons/' . $lesson->id . '/attachment';
        }
        $videoPath = $lesson->video_url ?: $lesson->attachment_path;
        $isPrivateVideo = $lesson->type === 'video'
            && $videoPath
            && ! filter_var($videoPath, FILTER_VALIDATE_URL);

        return response()->json([
            'lesson_id' => $lesson->id,
            'title' => $lesson->title,
            'type' => $lesson->type,
            'content' => $lesson->content,
            'stream_url' => $lesson->type !== 'video'
                ? null
                : ($isPrivateVideo
                    ? '/api/v1/lessons/' . $lesson->id . '/attachment?source=video'
                    : $videoPath),
            'attachment_url' => $attachmentUrl,
            'attachment_path' => $lesson->attachment_path,
            'attachment_name' => $lesson->attachment_name,
            'is_free_preview' => $lesson->is_free_preview,
        ]);
    }

    public function downloadAttachment(
        Request $request,
        Lesson $lesson,
        AttachmentResponseService $attachmentResponse
    ): StreamedResponse|JsonResponse
    {
        if (! Gate::allows('access', $lesson)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $source = $request->query('source');
        if ($source !== null && $source !== 'video') {
            abort(404);
        }

        if ($source === 'video') {
            $path = $lesson->type === 'video'
                ? ($lesson->video_url ?: $lesson->attachment_path)
                : null;
            if ($path && filter_var($path, FILTER_VALIDATE_URL)) {
                abort(404);
            }
        } else {
            $path = $lesson->attachment_path;
            if (
                ! $path
                && $lesson->type === 'video'
                && $lesson->video_url
                && ! filter_var($lesson->video_url, FILTER_VALIDATE_URL)
            ) {
                $path = $lesson->video_url;
            }
        }

        if (! $path) {
            abort(404);
        }

        $relativePath = ltrim(preg_replace('#^/storage/#', '', $path), '/');
        $diskName = config('lms.attachments_disk', 'local');

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($diskName);
        $attachmentName = $source === 'video' && $lesson->video_url
            ? basename($relativePath)
            : ($lesson->attachment_name ?: basename($relativePath));
        if ($disk->exists($relativePath)) {
            return $attachmentResponse->respond($disk, $relativePath, $attachmentName);
        }

        // Fallback for legacy files previously stored on public disk
        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');
        if ($publicDisk->exists($relativePath)) {
            return $attachmentResponse->respond($publicDisk, $relativePath, $attachmentName);
        }

        abort(404);
    }

    public function uploadAttachment(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->hasRole(['teacher', 'hod', 'dept_admin', 'college_admin']) && ! $user->hasPermission('lessons.manage') && ! $user->hasPermission('courses.update'))) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:51200',
                function (string $attribute, mixed $file, \Closure $fail): void {
                    if (! $file instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }

                    $extension = strtolower($file->getClientOriginalExtension());
                    $mimeType = strtolower((string) $file->getMimeType());
                    if (
                        in_array($extension, self::ACTIVE_CONTENT_EXTENSIONS, true)
                        || in_array($mimeType, self::ACTIVE_CONTENT_MIME_TYPES, true)
                    ) {
                        $fail('Active content files are not allowed.');
                    }
                },
            ],
        ]);

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());

        $safeName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME));
        $filename = time() . '_' . ($safeName ?: 'material') . '.' . ($extension ?: 'bin');
        $diskName = config('lms.attachments_disk', 'local');
        $path = $file->storeAs('lesson-materials/'.$user->id, $filename, $diskName);

        return response()->json([
            'message' => 'Attachment uploaded successfully.',
            'attachment_path' => $path,
            'attachment_url' => $path,
            'attachment_name' => $originalName,
            'extension' => $extension,
        ], 201);
    }

}
