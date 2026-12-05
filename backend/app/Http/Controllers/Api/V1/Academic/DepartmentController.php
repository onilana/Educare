<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Requests\Academic\DepartmentRequest;
use App\Http\Resources\Academic\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        $assignedDepartmentIds = $isSuperAdmin ? [] : ($user?->getAssignedDepartmentIds() ?? []);
        $assignedProgrammeIds = $isSuperAdmin ? [] : ($user?->getAssignedProgrammeIds() ?? []);

        $relations = [
            'headOfDepartment',
            'parent',
            'subDepartments',
            'programme',
        ];
        if (!$isSuperAdmin) {
            $relations['parent'] = fn ($query) => $query->whereIn('id', $assignedDepartmentIds);
            $relations['subDepartments'] = fn ($query) => $query->whereIn('id', $assignedDepartmentIds);
            $relations['programme'] = fn ($query) => $query->whereIn('id', $assignedProgrammeIds);
        }

        $query = Department::query()
            ->withCount([
                'programmes' => fn ($programmeQuery) => $isSuperAdmin
                    ? $programmeQuery
                    : $programmeQuery->whereIn('id', $assignedProgrammeIds),
                'teachers',
            ])
            ->with($relations);

        if (!$isSuperAdmin) {
            $query->whereIn('id', $assignedDepartmentIds);
        }

        if ($request->filled('programme_id')) {
            $query->where('programme_id', $request->query('programme_id'));
        }

        if ($request->filled('level')) {
            $level = strtolower($request->query('level'));
            $query->whereHas('programme', fn ($pq) => $pq->where('level', $level));
        }

        if ($request->has('status')) {
            $query->where('status', $request->query('status'));
        }

        $departments = $query->orderBy('name')->get();

        return response()->json([
            'departments' => DepartmentResource::collection($departments),
        ]);
    }

    public function store(DepartmentRequest $request): JsonResponse
    {
        $user = $request->user();
        $attributes = $request->validated();
        $isSuperAdmin = $user->isSuperAdmin();

        if (!$isSuperAdmin) {
            $assignedDepartmentIds = $user->getAssignedDepartmentIds();
            $assignedProgrammeIds = $user->getAssignedProgrammeIds();

            if (\count($assignedDepartmentIds) <= 1 && \count($assignedProgrammeIds) <= 1) {
                abort(403, 'You must be assigned to more than one department or programme to create a department.');
            }

            if (!empty($attributes['parent_id']) && !\in_array($attributes['parent_id'], $assignedDepartmentIds, true)) {
                abort(403, 'You can only use an assigned department as the parent.');
            }

            if (!empty($attributes['programme_id']) && !\in_array($attributes['programme_id'], $assignedProgrammeIds, true)) {
                abort(403, 'You can only use an assigned programme.');
            }

            $attributes['head_of_department_id'] = $user->id;
        }

        $department = Department::create($attributes);
        $assignedDepartmentIds = $isSuperAdmin ? [] : $user->getAssignedDepartmentIds();
        $assignedProgrammeIds = $isSuperAdmin ? [] : $user->getAssignedProgrammeIds();
        $department->load([
            'headOfDepartment',
            'parent' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'subDepartments' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'programme' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedProgrammeIds),
        ]);

        return response()->json([
            'message' => 'Department created successfully.',
            'department' => new DepartmentResource($department),
        ], 201);
    }

    public function show(Request $request, Department $department): JsonResponse
    {
        $user = $request->user();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        $assignedDepartmentIds = $isSuperAdmin ? [] : ($user?->getAssignedDepartmentIds() ?? []);
        $assignedProgrammeIds = $isSuperAdmin ? [] : ($user?->getAssignedProgrammeIds() ?? []);

        if (!$isSuperAdmin && !\in_array($department->id, $assignedDepartmentIds, true)) {
            abort(403, 'Access denied. You can only view your assigned departments.');
        }

        $department->load([
            'headOfDepartment',
            'programmes' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedProgrammeIds),
            'parent' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'subDepartments' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'programme' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedProgrammeIds),
        ])->loadCount([
            'programmes' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedProgrammeIds),
            'teachers',
        ]);

        return response()->json([
            'department' => new DepartmentResource($department),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): JsonResponse
    {
        $user = $request->user();
        $attributes = $request->validated();
        $isSuperAdmin = $user->isSuperAdmin();

        if (!$isSuperAdmin) {
            $assignedDepartmentIds = $user->getAssignedDepartmentIds();
            $assignedProgrammeIds = $user->getAssignedProgrammeIds();

            if (!\in_array($department->id, $assignedDepartmentIds, true)) {
                abort(403, 'You can only update your assigned departments.');
            }

            if (!empty($attributes['parent_id']) && !\in_array($attributes['parent_id'], $assignedDepartmentIds, true)) {
                abort(403, 'You can only use an assigned department as the parent.');
            }

            if (!empty($attributes['programme_id']) && !\in_array($attributes['programme_id'], $assignedProgrammeIds, true)) {
                abort(403, 'You can only use an assigned programme.');
            }

            $attributes['head_of_department_id'] = $user->id;
        }

        $department->update($attributes);
        $assignedDepartmentIds = $isSuperAdmin ? [] : $user->getAssignedDepartmentIds();
        $assignedProgrammeIds = $isSuperAdmin ? [] : $user->getAssignedProgrammeIds();
        $department->load([
            'headOfDepartment',
            'parent' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'subDepartments' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'programme' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedProgrammeIds),
        ]);

        return response()->json([
            'message' => 'Department updated successfully.',
            'department' => new DepartmentResource($department),
        ]);
    }

    public function destroy(Request $request, Department $department): JsonResponse
    {
        $user = $request->user();
        if (!$user->isSuperAdmin() && !\in_array($department->id, $user->getAssignedDepartmentIds(), true)) {
            abort(403, 'You can only delete your assigned departments.');
        }

        $department->delete();

        return response()->json([
            'message' => 'Department deleted successfully.',
        ]);
    }
}
