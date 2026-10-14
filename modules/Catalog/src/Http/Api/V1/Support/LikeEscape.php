<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Support;

final class LikeEscape
{
    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
