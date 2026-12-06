<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\SocialPromotion\Application\Actions\ApproveArticleAction;
use Modules\SocialPromotion\Application\Actions\ApprovePostAction;
use Modules\SocialPromotion\Application\Actions\CalculateReachSummaryAction;
use Modules\SocialPromotion\Application\Actions\IngestReachSnapshotAction;
use Modules\SocialPromotion\Application\Actions\KillSwitchAction;
use Modules\SocialPromotion\Application\Actions\PublishArticleAction;
use Modules\SocialPromotion\Application\Actions\PublishPostAction;
use Modules\SocialPromotion\Application\Actions\RecordClickAction;
use Modules\SocialPromotion\Application\Actions\ScheduleArticleAction;
use Modules\SocialPromotion\Application\Actions\SchedulePostAction;
use Modules\SocialPromotion\Application\Actions\SubmitArticleAction;
use Modules\SocialPromotion\Application\Actions\SubmitPostAction;
use Modules\SocialPromotion\Application\Actions\UpsertArticleAction;
use Modules\SocialPromotion\Application\Actions\UpsertPostAction;
use Modules\SocialPromotion\Domain\Contracts\PostPublisher;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\PublicationLog;
use Modules\SocialPromotion\Domain\ValueObjects\PostPublicationPayload;
use Modules\SocialPromotion\Domain\ValueObjects\PublicationReceipt;

beforeEach(function () {
    $this->channel = Channel::factory()->create(['status' => 'active', 'reach_factor' => 80]);
    Campaign::factory()->create(['code' => 'spring-launch']);
    $this->audience = Audience::factory()->create(['estimated_size' => 1000]);
    $this->keyword = Keyword::factory()->create(['phrase' => 'gift', 'normalized' => 'gift']);
    $this->authorId = 101;
    $this->approverId = 202;
});

it('runs the article workflow with revisions and an immutable published slug', function () {
    $article = UpsertArticleAction::make()->handle(null, [
        'locale' => 'en',
        'slug' => 'gift-guide',
        'title' => ['en' => 'Gift guide'],
        'body' => ['en' => '<p>Choose carefully</p>'],
        'content_format' => 'html',
    ], $this->authorId);

    expect($article->status)->toBe(ArticleStatus::Draft)
        ->and($article->revisions()->count())->toBe(1);

    SubmitArticleAction::make()->handle($article);
    expect($article->status)->toBe(ArticleStatus::Review);

    expect(fn () => ApproveArticleAction::make()->handle($article, $this->authorId))
        ->toThrow(DomainRuleViolation::class, 'Authors cannot approve their own article.');

    ApproveArticleAction::make()->handle($article, $this->approverId, 'Looks good');
    expect($article->status)->toBe(ArticleStatus::Approved);

    ScheduleArticleAction::make()->handle($article, Carbon::now()->addDay());
    expect($article->status)->toBe(ArticleStatus::Scheduled);

    expect(fn () => PublishArticleAction::make()->handle($article))
        ->toThrow(DomainRuleViolation::class, 'not due');

    PublishArticleAction::make()->handle($article, true);
    expect($article->status)->toBe(ArticleStatus::Published)
        ->and($article->published_at)->not->toBeNull();

    expect(fn () => UpsertArticleAction::make()->handle($article, [
        'locale' => 'en',
        'slug' => 'different-slug',
        'title' => ['en' => 'Gift guide'],
    ], $this->approverId))->toThrow(DomainRuleViolation::class, 'immutable');
});

it('sanitizes html article bodies before they are stored', function () {
    $article = UpsertArticleAction::make()->handle(null, [
        'locale' => 'en',
        'slug' => 'safe-body',
        'title' => ['en' => 'Safe body'],
        'body' => ['en' => '<p>Hello<script>alert(1)</script></p>'],
        'content_format' => 'html',
    ], $this->authorId);

    expect($article->body)->not->toContain('<script')
        ->and($article->body)->toContain('Hello');
});

it('enforces approval before scheduling and publishing posts', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'gift-post',
        'title' => ['en' => 'Gift post'],
        'caption' => ['en' => 'A thoughtful gift'],
        'link_url' => 'https://example.test/blog/gift-guide',
        'utm_source' => 'website',
        'utm_medium' => 'social',
        'utm_campaign' => 'spring-launch',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    expect($post->status)->toBe(PublicationStatus::Draft)
        ->and($post->estimated_reach)->toBe(960)
        ->and($post->keywords()->count())->toBe(1);

    expect(fn () => ApprovePostAction::make()->handle($post, $this->approverId))
        ->toThrow(DomainRuleViolation::class, 'Only posts in review');

    SubmitPostAction::make()->handle($post);
    expect(fn () => ApprovePostAction::make()->handle($post, $this->authorId))
        ->toThrow(DomainRuleViolation::class, 'Authors cannot approve');

    ApprovePostAction::make()->handle($post, $this->approverId, 'Approved');
    expect($post->status)->toBe(PublicationStatus::Approved)
        ->and($post->approved_at)->not->toBeNull();

    SchedulePostAction::make()->handle($post, Carbon::now()->addHour());
    PublishPostAction::make()->handle($post);

    expect($post->status)->toBe(PublicationStatus::Published)
        ->and($post->published_external_id)->toStartWith('fake-')
        ->and(PublicationLog::query()->where('post_id', $post->id)->count())->toBe(1);
});

it('rejects approval when required targeting is missing', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'not-ready',
        'title' => ['en' => 'Not ready'],
        'link_url' => 'https://example.test/blog/not-ready',
        'keyword_ids' => [],
    ], $this->authorId);

    SubmitPostAction::make()->handle($post);

    expect(fn () => ApprovePostAction::make()->handle($post, $this->approverId))
        ->toThrow(DomainRuleViolation::class, 'keywords');
});

it('deduplicates clicks and reports missing reach and CTR correctly', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'metrics-post',
        'title' => ['en' => 'Metrics'],
        'caption' => ['en' => 'Metrics caption'],
        'link_url' => 'https://example.test/blog/metrics',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);
    $link = Link::query()->where('post_id', $post->id)->firstOrFail();

    RecordClickAction::make()->handle($link, str_repeat('a', 64), $this->keyword->id);
    RecordClickAction::make()->handle($link, str_repeat('a', 64), $this->keyword->id);

    IngestReachSnapshotAction::make()->handle([
        'scope_type' => 'post',
        'scope_id' => $post->id,
        'date' => Carbon::now()->toDateString(),
        'impressions' => 1000,
        'reach' => null,
        'engagements' => 20,
        'source_ref' => 'import-1',
    ]);

    $summary = CalculateReachSummaryAction::make()->handle('post', $post->id, 7);

    expect($summary->clicks)->toBe(1)
        ->and($summary->reach)->toBeNull()
        ->and($summary->impressions)->toBe(1000)
        ->and($summary->ctr)->toBe(0.1);

    IngestReachSnapshotAction::make()->handle([
        'scope_type' => 'post',
        'scope_id' => $post->id,
        'date' => Carbon::now()->toDateString(),
        'reach' => 600,
        'impressions' => 1000,
        'engagements' => 20,
        'source_ref' => 'import-1',
    ]);

    $updated = CalculateReachSummaryAction::make()->handle('post', $post->id, 7);
    expect($updated->reach)->toBe(600)
        ->and($updated->ctr)->toBe(0.1);
});

it('pauses channels and fails scheduled publications when the kill switch is used', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'kill-switch-post',
        'title' => ['en' => 'Kill switch post'],
        'caption' => ['en' => 'Hold this publication'],
        'link_url' => 'https://example.test/blog/kill-switch',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    SubmitPostAction::make()->handle($post);
    ApprovePostAction::make()->handle($post, $this->approverId);
    SchedulePostAction::make()->handle($post, Carbon::now()->addDay());

    $result = KillSwitchAction::make()->handle();

    $this->channel->refresh();
    $post->refresh();

    expect($result['posts'])->toBe(1)
        ->and($this->channel->is_active)->toBeFalse()
        ->and($this->channel->status)->toBe('paused')
        ->and($post->status)->toBe(PublicationStatus::Failed)
        ->and($post->failure_reason)->toBe('kill_switch');
});

it('refuses publishing while the global kill switch is enabled', function () {
    config()->set('social.kill_switch', true);

    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'blocked-post',
        'title' => ['en' => 'Blocked post'],
        'caption' => ['en' => 'Blocked by config'],
        'link_url' => 'https://example.test/blog/blocked',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    SubmitPostAction::make()->handle($post);
    ApprovePostAction::make()->handle($post, $this->approverId);

    expect(fn () => PublishPostAction::make()->handle($post))
        ->toThrow(DomainRuleViolation::class, 'kill switch');
});

it('does not leave a post wedged in publishing when the adapter throws', function () {
    $this->app->bind(PostPublisher::class, static fn (): PostPublisher => new class implements PostPublisher
    {
        public function publish(PostPublicationPayload $payload): PublicationReceipt
        {
            throw new RuntimeException('adapter exploded');
        }
    });

    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'adapter-failure-post',
        'title' => ['en' => 'Adapter failure'],
        'caption' => ['en' => 'Retry me'],
        'link_url' => 'https://example.test/blog/adapter-failure',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    SubmitPostAction::make()->handle($post);
    ApprovePostAction::make()->handle($post, $this->approverId);

    expect(fn () => PublishPostAction::make()->handle($post))
        ->toThrow(RuntimeException::class, 'adapter exploded');

    $post->refresh();

    expect($post->status)->toBe(PublicationStatus::Failed)
        ->and($post->failure_reason)->toContain('publisher_exception')
        ->and(PublicationLog::query()->where('post_id', $post->id)->count())->toBe(1);
});

it('refuses to publish articles while the global kill switch is enabled', function () {
    config()->set('social.kill_switch', true);

    $article = UpsertArticleAction::make()->handle(null, [
        'locale' => 'en',
        'slug' => 'blocked-article',
        'title' => ['en' => 'Blocked article'],
        'body' => ['en' => 'This must not go live.'],
        'content_format' => 'markdown',
    ], $this->authorId);

    SubmitArticleAction::make()->handle($article);
    ApproveArticleAction::make()->handle($article, $this->approverId);

    expect(fn () => PublishArticleAction::make()->handle($article))
        ->toThrow(DomainRuleViolation::class, 'kill switch')
        ->and(fn () => ScheduleArticleAction::make()->handle($article, Carbon::now()->addDay()))
        ->toThrow(DomainRuleViolation::class, 'kill switch');

    expect($article->status)->toBe(ArticleStatus::Approved);
});

it('rejects approval when the campaign code does not exist', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'typo-campaign',
        'audience_id' => $this->audience->id,
        'slug' => 'unknown-campaign-post',
        'title' => ['en' => 'Unknown campaign'],
        'caption' => ['en' => 'Should not be approved'],
        'link_url' => 'https://example.test/blog/unknown-campaign',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    SubmitPostAction::make()->handle($post);

    expect(fn () => ApprovePostAction::make()->handle($post, $this->approverId))
        ->toThrow(DomainRuleViolation::class, 'campaign');
});

it('deactivates the tracked link when the target URL is cleared', function () {
    $post = UpsertPostAction::make()->handle(null, [
        'channel_id' => $this->channel->id,
        'campaign_code' => 'spring-launch',
        'audience_id' => $this->audience->id,
        'slug' => 'clear-link-post',
        'title' => ['en' => 'Clear link'],
        'caption' => ['en' => 'Remove the old target'],
        'link_url' => 'https://example.test/blog/old-target',
        'keyword_ids' => [$this->keyword->id],
    ], $this->authorId);

    expect(Link::query()->where('post_id', $post->id)->firstOrFail()->is_active)->toBeTrue();

    UpsertPostAction::make()->handle($post, [
        'link_url' => '',
    ]);

    expect(Link::query()->where('post_id', $post->id)->firstOrFail()->is_active)->toBeFalse();
});
