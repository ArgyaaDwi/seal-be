<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(protected AuthService $authService) {}

    // login
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->validated());
        if (!$result) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid credentials',
                'data' => null,
            ], 401);
        }
        return response()->json([
            'status' => 'success',
            'message' => 'Logged in successfully',
            'data' => [
                'user' => $result['user'],
                'token' => $result['token'],
                'token_type' => $result['token_type'],
            ],

        ]);
    }

    // logout
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());
        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully',
            'data' => null,
        ]);
    }

    // fetch user yang login
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'User fetched successfully',
            'data' => [
                'user' => $request->user(),
            ],
        ]);
    }
}
