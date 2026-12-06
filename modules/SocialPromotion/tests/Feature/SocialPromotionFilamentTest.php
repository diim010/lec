<?php

declare(strict_types=1);

use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Identity\Domain\Models\User;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Filament\Pages\SocialInsightsPage;
use Modules\SocialPromotion\Filament\Resources\Articles\ArticleResource;
use Modules\SocialPromotion\Filament\Resources\Articles\Pages\ManageArticles;
use Modules\SocialPromotion\Filament\Resources\Audiences\AudienceResource;
use Modules\SocialPromotion\Filament\Resources\Audiences\Pages\ManageAudiences;
use Modules\SocialPromotion\Filament\Resources\Campaigns\CampaignResource;
use Modules\SocialPromotion\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use Modules\SocialPromotion\Filament\Resources\Channels\ChannelResource;
use Modules\SocialPromotion\Filament\Resources\Channels\Pages\ManageChannels;
use Modules\SocialPromotion\Filament\Resources\Keywords\KeywordResource;
use Modules\SocialPromotion\Filament\Resources\Keywords\Pages\ManageKeywords;
use Modules\SocialPromotion\Filament\Resources\Posts\Pages\ManagePosts;
use Modules\SocialPromotion\Filament\Resources\Posts\PostResource;
use Modules\SocialPromotion\Filament\Resources\ReachSnapshots\Pages\ManageReachSnapshots;
use Modules\SocialPromotion\Filament\Resources\ReachSnapshots\ReachSnapshotResource;
use Modules\SocialPromotion\Filament\Widgets\SocialReachStats;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

it('returns 403 when a user without social permissions opens a resource', function (string $resource) {
    $this->actingAs(User::factory()->create());

    $this->get($resource::getUrl('index'))->assertForbidden();
})->with([
    'channels' => ChannelResource::class,
    'campaigns' => CampaignResource::class,
    'audiences' => AudienceResource::class,
    'keywords' => KeywordResource::class,
    'articles' => ArticleResource::class,
    'posts' => PostResource::class,
    'snapshots' => ReachSnapshotResource::class,
]);

it('returns 403 when a user without social permissions opens insights', function () {
    $this->actingAs(User::factory()->create());

    $this->get(SocialInsightsPage::getUrl())->assertForbidden();
});

it('renders every social promotion management screen for a super admin', function (string $page) {
    $this->actingAs($this->superAdmin());

    Livewire::test($page)->assertOk();
})->with([
    'channels' => ManageChannels::class,
    'campaigns' => ManageCampaigns::class,
    'audiences' => ManageAudiences::class,
    'keywords' => ManageKeywords::class,
    'articles' => ManageArticles::class,
    'posts' => ManagePosts::class,
    'snapshots' => ManageReachSnapshots::class,
]);

it('renders insights for a super admin', function () {
    $this->actingAs($this->superAdmin());

    $this->get(SocialInsightsPage::getUrl())->assertOk();
});

it('creates a social channel from the panel', function () {
    $this->actingAs($this->superAdmin());

    $locale = app(LocaleProvider::class)->default();

    Livewire::test(ManageChannels::class)
        ->callAction(TestAction::make(CreateAction::class), [
            'code' => 'panel-channel',
            'name.'.$locale => 'Panel channel',
            'platform' => 'website',
            'status' => 'active',
            'timezone' => 'UTC',
            'locale' => $locale,
            'reach_factor' => 100,
            'base_url' => 'https://example.test',
            'is_active' => true,
        ])
        ->assertHasNoFormErrors();

    expect(Channel::query()->where('code', 'panel-channel')->exists())->toBeTrue();
});

it('escapes dangerous content in translatable article titles', function () {
    $this->actingAs($this->superAdmin());

    $article = Article::factory()->create([
        'title' => [
            'en' => '<script>alert("xss")</script>',
            'ru' => 'Безопасно',
        ],
    ]);

    $html = Livewire::test(ManageArticles::class)->html();

    expect($html)->not->toContain('<script>alert("xss")</script>')
        ->and($html)->toContain('&lt;')
        ->and($article->getTranslation('title', 'en'))->toBe('<script>alert("xss")</script>');
});

it('does not publish a draft article directly from the panel', function () {
    $this->actingAs($this->superAdmin());

    $article = Article::factory()->create(['status' => ArticleStatus::Draft]);

    Livewire::test(ManageArticles::class)
        ->callAction(TestAction::make('publish')->table($article))
        ->assertNotified();

    expect($article->fresh()->status)->toBe(ArticleStatus::Draft);
});

it('shows not measured instead of zero when reach has not been imported', function () {
    $this->actingAs($this->superAdmin());

    Channel::factory()->create(['status' => 'active', 'is_active' => true]);

    Livewire::test(SocialReachStats::class, ['pageFilters' => ['scope' => 'channel', 'period' => 30]])
        ->assertOk()
        ->assertSee(__('social::insights.not_measured'));
});
