<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeavePermitRequest;
use App\Http\Requests\UpdateLeavePermitStatusRequest;
use App\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeavePermitController extends Controller
{
    public function __construct(protected LeaveService $leaveService) {}

    // list dari leave permit employee yang login
    public function myLeaves(Request $request): JsonResponse
    {
        $leaves = $this->leaveService->getMyLeaves($request->user());
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permits fetched successfully',
            'data' => ['leaves' => $leaves]
        ]);
    }

    // detail dari leave permit employee yang login
    public function myLeaveDetail(Request $request, int $id): JsonResponse
    {
        $leave = $this->leaveService->getById($request->user(), $id);
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permit fetched successfully',
            'data' => ['leave' => $leave]
        ]);
    }

    // list semua leave permit
    public function index(): JsonResponse
    {
        $leaves = $this->leaveService->getAllLeaves();
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permits fetched successfully',
            'data' => [
                'leaves' => $leaves
            ],
        ]);
    }

    // detail leave permit
    public function show(Request $request, int $id): JsonResponse
    {
        $leave = $this->leaveService->getById($request->user(), $id);
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permit fetched successfully',
            'data' => [
                'leave' => $leave
            ]
        ]);
    }

    // employee buat leave permit
    public function store(StoreLeavePermitRequest $request): JsonResponse
    {
        $leave = $this->leaveService->create(
            $request->user(),
            $request->validated(),
            $request->file('attachment')
        );
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permit created successfully',
            'data' => [
                'leave' => $leave
            ]

        ], 201);
    }

    // admin update status
    public function updateStatus(UpdateLeavePermitStatusRequest $request, int $id): JsonResponse
    {
        $leave = $this->leaveService->updateStatus(
            $request->user(),
            $id,
            $request->validated('status')
        );
        return response()->json([
            'status' => 'success',
            'message' => 'Leave permit status updated successfully',
            'data' => [
                'leave' => $leave
            ]
        ]);
    }
}
