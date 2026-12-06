<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Modules\Core\Authorization\Roles;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Domain\Models\User;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;

beforeEach(function (): void {
    config()->set('social.allowed_hosts', ['example.test', 'localhost']);
    config()->set('social.self_approval', false);
});

it('supports happy admin CRUD for channels campaigns audiences keywords articles and posts', function (): void {
    Sanctum::actingAs($this->superAdmin(), ['*']);

    $channel = $this->postJson('/api/v1/admin/channels', [
        'code' => 'web-main',
        'name' => ['en' => 'Web main'],
        'platform' => 'website',
        'base_url' => 'https://example.test',
        'locale' => 'en',
        'is_active' => true,
    ])->assertCreated()->json('data');

    $this->getJson('/api/v1/admin/channels/'.$channel['id'])->assertOk()->assertJsonPath('data.code', 'web-main');
    $this->patchJson('/api/v1/admin/channels/'.$channel['id'], ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');

    $campaign = $this->postJson('/api/v1/admin/campaigns', [
        'code' => 'spring-launch',
        'name' => ['en' => 'Spring launch'],
        'goal' => 'awareness',
    ])->assertCreated()->json('data');
    $this->getJson('/api/v1/admin/campaigns/'.$campaign['id'])->assertOk()->assertJsonPath('data.code', 'spring-launch');

    $audience = $this->postJson('/api/v1/admin/audiences', [
        'code' => 'buyers-en',
        'name' => ['en' => 'Buyers'],
        'locale' => 'en',
        'segment_codes' => ['vip'],
        'include_keywords' => ['gift'],
        'negative_keywords' => ['cheap'],
        'consent_required' => true,
        'is_active' => true,
    ])->assertCreated()->json('data');
    $this->getJson('/api/v1/admin/audiences/'.$audience['id'])->assertOk()->assertJsonPath('data.code', 'buyers-en');

    $keyword = $this->postJson('/api/v1/admin/keywords', [
        'phrase' => 'Gift',
        'locale' => 'en',
        'match_type' => 'broad',
        'intent' => 'include',
        'is_active' => true,
    ])->assertCreated()->json('data');
    $this->getJson('/api/v1/admin/keywords/'.$keyword['id'])->assertOk()->assertJsonPath('data.phrase', 'Gift');

    $article = $this->postJson('/api/v1/admin/articles', [
        'locale' => 'en',
        'slug' => 'gift-guide',
        'title' => ['en' => 'Gift guide'],
        'excerpt' => ['en' => 'Short'],
        'body' => ['en' => 'Body'],
        'content_format' => 'markdown',
    ])->assertCreated()->json('data');
    $this->getJson('/api/v1/admin/articles/'.$article['id'])->assertOk()->assertJsonPath('data.slug', 'gift-guide');

    $post = $this->postJson('/api/v1/admin/posts', [
        'slug' => 'spring-post',
        'channel_id' => $channel['id'],
        'campaign_code' => $campaign['code'],
        'audience_id' => $audience['id'],
        'title' => ['en' => 'Spring post'],
        'caption' => ['en' => 'Hello'],
        'link_url' => 'https://example.test/landing',
        'keyword_ids' => [$keyword['id']],
    ])->assertCreated()->json('data');
    $this->getJson('/api/v1/admin/posts/'.$post['id'])->assertOk()->assertJsonPath('data.slug', 'spring-post');

    $this->deleteJson('/api/v1/admin/posts/'.$post['id'])->assertNoContent();
    $this->deleteJson('/api/v1/admin/articles/'.$article['id'])->assertNoContent();
    $this->deleteJson('/api/v1/admin/keywords/'.$keyword['id'])->assertNoContent();
    $this->deleteJson('/api/v1/admin/audiences/'.$audience['id'])->assertNoContent();
    $this->deleteJson('/api/v1/admin/campaigns/'.$campaign['id'])->assertNoContent();
    $this->deleteJson('/api/v1/admin/channels/'.$channel['id'])->assertNoContent();
});

it('handles post workflow submit approve schedule publish with separate approver and approval requirements', function (): void {
    config()->set('social.self_approval', false);

    $author = $this->superAdmin();
    $approver = User::factory()->create();
    app(SyncPermissions::class)->handle();
    $approver->assignRole(Roles::SUPER_ADMIN);

    $channel = Channel::factory()->create(['is_active' => true, 'status' => 'active']);
    $campaign = Campaign::factory()->create(['code' => 'spring-launch']);
    $audience = Audience::factory()->create();
    $keyword = Keyword::factory()->create();
    $post = Post::factory()->create([
        'channel_id' => $channel->id,
        'campaign_code' => $campaign->code,
        'audience_id' => null,
        'link_url' => null,
        'status' => 'draft',
        'created_by' => $author->id,
    ]);

    Sanctum::actingAs($author, ['*']);
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/submit")->assertOk();

    Sanctum::actingAs($approver, ['*']);
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/approve")
        ->assertStatus(422);

    $post->update(['audience_id' => $audience->id, 'link_url' => 'https://example.test/landing']);
    $post->keywords()->sync([$keyword->id]);

    Sanctum::actingAs($author, ['*']);
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/submit")->assertOk();

    Sanctum::actingAs($author, ['*']);
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/approve")
        ->assertStatus(409);

    Sanctum::actingAs($approver, ['*']);
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/approve", ['note' => 'ok'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    $scheduledAt = Carbon::now()->addHour()->toIso8601String();
    $this->postJson("/api/v1/admin/posts/{$post->public_id}/schedule", ['scheduled_at' => $scheduledAt])
        ->assertOk()
        ->assertJsonPath('data.status', 'scheduled');

    $post->status = PublicationStatus::Approved;
    $post->scheduled_at = null;
    $post->save();

    $this->postJson("/api/v1/admin/posts/{$post->public_id}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');
});

it('supports metrics ingest idempotency and reach summary CTR and null semantics', function (): void {
    Sanctum::actingAs($this->superAdmin(), ['*']);

    $channel = Channel::factory()->create();
    $payload = [
        'scope_type' => 'channel',
        'scope_id' => $channel->id,
        'date' => now()->toDateString(),
        'reach' => 1000,
        'impressions' => 500,
        'clicks' => 10,
        'engagements' => 20,
        'source' => 'manual',
        'source_ref' => 'import-1',
    ];

    $this->postJson('/api/v1/admin/metrics/reach-snapshots', $payload)->assertCreated();
    $this->postJson('/api/v1/admin/metrics/reach-snapshots', $payload)->assertCreated();

    expect(ReachSnapshot::query()->count())->toBe(1);

    $this->postJson('/api/v1/admin/metrics/reach-snapshots', [
        ...$payload,
        'date' => '2026-02-30',
        'source_ref' => 'invalid-date',
    ])->assertStatus(422);

    $summary = $this->postJson('/api/v1/admin/metrics/reach-summary', [
        'scope_type' => 'channel',
        'scope_id' => $channel->id,
        'period_days' => 30,
    ])->assertOk()->json('data');

    expect($summary['clicks'])->toBe(10)
        ->and($summary['ctr'])->toEqual(2.0);

    $nullPayload = $payload;
    $nullPayload['date'] = now()->subDay()->toDateString();
    $nullPayload['impressions'] = null;
    $nullPayload['reach'] = null;
    $nullPayload['engagements'] = null;
    $nullPayload['source_ref'] = 'import-2';
    $this->postJson('/api/v1/admin/metrics/reach-snapshots', $nullPayload)->assertCreated();

    $summaryWithNull = $this->postJson('/api/v1/admin/metrics/reach-summary', [
        'scope_type' => 'channel',
        'scope_id' => $channel->id,
        'period_days' => 30,
    ])->assertOk()->json('data');

    expect($summaryWithNull['impressions'])->toBeNull()
        ->and($summaryWithNull['reach'])->toBeNull()
        ->and($summaryWithNull['ctr'])->toBeNull();
});

it('returns 404 for draft store article and 200 for published', function (): void {
    $draft = Article::factory()->create(['status' => 'draft', 'locale' => 'en', 'slug' => 'draft-article']);
    $published = Article::factory()->create([
        'status' => 'published',
        'locale' => 'en',
        'slug' => 'published-article',
        'published_at' => now(),
        'title' => ['en' => 'Published title'],
        'excerpt' => ['en' => '<img src=x onerror=alert(1)>Excerpt'],
        'body' => ['en' => '<p>Safe</p><script>alert(1)</script>'],
        'content_format' => 'html',
    ]);

    app()->setLocale('ru');

    $this->getJson("/api/v1/store/social/articles/en/{$draft->slug}")->assertNotFound();
    $response = $this->getJson("/api/v1/store/social/articles/en/{$published->slug}")
        ->assertOk()
        ->assertJsonPath('data.slug', 'published-article')
        ->assertJsonPath('data.locale', 'en')
        ->assertJsonPath('data.title', 'Published title');

    expect($response->getContent())
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('onerror=alert(1)');
});
