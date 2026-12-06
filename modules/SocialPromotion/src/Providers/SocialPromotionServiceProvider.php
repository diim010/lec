<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\SocialPromotion\Domain\Contracts\PostPublisher;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;
use Modules\SocialPromotion\Domain\Policies\ArticlePolicy;
use Modules\SocialPromotion\Domain\Policies\AudiencePolicy;
use Modules\SocialPromotion\Domain\Policies\CampaignPolicy;
use Modules\SocialPromotion\Domain\Policies\ChannelPolicy;
use Modules\SocialPromotion\Domain\Policies\ClickEventPolicy;
use Modules\SocialPromotion\Domain\Policies\KeywordPolicy;
use Modules\SocialPromotion\Domain\Policies\MetricPolicy;
use Modules\SocialPromotion\Domain\Policies\PostPolicy;
use Modules\SocialPromotion\Infrastructure\FakePublisher;

final class SocialPromotionServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'SocialPromotion';
    }

    public function translationNamespace(): string
    {
        return 'social';
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return [
            ...Permissions::crud('social.channels', ['kill_switch']),
            ...Permissions::crud('social.posts', ['approve', 'publish']),
            ...Permissions::crud('social.campaigns'),
            ...Permissions::crud('social.clicks'),
            ...Permissions::crud('social.articles', ['approve', 'publish', 'preview']),
            ...Permissions::crud('social.keywords'),
            ...Permissions::crud('social.audiences'),
            ...Permissions::crud('social.metrics', ['import']),
        ];
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->manifest()->path('config/social.php'), 'social');
        $this->app->bind(PostPublisher::class, FakePublisher::class);
    }

    protected function bootModule(): void
    {
        if (is_file($web = $this->manifest()->path('routes/web.php')) && ! $this->app->routesAreCached()) {
            Route::middleware('web')->group($web);
        }

        Gate::policy(Channel::class, ChannelPolicy::class);
        Gate::policy(ClickEvent::class, ClickEventPolicy::class);
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
        Gate::policy(Article::class, ArticlePolicy::class);
        Gate::policy(Keyword::class, KeywordPolicy::class);
        Gate::policy(Audience::class, AudiencePolicy::class);
        Gate::policy(ReachSnapshot::class, MetricPolicy::class);
    }
}
