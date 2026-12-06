<?php

declare(strict_types=1);

use Modules\SocialPromotion\Domain\Services\ContentSanitizer;

it('strips dangerous markup while preserving safe formatting', function () {
    $html = '<p>Hello <strong>world</strong><script>alert(1)</script>'
        .'<a href="javascript:alert(2)" onclick="bad()">link</a>'
        .'<img src="https://example.test/a.png" onerror="bad()"></p>';

    $clean = (new ContentSanitizer)->sanitize($html);

    expect($clean)->toContain('<strong>world</strong>')
        ->and($clean)->not->toContain('<script')
        ->and($clean)->not->toContain('onerror')
        ->and($clean)->not->toContain('javascript:')
        ->and($clean)->not->toContain('onclick')
        ->and($clean)->toContain('rel="noopener noreferrer nofollow"');
});

it('rejects unsafe URLs', function () {
    $sanitizer = new ContentSanitizer;

    expect($sanitizer->safeUrl('https://example.test/a'))->toBe('https://example.test/a')
        ->and($sanitizer->safeUrl('//evil.test/a'))->toBeNull()
        ->and($sanitizer->safeUrl('javascript:alert(1)'))->toBeNull()
        ->and($sanitizer->safeUrl('https://user:pass@example.test'))->toBeNull()
        ->and($sanitizer->safeUrl('http:foo'))->toBeNull()
        ->and($sanitizer->safeUrl('https:///missing-host'))->toBeNull();
});
