<?php

declare(strict_types=1);

use Modules\SocialPromotion\Domain\Services\TargetUrlGuard;

it('allows only configured hosts over http(s)', function () {
    $guard = new TargetUrlGuard(['example.test', 'shop.example.test']);

    expect($guard->allows('https://shop.example.test/blog/post'))->toBeTrue()
        ->and($guard->allows('http://example.test'))->toBeTrue()
        ->and($guard->allows('https://evil.test'))->toBeFalse()
        ->and($guard->allows('//evil.test'))->toBeFalse()
        ->and($guard->allows('javascript:alert(1)'))->toBeFalse()
        ->and($guard->allows('https://user@example.test'))->toBeFalse();
});

it('fails closed with an empty allowlist', function () {
    expect((new TargetUrlGuard([]))->allows('https://example.test'))->toBeFalse();
});
