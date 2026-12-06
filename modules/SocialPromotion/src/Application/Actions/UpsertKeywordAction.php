<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Illuminate\Support\Arr;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Services\KeywordMatcher;

final class UpsertKeywordAction extends Action
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?Keyword $keyword, array $data): Keyword
    {
        $attributes = Arr::only($data, [
            'phrase', 'normalized', 'locale', 'match_type', 'intent', 'topic', 'weight', 'is_active',
        ]);

        $keyword ??= new Keyword;
        $phrase = (string) ($attributes['phrase'] ?? $keyword->phrase ?? '');
        $normalized = KeywordMatcher::normalize((string) ($attributes['normalized'] ?? $phrase));

        if ($normalized === '') {
            throw new DomainRuleViolation('Keyword phrase must contain letters or numbers.', status: 422);
        }

        $attributes['phrase'] = $phrase;
        $attributes['normalized'] = $normalized;

        $keyword->fill($attributes);
        $keyword->save();

        return $keyword;
    }
}
