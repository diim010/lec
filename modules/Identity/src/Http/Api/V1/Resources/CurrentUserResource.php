<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Domain\Models\User;

/**
 * @mixin User
 */
final class CurrentUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->currentAccessToken();

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'roles' => $this->roles->pluck('name'),
            'token' => [
                'name' => $token?->name,
                'abilities' => $token?->abilities,
                'expires_at' => $token?->expires_at?->toIso8601String(),
            ],
        ];
    }
}
