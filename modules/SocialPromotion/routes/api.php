<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SocialPromotion\Http\Api\V1\Controllers\Admin;
use Modules\SocialPromotion\Http\Api\V1\Controllers\Store;

Route::prefix('admin')
    ->as('admin.')
    ->middleware(['auth:sanctum', 'idempotent'])
    ->group(function (): void {
        foreach ([
            'channels' => Admin\ChannelController::class,
            'campaigns' => Admin\CampaignController::class,
            'audiences' => Admin\AudienceController::class,
            'keywords' => Admin\KeywordController::class,
            'articles' => Admin\ArticleController::class,
            'posts' => Admin\PostController::class,
        ] as $uri => $controller) {
            Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
        }

        Route::apiResource('clicks', Admin\ClickController::class)
            ->only(['index', 'show'])
            ->parameters(['clicks' => 'id']);

        Route::post('kill-switch', [Admin\ChannelController::class, 'killSwitch'])->name('kill-switch');
        Route::post('audiences/{id}/estimate', [Admin\AudienceController::class, 'estimate'])->name('audiences.estimate');

        Route::post('articles/{id}/submit', [Admin\ArticleController::class, 'submit'])->name('articles.submit');
        Route::post('articles/{id}/approve', [Admin\ArticleController::class, 'approve'])->name('articles.approve');
        Route::post('articles/{id}/schedule', [Admin\ArticleController::class, 'schedule'])->name('articles.schedule');
        Route::post('articles/{id}/publish', [Admin\ArticleController::class, 'publish'])->name('articles.publish');

        Route::post('posts/{id}/submit', [Admin\PostController::class, 'submit'])->name('posts.submit');
        Route::post('posts/{id}/approve', [Admin\PostController::class, 'approve'])->name('posts.approve');
        Route::post('posts/{id}/schedule', [Admin\PostController::class, 'schedule'])->name('posts.schedule');
        Route::post('posts/{id}/publish', [Admin\PostController::class, 'publish'])->name('posts.publish');

        Route::post('metrics/reach-snapshots', [Admin\MetricsController::class, 'ingestReachSnapshot'])->name('metrics.reach-snapshots.store');
        Route::post('metrics/reach-summary', [Admin\MetricsController::class, 'reachSummary'])->name('metrics.reach-summary');
    });

Route::prefix('store')
    ->as('store.')
    ->middleware('throttle:60,1')
    ->group(function (): void {
        Route::get('social/articles', [Store\ArticleController::class, 'index'])->name('social.articles.index');
        Route::get('social/articles/{locale}/{slug}', [Store\ArticleController::class, 'show'])->name('social.articles.show');
    });
