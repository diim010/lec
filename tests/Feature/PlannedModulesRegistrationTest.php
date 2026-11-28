<?php

use Modules\Analytics\Providers\AnalyticsServiceProvider;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Marketing\Providers\MarketingServiceProvider;
use Modules\SocialPromotion\Providers\SocialPromotionServiceProvider;

it('registers the roadmap modules with the planned dependencies', function () {
    $modules = app(ModuleRegistry::class)->all();

    expect($modules)->toHaveKeys(['Marketing', 'SocialPromotion', 'Analytics'])
        ->and($modules['Marketing']->dependsOn)->toBe(['Core', 'Localization', 'Customer', 'Catalog'])
        ->and($modules['SocialPromotion']->dependsOn)->toBe(['Core', 'Localization', 'Customer', 'Catalog', 'Tenancy'])
        ->and($modules['Analytics']->dependsOn)->toBe(['Core', 'Tenancy']);
});

it('keeps analytics independent from event producers', function () {
    $analytics = app(ModuleRegistry::class)->all()['Analytics'];

    expect($analytics->dependsOn)->not->toContain('Sales')
        ->and($analytics->dependsOn)->not->toContain('Marketing')
        ->and($analytics->dependsOn)->not->toContain('SocialPromotion');
});

it('boots all three modules through the conventional module provider', function () {
    foreach ([MarketingServiceProvider::class, SocialPromotionServiceProvider::class, AnalyticsServiceProvider::class] as $provider) {
        expect(is_subclass_of($provider, ModuleServiceProvider::class))->toBeTrue();
    }
});

it('declares explicit permission names for the new modules', function () {
    $marketing = (new MarketingServiceProvider(app()))->permissions();
    $social = (new SocialPromotionServiceProvider(app()))->permissions();
    $analytics = (new AnalyticsServiceProvider(app()))->permissions();

    expect($marketing)->toContain(
        'marketing.promotions.activate',
        'marketing.coupons.issue',
        'marketing.loyalty.adjust',
    )->and($social)->toContain(
        'social.posts.approve',
        'social.posts.publish',
        'social.channels.create',
    )->and($social)->not->toContain('socialpromotion.posts.approve')
        ->and($analytics)->toContain('analytics.reports.export', 'analytics.metrics.view');
});

it('uses a short translation namespace for social promotion', function () {
    expect((new SocialPromotionServiceProvider(app()))->translationNamespace())->toBe('social')
        ->and((new MarketingServiceProvider(app()))->translationNamespace())->toBe('marketing')
        ->and((new AnalyticsServiceProvider(app()))->translationNamespace())->toBe('analytics');
});

it('ships the architecture decisions that unblock phase 0', function () {
    $root = dirname(__DIR__, 2);

    foreach (['0011-canonical-promotion-calculation.md', '0012-analytics-read-models-and-publication-gate.md'] as $file) {
        $content = file_get_contents("{$root}/docs/adr/{$file}");

        expect($content)->toContain('Статус: Accepted');
    }
});
