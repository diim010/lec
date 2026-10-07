<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Api\V1\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use Modules\Identity\Http\Api\V1\Requests\IssueTokenRequest;
use Modules\Identity\Http\Api\V1\Resources\CurrentUserResource;

final class AuthTokenController
{
    /**
     * Exchange credentials for a personal access token. Requested abilities are
     * intersected with the user's permissions; without "abilities" the token gets all of them.
     */
    public function store(IssueTokenRequest $request, Authority $authority): JsonResponse
    {
        /** @var User|null $user */
        $user = User::query()->where('email', $request->string('email'))->first();

        if ($user === null || ! $user->is_active || ! Hash::check((string) $request->string('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $granted = $authority->effectivePermissions($user)->all();

        $abilities = $request->filled('abilities')
            ? array_values(array_intersect($request->input('abilities'), $granted))
            : $granted;

        $token = $user->createToken((string) $request->string('device_name'), $abilities, now()->addDays((int) config('sanctum.token_ttl_days', 90)));

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'abilities' => $abilities,
                'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function show(Request $request): CurrentUserResource
    {
        return new CurrentUserResource($request->user());
    }

    public function destroy(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
