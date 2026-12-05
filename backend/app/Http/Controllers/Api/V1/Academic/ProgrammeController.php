<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Requests\Academic\ProgrammeRequest;
use App\Http\Resources\Academic\ProgrammeResource;
use App\Models\Programme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgrammeController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        $assignedProgrammeIds = $isSuperAdmin ? [] : ($user?->getAssignedProgrammeIds() ?? []);

        $query = Programme::query()
            ->with([
                'department' => fn ($departmentQuery) => $isSuperAdmin
                    ? $departmentQuery
                    : $departmentQuery->whereIn('id', $user?->getAssignedDepartmentIds() ?? []),
            ])
            ->withCount(['batches', 'students', 'departments']);

        if (!$isSuperAdmin) {
            $query->whereIn('id', $assignedProgrammeIds);
        }

        if ($request->filled('level')) {
            $query->where('level', strtolower($request->query('level')));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->query('department_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $programmes = $query->orderBy('name')->get();

        return response()->json([
            'programmes' => ProgrammeResource::collection($programmes),
        ]);
    }

    public function store(ProgrammeRequest $request): JsonResponse
    {
        $programme = Programme::create($request->validated());
        $programme->load('department');

        return response()->json([
            'message' => 'Programme created successfully.',
            'programme' => new ProgrammeResource($programme),
        ], 201);
    }

    public function show(Request $request, Programme $programme): JsonResponse
    {
        $user = $request->user();
        if (!$user?->isSuperAdmin() && !\in_array($programme->id, $user?->getAssignedProgrammeIds() ?? [], true)) {
            abort(403, 'Access denied. You can only view your assigned programmes.');
        }

        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        $assignedDepartmentIds = $isSuperAdmin ? [] : ($user?->getAssignedDepartmentIds() ?? []);
        $programme->load([
            'department' => fn ($query) => $isSuperAdmin ? $query : $query->whereIn('id', $assignedDepartmentIds),
            'batches',
        ])
            ->loadCount(['batches', 'students']);

        return response()->json([
            'programme' => new ProgrammeResource($programme),
        ]);
    }

    public function update(ProgrammeRequest $request, Programme $programme): JsonResponse
    {
        $programme->update($request->validated());
        $programme->load('department');

        return response()->json([
            'message' => 'Programme updated successfully.',
            'programme' => new ProgrammeResource($programme),
        ]);
    }

    public function destroy(Programme $programme): JsonResponse
    {
        $programme->delete();

        return response()->json([
            'message' => 'Programme deleted successfully.',
        ]);
    }
}
