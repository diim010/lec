<?php

use Illuminate\Support\Facades\Route;
use Modules\SocialPromotion\Http\Controllers\RedirectShortLinkController;

Route::get('s/{slug}', RedirectShortLinkController::class)
    ->middleware('throttle:60,1')
    ->name('social.link.redirect');
