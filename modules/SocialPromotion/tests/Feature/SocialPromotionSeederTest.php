<?php

declare(strict_types=1);

use Modules\SocialPromotion\Application\Actions\CalculateReachSummaryAction;
use Modules\SocialPromotion\Database\Seeders\SocialPromotionSeeder;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\ArticleRevision;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;

it('seeds idempotent demo content with reach data for every insights scope', function () {
    $this->seed(SocialPromotionSeeder::class);

    $counts = [
        'channels' => Channel::query()->count(),
        'campaigns' => Campaign::query()->count(),
        'articles' => Article::query()->count(),
        'revisions' => ArticleRevision::query()->count(),
        'posts' => Post::query()->count(),
        'links' => Link::query()->count(),
        'clicks' => ClickEvent::query()->count(),
        'snapshots' => ReachSnapshot::query()->count(),
    ];

    $this->seed(SocialPromotionSeeder::class);

    expect([
        'channels' => Channel::query()->count(),
        'campaigns' => Campaign::query()->count(),
        'articles' => Article::query()->count(),
        'revisions' => ArticleRevision::query()->count(),
        'posts' => Post::query()->count(),
        'links' => Link::query()->count(),
        'clicks' => ClickEvent::query()->count(),
        'snapshots' => ReachSnapshot::query()->count(),
    ])->toBe($counts);

    $summary = app(CalculateReachSummaryAction::class);

    $scopes = [
        'channel' => Channel::query()->where('is_active', true)->orderBy('code')->firstOrFail(),
        'campaign' => Campaign::query()->orderBy('code')->firstOrFail(),
        'post' => Post::query()->orderBy('slug')->firstOrFail(),
        'article' => Article::query()->orderBy('slug')->firstOrFail(),
        'keyword' => Keyword::query()->orderBy('phrase')->firstOrFail(),
    ];

    foreach ($scopes as $type => $record) {
        $result = $summary->handle($type, (int) $record->id, 30);

        expect($result->reach)->not->toBeNull()
            ->and($result->impressions)->toBeGreaterThan(0)
            ->and($result->clicks)->toBeGreaterThan(0)
            ->and($result->ctr)->toBeGreaterThan(0.0);
    }
});
