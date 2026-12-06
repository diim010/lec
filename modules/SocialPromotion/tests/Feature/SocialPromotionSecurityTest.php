<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Link;

beforeEach(function (): void {
    config()->set('social.allowed_hosts', ['example.test', 'localhost']);
});

it('returns 401 for unauthenticated admin requests and 403 for wrong ability', function (): void {
    $channel = Channel::factory()->create();

    $this->getJson('/api/v1/admin/channels')->assertUnauthorized();
    $this->getJson("/api/v1/admin/channels/{$channel->public_id}")->assertUnauthorized();

    $user = $this->userWithPermissions(['social.posts.view']);
    Sanctum::actingAs($user, ['social.posts.view']);

    $this->getJson('/api/v1/admin/channels')->assertForbidden();

    $this->postJson('/api/v1/admin/kill-switch')->assertForbidden();
});

it('does not leak or 500 on SQLi strings in filter sort and search', function (string $payload): void {
    Channel::factory()->create(['code' => 'safe-channel']);

    Sanctum::actingAs($this->superAdmin(), ['*']);

    $responses = [
        $this->getJson('/api/v1/admin/channels?filter[code]='.urlencode($payload)),
        $this->getJson('/api/v1/admin/channels?sort='.urlencode($payload)),
        $this->getJson('/api/v1/admin/articles?filter[search]='.urlencode($payload)),
    ];

    foreach ($responses as $response) {
        expect($response->getStatusCode())->toBeLessThan(500);
        expect($response->getContent())->not->toContain('<script>alert');
    }

    expect(Channel::query()->count())->toBe(1);
})->with([
    "' OR '1'='1",
    "safe' OR 1=1--",
    "' UNION SELECT id,public_id,code FROM social_channels--",
    "'; DROP TABLE social_channels;--",
]);

it('escapes and sanitizes stored XSS in translatable fields', function (): void {
    Sanctum::actingAs($this->superAdmin(), ['*']);

    $this->postJson('/api/v1/admin/articles', [
        'locale' => 'en',
        'slug' => 'xss-article',
        'title' => ['en' => '<script>alert("xss")</script>'],
        'excerpt' => ['en' => '<img src=x onerror=alert(1)>Excerpt'],
        'body' => ['en' => '<p>Safe</p><script>alert("xss")</script>'],
        'content_format' => 'html',
    ])->assertCreated();

    $article = Article::query()->where('slug', 'xss-article')->firstOrFail();
    expect($article->getTranslation('body', 'en'))->not->toContain('<script>');

    $show = $this->getJson('/api/v1/admin/articles/'.$article->public_id)->assertOk();
    expect($show->getContent())
        ->not->toContain('<script>alert("xss")</script>')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('onerror=alert(1)');
});

it('ignores or rejects mass assignment of protected keys', function (): void {
    Sanctum::actingAs($this->superAdmin(), ['*']);

    $channel = Channel::factory()->create();

    $this->patchJson('/api/v1/admin/channels/'.$channel->public_id, [
        'code' => $channel->code,
        'id' => 999999,
        'public_id' => '01HACKEDHACKEDHACKEDHACKED0',
        'status' => 'active',
    ])->assertOk();

    $channel->refresh();
    expect($channel->id)->not->toBe(999999)
        ->and($channel->public_id)->not->toBe('01HACKEDHACKEDHACKEDHACKED0');

    $article = Article::factory()->create();
    $this->patchJson('/api/v1/admin/articles/'.$article->public_id, [
        'id' => 999999,
        'public_id' => '01HACKEDHACKEDHACKEDHACKED0',
        'status' => 'published',
        'published_at' => now()->toIso8601String(),
        'approved_by' => 1,
        'click_key' => 'bad',
    ]);

    $article->refresh();
    expect($article->id)->not->toBe(999999)
        ->and($article->public_id)->not->toBe('01HACKEDHACKEDHACKEDHACKED0')
        ->and($article->status->value)->not->toBe('published');
});

it('rejects open redirect targets and unknown or inactive link slugs', function (): void {
    $this->get('/s/unknown-slug')->assertNotFound();

    $inactive = Link::factory()->create([
        'slug' => 'inactive-link',
        'target_url' => 'https://example.test/safe',
        'is_active' => false,
    ]);
    $this->get('/s/'.$inactive->slug)->assertNotFound();

    $disallowed = Link::factory()->create([
        'slug' => 'bad-host',
        'target_url' => 'https://evil.test/phish',
        'is_active' => true,
    ]);
    $this->get('/s/'.$disallowed->slug)->assertNotFound();
});

it('deduplicates click replay and stores no IP email or UA', function (): void {
    $link = Link::factory()->create([
        'slug' => 'dedupe-link',
        'target_url' => 'https://example.test/landing',
        'is_active' => true,
    ]);

    $this->get('/s/'.$link->slug, [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_USER_AGENT' => 'TestAgent/1.0',
    ])->assertRedirect();

    $this->get('/s/'.$link->slug, [
        'REMOTE_ADDR' => '203.0.113.11',
        'HTTP_USER_AGENT' => 'TestAgent/2.0',
    ])->assertRedirect();

    expect(ClickEvent::query()->where('link_id', $link->id)->count())->toBe(1);

    $click = ClickEvent::query()->firstOrFail();
    $columns = array_map('strtolower', array_keys($click->getAttributes()));
    expect($columns)->not->toContain('ip')
        ->and($columns)->not->toContain('ip_address')
        ->and($columns)->not->toContain('email')
        ->and($columns)->not->toContain('user_agent')
        ->and($columns)->not->toContain('ua');

    $serialized = json_encode($click->getAttributes());
    expect($serialized)->not->toContain('203.0.113.10')
        ->and($serialized)->not->toContain('203.0.113.11')
        ->and($serialized)->not->toContain('TestAgent');
});
