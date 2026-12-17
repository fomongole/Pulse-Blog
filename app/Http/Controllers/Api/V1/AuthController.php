<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\AccountResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->toData());

        return (new AccountResource($user))
            ->additional(['token' => $this->auth->createToken($user, $request->deviceName())])
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function login(LoginRequest $request): AccountResource
    {
        $user = $this->auth->authenticate($request->toData());

        return (new AccountResource($user))
            ->additional(['token' => $this->auth->createToken($user, $request->deviceName())]);
    }

    public function logout(Request $request): Response
    {
        $this->auth->revokeCurrentToken($request->user());

        return response()->noContent();
    }

    public function me(Request $request): AccountResource
    {
        return new AccountResource($request->user()->loadMissing('profile'));
    }
}