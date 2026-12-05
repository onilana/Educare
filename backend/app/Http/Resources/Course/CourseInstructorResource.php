<?php

namespace App\Http\Resources\Course;

use App\Http\Resources\UserResource;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseInstructorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->role;
        if ($this->relationLoaded('user') && $this->user && $this->user->relationLoaded('roles')) {
            if ($this->user->hasRole([Role::HOD, Role::DEPT_ADMIN])) {
                $role = 'admin';
            } elseif ($this->user->hasRole(Role::ASST_HOD)) {
                $role = 'instructor';
            } elseif ($this->user->hasRole(Role::TEACHER)) {
                $role = 'lead';
            }
        }

        return [
            'id' => $this->id,
            'role' => $role,
            'user' => new UserResource($this->whenLoaded('user')),
            'academic_session_id' => $this->academic_session_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
