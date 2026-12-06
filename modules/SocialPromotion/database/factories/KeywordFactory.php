<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Services\KeywordMatcher;

/**
 * @extends Factory<Keyword>
 */
final class KeywordFactory extends Factory
{
    protected $model = Keyword::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $phrase = $this->faker->unique()->lexify('topic-????');

        return [
            'phrase' => $phrase,
            'normalized' => KeywordMatcher::normalize($phrase),
            'locale' => 'en',
            'match_type' => 'broad',
            'intent' => 'include',
            'topic' => 'product',
            'weight' => 100,
            'is_active' => true,
        ];
    }
}
